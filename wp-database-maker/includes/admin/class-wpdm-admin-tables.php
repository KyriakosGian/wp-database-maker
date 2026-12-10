<?php
/**
 * Admin Tables Controller
 *
 * Handles table creation and deletion via POST requests.
 *
 * @package WP_Database_Maker
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPDM_Admin_Tables {

	/**
	 * Handle creating a new custom table.
	 */
	public static function handle_create_table(): void {
		check_admin_referer( 'wpdm_create_table' );

		$slug   = isset( $_POST['table_slug'] ) ? WPDM_DB::sanitize_identifier( wp_unslash( $_POST['table_slug'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized per-field below and inside WPDM_DB::create_table().
		$fields = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? wp_unslash( $_POST['fields'] ) : [];

		if ( '' === $slug ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=create&msg=error_slug' ) );
			exit;
		}

		if ( empty( $fields ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=create&msg=error_fields' ) );
			exit;
		}

		foreach ( $fields as $key => $field ) {
			if ( ! is_array( $field ) ) {
				unset( $fields[ $key ] );
				continue;
			}

			$type = strtolower( (string) ( $field['type'] ?? 'text' ) );

			if ( 'dropdown' === $type && ! empty( $field['options_text'] ) ) {
				$options_array            = array_filter( array_map( 'trim', explode( "\n", (string) $field['options_text'] ) ) );
				$fields[ $key ]['options'] = array_values( $options_array );
			}

			if ( 'number' === $type ) {
				if ( isset( $field['decimal_precision'] ) ) {
					$fields[ $key ]['decimal_precision'] = absint( $field['decimal_precision'] );
				}
				if ( isset( $field['decimal_scale'] ) ) {
					$fields[ $key ]['decimal_scale'] = absint( $field['decimal_scale'] );
				}
			}

			if ( 'integer' === $type && isset( $field['integer_size'] ) ) {
				$fields[ $key ]['int_size'] = sanitize_text_field( (string) $field['integer_size'] );
			}
		}

		$result = WPDM_DB::create_table( $slug, $fields );

		if ( is_wp_error( $result ) ) {
			wp_safe_redirect(
				add_query_arg(
					[
						'page'  => 'wp-database-maker',
						'tab'   => 'create',
						'msg'   => 'error',
						'error' => rawurlencode( $result->get_error_message() ),
					],
					admin_url( 'admin.php' )
				)
			);
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=created' ) );
		}
		exit;
	}

	/**
	 * Handle permanently deleting a table (POST only).
	 */
	public static function handle_delete_table(): void {
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';

		if ( '' === $slug ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
			exit;
		}

		check_admin_referer( 'wpdm_delete_table_' . $slug );

		$result = WPDM_DB::delete_table( $slug );
		$msg    = $result ? 'deleted' : 'error';

		wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=' . $msg ) );
		exit;
	}
}
