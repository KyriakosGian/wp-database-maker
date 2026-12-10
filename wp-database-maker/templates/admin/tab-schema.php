<?php
/**
 * Admin Template: Schema Management Tab
 *
 * @var string $slug
 * @package WP_Database_Maker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$user_schema   = WPDM_DB::get_schema( $slug );
$editing_field = isset( $_GET['edit_field'] ) ? sanitize_key( wp_unslash( $_GET['edit_field'] ) ) : '';
$field_types   = [ 'text', 'textarea', 'number', 'integer', 'email', 'url', 'date', 'image', 'checkbox', 'dropdown' ];
?>
<div class="wpdm-schema-section">
	<h2><?php esc_html_e( 'Table Schema Management', 'wpdm' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Add, edit, reorder, or remove fields from this table. Changes take effect immediately.', 'wpdm' ); ?>
	</p>

	<h3><?php esc_html_e( 'Current Fields', 'wpdm' ); ?></h3>
	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th style="width: 13%;"><?php esc_html_e( 'Field Name', 'wpdm' ); ?></th>
				<th style="width: 17%;"><?php esc_html_e( 'Label', 'wpdm' ); ?></th>
				<th style="width: 10%;"><?php esc_html_e( 'Type', 'wpdm' ); ?></th>
				<th style="width: 12%;"><?php esc_html_e( 'Database Type', 'wpdm' ); ?></th>
				<th style="width: 8%;"><?php esc_html_e( 'Required', 'wpdm' ); ?></th>
				<th style="width: 8%;"><?php esc_html_e( 'Searchable', 'wpdm' ); ?></th>
				<th style="width: 9%;"><?php esc_html_e( 'Displayable', 'wpdm' ); ?></th>
				<th style="width: 8%;"><?php esc_html_e( 'Order', 'wpdm' ); ?></th>
				<th style="width: 15%;"><?php esc_html_e( 'Actions', 'wpdm' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php
			$system_fields = [
				[ 'name' => 'id', 'label' => 'ID', 'type' => 'Auto-increment', 'db_type' => 'BIGINT UNSIGNED' ],
				[ 'name' => 'status', 'label' => 'Status', 'type' => 'Boolean', 'db_type' => 'TINYINT(1)' ],
				[ 'name' => 'created_at', 'label' => 'Created At', 'type' => 'Timestamp', 'db_type' => 'DATETIME' ],
			];
			foreach ( $system_fields as $sys_field ) :
				?>
				<tr class="wpdm-system-row">
					<td><code><?php echo esc_html( $sys_field['name'] ); ?></code></td>
					<td><?php echo esc_html( $sys_field['label'] ); ?></td>
					<td><em><?php echo esc_html( $sys_field['type'] ); ?></em></td>
					<td><code><?php echo esc_html( $sys_field['db_type'] ); ?></code></td>
					<td>—</td>
					<td>—</td>
					<td>—</td>
					<td>—</td>
					<td><em class="wpdm-muted"><?php esc_html_e( 'System field', 'wpdm' ); ?></em></td>
				</tr>
			<?php endforeach; ?>

			<?php
			$total_fields = count( $user_schema );
			foreach ( $user_schema as $field_index => $field ) :
				$field_name     = $field['name'];
				$field_label    = (string) ( $field['metadata']['label'] ?? $field_name );
				$field_type     = (string) ( $field['metadata']['type'] ?? 'text' );
				$db_type        = (string) $field['type'];
				$is_required    = ! empty( $field['metadata']['is_required'] );
				$is_searchable  = ! empty( $field['metadata']['is_searchable'] );
				$is_displayable = ! empty( $field['metadata']['is_displayable'] );
				$is_first       = ( 0 === $field_index );
				$is_last        = ( $field_index === $total_fields - 1 );
				?>
				<tr>
					<td><code><?php echo esc_html( $field_name ); ?></code></td>
					<td><?php echo esc_html( $field_label ); ?></td>
					<td><?php echo esc_html( ucfirst( $field_type ) ); ?></td>
					<td><code><?php echo esc_html( $db_type ); ?></code></td>
					<td><?php echo $is_required ? '<span class="wpdm-flag-req">⚠️ ' . esc_html__( 'Yes', 'wpdm' ) . '</span>' : '<span class="wpdm-muted">— ' . esc_html__( 'No', 'wpdm' ) . '</span>'; ?></td>
					<td><?php echo $is_searchable ? '<span class="wpdm-check-yes">✓ ' . esc_html__( 'Yes', 'wpdm' ) . '</span>' : '<span class="wpdm-muted">✗ ' . esc_html__( 'No', 'wpdm' ) . '</span>'; ?></td>
					<td><?php echo $is_displayable ? '<span class="wpdm-check-yes">✓ ' . esc_html__( 'Yes', 'wpdm' ) . '</span>' : '<span class="wpdm-muted">✗ ' . esc_html__( 'No', 'wpdm' ) . '</span>'; ?></td>
					<td style="text-align: center;">
						<?php if ( ! $is_first ) : ?>
							<form method="post" action="" class="wpdm-inline-form">
								<?php wp_nonce_field( 'wpdm_move_field_' . $slug . '_' . $field_name ); ?>
								<input type="hidden" name="wpdm_action" value="move_field_up" />
								<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
								<input type="hidden" name="field" value="<?php echo esc_attr( $field_name ); ?>" />
								<button type="submit" class="button button-small" title="<?php esc_attr_e( 'Move Up', 'wpdm' ); ?>">⬆️</button>
							</form>
						<?php endif; ?>
						<?php if ( ! $is_last ) : ?>
							<form method="post" action="" class="wpdm-inline-form">
								<?php wp_nonce_field( 'wpdm_move_field_' . $slug . '_' . $field_name ); ?>
								<input type="hidden" name="wpdm_action" value="move_field_down" />
								<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
								<input type="hidden" name="field" value="<?php echo esc_attr( $field_name ); ?>" />
								<button type="submit" class="button button-small" title="<?php esc_attr_e( 'Move Down', 'wpdm' ); ?>">⬇️</button>
							</form>
						<?php endif; ?>
					</td>
					<td>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=schema&edit_field=' . rawurlencode( $field_name ) ) ); ?>"
							class="button button-small">
							✏️ <?php esc_html_e( 'Edit', 'wpdm' ); ?>
						</a>
						<form method="post" action="" class="wpdm-inline-form wpdm-confirm-form"
							data-confirm="<?php echo esc_attr( sprintf( /* translators: %s: field label */ __( 'Are you sure you want to delete the field "%s"? All data in this field will be permanently lost!', 'wpdm' ), $field_label ) ); ?>">
							<?php wp_nonce_field( 'wpdm_remove_field_' . $slug . '_' . $field_name ); ?>
							<input type="hidden" name="wpdm_action" value="remove_field" />
							<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
							<input type="hidden" name="field" value="<?php echo esc_attr( $field_name ); ?>" />
							<button type="submit" class="button button-small wpdm-delete-field">
								🗑️ <?php esc_html_e( 'Delete', 'wpdm' ); ?>
							</button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<hr class="wpdm-divider" />

	<?php
	$field_to_edit = null;
	if ( '' !== $editing_field ) {
		foreach ( $user_schema as $f ) {
			if ( $f['name'] === $editing_field ) {
				$field_to_edit = $f;
				break;
			}
		}
	}

	$is_edit_mode = null !== $field_to_edit;
	$meta         = $is_edit_mode ? $field_to_edit['metadata'] : [];
	$val_rules    = is_array( $meta['validation'] ?? null ) ? $meta['validation'] : [];
	$current_type = $is_edit_mode ? (string) ( $meta['type'] ?? 'text' ) : 'text';
	?>

	<h3>
		<?php
		if ( $is_edit_mode ) {
			echo esc_html( __( 'Edit Field', 'wpdm' ) . ': ' . ( $meta['label'] ?? $editing_field ) );
		} else {
			esc_html_e( '➕ Add New Field', 'wpdm' );
		}
		?>
	</h3>

	<form method="post" action="" class="wpdm-schema-field-form">
		<?php wp_nonce_field( $is_edit_mode ? 'wpdm_edit_field' : 'wpdm_add_field' ); ?>
		<input type="hidden" name="wpdm_action" value="<?php echo $is_edit_mode ? 'edit_field' : 'add_field'; ?>" />
		<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
		<?php if ( $is_edit_mode ) : ?>
			<input type="hidden" name="old_field_name" value="<?php echo esc_attr( $editing_field ); ?>" />
		<?php endif; ?>

		<table class="form-table">
			<tr>
				<th scope="row"><label for="wpdm_schema_field_name"><?php esc_html_e( 'Field Name (Slug)', 'wpdm' ); ?> *</label></th>
				<td>
					<input type="text" id="wpdm_schema_field_name" name="field_name"
						value="<?php echo $is_edit_mode ? esc_attr( $editing_field ) : ''; ?>"
						class="regular-text" required pattern="[a-z0-9_]+" maxlength="48"
						placeholder="e.g., phone_number" />
					<p class="description"><?php esc_html_e( 'Lowercase letters, numbers, and underscores only.', 'wpdm' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wpdm_schema_field_label"><?php esc_html_e( 'Field Label', 'wpdm' ); ?> *</label></th>
				<td>
					<input type="text" id="wpdm_schema_field_label" name="field_label"
						value="<?php echo $is_edit_mode ? esc_attr( (string) ( $meta['label'] ?? '' ) ) : ''; ?>"
						class="regular-text" required placeholder="e.g., Phone Number" />
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wpdm_schema_field_type"><?php esc_html_e( 'Field Type', 'wpdm' ); ?> *</label></th>
				<td>
					<select id="wpdm_schema_field_type" name="field_type" class="regular-text wpdm-schema-type-select" required>
						<?php foreach ( $field_types as $ft ) : ?>
							<option value="<?php echo esc_attr( $ft ); ?>" <?php selected( $current_type, $ft ); ?>>
								<?php echo esc_html( ucfirst( $ft ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<?php if ( $is_edit_mode ) : ?>
						<p class="description wpdm-warning-text">
							<?php esc_html_e( '⚠️ Warning: Changing type may cause data incompatibility. Existing data is not automatically converted.', 'wpdm' ); ?>
						</p>
					<?php endif; ?>
				</td>
			</tr>

			<tr class="wpdm-cond-row wpdm-cond-text">
				<th scope="row"><label for="wpdm_schema_text_size"><?php esc_html_e( 'Text Size', 'wpdm' ); ?></label></th>
				<td>
					<select id="wpdm_schema_text_size" name="text_size" class="regular-text">
						<option value="255">VARCHAR(255)</option>
						<option value="100">VARCHAR(100)</option>
						<option value="500">VARCHAR(500)</option>
						<option value="TEXT">TEXT (unlimited)</option>
					</select>
				</td>
			</tr>

			<tr class="wpdm-cond-row wpdm-cond-integer">
				<th scope="row"><label for="wpdm_schema_int_size"><?php esc_html_e( 'Integer Size', 'wpdm' ); ?></label></th>
				<td>
					<select id="wpdm_schema_int_size" name="int_size" class="regular-text">
						<option value="TINYINT">TINYINT (-128 to 127)</option>
						<option value="SMALLINT">SMALLINT (-32K to 32K)</option>
						<option value="MEDIUMINT">MEDIUMINT (-8M to 8M)</option>
						<option value="INT">INT (-2B to 2B)</option>
						<option value="BIGINT" selected>BIGINT (default, very large)</option>
					</select>
				</td>
			</tr>

			<tr class="wpdm-cond-row wpdm-cond-number">
				<th scope="row"><?php esc_html_e( 'Decimal Options', 'wpdm' ); ?></th>
				<td>
					<label for="wpdm_schema_precision"><?php esc_html_e( 'Precision:', 'wpdm' ); ?></label>
					<input type="number" id="wpdm_schema_precision" name="decimal_precision" value="10" min="1" max="65" class="small-text" />
					<label for="wpdm_schema_scale"><?php esc_html_e( 'Scale:', 'wpdm' ); ?></label>
					<input type="number" id="wpdm_schema_scale" name="decimal_scale" value="2" min="0" max="30" class="small-text" />
				</td>
			</tr>

			<tr class="wpdm-cond-row wpdm-cond-dropdown">
				<th scope="row"><label for="wpdm_schema_dropdown_options"><?php esc_html_e( 'Dropdown Options', 'wpdm' ); ?></label></th>
				<td>
					<textarea id="wpdm_schema_dropdown_options" name="dropdown_options" class="large-text" rows="4"
						placeholder="<?php esc_attr_e( 'One option per line', 'wpdm' ); ?>"><?php
						if ( ! empty( $meta['options'] ) && is_array( $meta['options'] ) ) {
							echo esc_textarea( implode( "\n", $meta['options'] ) );
						}
						?></textarea>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Field Options', 'wpdm' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="is_required" value="1" <?php checked( $is_edit_mode && ! empty( $meta['is_required'] ) ); ?> />
						<?php esc_html_e( 'Required (NOT NULL)', 'wpdm' ); ?>
					</label><br />
					<label>
						<input type="checkbox" name="is_searchable" value="1" <?php checked( ! $is_edit_mode || ! empty( $meta['is_searchable'] ) ); ?> />
						<?php esc_html_e( 'Searchable (Include in search)', 'wpdm' ); ?>
					</label><br />
					<label>
						<input type="checkbox" name="is_displayable" value="1" <?php checked( ! $is_edit_mode || ! empty( $meta['is_displayable'] ) ); ?> />
						<?php esc_html_e( 'Displayable (Show in frontend table)', 'wpdm' ); ?>
					</label>
				</td>
			</tr>

			<tr class="wpdm-cond-row wpdm-cond-text wpdm-cond-textarea">
				<th scope="row"><?php esc_html_e( 'Length Validation', 'wpdm' ); ?></th>
				<td>
					<label for="val_min_length"><?php esc_html_e( 'Min Length:', 'wpdm' ); ?></label>
					<input type="number" id="val_min_length" name="val_min_length" min="0" class="small-text"
						value="<?php echo isset( $val_rules['min_length'] ) ? esc_attr( (string) $val_rules['min_length'] ) : ''; ?>" />
					<label for="val_max_length"><?php esc_html_e( 'Max Length:', 'wpdm' ); ?></label>
					<input type="number" id="val_max_length" name="val_max_length" min="1" class="small-text"
						value="<?php echo isset( $val_rules['max_length'] ) ? esc_attr( (string) $val_rules['max_length'] ) : ''; ?>" />
				</td>
			</tr>

			<tr class="wpdm-cond-row wpdm-cond-number wpdm-cond-integer">
				<th scope="row"><?php esc_html_e( 'Range Validation', 'wpdm' ); ?></th>
				<td>
					<label for="val_min_value"><?php esc_html_e( 'Min Value:', 'wpdm' ); ?></label>
					<input type="number" step="any" id="val_min_value" name="val_min_value" class="small-text"
						value="<?php echo isset( $val_rules['min_value'] ) ? esc_attr( (string) $val_rules['min_value'] ) : ''; ?>" />
					<label for="val_max_value"><?php esc_html_e( 'Max Value:', 'wpdm' ); ?></label>
					<input type="number" step="any" id="val_max_value" name="val_max_value" class="small-text"
						value="<?php echo isset( $val_rules['max_value'] ) ? esc_attr( (string) $val_rules['max_value'] ) : ''; ?>" />
				</td>
			</tr>

			<tr class="wpdm-cond-row wpdm-cond-text">
				<th scope="row"><?php esc_html_e( 'Regex Pattern', 'wpdm' ); ?></th>
				<td>
					<input type="text" name="val_pattern" class="regular-text code"
						value="<?php echo esc_attr( (string) ( $val_rules['pattern'] ?? '' ) ); ?>"
						placeholder="^[A-Z0-9\-]+$" />
					<br />
					<input type="text" name="val_pattern_message" class="regular-text" style="margin-top: 6px;"
						value="<?php echo esc_attr( (string) ( $val_rules['pattern_message'] ?? '' ) ); ?>"
						placeholder="<?php esc_attr_e( 'Custom error message (optional)', 'wpdm' ); ?>" />
				</td>
			</tr>
		</table>

		<p class="submit">
			<input type="submit" class="button button-primary"
				value="<?php echo $is_edit_mode ? esc_attr__( 'Update Field', 'wpdm' ) : esc_attr__( 'Add Field', 'wpdm' ); ?>" />
			<?php if ( $is_edit_mode ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=schema' ) ); ?>" class="button">
					<?php esc_html_e( 'Cancel', 'wpdm' ); ?>
				</a>
			<?php endif; ?>
		</p>
	</form>
</div>
