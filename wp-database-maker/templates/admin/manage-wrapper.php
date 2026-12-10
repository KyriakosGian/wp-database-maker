<?php
/**
 * Admin Template: Manage Table Wrapper
 *
 * @var string $slug
 * @var string $current_tab
 * @var array  $schema
 * @var int    $edit_id
 * @var array|null $edit_data
 * @var WPDM_Admin $admin
 * @package WP_Database_Maker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tabs = [
	'list'          => __( 'Records List', 'wpdm' ),
	'add'           => __( '+ Add New', 'wpdm' ),
	'styling'       => __( '🎨 Styling', 'wpdm' ),
	'import_export' => __( '💾 Import/Export', 'wpdm' ),
	'schema'        => __( '🔧 Schema', 'wpdm' ),
	'settings'      => __( '⚙️ Settings', 'wpdm' ),
];
?>
<div class="wrap">
	<h1>
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: formatted table name */
				__( 'Manage Table: %s', 'wpdm' ),
				ucfirst( str_replace( '_', ' ', $slug ) )
			)
		);
		?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-database-maker&tab=list' ) ); ?>" class="page-title-action">
			<?php esc_html_e( '← Back to List', 'wpdm' ); ?>
		</a>
	</h1>

	<?php $admin->render_messages(); ?>

	<nav class="nav-tab-wrapper wpdm-nav-tabs">
		<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
			<?php
			$tab_url = add_query_arg(
				[
					'page'     => 'wp-database-maker',
					'view'     => 'manage',
					'slug'     => $slug,
					'data_tab' => $tab_key,
				],
				admin_url( 'admin.php' )
			);
			?>
			<a href="<?php echo esc_url( $tab_url ); ?>"
				class="nav-tab<?php echo $current_tab === $tab_key ? ' nav-tab-active' : ''; ?>">
				<?php echo esc_html( $tab_label ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<?php
	switch ( $current_tab ) {
		case 'add':
			include WPDM_PLUGIN_DIR . 'templates/admin/tab-record-form.php';
			break;
		case 'styling':
			include WPDM_PLUGIN_DIR . 'templates/admin/tab-styling.php';
			break;
		case 'import_export':
			include WPDM_PLUGIN_DIR . 'templates/admin/tab-import-export.php';
			break;
		case 'schema':
			include WPDM_PLUGIN_DIR . 'templates/admin/tab-schema.php';
			break;
		case 'settings':
			include WPDM_PLUGIN_DIR . 'templates/admin/tab-settings.php';
			break;
		case 'list':
		default:
			include WPDM_PLUGIN_DIR . 'templates/admin/tab-records-list.php';
			break;
	}
	?>
</div>
