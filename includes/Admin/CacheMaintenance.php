<?php
/**
 * Admin actions for cache cleanup and cache clearing.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Admin;

use Menagerie\Delivery\CacheCleaner;
use Menagerie\Delivery\CacheStore;

if (! defined('ABSPATH')) {
	exit;
}

final class CacheMaintenance {
	public const NONCE_ACTION = 'menagerie_cache_maintenance';

	public function __construct(
		private CacheStore $cache,
		private CacheCleaner $cleaner
	) {
	}

	public function register(): void {
		add_action('admin_post_menagerie_cache_cleanup', [$this, 'handle_cleanup']);
		add_action('admin_post_menagerie_cache_clear', [$this, 'handle_clear']);
	}

	public function handle_cleanup(): void {
		$this->guard();
		$result = $this->cleaner->run_batch();
		$redirect = add_query_arg(
			[
				'page'               => 'menagerie',
				'menagerie_cache'    => 'cleaned',
				'menagerie_deleted'  => (string) (int) $result['deleted'],
			],
			admin_url('options-general.php')
		);
		wp_safe_redirect($redirect);
		exit;
	}

	public function handle_clear(): void {
		$this->guard();
		$this->cache->clear_all();
		$redirect = add_query_arg(
			[
				'page'            => 'menagerie',
				'menagerie_cache' => 'cleared',
			],
			admin_url('options-general.php')
		);
		wp_safe_redirect($redirect);
		exit;
	}

	private function guard(): void {
		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('You are not allowed to manage the image cache.', 'menagerie'), 403);
		}
		check_admin_referer(self::NONCE_ACTION);
	}
}
