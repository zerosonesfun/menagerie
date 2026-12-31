<?php
/**
 * Delete existing WordPress intermediate size files so on-demand delivery can replace them.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Upload;

use Menagerie\Delivery\ThumbnailGuard;
use Menagerie\Settings\Registry;

if (! defined('ABSPATH')) {
	exit;
}

final class ThumbnailCleanup {
	/** @var list<string> */
	private const SIZE_EXTENSIONS = [ 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif' ];

	/**
	 * Uploads directory => files owned by attachments in that folder.
	 *
	 * @var array<string, array<int, list<string>>>
	 */
	private array $owner_cache = [];

	public function __construct(
		private Registry $registry
	) {
	}

	/**
	 * @return array{status: string, message: string}
	 */
	public function cleanup_attachment(int $attachment_id): array {
		if (! $this->registry->on_demand_enabled()) {
			return [
				'status'  => 'failed',
				'message' => __('On-demand image generation must be on before thumbnails can be cleaned up.', 'menagerie'),
			];
		}

		if ($attachment_id <= 0 || ! wp_attachment_is_image($attachment_id)) {
			return [
				'status'  => 'skipped',
				'message' => __('Not an image attachment.', 'menagerie'),
			];
		}

		$mime = (string) get_post_mime_type($attachment_id);
		if (in_array($mime, [ 'image/gif', 'image/svg+xml' ], true)) {
			return [
				'status'  => 'skipped',
				'message' => __('GIF and SVG files are left alone.', 'menagerie'),
			];
		}

		$attached = get_attached_file($attachment_id, true);
		if (! is_string($attached) || $attached === '') {
			return [
				'status'  => 'failed',
				'message' => __('File is missing or unreadable.', 'menagerie'),
			];
		}

		$uploads = wp_get_upload_dir();
		if (! empty($uploads['error']) || empty($uploads['basedir'])) {
			return [
				'status'  => 'failed',
				'message' => __('Uploads folder is not available.', 'menagerie'),
			];
		}

		$basedir = wp_normalize_path((string) $uploads['basedir']);
		if (! $this->path_is_inside($attached, $basedir)) {
			return [
				'status'  => 'failed',
				'message' => __('Attachment file is outside the uploads folder.', 'menagerie'),
			];
		}

		$metadata = wp_get_attachment_metadata($attachment_id);
		if (! is_array($metadata)) {
			$metadata = [];
		}

		$had_sizes      = ! empty($metadata['sizes']) && is_array($metadata['sizes']);
		$had_jpeg_sizes = $this->has_jpeg_sizes_meta($attachment_id);
		$protected      = $this->protected_paths($attachment_id, $attached, $metadata, $basedir);
		$deleted        = 0;
		$failed         = 0;

		if ($had_sizes) {
			$dir = dirname($attached);
			foreach ($metadata['sizes'] as $info) {
				if (! is_array($info) || empty($info['file']) || ! is_string($info['file'])) {
					continue;
				}
				$path   = path_join($dir, wp_basename($info['file']));
				$result = $this->delete_upload_file($path, $basedir, $protected);
				if ($result === 'deleted') {
					++$deleted;
				} elseif ($result === 'failed') {
					++$failed;
				}
			}
		}

		foreach ($this->leftover_size_files($attached, $metadata) as $path) {
			$result = $this->delete_upload_file($path, $basedir, $protected);
			if ($result === 'deleted') {
				++$deleted;
			} elseif ($result === 'failed') {
				++$failed;
			}
		}

		foreach ($this->sized_companion_files($attachment_id, $attached, $basedir) as $path) {
			$result = $this->delete_upload_file($path, $basedir, $protected);
			if ($result === 'deleted') {
				++$deleted;
			} elseif ($result === 'failed') {
				++$failed;
			}
		}

		if ($failed > 0) {
			return [
				'status'  => 'failed',
				'message' => __('Some thumbnail files could not be deleted.', 'menagerie'),
			];
		}

		if ($had_jpeg_sizes) {
			delete_post_meta($attachment_id, MetaKeys::JPEG_SIZES);
		}

		if ($had_sizes) {
			unset($metadata['sizes']);
			wp_update_attachment_metadata($attachment_id, $metadata);
		}
		delete_post_meta($attachment_id, ThumbnailGuard::KEEP_SIZES_META);

		if ($deleted < 1 && ! $had_sizes && ! $had_jpeg_sizes) {
			return [
				'status'  => 'skipped',
				'message' => __('No thumbnail files to remove.', 'menagerie'),
			];
		}

		return [
			'status'  => 'cleaned',
			'message' => __('Thumbnails removed.', 'menagerie'),
		];
	}

	/**
	 * @param array<string, mixed> $metadata
	 * @return list<string>
	 */
	private function protected_paths(int $attachment_id, string $attached, array $metadata, string $basedir): array {
		$paths = [ wp_normalize_path($attached) ];

		if (! empty($metadata['original_image']) && is_string($metadata['original_image'])) {
			$paths[] = wp_normalize_path(path_join(dirname($attached), wp_basename($metadata['original_image'])));
		}

		$relative = get_post_meta($attachment_id, MetaKeys::JPEG_RELATIVE, true);
		if (is_string($relative) && $relative !== '') {
			$paths[] = wp_normalize_path(path_join($basedir, ltrim(str_replace('\\', '/', $relative), '/')));
		}

		$dir = dirname($attached);
		foreach ($this->owners_in_directory($dir, $basedir) as $other_id => $owned) {
			if ((int) $other_id === $attachment_id) {
				continue;
			}
			foreach ($owned as $path) {
				$paths[] = $path;
			}
		}

		$out = [];
		foreach ($paths as $path) {
			$out[] = $this->normalize_existing_or_missing($path);
		}
		return array_values(array_unique($out));
	}

	/**
	 * @param array<string, mixed> $metadata
	 * @return list<string>
	 */
	private function owned_paths(int $attachment_id, string $attached, array $metadata, string $basedir): array {
		$paths = [ wp_normalize_path($attached) ];

		if (! empty($metadata['original_image']) && is_string($metadata['original_image'])) {
			$paths[] = wp_normalize_path(path_join(dirname($attached), wp_basename($metadata['original_image'])));
		}

		if (! empty($metadata['sizes']) && is_array($metadata['sizes'])) {
			$dir = dirname($attached);
			foreach ($metadata['sizes'] as $info) {
				if (! is_array($info) || empty($info['file']) || ! is_string($info['file'])) {
					continue;
				}
				$paths[] = wp_normalize_path(path_join($dir, wp_basename($info['file'])));
			}
		}

		$relative = get_post_meta($attachment_id, MetaKeys::JPEG_RELATIVE, true);
		if (is_string($relative) && $relative !== '') {
			$paths[] = wp_normalize_path(path_join($basedir, ltrim(str_replace('\\', '/', $relative), '/')));
		}

		$sizes_raw = get_post_meta($attachment_id, MetaKeys::JPEG_SIZES, true);
		foreach ($this->jpeg_size_relatives($sizes_raw) as $relative) {
			$paths[] = wp_normalize_path(path_join($basedir, $relative));
		}

		return $paths;
	}

	/**
	 * @return array<int, list<string>>
	 */
	private function owners_in_directory(string $dir, string $basedir): array {
		$dir_norm = $this->normalize_existing_or_missing($dir);
		if (isset($this->owner_cache[ $dir_norm ])) {
			return $this->owner_cache[ $dir_norm ];
		}

		$relative_dir = $this->relative_uploads_dir($dir, $basedir);
		$owners       = [];
		if ($relative_dir === null) {
			$this->owner_cache[ $dir_norm ] = $owners;
			return $owners;
		}

		global $wpdb;
		$like = $relative_dir === '' ? '%' : $wpdb->esc_like(trailingslashit($relative_dir)) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s",
				$like
			)
		);
		if (! is_array($ids)) {
			$ids = [];
		}

		foreach ($ids as $id) {
			$other_id = (int) $id;
			if ($other_id <= 0) {
				continue;
			}
			$other_file = get_attached_file($other_id, true);
			if (! is_string($other_file) || $other_file === '') {
				continue;
			}
			if ($this->normalize_existing_or_missing(dirname($other_file)) !== $dir_norm) {
				continue;
			}
			$other_meta = wp_get_attachment_metadata($other_id);
			if (! is_array($other_meta)) {
				$other_meta = [];
			}
			$owned = [];
			foreach ($this->owned_paths($other_id, $other_file, $other_meta, $basedir) as $path) {
				$owned[] = $this->normalize_existing_or_missing($path);
			}
			$owners[ $other_id ] = array_values(array_unique($owned));
		}

		$this->owner_cache[ $dir_norm ] = $owners;
		return $owners;
	}

	/**
	 * @param array<string, mixed> $metadata
	 * @return list<string>
	 */
	private function leftover_size_files(string $attached, array $metadata): array {
		$paths = $this->glob_size_files($attached);
		if (! empty($metadata['original_image']) && is_string($metadata['original_image'])) {
			$original = path_join(dirname($attached), wp_basename($metadata['original_image']));
			$paths    = array_merge($paths, $this->glob_size_files($original));
		}
		return array_values(array_unique($paths));
	}

	/**
	 * @return list<string>
	 */
	private function glob_size_files(string $file): array {
		$dir  = dirname($file);
		$base = $this->file_stem($file);
		if ($base === '' || ! is_dir($dir)) {
			return [];
		}

		$out = [];
		foreach (self::SIZE_EXTENSIONS as $ext) {
			$matches = glob($dir . '/' . $this->glob_escape($base) . '-[0-9]*x[0-9]*.' . $ext);
			if (! is_array($matches)) {
				continue;
			}
			$pattern = '/^' . preg_quote($base, '/') . '-\d+x\d+\.' . preg_quote($ext, '/') . '$/i';
			foreach ($matches as $path) {
				if (! is_string($path) || ! is_file($path)) {
					continue;
				}
				if (preg_match($pattern, wp_basename($path)) === 1) {
					$out[] = $path;
				}
			}
		}
		return $out;
	}

	/**
	 * @return list<string>
	 */
	private function sized_companion_files(int $attachment_id, string $attached, string $basedir): array {
		$paths = [];
		$raw   = get_post_meta($attachment_id, MetaKeys::JPEG_SIZES, true);
		foreach ($this->jpeg_size_relatives($raw) as $relative) {
			$paths[] = path_join($basedir, $relative);
		}

		$dir  = dirname($attached);
		$stem = $this->file_stem($attached);
		if ($stem !== '' && is_dir($dir)) {
			$matches = glob($dir . '/' . $this->glob_escape($stem) . '-menagerie-fb-*.jpg');
			if (is_array($matches)) {
				$pattern = '/^' . preg_quote($stem, '/') . '-menagerie-fb-[a-zA-Z0-9_-]+\.jpg$/';
				foreach ($matches as $path) {
					if (! is_string($path) || ! is_file($path)) {
						continue;
					}
					if (preg_match($pattern, wp_basename($path)) === 1 && $this->path_is_inside($path, $basedir)) {
						$paths[] = $path;
					}
				}
			}
		}

		return array_values(array_unique($paths));
	}

	/**
	 * @param mixed $raw Meta value.
	 * @return list<string>
	 */
	private function jpeg_size_relatives($raw): array {
		if (is_string($raw) && $raw !== '') {
			$decoded = json_decode($raw, true);
			$raw     = is_array($decoded) ? $decoded : [];
		}
		if (! is_array($raw)) {
			return [];
		}
		$out = [];
		foreach ($raw as $relative) {
			if (! is_string($relative) || $relative === '') {
				continue;
			}
			$relative = ltrim(str_replace('\\', '/', $relative), '/');
			if ($relative === '' || str_contains($relative, '..') || str_contains($relative, "\0")) {
				continue;
			}
			$out[] = $relative;
		}
		return $out;
	}

	/**
	 * @param list<string> $protected
	 * @return 'deleted'|'missing'|'failed'
	 */
	private function delete_upload_file(string $path, string $basedir, array $protected): string {
		$path = wp_normalize_path($path);
		if ($path === '' || ! $this->path_is_inside($path, $basedir)) {
			return 'failed';
		}

		$normalized = $this->normalize_existing_or_missing($path);
		if (in_array($normalized, $protected, true) || in_array($path, $protected, true)) {
			return 'missing';
		}

		if (! is_file($path)) {
			return 'missing';
		}

		wp_delete_file($path);

		return is_file($path) ? 'failed' : 'deleted';
	}

	private function has_jpeg_sizes_meta(int $attachment_id): bool {
		$raw = get_post_meta($attachment_id, MetaKeys::JPEG_SIZES, true);
		if (is_string($raw) && $raw !== '') {
			return true;
		}
		return is_array($raw) && $raw !== [];
	}

	private function path_is_inside(string $path, string $basedir): bool {
		$path_norm = $this->normalize_existing_or_missing($path);
		$base_norm = $this->normalize_existing_or_missing($basedir);
		if ($path_norm === '' || $base_norm === '') {
			return false;
		}
		$prefix = trailingslashit($base_norm);
		return $path_norm !== $base_norm && str_starts_with($path_norm, $prefix);
	}

	private function normalize_existing_or_missing(string $path): string {
		$path = wp_normalize_path($path);
		$real = realpath($path);
		if ($real !== false) {
			return wp_normalize_path($real);
		}
		$parent = realpath(dirname($path));
		if ($parent !== false) {
			return wp_normalize_path(trailingslashit($parent) . wp_basename($path));
		}
		return $path;
	}

	private function relative_uploads_dir(string $dir, string $basedir): ?string {
		$dir_norm  = $this->normalize_existing_or_missing($dir);
		$base_norm = $this->normalize_existing_or_missing($basedir);
		if ($dir_norm === $base_norm) {
			return '';
		}
		$prefix = trailingslashit($base_norm);
		if (! str_starts_with($dir_norm, $prefix)) {
			return null;
		}
		return ltrim(substr($dir_norm, strlen($prefix)), '/');
	}

	private function file_stem(string $path): string {
		$base = pathinfo($path, PATHINFO_FILENAME);
		return is_string($base) ? $base : '';
	}

	private function glob_escape(string $value): string {
		return str_replace(
			[ '\\', '*', '?', '[', ']' ],
			[ '\\\\', '\\*', '\\?', '\\[', '\\]' ],
			$value
		);
	}
}
