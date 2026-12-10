<?php
/**
 * Admin Template: Records List Tab (with Search, Bulk Actions, POST-only mutations)
 *
 * @var string $slug
 * @var array  $schema
 * @package WP_Database_Maker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$current_status = isset( $_GET['status_filter'] ) ? sanitize_key( wp_unslash( $_GET['status_filter'] ) ) : 'all';
$search_query   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

$status_value = 'all';
if ( 'approved' === $current_status ) {
	$status_value = 1;
} elseif ( 'pending' === $current_status ) {
	$status_value = 0;
}

$orderby  = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'created_at';
$order    = isset( $_GET['order'] ) && 'ASC' === strtoupper( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC';
$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
$per_page = 20;
$offset   = ( $paged - 1 ) * $per_page;

$rows = WPDM_CRUD::get_rows(
	$slug,
	[
		'limit'   => $per_page,
		'offset'  => $offset,
		'status'  => $status_value,
		'search'  => $search_query,
		'orderby' => $orderby,
		'order'   => $order,
	]
);

$total_items = WPDM_CRUD::get_row_count_filtered( $slug, $search_query, $status_value );
$total_pages = (int) ceil( $total_items / $per_page );
?>

<div class="wpdm-records-toolbar">
	<nav class="nav-tab-wrapper wpdm-sub-tabs">
		<?php
		$status_tabs = [
			'all'      => __( 'All', 'wpdm' ),
			'approved' => __( 'Approved', 'wpdm' ),
			'pending'  => __( 'Pending', 'wpdm' ),
		];
		foreach ( $status_tabs as $st_key => $st_label ) :
			$st_url = add_query_arg(
				[
					'page'          => 'wp-database-maker',
					'view'          => 'manage',
					'slug'          => $slug,
					'data_tab'      => 'list',
					'status_filter' => $st_key,
				],
				admin_url( 'admin.php' )
			);
			?>
			<a href="<?php echo esc_url( $st_url ); ?>"
				class="nav-tab<?php echo $current_status === $st_key ? ' nav-tab-active' : ''; ?>">
				<?php echo esc_html( $st_label ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="wpdm-admin-search-form">
		<input type="hidden" name="page" value="wp-database-maker" />
		<input type="hidden" name="view" value="manage" />
		<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
		<input type="hidden" name="data_tab" value="list" />
		<input type="hidden" name="status_filter" value="<?php echo esc_attr( $current_status ); ?>" />
		<input type="search" name="s" value="<?php echo esc_attr( $search_query ); ?>" placeholder="<?php esc_attr_e( 'Search records...', 'wpdm' ); ?>" />
		<button type="submit" class="button"><?php esc_html_e( 'Search', 'wpdm' ); ?></button>
		<?php if ( '' !== $search_query ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=list&status_filter=' . rawurlencode( $current_status ) ) ); ?>" class="button">
				<?php esc_html_e( 'Clear', 'wpdm' ); ?>
			</a>
		<?php endif; ?>
	</form>
</div>

<div class="tablenav top">
	<div class="alignleft actions bulkactions">
		<form method="post" action="" id="wpdm-bulk-form">
			<?php wp_nonce_field( 'wpdm_bulk_records_' . $slug ); ?>
			<input type="hidden" name="wpdm_action" value="bulk_records" />
			<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
			<label for="wpdm-bulk-action-selector" class="screen-reader-text"><?php esc_html_e( 'Select bulk action', 'wpdm' ); ?></label>
			<select name="wpdm_bulk_action" id="wpdm-bulk-action-selector">
				<option value=""><?php esc_html_e( 'Bulk actions', 'wpdm' ); ?></option>
				<option value="approve"><?php esc_html_e( 'Approve', 'wpdm' ); ?></option>
				<option value="hide"><?php esc_html_e( 'Hide (Pending)', 'wpdm' ); ?></option>
				<option value="delete"><?php esc_html_e( 'Delete Permanently', 'wpdm' ); ?></option>
			</select>
			<button type="submit" class="button action" id="wpdm-do-bulk"><?php esc_html_e( 'Apply', 'wpdm' ); ?></button>
		</form>
	</div>

	<?php if ( $total_pages > 1 ) : ?>
		<?php $range = 2; ?>
		<div class="tablenav-pages">
			<span class="displaying-num">
				<?php
				printf(
					/* translators: 1: first item, 2: last item, 3: total items */
					esc_html__( 'Showing %1$d-%2$d of %3$d total', 'wpdm' ),
					(int) ( $offset + 1 ),
					(int) min( $offset + $per_page, $total_items ),
					(int) $total_items
				);
				?>
			</span>
			<form method="get" class="wpdm-admin-pagination-form">
				<input type="hidden" name="page" value="wp-database-maker" />
				<input type="hidden" name="view" value="manage" />
				<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
				<input type="hidden" name="data_tab" value="list" />
				<?php if ( 'all' !== $current_status ) : ?>
					<input type="hidden" name="status_filter" value="<?php echo esc_attr( $current_status ); ?>" />
				<?php endif; ?>
				<?php if ( '' !== $search_query ) : ?>
					<input type="hidden" name="s" value="<?php echo esc_attr( $search_query ); ?>" />
				<?php endif; ?>
				<input type="hidden" name="orderby" value="<?php echo esc_attr( $orderby ); ?>" />
				<input type="hidden" name="order" value="<?php echo esc_attr( $order ); ?>" />

				<?php
				if ( $paged > 1 ) {
					echo '<button type="submit" name="paged" value="1" class="button" title="' . esc_attr__( 'First Page', 'wpdm' ) . '">«</button>';
					echo '<button type="submit" name="paged" value="' . esc_attr( (string) ( $paged - 1 ) ) . '" class="button" title="' . esc_attr__( 'Previous Page', 'wpdm' ) . '">‹</button>';
				} else {
					echo '<button type="button" class="button" disabled>‹</button>';
				}

				$start = max( 1, $paged - $range );
				$end   = min( $total_pages, $paged + $range );

				if ( $start > 1 ) {
					echo '<button type="submit" name="paged" value="1" class="button">1</button>';
					if ( $start > 2 ) {
						echo '<span class="wpdm-ellipsis">…</span>';
					}
				}

				for ( $i = $start; $i <= $end; $i++ ) {
					if ( $i === $paged ) {
						echo '<button type="button" class="button button-primary" disabled>' . esc_html( (string) $i ) . '</button>';
					} else {
						echo '<button type="submit" name="paged" value="' . esc_attr( (string) $i ) . '" class="button">' . esc_html( (string) $i ) . '</button>';
					}
				}

				if ( $end < $total_pages ) {
					if ( $end < $total_pages - 1 ) {
						echo '<span class="wpdm-ellipsis">…</span>';
					}
					echo '<button type="submit" name="paged" value="' . esc_attr( (string) $total_pages ) . '" class="button">' . esc_html( (string) $total_pages ) . '</button>';
				}

				if ( $paged < $total_pages ) {
					echo '<button type="submit" name="paged" value="' . esc_attr( (string) ( $paged + 1 ) ) . '" class="button" title="' . esc_attr__( 'Next Page', 'wpdm' ) . '">›</button>';
					echo '<button type="submit" name="paged" value="' . esc_attr( (string) $total_pages ) . '" class="button" title="' . esc_attr__( 'Last Page', 'wpdm' ) . '">»</button>';
				} else {
					echo '<button type="button" class="button" disabled>›</button>';
				}
				?>
			</form>
		</div>
	<?php else : ?>
		<div class="tablenav-pages one-page">
			<span class="displaying-num">
				<?php
				printf(
					/* translators: %s: number of items */
					esc_html( _n( '%s item', '%s items', $total_items, 'wpdm' ) ),
					esc_html( number_format_i18n( $total_items ) )
				);
				?>
			</span>
		</div>
	<?php endif; ?>
	<br class="clear" />
</div>

<?php if ( empty( $rows ) ) : ?>
	<p><?php esc_html_e( 'No records found.', 'wpdm' ); ?></p>
<?php else : ?>
	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<td class="manage-column column-cb check-column">
					<input type="checkbox" id="wpdm-select-all" aria-label="<?php esc_attr_e( 'Select all records', 'wpdm' ); ?>" />
				</td>
				<?php foreach ( $schema as $column ) : ?>
					<?php
					$metadata       = $column['metadata'];
					$label          = (string) ( $metadata['label'] ?? $column['name'] );
					$is_current     = ( $orderby === $column['name'] );
					$next_order     = ( $is_current && 'ASC' === $order ) ? 'DESC' : 'ASC';
					$sort_url       = add_query_arg(
						[
							'orderby' => $column['name'],
							'order'   => $next_order,
						],
						remove_query_arg( [ 'orderby', 'order' ] )
					);
					$sort_indicator = $is_current ? ( 'ASC' === $order ? ' ▲' : ' ▼' ) : '';
					?>
					<th>
						<a href="<?php echo esc_url( $sort_url ); ?>" class="wpdm-sort-link">
							<?php echo esc_html( $label . $sort_indicator ); ?>
						</a>
					</th>
				<?php endforeach; ?>
				<th><?php esc_html_e( 'Actions', 'wpdm' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $rows as $row ) : ?>
				<?php $row_id = (int) $row['id']; ?>
				<tr>
					<th scope="row" class="check-column">
						<input type="checkbox" name="record_ids[]" value="<?php echo esc_attr( (string) $row_id ); ?>" form="wpdm-bulk-form" class="wpdm-record-checkbox" />
					</th>
					<?php foreach ( $schema as $column ) : ?>
						<td>
							<?php
							$value      = (string) ( $row[ $column['name'] ] ?? '' );
							$field_type = (string) ( $column['metadata']['type'] ?? 'text' );

							if ( 'status' === $column['name'] ) {
								$is_approved = ( 1 === (int) $value );
								echo $is_approved
									? '<span class="wpdm-badge wpdm-badge-approved">✓ ' . esc_html__( 'Approved', 'wpdm' ) . '</span>'
									: '<span class="wpdm-badge wpdm-badge-pending">⏳ ' . esc_html__( 'Pending', 'wpdm' ) . '</span>';
							} elseif ( 'checkbox' === $field_type ) {
								echo ( 1 === (int) $value )
									? '<span class="wpdm-check-yes">✓</span>'
									: '<span class="wpdm-check-no">✗</span>';
							} elseif ( in_array( $field_type, [ 'image', 'photo' ], true ) && '' !== $value ) {
								echo WPDM_Frontend::render_image_cell( $value, (string) ( $column['metadata']['label'] ?? $column['name'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							} elseif ( mb_strlen( $value ) > 50 ) {
								echo esc_html( mb_substr( $value, 0, 50 ) . '…' );
							} else {
								echo esc_html( $value );
							}
							?>
						</td>
					<?php endforeach; ?>
					<td class="wpdm-actions">
						<?php if ( isset( $row['status'] ) ) : ?>
							<?php $is_approved = ( 1 === (int) $row['status'] ); ?>
							<form method="post" action="" class="wpdm-inline-form">
								<?php wp_nonce_field( 'wpdm_status_row_' . $slug . '_' . $row_id ); ?>
								<input type="hidden" name="wpdm_action" value="toggle_status" />
								<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
								<input type="hidden" name="row_id" value="<?php echo esc_attr( (string) $row_id ); ?>" />
								<input type="hidden" name="new_status" value="<?php echo $is_approved ? '0' : '1'; ?>" />
								<button type="submit"
									class="wpdm-btn-icon <?php echo $is_approved ? 'wpdm-btn-approved' : 'wpdm-btn-pending'; ?>"
									title="<?php echo $is_approved ? esc_attr__( 'Hide', 'wpdm' ) : esc_attr__( 'Approve', 'wpdm' ); ?>">
									<?php echo $is_approved ? '👁️' : '⏳'; ?>
								</button>
							</form>
						<?php endif; ?>

						<?php
						$edit_url = add_query_arg(
							[
								'page' => 'wp-database-maker',
								'view' => 'manage',
								'slug' => $slug,
								'edit' => $row_id,
							],
							admin_url( 'admin.php' )
						);
						?>
						<a href="<?php echo esc_url( $edit_url ); ?>"
							class="wpdm-btn-icon wpdm-btn-edit"
							title="<?php esc_attr_e( 'Edit', 'wpdm' ); ?>">
							✏️
						</a>

						<form method="post" action="" class="wpdm-inline-form wpdm-confirm-form" data-confirm="<?php esc_attr_e( 'Are you sure you want to delete this record?', 'wpdm' ); ?>">
							<?php wp_nonce_field( 'wpdm_delete_row_' . $slug . '_' . $row_id ); ?>
							<input type="hidden" name="wpdm_action" value="delete_row" />
							<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
							<input type="hidden" name="row_id" value="<?php echo esc_attr( (string) $row_id ); ?>" />
							<button type="submit"
								class="wpdm-btn-icon wpdm-btn-delete"
								title="<?php esc_attr_e( 'Delete', 'wpdm' ); ?>">
								🗑️
							</button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>
