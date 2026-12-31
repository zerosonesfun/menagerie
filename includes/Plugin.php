<?php
/**
 * Main plugin bootstrap: registers hooks.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie;

if (! defined('ABSPATH')) {
	exit;
}

final class Plugin {
	public function __construct(
		private Container $container
	) {
	}

	public function register(): void {
		// init (not plugins_loaded): avoids early translation JIT warnings on WP 6.7+.
		add_action('init', [$this->container->get(I18n::class), 'load'], 0);

		$registry = $this->container->get(Settings\Registry::class);
		add_action('admin_init', [$registry, 'register']);

		$settings = $this->container->get(Admin\SettingsPage::class);
		add_action('admin_menu', [$settings, 'register']);

		$tools = $this->container->get(Admin\ToolsPage::class);
		add_action('admin_menu', [$tools, 'register']);
		add_action('admin_init', [$tools, 'redirect_legacy_converter']);

		$converter_ajax = $this->container->get(Admin\ImageConverterAjax::class);
		$converter_ajax->register();

		$cleanup_ajax = $this->container->get(Admin\ThumbnailCleanupAjax::class);
		$cleanup_ajax->register();

		$notices = $this->container->get(Admin\Notices::class);
		$notices->register();

		$assets = $this->container->get(Assets\AssetLoader::class);
		add_action('admin_enqueue_scripts', [$assets, 'enqueue_admin']);
		add_action('wp_enqueue_scripts', [$assets, 'enqueue_frontend']);

		$output_format = $this->container->get(Upload\OutputFormat::class);
		$output_format->register();

		$jpeg_companion = $this->container->get(Upload\JpegCompanion::class);
		add_action('init', [$jpeg_companion, 'register']);

		$gps = $this->container->get(Upload\GpsPrivacy::class);
		add_action('init', [$gps, 'register']);

		$metadata_viewer = $this->container->get(Admin\AttachmentMetadata::class);
		add_action('init', [$metadata_viewer, 'register']);

		$upload_outcome = $this->container->get(Upload\UploadOutcome::class);
		add_action('init', [$upload_outcome, 'register']);

		$picture = $this->container->get(Frontend\PictureFallback::class);
		$picture->register();

		$og = $this->container->get(Frontend\OpenGraph::class);
		$og->register();

		$this->container->get(Delivery\ThumbnailGuard::class)->register();
		$this->container->get(Delivery\DeliveryEndpoint::class)->register();
		$this->container->get(Delivery\AttachmentBridge::class)->register();
		$this->container->get(Delivery\HtmlRewriter::class)->register();
		$this->container->get(Delivery\CacheCleaner::class)->register();
		$this->container->get(Admin\CacheMaintenance::class)->register();
	}

	public static function activate(): void {
		$registry = new Settings\Registry();
		if (get_option($registry->get_option_name(), null) === null) {
			add_option($registry->get_option_name(), $registry->get_defaults());
		}
	}

	public static function deactivate(): void {
		Delivery\CacheCleaner::unschedule();
	}
}
