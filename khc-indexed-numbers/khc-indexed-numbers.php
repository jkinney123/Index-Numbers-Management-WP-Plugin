<?php
/**
 * Plugin Name: KHC Indexed Numbers
 * Description: Centralized, AI-assisted indexed number management for Kinney Health Compliance modules.
 * Version:     0.1.0
 * Author:      Kinney Health Compliance
 * Text Domain: khc-indexed-numbers
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

define( 'KHC_INDEXED_NUMBERS_VERSION', '0.1.0' );
define( 'KHC_INDEXED_NUMBERS_PLUGIN_FILE', __FILE__ );
define( 'KHC_INDEXED_NUMBERS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KHC_INDEXED_NUMBERS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once KHC_INDEXED_NUMBERS_PLUGIN_DIR . 'includes/class-khc-indexed-install.php';
require_once KHC_INDEXED_NUMBERS_PLUGIN_DIR . 'includes/class-khc-indexed-numbers.php';

// Activation: create / update DB tables and schedule cron
register_activation_hook( __FILE__, [ 'KHC_Indexed_Install', 'activate' ] );
// Deactivation: unschedule cron if desired (we'll add later)
register_deactivation_hook( __FILE__, [ 'KHC_Indexed_Install', 'deactivate' ] );

// Bootstrap main plugin
function khc_indexed_numbers_init() {
    // Singleton pattern for convenience
    KHC_Indexed_Numbers::instance();
}
add_action( 'plugins_loaded', 'khc_indexed_numbers_init' );
