<?php
/**
 * Database Manager Class
 * Handles table creation, schema reading, and metadata management via MySQL COMMENT attribute
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WPDM_DB {
    
    /**
     * Get all plugin tables
     * 
     * @return array Table names without prefix
     */
    public static function get_all_tables() {
        global $wpdb;
        
        $pattern = $wpdb->prefix . WPDM_TABLE_PREFIX . '%';
        $tables = $wpdb->get_results( 
            $wpdb->prepare( "SHOW TABLES LIKE %s", $pattern ),
            ARRAY_N 
        );
        
        $result = [];
        foreach ( $tables as $table ) {
            // Remove WordPress prefix and plugin prefix to get slug
            $full_name = $table[0];
            $slug = str_replace( $wpdb->prefix . WPDM_TABLE_PREFIX, '', $full_name );
            $result[] = [
                'slug' => $slug,
                'full_name' => $full_name,
            ];
        }
        
        return $result;
    }
    
    /**
     * Get table schema with metadata from COMMENT fields
     * 
     * @param string $slug Table slug
     * @return array|false Array of columns with metadata or false if table doesn't exist
     */
    public static function get_table_schema( $slug ) {
        global $wpdb;
        
        $table_name = self::get_table_name( $slug );
        
        // Check if table exists
        $exists = $wpdb->get_var( 
            $wpdb->prepare( "SHOW TABLES LIKE %s", $table_name ) 
        );
        
        if ( ! $exists ) {
            return false;
        }
        
        // Get full column information including comments
        $columns = $wpdb->get_results( "SHOW FULL COLUMNS FROM `{$table_name}`" );
        
        $schema = [];
        foreach ( $columns as $column ) {
            $metadata = [];
            
            // Parse JSON from comment if exists
            if ( ! empty( $column->Comment ) ) {
                $decoded = json_decode( $column->Comment, true );
                if ( json_last_error() === JSON_ERROR_NONE && is_array( $decoded ) ) {
                    $metadata = $decoded;
                }
            }
            
            // Add is_required from schema (NOT NULL = required)
            $metadata['is_required'] = ( $column->Null === 'NO' );
            
            // Fallback: If type is not in metadata, infer from SQL column type
            if ( empty( $metadata['type'] ) ) {
                $sql_type = strtoupper( $column->Type );
                
                if ( strpos( $sql_type, 'TINYINT(1)' ) !== false || strpos( $sql_type, 'BOOLEAN' ) !== false ) {
                    $metadata['type'] = 'checkbox';
                } elseif ( strpos( $sql_type, 'INT' ) !== false ) {
                    $metadata['type'] = 'integer';
                } elseif ( strpos( $sql_type, 'DECIMAL' ) !== false || strpos( $sql_type, 'FLOAT' ) !== false ) {
                    $metadata['type'] = 'number';
                } elseif ( strpos( $sql_type, 'DATE' ) !== false ) {
                    $metadata['type'] = 'date';
                } elseif ( strpos( $sql_type, 'TEXT' ) !== false ) {
                    $metadata['type'] = 'textarea';
                } else {
                    $metadata['type'] = 'text';
                }
            }
            
            $schema[] = [
                'name' => $column->Field,
                'type' => $column->Type,
                'null' => $column->Null,
                'key' => $column->Key,
                'default' => $column->Default,
                'extra' => $column->Extra,
                'metadata' => $metadata,
            ];
        }
        
        return $schema;
    }
    
    /**
     * Create a new custom table
     * 
     * @param string $slug Table slug (unique identifier)
     * @param array $fields Array of field definitions
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    public static function create_table( $slug, $fields ) {
        global $wpdb;
        
        $table_name = self::get_table_name( $slug );
        
        // Check if table already exists
        $exists = $wpdb->get_var( 
            $wpdb->prepare( "SHOW TABLES LIKE %s", $table_name ) 
        );
        
        if ( $exists ) {
            return new WP_Error( 'table_exists', __( 'Table already exists.', 'wpdm' ) );
        }
        
        // Build CREATE TABLE SQL
        $sql = "CREATE TABLE `{$table_name}` (\n";
        $sql .= "  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,\n";
        $sql .= "  `status` BOOLEAN NOT NULL DEFAULT 1,\n"; // 1=approved, 0=pending
        
        // Add user-defined fields
        foreach ( $fields as $field ) {
            $col_name = sanitize_key( $field['name'] );
            
            // Determine column type based on field type and size
            $field_type = strtolower( $field['type'] ?? 'text' );
            
            switch ( $field_type ) {
                case 'checkbox':
                    $col_type = 'BOOLEAN';
                    break;
                    
                case 'integer':
                    // Use size if provided, default to INT
                    $integer_size = strtoupper( $field['integer_size'] ?? 'INT' );
                    if ( $integer_size === 'TINYINT' ) {
                        $col_type = 'TINYINT(4)';
                    } elseif ( $integer_size === 'BIGINT' ) {
                        $col_type = 'BIGINT(20)';
                    } else {
                        $col_type = 'INT(11)';
                    }
                    break;
                    
                case 'number':
                    $col_type = 'DECIMAL(10,2)';
                    break;
                    
                case 'date':
                    $col_type = 'DATE';
                    break;
                    
                case 'textarea':
                    $col_type = 'TEXT';
                    break;
                    
                case 'text':
                    // Use size if provided, default to VARCHAR(255)
                    $text_size = $field['text_size'] ?? '255';
                    if ( $text_size === 'TEXT' ) {
                        $col_type = 'TEXT';
                    } else {
                        $col_type = 'VARCHAR(' . intval( $text_size ) . ')';
                    }
                    break;
                    
                case 'email':
                    $col_type = 'VARCHAR(255)';
                    break;
                    
                case 'url':
                case 'photo':
                case 'image':
                    $col_type = 'VARCHAR(500)';
                    break;
                    
                default:
                    $col_type = 'VARCHAR(255)';
            }
            
            // Build metadata JSON (without is_required - it's in schema)
            $metadata = [
                'label' => sanitize_text_field( $field['label'] ),
                'type' => sanitize_text_field( $field['type'] ),
                'is_searchable' => ! empty( $field['is_searchable'] ),
                'is_displayable' => ! empty( $field['is_displayable'] ),
            ];
            
            // Add dropdown options if applicable
            if ( strtolower( $field['type'] ) === 'dropdown' && ! empty( $field['options'] ) ) {
                $metadata['options'] = array_map( 'sanitize_text_field', $field['options'] );
            }
            
            $comment = json_encode( $metadata, JSON_UNESCAPED_UNICODE );
            $comment_escaped = esc_sql( $comment );
            
            // Determine NULL/NOT NULL based on is_required flag
            $null_constraint = ! empty( $field['is_required'] ) ? 'NOT NULL' : 'NULL';
            
            $sql .= "  `{$col_name}` {$col_type} {$null_constraint} COMMENT '{$comment_escaped}',\n";
        }
        
        // Add created_at timestamp
        $sql .= "  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,\n";
        
        // Primary key
        $sql .= "  PRIMARY KEY (`id`)\n";
        $sql .= ") {$wpdb->get_charset_collate()};";
        
        // Execute with wpdb->query (not dbDelta to avoid shared hosting bugs)
        $result = $wpdb->query( $sql );
        
        if ( $result === false ) {
            return new WP_Error( 'create_failed', __( 'Failed to create table.', 'wpdm' ) . ' ' . $wpdb->last_error );
        }
        
        return true;
    }
    
    /**
     * Delete a custom table
     * 
     * @param string $slug Table slug
     * @return bool True on success, false on failure
     */
    public static function delete_table( $slug ) {
        global $wpdb;
        
        $table_name = self::get_table_name( $slug );
        
        // Verify it's a plugin table (security check)
        if ( strpos( $table_name, $wpdb->prefix . WPDM_TABLE_PREFIX ) !== 0 ) {
            return false;
        }
        
        $result = $wpdb->query( "DROP TABLE IF EXISTS `{$table_name}`" );
        
        return $result !== false;
    }
    
    /**
     * Get full table name with prefixes
     * 
     * @param string $slug Table slug
     * @return string Full table name
     */
    public static function get_table_name( $slug ) {
        global $wpdb;
        return $wpdb->prefix . WPDM_TABLE_PREFIX . sanitize_key( $slug );
    }
    
    /**
     * Map field type to MySQL column type
     * 
     * @param string $type Field type (text, textarea, date, number, dropdown, checkbox, email, url, integer, icon, photo)
     * @return string MySQL column type
     */
    private static function get_mysql_type( $type ) {
        switch ( strtolower( $type ) ) {
            case 'textarea':
                return 'TEXT';
            case 'date':
                return 'DATE';
            case 'number':
                return 'DECIMAL(10,2)';
            case 'integer':
                return 'INT';
            case 'checkbox':
                return 'TINYINT(1)';
            case 'email':
                return 'VARCHAR(255)';
            case 'url':
            case 'photo':
                return 'VARCHAR(500)';
            case 'icon':
                return 'VARCHAR(100)';
            case 'dropdown':
            case 'text':
            default:
                return 'VARCHAR(255)';
        }
    }
    
    /**
     * Get row count for a table
     * 
     * @param string $slug Table slug
     * @return int Row count
     */
    public static function get_row_count( $slug ) {
        global $wpdb;
        
        $table_name = self::get_table_name( $slug );
        $count = $wpdb->get_var( "SELECT COUNT(*) FROM `{$table_name}`" );
        
        return (int) $count;
    }
    
    /**
     * Get schema for a table (alias for get_table_schema for consistency)
     * 
     * @param string $slug Table slug
     * @return array Schema array (excluding system fields)
     */
    public static function get_schema( $slug ) {
        // Get from database structure
        $schema = self::get_table_schema( $slug );
        
        if ( ! $schema ) {
            return [];
        }
        
        // Filter out system fields
        $system_fields = [ 'id', 'created_at', 'status' ];
        $filtered = array_filter( $schema, function( $field ) use ( $system_fields ) {
            return ! in_array( $field['name'], $system_fields );
        });
        
        return array_values( $filtered );
    }
    
    /**
     * Add a new column to an existing table
     * 
     * @param string $slug Table slug
     * @param array $field_data Field configuration
     * @return bool|WP_Error Success or error
     */
    public static function add_column( $slug, $field_data ) {
        global $wpdb;
        
        $table_name = self::get_table_name( $slug );
        
        // Determine column type
        $col_type = 'VARCHAR(255)';
        switch ( $field_data['type'] ) {
            case 'integer':
                $int_size = $field_data['int_size'] ?? 'BIGINT';
                $col_type = strtoupper( $int_size );
                break;
            case 'number':
                $precision = $field_data['decimal_precision'] ?? '10';
                $scale = $field_data['decimal_scale'] ?? '2';
                $col_type = 'DECIMAL(' . intval( $precision ) . ',' . intval( $scale ) . ')';
                break;
            case 'date':
                $col_type = 'DATE';
                break;
            case 'textarea':
                $col_type = 'TEXT';
                break;
            case 'text':
                $text_size = $field_data['text_size'] ?? '255';
                $col_type = $text_size === 'TEXT' ? 'TEXT' : 'VARCHAR(' . intval( $text_size ) . ')';
                break;
            case 'email':
                $col_type = 'VARCHAR(255)';
                break;
            case 'url':
            case 'photo':
            case 'image':
                $col_type = 'VARCHAR(500)';
                break;
            case 'checkbox':
                $col_type = 'TINYINT(1)';
                break;
            case 'dropdown':
            case 'icon':
                $col_type = 'VARCHAR(255)';
                break;
        }
        
        $column_name = sanitize_key( $field_data['name'] );
        
        // Prepare metadata for COMMENT (excluding is_required - that's a database constraint)
        $metadata = [
            'label' => sanitize_text_field( $field_data['label'] ),
            'type' => sanitize_text_field( $field_data['type'] ),
        ];
        
        if ( isset( $field_data['options'] ) ) {
            $metadata['options'] = $field_data['options'];
        }
        
        // Add metadata flags (is_required is NOT stored here - it's in NOT NULL constraint)
        $metadata['is_searchable'] = isset( $field_data['is_searchable'] ) ? $field_data['is_searchable'] : true;
        $metadata['is_displayable'] = isset( $field_data['is_displayable'] ) ? $field_data['is_displayable'] : true;
        
        // Determine if field is required (NOT NULL constraint)
        $is_required = isset( $field_data['is_required'] ) && $field_data['is_required'];
        $null_constraint = $is_required ? 'NOT NULL' : 'NULL';
        
        // Prepare metadata JSON for COMMENT
        $comment_json = json_encode( $metadata );
        $escaped_comment = $wpdb->prepare( '%s', $comment_json );
        
        // ALTER TABLE ADD COLUMN with COMMENT and NULL constraint
        $sql = "ALTER TABLE `{$table_name}` ADD COLUMN `{$column_name}` {$col_type} {$null_constraint} COMMENT {$escaped_comment}";
        
        $result = $wpdb->query( $sql );
        
        if ( $result === false ) {
            return new WP_Error( 'add_column_failed', __( 'Failed to add column', 'wpdm' ) );
        }
        
        return true;
    }
    
    /**
     * Remove a column from an existing table
     * 
     * @param string $slug Table slug
     * @param string $column_name Column name to remove
     * @return bool|WP_Error Success or error
     */
    public static function remove_column( $slug, $column_name ) {
        global $wpdb;
        
        $table_name = self::get_table_name( $slug );
        $column_name = sanitize_key( $column_name );
        
        // Don't allow removing system columns
        if ( in_array( $column_name, [ 'id', 'created_at', 'status' ] ) ) {
            return new WP_Error( 'system_column', __( 'Cannot remove system columns', 'wpdm' ) );
        }
        
        // ALTER TABLE DROP COLUMN
        $sql = "ALTER TABLE `{$table_name}` DROP COLUMN `{$column_name}`";
        
        $result = $wpdb->query( $sql );
        
        if ( $result === false ) {
            return new WP_Error( 'drop_column_failed', __( 'Failed to remove column', 'wpdm' ) );
        }
        
        // Update metadata
        $schema = self::get_schema( $slug );
        $schema = array_filter( $schema, function( $field ) use ( $column_name ) {
            return $field['name'] !== $column_name;
        });
        
        update_option( 'wpdm_schema_' . $slug, array_values( $schema ) );
        
        return true;
    }
    
    /**
     * Rename a column in an existing table
     * 
     * @param string $slug Table slug
     * @param string $old_name Current column name
     * @param string $new_name New column name
     * @return bool|WP_Error Success or error
     */
    public static function rename_column( $slug, $old_name, $new_name ) {
        global $wpdb;
        
        $table_name = self::get_table_name( $slug );
        $old_name = sanitize_key( $old_name );
        $new_name = sanitize_key( $new_name );
        
        // Don't allow renaming system columns
        if ( in_array( $old_name, [ 'id', 'created_at', 'status' ] ) ) {
            return new WP_Error( 'system_column', __( 'Cannot rename system columns', 'wpdm' ) );
        }
        
        // Get current column definition
        $schema = self::get_schema( $slug );
        $field = null;
        foreach ( $schema as $f ) {
            if ( $f['name'] === $old_name ) {
                $field = $f;
                break;
            }
        }
        
        if ( ! $field ) {
            return new WP_Error( 'column_not_found', __( 'Column not found', 'wpdm' ) );
        }
        
        $col_type = $field['type'];
        
        // ALTER TABLE CHANGE COLUMN (preserves data)
        $sql = "ALTER TABLE `{$table_name}` CHANGE COLUMN `{$old_name}` `{$new_name}` {$col_type}";
        
        $result = $wpdb->query( $sql );
        
        if ( $result === false ) {
            return new WP_Error( 'rename_column_failed', __( 'Failed to rename column', 'wpdm' ) );
        }
        
        // Update metadata
        foreach ( $schema as &$f ) {
            if ( $f['name'] === $old_name ) {
                $f['name'] = $new_name;
                break;
            }
        }
        
        update_option( 'wpdm_schema_' . $slug, $schema );
        
        return true;
    }
    
    /**
     * Modify column type in database and metadata
     * 
     * @param string $slug Table slug
     * @param string $column_name Column name
     * @param array $new_data New metadata (label, type, text_size)
     * @return bool|WP_Error Success or error
     */
    public static function modify_column_metadata( $slug, $column_name, $new_data ) {
        global $wpdb;
        
        $column_name = sanitize_key( $column_name );
        $table_name = self::get_table_name( $slug );
        
        // Get current field schema to preserve metadata
        $schema = self::get_table_schema( $slug );
        $current_field = null;
        foreach ( $schema as $field ) {
            if ( $field['name'] === $column_name ) {
                $current_field = $field;
                break;
            }
        }
        
        if ( ! $current_field ) {
            return new WP_Error( 'field_not_found', __( 'Field not found', 'wpdm' ) );
        }
        
        // Merge new data with existing metadata
        $metadata = $current_field['metadata'];
        
        if ( isset( $new_data['label'] ) ) {
            $metadata['label'] = sanitize_text_field( $new_data['label'] );
        }
        if ( isset( $new_data['type'] ) ) {
            $metadata['type'] = sanitize_text_field( $new_data['type'] );
        }
        if ( isset( $new_data['options'] ) ) {
            $metadata['options'] = $new_data['options'];
        }
        // Note: is_required is NOT stored in metadata - it's handled by NOT NULL constraint
        if ( isset( $new_data['is_searchable'] ) ) {
            $metadata['is_searchable'] = $new_data['is_searchable'];
        }
        if ( isset( $new_data['is_displayable'] ) ) {
            $metadata['is_displayable'] = $new_data['is_displayable'];
        }
        
        // If type changed, we need to ALTER the column
        $col_type = $current_field['type']; // Start with current type
        
        if ( isset( $new_data['type'] ) ) {
            $new_type = sanitize_text_field( $new_data['type'] );
            
            // Determine new column type
            switch ( $new_type ) {
                case 'integer':
                    $int_size = $new_data['int_size'] ?? 'BIGINT';
                    $col_type = strtoupper( $int_size );
                    break;
                case 'number':
                    $precision = $new_data['decimal_precision'] ?? '10';
                    $scale = $new_data['decimal_scale'] ?? '2';
                    $col_type = 'DECIMAL(' . intval( $precision ) . ',' . intval( $scale ) . ')';
                    break;
                case 'date':
                    $col_type = 'DATE';
                    break;
                case 'textarea':
                    $col_type = 'TEXT';
                    break;
                case 'text':
                    $text_size = $new_data['text_size'] ?? '255';
                    $col_type = $text_size === 'TEXT' ? 'TEXT' : 'VARCHAR(' . intval( $text_size ) . ')';
                    break;
                case 'email':
                    $col_type = 'VARCHAR(255)';
                    break;
                case 'url':
                case 'photo':
                case 'image':
                    $col_type = 'VARCHAR(500)';
                    break;
                case 'checkbox':
                    $col_type = 'TINYINT(1)';
                    break;
                case 'dropdown':
                case 'icon':
                    $col_type = 'VARCHAR(255)';
                    break;
                default:
                    $col_type = 'VARCHAR(255)';
                    break;
            }
        }
        
        // Determine if field is required (NOT NULL constraint)
        $is_required = isset( $new_data['is_required'] ) && $new_data['is_required'];
        $null_constraint = $is_required ? 'NOT NULL' : 'NULL';
        
        // Remove is_required from metadata - it's stored in NULL constraint, not COMMENT
        unset( $metadata['is_required'] );
        
        // Prepare metadata JSON for COMMENT (is_required NOT included - it's in NOT NULL)
        $comment_json = json_encode( $metadata );
        $escaped_comment = $wpdb->prepare( '%s', $comment_json );
        
        // ALTER TABLE MODIFY COLUMN with COMMENT and NULL constraint
        $sql = "ALTER TABLE `{$table_name}` MODIFY COLUMN `{$column_name}` {$col_type} {$null_constraint} COMMENT {$escaped_comment}";
        $result = $wpdb->query( $sql );
        
        if ( $result === false ) {
            return new WP_Error( 'modify_column_failed', __( 'Failed to modify column type', 'wpdm' ) );
        }
        
        return true;
    }
    
    /**
     * Reorder column position using ALTER TABLE MODIFY COLUMN AFTER
     * 
     * @param string $slug Table slug
     * @param string $column_name Column to move
     * @param string $after_column Column to place it after
     * @return bool|WP_Error
     */
    public static function reorder_column( $slug, $column_name, $after_column ) {
        global $wpdb;
        
        $column_name = sanitize_key( $column_name );
        $after_column = sanitize_key( $after_column );
        $table_name = self::get_table_name( $slug );
        
        // Get current column definition
        $schema = self::get_table_schema( $slug );
        $current_field = null;
        
        foreach ( $schema as $field ) {
            if ( $field['name'] === $column_name ) {
                $current_field = $field;
                break;
            }
        }
        
        if ( ! $current_field ) {
            return new WP_Error( 'field_not_found', __( 'Field not found', 'wpdm' ) );
        }
        
        // Get column type and constraints
        $col_type = $current_field['type'];
        
        // Determine NULL constraint from is_required (read from Null field)
        $is_required = ! empty( $current_field['metadata']['is_required'] );
        $null_constraint = $is_required ? 'NOT NULL' : 'NULL';
        
        // Prepare metadata JSON for COMMENT (exclude is_required - it's in NULL constraint)
        $metadata = $current_field['metadata'];
        unset( $metadata['is_required'] ); // Remove is_required - it's stored in NULL constraint, not metadata
        
        $comment_json = json_encode( $metadata );
        $escaped_comment = $wpdb->prepare( '%s', $comment_json );
        
        // ALTER TABLE MODIFY COLUMN with AFTER clause
        $sql = "ALTER TABLE `{$table_name}` MODIFY COLUMN `{$column_name}` {$col_type} {$null_constraint} COMMENT {$escaped_comment} AFTER `{$after_column}`";
        
        $result = $wpdb->query( $sql );
        
        if ( $result === false ) {
            return new WP_Error( 'reorder_column_failed', __( 'Failed to reorder column', 'wpdm' ) );
        }
        
        return true;
    }
}
