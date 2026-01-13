<?php
/**
 * Uninstall script
 * Removes all plugin tables when the plugin is uninstalled
 */

// Exit if not called from WordPress
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

global $wpdb;

// Find all tables with the plugin prefix
$pattern = $wpdb->prefix . 'wpdm_%';
$tables = $wpdb->get_results( 
    $wpdb->prepare( "SHOW TABLES LIKE %s", $pattern ),
    ARRAY_N 
);

// Drop each table
foreach ( $tables as $table ) {
    $table_name = $table[0];
    
    // Security: Validate table name matches expected pattern
    // Only drop tables that start with our prefix and contain only alphanumeric + underscore
    $expected_prefix = $wpdb->prefix . 'wpdm_';
    
    // Validate table name format
    if ( strpos( $table_name, $expected_prefix ) === 0 ) {
        // Extract the slug part after the prefix
        $slug_part = substr( $table_name, strlen( $expected_prefix ) );
        
        // Validate slug contains only alphanumeric and underscore
        if ( preg_match( '/^[a-zA-Z0-9_]+$/', $slug_part ) ) {
            // Use esc_sql for additional safety
            $safe_table_name = esc_sql( $table_name );
            $wpdb->query( "DROP TABLE IF EXISTS `{$safe_table_name}`" );
        }
    }
}

// Clean up any options (if we add any in the future)
delete_option( 'wpdm_version' );
