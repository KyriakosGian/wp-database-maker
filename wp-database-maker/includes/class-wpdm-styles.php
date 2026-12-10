<?php
/**
 * Styling Management Class
 *
 * Handles per-table custom styles with strict whitelisting and CSS sanitization.
 *
 * @package WP_Database_Maker
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPDM_Styles {

	/**
	 * Allowed font-family values (strict whitelist to prevent CSS injection).
	 */
	public const ALLOWED_FONT_FAMILIES = [
		'inherit'                                         => 'Default (Inherit)',
		'Arial, Helvetica, sans-serif'                    => 'Arial, Helvetica, sans-serif',
		"'Times New Roman', Times, serif"                 => 'Times New Roman, Times, serif',
		"'Courier New', Courier, monospace"               => 'Courier New, Courier, monospace',
		'Verdana, Geneva, sans-serif'                     => 'Verdana, Geneva, sans-serif',
		'Tahoma, Geneva, sans-serif'                      => 'Tahoma, Geneva, sans-serif',
		'Georgia, serif'                                  => 'Georgia, serif',
		"'Trebuchet MS', Helvetica, sans-serif"           => 'Trebuchet MS, Helvetica, sans-serif',
		"'Lucida Sans Unicode', 'Lucida Grande', sans-serif" => 'Lucida Sans Unicode, Lucida Grande, sans-serif',
	];

	/**
	 * Default table styling configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		return [
			'header_bg'        => '#0073aa',
			'header_text'      => '#ffffff',
			'row_even'         => '#f9f9f9',
			'row_odd'          => '#ffffff',
			'border_color'     => '#dddddd',
			'row_hover'        => '#e8f4f8',
			'font_family'      => 'inherit',
			'header_font_size' => 14,
			'row_font_size'    => 14,
			'border_radius'    => 4,
			'custom_css'       => '',
		];
	}

	/**
	 * Get styles for a table.
	 *
	 * @param string $slug Table slug.
	 * @return array<string, mixed>
	 */
	public static function get_styles( string $slug ): array {
		$clean_slug  = sanitize_key( $slug );
		$option_name = 'wpdm_styles_' . $clean_slug;
		$styles      = get_option( $option_name, [] );

		if ( ! is_array( $styles ) ) {
			$styles = [];
		}

		return wp_parse_args( $styles, self::get_defaults() );
	}

	/**
	 * Sanitize custom CSS to block script/tag breakouts and unsafe constructs.
	 *
	 * @param string $css Raw CSS string.
	 * @return string Sanitized CSS.
	 */
	public static function sanitize_custom_css( string $css ): string {
		$css = wp_strip_all_tags( $css );
		// Remove null bytes and control characters (keep tab, LF, CR).
		$css = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $css ) ?? '';
		// Prevent breaking out of <style> blocks even via malformed tags.
		$css = str_ireplace( [ '</style', '<style', '<script', '</script' ], '', $css );
		// Block CSS-based data exfiltration / legacy script execution vectors.
		$css = preg_replace( '/@import\b[^;]*;?/i', '', $css ) ?? '';
		$css = preg_replace( '/expression\s*\(/i', '', $css ) ?? '';
		$css = preg_replace( '/javascript\s*:/i', '', $css ) ?? '';
		$css = preg_replace( '/vbscript\s*:/i', '', $css ) ?? '';
		$css = preg_replace( '/-moz-binding\s*:/i', '', $css ) ?? '';
		$css = preg_replace( '/behavior\s*:/i', '', $css ) ?? '';

		return trim( $css );
	}

	/**
	 * Save styles for a table.
	 *
	 * @param string               $slug   Table slug.
	 * @param array<string, mixed> $styles Raw styles array.
	 * @return bool
	 */
	public static function save_styles( string $slug, array $styles ): bool {
		$clean_slug  = sanitize_key( $slug );
		$option_name = 'wpdm_styles_' . $clean_slug;
		$defaults    = self::get_defaults();

		$font_family = isset( $styles['font_family'] ) ? (string) $styles['font_family'] : 'inherit';
		if ( ! array_key_exists( $font_family, self::ALLOWED_FONT_FAMILIES ) ) {
			$font_family = 'inherit';
		}

		$sanitize_color = static function ( $value, string $fallback ): string {
			$clean = sanitize_hex_color( is_string( $value ) ? $value : '' );
			return $clean ? $clean : $fallback;
		};

		$sanitized = [
			'header_bg'        => $sanitize_color( $styles['header_bg'] ?? '', $defaults['header_bg'] ),
			'header_text'      => $sanitize_color( $styles['header_text'] ?? '', $defaults['header_text'] ),
			'row_even'         => $sanitize_color( $styles['row_even'] ?? '', $defaults['row_even'] ),
			'row_odd'          => $sanitize_color( $styles['row_odd'] ?? '', $defaults['row_odd'] ),
			'border_color'     => $sanitize_color( $styles['border_color'] ?? '', $defaults['border_color'] ),
			'row_hover'        => $sanitize_color( $styles['row_hover'] ?? '', $defaults['row_hover'] ),
			'font_family'      => $font_family,
			'header_font_size' => max( 10, min( 50, absint( $styles['header_font_size'] ?? $defaults['header_font_size'] ) ) ),
			'row_font_size'    => max( 10, min( 50, absint( $styles['row_font_size'] ?? $defaults['row_font_size'] ) ) ),
			'border_radius'    => max( 0, min( 50, absint( $styles['border_radius'] ?? $defaults['border_radius'] ) ) ),
			'custom_css'       => self::sanitize_custom_css( (string) ( $styles['custom_css'] ?? '' ) ),
		];

		// update_option returns false if value is unchanged; treat unchanged as success.
		$existing = get_option( $option_name, null );
		if ( $existing === $sanitized ) {
			return true;
		}

		return update_option( $option_name, $sanitized, false );
	}

	/**
	 * Reset styles for a table back to defaults.
	 *
	 * @param string $slug Table slug.
	 * @return bool
	 */
	public static function reset_styles( string $slug ): bool {
		$clean_slug = sanitize_key( $slug );
		return delete_option( 'wpdm_styles_' . $clean_slug );
	}

	/**
	 * Generate scoped CSS for a specific table.
	 *
	 * @param string $slug Table slug.
	 * @return string Safe CSS code.
	 */
	public static function generate_css( string $slug ): string {
		$clean_slug = sanitize_key( $slug );
		if ( '' === $clean_slug ) {
			return '';
		}

		$styles   = self::get_styles( $clean_slug );
		$defaults = self::get_defaults();

		// Re-validate values on output (defense in depth).
		$header_bg    = sanitize_hex_color( (string) $styles['header_bg'] ) ?: $defaults['header_bg'];
		$header_text  = sanitize_hex_color( (string) $styles['header_text'] ) ?: $defaults['header_text'];
		$row_even     = sanitize_hex_color( (string) $styles['row_even'] ) ?: $defaults['row_even'];
		$row_odd      = sanitize_hex_color( (string) $styles['row_odd'] ) ?: $defaults['row_odd'];
		$border_color = sanitize_hex_color( (string) $styles['border_color'] ) ?: $defaults['border_color'];
		$row_hover    = sanitize_hex_color( (string) $styles['row_hover'] ) ?: $defaults['row_hover'];

		$font_family = (string) $styles['font_family'];
		if ( ! array_key_exists( $font_family, self::ALLOWED_FONT_FAMILIES ) ) {
			$font_family = 'inherit';
		}

		$header_font_size = max( 10, min( 50, absint( $styles['header_font_size'] ) ) );
		$row_font_size    = max( 10, min( 50, absint( $styles['row_font_size'] ) ) );
		$border_radius    = max( 0, min( 50, absint( $styles['border_radius'] ) ) );
		$custom_css       = self::sanitize_custom_css( (string) $styles['custom_css'] );

		return "
/* WPDM Table: {$clean_slug} */
.wpdm-table-{$clean_slug},
.wpdm-table-wrapper.wpdm-wrapper-{$clean_slug} {
	font-family: {$font_family};
}
.wpdm-table-{$clean_slug} {
	border-radius: {$border_radius}px;
	overflow: hidden;
}
.wpdm-table-{$clean_slug} thead th {
	background-color: {$header_bg} !important;
	color: {$header_text} !important;
	font-size: {$header_font_size}px !important;
}
.wpdm-table-{$clean_slug} tbody td {
	font-size: {$row_font_size}px !important;
}
.wpdm-table-{$clean_slug} tbody tr:nth-child(even) {
	background-color: {$row_even};
}
.wpdm-table-{$clean_slug} tbody tr:nth-child(odd) {
	background-color: {$row_odd};
}
.wpdm-table-{$clean_slug} tbody tr:hover {
	background-color: {$row_hover} !important;
}
.wpdm-table-{$clean_slug},
.wpdm-table-{$clean_slug} th,
.wpdm-table-{$clean_slug} td {
	border-color: {$border_color} !important;
}
.wpdm-table-{$clean_slug} .wpdm-actions-col {
	width: 8em;
	min-width: 8em;
	white-space: nowrap;
	text-align: center;
}
.wpdm-table-{$clean_slug} td.wpdm-actions-col {
	padding: 8px 4px;
}
.wpdm-wrapper-{$clean_slug} .wpdm-search-form input[type='text'],
.wpdm-wrapper-{$clean_slug} .wpdm-search-form input[type='search'] {
	font-family: {$font_family};
	font-size: {$row_font_size}px;
	border-color: {$border_color};
	border-radius: {$border_radius}px;
}
.wpdm-wrapper-{$clean_slug} .wpdm-search-form button {
	font-family: {$font_family};
	font-size: {$row_font_size}px;
	background-color: {$header_bg};
	color: {$header_text};
	border: 2px solid {$header_bg};
	border-radius: {$border_radius}px;
}
.wpdm-wrapper-{$clean_slug} .wpdm-search-form button:hover {
	background-color: {$row_hover};
	color: {$header_bg};
	border: 2px solid {$header_bg};
}
.wpdm-wrapper-{$clean_slug} .wpdm-pagination {
	display: flex;
	gap: 5px;
	align-items: center;
	flex-wrap: wrap;
}
.wpdm-wrapper-{$clean_slug} .wpdm-pagination form {
	display: flex;
	gap: 5px;
	align-items: center;
	flex-wrap: wrap;
}
.wpdm-wrapper-{$clean_slug} .wpdm-pagination button.page-numbers,
.wpdm-wrapper-{$clean_slug} .wpdm-pagination a,
.wpdm-wrapper-{$clean_slug} .wpdm-pagination span {
	font-family: {$font_family};
	font-size: {$row_font_size}px;
	border: 1px solid {$border_color};
	border-radius: {$border_radius}px;
	padding: 8px 12px;
	background: #fff;
	color: {$header_bg};
	cursor: pointer;
	transition: all 0.2s ease;
	text-decoration: none;
	display: inline-block;
	line-height: 1;
	min-width: 36px;
	text-align: center;
}
.wpdm-wrapper-{$clean_slug} .wpdm-pagination button.page-numbers:hover:not(:disabled):not(.current) {
	background-color: {$row_hover};
	border-color: {$header_bg};
	color: {$header_bg};
}
.wpdm-wrapper-{$clean_slug} .wpdm-pagination button.page-numbers.current {
	background-color: {$header_bg};
	color: {$header_text};
	cursor: default;
	border-color: {$header_bg};
}
.wpdm-wrapper-{$clean_slug} .wpdm-pagination button.page-numbers.disabled,
.wpdm-wrapper-{$clean_slug} .wpdm-pagination button.page-numbers:disabled {
	opacity: 0.4;
	cursor: not-allowed;
}
.wpdm-wrapper-{$clean_slug} .wpdm-pagination .page-numbers.dots {
	cursor: default;
	pointer-events: none;
	background: transparent;
	border: none;
	padding: 0 4px;
}
.wpdm-wrapper-{$clean_slug} .wpdm-submission-form {
	font-family: {$font_family};
}
.wpdm-wrapper-{$clean_slug} .wpdm-submission-form input[type='text'],
.wpdm-wrapper-{$clean_slug} .wpdm-submission-form input[type='email'],
.wpdm-wrapper-{$clean_slug} .wpdm-submission-form input[type='number'],
.wpdm-wrapper-{$clean_slug} .wpdm-submission-form input[type='date'],
.wpdm-wrapper-{$clean_slug} .wpdm-submission-form input[type='url'],
.wpdm-wrapper-{$clean_slug} .wpdm-submission-form textarea,
.wpdm-wrapper-{$clean_slug} .wpdm-submission-form select {
	font-family: {$font_family};
	font-size: {$row_font_size}px;
	border-color: {$border_color};
	border-radius: {$border_radius}px;
}
.wpdm-wrapper-{$clean_slug} .wpdm-submission-form label {
	font-family: {$font_family};
	font-size: {$row_font_size}px;
	font-weight: 600;
}
.wpdm-wrapper-{$clean_slug} .wpdm-submit-button {
	font-family: {$font_family};
	font-size: {$row_font_size}px;
	background-color: {$header_bg};
	color: {$header_text};
	border: 2px solid {$header_bg};
	border-radius: {$border_radius}px;
	padding: 10px 20px;
	cursor: pointer;
}
.wpdm-wrapper-{$clean_slug} .wpdm-submit-button:hover {
	background-color: {$row_hover};
	color: {$header_bg};
	border: 2px solid {$header_bg};
}
.wpdm-wrapper-{$clean_slug} .wpdm-resizable {
	position: relative;
	user-select: none;
}
.wpdm-wrapper-{$clean_slug} .wpdm-resize-handle {
	position: absolute;
	right: 0;
	top: 0;
	bottom: 0;
	width: 5px;
	cursor: col-resize;
	background: transparent;
	z-index: 10;
}
.wpdm-wrapper-{$clean_slug} .wpdm-resize-handle:hover {
	background: rgba(0, 0, 0, 0.1);
}
.wpdm-wrapper-{$clean_slug} .wpdm-resize-handle.resizing {
	background: {$header_bg};
	opacity: 0.5;
}
.wpdm-wrapper-{$clean_slug} .wpdm-image-lightbox {
	display: inline-block;
	text-decoration: none;
}
.wpdm-wrapper-{$clean_slug} .wpdm-image-lightbox img {
	transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.wpdm-wrapper-{$clean_slug} .wpdm-image-lightbox:hover img {
	transform: scale(1.05);
	box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
}
{$custom_css}
";
	}
}
