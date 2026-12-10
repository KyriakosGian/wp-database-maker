<?php
/**
 * Admin Records Controller
 *
 * Handles record CRUD, status moderation, and bulk actions via POST requests.
 *
 * @package WP_Database_Maker
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPDM_Admin_Records {

	/**
	 * Handle saving (insert or update) a record.
	 */
	public static function handle_save_row(): void {
		check_admin_referer( 'wpdm_save_row' );

		$slug   = isset( $_POST['table_slug'] ) ? sanitize_key( wp_unslash( $_POST['table_slug'] ) ) : '';
		$row_id = isset( $_POST['row_id'] ) ? absint( $_POST['row_id'] ) : 0;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized per-column in WPDM_CRUD.
		$data   = isset( $_POST['row_data'] ) && is_array( $_POST['row_data'] ) ? wp_unslash( $_POST['row_data'] ) : [];

		if ( '' === $slug || ! WPDM_DB::table_exists( $slug ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
			exit;
		}

		if ( $row_id > 0 ) {
			$result = WPDM_CRUD::update_row( $slug, $row_id, $data );
			if ( is_wp_error( $result ) ) {
				wp_safe_redirect(
					add_query_arg(
						[
							'page'     => 'wp-database-maker',
							'view'     => 'manage',
							'slug'     => $slug,
							'data_tab' => 'add',
							'edit'     => $row_id,
							'msg'      => 'error',
							'error'    => rawurlencode( $result->get_error_message() ),
						],
						admin_url( 'admin.php' )
					)
				);
				exit;
			}
			$msg = $result ? 'updated' : 'error';
		} else {
			$result = WPDM_CRUD::insert_row( $slug, $data );
			if ( is_wp_error( $result ) ) {
				wp_safe_redirect(
					add_query_arg(
						[
							'page'     => 'wp-database-maker',
							'view'     => 'manage',
							'slug'     => $slug,
							'data_tab' => 'add',
							'msg'      => 'error',
							'error'    => rawurlencode( $result->get_error_message() ),
						],
						admin_url( 'admin.php' )
					)
				);
				exit;
			}
			$msg = $result ? 'saved' : 'error';
		}

		wp_safe_redirect(
			add_query_arg(
				[
					'page' => 'wp-database-maker',
					'view' => 'manage',
					'slug' => $slug,
					'msg'  => $msg,
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle deleting a single record (POST).
	 */
	public static function handle_delete_row(): void {
		$slug   = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$row_id = isset( $_POST['row_id'] ) ? absint( $_POST['row_id'] ) : 0;

		check_admin_referer( 'wpdm_delete_row_' . $slug . '_' . $row_id );

		if ( '' === $slug || 0 === $row_id ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
			exit;
		}

		$result = WPDM_CRUD::delete_row( $slug, $row_id );
		$msg    = $result ? 'row_deleted' : 'error';

		wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&msg=' . $msg ) );
		exit;
	}

	/**
	 * Handle toggling moderation status of a single record (POST).
	 */
	public static function handle_toggle_status(): void {
		$slug       = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$row_id     = isset( $_POST['row_id'] ) ? absint( $_POST['row_id'] ) : 0;
		$new_status = isset( $_POST['new_status'] ) ? ( absint( $_POST['new_status'] ) ? 1 : 0 ) : 1;

		check_admin_referer( 'wpdm_status_row_' . $slug . '_' . $row_id );

		if ( '' === $slug || 0 === $row_id ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
			exit;
		}

		$result = WPDM_CRUD::update_status( $slug, $row_id, $new_status );
		$msg    = $result ? ( 1 === $new_status ? 'row_approved' : 'row_hidden' ) : 'error';

		wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=list&msg=' . $msg ) );
		exit;
	}

	/**
	 * Handle bulk actions (approve, hide, delete) on selected records (POST).
	 */
	public static function handle_bulk_action(): void {
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';

		if ( '' === $slug ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
			exit;
		}

		check_admin_referer( 'wpdm_bulk_records_' . $slug );

		$bulk_action = isset( $_POST['wpdm_bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['wpdm_bulk_action'] ) ) : '';
		$row_ids     = isset( $_POST['record_ids'] ) && is_array( $_POST['record_ids'] )
			? array_map( 'absint', wp_unslash( $_POST['record_ids'] ) )
			: [];

		$affected = 0;
		if ( ! empty( $row_ids ) ) {
			switch ( $bulk_action ) {
				case 'approve':
					$affected = WPDM_CRUD::bulk_update_status( $slug, $row_ids, 1 );
					break;
				case 'hide':
					$affected = WPDM_CRUD::bulk_update_status( $slug, $row_ids, 0 );
					break;
				case 'delete':
					$affected = WPDM_CRUD::bulk_delete( $slug, $row_ids );
					break;
			}
		}

		wp_safe_redirect(
			add_query_arg(
				[
					'page'     => 'wp-database-maker',
					'view'     => 'manage',
					'slug'     => $slug,
					'data_tab' => 'list',
					'msg'      => $affected > 0 ? 'bulk_done' : 'error',
					'count'    => $affected,
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
