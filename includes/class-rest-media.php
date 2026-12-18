<?php
/**
 * REST API for image uploads into the media library.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Futterbuddy_REST_Media {

	const NAMESPACE = 'futterbuddy/v1';

	/**
	 * Register routes.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register media upload endpoint.
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/media',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'upload' ),
				'permission_callback' => array( __CLASS__, 'permission_check' ),
			)
		);
	}

	/**
	 * Permission: app use + upload_files.
	 *
	 * @return bool|WP_Error
	 */
	public static function permission_check() {
		$base = Futterbuddy_REST_Foods::permission_check();
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		if ( ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'fb_forbidden', __( 'Kein Upload-Recht.', 'futterbuddy' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Handle multipart image upload.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function upload( $request ) {
		$files = $request->get_file_params();
		if ( empty( $files['file'] ) ) {
			return new WP_Error( 'fb_invalid', __( 'Keine Datei hochgeladen.', 'futterbuddy' ), array( 'status' => 400 ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$file = $files['file'];
		$type = wp_check_filetype( $file['name'] );
		if ( empty( $type['type'] ) || 0 !== strpos( $type['type'], 'image/' ) ) {
			return new WP_Error( 'fb_invalid', __( 'Nur Bilder sind erlaubt.', 'futterbuddy' ), array( 'status' => 400 ) );
		}

		$attachment_id = media_handle_upload( 'file', 0 );
		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		return rest_ensure_response(
			array(
				'id'        => (int) $attachment_id,
				'url'       => wp_get_attachment_image_url( $attachment_id, 'large' ),
				'thumb_url' => wp_get_attachment_image_url( $attachment_id, 'medium' ),
			)
		);
	}
}
