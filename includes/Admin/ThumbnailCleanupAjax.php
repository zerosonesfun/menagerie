<?php
/**
 * AJAX handlers for Tools > Menagerie thumbnail cleanup.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Admin;

use Menagerie\Settings\Registry;
use Menagerie\Upload\ThumbnailCleanup;

if (! defined('ABSPATH')) {
	exit;
}

final class ThumbnailCleanupAjax {
	public const NONCE_ACTION = 'menagerie_thumbnail_cleanup';

	public const BATCH_SIZE = 10;

	public function __construct(
		private Registry $registry,
		private ThumbnailCleanup $cleanup
	) {
	}

	public function register(): void {
		add_action('wp_ajax_menagerie_thumbnail_cleanup_start', [$this, 'ajax_start']);
		add_action('wp_ajax_menagerie_thumbnail_cleanup_batch', [$this, 'ajax_batch']);
	}

	public function ajax_start(): void {
		$this->guard();
		$this->require_on_demand();

		wp_send_json_success(
			[
				'total'     => $this->count_image_attachments(),
				'batchSize' => self::BATCH_SIZE,
			]
		);
	}

	public function ajax_batch(): void {
		$this->guard();
		$this->require_on_demand();

		if (function_exists('set_time_limit')) {
			@set_time_limit(120); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		}

		$offset = isset($_POST['offset']) ? absint(wp_unslash($_POST['offset'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$batch  = $this->query_image_attachment_batch($offset, self::BATCH_SIZE);
		$ids    = $batch['ids'];
		$total  = $batch['total'];

		$cleaned = 0;
		$skipped = 0;
		$failed  = [];

		foreach ($ids as $id) {
			try {
				$result = $this->cleanup->cleanup_attachment($id);
			} catch (\Throwable $e) {
				$result = [
					'status'  => 'failed',
					'message' => __('Unexpected error while cleaning this image.', 'menagerie'),
				];
			}
			$status = $result['status'] ?? 'failed';
			if ($status === 'cleaned') {
				++$cleaned;
			} elseif ($status === 'skipped') {
				++$skipped;
			} else {
				$title = get_the_title($id);
				if (! is_string($title) || $title === '') {
					$title = sprintf(
						/* translators: %d: attachment ID */
						__('Attachment #%d', 'menagerie'),
						$id
					);
				}
				$failed[] = [
					'id'     => $id,
					'title'  => $title,
					'reason' => isset($result['message']) ? (string) $result['message'] : __('Unknown error.', 'menagerie'),
				];
			}
		}

		$processed   = count($ids);
		$next_offset = $offset + $processed;
		$done        = $processed < 1 || $next_offset >= $total;

		wp_send_json_success(
			[
				'processed'  => $processed,
				'cleaned'    => $cleaned,
				'skipped'    => $skipped,
				'failed'     => $failed,
				'done'       => $done,
				'nextOffset' => $next_offset,
			]
		);
	}

	private function guard(): void {
		if (! current_user_can(ToolsPage::CAPABILITY)) {
			wp_send_json_error(
				[ 'message' => __('You are not allowed to clean up thumbnails.', 'menagerie') ],
				403
			);
		}
		if (! check_ajax_referer(self::NONCE_ACTION, 'nonce', false)) {
			wp_send_json_error(
				[ 'message' => __('Security check failed. Reload the page and try again.', 'menagerie') ],
				403
			);
		}
	}

	private function require_on_demand(): void {
		if ($this->registry->on_demand_enabled()) {
			return;
		}
		wp_send_json_error(
			[ 'message' => __('Turn on on-demand image generation before running cleanup.', 'menagerie') ],
			400
		);
	}

	private function count_image_attachments(): int {
		$query = new \WP_Query(
			[
				'post_type'              => 'attachment',
				'post_status'            => [ 'inherit', 'private' ],
				'post_mime_type'         => 'image',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			]
		);

		return (int) $query->found_posts;
	}

	/**
	 * @return array{ids: list<int>, total: int}
	 */
	private function query_image_attachment_batch(int $offset, int $limit): array {
		$query = new \WP_Query(
			[
				'post_type'              => 'attachment',
				'post_status'            => [ 'inherit', 'private' ],
				'post_mime_type'         => 'image',
				'posts_per_page'         => $limit,
				'offset'                 => $offset,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			]
		);

		$ids = [];
		foreach ($query->posts as $id) {
			$ids[] = (int) $id;
		}

		return [
			'ids'   => $ids,
			'total' => (int) $query->found_posts,
		];
	}
}
