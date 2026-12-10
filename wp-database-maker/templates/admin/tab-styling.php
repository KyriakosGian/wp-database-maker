<?php
/**
 * Admin Template: Styling Tab
 *
 * @var string $slug
 * @package WP_Database_Maker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$styles       = WPDM_Styles::get_styles( $slug );
$color_fields = [
	'header_bg'    => [
		'label'   => __( 'Header Background', 'wpdm' ),
		'default' => '#0073aa',
	],
	'header_text'  => [
		'label'   => __( 'Header Text Color', 'wpdm' ),
		'default' => '#ffffff',
	],
	'row_even'     => [
		'label'   => __( 'Row Even Color', 'wpdm' ),
		'default' => '#f9f9f9',
	],
	'row_odd'      => [
		'label'   => __( 'Row Odd Color', 'wpdm' ),
		'default' => '#ffffff',
	],
	'border_color' => [
		'label'   => __( 'Border Color', 'wpdm' ),
		'default' => '#dddddd',
	],
	'row_hover'    => [
		'label'   => __( 'Row Hover Color', 'wpdm' ),
		'default' => '#e8f4f8',
	],
];
?>
<form method="post" action="">
	<?php wp_nonce_field( 'wpdm_save_styles' ); ?>
	<input type="hidden" name="wpdm_action" value="save_styles" />
	<input type="hidden" name="table_slug" value="<?php echo esc_attr( $slug ); ?>" />

	<h2><?php esc_html_e( '🎨 Colors', 'wpdm' ); ?></h2>
	<table class="form-table">
		<?php foreach ( $color_fields as $key => $cfg ) : ?>
			<?php $val = (string) ( $styles[ $key ] ?? $cfg['default'] ); ?>
			<tr>
				<th scope="row">
					<label for="wpdm_style_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $cfg['label'] ); ?></label>
				</th>
				<td>
					<div class="wpdm-color-input-group">
						<input type="text"
							id="wpdm_style_<?php echo esc_attr( $key ); ?>"
							name="styles[<?php echo esc_attr( $key ); ?>]"
							value="<?php echo esc_attr( $val ); ?>"
							class="regular-text wpdm-color-text"
							placeholder="<?php echo esc_attr( $cfg['default'] ); ?>" />
						<input type="color"
							value="<?php echo esc_attr( '' !== $val ? $val : $cfg['default'] ); ?>"
							class="wpdm-color-picker-native"
							aria-label="<?php echo esc_attr( $cfg['label'] ); ?>" />
					</div>
					<p class="description">
						<?php
						printf(
							/* translators: %s: default hex color */
							esc_html__( 'Default: %s', 'wpdm' ),
							esc_html( $cfg['default'] )
						);
						?>
					</p>
				</td>
			</tr>
		<?php endforeach; ?>
	</table>

	<h2><?php esc_html_e( '✏️ Typography', 'wpdm' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row">
				<label for="wpdm_style_font_family"><?php esc_html_e( 'Font Family', 'wpdm' ); ?></label>
			</th>
			<td>
				<select id="wpdm_style_font_family" name="styles[font_family]" class="regular-text">
					<?php foreach ( WPDM_Styles::ALLOWED_FONT_FAMILIES as $font_val => $font_label ) : ?>
						<option value="<?php echo esc_attr( $font_val ); ?>" <?php selected( (string) ( $styles['font_family'] ?? 'inherit' ), $font_val ); ?>>
							<?php echo esc_html( $font_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'Default: Inherit from theme', 'wpdm' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="wpdm_style_header_font_size"><?php esc_html_e( 'Header Font Size', 'wpdm' ); ?></label>
			</th>
			<td>
				<input type="number" id="wpdm_style_header_font_size" name="styles[header_font_size]"
					value="<?php echo esc_attr( (string) ( $styles['header_font_size'] ?? 14 ) ); ?>"
					class="small-text" min="10" max="50" step="1" /> px
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="wpdm_style_row_font_size"><?php esc_html_e( 'Row Font Size', 'wpdm' ); ?></label>
			</th>
			<td>
				<input type="number" id="wpdm_style_row_font_size" name="styles[row_font_size]"
					value="<?php echo esc_attr( (string) ( $styles['row_font_size'] ?? 14 ) ); ?>"
					class="small-text" min="10" max="50" step="1" /> px
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( '📐 Layout & Spacing', 'wpdm' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row">
				<label for="wpdm_style_border_radius"><?php esc_html_e( 'Border Radius', 'wpdm' ); ?></label>
			</th>
			<td>
				<input type="number" id="wpdm_style_border_radius" name="styles[border_radius]"
					value="<?php echo esc_attr( (string) ( $styles['border_radius'] ?? 4 ) ); ?>"
					class="small-text" min="0" max="50" step="1" /> px
				<p class="description"><?php esc_html_e( 'Default: 4px - Rounded corners for table, buttons, and inputs', 'wpdm' ); ?></p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( '⚙️ Advanced', 'wpdm' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row">
				<label for="wpdm_style_custom_css"><?php esc_html_e( 'Custom CSS', 'wpdm' ); ?></label>
			</th>
			<td>
				<textarea id="wpdm_style_custom_css" name="styles[custom_css]" rows="10" class="large-text code"><?php echo esc_textarea( (string) ( $styles['custom_css'] ?? '' ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Add custom CSS rules for this table (unsafe directives such as @import or script tags are stripped automatically).', 'wpdm' ); ?></p>
			</td>
		</tr>
	</table>

	<p class="submit">
		<input type="submit" name="wpdm_save_styles" class="button button-primary"
			value="<?php esc_attr_e( 'Save Styles', 'wpdm' ); ?>" />
	</p>
</form>

<form method="post" action="" class="wpdm-confirm-form" data-confirm="<?php esc_attr_e( 'Are you sure you want to reset all styles to defaults?', 'wpdm' ); ?>">
	<?php wp_nonce_field( 'wpdm_reset_styles_' . $slug ); ?>
	<input type="hidden" name="wpdm_action" value="reset_styles" />
	<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
	<button type="submit" class="button">
		<?php esc_html_e( '↺ Reset to Defaults', 'wpdm' ); ?>
	</button>
</form>
