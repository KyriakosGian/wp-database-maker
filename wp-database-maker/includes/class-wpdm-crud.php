<?php
/**
 * CRUD Operations Class
 * Handles data insertion, updates, deletion and retrieval
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WPDM_CRUD {
    
    /**
     * Get all rows from a table
     * 
     * @param string $slug Table slug
     * @param array $args Query arguments (search, limit, offset, orderby, order, status)
     * @return array Array of rows
     */
    public static function get_rows( $slug, $args = [] ) {
        global $wpdb;
        
        $table_name = WPDM_DB::get_table_name( $slug );
        
        $defaults = [
            'search' => '',
            'limit' => 10,
            'offset' => 0,
            'orderby' => 'created_at',
            'order' => 'DESC',
            'status' => 'all', // 'all', 0 (pending), or 1 (approved)
        ];
        
        $args = wp_parse_args( $args, $defaults );
        
        $sql = "SELECT *";
        $relevance_select = "";
        
        $where_clauses = [];
        
        // Add status filter
        if ( $args['status'] !== 'all' ) {
            $status_val = $args['status'] ? 1 : 0;
            $where_clauses[] = $wpdb->prepare( "status = %d", $status_val );
        }
        
        // Add search conditions
        if ( ! empty( $args['search'] ) ) {
            $schema = WPDM_DB::get_table_schema( $slug );
            $searchable_fields = [];
            
            foreach ( $schema as $column ) {
                if ( ! empty( $column['metadata']['is_searchable'] ) ) {
                    $searchable_fields[] = $column['name'];
                }
            }
            
            if ( ! empty( $searchable_fields ) ) {
                $terms = explode( ' ', $args['search'] );
                $terms = array_filter( $terms ); // Remove empty terms
                
                $relevance_parts = [];
                
                // For each term, ensure it exists in AT LEAST ONE of the searchable fields
                foreach ( $terms as $term ) {
                    $term_like = '%' . $wpdb->esc_like( $term ) . '%';
                    $term_clauses = [];
                    
                    foreach ( $searchable_fields as $field ) {
                        // FORCE utf8mb4_unicode_ci for Accent Insensitivity
                        // e.g. 'ά' matches 'α', 'A' matches 'a'
                        $term_clauses[] = $wpdb->prepare( "`{$field}` COLLATE utf8mb4_unicode_ci LIKE %s", $term_like );
                        
                        // Relevance scoring: +1 for each field match
                        $relevance_parts[] = $wpdb->prepare( "(CASE WHEN `{$field}` COLLATE utf8mb4_unicode_ci LIKE %s THEN 1 ELSE 0 END)", $term_like );
                    }
                    
                    // AND logic: This term MUST be found in at least one field
                    if ( ! empty( $term_clauses ) ) {
                        $where_clauses[] = '(' . implode( ' OR ', $term_clauses ) . ')';
                    }
                }
                
                if ( ! empty( $relevance_parts ) ) {
                    $relevance_select = ", (" . implode( ' + ', $relevance_parts ) . ") as relevance";
                }
            }
        }
        
        $sql .= $relevance_select . " FROM `{$table_name}`";
        
        if ( ! empty( $where_clauses ) ) {
            $sql .= " WHERE " . implode( ' AND ', $where_clauses );
        }
        
        // Add ORDER BY
        $allowed_columns = self::get_column_names( $slug );
        $orderby = in_array( $args['orderby'], $allowed_columns ) ? $args['orderby'] : 'created_at';
        $order = strtoupper( $args['order'] ) === 'ASC' ? 'ASC' : 'DESC';
        
        // If sorting by relevance
        if ( ! empty( $relevance_select ) && $orderby === 'created_at' ) {
            $sql .= " ORDER BY relevance DESC, created_at DESC";
        } else {
            $sql .= " ORDER BY `{$orderby}` {$order}";
        }
        
        $sql .= $wpdb->prepare( " LIMIT %d OFFSET %d", $args['limit'], $args['offset'] );
        
        return $wpdb->get_results( $sql, ARRAY_A );
    }
    
    /**
     * Get count of rows (for pagination)
     * 
     * @param string $slug Table slug
     * @param string $search Search term
     * @param int|string $status Status filter (0, 1, or 'all')
     * @return int Total row count
     */
    public static function get_row_count_filtered( $slug, $search = '', $status = 'all' ) {
        global $wpdb;
        
        $table_name = WPDM_DB::get_table_name( $slug );
        
        $sql = "SELECT COUNT(*) FROM `{$table_name}`";
        
        $where_clauses = [];
        
        // Add status filter
        if ( $status !== 'all' ) {
            $status_val = $status ? 1 : 0;
            $where_clauses[] = $wpdb->prepare( "status = %d", $status_val );
        }
        
        // Add search conditions
        if ( ! empty( $search ) ) {
            $schema = WPDM_DB::get_table_schema( $slug );
            $searchable_fields = [];
            
            foreach ( $schema as $column ) {
                if ( ! empty( $column['metadata']['is_searchable'] ) ) {
                    $searchable_fields[] = $column['name'];
                }
            }
            
            if ( ! empty( $searchable_fields ) ) {
                $terms = explode( ' ', $search );
                $terms = array_filter( $terms ); // Remove empty terms
                
                // For each term, ensure it exists in AT LEAST ONE of the searchable fields
                foreach ( $terms as $term ) {
                    $term_like = '%' . $wpdb->esc_like( $term ) . '%';
                    $term_clauses = [];
                    
                    foreach ( $searchable_fields as $field ) {
                        $term_clauses[] = $wpdb->prepare( "`{$field}` COLLATE utf8mb4_unicode_ci LIKE %s", $term_like );
                    }
                    
                    // AND logic: This term MUST be found in at least one field
                    if ( ! empty( $term_clauses ) ) {
                        $where_clauses[] = '(' . implode( ' OR ', $term_clauses ) . ')';
                    }
                }
            }
        }
        
        if ( ! empty( $where_clauses ) ) {
            $sql .= " WHERE " . implode( ' AND ', $where_clauses );
        }
        
        return (int) $wpdb->get_var( $sql );
    }
    
    /**
     * Get column names for a table
     * 
     * @param string $slug Table slug
     * @return array Column names
     */
    private static function get_column_names( $slug ) {
        $schema = WPDM_DB::get_table_schema( $slug );
        $columns = [];
        
        foreach ( $schema as $column ) {
            $columns[] = $column['name'];
        }
        
        return $columns;
    }
    
    /**
     * Get a single row by ID
     * 
     * @param string $slug Table slug
     * @param int $id Row ID
     * @return array|null Row data or null
     */
    public static function get_row( $slug, $id ) {
        global $wpdb;
        
        $table_name = WPDM_DB::get_table_name( $slug );
        
        return $wpdb->get_row( 
            $wpdb->prepare( "SELECT * FROM `{$table_name}` WHERE id = %d", $id ),
            ARRAY_A 
        );
    }
    
    /**
     * Insert a new row
     * 
     * @param string $slug Table slug
     * @param array $data Row data (column => value)
     * @return int|false Insert ID on success, false on failure
     */
    public static function insert_row( $slug, $data ) {
        global $wpdb;
        
        $table_name = WPDM_DB::get_table_name( $slug );
        
        // Validate data first
        $validation_result = self::validate_data( $slug, $data );
        if ( is_wp_error( $validation_result ) ) {
            return $validation_result;
        }
        
        // Sanitize data based on schema
        $sanitized_data = self::sanitize_data( $slug, $data );
        
        $result = $wpdb->insert( $table_name, $sanitized_data );
        
        if ( $result === false ) {
            return false;
        }
        
        return $wpdb->insert_id;
    }
    
    /**
     * Update an existing row
     * 
     * @param string $slug Table slug
     * @param int $id Row ID
     * @param array $data Row data (column => value)
     * @return bool True on success, false on failure
     */
    public static function update_row( $slug, $id, $data ) {
        global $wpdb;
        
        $table_name = WPDM_DB::get_table_name( $slug );
        
        // Validate data first
        $validation_result = self::validate_data( $slug, $data );
        if ( is_wp_error( $validation_result ) ) {
            return $validation_result;
        }
        
        // Sanitize data
        $sanitized_data = self::sanitize_data( $slug, $data );
        
        $result = $wpdb->update(
            $table_name,
            $sanitized_data,
            [ 'id' => intval( $id ) ]
        );
        
        return $result !== false;
    }
    
    /**
     * Delete a row
     * 
     * @param string $slug Table slug
     * @param int $id Row ID
     * @return bool True on success, false on failure
     */
    public static function delete_row( $slug, $id ) {
        global $wpdb;
        
        $table_name = WPDM_DB::get_table_name( $slug );
        
        $result = $wpdb->delete(
            $table_name,
            [ 'id' => intval( $id ) ]
        );
        
        return $result !== false;
    }
    
    /**
     * Validate data based on field types and validation rules from schema
     * 
     * @param string $slug Table slug
     * @param array $data Raw data
     * @return true|WP_Error True on success, WP_Error on validation failure
     */
    private static function validate_data( $slug, $data ) {
        $schema = WPDM_DB::get_table_schema( $slug );
        
        foreach ( $data as $key => $value ) {
            // Find column in schema
            $column = null;
            foreach ( $schema as $col ) {
                if ( $col['name'] === $key ) {
                    $column = $col;
                    break;
                }
            }
            
            if ( ! $column ) {
                continue; // Skip unknown columns
            }
            
            $metadata = $column['metadata'];
            $field_type = $metadata['type'] ?? 'text';
            $label = $metadata['label'] ?? $column['name'];
            $validation = $metadata['validation'] ?? [];
            
            // Skip validation for empty non-required fields
            $is_required = ! empty( $metadata['is_required'] ) || ( isset( $column['null'] ) && $column['null'] === 'NO' );
            if ( ! $is_required && empty( $value ) ) {
                continue;
            }
            
            // Email validation
            if ( $field_type === 'email' && ! empty( $value ) ) {
                $email = sanitize_email( $value );
                if ( ! is_email( $email ) ) {
                    return new WP_Error(
                        'validation_error',
                        sprintf( __( 'Field "%s": Please enter a valid email address.', 'wpdm' ), $label )
                    );
                }
            }
            
            // URL validation
            if ( ( $field_type === 'url' || $field_type === 'photo' ) && ! empty( $value ) ) {
                if ( ! filter_var( $value, FILTER_VALIDATE_URL ) ) {
                    return new WP_Error(
                        'validation_error',
                        sprintf( __( 'Field "%s": Please enter a valid URL (e.g., https://example.com).', 'wpdm' ), $label )
                    );
                }
            }
            
            // Text/Textarea length validation
            if ( in_array( $field_type, [ 'text', 'textarea' ] ) && ! empty( $value ) ) {
                $length = mb_strlen( $value );
                
                if ( isset( $validation['min_length'] ) && $length < intval( $validation['min_length'] ) ) {
                    return new WP_Error(
                        'validation_error',
                        sprintf(
                            __( 'Field "%s": Minimum length is %d characters (you entered %d).', 'wpdm' ),
                            $label,
                            intval( $validation['min_length'] ),
                            $length
                        )
                    );
                }
                
                if ( isset( $validation['max_length'] ) && $length > intval( $validation['max_length'] ) ) {
                    return new WP_Error(
                        'validation_error',
                        sprintf(
                            __( 'Field "%s": Maximum length is %d characters (you entered %d).', 'wpdm' ),
                            $label,
                            intval( $validation['max_length'] ),
                            $length
                        )
                    );
                }
            }
            
            // Number/Integer range validation
            if ( in_array( $field_type, [ 'number', 'integer' ] ) && $value !== '' && $value !== null ) {
                $numeric_value = $field_type === 'integer' ? intval( $value ) : floatval( $value );
                
                if ( isset( $validation['min_value'] ) && $numeric_value < floatval( $validation['min_value'] ) ) {
                    return new WP_Error(
                        'validation_error',
                        sprintf(
                            __( 'Field "%s": Minimum value is %s (you entered %s).', 'wpdm' ),
                            $label,
                            $validation['min_value'],
                            $numeric_value
                        )
                    );
                }
                
                if ( isset( $validation['max_value'] ) && $numeric_value > floatval( $validation['max_value'] ) ) {
                    return new WP_Error(
                        'validation_error',
                        sprintf(
                            __( 'Field "%s": Maximum value is %s (you entered %s).', 'wpdm' ),
                            $label,
                            $validation['max_value'],
                            $numeric_value
                        )
                    );
                }
            }
            
            // Pattern validation (regex)
            if ( $field_type === 'text' && ! empty( $value ) && ! empty( $validation['pattern'] ) ) {
                $pattern = $validation['pattern'];
                
                // Ensure pattern has delimiters
                if ( substr( $pattern, 0, 1 ) !== '/' ) {
                    $pattern = '/' . $pattern . '/';
                }
                
                if ( ! preg_match( $pattern, $value ) ) {
                    $error_message = ! empty( $validation['pattern_message'] )
                        ? $validation['pattern_message']
                        : __( 'Invalid format.', 'wpdm' );
                    
                    return new WP_Error(
                        'validation_error',
                        sprintf( __( 'Field "%s": %s', 'wpdm' ), $label, $error_message )
                    );
                }
            }
        }
        
        return true;
    }
    
    /**
     * Sanitize data based on field types from schema
     * 
     * @param string $slug Table slug
     * @param array $data Raw data
     * @return array Sanitized data
     */
    private static function sanitize_data( $slug, $data ) {
        $schema = WPDM_DB::get_table_schema( $slug );
        $sanitized = [];
        
        // Initialize all checkbox fields to 0 (unchecked state)
        // This handles unchecked boxes that don't appear in POST data
        foreach ( $schema as $column ) {
            // Skip system fields
            if ( in_array( $column['name'], [ 'id', 'status', 'created_at', 'styles' ] ) ) {
                continue;
            }
            
            if ( isset( $column['metadata']['type'] ) && $column['metadata']['type'] === 'checkbox' ) {
                $sanitized[ $column['name'] ] = 0;
            }
        }
        
        foreach ( $data as $key => $value ) {
            // Find column in schema
            $column = null;
            foreach ( $schema as $col ) {
                if ( $col['name'] === $key ) {
                    $column = $col;
                    break;
                }
            }
            
            if ( ! $column ) {
                continue; // Skip unknown columns
            }
            
            // Sanitize based on type
            $field_type = $column['metadata']['type'] ?? 'text';
            
            switch ( $field_type ) {
                case 'number':
                    $sanitized[ $key ] = is_numeric( $value ) ? floatval( $value ) : null;
                    break;
                    
                case 'integer':
                    $sanitized[ $key ] = is_numeric( $value ) ? intval( $value ) : null;
                    break;
                    
                case 'checkbox':
                    $sanitized[ $key ] = ! empty( $value ) ? 1 : 0;
                    break;
                    
                case 'email':
                    $email = sanitize_email( $value );
                    $sanitized[ $key ] = is_email( $email ) ? $email : '';
                    break;
                    
                case 'url':
                case 'photo':
                    $sanitized[ $key ] = esc_url_raw( $value );
                    break;
                    
                case 'icon':
                    // Allow only alphanumeric, dash, and space for icon classes
                    $sanitized[ $key ] = preg_replace( '/[^a-zA-Z0-9\s\-]/', '', $value );
                    break;
                    
                case 'dropdown':
                    // Validate against allowed options
                    $options = $column['metadata']['options'] ?? [];
                    $clean_value = sanitize_text_field( $value );
                    $sanitized[ $key ] = in_array( $clean_value, $options, true ) ? $clean_value : '';
                    break;
                    
                case 'date':
                    $sanitized[ $key ] = sanitize_text_field( $value );
                    break;
                    
                case 'textarea':
                    $sanitized[ $key ] = sanitize_textarea_field( $value );
                    break;
                    
                case 'text':
                default:
                    $sanitized[ $key ] = sanitize_text_field( $value );
                    break;
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Update status of a row
     * 
     * @param string $slug Table slug
     * @param int $id Row ID
     * @param int $status New status (0=pending, 1=approved)
     * @return bool True on success
     */
    public static function update_status( $slug, $id, $status ) {
        global $wpdb;
        
        $table_name = WPDM_DB::get_table_name( $slug );
        
        // Ensure boolean value
        $status = $status ? 1 : 0;
        
        $result = $wpdb->update(
            $table_name,
            [ 'status' => $status ],
            [ 'id' => intval( $id ) ]
        );
        
        return $result !== false;
    }
    
    /**
     * Get rows filtered by status
     * 
     * @param string $slug Table slug
     * @param int|string $status Status filter (0=pending, 1=approved, 'all'=all)
     * @param array $args Additional query arguments
     * @return array Array of rows
     */
    public static function get_rows_by_status( $slug, $status = 1, $args = [] ) {
        global $wpdb;
        
        $table_name = WPDM_DB::get_table_name( $slug );
        
        $defaults = [
            'limit' => 100,
            'offset' => 0,
            'orderby' => 'created_at',
            'order' => 'DESC',
        ];
        
        $args = wp_parse_args( $args, $defaults );
        
        $sql = "SELECT * FROM `{$table_name}`";
        
        // Add status filter
        if ( $status !== 'all' ) {
            $status_val = $status ? 1 : 0;
            $sql .= $wpdb->prepare( " WHERE status = %d", $status_val );
        }
        
        // Add ORDER BY
        $allowed_columns = self::get_column_names( $slug );
        $orderby = in_array( $args['orderby'], $allowed_columns ) ? $args['orderby'] : 'created_at';
        $order = strtoupper( $args['order'] ) === 'ASC' ? 'ASC' : 'DESC';
        
        $sql .= " ORDER BY `{$orderby}` {$order}";
        $sql .= $wpdb->prepare( " LIMIT %d OFFSET %d", $args['limit'], $args['offset'] );
        
        return $wpdb->get_results( $sql, ARRAY_A );
    }
}
