<?php
/**
 * Frontend shortcode, assets, and auth gate.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Futterbuddy_Frontend {

	/**
	 * Whether the current request is rendering the app.
	 *
	 * @var bool
	 */
	private static $is_app = false;

	/**
	 * Hook frontend.
	 */
	public static function init() {
		add_shortcode( 'futterbuddy', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_gate' ) );
		add_filter( 'template_include', array( __CLASS__, 'maybe_fullscreen_template' ), 99 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'wp_head', array( __CLASS__, 'viewport_meta' ), 1 );
	}

	/**
	 * Detect if current page contains the shortcode / is the app page.
	 *
	 * @return bool
	 */
	public static function is_app_request() {
		if ( self::$is_app ) {
			return true;
		}

		$page_id = (int) get_option( 'futterbuddy_page_id', 0 );
		if ( $page_id && is_page( $page_id ) ) {
			return true;
		}

		if ( is_singular() ) {
			$post = get_post();
			if ( $post && has_shortcode( $post->post_content, 'futterbuddy' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Redirect guests to login; mark app mode.
	 */
	public static function maybe_gate() {
		if ( ! self::is_app_request() ) {
			return;
		}

		self::$is_app = true;

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( get_permalink() ) );
			exit;
		}

		if ( ! Futterbuddy_Capabilities::current_user_can_use_app() ) {
			wp_die(
				esc_html__( 'Du hast keinen Zugriff auf Futterbuddy.', 'futterbuddy' ),
				esc_html__( 'Kein Zugriff', 'futterbuddy' ),
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Use a chrome-free template on app pages.
	 *
	 * @param string $template Current template path.
	 * @return string
	 */
	public static function maybe_fullscreen_template( $template ) {
		if ( self::is_app_request() ) {
			return FUTTERBUDDY_PATH . 'templates/fullscreen.php';
		}
		return $template;
	}

	/**
	 * Enqueue app assets only on app pages.
	 */
	public static function enqueue_assets() {
		if ( ! self::is_app_request() ) {
			return;
		}

		// Keep the app chrome-free: drop theme stylesheets.
		global $wp_styles;
		if ( $wp_styles instanceof WP_Styles ) {
			foreach ( array_keys( $wp_styles->registered ) as $handle ) {
				if ( 0 === strpos( $handle, 'futterbuddy' ) ) {
					continue;
				}
				wp_dequeue_style( $handle );
				wp_deregister_style( $handle );
			}
		}

		wp_enqueue_style(
			'futterbuddy-app',
			FUTTERBUDDY_URL . 'assets/css/app.css',
			array(),
			FUTTERBUDDY_VERSION
		);

		wp_enqueue_script(
			'futterbuddy-app',
			FUTTERBUDDY_URL . 'assets/js/app.js',
			array(),
			FUTTERBUDDY_VERSION,
			true
		);

		wp_localize_script(
			'futterbuddy-app',
			'FutterbuddyData',
			array(
				'restUrl'   => esc_url_raw( rest_url( 'futterbuddy/v1' ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'userName'  => wp_get_current_user()->display_name,
				'portions'  => Futterbuddy_REST_Foods::PORTIONS,
				'standSteps'=> self::stand_minute_options(),
				'eatenLevels' => array(
					array(
						'id'    => 'none',
						'label' => 'Verschmäht',
						'hint'  => 'Nichts gefressen',
					),
					array(
						'id'    => 'nibble',
						'label' => 'Angepickt',
						'hint'  => 'Kaum etwas weg',
					),
					array(
						'id'    => 'half',
						'label' => 'Zur Hälfte',
						'hint'  => 'Etwa die Hälfte',
					),
					array(
						'id'    => 'all',
						'label' => 'Alles weg',
						'hint'  => 'Komplett gefressen',
					),
				),
				'i18n' => array(
					'emptyActive'   => 'Noch kein Futter aufgestellt',
					'emptyHistory'  => 'Keine Einträge in den letzten 48 Stunden',
					'emptyFoods'    => 'Noch kein Futter angelegt',
					'undo'          => 'Rückgängig',
					'removed'       => 'Entfernt',
					'save'          => 'Speichern',
					'putOut'        => 'Futter aufgestellt',
					'newFood'       => 'Neues Futter',
					'editFood'      => 'Futter bearbeiten',
					'historyTitle'  => 'Letzte 48 Stunden',
					'choosePortion' => 'Menge wählen',
					'chooseFood'    => 'Futter wählen',
				),
			)
		);
	}

	/**
	 * Stand-time dropdown options (30 min steps up to 12 hours).
	 *
	 * @return array
	 */
	private static function stand_minute_options() {
		$options = array();
		for ( $m = 30; $m <= 720; $m += 30 ) {
			$hours = intdiv( $m, 60 );
			$mins  = $m % 60;
			if ( $hours && $mins ) {
				$label = sprintf( '%d Std. %d Min.', $hours, $mins );
			} elseif ( $hours ) {
				$label = sprintf( _n( '%d Stunde', '%d Stunden', $hours, 'futterbuddy' ), $hours );
			} else {
				$label = sprintf( '%d Min.', $mins );
			}
			$options[] = array(
				'value' => $m,
				'label' => $label,
			);
		}
		return $options;
	}

	/**
	 * Shortcode output: app root markup.
	 *
	 * @return string
	 */
	public static function render_shortcode() {
		self::$is_app = true;
		ob_start();
		include FUTTERBUDDY_PATH . 'templates/app.php';
		return ob_get_clean();
	}

	/**
	 * Body class for fullscreen styling.
	 *
	 * @param array $classes Body classes.
	 * @return array
	 */
	public static function body_class( $classes ) {
		if ( self::is_app_request() ) {
			$classes[] = 'futterbuddy-app-body';
		}
		return $classes;
	}

	/**
	 * Ensure mobile viewport.
	 */
	public static function viewport_meta() {
		if ( ! self::is_app_request() ) {
			return;
		}
		echo '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">' . "\n";
		echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="theme-color" content="#1a2e1f">' . "\n";
	}
}
