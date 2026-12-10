<?php
/**
 * Server-side render for the `wpdm/form` block.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block inner content.
 * @var WP_Block $block      Block instance.
 * @package WP_Database_Maker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$slug = sanitize_key( (string) ( $attributes['table'] ?? '' ) );
if ( '' === $slug ) {
	echo '<div ' . get_block_wrapper_attributes() . '><p>' . esc_html__( 'Select a custom table in the block settings.', 'wpdm' ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	return;
}

$frontend = WPDM_Plugin::instance()->frontend();
$html     = $frontend->render_form_shortcode( [ 'table' => $slug ] );

echo '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
