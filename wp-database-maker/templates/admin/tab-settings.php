<?php
/**
 * Admin Template: Settings, Backup/Restore & Danger Zone Tab
 *
 * @var string $slug
 * @package WP_Database_Maker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$total_records = WPDM_DB::get_row_count( $slug );
$confirm_step  = isset( $_GET['confirm_delete'] ) && 'yes' === sanitize_key( wp_unslash( $_GET['confirm_delete'] ) );
?>
<div class="wpdm-settings-section">
	<h2><?php esc_html_e( 'Table Settings', 'wpdm' ); ?></h2>

	<div class="wpdm-card">
		<p>
			<strong><?php esc_html_e( 'Table Info:', 'wpdm' ); ?></strong><br />
			<?php esc_html_e( 'Slug:', 'wpdm' ); ?> <code><?php echo esc_html( $slug ); ?></code><br />
			<?php esc_html_e( 'Database Name:', 'wpdm' ); ?> <code><?php echo esc_html( WPDM_DB::get_table_name( $slug ) ); ?></code><br />
			<?php esc_html_e( 'REST API Endpoint:', 'wpdm' ); ?> <code><?php echo esc_html( rest_url( 'wpdm/v1/tables/' . $slug . '/records' ) ); ?></code>
		</p>
	</div>

	<div class="wpdm-card">
		<h2>💾 <?php esc_html_e( 'Backup Table', 'wpdm' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Create a portable JSON backup of your table structure, validation rules, styling, and/or records.', 'wpdm' ); ?></p>

		<div class="wpdm-two-col-grid">
			<div class="wpdm-sub-card">
				<h3>📋 <?php esc_html_e( 'Schema Only Backup', 'wpdm' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Exports table structure, field definitions, validation rules, metadata, and styling.', 'wpdm' ); ?></p>
				<form method="post" action="">
					<?php wp_nonce_field( 'wpdm_backup_schema_' . $slug ); ?>
					<input type="hidden" name="wpdm_action" value="backup_schema" />
					<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
					<button type="submit" class="button button-secondary button-large wpdm-full-width">
						📋 <?php esc_html_e( 'Download Schema Backup', 'wpdm' ); ?>
					</button>
				</form>
			</div>

			<div class="wpdm-sub-card wpdm-sub-card-highlight">
				<h3>💾 <?php esc_html_e( 'Full Backup (Schema + Data)', 'wpdm' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Exports everything including all records.', 'wpdm' ); ?></p>
				<p class="description wpdm-warning-text">
					<?php
					printf(
						/* translators: %s: record count */
						esc_html__( 'Current records: %s', 'wpdm' ),
						esc_html( number_format_i18n( $total_records ) )
					);
					?>
				</p>
				<form method="post" action="">
					<?php wp_nonce_field( 'wpdm_backup_full_' . $slug ); ?>
					<input type="hidden" name="wpdm_action" value="backup_full" />
					<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
					<button type="submit" class="button button-primary button-large wpdm-full-width">
						💾 <?php esc_html_e( 'Download Full Backup', 'wpdm' ); ?>
					</button>
				</form>
			</div>
		</div>
	</div>

	<div class="wpdm-card">
		<h2>♻️ <?php esc_html_e( 'Restore from Backup', 'wpdm' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Upload a JSON backup file created by this plugin.', 'wpdm' ); ?></p>

		<form method="post" action="" enctype="multipart/form-data">
			<?php wp_nonce_field( 'wpdm_restore' ); ?>
			<input type="hidden" name="wpdm_action" value="restore" />

			<table class="form-table">
				<tr>
					<th scope="row"><label for="backup_file"><?php esc_html_e( 'Backup File', 'wpdm' ); ?></label></th>
					<td>
						<input type="file" name="backup_file" id="backup_file" accept=".json,application/json" required />
						<p class="description"><?php esc_html_e( 'Select a JSON backup file (.json, max 20 MB)', 'wpdm' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Options', 'wpdm' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="overwrite_existing" value="1" />
							<?php esc_html_e( 'Overwrite existing table if it exists', 'wpdm' ); ?>
						</label>
						<p class="description wpdm-warning-text">
							<?php esc_html_e( '⚠️ Warning: This will permanently delete the existing table and all its data before restoring.', 'wpdm' ); ?>
						</p>
					</td>
				</tr>
			</table>

			<p class="submit">
				<button type="submit" class="button button-primary button-large">
					♻️ <?php esc_html_e( 'Restore from Backup', 'wpdm' ); ?>
				</button>
			</p>
		</form>
	</div>

	<div class="wpdm-danger-zone">
		<h3>⚠️ <?php esc_html_e( 'Danger Zone', 'wpdm' ); ?></h3>
		<p>
			<strong><?php esc_html_e( 'Warning:', 'wpdm' ); ?></strong>
			<?php esc_html_e( 'Deleting the table is permanent and cannot be undone. All records, schema, and styling will be permanently deleted.', 'wpdm' ); ?>
		</p>

		<?php if ( $confirm_step ) : ?>
			<div class="wpdm-danger-confirm">
				<h4>⚠️ <?php esc_html_e( 'FINAL CONFIRMATION', 'wpdm' ); ?></h4>
				<p><strong><?php esc_html_e( 'Are you 100% sure you want to PERMANENTLY delete this table?', 'wpdm' ); ?></strong></p>

				<form method="post" action="" class="wpdm-inline-form">
					<?php wp_nonce_field( 'wpdm_delete_table_' . $slug ); ?>
					<input type="hidden" name="wpdm_action" value="delete_table" />
					<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
					<button type="submit" class="button button-large wpdm-btn-danger">
						✓ <?php esc_html_e( 'YES, DELETE PERMANENTLY', 'wpdm' ); ?>
					</button>
				</form>

				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=settings' ) ); ?>" class="button button-large">
					<?php esc_html_e( 'NO, Cancel', 'wpdm' ); ?>
				</a>
			</div>
		<?php else : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=settings&confirm_delete=yes' ) ); ?>" class="button button-large wpdm-btn-danger">
				🗑️ <?php esc_html_e( 'Delete Table', 'wpdm' ); ?>
			</a>
		<?php endif; ?>
	</div>
</div>
