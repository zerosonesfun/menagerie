<?php
/**
 * Remove GPS and location metadata from image bytes, then verify the result.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Metadata;

if (! defined('ABSPATH')) {
	exit;
}

final class GpsStripper {
	public function __construct(
		private MetadataReader $reader
	) {
	}

	/**
	 * @return array{status: 'clean'|'failed'|'unverified', bytes: string, error: string}
	 */
	public function strip_bytes(string $bytes): array {
		$before = $this->reader->read_bytes($bytes);
		if (! empty($before['readable']) && empty($before['has_location'])) {
			return [
				'status' => 'clean',
				'bytes'  => $bytes,
				'error'  => '',
			];
		}

		if (empty($before['readable'])) {
			$reencoded = $this->reencode_clean($bytes);
			if ($reencoded !== null) {
				return [
					'status' => 'clean',
					'bytes'  => $reencoded,
					'error'  => '',
				];
			}
			return [
				'status' => 'unverified',
				'bytes'  => $bytes,
				'error'  => $before['error'] !== '' ? $before['error'] : 'Image metadata could not be read.',
			];
		}

		$info = ContainerCodec::inspect($bytes);
		$parts = [];

		if (is_string($info['exif']) && $info['exif'] !== '') {
			$stripped = ExifCodec::strip_gps($info['exif']);
			if ($stripped === null) {
				return $this->reencode_or_fail($bytes, 'failed', 'EXIF GPS data could not be removed.');
			}
			$parts['exif'] = $stripped;
		}

		if (is_string($info['xmp']) && $info['xmp'] !== '') {
			$stripped = XmpCodec::strip_location($info['xmp']);
			if ($stripped === null) {
				return $this->reencode_or_fail($bytes, 'failed', 'XMP location data could not be removed.');
			}
			$parts['xmp'] = $stripped;
		}

		if (is_string($info['iptc_app13']) && $info['iptc_app13'] !== '') {
			$stripped = IptcCodec::strip_app13($info['iptc_app13']);
			if ($stripped === null) {
				return $this->reencode_or_fail($bytes, 'failed', 'IPTC location data could not be removed.');
			}
			$parts['iptc_app13'] = $stripped;
		}

		$rewritten = ContainerCodec::replace($bytes, $parts);
		if (! is_string($rewritten) || $rewritten === '') {
			$reencoded = $this->reencode_clean($bytes);
			if ($reencoded !== null) {
				return [
					'status' => 'clean',
					'bytes'  => $reencoded,
					'error'  => '',
				];
			}
			return [
				'status' => 'failed',
				'bytes'  => $bytes,
				'error'  => 'The image container could not be rewritten.',
			];
		}

		$after = $this->reader->read_bytes($rewritten);
		if (empty($after['readable']) || ! empty($after['has_location'])) {
			$reencoded = $this->reencode_clean($bytes);
			if ($reencoded !== null) {
				return [
					'status' => 'clean',
					'bytes'  => $reencoded,
					'error'  => '',
				];
			}
			return [
				'status' => empty($after['readable']) ? 'unverified' : 'failed',
				'bytes'  => $bytes,
				'error'  => empty($after['readable']) ? 'The rewritten image could not be verified.' : 'Location metadata is still present after rewriting.',
			];
		}

		return [
			'status' => 'clean',
			'bytes'  => $rewritten,
			'error'  => '',
		];
	}

	/**
	 * @return array{status: 'clean'|'failed'|'unverified', error: string}
	 */
	public function strip_file(string $path): array {
		if ($path === '' || ! is_readable($path) || ! is_writable($path)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
			return [
				'status' => 'unverified',
				'error'  => 'Image file is not writable.',
			];
		}
		$bytes = file_get_contents($path);
		if (! is_string($bytes) || $bytes === '') {
			return [
				'status' => 'unverified',
				'error'  => 'Image file could not be read.',
			];
		}
		$result = $this->strip_bytes($bytes);
		if ($result['status'] !== 'clean') {
			return [
				'status' => $result['status'],
				'error'  => $result['error'],
			];
		}
		if ($result['bytes'] !== $bytes) {
			$tmp = $path . '.menagerie-gps';
			if (file_put_contents($tmp, $result['bytes']) === false) {
				wp_delete_file($tmp);
				return [
					'status' => 'failed',
					'error'  => 'Cleaned image could not be written.',
				];
			}
			if (! @rename($tmp, $path)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
				wp_delete_file($tmp);
				return [
					'status' => 'failed',
					'error'  => 'Cleaned image could not replace the original write.',
				];
			}
		}
		return [
			'status' => 'clean',
			'error'  => '',
		];
	}

	/**
	 * @return array{status: 'clean'|'failed'|'unverified', bytes: string, error: string}
	 */
	private function reencode_or_fail(string $bytes, string $status, string $error): array {
		$reencoded = $this->reencode_clean($bytes);
		if ($reencoded !== null) {
			return [
				'status' => 'clean',
				'bytes'  => $reencoded,
				'error'  => '',
			];
		}
		return [
			'status' => $status,
			'bytes'  => $bytes,
			'error'  => $error,
		];
	}

	/**
	 * Last resort when metadata surgery cannot be verified: re-encode the pixels.
	 * This drops metadata, including copyright, only when a cleaner rewrite failed.
	 */
	private function reencode_clean(string $bytes): ?string {
		$format = ContainerCodec::detect($bytes);
		$mime   = match ($format) {
			'jpeg' => 'image/jpeg',
			'png' => 'image/png',
			'webp' => 'image/webp',
			'avif' => 'image/avif',
			default => '',
		};
		if ($mime === '' || ! function_exists('wp_get_image_editor')) {
			return null;
		}

		$tmp_in = tempnam(sys_get_temp_dir(), 'menagerie-gps-in');
		$tmp_out = tempnam(sys_get_temp_dir(), 'menagerie-gps-out');
		if (! is_string($tmp_in) || ! is_string($tmp_out)) {
			return null;
		}
		file_put_contents($tmp_in, $bytes);
		$editor = wp_get_image_editor($tmp_in);
		if (is_wp_error($editor) || ! $editor->supports_mime_type($mime)) {
			wp_delete_file($tmp_in);
			wp_delete_file($tmp_out);
			return null;
		}
		if (method_exists($editor, 'maybe_exif_rotate')) {
			$editor->maybe_exif_rotate();
		}
		$saved = $editor->save($tmp_out, $mime);
		wp_delete_file($tmp_in);
		if (is_wp_error($saved)) {
			wp_delete_file($tmp_out);
			return null;
		}
		$out_path = isset($saved['path']) ? (string) $saved['path'] : $tmp_out;
		$encoded  = is_readable($out_path) ? file_get_contents($out_path) : false;
		if ($out_path !== $tmp_out && is_file($out_path)) {
			wp_delete_file($out_path);
		}
		if (is_file($tmp_out)) {
			wp_delete_file($tmp_out);
		}
		if (! is_string($encoded) || $encoded === '') {
			return null;
		}
		$check = $this->reader->read_bytes($encoded);
		if (empty($check['readable']) || ! empty($check['has_location'])) {
			return null;
		}
		return $encoded;
	}
}
