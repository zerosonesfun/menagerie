<?php
/**
 * Signed on-demand image URLs.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Delivery;

use Menagerie\Settings\Registry;

if (! defined('ABSPATH')) {
	exit;
}

final class ImageUrls {
	public function __construct(
		private Registry $registry,
		private SourceResolver $sources,
		private DerivativeGenerator $generator
	) {
	}

	/**
	 * @param array<string, mixed> $source
	 */
	public function build(array $source, int $width, int $height, bool $crop, string $format): ?string {
		$format = $this->normalize_format($format);
		if ($format === null) {
			return null;
		}
		$dims = $this->generator->target_dimensions($source, $width, $height, $crop);
		if ($dims === null) {
			return null;
		}

		$attachment_id = (int) ($source['attachment_id'] ?? 0);
		$relative      = (string) ($source['relative'] ?? '');
		if ($relative === '') {
			return null;
		}

		// Prefixed keys avoid WordPress public query vars such as p, w, and s.
		$args = [
			'menagerie_image' => '1',
			'mi_a'            => (string) $attachment_id,
			'mi_p'            => $relative,
			'mi_w'            => (string) $dims['width'],
			'mi_h'            => (string) $dims['height'],
			'mi_c'            => $crop ? '1' : '0',
			'mi_f'            => $format,
		];
		$args['mi_s'] = $this->sign($args);

		return add_query_arg($args, home_url('/'));
	}

	/**
	 * @param array<string, string> $args
	 */
	public function sign(array $args): string {
		$payload = implode(
			'|',
			[
				(string) ($args['mi_a'] ?? '0'),
				(string) ($args['mi_p'] ?? ''),
				(string) ($args['mi_w'] ?? '0'),
				(string) ($args['mi_h'] ?? '0'),
				(string) ($args['mi_c'] ?? '0'),
				(string) ($args['mi_f'] ?? ''),
			]
		);
		return hash_hmac('sha256', $payload, wp_salt('nonce') . '|menagerie_image');
	}

	/**
	 * @param array<string, mixed> $query
	 */
	public function signature_valid(array $query): bool {
		foreach ([ 'mi_s', 'mi_a', 'mi_p', 'mi_w', 'mi_h', 'mi_c', 'mi_f' ] as $key) {
			if (isset($query[ $key ]) && ! is_scalar($query[ $key ])) {
				return false;
			}
		}
		$sig = isset($query['mi_s']) ? (string) $query['mi_s'] : '';
		if ($sig === '' || ! preg_match('/^[a-f0-9]{64}$/', $sig)) {
			return false;
		}
		$args = [
			'mi_a' => isset($query['mi_a']) ? (string) $query['mi_a'] : '0',
			'mi_p' => isset($query['mi_p']) ? (string) $query['mi_p'] : '',
			'mi_w' => isset($query['mi_w']) ? (string) $query['mi_w'] : '0',
			'mi_h' => isset($query['mi_h']) ? (string) $query['mi_h'] : '0',
			'mi_c' => isset($query['mi_c']) ? (string) $query['mi_c'] : '0',
			'mi_f' => isset($query['mi_f']) ? (string) $query['mi_f'] : '',
		];
		return hash_equals($this->sign($args), $sig);
	}

	public function preferred_modern_format(): ?string {
		$settings = $this->registry->get();
		if (! empty($settings['deliver_avif']) && $this->generator->can_encode('avif')) {
			return 'avif';
		}
		if (! empty($settings['deliver_webp']) && $this->generator->can_encode('webp')) {
			return 'webp';
		}
		return null;
	}

	/**
	 * Fallback format older browsers can display.
	 *
	 * @param array<string, mixed> $source
	 */
	public function fallback_format(array $source): string {
		$mime = (string) ($source['mime'] ?? '');
		if ($mime === 'image/png') {
			return $this->generator->can_encode('png') ? 'png' : 'jpg';
		}
		if ($mime === 'image/jpeg') {
			return 'jpg';
		}
		// Modern originals fall back to JPEG when companions are the compatibility path.
		if ($this->generator->can_encode('jpg')) {
			return 'jpg';
		}
		if ($mime === 'image/webp') {
			return 'webp';
		}
		if ($mime === 'image/avif') {
			return 'avif';
		}
		return 'jpg';
	}

	public function normalize_format(string $format): ?string {
		$format = strtolower($format);
		return in_array($format, [ 'jpg', 'jpeg', 'png', 'webp', 'avif' ], true)
			? ($format === 'jpeg' ? 'jpg' : $format)
			: null;
	}

	/**
	 * Candidate widths for srcset, never larger than the original.
	 *
	 * @return list<int>
	 */
	public function candidate_widths(int $original_width, int $display_width = 0): array {
		$ladder = [ 320, 480, 640, 768, 1024, 1280, 1536, 1920, 2560 ];
		$widths = [];
		foreach ($ladder as $w) {
			if ($w < $original_width) {
				$widths[ $w ] = $w;
			}
		}
		if ($display_width > 0 && $display_width < $original_width) {
			$widths[ $display_width ] = $display_width;
			$retina = min($original_width, $display_width * 2);
			if ($retina > $display_width) {
				$widths[ $retina ] = $retina;
			}
		}
		$widths[ $original_width ] = $original_width;
		$out = array_values($widths);
		sort($out, SORT_NUMERIC);
		// Keep the set small: drop intermediate ladder steps if we already have many.
		if (count($out) > 8) {
			$out = array_values(
				array_unique(
					[
						$out[0],
						$out[ (int) floor(count($out) * 0.25) ],
						$out[ (int) floor(count($out) * 0.5) ],
						$out[ (int) floor(count($out) * 0.75) ],
						$out[ count($out) - 1 ],
						$display_width > 0 ? min($original_width, $display_width) : $out[0],
					]
				)
			);
			sort($out, SORT_NUMERIC);
		}
		return $out;
	}
}
