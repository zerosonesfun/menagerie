<?php
/**
 * Loads translations.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie;

if (! defined('ABSPATH')) {
	exit;
}

final class I18n {
	/**
	 * Register the text domain path. Actual loading is deferred (JIT) until a
	 * translation is needed. Safe on init for WordPress 6.7+.
	 */
	public function load(): void {
		// Bundled translations live in /languages, including GitHub installs.
		load_plugin_textdomain( // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
			'menagerie',
			false,
			dirname(MENAGERIE_BASENAME) . '/languages'
		);
	}
}
