<?php
/**
 * Plugin activation: tables, role, and homepage.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Futterbuddy_Activator {

	/**
	 * Run on plugin activation.
	 */
	public static function activate() {
		self::create_tables();
		self::create_role();
		self::grant_admin_caps();
		self::ensure_app_page();
		update_option( 'futterbuddy_db_version', FUTTERBUDDY_DB_VERSION );
		flush_rewrite_rules();
	}

	/**
	 * Run on plugin deactivation.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Create custom database tables.
	 */
	private static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$foods   = $wpdb->prefix . 'fb_foods';
		$servings = $wpdb->prefix . 'fb_servings';

		$sql_foods = "CREATE TABLE {$foods} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(191) NOT NULL,
			pack_grams int(11) unsigned NOT NULL DEFAULT 0,
			image_attachment_id bigint(20) unsigned DEFAULT NULL,
			max_stand_minutes int(11) unsigned NOT NULL DEFAULT 60,
			note text NULL,
			portion_options longtext NOT NULL,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			created_by bigint(20) unsigned DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY is_active (is_active)
		) {$charset};";

		$sql_servings = "CREATE TABLE {$servings} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			food_id bigint(20) unsigned NOT NULL,
			portion varchar(8) NOT NULL,
			started_at datetime NOT NULL,
			ended_at datetime DEFAULT NULL,
			eaten_level varchar(16) DEFAULT NULL,
			status varchar(16) NOT NULL DEFAULT 'active',
			created_by bigint(20) unsigned DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY ended_at (ended_at),
			KEY food_id (food_id)
		) {$charset};";

		dbDelta( $sql_foods );
		dbDelta( $sql_servings );
	}

	/**
	 * Register Futtermeister role.
	 */
	private static function create_role() {
		add_role(
			'futtermeister',
			'Futtermeister',
			array(
				'read'         => true,
				'upload_files' => true,
				'fb_use_app'   => true,
			)
		);
	}

	/**
	 * Ensure administrators can use the app.
	 */
	private static function grant_admin_caps() {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( 'fb_use_app' );
			$admin->add_cap( 'upload_files' );
		}
	}

	/**
	 * Create app page with shortcode and set as front page.
	 */
	private static function ensure_app_page() {
		$existing_id = (int) get_option( 'futterbuddy_page_id', 0 );
		$page        = $existing_id ? get_post( $existing_id ) : null;

		if ( ! $page || 'publish' !== $page->post_status ) {
			$page_id = wp_insert_post(
				array(
					'post_title'   => 'Futterbuddy',
					'post_name'    => 'futterbuddy',
					'post_content' => '[futterbuddy]',
					'post_status'  => 'publish',
					'post_type'    => 'page',
					'post_author'  => 1,
				),
				true
			);

			if ( ! is_wp_error( $page_id ) && $page_id ) {
				update_option( 'futterbuddy_page_id', (int) $page_id );
				$existing_id = (int) $page_id;
			}
		}

		if ( $existing_id ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $existing_id );
		}
	}
}
