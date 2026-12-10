<?php
/**
 * CRUD Operations Class
 *
 * Handles data retrieval, validation, sanitization, insertion, updates,
 * deletions, and bulk operations with prepared SQL identifiers.
 *
 * @package WP_Database_Maker
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPDM_CRUD {

	/**
	 * Build a type-safe search condition for a column.
	 *
	 * Applies utf8mb4_unicode_ci collation only on string columns to support
	 * accent-insensitive search without breaking numeric or date columns.
	 *
	 * @param array<string, mixed> $column    Schema column entry.
	 * @param string               $term_like Escaped LIKE pattern.
	 * @return string Prepared SQL fragment.
	 */
	private static function build_column_like_clause( array $column, string $term_like ): string {
		global $wpdb;

		$sql_type  = strtoupper( (string) ( $column['type'] ?? '' ) );
		$is_string = str_contains( $sql_type, 'CHAR' ) || str_contains( $sql_type, 'TEXT' );

		if ( $is_string ) {
			return $wpdb->prepare( '%i COLLATE utf8mb4_unicode_ci LIKE %s', $column['name'], $term_like );
		}

		return $wpdb->prepare( 'CAST(%i AS CHAR) LIKE %s', $column['name'], $term_like );
	}

	/**
	 * Build WHERE and relevance SQL fragments for search and status filters.
	 *
	 * @param string     $slug   Table slug.
	 * @param string     $search Search query string.
	 * @param int|string $status Status filter ('all', 0, or 1).
	 * @return array{where_sql: string, relevance_sql: string}
	 */
	private static function build_filter_clauses( string $slug, string $search, $status ): array {
		global $wpdb;

		$where_clauses   = [];
		$relevance_parts = [];

		if ( 'all' !== $status ) {
			$status_val      = $status ? 1 : 0;
			$where_clauses[] = $wpdb->prepare( 'status = %d', $status_val );
		}

		$search = trim( $search );
		if ( '' !== $search ) {
			$schema            = WPDM_DB::get_table_schema( $slug );
			$searchable_cols   = [];

			if ( is_array( $schema ) ) {
				foreach ( $schema as $column ) {
					if ( ! empty( $column['metadata']['is_searchable'] ) ) {
						$searchable_cols[] = $column;
					}
				}
			}

			if ( ! empty( $searchable_cols ) ) {
				// Limit number of search tokens to prevent query explosion.
				$terms = array_slice(
					array_values( array_filter( preg_split( '/\s+/', $search ) ?: [] ) ),
					0,
					10
				);

				foreach ( $terms as $term ) {
					$term_like    = '%' . $wpdb->esc_like( $term ) . '%';
					$term_clauses = [];

					foreach ( $searchable_cols as $col ) {
						$like_expr         = self::build_column_like_clause( $col, $term_like );
						$term_clauses[]    = $like_expr;
						$relevance_parts[] = "(CASE WHEN {$like_expr} THEN 1 ELSE 0 END)";
					}

					if ( ! empty( $term_clauses ) ) {
						$where_clauses[] = '(' . implode( ' OR ', $term_clauses ) . ')';
					}
				}
			}
		}

		$where_sql     = ! empty( $where_clauses ) ? ' WHERE ' . implode( ' AND ', $where_clauses ) : '';
		$relevance_sql = ! empty( $relevance_parts ) ? ', (' . implode( ' + ', $relevance_parts ) . ') AS relevance' : '';

		return [
			'where_sql'     => $where_sql,
			'relevance_sql' => $relevance_sql,
		];
	}

	/**
	 * Get rows from a table with filtering, sorting, and pagination.
	 *
	 * @param string               $slug Table slug.
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_rows( string $slug, array $args = [] ): array {
		global $wpdb;

		if ( ! WPDM_DB::table_exists( $slug ) ) {
			return [];
		}

		$table_name = WPDM_DB::get_table_name( $slug );

		$defaults = [
			'search'  => '',
			'limit'   => 10,
			'offset'  => 0,
			'orderby' => 'created_at',
			'order'   => 'DESC',
			'status'  => 'all',
		];

		$args    = wp_parse_args( $args, $defaults );
		$filters = self::build_filter_clauses( $slug, (string) $args['search'], $args['status'] );

		$allowed_columns = self::get_column_names( $slug );
		$orderby         = in_array( $args['orderby'], $allowed_columns, true ) ? (string) $args['orderby'] : 'created_at';
		$order           = strtoupper( (string) $args['order'] ) === 'ASC' ? 'ASC' : 'DESC';

		$escaped_table   = $wpdb->prepare( '%i', $table_name );
		$escaped_orderby = $wpdb->prepare( '%i', $orderby );
		$limit_sql       = $wpdb->prepare( ' LIMIT %d OFFSET %d', max( 1, (int) $args['limit'] ), max( 0, (int) $args['offset'] ) );

		$sql = "SELECT *{$filters['relevance_sql']} FROM {$escaped_table}{$filters['where_sql']}";

		if ( '' !== $filters['relevance_sql'] && 'created_at' === $orderby ) {
			$sql .= ' ORDER BY relevance DESC, created_at DESC';
		} else {
			$sql .= " ORDER BY {$escaped_orderby} {$order}";
		}

		$sql .= $limit_sql;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$results = $wpdb->get_results( $sql, ARRAY_A );

		return is_array( $results ) ? $results : [];
	}

	/**
	 * Get filtered count of rows (for pagination).
	 *
	 * @param string     $slug   Table slug.
	 * @param string     $search Search query.
	 * @param int|string $status Status filter ('all', 0, or 1).
	 * @return int
	 */
	public static function get_row_count_filtered( string $slug, string $search = '', $status = 'all' ): int {
		global $wpdb;

		if ( ! WPDM_DB::table_exists( $slug ) ) {
			return 0;
		}

		$table_name    = WPDM_DB::get_table_name( $slug );
		$escaped_table = $wpdb->prepare( '%i', $table_name );
		$filters       = self::build_filter_clauses( $slug, $search, $status );

		$sql = "SELECT COUNT(*) FROM {$escaped_table}{$filters['where_sql']}";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * Get column names for a table.
	 *
	 * @param string $slug Table slug.
	 * @return array<int, string>
	 */
	private static function get_column_names( string $slug ): array {
		$schema = WPDM_DB::get_table_schema( $slug );
		if ( ! is_array( $schema ) ) {
			return [];
		}

		return array_map( static fn( array $col ): string => (string) $col['name'], $schema );
	}

	/**
	 * Get a single row by ID.
	 *
	 * @param string $slug Table slug.
	 * @param int    $id   Row ID.
	 * @return array<string, mixed>|null
	 */
	public static function get_row( string $slug, int $id ): ?array {
		global $wpdb;

		if ( ! WPDM_DB::table_exists( $slug ) || $id <= 0 ) {
			return null;
		}

		$table_name = WPDM_DB::get_table_name( $slug );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table_name, $id ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Insert a new row.
	 *
	 * @param string               $slug Table slug.
	 * @param array<string, mixed> $data Raw row data.
	 * @return int|false|WP_Error Insert ID on success, false or WP_Error on failure.
	 */
	public static function insert_row( string $slug, array $data ) {
		global $wpdb;

		if ( ! WPDM_DB::table_exists( $slug ) ) {
			return new WP_Error( 'table_not_found', __( 'Table not found.', 'wpdm' ) );
		}

		$validation_result = self::validate_data( $slug, $data, true );
		if ( is_wp_error( $validation_result ) ) {
			return $validation_result;
		}

		$sanitized_data = self::sanitize_data( $slug, $data );
		$table_name     = WPDM_DB::get_table_name( $slug );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$result = $wpdb->insert( $table_name, $sanitized_data );

		if ( false === $result ) {
			return false;
		}

		$insert_id = (int) $wpdb->insert_id;
		do_action( 'wpdm_row_inserted', $slug, $insert_id, $sanitized_data );

		return $insert_id;
	}

	/**
	 * Update an existing row.
	 *
	 * @param string               $slug    Table slug.
	 * @param int                  $id      Row ID.
	 * @param array<string, mixed> $data    Raw row data.
	 * @param bool                 $partial Whether this is a partial update (e.g. REST PATCH).
	 * @return bool|WP_Error True on success, false or WP_Error on failure.
	 */
	public static function update_row( string $slug, int $id, array $data, bool $partial = false ) {
		global $wpdb;

		if ( ! WPDM_DB::table_exists( $slug ) ) {
			return new WP_Error( 'table_not_found', __( 'Table not found.', 'wpdm' ) );
		}

		if ( $id <= 0 ) {
			return new WP_Error( 'invalid_id', __( 'Invalid record ID.', 'wpdm' ) );
		}

		$validation_result = self::validate_data( $slug, $data, ! $partial );
		if ( is_wp_error( $validation_result ) ) {
			return $validation_result;
		}

		$sanitized_data = self::sanitize_data( $slug, $data, $partial );
		if ( empty( $sanitized_data ) ) {
			return true;
		}

		$table_name = WPDM_DB::get_table_name( $slug );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->update(
			$table_name,
			$sanitized_data,
			[ 'id' => $id ],
			null,
			[ '%d' ]
		);

		if ( false !== $result ) {
			do_action( 'wpdm_row_updated', $slug, $id, $sanitized_data );
		}

		return false !== $result;
	}

	/**
	 * Delete a single row.
	 *
	 * @param string $slug Table slug.
	 * @param int    $id   Row ID.
	 * @return bool
	 */
	public static function delete_row( string $slug, int $id ): bool {
		global $wpdb;

		if ( ! WPDM_DB::table_exists( $slug ) || $id <= 0 ) {
			return false;
		}

		$table_name = WPDM_DB::get_table_name( $slug );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->delete(
			$table_name,
			[ 'id' => $id ],
			[ '%d' ]
		);

		if ( false !== $result ) {
			do_action( 'wpdm_row_deleted', $slug, $id );
		}

		return false !== $result;
	}

	/**
	 * Bulk delete rows by IDs.
	 *
	 * @param string          $slug Table slug.
	 * @param array<int, int> $ids  Row IDs.
	 * @return int Number of deleted rows.
	 */
	public static function bulk_delete( string $slug, array $ids ): int {
		global $wpdb;

		if ( ! WPDM_DB::table_exists( $slug ) ) {
			return 0;
		}

		$clean_ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( empty( $clean_ids ) ) {
			return 0;
		}

		$table_name   = WPDM_DB::get_table_name( $slug );
		$placeholders = implode( ', ', array_fill( 0, count( $clean_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM %i WHERE id IN ({$placeholders})",
				$table_name,
				...$clean_ids
			)
		);

		return is_int( $deleted ) ? $deleted : 0;
	}

	/**
	 * Bulk update status for multiple rows.
	 *
	 * @param string          $slug   Table slug.
	 * @param array<int, int> $ids    Row IDs.
	 * @param int             $status New status (0 or 1).
	 * @return int Number of updated rows.
	 */
	public static function bulk_update_status( string $slug, array $ids, int $status ): int {
		global $wpdb;

		if ( ! WPDM_DB::table_exists( $slug ) ) {
			return 0;
		}

		$clean_ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( empty( $clean_ids ) ) {
			return 0;
		}

		$table_name   = WPDM_DB::get_table_name( $slug );
		$status_val   = $status ? 1 : 0;
		$placeholders = implode( ', ', array_fill( 0, count( $clean_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET status = %d WHERE id IN ({$placeholders})",
				$table_name,
				$status_val,
				...$clean_ids
			)
		);

		return is_int( $updated ) ? $updated : 0;
	}

	/**
	 * Check whether a value is considered empty (preserving '0' and 0 as non-empty).
	 *
	 * @param mixed $value Value to check.
	 * @return bool
	 */
	public static function is_value_empty( $value ): bool {
		if ( null === $value ) {
			return true;
		}
		if ( is_string( $value ) ) {
			return '' === trim( $value );
		}
		if ( is_array( $value ) ) {
			return empty( $value );
		}
		return false;
	}

	/**
	 * Validate data based on schema types, required constraints, and validation rules.
	 *
	 * @param string               $slug            Table slug.
	 * @param array<string, mixed> $data            Raw data.
	 * @param bool                 $enforce_missing Whether to enforce required fields missing from $data.
	 * @return true|WP_Error
	 */
	public static function validate_data( string $slug, array $data, bool $enforce_missing = true ) {
		$schema = WPDM_DB::get_table_schema( $slug );
		if ( ! is_array( $schema ) ) {
			return new WP_Error( 'table_not_found', __( 'Table not found.', 'wpdm' ) );
		}

		foreach ( $schema as $column ) {
			$col_name = $column['name'];

			// Skip system columns.
			if ( in_array( $col_name, WPDM_DB::SYSTEM_COLUMNS, true ) ) {
				continue;
			}

			$metadata    = $column['metadata'];
			$field_type  = $metadata['type'] ?? 'text';
			$label       = $metadata['label'] ?? $col_name;
			$validation  = $metadata['validation'] ?? [];
			$is_required = ! empty( $metadata['is_required'] ) || ( isset( $column['null'] ) && 'NO' === $column['null'] );

			$present = array_key_exists( $col_name, $data );
			$value   = $present ? $data[ $col_name ] : null;

			// Checkbox defaults to 0 when unchecked.
			if ( 'checkbox' === $field_type ) {
				continue;
			}

			// Enforce required fields.
			if ( $is_required && ( ( $enforce_missing && ! $present ) || ( $present && self::is_value_empty( $value ) ) ) ) {
				return new WP_Error(
					'validation_error',
					sprintf(
						/* translators: %s: field label */
						__( 'Field "%s" is required.', 'wpdm' ),
						$label
					)
				);
			}

			// Skip type/rule validation if field is not present or empty (and not required).
			if ( ! $present || self::is_value_empty( $value ) ) {
				continue;
			}

			$str_value = is_scalar( $value ) ? (string) $value : '';

			// Email validation.
			if ( 'email' === $field_type ) {
				$email = sanitize_email( $str_value );
				if ( ! is_email( $email ) ) {
					return new WP_Error(
						'validation_error',
						sprintf(
							/* translators: %s: field label */
							__( 'Field "%s": Please enter a valid email address.', 'wpdm' ),
							$label
						)
					);
				}
			}

			// URL / Photo / Image validation (accepts valid URL or WP attachment ID for image/photo).
			if ( in_array( $field_type, [ 'url', 'photo', 'image' ], true ) ) {
				$is_attachment_id = in_array( $field_type, [ 'photo', 'image' ], true ) && ctype_digit( $str_value ) && (int) $str_value > 0;
				if ( ! $is_attachment_id && ! filter_var( $str_value, FILTER_VALIDATE_URL ) ) {
					return new WP_Error(
						'validation_error',
						sprintf(
							/* translators: %s: field label */
							__( 'Field "%s": Please enter a valid URL (e.g., https://example.com).', 'wpdm' ),
							$label
						)
					);
				}
			}

			// Date validation (YYYY-MM-DD).
			if ( 'date' === $field_type ) {
				$dt = DateTime::createFromFormat( 'Y-m-d', $str_value );
				if ( ! $dt || $dt->format( 'Y-m-d' ) !== $str_value ) {
					return new WP_Error(
						'validation_error',
						sprintf(
							/* translators: %s: field label */
							__( 'Field "%s": Please enter a valid date (YYYY-MM-DD).', 'wpdm' ),
							$label
						)
					);
				}
			}

			// Dropdown allowed options validation.
			if ( 'dropdown' === $field_type ) {
				$options     = $metadata['options'] ?? [];
				$clean_value = sanitize_text_field( $str_value );
				if ( ! empty( $options ) && ! in_array( $clean_value, $options, true ) ) {
					return new WP_Error(
						'validation_error',
						sprintf(
							/* translators: %s: field label */
							__( 'Field "%s": Selected option is not valid.', 'wpdm' ),
							$label
						)
					);
				}
			}

			// Text / Textarea length validation.
			if ( in_array( $field_type, [ 'text', 'textarea' ], true ) ) {
				$length = mb_strlen( $str_value );

				if ( isset( $validation['min_length'] ) && $length < (int) $validation['min_length'] ) {
					return new WP_Error(
						'validation_error',
						sprintf(
							/* translators: 1: field label, 2: min length, 3: entered length */
							__( 'Field "%1$s": Minimum length is %2$d characters (you entered %3$d).', 'wpdm' ),
							$label,
							(int) $validation['min_length'],
							$length
						)
					);
				}

				if ( isset( $validation['max_length'] ) && $length > (int) $validation['max_length'] ) {
					return new WP_Error(
						'validation_error',
						sprintf(
							/* translators: 1: field label, 2: max length, 3: entered length */
							__( 'Field "%1$s": Maximum length is %2$d characters (you entered %3$d).', 'wpdm' ),
							$label,
							(int) $validation['max_length'],
							$length
						)
					);
				}
			}

			// Number / Integer validation.
			if ( in_array( $field_type, [ 'number', 'integer' ], true ) ) {
				if ( ! is_numeric( $str_value ) ) {
					return new WP_Error(
						'validation_error',
						sprintf(
							/* translators: %s: field label */
							__( 'Field "%s": Please enter a valid number.', 'wpdm' ),
							$label
						)
					);
				}

				$numeric_value = ( 'integer' === $field_type ) ? (int) $str_value : (float) $str_value;

				if ( isset( $validation['min_value'] ) && $numeric_value < (float) $validation['min_value'] ) {
					return new WP_Error(
						'validation_error',
						sprintf(
							/* translators: 1: field label, 2: min value, 3: entered value */
							__( 'Field "%1$s": Minimum value is %2$s (you entered %3$s).', 'wpdm' ),
							$label,
							(string) $validation['min_value'],
							(string) $numeric_value
						)
					);
				}

				if ( isset( $validation['max_value'] ) && $numeric_value > (float) $validation['max_value'] ) {
					return new WP_Error(
						'validation_error',
						sprintf(
							/* translators: 1: field label, 2: max value, 3: entered value */
							__( 'Field "%1$s": Maximum value is %2$s (you entered %3$s).', 'wpdm' ),
							$label,
							(string) $validation['max_value'],
							(string) $numeric_value
						)
					);
				}
			}

			// Custom regex validation.
			if ( 'text' === $field_type && ! empty( $validation['pattern'] ) ) {
				$compiled = WPDM_DB::compile_regex_pattern( (string) $validation['pattern'] );
				$matched  = @preg_match( $compiled, $str_value );
				if ( 1 !== $matched ) {
					$error_message = ! empty( $validation['pattern_message'] )
						? (string) $validation['pattern_message']
						: __( 'Invalid format.', 'wpdm' );

					return new WP_Error(
						'validation_error',
						sprintf(
							/* translators: 1: field label, 2: error message */
							__( 'Field "%1$s": %2$s', 'wpdm' ),
							$label,
							$error_message
						)
					);
				}
			}
		}

		return true;
	}

	/**
	 * Sanitize row data based on schema field types.
	 *
	 * @param string               $slug    Table slug.
	 * @param array<string, mixed> $data    Raw data.
	 * @param bool                 $partial If true, do not reset omitted checkbox columns.
	 * @return array<string, mixed>
	 */
	private static function sanitize_data( string $slug, array $data, bool $partial = false ): array {
		$schema = WPDM_DB::get_table_schema( $slug );
		if ( ! is_array( $schema ) ) {
			return [];
		}

		$schema_by_name = [];
		$sanitized      = [];

		foreach ( $schema as $column ) {
			$schema_by_name[ $column['name'] ] = $column;

			// Initialize unchecked checkboxes to 0 on full form submissions.
			if ( ! $partial && ! in_array( $column['name'], WPDM_DB::SYSTEM_COLUMNS, true ) ) {
				if ( ( $column['metadata']['type'] ?? '' ) === 'checkbox' ) {
					$sanitized[ $column['name'] ] = 0;
				}
			}
		}

		foreach ( $data as $key => $value ) {
			if ( ! isset( $schema_by_name[ $key ] ) ) {
				continue;
			}

			// Never allow overwriting id or created_at directly via row data.
			if ( in_array( $key, [ 'id', 'created_at' ], true ) ) {
				continue;
			}

			if ( 'status' === $key ) {
				$sanitized['status'] = ! empty( $value ) ? 1 : 0;
				continue;
			}

			$column     = $schema_by_name[ $key ];
			$field_type = $column['metadata']['type'] ?? 'text';
			$str_value  = is_scalar( $value ) ? (string) $value : '';

			switch ( $field_type ) {
				case 'number':
					$sanitized[ $key ] = is_numeric( $str_value ) ? (float) $str_value : null;
					break;

				case 'integer':
					$sanitized[ $key ] = is_numeric( $str_value ) ? (int) $str_value : null;
					break;

				case 'checkbox':
					$sanitized[ $key ] = ! empty( $value ) ? 1 : 0;
					break;

				case 'email':
					$email             = sanitize_email( $str_value );
					$sanitized[ $key ] = is_email( $email ) ? $email : '';
					break;

				case 'url':
					$sanitized[ $key ] = esc_url_raw( $str_value );
					break;

				case 'photo':
				case 'image':
					// Support modern attachment IDs as well as legacy direct URLs.
					if ( ctype_digit( $str_value ) && (int) $str_value > 0 ) {
						$sanitized[ $key ] = (string) absint( $str_value );
					} else {
						$sanitized[ $key ] = esc_url_raw( $str_value );
					}
					break;

				case 'icon':
					$sanitized[ $key ] = preg_replace( '/[^a-zA-Z0-9\s\-]/', '', $str_value ) ?? '';
					break;

				case 'dropdown':
					$options           = $column['metadata']['options'] ?? [];
					$clean_value       = sanitize_text_field( $str_value );
					$sanitized[ $key ] = in_array( $clean_value, $options, true ) ? $clean_value : '';
					break;

				case 'date':
					$sanitized[ $key ] = '' !== trim( $str_value ) ? sanitize_text_field( $str_value ) : null;
					break;

				case 'textarea':
					$sanitized[ $key ] = sanitize_textarea_field( $str_value );
					break;

				case 'text':
				default:
					$sanitized[ $key ] = sanitize_text_field( $str_value );
					break;
			}
		}

		return $sanitized;
	}

	/**
	 * Update moderation status of a row.
	 *
	 * @param string $slug   Table slug.
	 * @param int    $id     Row ID.
	 * @param int    $status Status (0 = pending, 1 = approved).
	 * @return bool
	 */
	public static function update_status( string $slug, int $id, int $status ): bool {
		global $wpdb;

		if ( ! WPDM_DB::table_exists( $slug ) || $id <= 0 ) {
			return false;
		}

		$table_name = WPDM_DB::get_table_name( $slug );
		$status_val = $status ? 1 : 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->update(
			$table_name,
			[ 'status' => $status_val ],
			[ 'id' => $id ],
			[ '%d' ],
			[ '%d' ]
		);

		if ( false !== $result ) {
			do_action( 'wpdm_row_status_updated', $slug, $id, $status_val );
		}

		return false !== $result;
	}

	/**
	 * Get rows filtered by status.
	 *
	 * @param string               $slug   Table slug.
	 * @param int|string           $status Status filter (0, 1, or 'all').
	 * @param array<string, mixed> $args   Additional query arguments.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_rows_by_status( string $slug, $status = 1, array $args = [] ): array {
		$args['status'] = $status;
		if ( ! isset( $args['limit'] ) ) {
			$args['limit'] = 100;
		}
		return self::get_rows( $slug, $args );
	}
}
