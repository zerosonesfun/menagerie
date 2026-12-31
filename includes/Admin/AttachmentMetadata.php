<?php
/**
 * Media Library metadata viewer.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Admin;

use Menagerie\Upload\GpsPrivacy;

if (! defined('ABSPATH')) {
	exit;
}

final class AttachmentMetadata {
	public const NONCE_ACTION = 'menagerie_attachment_metadata';

	public const AJAX_ACTION = 'menagerie_attachment_metadata';

	public function __construct(
		private GpsPrivacy $privacy
	) {
	}

	public function register(): void {
		add_filter('attachment_fields_to_edit', [$this, 'fields_to_edit'], 20, 2);
		add_filter('media_row_actions', [$this, 'row_actions'], 20, 2);
		add_action('wp_ajax_' . self::AJAX_ACTION, [$this, 'ajax_read']);
		add_action('add_meta_boxes_attachment', [$this, 'add_meta_box']);
	}

	/**
	 * @param array<string, mixed> $fields Fields.
	 * @param \WP_Post             $post Attachment.
	 * @return array<string, mixed>
	 */
	public function fields_to_edit($fields, $post) {
		if (! is_array($fields) || ! $post instanceof \WP_Post || ! wp_attachment_is_image($post->ID)) {
			return $fields;
		}
		if (! current_user_can('edit_post', $post->ID)) {
			return $fields;
		}
		$fields['menagerie_metadata'] = [
			'label' => __('Image metadata', 'menagerie'),
			'input' => 'html',
			'html'  => $this->button_html((int) $post->ID),
		];
		return $fields;
	}

	/**
	 * @param array<string, string> $actions Actions.
	 * @param \WP_Post              $post Attachment.
	 * @return array<string, string>
	 */
	public function row_actions($actions, $post) {
		if (! is_array($actions) || ! $post instanceof \WP_Post || ! wp_attachment_is_image($post->ID)) {
			return $actions;
		}
		if (! current_user_can('edit_post', $post->ID)) {
			return $actions;
		}
		$actions['menagerie_metadata'] = '<a href="#" class="menagerie-view-metadata" data-attachment-id="' . esc_attr((string) $post->ID) . '">' . esc_html__('View metadata', 'menagerie') . '</a>';
		return $actions;
	}

	public function add_meta_box(): void {
		add_meta_box(
			'menagerie-attachment-metadata',
			__('Menagerie image metadata', 'menagerie'),
			[$this, 'render_meta_box'],
			'attachment',
			'normal',
			'default'
		);
	}

	public function render_meta_box(\WP_Post $post): void {
		if (! wp_attachment_is_image($post->ID) || ! current_user_can('edit_post', $post->ID)) {
			echo '<p>' . esc_html__('Metadata is available for image attachments.', 'menagerie') . '</p>';
			return;
		}
		echo $this->button_html((int) $post->ID); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<div class="menagerie-metadata-panel" hidden></div>';
	}

	public function ajax_read(): void {
		if (! current_user_can('upload_files')) {
			wp_send_json_error([ 'message' => __('You cannot view this metadata.', 'menagerie') ], 403);
		}
		check_ajax_referer(self::NONCE_ACTION, 'nonce');

		$attachment_id = isset($_POST['attachment_id']) && is_scalar($_POST['attachment_id']) ? (int) $_POST['attachment_id'] : 0;
		if ($attachment_id <= 0 || ! current_user_can('edit_post', $attachment_id) || ! wp_attachment_is_image($attachment_id)) {
			wp_send_json_error([ 'message' => __('Image not found.', 'menagerie') ], 404);
		}

		$path = $this->privacy->readable_path($attachment_id);
		if ($path === '' || ! is_readable($path)) {
			wp_send_json_error([ 'message' => __('The image file could not be read.', 'menagerie') ], 404);
		}

		$meta = $this->privacy->reader()->read_file($path);
		wp_send_json_success(
			[
				'format'       => $meta['format'],
				'width'        => $meta['width'],
				'height'       => $meta['height'],
				'readable'     => $meta['readable'],
				'hasLocation'  => $meta['has_location'],
				'error'        => $meta['error'],
				'gpsStatus'    => $this->privacy->status_for_attachment($attachment_id),
				'gpsError'     => $this->privacy->error_for_attachment($attachment_id),
				'exif'         => $meta['exif'],
				'xmp'          => $meta['xmp'],
				'iptc'         => $meta['iptc'],
			]
		);
	}

	private function button_html(int $attachment_id): string {
		return '<button type="button" class="button menagerie-view-metadata" data-attachment-id="' . esc_attr((string) $attachment_id) . '">' . esc_html__('View metadata', 'menagerie') . '</button>';
	}
}
