<?php
/**
 * Admin Area Class
 * Handles admin menu, UI tabs, and form processing
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WPDM_Admin {
    
    public function __construct() {
        add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
        add_action( 'admin_init', [ $this, 'handle_actions' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __( 'WP Database Maker', 'wpdm' ),  // Page title
            __( 'DB Maker', 'wpdm' ),           // Menu title
            'manage_options',                   // Capability
            'wp-database-maker',                // Menu slug
            [ $this, 'render_admin_page' ],     // Callback
            'dashicons-database',               // Icon
            30                                  // Position
        );
    }
    
    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_admin_assets( $hook ) {
        if ( 'toplevel_page_wp-database-maker' !== $hook ) {
            return;
        }
        
        // Enqueue WordPress Media Library
        wp_enqueue_media();
        
        wp_enqueue_script(
            'wpdm-admin',
            plugin_dir_url( dirname( __FILE__ ) ) . 'assets/admin.js',
            [],
            '1.0.0',
            true
        );
        
        wp_enqueue_style(
            'wpdm-admin',
            plugin_dir_url( dirname( __FILE__ ) ) . 'assets/admin.css',
            [],
            '1.0.0'
        );
    }
    
    /**
     * Handle form submissions and actions
     */
    public function handle_actions() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        
        // Create Table
        if ( isset( $_POST['wpdm_create_table'] ) ) {
            $this->handle_create_table();
        }
        
        // Delete Table (both GET for old links and POST for new form)
        $delete_action = ( isset( $_GET['action'] ) && $_GET['action'] === 'delete_table' ) || 
                        ( isset( $_POST['action'] ) && $_POST['action'] === 'delete_table' );
        $has_slug = isset( $_GET['slug'] ) || isset( $_POST['slug'] );
        
        if ( $delete_action && $has_slug ) {
            $this->handle_delete_table();
        }
        
        // Save Row (Insert/Update)
        if ( isset( $_POST['wpdm_save_row'] ) ) {
            $this->handle_save_row();
        }
        
        // Delete Row
        if ( isset( $_GET['action'] ) && $_GET['action'] === 'delete_row' ) {
            $this->handle_delete_row();
        }
        
        // Approve Row
        if ( isset( $_GET['action'] ) && $_GET['action'] === 'approve_row' ) {
            $this->handle_approve_row();
        }
        
        // Hide Row (set status to 0)
        if ( isset( $_GET['action'] ) && $_GET['action'] === 'hide' ) {
            $this->handle_hide_row();
        }
        
        // Save Styles
        if ( isset( $_POST['wpdm_save_styles'] ) ) {
            $this->handle_save_styles();
        }
        
        // Reset Styles to Defaults
        if ( isset( $_GET['wpdm_reset_styles'] ) && $_GET['wpdm_reset_styles'] === '1' ) {
            $this->handle_reset_styles();
        }
        
        // Schema Management Actions
        if ( isset( $_POST['action'] ) && $_POST['action'] === 'add_field' ) {
            $this->handle_add_field();
        }
        
        if ( isset( $_POST['action'] ) && $_POST['action'] === 'edit_field' ) {
            $this->handle_edit_field();
        }
        
        // Import/Export Actions
        if ( isset( $_POST['action'] ) && $_POST['action'] === 'export_data' ) {
            $this->handle_export_data();
        }
        
        if ( isset( $_POST['action'] ) && $_POST['action'] === 'import_data' ) {
            $this->handle_import_data();
        }
        
        if ( isset( $_GET['action'] ) && $_GET['action'] === 'remove_field' ) {
            $this->handle_remove_field();
        }
        
        if ( isset( $_GET['action'] ) && $_GET['action'] === 'move_field_up' ) {
            $this->handle_move_field_up();
        }
        
        if ( isset( $_GET['action'] ) && $_GET['action'] === 'move_field_down' ) {
            $this->handle_move_field_down();
        }
        
        // Backup/Restore Actions
        if ( isset( $_POST['action'] ) && $_POST['action'] === 'backup_schema' ) {
            $this->handle_backup_schema();
        }
        
        if ( isset( $_POST['action'] ) && $_POST['action'] === 'backup_full' ) {
            $this->handle_backup_full();
        }
        
        if ( isset( $_POST['action'] ) && $_POST['action'] === 'restore' ) {
            $this->handle_restore();
        }
    }
    
    /**
     * Handle table creation
     */
    private function handle_create_table() {
        check_admin_referer( 'wpdm_create_table' );
        
        $slug = isset( $_POST['table_slug'] ) ? sanitize_key( $_POST['table_slug'] ) : '';
        $fields = isset( $_POST['fields'] ) ? $_POST['fields'] : [];
        
        if ( empty( $slug ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=create&msg=error_slug' ) );
            exit;
        }
        
        if ( empty( $fields ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=create&msg=error_fields' ) );
            exit;
        }
        
        // Process dropdown options and decimal params
        foreach ( $fields as $key => $field ) {
            if ( strtolower( $field['type'] ) === 'dropdown' && ! empty( $field['options_text'] ) ) {
                // Split by newlines and clean
                $options_array = array_filter( array_map( 'trim', explode( "\n", $field['options_text'] ) ) );
                $fields[ $key ]['options'] = $options_array;
            }
            
            // Add decimal params for number type
            if ( strtolower( $field['type'] ) === 'number' ) {
                if ( isset( $field['decimal_precision'] ) ) {
                    $fields[ $key ]['decimal_precision'] = sanitize_text_field( $field['decimal_precision'] );
                }
                if ( isset( $field['decimal_scale'] ) ) {
                    $fields[ $key ]['decimal_scale'] = sanitize_text_field( $field['decimal_scale'] );
                }
            }
            
            // Add integer size for integer type
            if ( strtolower( $field['type'] ) === 'integer' && isset( $field['integer_size'] ) ) {
                $fields[ $key ]['int_size'] = sanitize_text_field( $field['integer_size'] );
            }
        }
        
        $result = WPDM_DB::create_table( $slug, $fields );
        
        if ( is_wp_error( $result ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=create&msg=error&error=' . urlencode( $result->get_error_message() ) ) );
        } else {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=created' ) );
        }
        exit;
    }
    
    /**
     * Handle table deletion
     */
    private function handle_delete_table() {
        // Get slug from either GET or POST
        $slug = isset( $_POST['slug'] ) ? sanitize_key( $_POST['slug'] ) : ( isset( $_GET['slug'] ) ? sanitize_key( $_GET['slug'] ) : '' );
        
        if ( empty( $slug ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
            exit;
        }
        
        check_admin_referer( 'wpdm_delete_table_' . $slug );
        
        $result = WPDM_DB::delete_table( $slug );
        
        $msg = $result ? 'deleted' : 'error';
        wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=' . $msg ) );
        exit;
    }
    
    /**
     * Handle row save (insert/update)
     */
    private function handle_save_row() {
        check_admin_referer( 'wpdm_save_row' );
        
        $slug = isset( $_POST['table_slug'] ) ? sanitize_key( $_POST['table_slug'] ) : '';
        $row_id = isset( $_POST['row_id'] ) ? intval( $_POST['row_id'] ) : 0;
        $data = isset( $_POST['row_data'] ) ? $_POST['row_data'] : [];
        
        if ( empty( $slug ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
            exit;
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
                $label = $metadata['label'] ?? $column['name'];
                
                $redirect_url = admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=add&msg=error' );
                if ( $row_id > 0 ) {
                    $redirect_url = add_query_arg( 'edit', $row_id, $redirect_url );
                }
                $redirect_url = add_query_arg( 'error', sprintf( __( 'The field "%s" is required.', 'wpdm' ), $label ), $redirect_url );
                
                wp_redirect( $redirect_url );
                exit;
            }
        }
        
        if ( $row_id > 0 ) {
            // Update
            $result = WPDM_CRUD::update_row( $slug, $row_id, $data );
            
            // Check if validation error
            if ( is_wp_error( $result ) ) {
                $redirect_url = admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=add&msg=error' );
                $redirect_url = add_query_arg( 'edit', $row_id, $redirect_url );
                $redirect_url = add_query_arg( 'error', urlencode( $result->get_error_message() ), $redirect_url );
                wp_redirect( $redirect_url );
                exit;
            }
            
            $msg = $result ? 'updated' : 'error';
        } else {
            // Insert
            $result = WPDM_CRUD::insert_row( $slug, $data );
            
            // Check if validation error
            if ( is_wp_error( $result ) ) {
                $redirect_url = admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=add&msg=error' );
                $redirect_url = add_query_arg( 'error', urlencode( $result->get_error_message() ), $redirect_url );
                wp_redirect( $redirect_url );
                exit;
            }
            
            $msg = $result ? 'saved' : 'error';
        }
        
        wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&msg=' . $msg ) );
        exit;
    }
    
    /**
     * Handle row deletion
     */
    private function handle_delete_row() {
        $slug = isset( $_GET['slug'] ) ? sanitize_key( $_GET['slug'] ) : '';
        $row_id = isset( $_GET['row_id'] ) ? intval( $_GET['row_id'] ) : 0;
        
        check_admin_referer( 'wpdm_delete_row_' . $row_id );
        
        if ( empty( $slug ) || $row_id === 0 ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
            exit;
        }
        
        $result = WPDM_CRUD::delete_row( $slug, $row_id );
        $msg = $result ? 'row_deleted' : 'error';
        
        wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&msg=' . $msg ) );
        exit;
    }
    
    /**
     * Handle row approval (change status from pending to approved)
     */
    private function handle_approve_row() {
        $slug = isset( $_GET['slug'] ) ? sanitize_key( $_GET['slug'] ) : '';
        $row_id = isset( $_GET['row_id'] ) ? intval( $_GET['row_id'] ) : 0;
        
        check_admin_referer( 'wpdm_approve_row_' . $row_id );
        
        if ( empty( $slug ) || $row_id === 0 ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
            exit;
        }
        
        $result = WPDM_CRUD::update_status( $slug, $row_id, 1 ); // 1 = approved
        $msg = $result ? 'row_approved' : 'error';
        
        wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&msg=' . $msg ) );
        exit;
    }
    
    /**
     * Handle hide row (set status to 0)
     */
    private function handle_hide_row() {
        global $wpdb;
        
        $slug = isset( $_GET['slug'] ) ? sanitize_key( $_GET['slug'] ) : '';
        $row_id = isset( $_GET['row_id'] ) ? intval( $_GET['row_id'] ) : 0;
        
        if ( empty( $slug ) || ! $row_id ) {
            return;
        }
        
        check_admin_referer( 'wpdm_hide_' . $row_id );
        
        $table_name = WPDM_DB::get_table_name( $slug );
        
        // Direct SQL update to avoid checkbox initialization issue
        $wpdb->update(
            $table_name,
            [ 'status' => 0 ],
            [ 'id' => $row_id ],
            [ '%d' ],
            [ '%d' ]
        );
        
        wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=list' ) );
        exit;
    }
    
    /**
     * Handle save styles
     */
    private function handle_save_styles() {
        check_admin_referer( 'wpdm_save_styles' );
        
        $slug = isset( $_POST['table_slug'] ) ? sanitize_key( $_POST['table_slug'] ) : '';
        $styles = isset( $_POST['styles'] ) ? $_POST['styles'] : [];
        
        if ( empty( $slug ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
            exit;
        }
        
        $result = WPDM_Styles::save_styles( $slug, $styles );
        $msg = $result ? 'styles_saved' : 'error';
        
        wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=styling&msg=' . $msg ) );
        exit;
    }
    
    /**
     * Handle reset styles to defaults
     */
    private function handle_reset_styles() {
        $slug = isset( $_GET['slug'] ) ? sanitize_key( $_GET['slug'] ) : '';
        
        if ( empty( $slug ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
            exit;
        }
        
        check_admin_referer( 'wpdm_reset_styles_' . $slug );
        
        // Delete the styles option to revert to defaults
        $option_name = 'wpdm_styles_' . $slug;
        delete_option( $option_name );
        
        wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=styling&msg=styles_reset' ) );
        exit;
    }
    
    /**
     * Render main admin page
     */
    public function render_admin_page() {
        // Check if we're viewing data management
        if ( isset( $_GET['view'] ) && $_GET['view'] === 'manage' ) {
            $this->render_manage_data();
            return;
        }
        
        // Otherwise show tabs (list/create)
        $current_tab = isset( $_GET['tab'] ) ? $_GET['tab'] : 'list';
        ?>
        <div class="wrap">
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
            
            <?php $this->render_messages(); ?>
            
            <nav class="nav-tab-wrapper">
                <a href="?page=wp-database-maker&tab=list" class="nav-tab<?php echo $current_tab === 'list' ? ' nav-tab-active' : ''; ?>">
                    <?php _e( 'Table List', 'wpdm' ); ?>
                </a>
                <a href="?page=wp-database-maker&tab=create" class="nav-tab<?php echo $current_tab === 'create' ? ' nav-tab-active' : ''; ?>">
                    <?php _e( 'Create Table', 'wpdm' ); ?>
                </a>
            </nav>
            
            <div class="tab-content">
                <?php
                if ( $current_tab === 'create' ) {
                    $this->render_create_table_form();
                } else {
                    $this->render_list_tables();
                }
                ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render messages based on URL parameters
     */
    private function render_messages() {
        if ( ! isset( $_GET['msg'] ) ) {
            return;
        }
        
        $msg = sanitize_key( $_GET['msg'] );
        $type = 'success';
        $text = '';
        
        switch ( $msg ) {
            case 'created':
                $text = __( 'Table created successfully!', 'wpdm' );
                break;
            case 'deleted':
                $text = __( 'Table deleted successfully!', 'wpdm' );
                break;
            case 'saved':
                $text = __( 'Record saved successfully!', 'wpdm' );
                break;
            case 'updated':
                $text = __( 'Record updated successfully!', 'wpdm' );
                break;
            case 'row_deleted':
                $text = __( 'Record deleted successfully!', 'wpdm' );
                break;
            case 'row_approved':
                $text = __( 'Record approved successfully!', 'wpdm' );
                break;
            case 'styles_saved':
                $text = __( 'Styles saved successfully!', 'wpdm' );
                break;
            case 'styles_reset':
                $text = __( 'Styles reset to defaults successfully!', 'wpdm' );
                break;
            case 'error':
                $type = 'error';
                $text = __( 'Error executing action.', 'wpdm' );
                if ( isset( $_GET['error'] ) ) {
                    $text .= ' ' . esc_html( $_GET['error'] );
                }
                break;
            case 'error_slug':
                $type = 'error';
                $text = __( 'Table slug is required.', 'wpdm' );
                break;
            case 'error_fields':
                $type = 'error';
                $text = __( 'You must add at least one field.', 'wpdm' );
                break;
            case 'restore_success':
                $text = isset( $_GET['success'] ) ? urldecode( $_GET['success'] ) : __( 'Table restored successfully!', 'wpdm' );
                break;
        }
        
        if ( ! empty( $text ) ) {
            echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
        }
    }
    
    /**
     * Render list of tables
     */
    private function render_list_tables() {
        $tables = WPDM_DB::get_all_tables();
        ?>
        <div class="wpdm-list-tables">
            <?php if ( empty( $tables ) ) : ?>
                <p><?php _e( 'You have not created any tables yet.', 'wpdm' ); ?></p>
            <?php else : ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th style="width: 15%;"><?php _e( 'Table Name', 'wpdm' ); ?></th>
                            <th style="width: 8%;"><?php _e( 'Slug', 'wpdm' ); ?></th>
                            <th style="width: 7%;"><?php _e( 'Record Count', 'wpdm' ); ?></th>
                            <th style="width: 25%;"><?php _e( 'Table Shortcode', 'wpdm' ); ?></th>
                            <th style="width: 25%;"><?php _e( 'Form Shortcode', 'wpdm' ); ?></th>
                            <th style="width: 20%;"><?php _e( 'Actions', 'wpdm' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $tables as $table ) : ?>
                            <?php
                            $row_count = WPDM_DB::get_row_count( $table['slug'] );
                            $table_shortcode = '[database_maker table="' . esc_attr( $table['slug'] ) . '"]';
                            $form_shortcode = '[database_maker_form table="' . esc_attr( $table['slug'] ) . '"]';
                            ?>
                            <tr>
                                <td><strong><?php echo esc_html( ucfirst( str_replace( '_', ' ', $table['slug'] ) ) ); ?></strong></td>
                                <td><code><?php echo esc_html( $table['slug'] ); ?></code></td>
                                <td><?php echo esc_html( $row_count ); ?></td>
                                <td>
                                    <div style="display: flex; gap: 5px; align-items: center;">
                                        <input type="text" readonly value="<?php echo esc_attr( $table_shortcode ); ?>" 
                                               class="wpdm-shortcode-input" style="flex: 1;" 
                                               onclick="this.select();" />
                                        <button type="button" class="button wpdm-copy-btn" 
                                                data-clipboard-text="<?php echo esc_attr( $table_shortcode ); ?>"
                                                title="<?php _e( 'Copy to clipboard', 'wpdm' ); ?>">
                                            📋
                                        </button>
                                    </div>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 5px; align-items: center;">
                                        <input type="text" readonly value="<?php echo esc_attr( $form_shortcode ); ?>" 
                                               class="wpdm-shortcode-input" style="flex: 1;" 
                                               onclick="this.select();" />
                                        <button type="button" class="button wpdm-copy-btn" 
                                                data-clipboard-text="<?php echo esc_attr( $form_shortcode ); ?>"
                                                title="<?php _e( 'Copy to clipboard', 'wpdm' ); ?>">
                                            📋
                                        </button>
                                    </div>
                                </td>
                                <td>
                                    <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $table['slug'] ); ?>" 
                                       class="button button-primary">
                                        <?php _e( 'Manage Table', 'wpdm' ); ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * Render create table form
     */
    private function render_create_table_form() {
        ?>
        <form method="post" action="" class="wpdm-create-form">
            <?php wp_nonce_field( 'wpdm_create_table' ); ?>
            
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="table_slug"><?php _e( 'Table Slug', 'wpdm' ); ?> *</label>
                    </th>
                    <td>
                        <input type="text" 
                               name="table_slug" 
                               id="table_slug" 
                               class="regular-text" 
                               required 
                               pattern="[a-z0-9_]+"
                               placeholder="customer_list" />
                        <p class="description">
                            <?php _e( 'Only lowercase letters, numbers, and underscores (_). E.g. customer_list', 'wpdm' ); ?>
                        </p>
                    </td>
                </tr>
            </table>
            
            <h3><?php _e( 'Table Fields', 'wpdm' ); ?></h3>
            <p class="description">
                <?php _e( 'ID and Created_At fields are added automatically.', 'wpdm' ); ?>
            </p>
            
            <div id="wpdm-fields-container">
                <!-- Fields will be added here by JavaScript -->
            </div>
            
            <p>
                <button type="button" id="wpdm-add-field" class="button">
                    <?php _e( '+ Add Field', 'wpdm' ); ?>
                </button>
            </p>
            
            <p class="submit">
                <input type="submit" name="wpdm_create_table" class="button button-primary" 
                       value="<?php esc_attr_e( 'Create Table', 'wpdm' ); ?>" />
            </p>
        </form>
        <?php
    }
    
    /**
     * Render data management page
     */
    private function render_manage_data() {
        $slug = isset( $_GET['slug'] ) ? sanitize_key( $_GET['slug'] ) : '';
        
        if ( empty( $slug ) ) {
            echo '<div class="wrap"><p>' . __( 'Invalid table.', 'wpdm' ) . '</p></div>';
            return;
        }
        
        $schema = WPDM_DB::get_table_schema( $slug );
        if ( ! $schema ) {
            echo '<div class="wrap"><p>' . __( 'Table not found.', 'wpdm' ) . '</p></div>';
            return;
        }
        
        // Get current status filter
        $current_status = isset( $_GET['status_filter'] ) ? $_GET['status_filter'] : 'all';
        
        // Get current tab (list or add)
        $current_tab = isset( $_GET['data_tab'] ) ? $_GET['data_tab'] : 'list';
        
        // Check if we're editing a row
        $edit_id = isset( $_GET['edit'] ) ? intval( $_GET['edit'] ) : 0;
        $edit_data = null;
        if ( $edit_id > 0 ) {
            $edit_data = WPDM_CRUD::get_row( $slug, $edit_id );
            $current_tab = 'add'; // Switch to add tab when editing
        }
        
        ?>
        <div class="wrap">
            <h1>
                <?php echo esc_html( sprintf( __( 'Manage Table: %s', 'wpdm' ), ucfirst( str_replace( '_', ' ', $slug ) ) ) ); ?>
                <a href="?page=wp-database-maker&tab=list" class="page-title-action">
                    <?php _e( '← Back to List', 'wpdm' ); ?>
                </a>
            </h1>
            
            <?php $this->render_messages(); ?>
            
            <!-- Data Management Tabs -->
            <nav class="nav-tab-wrapper" style="margin-bottom: 20px;">
                <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $slug ); ?>&data_tab=list" 
                   class="nav-tab<?php echo $current_tab === 'list' ? ' nav-tab-active' : ''; ?>">
                    <?php _e( 'Records List', 'wpdm' ); ?>
                </a>
                <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $slug ); ?>&data_tab=add" 
                   class="nav-tab<?php echo $current_tab === 'add' ? ' nav-tab-active' : ''; ?>">
                    <?php _e( '+ Add New', 'wpdm' ); ?>
                </a>
                <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $slug ); ?>&data_tab=styling" 
                   class="nav-tab<?php echo $current_tab === 'styling' ? ' nav-tab-active' : ''; ?>">
                    <?php _e( '🎨 Styling', 'wpdm' ); ?>
                </a>
                <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $slug ); ?>&data_tab=import_export" 
                   class="nav-tab<?php echo $current_tab === 'import_export' ? ' nav-tab-active' : ''; ?>">
                    💾 <?php _e( 'Import/Export', 'wpdm' ); ?>
                </a>
                <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $slug ); ?>&data_tab=schema" 
                   class="nav-tab<?php echo $current_tab === 'schema' ? ' nav-tab-active' : ''; ?>">
                    <?php _e( '🔧 Schema', 'wpdm' ); ?>
                </a>
                <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $slug ); ?>&data_tab=settings" 
                   class="nav-tab<?php echo $current_tab === 'settings' ? ' nav-tab-active' : ''; ?>">
                    <?php _e( '⚙️ Settings', 'wpdm' ); ?>
                </a>
            </nav>
            
            <?php if ( $current_tab === 'add' ) : ?>
                <!-- Add/Edit Form -->
                <div class="wpdm-row-form">
                    <h2><?php echo $edit_id > 0 ? __( 'Edit Record', 'wpdm' ) : __( 'Add New Record', 'wpdm' ); ?></h2>
                    
                    <form method="post" action="">
                        <?php wp_nonce_field( 'wpdm_save_row' ); ?>
                        <input type="hidden" name="table_slug" value="<?php echo esc_attr( $slug ); ?>" />
                        <?php if ( $edit_id > 0 ) : ?>
                            <input type="hidden" name="row_id" value="<?php echo esc_attr( $edit_id ); ?>" />
                        <?php endif; ?>
                        
                        <table class="form-table">
                            <?php foreach ( $schema as $column ) : ?>
                                <?php
                                // Skip system fields
                                if ( in_array( $column['name'], [ 'id', 'status', 'created_at' ] ) ) {
                                    continue;
                                }
                                
                                $metadata = $column['metadata'];
                                $label = $metadata['label'] ?? $column['name'];
                                $type = $metadata['type'] ?? 'text';
                                $value = $edit_data[ $column['name'] ] ?? '';
                                $is_required = ! empty( $metadata['is_required'] ) || ( isset( $column['null'] ) && $column['null'] === 'NO' );
                                ?>
                                <tr>
                                    <th scope="row">
                                        <label for="field_<?php echo esc_attr( $column['name'] ); ?>">
                                            <?php echo esc_html( $label ); ?>
                                            <?php if ( $is_required ) : ?>
                                                <span style="color: red;">*</span>
                                            <?php endif; ?>
                                        </label>
                                    </th>
                                    <td>
                                        <?php if ( $type === 'dropdown' ) : ?>
                                            <select name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                                    id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                                    <?php echo $is_required ? 'required' : ''; ?>>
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
                                            <?php
                                            $validation = $metadata['validation'] ?? [];
                                            $validation_attrs = '';
                                            if ( isset( $validation['min_length'] ) ) {
                                                $validation_attrs .= ' minlength="' . intval( $validation['min_length'] ) . '"';
                                            }
                                            if ( isset( $validation['max_length'] ) ) {
                                                $validation_attrs .= ' maxlength="' . intval( $validation['max_length'] ) . '"';
                                            }
                                            ?>
                                            <textarea name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                                      id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                                      rows="5" 
                                                      class="large-text"
                                                      <?php echo $validation_attrs; ?>
                                                      <?php echo $is_required ? 'required' : ''; ?>><?php echo esc_textarea( $value ); ?></textarea>
                                        <?php elseif ( $type === 'date' ) : ?>
                                            <input type="date" 
                                                   name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                                   id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                                   value="<?php echo esc_attr( $value ); ?>" 
                                                   class="regular-text"
                                                   <?php echo $is_required ? 'required' : ''; ?> />
                                        <?php elseif ( $type === 'number' ) : ?>
                                            <?php
                                            $validation = $metadata['validation'] ?? [];
                                            $validation_attrs = '';
                                            if ( isset( $validation['min_value'] ) ) {
                                                $validation_attrs .= ' min="' . esc_attr( $validation['min_value'] ) . '"';
                                            }
                                            if ( isset( $validation['max_value'] ) ) {
                                                $validation_attrs .= ' max="' . esc_attr( $validation['max_value'] ) . '"';
                                            }
                                            ?>
                                            <input type="number" 
                                                   step="0.01"
                                                   name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                                   id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                                   value="<?php echo esc_attr( $value ); ?>" 
                                                   class="regular-text"
                                                   <?php echo $validation_attrs; ?>
                                                   <?php echo $is_required ? 'required' : ''; ?> />
                                        <?php elseif ( $type === 'email' ) : ?>
                                            <?php
                                            $validation = $metadata['validation'] ?? [];
                                            $validation_attrs = '';
                                            if ( isset( $validation['max_length'] ) ) {
                                                $validation_attrs .= ' maxlength="' . intval( $validation['max_length'] ) . '"';
                                            }
                                            ?>
                                            <input type="email" 
                                                   name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                                   id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                                   value="<?php echo esc_attr( $value ); ?>" 
                                                   class="regular-text"
                                                   <?php echo $validation_attrs; ?>
                                                   <?php echo $is_required ? 'required' : ''; ?> />
                                        <?php elseif ( $type === 'integer' ) : ?>
                                            <?php
                                            $validation = $metadata['validation'] ?? [];
                                            $validation_attrs = '';
                                            if ( isset( $validation['min_value'] ) ) {
                                                $validation_attrs .= ' min="' . intval( $validation['min_value'] ) . '"';
                                            }
                                            if ( isset( $validation['max_value'] ) ) {
                                                $validation_attrs .= ' max="' . intval( $validation['max_value'] ) . '"';
                                            }
                                            ?>
                                            <input type="number" 
                                                   step="1"
                                                   name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                                   id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                                   value="<?php echo esc_attr( $value ); ?>" 
                                                   class="regular-text"
                                                   <?php echo $validation_attrs; ?>
                                                   <?php echo $is_required ? 'required' : ''; ?> />
                                        <?php elseif ( $type === 'url' || $type === 'photo' ) : ?>
                                            <?php
                                            $validation = $metadata['validation'] ?? [];
                                            $validation_attrs = '';
                                            if ( isset( $validation['max_length'] ) ) {
                                                $validation_attrs .= ' maxlength="' . intval( $validation['max_length'] ) . '"';
                                            }
                                            ?>
                                            <input type="url" 
                                                   name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                                   id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                                   value="<?php echo esc_attr( $value ); ?>" 
                                                   class="regular-text"
                                                   placeholder="https://"
                                                   <?php echo $validation_attrs; ?>
                                                   <?php echo $is_required ? 'required' : ''; ?> />
                                        <?php else : ?>
                                            <?php
                                            $validation = $metadata['validation'] ?? [];
                                            $validation_attrs = '';
                                            if ( isset( $validation['min_length'] ) ) {
                                                $validation_attrs .= ' minlength="' . intval( $validation['min_length'] ) . '"';
                                            }
                                            if ( isset( $validation['max_length'] ) ) {
                                                $validation_attrs .= ' maxlength="' . intval( $validation['max_length'] ) . '"';
                                            }
                                            if ( isset( $validation['pattern'] ) ) {
                                                $validation_attrs .= ' pattern="' . esc_attr( $validation['pattern'] ) . '"';
                                                if ( isset( $validation['pattern_message'] ) ) {
                                                    $validation_attrs .= ' title="' . esc_attr( $validation['pattern_message'] ) . '"';
                                                }
                                            }
                                            ?>
                                            <input type="text" 
                                                   name="row_data[<?php echo esc_attr( $column['name'] ); ?>]" 
                                                   id="field_<?php echo esc_attr( $column['name'] ); ?>"
                                                   value="<?php echo esc_attr( $value ); ?>" 
                                                   class="regular-text"
                                                   <?php echo $validation_attrs; ?>
                                                   <?php echo $is_required ? 'required' : ''; ?> />
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </table>
                        
                        <p class="submit">
                            <input type="submit" name="wpdm_save_row" class="button button-primary" 
                                   value="<?php esc_attr_e( 'Save', 'wpdm' ); ?>" />
                            <?php if ( $edit_id > 0 ) : ?>
                                <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $slug ); ?>&data_tab=list" class="button">
                                    <?php _e( 'Cancel', 'wpdm' ); ?>
                                </a>
                            <?php endif; ?>
                        </p>
                    </form>
                </div>
                
            <?php elseif ( $current_tab === 'list' ) : ?>
                <!-- List View with Status Tabs -->
                <nav class="nav-tab-wrapper" style="margin-bottom: 20px;">
                    <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $slug ); ?>&data_tab=list&status_filter=all" 
                       class="nav-tab<?php echo $current_status === 'all' ? ' nav-tab-active' : ''; ?>">
                        <?php _e( 'All', 'wpdm' ); ?>
                    </a>
                    <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $slug ); ?>&data_tab=list&status_filter=approved" 
                       class="nav-tab<?php echo $current_status === 'approved' ? ' nav-tab-active' : ''; ?>">
                        <?php _e( 'Approved', 'wpdm' ); ?>
                    </a>
                    <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $slug ); ?>&data_tab=list&status_filter=pending" 
                       class="nav-tab<?php echo $current_status === 'pending' ? ' nav-tab-active' : ''; ?>">
                        <?php _e( 'Pending', 'wpdm' ); ?>
                    </a>
                </nav>
            
            <?php
            // Determine status value for filtering
            $status_value = 'all';
            if ( $current_status === 'approved' ) {
                $status_value = 1;
            } elseif ( $current_status === 'pending' ) {
                $status_value = 0;
            }
            
            // Get sorting parameters
            $orderby = isset( $_GET['orderby'] ) ? sanitize_key( $_GET['orderby'] ) : 'created_at';
            $order = isset( $_GET['order'] ) && strtoupper( $_GET['order'] ) === 'ASC' ? 'ASC' : 'DESC';
            
            // Get pagination
            $paged = isset( $_GET['paged'] ) ? max( 1, intval( $_GET['paged'] ) ) : 1;
            $per_page = 20; // Admin default
            $offset = ( $paged - 1 ) * $per_page;
            
            $rows = WPDM_CRUD::get_rows( $slug, [
                'limit' => $per_page,
                'offset' => $offset,
                'status' => $status_value,
                'orderby' => $orderby,
                'order' => $order,
            ] );
            
            $total_items = WPDM_CRUD::get_row_count_filtered( $slug, '', $status_value );
            $total_pages = ceil( $total_items / $per_page );
            ?>
            
            <div class="tablenav top">
                <div class="alignleft actions">
                    <!-- Future actions -->
                </div>
                <?php if ( $total_pages > 1 ) : 
                    $range = 2; // Show 2 pages on each side of current
                ?>
                    <div class="tablenav-pages">
                        <span class="displaying-num">
                            <?php
                            printf(
                                __( 'Showing %1$d-%2$d of %3$d total', 'wpdm' ),
                                ( $offset + 1 ),
                                min( $offset + $per_page, $total_items ),
                                $total_items
                            );
                            ?>
                        </span>
                        <form method="get" style="display: inline-flex; gap: 5px; align-items: center; margin-left: 15px;">
                            <?php
                            // Preserve query parameters
                            echo '<input type="hidden" name="page" value="wp-database-maker" />';
                            echo '<input type="hidden" name="view" value="manage" />';
                            echo '<input type="hidden" name="slug" value="' . esc_attr( $slug ) . '" />';
                            echo '<input type="hidden" name="data_tab" value="' . esc_attr( $current_tab ) . '" />';
                            if ( $current_status !== 'all' ) {
                                echo '<input type="hidden" name="status_filter" value="' . esc_attr( $current_status ) . '" />';
                            }
                            if ( isset( $_GET['orderby'] ) ) {
                                echo '<input type="hidden" name="orderby" value="' . esc_attr( $_GET['orderby'] ) . '" />';
                            }
                            if ( isset( $_GET['order'] ) ) {
                                echo '<input type="hidden" name="order" value="' . esc_attr( $_GET['order'] ) . '" />';
                            }
                            
                            // First Page Button
                            if ( $paged > 1 ) {
                                echo '<button type="submit" name="paged" value="1" class="button" title="' . __( 'First Page', 'wpdm' ) . '">«</button>';
                            }
                            
                            // Previous button
                            if ( $paged > 1 ) {
                                echo '<button type="submit" name="paged" value="' . ( $paged - 1 ) . '" class="button" title="' . __( 'Previous Page', 'wpdm' ) . '">‹</button>';
                            } else {
                                echo '<button type="button" class="button" disabled style="opacity: 0.4;">‹</button>';
                            }
                            
                            // Page numbers with smart ellipsis
                            $start = max( 1, $paged - $range );
                            $end = min( $total_pages, $paged + $range );
                            
                            // Show first page + ellipsis if needed
                            if ( $start > 1 ) {
                                echo '<button type="submit" name="paged" value="1" class="button">1</button>';
                                
                                if ( $start > 2 ) {
                                    echo '<span style="padding: 0 8px;">…</span>';
                                }
                            }
                            
                            // Page numbers in range
                            for ( $i = $start; $i <= $end; $i++ ) {
                                if ( $i === $paged ) {
                                    echo '<button type="button" class="button button-primary" disabled>' . $i . '</button>';
                                } else {
                                    echo '<button type="submit" name="paged" value="' . $i . '" class="button">' . $i . '</button>';
                                }
                            }
                            
                            // Show ellipsis + last page if needed
                            if ( $end < $total_pages ) {
                                if ( $end < $total_pages - 1 ) {
                                    echo '<span style="padding: 0 8px;">…</span>';
                                }
                                
                                echo '<button type="submit" name="paged" value="' . $total_pages . '" class="button">' . $total_pages . '</button>';
                            }
                            
                            // Next button
                            if ( $paged < $total_pages ) {
                                echo '<button type="submit" name="paged" value="' . ( $paged + 1 ) . '" class="button" title="' . __( 'Next Page', 'wpdm' ) . '">›</button>';
                            } else {
                                echo '<button type="button" class="button" disabled style="opacity: 0.4;">›</button>';
                            }
                            
                            // Last Page Button
                            if ( $paged < $total_pages ) {
                                echo '<button type="submit" name="paged" value="' . $total_pages . '" class="button" title="' . __( 'Last Page', 'wpdm' ) . '">»</button>';
                            }
                            ?>
                        </form>
                    </div>
                <?php else : ?>
                    <div class="tablenav-pages one-page">
                        <span class="displaying-num"><?php printf( _n( '%s item', '%s items', $total_items, 'wpdm' ), number_format_i18n( $total_items ) ); ?></span>
                    </div>
                <?php endif; ?>
                <br class="clear">
            </div>
            <?php
            
            if ( empty( $rows ) ) {
                echo '<p>' . __( 'No records yet.', 'wpdm' ) . '</p>';
            } else {
                ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <?php foreach ( $schema as $column ) : ?>
                                <?php
                                $metadata = $column['metadata'];
                                $label = $metadata['label'] ?? $column['name'];
                                
                                // Sortable link
                                $is_current = ( $orderby === $column['name'] );
                                $next_order = ( $is_current && $order === 'ASC' ) ? 'DESC' : 'ASC';
                                $sort_url = add_query_arg( [
                                    'orderby' => $column['name'],
                                    'order' => $next_order,
                                ], remove_query_arg( ['orderby', 'order'] ) );
                                
                                $sort_indicator = '';
                                if ( $is_current ) {
                                    $sort_indicator = $order === 'ASC' ? ' ▲' : ' ▼';
                                }
                                ?>
                                <th>
                                    <a href="<?php echo esc_url( $sort_url ); ?>" style="text-decoration: none; color: inherit;">
                                        <?php echo esc_html( $label ); ?><?php echo $sort_indicator; ?>
                                    </a>
                                </th>
                            <?php endforeach; ?>
                            <th><?php _e( 'Actions', 'wpdm' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $rows as $row ) : ?>
                            <tr>
                                <?php foreach ( $schema as $column ) : ?>
                                    
                                        <td>
                                            <?php 
                                            $value = $row[ $column['name'] ] ?? '';
                                            $field_type = $column['metadata']['type'] ?? 'text';
                                            
                                            // Special display for status field
                                            if ( $column['name'] === 'status' ) {
                                                $is_approved = ! empty( $value ) && $value == 1;
                                                echo $is_approved ? '<span style="color: green;">✓ Approved</span>' : '<span style="color: orange;">⏳ Pending</span>';
                                            } 
                                            // Display for checkbox fields
                                            elseif ( $field_type === 'checkbox' ) {
                                                $checked = ! empty( $value ) && $value == 1;
                                                echo $checked ? '<span style="color: green;">✓</span>' : '<span style="color: #ccc;">✗</span>';
                                            } 
                                            // Truncate long text
                                            elseif ( strlen( $value ) > 50 ) {
                                                echo esc_html( substr( $value, 0, 50 ) . '...' );
                                            } else {
                                                echo esc_html( $value );
                                            }
                                            ?>
                                        </td>
                                <?php endforeach; ?>
                                <td class="wpdm-actions" style="white-space: nowrap;">
                                    <?php
                                    $is_approved = isset( $row['status'] ) && $row['status'] == 1;
                                    
                                    // Status Toggle Button
                                    if ( isset( $row['status'] ) ) :
                                        $status_action = $is_approved ? 'hide' : 'approve_row';
                                        $status_url = wp_nonce_url( 
                                            admin_url( 'admin.php?page=wp-database-maker&view=manage&action=' . $status_action . '&slug=' . $slug . '&row_id=' . $row['id'] ), 
                                            'wpdm_' . $status_action . '_' . $row['id'] 
                                        );
                                        ?>
                                        <a href="<?php echo esc_url( $status_url ); ?>" 
                                           class="wpdm-status-toggle"
                                           title="<?php echo $is_approved ? __( 'Hide', 'wpdm' ) : __( 'Approve', 'wpdm' ); ?>"
                                           style="display: inline-block; padding: 2px 4px; margin: 0; border-radius: 3px; text-decoration: none; font-size: 12px; border: 1px solid; background: <?php echo $is_approved ? '#d4edda' : '#fff3cd'; ?>; border-color: <?php echo $is_approved ? '#28a745' : '#ffc107'; ?>; color: <?php echo $is_approved ? '#155724' : '#856404'; ?>;">
                                            <?php echo $is_approved ? '👁️' : '⏳'; ?>
                                        </a>
                                    <?php endif; ?>
                                    
                                    <?php
                                    // Edit Button
                                    $edit_url = add_query_arg( [
                                        'page' => 'wp-database-maker',
                                        'view' => 'manage',
                                        'slug' => $slug,
                                        'edit' => $row['id']
                                    ], admin_url( 'admin.php' ) );
                                    ?>
                                    <a href="<?php echo esc_url( $edit_url ); ?>" 
                                       class="wpdm-edit-button"
                                       title="<?php _e( 'Edit', 'wpdm' ); ?>"
                                       style="display: inline-block; padding: 2px 4px; margin: 0; border-radius: 3px; text-decoration: none; font-size: 12px; border: 1px solid #007bff; background: #e7f3ff; color: #004085;">
                                        ✏️
                                    </a>
                                    
                                    <?php
                                    // Delete Button
                                    $delete_url = wp_nonce_url( 
                                        admin_url( 'admin.php?page=wp-database-maker&view=manage&action=delete_row&slug=' . $slug . '&row_id=' . $row['id'] ), 
                                        'wpdm_delete_row_' . $row['id'] 
                                    );
                                    ?>
                                    <a href="<?php echo esc_url( $delete_url ); ?>" 
                                       class="wpdm-delete-button"
                                       title="<?php _e( 'Delete', 'wpdm' ); ?>"
                                       onclick="return confirm('<?php esc_attr_e( 'Are you sure you want to delete this record?', 'wpdm' ); ?>');"
                                       style="display: inline-block; padding: 2px 4px; margin: 0; border-radius: 3px; text-decoration: none; font-size: 12px; border: 1px solid #dc3545; background: #f8d7da; color: #721c24;">
                                        🗑️
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <?php
            }
            
            elseif ( $current_tab === 'styling' ) : ?>
                <!-- Styling Tab -->
                <?php $styles = WPDM_Styles::get_styles( $slug ); ?>
                
                <form method="post" action="">
                    <?php wp_nonce_field( 'wpdm_save_styles' ); ?>
                    <input type="hidden" name="table_slug" value="<?php echo esc_attr( $slug ); ?>" />
                    
                    <!-- COLORS SECTION -->
                    <h2><?php _e( '🎨 Colors', 'wpdm' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label><?php _e( 'Header Background', 'wpdm' ); ?></label>
                            </th>
                            <td>
                                <div class="wpdm-color-input-group" style="display: flex; align-items: center; gap: 10px;">
                                    <input type="text" name="styles[header_bg]" 
                                           value="<?php echo esc_attr( $styles['header_bg'] ); ?>" 
                                           class="regular-text wpdm-color-text" 
                                           placeholder="#0073aa" />
                                    <input type="color" 
                                           value="<?php echo ! empty( $styles['header_bg'] ) ? esc_attr( $styles['header_bg'] ) : '#ffffff'; ?>" 
                                           class="wpdm-color-picker-native"
                                           style="height: 30px; width: 50px; padding: 0; border: 0;" />
                                </div>
                                <p class="description"><?php _e( 'Default: #0073aa', 'wpdm' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label><?php _e( 'Header Text Color', 'wpdm' ); ?></label>
                            </th>
                            <td>
                                <div class="wpdm-color-input-group" style="display: flex; align-items: center; gap: 10px;">
                                    <input type="text" name="styles[header_text]" 
                                           value="<?php echo esc_attr( $styles['header_text'] ); ?>" 
                                           class="regular-text wpdm-color-text" 
                                           placeholder="#ffffff" />
                                    <input type="color" 
                                           value="<?php echo ! empty( $styles['header_text'] ) ? esc_attr( $styles['header_text'] ) : '#000000'; ?>" 
                                           class="wpdm-color-picker-native"
                                           style="height: 30px; width: 50px; padding: 0; border: 0;" />
                                </div>
                                <p class="description"><?php _e( 'Default: #ffffff', 'wpdm' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label><?php _e( 'Row Even Color', 'wpdm' ); ?></label>
                            </th>
                            <td>
                                <div class="wpdm-color-input-group" style="display: flex; align-items: center; gap: 10px;">
                                    <input type="text" name="styles[row_even]" 
                                           value="<?php echo esc_attr( $styles['row_even'] ); ?>" 
                                           class="regular-text wpdm-color-text" 
                                           placeholder="#f9f9f9" />
                                    <input type="color" 
                                           value="<?php echo ! empty( $styles['row_even'] ) ? esc_attr( $styles['row_even'] ) : '#ffffff'; ?>" 
                                           class="wpdm-color-picker-native"
                                           style="height: 30px; width: 50px; padding: 0; border: 0;" />
                                </div>
                                <p class="description"><?php _e( 'Default: #f9f9f9', 'wpdm' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label><?php _e( 'Row Odd Color', 'wpdm' ); ?></label>
                            </th>
                            <td>
                                <div class="wpdm-color-input-group" style="display: flex; align-items: center; gap: 10px;">
                                    <input type="text" name="styles[row_odd]" 
                                           value="<?php echo esc_attr( $styles['row_odd'] ); ?>" 
                                           class="regular-text wpdm-color-text" 
                                           placeholder="#ffffff" />
                                    <input type="color" 
                                           value="<?php echo ! empty( $styles['row_odd'] ) ? esc_attr( $styles['row_odd'] ) : '#f9f9f9'; ?>" 
                                           class="wpdm-color-picker-native"
                                           style="height: 30px; width: 50px; padding: 0; border: 0;" />
                                </div>
                                <p class="description"><?php _e( 'Default: #ffffff', 'wpdm' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label><?php _e( 'Border Color', 'wpdm' ); ?></label>
                            </th>
                            <td>
                                <div class="wpdm-color-input-group" style="display: flex; align-items: center; gap: 10px;">
                                    <input type="text" name="styles[border_color]" 
                                           value="<?php echo esc_attr( $styles['border_color'] ); ?>" 
                                           class="regular-text wpdm-color-text" 
                                           placeholder="#dddddd" />
                                    <input type="color" 
                                           value="<?php echo ! empty( $styles['border_color'] ) ? esc_attr( $styles['border_color'] ) : '#cccccc'; ?>" 
                                           class="wpdm-color-picker-native"
                                           style="height: 30px; width: 50px; padding: 0; border: 0;" />
                                </div>
                                <p class="description"><?php _e( 'Default: #dddddd', 'wpdm' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label><?php _e( 'Row Hover Color', 'wpdm' ); ?></label>
                            </th>
                            <td>
                                <div class="wpdm-color-input-group" style="display: flex; align-items: center; gap: 10px;">
                                    <input type="text" name="styles[row_hover]" 
                                           value="<?php echo esc_attr( $styles['row_hover'] ?? '' ); ?>" 
                                           class="regular-text wpdm-color-text" 
                                           placeholder="#e8f4f8" />
                                    <input type="color" 
                                           value="<?php echo ! empty( $styles['row_hover'] ) ? esc_attr( $styles['row_hover'] ) : '#e8f4f8'; ?>" 
                                           class="wpdm-color-picker-native"
                                           style="height: 30px; width: 50px; padding: 0; border: 0;" />
                                </div>
                                <p class="description"><?php _e( 'Default: #e8f4f8 (light blue)', 'wpdm' ); ?></p>
                            </td>
                        </tr>
                    </table>
                    
                    <!-- TYPOGRAPHY SECTION -->
                    <h2 style="margin-top: 30px;"><?php _e( '✏️ Typography', 'wpdm' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label><?php _e( 'Font Family', 'wpdm' ); ?></label>
                            </th>
                            <td>
                                <select name="styles[font_family]" class="regular-text">
                                    <option value="inherit" <?php selected( $styles['font_family'] ?? 'inherit', 'inherit' ); ?>>Default (Inherit)</option>
                                    <option value="Arial, Helvetica, sans-serif" <?php selected( $styles['font_family'] ?? '', 'Arial, Helvetica, sans-serif' ); ?>>Arial, Helvetica, sans-serif</option>
                                    <option value="'Times New Roman', Times, serif" <?php selected( $styles['font_family'] ?? '', "'Times New Roman', Times, serif" ); ?>>Times New Roman, Times, serif</option>
                                    <option value="'Courier New', Courier, monospace" <?php selected( $styles['font_family'] ?? '', "'Courier New', Courier, monospace" ); ?>>Courier New, Courier, monospace</option>
                                    <option value="Verdana, Geneva, sans-serif" <?php selected( $styles['font_family'] ?? '', 'Verdana, Geneva, sans-serif' ); ?>>Verdana, Geneva, sans-serif</option>
                                    <option value="Tahoma, Geneva, sans-serif" <?php selected( $styles['font_family'] ?? '', 'Tahoma, Geneva, sans-serif' ); ?>>Tahoma, Geneva, sans-serif</option>
                                    <option value="Georgia, serif" <?php selected( $styles['font_family'] ?? '', 'Georgia, serif' ); ?>>Georgia, serif</option>
                                    <option value="'Trebuchet MS', Helvetica, sans-serif" <?php selected( $styles['font_family'] ?? '', "'Trebuchet MS', Helvetica, sans-serif" ); ?>>Trebuchet MS, Helvetica, sans-serif</option>
                                    <option value="'Lucida Sans Unicode', 'Lucida Grande', sans-serif" <?php selected( $styles['font_family'] ?? '', "'Lucida Sans Unicode', 'Lucida Grande', sans-serif" ); ?>>Lucida Sans Unicode, Lucida Grande, sans-serif</option>
                                </select>
                                <p class="description"><?php _e( 'Default: Inherit from theme', 'wpdm' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label><?php _e( 'Header Font Size', 'wpdm' ); ?></label>
                            </th>
                            <td>
                                <input type="number" name="styles[header_font_size]" 
                                       value="<?php echo esc_attr( $styles['header_font_size'] ?? '14' ); ?>" 
                                       class="small-text" min="10" max="50" step="1" 
                                       placeholder="14" /> px
                                <p class="description"><?php _e( 'Default: 14px', 'wpdm' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label><?php _e( 'Row Font Size', 'wpdm' ); ?></label>
                            </th>
                            <td>
                                <input type="number" name="styles[row_font_size]" 
                                       value="<?php echo esc_attr( $styles['row_font_size'] ?? '14' ); ?>" 
                                       class="small-text" min="10" max="50" step="1" 
                                       placeholder="14" /> px
                                <p class="description"><?php _e( 'Default: 14px', 'wpdm' ); ?></p>
                            </td>
                        </tr>
                    </table>
                    
                    <!-- LAYOUT SECTION -->
                    <h2 style="margin-top: 30px;"><?php _e( '📐 Layout & Spacing', 'wpdm' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label><?php _e( 'Border Radius', 'wpdm' ); ?></label>
                            </th>
                            <td>
                                <input type="number" name="styles[border_radius]" 
                                       value="<?php echo esc_attr( $styles['border_radius'] ?? '4' ); ?>" 
                                       class="small-text" min="0" max="50" step="1" 
                                       placeholder="4" /> px
                                <p class="description"><?php _e( 'Default: 4px - Rounded corners for table, buttons, and inputs', 'wpdm' ); ?></p>
                            </td>
                        </tr>
                    </table>
                    
                    <!-- ADVANCED SECTION -->
                    <h2 style="margin-top: 30px;"><?php _e( '⚙️ Advanced', 'wpdm' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label><?php _e( 'Custom CSS', 'wpdm' ); ?></label>
                            </th>
                            <td>
                                <textarea name="styles[custom_css]" 
                                          rows="10" 
                                          class="large-text code"><?php echo esc_textarea( $styles['custom_css'] ); ?></textarea>
                                <p class="description"><?php _e( 'Add custom CSS for this table', 'wpdm' ); ?></p>
                            </td>
                        </tr>
                    </table>
                    
                    <p class="submit">
                        <input type="submit" name="wpdm_save_styles" class="button button-primary" 
                               value="<?php esc_attr_e( 'Save Styles', 'wpdm' ); ?>" />
                        <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $slug ); ?>&data_tab=styling&wpdm_reset_styles=1&_wpnonce=<?php echo wp_create_nonce( 'wpdm_reset_styles_' . $slug ); ?>" 
                           class="button" 
                           onclick="return confirm('<?php esc_attr_e( 'Are you sure you want to reset all styles to defaults?', 'wpdm' ); ?>');"
                           style="margin-left: 10px;">
                            <?php _e( '↺ Reset to Defaults', 'wpdm' ); ?>
                        </a>
                    </p>
                </form>
                
            <?php elseif ( $current_tab === 'schema' ) : ?>
                <!-- Schema Tab -->
                <?php
                $schema = WPDM_DB::get_schema( $slug );
                $editing_field = isset( $_GET['edit_field'] ) ? sanitize_key( $_GET['edit_field'] ) : '';
                ?>
                
                <div class="wpdm-schema-section">
                    <h2><?php _e( 'Table Schema Management', 'wpdm' ); ?></h2>
                    <p class="description">
                        <?php _e( 'Add, edit, or remove fields from this table. Changes take effect immediately.', 'wpdm' ); ?>
                    </p>
                    
                    <!-- Current Fields -->
                    <h3><?php _e( 'Current Fields', 'wpdm' ); ?></h3>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th style="width: 13%;"><?php _e( 'Field Name (Slug)', 'wpdm' ); ?></th>
                                <th style="width: 17%;"><?php _e( 'Label', 'wpdm' ); ?></th>
                                <th style="width: 10%;"><?php _e( 'Type', 'wpdm' ); ?></th>
                                <th style="width: 12%;"><?php _e( 'Database Type', 'wpdm' ); ?></th>
                                <th style="width: 8%;"><?php _e( 'Required', 'wpdm' ); ?></th>
                                <th style="width: 8%;"><?php _e( 'Searchable', 'wpdm' ); ?></th>
                                <th style="width: 9%;"><?php _e( 'Displayable', 'wpdm' ); ?></th>
                                <th style="width: 7%;"><?php _e( 'Order', 'wpdm' ); ?></th>
                                <th style="width: 16%;"><?php _e( 'Actions', 'wpdm' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            // System fields (non-editable)
                            $system_fields = [
                                [ 'name' => 'id', 'label' => 'ID', 'type' => 'Auto-increment', 'db_type' => 'BIGINT UNSIGNED' ],
                                [ 'name' => 'created_at', 'label' => 'Created At', 'type' => 'Timestamp', 'db_type' => 'TIMESTAMP' ],
                                [ 'name' => 'status', 'label' => 'Status', 'type' => 'Boolean', 'db_type' => 'TINYINT' ],
                            ];
                            
                            foreach ( $system_fields as $field ) :
                            ?>
                                <tr style="background: #f0f0f1;">
                                    <td><code><?php echo esc_html( $field['name'] ); ?></code></td>
                                    <td><?php echo esc_html( $field['label'] ); ?></td>
                                    <td><em><?php echo esc_html( $field['type'] ); ?></em></td>
                                    <td><code><?php echo esc_html( $field['db_type'] ); ?></code></td>
                                    <td>—</td>
                                    <td>—</td>
                                    <td>—</td>
                                    <td>—</td>
                                    <td><em style="color: #999;"><?php _e( 'System field', 'wpdm' ); ?></em></td>
                                </tr>
                            <?php endforeach; ?>
                            
                            
                            <?php
                            $total_fields = count( $schema );
                            $field_index = 0;
                            foreach ( $schema as $field ) :
                                $field_name = $field['name'];
                                $field_label = $field['metadata']['label'] ?? $field_name;
                                $field_type = $field['metadata']['type'] ?? 'text';
                                $db_type = $field['type'];
                                $is_required = ! empty( $field['metadata']['is_required'] );
                                $is_searchable = ! empty( $field['metadata']['is_searchable'] );
                                $is_displayable = ! empty( $field['metadata']['is_displayable'] );
                                
                                $is_first = ( $field_index === 0 );
                                $is_last = ( $field_index === $total_fields - 1 );
                                $field_index++;
                                ?>
                                <tr>
                                    <td><code><?php echo esc_html( $field_name ); ?></code></td>
                                    <td><?php echo esc_html( $field_label ); ?></td>
                                    <td><?php echo esc_html( ucfirst( $field_type ) ); ?></td>
                                    <td><code><?php echo esc_html( $db_type ); ?></code></td>
                                    <td>
                                        <?php if ( $is_required ) : ?>
                                            <span style="color: #d63638;">⚠️ <?php _e( 'Yes', 'wpdm' ); ?></span>
                                        <?php else : ?>
                                            <span style="color: #999;">— <?php _e( 'No', 'wpdm' ); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ( $is_searchable ) : ?>
                                            <span style="color: #00a32a;">✓ <?php _e( 'Yes', 'wpdm' ); ?></span>
                                        <?php else : ?>
                                            <span style="color: #999;">✗ <?php _e( 'No', 'wpdm' ); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ( $is_displayable ) : ?>
                                            <span style="color: #00a32a;">✓ <?php _e( 'Yes', 'wpdm' ); ?></span>
                                        <?php else : ?>
                                            <span style="color: #999;">✗ <?php _e( 'No', 'wpdm' ); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: center;">
                                        <?php if ( ! $is_first ) : ?>
                                            <a href="<?php echo wp_nonce_url( admin_url( 'admin.php?page=wp-database-maker&view=manage&action=move_field_up&slug=' . $slug . '&field=' . $field_name . '&data_tab=schema' ), 'wpdm_move_field_' . $field_name ); ?>" 
                                               class="button button-small" title="<?php esc_attr_e( 'Move Up', 'wpdm' ); ?>">
                                                ⬆️
                                            </a>
                                        <?php endif; ?>
                                        <?php if ( ! $is_last ) : ?>
                                            <a href="<?php echo wp_nonce_url( admin_url( 'admin.php?page=wp-database-maker&view=manage&action=move_field_down&slug=' . $slug . '&field=' . $field_name . '&data_tab=schema' ), 'wpdm_move_field_' . $field_name ); ?>" 
                                               class="button button-small" title="<?php esc_attr_e( 'Move Down', 'wpdm' ); ?>">
                                                ⬇️
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $slug ); ?>&data_tab=schema&edit_field=<?php echo esc_attr( $field_name ); ?>" 
                                           class="button button-small">
                                            ✏️ <?php _e( 'Edit', 'wpdm' ); ?>
                                        </a>
                                        <a href="<?php echo wp_nonce_url( admin_url( 'admin.php?page=wp-database-maker&view=manage&action=remove_field&slug=' . $slug . '&field=' . $field_name ), 'wpdm_remove_field_' . $field_name ); ?>" 
                                           class="button button-small wpdm-delete-field"
                                           data-field="<?php echo esc_attr( $field_label ); ?>"
                                           onclick="return confirm('<?php echo esc_js( sprintf( __( 'Are you sure you want to delete the field \"%s\"? All data in this field will be permanently lost!', 'wpdm' ), $field_label ) ); ?>');">
                                            🗑️ <?php _e( 'Delete', 'wpdm' ); ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <hr style="margin: 30px 0;">
                    
                    <?php if ( $editing_field ) : ?>
                        <!-- Edit Field Form -->
                        <?php
                        $field_to_edit = null;
                        foreach ( $schema as $f ) {
                            if ( $f['name'] === $editing_field ) {
                                $field_to_edit = $f;
                                break;
                            }
                        }
                        
                        if ( $field_to_edit ) :
                        ?>
                            <h3><?php _e( 'Edit Field', 'wpdm' ); ?>: <?php echo esc_html( $field_to_edit['metadata']['label'] ?? $editing_field ); ?></h3>
                            
                            <form method="post" action="">
                                <?php wp_nonce_field( 'wpdm_edit_field' ); ?>
                                <input type="hidden" name="action" value="edit_field" />
                                <input type="hidden" name="old_field_name" value="<?php echo esc_attr( $editing_field ); ?>" />
                                
                                <table class="form-table">
                                    
                                    <!-- Field Options -->
                                    <tr>
                                        <th scope="row">
                                            <?php _e( 'Field Options', 'wpdm' ); ?>
                                        </th>
                                        <td>
                                            <label>
                                                <input type="checkbox" name="is_required" value="1" 
                                                       <?php checked( ! empty( $field_to_edit['metadata']['is_required'] ) ); ?> />
                                                <?php _e( '⚠️ Required - Field must have a value', 'wpdm' ); ?>
                                            </label>
                                            <br>
                                            <label>
                                                <input type="checkbox" name="is_searchable" value="1" 
                                                       <?php checked( ! empty( $field_to_edit['metadata']['is_searchable'] ) ); ?> />
                                                <?php _e( 'Searchable - Include in search functionality', 'wpdm' ); ?>
                                            </label>
                                            <br>
                                            <label>
                                                <input type="checkbox" name="is_displayable" value="1" 
                                                       <?php checked( ! empty( $field_to_edit['metadata']['is_displayable'] ) ); ?> />
                                                <?php _e( 'Displayable - Show in frontend table', 'wpdm' ); ?>
                                            </label>
                                        </td>
                                    </tr>
                                    
                                    <tr>
                                        <th scope="row">
                                            <label for="field_name"><?php _e( 'Field Name (Slug)', 'wpdm' ); ?> *</label>
                                        </th>
                                        <td>
                                            <input type="text" id="field_name" name="field_name" 
                                                   value="<?php echo esc_attr( $editing_field ); ?>" 
                                                   class="regular-text" required pattern="[a-z0-9_]+" />
                                            <p class="description"><?php _e( 'Renaming will preserve all data. Lowercase, numbers, underscores only.', 'wpdm' ); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="field_label"><?php _e( 'Field Label', 'wpdm' ); ?> *</label>
                                        </th>
                                        <td>
                                            <input type="text" id="field_label" name="field_label" 
                                                   value="<?php echo esc_attr( $field_to_edit['metadata']['label'] ?? '' ); ?>" 
                                                   class="regular-text" required />
                                            <p class="description"><?php _e( 'Human-readable label shown in forms and tables.', 'wpdm' ); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="field_type"><?php _e( 'Field Type', 'wpdm' ); ?></label>
                                        </th>
                                        <td>
                                            <select id="field_type" name="field_type" class="regular-text">
                                                <?php
                                                $types = [ 'text', 'textarea', 'number', 'integer', 'email', 'url', 'date', 'image', 'checkbox', 'dropdown' ];
                                                $current_type = $field_to_edit['metadata']['type'] ?? 'text';
                                                foreach ( $types as $type ) {
                                                    printf(
                                                        '<option value="%s"%s>%s</option>',
                                                        esc_attr( $type ),
                                                        selected( $current_type, $type, false ),
                                                        esc_html( ucfirst( $type ) )
                                                    );
                                                }
                                                ?>
                                            </select>
                                            <p class="description" style="color: #d63638;">
                                                <?php _e( '⚠️ Warning: Changing type may cause data incompatibility. Existing data is not automatically converted.', 'wpdm' ); ?>
                                            </p>
                                        </td>
                                    </tr>
                                    
                                    <!-- Text Size (for text fields) -->
                                    <tr class="wpdm-text-size-field" style="display: none;">
                                        <th scope="row">
                                            <label for="text_size"><?php _e( 'Text Size', 'wpdm' ); ?></label>
                                        </th>
                                        <td>
                                            <select id="text_size" name="text_size" class="regular-text">
                                                <option value="255">VARCHAR(255)</option>
                                                <option value="100">VARCHAR(100)</option>
                                                <option value="500">VARCHAR(500)</option>
                                                <option value="TEXT">TEXT (unlimited)</option>
                                            </select>
                                        </td>
                                    </tr>
                                    
                                    <!-- Integer Size (for integer fields) -->
                                    <tr class="wpdm-int-size-field" style="display: none;">
                                        <th scope="row">
                                            <label for="int_size"><?php _e( 'Integer Size', 'wpdm' ); ?></label>
                                        </th>
                                        <td>
                                            <select id="int_size" name="int_size" class="regular-text">
                                                <option value="TINYINT">TINYINT (-128 to 127)</option>
                                                <option value="SMALLINT">SMALLINT (-32K to 32K)</option>
                                                <option value="MEDIUMINT">MEDIUMINT (-8M to 8M)</option>
                                                <option value="INT">INT (-2B to 2B)</option>
                                                <option value="BIGINT" selected>BIGINT (default, very large)</option>
                                            </select>
                                        </td>
                                    </tr>
                                    
                                    <!-- Decimal Options (for number fields) -->
                                    <tr class="wpdm-decimal-options-field" style="display: none;">
                                        <th scope="row">
                                            <label><?php _e( 'Decimal Options', 'wpdm' ); ?></label>
                                        </th>
                                        <td>
                                            <label for="decimal_precision"><?php _e( 'Precision (total digits):', 'wpdm' ); ?></label>
                                            <input type="number" id="decimal_precision" name="decimal_precision" 
                                                   value="10" min="1" max="65" style="width: 80px;" />
                                            <br>
                                            <label for="decimal_scale"><?php _e( 'Scale (decimal places):', 'wpdm' ); ?></label>
                                            <input type="number" id="decimal_scale" name="decimal_scale" 
                                                   value="2" min="0" max="30" style="width: 80px;" />
                                            <p class="description"><?php _e( 'E.g., DECIMAL(10,2) stores up to 99999999.99', 'wpdm' ); ?></p>
                                        </td>
                                    </tr>
                                    
                                    <!-- Dropdown Options (for dropdown fields) -->
                                    <tr class="wpdm-dropdown-options-field" style="display: none;">
                                        <th scope="row">
                                            <label for="dropdown_options"><?php _e( 'Dropdown Options', 'wpdm' ); ?></label>
                                        </th>
                                        <td>
                                            <textarea id="dropdown_options" name="dropdown_options" 
                                                      class="large-text" rows="4" 
                                                      placeholder="<?php esc_attr_e( 'One option per line', 'wpdm' ); ?>"><?php 
                                                if ( ! empty( $field_to_edit['metadata']['options'] ) && is_array( $field_to_edit['metadata']['options'] ) ) {
                                                    echo esc_textarea( implode( "\n", $field_to_edit['metadata']['options'] ) );
                                                }
                                            ?></textarea>
                                            <p class="description"><?php _e( 'Enter one option per line.', 'wpdm' ); ?></p>
                                        </td>
                                    </tr>
                                </table>
                                
                                <script>
                                document.addEventListener('DOMContentLoaded', function() {
                                    const typeSelect = document.getElementById('field_type');
                                    const textSizeRow = document.querySelector('.wpdm-text-size-field');
                                    const intSizeRow = document.querySelector('.wpdm-int-size-field');
                                    const decimalRow = document.querySelector('.wpdm-decimal-options-field');
                                    const dropdownRow = document.querySelector('.wpdm-dropdown-options-field');
                                    const dropdownTextarea = document.getElementById('dropdown_options');
                                    
                                    function toggleFields() {
                                        const type = typeSelect.value;
                                        
                                        // Hide all conditional fields first
                                        textSizeRow.style.display = 'none';
                                        intSizeRow.style.display = 'none';
                                        decimalRow.style.display = 'none';
                                        dropdownRow.style.display = 'none';
                                        
                                        // Show relevant fields
                                        if (type === 'text') {
                                            textSizeRow.style.display = 'table-row';
                                        } else if (type === 'integer') {
                                            intSizeRow.style.display = 'table-row';
                                        } else if (type === 'number') {
                                            decimalRow.style.display = 'table-row';
                                        } else if (type === 'dropdown') {
                                            dropdownRow.style.display = 'table-row';
                                        }
                                    }
                                    
                                    typeSelect.addEventListener('change', toggleFields);
                                    toggleFields(); // Initial state
                                    
                                    // Show dropdown options if they exist (for edit mode)
                                    if (typeSelect.value === 'dropdown' && dropdownTextarea.value.trim() !== '') {
                                        dropdownRow.style.display = 'table-row';
                                    }
                                });
                                </script>
                                
                                <p class="submit">
                                    <input type="submit" name="submit" class="button button-primary" value="<?php esc_attr_e( 'Update Field', 'wpdm' ); ?>" />
                                    <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $slug ); ?>&data_tab=schema" class="button">
                                        <?php _e( 'Cancel', 'wpdm' ); ?>
                                    </a>
                                </p>
                            </form>
                        <?php endif; ?>
                        
                    <?php else : ?>
                        <!-- Add New Field Form -->
                        <h3><?php _e( '➕ Add New Field', 'wpdm' ); ?></h3>
                        
                        <form method="post" action="">
                            <?php wp_nonce_field( 'wpdm_add_field' ); ?>
                            <input type="hidden" name="action" value="add_field" />
                            
                            <table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="new_field_name"><?php _e( 'Field Name (Slug)', 'wpdm' ); ?> *</label>
                                    </th>
                                    <td>
                                        <input type="text" id="new_field_name" name="field_name" 
                                               class="regular-text" required pattern="[a-z0-9_]+" 
                                               placeholder="e.g., phone_number" />
                                        <p class="description"><?php _e( 'Lowercase, numbers, underscores only. Cannot be changed later.', 'wpdm' ); ?></p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="new_field_label"><?php _e( 'Field Label', 'wpdm' ); ?> *</label>
                                    </th>
                                    <td>
                                        <input type="text" id="new_field_label" name="field_label" 
                                               class="regular-text" required 
                                               placeholder="e.g., Phone Number" />
                                        <p class="description"><?php _e( 'Human-readable label.', 'wpdm' ); ?></p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="new_field_type"><?php _e( 'Field Type', 'wpdm' ); ?> *</label>
                                    </th>
                                    <td>
                                        <select id="new_field_type" name="field_type" class="regular-text" required>
                                            <option value="text">Text</option>
                                            <option value="textarea">Textarea</option>
                                            <option value="number">Number (Decimal)</option>
                                            <option value="integer">Integer</option>
                                            <option value="email">Email</option>
                                            <option value="url">URL</option>
                                            <option value="date">Date</option>
                                            <option value="image">Image</option>
                                            <option value="checkbox">Checkbox</option>
                                            <option value="dropdown">Dropdown</option>
                                        </select>
                                    </td>
                                </tr>
                                
                                <!-- Text Size (for text fields) -->
                                <tr class="wpdm-new-text-size-field" style="display: none;">
                                    <th scope="row">
                                        <label for="new_text_size"><?php _e( 'Text Size', 'wpdm' ); ?></label>
                                    </th>
                                    <td>
                                        <select id="new_text_size" name="text_size" class="regular-text">
                                            <option value="255">VARCHAR(255)</option>
                                            <option value="100">VARCHAR(100)</option>
                                            <option value="500">VARCHAR(500)</option>
                                            <option value="TEXT">TEXT (unlimited)</option>
                                        </select>
                                    </td>
                                </tr>
                                
                                <!-- Integer Size (for integer fields) -->
                                <tr class="wpdm-new-int-size-field" style="display: none;">
                                    <th scope="row">
                                        <label for="new_int_size"><?php _e( 'Integer Size', 'wpdm' ); ?></label>
                                    </th>
                                    <td>
                                        <select id="new_int_size" name="int_size" class="regular-text">
                                            <option value="TINYINT">TINYINT (-128 to 127)</option>
                                            <option value="SMALLINT">SMALLINT (-32K to 32K)</option>
                                            <option value="MEDIUMINT">MEDIUMINT (-8M to 8M)</option>
                                            <option value="INT">INT (-2B to 2B)</option>
                                            <option value="BIGINT" selected>BIGINT (default, very large)</option>
                                        </select>
                                    </td>
                                </tr>
                                
                                <!-- Decimal Options (for number fields) -->
                                <tr class="wpdm-new-decimal-options-field" style="display: none;">
                                    <th scope="row">
                                        <label><?php _e( 'Decimal Options', 'wpdm' ); ?></label>
                                    </th>
                                    <td>
                                        <label for="new_decimal_precision"><?php _e( 'Precision (total digits):', 'wpdm' ); ?></label>
                                        <input type="number" id="new_decimal_precision" name="decimal_precision" 
                                               value="10" min="1" max="65" style="width: 80px;" />
                                        <br>
                                        <label for="new_decimal_scale"><?php _e( 'Scale (decimal places):', 'wpdm' ); ?></label>
                                        <input type="number" id="new_decimal_scale" name="decimal_scale" 
                                               value="2" min="0" max="30" style="width: 80px;" />
                                        <p class="description"><?php _e( 'E.g., DECIMAL(10,2) stores up to 99999999.99', 'wpdm' ); ?></p>
                                    </td>
                                </tr>
                                
                                <!-- Dropdown Options (for dropdown fields) -->
                                <tr class="wpdm-new-dropdown-options-field" style="display: none;">
                                    <th scope="row">
                                        <label for="new_dropdown_options"><?php _e( 'Dropdown Options', 'wpdm' ); ?></label>
                                    </th>
                                    <td>
                                        <textarea id="new_dropdown_options" name="dropdown_options" 
                                                  class="large-text" rows="4" 
                                                  placeholder="<?php esc_attr_e( 'One option per line', 'wpdm' ); ?>"></textarea>
                                        <p class="description"><?php _e( 'Enter one option per line.', 'wpdm' ); ?></p>
                                    </td>
                                </tr>
                            </table>
                            
                            <script>
                            document.addEventListener('DOMContentLoaded', function() {
                                const newTypeSelect = document.getElementById('new_field_type');
                                const newTextSizeRow = document.querySelector('.wpdm-new-text-size-field');
                                const newIntSizeRow = document.querySelector('.wpdm-new-int-size-field');
                                const newDecimalRow = document.querySelector('.wpdm-new-decimal-options-field');
                                const newDropdownRow = document.querySelector('.wpdm-new-dropdown-options-field');
                                
                                function toggleNewFields() {
                                    const type = newTypeSelect.value;
                                    
                                    // Hide all first
                                    newTextSizeRow.style.display = 'none';
                                    newIntSizeRow.style.display = 'none';
                                    newDecimalRow.style.display = 'none';
                                    newDropdownRow.style.display = 'none';
                                    
                                    // Show relevant
                                    if (type === 'text') {
                                        newTextSizeRow.style.display = 'table-row';
                                    } else if (type === 'integer') {
                                        newIntSizeRow.style.display = 'table-row';
                                    } else if (type === 'number') {
                                        newDecimalRow.style.display = 'table-row';
                                    } else if (type === 'dropdown') {
                                        newDropdownRow.style.display = 'table-row';
                                    }
                                }
                                
                                newTypeSelect.addEventListener('change', toggleNewFields);
                                toggleNewFields(); // Initial state
                            });
                            </script>
                            
                            <p class="submit">
                                <input type="submit" name="submit" class="button button-primary" value="<?php esc_attr_e( 'Add Field', 'wpdm' ); ?>" />
                            </p>
                        </form>
                    <?php endif; ?>
                </div>
                
            <?php elseif ( $current_tab === 'settings' ) : ?>
                <!-- Settings Tab -->
                <div class="wpdm-settings-section">
                    <h2><?php _e( 'Table Settings', 'wpdm' ); ?></h2>
                    
                    <div class="wpdm-table-info">
                        <p>
                            <strong><?php _e( 'Table Info:', 'wpdm' ); ?></strong><br>
                            <?php _e( 'Slug:', 'wpdm' ); ?> <code><?php echo esc_html( $slug ); ?></code><br>
                            <?php _e( 'Database Name:', 'wpdm' ); ?> <code><?php echo esc_html( WPDM_DB::get_table_name( $slug ) ); ?></code>
                        </p>
                    </div>
                    
                    <?php
                    // Get table statistics for backup section
                    global $wpdb;
                    $table_name = WPDM_DB::get_table_name( $slug );
                    $total_records = $wpdb->get_var( "SELECT COUNT(*) FROM `{$table_name}`" );
                    ?>
                    
                    <!-- Backup Section -->
                    <div class="wpdm-backup-section" style="background: #fff; padding: 20px; border: 1px solid #ccd0d4; border-radius: 4px; margin-top: 30px;">
                        <h2>💾 <?php _e( 'Backup Table', 'wpdm' ); ?></h2>
                        <p class="description"><?php _e( 'Create a backup of your table structure and/or data in JSON format.', 'wpdm' ); ?></p>
                        
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 20px;">
                            <!-- Schema Backup -->
                            <div style="border: 1px solid #ddd; padding: 15px; border-radius: 4px;">
                                <h3 style="margin-top: 0;">📋 <?php _e( 'Schema Only Backup', 'wpdm' ); ?></h3>
                                <p class="description"><?php _e( 'Exports table structure, field definitions, metadata, and styling.', 'wpdm' ); ?></p>
                                <p class="description" style="color: #666;">
                                    <?php _e( 'File size: ~10-50 KB', 'wpdm' ); ?>
                                </p>
                                
                                <form method="post" action="" style="margin-top: 15px;">
                                    <?php wp_nonce_field( 'wpdm_backup_schema_' . $slug ); ?>
                                    <input type="hidden" name="action" value="backup_schema" />
                                    <input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
                                    
                                    <button type="submit" class="button button-secondary button-large" style="width: 100%;">
                                        📋 <?php _e( 'Download Schema Backup', 'wpdm' ); ?>
                                    </button>
                                </form>
                            </div>
                            
                            <!-- Full Backup -->
                            <div style="border: 1px solid #ddd; padding: 15px; border-radius: 4px; background: #f9f9f9;">
                                <h3 style="margin-top: 0;">💾 <?php _e( 'Full Backup (Schema + Data)', 'wpdm' ); ?></h3>
                                <p class="description"><?php _e( 'Exports everything including all records.', 'wpdm' ); ?></p>
                                <p class="description" style="color: #d63638;">
                                    ⚠️ <?php printf( __( 'Current records: %s', 'wpdm' ), '<strong>' . number_format( $total_records ) . '</strong>' ); ?>
                                </p>
                                
                                <form method="post" action="" style="margin-top: 15px;">
                                    <?php wp_nonce_field( 'wpdm_backup_full_' . $slug ); ?>
                                    <input type="hidden" name="action" value="backup_full" />
                                    <input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
                                    
                                    <button type="submit" class="button button-primary button-large" style="width: 100%;">
                                        💾 <?php _e( 'Download Full Backup', 'wpdm' ); ?>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Restore Section -->
                    <div class="wpdm-restore-section" style="background: #fff; padding: 20px; border: 1px solid #ccd0d4; border-radius: 4px; margin-top: 20px;">
                        <h2>♻️ <?php _e( 'Restore from Backup', 'wpdm' ); ?></h2>
                        <p class="description"><?php _e( 'Upload a backup file to restore a table. Accepts JSON backup files created by this plugin.', 'wpdm' ); ?></p>
                        
                        <form method="post" action="" enctype="multipart/form-data" style="margin-top: 15px;">
                            <?php wp_nonce_field( 'wpdm_restore' ); ?>
                            <input type="hidden" name="action" value="restore" />
                            
                            <table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="backup_file"><?php _e( 'Backup File', 'wpdm' ); ?></label>
                                    </th>
                                    <td>
                                        <input type="file" 
                                               name="backup_file" 
                                               id="backup_file" 
                                               accept=".json" 
                                               required 
                                               style="width: 100%; max-width: 400px;" />
                                        <p class="description"><?php _e( 'Select a JSON backup file (.json)', 'wpdm' ); ?></p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><?php _e( 'Options', 'wpdm' ); ?></th>
                                    <td>
                                        <label>
                                            <input type="checkbox" name="overwrite_existing" value="1" />
                                            <?php _e( 'Overwrite existing table if it exists', 'wpdm' ); ?>
                                        </label>
                                        <p class="description" style="color: #d63638;">
                                            ⚠️ <?php _e( 'Warning: This will permanently delete the existing table and all its data before restoring.', 'wpdm' ); ?>
                                        </p>
                                    </td>
                                </tr>
                            </table>
                            
                            <p class="submit">
                                <button type="submit" name="wpdm_restore" class="button button-primary button-large">
                                    ♻️ <?php _e( 'Restore from Backup', 'wpdm' ); ?>
                                </button>
                            </p>
                        </form>
                    </div>
                    
                    <div class="wpdm-danger-zone" style="border: 2px solid #dc3232; padding: 20px; border-radius: 4px; background: #fff8f8; margin-top: 30px;">
                        <h3 style="color: #dc3232; margin-top: 0;">
                            ⚠️ <?php _e( 'Danger Zone', 'wpdm' ); ?>
                        </h3>
                        
                        <p style="margin-bottom: 20px;">
                            <strong><?php _e( 'Warning:', 'wpdm' ); ?></strong> 
                            <?php _e( 'Deleting the table is permanent and cannot be undone. All data will be lost forever.', 'wpdm' ); ?>
                        </p>
                        
                        <div style="background: #fff; padding: 15px; border-left: 4px solid #dc3232; margin-bottom: 20px;">
                            <p style="margin: 0;"><strong><?php _e( 'Items to be deleted:', 'wpdm' ); ?></strong></p>
                            <ul style="margin: 10px 0 0 20px;">
                                <li><?php _e( 'All table records', 'wpdm' ); ?></li>
                                <li><?php _e( 'Schema and settings', 'wpdm' ); ?></li>
                                <li><?php _e( 'Styles and formatting', 'wpdm' ); ?></li>
                                <li><?php _e( 'Database table', 'wpdm' ); ?></li>
                            </ul>
                        </div>
                        
                        <?php if ( isset( $_GET['confirm_delete'] ) && $_GET['confirm_delete'] === 'yes' ) : ?>
                            <!-- Step 2: Final confirmation -->
                            <div style="background: #fff; padding: 20px; border: 3px solid #dc3232; margin-bottom: 20px;">
                                <h4 style="color: #dc3232; margin-top: 0;">
                                    ⚠️⚠️⚠️ <?php _e( 'FINAL CONFIRMATION', 'wpdm' ); ?> ⚠️⚠️⚠️
                                </h4>
                                <p style="font-size: 16px; font-weight: bold;">
                                    <?php _e( 'Are you 100% sure you want to PERMANENTLY delete this table?', 'wpdm' ); ?>
                                </p>
                                <p><?php _e( 'This action CANNOT be undone!', 'wpdm' ); ?></p>
                                
                                <form method="post" action="" style="display: inline-block; margin-right: 10px;">
                                    <?php wp_nonce_field( 'wpdm_delete_table_' . $slug ); ?>
                                    <input type="hidden" name="action" value="delete_table" />
                                    <input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
                                    
                                    <button type="submit" class="button button-large" 
                                            style="background: #dc3232; color: white; border-color: #dc3232; padding: 12px 30px; font-size: 16px;">
                                        ✓ <?php _e( 'YES, DELETE PERMANENTLY', 'wpdm' ); ?>
                                    </button>
                                </form>
                                
                                <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $slug ); ?>&data_tab=settings" 
                                   class="button button-large" 
                                   style="padding: 12px 30px; font-size: 16px;">
                                    <?php _e( 'NO, Cancel', 'wpdm' ); ?>
                                </a>
                            </div>
                        <?php else : ?>
                            <!-- Step 1: Initial delete button -->
                            <a href="?page=wp-database-maker&view=manage&slug=<?php echo esc_attr( $slug ); ?>&data_tab=settings&confirm_delete=yes" 
                               class="button button-large" 
                               style="background: #dc3232; color: white; border-color: #dc3232; padding: 8px 24px;">
                                🗑️ <?php _e( 'Delete Table', 'wpdm' ); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                
            <?php elseif ( $current_tab === 'import_export' ) : ?>
                <!-- Import/Export Tab -->
                <?php
                // Get table statistics
                global $wpdb;
                $table_name = WPDM_DB::get_table_name( $slug );
                $total_records = $wpdb->get_var( "SELECT COUNT(*) FROM `{$table_name}`" );
                $table_size = $wpdb->get_var( "SELECT DATA_LENGTH + INDEX_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$table_name}'" );
                $last_import = get_option( 'wpdm_last_import_' . $slug, 'Never' );
                
                // Display import stats if available
                $import_stats = get_transient( 'wpdm_import_stats_' . $slug );
                if ( $import_stats ) {
                    $has_errors = ! empty( $import_stats['failed'] ) || ! empty( $import_stats['errors'] );
                    ?>
                    <div class="notice notice-<?php echo $has_errors ? 'warning' : 'success'; ?> is-dismissible">
                        <h3><?php _e( 'Import Complete', 'wpdm' ); ?></h3>
                        <ul style="margin: 10px 0;">
                            <li><strong><?php _e( 'Total Rows:', 'wpdm' ); ?></strong> <?php echo number_format( $import_stats['total'] ); ?></li>
                            <li style="color: #00a32a;"><strong>➕ <?php _e( 'Inserted:', 'wpdm' ); ?></strong> <?php echo number_format( $import_stats['inserted'] ); ?></li>
                            <li style="color: #0073aa;"><strong>🔄 <?php _e( 'Updated:', 'wpdm' ); ?></strong> <?php echo number_format( $import_stats['updated'] ); ?></li>
                            <li style="color: #999;"><strong>⏭️ <?php _e( 'Skipped:', 'wpdm' ); ?></strong> <?php echo number_format( $import_stats['skipped'] ); ?></li>
                            <li style="color: #d63638;"><strong>❌ <?php _e( 'Failed:', 'wpdm' ); ?></strong> <?php echo number_format( $import_stats['failed'] ); ?></li>
                        </ul>
                        
                        <?php if ( ! empty( $import_stats['errors'] ) ) : ?>
                            <h4><?php _e( 'Errors:', 'wpdm' ); ?></h4>
                            <ul style="max-height: 200px; overflow-y: auto; background: #fff; padding: 10px; border-left: 3px solid #d63638;">
                                <?php foreach ( array_slice( $import_stats['errors'], 0, 20 ) as $error ) : ?>
                                    <li><?php echo esc_html( $error ); ?></li>
                                <?php endforeach; ?>
                                <?php if ( count( $import_stats['errors'] ) > 20 ) : ?>
                                    <li><em><?php printf( __( '... and %d more errors', 'wpdm' ), count( $import_stats['errors'] ) - 20 ); ?></em></li>
                                <?php endif; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                    <?php
                    delete_transient( 'wpdm_import_stats_' . $slug );
                }
                ?>
                
                <div class="wpdm-import-export-section">
                    <!-- Statistics -->
                    <div class="wpdm-stats-container" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 30px;">
                        <div class="stat-box" style="background: #f0f0f1; padding: 20px; border-radius: 4px; text-align: center;">
                            <h3 style="margin: 0 0 10px 0; font-size: 14px; color: #666;"><?php _e( 'Total Records', 'wpdm' ); ?></h3>
                            <div style="font-size: 32px; font-weight: bold; color: #2271b1;"><?php echo number_format( $total_records ); ?></div>
                        </div>
                        <div class="stat-box" style="background: #f0f0f1; padding: 20px; border-radius: 4px; text-align: center;">
                            <h3 style="margin: 0 0 10px 0; font-size: 14px; color: #666;"><?php _e( 'Table Size', 'wpdm' ); ?></h3>
                            <div style="font-size: 32px; font-weight: bold; color: #2271b1;"><?php echo size_format( $table_size, 2 ); ?></div>
                        </div>
                        <div class="stat-box" style="background: #f0f0f1; padding: 20px; border-radius: 4px; text-align: center;">
                            <h3 style="margin: 0 0 10px 0; font-size: 14px; color: #666;"><?php _e( 'Last Import', 'wpdm' ); ?></h3>
                            <div style="font-size: 18px; font-weight: bold; color: #2271b1;"><?php echo esc_html( $last_import ); ?></div>
                        </div>
                    </div>
                    
                    <!-- Export Section -->
                    <div class="wpdm-export-section" style="background: #fff; padding: 20px; border: 1px solid #ccd0d4; border-radius: 4px; margin-bottom: 30px;">
                        <h2>⬇️ <?php _e( 'Export Data', 'wpdm' ); ?></h2>
                        <p class="description"><?php _e( 'Download all table data as CSV file with UTF-8 encoding.', 'wpdm' ); ?></p>
                        
                        <form method="post" action="" style="margin-top: 15px;">
                            <?php wp_nonce_field( 'wpdm_export_data_' . $slug ); ?>
                            <input type="hidden" name="action" value="export_data" />
                            <input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
                            
                            <table class="form-table">
                                <tr>
                                    <th scope="row"><?php _e( 'Options', 'wpdm' ); ?></th>
                                    <td>
                                        <label>
                                            <input type="checkbox" name="include_system_fields" value="1" />
                                            <?php _e( 'Include system fields (id, created_at, status)', 'wpdm' ); ?>
                                        </label>
                                        <br>
                                        <label>
                                            <input type="checkbox" name="export_pending" value="1" />
                                            <?php _e( 'Include pending/unapproved records', 'wpdm' ); ?>
                                        </label>
                                    </td>
                                </tr>
                            </table>
                            
                            <p class="submit">
                                <button type="submit" name="wpdm_export" class="button button-primary button-large">
                                    ⬇️ <?php _e( 'Download CSV', 'wpdm' ); ?>
                                </button>
                            </p>
                        </form>
                    </div>
                    
                    <!-- Import Section -->
                    <div class="wpdm-import-section" style="background: #fff; padding: 20px; border: 1px solid #ccd0d4; border-radius: 4px;">
                        <h2>⬆️ <?php _e( 'Import Data', 'wpdm' ); ?></h2>
                        <p class="description"><?php _e( 'Upload a CSV file to import records. File will be auto-converted to UTF-8.', 'wpdm' ); ?></p>
                        
                        <form method="post" action="" enctype="multipart/form-data" style="margin-top: 15px;">
                            <?php wp_nonce_field( 'wpdm_import_data_' . $slug ); ?>
                            <input type="hidden" name="action" value="import_data" />
                            <input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
                            
                            <table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="import_file"><?php _e( 'CSV File', 'wpdm' ); ?> *</label>
                                    </th>
                                    <td>
                                        <input type="file" id="import_file" name="import_file" accept=".csv" required />
                                        <p class="description">
                                            <?php _e( 'CSV file with column headers matching field names. Encoding will be auto-detected and converted to UTF-8.', 'wpdm' ); ?>
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><?php _e( 'On Duplicate Records', 'wpdm' ); ?></th>
                                    <td>
                                        <label style="display: block; margin-bottom: 8px;">
                                            <input type="radio" name="duplicate_action" value="skip" checked />
                                            <strong><?php _e( 'Skip', 'wpdm' ); ?></strong> - <?php _e( 'Ignore duplicates (recommended)', 'wpdm' ); ?>
                                        </label>
                                        <label style="display: block; margin-bottom: 8px;">
                                            <input type="radio" name="duplicate_action" value="update" />
                                            <strong><?php _e( 'Update', 'wpdm' ); ?></strong> - <?php _e( 'Overwrite existing records', 'wpdm' ); ?>
                                        </label>
                                        <label style="display: block;">
                                            <input type="radio" name="duplicate_action" value="fail" />
                                            <strong><?php _e( 'Fail', 'wpdm' ); ?></strong> - <?php _e( 'Stop import on first duplicate', 'wpdm' ); ?>
                                        </label>
                                        <p class="description" style="color: #d63638;">
                                            <?php _e( '⚠️ Note: Duplicate detection requires the CSV to contain an "id" column.', 'wpdm' ); ?>
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><?php _e( 'Status for New Records', 'wpdm' ); ?></th>
                                    <td>
                                        <label style="display: block; margin-bottom: 8px;">
                                            <input type="radio" name="import_status" value="0" />
                                            <strong><?php _e( 'Pending', 'wpdm' ); ?></strong> - <?php _e( 'Requires approval', 'wpdm' ); ?>
                                        </label>
                                        <label style="display: block;">
                                            <input type="radio" name="import_status" value="1" checked />
                                            <strong><?php _e( 'Approved', 'wpdm' ); ?></strong> - <?php _e( 'Immediately visible', 'wpdm' ); ?>
                                        </label>
                                    </td>
                                </tr>
                            </table>
                            
                            <p class="submit">
                                <button type="submit" name="wpdm_import" class="button button-primary button-large">
                                    ⬆️ <?php _e( 'Import CSV', 'wpdm' ); ?>
                                </button>
                            </p>
                        </form>
                    </div>
                </div>
                
            <?php endif; // End of data_tab condition ?>
        </div>
        <?php
    }
    
    /**
     * Handle adding a new field to existing table
     */
    private function handle_add_field() {
        check_admin_referer( 'wpdm_add_field' );
        
        $slug = isset( $_GET['slug'] ) ? sanitize_key( $_GET['slug'] ) : '';
        
        if ( empty( $slug ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error' ) );
            exit;
        }
        
        $field_data = [
            'name' => sanitize_key( $_POST['field_name'] ),
            'label' => sanitize_text_field( $_POST['field_label'] ),
            'type' => sanitize_text_field( $_POST['field_type'] ),
        ];
        
        // Add text_size if provided
        if ( isset( $_POST['text_size'] ) ) {
            $field_data['text_size'] = sanitize_text_field( $_POST['text_size'] );
        }
        
        // Add integer size if provided
        if ( isset( $_POST['int_size'] ) ) {
            $field_data['int_size'] = sanitize_text_field( $_POST['int_size'] );
        }
        
        // Add decimal options if provided
        if ( isset( $_POST['decimal_precision'] ) ) {
            $field_data['decimal_precision'] = sanitize_text_field( $_POST['decimal_precision'] );
        }
        if ( isset( $_POST['decimal_scale'] ) ) {
            $field_data['decimal_scale'] = sanitize_text_field( $_POST['decimal_scale'] );
        }
        
        // Add dropdown options if provided
        if ( isset( $_POST['dropdown_options'] ) && ! empty( $_POST['dropdown_options'] ) ) {
            $options = sanitize_textarea_field( $_POST['dropdown_options'] );
            $field_data['options'] = array_filter( array_map( 'trim', explode( "\n", $options ) ) );
        }
        
        // Add metadata flags
        $field_data['is_required'] = isset( $_POST['is_required'] ) ? true : false;
        $field_data['is_searchable'] = isset( $_POST['is_searchable'] ) ? true : false;
        $field_data['is_displayable'] = isset( $_POST['is_displayable'] ) ? true : false;
        
        $result = WPDM_DB::add_column( $slug, $field_data );
        
        if ( is_wp_error( $result ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=schema&msg=error&error=' . urlencode( $result->get_error_message() ) ) );
        } else {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=schema&msg=field_added' ) );
        }
        exit;
    }
    
    /**
     * Handle editing an existing field
     */
    private function handle_edit_field() {
        check_admin_referer( 'wpdm_edit_field' );
        
        $slug = isset( $_GET['slug'] ) ? sanitize_key( $_GET['slug'] ) : '';
        
        if ( empty( $slug ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error' ) );
            exit;
        }
        
        $old_field_name = sanitize_key( $_POST['old_field_name'] );
        $new_field_name = sanitize_key( $_POST['field_name'] );
        $field_label = sanitize_text_field( $_POST['field_label'] );
        $field_type = sanitize_text_field( $_POST['field_type'] );
        
        // If field name changed, rename it
        if ( $old_field_name !== $new_field_name ) {
            $result = WPDM_DB::rename_column( $slug, $old_field_name, $new_field_name );
            if ( is_wp_error( $result ) ) {
                wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=schema&msg=error&error=' . urlencode( $result->get_error_message() ) ) );
                exit;
            }
            $column_name = $new_field_name;
        } else {
            $column_name = $old_field_name;
        }
        
        // Update metadata (label and type)
        $metadata_update = [
            'label' => $field_label,
            'type' => $field_type,
        ];
        
        // Add text_size if provided
        if ( isset( $_POST['text_size'] ) ) {
            $metadata_update['text_size'] = sanitize_text_field( $_POST['text_size'] );
        }
        
        // Add integer size if provided
        if ( isset( $_POST['int_size'] ) ) {
            $metadata_update['int_size'] = sanitize_text_field( $_POST['int_size'] );
        }
        
        // Add decimal options if provided
        if ( isset( $_POST['decimal_precision'] ) ) {
            $metadata_update['decimal_precision'] = sanitize_text_field( $_POST['decimal_precision'] );
        }
        if ( isset( $_POST['decimal_scale'] ) ) {
            $metadata_update['decimal_scale'] = sanitize_text_field( $_POST['decimal_scale'] );
        }
        
        // Add dropdown options if provided
        if ( isset( $_POST['dropdown_options'] ) && ! empty( $_POST['dropdown_options'] ) ) {
            $options = sanitize_textarea_field( $_POST['dropdown_options'] );
            $metadata_update['options'] = array_filter( array_map( 'trim', explode( "\n", $options ) ) );
        }
        
        // Add metadata flags
        $metadata_update['is_required'] = isset( $_POST['is_required'] ) ? true : false;
        $metadata_update['is_searchable'] = isset( $_POST['is_searchable'] ) ? true : false;
        $metadata_update['is_displayable'] = isset( $_POST['is_displayable'] ) ? true : false;
        
        WPDM_DB::modify_column_metadata( $slug, $column_name, $metadata_update );
        
        wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=schema&msg=field_updated' ) );
        exit;
    }
    
    /**
     * Handle removing a field from table
     */
    private function handle_remove_field() {
        $slug = isset( $_GET['slug'] ) ? sanitize_key( $_GET['slug'] ) : '';
        $field = isset( $_GET['field'] ) ? sanitize_key( $_GET['field'] ) : '';
        
        if ( empty( $slug ) || empty( $field ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error' ) );
            exit;
        }
        
        check_admin_referer( 'wpdm_remove_field_' . $field );
        
        $result = WPDM_DB::remove_column( $slug, $field );
        
        if ( is_wp_error( $result ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=schema&msg=error&error=' . urlencode( $result->get_error_message() ) ) );
        } else {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=schema&msg=field_removed' ) );
        }
        exit;
    }
    
    /**
     * Handle moving field up
     */
    private function handle_move_field_up() {
        $slug = isset( $_GET['slug'] ) ? sanitize_key( $_GET['slug'] ) : '';
        $field_name = isset( $_GET['field'] ) ? sanitize_key( $_GET['field'] ) : '';
        
        if ( empty( $slug ) || empty( $field_name ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error' ) );
            exit;
        }
        
        // Verify nonce
        if ( ! wp_verify_nonce( $_GET['_wpnonce'], 'wpdm_move_field_' . $field_name ) ) {
            wp_die( __( 'Security check failed', 'wpdm' ) );
        }
        
        $schema = WPDM_DB::get_schema( $slug );
        $field_index = null;
        
        // Find current field position
        foreach ( $schema as $index => $field ) {
            if ( $field['name'] === $field_name ) {
                $field_index = $index;
                break;
            }
        }
        
        // Can't move first field up
        if ( $field_index === null || $field_index === 0 ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=schema&msg=error' ) );
            exit;
        }
        
        // Get field to move AFTER (for first position, use 'status')
        $after_field_name = ( $field_index === 1 ) ? 'status' : $schema[ $field_index - 2 ]['name'];
        
        // Move current field
        $result = WPDM_DB::reorder_column( $slug, $field_name, $after_field_name );
        
        if ( is_wp_error( $result ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=schema&msg=error' ) );
        } else {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=schema&msg=field_moved' ) );
        }
        exit;
    }
    
    /**
     * Handle moving field down
     */
    private function handle_move_field_down() {
        $slug = isset( $_GET['slug'] ) ? sanitize_key( $_GET['slug'] ) : '';
        $field_name = isset( $_GET['field'] ) ? sanitize_key( $_GET['field'] ) : '';
        
        if ( empty( $slug ) || empty( $field_name ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error' ) );
            exit;
        }
        
        // Verify nonce
        if ( ! wp_verify_nonce( $_GET['_wpnonce'], 'wpdm_move_field_' . $field_name ) ) {
            wp_die( __( 'Security check failed', 'wpdm' ) );
        }
        
        $schema = WPDM_DB::get_schema( $slug );
        $total_fields = count( $schema );
        $field_index = null;
        
        // Find current field position
        foreach ( $schema as $index => $field ) {
            if ( $field['name'] === $field_name ) {
                $field_index = $index;
                break;
            }
        }
        
        // Can't move last field down
        if ( $field_index === null || $field_index === $total_fields - 1 ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=schema&msg=error' ) );
            exit;
        }
        
        // Move current field AFTER next field
        $next_field = $schema[ $field_index + 1 ];
        $result = WPDM_DB::reorder_column( $slug, $field_name, $next_field['name'] );
        
        if ( is_wp_error( $result ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=schema&msg=error' ) );
        } else {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=schema&msg=field_moved' ) );
        }
        exit;
    }
    
    /**
     * Handle CSV export
     */
    private function handle_export_data() {
        $slug = isset( $_POST['slug'] ) ? sanitize_key( $_POST['slug'] ) : '';
        
        if ( empty( $slug ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
            exit;
        }
        
        check_admin_referer( 'wpdm_export_data_' . $slug );
        
        $include_system = isset( $_POST['include_system_fields'] );
        $export_pending = isset( $_POST['export_pending'] );
        
        // Get schema
        $schema = WPDM_DB::get_table_schema( $slug );
        
        // Build filters
        $args = [
            'limit' => 999999,
            'offset' => 0
        ];
        
        if ( ! $export_pending ) {
            $args['status'] = 1; // Only approved
        } else {
            $args['status'] = 'all'; // All records
        }
        
        $rows = WPDM_CRUD::get_rows( $slug, $args );
        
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
                $csv_row[] = isset( $row[$header] ) ? $row[$header] : '';
            }
            fputcsv($output, $csv_row);
        }
        
        fclose($output);
        exit;
    }
    
    /**
     * Handle CSV import
     */
    private function handle_import_data() {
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
        
        // List of likely encodings - ISO-8859-7 is for Greek
        $encodings = ['UTF-8', 'ISO-8859-1', 'ISO-8859-7', 'Windows-1252'];
        
        try {
            $encoding = mb_detect_encoding( $content, $encodings, true );
        } catch ( ValueError $e ) {
            // Fallback if specific encoding not supported
            $encoding = mb_detect_encoding( $content, ['UTF-8', 'ISO-8859-1'], true );
        }
        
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
        
        // Remove BOM from first header if present
        if ( isset( $headers[0] ) ) {
            $headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $headers[0] );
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
    private function validate_import_row( $data, $schema ) {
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
    
    /**
     * Handle schema backup (structure only)
     */
    private function handle_backup_schema() {
        $slug = isset( $_POST['slug'] ) ? sanitize_key( $_POST['slug'] ) : '';
        
        if ( empty( $slug ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
            exit;
        }
        
        check_admin_referer( 'wpdm_backup_schema_' . $slug );
        
        // Get schema and styles
        $schema = WPDM_DB::get_table_schema( $slug );
        $styles = WPDM_Styles::get_styles( $slug );
        
        if ( ! $schema ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=import_export&msg=error&error=Table not found' ) );
            exit;
        }
        
        // Create backup structure
        $backup = [
            'version' => '1.0',
            'plugin_version' => WPDM_VERSION,
            'backup_type' => 'schema',
            'created_at' => current_time( 'mysql' ),
            'table' => [
                'slug' => $slug,
                'schema' => $schema,
                'styles' => $styles
            ]
        ];
        
        // Generate filename
        $filename = $slug . '_schema_backup_' . date( 'Y-m-d_H-i-s' ) . '.json';
        
        // Send file download
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Cache-Control: no-cache, must-revalidate' );
        header( 'Expires: 0' );
        
        echo wp_json_encode( $backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
        exit;
    }
    
    /**
     * Handle full backup (schema + data)
     */
    private function handle_backup_full() {
        $slug = isset( $_POST['slug'] ) ? sanitize_key( $_POST['slug'] ) : '';
        
        if ( empty( $slug ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&msg=error' ) );
            exit;
        }
        
        check_admin_referer( 'wpdm_backup_full_' . $slug );
        
        // Get schema and styles
        $schema = WPDM_DB::get_table_schema( $slug );
        $styles = WPDM_Styles::get_styles( $slug );
        
        if ( ! $schema ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&data_tab=import_export&msg=error&error=Table not found' ) );
            exit;
        }
        
        // Get all data
        $data = WPDM_CRUD::get_rows( $slug, [
            'limit' => 999999,
            'offset' => 0,
            'status' => 'all',
            'orderby' => 'id',
            'order' => 'ASC'
        ] );
        
        // Create backup structure
        $backup = [
            'version' => '1.0',
            'plugin_version' => WPDM_VERSION,
            'backup_type' => 'full',
            'created_at' => current_time( 'mysql' ),
            'table' => [
                'slug' => $slug,
                'schema' => $schema,
                'styles' => $styles,
                'data' => $data,
                'record_count' => count( $data )
            ]
        ];
        
        // Generate filename
        $filename = $slug . '_full_backup_' . date( 'Y-m-d_H-i-s' ) . '.json';
        
        // Send file download
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Cache-Control: no-cache, must-revalidate' );
        header( 'Expires: 0' );
        
        echo wp_json_encode( $backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
        exit;
    }
    
    /**
     * Handle restore from backup
     */
    private function handle_restore() {
        check_admin_referer( 'wpdm_restore' );
        
        // Validate file upload
        if ( empty( $_FILES['backup_file'] ) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error&error=' . urlencode( 'No file uploaded or upload error' ) ) );
            exit;
        }
        
        $file = $_FILES['backup_file'];
        
        // Validate file type
        $file_extension = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
        if ( $file_extension !== 'json' ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error&error=' . urlencode( 'Invalid file type. Only JSON files are allowed' ) ) );
            exit;
        }
        
        // Read and parse JSON
        $content = file_get_contents( $file['tmp_name'] );
        $backup = json_decode( $content, true );
        
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error&error=' . urlencode( 'Invalid JSON file: ' . json_last_error_msg() ) ) );
            exit;
        }
        
        // Validate backup structure
        if ( empty( $backup['version'] ) || empty( $backup['table'] ) || empty( $backup['table']['slug'] ) || empty( $backup['table']['schema'] ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error&error=' . urlencode( 'Invalid backup file structure' ) ) );
            exit;
        }
        
        // Check version compatibility
        if ( $backup['version'] !== '1.0' ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error&error=' . urlencode( 'Incompatible backup version: ' . $backup['version'] ) ) );
            exit;
        }
        
        $slug = sanitize_key( $backup['table']['slug'] );
        $overwrite = ! empty( $_POST['overwrite_existing'] );
        
        // Check if table exists
        $existing = WPDM_DB::get_table_schema( $slug );
        
        if ( $existing && ! $overwrite ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error&error=' . urlencode( 'Table "' . $slug . '" already exists. Check "Overwrite existing table" to replace it' ) ) );
            exit;
        }
        
        // Delete existing table if overwrite
        if ( $existing && $overwrite ) {
            WPDM_DB::delete_table( $slug );
        }
        
        // Prepare fields for table creation
        $fields = [];
        foreach ( $backup['table']['schema'] as $column ) {
            // Skip system fields
            if ( in_array( $column['name'], ['id', 'created_at', 'status'] ) ) {
                continue;
            }
            
            $field = [
                'name' => $column['name'],
                'label' => $column['metadata']['label'] ?? $column['name'],
                'type' => $column['metadata']['type'] ?? 'text',
                'is_required' => ! empty( $column['metadata']['is_required'] )
            ];
            
            // Add is_searchable if present
            if ( isset( $column['metadata']['is_searchable'] ) ) {
                $field['is_searchable'] = ! empty( $column['metadata']['is_searchable'] );
            }
            
            // Add is_displayable if present
            if ( isset( $column['metadata']['is_displayable'] ) ) {
                $field['is_displayable'] = ! empty( $column['metadata']['is_displayable'] );
            }
            
            // Add options for dropdown
            if ( ! empty( $column['metadata']['options'] ) ) {
                $field['options'] = $column['metadata']['options'];
            }
            
            // Add validation rules if present
            if ( ! empty( $column['metadata']['validation'] ) ) {
                $field['validation'] = $column['metadata']['validation'];
            }
            
            $fields[] = $field;
        }
        
        // Create table from schema
        $result = WPDM_DB::create_table( $slug, $fields );
        
        if ( is_wp_error( $result ) ) {
            wp_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error&error=' . urlencode( 'Failed to create table: ' . $result->get_error_message() ) ) );
            exit;
        }
        
        // Restore styles
        if ( ! empty( $backup['table']['styles'] ) ) {
            WPDM_Styles::save_styles( $slug, $backup['table']['styles'] );
        }
        
        // Restore data if full backup
        $restored_count = 0;
        if ( $backup['backup_type'] === 'full' && ! empty( $backup['table']['data'] ) ) {
            foreach ( $backup['table']['data'] as $row ) {
                // Remove system fields to let them auto-generate
                unset( $row['id'] );
                unset( $row['created_at'] );
                
                $insert_result = WPDM_CRUD::insert_row( $slug, $row );
                if ( $insert_result && ! is_wp_error( $insert_result ) ) {
                    $restored_count++;
                }
            }
        }
        
        // Build success message
        $message = sprintf( __( 'Table "%s" restored successfully!', 'wpdm' ), $slug );
        if ( $restored_count > 0 ) {
            $message .= ' ' . sprintf( __( '%d records imported.', 'wpdm' ), $restored_count );
        }
        
        wp_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . $slug . '&msg=restore_success&success=' . urlencode( $message ) ) );
        exit;
    }
    
}
