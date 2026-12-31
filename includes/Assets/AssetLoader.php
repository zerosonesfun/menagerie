<?php
/**
 * Enqueues admin assets (settings + Tools > Menagerie) and upload toasts.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Assets;

use Menagerie\Settings\Registry;

if (! defined('ABSPATH')) {
	exit;
}

final class AssetLoader {
	private const SETTINGS_STYLE_HANDLE = 'menagerie-admin-settings';

	private const CONVERTER_SCRIPT_HANDLE = 'menagerie-image-converter';

	private const CONVERTER_STYLE_HANDLE = 'menagerie-image-converter';

	private const TOAST_SCRIPT_HANDLE = 'menagerie-toast';

	private const TOAST_STYLE_HANDLE = 'menagerie-toast';

	public function __construct(
		private Registry $registry
	) {
	}

	/**
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_admin(string $hook_suffix = ''): void {
		if ($this->is_settings_page() && current_user_can('manage_options')) {
			$this->enqueue_admin_settings_style();
		}

		if ($this->is_tools_page() && current_user_can('manage_options')) {
			$this->enqueue_tools_style();
			if ($this->current_tools_tab() === 'cleanup') {
				$this->enqueue_cleanup_assets();
			} else {
				$this->enqueue_converter_assets();
			}
		}

		if (current_user_can('upload_files')) {
			$this->enqueue_metadata_assets();
		}

		$settings = $this->registry->get();
		if (! empty($settings['show_toasts_admin'])
			&& current_user_can('upload_files')
			&& $this->should_enqueue_admin_toasts($hook_suffix)
		) {
			$this->enqueue_toast_assets();
		}
	}

	/**
	 * Limit fetch/XHR toast hooks to screens that actually upload media.
	 */
	private function should_enqueue_admin_toasts(string $hook_suffix): bool {
		if ($hook_suffix === '') {
			return true;
		}
		$hooks = [
			'upload.php',
			'media-new.php',
			'post.php',
			'post-new.php',
			'site-editor.php',
		];
		if (in_array($hook_suffix, $hooks, true)) {
			return true;
		}
		// Block editor / custom post types use post.php / post-new.php; also allow media popups.
		if (str_contains($hook_suffix, 'upload') || str_contains($hook_suffix, 'media')) {
			return true;
		}
		$screen = function_exists('get_current_screen') ? get_current_screen() : null;
		if ($screen && ! empty($screen->is_block_editor)) {
			return true;
		}
		return false;
	}

	public function enqueue_frontend(): void {
		$settings = $this->registry->get();
		if (empty($settings['show_toasts_frontend']) || ! current_user_can('upload_files')) {
			return;
		}
		$this->enqueue_toast_assets();
	}

	private function is_settings_page(): bool {
		if (! isset($_GET['page']) || ! is_string($_GET['page']) || sanitize_key((string) wp_unslash($_GET['page'])) !== 'menagerie') { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		global $pagenow;
		return $pagenow === 'options-general.php';
	}

	private function is_tools_page(): bool {
		if (! isset($_GET['page']) || ! is_string($_GET['page'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		$page = sanitize_key(wp_unslash($_GET['page'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ($page !== 'menagerie' && $page !== 'menagerie-image-converter') {
			return false;
		}
		global $pagenow;
		return $pagenow === 'tools.php';
	}

	private function current_tools_tab(): string {
		$tab = isset($_GET['tab']) && is_string($_GET['tab']) ? sanitize_key((string) wp_unslash($_GET['tab'])) : 'converter'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return $tab === 'cleanup' ? 'cleanup' : 'converter';
	}

	private function enqueue_admin_settings_style(): void {
		$path = MENAGERIE_PATH . 'assets/css/menagerie-admin-settings.css';
		if (! is_readable($path)) {
			return;
		}
		wp_enqueue_style(
			self::SETTINGS_STYLE_HANDLE,
			MENAGERIE_URL . 'assets/css/menagerie-admin-settings.css',
			[],
			(string) filemtime($path)
		);
	}

	private function enqueue_tools_style(): void {
		$css_path = MENAGERIE_PATH . 'assets/css/menagerie-image-converter.css';
		if (! is_readable($css_path)) {
			return;
		}

		wp_enqueue_style(
			self::CONVERTER_STYLE_HANDLE,
			MENAGERIE_URL . 'assets/css/menagerie-image-converter.css',
			[],
			(string) filemtime($css_path)
		);
	}

	private function enqueue_converter_assets(): void {
		$js_path = MENAGERIE_PATH . 'assets/js/menagerie-image-converter.js';
		if (! is_readable($js_path)) {
			return;
		}

		wp_enqueue_script(
			self::CONVERTER_SCRIPT_HANDLE,
			MENAGERIE_URL . 'assets/js/menagerie-image-converter.js',
			[],
			(string) filemtime($js_path),
			true
		);

		wp_localize_script(
			self::CONVERTER_SCRIPT_HANDLE,
			'MenagerieConverter',
			[
				'ajaxUrl' => admin_url('admin-ajax.php'),
				'nonce'   => wp_create_nonce(\Menagerie\Admin\ImageConverterAjax::NONCE_ACTION),
				'strings' => [
					'starting'         => __('Starting…', 'menagerie'),
					'running'          => __('Converting…', 'menagerie'),
					/* translators: 1: current count, 2: total count */
					'progress'         => __('Converting %1$s of %2$s…', 'menagerie'),
					'done'             => __('Conversion finished.', 'menagerie'),
					'confirm'          => __('Convert all Media Library images to the selected format? This cannot be undone.', 'menagerie'),
					'empty'            => __('No images found in the Media Library.', 'menagerie'),
					/* translators: %d: number of converted images */
					'summaryConverted' => __('Converted: %d', 'menagerie'),
					/* translators: %d: number of skipped images */
					'summarySkipped'   => __('Skipped: %d', 'menagerie'),
					/* translators: %d: number of failed images */
					'summaryFailed'    => __('Failed: %d', 'menagerie'),
					'failuresHeading'  => __('Failed conversions', 'menagerie'),
					/* translators: %d: number of additional failures not listed */
					'andMore'          => __('…and %d more.', 'menagerie'),
					'converted'        => __('Converted', 'menagerie'),
					'skipped'          => __('Skipped', 'menagerie'),
					'failed'           => __('Failed', 'menagerie'),
					'error'            => __('Something went wrong. Please try again.', 'menagerie'),
				],
			]
		);
	}

	private function enqueue_cleanup_assets(): void {
		$js_path = MENAGERIE_PATH . 'assets/js/menagerie-thumbnail-cleanup.js';
		if (! is_readable($js_path)) {
			return;
		}

		wp_enqueue_script(
			'menagerie-thumbnail-cleanup',
			MENAGERIE_URL . 'assets/js/menagerie-thumbnail-cleanup.js',
			[],
			(string) filemtime($js_path),
			true
		);

		wp_localize_script(
			'menagerie-thumbnail-cleanup',
			'MenagerieCleanup',
			[
				'ajaxUrl' => admin_url('admin-ajax.php'),
				'nonce'   => wp_create_nonce(\Menagerie\Admin\ThumbnailCleanupAjax::NONCE_ACTION),
				'strings' => [
					'starting'        => __('Starting…', 'menagerie'),
					/* translators: 1: current count, 2: total count */
					'progress'        => __('Cleaning %1$s of %2$s…', 'menagerie'),
					'done'            => __('Cleanup finished.', 'menagerie'),
					'confirm'         => __('Delete existing WordPress thumbnails for every image in the Media Library? Originals stay. This cannot be undone.', 'menagerie'),
					'empty'           => __('No images found in the Media Library.', 'menagerie'),
					/* translators: %d: number of cleaned images */
					'summaryCleaned'  => __('Cleaned: %d', 'menagerie'),
					/* translators: %d: number of skipped images */
					'summarySkipped'  => __('Skipped: %d', 'menagerie'),
					/* translators: %d: number of failed images */
					'summaryFailed'   => __('Failed: %d', 'menagerie'),
					'failuresHeading' => __('Failed cleanups', 'menagerie'),
					/* translators: %d: number of additional failures not listed */
					'andMore'         => __('…and %d more.', 'menagerie'),
					'error'           => __('Something went wrong. Please try again.', 'menagerie'),
				],
			]
		);
	}

	private function enqueue_metadata_assets(): void {
		$css_path = MENAGERIE_PATH . 'assets/css/menagerie-metadata.css';
		$js_path  = MENAGERIE_PATH . 'assets/js/menagerie-metadata.js';
		if (! is_readable($css_path) || ! is_readable($js_path)) {
			return;
		}

		wp_enqueue_style(
			'menagerie-metadata',
			MENAGERIE_URL . 'assets/css/menagerie-metadata.css',
			[],
			(string) filemtime($css_path)
		);
		wp_enqueue_script(
			'menagerie-metadata',
			MENAGERIE_URL . 'assets/js/menagerie-metadata.js',
			[],
			(string) filemtime($js_path),
			true
		);
		wp_localize_script(
			'menagerie-metadata',
			'MenagerieMetadata',
			[
				'ajaxUrl' => admin_url('admin-ajax.php'),
				'nonce'   => wp_create_nonce(\Menagerie\Admin\AttachmentMetadata::NONCE_ACTION),
				'strings' => [
					'loading'    => __('Loading metadata…', 'menagerie'),
					'error'      => __('Metadata could not be loaded.', 'menagerie'),
					'status'     => __('Privacy status', 'menagerie'),
					'clean'      => __('GPS removed and verified.', 'menagerie'),
					'failed'     => __('GPS could not be verified as removed.', 'menagerie'),
					'present'    => __('This file still contains location metadata.', 'menagerie'),
					'none'       => __('No location metadata found in this file.', 'menagerie'),
					'empty'      => __('None', 'menagerie'),
					'unreadable' => __('Metadata could not be read.', 'menagerie'),
				],
			]
		);
	}

	private function enqueue_toast_assets(): void {
		$css_path = MENAGERIE_PATH . 'assets/css/menagerie-toast.css';
		$js_path  = MENAGERIE_PATH . 'assets/js/menagerie-toast.js';
		if (! is_readable($css_path) || ! is_readable($js_path)) {
			return;
		}

		wp_enqueue_style(
			self::TOAST_STYLE_HANDLE,
			MENAGERIE_URL . 'assets/css/menagerie-toast.css',
			[],
			(string) filemtime($css_path)
		);

		wp_enqueue_script(
			self::TOAST_SCRIPT_HANDLE,
			MENAGERIE_URL . 'assets/js/menagerie-toast.js',
			[],
			(string) filemtime($js_path),
			true
		);

		$toasts = $this->registry->get_toast_strings();
		wp_localize_script(
			self::TOAST_SCRIPT_HANDLE,
			'MenagerieToast',
			[
				'strings' => [
					'converted_avif' => $toasts['toast_converted_avif'],
					'fallback_webp'  => $toasts['toast_fallback_webp'],
					'converted_webp' => $toasts['toast_converted_webp'],
					'failed_keep'    => $toasts['toast_failed_keep'],
					'companion_ok'   => $toasts['toast_companion_ok'],
					'dismiss'        => $toasts['toast_dismiss'],
				],
			]
		);
	}
}
