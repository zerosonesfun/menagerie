<?php
/**
 * Lightweight service container.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie;

if (! defined('ABSPATH')) {
	exit;
}

final class Container {
	/**
	 * @var array<string, object>
	 */
	private array $instances = [];

	/**
	 * @var array<string, callable(Container): object>
	 */
	private array $factories = [];

	public function __construct() {
		$this->factories = [
			Settings\Registry::class => static function (self $c): Settings\Registry {
				return new Settings\Registry();
			},
			Admin\Notices::class => static function (self $c): Admin\Notices {
				return new Admin\Notices(
					$c->get(Settings\Registry::class),
					$c->get(Upload\ImageEncoder::class)
				);
			},
			Admin\SettingsPage::class => static function (self $c): Admin\SettingsPage {
				return new Admin\SettingsPage(
					$c->get(Settings\Registry::class),
					$c->get(Delivery\CacheStore::class)
				);
			},
			Assets\AssetLoader::class => static function (self $c): Assets\AssetLoader {
				return new Assets\AssetLoader(
					$c->get(Settings\Registry::class)
				);
			},
			Metadata\MetadataReader::class => static function (self $c): Metadata\MetadataReader {
				unset($c);
				return new Metadata\MetadataReader();
			},
			Metadata\GpsStripper::class => static function (self $c): Metadata\GpsStripper {
				return new Metadata\GpsStripper(
					$c->get(Metadata\MetadataReader::class)
				);
			},
			Metadata\MetadataPorter::class => static function (self $c): Metadata\MetadataPorter {
				return new Metadata\MetadataPorter(
					$c->get(Metadata\MetadataReader::class)
				);
			},
			Upload\GpsPrivacy::class => static function (self $c): Upload\GpsPrivacy {
				return new Upload\GpsPrivacy(
					$c->get(Settings\Registry::class),
					$c->get(Metadata\GpsStripper::class),
					$c->get(Metadata\MetadataReader::class),
					$c->get(Metadata\MetadataPorter::class)
				);
			},
			Upload\ImageEncoder::class => static function (self $c): Upload\ImageEncoder {
				return new Upload\ImageEncoder();
			},
			Upload\OutputFormat::class => static function (self $c): Upload\OutputFormat {
				return new Upload\OutputFormat(
					$c->get(Settings\Registry::class)
				);
			},
			Upload\JpegCompanion::class => static function (self $c): Upload\JpegCompanion {
				return new Upload\JpegCompanion(
					$c->get(Settings\Registry::class),
					$c->get(Upload\ImageEncoder::class),
					$c->get(Upload\GpsPrivacy::class)
				);
			},
			Upload\LibraryConverter::class => static function (self $c): Upload\LibraryConverter {
				return new Upload\LibraryConverter(
					$c->get(Settings\Registry::class),
					$c->get(Upload\ImageEncoder::class),
					$c->get(Upload\JpegCompanion::class),
					$c->get(Upload\GpsPrivacy::class)
				);
			},
			Upload\UploadOutcome::class => static function (self $c): Upload\UploadOutcome {
				return new Upload\UploadOutcome(
					$c->get(Settings\Registry::class),
					$c->get(Upload\ImageEncoder::class),
					$c->get(Upload\JpegCompanion::class),
					$c->get(Upload\LibraryConverter::class)
				);
			},
			Admin\ImageConverterPage::class => static function (self $c): Admin\ImageConverterPage {
				return new Admin\ImageConverterPage(
					$c->get(Upload\ImageEncoder::class)
				);
			},
			Admin\ToolsPage::class => static function (self $c): Admin\ToolsPage {
				return new Admin\ToolsPage(
					$c->get(Admin\ImageConverterPage::class),
					$c->get(Settings\Registry::class)
				);
			},
			Admin\ImageConverterAjax::class => static function (self $c): Admin\ImageConverterAjax {
				return new Admin\ImageConverterAjax(
					$c->get(Upload\ImageEncoder::class),
					$c->get(Upload\LibraryConverter::class)
				);
			},
			Upload\ThumbnailCleanup::class => static function (self $c): Upload\ThumbnailCleanup {
				return new Upload\ThumbnailCleanup(
					$c->get(Settings\Registry::class)
				);
			},
			Admin\ThumbnailCleanupAjax::class => static function (self $c): Admin\ThumbnailCleanupAjax {
				return new Admin\ThumbnailCleanupAjax(
					$c->get(Settings\Registry::class),
					$c->get(Upload\ThumbnailCleanup::class)
				);
			},
			Frontend\PictureFallback::class => static function (self $c): Frontend\PictureFallback {
				return new Frontend\PictureFallback(
					$c->get(Settings\Registry::class),
					$c->get(Upload\JpegCompanion::class),
					$c->get(Delivery\AttachmentBridge::class)
				);
			},
			Delivery\ThumbnailGuard::class => static function (self $c): Delivery\ThumbnailGuard {
				return new Delivery\ThumbnailGuard(
					$c->get(Settings\Registry::class)
				);
			},
			Delivery\SourceResolver::class => static function (self $c): Delivery\SourceResolver {
				return new Delivery\SourceResolver(
					$c->get(Settings\Registry::class)
				);
			},
			Delivery\CacheStore::class => static function (self $c): Delivery\CacheStore {
				return new Delivery\CacheStore();
			},
			Delivery\DerivativeGenerator::class => static function (self $c): Delivery\DerivativeGenerator {
				return new Delivery\DerivativeGenerator(
					$c->get(Upload\ImageEncoder::class),
					$c->get(Upload\GpsPrivacy::class)
				);
			},
			Delivery\AccessTracker::class => static function (self $c): Delivery\AccessTracker {
				return new Delivery\AccessTracker(
					$c->get(Delivery\CacheStore::class)
				);
			},
			Delivery\ImageUrls::class => static function (self $c): Delivery\ImageUrls {
				return new Delivery\ImageUrls(
					$c->get(Settings\Registry::class),
					$c->get(Delivery\SourceResolver::class),
					$c->get(Delivery\DerivativeGenerator::class)
				);
			},
			Delivery\DeliveryEndpoint::class => static function (self $c): Delivery\DeliveryEndpoint {
				return new Delivery\DeliveryEndpoint(
					$c->get(Settings\Registry::class),
					$c->get(Delivery\SourceResolver::class),
					$c->get(Delivery\CacheStore::class),
					$c->get(Delivery\DerivativeGenerator::class),
					$c->get(Delivery\ImageUrls::class),
					$c->get(Delivery\AccessTracker::class),
					$c->get(Upload\GpsPrivacy::class)
				);
			},
			Delivery\AttachmentBridge::class => static function (self $c): Delivery\AttachmentBridge {
				return new Delivery\AttachmentBridge(
					$c->get(Settings\Registry::class),
					$c->get(Delivery\SourceResolver::class),
					$c->get(Delivery\ImageUrls::class),
					$c->get(Delivery\DerivativeGenerator::class)
				);
			},
			Delivery\HtmlRewriter::class => static function (self $c): Delivery\HtmlRewriter {
				return new Delivery\HtmlRewriter(
					$c->get(Settings\Registry::class),
					$c->get(Delivery\SourceResolver::class),
					$c->get(Delivery\ImageUrls::class),
					$c->get(Delivery\DerivativeGenerator::class)
				);
			},
			Delivery\CacheCleaner::class => static function (self $c): Delivery\CacheCleaner {
				return new Delivery\CacheCleaner(
					$c->get(Settings\Registry::class),
					$c->get(Delivery\CacheStore::class),
					$c->get(Delivery\SourceResolver::class)
				);
			},
			Admin\AttachmentMetadata::class => static function (self $c): Admin\AttachmentMetadata {
				return new Admin\AttachmentMetadata(
					$c->get(Upload\GpsPrivacy::class)
				);
			},
			Admin\CacheMaintenance::class => static function (self $c): Admin\CacheMaintenance {
				return new Admin\CacheMaintenance(
					$c->get(Delivery\CacheStore::class),
					$c->get(Delivery\CacheCleaner::class)
				);
			},
			Frontend\OpenGraph::class => static function (self $c): Frontend\OpenGraph {
				return new Frontend\OpenGraph(
					$c->get(Settings\Registry::class),
					$c->get(Upload\JpegCompanion::class)
				);
			},
			I18n::class => static function (self $c): I18n {
				return new I18n();
			},
		];
	}

	/**
	 * @template T of object
	 * @param class-string<T> $id
	 * @return T
	 */
	public function get(string $id): object {
		if (! isset($this->instances[$id])) {
			if (! isset($this->factories[$id])) {
				throw new \InvalidArgumentException(esc_html('Unknown service: ' . $id));
			}
			$this->instances[$id] = ($this->factories[$id])($this);
		}

		/** @var T */
		return $this->instances[$id];
	}
}
