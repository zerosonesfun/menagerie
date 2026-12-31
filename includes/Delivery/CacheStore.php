<?php
/**
 * Derivative cache under uploads/menagerie-cache. Never stores originals.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Delivery;

if (! defined('ABSPATH')) {
	exit;
}

final class CacheStore {
	public const DIR_NAME = 'menagerie-cache';

	public const STATS_OPTION = 'menagerie_cache_stats';

	/**
	 * @param array<string, mixed> $source
	 */
	public function cache_key(array $source, int $width, int $height, bool $crop, string $format, int $quality): string {
		$payload = implode(
			'|',
			[
				(string) ($source['identity'] ?? ''),
				(string) (int) ($source['mtime'] ?? 0),
				(string) (int) ($source['bytes'] ?? 0),
				(string) $width,
				(string) $height,
				$crop ? '1' : '0',
				$format,
				(string) $quality,
			]
		);
		return hash('sha256', $payload);
	}

	public function extension_for_format(string $format): ?string {
		return match ($format) {
			'jpg', 'jpeg' => 'jpg',
			'png' => 'png',
			'webp' => 'webp',
			'avif' => 'avif',
			default => null,
		};
	}

	public function mime_for_format(string $format): ?string {
		return match ($format) {
			'jpg', 'jpeg' => 'image/jpeg',
			'png' => 'image/png',
			'webp' => 'image/webp',
			'avif' => 'image/avif',
			default => null,
		};
	}

	public function derivative_path(string $key, string $format): ?string {
		$ext = $this->extension_for_format($format);
		$dir = $this->shard_dir($key, true);
		if ($ext === null || $dir === null) {
			return null;
		}
		return path_join($dir, $key . '.' . $ext);
	}

	public function lock_path(string $key): ?string {
		$dir = $this->shard_dir($key, true);
		if ($dir === null) {
			return null;
		}
		return path_join($dir, $key . '.lock');
	}

	public function touch_path(string $key): ?string {
		$dir = $this->shard_dir($key, false);
		if ($dir === null) {
			return null;
		}
		return path_join($dir, $key . '.touch');
	}

	public function is_valid_file(?string $path): bool {
		if ($path === null || ! is_file($path) || ! is_readable($path)) {
			return false;
		}
		$size = @filesize($path);
		if ($size === false || $size < 32) {
			return false;
		}
		$info = @getimagesize($path);
		return is_array($info) && ! empty($info[0]) && ! empty($info[1]);
	}

	/**
	 * @return resource|null
	 */
	public function acquire_lock(string $key) {
		$path = $this->lock_path($key);
		if ($path === null) {
			return null;
		}
		$fh = @fopen($path, 'c'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ($fh === false) {
			return null;
		}
		$deadline = microtime(true) + 3.0;
		while (! flock($fh, LOCK_EX | LOCK_NB)) {
			if (microtime(true) >= $deadline) {
				fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				return null;
			}
			usleep(50000);
		}
		return $fh;
	}

	/**
	 * @param resource $fh
	 */
	public function release_lock($fh, string $key): void {
		flock($fh, LOCK_UN);
		fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$lock = $this->lock_path($key);
		if (is_string($lock) && is_file($lock)) {
			wp_delete_file($lock);
		}
	}

	/**
	 * Write bytes to a temp file in the cache shard, then rename into place.
	 */
	public function atomic_write(string $dest, string $bytes): bool {
		if ($bytes === '') {
			return false;
		}
		$dir = dirname($dest);
		if (! is_dir($dir) && ! wp_mkdir_p($dir)) {
			return false;
		}
		if (! $this->path_is_inside_cache($dest)) {
			return false;
		}
		$tmp = $dest . '.' . bin2hex(random_bytes(4)) . '.tmp';
		if (file_put_contents($tmp, $bytes) === false) {
			wp_delete_file($tmp);
			return false;
		}
		if (! $this->is_valid_file($tmp)) {
			wp_delete_file($tmp);
			return false;
		}
		if (! @rename($tmp, $dest)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			wp_delete_file($tmp);
			return false;
		}
		return $this->is_valid_file($dest);
	}

	/**
	 * @param array<string, mixed> $source
	 */
	public function remember_source(array $source, string $key, string $format): void {
		$index = $this->source_index_path((string) ($source['identity'] ?? ''), true);
		if ($index === null) {
			return;
		}
		$this->with_file_lock(
			$index,
			function () use ($index, $key, $format): void {
				$map = $this->read_source_index($index);
				$map[ $key . '.' . $this->extension_for_format($format) ] = true;
				file_put_contents($index, wp_json_encode(array_keys($map)));
			}
		);

		$attachment_id = (int) ($source['attachment_id'] ?? 0);
		if ($attachment_id > 0) {
			$root = $this->cache_root(true);
			if ($root !== null) {
				$dir = path_join($root, 'sources');
				if (! is_dir($dir)) {
					wp_mkdir_p($dir);
				}
				$map = path_join($dir, 'attachment-' . $attachment_id . '.txt');
				$this->with_file_lock(
					$map,
					static function () use ($map, $source): void {
						file_put_contents($map, (string) ($source['identity'] ?? ''));
					}
				);
			}
		}
	}

	public function delete_for_attachment(int $attachment_id): void {
		if ($attachment_id <= 0) {
			return;
		}
		$root = $this->cache_root(false);
		if ($root === null) {
			return;
		}
		$map = path_join(path_join($root, 'sources'), 'attachment-' . $attachment_id . '.txt');
		if (! is_file($map)) {
			return;
		}
		$identity = trim((string) file_get_contents($map));
		if ($identity !== '') {
			$this->delete_for_identity($identity);
		}
		$this->delete_file($map);
	}

	public function delete_for_identity(string $identity): void {
		$index = $this->source_index_path($identity, false);
		if ($index === null || ! is_file($index)) {
			return;
		}
		$names = $this->read_source_index($index);
		foreach (array_keys($names) as $name) {
			if (! is_string($name) || ! preg_match('/^[a-f0-9]{64}\.(jpg|png|webp|avif)$/', $name)) {
				continue;
			}
			$key  = substr($name, 0, 64);
			$path = $this->existing_derivative($key, $name);
			if ($path !== null) {
				$this->delete_file($path);
			}
			$touch = $this->touch_path($key);
			if (is_string($touch) && is_file($touch)) {
				$this->delete_file($touch);
			}
		}
		$this->delete_file($index);
	}

	/**
	 * @return array{bytes: int, derivatives: int, originals: int, last_cleanup: int, last_status: string}
	 */
	public function stats(): array {
		$stored = get_option(self::STATS_OPTION, []);
		if (! is_array($stored)) {
			$stored = [];
		}
		return [
			'bytes'        => isset($stored['bytes']) ? (int) $stored['bytes'] : 0,
			'derivatives'  => isset($stored['derivatives']) ? (int) $stored['derivatives'] : 0,
			'originals'    => isset($stored['originals']) ? (int) $stored['originals'] : 0,
			'last_cleanup' => isset($stored['last_cleanup']) ? (int) $stored['last_cleanup'] : 0,
			'last_status'  => isset($stored['last_status']) ? (string) $stored['last_status'] : '',
		];
	}

	/**
	 * @param array<string, mixed> $stats
	 */
	public function save_stats(array $stats): void {
		update_option(self::STATS_OPTION, $stats, false);
	}

	public function note_generated(int $bytes, string $identity): void {
		$stats = $this->stats();
		$stats['bytes']       += max(0, $bytes);
		$stats['derivatives'] += 1;
		$seen_key = 'menagerie_cache_orig_' . md5($identity);
		if (get_transient($seen_key) === false) {
			$stats['originals'] += 1;
			set_transient($seen_key, 1, MONTH_IN_SECONDS);
		}
		$this->save_stats($stats);
	}

	public function cache_root(bool $create = false): ?string {
		$uploads = wp_get_upload_dir();
		if (! empty($uploads['error']) || empty($uploads['basedir'])) {
			return null;
		}
		$root = path_join((string) $uploads['basedir'], self::DIR_NAME);
		if ($create) {
			if (! is_dir($root) && ! wp_mkdir_p($root)) {
				return null;
			}
			$this->protect_directory($root);
		}
		if (! is_dir($root)) {
			return null;
		}
		$real = realpath($root);
		return wp_normalize_path($real !== false ? $real : $root);
	}

	public function path_is_inside_cache(string $path): bool {
		$root = $this->cache_root(false);
		if ($root === null) {
			return false;
		}
		$root = wp_normalize_path($root);
		$path = wp_normalize_path($path);

		$real = realpath($path);
		if ($real !== false) {
			$path = wp_normalize_path($real);
		} else {
			$parent = realpath(dirname($path));
			if ($parent !== false) {
				$path = trailingslashit(wp_normalize_path($parent)) . wp_basename($path);
			}
		}

		return $path === $root || str_starts_with($path, trailingslashit($root));
	}

	/**
	 * Delete every generated file in the cache directory. Originals are untouched.
	 */
	public function clear_all(): bool {
		$root = $this->cache_root(false);
		if ($root === null) {
			$this->save_stats(
				[
					'bytes'        => 0,
					'derivatives'  => 0,
					'originals'    => 0,
					'last_cleanup' => time(),
					'last_status'  => 'cleared',
				]
			);
			return true;
		}
		$this->delete_tree($root, false);
		$this->protect_directory($root);
		$this->save_stats(
			[
				'bytes'        => 0,
				'derivatives'  => 0,
				'originals'    => 0,
				'last_cleanup' => time(),
				'last_status'  => 'cleared',
			]
		);
		return true;
	}

	/**
	 * @return list<array{path: string, key: string, bytes: int, created: int, accessed: int}>
	 */
	public function list_derivatives(): array {
		$root = $this->cache_root(false);
		if ($root === null) {
			return [];
		}
		$out = [];
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
		);
		foreach ($iterator as $file) {
			if (! $file instanceof \SplFileInfo || ! $file->isFile()) {
				continue;
			}
			$name = $file->getFilename();
			if (! preg_match('/^([a-f0-9]{64})\.(jpg|png|webp|avif)$/', $name, $m)) {
				continue;
			}
			$path = $file->getPathname();
			$key  = $m[1];
			$touch = $this->touch_path($key);
			$accessed = $file->getMTime();
			if (is_string($touch) && is_file($touch)) {
				$accessed = max($accessed, (int) filemtime($touch));
			}
			$out[] = [
				'path'     => $path,
				'key'      => $key,
				'bytes'    => (int) $file->getSize(),
				'created'  => (int) $file->getMTime(),
				'accessed' => (int) $accessed,
			];
		}
		return $out;
	}

	public function delete_derivative(string $path, string $key): bool {
		if (! $this->path_is_inside_cache($path) || ! is_file($path)) {
			return false;
		}
		if ($this->lock_is_active($key)) {
			return false;
		}
		$this->delete_file($path);
		$touch = $this->touch_path($key);
		if (is_string($touch) && is_file($touch)) {
			$this->delete_file($touch);
		}
		return ! is_file($path);
	}

	/**
	 * True when another request currently holds the generation lock.
	 * A leftover lock file with no holder is removed so cleanup can proceed.
	 */
	private function lock_is_active(string $key): bool {
		$dir = $this->shard_dir($key, false);
		if ($dir === null) {
			return false;
		}
		$lock = path_join($dir, $key . '.lock');
		if (! is_file($lock)) {
			return false;
		}
		$fh = @fopen($lock, 'c'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ($fh === false) {
			return true;
		}
		$acquired = flock($fh, LOCK_EX | LOCK_NB);
		if (! $acquired) {
			fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return true;
		}
		flock($fh, LOCK_UN);
		fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		wp_delete_file($lock);
		return false;
	}

	/**
	 * @param callable(): void $callback
	 */
	private function with_file_lock(string $path, callable $callback): void {
		$fh = @fopen($path, 'c+'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ($fh === false) {
			$callback();
			return;
		}
		flock($fh, LOCK_EX);
		try {
			$callback();
		} finally {
			flock($fh, LOCK_UN);
			fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
	}

	private function existing_derivative(string $key, string $filename): ?string {
		$dir = $this->shard_dir($key, false);
		if ($dir === null) {
			return null;
		}
		$path = path_join($dir, $filename);
		return is_file($path) ? $path : null;
	}

	private function shard_dir(string $key, bool $create): ?string {
		if (! preg_match('/^[a-f0-9]{64}$/', $key)) {
			return null;
		}
		$root = $this->cache_root($create);
		if ($root === null) {
			return null;
		}
		$dir = path_join($root, substr($key, 0, 2));
		if ($create && ! is_dir($dir) && ! wp_mkdir_p($dir)) {
			return null;
		}
		return $dir;
	}

	private function source_index_path(string $identity, bool $create): ?string {
		if ($identity === '') {
			return null;
		}
		$root = $this->cache_root($create);
		if ($root === null) {
			return null;
		}
		$dir = path_join($root, 'sources');
		if ($create && ! is_dir($dir) && ! wp_mkdir_p($dir)) {
			return null;
		}
		return path_join($dir, hash('sha256', $identity) . '.json');
	}

	/**
	 * @return array<string, true>
	 */
	private function read_source_index(string $index): array {
		if (! is_file($index)) {
			return [];
		}
		$raw = file_get_contents($index);
		if (! is_string($raw) || $raw === '') {
			return [];
		}
		$decoded = json_decode($raw, true);
		if (! is_array($decoded)) {
			return [];
		}
		$out = [];
		foreach ($decoded as $name) {
			if (is_string($name) && $name !== '') {
				$out[ $name ] = true;
			}
		}
		return $out;
	}

	private function protect_directory(string $root): void {
		$index = path_join($root, 'index.php');
		if (! is_file($index)) {
			file_put_contents($index, "<?php\n// Silence.\n");
		}
		$ht = path_join($root, '.htaccess');
		if (! is_file($ht)) {
			file_put_contents($ht, "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php\\d)$\">\nRequire all denied\n</FilesMatch>\n");
		}
	}

	private function delete_file(string $path): void {
		if (is_file($path) && $this->path_is_inside_cache($path)) {
			wp_delete_file($path);
		}
	}

	private function delete_tree(string $dir, bool $remove_self): void {
		if (! is_dir($dir) || ! $this->path_is_inside_cache($dir)) {
			return;
		}
		$items = scandir($dir);
		if (! is_array($items)) {
			return;
		}
		foreach ($items as $item) {
			if ($item === '.' || $item === '..') {
				continue;
			}
			$path = path_join($dir, $item);
			if (is_dir($path)) {
				$this->delete_tree($path, true);
			} elseif (is_file($path)) {
				$this->delete_file($path);
			}
		}
		if ($remove_self) {
			@rmdir($dir); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
	}
}
