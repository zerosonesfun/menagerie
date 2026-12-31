<?php
/**
 * Resize and encode a derivative with WordPress image editors (GD or Imagick).
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Delivery;

use Menagerie\Upload\ImageEncoder;
use Menagerie\Upload\OutputFormat;

if (! defined('ABSPATH')) {
	exit;
}

final class DerivativeGenerator {
	public const MAX_EDGE = 4096;

	public const MAX_PIXELS = 40000000;

	public function __construct(
		private ImageEncoder $encoder,
		private \Menagerie\Upload\GpsPrivacy $privacy
	) {
	}

	public function can_encode(string $format): bool {
		$mime = match ($format) {
			'jpg', 'jpeg' => 'image/jpeg',
			'png' => 'image/png',
			'webp' => 'image/webp',
			'avif' => 'image/avif',
			default => '',
		};
		if ($mime === '') {
			return false;
		}
		return $this->encoder->supports_output_mime($mime);
	}

	/**
	 * @param array<string, mixed> $source
	 * @return array{width: int, height: int}|null
	 */
	public function target_dimensions(array $source, int $width, int $height, bool $crop): ?array {
		$src_w = (int) ($source['width'] ?? 0);
		$src_h = (int) ($source['height'] ?? 0);
		if ($src_w < 1 || $src_h < 1) {
			return null;
		}
		if ($src_w * $src_h > self::MAX_PIXELS) {
			return null;
		}

		$width  = max(0, min(self::MAX_EDGE, $width));
		$height = max(0, min(self::MAX_EDGE, $height));

		if ($width < 1 && $height < 1) {
			return null;
		}

		if ($crop) {
			if ($width < 1 || $height < 1) {
				return null;
			}
			// Do not upscale a crop past the source box.
			$width  = min($width, $src_w);
			$height = min($height, $src_h);
			return [
				'width'  => $width,
				'height' => $height,
			];
		}

		if ($width < 1) {
			$width = (int) max(1, round($src_w * ($height / $src_h)));
		}
		if ($height < 1) {
			$height = (int) max(1, round($src_h * ($width / $src_w)));
		}

		$scale = min($width / $src_w, $height / $src_h, 1.0);
		return [
			'width'  => max(1, (int) round($src_w * $scale)),
			'height' => max(1, (int) round($src_h * $scale)),
		];
	}

	/**
	 * @param array<string, mixed> $source
	 */
	public function encode_to_bytes(array $source, int $width, int $height, bool $crop, string $format, int $quality): ?string {
		$path = isset($source['path']) ? (string) $source['path'] : '';
		if ($path === '' || ! is_readable($path)) {
			return null;
		}
		if (! $this->can_encode($format)) {
			return null;
		}

		$dims = $this->target_dimensions($source, $width, $height, $crop);
		if ($dims === null) {
			return null;
		}

		$mime = match ($format) {
			'jpg', 'jpeg' => 'image/jpeg',
			'png' => 'image/png',
			'webp' => 'image/webp',
			'avif' => 'image/avif',
			default => '',
		};
		if ($mime === '') {
			return null;
		}

		if (function_exists('wp_raise_memory_limit')) {
			wp_raise_memory_limit('image');
		}

		OutputFormat::suspend();
		try {
			$editor = wp_get_image_editor($path);
			if (is_wp_error($editor)) {
				return null;
			}
			if (! $editor->supports_mime_type($mime)) {
				return null;
			}
			if (method_exists($editor, 'maybe_exif_rotate')) {
				$editor->maybe_exif_rotate();
			}
			$editor->set_quality(min(100, max(1, $quality)));

			$resized = $editor->resize($dims['width'], $dims['height'], $crop);
			if (is_wp_error($resized)) {
				return null;
			}

			// wp_tempnam() lives in wp-admin and is not loaded on front-end image requests.
			$tmp = tempnam(sys_get_temp_dir(), 'menagerie-deriv');
			if (! is_string($tmp) || $tmp === '') {
				return null;
			}
			$saved = $editor->save($tmp, $mime);
			if (is_wp_error($saved)) {
				wp_delete_file($tmp);
				return null;
			}
			$out = isset($saved['path']) ? (string) $saved['path'] : $tmp;
			$bytes = is_readable($out) ? file_get_contents($out) : false;
			if ($out !== $tmp && is_file($out)) {
				wp_delete_file($out);
			}
			if (is_file($tmp)) {
				wp_delete_file($tmp);
			}
			if (! is_string($bytes) || $bytes === '') {
				return null;
			}
			return $this->privacy->process_bytes($bytes);
		} catch (\Throwable $e) {
			return null;
		} finally {
			OutputFormat::resume();
		}
	}
}
