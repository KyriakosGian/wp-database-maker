<?php
/**
 * WordPress 7.0+ Abilities API Integration
 *
 * Registers structured, schema-driven abilities for WP Database Maker
 * so WordPress 7.x AI Connectors and automation workflows can safely
 * inspect and query custom database tables with administrator permissions.
 *
 * Gracefully degrades (no-op) on WordPress versions prior to 7.0.
 *
 * @package WP_Database_Maker
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPDM_Abilities {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_abilities_api_categories_init', [ $this, 'register_category' ] );
		add_action( 'wp_abilities_api_init', [ $this, 'register_abilities' ] );
	}

	/**
	 * Register ability category for WP Database Maker.
	 */
	public function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			'wpdm',
			[
				'label'       => __( 'WP Database Maker', 'wpdm' ),
				'description' => __( 'Inspect schemas and query records from custom WP Database Maker tables.', 'wpdm' ),
			]
		);
	}

	/**
	 * Register plugin abilities with JSON Schema inputs/outputs and capability checks.
	 */
	public function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		// 1. List custom tables.
		wp_register_ability(
			'wpdm/list-tables',
			[
				'label'               => __( 'List Custom Database Tables', 'wpdm' ),
				'description'         => __( 'Returns all custom tables created with WP Database Maker along with their record counts.', 'wpdm' ),
				'category'            => 'wpdm',
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [],
				],
				'output_schema'       => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'properties' => [
							'slug'         => [ 'type' => 'string' ],
							'record_count' => [ 'type' => 'integer' ],
						],
					],
				],
				'execute_callback'    => static function (): array {
					$tables = WPDM_DB::get_all_tables();
					return array_map(
						static fn( array $t ): array => [
							'slug'         => $t['slug'],
							'record_count' => WPDM_DB::get_row_count( $t['slug'] ),
						],
						$tables
					);
				},
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'meta'                => [
					'annotations' => [
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					],
				],
			]
		);

		// 2. Get table schema.
		wp_register_ability(
			'wpdm/get-table-schema',
			[
				'label'               => __( 'Get Custom Table Schema', 'wpdm' ),
				'description'         => __( 'Returns column definitions, field types, and validation metadata for a custom table.', 'wpdm' ),
				'category'            => 'wpdm',
				'input_schema'        => [
					'type'       => 'object',
					'required'   => [ 'table' ],
					'properties' => [
						'table' => [
							'type'        => 'string',
							'description' => __( 'The custom table slug.', 'wpdm' ),
						],
					],
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'slug'    => [ 'type' => 'string' ],
						'columns' => [ 'type' => 'array' ],
					],
				],
				'execute_callback'    => static function ( array $input ) {
					$slug   = sanitize_key( (string) ( $input['table'] ?? '' ) );
					$schema = WPDM_DB::get_table_schema( $slug );
					if ( ! is_array( $schema ) ) {
						return new WP_Error( 'wpdm_table_not_found', __( 'Table not found.', 'wpdm' ) );
					}
					return [
						'slug'    => $slug,
						'columns' => $schema,
					];
				},
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'meta'                => [
					'annotations' => [
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					],
				],
			]
		);

		// 3. Query table records.
		wp_register_ability(
			'wpdm/query-records',
			[
				'label'               => __( 'Query Custom Table Records', 'wpdm' ),
				'description'         => __( 'Searches and retrieves paginated records from a custom WP Database Maker table.', 'wpdm' ),
				'category'            => 'wpdm',
				'input_schema'        => [
					'type'       => 'object',
					'required'   => [ 'table' ],
					'properties' => [
						'table'    => [
							'type'        => 'string',
							'description' => __( 'The custom table slug.', 'wpdm' ),
						],
						'search'   => [
							'type'        => 'string',
							'description' => __( 'Optional search terms.', 'wpdm' ),
							'default'     => '',
						],
						'status'   => [
							'type'        => 'string',
							'enum'        => [ 'all', 'approved', 'pending' ],
							'default'     => 'approved',
						],
						'limit'    => [
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						],
						'offset'   => [
							'type'    => 'integer',
							'minimum' => 0,
							'default' => 0,
						],
					],
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'total'   => [ 'type' => 'integer' ],
						'records' => [ 'type' => 'array' ],
					],
				],
				'execute_callback'    => static function ( array $input ) {
					$slug = sanitize_key( (string) ( $input['table'] ?? '' ) );
					if ( ! WPDM_DB::table_exists( $slug ) ) {
						return new WP_Error( 'wpdm_table_not_found', __( 'Table not found.', 'wpdm' ) );
					}

					$search       = sanitize_text_field( (string) ( $input['search'] ?? '' ) );
					$status_param = (string) ( $input['status'] ?? 'approved' );
					$status       = 'all' === $status_param ? 'all' : ( 'pending' === $status_param ? 0 : 1 );
					$limit        = max( 1, min( 100, absint( $input['limit'] ?? 20 ) ) );
					$offset       = max( 0, absint( $input['offset'] ?? 0 ) );

					$records = WPDM_CRUD::get_rows(
						$slug,
						[
							'search' => $search,
							'status' => $status,
							'limit'  => $limit,
							'offset' => $offset,
						]
					);

					return [
						'total'   => WPDM_CRUD::get_row_count_filtered( $slug, $search, $status ),
						'records' => $records,
					];
				},
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'meta'                => [
					'annotations' => [
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					],
				],
			]
		);
	}
}
