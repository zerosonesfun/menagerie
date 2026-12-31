<?php
/**
 * Wrap attachment images in <picture> when a JPEG companion exists.
 *
 * Modern source keeps the attachment srcset; the img fallback uses JPEG
 * companions (full + sized when available).
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Frontend;

use Menagerie\Delivery\AttachmentBridge;
use Menagerie\Settings\Registry;
use Menagerie\Upload\JpegCompanion;

if (! defined('ABSPATH')) {
	exit;
}

final class PictureFallback {
	public function __construct(
		private Registry $registry,
		private JpegCompanion $companion,
		private AttachmentBridge $bridge
	) {
	}

	public function register(): void {
		add_filter('wp_get_attachment_image', [$this, 'filter_attachment_image'], 10, 5);
		add_filter('wp_content_img_tag', [$this, 'filter_content_img_tag'], 10, 3);
	}

	/**
	 * @param string       $html HTML.
	 * @param int          $attachment_id ID.
	 * @param string|int[] $size Size.
	 * @param bool         $icon Icon.
	 * @param array<string, mixed> $attr Attributes.
	 */
	public function filter_attachment_image($html, $attachment_id, $size, $icon, $attr): string {
		unset($icon, $attr);
		if (! is_string($html) || $html === '') {
			return is_string($html) ? $html : '';
		}
		return $this->maybe_wrap($html, (int) $attachment_id, $size);
	}

	/**
	 * @param string $filtered_image Img tag.
	 * @param string $context Context.
	 * @param int    $attachment_id Attachment ID.
	 */
	public function filter_content_img_tag($filtered_image, $context, $attachment_id): string {
		unset($context);
		if (! is_string($filtered_image) || $filtered_image === '') {
			return is_string($filtered_image) ? $filtered_image : '';
		}
		return $this->maybe_wrap($filtered_image, (int) $attachment_id, null);
	}

	/**
	 * @param string|int[]|null $size Image size, or null to infer from markup.
	 */
	private function maybe_wrap(string $html, int $attachment_id, $size = 'full'): string {
		$settings = $this->registry->get();
		if (empty($settings['picture_fallback']) || empty($settings['jpeg_companion'])) {
			return $html;
		}
		if ($attachment_id <= 0) {
			return $html;
		}

		$mime = $this->companion->resolve_attachment_mime($attachment_id);
		if (! in_array($mime, [ 'image/avif', 'image/webp' ], true)) {
			return $html;
		}

		$info = $this->companion->get_info($attachment_id);
		if ($info === null && $this->companion->attachment_is_modern_image($attachment_id)) {
			$this->companion->ensure_from_attachment($attachment_id);
			$info = $this->companion->get_info($attachment_id);
		}
		if ($info === null) {
			return $html;
		}

		if (stripos($html, '<picture') !== false || stripos($html, 'data-menagerie-picture') !== false) {
			return $html;
		}

		if (! class_exists(\WP_HTML_Tag_Processor::class)) {
			return $html;
		}

		$processor = new \WP_HTML_Tag_Processor($html);
		if (! $processor->next_tag('img')) {
			return $html;
		}

		if ($size === null) {
			$size = $this->infer_size_from_img($processor);
		}

		$existing_srcset = $processor->get_attribute('srcset');
		$existing_sizes  = $processor->get_attribute('sizes');

		$srcset = wp_get_attachment_image_srcset($attachment_id, $size);
		$sizes  = wp_get_attachment_image_sizes($attachment_id, $size);
		if ((! is_string($srcset) || $srcset === '') && is_string($existing_srcset) && $existing_srcset !== '') {
			$srcset = $existing_srcset;
		}
		if ((! is_string($sizes) || $sizes === '') && is_string($existing_sizes) && $existing_sizes !== '') {
			$sizes = $existing_sizes;
		}
		if (! is_string($srcset) || $srcset === '') {
			$src = $processor->get_attribute('src');
			if (is_string($src) && $src !== '') {
				$srcset = $src;
			} else {
				return $html;
			}
		}

		$fallback_src = $this->companion->get_url_for_size($attachment_id, $size);
		if ($fallback_src === null) {
			$fallback_src = $info['url'];
		}

		$jpeg_srcset = $this->companion->get_fallback_srcset($attachment_id, $size);
		$settings_now = $this->registry->get();
		$companion_srcset_ok = $jpeg_srcset !== null && ! $this->jpeg_srcset_missing_files($jpeg_srcset['srcset']);
		$companion_srcset_responsive = $companion_srcset_ok && $this->srcset_has_multiple_widths($jpeg_srcset['srcset']);
		if (! $companion_srcset_ok || (! empty($settings_now['on_demand_generation']) && ! $companion_srcset_responsive)) {
			$on_demand = $this->bridge->jpeg_srcset($attachment_id, $size);
			if ($on_demand !== null) {
				$jpeg_srcset = $on_demand;
				$on_demand_src = $this->bridge->jpeg_url_for_size($attachment_id, $size);
				if (is_string($on_demand_src) && $on_demand_src !== '') {
					$fallback_src = $on_demand_src;
				}
			}
		}

		/*
		 * Mutate the original <img> so data-*, aria-*, title, and Interactivity API
		 * attributes (lightbox) are preserved — do not rebuild a whitelist of attrs.
		 */
		$processor->set_attribute('src', $fallback_src);
		$processor->set_attribute('data-menagerie-picture', '1');
		if ($jpeg_srcset !== null) {
			$processor->set_attribute('srcset', $jpeg_srcset['srcset']);
			$processor->set_attribute('sizes', $jpeg_srcset['sizes']);
		} else {
			$processor->remove_attribute('srcset');
			$processor->remove_attribute('sizes');
		}
		$img = $processor->get_updated_html();

		$source = '<source type="' . esc_attr($mime) . '" srcset="' . esc_attr($srcset) . '"';
		if (is_string($sizes) && $sizes !== '') {
			$source .= ' sizes="' . esc_attr($sizes) . '"';
		}
		$source .= ' />';

		return '<picture>' . $source . $img . '</picture>';
	}

	/**
	 * Infer a registered image size from class="… size-medium …".
	 *
	 * @return string Size name.
	 */
	private function infer_size_from_img(\WP_HTML_Tag_Processor $processor): string {
		$class = $processor->get_attribute('class');
		if (! is_string($class) || $class === '') {
			return 'full';
		}
		if (! preg_match('/\bsize-([a-zA-Z0-9_-]+)\b/', $class, $matches)) {
			return 'full';
		}
		$candidate = $matches[1];
		if ($candidate === 'full' || $candidate === 'fullsize') {
			return 'full';
		}
		$registered = get_intermediate_image_sizes();
		if (in_array($candidate, $registered, true)) {
			return $candidate;
		}
		return 'full';
	}

	private function srcset_has_multiple_widths(string $srcset): bool {
		return preg_match_all('/\s\d+w\b/', $srcset) >= 2;
	}

	private function jpeg_srcset_missing_files(string $srcset): bool {
		$uploads = wp_get_upload_dir();
		if (! empty($uploads['error']) || empty($uploads['baseurl']) || empty($uploads['basedir'])) {
			return false;
		}
		foreach (explode(',', $srcset) as $candidate) {
			$url = preg_split('/\s+/', trim($candidate))[0] ?? '';
			if (! is_string($url) || $url === '' || ! str_starts_with($url, trailingslashit((string) $uploads['baseurl']))) {
				continue;
			}
			$rel  = ltrim(substr($url, strlen(untrailingslashit((string) $uploads['baseurl']))), '/');
			$file = path_join((string) $uploads['basedir'], rawurldecode($rel));
			if (! is_readable($file)) {
				return true;
			}
		}
		return false;
	}
}
