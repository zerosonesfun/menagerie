<?php
/**
 * Strip GPS/location from newly uploaded or newly generated images.
 *
 * Existing library files are left alone until Menagerie processes them.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Upload;

use Menagerie\Metadata\ContainerCodec;
use Menagerie\Metadata\GpsStripper;
use Menagerie\Metadata\MetadataPorter;
use Menagerie\Metadata\MetadataReader;
use Menagerie\Settings\Registry;

if (! defined('ABSPATH')) {
	exit;
}

final class GpsPrivacy {
	public const STATUS_CLEAN = 'clean';

	public const STATUS_FAILED = 'failed';

	public const STATUS_UNVERIFIED = 'unverified';

	public const STATUS_QUARANTINED = 'quarantined';

	/** @var array<int, true> */
	private array $new_attachments = [];

	/** @var array<int, string> */
	private array $stashed_uploads = [];

	public function __construct(
		private Registry $registry,
		private GpsStripper $stripper,
		private MetadataReader $reader,
		private MetadataPorter $porter
	) {
	}

	public function copy_metadata(string $source_path, string $dest_path, bool $force = false): void {
		if (! $force && ! $this->enabled()) {
			return;
		}
		$this->porter->copy_file($source_path, $dest_path, $this->enabled());
	}

	public function copy_metadata_bytes(string $source_path, string $bytes): string {
		if (! $this->enabled() || $source_path === '' || ! is_readable($source_path) || $bytes === '') {
			return $bytes;
		}
		$source = file_get_contents($source_path);
		if (! is_string($source) || $source === '') {
			return $bytes;
		}
		$copied = $this->porter->copy_bytes($source, $bytes, true);
		return is_string($copied) && $copied !== '' ? $copied : $bytes;
	}

	public function readable_path(int $attachment_id): string {
		$record = $this->quarantine_record($attachment_id);
		$uploads = wp_get_upload_dir();
		if ($record !== null && empty($uploads['error']) && ! empty($uploads['basedir'])) {
			$path = path_join((string) $uploads['basedir'], $record['primary']);
			if (is_readable($path)) {
				return $path;
			}
		}
		$file = get_attached_file($attachment_id, true);
		return is_string($file) ? $file : '';
	}

	public function register(): void {
		add_action('add_attachment', [$this, 'mark_new_attachment'], 5, 1);
		add_filter('wp_generate_attachment_metadata', [$this, 'filter_restore_upload_metadata'], 20, 3);
		add_filter('wp_generate_attachment_metadata', [$this, 'filter_new_upload'], 50, 3);
		add_action('rest_after_insert_attachment', [$this, 'on_rest_after_insert'], 50, 3);
		add_filter('wp_get_attachment_url', [$this, 'filter_attachment_url'], 20, 2);
		add_filter('image_downsize', [$this, 'filter_downsize'], 5, 3);
		add_action('template_redirect', [$this, 'maybe_serve_quarantine'], -120);
		add_action('delete_attachment', [$this, 'on_delete_attachment'], 5, 1);
	}

	public function enabled(): bool {
		$settings = $this->registry->get();
		return ! empty($settings['strip_gps_metadata']);
	}

	public function mark_new_attachment(int $attachment_id): void {
		if ($attachment_id > 0) {
			$this->new_attachments[ $attachment_id ] = true;
			$this->stash_upload($attachment_id);
		}
	}

	/**
	 * @param \WP_Post         $attachment Post.
	 * @param \WP_REST_Request $request Request.
	 * @param bool             $creating Whether creating.
	 */
	public function on_rest_after_insert($attachment, $request, $creating): void {
		unset($request);
		if ($creating === true && $attachment instanceof \WP_Post) {
			$this->mark_new_attachment((int) $attachment->ID);
			$this->process_attachment((int) $attachment->ID);
		}
	}

	/**
	 * Restore non-location metadata after WordPress format conversion, before companions.
	 *
	 * @param mixed $metadata Metadata.
	 * @param mixed $attachment_id Attachment ID.
	 * @param mixed $context Context.
	 * @return mixed
	 */
	public function filter_restore_upload_metadata($metadata, $attachment_id, $context = '') {
		if (! is_array($metadata) || ! $this->enabled()) {
			return $metadata;
		}
		if (LibraryConverter::is_recursing() || UploadOutcome::is_recursing()) {
			return $metadata;
		}
		$id = (int) $attachment_id;
		$is_new = isset($this->new_attachments[ $id ]) || $context === 'create';
		if (! $is_new) {
			return $metadata;
		}
		$this->restore_converted_metadata($id, $metadata);
		return $metadata;
	}

	/**
	 * @param mixed $metadata Metadata.
	 * @param mixed $attachment_id Attachment ID.
	 * @param mixed $context Context.
	 * @return mixed
	 */
	public function filter_new_upload($metadata, $attachment_id, $context = '') {
		if (! is_array($metadata) || ! $this->enabled()) {
			return $metadata;
		}
		if (LibraryConverter::is_recursing() || UploadOutcome::is_recursing()) {
			return $metadata;
		}
		$id = (int) $attachment_id;
		$is_new = isset($this->new_attachments[ $id ]) || $context === 'create';
		if (! $is_new) {
			return $metadata;
		}
		$this->process_attachment($id, $metadata);
		$fresh = wp_get_attachment_metadata($id);
		return is_array($fresh) ? $fresh : $metadata;
	}

	/**
	 * Strip the attachment file and any WordPress size/original copies.
	 *
	 * @param array<string, mixed>|null $metadata Live metadata when available.
	 */
	public function process_attachment(int $attachment_id, ?array $metadata = null): bool {
		if ($attachment_id <= 0 || ! $this->enabled() || ! wp_attachment_is_image($attachment_id)) {
			return false;
		}
		$mime = (string) get_post_mime_type($attachment_id);
		if (in_array($mime, [ 'image/gif', 'image/svg+xml' ], true)) {
			return true;
		}

		if (! is_array($metadata)) {
			$stored = wp_get_attachment_metadata($attachment_id);
			$metadata = is_array($stored) ? $stored : [];
		}

		$this->restore_converted_metadata($attachment_id, $metadata);

		$paths = $this->attachment_paths($attachment_id, $metadata);
		if ($paths === []) {
			$this->quarantine_attachment($attachment_id, [], 'Attachment file is missing.');
			return false;
		}

		$failed = '';
		$status = self::STATUS_CLEAN;
		foreach ($paths as $path) {
			$result = $this->stripper->strip_file($path);
			if ($result['status'] !== self::STATUS_CLEAN) {
				$status = $result['status'];
				$failed = $result['error'];
				break;
			}
		}

		$this->clear_stash($attachment_id);

		if ($status !== self::STATUS_CLEAN) {
			$this->quarantine_attachment($attachment_id, $paths, $failed !== '' ? $failed : 'GPS metadata could not be verified as removed.');
			return false;
		}

		$this->clear_image_meta_gps($attachment_id, $metadata);
		$this->mark_status($attachment_id, self::STATUS_CLEAN, '');
		return true;
	}

	/**
	 * Strip a newly written file such as a converter output or companion.
	 */
	public function process_file(string $path, int $attachment_id = 0): bool {
		if (! $this->enabled()) {
			return true;
		}
		$result = $this->stripper->strip_file($path);
		if ($result['status'] === self::STATUS_CLEAN) {
			return true;
		}
		if ($attachment_id > 0) {
			$this->mark_status($attachment_id, $result['status'], $result['error']);
		} else {
			$this->log($result['error'] . ' File: ' . $path);
		}
		return false;
	}

	/**
	 * Strip generated derivative bytes. Returns null when the copy must not be served.
	 */
	public function process_bytes(string $bytes): ?string {
		if (! $this->enabled()) {
			return $bytes;
		}
		$result = $this->stripper->strip_bytes($bytes);
		if ($result['status'] === self::STATUS_CLEAN) {
			return $result['bytes'];
		}
		$this->log($result['error']);
		return null;
	}

	public function attachment_blocks_derivatives(int $attachment_id): bool {
		if (! $this->enabled() || $attachment_id <= 0) {
			return false;
		}
		$status = get_post_meta($attachment_id, MetaKeys::GPS_STATUS, true);
		return in_array($status, [ self::STATUS_FAILED, self::STATUS_UNVERIFIED, self::STATUS_QUARANTINED ], true);
	}

	/**
	 * @param mixed $url Attachment URL.
	 * @param mixed $attachment_id Attachment ID.
	 * @return mixed
	 */
	public function filter_attachment_url($url, $attachment_id) {
		if (! is_string($url) || ! $this->attachment_blocks_derivatives((int) $attachment_id)) {
			return $url;
		}
		return $this->quarantine_url((int) $attachment_id);
	}

	/**
	 * @param mixed        $downsize Existing short-circuit.
	 * @param mixed        $attachment_id Attachment ID.
	 * @param string|int[] $size Size name or dimensions.
	 * @return mixed
	 */
	public function filter_downsize($downsize, $attachment_id, $size) {
		unset($size);
		$id = (int) $attachment_id;
		if ($id <= 0 || ! $this->attachment_blocks_derivatives($id)) {
			return $downsize;
		}
		$meta = wp_get_attachment_metadata($id);
		$width  = is_array($meta) && isset($meta['width']) ? (int) $meta['width'] : 0;
		$height = is_array($meta) && isset($meta['height']) ? (int) $meta['height'] : 0;
		return [ $this->quarantine_url($id), $width, $height, false ];
	}

	public function maybe_serve_quarantine(): void {
		if (! isset($_GET['menagerie_quarantine'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$id = isset($_GET['menagerie_quarantine']) ? absint(wp_unslash($_GET['menagerie_quarantine'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ($id <= 0 || ! $this->attachment_blocks_derivatives($id)) {
			status_header(404);
			exit;
		}
		if (! is_user_logged_in() || ! current_user_can('edit_post', $id)) {
			status_header(403);
			exit;
		}
		$record = $this->quarantine_record($id);
		$uploads  = wp_get_upload_dir();
		if ($record === null || ! empty($uploads['error']) || empty($uploads['basedir'])) {
			status_header(404);
			exit;
		}
		$path = path_join((string) $uploads['basedir'], $record['primary']);
		$real = realpath($path);
		$root = realpath(path_join((string) $uploads['basedir'], 'menagerie-quarantine'));
		if ($real === false || $root === false || ! str_starts_with(wp_normalize_path($real), trailingslashit(wp_normalize_path($root))) || ! is_readable($real)) {
			status_header(404);
			exit;
		}
		$mime = sanitize_mime_type((string) get_post_mime_type($id));
		header('Content-Type: ' . ( $mime !== '' ? $mime : 'application/octet-stream' ));
		header('X-Content-Type-Options: nosniff');
		header('Cache-Control: private, no-store');
		readfile($real); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	public function on_delete_attachment(int $attachment_id): void {
		$record = $this->quarantine_record($attachment_id);
		$uploads  = wp_get_upload_dir();
		if ($record === null || ! empty($uploads['error']) || empty($uploads['basedir'])) {
			return;
		}
		if (! function_exists('wp_delete_file')) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		foreach ($record['files'] as $file) {
			$path = path_join((string) $uploads['basedir'], $file['to']);
			if (is_file($path)) {
				wp_delete_file($path);
			}
		}
	}

	public function status_for_attachment(int $attachment_id): string {
		$status = get_post_meta($attachment_id, MetaKeys::GPS_STATUS, true);
		return is_string($status) ? $status : '';
	}

	public function error_for_attachment(int $attachment_id): string {
		$error = get_post_meta($attachment_id, MetaKeys::GPS_ERROR, true);
		return is_string($error) ? $error : '';
	}

	public function reader(): MetadataReader {
		return $this->reader;
	}

	private function stash_upload(int $attachment_id): void {
		$file = get_attached_file($attachment_id, true);
		if (! is_string($file) || $file === '' || ! is_readable($file)) {
			return;
		}
		$tmp = wp_tempnam('menagerie-gps-src');
		if (! is_string($tmp) || $tmp === '') {
			return;
		}
		if (! @copy($file, $tmp)) {
			wp_delete_file($tmp);
			return;
		}
		$this->stashed_uploads[ $attachment_id ] = $tmp;
	}

	/**
	 * @param array<string, mixed> $metadata
	 */
	private function restore_converted_metadata(int $attachment_id, array $metadata): void {
		$dest = get_attached_file($attachment_id, true);
		if (! is_string($dest) || $dest === '' || ! is_readable($dest)) {
			return;
		}
		$dest_bytes = file_get_contents($dest);
		if (! is_string($dest_bytes) || $dest_bytes === '') {
			return;
		}
		$dest_info = ContainerCodec::inspect($dest_bytes);
		if (! empty($dest_info['exif']) || ! empty($dest_info['xmp']) || ! empty($dest_info['iptc_app13'])) {
			return;
		}

		$source = '';
		if (! empty($this->stashed_uploads[ $attachment_id ]) && is_readable($this->stashed_uploads[ $attachment_id ])) {
			$source = $this->stashed_uploads[ $attachment_id ];
		} elseif (! empty($metadata['original_image']) && is_string($metadata['original_image'])) {
			$candidate = path_join(dirname($dest), $metadata['original_image']);
			if (is_readable($candidate)) {
				$source = $candidate;
			}
		}
		if ($source === '') {
			return;
		}
		$this->porter->copy_file($source, $dest, true);
	}

	private function clear_stash(int $attachment_id): void {
		if (! empty($this->stashed_uploads[ $attachment_id ]) && is_file($this->stashed_uploads[ $attachment_id ])) {
			wp_delete_file($this->stashed_uploads[ $attachment_id ]);
		}
		unset($this->stashed_uploads[ $attachment_id ]);
	}

	/**
	 * @param array<string, mixed> $metadata
	 * @return list<string>
	 */
	private function attachment_paths(int $attachment_id, array $metadata): array {
		$paths = [];
		$file  = get_attached_file($attachment_id, true);
		if (is_string($file) && $file !== '' && is_readable($file)) {
			$paths[] = $file;
		}
		$dir = is_string($file) && $file !== '' ? dirname($file) : '';
		if ($dir !== '' && ! empty($metadata['original_image']) && is_string($metadata['original_image'])) {
			$original = path_join($dir, $metadata['original_image']);
			if (is_readable($original)) {
				$paths[] = $original;
			}
		}
		if ($dir !== '' && ! empty($metadata['sizes']) && is_array($metadata['sizes'])) {
			foreach ($metadata['sizes'] as $info) {
				if (! is_array($info) || empty($info['file'])) {
					continue;
				}
				$size = path_join($dir, (string) $info['file']);
				if (is_readable($size)) {
					$paths[] = $size;
				}
			}
		}
		return array_values(array_unique($paths));
	}

	/**
	 * @param array<string, mixed> $metadata
	 */
	private function clear_image_meta_gps(int $attachment_id, array $metadata): void {
		if (empty($metadata['image_meta']) || ! is_array($metadata['image_meta'])) {
			$stored = wp_get_attachment_metadata($attachment_id);
			$metadata = is_array($stored) ? $stored : $metadata;
		}
		if (empty($metadata['image_meta']) || ! is_array($metadata['image_meta'])) {
			return;
		}
		$changed = false;
		foreach (array_keys($metadata['image_meta']) as $key) {
			if (! is_string($key)) {
				continue;
			}
			$lower = strtolower($key);
			if (str_contains($lower, 'gps') || in_array($lower, [ 'latitude', 'longitude' ], true)) {
				unset($metadata['image_meta'][ $key ]);
				$changed = true;
			}
		}
		if ($changed) {
			wp_update_attachment_metadata($attachment_id, $metadata);
		}
	}

	/**
	 * @param list<string> $paths Public files that could not be verified clean.
	 */
	private function quarantine_attachment(int $attachment_id, array $paths, string $error): void {
		$uploads = wp_get_upload_dir();
		if (! empty($uploads['error']) || empty($uploads['basedir'])) {
			$this->mark_status($attachment_id, self::STATUS_UNVERIFIED, $error);
			return;
		}
		$dir = path_join((string) $uploads['basedir'], 'menagerie-quarantine');
		if (! is_dir($dir) && ! wp_mkdir_p($dir)) {
			$this->mark_status($attachment_id, self::STATUS_UNVERIFIED, $error);
			return;
		}
		$this->protect_quarantine_dir($dir);

		$basedir = wp_normalize_path((string) $uploads['basedir']);
		$moved = [];
		foreach ($paths as $path) {
			if (! is_file($path)) {
				continue;
			}
			$name = $attachment_id . '-' . wp_generate_password(20, false, false) . '.bin';
			$dest = path_join($dir, $name);
			$ok = @rename($path, $dest); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			if (! $ok && @copy($path, $dest)) {
				wp_delete_file($path);
				$ok = ! is_file($path);
			}
			if (! $ok || is_file($path)) {
				continue;
			}
			$relative_from = ltrim(str_replace($basedir, '', wp_normalize_path($path)), '/');
			$moved[] = [
				'from' => $relative_from,
				'to'   => 'menagerie-quarantine/' . $name,
			];
		}

		foreach ($paths as $path) {
			if (is_file($path)) {
				$this->mark_status($attachment_id, self::STATUS_UNVERIFIED, $error);
				return;
			}
		}

		if ($moved === []) {
			$this->mark_status($attachment_id, self::STATUS_UNVERIFIED, $error);
			return;
		}

		update_post_meta(
			$attachment_id,
			MetaKeys::GPS_QUARANTINE,
			wp_json_encode(
				[
					'primary' => $moved[0]['to'],
					'files'   => $moved,
				]
			)
		);
		$this->mark_status($attachment_id, self::STATUS_QUARANTINED, $error);
	}

	/**
	 * @return array{primary: string, files: list<array{from: string, to: string}>}|null
	 */
	private function quarantine_record(int $attachment_id): ?array {
		$raw = get_post_meta($attachment_id, MetaKeys::GPS_QUARANTINE, true);
		if (! is_string($raw) || $raw === '') {
			return null;
		}
		if (! str_starts_with($raw, '{')) {
			return [
				'primary' => $raw,
				'files'   => [
					[
						'from' => '',
						'to'   => $raw,
					],
				],
			];
		}
		$decoded = json_decode($raw, true);
		if (! is_array($decoded) || empty($decoded['primary']) || ! is_string($decoded['primary'])) {
			return null;
		}
		$files = [];
		if (! empty($decoded['files']) && is_array($decoded['files'])) {
			foreach ($decoded['files'] as $file) {
				if (! is_array($file) || empty($file['to']) || ! is_string($file['to'])) {
					continue;
				}
				$files[] = [
					'from' => isset($file['from']) && is_string($file['from']) ? $file['from'] : '',
					'to'   => $file['to'],
				];
			}
		}
		if ($files === []) {
			$files[] = [
				'from' => '',
				'to'   => $decoded['primary'],
			];
		}
		return [
			'primary' => $decoded['primary'],
			'files'   => $files,
		];
	}

	private function quarantine_url(int $attachment_id): string {
		return add_query_arg(
			[
				'menagerie_quarantine' => $attachment_id,
			],
			home_url('/')
		);
	}

	private function protect_quarantine_dir(string $dir): void {
		$htaccess = path_join($dir, '.htaccess');
		if (! is_file($htaccess)) {
			file_put_contents($htaccess, "Require all denied\nDeny from all\n");
		}
		$index = path_join($dir, 'index.php');
		if (! is_file($index)) {
			file_put_contents($index, "<?php\n// Silence is golden.\n");
		}
		$web = path_join($dir, 'web.config');
		if (! is_file($web)) {
			file_put_contents($web, "<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n");
		}
	}

	private function mark_status(int $attachment_id, string $status, string $error): void {
		update_post_meta($attachment_id, MetaKeys::GPS_STATUS, $status);
		if ($error !== '') {
			update_post_meta($attachment_id, MetaKeys::GPS_ERROR, $error);
			$this->log($error . ' Attachment: ' . $attachment_id);
			return;
		}
		delete_post_meta($attachment_id, MetaKeys::GPS_ERROR);
	}

	private function log(string $message): void {
		if ($message === '') {
			return;
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log('Menagerie GPS: ' . $message);
	}
}
