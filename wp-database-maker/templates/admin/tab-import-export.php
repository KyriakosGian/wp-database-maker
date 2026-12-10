<?php
/**
 * Admin Template: Import / Export Tab
 *
 * @var string $slug
 * @package WP_Database_Maker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$total_records = WPDM_DB::get_row_count( $slug );
$table_size    = WPDM_DB::get_table_size( $slug );
$last_import   = (string) get_option( 'wpdm_last_import_' . $slug, __( 'Never', 'wpdm' ) );
$import_stats  = get_transient( 'wpdm_import_stats_' . $slug );

if ( is_array( $import_stats ) ) :
	$has_errors = ! empty( $import_stats['failed'] ) || ! empty( $import_stats['errors'] );
	?>
	<div class="notice notice-<?php echo $has_errors ? 'warning' : 'success'; ?> is-dismissible">
		<h3><?php esc_html_e( 'Import Complete', 'wpdm' ); ?></h3>
		<ul>
			<li><strong><?php esc_html_e( 'Total Rows:', 'wpdm' ); ?></strong> <?php echo esc_html( number_format_i18n( (int) $import_stats['total'] ) ); ?></li>
			<li class="wpdm-check-yes"><strong>➕ <?php esc_html_e( 'Inserted:', 'wpdm' ); ?></strong> <?php echo esc_html( number_format_i18n( (int) $import_stats['inserted'] ) ); ?></li>
			<li><strong>🔄 <?php esc_html_e( 'Updated:', 'wpdm' ); ?></strong> <?php echo esc_html( number_format_i18n( (int) $import_stats['updated'] ) ); ?></li>
			<li class="wpdm-muted"><strong>⏭️ <?php esc_html_e( 'Skipped:', 'wpdm' ); ?></strong> <?php echo esc_html( number_format_i18n( (int) $import_stats['skipped'] ) ); ?></li>
			<li class="wpdm-flag-req"><strong>❌ <?php esc_html_e( 'Failed:', 'wpdm' ); ?></strong> <?php echo esc_html( number_format_i18n( (int) $import_stats['failed'] ) ); ?></li>
		</ul>

		<?php if ( ! empty( $import_stats['errors'] ) && is_array( $import_stats['errors'] ) ) : ?>
			<h4><?php esc_html_e( 'Errors:', 'wpdm' ); ?></h4>
			<ul class="wpdm-import-errors-list">
				<?php foreach ( array_slice( $import_stats['errors'], 0, 20 ) as $err ) : ?>
					<li><?php echo esc_html( (string) $err ); ?></li>
				<?php endforeach; ?>
				<?php if ( count( $import_stats['errors'] ) > 20 ) : ?>
					<li>
						<em>
							<?php
							printf(
								/* translators: %d: number of remaining errors */
								esc_html__( '... and %d more errors', 'wpdm' ),
								count( $import_stats['errors'] ) - 20
							);
							?>
						</em>
					</li>
				<?php endif; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
	delete_transient( 'wpdm_import_stats_' . $slug );
endif;
?>

<div class="wpdm-import-export-section">
	<div class="wpdm-stats-grid">
		<div class="wpdm-stat-box">
			<h3><?php esc_html_e( 'Total Records', 'wpdm' ); ?></h3>
			<div class="wpdm-stat-value"><?php echo esc_html( number_format_i18n( $total_records ) ); ?></div>
		</div>
		<div class="wpdm-stat-box">
			<h3><?php esc_html_e( 'Table Size', 'wpdm' ); ?></h3>
			<div class="wpdm-stat-value"><?php echo esc_html( size_format( $table_size, 2 ) ); ?></div>
		</div>
		<div class="wpdm-stat-box">
			<h3><?php esc_html_e( 'Last Import', 'wpdm' ); ?></h3>
			<div class="wpdm-stat-value wpdm-stat-value-sm"><?php echo esc_html( $last_import ); ?></div>
		</div>
	</div>

	<div class="wpdm-card">
		<h2>⬇️ <?php esc_html_e( 'Export Data', 'wpdm' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Download all table data as a UTF-8 CSV file with spreadsheet formula injection protection.', 'wpdm' ); ?></p>

		<form method="post" action="">
			<?php wp_nonce_field( 'wpdm_export_data_' . $slug ); ?>
			<input type="hidden" name="wpdm_action" value="export_data" />
			<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />

			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Options', 'wpdm' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="include_system_fields" value="1" />
							<?php esc_html_e( 'Include system fields (id, created_at, status)', 'wpdm' ); ?>
						</label><br />
						<label>
							<input type="checkbox" name="export_pending" value="1" />
							<?php esc_html_e( 'Include pending/unapproved records', 'wpdm' ); ?>
						</label>
					</td>
				</tr>
			</table>

			<p class="submit">
				<button type="submit" class="button button-primary button-large">
					⬇️ <?php esc_html_e( 'Download CSV', 'wpdm' ); ?>
				</button>
			</p>
		</form>
	</div>

	<div class="wpdm-card">
		<h2>⬆️ <?php esc_html_e( 'Import Data', 'wpdm' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Upload a CSV file to import records. Encoding is auto-detected and converted to UTF-8.', 'wpdm' ); ?></p>

		<form method="post" action="" enctype="multipart/form-data">
			<?php wp_nonce_field( 'wpdm_import_data_' . $slug ); ?>
			<input type="hidden" name="wpdm_action" value="import_data" />
			<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />

			<table class="form-table">
				<tr>
					<th scope="row"><label for="import_file"><?php esc_html_e( 'CSV File', 'wpdm' ); ?> *</label></th>
					<td>
						<input type="file" id="import_file" name="import_file" accept=".csv,text/csv" required />
						<p class="description"><?php esc_html_e( 'CSV file with column headers matching field names (max 10 MB).', 'wpdm' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'On Duplicate Records', 'wpdm' ); ?></th>
					<td>
						<label><input type="radio" name="duplicate_action" value="skip" checked /> <strong><?php esc_html_e( 'Skip', 'wpdm' ); ?></strong> — <?php esc_html_e( 'Ignore duplicates (recommended)', 'wpdm' ); ?></label><br />
						<label><input type="radio" name="duplicate_action" value="update" /> <strong><?php esc_html_e( 'Update', 'wpdm' ); ?></strong> — <?php esc_html_e( 'Overwrite existing records', 'wpdm' ); ?></label><br />
						<label><input type="radio" name="duplicate_action" value="fail" /> <strong><?php esc_html_e( 'Fail', 'wpdm' ); ?></strong> — <?php esc_html_e( 'Stop and rollback import on first duplicate or validation error', 'wpdm' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Status for New Records', 'wpdm' ); ?></th>
					<td>
						<label><input type="radio" name="import_status" value="0" /> <strong><?php esc_html_e( 'Pending', 'wpdm' ); ?></strong></label><br />
						<label><input type="radio" name="import_status" value="1" checked /> <strong><?php esc_html_e( 'Approved', 'wpdm' ); ?></strong></label>
					</td>
				</tr>
			</table>

			<p class="submit">
				<button type="submit" class="button button-primary button-large">
					⬆️ <?php esc_html_e( 'Import CSV', 'wpdm' ); ?>
				</button>
			</p>
		</form>
	</div>
</div>
