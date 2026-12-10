<?php
/**
 * Admin Area Orchestrator Class
 *
 * Registers the admin menu, enqueues admin assets, dispatches POST actions
 * to modular admin controllers, and renders separated admin view templates.
 *
 * @package WP_Database_Maker
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPDM_Admin {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
		add_action( 'admin_init', [ $this, 'handle_actions' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
	}

	/**
	 * Register top-level admin menu.
	 */
	public function add_admin_menu(): void {
		add_menu_page(
			__( 'WP Database Maker', 'wpdm' ),
			__( 'DB Maker', 'wpdm' ),
			'manage_options',
			'wp-database-maker',
			[ $this, 'render_admin_page' ],
			'dashicons-database',
			30
		);
	}

	/**
	 * Enqueue admin scripts and styles strictly on plugin screens.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_admin_assets( string $hook ): void {
		if ( 'toplevel_page_wp-database-maker' !== $hook ) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_script(
			'wpdm-admin',
			WPDM_PLUGIN_URL . 'assets/admin.js',
			[],
			WPDM_VERSION,
			[
				'in_footer' => true,
				'strategy'  => 'defer',
			]
		);

		wp_enqueue_style(
			'wpdm-admin',
			WPDM_PLUGIN_URL . 'assets/admin.css',
			[],
			WPDM_VERSION
		);
	}

	/**
	 * Dispatch admin POST actions to dedicated controllers.
	 */
	public function handle_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Only handle POST requests for state-changing operations.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $method ) {
			return;
		}

		$action = isset( $_POST['wpdm_action'] ) ? sanitize_key( wp_unslash( $_POST['wpdm_action'] ) ) : '';
		if ( '' === $action ) {
			return;
		}

		switch ( $action ) {
			case 'create_table':
				WPDM_Admin_Tables::handle_create_table();
				break;

			case 'delete_table':
				WPDM_Admin_Tables::handle_delete_table();
				break;

			case 'save_row':
				WPDM_Admin_Records::handle_save_row();
				break;

			case 'delete_row':
				WPDM_Admin_Records::handle_delete_row();
				break;

			case 'toggle_status':
				WPDM_Admin_Records::handle_toggle_status();
				break;

			case 'bulk_records':
				WPDM_Admin_Records::handle_bulk_action();
				break;

			case 'save_styles':
				WPDM_Admin_Styling::handle_save_styles();
				break;

			case 'reset_styles':
				WPDM_Admin_Styling::handle_reset_styles();
				break;

			case 'add_field':
				WPDM_Admin_Schema::handle_add_field();
				break;

			case 'edit_field':
				WPDM_Admin_Schema::handle_edit_field();
				break;

			case 'remove_field':
				WPDM_Admin_Schema::handle_remove_field();
				break;

			case 'move_field_up':
				WPDM_Admin_Schema::handle_move_field( 'up' );
				break;

			case 'move_field_down':
				WPDM_Admin_Schema::handle_move_field( 'down' );
				break;

			case 'export_data':
				WPDM_Admin_Import_Export::handle_export_data();
				break;

			case 'import_data':
				WPDM_Admin_Import_Export::handle_import_data();
				break;

			case 'backup_schema':
				WPDM_Admin_Backup::handle_backup_schema();
				break;

			case 'backup_full':
				WPDM_Admin_Backup::handle_backup_full();
				break;

			case 'restore':
				WPDM_Admin_Backup::handle_restore();
				break;
		}
	}

	/**
	 * Render main admin page or table management view.
	 */
	public function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'wpdm' ) );
		}

		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		if ( 'manage' === $view ) {
			$this->render_manage_data();
			return;
		}

		$current_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'list';
		$tables      = WPDM_DB::get_all_tables();
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php $this->render_messages(); ?>

			<nav class="nav-tab-wrapper">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-database-maker&tab=list' ) ); ?>"
					class="nav-tab<?php echo 'list' === $current_tab ? ' nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Table List', 'wpdm' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-database-maker&tab=create' ) ); ?>"
					class="nav-tab<?php echo 'create' === $current_tab ? ' nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Create Table', 'wpdm' ); ?>
				</a>
			</nav>

			<div class="tab-content">
				<?php
				if ( 'create' === $current_tab ) {
					include WPDM_PLUGIN_DIR . 'templates/admin/table-create.php';
				} else {
					include WPDM_PLUGIN_DIR . 'templates/admin/tables-list.php';
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render single-table management screen.
	 */
	private function render_manage_data(): void {
		$slug = isset( $_GET['slug'] ) ? sanitize_key( wp_unslash( $_GET['slug'] ) ) : '';

		if ( '' === $slug ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Invalid table.', 'wpdm' ) . '</p></div>';
			return;
		}

		$schema = WPDM_DB::get_table_schema( $slug );
		if ( ! is_array( $schema ) ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Table not found.', 'wpdm' ) . '</p></div>';
			return;
		}

		$allowed_tabs = [ 'list', 'add', 'styling', 'import_export', 'schema', 'settings' ];
		$current_tab  = isset( $_GET['data_tab'] ) ? sanitize_key( wp_unslash( $_GET['data_tab'] ) ) : 'list';
		if ( ! in_array( $current_tab, $allowed_tabs, true ) ) {
			$current_tab = 'list';
		}

		$edit_id   = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$edit_data = null;
		if ( $edit_id > 0 ) {
			$edit_data   = WPDM_CRUD::get_row( $slug, $edit_id );
			$current_tab = 'add';
		}

		$admin = $this;
		include WPDM_PLUGIN_DIR . 'templates/admin/manage-wrapper.php';
	}

	/**
	 * Render admin notices based on URL status flags.
	 */
	public function render_messages(): void {
		if ( ! isset( $_GET['msg'] ) ) {
			return;
		}

		$msg  = sanitize_key( wp_unslash( $_GET['msg'] ) );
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
			case 'row_hidden':
				$text = __( 'Record moved to pending status.', 'wpdm' );
				break;
			case 'bulk_done':
				$count = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
				/* translators: %d: number of affected records */
				$text  = sprintf( _n( 'Bulk action applied to %d record.', 'Bulk action applied to %d records.', $count, 'wpdm' ), $count );
				break;
			case 'styles_saved':
				$text = __( 'Styles saved successfully!', 'wpdm' );
				break;
			case 'styles_reset':
				$text = __( 'Styles reset to defaults successfully!', 'wpdm' );
				break;
			case 'field_added':
				$text = __( 'Field added successfully!', 'wpdm' );
				break;
			case 'field_updated':
				$text = __( 'Field updated successfully!', 'wpdm' );
				break;
			case 'field_removed':
				$text = __( 'Field removed successfully!', 'wpdm' );
				break;
			case 'field_moved':
				$text = __( 'Field order updated!', 'wpdm' );
				break;
			case 'restore_success':
				$text = isset( $_GET['success'] )
					? rawurldecode( sanitize_text_field( wp_unslash( $_GET['success'] ) ) )
					: __( 'Table restored successfully!', 'wpdm' );
				break;
			case 'upload_failed':
				$type = 'error';
				$text = __( 'File upload failed. Please try again.', 'wpdm' );
				break;
			case 'file_too_large':
				$type = 'error';
				$text = __( 'Uploaded file is empty or exceeds the maximum allowed size.', 'wpdm' );
				break;
			case 'file_error':
				$type = 'error';
				$text = __( 'Unable to read the uploaded file.', 'wpdm' );
				break;
			case 'invalid_csv':
				$type = 'error';
				$text = __( 'Invalid CSV file. Please upload a valid .csv file with column headers.', 'wpdm' );
				break;
			case 'error_slug':
				$type = 'error';
				$text = __( 'Table slug is required.', 'wpdm' );
				break;
			case 'error_fields':
				$type = 'error';
				$text = __( 'You must add at least one field.', 'wpdm' );
				break;
			case 'error':
				$type = 'error';
				$text = __( 'Error executing action.', 'wpdm' );
				if ( isset( $_GET['error'] ) ) {
					$text .= ' ' . rawurldecode( sanitize_text_field( wp_unslash( $_GET['error'] ) ) );
				}
				break;
		}

		if ( '' !== $text ) {
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
		}
	}
}
