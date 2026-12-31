<?php
/**
 * Read and rewrite metadata containers in JPEG, PNG, WebP, and AVIF files.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Metadata;

if (! defined('ABSPATH')) {
	exit;
}

final class ContainerCodec {
	/**
	 * @return array{
	 *   format: string,
	 *   readable: bool,
	 *   exif: string|null,
	 *   xmp: string|null,
	 *   iptc_app13: string|null,
	 *   error: string
	 * }
	 */
	public static function inspect(string $bytes): array {
		$format = self::detect($bytes);
		if ($format === '') {
			return self::fail('', 'Unsupported image format.');
		}
		$result = match ($format) {
			'jpeg' => self::inspect_jpeg($bytes),
			'png' => self::inspect_png($bytes),
			'webp' => self::inspect_webp($bytes),
			'avif' => self::inspect_avif($bytes),
			default => self::fail($format, 'Unsupported image format.'),
		};
		$result['format'] = $format;
		return $result;
	}

	/**
	 * @param array{exif?: string|null, xmp?: string|null, iptc_app13?: string|null} $parts
	 */
	public static function replace(string $bytes, array $parts): ?string {
		$format = self::detect($bytes);
		return match ($format) {
			'jpeg' => self::replace_jpeg($bytes, $parts),
			'png' => self::replace_png($bytes, $parts),
			'webp' => self::replace_webp($bytes, $parts),
			'avif' => self::replace_avif($bytes, $parts),
			default => null,
		};
	}

	/**
	 * Insert metadata blocks that the destination file does not already contain.
	 *
	 * @param array{exif?: string|null, xmp?: string|null, iptc_app13?: string|null} $parts
	 */
	public static function inject(string $bytes, array $parts): ?string {
		$current = self::inspect($bytes);
		if (empty($current['readable'])) {
			return null;
		}
		$merged = [];
		foreach ([ 'exif', 'xmp', 'iptc_app13' ] as $key) {
			if (! empty($current[ $key ]) && is_string($current[ $key ])) {
				$merged[ $key ] = $current[ $key ];
			} elseif (! empty($parts[ $key ]) && is_string($parts[ $key ])) {
				$merged[ $key ] = $parts[ $key ];
			}
		}
		if ($merged === []) {
			return $bytes;
		}
		$format = self::detect($bytes);
		if (in_array($format, [ 'jpeg', 'png', 'webp' ], true)) {
			return self::inject_simple($bytes, $format, $merged);
		}
		if ($format === 'avif') {
			return self::inject_avif($bytes, $merged);
		}
		return null;
	}

	public static function detect(string $bytes): string {
		if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
			return 'jpeg';
		}
		if (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
			return 'png';
		}
		if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
			return 'webp';
		}
		if (strlen($bytes) >= 12 && substr($bytes, 4, 4) === 'ftyp') {
			$brand = substr($bytes, 8, 4);
			if (in_array($brand, [ 'avif', 'avis', 'avio' ], true) || str_contains(substr($bytes, 8, 32), 'avif')) {
				return 'avif';
			}
		}
		return '';
	}

	/**
	 * @return array{format: string, readable: bool, exif: string|null, xmp: string|null, iptc_app13: string|null, error: string}
	 */
	private static function inspect_jpeg(string $bytes): array {
		$segments = self::jpeg_segments($bytes);
		if ($segments === null) {
			return self::fail('jpeg', 'JPEG metadata could not be read.');
		}
		$exif = null;
		$xmp  = null;
		$iptc = null;
		foreach ($segments as $segment) {
			if ($segment['marker'] === 0xE1 && str_starts_with($segment['data'], "Exif\0\0")) {
				$exif = substr($segment['data'], 6);
			} elseif ($segment['marker'] === 0xE1 && str_starts_with($segment['data'], "http://ns.adobe.com/xap/1.0/\0")) {
				$xmp = substr($segment['data'], 29);
			} elseif ($segment['marker'] === 0xED) {
				$iptc = $segment['data'];
			}
		}
		return self::ok('jpeg', $exif, $xmp, $iptc);
	}

	/**
	 * @param array{exif?: string|null, xmp?: string|null, iptc_app13?: string|null} $parts
	 */
	private static function replace_jpeg(string $bytes, array $parts): ?string {
		$segments = self::jpeg_segments($bytes);
		if ($segments === null) {
			return null;
		}
		$out = "\xFF\xD8";
		foreach ($segments as $segment) {
			$data = $segment['data'];
			if ($segment['marker'] === 0xE1 && str_starts_with($data, "Exif\0\0") && array_key_exists('exif', $parts)) {
				if ($parts['exif'] === null) {
					continue;
				}
				$data = "Exif\0\0" . $parts['exif'];
			} elseif ($segment['marker'] === 0xE1 && str_starts_with($data, "http://ns.adobe.com/xap/1.0/\0") && array_key_exists('xmp', $parts)) {
				if ($parts['xmp'] === null) {
					continue;
				}
				$data = "http://ns.adobe.com/xap/1.0/\0" . $parts['xmp'];
			} elseif ($segment['marker'] === 0xED && array_key_exists('iptc_app13', $parts) && is_string($parts['iptc_app13'])) {
				$data = $parts['iptc_app13'];
			}
			if ($segment['marker'] === 0xDA) {
				$out .= "\xFF\xDA" . $data . $segment['entropy'];
				continue;
			}
			$len = strlen($data) + 2;
			if ($len > 65535) {
				return null;
			}
			$out .= "\xFF" . chr($segment['marker']) . pack('n', $len) . $data;
		}
		if (! str_ends_with($out, "\xFF\xD9")) {
			$out .= "\xFF\xD9";
		}
		return $out;
	}

	/**
	 * @return list<array{marker: int, data: string, entropy: string}>|null
	 */
	private static function jpeg_segments(string $bytes): ?array {
		$len = strlen($bytes);
		if ($len < 4 || ! str_starts_with($bytes, "\xFF\xD8")) {
			return null;
		}
		$pos = 2;
		$segments = [];
		while ($pos + 1 < $len) {
			if ($bytes[ $pos ] !== "\xFF") {
				return null;
			}
			while ($pos < $len && $bytes[ $pos ] === "\xFF") {
				++$pos;
			}
			if ($pos >= $len) {
				return null;
			}
			$marker = ord($bytes[ $pos ]);
			++$pos;
			if ($marker === 0xD9) {
				break;
			}
			if ($marker === 0xDA) {
				if ($pos + 2 > $len) {
					return null;
				}
				$seglen = unpack('n', substr($bytes, $pos, 2));
				$seglen = is_array($seglen) ? (int) $seglen[1] : 0;
				if ($seglen < 2 || $pos + $seglen > $len) {
					return null;
				}
				$header  = substr($bytes, $pos, $seglen);
				$entropy = substr($bytes, $pos + $seglen);
				$segments[] = [
					'marker'  => 0xDA,
					'data'    => $header,
					'entropy' => $entropy,
				];
				return $segments;
			}
			if ($marker === 0x01 || ( $marker >= 0xD0 && $marker <= 0xD7 )) {
				continue;
			}
			if ($pos + 2 > $len) {
				return null;
			}
			$seglen = unpack('n', substr($bytes, $pos, 2));
			$seglen = is_array($seglen) ? (int) $seglen[1] : 0;
			if ($seglen < 2 || $pos + $seglen > $len) {
				return null;
			}
			$segments[] = [
				'marker'  => $marker,
				'data'    => substr($bytes, $pos + 2, $seglen - 2),
				'entropy' => '',
			];
			$pos += $seglen;
		}
		return $segments;
	}

	/**
	 * @return array{format: string, readable: bool, exif: string|null, xmp: string|null, iptc_app13: string|null, error: string}
	 */
	private static function inspect_png(string $bytes): array {
		$chunks = self::png_chunks($bytes);
		if ($chunks === null) {
			return self::fail('png', 'PNG metadata could not be read.');
		}
		$exif = null;
		$xmp  = null;
		foreach ($chunks as $chunk) {
			if ($chunk['type'] === 'eXIf') {
				$exif = $chunk['data'];
			} elseif ($chunk['type'] === 'iTXt' && str_starts_with($chunk['data'], "XML:com.adobe.xmp\0")) {
				$xmp = self::png_itxt_text($chunk['data']);
			} elseif ($chunk['type'] === 'tEXt' && str_starts_with($chunk['data'], "XML:com.adobe.xmp\0")) {
				$xmp = substr($chunk['data'], 18);
			}
		}
		return self::ok('png', $exif, $xmp, null);
	}

	/**
	 * @param array{exif?: string|null, xmp?: string|null, iptc_app13?: string|null} $parts
	 */
	private static function replace_png(string $bytes, array $parts): ?string {
		$chunks = self::png_chunks($bytes);
		if ($chunks === null) {
			return null;
		}
		$out = "\x89PNG\r\n\x1A\n";
		foreach ($chunks as $chunk) {
			$type = $chunk['type'];
			$data = $chunk['data'];
			if ($type === 'eXIf' && array_key_exists('exif', $parts)) {
				if (! is_string($parts['exif'])) {
					continue;
				}
				$data = $parts['exif'];
			} elseif (( $type === 'iTXt' || $type === 'tEXt' ) && str_contains(substr($data, 0, 20), 'XML:com.adobe.xmp') && array_key_exists('xmp', $parts)) {
				if (! is_string($parts['xmp'])) {
					continue;
				}
				$type = 'iTXt';
				$data = "XML:com.adobe.xmp\0\0\0\0\0" . $parts['xmp'];
			}
			$out .= self::png_chunk($type, $data);
		}
		return $out;
	}

	/**
	 * @return list<array{type: string, data: string}>|null
	 */
	private static function png_chunks(string $bytes): ?array {
		$len = strlen($bytes);
		if ($len < 8) {
			return null;
		}
		$pos = 8;
		$chunks = [];
		while ($pos + 12 <= $len) {
			$size_u = unpack('N', substr($bytes, $pos, 4));
			$size   = is_array($size_u) ? (int) $size_u[1] : -1;
			$type   = substr($bytes, $pos + 4, 4);
			if ($size < 0 || $pos + 12 + $size > $len) {
				return null;
			}
			$chunks[] = [
				'type' => $type,
				'data' => substr($bytes, $pos + 8, $size),
			];
			$pos += 12 + $size;
			if ($type === 'IEND') {
				return $chunks;
			}
		}
		return null;
	}

	private static function png_chunk(string $type, string $data): string {
		$crc = crc32($type . $data);
		return pack('N', strlen($data)) . $type . $data . pack('N', $crc);
	}

	private static function png_itxt_text(string $data): ?string {
		// keyword\0 compression_flag compression_method language\0 translated\0 text
		$pos = strpos($data, "\0");
		if ($pos === false || $pos + 3 > strlen($data)) {
			return null;
		}
		$compressed = ord($data[ $pos + 1 ]);
		$rest = substr($data, $pos + 3);
		$lang = strpos($rest, "\0");
		if ($lang === false) {
			return null;
		}
		$rest = substr($rest, $lang + 1);
		$trans = strpos($rest, "\0");
		if ($trans === false) {
			return null;
		}
		$text = substr($rest, $trans + 1);
		if ($compressed === 1) {
			$decoded = @gzuncompress($text);
			return is_string($decoded) ? $decoded : null;
		}
		return $text;
	}

	/**
	 * @return array{format: string, readable: bool, exif: string|null, xmp: string|null, iptc_app13: string|null, error: string}
	 */
	private static function inspect_webp(string $bytes): array {
		$chunks = self::webp_chunks($bytes);
		if ($chunks === null) {
			return self::fail('webp', 'WebP metadata could not be read.');
		}
		$exif = null;
		$xmp  = null;
		foreach ($chunks as $chunk) {
			if ($chunk['type'] === 'EXIF') {
				$exif = self::normalize_exif_payload($chunk['data']);
				if ($exif === null) {
					return self::fail('webp', 'WebP EXIF could not be read.');
				}
			} elseif ($chunk['type'] === 'XMP ') {
				$xmp = $chunk['data'];
			}
		}
		return self::ok('webp', $exif, $xmp, null);
	}

	/**
	 * @param array{exif?: string|null, xmp?: string|null, iptc_app13?: string|null} $parts
	 */
	private static function replace_webp(string $bytes, array $parts): ?string {
		$chunks = self::webp_chunks($bytes);
		if ($chunks === null) {
			return null;
		}
		$body = '';
		$has_exif = false;
		$has_xmp  = false;
		foreach ($chunks as $chunk) {
			$type = $chunk['type'];
			$data = $chunk['data'];
			if ($type === 'EXIF') {
				$has_exif = true;
				if (array_key_exists('exif', $parts)) {
					if (! is_string($parts['exif'])) {
						continue;
					}
					$data = $parts['exif'];
				}
			} elseif ($type === 'XMP ') {
				$has_xmp = true;
				if (array_key_exists('xmp', $parts)) {
					if (! is_string($parts['xmp'])) {
						continue;
					}
					$data = $parts['xmp'];
				}
			} elseif ($type === 'VP8X' && strlen($data) >= 1) {
				$flags = ord($data[0]);
				$exif_keep = array_key_exists('exif', $parts) ? is_string($parts['exif']) : self::webp_has($chunks, 'EXIF');
				$xmp_keep  = array_key_exists('xmp', $parts) ? is_string($parts['xmp']) : self::webp_has($chunks, 'XMP ');
				if ($exif_keep) {
					$flags |= 0x08;
				} else {
					$flags &= ~0x08;
				}
				if ($xmp_keep) {
					$flags |= 0x04;
				} else {
					$flags &= ~0x04;
				}
				$data[0] = chr($flags);
			}
			$body .= self::webp_chunk($type, $data);
		}
		unset($has_exif, $has_xmp);
		$riff = 'WEBP' . $body;
		return 'RIFF' . pack('V', strlen($riff)) . $riff;
	}

	/**
	 * @param list<array{type: string, data: string}> $chunks
	 */
	private static function webp_has(array $chunks, string $type): bool {
		foreach ($chunks as $chunk) {
			if ($chunk['type'] === $type) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return list<array{type: string, data: string}>|null
	 */
	private static function webp_chunks(string $bytes): ?array {
		$len = strlen($bytes);
		if ($len < 12) {
			return null;
		}
		$pos = 12;
		$chunks = [];
		while ($pos + 8 <= $len) {
			$type = substr($bytes, $pos, 4);
			$size_u = unpack('V', substr($bytes, $pos + 4, 4));
			$size = is_array($size_u) ? (int) $size_u[1] : -1;
			if ($size < 0 || $pos + 8 + $size > $len) {
				return null;
			}
			$chunks[] = [
				'type' => $type,
				'data' => substr($bytes, $pos + 8, $size),
			];
			$pos += 8 + $size + ( ( $size % 2 ) === 1 ? 1 : 0 );
		}
		return $chunks === [] ? null : $chunks;
	}

	private static function webp_chunk(string $type, string $data): string {
		$out = $type . pack('V', strlen($data)) . $data;
		if (( strlen($data) % 2 ) === 1) {
			$out .= "\0";
		}
		return $out;
	}

	/**
	 * @return array{format: string, readable: bool, exif: string|null, xmp: string|null, iptc_app13: string|null, error: string}
	 */
	private static function inspect_avif(string $bytes): array {
		$items = self::avif_metadata_items($bytes);
		if ($items === null) {
			if (str_contains($bytes, 'Exif') || str_contains($bytes, '<x:xmpmeta') || str_contains($bytes, 'application/rdf+xml')) {
				return self::fail('avif', 'AVIF metadata could not be read.');
			}
			return self::ok('avif', null, null, null);
		}
		$exif = null;
		$xmp  = null;
		if (isset($items['exif'])) {
			$exif = self::normalize_exif_payload($items['exif']['data']);
			if ($exif === null) {
				return self::fail('avif', 'AVIF EXIF could not be read.');
			}
		}
		if (isset($items['xmp'])) {
			$xmp = $items['xmp']['data'];
		}
		return self::ok('avif', $exif, $xmp, null);
	}

	/**
	 * @param array{exif?: string|null, xmp?: string|null, iptc_app13?: string|null} $parts
	 */
	private static function replace_avif(string $bytes, array $parts): ?string {
		$items = self::avif_metadata_items($bytes);
		if ($items === null) {
			return null;
		}
		$out = $bytes;
		$rewrite = false;
		if (isset($items['exif']) && array_key_exists('exif', $parts) && is_string($parts['exif'])) {
			$payload = self::avif_exif_payload($items['exif']['data'], $parts['exif']);
			if ($payload === null) {
				return null;
			}
			if (strlen($payload) > strlen($items['exif']['data'])) {
				$rewrite = true;
			} else {
				$payload = str_pad($payload, strlen($items['exif']['data']), "\0");
				$out = substr_replace($out, $payload, $items['exif']['offset'], strlen($items['exif']['data']));
			}
		}
		if (isset($items['xmp']) && array_key_exists('xmp', $parts) && is_string($parts['xmp'])) {
			$payload = $parts['xmp'];
			if (strlen($payload) > strlen($items['xmp']['data'])) {
				$rewrite = true;
			} else {
				$payload = str_pad($payload, strlen($items['xmp']['data']), ' ');
				$out = substr_replace($out, $payload, $items['xmp']['offset'], strlen($items['xmp']['data']));
			}
		}
		if ($rewrite) {
			return self::rewrite_avif_metadata($bytes, $parts);
		}
		return $out;
	}

	/**
	 * @return array{exif?: array{offset: int, data: string}, xmp?: array{offset: int, data: string}}|null
	 */
	private static function avif_metadata_items(string $bytes): ?array {
		$meta = self::find_box($bytes, 'meta', 0, strlen($bytes));
		if ($meta === null) {
			return [];
		}
		// meta is a FullBox: 4 bytes version/flags after the header.
		$inner_start = $meta['start'] + 4;
		$inner_end   = $meta['end'];
		$iinf = self::find_box($bytes, 'iinf', $inner_start, $inner_end);
		$iloc = self::find_box($bytes, 'iloc', $inner_start, $inner_end);
		if ($iinf === null || $iloc === null) {
			return null;
		}
		$infos = self::parse_iinf($bytes, $iinf['start'], $iinf['end']);
		$locs  = self::parse_iloc($bytes, $iloc['start'], $iloc['end']);
		if ($infos === null || $locs === null) {
			return null;
		}
		$out = [];
		foreach ($infos as $id => $info) {
			if (! isset($locs[ $id ])) {
				continue;
			}
			$loc = $locs[ $id ];
			if ($loc['offset'] < 0 || $loc['length'] < 1 || $loc['offset'] + $loc['length'] > strlen($bytes)) {
				return null;
			}
			$data = substr($bytes, $loc['offset'], $loc['length']);
			if ($info['type'] === 'Exif') {
				$out['exif'] = [
					'offset' => $loc['offset'],
					'data'   => $data,
				];
			} elseif ($info['type'] === 'mime' && str_contains($info['content_type'], 'rdf+xml')) {
				$out['xmp'] = [
					'offset' => $loc['offset'],
					'data'   => $data,
				];
			} elseif ($info['type'] === 'mime' && str_contains($data, '<x:xmpmeta')) {
				$out['xmp'] = [
					'offset' => $loc['offset'],
					'data'   => $data,
				];
			}
		}
		return $out;
	}

	/**
	 * @return array{start: int, end: int}|null start is payload start
	 */
	private static function find_box(string $bytes, string $type, int $from, int $to): ?array {
		$pos = $from;
		while ($pos + 8 <= $to) {
			$size_u = unpack('N', substr($bytes, $pos, 4));
			$size   = is_array($size_u) ? (int) $size_u[1] : 0;
			$box    = substr($bytes, $pos + 4, 4);
			$header = 8;
			if ($size === 1) {
				if ($pos + 16 > $to) {
					return null;
				}
				$hi = unpack('N', substr($bytes, $pos + 8, 4));
				$lo = unpack('N', substr($bytes, $pos + 12, 4));
				$size = ( ( is_array($hi) ? (int) $hi[1] : 0 ) * 4294967296 ) + ( is_array($lo) ? (int) $lo[1] : 0 );
				$header = 16;
			} elseif ($size === 0) {
				$size = $to - $pos;
			}
			if ($size < $header || $pos + $size > $to) {
				return null;
			}
			if ($box === $type) {
				return [
					'start' => $pos + $header,
					'end'   => $pos + $size,
				];
			}
			$pos += $size;
		}
		return null;
	}

	/**
	 * @return array<int, array{type: string, content_type: string}>|null
	 */
	private static function parse_iinf(string $bytes, int $start, int $end): ?array {
		if ($start + 4 > $end) {
			return null;
		}
		$version = ord($bytes[ $start ]);
		$pos = $start + 4;
		if ($version === 0) {
			if ($pos + 2 > $end) {
				return null;
			}
			$count = unpack('n', substr($bytes, $pos, 2));
			$count = is_array($count) ? (int) $count[1] : 0;
			$pos += 2;
		} else {
			if ($pos + 4 > $end) {
				return null;
			}
			$count = unpack('N', substr($bytes, $pos, 4));
			$count = is_array($count) ? (int) $count[1] : 0;
			$pos += 4;
		}
		$infos = [];
		for ($i = 0; $i < $count; $i++) {
			$box = self::find_box($bytes, 'infe', $pos, $end);
			if ($box === null) {
				return null;
			}
			$infe = self::parse_infe($bytes, $box['start'], $box['end']);
			if ($infe !== null) {
				$infos[ $infe['id'] ] = [
					'type'         => $infe['type'],
					'content_type' => $infe['content_type'],
				];
			}
			// Advance to next sibling box.
			$box_start = $box['start'] - 8;
			$size_u = unpack('N', substr($bytes, $box_start, 4));
			$size = is_array($size_u) ? (int) $size_u[1] : 0;
			if ($size < 8) {
				return null;
			}
			$pos = $box_start + $size;
		}
		return $infos;
	}

	/**
	 * @return array{id: int, type: string, content_type: string}|null
	 */
	private static function parse_infe(string $bytes, int $start, int $end): ?array {
		if ($start + 4 > $end) {
			return null;
		}
		$version = ord($bytes[ $start ]);
		$pos = $start + 4;
		if ($version >= 2) {
			if ($version === 2) {
				if ($pos + 2 > $end) {
					return null;
				}
				$id_u = unpack('n', substr($bytes, $pos, 2));
				$id = is_array($id_u) ? (int) $id_u[1] : 0;
				$pos += 2;
			} else {
				if ($pos + 4 > $end) {
					return null;
				}
				$id_u = unpack('N', substr($bytes, $pos, 4));
				$id = is_array($id_u) ? (int) $id_u[1] : 0;
				$pos += 4;
			}
			$pos += 2; // protection index
			$type = substr($bytes, $pos, 4);
			$pos += 4;
			$content = '';
			if ($type === 'mime') {
				$name_end = strpos($bytes, "\0", $pos);
				if ($name_end === false) {
					return null;
				}
				$pos = $name_end + 1;
				$ct_end = strpos($bytes, "\0", $pos);
				$content = $ct_end === false ? substr($bytes, $pos, $end - $pos) : substr($bytes, $pos, $ct_end - $pos);
			}
			return [
				'id'           => $id,
				'type'         => $type,
				'content_type' => $content,
			];
		}
		return null;
	}

	/**
	 * @return array<int, array{offset: int, length: int}>|null
	 */
	private static function parse_iloc(string $bytes, int $start, int $end): ?array {
		if ($start + 8 > $end) {
			return null;
		}
		$version = ord($bytes[ $start ]);
		$pos = $start + 4;
		$sizes = ord($bytes[ $pos ]);
		$offset_size = ( $sizes >> 4 ) & 0x0F;
		$length_size = $sizes & 0x0F;
		$base_size = ( ord($bytes[ $pos + 1 ]) >> 4 ) & 0x0F;
		$index_size = ( $version === 1 || $version === 2 ) ? ( ord($bytes[ $pos + 1 ]) & 0x0F ) : 0;
		$pos += 2;
		if ($version < 2) {
			$count_u = unpack('n', substr($bytes, $pos, 2));
			$count = is_array($count_u) ? (int) $count_u[1] : 0;
			$pos += 2;
		} else {
			$count_u = unpack('N', substr($bytes, $pos, 4));
			$count = is_array($count_u) ? (int) $count_u[1] : 0;
			$pos += 4;
		}
		$out = [];
		for ($i = 0; $i < $count; $i++) {
			if ($version < 2) {
				$id_u = unpack('n', substr($bytes, $pos, 2));
				$id = is_array($id_u) ? (int) $id_u[1] : 0;
				$pos += 2;
			} else {
				$id_u = unpack('N', substr($bytes, $pos, 4));
				$id = is_array($id_u) ? (int) $id_u[1] : 0;
				$pos += 4;
			}
			if ($version === 1 || $version === 2) {
				$pos += 2; // construction method
			}
			$pos += 2; // data reference index
			$base = self::read_sized($bytes, $pos, $base_size);
			$pos += $base_size;
			$extent_u = unpack('n', substr($bytes, $pos, 2));
			$extents = is_array($extent_u) ? (int) $extent_u[1] : 0;
			$pos += 2;
			if ($extents < 1) {
				return null;
			}
			$first_off = null;
			$total = 0;
			for ($e = 0; $e < $extents; $e++) {
				if ($index_size > 0) {
					$pos += $index_size;
				}
				$extent_off = self::read_sized($bytes, $pos, $offset_size);
				$pos += $offset_size;
				$extent_len = self::read_sized($bytes, $pos, $length_size);
				$pos += $length_size;
				if ($e === 0) {
					$first_off = $base + $extent_off;
				}
				$total += $extent_len;
			}
			if ($first_off === null) {
				return null;
			}
			$out[ $id ] = [
				'offset' => $first_off,
				'length' => $total,
			];
		}
		return $out;
	}

	private static function read_sized(string $bytes, int $pos, int $size): int {
		if ($size === 0) {
			return 0;
		}
		$chunk = substr($bytes, $pos, $size);
		$value = 0;
		for ($i = 0; $i < $size; $i++) {
			$value = ( $value << 8 ) + ord($chunk[ $i ] ?? "\0");
		}
		return $value;
	}

	private static function normalize_exif_payload(string $payload): ?string {
		if (str_starts_with($payload, "Exif\0\0")) {
			$payload = substr($payload, 6);
		} elseif (strlen($payload) > 8) {
			$offset_u = unpack('N', substr($payload, 0, 4));
			$offset = is_array($offset_u) ? (int) $offset_u[1] : -1;
			if ($offset >= 0 && $offset + 8 <= strlen($payload) && in_array(substr($payload, 4 + $offset, 2), [ 'II', 'MM' ], true)) {
				$payload = substr($payload, 4 + $offset);
			} elseif ($offset >= 0 && $offset + 8 <= strlen($payload) && in_array(substr($payload, $offset, 2), [ 'II', 'MM' ], true)) {
				$payload = substr($payload, $offset);
			}
		}
		if (! in_array(substr($payload, 0, 2), [ 'II', 'MM' ], true)) {
			return null;
		}
		return $payload;
	}

	private static function avif_exif_payload(string $original, string $tiff): ?string {
		if (str_starts_with($original, "Exif\0\0")) {
			return "Exif\0\0" . $tiff;
		}
		if (strlen($original) >= 4) {
			$offset_u = unpack('N', substr($original, 0, 4));
			$offset = is_array($offset_u) ? (int) $offset_u[1] : 0;
			return pack('N', $offset) . str_repeat("\0", $offset) . $tiff;
		}
		return $tiff;
	}

	/**
	 * @param array{exif?: string, xmp?: string, iptc_app13?: string} $parts
	 */
	private static function inject_simple(string $bytes, string $format, array $parts): ?string {
		if ($format === 'jpeg') {
			$segments = self::jpeg_segments($bytes);
			if ($segments === null) {
				return null;
			}
			$meta = self::jpeg_metadata_segments($parts);
			if ($meta === '' && ( ! empty($parts['exif']) || ! empty($parts['xmp']) || ! empty($parts['iptc_app13']) )) {
				return null;
			}
			$out = "\xFF\xD8";
			$inserted = false;
			foreach ($segments as $segment) {
				$is_meta = ( $segment['marker'] === 0xE1 && ( str_starts_with($segment['data'], "Exif\0\0") || str_starts_with($segment['data'], "http://ns.adobe.com/xap/1.0/\0") ) )
					|| $segment['marker'] === 0xED;
				if ($is_meta) {
					continue;
				}
				if (! $inserted && $segment['marker'] !== 0xE0) {
					$out .= $meta;
					$inserted = true;
				}
				if ($segment['marker'] === 0xDA) {
					if (! $inserted) {
						$out .= $meta;
					}
					$out .= "\xFF\xDA" . $segment['data'] . $segment['entropy'];
					continue;
				}
				$len = strlen($segment['data']) + 2;
				$out .= "\xFF" . chr($segment['marker']) . pack('n', $len) . $segment['data'];
			}
			return $out;
		}
		if ($format === 'png') {
			$chunks = self::png_chunks($bytes);
			if ($chunks === null) {
				return null;
			}
			$out = "\x89PNG\r\n\x1A\n";
			foreach ($chunks as $chunk) {
				if ($chunk['type'] === 'eXIf' || ( ( $chunk['type'] === 'iTXt' || $chunk['type'] === 'tEXt' ) && str_contains(substr($chunk['data'], 0, 20), 'XML:com.adobe.xmp') )) {
					continue;
				}
				if ($chunk['type'] === 'IEND') {
					if (! empty($parts['exif'])) {
						$out .= self::png_chunk('eXIf', $parts['exif']);
					}
					if (! empty($parts['xmp'])) {
						$out .= self::png_chunk('iTXt', "XML:com.adobe.xmp\0\0\0\0\0" . $parts['xmp']);
					}
				}
				$out .= self::png_chunk($chunk['type'], $chunk['data']);
			}
			return $out;
		}
		$chunks = self::webp_chunks($bytes);
		if ($chunks === null) {
			return null;
		}
		$has_vp8x = false;
		foreach ($chunks as $chunk) {
			if ($chunk['type'] === 'VP8X') {
				$has_vp8x = true;
			}
		}
		$body = '';
		if (! $has_vp8x) {
			$size = @getimagesizefromstring($bytes);
			$w = is_array($size) ? max(1, (int) $size[0]) : 1;
			$h = is_array($size) ? max(1, (int) $size[1]) : 1;
			$flags = 0;
			if (! empty($parts['exif'])) {
				$flags |= 0x08;
			}
			if (! empty($parts['xmp'])) {
				$flags |= 0x04;
			}
			$vp8x = chr($flags) . "\0\0\0" . substr(pack('V', $w - 1), 0, 3) . substr(pack('V', $h - 1), 0, 3);
			$body .= self::webp_chunk('VP8X', $vp8x);
		}
		foreach ($chunks as $chunk) {
			if ($chunk['type'] === 'EXIF' || $chunk['type'] === 'XMP ') {
				continue;
			}
			$data = $chunk['data'];
			if ($chunk['type'] === 'VP8X' && $data !== '') {
				$flags = ord($data[0]);
				if (! empty($parts['exif'])) {
					$flags |= 0x08;
				}
				if (! empty($parts['xmp'])) {
					$flags |= 0x04;
				}
				$data[0] = chr($flags);
			}
			$body .= self::webp_chunk($chunk['type'], $data);
		}
		if (! empty($parts['exif'])) {
			$body .= self::webp_chunk('EXIF', $parts['exif']);
		}
		if (! empty($parts['xmp'])) {
			$body .= self::webp_chunk('XMP ', $parts['xmp']);
		}
		$riff = 'WEBP' . $body;
		return 'RIFF' . pack('V', strlen($riff)) . $riff;
	}

	/**
	 * @param array{exif?: string, xmp?: string, iptc_app13?: string} $parts
	 */
	private static function jpeg_metadata_segments(array $parts): string {
		$out = '';
		if (! empty($parts['exif'])) {
			$payload = "Exif\0\0" . $parts['exif'];
			if (strlen($payload) + 2 > 65535) {
				return '';
			}
			$out .= "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;
		}
		if (! empty($parts['xmp'])) {
			$payload = "http://ns.adobe.com/xap/1.0/\0" . $parts['xmp'];
			if (strlen($payload) + 2 > 65535) {
				return '';
			}
			$out .= "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;
		}
		if (! empty($parts['iptc_app13'])) {
			$payload = $parts['iptc_app13'];
			if (strlen($payload) + 2 > 65535) {
				return '';
			}
			$out .= "\xFF\xED" . pack('n', strlen($payload) + 2) . $payload;
		}
		return $out;
	}

	/**
	 * @param array{exif?: string, xmp?: string, iptc_app13?: string} $parts
	 */
	private static function inject_avif(string $bytes, array $parts): ?string {
		$existing = self::avif_metadata_items($bytes);
		if ($existing === null) {
			return null;
		}
		$need_exif = ! empty($parts['exif']) && empty($existing['exif']);
		$need_xmp  = ! empty($parts['xmp']) && empty($existing['xmp']);
		if (! $need_exif && ! $need_xmp && $existing !== []) {
			return self::replace_avif($bytes, $parts);
		}
		if ($existing !== []) {
			$replaced = self::replace_avif($bytes, $parts);
			if (! is_string($replaced)) {
				return self::rewrite_avif_metadata($bytes, $parts);
			}
			$bytes = $replaced;
			$existing = self::avif_metadata_items($bytes);
			if ($existing === null) {
				return null;
			}
			$need_exif = ! empty($parts['exif']) && empty($existing['exif']);
			$need_xmp  = ! empty($parts['xmp']) && empty($existing['xmp']);
		}
		if (! $need_exif && ! $need_xmp) {
			return $bytes;
		}
		return self::rewrite_avif_metadata($bytes, $parts);
	}

	/**
	 * Add or replace AVIF EXIF/XMP items, rewriting iinf/iloc as needed.
	 *
	 * @param array{exif?: string|null, xmp?: string|null, iptc_app13?: string|null} $parts
	 */
	private static function rewrite_avif_metadata(string $bytes, array $parts): ?string {
		$boxes = self::top_level_boxes($bytes);
		if ($boxes === null) {
			return null;
		}
		$meta_index = null;
		foreach ($boxes as $i => $box) {
			if ($box['type'] === 'meta') {
				$meta_index = $i;
				break;
			}
		}
		if ($meta_index === null) {
			return null;
		}

		$meta = $boxes[ $meta_index ];
		$meta_payload_start = $meta['start'] + $meta['header'];
		if ($meta_payload_start + 4 > $meta['start'] + $meta['size']) {
			return null;
		}
		$children = self::child_boxes($bytes, $meta_payload_start + 4, $meta['start'] + $meta['size']);
		if ($children === null) {
			return null;
		}

		$iinf_box = null;
		$iloc_box = null;
		$pitm_box = null;
		$iref_box = null;
		foreach ($children as $child) {
			if ($child['type'] === 'iinf') {
				$iinf_box = $child;
			} elseif ($child['type'] === 'iloc') {
				$iloc_box = $child;
			} elseif ($child['type'] === 'pitm') {
				$pitm_box = $child;
			} elseif ($child['type'] === 'iref') {
				$iref_box = $child;
			}
		}
		if ($iinf_box === null || $iloc_box === null) {
			return null;
		}

		$infos = self::parse_iinf($bytes, $iinf_box['start'] + $iinf_box['header'], $iinf_box['start'] + $iinf_box['size']);
		$iloc  = self::parse_iloc_full($bytes, $iloc_box['start'] + $iloc_box['header'], $iloc_box['start'] + $iloc_box['size']);
		if ($infos === null || $iloc === null) {
			return null;
		}

		$drop_ids = [];
		foreach ($infos as $id => $info) {
			$is_exif = $info['type'] === 'Exif';
			$is_xmp  = $info['type'] === 'mime' && (
				str_contains($info['content_type'], 'rdf+xml')
				|| ( isset($iloc['items'][ $id ]) && str_contains(self::iloc_item_bytes($bytes, $iloc['items'][ $id ]), '<x:xmpmeta') )
			);
			if (( $is_exif && ! empty($parts['exif']) ) || ( $is_xmp && ! empty($parts['xmp']) )) {
				$drop_ids[ $id ] = true;
			}
		}

		$max_id = 0;
		foreach ($infos as $id => $info) {
			$max_id = max($max_id, (int) $id);
		}
		foreach ($iloc['items'] as $id => $_item) {
			$max_id = max($max_id, (int) $id);
		}

		$primary = 1;
		if ($pitm_box !== null) {
			$pitm_payload = substr($bytes, $pitm_box['start'] + $pitm_box['header'] + 4, $pitm_box['size'] - $pitm_box['header'] - 4);
			$version = ord($bytes[ $pitm_box['start'] + $pitm_box['header'] ]);
			if ($version === 0 && strlen($pitm_payload) >= 2) {
				$u = unpack('n', substr($pitm_payload, 0, 2));
				$primary = is_array($u) ? (int) $u[1] : 1;
			} elseif (strlen($pitm_payload) >= 4) {
				$u = unpack('N', substr($pitm_payload, 0, 4));
				$primary = is_array($u) ? (int) $u[1] : 1;
			}
		}

		$new_payloads = [];
		$new_infos    = [];
		if (! empty($parts['exif']) && is_string($parts['exif'])) {
			++$max_id;
			$new_infos[ $max_id ] = [
				'type'         => 'Exif',
				'content_type' => '',
				'name'         => '',
			];
			$new_payloads[ $max_id ] = pack('N', 0) . $parts['exif'];
		}
		if (! empty($parts['xmp']) && is_string($parts['xmp'])) {
			++$max_id;
			$new_infos[ $max_id ] = [
				'type'         => 'mime',
				'content_type' => 'application/rdf+xml',
				'name'         => '',
			];
			$new_payloads[ $max_id ] = $parts['xmp'];
		}
		if ($new_payloads === []) {
			return $bytes;
		}

		$iinf_version = ord($bytes[ $iinf_box['start'] + $iinf_box['header'] ]);
		$kept_infe    = [];
		foreach ($infos as $id => $info) {
			if (isset($drop_ids[ $id ])) {
				continue;
			}
			$raw = self::find_infe_raw($bytes, $iinf_box, (int) $id);
			if ($raw === null) {
				return null;
			}
			$kept_infe[] = $raw;
		}
		foreach ($new_infos as $id => $info) {
			$kept_infe[] = self::build_infe((int) $id, $info);
		}
		$new_iinf = self::build_iinf($iinf_version, $kept_infe);

		$kept_items = [];
		foreach ($iloc['items'] as $id => $item) {
			if (! isset($drop_ids[ $id ])) {
				$kept_items[ $id ] = $item;
			}
		}

		$mdat_payload = '';
		$payload_offsets = [];
		foreach ($new_payloads as $id => $payload) {
			$payload_offsets[ $id ] = strlen($mdat_payload);
			$mdat_payload .= $payload;
		}
		$new_mdat = pack('N', strlen($mdat_payload) + 8) . 'mdat' . $mdat_payload;

		$old_meta_size = $meta['size'];
		$new_iloc_guess = self::build_iloc($iloc, $kept_items, []);
		if ($new_iloc_guess === null) {
			return null;
		}
		$new_iref = self::build_iref($iref_box, $bytes, $primary, array_keys($new_payloads), array_keys($drop_ids));
		$old_iinf_size = $iinf_box['size'];
		$old_iloc_size = $iloc_box['size'];
		$old_iref_size = $iref_box['size'] ?? 0;
		$delta_without_iloc = ( strlen($new_iinf) - $old_iinf_size ) + ( strlen($new_iref) - $old_iref_size );

		// Iterate because iloc size can change when offsets need wider fields.
		$new_iloc = $new_iloc_guess;
		$meta_delta = 0;
		for ($attempt = 0; $attempt < 4; $attempt++) {
			$meta_delta = $delta_without_iloc + ( strlen($new_iloc) - $old_iloc_size );
			$shifted_items = [];
			foreach ($kept_items as $id => $item) {
				$shifted_items[ $id ] = self::shift_iloc_item($item, $meta_delta, $meta['start']);
			}
			$file_len_after_meta = strlen($bytes) + $meta_delta;
			$added_items = [];
			foreach ($payload_offsets as $id => $rel) {
				$added_items[ $id ] = [
					'construction' => 0,
					'data_ref'     => 0,
					'base'         => 0,
					'extents'      => [
						[
							'index'  => 0,
							'offset' => $file_len_after_meta + 8 + $rel,
							'length' => strlen($new_payloads[ $id ]),
						],
					],
				];
			}
			$built = self::build_iloc($iloc, $shifted_items + $added_items, []);
			if ($built === null) {
				return null;
			}
			if (strlen($built) === strlen($new_iloc)) {
				$new_iloc = $built;
				break;
			}
			$new_iloc = $built;
		}

		$new_meta_children = '';
		$wrote_iref = false;
		foreach ($children as $child) {
			$raw = substr($bytes, $child['start'], $child['size']);
			if ($child['type'] === 'iinf') {
				$new_meta_children .= $new_iinf;
			} elseif ($child['type'] === 'iloc') {
				$new_meta_children .= $new_iloc;
			} elseif ($child['type'] === 'iref') {
				$new_meta_children .= $new_iref;
				$wrote_iref = true;
			} else {
				$new_meta_children .= $raw;
			}
		}
		if (! $wrote_iref && $new_iref !== '') {
			$new_meta_children .= $new_iref;
		}

		$meta_full = substr($bytes, $meta_payload_start, 4);
		$new_meta  = pack('N', strlen($new_meta_children) + 12) . 'meta' . $meta_full . $new_meta_children;
		if (strlen($new_meta) !== $old_meta_size + $meta_delta) {
			$meta_delta = strlen($new_meta) - $old_meta_size;
			$shifted_items = [];
			foreach ($kept_items as $id => $item) {
				$shifted_items[ $id ] = self::shift_iloc_item($item, $meta_delta, $meta['start']);
			}
			$file_len_after_meta = strlen($bytes) + $meta_delta;
			$added_items = [];
			foreach ($payload_offsets as $id => $rel) {
				$added_items[ $id ] = [
					'construction' => 0,
					'data_ref'     => 0,
					'base'         => 0,
					'extents'      => [
						[
							'index'  => 0,
							'offset' => $file_len_after_meta + 8 + $rel,
							'length' => strlen($new_payloads[ $id ]),
						],
					],
				];
			}
			$new_iloc = self::build_iloc($iloc, $shifted_items + $added_items, []);
			if ($new_iloc === null) {
				return null;
			}
			$new_meta_children = '';
			$wrote_iref = false;
			foreach ($children as $child) {
				$raw = substr($bytes, $child['start'], $child['size']);
				if ($child['type'] === 'iinf') {
					$new_meta_children .= $new_iinf;
				} elseif ($child['type'] === 'iloc') {
					$new_meta_children .= $new_iloc;
				} elseif ($child['type'] === 'iref') {
					$new_meta_children .= $new_iref;
					$wrote_iref = true;
				} else {
					$new_meta_children .= $raw;
				}
			}
			if (! $wrote_iref && $new_iref !== '') {
				$new_meta_children .= $new_iref;
			}
			$new_meta = pack('N', strlen($new_meta_children) + 12) . 'meta' . $meta_full . $new_meta_children;
		}

		$out = '';
		foreach ($boxes as $i => $box) {
			if ($i === $meta_index) {
				$out .= $new_meta;
			} else {
				$out .= substr($bytes, $box['start'], $box['size']);
			}
		}
		$out .= $new_mdat;

		$check = self::inspect_avif($out);
		if (empty($check['readable'])) {
			return null;
		}
		if (! empty($parts['exif']) && empty($check['exif'])) {
			return null;
		}
		if (! empty($parts['xmp']) && empty($check['xmp'])) {
			return null;
		}
		$decoded = @getimagesizefromstring($out);
		if (! is_array($decoded)) {
			return null;
		}
		return $out;
	}

	/**
	 * @return list<array{type: string, start: int, size: int, header: int}>|null
	 */
	private static function top_level_boxes(string $bytes): ?array {
		return self::child_boxes($bytes, 0, strlen($bytes));
	}

	/**
	 * @return list<array{type: string, start: int, size: int, header: int}>|null
	 */
	private static function child_boxes(string $bytes, int $from, int $to): ?array {
		$pos = $from;
		$out = [];
		while ($pos + 8 <= $to) {
			$size_u = unpack('N', substr($bytes, $pos, 4));
			$size   = is_array($size_u) ? (int) $size_u[1] : 0;
			$type   = substr($bytes, $pos + 4, 4);
			$header = 8;
			if ($size === 1) {
				if ($pos + 16 > $to) {
					return null;
				}
				$hi = unpack('N', substr($bytes, $pos + 8, 4));
				$lo = unpack('N', substr($bytes, $pos + 12, 4));
				$size = ( ( is_array($hi) ? (int) $hi[1] : 0 ) * 4294967296 ) + ( is_array($lo) ? (int) $lo[1] : 0 );
				$header = 16;
			} elseif ($size === 0) {
				$size = $to - $pos;
			}
			if ($size < $header || $pos + $size > $to) {
				return null;
			}
			$out[] = [
				'type'   => $type,
				'start'  => $pos,
				'size'   => $size,
				'header' => $header,
			];
			$pos += $size;
		}
		return $pos === $to ? $out : null;
	}

	/**
	 * @return array{
	 *   version: int,
	 *   offset_size: int,
	 *   length_size: int,
	 *   base_size: int,
	 *   index_size: int,
	 *   items: array<int, array{construction: int, data_ref: int, base: int, extents: list<array{index: int, offset: int, length: int}>}>
	 * }|null
	 */
	private static function parse_iloc_full(string $bytes, int $start, int $end): ?array {
		if ($start + 8 > $end) {
			return null;
		}
		$version = ord($bytes[ $start ]);
		$pos = $start + 4;
		$sizes = ord($bytes[ $pos ]);
		$offset_size = ( $sizes >> 4 ) & 0x0F;
		$length_size = $sizes & 0x0F;
		$base_size = ( ord($bytes[ $pos + 1 ]) >> 4 ) & 0x0F;
		$index_size = ( $version === 1 || $version === 2 ) ? ( ord($bytes[ $pos + 1 ]) & 0x0F ) : 0;
		$pos += 2;
		if ($version < 2) {
			$count_u = unpack('n', substr($bytes, $pos, 2));
			$count = is_array($count_u) ? (int) $count_u[1] : 0;
			$pos += 2;
		} else {
			$count_u = unpack('N', substr($bytes, $pos, 4));
			$count = is_array($count_u) ? (int) $count_u[1] : 0;
			$pos += 4;
		}
		$items = [];
		for ($i = 0; $i < $count; $i++) {
			if ($version < 2) {
				$id_u = unpack('n', substr($bytes, $pos, 2));
				$id = is_array($id_u) ? (int) $id_u[1] : 0;
				$pos += 2;
			} else {
				$id_u = unpack('N', substr($bytes, $pos, 4));
				$id = is_array($id_u) ? (int) $id_u[1] : 0;
				$pos += 4;
			}
			$construction = 0;
			if ($version === 1 || $version === 2) {
				$c_u = unpack('n', substr($bytes, $pos, 2));
				$construction = is_array($c_u) ? ( (int) $c_u[1] & 0x0F ) : 0;
				$pos += 2;
			}
			$ref_u = unpack('n', substr($bytes, $pos, 2));
			$data_ref = is_array($ref_u) ? (int) $ref_u[1] : 0;
			$pos += 2;
			$base = self::read_sized($bytes, $pos, $base_size);
			$pos += $base_size;
			$extent_u = unpack('n', substr($bytes, $pos, 2));
			$extents_n = is_array($extent_u) ? (int) $extent_u[1] : 0;
			$pos += 2;
			if ($extents_n < 1) {
				return null;
			}
			$extents = [];
			for ($e = 0; $e < $extents_n; $e++) {
				$index = 0;
				if ($index_size > 0) {
					$index = self::read_sized($bytes, $pos, $index_size);
					$pos += $index_size;
				}
				$extent_off = self::read_sized($bytes, $pos, $offset_size);
				$pos += $offset_size;
				$extent_len = self::read_sized($bytes, $pos, $length_size);
				$pos += $length_size;
				$extents[] = [
					'index'  => $index,
					'offset' => $extent_off,
					'length' => $extent_len,
				];
			}
			$items[ $id ] = [
				'construction' => $construction,
				'data_ref'     => $data_ref,
				'base'         => $base,
				'extents'      => $extents,
			];
		}
		return [
			'version'     => $version,
			'offset_size' => $offset_size,
			'length_size' => $length_size,
			'base_size'   => $base_size,
			'index_size'  => $index_size,
			'items'       => $items,
		];
	}

	/**
	 * @param array{construction: int, data_ref: int, base: int, extents: list<array{index: int, offset: int, length: int}>} $item
	 */
	private static function iloc_item_bytes(string $bytes, array $item): string {
		$out = '';
		foreach ($item['extents'] as $i => $extent) {
			$off = $item['base'] + $extent['offset'];
			if ($i === 0 && $item['base'] > 0 && $extent['offset'] === 0) {
				$off = $item['base'];
			}
			if ($off < 0 || $extent['length'] < 1 || $off + $extent['length'] > strlen($bytes)) {
				return '';
			}
			$out .= substr($bytes, $off, $extent['length']);
		}
		return $out;
	}

	/**
	 * @param array{type: string, start: int, size: int, header: int} $iinf_box
	 */
	private static function find_infe_raw(string $bytes, array $iinf_box, int $item_id): ?string {
		$start = $iinf_box['start'] + $iinf_box['header'] + 4;
		$version = ord($bytes[ $iinf_box['start'] + $iinf_box['header'] ]);
		$start += $version === 0 ? 2 : 4;
		$end = $iinf_box['start'] + $iinf_box['size'];
		$children = self::child_boxes($bytes, $start, $end);
		if ($children === null) {
			return null;
		}
		foreach ($children as $child) {
			if ($child['type'] !== 'infe') {
				continue;
			}
			$parsed = self::parse_infe($bytes, $child['start'] + $child['header'], $child['start'] + $child['size']);
			if ($parsed !== null && (int) $parsed['id'] === $item_id) {
				return substr($bytes, $child['start'], $child['size']);
			}
		}
		return null;
	}

	/**
	 * @param array{type: string, content_type: string, name: string} $info
	 */
	private static function build_infe(int $id, array $info): string {
		$payload = pack('n', $id) . pack('n', 0) . $info['type'] . $info['name'] . "\0";
		if ($info['type'] === 'mime') {
			$payload .= $info['content_type'] . "\0\0";
		}
		return pack('N', strlen($payload) + 12) . 'infe' . "\x02\0\0\0" . $payload;
	}

	/**
	 * @param list<string> $infe_boxes
	 */
	private static function build_iinf(int $version, array $infe_boxes): string {
		$count = count($infe_boxes);
		$body  = $version === 0 ? pack('n', $count) : pack('N', $count);
		foreach ($infe_boxes as $box) {
			$body .= $box;
		}
		$full = chr($version) . "\0\0\0" . $body;
		return pack('N', strlen($full) + 8) . 'iinf' . $full;
	}

	/**
	 * @param array{version: int, offset_size: int, length_size: int, base_size: int, index_size: int, items: array<int, mixed>} $iloc
	 * @param array<int, array{construction: int, data_ref: int, base: int, extents: list<array{index: int, offset: int, length: int}>}> $items
	 * @param array<int, mixed> $unused
	 */
	private static function build_iloc(array $iloc, array $items, array $unused): ?string {
		unset($unused);
		$version = (int) $iloc['version'];
		$offset_size = (int) $iloc['offset_size'];
		$length_size = (int) $iloc['length_size'];
		$base_size = (int) $iloc['base_size'];
		$index_size = (int) $iloc['index_size'];
		if ($offset_size < 4) {
			$offset_size = 4;
		}
		if ($length_size < 4) {
			$length_size = 4;
		}
		$body = chr(( $offset_size << 4 ) | $length_size) . chr(( $base_size << 4 ) | ( ( $version === 1 || $version === 2 ) ? $index_size : 0 ));
		$count = count($items);
		$body .= $version < 2 ? pack('n', $count) : pack('N', $count);
		ksort($items);
		foreach ($items as $id => $item) {
			$body .= $version < 2 ? pack('n', (int) $id) : pack('N', (int) $id);
			if ($version === 1 || $version === 2) {
				$body .= pack('n', (int) $item['construction']);
			}
			$body .= pack('n', (int) $item['data_ref']);
			$base_bin = self::write_sized((int) $item['base'], $base_size);
			if ($base_bin === null && $base_size > 0) {
				return null;
			}
			$body .= $base_bin ?? '';
			$body .= pack('n', count($item['extents']));
			foreach ($item['extents'] as $extent) {
				if ($index_size > 0) {
					$index_bin = self::write_sized((int) $extent['index'], $index_size);
					if ($index_bin === null) {
						return null;
					}
					$body .= $index_bin;
				}
				$off_bin = self::write_sized((int) $extent['offset'], $offset_size);
				$len_bin = self::write_sized((int) $extent['length'], $length_size);
				if ($off_bin === null || $len_bin === null) {
					return null;
				}
				$body .= $off_bin . $len_bin;
			}
		}
		$full = chr($version) . "\0\0\0" . $body;
		return pack('N', strlen($full) + 8) . 'iloc' . $full;
	}

	/**
	 * @param array{type: string, start: int, size: int, header: int}|null $iref_box
	 * @param list<int> $new_ids
	 * @param list<int> $drop_ids
	 */
	private static function build_iref(?array $iref_box, string $bytes, int $primary, array $new_ids, array $drop_ids): string {
		$version = 0;
		$kept = '';
		if ($iref_box !== null) {
			$version = ord($bytes[ $iref_box['start'] + $iref_box['header'] ]);
			$inner = self::child_boxes($bytes, $iref_box['start'] + $iref_box['header'] + 4, $iref_box['start'] + $iref_box['size']);
			if (is_array($inner)) {
				foreach ($inner as $child) {
					$payload = substr($bytes, $child['start'] + $child['header'], $child['size'] - $child['header']);
					$from = $version === 0 ? ( unpack('n', substr($payload, 0, 2))[1] ?? 0 ) : ( unpack('N', substr($payload, 0, 4))[1] ?? 0 );
					if (in_array((int) $from, $drop_ids, true)) {
						continue;
					}
					$kept .= substr($bytes, $child['start'], $child['size']);
				}
			}
		}
		$id_pack = $version === 0 ? 'n' : 'N';
		foreach ($new_ids as $id) {
			$payload = pack($id_pack, (int) $id) . pack('n', 1) . pack($id_pack, $primary);
			$kept .= pack('N', strlen($payload) + 8) . 'cdsc' . $payload;
		}
		if ($kept === '') {
			return '';
		}
		$full = chr($version) . "\0\0\0" . $kept;
		return pack('N', strlen($full) + 8) . 'iref' . $full;
	}

	/**
	 * @param array{construction: int, data_ref: int, base: int, extents: list<array{index: int, offset: int, length: int}>} $item
	 * @return array{construction: int, data_ref: int, base: int, extents: list<array{index: int, offset: int, length: int}>}
	 */
	private static function shift_iloc_item(array $item, int $delta, int $meta_start): array {
		if ($delta === 0 || (int) $item['construction'] !== 0) {
			return $item;
		}
		if ((int) $item['base'] > $meta_start) {
			$item['base'] = (int) $item['base'] + $delta;
			return $item;
		}
		foreach ($item['extents'] as $i => $extent) {
			$abs = (int) $item['base'] + (int) $extent['offset'];
			if ($abs > $meta_start) {
				$item['extents'][ $i ]['offset'] = (int) $extent['offset'] + $delta;
			}
		}
		return $item;
	}

	private static function write_sized(int $value, int $size): ?string {
		if ($size === 0) {
			return $value === 0 ? '' : null;
		}
		$max = ( 1 << ( 8 * $size ) ) - 1;
		if ($size >= 8) {
			$max = PHP_INT_MAX;
		}
		if ($value < 0 || $value > $max) {
			return null;
		}
		$out = '';
		for ($i = $size - 1; $i >= 0; $i--) {
			$out .= chr(( $value >> ( 8 * $i ) ) & 0xFF);
		}
		return $out;
	}

	/**
	 * @return array{format: string, readable: bool, exif: string|null, xmp: string|null, iptc_app13: string|null, error: string}
	 */
	private static function ok(string $format, ?string $exif, ?string $xmp, ?string $iptc): array {
		return [
			'format'     => $format,
			'readable'   => true,
			'exif'       => $exif,
			'xmp'        => $xmp,
			'iptc_app13' => $iptc,
			'error'      => '',
		];
	}

	/**
	 * @return array{format: string, readable: bool, exif: string|null, xmp: string|null, iptc_app13: string|null, error: string}
	 */
	private static function fail(string $format, string $error): array {
		return [
			'format'     => $format,
			'readable'   => false,
			'exif'       => null,
			'xmp'        => null,
			'iptc_app13' => null,
			'error'      => $error,
		];
	}
}
