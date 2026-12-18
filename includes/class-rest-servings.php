<?php
/**
 * REST API for servings (active, finish, undo, history).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Futterbuddy_REST_Servings {

	const NAMESPACE = 'futterbuddy/v1';

	const EATEN_LEVELS = array( 'none', 'nibble', 'half', 'all' );

	/**
	 * Register routes.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register serving endpoints.
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/servings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_servings' ),
					'permission_callback' => array( 'Futterbuddy_REST_Foods', 'permission_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_serving' ),
					'permission_callback' => array( 'Futterbuddy_REST_Foods', 'permission_check' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/servings/(?P<id>\d+)/finish',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'finish_serving' ),
				'permission_callback' => array( 'Futterbuddy_REST_Foods', 'permission_check' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/servings/(?P<id>\d+)/undo',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'undo_serving' ),
				'permission_callback' => array( 'Futterbuddy_REST_Foods', 'permission_check' ),
			)
		);
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'fb_servings';
	}

	/**
	 * List servings: active and/or history.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function list_servings( $request ) {
		$status = sanitize_key( (string) $request->get_param( 'status' ) );
		$hours  = (int) $request->get_param( 'hours' );
		if ( $hours <= 0 ) {
			$hours = 48;
		}

		if ( 'active' === $status ) {
			return rest_ensure_response( self::get_active() );
		}

		if ( 'history' === $status ) {
			return rest_ensure_response( self::get_history( $hours ) );
		}

		return rest_ensure_response(
			array(
				'active'  => self::get_active(),
				'history' => self::get_history( $hours ),
			)
		);
	}

	/**
	 * Create a new active serving.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_serving( $request ) {
		$food_id = (int) $request->get_param( 'food_id' );
		$portion = (string) $request->get_param( 'portion' );

		$food = Futterbuddy_REST_Foods::find( $food_id );
		if ( ! $food || ! (int) $food['is_active'] ) {
			return new WP_Error( 'fb_not_found', __( 'Futter nicht gefunden.', 'futterbuddy' ), array( 'status' => 404 ) );
		}

		$options = json_decode( $food['portion_options'], true );
		if ( ! is_array( $options ) || ! in_array( $portion, $options, true ) ) {
			return new WP_Error( 'fb_invalid', __( 'Ungültige Mengenoption.', 'futterbuddy' ), array( 'status' => 400 ) );
		}

		global $wpdb;
		$inserted = $wpdb->insert(
			self::table(),
			array(
				'food_id'    => $food_id,
				'portion'    => $portion,
				'started_at' => current_time( 'mysql' ),
				'status'     => 'active',
				'created_by' => get_current_user_id(),
			),
			array( '%d', '%s', '%s', '%s', '%d' )
		);

		if ( ! $inserted ) {
			return new WP_Error( 'fb_db_error', __( 'Aufstellen fehlgeschlagen.', 'futterbuddy' ), array( 'status' => 500 ) );
		}

		$serving = self::find( (int) $wpdb->insert_id );
		return rest_ensure_response( self::format_serving( $serving ) );
	}

	/**
	 * Finish a serving with eaten level.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function finish_serving( $request ) {
		$id    = (int) $request['id'];
		$level = (string) $request->get_param( 'eaten_level' );

		if ( ! in_array( $level, self::EATEN_LEVELS, true ) ) {
			return new WP_Error( 'fb_invalid', __( 'Ungültige Fressmenge.', 'futterbuddy' ), array( 'status' => 400 ) );
		}

		$serving = self::find( $id );
		if ( ! $serving ) {
			return new WP_Error( 'fb_not_found', __( 'Eintrag nicht gefunden.', 'futterbuddy' ), array( 'status' => 404 ) );
		}
		if ( 'active' !== $serving['status'] ) {
			return new WP_Error( 'fb_invalid', __( 'Eintrag ist nicht aktiv.', 'futterbuddy' ), array( 'status' => 400 ) );
		}

		global $wpdb;
		$wpdb->update(
			self::table(),
			array(
				'ended_at'    => current_time( 'mysql' ),
				'eaten_level' => $level,
				'status'      => 'finished',
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);

		return rest_ensure_response( self::format_serving( self::find( $id ) ) );
	}

	/**
	 * Undo a finished serving (make active again).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function undo_serving( $request ) {
		$id      = (int) $request['id'];
		$serving = self::find( $id );

		if ( ! $serving ) {
			return new WP_Error( 'fb_not_found', __( 'Eintrag nicht gefunden.', 'futterbuddy' ), array( 'status' => 404 ) );
		}
		if ( 'finished' !== $serving['status'] ) {
			return new WP_Error( 'fb_invalid', __( 'Nur beendete Einträge können rückgängig gemacht werden.', 'futterbuddy' ), array( 'status' => 400 ) );
		}

		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table() . ' SET ended_at = NULL, eaten_level = NULL, status = %s WHERE id = %d',
				'active',
				$id
			)
		);

		return rest_ensure_response( self::format_serving( self::find( $id ) ) );
	}

	/**
	 * Get active servings.
	 *
	 * @return array
	 */
	private static function get_active() {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results(
			"SELECT * FROM {$table} WHERE status = 'active' ORDER BY started_at DESC",
			ARRAY_A
		);

		return array_map( array( __CLASS__, 'format_serving' ), $rows ?: array() );
	}

	/**
	 * Get finished servings within hours window, newest first.
	 *
	 * @param int $hours Hours lookback.
	 * @return array
	 */
	private static function get_history( $hours ) {
		global $wpdb;
		$table       = self::table();
		$since_local = date( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( $hours * HOUR_IN_SECONDS ) );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table}
				WHERE status = 'finished' AND ended_at IS NOT NULL AND ended_at >= %s
				ORDER BY ended_at DESC",
				$since_local
			),
			ARRAY_A
		);

		return array_map( array( __CLASS__, 'format_serving' ), $rows ?: array() );
	}

	/**
	 * Find serving by id.
	 *
	 * @param int $id Serving id.
	 * @return array|null
	 */
	private static function find( $id ) {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ),
			ARRAY_A
		);
		return $row ?: null;
	}

	/**
	 * Format serving with food details.
	 *
	 * @param array $row DB row.
	 * @return array
	 */
	public static function format_serving( $row ) {
		$food = Futterbuddy_REST_Foods::find( (int) $row['food_id'] );
		$food_formatted = $food ? Futterbuddy_REST_Foods::format_food( $food ) : null;

		return array(
			'id'                => (int) $row['id'],
			'food_id'           => (int) $row['food_id'],
			'portion'           => $row['portion'],
			'started_at'        => $row['started_at'],
			'ended_at'          => $row['ended_at'],
			'eaten_level'       => $row['eaten_level'],
			'status'            => $row['status'],
			'max_stand_minutes' => $food_formatted ? $food_formatted['max_stand_minutes'] : 60,
			'food'              => $food_formatted,
		);
	}
}
