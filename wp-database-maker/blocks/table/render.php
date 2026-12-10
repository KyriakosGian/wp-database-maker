<?php
/**
 * Server-side render for the `wpdm/table` block.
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
$html     = $frontend->render_shortcode(
	[
		'table'       => $slug,
		'per_page'    => absint( $attributes['perPage'] ?? 10 ),
		'interactive' => ! empty( $attributes['interactive'] ) ? 'true' : 'false',
	]
);

echo '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
