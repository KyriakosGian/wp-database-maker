<?php
/**
 * Import/Export Handlers for WPDM_Admin
 * To be included in class-wpdm-admin.php
 */

/**
 * Handle CSV export
 */
function handle_export_data() {
    $slug = isset( $_POST['slug'] ) ? sanitize_key( $_POST['slug'] ) : '';
    
    if ( empty( $slug ) ) {
        wp_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
        exit;
    }
    
    check_admin_referer( 'wpdm_export_data_' . $slug );
    
    $include_system = isset( $_POST['include_system_fields'] );
    $export_pending = isset( $_POST['export_pending'] );
    
    // Get schema and data
    $schema = WPDM_DB::get_table_schema( $slug );
    
    // Build filters
    $filters = [];
    if ( ! $export_pending ) {
        $filters['status'] = 1; // Only approved
    }
    
    $rows = WPDM_CRUD::get_rows( $slug, $filters, 0, 999999 ); // Get all rows
    
    // Prepare headers
    $headers = [];
    foreach ( $schema as $field ) {
        $field_name = $field['name'];
        
        // Skip system fields if not included
        if ( ! $include_system && in_array( $field_name, ['id', 'created_at', 'status'] ) ) {
            continue;
        }
        
        $headers[] = $field_name;
    }
    
    // Generate filename
    $filename = $slug . '_export_' . date('Y-m-d_His') . '.csv';
    
    // Set headers for download
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    // Open output stream
    $output = fopen('php://output', 'w');
    
    // Add UTF-8 BOM for Excel compatibility
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // Write headers
    fputcsv($output, $headers);
    
    // Write rows
    foreach ( $rows as $row ) {
        $csv_row = [];
        foreach ( $headers as $header ) {
            $csv_row[] = isset( $row->$header ) ? $row->$header : '';
        }
        fputcsv($output, $csv_row);
    }
    
    fclose($output);
    exit;
}

/**
 * Handle CSV import
 */
function handle_import_data() {
    $slug = isset( $_POST['slug'] ) ? sanitize_key( $_POST['slug'] ) : '';
    
    if ( empty( $slug ) ) {
        wp_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
        exit;
    }
    
    check_admin_referer( 'wpdm_import_data_' . $slug );
    
    $duplicate_action = isset( $_POST['duplicate_action'] ) ? $_POST['duplicate_action'] : 'skip';
    $import_status = intval( $_POST['import_status'] ?? 1 );
    
    // Handle file upload
    if ( ! isset( $_FILES['import_file'] ) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK ) {
        wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=import_export&msg=upload_failed' ) );
        exit;
    }
    
    $file = $_FILES['import_file'];
    
    // Detect and convert encoding
    $content = file_get_contents( $file['tmp_name'] );
    $encoding = mb_detect_encoding( $content, ['UTF-8', 'ISO-8859-1', 'Windows-1252', 'Windows-1253'], true );
    
    if ( $encoding && $encoding !== 'UTF-8' ) {
        $content = mb_convert_encoding( $content, 'UTF-8', $encoding );
        file_put_contents( $file['tmp_name'], $content );
    }
    
    // Parse CSV
    $handle = fopen( $file['tmp_name'], 'r' );
    
    if ( ! $handle ) {
        wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=import_export&msg=file_error' ) );
        exit;
    }
    
    // Get headers
    $headers = fgetcsv( $handle );
    
    if ( ! $headers ) {
        fclose( $handle );
        wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=import_export&msg=invalid_csv' ) );
        exit;
    }
    
    // Get table schema for validation
    $schema = WPDM_DB::get_table_schema( $slug );
    
    // Initialize statistics
    $stats = [
        'total' => 0,
        'inserted' => 0,
        'updated' => 0,
        'skipped' => 0,
        'failed' => 0,
        'errors' => []
    ];
    
    global $wpdb;
    $table_name = WPDM_DB::get_table_name( $slug );
    
    // Start transaction
    $wpdb->query('START TRANSACTION');
    
    try {
        while ( ( $row = fgetcsv( $handle ) ) !== false ) {
            $stats['total']++;
            
            // Skip empty rows
            if ( empty( array_filter( $row ) ) ) {
                continue;
            }
            
            // Map CSV row to table fields
            $data = [];
            foreach ( $headers as $index => $header ) {
                if ( isset( $row[$index] ) ) {
                    $data[ $header ] = $row[$index];
                }
            }
            
            // Validate required fields
            $validation_error = $this->validate_import_row( $data, $schema );
            if ( $validation_error ) {
                $stats['failed']++;
                $stats['errors'][] = "Row {$stats['total']}: {$validation_error}";
                
                if ( $duplicate_action === 'fail' ) {
                    throw new Exception( $validation_error );
                }
                continue;
            }
            
            // Check for duplicates by ID
            $existing_id = null;
            if ( isset( $data['id'] ) && ! empty( $data['id'] ) ) {
                $existing = $wpdb->get_row( 
                    $wpdb->prepare( "SELECT id FROM `{$table_name}` WHERE id = %d", intval( $data['id'] ) )
                );
                if ( $existing ) {
                    $existing_id = $existing->id;
                }
            }
            
            if ( $existing_id ) {
                // Duplicate found
                if ( $duplicate_action === 'skip' ) {
                    $stats['skipped']++;
                    continue;
                } elseif ( $duplicate_action === 'update' ) {
                    // Remove id from data for update
                    unset( $data['id'] );
                    $result = WPDM_CRUD::update_row( $slug, $existing_id, $data );
                    if ( $result ) {
                        $stats['updated']++;
                    } else {
                        $stats['failed']++;
                        $stats['errors'][] = "Row {$stats['total']}: Update failed";
                    }
                } elseif ( $duplicate_action === 'fail' ) {
                    throw new Exception( "Duplicate record found at row {$stats['total']}" );
                }
            } else {
                // Insert new record
                unset( $data['id'] ); // Let database auto-increment
                $data['status'] = $import_status;
                
                $result = WPDM_CRUD::insert_row( $slug, $data );
                
                if ( $result ) {
                    $stats['inserted']++;
                } else {
                    $stats['failed']++;
                    $stats['errors'][] = "Row {$stats['total']}: Insert failed";
                }
            }
        }
        
        // Commit transaction
        $wpdb->query('COMMIT');
        
    } catch ( Exception $e ) {
        // Rollback on error
        $wpdb->query('ROLLBACK');
        $stats['errors'][] = 'Import cancelled: ' . $e->getMessage();
    }
    
    fclose( $handle );
    
    // Update last import time
    update_option( 'wpdm_last_import_' . $slug, current_time( 'mysql' ) );
    
    // Store stats in transient for display
    set_transient( 'wpdm_import_stats_' . $slug, $stats, 60 );
    
    // Redirect back to import/export tab
    wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=import_export' ) );
    exit;
}

/**
 * Validate import row against schema
 */
function validate_import_row( $data, $schema ) {
    foreach ( $schema as $field ) {
        $field_name = $field['name'];
        
        // Skip system fields
        if ( in_array( $field_name, ['id', 'created_at', 'status'] ) ) {
            continue;
        }
        
        $is_required = ! empty( $field['metadata']['is_required'] ) || 
                      ( isset( $field['null'] ) && $field['null'] === 'NO' );
        $label = $field['metadata']['label'] ?? $field_name;
        
        // Skip checkbox fields (0 is valid)
        $field_type = $field['metadata']['type'] ?? 'text';
        if ( $field_type === 'checkbox' ) {
            continue;
        }
        
        if ( $is_required && ( ! isset( $data[$field_name] ) || $data[$field_name] === '' ) ) {
            return "Required field '{$label}' is missing or empty";
        }
    }
    
    return null; // No errors
}
