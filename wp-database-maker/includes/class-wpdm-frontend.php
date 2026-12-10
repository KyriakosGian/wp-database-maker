<?php
/**
 * Frontend Class
 *
 * Handles shortcode & block rendering, conditional asset loading,
 * public form submissions with spam/rate-limit protection, and frontend admin editing.
 *
 * @package WP_Database_Maker
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPDM_Frontend {

	/**
	 * Track which table slugs have already had inline styles enqueued this request.
	 *
	 * @var array<string, bool>
	 */
	private static array $enqueued_table_styles = [];

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_shortcode( 'database_maker', [ $this, 'render_shortcode' ] );
		add_shortcode( 'database_maker_form', [ $this, 'render_form_shortcode' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'register_assets' ] );
		add_action( 'init', [ $this, 'handle_frontend_actions' ] );
	}

	/**
	 * Register (but do not unconditionally enqueue) frontend scripts and styles.
	 */
	public function register_assets(): void {
		wp_register_script(
			'wpdm-frontend',
			WPDM_PLUGIN_URL . 'assets/frontend.js',
			[],
			WPDM_VERSION,
			[
				'in_footer' => true,
				'strategy'  => 'defer',
			]
		);

		wp_register_style(
			'wpdm-frontend',
			WPDM_PLUGIN_URL . 'assets/frontend.css',
			[],
			WPDM_VERSION
		);
	}

	/**
	 * Enqueue frontend assets and scoped inline CSS only for rendered tables.
	 *
	 * @param string $slug Table slug.
	 */
	public static function enqueue_table_assets( string $slug ): void {
		$clean_slug = sanitize_key( $slug );

		// Ensure handles are registered even if called outside normal wp_enqueue_scripts flow.
		if ( ! wp_style_is( 'wpdm-frontend', 'registered' ) ) {
			wp_register_style( 'wpdm-frontend', WPDM_PLUGIN_URL . 'assets/frontend.css', [], WPDM_VERSION );
		}
		if ( ! wp_script_is( 'wpdm-frontend', 'registered' ) ) {
			wp_register_script(
				'wpdm-frontend',
				WPDM_PLUGIN_URL . 'assets/frontend.js',
				[],
				WPDM_VERSION,
				[
					'in_footer' => true,
					'strategy'  => 'defer',
				]
			);
		}

		wp_enqueue_style( 'wpdm-frontend' );
		wp_enqueue_script( 'wpdm-frontend' );

		if ( '' !== $clean_slug && empty( self::$enqueued_table_styles[ $clean_slug ] ) ) {
			$css = WPDM_Styles::generate_css( $clean_slug );
			if ( '' !== $css ) {
				wp_add_inline_style( 'wpdm-frontend', $css );
			}
			self::$enqueued_table_styles[ $clean_slug ] = true;
		}
	}

	/**
	 * Get a safe redirect target pointing back to the current site.
	 *
	 * @return string
	 */
	private function get_safe_current_url(): string {
		$referer = wp_get_referer();
		if ( $referer ) {
			return $referer;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		return home_url( $request_uri );
	}

	/**
	 * Handle frontend form submissions and admin inline actions.
	 */
	public function handle_frontend_actions(): void {
		// Handle frontend edit (admin only, POST).
		if ( isset( $_POST['wpdm_frontend_edit'] ) ) {
			$this->handle_frontend_edit();
		}

		// Handle status toggle (admin only, POST).
		if ( isset( $_POST['wpdm_frontend_toggle_status'] ) ) {
			$this->handle_status_toggle();
		}

		// Handle public form submission (POST).
		if ( isset( $_POST['wpdm_frontend_submit'] ) ) {
			$this->handle_frontend_submission();
		}
	}

	/**
	 * Handle frontend record edit submission (admin only).
	 */
	private function handle_frontend_edit(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'wpdm' ), 403 );
		}

		check_admin_referer( 'wpdm_frontend_edit' );

		$slug   = isset( $_POST['table_slug'] ) ? sanitize_key( wp_unslash( $_POST['table_slug'] ) ) : '';
		$row_id = isset( $_POST['row_id'] ) ? absint( $_POST['row_id'] ) : 0;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized per-column in WPDM_CRUD::update_row().
		$data   = isset( $_POST['row_data'] ) && is_array( $_POST['row_data'] ) ? wp_unslash( $_POST['row_data'] ) : [];

		if ( '' === $slug || 0 === $row_id || ! WPDM_DB::table_exists( $slug ) ) {
			return;
		}

		$result = WPDM_CRUD::update_row( $slug, $row_id, $data );

		$base_url = remove_query_arg(
			[
				'wpdm_msg',
				'wpdm_error',
				'wpdm_action',
				'wpdm_nonce',
				'wpdm_id',
			],
			$this->get_safe_current_url()
		);

		if ( is_wp_error( $result ) ) {
			$redirect_url = add_query_arg(
				[
					'wpdm_error' => rawurlencode( $result->get_error_message() ),
					'wpdm_table' => $slug,
					'wpdm_edit'  => $row_id,
				],
				$base_url
			);
			wp_safe_redirect( $redirect_url );
			exit;
		}

		$redirect_url = remove_query_arg( [ 'wpdm_edit' ], $base_url );
		$redirect_url = add_query_arg(
			[
				'wpdm_msg'   => $result ? 'updated' : 'error',
				'wpdm_table' => $slug,
			],
			$redirect_url
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Handle frontend status toggle action (admin only, POST).
	 */
	private function handle_status_toggle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'wpdm' ), 403 );
		}

		$row_id = isset( $_POST['wpdm_id'] ) ? absint( $_POST['wpdm_id'] ) : 0;
		$slug   = isset( $_POST['wpdm_table'] ) ? sanitize_key( wp_unslash( $_POST['wpdm_table'] ) ) : '';

		if ( 0 === $row_id || '' === $slug ) {
			return;
		}

		check_admin_referer( 'wpdm_toggle_status_' . $slug . '_' . $row_id, 'wpdm_nonce' );

		$row = WPDM_CRUD::get_row( $slug, $row_id );
		if ( null === $row ) {
			return;
		}

		$new_status = empty( $row['status'] ) ? 1 : 0;
		WPDM_CRUD::update_status( $slug, $row_id, $new_status );

		$redirect_url = remove_query_arg(
			[ 'wpdm_action', 'wpdm_id', 'wpdm_nonce', 'wpdm_msg', 'wpdm_error' ],
			$this->get_safe_current_url()
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Handle public frontend form submission.
	 */
	private function handle_frontend_submission(): void {
		$slug         = isset( $_POST['table_slug'] ) ? sanitize_key( wp_unslash( $_POST['table_slug'] ) ) : '';
		$base_url     = remove_query_arg( [ 'wpdm_msg', 'wpdm_error', 'wpdm_table' ], $this->get_safe_current_url() );
		$nonce        = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';

		if ( '' === $slug || ! WPDM_DB::table_exists( $slug ) ) {
			return;
		}

		// Verify nonce gracefully (avoids harsh wp_die on cached pages).
		if ( ! wp_verify_nonce( $nonce, 'wpdm_frontend_submit_' . $slug ) ) {
			wp_safe_redirect(
				add_query_arg(
					[
						'wpdm_msg'   => 'nonce_expired',
						'wpdm_table' => $slug,
					],
					$base_url
				)
			);
			exit;
		}

		// Honeypot check (bots fill hidden field).
		$honeypot = isset( $_POST['wpdm_hp_website'] ) ? trim( (string) wp_unslash( $_POST['wpdm_hp_website'] ) ) : '';
		if ( '' !== $honeypot ) {
			// Pretend success to bots without storing anything.
			wp_safe_redirect(
				add_query_arg(
					[
						'wpdm_msg'   => 'success',
						'wpdm_table' => $slug,
					],
					$base_url
				)
			);
			exit;
		}

		// Extensibility hook for Cloudflare Turnstile, reCAPTCHA, Akismet, etc.
		$verification = apply_filters( 'wpdm_verify_public_submission', true, $slug, $_POST );
		if ( is_wp_error( $verification ) || false === $verification ) {
			$err_msg = is_wp_error( $verification ) ? $verification->get_error_message() : __( 'Verification failed. Please try again.', 'wpdm' );
			wp_safe_redirect(
				add_query_arg(
					[
						'wpdm_msg'   => 'validation_error',
						'wpdm_error' => rawurlencode( $err_msg ),
						'wpdm_table' => $slug,
					],
					$base_url
				)
			);
			exit;
		}

		// Rate limiting per IP (admins bypass rate limits).
		if ( ! current_user_can( 'manage_options' ) ) {
			$ip              = $this->get_user_ip();
			$rate_key        = 'wpdm_rate_limit_' . md5( $ip . '|' . $slug );
			$submissions     = (int) get_transient( $rate_key );
			$max_submissions = (int) apply_filters( 'wpdm_rate_limit_max', 5, $slug );
			$time_window     = (int) apply_filters( 'wpdm_rate_limit_window', 15 * MINUTE_IN_SECONDS, $slug );

			if ( $submissions >= $max_submissions ) {
				wp_safe_redirect(
					add_query_arg(
						[
							'wpdm_msg'   => 'rate_limit',
							'wpdm_table' => $slug,
						],
						$base_url
					)
				);
				exit;
			}

			set_transient( $rate_key, $submissions + 1, $time_window );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized per-column in WPDM_CRUD::insert_row().
		$data           = isset( $_POST['form_data'] ) && is_array( $_POST['form_data'] ) ? wp_unslash( $_POST['form_data'] ) : [];
		$data['status'] = (int) apply_filters( 'wpdm_public_submission_status', 0, $slug, $data );

		$result = WPDM_CRUD::insert_row( $slug, $data );

		if ( is_wp_error( $result ) ) {
			wp_safe_redirect(
				add_query_arg(
					[
						'wpdm_msg'   => 'validation_error',
						'wpdm_error' => rawurlencode( $result->get_error_message() ),
						'wpdm_table' => $slug,
					],
					$base_url
				)
			);
			exit;
		}

		if ( $result ) {
			wp_safe_redirect(
				add_query_arg(
					[
						'wpdm_msg'   => 'success',
						'wpdm_table' => $slug,
					],
					$base_url
				)
			);
		} else {
			wp_safe_redirect(
				add_query_arg(
					[
						'wpdm_msg'   => 'error',
						'wpdm_table' => $slug,
					],
					$base_url
				)
			);
		}
		exit;
	}

	/**
	 * Build HTML5 validation attributes string for a schema field.
	 *
	 * @param array<string, mixed> $column Schema column array.
	 * @return string Escaped HTML attributes.
	 */
	public static function build_html5_validation_attrs( array $column ): string {
		$metadata   = $column['metadata'] ?? [];
		$type       = $metadata['type'] ?? 'text';
		$validation = $metadata['validation'] ?? [];
		$attrs      = [];

		$is_required = ! empty( $metadata['is_required'] ) || ( isset( $column['null'] ) && 'NO' === $column['null'] );
		if ( $is_required && 'checkbox' !== $type ) {
			$attrs[] = 'required';
		}

		if ( in_array( $type, [ 'text', 'textarea' ], true ) ) {
			if ( isset( $validation['min_length'] ) ) {
				$attrs[] = 'minlength="' . absint( $validation['min_length'] ) . '"';
			}
			if ( isset( $validation['max_length'] ) ) {
				$attrs[] = 'maxlength="' . absint( $validation['max_length'] ) . '"';
			}
		}

		if ( in_array( $type, [ 'email', 'url', 'photo', 'image' ], true ) && isset( $validation['max_length'] ) ) {
			$attrs[] = 'maxlength="' . absint( $validation['max_length'] ) . '"';
		}

		if ( in_array( $type, [ 'number', 'integer' ], true ) ) {
			if ( isset( $validation['min_value'] ) ) {
				$attrs[] = 'min="' . esc_attr( (string) $validation['min_value'] ) . '"';
			}
			if ( isset( $validation['max_value'] ) ) {
				$attrs[] = 'max="' . esc_attr( (string) $validation['max_value'] ) . '"';
			}
		}

		if ( 'text' === $type && ! empty( $validation['pattern'] ) ) {
			$attrs[] = 'pattern="' . esc_attr( (string) $validation['pattern'] ) . '"';
			if ( ! empty( $validation['pattern_message'] ) ) {
				$attrs[] = 'title="' . esc_attr( (string) $validation['pattern_message'] ) . '"';
			}
		}

		return implode( ' ', $attrs );
	}

	/**
	 * Render an image field value (supports both WP attachment IDs and legacy URLs).
	 *
	 * @param string $value       Raw database value (attachment ID or URL).
	 * @param string $field_label Field label for alt text.
	 * @return string Safe HTML output.
	 */
	public static function render_image_cell( string $value, string $field_label ): string {
		if ( '' === $value ) {
			return '';
		}

		if ( ctype_digit( $value ) && (int) $value > 0 ) {
			$attachment_id = (int) $value;
			$full_url      = wp_get_attachment_url( $attachment_id );
			if ( $full_url ) {
				$thumb_html = wp_get_attachment_image(
					$attachment_id,
					'thumbnail',
					false,
					[
						'class'    => 'wpdm-cell-thumbnail',
						'alt'      => $field_label,
						'loading'  => 'lazy',
						'decoding' => 'async',
					]
				);
				if ( $thumb_html ) {
					return '<a href="' . esc_url( $full_url ) . '" class="wpdm-image-lightbox" data-lightbox="true">' . $thumb_html . '</a>';
				}
			}
		}

		return '<a href="' . esc_url( $value ) . '" class="wpdm-image-lightbox" data-lightbox="true">'
			. '<img src="' . esc_url( $value ) . '" alt="' . esc_attr( $field_label ) . '" class="wpdm-cell-thumbnail" loading="lazy" decoding="async" />'
			. '</a>';
	}

	/**
	 * Render the `[database_maker]` shortcode (and `wpdm/table` block).
	 *
	 * @param array<string, mixed>|string $atts Shortcode / block attributes.
	 * @return string HTML output.
	 */
	public function render_shortcode( $atts ): string {
		$atts = shortcode_atts(
			[
				'table'       => '',
				'per_page'    => 10,
				'interactive' => 'true',
			],
			is_array( $atts ) ? $atts : []
		);

		$slug        = sanitize_key( (string) $atts['table'] );
		$per_page    = max( 1, min( 100, absint( $atts['per_page'] ) ) );
		$interactive = filter_var( $atts['interactive'], FILTER_VALIDATE_BOOLEAN );

		if ( '' === $slug ) {
			return '<p>' . esc_html__( 'Please specify the table name.', 'wpdm' ) . '</p>';
		}

		$schema = WPDM_DB::get_table_schema( $slug );
		if ( ! is_array( $schema ) ) {
			return '<p>' . esc_html__( 'Table not found.', 'wpdm' ) . '</p>';
		}

		// Conditionally enqueue assets & scoped CSS only when rendered.
		self::enqueue_table_assets( $slug );

		// Enqueue Interactivity API view module when available (WP 6.5+ / WP 7.x).
		$use_interactivity = $interactive && function_exists( 'wp_enqueue_script_module' ) && ! is_admin();
		if ( $use_interactivity ) {
			wp_enqueue_script_module( 'wpdm-table-view' );
		}

		// Check if admin is editing a record on this table.
		$edit_id    = isset( $_GET['wpdm_edit'] ) ? absint( $_GET['wpdm_edit'] ) : 0;
		$edit_table = isset( $_GET['wpdm_table'] ) ? sanitize_key( wp_unslash( $_GET['wpdm_table'] ) ) : '';

		if ( $edit_id > 0 && $edit_table === $slug && current_user_can( 'manage_options' ) ) {
			return $this->render_edit_form( $slug, $edit_id, $schema );
		}

		// Determine displayable and searchable fields.
		$displayable_fields = [];
		$searchable_fields  = [];

		foreach ( $schema as $column ) {
			if ( in_array( $column['name'], [ 'id', 'created_at', 'status' ], true ) ) {
				continue;
			}
			if ( ! empty( $column['metadata']['is_displayable'] ) ) {
				$displayable_fields[] = $column;
			}
			if ( ! empty( $column['metadata']['is_searchable'] ) ) {
				$searchable_fields[] = $column;
			}
		}

		$active_table    = isset( $_GET['wpdm_table'] ) ? sanitize_key( wp_unslash( $_GET['wpdm_table'] ) ) : '';
		$is_active_table = ( $active_table === $slug );

		$search  = $is_active_table && isset( $_GET['wpdm_search'] ) ? sanitize_text_field( wp_unslash( $_GET['wpdm_search'] ) ) : '';
		$paged   = $is_active_table && isset( $_GET['wpdm_paged'] ) ? max( 1, absint( $_GET['wpdm_paged'] ) ) : 1;
		$orderby = $is_active_table && isset( $_GET['wpdm_orderby'] ) ? sanitize_key( wp_unslash( $_GET['wpdm_orderby'] ) ) : 'created_at';
		$order   = $is_active_table && isset( $_GET['wpdm_order'] ) && 'ASC' === strtoupper( sanitize_text_field( wp_unslash( $_GET['wpdm_order'] ) ) ) ? 'ASC' : 'DESC';

		$is_admin_user = current_user_can( 'manage_options' );
		$status_filter = $is_admin_user ? 'all' : 1;
		$offset        = ( $paged - 1 ) * $per_page;

		$rows        = WPDM_CRUD::get_rows(
			$slug,
			[
				'status'  => $status_filter,
				'search'  => $search,
				'orderby' => $orderby,
				'order'   => $order,
				'limit'   => $per_page,
				'offset'  => $offset,
			]
		);
		$total_items = WPDM_CRUD::get_row_count_filtered( $slug, $search, $status_filter );
		$total_pages = (int) ceil( $total_items / $per_page );

		$interactive_attrs = '';
		if ( $use_interactivity ) {
			$context = wp_json_encode(
				[
					'table'     => $slug,
					'search'    => $search,
					'paged'     => $paged,
					'perPage'   => $per_page,
					'orderby'   => $orderby,
					'order'     => $order,
					'isLoading' => false,
					'restUrl'   => esc_url_raw( rest_url( 'wpdm/v1/tables/' . $slug . '/records' ) ),
				]
			);
			$interactive_attrs = sprintf(
				' data-wp-interactive="wpdm/table" data-wp-router-region="wpdm-table-%s" data-wp-context="%s" data-wp-class--wpdm-is-loading="context.isLoading"',
				esc_attr( $slug ),
				esc_attr( (string) $context )
			);
		}

		ob_start();
		?>
		<div class="wpdm-frontend-wrapper wpdm-table-wrapper wpdm-wrapper-<?php echo esc_attr( $slug ); ?>"<?php echo $interactive_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>

			<?php if ( $is_active_table && isset( $_GET['wpdm_msg'] ) && 'updated' === sanitize_key( wp_unslash( $_GET['wpdm_msg'] ) ) ) : ?>
				<div class="wpdm-message wpdm-success">
					<?php esc_html_e( 'Record updated successfully!', 'wpdm' ); ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $searchable_fields ) ) : ?>
				<div class="wpdm-search-form">
					<form method="get" action=""<?php echo $use_interactivity ? ' data-wp-on--submit="actions.handleSearch"' : ''; ?>>
						<?php
						$exclude_params = [
							'wpdm_search',
							'wpdm_table',
							'wpdm_msg',
							'wpdm_error',
							'wpdm_action',
							'wpdm_edit',
							'wpdm_nonce',
							'wpdm_id',
							'wpdm_paged',
						];

						foreach ( $_GET as $key => $value ) {
							$clean_key = sanitize_key( (string) $key );
							if ( ! in_array( $clean_key, $exclude_params, true ) && is_scalar( $value ) ) {
								echo '<input type="hidden" name="' . esc_attr( $clean_key ) . '" value="' . esc_attr( sanitize_text_field( wp_unslash( (string) $value ) ) ) . '" />';
							}
						}
						?>
						<input type="hidden" name="wpdm_table" value="<?php echo esc_attr( $slug ); ?>" />
						<input type="search"
							name="wpdm_search"
							value="<?php echo esc_attr( $search ); ?>"
							placeholder="<?php esc_attr_e( 'Search...', 'wpdm' ); ?>"
							aria-label="<?php esc_attr_e( 'Search table records', 'wpdm' ); ?>" />
						<button type="submit" class="wpdm-search-button">
							<?php esc_html_e( 'Search', 'wpdm' ); ?>
						</button>
						<?php if ( '' !== $search ) : ?>
							<a href="<?php echo esc_url( remove_query_arg( [ 'wpdm_search', 'wpdm_table', 'wpdm_paged' ] ) ); ?>"
								class="wpdm-clear-search"<?php echo $use_interactivity ? ' data-wp-on--click="actions.navigate"' : ''; ?>>
								<?php esc_html_e( 'Clear', 'wpdm' ); ?>
							</a>
						<?php endif; ?>
					</form>
				</div>
			<?php endif; ?>

			<?php if ( empty( $rows ) ) : ?>
				<p class="wpdm-no-results">
					<?php
					if ( '' !== $search ) {
						esc_html_e( 'No results found for your search.', 'wpdm' );
					} else {
						esc_html_e( 'No records found.', 'wpdm' );
					}
					?>
				</p>
			<?php else : ?>
				<div class="wpdm-table-responsive">
					<table class="wpdm-frontend-table wpdm-table-<?php echo esc_attr( $slug ); ?>">
						<thead>
							<tr>
								<?php foreach ( $displayable_fields as $field ) : ?>
									<?php
									$is_current = ( $orderby === $field['name'] );
									$next_order = ( $is_current && 'ASC' === $order ) ? 'DESC' : 'ASC';
									$sort_url   = add_query_arg(
										[
											'wpdm_orderby' => $field['name'],
											'wpdm_order'   => $next_order,
											'wpdm_paged'   => 1,
											'wpdm_table'   => $slug,
										]
									);
									$sort_indicator = $is_current ? ( 'ASC' === $order ? ' ▲' : ' ▼' ) : '';
									?>
									<th class="wpdm-sortable <?php echo $is_current ? 'wpdm-sorted' : ''; ?> wpdm-resizable">
										<a href="<?php echo esc_url( $sort_url ); ?>"<?php echo $use_interactivity ? ' data-wp-on--click="actions.navigate"' : ''; ?>>
											<?php echo esc_html( (string) ( $field['metadata']['label'] ?? $field['name'] ) . $sort_indicator ); ?>
										</a>
										<div class="wpdm-resize-handle"></div>
									</th>
								<?php endforeach; ?>
								<?php if ( $is_admin_user ) : ?>
									<th class="wpdm-actions-col"><?php esc_html_e( 'Actions', 'wpdm' ); ?></th>
								<?php endif; ?>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $row ) : ?>
								<tr>
									<?php foreach ( $displayable_fields as $field ) : ?>
										<?php
										$field_label = (string) ( $field['metadata']['label'] ?? $field['name'] );
										$value       = (string) ( $row[ $field['name'] ] ?? '' );
										$field_type  = (string) ( $field['metadata']['type'] ?? 'text' );
										?>
										<td data-label="<?php echo esc_attr( $field_label ); ?>">
											<?php
											if ( in_array( $field_type, [ 'image', 'photo' ], true ) && '' !== $value ) {
												echo self::render_image_cell( $value, $field_label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
											} elseif ( 'checkbox' === $field_type ) {
												echo ( ! empty( $value ) && '1' === $value ) ? '✓' : '✗';
											} elseif ( 'url' === $field_type && '' !== $value ) {
												echo '<a href="' . esc_url( $value ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $value ) . '</a>';
											} elseif ( 'email' === $field_type && '' !== $value ) {
												echo '<a href="mailto:' . esc_attr( antispambot( $value ) ) . '">' . esc_html( antispambot( $value ) ) . '</a>';
											} elseif ( 'date' === $field_type && '' !== $value ) {
												$timestamp = strtotime( $value );
												echo esc_html( $timestamp ? date_i18n( (string) get_option( 'date_format' ), $timestamp ) : $value );
											} else {
												echo esc_html( $value );
											}
											?>
										</td>
									<?php endforeach; ?>
									<?php if ( $is_admin_user ) : ?>
										<td class="wpdm-actions-col" data-label="<?php esc_attr_e( 'Actions', 'wpdm' ); ?>">
											<?php
											$is_approved = ! empty( $row['status'] ) && 1 === (int) $row['status'];
											$edit_url    = add_query_arg(
												[
													'wpdm_edit'  => (int) $row['id'],
													'wpdm_table' => $slug,
												]
											);
											?>
											<form method="post" action="" class="wpdm-inline-action-form">
												<?php wp_nonce_field( 'wpdm_toggle_status_' . $slug . '_' . (int) $row['id'], 'wpdm_nonce' ); ?>
												<input type="hidden" name="wpdm_table" value="<?php echo esc_attr( $slug ); ?>" />
												<input type="hidden" name="wpdm_id" value="<?php echo esc_attr( (string) (int) $row['id'] ); ?>" />
												<button type="submit"
													name="wpdm_frontend_toggle_status"
													value="1"
													class="wpdm-status-toggle <?php echo $is_approved ? 'wpdm-status-approved' : 'wpdm-status-pending'; ?>"
													title="<?php echo $is_approved ? esc_attr__( 'Hide', 'wpdm' ) : esc_attr__( 'Approve', 'wpdm' ); ?>">
													<?php echo $is_approved ? '👁️' : '⏳'; ?>
												</button>
											</form>
											<a href="<?php echo esc_url( $edit_url ); ?>"
												class="wpdm-edit-button wpdm-action-btn-edit"
												title="<?php esc_attr_e( 'Edit', 'wpdm' ); ?>">
												✏️
											</a>
										</td>
									<?php endif; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<?php if ( $total_pages > 1 ) : ?>
					<div class="wpdm-pagination">
						<form method="get" action=""<?php echo $use_interactivity ? ' data-wp-on--submit="actions.handlePagination"' : ''; ?>>
							<?php
							foreach ( $_GET as $key => $value ) {
								$clean_key = sanitize_key( (string) $key );
								if ( 'wpdm_paged' !== $clean_key && 'wpdm_table' !== $clean_key && is_scalar( $value ) ) {
									echo '<input type="hidden" name="' . esc_attr( $clean_key ) . '" value="' . esc_attr( sanitize_text_field( wp_unslash( (string) $value ) ) ) . '" />';
								}
							}
							?>
							<input type="hidden" name="wpdm_table" value="<?php echo esc_attr( $slug ); ?>" />
							<?php
							$range = 2;

							if ( $paged > 1 ) {
								echo '<button type="submit" name="wpdm_paged" value="1" class="page-numbers" title="' . esc_attr__( 'First Page', 'wpdm' ) . '">«</button>';
								echo '<button type="submit" name="wpdm_paged" value="' . esc_attr( (string) ( $paged - 1 ) ) . '" class="prev page-numbers" title="' . esc_attr__( 'Previous Page', 'wpdm' ) . '">‹</button>';
							} else {
								echo '<button type="button" class="prev page-numbers disabled" disabled>‹</button>';
							}

							$start = max( 1, $paged - $range );
							$end   = min( $total_pages, $paged + $range );

							if ( $start > 1 ) {
								echo '<button type="submit" name="wpdm_paged" value="1" class="page-numbers">1</button>';
								if ( $start > 2 ) {
									echo '<span class="page-numbers dots">…</span>';
								}
							}

							for ( $i = $start; $i <= $end; $i++ ) {
								if ( $i === $paged ) {
									echo '<button type="button" class="page-numbers current" disabled aria-current="page">' . esc_html( (string) $i ) . '</button>';
								} else {
									echo '<button type="submit" name="wpdm_paged" value="' . esc_attr( (string) $i ) . '" class="page-numbers">' . esc_html( (string) $i ) . '</button>';
								}
							}

							if ( $end < $total_pages ) {
								if ( $end < $total_pages - 1 ) {
									echo '<span class="page-numbers dots">…</span>';
								}
								echo '<button type="submit" name="wpdm_paged" value="' . esc_attr( (string) $total_pages ) . '" class="page-numbers">' . esc_html( (string) $total_pages ) . '</button>';
							}

							if ( $paged < $total_pages ) {
								echo '<button type="submit" name="wpdm_paged" value="' . esc_attr( (string) ( $paged + 1 ) ) . '" class="next page-numbers" title="' . esc_attr__( 'Next Page', 'wpdm' ) . '">›</button>';
								echo '<button type="submit" name="wpdm_paged" value="' . esc_attr( (string) $total_pages ) . '" class="page-numbers" title="' . esc_attr__( 'Last Page', 'wpdm' ) . '">»</button>';
							} else {
								echo '<button type="button" class="next page-numbers disabled" disabled>›</button>';
							}
							?>
						</form>
					</div>
					<p class="wpdm-pagination-info">
						<?php
						printf(
							/* translators: 1: first item index, 2: last item index, 3: total items */
							esc_html__( 'Showing %1$d-%2$d of %3$d total', 'wpdm' ),
							(int) ( $offset + 1 ),
							(int) min( $offset + $per_page, $total_items ),
							(int) $total_items
						);
						?>
					</p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render frontend edit form (admin only).
	 *
	 * @param string                           $slug   Table slug.
	 * @param int                              $row_id Row ID.
	 * @param array<int, array<string, mixed>> $schema Table schema.
	 * @return string HTML output.
	 */
	private function render_edit_form( string $slug, int $row_id, array $schema ): string {
		$row_data = WPDM_CRUD::get_row( $slug, $row_id );

		if ( null === $row_data ) {
			return '<p>' . esc_html__( 'Record not found.', 'wpdm' ) . '</p>';
		}

		ob_start();
		?>
		<div class="wpdm-frontend-edit wpdm-wrapper-<?php echo esc_attr( $slug ); ?>">
			<h3><?php esc_html_e( 'Edit Record', 'wpdm' ); ?></h3>

			<?php if ( isset( $_GET['wpdm_error'] ) ) : ?>
				<div class="wpdm-message wpdm-error">
					<?php echo esc_html( rawurldecode( sanitize_text_field( wp_unslash( $_GET['wpdm_error'] ) ) ) ); ?>
				</div>
			<?php endif; ?>

			<?php if ( isset( $_GET['wpdm_msg'] ) && 'updated' === sanitize_key( wp_unslash( $_GET['wpdm_msg'] ) ) ) : ?>
				<div class="wpdm-message wpdm-success">
					<?php esc_html_e( 'Record updated successfully.', 'wpdm' ); ?>
				</div>
			<?php endif; ?>

			<form method="post" action="">
				<?php wp_nonce_field( 'wpdm_frontend_edit' ); ?>
				<input type="hidden" name="table_slug" value="<?php echo esc_attr( $slug ); ?>" />
				<input type="hidden" name="row_id" value="<?php echo esc_attr( (string) $row_id ); ?>" />

				<table class="wpdm-edit-table">
					<?php foreach ( $schema as $column ) : ?>
						<?php
						if ( in_array( $column['name'], WPDM_DB::SYSTEM_COLUMNS, true ) ) {
							continue;
						}

						$metadata         = $column['metadata'];
						$label            = (string) ( $metadata['label'] ?? $column['name'] );
						$type             = (string) ( $metadata['type'] ?? 'text' );
						$value            = (string) ( $row_data[ $column['name'] ] ?? '' );
						$is_required      = ! empty( $metadata['is_required'] ) || ( isset( $column['null'] ) && 'NO' === $column['null'] );
						$validation_attrs = self::build_html5_validation_attrs( $column );
						?>
						<tr>
							<th>
								<label for="field_<?php echo esc_attr( $column['name'] ); ?>">
									<?php echo esc_html( $label ); ?>
									<?php if ( $is_required ) : ?>
										<span class="wpdm-required">*</span>
									<?php endif; ?>
								</label>
							</th>
							<td>
								<?php $this->render_input_control( 'row_data', $column, $value, $validation_attrs ); ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>

				<p>
					<button type="submit" name="wpdm_frontend_edit" value="1" class="wpdm-save-button">
						<?php esc_html_e( 'Save', 'wpdm' ); ?>
					</button>
					<a href="<?php echo esc_url( remove_query_arg( [ 'wpdm_edit', 'wpdm_error', 'wpdm_msg' ] ) ); ?>" class="wpdm-cancel-button">
						<?php esc_html_e( 'Cancel', 'wpdm' ); ?>
					</a>
				</p>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render an individual form input control based on column schema.
	 *
	 * @param string               $prefix           Input name prefix (`form_data` or `row_data`).
	 * @param array<string, mixed> $column           Schema column array.
	 * @param string               $value            Current field value.
	 * @param string               $validation_attrs Escaped HTML5 validation attributes.
	 */
	private function render_input_control( string $prefix, array $column, string $value, string $validation_attrs ): void {
		$metadata   = $column['metadata'];
		$type       = (string) ( $metadata['type'] ?? 'text' );
		$field_name = $prefix . '[' . $column['name'] . ']';
		$field_id   = 'field_' . $prefix . '_' . $column['name'];

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $validation_attrs is pre-escaped in build_html5_validation_attrs().
		if ( 'dropdown' === $type ) : ?>
			<select name="<?php echo esc_attr( $field_name ); ?>" id="<?php echo esc_attr( $field_id ); ?>" <?php echo $validation_attrs; ?>>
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
			<label class="wpdm-checkbox-label">
				<input type="checkbox" name="<?php echo esc_attr( $field_name ); ?>" id="<?php echo esc_attr( $field_id ); ?>" value="1" <?php checked( $value, '1' ); ?> />
			</label>
		<?php elseif ( 'textarea' === $type ) : ?>
			<textarea name="<?php echo esc_attr( $field_name ); ?>" id="<?php echo esc_attr( $field_id ); ?>" rows="5" <?php echo $validation_attrs; ?>><?php echo esc_textarea( $value ); ?></textarea>
		<?php elseif ( 'date' === $type ) : ?>
			<input type="date" name="<?php echo esc_attr( $field_name ); ?>" id="<?php echo esc_attr( $field_id ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php echo $validation_attrs; ?> />
		<?php elseif ( 'number' === $type ) : ?>
			<input type="number" step="0.01" name="<?php echo esc_attr( $field_name ); ?>" id="<?php echo esc_attr( $field_id ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php echo $validation_attrs; ?> />
		<?php elseif ( 'integer' === $type ) : ?>
			<input type="number" step="1" name="<?php echo esc_attr( $field_name ); ?>" id="<?php echo esc_attr( $field_id ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php echo $validation_attrs; ?> />
		<?php elseif ( 'email' === $type ) : ?>
			<input type="email" name="<?php echo esc_attr( $field_name ); ?>" id="<?php echo esc_attr( $field_id ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php echo $validation_attrs; ?> />
		<?php elseif ( in_array( $type, [ 'url', 'photo', 'image' ], true ) ) : ?>
			<input type="url" name="<?php echo esc_attr( $field_name ); ?>" id="<?php echo esc_attr( $field_id ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="https://" <?php echo $validation_attrs; ?> />
		<?php else : ?>
			<input type="text" name="<?php echo esc_attr( $field_name ); ?>" id="<?php echo esc_attr( $field_id ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php echo $validation_attrs; ?> />
		<?php endif;
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Render the `[database_maker_form]` shortcode (and `wpdm/form` block).
	 *
	 * @param array<string, mixed>|string $atts Shortcode / block attributes.
	 * @return string HTML output.
	 */
	public function render_form_shortcode( $atts ): string {
		$atts = shortcode_atts(
			[
				'table' => '',
			],
			is_array( $atts ) ? $atts : []
		);

		$slug = sanitize_key( (string) $atts['table'] );

		if ( '' === $slug ) {
			return '<p>' . esc_html__( 'Please specify the table name.', 'wpdm' ) . '</p>';
		}

		$schema = WPDM_DB::get_table_schema( $slug );
		if ( ! is_array( $schema ) ) {
			return '<p>' . esc_html__( 'Table not found.', 'wpdm' ) . '</p>';
		}

		self::enqueue_table_assets( $slug );

		$active_table = isset( $_GET['wpdm_table'] ) ? sanitize_key( wp_unslash( $_GET['wpdm_table'] ) ) : '';

		ob_start();
		?>
		<div class="wpdm-frontend-form-wrapper wpdm-table-wrapper wpdm-wrapper-<?php echo esc_attr( $slug ); ?>">
			<?php
			if ( isset( $_GET['wpdm_msg'] ) && $active_table === $slug ) {
				$msg_key = sanitize_key( wp_unslash( $_GET['wpdm_msg'] ) );

				$messages = [
					'success'          => [
						'type' => 'success',
						'text' => __( 'Your submission was successful and is pending approval!', 'wpdm' ),
					],
					'error'            => [
						'type' => 'error',
						'text' => __( 'Error during submission. Please try again.', 'wpdm' ),
					],
					'rate_limit'       => [
						'type' => 'error',
						'text' => __( 'Submission limit exceeded. Please wait 15 minutes before trying again.', 'wpdm' ),
					],
					'nonce_expired'    => [
						'type' => 'error',
						'text' => __( 'Your session expired. Please refresh the page and submit again.', 'wpdm' ),
					],
					'validation_error' => [
						'type' => 'error',
						'text' => isset( $_GET['wpdm_error'] )
							? rawurldecode( sanitize_text_field( wp_unslash( $_GET['wpdm_error'] ) ) )
							: __( 'Please check your input and try again.', 'wpdm' ),
					],
				];

				if ( isset( $messages[ $msg_key ] ) ) {
					$message = $messages[ $msg_key ];
					echo '<div class="wpdm-message wpdm-' . esc_attr( $message['type'] ) . '" role="alert">';
					echo esc_html( $message['text'] );
					echo '</div>';
				}
			}
			?>

			<form method="post" action="" class="wpdm-submission-form">
				<?php wp_nonce_field( 'wpdm_frontend_submit_' . $slug ); ?>
				<input type="hidden" name="table_slug" value="<?php echo esc_attr( $slug ); ?>" />

				<!-- Spam honeypot field (hidden from real users) -->
				<div class="wpdm-hp-field" aria-hidden="true">
					<label for="wpdm_hp_website_<?php echo esc_attr( $slug ); ?>"><?php esc_html_e( 'Leave this field empty', 'wpdm' ); ?></label>
					<input type="text" name="wpdm_hp_website" id="wpdm_hp_website_<?php echo esc_attr( $slug ); ?>" value="" tabindex="-1" autocomplete="off" />
				</div>

				<div class="wpdm-form-fields">
					<?php foreach ( $schema as $column ) : ?>
						<?php
						if ( in_array( $column['name'], WPDM_DB::SYSTEM_COLUMNS, true ) ) {
							continue;
						}

						$metadata         = $column['metadata'];
						$label            = (string) ( $metadata['label'] ?? $column['name'] );
						$field_id         = 'field_form_data_' . $column['name'];
						$is_required      = ! empty( $metadata['is_required'] ) || ( isset( $column['null'] ) && 'NO' === $column['null'] );
						$validation_attrs = self::build_html5_validation_attrs( $column );
						?>
						<div class="wpdm-form-field">
							<label for="<?php echo esc_attr( $field_id ); ?>">
								<?php echo esc_html( $label ); ?>
								<?php if ( $is_required ) : ?>
									<span class="wpdm-required">*</span>
								<?php endif; ?>
							</label>
							<?php $this->render_input_control( 'form_data', $column, '', $validation_attrs ); ?>
						</div>
					<?php endforeach; ?>
				</div>

				<?php do_action( 'wpdm_after_public_form_fields', $slug ); ?>

				<div class="wpdm-form-submit">
					<button type="submit" name="wpdm_frontend_submit" value="1" class="wpdm-submit-button">
						<?php esc_html_e( 'Submit', 'wpdm' ); ?>
					</button>
				</div>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Determine client IP address safely without trusting spoofable proxy headers by default.
	 *
	 * Sites behind a reverse proxy or Cloudflare can opt in via the `wpdm_trusted_proxies`
	 * or `wpdm_client_ip` filter.
	 *
	 * @return string
	 */
	private function get_user_ip(): string {
		$remote_addr = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Allow site owners to configure trusted reverse proxy IPs.
		 *
		 * @param array<int, string> $trusted_proxies List of trusted proxy IP addresses.
		 */
		$trusted_proxies = (array) apply_filters( 'wpdm_trusted_proxies', [] );

		$ip = $remote_addr;

		if ( '' !== $remote_addr && in_array( $remote_addr, $trusted_proxies, true ) ) {
			$proxy_headers = [
				'HTTP_CF_CONNECTING_IP',
				'HTTP_X_FORWARDED_FOR',
				'HTTP_X_REAL_IP',
			];

			foreach ( $proxy_headers as $header ) {
				if ( empty( $_SERVER[ $header ] ) ) {
					continue;
				}
				$candidate = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
				if ( str_contains( $candidate, ',' ) ) {
					$parts     = explode( ',', $candidate );
					$candidate = trim( $parts[0] );
				}
				if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
					$ip = $candidate;
					break;
				}
			}
		}

		return (string) apply_filters( 'wpdm_client_ip', $ip );
	}
}
