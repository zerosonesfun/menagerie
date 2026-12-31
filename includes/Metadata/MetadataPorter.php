<?php
/**
 * Copy metadata from a source image onto a converted file.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Metadata;

if (! defined('ABSPATH')) {
	exit;
}

final class MetadataPorter {
	public function __construct(
		private MetadataReader $reader
	) {
	}

	public function copy_clean(string $source_path, string $dest_path): bool {
		return $this->copy_file($source_path, $dest_path, true);
	}

	public function copy_file(string $source_path, string $dest_path, bool $strip_location): bool {
		if (! is_readable($source_path) || ! is_readable($dest_path) || ! is_writable($dest_path)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
			return false;
		}
		$source = file_get_contents($source_path);
		$dest   = file_get_contents($dest_path);
		if (! is_string($source) || ! is_string($dest) || $source === '' || $dest === '') {
			return false;
		}
		$injected = $this->copy_bytes($source, $dest, $strip_location);
		if (! is_string($injected)) {
			return false;
		}
		if ($injected !== $dest && file_put_contents($dest_path, $injected) === false) {
			return false;
		}
		return true;
	}

	public function copy_bytes(string $source, string $dest, bool $strip_location): ?string {
		$info = ContainerCodec::inspect($source);
		if (empty($info['readable'])) {
			return null;
		}

		$parts = [];
		if (is_string($info['exif']) && $info['exif'] !== '') {
			$exif = $strip_location ? ExifCodec::strip_gps($info['exif']) : $info['exif'];
			if ($exif === null) {
				return null;
			}
			$parts['exif'] = $exif;
		}
		if (is_string($info['xmp']) && $info['xmp'] !== '') {
			$xmp = $strip_location ? XmpCodec::strip_location($info['xmp']) : $info['xmp'];
			if ($xmp === null) {
				return null;
			}
			$parts['xmp'] = $xmp;
		}
		if (is_string($info['iptc_app13']) && $info['iptc_app13'] !== '') {
			$iptc = $strip_location ? IptcCodec::strip_app13($info['iptc_app13']) : $info['iptc_app13'];
			if ($iptc === null) {
				return null;
			}
			$parts['iptc_app13'] = $iptc;
		}
		if ($parts === []) {
			return $dest;
		}

		$injected = ContainerCodec::inject($dest, $parts);
		if (! is_string($injected) || $injected === '') {
			return null;
		}

		$check = $this->reader->read_bytes($injected);
		if (empty($check['readable'])) {
			return null;
		}
		if ($strip_location && ! empty($check['has_location'])) {
			return null;
		}

		$after = ContainerCodec::inspect($injected);
		if (empty($after['readable'])) {
			return null;
		}
		foreach ([ 'exif', 'xmp', 'iptc_app13' ] as $key) {
			if (! empty($parts[ $key ]) && empty($after[ $key ])) {
				return null;
			}
		}

		return $injected;
	}
}
