<?php
/**
 * REST API Controller Class
 *
 * Exposes `/wp-json/wpdm/v1/` endpoints for custom tables, schemas, and records CRUD
 * with strict permission callbacks, pagination headers, and schema-aware filtering.
 *
 * @package WP_Database_Maker
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPDM_REST {

	/**
	 * REST API namespace.
	 */
	public const NAMESPACE = 'wpdm/v1';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register all plugin REST routes.
	 */
	public function register_routes(): void {
		// List all tables (admin only).
		register_rest_route(
			self::NAMESPACE,
			'/tables',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_tables' ],
				'permission_callback' => [ $this, 'check_admin_permission' ],
			]
		);

		// Get table schema (admin only).
		register_rest_route(
			self::NAMESPACE,
			'/tables/(?P<slug>[a-z0-9_-]+)/schema',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_table_schema' ],
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'args'                => [
					'slug' => [
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					],
				],
			]
		);

		// Collection: list records & create record.
		register_rest_route(
			self::NAMESPACE,
			'/tables/(?P<slug>[a-z0-9_-]+)/records',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_records' ],
					'permission_callback' => [ $this, 'check_read_records_permission' ],
					'args'                => [
						'slug'     => [
							'required'          => true,
							'sanitize_callback' => 'sanitize_key',
						],
						'search'   => [
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						],
						'page'     => [
							'type'              => 'integer',
							'default'           => 1,
							'minimum'           => 1,
							'sanitize_callback' => 'absint',
						],
						'per_page' => [
							'type'              => 'integer',
							'default'           => 10,
							'minimum'           => 1,
							'maximum'           => 100,
							'sanitize_callback' => 'absint',
						],
						'orderby'  => [
							'type'              => 'string',
							'default'           => 'created_at',
							'sanitize_callback' => 'sanitize_key',
						],
						'order'    => [
							'type'    => 'string',
							'default' => 'DESC',
							'enum'    => [ 'ASC', 'DESC', 'asc', 'desc' ],
						],
						'status'   => [
							'type'    => 'string',
							'default' => 'approved',
							'enum'    => [ 'all', 'approved', 'pending' ],
						],
					],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'create_record' ],
					'permission_callback' => [ $this, 'check_admin_permission' ],
					'args'                => [
						'slug' => [
							'required'          => true,
							'sanitize_callback' => 'sanitize_key',
						],
					],
				],
			]
		);

		// Single record: read, update, delete (admin only).
		register_rest_route(
			self::NAMESPACE,
			'/tables/(?P<slug>[a-z0-9_-]+)/records/(?P<id>\d+)',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_record' ],
					'permission_callback' => [ $this, 'check_admin_permission' ],
				],
				[
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => [ $this, 'update_record' ],
					'permission_callback' => [ $this, 'check_admin_permission' ],
				],
				[
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => [ $this, 'delete_record' ],
					'permission_callback' => [ $this, 'check_admin_permission' ],
				],
			]
		);
	}

	/**
	 * Verify administrator capability.
	 *
	 * @return true|WP_Error
	 */
	public function check_admin_permission() {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to manage WP Database Maker tables.', 'wpdm' ),
			[ 'status' => rest_authorization_required_code() ]
		);
	}

	/**
	 * Verify permission to read table records.
	 *
	 * Admins can always read; public read access is filterable per table.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return true|WP_Error
	 */
	public function check_read_records_permission( WP_REST_Request $request ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		$slug    = sanitize_key( (string) $request->get_param( 'slug' ) );
		$allowed = (bool) apply_filters( 'wpdm_rest_public_read_allowed', true, $slug, $request );

		if ( $allowed ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Public REST read access is disabled for this table.', 'wpdm' ),
			[ 'status' => rest_authorization_required_code() ]
		);
	}

	/**
	 * GET /wpdm/v1/tables
	 *
	 * @return WP_REST_Response
	 */
	public function get_tables(): WP_REST_Response {
		$tables = WPDM_DB::get_all_tables();
		$output = [];

		foreach ( $tables as $table ) {
			$slug     = $table['slug'];
			$output[] = [
				'slug'         => $slug,
				'label'        => ucfirst( str_replace( '_', ' ', $slug ) ),
				'record_count' => WPDM_DB::get_row_count( $slug ),
				'schema_url'   => rest_url( self::NAMESPACE . '/tables/' . $slug . '/schema' ),
				'records_url'  => rest_url( self::NAMESPACE . '/tables/' . $slug . '/records' ),
			];
		}

		return new WP_REST_Response( $output, 200 );
	}

	/**
	 * GET /wpdm/v1/tables/{slug}/schema
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_table_schema( WP_REST_Request $request ) {
		$slug   = sanitize_key( (string) $request->get_param( 'slug' ) );
		$schema = WPDM_DB::get_table_schema( $slug );

		if ( ! is_array( $schema ) ) {
			return new WP_Error( 'wpdm_table_not_found', __( 'Table not found.', 'wpdm' ), [ 'status' => 404 ] );
		}

		return new WP_REST_Response(
			[
				'slug'    => $slug,
				'columns' => $schema,
			],
			200
		);
	}

	/**
	 * GET /wpdm/v1/tables/{slug}/records
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_records( WP_REST_Request $request ) {
		$slug   = sanitize_key( (string) $request->get_param( 'slug' ) );
		$schema = WPDM_DB::get_table_schema( $slug );

		if ( ! is_array( $schema ) ) {
			return new WP_Error( 'wpdm_table_not_found', __( 'Table not found.', 'wpdm' ), [ 'status' => 404 ] );
		}

		$is_admin = current_user_can( 'manage_options' );
		$search   = (string) $request->get_param( 'search' );
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = max( 1, min( 100, (int) $request->get_param( 'per_page' ) ) );
		$orderby  = sanitize_key( (string) $request->get_param( 'orderby' ) );
		$order    = strtoupper( (string) $request->get_param( 'order' ) ) === 'ASC' ? 'ASC' : 'DESC';

		// Non-admins can only ever query approved records.
		$status_param = (string) $request->get_param( 'status' );
		$status       = 1;
		if ( $is_admin ) {
			if ( 'all' === $status_param ) {
				$status = 'all';
			} elseif ( 'pending' === $status_param ) {
				$status = 0;
			}
		}

		$rows = WPDM_CRUD::get_rows(
			$slug,
			[
				'search'  => $search,
				'status'  => $status,
				'orderby' => $orderby,
				'order'   => $order,
				'limit'   => $per_page,
				'offset'  => ( $page - 1 ) * $per_page,
			]
		);

		$total       = WPDM_CRUD::get_row_count_filtered( $slug, $search, $status );
		$total_pages = (int) ceil( $total / $per_page );

		// Non-admins receive only displayable columns (prevent leaking hidden fields).
		if ( ! $is_admin ) {
			$allowed_keys = [ 'id', 'created_at' ];
			foreach ( $schema as $col ) {
				if ( ! empty( $col['metadata']['is_displayable'] ) ) {
					$allowed_keys[] = $col['name'];
				}
			}
			$rows = array_map(
				static fn( array $row ): array => array_intersect_key( $row, array_flip( $allowed_keys ) ),
				$rows
			);
		}

		$response = new WP_REST_Response( $rows, 200 );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) $total_pages );

		return $response;
	}

	/**
	 * POST /wpdm/v1/tables/{slug}/records
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_record( WP_REST_Request $request ) {
		$slug = sanitize_key( (string) $request->get_param( 'slug' ) );
		if ( ! WPDM_DB::table_exists( $slug ) ) {
			return new WP_Error( 'wpdm_table_not_found', __( 'Table not found.', 'wpdm' ), [ 'status' => 404 ] );
		}

		$payload = $request->get_json_params();
		if ( ! is_array( $payload ) || empty( $payload ) ) {
			$payload = $request->get_body_params();
		}

		$result = WPDM_CRUD::insert_row( $slug, is_array( $payload ) ? $payload : [] );

		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), [ 'status' => 400 ] );
		}

		if ( ! $result ) {
			return new WP_Error( 'wpdm_insert_failed', __( 'Failed to create record.', 'wpdm' ), [ 'status' => 500 ] );
		}

		$created = WPDM_CRUD::get_row( $slug, (int) $result );
		return new WP_REST_Response( $created, 201 );
	}

	/**
	 * GET /wpdm/v1/tables/{slug}/records/{id}
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_record( WP_REST_Request $request ) {
		$slug = sanitize_key( (string) $request->get_param( 'slug' ) );
		$id   = absint( $request->get_param( 'id' ) );

		$row = WPDM_CRUD::get_row( $slug, $id );
		if ( null === $row ) {
			return new WP_Error( 'wpdm_record_not_found', __( 'Record not found.', 'wpdm' ), [ 'status' => 404 ] );
		}

		return new WP_REST_Response( $row, 200 );
	}

	/**
	 * PUT/PATCH /wpdm/v1/tables/{slug}/records/{id}
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_record( WP_REST_Request $request ) {
		$slug = sanitize_key( (string) $request->get_param( 'slug' ) );
		$id   = absint( $request->get_param( 'id' ) );

		if ( null === WPDM_CRUD::get_row( $slug, $id ) ) {
			return new WP_Error( 'wpdm_record_not_found', __( 'Record not found.', 'wpdm' ), [ 'status' => 404 ] );
		}

		$payload = $request->get_json_params();
		if ( ! is_array( $payload ) || empty( $payload ) ) {
			$payload = $request->get_body_params();
		}

		$is_partial = ( 'PATCH' === strtoupper( $request->get_method() ) );
		$result     = WPDM_CRUD::update_row( $slug, $id, is_array( $payload ) ? $payload : [], $is_partial );

		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), [ 'status' => 400 ] );
		}

		return new WP_REST_Response( WPDM_CRUD::get_row( $slug, $id ), 200 );
	}

	/**
	 * DELETE /wpdm/v1/tables/{slug}/records/{id}
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_record( WP_REST_Request $request ) {
		$slug = sanitize_key( (string) $request->get_param( 'slug' ) );
		$id   = absint( $request->get_param( 'id' ) );

		$existing = WPDM_CRUD::get_row( $slug, $id );
		if ( null === $existing ) {
			return new WP_Error( 'wpdm_record_not_found', __( 'Record not found.', 'wpdm' ), [ 'status' => 404 ] );
		}

		$deleted = WPDM_CRUD::delete_row( $slug, $id );
		if ( ! $deleted ) {
			return new WP_Error( 'wpdm_delete_failed', __( 'Failed to delete record.', 'wpdm' ), [ 'status' => 500 ] );
		}

		return new WP_REST_Response(
			[
				'deleted'  => true,
				'previous' => $existing,
			],
			200
		);
	}
}
