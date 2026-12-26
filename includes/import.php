<?php
/**
 * Smart COD import — one-click copy of fee + rules from Smart COD's free edition.
 *
 * Admin page `codrb-import` (nonce + `manage_woocommerce` cap): a load-hook
 * handler prepares the point-in-time preview or applies it before headers,
 * then the page callback renders the before/after table. Apply re-probes the
 * same source and writes. No temp state is kept, so preview/apply TOCTOU is
 * accepted by design — apply always uses the fresh re-probe. "Nothing found"
 * is a first-class result.
 *
 * Smart COD's real option keys are UNCONFIRMED (plan Q1): the explicit
 * candidate allowlist below is the only set of options ever read, backed by
 * a JSON-backup upload so the import works even when every guess misses.
 *
 * @package Cod_Rulebook
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', 'codrb_import_register_page' );
add_action( 'admin_notices', 'codrb_import_result_notice' ); // sweep:allow-transactional-notice -- import result only.

/**
 * Explicit allowlist of Smart COD option keys (SYNTHETIC/UNCONFIRMED until a real store confirms).
 *
 * @return array
 */
function codrb_import_candidate_keys() {
	return array(
		'smart_cod_settings',
		'woocommerce_smart_cod_settings',
		'smartcod_settings',
		'scod_settings',
		'woo_smart_cod_settings',
	);
}

/**
 * Marker keys that suggest an option row holds Smart COD data.
 *
 * @return array
 */
function codrb_import_marker_keys() {
	return array(
		'enable_cod_fee',
		'cod_fee_fixed',
		'cod_fee_percent',
		'cod_fee_min',
		'cod_fee_max',
		'cod_fee_label',
		'cod_fee_taxable',
		'hide_cod_postcodes',
		'hide_cod_min_total',
		'hide_cod_user_roles',
	);
}

/**
 * Cap on uploaded backup size (256 KB).
 */
const CODRB_IMPORT_UPLOAD_LIMIT = 262144;

/**
 * Resolve one option source through the explicit allowed-key list.
 *
 * Never calls get_option() for a key outside codrb_import_candidate_keys().
 *
 * @param string $source_key Option key from a form.
 * @return array{status: string, data: array|null}
 */
function codrb_import_resolve_option_source( $source_key ) {
	if ( ! in_array( $source_key, codrb_import_candidate_keys(), true ) ) {
		return array(
			'status' => 'gone',
			'data'   => null,
		);
	}
	$data = get_option( $source_key, null );
	if ( ! is_array( $data ) || ! codrb_import_looks_like_smart_cod( $data ) ) {
		return array(
			'status' => 'gone',
			'data'   => null,
		);
	}
	return array(
		'status' => 'ok',
		'data'   => $data,
	);
}

/**
 * Transient key holding the uploaded backup's mapped preview for this user.
 *
 * @return string
 */
function codrb_import_upload_transient_key() {
	return 'codrb_import_' . get_current_user_id();
}

/**
 * Store the already-sanitized mapped preview for the current user (10 min TTL).
 *
 * @param array $mapped Mapper output.
 */
function codrb_import_store_upload_mapped( $mapped ) {
	set_transient( codrb_import_upload_transient_key(), $mapped, 10 * 60 );
}

/**
 * Read and delete the uploaded backup's transient mapped preview.
 *
 * @return array|null Mapper output, or null when absent/malformed.
 */
function codrb_import_take_upload_mapped() {
	$key    = codrb_import_upload_transient_key();
	$mapped = get_transient( $key );
	delete_transient( $key );
	if (
		! is_array( $mapped )
		|| ! isset( $mapped['settings'], $mapped['rules'], $mapped['skipped'] )
		|| ! is_array( $mapped['settings'] )
		|| ! is_array( $mapped['rules'] )
		|| ! is_array( $mapped['skipped'] )
	) {
		return null;
	}
	return $mapped;
}

/**
 * Resolve the apply step's source from a posted option key or upload transient.
 *
 * @param string $source_key Sanitized option key, or ''.
 * @return array{status: string, mapped: array|null}
 */
function codrb_import_resolve_apply_source( $source_key ) {
	if ( '' !== $source_key ) {
		$resolved = codrb_import_resolve_option_source( $source_key );
		if ( 'ok' !== $resolved['status'] ) {
			return array(
				'status' => $resolved['status'],
				'mapped' => null,
			);
		}
		return array(
			'status' => 'ok',
			'mapped' => codrb_import_map_smart_cod( $resolved['data'] ),
		);
	}
	$mapped = codrb_import_take_upload_mapped();
	if ( null === $mapped ) {
		return array(
			'status' => 'gone',
			'mapped' => null,
		);
	}
	return array(
		'status' => 'ok',
		'mapped' => $mapped,
	);
}

/**
 * Register the hidden admin page that renders the import preview.
 */
function codrb_import_register_page() {
	$hook = add_submenu_page(
		'',
		__( 'Import from Smart COD', 'cod-rulebook' ),
		'',
		'manage_woocommerce',
		'codrb-import',
		'codrb_import_render_page_callback'
	);
	if ( $hook ) {
		add_action( 'load-' . $hook, 'codrb_import_handle_load' );
	}
}

/**
 * Hold the preview source between the load hook and the page callback.
 *
 * @param array|null $source Source descriptor to store, or null to read.
 * @return array|null
 */
function codrb_import_page_source( $source = null ) {
	static $current = null;
	if ( null !== $source ) {
		$current = $source;
	}
	return $current;
}

/**
 * Handle preview/upload/apply on the page load hook, before headers are sent.
 */
function codrb_import_handle_load() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You are not allowed to import settings.', 'cod-rulebook' ) );
	}
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
	if ( 'POST' === $method ) {
		$upload_nonce_ok = isset( $_POST['codrb_import_upload_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['codrb_import_upload_nonce'] ) ), 'codrb_import_upload' );
		if ( $upload_nonce_ok ) {
			codrb_import_page_source( codrb_import_preview_step() );
			return;
		}
		codrb_import_apply_step();
		return;
	}
	codrb_import_page_source( codrb_import_preview_step() );
}

/**
 * Page callback: render the preview stored by the load hook.
 */
function codrb_import_render_page_callback() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You are not allowed to import settings.', 'cod-rulebook' ) );
	}
	$source = codrb_import_page_source();
	if ( null === $source ) {
		$source = codrb_import_describe_source( '', null );
	}
	codrb_import_render_page( $source );
}

/**
 * Preview step: GET with the preview nonce, or POST with an uploaded backup.
 *
 * @return array Source descriptor for the page callback.
 */
function codrb_import_preview_step() {
	$upload_nonce_ok = isset( $_POST['codrb_import_upload_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['codrb_import_upload_nonce'] ) ), 'codrb_import_upload' );
	if ( $upload_nonce_ok && isset( $_FILES['codrb_backup'] ) ) {
		return codrb_import_source_from_upload( $_FILES['codrb_backup'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated inside: error code, size cap, is_uploaded_file.
	}
	check_admin_referer( 'codrb_import_preview' );
	return codrb_import_source_from_probe();
}

/**
 * Apply step: POST only; re-probes the source and writes the mapping.
 */
function codrb_import_apply_step() {
	check_admin_referer( 'codrb_import_apply' );
	if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '' ) ) {
		wp_die( esc_html__( 'Invalid import request.', 'cod-rulebook' ) );
	}
	$source_key = isset( $_POST['source_key'] ) ? sanitize_key( wp_unslash( $_POST['source_key'] ) ) : '';
	$resolved   = codrb_import_resolve_apply_source( $source_key );
	if ( 'ok' !== $resolved['status'] ) {
		codrb_import_redirect_back( $resolved['status'] );
	}
	$mapped = $resolved['mapped'];
	$stored = get_option( CODRB_OPTION, array() );
	if ( ! is_array( $stored ) ) {
		$stored = array();
	}
	$settings                       = codrb_get_settings();
	$merged                         = codrb_import_merge( $settings, $mapped );
	list( $merged, $min_max_error ) = codrb_check_min_max( $merged, $stored );
	update_option( CODRB_OPTION, array_merge( $stored, $merged ) );
	$touched_min_max = array_key_exists( 'codrb_fee_min', $mapped['settings'] ) || array_key_exists( 'codrb_fee_max', $mapped['settings'] );
	codrb_import_redirect_back( 'done', count( $mapped['settings'] ) + count( $mapped['rules'] ), $touched_min_max && null !== $min_max_error );
}

/**
 * Preview URL for the import handler (nonce included), or '' outside admin.
 *
 * @return string
 */
function codrb_import_preview_url() {
	if ( ! function_exists( 'wp_nonce_url' ) || ! function_exists( 'admin_url' ) ) {
		return '';
	}
	return wp_nonce_url( admin_url( 'admin.php?page=codrb-import' ), 'codrb_import_preview' );
}

/**
 * Redirect back to the Rulebook screen with a result flag.
 *
 * Our own screen, not the COD screen: Woo 11 renders the COD screen in
 * React, which does not preserve server-rendered admin notices.
 *
 * @param string $result         Result flag.
 * @param int    $mapped         Number of mapped entries.
 * @param bool   $min_max_skipped Whether the minimum/maximum were skipped by the min>max check.
 */
function codrb_import_redirect_back( $result, $mapped = 0, $min_max_skipped = false ) {
	$args = array(
		'page'         => 'codrb-settings',
		'codrb_import' => $result,
		'codrb_mapped' => $mapped,
	);
	if ( $min_max_skipped ) {
		$args['codrb_minmax'] = 'skipped';
	}
	$url = add_query_arg(
		$args,
		admin_url( 'admin.php' )
	);
	wp_safe_redirect( $url );
	exit;
}

/**
 * Show the import result notice on the Rulebook screen.
 */
function codrb_import_result_notice() {
	// Display gate: which notice, if any, to show.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display gate only.
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	if ( 'codrb-settings' !== $page ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display gate only.
	$result = isset( $_GET['codrb_import'] ) ? sanitize_key( wp_unslash( $_GET['codrb_import'] ) ) : '';
	if ( '' === $result ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display gate only.
	$mapped = isset( $_GET['codrb_mapped'] ) ? absint( wp_unslash( $_GET['codrb_mapped'] ) ) : 0;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display gate only.
	$minmax = isset( $_GET['codrb_minmax'] ) ? sanitize_key( wp_unslash( $_GET['codrb_minmax'] ) ) : '';
	if ( 'done' === $result ) {
		$message = sprintf(
			/* translators: %d: number of imported settings and rules. */
			__( 'COD Rulebook: imported %d settings and rules from Smart COD.', 'cod-rulebook' ),
			$mapped
		);
		if ( 'skipped' === $minmax ) {
			$message .= ' ' . __( 'The minimum and maximum fees were not imported because the minimum is above the maximum.', 'cod-rulebook' );
		}
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	} elseif ( 'gone' === $result ) {
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'COD Rulebook: the Smart COD data changed or disappeared before Apply ran, so nothing was imported.', 'cod-rulebook' ) . '</p></div>';
	} else {
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'COD Rulebook: the import request was invalid, so nothing was imported.', 'cod-rulebook' ) . '</p></div>';
	}
}

/**
 * Probe for Smart COD data through the explicit allowlist only.
 *
 * @return array Source descriptor: found flag, label, data, mapped preview.
 */
function codrb_import_source_from_probe() {
	foreach ( codrb_import_candidate_keys() as $key ) {
		$resolved = codrb_import_resolve_option_source( $key );
		if ( 'ok' === $resolved['status'] ) {
			return codrb_import_describe_source( 'option:' . $key, $resolved['data'] );
		}
	}
	return codrb_import_describe_source( '', null );
}

/**
 * Build an upload source from a posted file array.
 *
 * @param array $file One $_FILES entry.
 * @return array Source descriptor.
 */
function codrb_import_source_from_upload( $file ) {
	$name = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( (string) $file['name'] ) ) : '';
	if ( ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
		return codrb_import_describe_source( 'upload:' . $name, null, __( 'The upload failed; please try again.', 'cod-rulebook' ) );
	}
	if ( ! isset( $file['size'] ) || (int) $file['size'] > CODRB_IMPORT_UPLOAD_LIMIT ) {
		return codrb_import_describe_source( 'upload:' . $name, null, __( 'The backup is larger than 256 KB.', 'cod-rulebook' ) );
	}
	$tmp = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
	if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
		return codrb_import_describe_source( 'upload:' . $name, null, __( 'The upload failed; please try again.', 'cod-rulebook' ) );
	}
	// Reading the just-uploaded backup for preview; no remote I/O.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local upload read.
	$raw = file_get_contents( $tmp );
	if ( false === $raw ) {
		return codrb_import_describe_source( 'upload:' . $name, null, __( 'The backup could not be read.', 'cod-rulebook' ) );
	}
	try {
		$data = codrb_import_parse_json( $raw );
	} catch ( Exception $e ) {
		return codrb_import_describe_source( 'upload:' . $name, null, __( 'The backup is not valid JSON.', 'cod-rulebook' ) );
	}
	if ( ! codrb_import_looks_like_smart_cod( $data ) ) {
		return codrb_import_describe_source( 'upload:' . $name, null, __( 'The file does not look like a Smart COD backup.', 'cod-rulebook' ) );
	}
	$source = codrb_import_describe_source( 'upload:' . $name, $data );
	codrb_import_store_upload_mapped( $source['mapped'] );
	return $source;
}

/**
 * Describe a source for the preview page.
 *
 * @param string      $label Source label ('option:key', 'upload:name', or '').
 * @param array|null  $data  Source data or null.
 * @param string|null $error Upload error message or null.
 * @return array
 */
function codrb_import_describe_source( $label, $data, $error = null ) {
	$found = is_array( $data );
	return array(
		'found'  => $found,
		'label'  => $label,
		'data'   => $found ? $data : array(),
		'mapped' => $found ? codrb_import_map_smart_cod( $data ) : array(
			'settings' => array(),
			'rules'    => array(),
			'skipped'  => array(),
		),
		'error'  => $error,
		'when'   => current_time( 'mysql' ),
	);
}

/**
 * Whether an option row looks like Smart COD data (marker-key match).
 *
 * @param mixed $data Option value.
 * @return bool
 */
function codrb_import_looks_like_smart_cod( $data ) {
	if ( ! is_array( $data ) ) {
		return false;
	}
	foreach ( codrb_import_marker_keys() as $marker ) {
		if ( array_key_exists( $marker, $data ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Parse a JSON backup string into an array.
 *
 * @param string $raw Raw JSON.
 * @return array
 * @throws Exception On invalid JSON.
 */
function codrb_import_parse_json( $raw ) {
	$data = json_decode( (string) $raw, true );
	if ( ! is_array( $data ) ) {
		throw new Exception( 'invalid JSON' );
	}
	return $data;
}

/**
 * Map assumed Smart COD shape onto codrb settings + rules.
 *
 * Every value passes through the same sanitize callbacks as the settings
 * screen; unparseable entries land in `skipped` with a reason instead of
 * failing the import.
 *
 * @param array $data Source data.
 * @return array{settings: array, rules: array, skipped: array}
 */
function codrb_import_map_smart_cod( $data ) {
	$mapped = array(
		'settings' => array(),
		'rules'    => array(),
		'skipped'  => array(),
	);
	if ( ! is_array( $data ) ) {
		return $mapped;
	}
	$field_map = array(
		'enable_cod_fee'  => array( 'codrb_fee_enabled', 'codrb_import_coerce_checkbox' ),
		'cod_fee_fixed'   => array( 'codrb_fee_fixed', 'codrb_sanitize_amount' ),
		'cod_fee_percent' => array( 'codrb_fee_percent', 'codrb_sanitize_amount' ),
		'cod_fee_min'     => array( 'codrb_fee_min', 'codrb_sanitize_amount' ),
		'cod_fee_max'     => array( 'codrb_fee_max', 'codrb_sanitize_amount' ),
		'cod_fee_label'   => array( 'codrb_fee_label', 'codrb_sanitize_label' ),
		'cod_fee_taxable' => array( 'codrb_fee_taxable', 'codrb_import_coerce_checkbox' ),
	);
	foreach ( $field_map as $source_key => $target ) {
		if ( ! array_key_exists( $source_key, $data ) ) {
			continue;
		}
		try {
			$mapped['settings'][ $target[0] ] = call_user_func( $target[1], $data[ $source_key ] );
		} catch ( Exception $e ) {
			$mapped['skipped'][] = $source_key . ': ' . $e->getMessage();
		}
	}
	$postcodes = codrb_import_string_list( array_key_exists( 'hide_cod_postcodes', $data ) ? $data['hide_cod_postcodes'] : null );
	if ( null !== $postcodes ) {
		try {
			$mapped['rules'][] = array(
				'id'       => 'import-postcode',
				'type'     => 'postcode',
				'mode'     => 'in',
				'patterns' => codrb_sanitize_patterns( $postcodes, 'import' ),
				'message'  => '',
			);
		} catch ( Exception $e ) {
			$mapped['skipped'][] = 'hide_cod_postcodes: ' . $e->getMessage();
		}
	}
	if ( array_key_exists( 'hide_cod_min_total', $data ) ) {
		$amount = trim( (string) $data['hide_cod_min_total'] );
		if ( '' !== $amount && is_numeric( $amount ) && (float) $amount >= 0 ) {
			$mapped['rules'][] = array(
				'id'        => 'import-min-total',
				'type'      => 'cart_total',
				'condition' => 'below',
				'amount'    => $amount,
				'message'   => '',
			);
		} elseif ( '' !== $amount ) {
			$mapped['skipped'][] = 'hide_cod_min_total: not a valid amount';
		}
	}
	$roles = codrb_import_string_list( array_key_exists( 'hide_cod_user_roles', $data ) ? $data['hide_cod_user_roles'] : null );
	if ( null !== $roles ) {
		try {
			$mapped['rules'][] = array(
				'id'      => 'import-roles',
				'type'    => 'user_role',
				'mode'    => 'in',
				'roles'   => codrb_sanitize_role_slugs( $roles, 'import' ),
				'message' => '',
			);
		} catch ( Exception $e ) {
			$mapped['skipped'][] = 'hide_cod_user_roles: ' . $e->getMessage();
		}
	}
	return $mapped;
}

/**
 * Normalize a foreign string-or-list value to a cleaned list.
 *
 * Missing keys yield null (no rule, no skip); present-but-empty yields an
 * empty list, which the rule sanitizers reject with a skip reason.
 *
 * @param mixed $value Raw value or null when the key is absent.
 * @return array|null
 */
function codrb_import_string_list( $value ) {
	if ( null === $value ) {
		return null;
	}
	if ( is_string( $value ) ) {
		$value = preg_split( '/[\n,]+/', $value );
	}
	if ( ! is_array( $value ) ) {
		return array();
	}
	return array_values( array_filter( array_map( 'trim', array_map( 'strval', $value ) ) ) );
}

/**
 * Coerce a foreign boolean-ish value to yes/no.
 *
 * Unlike the settings-screen checkbox sanitizer (which sees '1'/null),
 * import data may hold 'yes'/'no', true/false, or 1/0.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function codrb_import_coerce_checkbox( $value ) {
	if ( is_bool( $value ) ) {
		return $value ? 'yes' : 'no';
	}
	$text = strtolower( trim( (string) $value ) );
	return in_array( $text, array( 'yes', '1', 'true', 'on' ), true ) ? 'yes' : 'no';
}

/**
 * Merge mapped import data over current settings.
 *
 * Scalar settings override; the ruleset is REPLACED (the preview says so).
 *
 * @param array $current Current full settings.
 * @param array $mapped  Mapper output.
 * @return array Merged codrb_* settings.
 */
function codrb_import_merge( $current, $mapped ) {
	$merged = is_array( $current ) ? $current : array();
	foreach ( $mapped['settings'] as $key => $value ) {
		if ( 0 === strpos( $key, 'codrb_' ) ) {
			$merged[ $key ] = $value;
		}
	}
	if ( ! empty( $mapped['rules'] ) ) {
		$merged['codrb_rules'] = $mapped['rules'];
	}
	return $merged;
}

/**
 * Render the import preview page.
 *
 * @param array $source Source descriptor.
 */
function codrb_import_render_page( $source ) {
	$settings = codrb_get_settings();
	$mapped   = $source['mapped'];
	echo '<div class="wrap"><h1>' . esc_html__( 'Import from Smart COD', 'cod-rulebook' ) . '</h1>';
	if ( null !== $source['error'] ) {
		echo '<div class="notice notice-error"><p>' . esc_html( $source['error'] ) . '</p></div>';
	}
	if ( ! $source['found'] ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Nothing found: no Smart COD settings were detected in the database. If you have a Smart COD JSON backup, upload it below.', 'cod-rulebook' ) . '</p></div>';
	}
	if ( $source['found'] ) {
		echo '<p>' . esc_html(
			sprintf(
			/* translators: 1: source label, 2: timestamp. */
				__( 'Source: %1$s. Point-in-time preview taken at %2$s; Apply re-reads the source, so anything that changed since is what gets imported.', 'cod-rulebook' ),
				$source['label'],
				$source['when']
			)
		) . '</p>';
		codrb_import_render_table( $settings, $mapped );
		codrb_import_render_apply_form( $source );
	}
	codrb_import_render_upload_form();
	echo '</div>';
}

/**
 * Render the before/after preview table.
 *
 * @param array $settings Current settings.
 * @param array $mapped   Mapper output.
 */
function codrb_import_render_table( $settings, $mapped ) {
	$labels = array(
		'codrb_fee_enabled' => __( 'Fee enabled', 'cod-rulebook' ),
		'codrb_fee_fixed'   => __( 'Fixed fee', 'cod-rulebook' ),
		'codrb_fee_percent' => __( 'Percentage fee', 'cod-rulebook' ),
		'codrb_fee_min'     => __( 'Minimum fee', 'cod-rulebook' ),
		'codrb_fee_max'     => __( 'Maximum fee', 'cod-rulebook' ),
		'codrb_fee_label'   => __( 'Fee label', 'cod-rulebook' ),
		'codrb_fee_taxable' => __( 'Fee taxable', 'cod-rulebook' ),
	);
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Setting', 'cod-rulebook' ) . '</th><th>' . esc_html__( 'Current', 'cod-rulebook' ) . '</th><th>' . esc_html__( 'Imported', 'cod-rulebook' ) . '</th></tr></thead><tbody>';
	foreach ( $mapped['settings'] as $key => $value ) {
		$label   = isset( $labels[ $key ] ) ? $labels[ $key ] : $key;
		$current = isset( $settings[ $key ] ) ? $settings[ $key ] : '';
		echo '<tr><td>' . esc_html( $label ) . '</td><td>' . esc_html( codrb_import_display_value( $current ) ) . '</td><td><strong>' . esc_html( codrb_import_display_value( $value ) ) . '</strong></td></tr>';
	}
	$rule_count = count( $mapped['rules'] );
	if ( $rule_count > 0 ) {
		$current_rules = isset( $settings['codrb_rules'] ) && is_array( $settings['codrb_rules'] ) ? count( $settings['codrb_rules'] ) : 0;
		echo '<tr><td>' . esc_html__( 'Hide rules (replaced)', 'cod-rulebook' ) . '</td><td>' . esc_html(
			sprintf(
			/* translators: %d: current rule count. */
				__( '%d current rule(s)', 'cod-rulebook' ),
				$current_rules
			)
		) . '</td><td><strong>' . esc_html(
			sprintf(
				/* translators: %d: imported rule count. */
				__( '%d imported rule(s)', 'cod-rulebook' ),
				$rule_count
			)
		) . '</strong></td></tr>';
		foreach ( $mapped['rules'] as $rule ) {
			echo '<tr><td>&nbsp;&nbsp;' . esc_html( $rule['type'] ) . '</td><td></td><td>' . esc_html( codrb_import_rule_summary( $rule ) ) . '</td></tr>';
		}
	}
	if ( empty( $mapped['settings'] ) && empty( $mapped['rules'] ) ) {
		echo '<tr><td colspan="3">' . esc_html__( 'The source held no recognizable fee or rule values.', 'cod-rulebook' ) . '</td></tr>';
	}
	echo '</tbody></table>';
	if ( ! empty( $mapped['skipped'] ) ) {
		echo '<h2>' . esc_html__( 'Skipped', 'cod-rulebook' ) . '</h2><ul>';
		foreach ( $mapped['skipped'] as $reason ) {
			echo '<li>' . esc_html( $reason ) . '</li>';
		}
		echo '</ul>';
	}
}

/**
 * Render the apply form (re-probes on submit).
 *
 * @param array $source Source descriptor.
 */
function codrb_import_render_apply_form( $source ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=codrb-import' ) ) . '">';
	wp_nonce_field( 'codrb_import_apply' );
	if ( 0 === strpos( $source['label'], 'option:' ) ) {
		echo '<input type="hidden" name="source_key" value="' . esc_attr( substr( $source['label'], 7 ) ) . '">';
	}
	submit_button( __( 'Apply import', 'cod-rulebook' ), 'primary', 'codrb_apply' );
	echo '</form>';
}

/**
 * Render the JSON-backup upload form.
 */
function codrb_import_render_upload_form() {
	echo '<h2>' . esc_html__( 'Or upload a Smart COD backup', 'cod-rulebook' ) . '</h2>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=codrb-import' ) ) . '" enctype="multipart/form-data">';
	wp_nonce_field( 'codrb_import_upload', 'codrb_import_upload_nonce' );
	echo '<input type="file" name="codrb_backup" accept=".json,application/json"> ';
	submit_button( __( 'Preview backup', 'cod-rulebook' ), 'secondary', 'codrb_upload', false );
	echo '</form>';
}

/**
 * Display one scalar setting value.
 *
 * @param mixed $value Value.
 * @return string
 */
function codrb_import_display_value( $value ) {
	if ( '' === $value || null === $value ) {
		return '—';
	}
	if ( is_array( $value ) ) {
		return (string) wp_json_encode( $value );
	}
	return (string) $value;
}

/**
 * One-line summary of an imported rule.
 *
 * @param array $rule Rule.
 * @return string
 */
function codrb_import_rule_summary( $rule ) {
	$type = isset( $rule['type'] ) ? $rule['type'] : '';
	if ( 'postcode' === $type ) {
		return 'postcode ' . ( isset( $rule['mode'] ) ? $rule['mode'] : '' ) . ': ' . implode( ', ', isset( $rule['patterns'] ) ? $rule['patterns'] : array() );
	}
	if ( 'cart_total' === $type ) {
		return 'cart total ' . ( isset( $rule['condition'] ) ? $rule['condition'] : '' ) . ' ' . ( isset( $rule['amount'] ) ? $rule['amount'] : '' );
	}
	if ( 'user_role' === $type ) {
		return 'user role ' . ( isset( $rule['mode'] ) ? $rule['mode'] : '' ) . ': ' . implode( ', ', isset( $rule['roles'] ) ? $rule['roles'] : array() );
	}
	return $type;
}
