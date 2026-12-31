<?php
/**
 * Batched inactivity and size cleanup for generated derivatives.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Delivery;

use Menagerie\Settings\Registry;

if (! defined('ABSPATH')) {
	exit;
}

final class CacheCleaner {
	public const CRON_HOOK = 'menagerie_cache_cleanup';

	public function __construct(
		private Registry $registry,
		private CacheStore $cache,
		private SourceResolver $sources
	) {
	}

	public function register(): void {
		add_action(self::CRON_HOOK, [$this, 'run_scheduled']);
		add_action('init', [$this, 'maybe_schedule'], 30);
		add_action('delete_attachment', [$this, 'on_delete_attachment'], 20, 1);
		add_action('admin_init', [$this, 'maybe_catch_up'], 40);
	}

	public function maybe_schedule(): void {
		$settings = $this->registry->get();
		$recur    = (string) ($settings['cache_cleanup'] ?? 'daily');
		if (! in_array($recur, [ 'daily', 'twicedaily', 'weekly' ], true)) {
			$recur = 'daily';
		}
		$next = wp_next_scheduled(self::CRON_HOOK);
		if ($next === false) {
			wp_schedule_event(time() + HOUR_IN_SECONDS, $recur, self::CRON_HOOK);
			return;
		}
		$current = wp_get_schedule(self::CRON_HOOK);
		if (is_string($current) && $current !== $recur) {
			wp_clear_scheduled_hook(self::CRON_HOOK);
			wp_schedule_event(time() + HOUR_IN_SECONDS, $recur, self::CRON_HOOK);
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook(self::CRON_HOOK);
	}

	public function maybe_catch_up(): void {
		if (! current_user_can('manage_options')) {
			return;
		}
		$stats = $this->cache->stats();
		$last  = (int) $stats['last_cleanup'];
		$settings = $this->registry->get();
		$window = match ((string) ($settings['cache_cleanup'] ?? 'daily')) {
			'twicedaily' => 12 * HOUR_IN_SECONDS,
			'weekly' => WEEK_IN_SECONDS,
			default => DAY_IN_SECONDS,
		};
		if ($last > 0 && (time() - $last) < ($window + DAY_IN_SECONDS)) {
			return;
		}
		if (get_transient('menagerie_cache_cleanup_lock')) {
			return;
		}
		set_transient('menagerie_cache_cleanup_lock', 1, 10 * MINUTE_IN_SECONDS);
		$this->run_batch();
	}

	public function run_scheduled(): void {
		$this->run_batch();
	}

	/**
	 * @return array{deleted: int, bytes: int, remaining: int, status: string}
	 */
	public function run_batch(): array {
		$settings = $this->registry->get();
		$batch    = max(10, (int) ($settings['cache_batch_size'] ?? 100));
		$inactive = max(1, (int) ($settings['cache_inactive_days'] ?? 30)) * DAY_IN_SECONDS;
		$min_age  = max(0, (int) ($settings['cache_min_age_days'] ?? 7)) * DAY_IN_SECONDS;
		$max      = max(64, (int) ($settings['cache_max_mb'] ?? 2048)) * 1024 * 1024;
		$now      = time();

		$files = $this->cache->list_derivatives();
		usort(
			$files,
			static function (array $a, array $b): int {
				return $a['accessed'] <=> $b['accessed'];
			}
		);

		$deleted = 0;
		$freed   = 0;
		$total   = 0;
		foreach ($files as $file) {
			$total += (int) $file['bytes'];
		}

		foreach ($files as $file) {
			if ($deleted >= $batch) {
				break;
			}
			$age_unused = $now - (int) $file['accessed'];
			if ($age_unused >= $inactive) {
				if (! $this->cache->delete_derivative((string) $file['path'], (string) $file['key'])) {
					continue;
				}
				++$deleted;
				$freed += (int) $file['bytes'];
				$total -= (int) $file['bytes'];
			}
		}

		if ($total > $max) {
			foreach ($files as $file) {
				if ($deleted >= $batch || $total <= $max) {
					break;
				}
				if (! is_file((string) $file['path'])) {
					continue;
				}
				$created_age = $now - (int) $file['created'];
				if ($created_age < $min_age) {
					continue;
				}
				if (! $this->cache->delete_derivative((string) $file['path'], (string) $file['key'])) {
					continue;
				}
				++$deleted;
				$freed += (int) $file['bytes'];
				$total -= (int) $file['bytes'];
			}
		}

		$remaining_files = $this->cache->list_derivatives();
		$bytes = 0;
		foreach ($remaining_files as $file) {
			$bytes += (int) $file['bytes'];
		}
		$originals = $this->count_source_indexes();
		$status = $deleted > 0 ? 'cleaned' : 'idle';
		if (count($remaining_files) > 0 && ($bytes > $max || $deleted >= $batch)) {
			$status = 'partial';
			wp_schedule_single_event(time() + 5 * MINUTE_IN_SECONDS, self::CRON_HOOK);
		}

		$this->cache->save_stats(
			[
				'bytes'        => $bytes,
				'derivatives'  => count($remaining_files),
				'originals'    => $originals,
				'last_cleanup' => $now,
				'last_status'  => $status,
			]
		);

		return [
			'deleted'   => $deleted,
			'bytes'     => $freed,
			'remaining' => count($remaining_files),
			'status'    => $status,
		];
	}

	public function on_delete_attachment(int $attachment_id): void {
		// The file may already be gone, so use the identity recorded when the derivative was cached.
		$this->cache->delete_for_attachment($attachment_id);
		$source = $this->sources->from_attachment($attachment_id);
		if ($source !== null) {
			$this->cache->delete_for_identity((string) $source['identity']);
		}
	}

	private function count_source_indexes(): int {
		$root = $this->cache->cache_root(false);
		if ($root === null) {
			return 0;
		}
		$dir = path_join($root, 'sources');
		if (! is_dir($dir)) {
			return 0;
		}
		$count = 0;
		$items = scandir($dir);
		if (! is_array($items)) {
			return 0;
		}
		foreach ($items as $item) {
			if (str_ends_with((string) $item, '.json')) {
				++$count;
			}
		}
		return $count;
	}
}
