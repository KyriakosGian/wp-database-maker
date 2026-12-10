<?php
/**
 * Admin Styling Controller
 *
 * Handles saving and resetting per-table custom styles via POST requests.
 *
 * @package WP_Database_Maker
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPDM_Admin_Styling {

	/**
	 * Handle saving table styles.
	 */
	public static function handle_save_styles(): void {
		check_admin_referer( 'wpdm_save_styles' );

		$slug   = isset( $_POST['table_slug'] ) ? sanitize_key( wp_unslash( $_POST['table_slug'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in WPDM_Styles::save_styles().
		$styles = isset( $_POST['styles'] ) && is_array( $_POST['styles'] ) ? wp_unslash( $_POST['styles'] ) : [];

		if ( '' === $slug ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
			exit;
		}

		$result = WPDM_Styles::save_styles( $slug, $styles );
		$msg    = $result ? 'styles_saved' : 'error';

		wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=styling&msg=' . $msg ) );
		exit;
	}

	/**
	 * Handle resetting table styles to defaults (POST).
	 */
	public static function handle_reset_styles(): void {
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';

		if ( '' === $slug ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
			exit;
		}

		check_admin_referer( 'wpdm_reset_styles_' . $slug );

		WPDM_Styles::reset_styles( $slug );

		wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=styling&msg=styles_reset' ) );
		exit;
	}
}
