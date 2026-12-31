<?php
/**
 * Skip eager WordPress intermediate generation when on-demand delivery is active.
 *
 * New uploads keep the original only. Attachments that already have size files
 * still regenerate those sizes, so library conversion and thumbnail rebuilds
 * do not strip existing derivatives.
 *
 * WordPress 5.3+ clears attachment metadata sizes before the size filters run,
 * so existing sizes are remembered from the previous metadata and from files
 * still on disk.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Delivery;

use Menagerie\Settings\Registry;

if (! defined('ABSPATH')) {
	exit;
}

final class ThumbnailGuard {
	public const KEEP_SIZES_META = '_menagerie_keep_eager_sizes';

	public function __construct(
		private Registry $registry
	) {
	}

	public function register(): void {
		add_filter('update_post_metadata', [$this, 'remember_existing_sizes'], 10, 5);
		add_filter('intermediate_image_sizes_advanced', [$this, 'filter_sizes_advanced'], 20, 3);
		add_filter('fallback_intermediate_image_sizes', [$this, 'filter_fallback_sizes'], 20, 2);
		add_filter('big_image_size_threshold', [$this, 'filter_big_image_threshold'], 20, 4);
	}

	/**
	 * WordPress writes empty sizes metadata before generating intermediates.
	 * Capture whether this attachment already had sizes before that wipe.
	 *
	 * @param mixed $check Short-circuit value.
	 * @param mixed $object_id Post ID.
	 * @param mixed $meta_key Meta key.
	 * @param mixed $meta_value New meta value.
	 * @param mixed $prev_value Previous meta value.
	 * @return mixed
	 */
	public function remember_existing_sizes($check, $object_id, $meta_key, $meta_value, $prev_value) {
		unset($meta_value, $prev_value);
		if ($meta_key !== '_wp_attachment_metadata' || ! $this->registry->skip_thumbnails_enabled()) {
			return $check;
		}
		$attachment_id = (int) $object_id;
		if ($attachment_id <= 0) {
			return $check;
		}
		$old = get_post_meta($attachment_id, '_wp_attachment_metadata', true);
		if (is_array($old) && ! empty($old['sizes']) && is_array($old['sizes'])) {
			update_post_meta($attachment_id, self::KEEP_SIZES_META, '1');
		}
		return $check;
	}

	/**
	 * @param mixed $sizes Size definitions keyed by name.
	 * @param mixed $metadata Image metadata.
	 * @param mixed $attachment_id Attachment ID.
	 * @return mixed
	 */
	public function filter_sizes_advanced($sizes, $metadata = [], $attachment_id = 0) {
		unset($metadata);
		if (! $this->registry->skip_thumbnails_enabled()) {
			return $sizes;
		}
		if ($this->attachment_keeps_eager_sizes((int) $attachment_id)) {
			return $sizes;
		}
		return [];
	}

	/**
	 * @param mixed $sizes Fallback size names.
	 * @param mixed $metadata Image metadata.
	 * @return mixed
	 */
	public function filter_fallback_sizes($sizes, $metadata = []) {
		if (! $this->registry->skip_thumbnails_enabled()) {
			return $sizes;
		}
		if (is_array($metadata) && ! empty($metadata['sizes']) && is_array($metadata['sizes'])) {
			return $sizes;
		}
		return [];
	}

	/**
	 * Keep a new upload as the original instead of writing a -scaled copy.
	 * Existing attachments that already have size files keep WordPress scaling.
	 *
	 * @param mixed $threshold Pixel threshold or false.
	 * @param mixed $imagesize Image dimensions.
	 * @param mixed $file File path.
	 * @param mixed $attachment_id Attachment ID.
	 * @return mixed
	 */
	public function filter_big_image_threshold($threshold, $imagesize = null, $file = null, $attachment_id = 0) {
		unset($imagesize, $file);
		if (! $this->registry->skip_thumbnails_enabled()) {
			return $threshold;
		}
		if ($this->attachment_keeps_eager_sizes((int) $attachment_id)) {
			return $threshold;
		}
		return false;
	}

	private function attachment_keeps_eager_sizes(int $attachment_id): bool {
		if ($attachment_id <= 0) {
			return false;
		}
		if ((string) get_post_meta($attachment_id, self::KEEP_SIZES_META, true) === '1') {
			return true;
		}
		$meta = wp_get_attachment_metadata($attachment_id);
		if (is_array($meta) && ! empty($meta['sizes']) && is_array($meta['sizes'])) {
			return true;
		}
		return $this->size_files_exist($attachment_id);
	}

	private function size_files_exist(int $attachment_id): bool {
		$file = get_attached_file($attachment_id, true);
		if (! is_string($file) || $file === '') {
			return false;
		}
		$dir  = dirname($file);
		$base = pathinfo($file, PATHINFO_FILENAME);
		if (! is_string($base) || $base === '' || ! is_dir($dir)) {
			return false;
		}
		$matches = glob($dir . '/' . $base . '-[0-9]*x[0-9]*.*');
		if (! is_array($matches)) {
			return false;
		}
		$pattern = '/^' . preg_quote($base, '/') . '-\d+x\d+\.[a-zA-Z0-9]+$/';
		foreach ($matches as $path) {
			if (! is_string($path) || ! is_readable($path)) {
				continue;
			}
			if (preg_match($pattern, wp_basename($path)) === 1) {
				return true;
			}
		}
		return false;
	}
}
