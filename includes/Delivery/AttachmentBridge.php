<?php
/**
 * Supply on-demand URLs when WordPress size files were never generated.
 *
 * Existing size files continue to be served by WordPress unchanged.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Delivery;

use Menagerie\Settings\Registry;

if (! defined('ABSPATH')) {
	exit;
}

final class AttachmentBridge {
	public function __construct(
		private Registry $registry,
		private SourceResolver $sources,
		private ImageUrls $urls,
		private DerivativeGenerator $generator
	) {
	}

	public function register(): void {
		add_filter('image_downsize', [$this, 'filter_downsize'], 20, 3);
		add_filter('wp_calculate_image_srcset_meta', [$this, 'filter_srcset_meta'], 20, 4);
		add_filter('wp_calculate_image_srcset', [$this, 'filter_srcset'], 20, 5);
		add_filter('wp_calculate_image_sizes', [$this, 'filter_sizes_attr'], 20, 5);
		add_filter('wp_prepare_attachment_for_js', [$this, 'filter_prepare_js'], 20, 3);
		add_filter('rest_prepare_attachment', [$this, 'filter_rest_attachment'], 20, 3);
	}

	/**
	 * @param mixed        $downsize Existing short-circuit.
	 * @param int          $attachment_id Attachment ID.
	 * @param string|int[] $size Size name or dimensions.
	 * @return mixed
	 */
	public function filter_downsize($downsize, $attachment_id, $size) {
		if ($downsize !== false || ! $this->registry->on_demand_enabled()) {
			return $downsize;
		}
		$attachment_id = (int) $attachment_id;
		if ($attachment_id <= 0) {
			return $downsize;
		}

		if ($this->size_file_exists($attachment_id, $size)) {
			return false;
		}

		// Array sizes are bounding boxes. If WordPress already has intermediates, let it choose.
		if (is_array($size)) {
			$meta = wp_get_attachment_metadata($attachment_id);
			if (is_array($meta) && ! empty($meta['sizes']) && is_array($meta['sizes'])) {
				return false;
			}
		}

		$source = $this->sources->from_attachment($attachment_id);
		if ($source === null) {
			return false;
		}

		$target = $this->dimensions_for_size($source, $size);
		if ($target === null) {
			return false;
		}

		$format = $this->urls->fallback_format($source);
		$modern = $this->urls->preferred_modern_format();
		// Keep the attachment's own format in WordPress APIs; HTML picture handles modern sources.
		if (in_array((string) $source['mime'], [ 'image/webp', 'image/avif' ], true) && $modern !== null) {
			$format = $modern === 'avif' && $source['mime'] === 'image/avif' ? 'avif' : $this->format_for_mime((string) $source['mime']);
		} elseif ((string) $source['mime'] === 'image/jpeg') {
			$format = 'jpg';
		} elseif ((string) $source['mime'] === 'image/png') {
			$format = 'png';
		}

		$url = $this->urls->build($source, $target['width'], $target['height'], $target['crop'], $format);
		if ($url === null) {
			return false;
		}

		$dims = $this->generator->target_dimensions($source, $target['width'], $target['height'], $target['crop']);
		if ($dims === null) {
			return false;
		}

		return [ $url, $dims['width'], $dims['height'], true ];
	}

	/**
	 * WordPress skips srcset when metadata has no sizes. Supply in-memory sizes only.
	 *
	 * @param mixed $image_meta Metadata.
	 * @param mixed $size_array Requested size.
	 * @param mixed $image_src Image URL.
	 * @param mixed $attachment_id Attachment ID.
	 * @return mixed
	 */
	public function filter_srcset_meta($image_meta, $size_array, $image_src, $attachment_id) {
		unset($size_array, $image_src);
		$settings = $this->registry->get();
		if (! is_array($image_meta) || empty($settings['on_demand_generation']) || empty($settings['responsive_delivery'])) {
			return $image_meta;
		}
		if (! empty($image_meta['sizes']) && is_array($image_meta['sizes'])) {
			return $image_meta;
		}
		$source = $this->sources->from_attachment((int) $attachment_id);
		if ($source === null) {
			return $image_meta;
		}
		$file = isset($image_meta['file']) ? wp_basename((string) $image_meta['file']) : wp_basename((string) $source['path']);
		$sizes = [];
		foreach ($this->urls->candidate_widths((int) $source['width']) as $width) {
			$dims = $this->generator->target_dimensions($source, $width, 0, false);
			if ($dims === null) {
				continue;
			}
			$sizes[ 'menagerie_' . $width ] = [
				'file'      => $file,
				'width'     => $dims['width'],
				'height'    => $dims['height'],
				'mime-type' => (string) $source['mime'],
			];
		}
		if ($sizes !== []) {
			$image_meta['sizes'] = $sizes;
		}
		return $image_meta;
	}

	/**
	 * @param mixed $sources Srcset sources.
	 * @param mixed $size_array Width/height.
	 * @param mixed $image_src Image URL.
	 * @param mixed $image_meta Metadata.
	 * @param mixed $attachment_id ID.
	 * @return mixed
	 */
	public function filter_srcset($sources, $size_array, $image_src, $image_meta, $attachment_id) {
		unset($image_src, $image_meta);
		$settings = $this->registry->get();
		if (empty($settings['on_demand_generation']) || empty($settings['responsive_delivery'])) {
			return $sources;
		}
		if (is_array($sources) && $sources !== [] && $this->srcset_is_distinct_and_present($sources)) {
			return $sources;
		}

		$source = $this->sources->from_attachment((int) $attachment_id);
		if ($source === null) {
			return $sources;
		}

		$display = 0;
		if (is_array($size_array) && isset($size_array[0])) {
			$display = (int) $size_array[0];
		}

		$format = $this->format_for_mime((string) $source['mime']);
		$built  = [];
		foreach ($this->urls->candidate_widths((int) $source['width'], $display) as $width) {
			$url = $this->urls->build($source, $width, 0, false, $format);
			if ($url === null) {
				continue;
			}
			$built[ $width ] = [
				'url'        => $url,
				'descriptor' => 'w',
				'value'      => $width,
			];
		}

		return $built !== [] ? $built : $sources;
	}

	/**
	 * @param mixed $sizes Sizes attribute.
	 * @param mixed $size_array Dimensions.
	 * @param mixed $image_src URL.
	 * @param mixed $image_meta Meta.
	 * @param mixed $attachment_id ID.
	 * @return mixed
	 */
	public function filter_sizes_attr($sizes, $size_array, $image_src, $image_meta, $attachment_id) {
		unset($image_src, $image_meta, $attachment_id);
		if (! is_string($sizes) || $sizes === '') {
			if (is_array($size_array) && ! empty($size_array[0])) {
				return '(max-width: ' . (int) $size_array[0] . 'px) 100vw, ' . (int) $size_array[0] . 'px';
			}
			return '(max-width: 100vw) 100vw';
		}
		return $sizes;
	}

	/**
	 * @param array<string, mixed> $response Response.
	 * @param \WP_Post             $attachment Attachment.
	 * @param array<string, mixed> $meta Meta.
	 * @return array<string, mixed>
	 */
	public function filter_prepare_js($response, $attachment, $meta) {
		unset($meta);
		if (! is_array($response) || ! $attachment instanceof \WP_Post || ! $this->registry->on_demand_enabled()) {
			return $response;
		}
		$response['sizes'] = $this->inject_js_sizes((int) $attachment->ID, isset($response['sizes']) && is_array($response['sizes']) ? $response['sizes'] : []);
		return $response;
	}

	/**
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_Post          $post Post.
	 * @param \WP_REST_Request  $request Request.
	 * @return \WP_REST_Response
	 */
	public function filter_rest_attachment($response, $post, $request) {
		unset($request);
		if (! $response instanceof \WP_REST_Response || ! $post instanceof \WP_Post || ! $this->registry->on_demand_enabled()) {
			return $response;
		}
		$data = $response->get_data();
		if (! is_array($data)) {
			return $response;
		}
		if (! isset($data['media_details']) || ! is_array($data['media_details'])) {
			$data['media_details'] = [];
		}
		$sizes = isset($data['media_details']['sizes']) && is_array($data['media_details']['sizes'])
			? $data['media_details']['sizes']
			: [];
		$data['media_details']['sizes'] = $this->inject_rest_sizes((int) $post->ID, $sizes);
		$response->set_data($data);
		return $response;
	}

	/**
	 * JPEG srcset of on-demand derivatives for picture fallback.
	 *
	 * @return array{srcset: string, sizes: string}|null
	 */
	public function jpeg_srcset(int $attachment_id, $size = 'full'): ?array {
		$source = $this->sources->from_attachment($attachment_id);
		if ($source === null || ! $this->generator->can_encode('jpg')) {
			return null;
		}
		$parts = [];
		foreach ($this->urls->candidate_widths((int) $source['width']) as $width) {
			$url = $this->urls->build($source, $width, 0, false, 'jpg');
			if ($url !== null) {
				$parts[] = $url . ' ' . $width . 'w';
			}
		}
		if ($parts === []) {
			return null;
		}
		$size_name = is_string($size) ? $size : 'full';
		$sizes     = wp_get_attachment_image_sizes($attachment_id, $size_name);
		if (! is_string($sizes) || $sizes === '') {
			$sizes = '(max-width: 100vw) 100vw';
		}
		return [
			'srcset' => implode(', ', $parts),
			'sizes'  => $sizes,
		];
	}

	public function jpeg_url_for_size(int $attachment_id, $size = 'full'): ?string {
		$source = $this->sources->from_attachment($attachment_id);
		if ($source === null) {
			return null;
		}
		$target = $this->dimensions_for_size($source, $size);
		if ($target === null) {
			$target = [
				'width'  => (int) $source['width'],
				'height' => (int) $source['height'],
				'crop'   => false,
			];
		}
		return $this->urls->build($source, $target['width'], $target['height'], $target['crop'], 'jpg');
	}

	/**
	 * @param string|int[] $size Size.
	 */
	private function size_file_exists(int $attachment_id, $size): bool {
		if ($size === 'full' || $size === 'fullsize') {
			$path = get_attached_file($attachment_id, true);
			return is_string($path) && is_readable($path);
		}
		if (! is_string($size)) {
			return false;
		}
		$meta = wp_get_attachment_metadata($attachment_id);
		if (! is_array($meta) || empty($meta['sizes'][ $size ]['file'])) {
			return false;
		}
		$main = get_attached_file($attachment_id, true);
		if (! is_string($main) || $main === '') {
			return false;
		}
		$file = path_join(dirname($main), (string) $meta['sizes'][ $size ]['file']);
		return is_readable($file);
	}

	/**
	 * @param array<int|string, mixed> $sources
	 */
	private function srcset_is_distinct_and_present(array $sources): bool {
		$urls = [];
		foreach ($sources as $source) {
			if (is_array($source) && ! empty($source['url']) && is_string($source['url'])) {
				$urls[ $source['url'] ] = true;
			}
		}
		// Virtual sizes reuse the original URL for every width; that is not a real srcset.
		if (count($urls) < 2) {
			return false;
		}
		return $this->srcset_files_exist(0, $sources);
	}

	/**
	 * @param array<int|string, mixed> $sources
	 */
	private function srcset_files_exist(int $attachment_id, array $sources): bool {
		unset($attachment_id);
		foreach ($sources as $source) {
			if (! is_array($source) || empty($source['url']) || ! is_string($source['url'])) {
				continue;
			}
			if ($this->sources->is_delivery_url($source['url'])) {
				continue;
			}
			$path_url = $source['url'];
			$resolved = $this->sources->from_url($path_url);
			// from_url maps sized URLs back to the original, so also check the literal file.
			$literal = $this->literal_upload_exists($path_url);
			if (! $literal && $resolved === null) {
				return false;
			}
			if (! $literal && ! $this->sources->is_delivery_url($path_url)) {
				// Original URL is fine; a missing intermediate URL is not.
				if (preg_match('/-\d+x\d+\.[a-zA-Z0-9]+$/', (string) wp_parse_url($path_url, PHP_URL_PATH))) {
					return false;
				}
			}
		}
		return true;
	}

	private function literal_upload_exists(string $url): bool {
		$uploads = wp_get_upload_dir();
		if (! empty($uploads['error']) || empty($uploads['baseurl']) || empty($uploads['basedir'])) {
			return false;
		}
		$base = trailingslashit((string) $uploads['baseurl']);
		$path_url = (string) strtok($url, '?');
		if (! str_starts_with($path_url, $base)) {
			return false;
		}
		$rel  = ltrim(substr($path_url, strlen($base)), '/');
		$path = path_join((string) $uploads['basedir'], rawurldecode($rel));
		return is_readable($path);
	}

	/**
	 * @param array<string, mixed> $source
	 * @param string|int[]         $size Size.
	 * @return array{width: int, height: int, crop: bool}|null
	 */
	private function dimensions_for_size(array $source, $size): ?array {
		$src_w = (int) $source['width'];
		$src_h = (int) $source['height'];
		if ($size === 'full' || $size === 'fullsize') {
			return [
				'width'  => $src_w,
				'height' => $src_h,
				'crop'   => false,
			];
		}
		if (is_array($size)) {
			$w = isset($size[0]) ? (int) $size[0] : 0;
			$h = isset($size[1]) ? (int) $size[1] : 0;
			if ($w < 1 && $h < 1) {
				return null;
			}
			return [
				'width'  => $w > 0 ? $w : $src_w,
				'height' => $h > 0 ? $h : 0,
				'crop'   => false,
			];
		}
		if (! is_string($size) || $size === '') {
			return null;
		}

		$registered = wp_get_registered_image_subsizes();
		if (! isset($registered[ $size ]) || ! is_array($registered[ $size ])) {
			return null;
		}
		$w = (int) ($registered[ $size ]['width'] ?? 0);
		$h = (int) ($registered[ $size ]['height'] ?? 0);
		$crop = ! empty($registered[ $size ]['crop']);
		if ($w < 1 && $h < 1) {
			return null;
		}
		return [
			'width'  => $w > 0 ? $w : $src_w,
			'height' => $h > 0 ? $h : 0,
			'crop'   => $crop && $w > 0 && $h > 0,
		];
	}

	private function format_for_mime(string $mime): string {
		return match ($mime) {
			'image/png' => 'png',
			'image/webp' => 'webp',
			'image/avif' => 'avif',
			'image/gif' => 'jpg',
			default => 'jpg',
		};
	}

	/**
	 * @param array<string, mixed> $sizes
	 * @return array<string, mixed>
	 */
	private function inject_js_sizes(int $attachment_id, array $sizes): array {
		$source = $this->sources->from_attachment($attachment_id);
		if ($source === null) {
			return $sizes;
		}
		foreach (wp_get_registered_image_subsizes() as $name => $info) {
			if (! is_string($name) || isset($sizes[ $name ])) {
				if (isset($sizes[ $name ]['url']) && is_string($sizes[ $name ]['url']) && $this->literal_upload_exists($sizes[ $name ]['url'])) {
					continue;
				}
				if (isset($sizes[ $name ]) && $this->size_file_exists($attachment_id, $name)) {
					continue;
				}
			}
			$target = $this->dimensions_for_size($source, $name);
			if ($target === null) {
				continue;
			}
			$format = $this->format_for_mime((string) $source['mime']);
			$url    = $this->urls->build($source, $target['width'], $target['height'], $target['crop'], $format);
			$dims   = $this->generator->target_dimensions($source, $target['width'], $target['height'], $target['crop']);
			if ($url === null || $dims === null) {
				continue;
			}
			$sizes[ $name ] = [
				'url'         => $url,
				'width'       => $dims['width'],
				'height'      => $dims['height'],
				'orientation' => $dims['height'] > $dims['width'] ? 'portrait' : 'landscape',
			];
		}
		return $sizes;
	}

	/**
	 * @param array<string, mixed> $sizes
	 * @return array<string, mixed>
	 */
	private function inject_rest_sizes(int $attachment_id, array $sizes): array {
		$js     = $this->inject_js_sizes($attachment_id, []);
		$source = $this->sources->from_attachment($attachment_id);
		foreach ($js as $name => $info) {
			if (isset($sizes[ $name ]['source_url']) && is_string($sizes[ $name ]['source_url']) && $this->literal_upload_exists((string) $sizes[ $name ]['source_url'])) {
				continue;
			}
			$width  = (int) ($info['width'] ?? 0);
			$height = (int) ($info['height'] ?? 0);
			$file   = '';
			if ($source !== null) {
				$ext  = strtolower((string) pathinfo((string) $source['path'], PATHINFO_EXTENSION));
				$base = (string) pathinfo((string) $source['path'], PATHINFO_FILENAME);
				$file = $width > 0 && $height > 0 && $ext !== ''
					? $base . '-' . $width . 'x' . $height . '.' . $ext
					: wp_basename((string) $source['path']);
			}
			$sizes[ $name ] = [
				'file'       => $file,
				'width'      => $width,
				'height'     => $height,
				'mime_type'  => get_post_mime_type($attachment_id),
				'source_url' => (string) ($info['url'] ?? ''),
			];
		}
		if ($source !== null && empty($sizes['full'])) {
			$sizes['full'] = [
				'file'       => wp_basename((string) $source['path']),
				'width'      => (int) $source['width'],
				'height'     => (int) $source['height'],
				'mime_type'  => (string) $source['mime'],
				'source_url' => (string) $source['url'],
			];
		}
		return $sizes;
	}
}
