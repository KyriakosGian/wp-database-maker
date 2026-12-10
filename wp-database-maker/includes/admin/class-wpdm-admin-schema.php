<?php
/**
 * Admin Schema Controller
 *
 * Handles adding, editing, removing, and reordering table columns via POST requests.
 *
 * @package WP_Database_Maker
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPDM_Admin_Schema {

	/**
	 * Extract validation rules from POST payload.
	 *
	 * @return array<string, mixed>
	 */
	private static function extract_validation_from_post(): array {
		$validation = [];

		if ( isset( $_POST['val_min_length'] ) && '' !== trim( (string) wp_unslash( $_POST['val_min_length'] ) ) ) {
			$validation['min_length'] = absint( $_POST['val_min_length'] );
		}
		if ( isset( $_POST['val_max_length'] ) && '' !== trim( (string) wp_unslash( $_POST['val_max_length'] ) ) ) {
			$validation['max_length'] = absint( $_POST['val_max_length'] );
		}
		if ( isset( $_POST['val_min_value'] ) && '' !== trim( (string) wp_unslash( $_POST['val_min_value'] ) ) ) {
			$validation['min_value'] = sanitize_text_field( wp_unslash( $_POST['val_min_value'] ) );
		}
		if ( isset( $_POST['val_max_value'] ) && '' !== trim( (string) wp_unslash( $_POST['val_max_value'] ) ) ) {
			$validation['max_value'] = sanitize_text_field( wp_unslash( $_POST['val_max_value'] ) );
		}
		if ( isset( $_POST['val_pattern'] ) && '' !== trim( (string) wp_unslash( $_POST['val_pattern'] ) ) ) {
			$validation['pattern'] = trim( (string) wp_unslash( $_POST['val_pattern'] ) );
		}
		if ( isset( $_POST['val_pattern_message'] ) && '' !== trim( (string) wp_unslash( $_POST['val_pattern_message'] ) ) ) {
			$validation['pattern_message'] = sanitize_text_field( wp_unslash( $_POST['val_pattern_message'] ) );
		}

		return $validation;
	}

	/**
	 * Handle adding a new field to an existing table.
	 */
	public static function handle_add_field(): void {
		check_admin_referer( 'wpdm_add_field' );

		$slug = isset( $_POST['slug'] )
			? sanitize_key( wp_unslash( $_POST['slug'] ) )
			: ( isset( $_GET['slug'] ) ? sanitize_key( wp_unslash( $_GET['slug'] ) ) : '' );

		if ( '' === $slug ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error' ) );
			exit;
		}

		$field_data = [
			'name'           => isset( $_POST['field_name'] ) ? WPDM_DB::sanitize_identifier( wp_unslash( $_POST['field_name'] ) ) : '',
			'label'          => isset( $_POST['field_label'] ) ? sanitize_text_field( wp_unslash( $_POST['field_label'] ) ) : '',
			'type'           => isset( $_POST['field_type'] ) ? sanitize_text_field( wp_unslash( $_POST['field_type'] ) ) : 'text',
			'is_required'    => ! empty( $_POST['is_required'] ),
			'is_searchable'  => ! empty( $_POST['is_searchable'] ),
			'is_displayable' => ! empty( $_POST['is_displayable'] ),
			'validation'     => self::extract_validation_from_post(),
		];

		if ( isset( $_POST['text_size'] ) ) {
			$field_data['text_size'] = sanitize_text_field( wp_unslash( $_POST['text_size'] ) );
		}
		if ( isset( $_POST['int_size'] ) ) {
			$field_data['int_size'] = sanitize_text_field( wp_unslash( $_POST['int_size'] ) );
		}
		if ( isset( $_POST['decimal_precision'] ) ) {
			$field_data['decimal_precision'] = absint( $_POST['decimal_precision'] );
		}
		if ( isset( $_POST['decimal_scale'] ) ) {
			$field_data['decimal_scale'] = absint( $_POST['decimal_scale'] );
		}
		if ( isset( $_POST['dropdown_options'] ) && '' !== trim( (string) wp_unslash( $_POST['dropdown_options'] ) ) ) {
			$options               = sanitize_textarea_field( wp_unslash( $_POST['dropdown_options'] ) );
			$field_data['options'] = array_values( array_filter( array_map( 'trim', explode( "\n", $options ) ) ) );
		}

		$result = WPDM_DB::add_column( $slug, $field_data );

		if ( is_wp_error( $result ) ) {
			wp_safe_redirect(
				add_query_arg(
					[
						'page'     => 'wp-database-maker',
						'view'     => 'manage',
						'slug'     => $slug,
						'data_tab' => 'schema',
						'msg'      => 'error',
						'error'    => rawurlencode( $result->get_error_message() ),
					],
					admin_url( 'admin.php' )
				)
			);
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=schema&msg=field_added' ) );
		}
		exit;
	}

	/**
	 * Handle editing an existing field.
	 */
	public static function handle_edit_field(): void {
		check_admin_referer( 'wpdm_edit_field' );

		$slug = isset( $_POST['slug'] )
			? sanitize_key( wp_unslash( $_POST['slug'] ) )
			: ( isset( $_GET['slug'] ) ? sanitize_key( wp_unslash( $_GET['slug'] ) ) : '' );

		if ( '' === $slug ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error' ) );
			exit;
		}

		$old_field_name = isset( $_POST['old_field_name'] ) ? sanitize_key( wp_unslash( $_POST['old_field_name'] ) ) : '';
		$new_field_name = isset( $_POST['field_name'] ) ? WPDM_DB::sanitize_identifier( wp_unslash( $_POST['field_name'] ) ) : '';
		$field_label    = isset( $_POST['field_label'] ) ? sanitize_text_field( wp_unslash( $_POST['field_label'] ) ) : '';
		$field_type     = isset( $_POST['field_type'] ) ? sanitize_text_field( wp_unslash( $_POST['field_type'] ) ) : 'text';

		$column_name = $old_field_name;

		if ( $old_field_name !== $new_field_name ) {
			$rename_result = WPDM_DB::rename_column( $slug, $old_field_name, $new_field_name );
			if ( is_wp_error( $rename_result ) ) {
				wp_safe_redirect(
					add_query_arg(
						[
							'page'     => 'wp-database-maker',
							'view'     => 'manage',
							'slug'     => $slug,
							'data_tab' => 'schema',
							'msg'      => 'error',
							'error'    => rawurlencode( $rename_result->get_error_message() ),
						],
						admin_url( 'admin.php' )
					)
				);
				exit;
			}
			$column_name = $new_field_name;
		}

		$metadata_update = [
			'label'          => $field_label,
			'type'           => $field_type,
			'is_required'    => ! empty( $_POST['is_required'] ),
			'is_searchable'  => ! empty( $_POST['is_searchable'] ),
			'is_displayable' => ! empty( $_POST['is_displayable'] ),
			'validation'     => self::extract_validation_from_post(),
		];

		if ( isset( $_POST['text_size'] ) ) {
			$metadata_update['text_size'] = sanitize_text_field( wp_unslash( $_POST['text_size'] ) );
		}
		if ( isset( $_POST['int_size'] ) ) {
			$metadata_update['int_size'] = sanitize_text_field( wp_unslash( $_POST['int_size'] ) );
		}
		if ( isset( $_POST['decimal_precision'] ) ) {
			$metadata_update['decimal_precision'] = absint( $_POST['decimal_precision'] );
		}
		if ( isset( $_POST['decimal_scale'] ) ) {
			$metadata_update['decimal_scale'] = absint( $_POST['decimal_scale'] );
		}
		if ( isset( $_POST['dropdown_options'] ) ) {
			$options                    = sanitize_textarea_field( wp_unslash( $_POST['dropdown_options'] ) );
			$metadata_update['options'] = array_values( array_filter( array_map( 'trim', explode( "\n", $options ) ) ) );
		}

		$modify_result = WPDM_DB::modify_column_metadata( $slug, $column_name, $metadata_update );

		if ( is_wp_error( $modify_result ) ) {
			wp_safe_redirect(
				add_query_arg(
					[
						'page'     => 'wp-database-maker',
						'view'     => 'manage',
						'slug'     => $slug,
						'data_tab' => 'schema',
						'msg'      => 'error',
						'error'    => rawurlencode( $modify_result->get_error_message() ),
					],
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=schema&msg=field_updated' ) );
		exit;
	}

	/**
	 * Handle removing a field from a table (POST).
	 */
	public static function handle_remove_field(): void {
		$slug  = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$field = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';

		if ( '' === $slug || '' === $field ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error' ) );
			exit;
		}

		check_admin_referer( 'wpdm_remove_field_' . $slug . '_' . $field );

		$result = WPDM_DB::remove_column( $slug, $field );

		if ( is_wp_error( $result ) ) {
			wp_safe_redirect(
				add_query_arg(
					[
						'page'     => 'wp-database-maker',
						'view'     => 'manage',
						'slug'     => $slug,
						'data_tab' => 'schema',
						'msg'      => 'error',
						'error'    => rawurlencode( $result->get_error_message() ),
					],
					admin_url( 'admin.php' )
				)
			);
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=schema&msg=field_removed' ) );
		}
		exit;
	}

	/**
	 * Handle moving a field up or down in column order (POST).
	 *
	 * @param string $direction 'up' or 'down'.
	 */
	public static function handle_move_field( string $direction ): void {
		$slug       = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$field_name = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';

		if ( '' === $slug || '' === $field_name ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&tab=list&msg=error' ) );
			exit;
		}

		check_admin_referer( 'wpdm_move_field_' . $slug . '_' . $field_name );

		$schema      = WPDM_DB::get_schema( $slug );
		$total       = count( $schema );
		$field_index = null;

		foreach ( $schema as $index => $field ) {
			if ( $field['name'] === $field_name ) {
				$field_index = $index;
				break;
			}
		}

		if ( null === $field_index ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=schema&msg=error' ) );
			exit;
		}

		if ( 'up' === $direction ) {
			if ( 0 === $field_index ) {
				wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=schema&msg=error' ) );
				exit;
			}
			$after_field = ( 1 === $field_index ) ? 'status' : $schema[ $field_index - 2 ]['name'];
		} else {
			if ( $field_index >= $total - 1 ) {
				wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=schema&msg=error' ) );
				exit;
			}
			$after_field = $schema[ $field_index + 1 ]['name'];
		}

		$result = WPDM_DB::reorder_column( $slug, $field_name, $after_field );
		$msg    = is_wp_error( $result ) ? 'error' : 'field_moved';

		wp_safe_redirect( admin_url( 'admin.php?page=wp-database-maker&view=manage&slug=' . rawurlencode( $slug ) . '&data_tab=schema&msg=' . $msg ) );
		exit;
	}
}
