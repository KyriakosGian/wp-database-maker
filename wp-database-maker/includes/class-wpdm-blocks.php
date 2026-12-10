<?php
/**
 * Gutenberg Blocks & Interactivity API Script Module Registration
 *
 * Registers API v3 blocks (`wpdm/table` and `wpdm/form`) compatible with the
 * WordPress 7.1+ strictly iframed post editor and the Interactivity API.
 *
 * @package WP_Database_Maker
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPDM_Blocks {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', [ $this, 'register_blocks' ] );
	}

	/**
	 * Register block editor scripts, frontend Interactivity module, and block types.
	 */
	public function register_blocks(): void {
		$editor_deps = [
			'wp-blocks',
			'wp-element',
			'wp-block-editor',
			'wp-components',
			'wp-i18n',
			'wp-server-side-render',
			'wp-api-fetch',
		];

		wp_register_script(
			'wpdm-block-table-editor',
			WPDM_PLUGIN_URL . 'blocks/table/editor.js',
			$editor_deps,
			WPDM_VERSION,
			true
		);

		wp_register_script(
			'wpdm-block-form-editor',
			WPDM_PLUGIN_URL . 'blocks/form/editor.js',
			$editor_deps,
			WPDM_VERSION,
			true
		);

		// Register Interactivity API view script module (WordPress 6.5+ / 7.x).
		if ( function_exists( 'wp_register_script_module' ) ) {
			wp_register_script_module(
				'wpdm-table-view',
				WPDM_PLUGIN_URL . 'blocks/table/view.js',
				[
					'@wordpress/interactivity',
					[
						'id'     => '@wordpress/interactivity-router',
						'import' => 'dynamic',
					],
				],
				WPDM_VERSION
			);
		}

		if ( function_exists( 'register_block_type' ) ) {
			register_block_type( WPDM_PLUGIN_DIR . 'blocks/table' );
			register_block_type( WPDM_PLUGIN_DIR . 'blocks/form' );
		}
	}
}
