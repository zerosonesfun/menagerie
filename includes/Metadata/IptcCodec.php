<?php
/**
 * Read IPTC IIM blocks and drop location datasets.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Metadata;

if (! defined('ABSPATH')) {
	exit;
}

final class IptcCodec {
	/** @var list<int> City, sublocation, province/state, country code, country. */
	private const LOCATION_DATASETS = [ 90, 92, 95, 100, 101 ];

	/**
	 * @return list<array{name: string, value: string, gps: bool}>|null
	 */
	public static function read_app13(string $app13): ?array {
		$iptc = self::extract_iptc($app13);
		if ($iptc === null) {
			return [];
		}
		return self::read_iim($iptc);
	}

	public static function has_location(string $app13): ?bool {
		$fields = self::read_app13($app13);
		if ($fields === null) {
			return null;
		}
		foreach ($fields as $field) {
			if (! empty($field['gps'])) {
				return true;
			}
		}
		return false;
	}

	public static function strip_app13(string $app13): ?string {
		$marker = "Photoshop 3.0\0";
		if (! str_starts_with($app13, $marker)) {
			return $app13;
		}
		$pos = strlen($marker);
		$out = $marker;
		$len = strlen($app13);
		while ($pos + 12 <= $len) {
			if (substr($app13, $pos, 4) !== '8BIM') {
				return null;
			}
			$id   = unpack('n', substr($app13, $pos + 4, 2));
			$id   = is_array($id) ? (int) $id[1] : 0;
			$name_len = ord($app13[ $pos + 6 ]);
			$name_span = $name_len + 1;
			if (( $name_span % 2 ) === 1) {
				++$name_span;
			}
			$size_at = $pos + 6 + $name_span;
			if ($size_at + 4 > $len) {
				return null;
			}
			$size_u = unpack('N', substr($app13, $size_at, 4));
			$size   = is_array($size_u) ? (int) $size_u[1] : -1;
			$data_at = $size_at + 4;
			if ($size < 0 || $data_at + $size > $len) {
				return null;
			}
			$data = substr($app13, $data_at, $size);
			$pad  = ( $size % 2 ) === 1 ? 1 : 0;
			if ($id === 0x0404) {
				$stripped = self::strip_iim($data);
				if ($stripped === null) {
					return null;
				}
				$data = $stripped;
				$size = strlen($data);
				$pad  = ( $size % 2 ) === 1 ? 1 : 0;
			}
			$out .= '8BIM' . pack('n', $id) . substr($app13, $pos + 6, $name_span) . pack('N', $size) . $data;
			if ($pad === 1) {
				$out .= "\0";
			}
			$pos = $data_at + ( $size_u[1] ?? 0 ) + ( ( ( $size_u[1] ?? 0 ) % 2 ) === 1 ? 1 : 0 );
			if ($id === 0x0404) {
				// $pos already advanced using the original size above.
			}
		}
		if ($pos < $len) {
			$out .= substr($app13, $pos);
		}
		return $out;
	}

	/**
	 * @return list<array{name: string, value: string, gps: bool}>|null
	 */
	private static function read_iim(string $iptc): ?array {
		$fields = [];
		$pos    = 0;
		$len    = strlen($iptc);
		while ($pos + 5 <= $len) {
			if ($iptc[ $pos ] !== "\x1C") {
				return null;
			}
			$record  = ord($iptc[ $pos + 1 ]);
			$dataset = ord($iptc[ $pos + 2 ]);
			$size    = unpack('n', substr($iptc, $pos + 3, 2));
			$size    = is_array($size) ? (int) $size[1] : -1;
			if ($size < 0 || $pos + 5 + $size > $len) {
				return null;
			}
			$value = substr($iptc, $pos + 5, $size);
			$fields[] = [
				'name'  => self::dataset_name($record, $dataset),
				'value' => $value,
				'gps'   => $record === 2 && in_array($dataset, self::LOCATION_DATASETS, true),
			];
			$pos += 5 + $size;
		}
		if ($pos !== $len && $pos !== 0) {
			return $fields;
		}
		return $fields;
	}

	private static function strip_iim(string $iptc): ?string {
		$out = '';
		$pos = 0;
		$len = strlen($iptc);
		while ($pos + 5 <= $len) {
			if ($iptc[ $pos ] !== "\x1C") {
				return null;
			}
			$record  = ord($iptc[ $pos + 1 ]);
			$dataset = ord($iptc[ $pos + 2 ]);
			$size    = unpack('n', substr($iptc, $pos + 3, 2));
			$size    = is_array($size) ? (int) $size[1] : -1;
			if ($size < 0 || $pos + 5 + $size > $len) {
				return null;
			}
			if (! ( $record === 2 && in_array($dataset, self::LOCATION_DATASETS, true) )) {
				$out .= substr($iptc, $pos, 5 + $size);
			}
			$pos += 5 + $size;
		}
		return $out;
	}

	private static function extract_iptc(string $app13): ?string {
		$marker = "Photoshop 3.0\0";
		if (! str_starts_with($app13, $marker)) {
			return null;
		}
		$pos = strlen($marker);
		$len = strlen($app13);
		while ($pos + 12 <= $len) {
			if (substr($app13, $pos, 4) !== '8BIM') {
				return null;
			}
			$id = unpack('n', substr($app13, $pos + 4, 2));
			$id = is_array($id) ? (int) $id[1] : 0;
			$name_len = ord($app13[ $pos + 6 ]);
			$name_span = $name_len + 1;
			if (( $name_span % 2 ) === 1) {
				++$name_span;
			}
			$size_at = $pos + 6 + $name_span;
			if ($size_at + 4 > $len) {
				return null;
			}
			$size_u = unpack('N', substr($app13, $size_at, 4));
			$size   = is_array($size_u) ? (int) $size_u[1] : -1;
			$data_at = $size_at + 4;
			if ($size < 0 || $data_at + $size > $len) {
				return null;
			}
			if ($id === 0x0404) {
				return substr($app13, $data_at, $size);
			}
			$pos = $data_at + $size + ( ( $size % 2 ) === 1 ? 1 : 0 );
		}
		return null;
	}

	private static function dataset_name(int $record, int $dataset): string {
		if ($record === 2) {
			$names = [
				5   => 'ObjectName',
				25  => 'Keywords',
				80  => 'Byline',
				90  => 'City',
				92  => 'Sublocation',
				95  => 'ProvinceState',
				100 => 'CountryCode',
				101 => 'Country',
				103 => 'OriginalTransmissionReference',
				105 => 'Headline',
				116 => 'CopyrightNotice',
				120 => 'Caption',
			];
			return $names[ $dataset ] ?? ( '2:' . $dataset );
		}
		return $record . ':' . $dataset;
	}
}
