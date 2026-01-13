<?php
/**
 * Styling Management Class
 * Handles custom styles for frontend tables
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WPDM_Styles {
    
    /**
     * Get styles for a table
     * 
     * @param string $slug Table slug
     * @return array Styles array
     */
    public static function get_styles( $slug ) {
        $option_name = 'wpdm_styles_' . $slug;
        $styles = get_option( $option_name, [] );
        
        // Default styles
        $defaults = [
            'header_bg' => '#0073aa',
            'header_text' => '#ffffff',
            'row_even' => '#f9f9f9',
            'row_odd' => '#ffffff',
            'border_color' => '#dddddd',
            'row_hover' => '#e8f4f8',
            'font_family' => 'inherit',
            'header_font_size' => '14',
            'row_font_size' => '14',
            'border_radius' => '4',
            'custom_css' => '',
        ];
        
        return wp_parse_args( $styles, $defaults );
    }
    
    /**
     * Save styles for a table
     * 
     * @param string $slug Table slug
     * @param array $styles Styles array
     * @return bool True on success
     */
    public static function save_styles( $slug, $styles ) {
        $option_name = 'wpdm_styles_' . $slug;
        
        $sanitized = [
            'header_bg' => sanitize_hex_color( $styles['header_bg'] ?? '#0073aa' ),
            'header_text' => sanitize_hex_color( $styles['header_text'] ?? '#ffffff' ),
            'row_even' => sanitize_hex_color( $styles['row_even'] ?? '#f9f9f9' ),
            'row_odd' => sanitize_hex_color( $styles['row_odd'] ?? '#ffffff' ),
            'border_color' => sanitize_hex_color( $styles['border_color'] ?? '#dddddd' ),
            'row_hover' => sanitize_hex_color( $styles['row_hover'] ?? '#e8f4f8' ),
            'font_family' => sanitize_text_field( $styles['font_family'] ?? 'inherit' ),
            'header_font_size' => absint( $styles['header_font_size'] ?? '14' ),
            'row_font_size' => absint( $styles['row_font_size'] ?? '14' ),
            'border_radius' => absint( $styles['border_radius'] ?? '4' ),
            'custom_css' => wp_strip_all_tags( $styles['custom_css'] ?? '' ),
        ];
        
        return update_option( $option_name, $sanitized );
    }
    
    /**
     * Generate CSS for a table
     * 
     * @param string $slug Table slug
     * @return string CSS code
     */
    public static function generate_css( $slug ) {
        $styles = self::get_styles( $slug );
        
        $css = "
        /* Table Container */
        .wpdm-table-{$slug},
        .wpdm-table-wrapper.wpdm-wrapper-{$slug} {
            font-family: {$styles['font_family']};
        }
        
        /* Table */
        .wpdm-table-{$slug} {
            border-radius: {$styles['border_radius']}px;
            overflow: hidden;
        }
        
        /* Table Headers */
        .wpdm-table-{$slug} thead th {
            background-color: {$styles['header_bg']} !important;
            color: {$styles['header_text']} !important;
            font-size: {$styles['header_font_size']}px !important;
        }
        
        /* Table Body Cells */
        .wpdm-table-{$slug} tbody td {
            font-size: {$styles['row_font_size']}px !important;
        }
        
        /* Row Colors */
        .wpdm-table-{$slug} tbody tr:nth-child(even) {
            background-color: {$styles['row_even']};
        }
        
        .wpdm-table-{$slug} tbody tr:nth-child(odd) {
            background-color: {$styles['row_odd']};
        }
        
        /* Row Hover Effect */
        .wpdm-table-{$slug} tbody tr:hover {
            background-color: {$styles['row_hover']} !important;
        }
        
        /* Borders */
        .wpdm-table-{$slug},
        .wpdm-table-{$slug} th,
        .wpdm-table-{$slug} td {
            border-color: {$styles['border_color']} !important;
        }
        
        /* Actions Column - Responsive */
        .wpdm-table-{$slug} .wpdm-actions-col {
            width: 8em;
            min-width: 8em;
            white-space: nowrap;
            text-align: center;
        }
        
        .wpdm-table-{$slug} td.wpdm-actions-col {
            padding: 8px 4px;
        }
        
        /* Search Form (scoped to this table) */
        .wpdm-wrapper-{$slug} .wpdm-search-form input[type='text'],
        .wpdm-wrapper-{$slug} .wpdm-search-form input[type='search'] {
            font-family: {$styles['font_family']};
            font-size: {$styles['row_font_size']}px;
            border-color: {$styles['border_color']};
            border-radius: {$styles['border_radius']}px;
        }
        
        .wpdm-wrapper-{$slug} .wpdm-search-form button {
            font-family: {$styles['font_family']};
            font-size: {$styles['row_font_size']}px;
            background-color: {$styles['header_bg']};
            color: {$styles['header_text']};
            border: 2px solid {$styles['header_bg']};
            border-radius: {$styles['border_radius']}px;
        }
        
        .wpdm-wrapper-{$slug} .wpdm-search-form button:hover {
            background-color: {$styles['row_hover']};
            color: {$styles['header_bg']};
            border: 2px solid {$styles['header_bg']};
        }
        
        /* Pagination (scoped to this table) */
        .wpdm-wrapper-{$slug} .wpdm-pagination {
            display: flex;
            gap: 5px;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .wpdm-wrapper-{$slug} .wpdm-pagination form {
            display: flex;
            gap: 5px;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .wpdm-wrapper-{$slug} .wpdm-pagination button.page-numbers,
        .wpdm-wrapper-{$slug} .wpdm-pagination a,
        .wpdm-wrapper-{$slug} .wpdm-pagination span {
            font-family: {$styles['font_family']};
            font-size: {$styles['row_font_size']}px;
            border: 1px solid {$styles['border_color']};
            border-radius: {$styles['border_radius']}px;
            padding: 8px 12px;
            background: #fff;
            color: {$styles['header_bg']};
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none;
            display: inline-block;
            line-height: 1;
            min-width: 36px;
            text-align: center;
        }
        
        .wpdm-wrapper-{$slug} .wpdm-pagination button.page-numbers:hover:not(:disabled):not(.current) {
            background-color: {$styles['row_hover']};
            border-color: {$styles['header_bg']};
            color: {$styles['header_bg']};
        }
        
        .wpdm-wrapper-{$slug} .wpdm-pagination button.page-numbers.current {
            background-color: {$styles['header_bg']};
            color: {$styles['header_text']};
            cursor: default;
            border-color: {$styles['header_bg']};
        }
        
        .wpdm-wrapper-{$slug} .wpdm-pagination button.page-numbers.disabled,
        .wpdm-wrapper-{$slug} .wpdm-pagination button.page-numbers:disabled {
            opacity: 0.4;
            cursor: not-allowed;
        }
        
        .wpdm-wrapper-{$slug} .wpdm-pagination .page-numbers.dots {
            cursor: default;
            pointer-events: none;
            background: transparent;
            border: none;
            padding: 0 4px;
        }
        
        /* Submission Form (scoped to this table) */
        .wpdm-wrapper-{$slug} .wpdm-submission-form {
            font-family: {$styles['font_family']};
        }
        
        .wpdm-wrapper-{$slug} .wpdm-submission-form input[type='text'],
        .wpdm-wrapper-{$slug} .wpdm-submission-form input[type='email'],
        .wpdm-wrapper-{$slug} .wpdm-submission-form input[type='number'],
        .wpdm-wrapper-{$slug} .wpdm-submission-form input[type='date'],
        .wpdm-wrapper-{$slug} .wpdm-submission-form input[type='url'],
        .wpdm-wrapper-{$slug} .wpdm-submission-form textarea,
        .wpdm-wrapper-{$slug} .wpdm-submission-form select {
            font-family: {$styles['font_family']};
            font-size: {$styles['row_font_size']}px;
            border-color: {$styles['border_color']};
            border-radius: {$styles['border_radius']}px;
        }
        
        .wpdm-wrapper-{$slug} .wpdm-submission-form label {
            font-family: {$styles['font_family']};
            font-size: {$styles['row_font_size']}px;
            font-weight: 600;
        }
        
        .wpdm-wrapper-{$slug} .wpdm-submit-button {
            font-family: {$styles['font_family']};
            font-size: {$styles['row_font_size']}px;
            background-color: {$styles['header_bg']};
            color: {$styles['header_text']};
            border: 2px solid {$styles['header_bg']};
            border-radius: {$styles['border_radius']}px;
            padding: 10px 20px;
            cursor: pointer;
        }
        
        .wpdm-wrapper-{$slug} .wpdm-submit-button:hover {
            background-color: {$styles['row_hover']};
            color: {$styles['header_bg']};
            border: 2px solid {$styles['header_bg']};
        }
        
        /* Resizable Columns */
        .wpdm-wrapper-{$slug} .wpdm-resizable {
            position: relative;
            user-select: none;
        }
        
        .wpdm-wrapper-{$slug} .wpdm-resize-handle {
            position: absolute;
            right: 0;
            top: 0;
            bottom: 0;
            width: 5px;
            cursor: col-resize;
            background: transparent;
            z-index: 10;
        }
        
        .wpdm-wrapper-{$slug} .wpdm-resize-handle:hover {
            background: rgba(0, 0, 0, 0.1);
        }
        
        .wpdm-wrapper-{$slug} .wpdm-resize-handle.resizing {
            background: {$styles['header_bg']};
            opacity: 0.5;
        }
        
        /* Image Thumbnails */
        .wpdm-wrapper-{$slug} .wpdm-image-lightbox {
            display: inline-block;
            text-decoration: none;
        }
        
        .wpdm-wrapper-{$slug} .wpdm-image-lightbox img {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        .wpdm-wrapper-{$slug} .wpdm-image-lightbox:hover img {
            transform: scale(1.05);
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
        }
        
        {$styles['custom_css']}
        ";
        
        return $css;
    }
}
