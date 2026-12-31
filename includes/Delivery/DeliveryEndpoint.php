<?php
/**
 * Serve signed derivative requests, generating and caching on first use.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Delivery;

use Menagerie\Settings\Registry;

if (! defined('ABSPATH')) {
	exit;
}

final class DeliveryEndpoint {
	public function __construct(
		private Registry $registry,
		private SourceResolver $sources,
		private CacheStore $cache,
		private DerivativeGenerator $generator,
		private ImageUrls $urls,
		private AccessTracker $access,
		private \Menagerie\Upload\GpsPrivacy $privacy
	) {
	}

	public function register(): void {
		add_action('template_redirect', [$this, 'maybe_serve'], -100);
		add_action('template_redirect', [$this, 'maybe_serve_missing_size'], -90);
	}

	public function maybe_serve(): void {
		if (! isset($_GET['menagerie_image'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if (! $this->registry->on_demand_enabled()) {
			status_header(404);
			exit;
		}

		$query = wp_unslash($_GET); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if (! is_array($query) || ! $this->urls->signature_valid($query)) {
			status_header(403);
			exit;
		}

		$attachment_id = isset($query['mi_a']) && is_scalar($query['mi_a']) ? (int) $query['mi_a'] : 0;
		$relative      = isset($query['mi_p']) && is_scalar($query['mi_p']) ? (string) $query['mi_p'] : '';
		$width         = isset($query['mi_w']) && is_scalar($query['mi_w']) ? (int) $query['mi_w'] : 0;
		$height        = isset($query['mi_h']) && is_scalar($query['mi_h']) ? (int) $query['mi_h'] : 0;
		$crop          = isset($query['mi_c']) && is_scalar($query['mi_c']) && (string) $query['mi_c'] === '1';
		$format        = $this->urls->normalize_format(isset($query['mi_f']) && is_scalar($query['mi_f']) ? (string) $query['mi_f'] : '');

		if ($format === null || $relative === '' || str_contains($relative, '..') || str_contains($relative, "\0")) {
			status_header(400);
			exit;
		}
		if ($width < 1 || $height < 1 || $width > DerivativeGenerator::MAX_EDGE || $height > DerivativeGenerator::MAX_EDGE) {
			status_header(400);
			exit;
		}

		$source = $this->sources->from_relative($relative, $attachment_id);
		if ($source === null) {
			status_header(404);
			exit;
		}

		$this->serve_source($source, $width, $height, $crop, $format);
	}

	/**
	 * If WordPress receives a request for a missing -WxH size file, generate it.
	 */
	public function maybe_serve_missing_size(): void {
		if (! $this->registry->on_demand_enabled() || is_admin()) {
			return;
		}
		if (isset($_GET['menagerie_image'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$uri  = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI'])) : '';
		$path = wp_parse_url($uri, PHP_URL_PATH);
		if (! is_string($path) || $path === '') {
			return;
		}
		$path = rawurldecode($path);
		if (! preg_match('/-(\d+)x(\d+)\.(jpe?g|png|webp|avif)$/i', $path, $m)) {
			return;
		}

		$uploads = wp_get_upload_dir();
		if (! empty($uploads['error']) || empty($uploads['baseurl']) || empty($uploads['basedir'])) {
			return;
		}
		$base_path = wp_parse_url((string) $uploads['baseurl'], PHP_URL_PATH);
		if (! is_string($base_path) || $base_path === '' || ! str_starts_with($path, trailingslashit($base_path))) {
			return;
		}

		$rel = ltrim(substr($path, strlen($base_path)), '/');
		if ($rel === '' || str_contains($rel, '..') || str_contains($rel, "\0")) {
			return;
		}

		$requested = path_join((string) $uploads['basedir'], $rel);
		if (is_readable($requested)) {
			return;
		}

		$width  = (int) $m[1];
		$height = (int) $m[2];
		if ($width < 1 || $height < 1 || $width > DerivativeGenerator::MAX_EDGE || $height > DerivativeGenerator::MAX_EDGE) {
			return;
		}

		$ext    = strtolower($m[3]);
		$format = $ext === 'jpeg' || $ext === 'jpg' ? 'jpg' : $ext;
		if ($this->urls->normalize_format($format) === null) {
			return;
		}

		$orig_rel = preg_replace('/-\d+x\d+(?=\.[a-zA-Z0-9]+$)/', '', $rel);
		if (! is_string($orig_rel) || $orig_rel === '' || $orig_rel === $rel) {
			return;
		}
		$orig_url = trailingslashit((string) $uploads['baseurl']) . str_replace('%2F', '/', rawurlencode($orig_rel));
		$source   = $this->sources->from_url($orig_url);
		if ($source === null) {
			$source = $this->sources->from_path(path_join((string) $uploads['basedir'], $orig_rel), 0);
		}
		if ($source === null) {
			return;
		}

		$crop = $this->missing_size_should_crop($source, $width, $height);
		if (! $this->missing_size_is_allowed($source, $width, $height, $crop)) {
			return;
		}
		$this->serve_source($source, $width, $height, $crop, $format, true);
	}

	/**
	 * WordPress size filenames store output dimensions. Crop only when a fit
	 * would not produce the requested box, as with a square thumbnail.
	 *
	 * @param array<string, mixed> $source
	 */
	private function missing_size_should_crop(array $source, int $width, int $height): bool {
		$fit = $this->generator->target_dimensions($source, $width, $height, false);
		if ($fit === null) {
			return false;
		}
		return $fit['width'] !== $width || $fit['height'] !== $height;
	}

	/**
	 * Unsigned size URLs may only request registered WordPress sizes or the
	 * responsive width ladder. Arbitrary -WxH values must not trigger encodes.
	 *
	 * @param array<string, mixed> $source
	 */
	private function missing_size_is_allowed(array $source, int $width, int $height, bool $crop): bool {
		if ($width === (int) $source['width'] && $height === (int) $source['height']) {
			return true;
		}

		foreach (wp_get_registered_image_subsizes() as $info) {
			if (! is_array($info)) {
				continue;
			}
			$size_crop = ! empty($info['crop']) && (int) ($info['width'] ?? 0) > 0 && (int) ($info['height'] ?? 0) > 0;
			$dims      = $this->generator->target_dimensions(
				$source,
				(int) ($info['width'] ?? 0),
				(int) ($info['height'] ?? 0),
				$size_crop
			);
			if ($dims !== null && $dims['width'] === $width && $dims['height'] === $height) {
				return true;
			}
		}

		if ($crop) {
			return false;
		}

		foreach ($this->urls->candidate_widths((int) $source['width']) as $candidate) {
			$dims = $this->generator->target_dimensions($source, $candidate, 0, false);
			if ($dims !== null && $dims['width'] === $width && $dims['height'] === $height) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Cap unsigned missing-size encodes so a crawler cannot fill the cache.
	 */
	private function allow_unsigned_generation(): bool {
		// Site-wide cap: shared hosts often put every visitor behind one proxy address.
		$key = 'menagerie_gen_unsigned';
		$n   = (int) get_transient($key);
		if ($n >= 60) {
			return false;
		}
		set_transient($key, $n + 1, MINUTE_IN_SECONDS);
		return true;
	}

	/**
	 * @param array<string, mixed> $source
	 */
	private function serve_source(array $source, int $width, int $height, bool $crop, string $format, bool $unsigned = false): void {
		$settings = $this->registry->get();
		$quality  = (int) ($settings['converter_quality'] ?? 85);
		$format   = $this->urls->normalize_format($format) ?? 'jpg';

		if ($format === 'webp' && empty($settings['deliver_webp'])) {
			$format = $this->urls->fallback_format($source);
		}
		if ($format === 'avif' && empty($settings['deliver_avif'])) {
			$format = $this->urls->fallback_format($source);
		}
		if (! $this->generator->can_encode($format)) {
			$format = $this->urls->fallback_format($source);
		}

		$attachment_id = isset($source['attachment_id']) ? (int) $source['attachment_id'] : 0;
		if ($this->privacy->attachment_blocks_derivatives($attachment_id)) {
			status_header(404);
			exit;
		}

		$dims = $this->generator->target_dimensions($source, $width, $height, $crop);
		if ($dims === null) {
			$this->stream_original($source, false);
		}

		$key  = $this->cache->cache_key($source, $dims['width'], $dims['height'], $crop, $format, $quality);
		if ($this->privacy->enabled()) {
			$key = hash('sha256', $key . '|gps1');
		}
		$path = $this->cache->derivative_path($key, $format);

		$mime = (string) $this->cache->mime_for_format($format);

		if ($this->cache->is_valid_file($path)) {
			$this->access->touch($key);
			$this->stream_file((string) $path, $mime);
		}

		if ($unsigned && ! $this->allow_unsigned_generation()) {
			$this->stream_original($source, false);
		}

		$serve = null;
		$lock  = $this->cache->acquire_lock($key);
		if ($lock !== null) {
			try {
				if ($this->cache->is_valid_file($path)) {
					$this->access->touch($key);
					$serve = (string) $path;
				} else {
					$bytes = $this->generator->encode_to_bytes(
						$source,
						$dims['width'],
						$dims['height'],
						$crop,
						$format,
						$quality
					);
					if (is_string($bytes) && is_string($path) && $this->cache->atomic_write($path, $bytes)) {
						$this->cache->remember_source($source, $key, $format);
						$this->cache->note_generated(strlen($bytes), (string) $source['identity']);
						$this->access->touch($key);
						$serve = $path;
					}
				}
			} finally {
				$this->cache->release_lock($lock, $key);
			}
		}

		if (is_string($serve) && $serve !== '') {
			$this->stream_file($serve, $mime);
		}

		$this->stream_original($source, false);
	}

	/**
	 * @param array<string, mixed> $source
	 */
	private function stream_original(array $source, bool $immutable = false): void {
		$path = isset($source['path']) ? (string) $source['path'] : '';
		$mime = isset($source['mime']) ? (string) $source['mime'] : 'application/octet-stream';
		if ($path === '' || ! is_readable($path)) {
			status_header(404);
			exit;
		}
		$this->stream_file($path, $mime, $immutable);
	}

	private function stream_file(string $path, string $mime, bool $immutable = true): void {
		if (! is_readable($path)) {
			status_header(404);
			exit;
		}
		$size = @filesize($path);
		$safe_mime = sanitize_mime_type($mime);
		header('Content-Type: ' . ( $safe_mime !== '' ? $safe_mime : 'application/octet-stream' ));
		header('X-Content-Type-Options: nosniff');
		if ($immutable) {
			header('Cache-Control: public, max-age=31536000, immutable');
			header('Expires: ' . gmdate('D, d M Y H:i:s', time() + YEAR_IN_SECONDS) . ' GMT');
		} else {
			// Fallback originals must not be cached as the requested derivative.
			header('Cache-Control: public, max-age=60');
			header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 60) . ' GMT');
		}
		if ($size !== false) {
			header('Content-Length: ' . (string) $size);
		}
		$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_METHOD']))) : 'GET';
		if ($method !== 'HEAD') {
			readfile($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		}
		exit;
	}
}
