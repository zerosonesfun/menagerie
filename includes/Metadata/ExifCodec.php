<?php
/**
 * Parse and rewrite TIFF/EXIF blocks, dropping the GPS IFD only.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Metadata;

if (! defined('ABSPATH')) {
	exit;
}

final class ExifCodec {
	private const GPS_IFD = 0x8825;

	private const EXIF_IFD = 0x8769;

	private const INTEROP_IFD = 0xA005;

	/** @var array<int, int> */
	private const TYPE_SIZE = [
		1  => 1,
		2  => 1,
		3  => 2,
		4  => 4,
		5  => 8,
		6  => 1,
		7  => 1,
		8  => 2,
		9  => 4,
		10 => 8,
		11 => 4,
		12 => 8,
	];

	/**
	 * @return array{endian: string, fields: list<array{tag: int, name: string, value: string, gps: bool}>}|null
	 */
	public static function read(string $tiff): ?array {
		$parsed = self::parse($tiff);
		if ($parsed === null) {
			return null;
		}

		$fields = [];
		foreach ($parsed['ifds'] as $ifd_name => $entries) {
			foreach ($entries as $entry) {
				$gps = $ifd_name === 'gps' || (int) $entry['tag'] === self::GPS_IFD || self::is_gps_tag((int) $entry['tag']);
				$fields[] = [
					'tag'   => (int) $entry['tag'],
					'name'  => self::tag_name((int) $entry['tag'], $ifd_name === 'gps'),
					'value' => self::format_value($tiff, $parsed['endian'], $entry),
					'gps'   => $gps,
				];
			}
		}

		return [
			'endian' => $parsed['endian'],
			'fields' => $fields,
		];
	}

	public static function has_gps(string $tiff): ?bool {
		$parsed = self::parse($tiff);
		if ($parsed === null) {
			return null;
		}
		if (! empty($parsed['ifds']['gps'])) {
			return true;
		}
		foreach ($parsed['ifds'] as $entries) {
			foreach ($entries as $entry) {
				if ((int) $entry['tag'] === self::GPS_IFD || self::is_gps_tag((int) $entry['tag'])) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Remove the GPS IFD and GPS pointer. Other tags, including orientation and copyright, stay.
	 *
	 * @return string|null Rewritten TIFF, original TIFF when already clean, or null when unreadable.
	 */
	public static function strip_gps(string $tiff): ?string {
		$parsed = self::parse($tiff);
		if ($parsed === null) {
			return null;
		}
		$has = self::has_gps($tiff);
		if ($has === null) {
			return null;
		}
		if ($has === false) {
			return $tiff;
		}

		$ifd0 = self::without_gps_pointer($parsed['ifds']['ifd0'] ?? []);
		$exif = $parsed['ifds']['exif'] ?? [];
		$interop = $parsed['ifds']['interop'] ?? [];
		$ifd1 = self::without_gps_pointer($parsed['ifds']['ifd1'] ?? []);

		return self::build($parsed['endian'], $ifd0, $exif, $interop, $ifd1, $tiff, $parsed);
	}

	/**
	 * @return array{
	 *   endian: string,
	 *   ifds: array<string, list<array{tag: int, type: int, count: int, value: string, data_offset: int}>>,
	 *   raw: array<string, list<array{tag: int, type: int, count: int, value: string, data_offset: int}>>
	 * }|null
	 */
	private static function parse(string $tiff): ?array {
		$len = strlen($tiff);
		if ($len < 8) {
			return null;
		}
		$bom = substr($tiff, 0, 2);
		if ($bom === 'II') {
			$endian = 'little';
		} elseif ($bom === 'MM') {
			$endian = 'big';
		} else {
			return null;
		}
		if (self::u16($tiff, 2, $endian) !== 42) {
			return null;
		}
		$ifd0_off = self::u32($tiff, 4, $endian);
		$ifd0     = self::read_ifd($tiff, $ifd0_off, $endian);
		if ($ifd0 === null) {
			return null;
		}

		$ifds = [
			'ifd0' => $ifd0['entries'],
		];
		$exif_off = self::pointer_offset($ifd0['entries'], self::EXIF_IFD, $endian);
		if ($exif_off !== null) {
			$exif = self::read_ifd($tiff, $exif_off, $endian);
			if ($exif === null) {
				return null;
			}
			$ifds['exif'] = $exif['entries'];
			$interop_off  = self::pointer_offset($exif['entries'], self::INTEROP_IFD, $endian);
			if ($interop_off !== null) {
				$interop = self::read_ifd($tiff, $interop_off, $endian);
				if ($interop === null) {
					return null;
				}
				$ifds['interop'] = $interop['entries'];
			}
		}

		$gps_off = self::pointer_offset($ifd0['entries'], self::GPS_IFD, $endian);
		if ($gps_off !== null) {
			$gps = self::read_ifd($tiff, $gps_off, $endian);
			if ($gps === null) {
				return null;
			}
			$ifds['gps'] = $gps['entries'];
		}

		if ($ifd0['next'] > 0) {
			$ifd1 = self::read_ifd($tiff, $ifd0['next'], $endian);
			if ($ifd1 === null) {
				return null;
			}
			$ifds['ifd1'] = $ifd1['entries'];
		}

		return [
			'endian' => $endian,
			'ifds'   => $ifds,
			'raw'    => $ifds,
		];
	}

	/**
	 * @return array{entries: list<array{tag: int, type: int, count: int, value: string, data_offset: int}>, next: int}|null
	 */
	private static function read_ifd(string $tiff, int $offset, string $endian): ?array {
		$len = strlen($tiff);
		if ($offset < 8 || $offset + 2 > $len) {
			return null;
		}
		$count = self::u16($tiff, $offset, $endian);
		if ($count > 512 || $offset + 2 + ( $count * 12 ) + 4 > $len) {
			return null;
		}
		$entries = [];
		for ($i = 0; $i < $count; $i++) {
			$base  = $offset + 2 + ( $i * 12 );
			$tag   = self::u16($tiff, $base, $endian);
			$type  = self::u16($tiff, $base + 2, $endian);
			$n     = self::u32($tiff, $base + 4, $endian);
			$size  = ( self::TYPE_SIZE[ $type ] ?? 0 ) * $n;
			if ($size < 0 || $n > 100000) {
				return null;
			}
			if ($size <= 4) {
				$value  = substr($tiff, $base + 8, 4);
				$data_off = $base + 8;
			} else {
				$data_off = self::u32($tiff, $base + 8, $endian);
				if ($data_off < 0 || $data_off + $size > $len) {
					return null;
				}
				$value = substr($tiff, $data_off, $size);
			}
			$entries[] = [
				'tag'         => $tag,
				'type'        => $type,
				'count'       => $n,
				'value'       => $value,
				'data_offset' => $data_off,
			];
		}
		$next = self::u32($tiff, $offset + 2 + ( $count * 12 ), $endian);
		return [
			'entries' => $entries,
			'next'    => $next,
		];
	}

	/**
	 * @param list<array{tag: int, type: int, count: int, value: string, data_offset: int}> $entries
	 */
	private static function pointer_offset(array $entries, int $tag, string $endian): ?int {
		foreach ($entries as $entry) {
			if ((int) $entry['tag'] !== $tag) {
				continue;
			}
			if ((int) $entry['type'] === 4 || (int) $entry['type'] === 13) {
				return self::u32($entry['value'], 0, $endian);
			}
			if ((int) $entry['type'] === 3) {
				return self::u16($entry['value'], 0, $endian);
			}
		}
		return null;
	}

	/**
	 * @param list<array{tag: int, type: int, count: int, value: string, data_offset: int}> $entries
	 * @return list<array{tag: int, type: int, count: int, value: string, data_offset: int}>
	 */
	private static function without_gps_pointer(array $entries): array {
		$out = [];
		foreach ($entries as $entry) {
			if ((int) $entry['tag'] === self::GPS_IFD || self::is_gps_tag((int) $entry['tag'])) {
				continue;
			}
			$out[] = $entry;
		}
		return $out;
	}

	/**
	 * @param list<array{tag: int, type: int, count: int, value: string, data_offset: int}> $ifd0
	 * @param list<array{tag: int, type: int, count: int, value: string, data_offset: int}> $exif
	 * @param list<array{tag: int, type: int, count: int, value: string, data_offset: int}> $interop
	 * @param list<array{tag: int, type: int, count: int, value: string, data_offset: int}> $ifd1
	 * @param array<string, mixed> $parsed
	 */
	private static function build(string $endian, array $ifd0, array $exif, array $interop, array $ifd1, string $original, array $parsed): ?string {
		unset($parsed);
		$blobs = '';
		$ifd0_count = count($ifd0) + ( $exif !== [] ? 1 : 0 );
		$header     = 8;
		$ifd0_size  = 2 + ( $ifd0_count * 12 ) + 4;
		$exif_count = count($exif) + ( $interop !== [] ? 1 : 0 );
		$exif_size  = $exif !== [] ? 2 + ( $exif_count * 12 ) + 4 : 0;
		$interop_size = $interop !== [] ? 2 + ( count($interop) * 12 ) + 4 : 0;
		$ifd1_size  = $ifd1 !== [] ? 2 + ( count($ifd1) * 12 ) + 4 : 0;

		$ifd0_off    = $header;
		$exif_off    = $ifd0_off + $ifd0_size;
		$interop_off = $exif_off + $exif_size;
		$ifd1_off    = $interop_off + $interop_size;
		$data_off    = $ifd1_off + $ifd1_size;

		$out = ( $endian === 'little' ? 'II' : 'MM' ) . self::pack16(42, $endian) . self::pack32($ifd0_off, $endian);

		$exif_entries = $exif;
		if ($interop !== []) {
			$exif_entries[] = [
				'tag'         => self::INTEROP_IFD,
				'type'        => 4,
				'count'       => 1,
				'value'       => self::pack32($interop_off, $endian),
				'data_offset' => 0,
			];
		}
		$ifd0_entries = $ifd0;
		if ($exif !== [] || $interop !== []) {
			$ifd0_entries[] = [
				'tag'         => self::EXIF_IFD,
				'type'        => 4,
				'count'       => 1,
				'value'       => self::pack32($exif_off, $endian),
				'data_offset' => 0,
			];
		}

		$out .= self::write_ifd($ifd0_entries, $ifd1 !== [] ? $ifd1_off : 0, $endian, $data_off, $blobs);
		if ($exif_entries !== []) {
			$out .= self::write_ifd($exif_entries, 0, $endian, $data_off, $blobs);
		}
		if ($interop !== []) {
			$out .= self::write_ifd($interop, 0, $endian, $data_off, $blobs);
		}
		if ($ifd1 !== []) {
			$thumb = self::thumbnail_bytes($original, $ifd1, $endian);
			$out  .= self::write_ifd(self::replace_thumbnail_tags($ifd1, $endian, $data_off + strlen($blobs), $thumb), 0, $endian, $data_off, $blobs);
			if ($thumb !== '') {
				$blobs .= $thumb;
			}
		}
		$out .= $blobs;
		return $out;
	}

	/**
	 * @param list<array{tag: int, type: int, count: int, value: string, data_offset: int}> $entries
	 */
	private static function write_ifd(array $entries, int $next, string $endian, int &$data_off, string &$blobs): string {
		usort(
			$entries,
			static function (array $a, array $b): int {
				return $a['tag'] <=> $b['tag'];
			}
		);
		$out = self::pack16(count($entries), $endian);
		foreach ($entries as $entry) {
			$size = ( self::TYPE_SIZE[ (int) $entry['type'] ] ?? 1 ) * (int) $entry['count'];
			$raw  = (string) $entry['value'];
			if ($size < 4) {
				$raw = str_pad(substr($raw, 0, max(0, $size)), 4, "\0");
			} elseif ($size === 4) {
				$raw = str_pad(substr($raw, 0, 4), 4, "\0");
			}
			$out .= self::pack16((int) $entry['tag'], $endian);
			$out .= self::pack16((int) $entry['type'], $endian);
			$out .= self::pack32((int) $entry['count'], $endian);
			if ($size <= 4) {
				$out .= substr(str_pad($raw, 4, "\0"), 0, 4);
			} else {
				$out .= self::pack32($data_off, $endian);
				$blobs .= substr($raw, 0, $size);
				$data_off += $size;
				if (( $size % 2 ) === 1) {
					$blobs .= "\0";
					++$data_off;
				}
			}
		}
		$out .= self::pack32($next, $endian);
		return $out;
	}

	/**
	 * @param list<array{tag: int, type: int, count: int, value: string, data_offset: int}> $ifd1
	 */
	private static function thumbnail_bytes(string $tiff, array $ifd1, string $endian): string {
		$off = null;
		$len = null;
		foreach ($ifd1 as $entry) {
			if ((int) $entry['tag'] === 0x0201) {
				$off = self::u32($entry['value'], 0, $endian);
			}
			if ((int) $entry['tag'] === 0x0202) {
				$len = self::u32($entry['value'], 0, $endian);
			}
		}
		if ($off === null || $len === null || $len < 1 || $off + $len > strlen($tiff)) {
			return '';
		}
		return substr($tiff, $off, $len);
	}

	/**
	 * @param list<array{tag: int, type: int, count: int, value: string, data_offset: int}> $ifd1
	 * @return list<array{tag: int, type: int, count: int, value: string, data_offset: int}>
	 */
	private static function replace_thumbnail_tags(array $ifd1, string $endian, int $thumb_off, string $thumb): array {
		$out = [];
		foreach ($ifd1 as $entry) {
			if ((int) $entry['tag'] === 0x0201 || (int) $entry['tag'] === 0x0111) {
				continue;
			}
			if ((int) $entry['tag'] === 0x0202 || (int) $entry['tag'] === 0x0117) {
				continue;
			}
			$out[] = $entry;
		}
		if ($thumb !== '') {
			$out[] = [
				'tag'         => 0x0201,
				'type'        => 4,
				'count'       => 1,
				'value'       => self::pack32($thumb_off, $endian),
				'data_offset' => 0,
			];
			$out[] = [
				'tag'         => 0x0202,
				'type'        => 4,
				'count'       => 1,
				'value'       => self::pack32(strlen($thumb), $endian),
				'data_offset' => 0,
			];
		}
		return $out;
	}

	/**
	 * @param array{tag: int, type: int, count: int, value: string, data_offset: int} $entry
	 */
	private static function format_value(string $tiff, string $endian, array $entry): string {
		unset($tiff);
		$type  = (int) $entry['type'];
		$count = (int) $entry['count'];
		$raw   = (string) $entry['value'];
		if ($type === 2) {
			return trim(str_replace("\0", '', $raw));
		}
		if ($type === 3 && $count === 1) {
			return (string) self::u16($raw, 0, $endian);
		}
		if (( $type === 4 || $type === 9 ) && $count === 1) {
			return (string) self::u32($raw, 0, $endian);
		}
		if (( $type === 5 || $type === 10 ) && $count >= 1 && strlen($raw) >= 8) {
			$parts = [];
			for ($i = 0; $i < $count && ( $i * 8 + 8 ) <= strlen($raw); $i++) {
				$num = self::u32($raw, $i * 8, $endian);
				$den = self::u32($raw, $i * 8 + 4, $endian);
				$parts[] = $den !== 0 ? (string) ( $num / $den ) : ( $num . '/0' );
			}
			return implode(', ', $parts);
		}
		if ($type === 1 || $type === 7) {
			return bin2hex(substr($raw, 0, min(32, strlen($raw))));
		}
		return trim($raw) !== '' ? substr($raw, 0, 120) : '';
	}

	private static function is_gps_tag(int $tag): bool {
		return $tag >= 0x0000 && $tag <= 0x001F && false;
	}

	private static function tag_name(int $tag, bool $gps_ifd): string {
		if ($gps_ifd) {
			$names = [
				0x0000 => 'GPSVersionID',
				0x0001 => 'GPSLatitudeRef',
				0x0002 => 'GPSLatitude',
				0x0003 => 'GPSLongitudeRef',
				0x0004 => 'GPSLongitude',
				0x0005 => 'GPSAltitudeRef',
				0x0006 => 'GPSAltitude',
				0x0007 => 'GPSTimeStamp',
				0x0008 => 'GPSSatellites',
				0x0009 => 'GPSStatus',
				0x000A => 'GPSMeasureMode',
				0x000B => 'GPSDOP',
				0x000C => 'GPSSpeedRef',
				0x000D => 'GPSSpeed',
				0x000E => 'GPSTrackRef',
				0x000F => 'GPSTrack',
				0x0010 => 'GPSImgDirectionRef',
				0x0011 => 'GPSImgDirection',
				0x0012 => 'GPSMapDatum',
				0x0013 => 'GPSDestLatitudeRef',
				0x0014 => 'GPSDestLatitude',
				0x0015 => 'GPSDestLongitudeRef',
				0x0016 => 'GPSDestLongitude',
				0x0017 => 'GPSDestBearingRef',
				0x0018 => 'GPSDestBearing',
				0x0019 => 'GPSDestDistanceRef',
				0x001A => 'GPSDestDistance',
				0x001B => 'GPSProcessingMethod',
				0x001C => 'GPSAreaInformation',
				0x001D => 'GPSDateStamp',
				0x001E => 'GPSDifferential',
				0x001F => 'GPSHPositioningError',
			];
			return $names[ $tag ] ?? sprintf('GPS 0x%04X', $tag);
		}
		$names = [
			0x010E => 'ImageDescription',
			0x010F => 'Make',
			0x0110 => 'Model',
			0x0112 => 'Orientation',
			0x0131 => 'Software',
			0x0132 => 'DateTime',
			0x013B => 'Artist',
			0x8298 => 'Copyright',
			0x8769 => 'ExifIFD',
			0x8825 => 'GPSInfo',
			0x9003 => 'DateTimeOriginal',
			0x9004 => 'DateTimeDigitized',
			0xA434 => 'LensModel',
		];
		return $names[ $tag ] ?? sprintf('0x%04X', $tag);
	}

	private static function u16(string $data, int $offset, string $endian): int {
		if ($offset + 2 > strlen($data)) {
			return 0;
		}
		$chunk = substr($data, $offset, 2);
		$unpacked = unpack($endian === 'little' ? 'v' : 'n', $chunk);
		return is_array($unpacked) ? (int) $unpacked[1] : 0;
	}

	private static function u32(string $data, int $offset, string $endian): int {
		if ($offset + 4 > strlen($data)) {
			return 0;
		}
		$chunk = substr($data, $offset, 4);
		$unpacked = unpack($endian === 'little' ? 'V' : 'N', $chunk);
		return is_array($unpacked) ? (int) $unpacked[1] : 0;
	}

	private static function pack16(int $value, string $endian): string {
		return pack($endian === 'little' ? 'v' : 'n', $value);
	}

	private static function pack32(int $value, string $endian): string {
		return pack($endian === 'little' ? 'V' : 'N', $value);
	}
}
