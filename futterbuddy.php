<?php
/**
 * Plugin Name:       Futterbuddy
 * Plugin URI:        https://github.com/hjherbst/Futterbuddy
 * Description:       Mobile-first app to track pet food servings: put out, dispose, and review history.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            hjherbst
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       futterbuddy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FUTTERBUDDY_VERSION', '1.0.1' );
define( 'FUTTERBUDDY_FILE', __FILE__ );
define( 'FUTTERBUDDY_PATH', plugin_dir_path( __FILE__ ) );
define( 'FUTTERBUDDY_URL', plugin_dir_url( __FILE__ ) );
define( 'FUTTERBUDDY_DB_VERSION', '1.0.0' );

require_once FUTTERBUDDY_PATH . 'includes/class-activator.php';
require_once FUTTERBUDDY_PATH . 'includes/class-capabilities.php';
require_once FUTTERBUDDY_PATH . 'includes/class-rest-foods.php';
require_once FUTTERBUDDY_PATH . 'includes/class-rest-servings.php';
require_once FUTTERBUDDY_PATH . 'includes/class-rest-media.php';
require_once FUTTERBUDDY_PATH . 'includes/class-frontend.php';
require_once FUTTERBUDDY_PATH . 'includes/class-updater.php';

register_activation_hook( __FILE__, array( 'Futterbuddy_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Futterbuddy_Activator', 'deactivate' ) );

/**
 * Boot plugin services.
 */
function futterbuddy_init() {
	Futterbuddy_Updater::init();
	Futterbuddy_Capabilities::init();
	Futterbuddy_REST_Foods::init();
	Futterbuddy_REST_Servings::init();
	Futterbuddy_REST_Media::init();
	Futterbuddy_Frontend::init();
}
add_action( 'plugins_loaded', 'futterbuddy_init' );
