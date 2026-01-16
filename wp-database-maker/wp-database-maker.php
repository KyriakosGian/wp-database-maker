<?php
/**
 * Plugin Name: WP DataBase Maker
 * Description: Create and manage custom MySQL tables with full CRUD. Frontend display & search included.
 * Version: 1.1.1
 * Author: KyriakosGian.
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Text Domain: wpdm
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Define plugin constants
define( 'WPDM_VERSION', '1.1.1' );
define( 'WPDM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPDM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WPDM_TABLE_PREFIX', 'wpdm_' );

// Require plugin classes
require_once WPDM_PLUGIN_DIR . 'includes/class-wpdm-db.php';
require_once WPDM_PLUGIN_DIR . 'includes/class-wpdm-crud.php';
require_once WPDM_PLUGIN_DIR . 'includes/class-wpdm-admin.php';
require_once WPDM_PLUGIN_DIR . 'includes/class-wpdm-frontend.php';
require_once WPDM_PLUGIN_DIR . 'includes/class-wpdm-styles.php';

// Initialize the plugin
function wpdm_init() {
    // Initialize admin area
    if ( is_admin() ) {
        new WPDM_Admin();
    }
    
    // Initialize frontend (shortcode)
    new WPDM_Frontend();
}
add_action( 'plugins_loaded', 'wpdm_init' );

// Activation hook (placeholder for future use)
register_activation_hook( __FILE__, 'wpdm_activate' );
function wpdm_activate() {
    // Nothing specific needed on activation
    // Tables are created dynamically via admin UI
}

// Deactivation hook
register_deactivation_hook( __FILE__, 'wpdm_deactivate' );
function wpdm_deactivate() {
    // Keep data on deactivation
    // Cleanup happens only on uninstall
}
