<?php
/**
 * Uninstall script
 *
 * Removes all plugin tables, options, and transients when the plugin is uninstalled.
 *
 * @package WP_Database_Maker
 */

// Exit if not called from WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$expected_prefix = $wpdb->prefix . 'wpdm_';
$pattern         = $wpdb->esc_like( $expected_prefix ) . '%';

// Find all tables with the plugin prefix.
$tables = $wpdb->get_results(
	$wpdb->prepare( 'SHOW TABLES LIKE %s', $pattern ),
	ARRAY_N
);

if ( is_array( $tables ) ) {
	foreach ( $tables as $table ) {
		$table_name = $table[0] ?? '';

		// Security: Validate table name starts with our prefix and slug matches allowed characters.
		if ( str_starts_with( $table_name, $expected_prefix ) ) {
			$slug_part = substr( $table_name, strlen( $expected_prefix ) );

			// Allow alphanumeric, underscore, and hyphen (legacy slugs created with sanitize_key).
			if ( preg_match( '/^[a-zA-Z0-9_-]+$/', $slug_part ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
				$wpdb->query(
					$wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name )
				);
			}
		}
	}
}

// Clean up all plugin options and transients.
$option_patterns = [
	$wpdb->esc_like( 'wpdm_' ) . '%',
	$wpdb->esc_like( '_transient_wpdm_' ) . '%',
	$wpdb->esc_like( '_transient_timeout_wpdm_' ) . '%',
];

foreach ( $option_patterns as $opt_pattern ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			$opt_pattern
		)
	);
}
