<?php
/**
 * Admin Template: Tables List
 *
 * @var array<int, array{slug: string, full_name: string}> $tables
 * @package WP_Database_Maker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wpdm-list-tables">
	<?php if ( empty( $tables ) ) : ?>
		<p><?php esc_html_e( 'You have not created any tables yet.', 'wpdm' ); ?></p>
	<?php else : ?>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th style="width: 15%;"><?php esc_html_e( 'Table Name', 'wpdm' ); ?></th>
					<th style="width: 10%;"><?php esc_html_e( 'Slug', 'wpdm' ); ?></th>
					<th style="width: 8%;"><?php esc_html_e( 'Records', 'wpdm' ); ?></th>
					<th style="width: 24%;"><?php esc_html_e( 'Table Shortcode', 'wpdm' ); ?></th>
					<th style="width: 24%;"><?php esc_html_e( 'Form Shortcode', 'wpdm' ); ?></th>
					<th style="width: 19%;"><?php esc_html_e( 'Actions', 'wpdm' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $tables as $table ) : ?>
					<?php
					$row_count       = WPDM_DB::get_row_count( $table['slug'] );
					$table_shortcode = '[database_maker table="' . $table['slug'] . '"]';
					$form_shortcode  = '[database_maker_form table="' . $table['slug'] . '"]';
					$manage_url      = add_query_arg(
						[
							'page' => 'wp-database-maker',
							'view' => 'manage',
							'slug' => $table['slug'],
						],
						admin_url( 'admin.php' )
					);
					?>
					<tr>
						<td><strong><?php echo esc_html( ucfirst( str_replace( '_', ' ', $table['slug'] ) ) ); ?></strong></td>
						<td><code><?php echo esc_html( $table['slug'] ); ?></code></td>
						<td><?php echo esc_html( number_format_i18n( $row_count ) ); ?></td>
						<td>
							<div class="wpdm-shortcode-row">
								<input type="text" readonly value="<?php echo esc_attr( $table_shortcode ); ?>" class="wpdm-shortcode-input" />
								<button type="button" class="button wpdm-copy-btn"
									data-clipboard-text="<?php echo esc_attr( $table_shortcode ); ?>"
									title="<?php esc_attr_e( 'Copy to clipboard', 'wpdm' ); ?>">
									📋
								</button>
							</div>
						</td>
						<td>
							<div class="wpdm-shortcode-row">
								<input type="text" readonly value="<?php echo esc_attr( $form_shortcode ); ?>" class="wpdm-shortcode-input" />
								<button type="button" class="button wpdm-copy-btn"
									data-clipboard-text="<?php echo esc_attr( $form_shortcode ); ?>"
									title="<?php esc_attr_e( 'Copy to clipboard', 'wpdm' ); ?>">
									📋
								</button>
							</div>
						</td>
						<td>
							<a href="<?php echo esc_url( $manage_url ); ?>" class="button button-primary">
								<?php esc_html_e( 'Manage Table', 'wpdm' ); ?>
							</a>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
