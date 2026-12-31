<?php
/**
 * Resolve a local raster image from an attachment ID or a same-site URL.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Delivery;

use Menagerie\Settings\Registry;

if (! defined('ABSPATH')) {
	exit;
}

final class SourceResolver {
	/** @var list<string> */
	private const RASTER_MIMES = [
		'image/jpeg',
		'image/png',
		'image/webp',
		'image/avif',
		'image/gif',
	];

	/** @var array<string, array<string, mixed>|null> */
	private array $url_cache = [];

	public function __construct(
		private Registry $registry
	) {
	}

	/**
	 * @return array{
	 *   path: string,
	 *   url: string,
	 *   mime: string,
	 *   width: int,
	 *   height: int,
	 *   mtime: int,
	 *   bytes: int,
	 *   attachment_id: int,
	 *   identity: string,
	 *   relative: string
	 * }|null
	 */
	public function from_attachment(int $attachment_id): ?array {
		if ($attachment_id <= 0 || ! wp_attachment_is_image($attachment_id)) {
			return null;
		}

		$path = get_attached_file($attachment_id, true);
		if (! is_string($path) || $path === '') {
			return null;
		}

		$resolved = $this->from_path($path, $attachment_id);
		if ($resolved === null) {
			return null;
		}

		$url = wp_get_attachment_url($attachment_id);
		if (is_string($url) && $url !== '') {
			$resolved['url'] = $url;
		}

		return $resolved;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function from_url(string $url): ?array {
		$url = trim($url);
		if ($url === '' || array_key_exists($url, $this->url_cache)) {
			return $this->url_cache[ $url ] ?? null;
		}

		if ($this->is_excluded_url($url) || $this->is_delivery_url($url)) {
			$this->url_cache[ $url ] = null;
			return null;
		}

		$normalized = $this->normalize_url($url);
		if ($normalized === null || ! $this->is_local_url($normalized)) {
			$this->url_cache[ $url ] = null;
			return null;
		}

		$attachment_id = attachment_url_to_postid($normalized);
		if ($attachment_id <= 0) {
			$attachment_id = $this->attachment_id_from_sized_url($normalized);
		}
		if ($attachment_id > 0) {
			$found = $this->from_attachment($attachment_id);
			$this->url_cache[ $url ] = $found;
			return $found;
		}

		$path = $this->path_from_local_url($normalized);
		if ($path === null) {
			$stripped = $this->strip_size_suffix_url($normalized);
			if ($stripped !== $normalized) {
				$path = $this->path_from_local_url($stripped);
			}
		}
		if ($path === null) {
			$this->url_cache[ $url ] = null;
			return null;
		}

		$found = $this->from_path($path, 0);
		$this->url_cache[ $url ] = $found;
		return $found;
	}

	/**
	 * Resolve a path that must stay inside the WordPress tree or uploads dir.
	 *
	 * @return array<string, mixed>|null
	 */
	public function from_path(string $path, int $attachment_id = 0): ?array {
		$real = $this->safe_realpath($path);
		if ($real === null || ! is_readable($real)) {
			return null;
		}

		$mime = $this->mime_from_file($real);
		if (! in_array($mime, self::RASTER_MIMES, true)) {
			return null;
		}
		if ($mime === 'image/gif' && $this->gif_is_animated($real)) {
			return null;
		}

		$size = @getimagesize($real);
		if (! is_array($size) || empty($size[0]) || empty($size[1])) {
			return null;
		}

		$mtime = @filemtime($real);
		$bytes = @filesize($real);
		if ($mtime === false || $bytes === false || $bytes < 1) {
			return null;
		}

		$relative = $this->relative_key($real);
		if ($relative === '') {
			return null;
		}

		$url = $this->url_from_path($real);
		if ($url === '') {
			return null;
		}

		if ($this->is_excluded_url($url) || $this->is_excluded_url($relative)) {
			return null;
		}

		$identity = ($attachment_id > 0 ? 'a' . $attachment_id : 'p') . '|' . $relative;

		return [
			'path'          => $real,
			'url'           => $url,
			'mime'          => $mime,
			'width'         => (int) $size[0],
			'height'        => (int) $size[1],
			'mtime'         => (int) $mtime,
			'bytes'         => (int) $bytes,
			'attachment_id' => max(0, $attachment_id),
			'identity'      => $identity,
			'relative'      => $relative,
		];
	}

	/**
	 * Resolve a signed relative key back to a source. Never accepts absolute paths.
	 *
	 * @return array<string, mixed>|null
	 */
	public function from_relative(string $relative, int $attachment_id = 0): ?array {
		$relative = str_replace('\\', '/', $relative);
		if ($relative === '' || str_starts_with($relative, '//') || preg_match('#^[a-zA-Z]:#', $relative) === 1) {
			return null;
		}
		$relative = ltrim($relative, '/');
		if ($relative === '' || str_contains($relative, '..') || str_contains($relative, "\0")) {
			return null;
		}

		if ($attachment_id > 0) {
			$from_attachment = $this->from_attachment($attachment_id);
			if ($from_attachment !== null) {
				return $from_attachment;
			}
		}

		$path = $this->path_from_relative($relative);
		if ($path === null) {
			return null;
		}

		return $this->from_path($path, $attachment_id);
	}

	public function is_delivery_url(string $url): bool {
		return str_contains($url, 'menagerie_image=') || str_contains($url, '/menagerie-image/');
	}

	public function is_excluded_url(string $url): bool {
		$settings = $this->registry->get();
		$raw      = isset($settings['image_exclusions']) ? (string) $settings['image_exclusions'] : '';
		if ($raw === '') {
			return false;
		}
		foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
			$line = trim((string) $line);
			if ($line !== '' && stripos($url, $line) !== false) {
				return true;
			}
		}
		return false;
	}

	public function mime_from_file(string $path): string {
		$check = wp_check_filetype($path);
		$mime  = isset($check['type']) ? (string) $check['type'] : '';

		$info = @getimagesize($path);
		if (is_array($info) && ! empty($info['mime']) && is_string($info['mime'])) {
			return $info['mime'];
		}

		return $mime;
	}

	private function attachment_id_from_sized_url(string $url): int {
		$stripped = $this->strip_size_suffix_url($url);
		if ($stripped === $url) {
			return 0;
		}
		$id = attachment_url_to_postid($stripped);
		return $id > 0 ? $id : 0;
	}

	private function strip_size_suffix_url(string $url): string {
		$parts = wp_parse_url($url);
		if (! is_array($parts) || empty($parts['path'])) {
			return $url;
		}
		$path = (string) $parts['path'];
		$new  = preg_replace('/-\d+x\d+(?=\.[a-zA-Z0-9]+$)/', '', $path);
		if (! is_string($new) || $new === $path) {
			return $url;
		}
		$parts['path'] = $new;
		return $this->build_url($parts);
	}

	private function normalize_url(string $url): ?string {
		if (str_starts_with($url, '//')) {
			$url = (is_ssl() ? 'https:' : 'http:') . $url;
		}
		if (str_starts_with($url, '/')) {
			$url = home_url($url);
		}
		$url = esc_url_raw($url);
		return $url !== '' ? $url : null;
	}

	private function is_local_url(string $url): bool {
		$host = wp_parse_url($url, PHP_URL_HOST);
		if (! is_string($host) || $host === '') {
			return true;
		}
		$hosts = [];
		foreach ([ home_url(), site_url(), content_url(), (string) (wp_get_upload_dir()['baseurl'] ?? '') ] as $candidate) {
			$h = wp_parse_url($candidate, PHP_URL_HOST);
			if (is_string($h) && $h !== '') {
				$hosts[ strtolower($h) ] = true;
			}
		}
		return isset($hosts[ strtolower($host) ]);
	}

	private function path_from_local_url(string $url): ?string {
		$path = wp_parse_url($url, PHP_URL_PATH);
		if (! is_string($path) || $path === '') {
			return null;
		}
		$path = rawurldecode($path);

		$uploads = wp_get_upload_dir();
		if (empty($uploads['error']) && ! empty($uploads['baseurl']) && ! empty($uploads['basedir'])) {
			$base_path = wp_parse_url((string) $uploads['baseurl'], PHP_URL_PATH);
			if (is_string($base_path) && $base_path !== '' && str_starts_with($path, trailingslashit($base_path))) {
				$rel = ltrim(substr($path, strlen($base_path)), '/');
				return $this->safe_realpath(path_join((string) $uploads['basedir'], $rel));
			}
		}

		$content_path = wp_parse_url(content_url(), PHP_URL_PATH);
		if (is_string($content_path) && $content_path !== '' && str_starts_with($path, trailingslashit($content_path))) {
			$rel = ltrim(substr($path, strlen($content_path)), '/');
			return $this->safe_realpath(path_join(WP_CONTENT_DIR, $rel));
		}

		$site_path = wp_parse_url(home_url('/'), PHP_URL_PATH);
		$site_path = is_string($site_path) ? untrailingslashit($site_path) : '';
		$rel       = $path;
		if ($site_path !== '' && $site_path !== '/' && ($path === $site_path || str_starts_with($path, trailingslashit($site_path)))) {
			$rel = substr($path, strlen($site_path));
		}
		$rel = ltrim((string) $rel, '/');
		if ($rel === '') {
			return null;
		}
		return $this->safe_realpath(path_join(ABSPATH, $rel));
	}

	private function path_from_relative(string $relative): ?string {
		$relative = ltrim(str_replace('\\', '/', $relative), '/');
		if ($relative === '' || str_contains($relative, '..') || str_contains($relative, "\0")) {
			return null;
		}

		$uploads = wp_get_upload_dir();
		if (str_starts_with($relative, 'uploads/')) {
			if (! empty($uploads['error']) || empty($uploads['basedir'])) {
				return null;
			}
			return $this->safe_realpath(path_join((string) $uploads['basedir'], substr($relative, strlen('uploads/'))));
		}
		if (str_starts_with($relative, 'content/')) {
			return $this->safe_realpath(path_join(WP_CONTENT_DIR, substr($relative, strlen('content/'))));
		}
		if (str_starts_with($relative, 'site/')) {
			return $this->safe_realpath(path_join(ABSPATH, substr($relative, strlen('site/'))));
		}

		if (empty($uploads['error']) && ! empty($uploads['basedir'])) {
			$candidate = $this->safe_realpath(path_join((string) $uploads['basedir'], $relative));
			if ($candidate !== null) {
				return $candidate;
			}
		}
		$content = $this->safe_realpath(path_join(WP_CONTENT_DIR, $relative));
		if ($content !== null) {
			return $content;
		}
		return $this->safe_realpath(path_join(ABSPATH, $relative));
	}

	private function url_from_path(string $path): string {
		$path    = $this->normalize_existing($path);
		$uploads = wp_get_upload_dir();
		if (empty($uploads['error']) && ! empty($uploads['basedir']) && ! empty($uploads['baseurl'])) {
			$basedir = $this->normalize_existing((string) $uploads['basedir']);
			if ($path === $basedir || str_starts_with($path, trailingslashit($basedir))) {
				$rel = ltrim(substr($path, strlen($basedir)), '/');
				return trailingslashit((string) $uploads['baseurl']) . str_replace('%2F', '/', rawurlencode($rel));
			}
		}

		$content = $this->normalize_existing(WP_CONTENT_DIR);
		if ($content !== '' && str_starts_with($path, trailingslashit($content))) {
			$rel = ltrim(substr($path, strlen($content)), '/');
			return trailingslashit(content_url()) . str_replace('%2F', '/', rawurlencode($rel));
		}

		$root = $this->normalize_existing(ABSPATH);
		if ($root !== '' && str_starts_with($path, trailingslashit($root))) {
			$rel = ltrim(substr($path, strlen($root)), '/');
			return home_url('/' . str_replace('%2F', '/', rawurlencode($rel)));
		}

		return '';
	}

	private function relative_key(string $path): string {
		$path = $this->normalize_existing($path);
		$uploads = wp_get_upload_dir();
		if (empty($uploads['error']) && ! empty($uploads['basedir'])) {
			$basedir = $this->normalize_existing((string) $uploads['basedir']);
			if ($basedir !== '' && str_starts_with($path, trailingslashit($basedir))) {
				return 'uploads/' . ltrim(substr($path, strlen($basedir)), '/');
			}
		}
		$content = $this->normalize_existing(WP_CONTENT_DIR);
		if ($content !== '' && str_starts_with($path, trailingslashit($content))) {
			return 'content/' . ltrim(substr($path, strlen($content)), '/');
		}
		$root = $this->normalize_existing(ABSPATH);
		if ($root !== '' && str_starts_with($path, trailingslashit($root))) {
			return 'site/' . ltrim(substr($path, strlen($root)), '/');
		}
		return '';
	}

	private function normalize_existing(string $path): string {
		$real = realpath($path);
		if ($real !== false) {
			return wp_normalize_path($real);
		}
		return wp_normalize_path($path);
	}

	private function safe_realpath(string $path): ?string {
		if ($path === '' || str_contains($path, "\0")) {
			return null;
		}
		$real = realpath($path);
		if ($real === false) {
			return null;
		}
		$real = wp_normalize_path($real);
		if (! is_file($real)) {
			return null;
		}

		$roots = [ wp_normalize_path(ABSPATH), wp_normalize_path(WP_CONTENT_DIR) ];
		$uploads = wp_get_upload_dir();
		if (empty($uploads['error']) && ! empty($uploads['basedir'])) {
			$roots[] = wp_normalize_path((string) $uploads['basedir']);
		}

		foreach ($roots as $root) {
			$root_real = realpath($root);
			if ($root_real === false) {
				continue;
			}
			$root_real = wp_normalize_path($root_real);
			if ($real === $root_real || str_starts_with($real, trailingslashit($root_real))) {
				return $real;
			}
		}

		return null;
	}

	private function gif_is_animated(string $path): bool {
		$fh = @fopen($path, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ($fh === false) {
			return true;
		}
		$chunk = (string) fread($fh, 1024 * 256); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		// Animated GIFs contain more than one image descriptor.
		return substr_count($chunk, "\x00\x21\xF9\x04") > 1 || substr_count($chunk, "\x21\xF9\x04") > 1;
	}

	/**
	 * @param array<string, mixed> $parts
	 */
	private function build_url(array $parts): string {
		$scheme = isset($parts['scheme']) ? $parts['scheme'] . '://' : '';
		$host   = isset($parts['host']) ? (string) $parts['host'] : '';
		$port   = isset($parts['port']) ? ':' . $parts['port'] : '';
		$path   = isset($parts['path']) ? (string) $parts['path'] : '';
		$query  = isset($parts['query']) ? '?' . $parts['query'] : '';
		return $scheme . $host . $port . $path . $query;
	}
}
