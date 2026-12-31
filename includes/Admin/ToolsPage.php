<?php
/**
 * Tools > Menagerie admin screen.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Admin;

use Menagerie\Settings\Registry;

if (! defined('ABSPATH')) {
	exit;
}

final class ToolsPage {
	public const SLUG = 'menagerie';

	public const LEGACY_SLUG = 'menagerie-image-converter';

	public const CAPABILITY = 'manage_options';

	public const TAB_CONVERTER = 'converter';

	public const TAB_CLEANUP = 'cleanup';

	public function __construct(
		private ImageConverterPage $converter,
		private Registry $registry
	) {
	}

	public function register(): void {
		add_management_page(
			__('Menagerie', 'menagerie'),
			__('Menagerie', 'menagerie'),
			self::CAPABILITY,
			self::SLUG,
			[$this, 'render_page']
		);
		add_submenu_page(
			'',
			__('Image Converter', 'menagerie'),
			__('Image Converter', 'menagerie'),
			self::CAPABILITY,
			self::LEGACY_SLUG,
			[$this, 'redirect_legacy_converter']
		);
	}

	public function redirect_legacy_converter(): void {
		if (! is_admin()) {
			return;
		}
		$page = isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key((string) wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ($page !== self::LEGACY_SLUG) {
			return;
		}
		if (! current_user_can(self::CAPABILITY)) {
			return;
		}
		wp_safe_redirect(self::url(self::TAB_CONVERTER));
		exit;
	}

	public function render_page(): void {
		if (! current_user_can(self::CAPABILITY)) {
			return;
		}

		$tab = $this->current_tab();

		echo '<div class="wrap menagerie-tools-wrap">';
		echo '<h1>' . esc_html__('Menagerie', 'menagerie') . '</h1>';
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__('Menagerie tools', 'menagerie') . '">';
		$this->render_tab_link(self::TAB_CONVERTER, __('Image Converter', 'menagerie'), $tab);
		$this->render_tab_link(self::TAB_CLEANUP, __('Thumbnail Cleanup', 'menagerie'), $tab);
		echo '</nav>';

		if ($tab === self::TAB_CLEANUP) {
			$this->render_cleanup();
		} else {
			$this->converter->render_converter();
		}

		echo '</div>';
	}

	public static function url(string $tab = self::TAB_CONVERTER): string {
		$tab = $tab === self::TAB_CLEANUP ? self::TAB_CLEANUP : self::TAB_CONVERTER;
		return add_query_arg(
			[
				'page' => self::SLUG,
				'tab'  => $tab,
			],
			admin_url('tools.php')
		);
	}

	private function current_tab(): string {
		$tab = isset($_GET['tab']) && is_string($_GET['tab']) ? sanitize_key((string) wp_unslash($_GET['tab'])) : self::TAB_CONVERTER; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return $tab === self::TAB_CLEANUP ? self::TAB_CLEANUP : self::TAB_CONVERTER;
	}

	private function render_tab_link(string $tab, string $label, string $current): void {
		$class = 'nav-tab' . ($tab === $current ? ' nav-tab-active' : '');
		printf(
			'<a href="%s" class="%s">%s</a>',
			esc_url(self::url($tab)),
			esc_attr($class),
			esc_html($label)
		);
	}

	private function render_cleanup(): void {
		$settings_url = admin_url('options-general.php?page=menagerie');
		$on_demand    = $this->registry->on_demand_enabled();

		echo '<div class="menagerie-cleanup-wrap">';
		echo '<h2>' . esc_html__('Thumbnail Cleanup', 'menagerie') . '</h2>';
		echo '<p class="description">' . esc_html__(
			'Delete WordPress thumbnail files already in the Media Library. Originals, attachment posts, and full JPEG companions stay. After this, Menagerie creates sizes on demand and stores them in the cache.',
			'menagerie'
		) . '</p>';
		echo '<p class="description">' . esc_html__(
			'Direct links to old thumbnail files can 404 after cleanup, including CSS backgrounds and hotlinked -300x200.jpg URLs. Those files stay missing until a page Menagerie can rewrite requests the size again.',
			'menagerie'
		) . '</p>';

		if (! $on_demand) {
			echo '<div class="notice notice-warning inline"><p>';
			echo esc_html__('Turn on on-demand image generation before running cleanup. Otherwise pages that ask for a missing size can break.', 'menagerie');
			echo ' <a href="' . esc_url($settings_url) . '">' . esc_html__('Open Settings > Menagerie', 'menagerie') . '</a>';
			echo '</p></div>';
		}

		echo '<form id="menagerie-thumbnail-cleanup-form" class="menagerie-cleanup-form">';
		$submit_attrs = $on_demand ? [] : [ 'disabled' => 'disabled' ];
		submit_button(__('Clean up thumbnails', 'menagerie'), 'primary', 'menagerie-cleanup-submit', false, $submit_attrs);
		echo '</form>';

		echo '<div id="menagerie-cleanup-progress" class="menagerie-converter-progress" hidden>';
		echo '<div class="menagerie-converter-progress__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-labelledby="menagerie-cleanup-status">';
		echo '<div class="menagerie-converter-progress__bar" style="width:0%"></div>';
		echo '</div>';
		echo '<p id="menagerie-cleanup-status" class="menagerie-converter-status" aria-live="polite"></p>';
		echo '</div>';

		echo '<div id="menagerie-cleanup-summary" class="menagerie-converter-summary" hidden></div>';
		echo '</div>';
	}
}
