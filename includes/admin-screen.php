<?php
/**
 * Admin screen — WooCommerce > COD Rulebook.
 *
 * Woo 11 renders the Payments > Cash on delivery screen in React with a
 * hardcoded field list (settings-payments-cod.js), and the
 * `wc/v3/payment_gateways` get/update paths use the gateway's raw
 * form_fields, so the legacy `form_fields` filter cannot host our UI there.
 * This submenu screen (never a top-level menu) hosts the fee fields, the
 * rule builder, and the import section instead; the settings stay in the
 * same `woocommerce_cod_settings` container and save through the same
 * sanitize callbacks. A bridge notice on the COD screen links here.
 *
 * @package Cod_Rulebook
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', 'codrb_register_screen' );
add_action( 'admin_footer', 'codrb_cod_bridge_footer' );

/**
 * Register the WooCommerce > COD Rulebook screen.
 */
function codrb_register_screen() {
	add_submenu_page(
		'woocommerce',
		__( 'COD Rulebook', 'cod-rulebook' ),
		__( 'COD Rulebook', 'cod-rulebook' ),
		'manage_woocommerce',
		'codrb-settings',
		'codrb_render_screen'
	);
}

/**
 * POST key => sanitize callback for the screen's save.
 *
 * @return array
 */
function codrb_settings_field_map() {
	return array(
		'codrb_fee_fixed'      => 'codrb_sanitize_amount',
		'codrb_fee_percent'    => 'codrb_sanitize_amount',
		'codrb_fee_min'        => 'codrb_sanitize_amount',
		'codrb_fee_max'        => 'codrb_sanitize_amount',
		'codrb_fee_label'      => 'codrb_sanitize_label',
		'codrb_fee_tax_class'  => 'codrb_sanitize_tax_class',
		'codrb_fee_zones'      => 'codrb_sanitize_fee_zones',
		'codrb_rules_operator' => 'codrb_sanitize_operator',
		'codrb_rules'          => 'codrb_sanitize_rules',
	);
}

/**
 * Apply one screen save over the stored container.
 *
 * Pure over ($post, $stored): per-field sanitize with old-value fallback on
 * rejection, then the shared min>max check. The caller persists the result.
 *
 * @param array $post   Unslashed posted values.
 * @param array $stored Stored container.
 * @return array{0: array, 1: array} Merged container + error messages.
 */
function codrb_settings_save_post( $post, $stored ) {
	$settings                      = is_array( $stored ) ? $stored : array();
	$errors                        = array();
	$settings['codrb_fee_enabled'] = ! empty( $post['codrb_fee_enabled'] ) ? 'yes' : 'no';
	$settings['codrb_fee_taxable'] = ! empty( $post['codrb_fee_taxable'] ) ? 'yes' : 'no';
	foreach ( codrb_settings_field_map() as $key => $callback ) {
		if ( ! array_key_exists( $key, $post ) ) {
			continue;
		}
		try {
			$settings[ $key ] = call_user_func( $callback, $post[ $key ] );
		} catch ( Exception $e ) {
			$errors[] = $e->getMessage();
		}
	}
	list( $settings, $min_max_error ) = codrb_check_min_max( $settings, is_array( $stored ) ? $stored : array() );
	if ( null !== $min_max_error ) {
		$errors[] = $min_max_error;
	}
	return array( $settings, $errors );
}

/**
 * Render the screen, handling saves inline so messages need no temp state.
 */
function codrb_render_screen() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You are not allowed to manage these settings.', 'cod-rulebook' ) );
	}
	$stored = get_option( CODRB_OPTION, array() );
	if ( ! is_array( $stored ) ) {
		$stored = array();
	}
	$settings = array_merge( codrb_default_settings(), array_intersect_key( $stored, codrb_default_settings() ) );
	$errors   = array();
	$saved    = false;
	$method   = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
	if ( 'POST' === $method ) {
		check_admin_referer( 'codrb_settings_save' );
		list( $merged, $errors ) = codrb_settings_save_post( wp_unslash( $_POST ), $stored );
		update_option( CODRB_OPTION, $merged );
		$settings = array_merge( codrb_default_settings(), array_intersect_key( $merged, codrb_default_settings() ) );
		$saved    = empty( $errors );
	}
	echo '<div class="wrap"><h1>' . esc_html__( 'COD Rulebook', 'cod-rulebook' ) . '</h1>';
	if ( $saved ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'cod-rulebook' ) . '</p></div>';
	}
	foreach ( $errors as $message ) {
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}
	codrb_render_settings_form( $settings );
	codrb_render_import_section();
	echo '</div>';
}

/**
 * Render the settings form.
 *
 * @param array $settings Current codrb settings.
 */
function codrb_render_settings_form( $settings ) {
	echo '<form method="post" action="">';
	wp_nonce_field( 'codrb_settings_save' );
	echo '<h2>' . esc_html__( 'COD fee', 'cod-rulebook' ) . '</h2>';
	echo '<table class="form-table" role="presentation"><tbody>';
	codrb_render_checkbox_row( 'codrb_fee_enabled', __( 'Enable COD fee', 'cod-rulebook' ), 'yes' === $settings['codrb_fee_enabled'] );
	codrb_render_text_row( 'codrb_fee_fixed', __( 'Fixed fee', 'cod-rulebook' ), $settings['codrb_fee_fixed'], __( 'Flat amount added to COD orders. Leave empty for none.', 'cod-rulebook' ) );
	codrb_render_text_row( 'codrb_fee_percent', __( 'Percentage fee', 'cod-rulebook' ), $settings['codrb_fee_percent'], __( 'Percent of the cart total, e.g. 2 for 2%. Leave empty for none.', 'cod-rulebook' ) );
	codrb_render_text_row( 'codrb_fee_min', __( 'Minimum fee', 'cod-rulebook' ), $settings['codrb_fee_min'], '' );
	codrb_render_text_row( 'codrb_fee_max', __( 'Maximum fee', 'cod-rulebook' ), $settings['codrb_fee_max'], __( 'The fee is clamped between the minimum and maximum.', 'cod-rulebook' ) );
	codrb_render_text_row( 'codrb_fee_label', __( 'Fee label', 'cod-rulebook' ), $settings['codrb_fee_label'], '' );
	codrb_render_checkbox_row( 'codrb_fee_taxable', __( 'Fee is taxable', 'cod-rulebook' ), 'yes' === $settings['codrb_fee_taxable'] );
	codrb_render_tax_class_row( $settings['codrb_fee_tax_class'] );
	echo '</tbody></table>';
	echo '<h2>' . esc_html__( 'Per-zone fee overrides', 'cod-rulebook' ) . '</h2>';
	echo '<p>' . esc_html__( 'Optional fixed/percent overrides per shipping zone.', 'cod-rulebook' ) . '</p>';
	echo '<textarea name="codrb_fee_zones" rows="4" cols="80" class="large-text code">' . esc_textarea( (string) wp_json_encode( $settings['codrb_fee_zones'] ) ) . '</textarea>';
	echo '<h2>' . esc_html__( 'Hide-COD rules', 'cod-rulebook' ) . '</h2>';
	echo '<p>' . esc_html__( 'COD is hidden when these rules match. With no rules, COD is always offered.', 'cod-rulebook' ) . '</p>';
	echo '<table class="form-table" role="presentation"><tbody><tr><th scope="row">' . esc_html__( 'Rules combine with', 'cod-rulebook' ) . '</th><td>';
	echo '<select name="codrb_rules_operator">';
	echo '<option value="OR"' . selected( 'OR', $settings['codrb_rules_operator'], false ) . '>' . esc_html__( 'OR — hide when any rule matches', 'cod-rulebook' ) . '</option>';
	echo '<option value="AND"' . selected( 'AND', $settings['codrb_rules_operator'], false ) . '>' . esc_html__( 'AND — hide only when every rule matches', 'cod-rulebook' ) . '</option>';
	echo '</select></td></tr></tbody></table>';
	echo '<textarea name="codrb_rules" rows="6" cols="80" class="large-text code">' . esc_textarea( (string) wp_json_encode( $settings['codrb_rules'] ) ) . '</textarea>';
	submit_button( __( 'Save changes', 'cod-rulebook' ), 'primary', 'codrb_save' );
	echo '</form>';
}

/**
 * Render one checkbox row.
 *
 * @param string $name    Input name.
 * @param string $label   Row label.
 * @param bool   $checked Whether checked.
 */
function codrb_render_checkbox_row( $name, $label, $checked ) {
	echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
	echo '<input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( true, $checked, false ) . '>';
	echo '</td></tr>';
}

/**
 * Render one text row.
 *
 * @param string $name        Input name.
 * @param string $label       Row label.
 * @param mixed  $value       Current value.
 * @param string $description Help text or ''.
 */
function codrb_render_text_row( $name, $label, $value, $description ) {
	echo '<tr><th scope="row"><label for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td>';
	echo '<input type="text" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="regular-text">';
	if ( '' !== $description ) {
		echo '<p class="description">' . esc_html( $description ) . '</p>';
	}
	echo '</td></tr>';
}

/**
 * Render the tax-class select row.
 *
 * @param string $current Current class slug.
 */
function codrb_render_tax_class_row( $current ) {
	$classes = array( '' );
	if ( class_exists( 'WC_Tax' ) ) {
		foreach ( (array) WC_Tax::get_tax_classes() as $class ) {
			$classes[] = $class;
		}
	}
	echo '<tr><th scope="row"><label for="codrb_fee_tax_class">' . esc_html__( 'Fee tax class', 'cod-rulebook' ) . '</label></th><td>';
	echo '<select id="codrb_fee_tax_class" name="codrb_fee_tax_class">';
	foreach ( $classes as $class ) {
		$label = '' === $class ? __( 'Standard', 'cod-rulebook' ) : $class;
		echo '<option value="' . esc_attr( $class ) . '"' . selected( $class, $current, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></td></tr>';
}

/**
 * Render the import section with its own standalone forms.
 */
function codrb_render_import_section() {
	echo '<hr><h2>' . esc_html__( 'Import from Smart COD', 'cod-rulebook' ) . '</h2>';
	echo '<p>' . esc_html__( 'One click copies the fee and rules a store saved in the free edition of Smart COD, where they are still in the database. Nothing changes until you press Apply on the preview screen.', 'cod-rulebook' ) . '</p>';
	$url = codrb_import_preview_url();
	if ( '' !== $url ) {
		echo '<p><a class="button button-secondary" href="' . esc_url( $url ) . '">' . esc_html__( 'Preview Smart COD import', 'cod-rulebook' ) . '</a></p>';
	}
	echo '<h3>' . esc_html__( 'Or upload a Smart COD backup', 'cod-rulebook' ) . '</h3>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data">';
	echo '<input type="hidden" name="action" value="codrb_import">';
	echo '<input type="hidden" name="step" value="preview">';
	wp_nonce_field( 'codrb_import_upload', 'codrb_import_upload_nonce' );
	echo '<input type="file" name="codrb_backup" accept=".json,application/json"> ';
	submit_button( __( 'Preview backup', 'cod-rulebook' ), 'secondary', 'codrb_upload', false );
	echo '</form>';
}

/**
 * Bridge banner on the COD gateway screen linking to this screen.
 *
 * Injected from the footer because Woo 11 renders that screen in React,
 * which does not preserve server-rendered admin notices.
 */
function codrb_cod_bridge_footer() {
	// Display gate: show only on the Cash on delivery section.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display gate only.
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display gate only.
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display gate only.
	$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
	if ( 'wc-settings' !== $page || 'checkout' !== $tab || 'cod' !== $section ) {
		return;
	}
	$text = wp_json_encode( __( 'COD Rulebook is active.', 'cod-rulebook' ) );
	$link = wp_json_encode( __( 'Manage the COD fee and hide rules', 'cod-rulebook' ) );
	$url  = wp_json_encode( admin_url( 'admin.php?page=codrb-settings' ) );
	// Strings are wp_json_encode()d for the JS context; DOM text goes through textContent, never HTML.
	echo '<script>document.addEventListener("DOMContentLoaded",function(){var host=document.getElementById("wpbody-content");if(!host)return;var bar=document.createElement("div");bar.className="notice notice-info";bar.style.display="block";var p=document.createElement("p");p.appendChild(document.createTextNode(' . $text . '+" "));var a=document.createElement("a");a.href=' . $url . ';a.textContent=' . $link . ';p.appendChild(a);bar.appendChild(p);host.insertBefore(bar,host.firstChild);});</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-encoded JS strings; see above.
}
