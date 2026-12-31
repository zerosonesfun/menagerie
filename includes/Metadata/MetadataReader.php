<?php
/**
 * Read EXIF, XMP, and IPTC fields from an image file.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Metadata;

if (! defined('ABSPATH')) {
	exit;
}

final class MetadataReader {
	/**
	 * @return array{
	 *   format: string,
	 *   width: int,
	 *   height: int,
	 *   readable: bool,
	 *   has_location: bool,
	 *   error: string,
	 *   exif: list<array{name: string, value: string, gps: bool}>,
	 *   xmp: list<array{name: string, value: string, gps: bool}>,
	 *   iptc: list<array{name: string, value: string, gps: bool}>
	 * }
	 */
	public function read_file(string $path): array {
		$empty = [
			'format'       => '',
			'width'        => 0,
			'height'       => 0,
			'readable'     => false,
			'has_location' => false,
			'error'        => 'File is missing or unreadable.',
			'exif'         => [],
			'xmp'          => [],
			'iptc'         => [],
		];
		if ($path === '' || ! is_readable($path)) {
			return $empty;
		}
		$bytes = file_get_contents($path);
		if (! is_string($bytes) || $bytes === '') {
			return $empty;
		}
		return $this->read_bytes($bytes, $path);
	}

	/**
	 * @return array{
	 *   format: string,
	 *   width: int,
	 *   height: int,
	 *   readable: bool,
	 *   has_location: bool,
	 *   error: string,
	 *   exif: list<array{name: string, value: string, gps: bool}>,
	 *   xmp: list<array{name: string, value: string, gps: bool}>,
	 *   iptc: list<array{name: string, value: string, gps: bool}>
	 * }
	 */
	public function read_bytes(string $bytes, string $path_for_size = ''): array {
		$info = ContainerCodec::inspect($bytes);
		$size = $path_for_size !== '' ? @getimagesize($path_for_size) : @getimagesizefromstring($bytes);
		$width  = is_array($size) ? (int) ( $size[0] ?? 0 ) : 0;
		$height = is_array($size) ? (int) ( $size[1] ?? 0 ) : 0;

		$out = [
			'format'       => (string) $info['format'],
			'width'        => $width,
			'height'       => $height,
			'readable'     => (bool) $info['readable'],
			'has_location' => false,
			'error'        => (string) $info['error'],
			'exif'         => [],
			'xmp'          => [],
			'iptc'         => [],
		];
		if (! $info['readable']) {
			return $out;
		}

		if (is_string($info['exif']) && $info['exif'] !== '') {
			$exif = ExifCodec::read($info['exif']);
			if ($exif === null) {
				$out['readable'] = false;
				$out['error']    = 'EXIF metadata could not be parsed.';
				return $out;
			}
			foreach ($exif['fields'] as $field) {
				$out['exif'][] = [
					'name'  => (string) $field['name'],
					'value' => (string) $field['value'],
					'gps'   => ! empty($field['gps']),
				];
				if (! empty($field['gps'])) {
					$out['has_location'] = true;
				}
			}
		}

		if (is_string($info['xmp']) && $info['xmp'] !== '') {
			$xmp = XmpCodec::read($info['xmp']);
			if ($xmp === null) {
				$out['readable'] = false;
				$out['error']    = 'XMP metadata could not be parsed.';
				return $out;
			}
			foreach ($xmp as $field) {
				$out['xmp'][] = $field;
				if (! empty($field['gps'])) {
					$out['has_location'] = true;
				}
			}
			if (XmpCodec::has_location($info['xmp'])) {
				$out['has_location'] = true;
			}
		}

		if (is_string($info['iptc_app13']) && $info['iptc_app13'] !== '') {
			$iptc = IptcCodec::read_app13($info['iptc_app13']);
			if ($iptc === null) {
				$out['readable'] = false;
				$out['error']    = 'IPTC metadata could not be parsed.';
				return $out;
			}
			foreach ($iptc as $field) {
				$out['iptc'][] = $field;
				if (! empty($field['gps'])) {
					$out['has_location'] = true;
				}
			}
		}

		return $out;
	}
}
