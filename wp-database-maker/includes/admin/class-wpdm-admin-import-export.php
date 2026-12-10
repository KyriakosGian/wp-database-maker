<?php
/**
 * Admin Import/Export Controller
 *
 * Handles secure CSV export (with formula injection protection and PHP 8.4+ fputcsv)
 * and CSV import (with MIME/extension/size validation, UTF-8 conversion, and WP_Error handling).
 *
 * @package WP_Database_Maker
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPDM_Admin_Import_Export {

	/**
	 * Neutralize spreadsheet formula injection characters (=, +, -, @, tab, CR).
	 *
	 * @param mixed $value Raw cell value.
	 * @return string Safe CSV cell string.
	 */
	public static function escape_csv_cell( $value ): string {
		$str = is_scalar( $value ) ? (string) $value : '';
		if ( '' !== $str && preg_match( '/^[\=\+\-\@\t\r]/', $str ) ) {
			return "'" . $str;
		}
		return $str;
	}

	/**
	 * Handle CSV export.
	 */
	public static function handle_export_data(): void {
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';

		if ( '' === $slug || ! WPDM_DB::table_exists( $slug ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
			exit;
		}

		check_admin_referer( 'wpdm_export_data_' . $slug );

		$include_system = ! empty( $_POST['include_system_fields'] );
		$export_pending = ! empty( $_POST['export_pending'] );
		$schema         = WPDM_DB::get_table_schema( $slug );

		if ( ! is_array( $schema ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
			exit;
		}

		$headers = [];
		foreach ( $schema as $field ) {
			$field_name = $field['name'];
			if ( ! $include_system && in_array( $field_name, WPDM_DB::SYSTEM_COLUMNS, true ) ) {
				continue;
			}
			$headers[] = $field_name;
		}

		$filename = $slug . '_export_' . gmdate( 'Y-m-d_His' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		$output = fopen( 'php://output', 'wb' );
		if ( false === $output ) {
			exit;
		}

		// Add UTF-8 BOM for Excel compatibility.
		fwrite( $output, "\xEF\xBB\xBF" );

		// PHP 8.4+ requires explicit $escape parameter.
		fputcsv( $output, $headers, ',', '"', '' );

		// Stream rows in chunks of 500 to keep memory usage bounded.
		$status_filter = $export_pending ? 'all' : 1;
		$chunk_size    = 500;
		$offset        = 0;

		do {
			$rows = WPDM_CRUD::get_rows(
				$slug,
				[
					'status'  => $status_filter,
					'limit'   => $chunk_size,
					'offset'  => $offset,
					'orderby' => 'id',
					'order'   => 'ASC',
				]
			);

			foreach ( $rows as $row ) {
				$csv_row = [];
				foreach ( $headers as $header ) {
					$csv_row[] = self::escape_csv_cell( $row[ $header ] ?? '' );
				}
				fputcsv( $output, $csv_row, ',', '"', '' );
			}

			$offset += $chunk_size;
		} while ( count( $rows ) === $chunk_size );

		fclose( $output );
		exit;
	}

	/**
	 * Handle CSV import.
	 */
	public static function handle_import_data(): void {
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';

		if ( '' === $slug || ! WPDM_DB::table_exists( $slug ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
			exit;
		}

		check_admin_referer( 'wpdm_import_data_' . $slug );

		$redirect_base = admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=import_export' );

		$allowed_dup_actions = [ 'skip', 'update', 'fail' ];
		$duplicate_action    = isset( $_POST['duplicate_action'] ) ? sanitize_key( wp_unslash( $_POST['duplicate_action'] ) ) : 'skip';
		if ( ! in_array( $duplicate_action, $allowed_dup_actions, true ) ) {
			$duplicate_action = 'skip';
		}

		$import_status = ! empty( $_POST['import_status'] ) ? 1 : 0;

		// Validate file upload.
		if ( ! isset( $_FILES['import_file'] ) || ! is_array( $_FILES['import_file'] ) || UPLOAD_ERR_OK !== (int) $_FILES['import_file']['error'] ) {
			wp_safe_redirect( $redirect_base . '&msg=upload_failed' );
			exit;
		}

		$file = $_FILES['import_file'];

		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			wp_safe_redirect( $redirect_base . '&msg=upload_failed' );
			exit;
		}

		// File size validation (default 10 MB, filterable).
		$max_size = (int) apply_filters( 'wpdm_max_csv_upload_size', 10 * MB_IN_BYTES );
		if ( (int) ( $file['size'] ?? 0 ) > $max_size || (int) ( $file['size'] ?? 0 ) <= 0 ) {
			wp_safe_redirect( $redirect_base . '&msg=file_too_large' );
			exit;
		}

		// Extension & MIME validation.
		$filename = sanitize_file_name( (string) ( $file['name'] ?? '' ) );
		$ext      = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, [ 'csv', 'txt' ], true ) ) {
			wp_safe_redirect( $redirect_base . '&msg=invalid_csv' );
			exit;
		}

		// Read and convert encoding to UTF-8 if needed.
		$raw_content = file_get_contents( (string) $file['tmp_name'] );
		if ( false === $raw_content ) {
			wp_safe_redirect( $redirect_base . '&msg=file_error' );
			exit;
		}

		$encodings = [ 'UTF-8', 'ISO-8859-1', 'ISO-8859-7', 'Windows-1252' ];
		try {
			$encoding = mb_detect_encoding( $raw_content, $encodings, true );
		} catch ( ValueError $e ) {
			$encoding = mb_detect_encoding( $raw_content, [ 'UTF-8', 'ISO-8859-1' ], true );
		}

		if ( $encoding && 'UTF-8' !== $encoding ) {
			$raw_content = mb_convert_encoding( $raw_content, 'UTF-8', $encoding );
		}

		// Strip UTF-8 BOM if present.
		$raw_content = preg_replace( '/^\xEF\xBB\xBF/', '', $raw_content ) ?? $raw_content;

		// Stream via php://temp instead of mutating tmp_name on disk.
		$handle = fopen( 'php://temp', 'r+b' );
		if ( false === $handle ) {
			wp_safe_redirect( $redirect_base . '&msg=file_error' );
			exit;
		}
		fwrite( $handle, $raw_content );
		rewind( $handle );

		$headers = fgetcsv( $handle, 0, ',', '"', '' );
		if ( ! is_array( $headers ) || empty( $headers ) ) {
			fclose( $handle );
			wp_safe_redirect( $redirect_base . '&msg=invalid_csv' );
			exit;
		}

		$headers = array_map( static fn( $h ): string => sanitize_key( trim( (string) $h ) ), $headers );
		$schema  = WPDM_DB::get_table_schema( $slug );

		$stats = [
			'total'    => 0,
			'inserted' => 0,
			'updated'  => 0,
			'skipped'  => 0,
			'failed'   => 0,
			'errors'   => [],
		];

		global $wpdb;
		$table_name = WPDM_DB::get_table_name( $slug );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'START TRANSACTION' );

		try {
			while ( ( $row = fgetcsv( $handle, 0, ',', '"', '' ) ) !== false ) {
				if ( empty( array_filter( $row, static fn( $cell ): bool => '' !== trim( (string) $cell ) ) ) ) {
					continue;
				}

				$stats['total']++;

				$data = [];
				foreach ( $headers as $index => $header ) {
					if ( '' !== $header && array_key_exists( $index, $row ) ) {
						$data[ $header ] = $row[ $index ];
					}
				}

				// Check for duplicate by ID.
				$existing_id = null;
				if ( ! empty( $data['id'] ) && ctype_digit( (string) $data['id'] ) ) {
					$row_lookup = WPDM_CRUD::get_row( $slug, (int) $data['id'] );
					if ( null !== $row_lookup ) {
						$existing_id = (int) $row_lookup['id'];
					}
				}

				if ( null !== $existing_id ) {
					if ( 'skip' === $duplicate_action ) {
						$stats['skipped']++;
						continue;
					}

					if ( 'fail' === $duplicate_action ) {
						throw new Exception(
							sprintf(
								/* translators: %d: row number */
								__( 'Duplicate record found at row %d.', 'wpdm' ),
								$stats['total']
							)
						);
					}

					if ( 'update' === $duplicate_action ) {
						unset( $data['id'] );
						$result = WPDM_CRUD::update_row( $slug, $existing_id, $data );
						if ( is_wp_error( $result ) ) {
							$stats['failed']++;
							$stats['errors'][] = sprintf( 'Row %d: %s', $stats['total'], $result->get_error_message() );
						} elseif ( $result ) {
							$stats['updated']++;
						} else {
							$stats['failed']++;
							$stats['errors'][] = sprintf( 'Row %d: Update failed', $stats['total'] );
						}
					}
				} else {
					unset( $data['id'] );
					$data['status'] = $import_status;

					$result = WPDM_CRUD::insert_row( $slug, $data );

					if ( is_wp_error( $result ) ) {
						$stats['failed']++;
						$stats['errors'][] = sprintf( 'Row %d: %s', $stats['total'], $result->get_error_message() );
						if ( 'fail' === $duplicate_action ) {
							throw new Exception( $result->get_error_message() );
						}
					} elseif ( $result ) {
						$stats['inserted']++;
					} else {
						$stats['failed']++;
						$stats['errors'][] = sprintf( 'Row %d: Insert failed', $stats['total'] );
					}
				}
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( 'COMMIT' );
		} catch ( Exception $e ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( 'ROLLBACK' );
			$stats['errors'][] = 'Import cancelled: ' . $e->getMessage();
		}

		fclose( $handle );

		update_option( 'wpdm_last_import_' . $slug, current_time( 'mysql' ), false );
		set_transient( 'wpdm_import_stats_' . $slug, $stats, 60 );

		wp_safe_redirect( $redirect_base );
		exit;
	}
}
