<?php
/**
 * Admin Template: Create Table Form
 *
 * @package WP_Database_Maker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<form method="post" action="" class="wpdm-create-form">
	<?php wp_nonce_field( 'wpdm_create_table' ); ?>
	<input type="hidden" name="wpdm_action" value="create_table" />

	<table class="form-table">
		<tr>
			<th scope="row">
				<label for="table_slug"><?php esc_html_e( 'Table Slug', 'wpdm' ); ?> *</label>
			</th>
			<td>
				<input type="text"
					name="table_slug"
					id="table_slug"
					class="regular-text"
					required
					pattern="[a-z0-9_]+"
					maxlength="48"
					placeholder="customer_list" />
				<p class="description">
					<?php esc_html_e( 'Only lowercase letters, numbers, and underscores (_). Max 48 characters. E.g. customer_list', 'wpdm' ); ?>
				</p>
			</td>
		</tr>
	</table>

	<h3><?php esc_html_e( 'Table Fields', 'wpdm' ); ?></h3>
	<p class="description">
		<?php esc_html_e( 'ID, Status, and Created_At system fields are added automatically.', 'wpdm' ); ?>
	</p>

	<div id="wpdm-fields-container">
		<!-- Dynamic field rows inserted by admin.js -->
	</div>

	<p>
		<button type="button" id="wpdm-add-field" class="button">
			<?php esc_html_e( '+ Add Field', 'wpdm' ); ?>
		</button>
	</p>

	<p class="submit">
		<input type="submit" name="wpdm_create_table" class="button button-primary"
			value="<?php esc_attr_e( 'Create Table', 'wpdm' ); ?>" />
	</p>
</form>
