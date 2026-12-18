<?php
/**
 * REST API for food catalog.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Futterbuddy_REST_Foods {

	const NAMESPACE = 'futterbuddy/v1';

	const PORTIONS = array( '1/1', '1/2', '1/3', '1/4', '1/5' );

	/**
	 * Register routes.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register food endpoints.
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/foods',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_foods' ),
					'permission_callback' => array( __CLASS__, 'permission_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_food' ),
					'permission_callback' => array( __CLASS__, 'permission_check' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/foods/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_food' ),
					'permission_callback' => array( __CLASS__, 'permission_check' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'update_food' ),
					'permission_callback' => array( __CLASS__, 'permission_check' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'delete_food' ),
					'permission_callback' => array( __CLASS__, 'permission_check' ),
				),
			)
		);
	}

	/**
	 * Permission for app users.
	 *
	 * @return bool|WP_Error
	 */
	public static function permission_check() {
		if ( ! Futterbuddy_Capabilities::current_user_can_use_app() ) {
			return new WP_Error( 'fb_forbidden', __( 'Keine Berechtigung.', 'futterbuddy' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Table name helper.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'fb_foods';
	}

	/**
	 * List active foods.
	 *
	 * @return WP_REST_Response
	 */
	public static function list_foods() {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results(
			"SELECT * FROM {$table} WHERE is_active = 1 ORDER BY name ASC",
			ARRAY_A
		);

		$items = array_map( array( __CLASS__, 'format_food' ), $rows ?: array() );
		return rest_ensure_response( $items );
	}

	/**
	 * Get one food.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_food( $request ) {
		$food = self::find( (int) $request['id'] );
		if ( ! $food ) {
			return new WP_Error( 'fb_not_found', __( 'Futter nicht gefunden.', 'futterbuddy' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( self::format_food( $food ) );
	}

	/**
	 * Create food.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_food( $request ) {
		$data = self::sanitize_payload( $request );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		global $wpdb;
		$now = current_time( 'mysql' );

		$inserted = $wpdb->insert(
			self::table(),
			array(
				'name'                => $data['name'],
				'pack_grams'          => $data['pack_grams'],
				'image_attachment_id' => $data['image_attachment_id'],
				'max_stand_minutes'   => $data['max_stand_minutes'],
				'note'                => $data['note'],
				'portion_options'     => wp_json_encode( $data['portion_options'] ),
				'is_active'           => 1,
				'created_by'          => get_current_user_id(),
				'created_at'          => $now,
				'updated_at'          => $now,
			),
			array( '%s', '%d', '%d', '%d', '%s', '%s', '%d', '%d', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return new WP_Error( 'fb_db_error', __( 'Speichern fehlgeschlagen.', 'futterbuddy' ), array( 'status' => 500 ) );
		}

		$food = self::find( (int) $wpdb->insert_id );
		return rest_ensure_response( self::format_food( $food ) );
	}

	/**
	 * Update food.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_food( $request ) {
		$id   = (int) $request['id'];
		$food = self::find( $id );
		if ( ! $food || ! (int) $food['is_active'] ) {
			return new WP_Error( 'fb_not_found', __( 'Futter nicht gefunden.', 'futterbuddy' ), array( 'status' => 404 ) );
		}

		$data = self::sanitize_payload( $request );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		global $wpdb;
		$wpdb->update(
			self::table(),
			array(
				'name'                => $data['name'],
				'pack_grams'          => $data['pack_grams'],
				'image_attachment_id' => $data['image_attachment_id'],
				'max_stand_minutes'   => $data['max_stand_minutes'],
				'note'                => $data['note'],
				'portion_options'     => wp_json_encode( $data['portion_options'] ),
				'updated_at'          => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%d', '%d', '%d', '%s', '%s', '%s' ),
			array( '%d' )
		);

		return rest_ensure_response( self::format_food( self::find( $id ) ) );
	}

	/**
	 * Soft-delete food.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_food( $request ) {
		$id   = (int) $request['id'];
		$food = self::find( $id );
		if ( ! $food ) {
			return new WP_Error( 'fb_not_found', __( 'Futter nicht gefunden.', 'futterbuddy' ), array( 'status' => 404 ) );
		}

		global $wpdb;
		$wpdb->update(
			self::table(),
			array(
				'is_active'  => 0,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%d', '%s' ),
			array( '%d' )
		);

		return rest_ensure_response( array( 'deleted' => true, 'id' => $id ) );
	}

	/**
	 * Find food row by id.
	 *
	 * @param int $id Food id.
	 * @return array|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ),
			ARRAY_A
		);
		return $row ?: null;
	}

	/**
	 * Sanitize create/update payload.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	private static function sanitize_payload( $request ) {
		$name = sanitize_text_field( (string) $request->get_param( 'name' ) );
		if ( '' === $name ) {
			return new WP_Error( 'fb_invalid', __( 'Name ist erforderlich.', 'futterbuddy' ), array( 'status' => 400 ) );
		}

		$pack_grams = (int) $request->get_param( 'pack_grams' );
		if ( $pack_grams < 1 ) {
			return new WP_Error( 'fb_invalid', __( 'Packungsgröße in Gramm ist erforderlich.', 'futterbuddy' ), array( 'status' => 400 ) );
		}

		$max_stand = (int) $request->get_param( 'max_stand_minutes' );
		if ( $max_stand < 30 || $max_stand % 30 !== 0 ) {
			return new WP_Error( 'fb_invalid', __( 'Standzeit muss in 30-Minuten-Schritten sein.', 'futterbuddy' ), array( 'status' => 400 ) );
		}

		$portions = $request->get_param( 'portion_options' );
		if ( ! is_array( $portions ) ) {
			$portions = array();
		}
		$portions = array_values(
			array_intersect(
				array_map( 'strval', $portions ),
				self::PORTIONS
			)
		);
		if ( empty( $portions ) ) {
			return new WP_Error( 'fb_invalid', __( 'Mindestens eine Mengenoption wählen.', 'futterbuddy' ), array( 'status' => 400 ) );
		}

		$image_id = $request->get_param( 'image_attachment_id' );
		$image_id = $image_id ? (int) $image_id : null;
		if ( $image_id && ! wp_attachment_is_image( $image_id ) ) {
			return new WP_Error( 'fb_invalid', __( 'Ungültiges Bild.', 'futterbuddy' ), array( 'status' => 400 ) );
		}

		return array(
			'name'                => $name,
			'pack_grams'          => $pack_grams,
			'image_attachment_id' => $image_id,
			'max_stand_minutes'   => $max_stand,
			'note'                => sanitize_textarea_field( (string) $request->get_param( 'note' ) ),
			'portion_options'     => $portions,
		);
	}

	/**
	 * Format food for API response.
	 *
	 * @param array $row DB row.
	 * @return array
	 */
	public static function format_food( $row ) {
		$options = json_decode( $row['portion_options'], true );
		if ( ! is_array( $options ) ) {
			$options = array();
		}

		$image_id  = ! empty( $row['image_attachment_id'] ) ? (int) $row['image_attachment_id'] : 0;
		$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'large' ) : '';
		$thumb_url = $image_id ? wp_get_attachment_image_url( $image_id, 'medium' ) : '';

		return array(
			'id'                  => (int) $row['id'],
			'name'                => $row['name'],
			'pack_grams'          => (int) $row['pack_grams'],
			'image_attachment_id' => $image_id ?: null,
			'image_url'           => $image_url ?: null,
			'thumb_url'           => $thumb_url ?: $image_url ?: null,
			'max_stand_minutes'   => (int) $row['max_stand_minutes'],
			'note'                => $row['note'] ? $row['note'] : '',
			'portion_options'     => $options,
			'is_active'           => (bool) $row['is_active'],
			'created_at'          => $row['created_at'],
			'updated_at'          => $row['updated_at'],
		);
	}
}
