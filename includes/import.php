<?php
/**
 * Smart COD import — one-click copy of fee + rules from Smart COD's free edition.
 *
 * Stateless `admin_post_codrb_import` handler (nonce + `manage_woocommerce`
 * cap): preview probes the database live and renders a point-in-time
 * before/after table; apply re-probes the same source and writes. No temp
 * state is kept, so preview/apply TOCTOU is accepted by design — apply
 * always uses the fresh re-probe. "Nothing found" is a first-class result.
 *
 * Smart COD's real option keys are UNCONFIRMED (plan Q1): candidates below
 * are best guesses, backed by a capped options-table marker scan plus a
 * JSON-backup upload, so the import works even when every guess misses.
 *
 * @package Cod_Rulebook
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_codrb_import', 'codrb_import_dispatch' );
add_action( 'admin_notices', 'codrb_import_result_notice' ); // sweep:allow-transactional-notice -- import result only.

/**
 * Best-guess Smart COD option keys (SYNTHETIC/UNCONFIRMED until a real store confirms).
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
 * Cap on option rows loaded during the marker scan.
 */
const CODRB_IMPORT_SCAN_LIMIT = 50;

/**
 * Cap on uploaded backup size (256 KB).
 */
const CODRB_IMPORT_UPLOAD_LIMIT = 262144;

/**
 * Dispatch preview/apply steps.
 */
function codrb_import_dispatch() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You are not allowed to import settings.', 'cod-rulebook' ) );
	}
	// Router read only; each branch verifies its own nonce before acting.
	$step = isset( $_REQUEST['step'] ) ? sanitize_key( wp_unslash( $_REQUEST['step'] ) ) : 'preview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Router; branches verify.
	if ( 'apply' === $step ) {
		codrb_import_apply_step();
	} else {
		codrb_import_preview_step();
	}
}

/**
 * Preview step: GET with the preview nonce, or POST with an uploaded backup.
 *
 * Renders the point-in-time before/after table plus the apply form.
 */
function codrb_import_preview_step() {
	$upload_nonce_ok = isset( $_POST['codrb_import_upload_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['codrb_import_upload_nonce'] ) ), 'codrb_import_upload' );
	if ( $upload_nonce_ok && isset( $_FILES['codrb_backup'] ) ) {
		$source = codrb_import_source_from_upload( $_FILES['codrb_backup'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated inside: error code, size cap, is_uploaded_file.
	} else {
		check_admin_referer( 'codrb_import_preview' );
		$source = codrb_import_source_from_probe();
	}
	codrb_import_render_page( $source );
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
	$payload    = isset( $_POST['payload'] ) ? wp_unslash( $_POST['payload'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON-decoded and shape-checked before use.
	if ( '' !== $source_key ) {
		// Fresh re-probe of the option source: nothing cached from preview.
		$data = get_option( $source_key, null );
		if ( ! is_array( $data ) || ! codrb_import_looks_like_smart_cod( $data ) ) {
			codrb_import_redirect_back( 'gone' );
		}
	} elseif ( '' !== $payload ) {
		// Uploaded backups have no live source; the previewed payload round-trips.
		try {
			$data = codrb_import_parse_json( $payload );
		} catch ( Exception $e ) {
			codrb_import_redirect_back( 'invalid' );
		}
	} else {
		codrb_import_redirect_back( 'invalid' );
	}
	$mapped   = codrb_import_map_smart_cod( $data );
	$settings = codrb_get_settings();
	$merged   = codrb_import_merge( $settings, $mapped );
	update_option( CODRB_OPTION, array_merge( get_option( CODRB_OPTION, array() ), $merged ) );
	codrb_import_redirect_back( 'done', count( $mapped['settings'] ) + count( $mapped['rules'] ) );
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
	return wp_nonce_url( admin_url( 'admin-post.php?action=codrb_import&step=preview' ), 'codrb_import_preview' );
}

/**
 * Redirect back to the Rulebook screen with a result flag.
 *
 * Our own screen, not the COD screen: Woo 11 renders the COD screen in
 * React, which does not preserve server-rendered admin notices.
 *
 * @param string $result Result flag.
 * @param int    $mapped Number of mapped entries.
 */
function codrb_import_redirect_back( $result, $mapped = 0 ) {
	$url = add_query_arg(
		array(
			'page'         => 'codrb-settings',
			'codrb_import' => $result,
			'codrb_mapped' => $mapped,
		),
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
	if ( 'done' === $result ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(
			sprintf(
			/* translators: %d: number of imported settings and rules. */
				__( 'COD Rulebook: imported %d settings and rules from Smart COD.', 'cod-rulebook' ),
				$mapped
			)
		) . '</p></div>';
	} elseif ( 'gone' === $result ) {
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'COD Rulebook: the Smart COD data changed or disappeared before Apply ran, so nothing was imported.', 'cod-rulebook' ) . '</p></div>';
	} else {
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'COD Rulebook: the import request was invalid, so nothing was imported.', 'cod-rulebook' ) . '</p></div>';
	}
}

/**
 * Probe for Smart COD data: candidate keys, then one capped marker scan.
 *
 * @return array Source descriptor: found flag, label, data, mapped preview.
 */
function codrb_import_source_from_probe() {
	foreach ( codrb_import_candidate_keys() as $key ) {
		$data = get_option( $key, null );
		if ( is_array( $data ) && codrb_import_looks_like_smart_cod( $data ) ) {
			return codrb_import_describe_source( 'option:' . $key, $data );
		}
	}
	foreach ( codrb_import_scan_options() as $key ) {
		$data = get_option( $key, null );
		if ( is_array( $data ) && codrb_import_looks_like_smart_cod( $data ) ) {
			return codrb_import_describe_source( 'option:' . $key, $data );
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
	return codrb_import_describe_source( 'upload:' . $name, $data );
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
		'found'   => $found,
		'label'   => $label,
		'data'    => $found ? $data : array(),
		'mapped'  => $found ? codrb_import_map_smart_cod( $data ) : array(
			'settings' => array(),
			'rules'    => array(),
			'skipped'  => array(),
		),
		'error'   => $error,
		'when'    => current_time( 'mysql' ),
	);
}

/**
 * Single capped options-table scan for Smart-COD-like option names.
 *
 * One query (`option_name LIKE` enumeration, LIMIT-capped); marker matching
 * happens in PHP on the loaded rows. The options API cannot enumerate, so a
 * direct query is required here.
 *
 * @return array Option names.
 */
function codrb_import_scan_options() {
	global $wpdb;
	if ( ! isset( $wpdb ) || ! method_exists( $wpdb, 'get_col' ) ) {
		return array();
	}
	$fragments = array( 'smart', 'scod', 'cod_fee', 'cash_on_delivery' );
	$clauses   = array();
	$args      = array();
	foreach ( $fragments as $fragment ) {
		$clauses[] = 'option_name LIKE %s';
		$args[]    = '%' . $wpdb->esc_like( $fragment ) . '%';
	}
	$args[] = CODRB_IMPORT_SCAN_LIMIT;
	// Direct enumeration is the documented fallback when candidate keys miss
	// (Q1): one capped query over static LIKE clauses plus bound values.
	$names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Capped one-off probe; clauses are static, values bound via prepare.
		$wpdb->prepare(
			'SELECT option_name FROM ' . $wpdb->options . ' WHERE ' . implode( ' OR ', $clauses ) . ' LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders added below via $args.
			$args
		)
	);
	return is_array( $names ) ? $names : array();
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
	global $hook_suffix, $title;
	// admin-post.php sets no screen; the header and third-party enqueue
	// handlers expect one.
	$hook_suffix = 'codrb-import';
	$title       = __( 'Import from Smart COD', 'cod-rulebook' );
	require_once ABSPATH . 'wp-admin/admin-header.php';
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
	require_once ABSPATH . 'wp-admin/admin-footer.php';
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
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="codrb_import">';
	echo '<input type="hidden" name="step" value="apply">';
	wp_nonce_field( 'codrb_import_apply' );
	if ( 0 === strpos( $source['label'], 'option:' ) ) {
		echo '<input type="hidden" name="source_key" value="' . esc_attr( substr( $source['label'], 7 ) ) . '">';
	} else {
		echo '<input type="hidden" name="payload" value="' . esc_attr( (string) json_encode( $source['data'] ) ) . '">';
	}
	submit_button( __( 'Apply import', 'cod-rulebook' ), 'primary', 'codrb_apply' );
	echo '</form>';
}

/**
 * Render the JSON-backup upload form.
 */
function codrb_import_render_upload_form() {
	echo '<h2>' . esc_html__( 'Or upload a Smart COD backup', 'cod-rulebook' ) . '</h2>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data">';
	echo '<input type="hidden" name="action" value="codrb_import">';
	echo '<input type="hidden" name="step" value="preview">';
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
		return (string) json_encode( $value );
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
