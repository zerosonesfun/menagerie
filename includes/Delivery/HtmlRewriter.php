<?php
/**
 * Rewrite local HTML images that never passed through WordPress image APIs.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Delivery;

use Menagerie\Settings\Registry;

if (! defined('ABSPATH')) {
	exit;
}

final class HtmlRewriter {
	private bool $buffering = false;

	public function __construct(
		private Registry $registry,
		private SourceResolver $sources,
		private ImageUrls $urls,
		private DerivativeGenerator $generator
	) {
	}

	public function register(): void {
		add_action('template_redirect', [$this, 'start_buffer'], 1);
	}

	public function start_buffer(): void {
		$settings = $this->registry->get();
		if (empty($settings['on_demand_generation']) || $this->buffering || is_admin()) {
			return;
		}
		if (wp_doing_ajax() || wp_doing_cron() || is_feed()) {
			return;
		}
		if (defined('REST_REQUEST') && REST_REQUEST) {
			return;
		}
		if (defined('WP_CLI') && WP_CLI) {
			return;
		}
		if (isset($_GET['menagerie_image'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$this->buffering = true;
		ob_start([ $this, 'rewrite_buffer' ]);
	}

	public function rewrite_buffer(string $html): string {
		$this->buffering = false;
		if ($html === '' || ! class_exists(\WP_HTML_Tag_Processor::class)) {
			return $html;
		}
		$settings = $this->registry->get();
		if (empty($settings['on_demand_generation'])) {
			return $html;
		}

		return $this->rewrite_html($html);
	}

	public function rewrite_html(string $html): string {
		$processor = new \WP_HTML_Tag_Processor($html);
		while ($processor->next_tag()) {
			$tag = $processor->get_tag();
			if ($tag === 'IMG') {
				$this->rewrite_img($processor);
			} elseif ($tag === 'SOURCE') {
				$this->rewrite_source($processor);
			}
		}
		return $processor->get_updated_html();
	}

	private function rewrite_img(\WP_HTML_Tag_Processor $processor): void {
		$class = $processor->get_attribute('class');
		if (is_string($class) && preg_match('/\bmenagerie-skip\b/', $class)) {
			return;
		}
		if ($processor->get_attribute('data-menagerie-skip') !== null) {
			return;
		}

		$src = $processor->get_attribute('src');
		if (! is_string($src) || $src === '' || $this->sources->is_delivery_url($src)) {
			return;
		}
		if (str_starts_with($src, 'data:') || str_starts_with($src, 'blob:')) {
			return;
		}

		$source = $this->sources->from_url($src);
		if ($source === null) {
			return;
		}

		$settings = $this->registry->get();
		$display_w = $this->int_attr($processor, 'width');
		$display_h = $this->int_attr($processor, 'height');
		if ($display_w < 1) {
			$display_w = min((int) $source['width'], 1024);
		}

		$fallback = $this->urls->fallback_format($source);
		// JPEG companions and existing JPEG fallbacks stay JPEG.
		if (str_contains($src, '-menagerie-fb')) {
			$fallback = 'jpg';
		}

		// Keep a URL whose file is already on disk. Only missing files are replaced.
		if (! $this->local_file_exists($src)) {
			$src_url = $this->urls->build($source, $display_w, $display_h > 0 ? $display_h : 0, false, $fallback);
			if ($src_url === null) {
				return;
			}
			$processor->set_attribute('src', $src_url);
		} elseif (empty($settings['responsive_delivery'])) {
			return;
		}

		$dims = $this->generator->target_dimensions($source, $display_w, $display_h > 0 ? $display_h : 0, false);
		if ($dims !== null) {
			if ($this->int_attr($processor, 'width') < 1) {
				$processor->set_attribute('width', (string) $dims['width']);
			}
			if ($this->int_attr($processor, 'height') < 1) {
				$processor->set_attribute('height', (string) $dims['height']);
			}
		}

		if (empty($settings['responsive_delivery'])) {
			return;
		}

		$existing = $processor->get_attribute('srcset');
		if (is_string($existing) && $this->srcset_is_usable($existing)) {
			return;
		}

		$srcset = $this->build_srcset($source, $fallback, $display_w);
		if ($srcset !== '') {
			$processor->set_attribute('srcset', $srcset);
			$sizes = $processor->get_attribute('sizes');
			if (! is_string($sizes) || $sizes === '') {
				$processor->set_attribute('sizes', '(max-width: ' . $display_w . 'px) 100vw, ' . $display_w . 'px');
			}
		}
	}

	private function rewrite_source(\WP_HTML_Tag_Processor $processor): void {
		$settings = $this->registry->get();
		$srcset   = $processor->get_attribute('srcset');
		if (! is_string($srcset) || $srcset === '') {
			return;
		}
		if ($this->sources->is_delivery_url($srcset) && str_contains($srcset, ' w')) {
			return;
		}

		if ($this->srcset_is_usable($srcset) && $this->srcset_has_multiple_candidates($srcset)) {
			return;
		}

		$first = $this->first_srcset_url($srcset);
		if ($first === null) {
			return;
		}
		$source = $this->sources->from_url($first);
		if ($source === null) {
			return;
		}

		$type = $processor->get_attribute('type');
		$format = $this->urls->fallback_format($source);
		if (is_string($type)) {
			$format = match ($type) {
				'image/avif' => ! empty($settings['deliver_avif']) ? 'avif' : $format,
				'image/webp' => ! empty($settings['deliver_webp']) ? 'webp' : $format,
				'image/jpeg' => 'jpg',
				'image/png' => 'png',
				default => $format,
			};
		} else {
			$modern = $this->urls->preferred_modern_format();
			if ($modern !== null) {
				$format = $modern;
			}
		}

		if (! $this->generator->can_encode($format)) {
			return;
		}

		$built = $this->build_srcset($source, $format, 0);
		if ($built === '') {
			return;
		}
		$processor->set_attribute('srcset', $built);
	}

	/**
	 * @param array<string, mixed> $source
	 */
	private function build_srcset(array $source, string $format, int $display_w): string {
		$parts = [];
		foreach ($this->urls->candidate_widths((int) $source['width'], $display_w) as $width) {
			$url = $this->urls->build($source, $width, 0, false, $format);
			if ($url !== null) {
				$parts[] = $url . ' ' . $width . 'w';
			}
		}
		return implode(', ', $parts);
	}

	private function local_file_exists(string $url): bool {
		$source = $this->sources->from_url($url);
		if ($source === null) {
			return false;
		}
		// from_url maps a missing -WxH URL back to the original, so check the requested file itself.
		$path = wp_parse_url($url, PHP_URL_PATH);
		if (! is_string($path) || $path === '') {
			return false;
		}
		$path = rawurldecode($path);
		$uploads = wp_get_upload_dir();
		if (empty($uploads['error']) && ! empty($uploads['baseurl']) && ! empty($uploads['basedir'])) {
			$base_path = wp_parse_url((string) $uploads['baseurl'], PHP_URL_PATH);
			if (is_string($base_path) && $base_path !== '' && str_starts_with($path, trailingslashit($base_path))) {
				$rel  = ltrim(substr($path, strlen($base_path)), '/');
				$file = path_join((string) $uploads['basedir'], $rel);
				return is_readable($file);
			}
		}

		$content_path = wp_parse_url(content_url(), PHP_URL_PATH);
		if (is_string($content_path) && $content_path !== '' && str_starts_with($path, trailingslashit($content_path))) {
			$rel  = ltrim(substr($path, strlen($content_path)), '/');
			$file = path_join(WP_CONTENT_DIR, $rel);
			return is_readable($file);
		}

		$site_path = wp_parse_url(home_url('/'), PHP_URL_PATH);
		$site_path = is_string($site_path) ? untrailingslashit($site_path) : '';
		$rel       = $path;
		if ($site_path !== '' && $site_path !== '/' && ($path === $site_path || str_starts_with($path, trailingslashit($site_path)))) {
			$rel = substr($path, strlen($site_path));
		}
		$rel = ltrim((string) $rel, '/');
		if ($rel !== '' && ! str_contains($rel, '..')) {
			$file = path_join(ABSPATH, $rel);
			if (is_readable($file)) {
				return true;
			}
		}

		// A missing -WxH URL must not be treated as present just because the original exists.
		if (preg_match('/-\d+x\d+\.[a-zA-Z0-9]+$/', $path)) {
			return false;
		}
		return is_readable((string) $source['path']);
	}

	private function srcset_is_usable(string $srcset): bool {
		if ($this->sources->is_delivery_url($srcset)) {
			return true;
		}
		// Keep an existing srcset only when every candidate file is actually present.
		foreach (explode(',', $srcset) as $candidate) {
			$candidate = trim($candidate);
			if ($candidate === '') {
				continue;
			}
			$url = preg_split('/\s+/', $candidate)[0] ?? '';
			if (! is_string($url) || $url === '') {
				continue;
			}
			$path = wp_parse_url($url, PHP_URL_PATH);
			if (! is_string($path) || $path === '' || ! preg_match('/-\d+x\d+\.[a-zA-Z0-9]+$/', $path)) {
				continue;
			}
			$uploads = wp_get_upload_dir();
			if (! empty($uploads['error']) || empty($uploads['baseurl']) || empty($uploads['basedir'])) {
				continue;
			}
			$base_path = wp_parse_url((string) $uploads['baseurl'], PHP_URL_PATH);
			$path      = rawurldecode($path);
			if (! is_string($base_path) || $base_path === '' || ! str_starts_with($path, trailingslashit($base_path))) {
				continue;
			}
			$rel  = ltrim(substr($path, strlen($base_path)), '/');
			$file = path_join((string) $uploads['basedir'], $rel);
			if (! is_readable($file)) {
				return false;
			}
		}
		return true;
	}

	private function srcset_has_multiple_candidates(string $srcset): bool {
		$count = 0;
		foreach (explode(',', $srcset) as $candidate) {
			if (trim($candidate) !== '') {
				++$count;
			}
			if ($count > 1) {
				return true;
			}
		}
		return false;
	}

	private function first_srcset_url(string $srcset): ?string {
		$first = trim(explode(',', $srcset)[0] ?? '');
		if ($first === '') {
			return null;
		}
		$url = preg_split('/\s+/', $first)[0] ?? '';
		return is_string($url) && $url !== '' ? $url : null;
	}

	private function int_attr(\WP_HTML_Tag_Processor $processor, string $name): int {
		$value = $processor->get_attribute($name);
		if (is_int($value)) {
			return $value;
		}
		if (is_string($value) && is_numeric($value)) {
			return (int) $value;
		}
		return 0;
	}
}
