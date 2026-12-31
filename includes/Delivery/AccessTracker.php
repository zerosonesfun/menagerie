<?php
/**
 * Record derivative use at most once per day, without database writes.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Delivery;

if (! defined('ABSPATH')) {
	exit;
}

final class AccessTracker {
	public function __construct(
		private CacheStore $cache
	) {
	}

	public function touch(string $key): void {
		$path = $this->cache->touch_path($key);
		if ($path === null) {
			return;
		}
		if (is_file($path)) {
			$mtime = @filemtime($path);
			if ($mtime !== false && (time() - $mtime) < DAY_IN_SECONDS) {
				return;
			}
		}
		$dir = dirname($path);
		if (! is_dir($dir)) {
			return;
		}
		@touch($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch
	}
}
