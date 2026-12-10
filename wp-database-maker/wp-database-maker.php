<?php
/**
 * Plugin Name: WP DataBase Maker
 * Description: Create and manage custom MySQL tables with full CRUD, Gutenberg blocks, Interactivity API, REST API, and WordPress 7.x Abilities API support.
 * Version: 2.0.0
 * Author: KyriakosGian.
 * Requires at least: 6.5
 * Tested up to: 7.2
 * Requires PHP: 8.0
 * Text Domain: wpdm
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package WP_Database_Maker
 */

declare(strict_types=1);

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
define( 'WPDM_VERSION', '2.0.0' );
define( 'WPDM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPDM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WPDM_TABLE_PREFIX', 'wpdm_' );

// Core classes.
require_once WPDM_PLUGIN_DIR . 'includes/class-wpdm-db.php';
require_once WPDM_PLUGIN_DIR . 'includes/class-wpdm-crud.php';
require_once WPDM_PLUGIN_DIR . 'includes/class-wpdm-styles.php';
require_once WPDM_PLUGIN_DIR . 'includes/class-wpdm-frontend.php';
require_once WPDM_PLUGIN_DIR . 'includes/class-wpdm-rest.php';
require_once WPDM_PLUGIN_DIR . 'includes/class-wpdm-abilities.php';
require_once WPDM_PLUGIN_DIR . 'includes/class-wpdm-blocks.php';

// Admin orchestrator and modular controllers.
require_once WPDM_PLUGIN_DIR . 'includes/class-wpdm-admin.php';
require_once WPDM_PLUGIN_DIR . 'includes/admin/class-wpdm-admin-tables.php';
require_once WPDM_PLUGIN_DIR . 'includes/admin/class-wpdm-admin-records.php';
require_once WPDM_PLUGIN_DIR . 'includes/admin/class-wpdm-admin-schema.php';
require_once WPDM_PLUGIN_DIR . 'includes/admin/class-wpdm-admin-styling.php';
require_once WPDM_PLUGIN_DIR . 'includes/admin/class-wpdm-admin-import-export.php';
require_once WPDM_PLUGIN_DIR . 'includes/admin/class-wpdm-admin-backup.php';

/**
 * Main plugin bootstrapper singleton.
 */
final class WPDM_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Frontend service instance.
	 */
	private WPDM_Frontend $frontend;

	/**
	 * REST API controller instance.
	 */
	private WPDM_REST $rest;

	/**
	 * Abilities API controller instance.
	 */
	private WPDM_Abilities $abilities;

	/**
	 * Blocks controller instance.
	 */
	private WPDM_Blocks $blocks;

	/**
	 * Admin controller instance (loaded in admin only).
	 */
	private ?WPDM_Admin $admin = null;

	/**
	 * Retrieve singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->frontend  = new WPDM_Frontend();
		$this->rest      = new WPDM_REST();
		$this->abilities = new WPDM_Abilities();
		$this->blocks    = new WPDM_Blocks();

		if ( is_admin() ) {
			$this->admin = new WPDM_Admin();
		}
	}

	/**
	 * Get frontend handler instance.
	 *
	 * @return WPDM_Frontend
	 */
	public function frontend(): WPDM_Frontend {
		return $this->frontend;
	}
}

/**
 * Initialize the plugin once all plugins are loaded.
 */
function wpdm_init(): void {
	WPDM_Plugin::instance();
}
add_action( 'plugins_loaded', 'wpdm_init' );

/**
 * Activation hook.
 */
function wpdm_activate(): void {
	update_option( 'wpdm_version', WPDM_VERSION, false );
}
register_activation_hook( __FILE__, 'wpdm_activate' );

/**
 * Deactivation hook (keeps user data intact; full cleanup happens in uninstall.php).
 */
function wpdm_deactivate(): void {
	WPDM_DB::clear_cache();
}
register_deactivation_hook( __FILE__, 'wpdm_deactivate' );
