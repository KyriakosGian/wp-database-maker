<?php
/**
 * Database Manager Class
 *
 * Handles custom table creation, schema reading, object caching,
 * and metadata management via MySQL COMMENT attributes.
 *
 * @package WP_Database_Maker
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPDM_DB {

	/**
	 * Object cache group name.
	 */
	public const CACHE_GROUP = 'wpdm';

	/**
	 * Reserved system column names.
	 */
	public const SYSTEM_COLUMNS = [ 'id', 'status', 'created_at' ];

	/**
	 * Allowed field types.
	 */
	public const ALLOWED_FIELD_TYPES = [
		'text',
		'textarea',
		'number',
		'integer',
		'email',
		'url',
		'date',
		'image',
		'photo',
		'icon',
		'checkbox',
		'dropdown',
	];

	/**
	 * Allowed MySQL integer column types (whitelist).
	 */
	public const ALLOWED_INT_SIZES = [
		'TINYINT'   => 'TINYINT',
		'SMALLINT'  => 'SMALLINT',
		'MEDIUMINT' => 'MEDIUMINT',
		'INT'       => 'INT',
		'BIGINT'    => 'BIGINT',
	];

	/**
	 * Allowed text sizes for VARCHAR/TEXT columns.
	 */
	public const ALLOWED_TEXT_SIZES = [ '50', '100', '255', '500', 'TEXT' ];

	/**
	 * Sanitize a table or column slug strictly for new creations.
	 *
	 * @param string $slug Raw slug.
	 * @return string Sanitized slug (lowercase alphanumeric and underscores).
	 */
	public static function sanitize_identifier( string $slug ): string {
		$slug = strtolower( trim( $slug ) );
		$slug = preg_replace( '/[^a-z0-9_]/', '', $slug ) ?? '';
		return substr( $slug, 0, 48 );
	}

	/**
	 * Get full table name with WordPress and plugin prefixes.
	 *
	 * @param string $slug Table slug.
	 * @return string Full table name.
	 */
	public static function get_table_name( string $slug ): string {
		global $wpdb;
		// Allow legacy hyphens via sanitize_key while keeping strictly safe characters.
		$clean_slug = sanitize_key( $slug );
		return $wpdb->prefix . WPDM_TABLE_PREFIX . $clean_slug;
	}

	/**
	 * Verify that a table exists and belongs to this plugin.
	 *
	 * @param string $slug Table slug.
	 * @return bool
	 */
	public static function table_exists( string $slug ): bool {
		global $wpdb;

		if ( empty( $slug ) ) {
			return false;
		}

		$table_name = self::get_table_name( $slug );
		if ( ! str_starts_with( $table_name, $wpdb->prefix . WPDM_TABLE_PREFIX ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name )
		);

		return $exists === $table_name;
	}

	/**
	 * Invalidate cached metadata for a table or all tables.
	 *
	 * @param string $slug Optional table slug.
	 */
	public static function clear_cache( string $slug = '' ): void {
		wp_cache_delete( 'all_tables', self::CACHE_GROUP );
		if ( '' !== $slug ) {
			wp_cache_delete( 'schema_' . sanitize_key( $slug ), self::CACHE_GROUP );
		}
	}

	/**
	 * Get all plugin tables.
	 *
	 * @return array<int, array{slug: string, full_name: string}>
	 */
	public static function get_all_tables(): array {
		$cached = wp_cache_get( 'all_tables', self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;

		$prefix  = $wpdb->prefix . WPDM_TABLE_PREFIX;
		$pattern = $wpdb->esc_like( $prefix ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$tables = $wpdb->get_results(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $pattern ),
			ARRAY_N
		);

		$result = [];
		if ( is_array( $tables ) ) {
			foreach ( $tables as $table ) {
				$full_name = (string) ( $table[0] ?? '' );
				if ( ! str_starts_with( $full_name, $prefix ) ) {
					continue;
				}
				$slug     = substr( $full_name, strlen( $prefix ) );
				$result[] = [
					'slug'      => $slug,
					'full_name' => $full_name,
				];
			}
		}

		wp_cache_set( 'all_tables', $result, self::CACHE_GROUP, 5 * MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * Get table schema with metadata parsed from MySQL COMMENT fields.
	 *
	 * @param string $slug Table slug.
	 * @return array<int, array<string, mixed>>|false Array of columns or false if table does not exist.
	 */
	public static function get_table_schema( string $slug ) {
		$clean_slug = sanitize_key( $slug );
		if ( '' === $clean_slug ) {
			return false;
		}

		$cache_key = 'schema_' . $clean_slug;
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;

		if ( ! self::table_exists( $clean_slug ) ) {
			return false;
		}

		$table_name = self::get_table_name( $clean_slug );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$columns = $wpdb->get_results(
			$wpdb->prepare( 'SHOW FULL COLUMNS FROM %i', $table_name )
		);

		if ( ! is_array( $columns ) ) {
			return false;
		}

		$schema = [];
		foreach ( $columns as $column ) {
			$metadata = [];

			if ( ! empty( $column->Comment ) ) {
				$decoded = json_decode( (string) $column->Comment, true );
				if ( json_last_error() === JSON_ERROR_NONE && is_array( $decoded ) ) {
					$metadata = $decoded;
				}
			}

			// Determine required state from MySQL NULL constraint.
			$metadata['is_required'] = ( 'NO' === $column->Null );

			// Fallback: infer type from SQL column type if not present in metadata.
			if ( empty( $metadata['type'] ) ) {
				$sql_type = strtoupper( (string) $column->Type );
				if ( str_contains( $sql_type, 'TINYINT(1)' ) || str_contains( $sql_type, 'BOOLEAN' ) ) {
					$metadata['type'] = 'checkbox';
				} elseif ( str_contains( $sql_type, 'INT' ) ) {
					$metadata['type'] = 'integer';
				} elseif ( str_contains( $sql_type, 'DECIMAL' ) || str_contains( $sql_type, 'FLOAT' ) ) {
					$metadata['type'] = 'number';
				} elseif ( str_contains( $sql_type, 'DATE' ) ) {
					$metadata['type'] = 'date';
				} elseif ( str_contains( $sql_type, 'TEXT' ) ) {
					$metadata['type'] = 'textarea';
				} else {
					$metadata['type'] = 'text';
				}
			}

			$schema[] = [
				'name'     => (string) $column->Field,
				'type'     => (string) $column->Type,
				'null'     => (string) $column->Null,
				'key'      => (string) $column->Key,
				'default'  => $column->Default,
				'extra'    => (string) $column->Extra,
				'metadata' => $metadata,
			];
		}

		wp_cache_set( $cache_key, $schema, self::CACHE_GROUP, 5 * MINUTE_IN_SECONDS );
		return $schema;
	}

	/**
	 * Get user-defined schema fields (excluding system fields).
	 *
	 * @param string $slug Table slug.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_schema( string $slug ): array {
		$schema = self::get_table_schema( $slug );
		if ( ! is_array( $schema ) ) {
			return [];
		}

		$filtered = array_filter(
			$schema,
			static fn( array $field ): bool => ! in_array( $field['name'], self::SYSTEM_COLUMNS, true )
		);

		return array_values( $filtered );
	}

	/**
	 * Resolve a safe, whitelisted MySQL column type definition from field config.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @return string Safe MySQL column type.
	 */
	public static function resolve_mysql_column_type( array $field ): string {
		$field_type = strtolower( (string) ( $field['type'] ?? 'text' ) );
		if ( ! in_array( $field_type, self::ALLOWED_FIELD_TYPES, true ) ) {
			$field_type = 'text';
		}

		switch ( $field_type ) {
			case 'checkbox':
				return 'TINYINT(1)';

			case 'integer':
				$raw_int = strtoupper( (string) ( $field['int_size'] ?? $field['integer_size'] ?? 'BIGINT' ) );
				return self::ALLOWED_INT_SIZES[ $raw_int ] ?? 'BIGINT';

			case 'number':
				$precision = max( 1, min( 65, (int) ( $field['decimal_precision'] ?? 10 ) ) );
				$scale     = max( 0, min( 30, (int) ( $field['decimal_scale'] ?? 2 ) ) );
				if ( $scale > $precision ) {
					$scale = min( $precision, 2 );
				}
				return sprintf( 'DECIMAL(%d,%d)', $precision, $scale );

			case 'date':
				return 'DATE';

			case 'textarea':
				return 'TEXT';

			case 'text':
				$text_size = strtoupper( (string) ( $field['text_size'] ?? '255' ) );
				if ( 'TEXT' === $text_size ) {
					return 'TEXT';
				}
				$varchar_len = max( 1, min( 16383, (int) $text_size ) );
				return sprintf( 'VARCHAR(%d)', $varchar_len );

			case 'email':
				return 'VARCHAR(255)';

			case 'url':
			case 'photo':
			case 'image':
				return 'VARCHAR(500)';

			case 'icon':
				return 'VARCHAR(100)';

			case 'dropdown':
			default:
				return 'VARCHAR(255)';
		}
	}

	/**
	 * Sanitize and validate field validation rules.
	 *
	 * @param array<string, mixed> $raw_validation Raw validation array.
	 * @return array<string, mixed>|WP_Error Sanitized validation rules or WP_Error.
	 */
	public static function sanitize_validation_rules( array $raw_validation ) {
		$validation = [];

		if ( isset( $raw_validation['min_length'] ) && '' !== (string) $raw_validation['min_length'] ) {
			$validation['min_length'] = max( 0, (int) $raw_validation['min_length'] );
		}

		if ( isset( $raw_validation['max_length'] ) && '' !== (string) $raw_validation['max_length'] ) {
			$validation['max_length'] = max( 1, (int) $raw_validation['max_length'] );
		}

		if ( isset( $raw_validation['min_value'] ) && '' !== (string) $raw_validation['min_value'] && is_numeric( $raw_validation['min_value'] ) ) {
			$validation['min_value'] = (float) $raw_validation['min_value'];
		}

		if ( isset( $raw_validation['max_value'] ) && '' !== (string) $raw_validation['max_value'] && is_numeric( $raw_validation['max_value'] ) ) {
			$validation['max_value'] = (float) $raw_validation['max_value'];
		}

		if ( ! empty( $raw_validation['pattern'] ) ) {
			$pattern = trim( (string) $raw_validation['pattern'] );
			if ( strlen( $pattern ) > 200 ) {
				return new WP_Error( 'invalid_regex', __( 'Validation regex pattern is too long (max 200 characters).', 'wpdm' ) );
			}
			$compiled = self::compile_regex_pattern( $pattern );
			if ( false === @preg_match( $compiled, '' ) ) {
				return new WP_Error( 'invalid_regex', __( 'Invalid regular expression pattern.', 'wpdm' ) );
			}
			$validation['pattern'] = $pattern;
		}

		if ( ! empty( $raw_validation['pattern_message'] ) ) {
			$validation['pattern_message'] = sanitize_text_field( (string) $raw_validation['pattern_message'] );
		}

		return $validation;
	}

	/**
	 * Safely wrap a user regex pattern with delimiters.
	 *
	 * @param string $pattern Raw regex pattern (with or without delimiters).
	 * @return string Delimited regex pattern safe for preg_match.
	 */
	public static function compile_regex_pattern( string $pattern ): string {
		$pattern = trim( $pattern );
		// Strip leading/trailing '/' if user supplied them.
		if ( strlen( $pattern ) >= 2 && '/' === $pattern[0] && '/' === $pattern[ strlen( $pattern ) - 1 ] ) {
			$pattern = substr( $pattern, 1, -1 );
		}
		// Escape '~' delimiter to avoid delimiter injection.
		$escaped = str_replace( '~', '\~', $pattern );
		return '~' . $escaped . '~u';
	}

	/**
	 * Build sanitized column metadata array for JSON COMMENT storage.
	 *
	 * @param array<string, mixed> $field    Field configuration.
	 * @param array<string, mixed> $existing Existing metadata to merge with.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function build_column_metadata( array $field, array $existing = [] ) {
		$type = strtolower( (string) ( $field['type'] ?? $existing['type'] ?? 'text' ) );
		if ( ! in_array( $type, self::ALLOWED_FIELD_TYPES, true ) ) {
			$type = 'text';
		}

		$metadata = [
			'label'          => sanitize_text_field( (string) ( $field['label'] ?? $existing['label'] ?? '' ) ),
			'type'           => $type,
			'is_searchable'  => isset( $field['is_searchable'] ) ? (bool) $field['is_searchable'] : (bool) ( $existing['is_searchable'] ?? true ),
			'is_displayable' => isset( $field['is_displayable'] ) ? (bool) $field['is_displayable'] : (bool) ( $existing['is_displayable'] ?? true ),
		];

		if ( 'dropdown' === $type ) {
			$options = $field['options'] ?? $existing['options'] ?? [];
			if ( is_array( $options ) ) {
				$metadata['options'] = array_values(
					array_filter(
						array_map( 'sanitize_text_field', $options ),
						static fn( string $opt ): bool => '' !== $opt
					)
				);
			}
		}

		if ( isset( $field['validation'] ) && is_array( $field['validation'] ) ) {
			$validation = self::sanitize_validation_rules( $field['validation'] );
			if ( is_wp_error( $validation ) ) {
				return $validation;
			}
			if ( ! empty( $validation ) ) {
				$metadata['validation'] = $validation;
			}
		} elseif ( ! empty( $existing['validation'] ) && is_array( $existing['validation'] ) ) {
			$metadata['validation'] = $existing['validation'];
		}

		return $metadata;
	}

	/**
	 * Create a new custom table.
	 *
	 * @param string                            $slug   Table slug.
	 * @param array<int, array<string, mixed>>  $fields Array of field definitions.
	 * @return true|WP_Error
	 */
	public static function create_table( string $slug, array $fields ) {
		global $wpdb;

		$clean_slug = self::sanitize_identifier( $slug );
		if ( '' === $clean_slug ) {
			return new WP_Error( 'invalid_slug', __( 'Table slug must contain only lowercase letters, numbers, and underscores.', 'wpdm' ) );
		}

		if ( empty( $fields ) ) {
			return new WP_Error( 'empty_fields', __( 'You must define at least one field.', 'wpdm' ) );
		}

		if ( self::table_exists( $clean_slug ) ) {
			return new WP_Error( 'table_exists', __( 'Table already exists.', 'wpdm' ) );
		}

		$table_name   = self::get_table_name( $clean_slug );
		$column_defs  = [];
		$used_columns = self::SYSTEM_COLUMNS;

		$column_defs[] = '`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT';
		$column_defs[] = '`status` TINYINT(1) NOT NULL DEFAULT 1';

		foreach ( $fields as $field ) {
			$col_name = self::sanitize_identifier( (string) ( $field['name'] ?? '' ) );
			if ( '' === $col_name ) {
				return new WP_Error( 'invalid_column', __( 'Each field must have a valid column name (lowercase letters, numbers, underscores).', 'wpdm' ) );
			}
			if ( in_array( $col_name, $used_columns, true ) ) {
				return new WP_Error(
					'duplicate_column',
					sprintf(
						/* translators: %s: column name */
						__( 'Column name "%s" is reserved or duplicated.', 'wpdm' ),
						$col_name
					)
				);
			}
			$used_columns[] = $col_name;

			$col_type = self::resolve_mysql_column_type( $field );
			$metadata = self::build_column_metadata( $field );
			if ( is_wp_error( $metadata ) ) {
				return $metadata;
			}

			$comment_json    = wp_json_encode( $metadata, JSON_UNESCAPED_UNICODE );
			$escaped_comment = $wpdb->prepare( '%s', (string) $comment_json );
			$null_constraint = ! empty( $field['is_required'] ) ? 'NOT NULL' : 'NULL';

			$column_defs[] = $wpdb->prepare( '%i', $col_name ) . " {$col_type} {$null_constraint} COMMENT {$escaped_comment}";
		}

		$column_defs[] = '`created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP';
		$column_defs[] = 'PRIMARY KEY (`id`)';
		$column_defs[] = 'KEY `idx_status` (`status`)';
		$column_defs[] = 'KEY `idx_created_at` (`created_at`)';

		$charset_collate = $wpdb->get_charset_collate();
		$escaped_table   = $wpdb->prepare( '%i', $table_name );
		$sql             = "CREATE TABLE {$escaped_table} (\n  " . implode( ",\n  ", $column_defs ) . "\n) {$charset_collate};";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared
		$result = $wpdb->query( $sql );

		if ( false === $result ) {
			return new WP_Error( 'create_failed', __( 'Failed to create table.', 'wpdm' ) . ' ' . $wpdb->last_error );
		}

		self::clear_cache( $clean_slug );
		do_action( 'wpdm_table_created', $clean_slug, $fields );

		return true;
	}

	/**
	 * Delete a custom table and all associated options/transients.
	 *
	 * @param string $slug Table slug.
	 * @return bool
	 */
	public static function delete_table( string $slug ): bool {
		global $wpdb;

		$clean_slug = sanitize_key( $slug );
		$table_name = self::get_table_name( $clean_slug );

		if ( '' === $clean_slug || ! str_starts_with( $table_name, $wpdb->prefix . WPDM_TABLE_PREFIX ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$result = $wpdb->query(
			$wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name )
		);

		if ( false !== $result ) {
			delete_option( 'wpdm_styles_' . $clean_slug );
			delete_option( 'wpdm_last_import_' . $clean_slug );
			delete_option( 'wpdm_schema_' . $clean_slug );
			delete_transient( 'wpdm_import_stats_' . $clean_slug );
			self::clear_cache( $clean_slug );
			do_action( 'wpdm_table_deleted', $clean_slug );
		}

		return false !== $result;
	}

	/**
	 * Get row count for a table.
	 *
	 * @param string $slug Table slug.
	 * @return int
	 */
	public static function get_row_count( string $slug ): int {
		global $wpdb;

		if ( ! self::table_exists( $slug ) ) {
			return 0;
		}

		$table_name = self::get_table_name( $slug );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table_name )
		);

		return (int) $count;
	}

	/**
	 * Get approximate table storage size in bytes.
	 *
	 * @param string $slug Table slug.
	 * @return int
	 */
	public static function get_table_size( string $slug ): int {
		global $wpdb;

		if ( ! self::table_exists( $slug ) ) {
			return 0;
		}

		$table_name = self::get_table_name( $slug );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$size = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT DATA_LENGTH + INDEX_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
				$table_name
			)
		);

		return (int) $size;
	}

	/**
	 * Add a new column to an existing table.
	 *
	 * @param string               $slug       Table slug.
	 * @param array<string, mixed> $field_data Field configuration.
	 * @return true|WP_Error
	 */
	public static function add_column( string $slug, array $field_data ) {
		global $wpdb;

		if ( ! self::table_exists( $slug ) ) {
			return new WP_Error( 'table_not_found', __( 'Table not found.', 'wpdm' ) );
		}

		$column_name = self::sanitize_identifier( (string) ( $field_data['name'] ?? '' ) );
		if ( '' === $column_name || in_array( $column_name, self::SYSTEM_COLUMNS, true ) ) {
			return new WP_Error( 'invalid_column', __( 'Invalid or reserved column name.', 'wpdm' ) );
		}

		// Prevent duplicate column names.
		$existing_schema = self::get_table_schema( $slug );
		if ( is_array( $existing_schema ) ) {
			foreach ( $existing_schema as $col ) {
				if ( $col['name'] === $column_name ) {
					return new WP_Error( 'column_exists', __( 'A column with this name already exists.', 'wpdm' ) );
				}
			}
		}

		$table_name = self::get_table_name( $slug );
		$col_type   = self::resolve_mysql_column_type( $field_data );
		$metadata   = self::build_column_metadata( $field_data );

		if ( is_wp_error( $metadata ) ) {
			return $metadata;
		}

		$is_required     = ! empty( $field_data['is_required'] );
		$null_constraint = $is_required ? 'NOT NULL' : 'NULL';
		$comment_json    = wp_json_encode( $metadata, JSON_UNESCAPED_UNICODE );
		$escaped_comment = $wpdb->prepare( '%s', (string) $comment_json );
		$escaped_table   = $wpdb->prepare( '%i', $table_name );
		$escaped_col     = $wpdb->prepare( '%i', $column_name );

		$sql = "ALTER TABLE {$escaped_table} ADD COLUMN {$escaped_col} {$col_type} {$null_constraint} COMMENT {$escaped_comment}";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared
		$result = $wpdb->query( $sql );

		if ( false === $result ) {
			return new WP_Error( 'add_column_failed', __( 'Failed to add column.', 'wpdm' ) . ' ' . $wpdb->last_error );
		}

		self::clear_cache( $slug );
		return true;
	}

	/**
	 * Remove a column from an existing table.
	 *
	 * @param string $slug        Table slug.
	 * @param string $column_name Column name.
	 * @return true|WP_Error
	 */
	public static function remove_column( string $slug, string $column_name ) {
		global $wpdb;

		if ( ! self::table_exists( $slug ) ) {
			return new WP_Error( 'table_not_found', __( 'Table not found.', 'wpdm' ) );
		}

		$column_name = sanitize_key( $column_name );
		if ( '' === $column_name || in_array( $column_name, self::SYSTEM_COLUMNS, true ) ) {
			return new WP_Error( 'system_column', __( 'Cannot remove system columns.', 'wpdm' ) );
		}

		$table_name = self::get_table_name( $slug );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$result = $wpdb->query(
			$wpdb->prepare( 'ALTER TABLE %i DROP COLUMN %i', $table_name, $column_name )
		);

		if ( false === $result ) {
			return new WP_Error( 'drop_column_failed', __( 'Failed to remove column.', 'wpdm' ) . ' ' . $wpdb->last_error );
		}

		self::clear_cache( $slug );
		return true;
	}

	/**
	 * Rename a column while preserving its data, NULL constraint, and COMMENT metadata.
	 *
	 * @param string $slug     Table slug.
	 * @param string $old_name Current column name.
	 * @param string $new_name New column name.
	 * @return true|WP_Error
	 */
	public static function rename_column( string $slug, string $old_name, string $new_name ) {
		global $wpdb;

		if ( ! self::table_exists( $slug ) ) {
			return new WP_Error( 'table_not_found', __( 'Table not found.', 'wpdm' ) );
		}

		$old_name = sanitize_key( $old_name );
		$new_name = self::sanitize_identifier( $new_name );

		if ( '' === $old_name || '' === $new_name ) {
			return new WP_Error( 'invalid_column', __( 'Invalid column name.', 'wpdm' ) );
		}

		if ( in_array( $old_name, self::SYSTEM_COLUMNS, true ) || in_array( $new_name, self::SYSTEM_COLUMNS, true ) ) {
			return new WP_Error( 'system_column', __( 'Cannot rename system columns.', 'wpdm' ) );
		}

		$schema = self::get_schema( $slug );
		$field  = null;
		foreach ( $schema as $f ) {
			if ( $f['name'] === $old_name ) {
				$field = $f;
			}
			if ( $f['name'] === $new_name && $new_name !== $old_name ) {
				return new WP_Error( 'column_exists', __( 'A column with the new name already exists.', 'wpdm' ) );
			}
		}

		if ( null === $field ) {
			return new WP_Error( 'column_not_found', __( 'Column not found.', 'wpdm' ) );
		}

		$table_name      = self::get_table_name( $slug );
		$col_type        = $field['type'];
		$null_constraint = ( 'NO' === $field['null'] ) ? 'NOT NULL' : 'NULL';
		$metadata        = $field['metadata'];
		unset( $metadata['is_required'] );

		$escaped_comment = $wpdb->prepare( '%s', (string) wp_json_encode( $metadata, JSON_UNESCAPED_UNICODE ) );
		$escaped_table   = $wpdb->prepare( '%i', $table_name );
		$escaped_old     = $wpdb->prepare( '%i', $old_name );
		$escaped_new     = $wpdb->prepare( '%i', $new_name );

		$sql = "ALTER TABLE {$escaped_table} CHANGE COLUMN {$escaped_old} {$escaped_new} {$col_type} {$null_constraint} COMMENT {$escaped_comment}";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared
		$result = $wpdb->query( $sql );

		if ( false === $result ) {
			return new WP_Error( 'rename_column_failed', __( 'Failed to rename column.', 'wpdm' ) . ' ' . $wpdb->last_error );
		}

		self::clear_cache( $slug );
		return true;
	}

	/**
	 * Modify column type, NULL constraint, and COMMENT metadata.
	 *
	 * @param string               $slug        Table slug.
	 * @param string               $column_name Column name.
	 * @param array<string, mixed> $new_data    Updated field properties.
	 * @return true|WP_Error
	 */
	public static function modify_column_metadata( string $slug, string $column_name, array $new_data ) {
		global $wpdb;

		if ( ! self::table_exists( $slug ) ) {
			return new WP_Error( 'table_not_found', __( 'Table not found.', 'wpdm' ) );
		}

		$column_name = sanitize_key( $column_name );
		if ( '' === $column_name || in_array( $column_name, self::SYSTEM_COLUMNS, true ) ) {
			return new WP_Error( 'system_column', __( 'Cannot modify system columns.', 'wpdm' ) );
		}

		$schema        = self::get_table_schema( $slug );
		$current_field = null;
		if ( is_array( $schema ) ) {
			foreach ( $schema as $field ) {
				if ( $field['name'] === $column_name ) {
					$current_field = $field;
					break;
				}
			}
		}

		if ( null === $current_field ) {
			return new WP_Error( 'field_not_found', __( 'Field not found.', 'wpdm' ) );
		}

		$metadata = self::build_column_metadata( $new_data, $current_field['metadata'] );
		if ( is_wp_error( $metadata ) ) {
			return $metadata;
		}

		$col_type        = isset( $new_data['type'] ) ? self::resolve_mysql_column_type( $new_data ) : $current_field['type'];
		$is_required     = ! empty( $new_data['is_required'] );
		$null_constraint = $is_required ? 'NOT NULL' : 'NULL';
		unset( $metadata['is_required'] );

		$table_name      = self::get_table_name( $slug );
		$escaped_comment = $wpdb->prepare( '%s', (string) wp_json_encode( $metadata, JSON_UNESCAPED_UNICODE ) );
		$escaped_table   = $wpdb->prepare( '%i', $table_name );
		$escaped_col     = $wpdb->prepare( '%i', $column_name );

		$sql = "ALTER TABLE {$escaped_table} MODIFY COLUMN {$escaped_col} {$col_type} {$null_constraint} COMMENT {$escaped_comment}";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared
		$result = $wpdb->query( $sql );

		if ( false === $result ) {
			return new WP_Error( 'modify_column_failed', __( 'Failed to modify column.', 'wpdm' ) . ' ' . $wpdb->last_error );
		}

		self::clear_cache( $slug );
		return true;
	}

	/**
	 * Reorder column position using ALTER TABLE MODIFY COLUMN ... AFTER.
	 *
	 * @param string $slug         Table slug.
	 * @param string $column_name  Column to move.
	 * @param string $after_column Column to place it after.
	 * @return true|WP_Error
	 */
	public static function reorder_column( string $slug, string $column_name, string $after_column ) {
		global $wpdb;

		if ( ! self::table_exists( $slug ) ) {
			return new WP_Error( 'table_not_found', __( 'Table not found.', 'wpdm' ) );
		}

		$column_name  = sanitize_key( $column_name );
		$after_column = sanitize_key( $after_column );

		if ( '' === $column_name || '' === $after_column || in_array( $column_name, self::SYSTEM_COLUMNS, true ) ) {
			return new WP_Error( 'invalid_column', __( 'Invalid column specified.', 'wpdm' ) );
		}

		$schema        = self::get_table_schema( $slug );
		$current_field = null;
		$after_exists  = false;

		if ( is_array( $schema ) ) {
			foreach ( $schema as $field ) {
				if ( $field['name'] === $column_name ) {
					$current_field = $field;
				}
				if ( $field['name'] === $after_column ) {
					$after_exists = true;
				}
			}
		}

		if ( null === $current_field || ! $after_exists ) {
			return new WP_Error( 'field_not_found', __( 'Field not found.', 'wpdm' ) );
		}

		$table_name      = self::get_table_name( $slug );
		$col_type        = $current_field['type'];
		$is_required     = ! empty( $current_field['metadata']['is_required'] );
		$null_constraint = $is_required ? 'NOT NULL' : 'NULL';
		$metadata        = $current_field['metadata'];
		unset( $metadata['is_required'] );

		$escaped_comment = $wpdb->prepare( '%s', (string) wp_json_encode( $metadata, JSON_UNESCAPED_UNICODE ) );
		$escaped_table   = $wpdb->prepare( '%i', $table_name );
		$escaped_col     = $wpdb->prepare( '%i', $column_name );
		$escaped_after   = $wpdb->prepare( '%i', $after_column );

		$sql = "ALTER TABLE {$escaped_table} MODIFY COLUMN {$escaped_col} {$col_type} {$null_constraint} COMMENT {$escaped_comment} AFTER {$escaped_after}";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared
		$result = $wpdb->query( $sql );

		if ( false === $result ) {
			return new WP_Error( 'reorder_column_failed', __( 'Failed to reorder column.', 'wpdm' ) . ' ' . $wpdb->last_error );
		}

		self::clear_cache( $slug );
		return true;
	}
}
