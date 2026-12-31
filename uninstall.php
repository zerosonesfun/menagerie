<?php
/**
 * Uninstall: remove plugin options, companion files, and Menagerie meta.
 *
 * @package Menagerie
 */

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

if (! function_exists('wp_delete_file')) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
}

/**
 * Clean options, companions, and meta for the current blog.
 */
$menagerie_uninstall_blog = static function (): void {
	delete_option('menagerie_settings');
	delete_option('menagerie_cache_stats');
	delete_transient('menagerie_conflict_scan');
	delete_transient('menagerie_cache_cleanup_lock');
	delete_transient('menagerie_gen_unsigned');
	wp_clear_scheduled_hook('menagerie_cache_cleanup');

	$uploads_cache = wp_get_upload_dir();
	if (empty($uploads_cache['error']) && ! empty($uploads_cache['basedir'])) {
		$cache_root = path_join((string) $uploads_cache['basedir'], 'menagerie-cache');
		$cache_real = realpath($cache_root);
		$base_real  = realpath((string) $uploads_cache['basedir']);
		if ($cache_real !== false && $base_real !== false) {
			$cache_real = wp_normalize_path($cache_real);
			$base_real  = wp_normalize_path($base_real);
			if (str_starts_with($cache_real, trailingslashit($base_real)) && is_dir($cache_real)) {
				$menagerie_delete_cache_tree = static function (string $dir) use (&$menagerie_delete_cache_tree, $base_real): void {
					$items = scandir($dir);
					if (! is_array($items)) {
						return;
					}
					foreach ($items as $item) {
						if ($item === '.' || $item === '..') {
							continue;
						}
						$path = path_join($dir, $item);
						$real = realpath($path);
						if ($real === false) {
							continue;
						}
						$real = wp_normalize_path($real);
						if (! str_starts_with($real, trailingslashit($base_real))) {
							continue;
						}
						if (is_dir($real)) {
							$menagerie_delete_cache_tree($real);
						} elseif (is_file($real)) {
							wp_delete_file($real);
						}
					}
					@rmdir($dir); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
				};
				$menagerie_delete_cache_tree($cache_real);
			}
		}
	}

	global $wpdb;

	$uploads = wp_get_upload_dir();
	if (empty($uploads['error']) && ! empty($uploads['basedir'])) {
		$basedir = wp_normalize_path((string) $uploads['basedir']);
		$prefix  = trailingslashit($basedir);

		$delete_relative = static function (string $rel) use ($basedir, $prefix): void {
			$rel = ltrim(str_replace('\\', '/', $rel), '/');
			if ($rel === ''
				|| str_contains($rel, '..')
				|| str_contains($rel, "\0")
				|| preg_match('#^[a-zA-Z]:#', $rel) === 1
			) {
				return;
			}

			$path = wp_normalize_path(path_join($basedir, $rel));
			if ($path !== $basedir && ! str_starts_with($path, $prefix)) {
				return;
			}

			if (! is_file($path)) {
				return;
			}

			$real_path = realpath($path);
			$real_base = realpath($basedir);
			if ($real_path === false || $real_base === false) {
				return;
			}
			$real_path   = wp_normalize_path($real_path);
			$real_base   = wp_normalize_path($real_base);
			$real_prefix = trailingslashit($real_base);
			if ($real_path !== $real_base && ! str_starts_with($real_path, $real_prefix)) {
				return;
			}

			wp_delete_file($real_path);
		};

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$companions = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s",
				'_menagerie_jpeg_relative'
			)
		);
		if (is_array($companions)) {
			foreach ($companions as $row) {
				$rel = isset($row->meta_value) ? (string) $row->meta_value : '';
				if ($rel !== '') {
					$delete_relative($rel);
				}
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$sized = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s",
				'_menagerie_jpeg_sizes'
			)
		);
		if (is_array($sized)) {
			foreach ($sized as $row) {
				$raw = isset($row->meta_value) ? (string) $row->meta_value : '';
				if ($raw === '') {
					continue;
				}
				$map = json_decode($raw, true);
				if (! is_array($map)) {
					continue;
				}
				foreach ($map as $rel) {
					if (is_string($rel) && $rel !== '') {
						$delete_relative($rel);
					}
				}
			}
		}
	}

	if (empty($uploads['error']) && ! empty($uploads['basedir'])) {
		$basedir = wp_normalize_path((string) $uploads['basedir']);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$quarantined = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s",
				'_menagerie_gps_quarantine'
			)
		);
		if (is_array($quarantined)) {
			foreach ($quarantined as $row) {
				$raw = isset($row->meta_value) ? (string) $row->meta_value : '';
				if ($raw === '') {
					continue;
				}
				$files = [];
				if (str_starts_with($raw, '{')) {
					$decoded = json_decode($raw, true);
					if (is_array($decoded) && ! empty($decoded['files']) && is_array($decoded['files'])) {
						$files = $decoded['files'];
					}
				}
				foreach ($files as $file) {
					if (! is_array($file) || empty($file['to']) || ! is_string($file['to'])) {
						continue;
					}
					$from_rel = isset($file['from']) && is_string($file['from']) ? $file['from'] : '';
					$to_rel   = ltrim(str_replace('\\', '/', $file['to']), '/');
					$from_rel = ltrim(str_replace('\\', '/', $from_rel), '/');
					if ($to_rel === '' || str_contains($to_rel, '..') || str_contains($to_rel, "\0") || ! str_starts_with($to_rel, 'menagerie-quarantine/')) {
						continue;
					}
					if ($from_rel !== '' && ( str_contains($from_rel, '..') || str_contains($from_rel, "\0") )) {
						continue;
					}
					$to_path = path_join($basedir, $to_rel);
					if ($from_rel !== '' && is_file($to_path) && ! is_file(path_join($basedir, $from_rel))) {
						$from_path = path_join($basedir, $from_rel);
						$from_dir  = dirname($from_path);
						if (! is_dir($from_dir)) {
							wp_mkdir_p($from_dir);
						}
						@rename($to_path, $from_path); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
					} elseif (is_file($to_path)) {
						wp_delete_file($to_path);
					}
				}
			}
		}
		$quarantine_dir = path_join($basedir, 'menagerie-quarantine');
		if (is_dir($quarantine_dir)) {
			$leftovers = scandir($quarantine_dir);
			if (is_array($leftovers)) {
				foreach ($leftovers as $item) {
					if ($item === '.' || $item === '..') {
						continue;
					}
					$leftover = path_join($quarantine_dir, $item);
					if (is_file($leftover)) {
						wp_delete_file($leftover);
					}
				}
			}
			@rmdir($quarantine_dir); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
	}

	$meta_keys = [
		'_menagerie_processed',
		'_menagerie_original_bytes',
		'_menagerie_optimized_bytes',
		'_menagerie_mime_out',
		'_menagerie_processed_at',
		'_menagerie_server_fallback',
		'_menagerie_jpeg_relative',
		'_menagerie_jpeg_width',
		'_menagerie_jpeg_height',
		'_menagerie_jpeg_sizes',
		'_menagerie_upload_outcome',
		'_menagerie_keep_eager_sizes',
		'_menagerie_gps_status',
		'_menagerie_gps_error',
		'_menagerie_gps_quarantine',
	];

	foreach ($meta_keys as $key) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$wpdb->delete($wpdb->postmeta, [ 'meta_key' => $key ], [ '%s' ]);
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->delete(
		$wpdb->usermeta,
		[ 'meta_key' => 'menagerie_dismiss_conflict_notice' ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		[ '%s' ]
	);
};

if (is_multisite()) {
	$menagerie_site_ids = get_sites([ 'fields' => 'ids', 'number' => 0 ]);
	if (is_array($menagerie_site_ids)) {
		foreach ($menagerie_site_ids as $menagerie_site_id) {
			switch_to_blog((int) $menagerie_site_id);
			$menagerie_uninstall_blog();
			restore_current_blog();
		}
	}
} else {
	$menagerie_uninstall_blog();
}
