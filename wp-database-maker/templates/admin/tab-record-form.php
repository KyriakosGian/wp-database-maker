<?php
/**
 * Admin Template: Add / Edit Record Tab
 *
 * @var string     $slug
 * @var array      $schema
 * @var int        $edit_id
 * @var array|null $edit_data
 * @package WP_Database_Maker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wpdm-row-form">
	<h2><?php echo $edit_id > 0 ? esc_html__( 'Edit Record', 'wpdm' ) : esc_html__( 'Add New Record', 'wpdm' ); ?></h2>

	<form method="post" action="">
		<?php wp_nonce_field( 'wpdm_save_row' ); ?>
		<input type="hidden" name="wpdm_action" value="save_row" />
		<input type="hidden" name="table_slug" value="<?php echo esc_attr( $slug ); ?>" />
		<?php if ( $edit_id > 0 ) : ?>
			<input type="hidden" name="row_id" value="<?php echo esc_attr( (string) $edit_id ); ?>" />
		<?php endif; ?>

		<table class="form-table">
			<?php foreach ( $schema as $column ) : ?>
				<?php
				if ( in_array( $column['name'], WPDM_DB::SYSTEM_COLUMNS, true ) ) {
					continue;
				}

				$metadata         = $column['metadata'];
				$label            = (string) ( $metadata['label'] ?? $column['name'] );
				$type             = (string) ( $metadata['type'] ?? 'text' );
				$value            = (string) ( $edit_data[ $column['name'] ] ?? '' );
				$is_required      = ! empty( $metadata['is_required'] ) || ( isset( $column['null'] ) && 'NO' === $column['null'] );
				$validation_attrs = WPDM_Frontend::build_html5_validation_attrs( $column );
				?>
				<tr>
					<th scope="row">
						<label for="field_<?php echo esc_attr( $column['name'] ); ?>">
							<?php echo esc_html( $label ); ?>
							<?php if ( $is_required ) : ?>
								<span class="wpdm-required-star">*</span>
							<?php endif; ?>
						</label>
					</th>
					<td>
						<?php
						// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $validation_attrs is pre-escaped.
						if ( 'dropdown' === $type ) :
							?>
							<select name="row_data[<?php echo esc_attr( $column['name'] ); ?>]"
								id="field_<?php echo esc_attr( $column['name'] ); ?>"
								<?php echo $validation_attrs; ?>>
								<option value="">-- <?php esc_html_e( 'Select', 'wpdm' ); ?> --</option>
								<?php if ( ! empty( $metadata['options'] ) && is_array( $metadata['options'] ) ) : ?>
									<?php foreach ( $metadata['options'] as $option ) : ?>
										<option value="<?php echo esc_attr( (string) $option ); ?>" <?php selected( $value, (string) $option ); ?>>
											<?php echo esc_html( (string) $option ); ?>
										</option>
									<?php endforeach; ?>
								<?php endif; ?>
							</select>
						<?php elseif ( 'checkbox' === $type ) : ?>
							<input type="checkbox"
								name="row_data[<?php echo esc_attr( $column['name'] ); ?>]"
								id="field_<?php echo esc_attr( $column['name'] ); ?>"
								value="1"
								<?php checked( $value, '1' ); ?> />
						<?php elseif ( 'textarea' === $type ) : ?>
							<textarea name="row_data[<?php echo esc_attr( $column['name'] ); ?>]"
								id="field_<?php echo esc_attr( $column['name'] ); ?>"
								rows="5"
								class="large-text"
								<?php echo $validation_attrs; ?>><?php echo esc_textarea( $value ); ?></textarea>
						<?php elseif ( 'date' === $type ) : ?>
							<input type="date"
								name="row_data[<?php echo esc_attr( $column['name'] ); ?>]"
								id="field_<?php echo esc_attr( $column['name'] ); ?>"
								value="<?php echo esc_attr( $value ); ?>"
								class="regular-text"
								<?php echo $validation_attrs; ?> />
						<?php elseif ( 'number' === $type ) : ?>
							<input type="number"
								step="0.01"
								name="row_data[<?php echo esc_attr( $column['name'] ); ?>]"
								id="field_<?php echo esc_attr( $column['name'] ); ?>"
								value="<?php echo esc_attr( $value ); ?>"
								class="regular-text"
								<?php echo $validation_attrs; ?> />
						<?php elseif ( 'integer' === $type ) : ?>
							<input type="number"
								step="1"
								name="row_data[<?php echo esc_attr( $column['name'] ); ?>]"
								id="field_<?php echo esc_attr( $column['name'] ); ?>"
								value="<?php echo esc_attr( $value ); ?>"
								class="regular-text"
								<?php echo $validation_attrs; ?> />
						<?php elseif ( 'email' === $type ) : ?>
							<input type="email"
								name="row_data[<?php echo esc_attr( $column['name'] ); ?>]"
								id="field_<?php echo esc_attr( $column['name'] ); ?>"
								value="<?php echo esc_attr( $value ); ?>"
								class="regular-text"
								<?php echo $validation_attrs; ?> />
						<?php elseif ( 'url' === $type ) : ?>
							<input type="url"
								name="row_data[<?php echo esc_attr( $column['name'] ); ?>]"
								id="field_<?php echo esc_attr( $column['name'] ); ?>"
								value="<?php echo esc_attr( $value ); ?>"
								class="regular-text"
								placeholder="https://"
								<?php echo $validation_attrs; ?> />
						<?php elseif ( in_array( $type, [ 'image', 'photo' ], true ) ) : ?>
							<?php
							$preview_url = '';
							if ( '' !== $value ) {
								$preview_url = ctype_digit( $value ) ? (string) wp_get_attachment_image_url( (int) $value, 'thumbnail' ) : $value;
							}
							?>
							<div class="wpdm-media-field">
								<input type="text"
									name="row_data[<?php echo esc_attr( $column['name'] ); ?>]"
									id="field_<?php echo esc_attr( $column['name'] ); ?>"
									value="<?php echo esc_attr( $value ); ?>"
									class="regular-text wpdm-image-input"
									placeholder="<?php esc_attr_e( 'Attachment ID or https://...', 'wpdm' ); ?>"
									<?php echo $validation_attrs; ?> />
								<button type="button" class="button wpdm-upload-image-btn">
									<?php esc_html_e( 'Select Image', 'wpdm' ); ?>
								</button>
								<div class="wpdm-image-preview">
									<?php if ( '' !== $preview_url ) : ?>
										<img src="<?php echo esc_url( $preview_url ); ?>" alt="" class="wpdm-preview-thumb" />
										<button type="button" class="button wpdm-remove-image-btn">
											<?php esc_html_e( 'Remove Image', 'wpdm' ); ?>
										</button>
									<?php endif; ?>
								</div>
							</div>
						<?php else : ?>
							<input type="text"
								name="row_data[<?php echo esc_attr( $column['name'] ); ?>]"
								id="field_<?php echo esc_attr( $column['name'] ); ?>"
								value="<?php echo esc_attr( $value ); ?>"
								class="regular-text"
								<?php echo $validation_attrs; ?> />
						<?php endif;
						// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>

		<p class="submit">
			<input type="submit" name="wpdm_save_row" class="button button-primary"
				value="<?php esc_attr_e( 'Save', 'wpdm' ); ?>" />
			<?php if ( $edit_id > 0 ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=list' ) ); ?>" class="button">
					<?php esc_html_e( 'Cancel', 'wpdm' ); ?>
				</a>
			<?php endif; ?>
		</p>
	</form>
</div>
