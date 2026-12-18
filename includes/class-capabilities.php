<?php
/**
 * Capabilities and admin restrictions for Futtermeister.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Futterbuddy_Capabilities {

	/**
	 * Hook capability helpers.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'block_admin_for_futtermeister' ) );
		add_filter( 'show_admin_bar', array( __CLASS__, 'hide_admin_bar' ) );
	}

	/**
	 * Whether the current user may use the app.
	 *
	 * @return bool
	 */
	public static function current_user_can_use_app() {
		return is_user_logged_in() && current_user_can( 'fb_use_app' );
	}

	/**
	 * Redirect Futtermeister away from wp-admin (except AJAX/REST essentials).
	 */
	public static function block_admin_for_futtermeister() {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$user = wp_get_current_user();
		if ( ! in_array( 'futtermeister', (array) $user->roles, true ) ) {
			return;
		}

		if ( current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		$page_id = (int) get_option( 'futterbuddy_page_id', 0 );
		$target  = $page_id ? get_permalink( $page_id ) : home_url( '/' );
		wp_safe_redirect( $target );
		exit;
	}

	/**
	 * Hide admin bar for Futtermeister users.
	 *
	 * @param bool $show Whether to show the admin bar.
	 * @return bool
	 */
	public static function hide_admin_bar( $show ) {
		if ( ! is_user_logged_in() ) {
			return $show;
		}

		$user = wp_get_current_user();
		if ( in_array( 'futtermeister', (array) $user->roles, true ) && ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		return $show;
	}
}
