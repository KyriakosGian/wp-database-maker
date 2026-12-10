<?php
/**
 * Admin Backup & Restore Controller
 *
 * Handles JSON schema/full backups and validated restores.
 *
 * @package WP_Database_Maker
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPDM_Admin_Backup {

	/**
	 * Handle schema-only JSON backup download.
	 */
	public static function handle_backup_schema(): void {
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';

		if ( '' === $slug ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
			exit;
		}

		check_admin_referer( 'wpdm_backup_schema_' . $slug );

		$schema = WPDM_DB::get_table_schema( $slug );
		if ( ! is_array( $schema ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=settings&msg=error&error=' . rawurlencode( 'Table not found' ) ) );
			exit;
		}

		$backup = [
			'version'        => '1.0',
			'plugin_version' => WPDM_VERSION,
			'backup_type'    => 'schema',
			'created_at'     => current_time( 'mysql' ),
			'table'          => [
				'slug'   => $slug,
				'schema' => $schema,
				'styles' => WPDM_Styles::get_styles( $slug ),
			],
		];

		self::send_json_download( $slug . '_schema_backup_' . gmdate( 'Y-m-d_H-i-s' ) . '.json', $backup );
	}

	/**
	 * Handle full JSON backup (schema + styles + all rows) download.
	 */
	public static function handle_backup_full(): void {
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';

		if ( '' === $slug ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
			exit;
		}

		check_admin_referer( 'wpdm_backup_full_' . $slug );

		$schema = WPDM_DB::get_table_schema( $slug );
		if ( ! is_array( $schema ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=settings&msg=error&error=' . rawurlencode( 'Table not found' ) ) );
			exit;
		}

		$data       = [];
		$chunk_size = 1000;
		$offset     = 0;

		do {
			$chunk = WPDM_CRUD::get_rows(
				$slug,
				[
					'limit'   => $chunk_size,
					'offset'  => $offset,
					'status'  => 'all',
					'orderby' => 'id',
					'order'   => 'ASC',
				]
			);
			$data   = array_merge( $data, $chunk );
			$offset += $chunk_size;
		} while ( count( $chunk ) === $chunk_size );

		$backup = [
			'version'        => '1.0',
			'plugin_version' => WPDM_VERSION,
			'backup_type'    => 'full',
			'created_at'     => current_time( 'mysql' ),
			'table'          => [
				'slug'         => $slug,
				'schema'       => $schema,
				'styles'       => WPDM_Styles::get_styles( $slug ),
				'data'         => $data,
				'record_count' => count( $data ),
			],
		];

		self::send_json_download( $slug . '_full_backup_' . gmdate( 'Y-m-d_H-i-s' ) . '.json', $backup );
	}

	/**
	 * Send JSON payload as file download.
	 *
	 * @param string               $filename Output filename.
	 * @param array<string, mixed> $payload  Backup data.
	 */
	private static function send_json_download( string $filename, array $payload ): void {
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		echo wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Handle restoring a table from an uploaded JSON backup.
	 */
	public static function handle_restore(): void {
		check_admin_referer( 'wpdm_restore' );

		$error_redirect = static function ( string $message ): void {
			wp_safe_redirect(
				add_query_arg(
					[
						'page'  => 'wp-database-maker',
						'tab'   => 'list',
						'msg'   => 'error',
						'error' => rawurlencode( $message ),
					],
					admin_url( 'admin.php' )
				)
			);
			exit;
		};

		if ( empty( $_FILES['backup_file'] ) || ! is_array( $_FILES['backup_file'] ) || UPLOAD_ERR_OK !== (int) $_FILES['backup_file']['error'] ) {
			$error_redirect( __( 'No file uploaded or upload error.', 'wpdm' ) );
		}

		$file = $_FILES['backup_file'];

		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			$error_redirect( __( 'Invalid file upload.', 'wpdm' ) );
		}

		// File size validation (default 20 MB, filterable).
		$max_size = (int) apply_filters( 'wpdm_max_backup_upload_size', 20 * MB_IN_BYTES );
		if ( (int) ( $file['size'] ?? 0 ) > $max_size || (int) ( $file['size'] ?? 0 ) <= 0 ) {
			$error_redirect( __( 'Backup file is empty or exceeds maximum allowed size.', 'wpdm' ) );
		}

		$file_extension = strtolower( pathinfo( sanitize_file_name( (string) ( $file['name'] ?? '' ) ), PATHINFO_EXTENSION ) );
		if ( 'json' !== $file_extension ) {
			$error_redirect( __( 'Invalid file type. Only JSON files are allowed.', 'wpdm' ) );
		}

		$content = file_get_contents( (string) $file['tmp_name'] );
		if ( false === $content ) {
			$error_redirect( __( 'Could not read backup file.', 'wpdm' ) );
		}

		$backup = json_decode( $content, true );
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $backup ) ) {
			$error_redirect( __( 'Invalid JSON file: ', 'wpdm' ) . json_last_error_msg() );
		}

		if ( empty( $backup['version'] ) || empty( $backup['table']['slug'] ) || empty( $backup['table']['schema'] ) || ! is_array( $backup['table']['schema'] ) ) {
			$error_redirect( __( 'Invalid backup file structure.', 'wpdm' ) );
		}

		if ( '1.0' !== (string) $backup['version'] ) {
			$error_redirect( __( 'Incompatible backup version: ', 'wpdm' ) . sanitize_text_field( (string) $backup['version'] ) );
		}

		$slug      = WPDM_DB::sanitize_identifier( (string) $backup['table']['slug'] );
		$overwrite = ! empty( $_POST['overwrite_existing'] );

		if ( '' === $slug ) {
			$error_redirect( __( 'Invalid table slug in backup file.', 'wpdm' ) );
		}

		$existing = WPDM_DB::table_exists( $slug );
		if ( $existing && ! $overwrite ) {
			$error_redirect(
				sprintf(
					/* translators: %s: table slug */
					__( 'Table "%s" already exists. Check "Overwrite existing table" to replace it.', 'wpdm' ),
					$slug
				)
			);
		}

		$fields = [];
		foreach ( $backup['table']['schema'] as $column ) {
			if ( ! is_array( $column ) || empty( $column['name'] ) ) {
				continue;
			}
			if ( in_array( $column['name'], WPDM_DB::SYSTEM_COLUMNS, true ) ) {
				continue;
			}

			$meta  = is_array( $column['metadata'] ?? null ) ? $column['metadata'] : [];
			$field = [
				'name'           => (string) $column['name'],
				'label'          => (string) ( $meta['label'] ?? $column['name'] ),
				'type'           => (string) ( $meta['type'] ?? 'text' ),
				'is_required'    => ! empty( $meta['is_required'] ),
				'is_searchable'  => isset( $meta['is_searchable'] ) ? (bool) $meta['is_searchable'] : true,
				'is_displayable' => isset( $meta['is_displayable'] ) ? (bool) $meta['is_displayable'] : true,
			];

			if ( ! empty( $meta['options'] ) && is_array( $meta['options'] ) ) {
				$field['options'] = $meta['options'];
			}

			if ( ! empty( $meta['validation'] ) && is_array( $meta['validation'] ) ) {
				$field['validation'] = $meta['validation'];
			}

			$fields[] = $field;
		}

		if ( empty( $fields ) ) {
			$error_redirect( __( 'Backup contains no valid user-defined fields.', 'wpdm' ) );
		}

		if ( $existing && $overwrite ) {
			WPDM_DB::delete_table( $slug );
		}

		$result = WPDM_DB::create_table( $slug, $fields );
		if ( is_wp_error( $result ) ) {
			$error_redirect( __( 'Failed to create table: ', 'wpdm' ) . $result->get_error_message() );
		}

		if ( ! empty( $backup['table']['styles'] ) && is_array( $backup['table']['styles'] ) ) {
			WPDM_Styles::save_styles( $slug, $backup['table']['styles'] );
		}

		$restored_count = 0;
		if ( ( $backup['backup_type'] ?? '' ) === 'full' && ! empty( $backup['table']['data'] ) && is_array( $backup['table']['data'] ) ) {
			foreach ( $backup['table']['data'] as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				unset( $row['id'], $row['created_at'] );
				$insert_result = WPDM_CRUD::insert_row( $slug, $row );
				if ( $insert_result && ! is_wp_error( $insert_result ) ) {
					$restored_count++;
				}
			}
		}

		/* translators: %s: table slug */
		$message = sprintf( __( 'Table "%s" restored successfully!', 'wpdm' ), $slug );
		if ( $restored_count > 0 ) {
			/* translators: %d: number of imported records */
			$message .= ' ' . sprintf( __( '%d records imported.', 'wpdm' ), $restored_count );
		}

		wp_safe_redirect(
			add_query_arg(
				[
					'page'    => 'wp-database-maker',
					'view'    => 'manage',
					'slug'    => $slug,
					'msg'     => 'restore_success',
					'success' => rawurlencode( $message ),
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
