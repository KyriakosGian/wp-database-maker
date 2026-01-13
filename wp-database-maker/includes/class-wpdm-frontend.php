<?php
/**
 * Frontend Class
 * Handles shortcode rendering, search, and frontend editing
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WPDM_Frontend {
    
    public function __construct() {
        add_shortcode( 'database_maker', [ $this, 'render_shortcode' ] );
        add_shortcode( 'database_maker_form', [ $this, 'render_form_shortcode' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
        add_action( 'init', [ $this, 'handle_frontend_actions' ] );
    }
    
    /**
     * Enqueue frontend scripts and styles
     */
    public function enqueue_scripts() {
        wp_enqueue_script(
            'wpdm-frontend',
            plugin_dir_url( dirname( __FILE__ ) ) . 'assets/frontend.js',
            [],
            WPDM_VERSION,
            true
        );
        wp_enqueue_style( 
            'wpdm-frontend', 
            WPDM_PLUGIN_URL . 'assets/frontend.css', 
            [], 
            WPDM_VERSION 
        );
        
        // Add custom styles for tables
        add_action( 'wp_head', [ $this, 'output_custom_styles' ] );
    }
    
    /**
     * Output custom styles for tables
     */
    public function output_custom_styles() {
        $tables = WPDM_DB::get_all_tables();
        
        if ( empty( $tables ) ) {
            return;
        }
        
        echo '<style id="wpdm-custom-styles">';
        foreach ( $tables as $table ) {
            echo WPDM_Styles::generate_css( $table['slug'] );
        }
        echo '</style>';
    }
    
    /**
     * Handle frontend form submissions (edit)
     */
    public function handle_frontend_actions() {
        // Handle frontend edit (admin only)
        if ( isset( $_POST['wpdm_frontend_edit'] ) && current_user_can( 'manage_options' ) ) {
            $this->handle_frontend_edit();
        }
        
        // Handle status toggle
        if ( isset( $_GET['wpdm_action'] ) && $_GET['wpdm_action'] === 'toggle_status' && isset( $_GET['wpdm_id'] ) ) {
            $this->handle_status_toggle();
        }
        
        // Handle frontend form submission (public)
        if ( isset( $_POST['wpdm_frontend_submit'] ) ) {
            $this->handle_frontend_submission();
        }
    }
    
    /**
     * Handle frontend edit submission
     */
    private function handle_frontend_edit() {
        check_admin_referer( 'wpdm_frontend_edit' );
        
        $slug = isset( $_POST['table_slug'] ) ? sanitize_key( $_POST['table_slug'] ) : '';
        $row_id = isset( $_POST['row_id'] ) ? intval( $_POST['row_id'] ) : 0;
        $data = isset( $_POST['row_data'] ) ? $_POST['row_data'] : [];
        
        if ( empty( $slug ) || $row_id === 0 ) {
            return;
        }
        
        // Validate required fields
        $schema = WPDM_DB::get_table_schema( $slug );
        foreach ( $schema as $column ) {
            // Skip system fields
            if ( in_array( $column['name'], [ 'id', 'status', 'created_at' ] ) ) {
                continue;
            }
            
            $metadata = $column['metadata'];
            $is_required = ! empty( $metadata['is_required'] ) || ( isset( $column['null'] ) && $column['null'] === 'NO' );
            
            // Skip checkbox fields (0 is valid not checked)
            if ( isset( $metadata['type'] ) && $metadata['type'] === 'checkbox' ) {
                continue;
            }

            if ( $is_required && empty( $data[ $column['name'] ] ) ) {
                // Determine label
                $label = $metadata['label'] ?? $column['name'];
                
                // Add error query arg and redirect
                $redirect_url = remove_query_arg( [ 
                    'wpdm_msg', 
                    'wpdm_error',
                    'wpdm_action',
                    'wpdm_nonce'
                ] );
                
                $redirect_url = add_query_arg( [
                    'wpdm_error' => urlencode( sprintf( __( 'The field "%s" is required.', 'wpdm' ), $label ) ),
                    'wpdm_table' => $slug,
                    'wpdm_edit' => $row_id // Keep them in edit mode
                ], $redirect_url );
                
                wp_redirect( $redirect_url );
                exit;
            }
        }
        
        WPDM_CRUD::update_row( $slug, $row_id, $data );
        
        // Redirect back using a clean URL
        // We persist ONLY the current table's context
        $redirect_url = remove_query_arg( [ 
            'wpdm_edit', 
            'wpdm_msg', 
            'wpdm_error', 
            'wpdm_action', 
            'wpdm_nonce', 
            'wpdm_id',
            'row_data' // Post data clutter
        ] );
        
        // Add success message
        $redirect_url = add_query_arg( [
            'wpdm_msg' => 'updated',
            'wpdm_table' => $slug // Ensure we keep focus on this table
        ], $redirect_url );
        
        wp_redirect( $redirect_url );
        exit;
    }
    
    /**
     * Handle status toggle action
     */
    private function handle_status_toggle() {
        global $wpdb;
        
        $row_id = isset( $_GET['wpdm_id'] ) ? intval( $_GET['wpdm_id'] ) : 0;
        
        if ( ! $row_id ) {
            return;
        }
        
        check_admin_referer( 'wpdm_toggle_status_' . $row_id, 'wpdm_nonce' );
        
        // Get table slug from current URL
        $slug = isset( $_GET['wpdm_table'] ) ? sanitize_key( $_GET['wpdm_table'] ) : '';
        
        if ( empty( $slug ) ) {
            return;
        }
        
        $table_name = WPDM_DB::get_table_name( $slug );
        
        // Get current row to check status
        $row = $wpdb->get_row( 
            $wpdb->prepare( "SELECT status FROM `{$table_name}` WHERE id = %d", $row_id ),
            ARRAY_A
        );
        
        if ( ! $row ) {
            return;
        }
        
        // Toggle status: 1 -> 0, 0 -> 1
        $new_status = empty( $row['status'] ) || $row['status'] == 0 ? 1 : 0;
        
        // Direct SQL update ONLY the status field to avoid affecting other checkboxes
        $wpdb->update(
            $table_name,
            [ 'status' => $new_status ],
            [ 'id' => $row_id ],
            [ '%d' ],
            [ '%d' ]
        );
        
        // Redirect back to table (clean URL)
        $current_url = ( is_ssl() ? 'https://' : 'http://' ) . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
        $redirect_url = remove_query_arg( [ 'wpdm_action', 'wpdm_id', 'wpdm_nonce' ], $current_url );
        
        wp_redirect( $redirect_url );
        exit;
    }
    
    /**
     * Render the shortcode
     * 
     * @param array $atts Shortcode attributes
     * @return string HTML output
     */
    public function render_shortcode( $atts ) {
        $atts = shortcode_atts( [
            'table' => '',
        ], $atts );
        
        $slug = sanitize_key( $atts['table'] );
        
        if ( empty( $slug ) ) {
            return '<p>' . __( 'Please specify the table name.', 'wpdm' ) . '</p>';
        }
        
        $schema = WPDM_DB::get_table_schema( $slug );
        
        if ( ! $schema ) {
            return '<p>' . __( 'Table not found.', 'wpdm' ) . '</p>';
        }
        
        // Check if we're editing (admin only)
        // Check if we're editing (admin only) - AND ensure it's for THIS table
        $edit_id = isset( $_GET['wpdm_edit'] ) ? intval( $_GET['wpdm_edit'] ) : 0;
        $edit_table = isset( $_GET['wpdm_table'] ) ? sanitize_key( $_GET['wpdm_table'] ) : '';
        
        if ( $edit_id > 0 && $edit_table === $slug && current_user_can( 'manage_options' ) ) {
            return $this->render_edit_form( $slug, $edit_id, $schema );
        }
        
        // Get displayable and searchable fields
        $displayable_fields = [];
        $searchable_fields = [];
        
        foreach ( $schema as $column ) {
            if ( in_array( $column['name'], [ 'id', 'created_at' ] ) ) {
                continue;
            }
            
            if ( ! empty( $column['metadata']['is_displayable'] ) ) {
                $displayable_fields[] = $column;
            }
            
            if ( ! empty( $column['metadata']['is_searchable'] ) ) {
                $searchable_fields[] = $column;
            }
        }
        
        // Check if this table is the "active" one (interacting via GET params)
        $is_active_table = isset( $_GET['wpdm_table'] ) && $_GET['wpdm_table'] === $slug;
        
        // Get search query (only if active)
        $search = $is_active_table && isset( $_GET['wpdm_search'] ) ? sanitize_text_field( $_GET['wpdm_search'] ) : '';
        
        // Get pagination (only if active)
        $paged = $is_active_table && isset( $_GET['wpdm_paged'] ) ? max( 1, intval( $_GET['wpdm_paged'] ) ) : 1;
        $per_page = 10;
        
        // Get sorting (only if active)
        $orderby = $is_active_table && isset( $_GET['wpdm_orderby'] ) ? sanitize_key( $_GET['wpdm_orderby'] ) : 'created_at';
        $order = $is_active_table && isset( $_GET['wpdm_order'] ) && $_GET['wpdm_order'] === 'ASC' ? 'ASC' : 'DESC';
        
        // Get rows with filters
        $status_filter = current_user_can( 'manage_options' ) ? 'all' : 1;  // Admin sees all, others see only approved
        
        $args = [
            'status' => $status_filter,
            'search' => $search,
            'orderby' => $orderby,
            'order' => $order,
            'limit' => $per_page,
            'offset' => ( $paged - 1 ) * $per_page,
        ];
        
        $rows = WPDM_CRUD::get_rows( $slug, $args );
        $total = WPDM_CRUD::get_row_count_filtered( $slug, $search, $status_filter );
        
        // Define variables for view
        $total_items = $total;
        $offset = $args['offset'];
        
        $total_pages = ceil( $total / $per_page );
        
        ob_start();
        ?>
        <div class="wpdm-frontend-wrapper wpdm-table-wrapper wpdm-wrapper-<?php echo esc_attr( $slug ); ?>">
            
            <?php if ( $is_active_table && isset( $_GET['wpdm_msg'] ) && $_GET['wpdm_msg'] === 'updated' ) : ?>
                <div class="wpdm-message wpdm-success">
                    <?php _e( 'Record updated successfully!', 'wpdm' ); ?>
                </div>
            <?php endif; ?>
            
            <?php if ( ! empty( $searchable_fields ) ) : ?>
                <div class="wpdm-search-form">
                    <form method="get" action="">
                        <?php
                        // Preserve existing GET parameters, excluding ephemeral ones
                        $exclude_params = [
                            'wpdm_search',
                            'wpdm_table',
                            'wpdm_msg',
                            'wpdm_error',
                            'wpdm_action',
                            'wpdm_edit',
                            'wpdm_nonce',
                            'wpdm_id',
                            'wpdm_paged' // Reset pagination on new search
                        ];
                        
                        foreach ( $_GET as $key => $value ) {
                            if ( ! in_array( $key, $exclude_params ) ) {
                                echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" />';
                            }
                        }
                        ?>
                        <input type="hidden" name="wpdm_table" value="<?php echo esc_attr( $slug ); ?>" />
                        <input type="text" 
                               name="wpdm_search" 
                               value="<?php echo esc_attr( $search ); ?>" 
                               placeholder="<?php esc_attr_e( 'Search...', 'wpdm' ); ?>" />
                        <button type="submit" class="wpdm-search-button">
                            <?php _e( 'Search', 'wpdm' ); ?>
                        </button>
                        <?php if ( ! empty( $search ) ) : ?>
                            <a href="<?php echo esc_url( remove_query_arg( [ 'wpdm_search', 'wpdm_table' ] ) ); ?>" class="wpdm-clear-search">
                                <?php _e( 'Clear', 'wpdm' ); ?>
                            </a>
                        <?php endif; ?>
                    </form>
                </div>
            <?php endif; ?>
            
            <?php if ( empty( $rows ) ) : ?>
                <p class="wpdm-no-results">
                    <?php 
                    if ( ! empty( $search ) ) {
                        _e( 'No results found for your search.', 'wpdm' );
                    } else {
                        _e( 'No records found.', 'wpdm' );
                    }
                    ?>
                </p>
            <?php else : ?>
                <div class="wpdm-table-responsive">
                    <table class="wpdm-frontend-table wpdm-table-<?php echo esc_attr( $slug ); ?>">
                        <thead>
                            <tr>
                                <?php foreach ( $displayable_fields as $field ) : ?>
                                    <?php
                                    $is_current = ( $orderby === $field['name'] );
                                    $next_order = ( $is_current && $order === 'ASC' ) ? 'DESC' : 'ASC';
                                    $sort_url = add_query_arg( [
                                        'wpdm_orderby' => $field['name'],
                                        'wpdm_order' => $next_order,
                                        'wpdm_paged' => 1, // Reset to page 1 on sort
                                        'wpdm_table' => $slug,
                                    ] );
                                    $sort_indicator = '';
                                    if ( $is_current ) {
                                        $sort_indicator = $order === 'ASC' ? ' ▲' : ' ▼';
                                    }
                                    ?>
                                    <th class="wpdm-sortable <?php echo $is_current ? 'wpdm-sorted' : ''; ?> wpdm-resizable">
                                        <a href="<?php echo esc_url( $sort_url ); ?>">
                                            <?php echo esc_html( $field['metadata']['label'] ?? $field['name'] ); ?>
                                            <?php echo $sort_indicator; ?>
                                        </a>
                                        <div class="wpdm-resize-handle"></div>
                                    </th>
                                <?php endforeach; ?>
                                <?php if ( current_user_can( 'manage_options' ) ) : ?>
                                    <th class="wpdm-actions-col"><?php _e( 'Actions', 'wpdm' ); ?></th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $rows as $row ) : ?>
                                <tr>
                                    <?php foreach ( $displayable_fields as $field ) : ?>
                                        <td data-label="<?php echo esc_attr( $field['metadata']['label'] ?? $field['name'] ); ?>">
                                            <?php 
                                            $value = $row[ $field['name'] ] ?? '';
                                            $field_type = $field['metadata']['type'] ?? 'text';
                                            
                                            // Format based on type
                                            if ( $field_type === 'image' && ! empty( $value ) ) {
                                                // Display image thumbnail with lightbox trigger
                                                echo '<a href="' . esc_url( $value ) . '" class="wpdm-image-lightbox" data-lightbox="true">';
                                                echo '<img src="' . esc_url( $value ) . '" alt="' . esc_attr( $field_label ) . '" style="max-width: 50px; max-height: 50px; display: block; cursor: pointer; border-radius: 4px;" />';
                                                echo '</a>';
                                            } elseif ( $field_type === 'checkbox' ) {
                                                // Display checkbox for boolean fields
                                                $checked = ! empty( $value ) && $value == 1;
                                                echo $checked ? '✓' : '✗';
                                            } elseif ( $field_type === 'date' && ! empty( $value ) ) {
                                                $value = date_i18n( get_option( 'date_format' ), strtotime( $value ) );
                                                echo esc_html( $value );
                                            } else {
                                                echo esc_html( $value );
                                            }
                                            ?>
                                        </td>
                                    <?php endforeach; ?>
                                    <?php if ( current_user_can( 'manage_options' ) ) : ?>
                                        <td class="wpdm-actions-col" data-label="<?php _e( 'Actions', 'wpdm' ); ?>">
                                            <?php
                                            $is_approved = ! empty( $row['status'] ) && $row['status'] == 1;
                                            $status_url = add_query_arg( [
                                                'wpdm_table' => $slug,
                                                'wpdm_action' => 'toggle_status',
                                                'wpdm_id' => $row['id'],
                                                'wpdm_nonce' => wp_create_nonce( 'wpdm_toggle_status_' . $row['id'] )
                                            ] );
                                            $edit_url = add_query_arg( [
                                                'wpdm_edit' => $row['id'],
                                                'wpdm_table' => $slug
                                            ] );
                                            ?>
                                            
                                            <!-- Status Toggle Button -->
                                            <a href="<?php echo esc_url( $status_url ); ?>" 
                                               class="wpdm-status-toggle" 
                                               title="<?php echo $is_approved ? __( 'Hide', 'wpdm' ) : __( 'Approve', 'wpdm' ); ?>"
                                               style="display: inline-block; padding: 4px 8px; margin: 0 2px; border-radius: 3px; text-decoration: none; font-size: 14px; border: 1px solid; background: <?php echo $is_approved ? '#d4edda' : '#fff3cd'; ?>; border-color: <?php echo $is_approved ? '#28a745' : '#ffc107'; ?>; color: <?php echo $is_approved ? '#155724' : '#856404'; ?>;">
                                                <?php echo $is_approved ? '👁️' : '⏳'; ?>
                                            </a>
                                            
                                            <!-- Edit Button -->
                                            <a href="<?php echo esc_url( $edit_url ); ?>" 
                                               class="wpdm-edit-button"
                                               title="<?php _e( 'Edit', 'wpdm' ); ?>"
                                               style="display: inline-block; padding: 4px 8px; margin: 0 2px; border-radius: 3px; text-decoration: none; font-size: 14px; border: 1px solid #007bff; background: #e7f3ff; color: #004085;">
                                                ✏️
                                            </a>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <?php if ( $total_pages > 1 ) : ?>
                    <div class="wpdm-pagination">
                        <form method="get" style="display: inline;">
                            <?php
                            // Preserve existing query parameters
                            foreach ( $_GET as $key => $value ) {
                                if ( $key !== 'wpdm_paged' ) {
                                    echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" />';
                                }
                            }
                            
                            $range = 2; // Show 2 pages on each side of current
                            
                            // First Page Button
                            if ( $paged > 1 ) {
                                echo '<button type="submit" name="wpdm_paged" value="1" class="page-numbers" title="' . __( 'First Page', 'wpdm' ) . '">«</button>';
                            }
                            
                            // Previous button
                            if ( $paged > 1 ) {
                                echo '<button type="submit" name="wpdm_paged" value="' . ( $paged - 1 ) . '" class="prev page-numbers" title="' . __( 'Previous Page', 'wpdm' ) . '">‹</button>';
                            } else {
                                echo '<button type="button" class="prev page-numbers disabled" disabled>‹</button>';
                            }
                            
                            // Page numbers with smart ellipsis
                            $start = max( 1, $paged - $range );
                            $end = min( $total_pages, $paged + $range );
                            
                            // Show first page + ellipsis if needed
                            if ( $start > 1 ) {
                                echo '<button type="submit" name="wpdm_paged" value="1" class="page-numbers">1</button>';
                                
                                if ( $start > 2 ) {
                                    echo '<span class="page-numbers dots">…</span>';
                                }
                            }
                            
                            // Page numbers in range
                            for ( $i = $start; $i <= $end; $i++ ) {
                                if ( $i === $paged ) {
                                    echo '<button type="button" class="page-numbers current" disabled>' . $i . '</button>';
                                } else {
                                    echo '<button type="submit" name="wpdm_paged" value="' . $i . '" class="page-numbers">' . $i . '</button>';
                                }
                            }
                            
                            // Show ellipsis + last page if needed
                            if ( $end < $total_pages ) {
                                if ( $end < $total_pages - 1 ) {
                                    echo '<span class="page-numbers dots">…</span>';
                                }
                                
                                echo '<button type="submit" name="wpdm_paged" value="' . $total_pages . '" class="page-numbers">' . $total_pages . '</button>';
                            }
                            
                            // Next button
                            if ( $paged < $total_pages ) {
                                echo '<button type="submit" name="wpdm_paged" value="' . ( $paged + 1 ) . '" class="next page-numbers" title="' . __( 'Next Page', 'wpdm' ) . '">›</button>';
                            } else {
                                echo '<button type="button" class="next page-numbers disabled" disabled>›</button>';
                            }
                            
                            // Last Page Button
                            if ( $paged < $total_pages ) {
                                echo '<button type="submit" name="wpdm_paged" value="' . $total_pages . '" class="page-numbers" title="' . __( 'Last Page', 'wpdm' ) . '">»</button>';
                            }
                            ?>
                        </form>
                    </div>
                    <p class="wpdm-pagination-info">
                        <?php
                        printf(
                            __( 'Showing %1$d-%2$d of %3$d total', 'wpdm' ),
                            ( $offset + 1 ),
                            min( $offset + $per_page, $total_items ),
                            $total_items
                        );
                        ?>
                    </p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Render frontend edit form (admin only)
     * 
     * @param string $slug Table slug
     * @param int $row_id Row ID
     * @param array $schema Table schema
     * @return string HTML output
     */
    private function render_edit_form( $slug, $row_id, $schema ) {
        $row_data = WPDM_CRUD::get_row( $slug, $row_id );
        
        if ( ! $row_data ) {
            return '<p>' . __( 'Record not found.', 'wpdm' ) . '</p>';
        }
        
        ob_start();
        ?>
        <div class="wpdm-frontend-edit">
            <h3><?php _e( 'Edit Record', 'wpdm' ); ?></h3>
            
            <?php if ( isset( $_GET['wpdm_error'] ) ) : ?>
                <div class="wpdm-error-message" style="background: #f8d7da; color: #721c24; padding: 10px; border: 1px solid #f5c6cb; border-radius: 4px; margin-bottom: 20px;">
                    <?php echo esc_html( urldecode( $_GET['wpdm_error'] ) ); ?>
                </div>
            <?php endif; ?>
            
            <?php if ( isset( $_GET['wpdm_msg'] ) && $_GET['wpdm_msg'] === 'updated' ) : ?>
                <div class="wpdm-success-message" style="background: #d4edda; color: #155724; padding: 10px; border: 1px solid #c3e6cb; border-radius: 4px; margin-bottom: 20px;">
                    <?php _e( 'Record updated successfully.', 'wpdm' ); ?>
                </div>
            <?php endif; ?>
            
            <form method="post" action="">
                <?php wp_nonce_field( 'wpdm_frontend_edit' ); ?>
                <input type="hidden" name="table_slug" value="<?php echo esc_attr( $slug ); ?>" />
                <input type="hidden" name="row_id" value="<?php echo esc_attr( $row_id ); ?>" />
                
                <table class="wpdm-edit-table">
                    <?php foreach ( $schema as $column ) : ?>
                        <?php
                        // Skip system fields
                        if ( in_array( $column['name'], [ 'id', 'status', 'created_at' ] ) ) {
                            continue;
                        }
                        
                        $metadata = $column['metadata'];
                        $label = $metadata['label'] ?? $column['name'];
                        $type = $metadata['type'] ?? 'text';
                        $value = $row_data[ $column['name'] ] ?? '';
                        
                        // Check if required (from metadata or schema)
                        $is_required = ! empty( $metadata['is_required'] ) || ( isset( $column['null'] ) && $column['null'] === 'NO' );
                        $required_attr = $is_required ? 'required' : '';
                        $required_indicator = $is_required ? ' <span class="wpdm-required">*</span>' : '';
                        ?>
                        <tr>
                            <th>
                                <label for="field_<?php echo esc_attr( $column['name'] ); ?>">
                                    <?php echo esc_html( $label ) . $required_indicator; ?>
                                </label>
                            </th>
                            <td>
                                <?php if ( $type === 'dropdown' ) : ?>
                                    <select name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                            id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                            <?php echo $required_attr; ?>>
                                        <option value="">-- <?php _e( 'Select', 'wpdm' ); ?> --</option>
                                        <?php if ( ! empty( $metadata['options'] ) ) : ?>
                                            <?php foreach ( $metadata['options'] as $option ) : ?>
                                                <option value="<?php echo esc_attr( $option ); ?>" 
                                                        <?php selected( $value, $option ); ?>>
                                                    <?php echo esc_html( $option ); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </select>
                                    
                                <?php elseif ( $type === 'checkbox' ) : ?>
                                    <input type="checkbox" 
                                           name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                           id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                           value="1"
                                           <?php checked( $value, 1 ); ?> />
                                    
                                <?php elseif ( $type === 'textarea' ) : ?>
                                    <textarea name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                              id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                              rows="5"
                                              <?php echo $required_attr; ?>><?php echo esc_textarea( $value ); ?></textarea>
                                <?php elseif ( $type === 'date' ) : ?>
                                    <input type="date" 
                                           name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                           id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                           value="<?php echo esc_attr( $value ); ?>" 
                                           <?php echo $required_attr; ?> />
                                <?php elseif ( $type === 'number' ) : ?>
                                    <input type="number" 
                                           step="0.01"
                                           name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                           id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                           value="<?php echo esc_attr( $value ); ?>" 
                                           <?php echo $required_attr; ?> />
                                <?php elseif ( $type === 'integer' ) : ?>
                                    <input type="number" 
                                           step="1"
                                           name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                           id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                           value="<?php echo esc_attr( $value ); ?>" 
                                           <?php echo $required_attr; ?> />
                                <?php elseif ( $type === 'email' ) : ?>
                                    <input type="email" 
                                           name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                           id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                           value="<?php echo esc_attr( $value ); ?>" 
                                           <?php echo $required_attr; ?> />
                                <?php elseif ( $type === 'url' || $type === 'photo' ) : ?>
                                    <input type="url" 
                                           name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                           id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                           value="<?php echo esc_attr( $value ); ?>"
                                           placeholder="https://"
                                           <?php echo $required_attr; ?> />
                                <?php else : ?>
                                    <input type="text" 
                                           name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                           id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                           value="<?php echo esc_attr( $value ); ?>" 
                                           <?php echo $required_attr; ?> />
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
                
                <p>
                    <button type="submit" name="wpdm_frontend_edit" class="wpdm-save-button">
                        <?php _e( 'Save', 'wpdm' ); ?>
                    </button>
                    <a href="<?php echo esc_url( remove_query_arg( 'wpdm_edit' ) ); ?>" class="wpdm-cancel-button">
                        <?php _e( 'Cancel', 'wpdm' ); ?>
                    </a>
                </p>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Handle frontend form submission
     */
    private function handle_frontend_submission() {
        check_admin_referer( 'wpdm_frontend_submit' );
        
        // Rate limiting - prevent spam
        $ip = $this->get_user_ip();
        $rate_key = 'wpdm_rate_limit_' . md5( $ip );
        $submissions = get_transient( $rate_key );
        
        // Allow max 5 submissions per 15 minutes per IP
        $max_submissions = 5;
        $time_window = 15 * MINUTE_IN_SECONDS;
        
        if ( false === $submissions ) {
            // First submission from this IP
            set_transient( $rate_key, 1, $time_window );
        } else {
            if ( $submissions >= $max_submissions ) {
                // Rate limit exceeded - redirect back to current page
                $current_url = ( is_ssl() ? 'https://' : 'http://' ) . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
                
                wp_redirect( add_query_arg( 
                    [ 
                        'wpdm_msg' => 'rate_limit',
                        'wpdm_table' => sanitize_key( $_POST['table_slug'] ?? '' )
                    ], 
                    remove_query_arg( [ 'wpdm_msg', 'wpdm_table' ], $current_url )
                ) );
                exit;
            }
            // Increment counter
            set_transient( $rate_key, $submissions + 1, $time_window );
        }
        
        $slug = isset( $_POST['table_slug'] ) ? sanitize_key( $_POST['table_slug'] ) : '';
        $data = isset( $_POST['form_data'] ) ? $_POST['form_data'] : [];
        
        if ( empty( $slug ) ) {
            return;
        }
        
        // Add data with pending status (0)
        $data['status'] = 0;
        
        $result = WPDM_CRUD::insert_row( $slug, $data );
        
        // Get current page URL for redirect
        $current_url = ( is_ssl() ? 'https://' : 'http://' ) . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
        $redirect_url = remove_query_arg( [ 'wpdm_msg', 'wpdm_table' ], $current_url );
        
        if ( $result ) {
            wp_redirect( add_query_arg( 
                [ 
                    'wpdm_msg' => 'success',
                    'wpdm_table' => $slug 
                ], 
                $redirect_url
            ) );
        } else {
            wp_redirect( add_query_arg( 
                [ 
                    'wpdm_msg' => 'error',
                    'wpdm_table' => $slug 
                ], 
                $redirect_url
            ) );
        }
        exit;
    }
    
    /**
     * Render form shortcode for frontend submissions
     * 
     * @param array $atts Shortcode attributes
     * @return string HTML output
     */
    public function render_form_shortcode( $atts ) {
        $atts = shortcode_atts( [
            'table' => '',
        ], $atts );
        
        $slug = sanitize_key( $atts['table'] );
        
        if ( empty( $slug ) ) {
            return '<p>' . __( 'Please specify the table name.', 'wpdm' ) . '</p>';
        }
        
        $schema = WPDM_DB::get_table_schema( $slug );
        
        if ( ! $schema ) {
            return '<p>' . __( 'Table not found.', 'wpdm' ) . '</p>';
        }
        
        ob_start();
        ?>
        <div class="wpdm-frontend-form-wrapper wpdm-table-wrapper wpdm-wrapper-<?php echo esc_attr( $slug ); ?>">
            <?php
            // Display messages
            if ( isset( $_GET['wpdm_msg'] ) && isset( $_GET['wpdm_table'] ) && $_GET['wpdm_table'] === $slug ) {
                $msg_key = sanitize_key( $_GET['wpdm_msg'] );
                
                $messages = [
                    'success' => [
                        'type' => 'success',
                        'text' => __( 'Your submission was successful and is pending approval!', 'wpdm' )
                    ],
                    'error' => [
                        'type' => 'error',
                        'text' => __( 'Error during submission. Please try again.', 'wpdm' )
                    ],
                    'rate_limit' => [
                        'type' => 'error',
                        'text' => __( '⚠️ Submission limit exceeded. Please wait 15 minutes before trying again.', 'wpdm' )
                    ]
                ];

                if ( isset( $messages[ $msg_key ] ) ) {
                    $message = $messages[ $msg_key ];
                    echo '<div class="wpdm-message wpdm-' . esc_attr( $message['type'] ) . '">';
                    echo esc_html( $message['text'] );
                    echo '</div>';
                }
            }
            ?>
            
            <form method="post" action="" class="wpdm-submission-form">
                <?php wp_nonce_field( 'wpdm_frontend_submit' ); ?>
                <input type="hidden" name="table_slug" value="<?php echo esc_attr( $slug ); ?>" />
                
                <div class="wpdm-form-fields">
                    <?php foreach ( $schema as $column ) : ?>
                        <?php
                        // Skip system fields
                        if ( in_array( $column['name'], [ 'id', 'status', 'created_at' ] ) ) {
                            continue;
                        }
                        
                        $metadata = $column['metadata'];
                        $label = $metadata['label'] ?? $column['name'];
                        $type = $metadata['type'] ?? 'text';
                        $field_name = 'form_data[' . $column['name'] . ']';
                        $field_id = 'field_' . $column['name'];
                        $is_required = ! empty( $metadata['is_required'] );
                        $required_attr = $is_required ? 'required' : '';
                        ?>
                        <div class="wpdm-form-field">
                            <label for="<?php echo esc_attr( $field_id ); ?>">
                                <?php echo esc_html( $label ); ?>
                                <?php if ( $is_required ) : ?>
                                    <span style="color: red;">*</span>
                                <?php endif; ?>
                            </label>
                            
                            <?php if ( $type === 'textarea' ) : ?>
                                <textarea name="<?php echo esc_attr( $field_name ); ?>" 
                                          id="<?php echo esc_attr( $field_id ); ?>"
                                          rows="5"
                                          <?php echo $required_attr; ?>></textarea>
                                          
                            <?php elseif ( $type === 'dropdown' ) : ?>
                                <select name="<?php echo esc_attr( $field_name ); ?>" 
                                        id="<?php echo esc_attr( $field_id ); ?>"
                                        <?php echo $required_attr; ?>>
                                    <option value="">-- <?php _e( 'Select', 'wpdm' ); ?> --</option>
                                    <?php if ( ! empty( $metadata['options'] ) ) : ?>
                                        <?php foreach ( $metadata['options'] as $option ) : ?>
                                            <option value="<?php echo esc_attr( $option ); ?>">
                                                <?php echo esc_html( $option ); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                                
                            <?php elseif ( $type === 'checkbox' ) : ?>
                                <label class="wpdm-checkbox-label">
                                    <input type="checkbox" 
                                           name="<?php echo esc_attr( $field_name ); ?>" 
                                           id="<?php echo esc_attr( $field_id ); ?>"
                                           value="1" />
                                </label>
                                
                            <?php elseif ( $type === 'date' ) : ?>
                                <input type="date" 
                                       name="<?php echo esc_attr( $field_name ); ?>" 
                                       id="<?php echo esc_attr( $field_id ); ?>"
                                       <?php echo $required_attr; ?> />
                                       
                            <?php elseif ( $type === 'number' ) : ?>
                                <input type="number" 
                                       step="0.01"
                                       name="<?php echo esc_attr( $field_name ); ?>" 
                                       id="<?php echo esc_attr( $field_id ); ?>"
                                       <?php echo $required_attr; ?> />
                                       
                            <?php elseif ( $type === 'integer' ) : ?>
                                <input type="number" 
                                       step="1"
                                       name="<?php echo esc_attr( $field_name ); ?>" 
                                       id="<?php echo esc_attr( $field_id ); ?>"
                                       <?php echo $required_attr; ?> />
                                       
                            <?php elseif ( $type === 'email' ) : ?>
                                <input type="email" 
                                       name="<?php echo esc_attr( $field_name ); ?>" 
                                       id="<?php echo esc_attr( $field_id ); ?>"
                                       <?php echo $required_attr; ?> />
                                       
                            <?php elseif ( $type === 'url' || $type === 'photo' ) : ?>
                                <input type="url" 
                                       name="<?php echo esc_attr( $field_name ); ?>" 
                                       id="<?php echo esc_attr( $field_id ); ?>" 
                                       placeholder="https://"
                                       <?php echo $required_attr; ?> />
                                       
                            <?php else : ?>
                                <input type="text" 
                                       name="<?php echo esc_attr( $field_name ); ?>" 
                                       id="<?php echo esc_attr( $field_id ); ?>"
                                       <?php echo $required_attr; ?> />
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="wpdm-form-submit">
                    <button type="submit" name="wpdm_frontend_submit" class="wpdm-submit-button">
                        <?php _e( 'Submit', 'wpdm' ); ?>
                    </button>
                </div>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Get user IP address (handles proxies and CloudFlare)
     * 
     * @return string IP address
     */
    private function get_user_ip() {
        $ip = '';
        
        // Check for various headers that might contain the real IP
        $headers = [
            'HTTP_CF_CONNECTING_IP',  // CloudFlare
            'HTTP_X_FORWARDED_FOR',   // Proxy
            'HTTP_X_REAL_IP',         // Nginx proxy
            'HTTP_CLIENT_IP',         // Shared Internet
            'REMOTE_ADDR'             // Direct connection
        ];
        
        foreach ( $headers as $header ) {
            if ( ! empty( $_SERVER[ $header ] ) ) {
                $ip = $_SERVER[ $header ];
                
                // Handle comma-separated IPs (X-Forwarded-For can have multiple)
                if ( strpos( $ip, ',' ) !== false ) {
                    $ips = explode( ',', $ip );
                    $ip = trim( $ips[0] );
                }
                
                // Validate IP
                if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
                    break;
                }
            }
        }
        
        // Fallback to REMOTE_ADDR if no valid IP found
        if ( empty( $ip ) && ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
            $ip = $_SERVER['REMOTE_ADDR'];
        }
        
        return sanitize_text_field( $ip );
    }
}
