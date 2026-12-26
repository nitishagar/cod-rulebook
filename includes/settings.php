<?php
/**
 * Gateway settings — COD Rulebook fields on Woo's own Cash on delivery screen.
 *
 * Fields are appended to the COD gateway via
 * `woocommerce_settings_api_form_fields_cod` and save into the Phase 1
 * contract container (`woocommerce_cod_settings`) through Woo's native save
 * flow (installed Woo 11.4: `abstract-wc-settings-api.php:67` filter,
 * `:206` process_admin_options, `:143` sanitize_callback in get_field_value).
 *
 * Rejection mechanism: a sanitize_callback that throws keeps the field's old
 * value and shows the message (per-field try/catch in process_admin_options).
 * Cross-field min>max is enforced on `woocommerce_settings_api_sanitized_fields_cod`
 * by restoring the stored values and reporting via WC_Admin_Settings::add_error().
 *
 * @package Cod_Rulebook
 */

defined( 'ABSPATH' ) || exit;

// Sanitizer rejections below are display strings by design; every display
// site escapes them (legacy gateway errors via wp_kses_post, our screen and
// the import preview via esc_html), so the throw sites stay unescaped.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped at display; see above.

add_filter( 'woocommerce_settings_api_form_fields_cod', 'codrb_cod_form_fields' );
add_filter( 'woocommerce_settings_api_sanitized_fields_cod', 'codrb_cod_sanitized_fields' );
add_action( 'admin_enqueue_scripts', 'codrb_admin_assets' );

/**
 * Maximum hide rules per save (keeps the textarea+JSON shape bounded).
 */
const CODRB_MAX_RULES = 100;

/**
 * Maximum postcode patterns per rule (I21 5k-entry budget).
 */
const CODRB_MAX_PATTERNS = 5000;

/**
 * Append our fields to the COD gateway's form.
 *
 * @param array $fields Gateway form fields.
 * @return array
 */
function codrb_cod_form_fields( $fields ) {
	$fields['codrb_fee_title']     = array(
		'title'       => __( 'COD fee', 'cod-rulebook' ),
		'type'        => 'title',
		'default'     => '',
		/* translators: Brand name of this plugin. */
		'description' => sprintf( __( 'Charged when the customer pays cash on delivery. Managed by %s.', 'cod-rulebook' ), 'COD Rulebook' ),
	);
	$fields['codrb_fee_enabled']   = array(
		'title'             => __( 'Enable COD fee', 'cod-rulebook' ),
		'type'              => 'checkbox',
		'default'           => 'no',
		'sanitize_callback' => 'codrb_sanitize_checkbox',
	);
	$fields['codrb_fee_fixed']     = array(
		'title'             => __( 'Fixed fee', 'cod-rulebook' ),
		'type'              => 'price',
		'description'       => __( 'Flat amount added to COD orders. Leave empty for none.', 'cod-rulebook' ),
		'default'           => '',
		'sanitize_callback' => 'codrb_sanitize_amount',
	);
	$fields['codrb_fee_percent']   = array(
		'title'             => __( 'Percentage fee', 'cod-rulebook' ),
		'type'              => 'decimal',
		'description'       => __( 'Percent of the cart total, e.g. 2 for 2%. Leave empty for none.', 'cod-rulebook' ),
		'default'           => '',
		'sanitize_callback' => 'codrb_sanitize_amount',
	);
	$fields['codrb_fee_min']       = array(
		'title'             => __( 'Minimum fee', 'cod-rulebook' ),
		'type'              => 'price',
		'default'           => '',
		'sanitize_callback' => 'codrb_sanitize_amount',
	);
	$fields['codrb_fee_max']       = array(
		'title'             => __( 'Maximum fee', 'cod-rulebook' ),
		'type'              => 'price',
		'description'       => __( 'The fee is clamped between the minimum and maximum.', 'cod-rulebook' ),
		'default'           => '',
		'sanitize_callback' => 'codrb_sanitize_amount',
	);
	$fields['codrb_fee_label']     = array(
		'title'             => __( 'Fee label', 'cod-rulebook' ),
		'type'              => 'text',
		'default'           => 'Cash on delivery fee',
		'sanitize_callback' => 'codrb_sanitize_label',
	);
	$fields['codrb_fee_taxable']   = array(
		'title'             => __( 'Fee is taxable', 'cod-rulebook' ),
		'type'              => 'checkbox',
		'default'           => 'no',
		'sanitize_callback' => 'codrb_sanitize_checkbox',
	);
	$tax_classes                   = array( '' => __( 'Standard', 'cod-rulebook' ) ) + codrb_tax_class_options();
	$fields['codrb_fee_tax_class'] = array(
		'title'             => __( 'Fee tax class', 'cod-rulebook' ),
		'type'              => 'select',
		'options'           => $tax_classes,
		'default'           => '',
		'sanitize_callback' => 'codrb_sanitize_tax_class',
	);
	// No per-zone or rules boxes here: their stored values are arrays, which
	// the PHP-rendered COD screen cannot show, and saving would wipe them.
	// They live on WooCommerce > COD Rulebook instead (see the link below),
	// and staying out of this field list keeps process_admin_options() from
	// touching them.
	$fields['codrb_rules_title']    = array(
		'title'       => __( 'Hide-COD rules', 'cod-rulebook' ),
		'type'        => 'title',
		'default'     => '',
		'description' => __( 'COD is hidden when these rules match. With no rules, COD is always offered.', 'cod-rulebook' ),
	);
	$fields['codrb_rules_operator'] = array(
		'title'             => __( 'Rules combine with', 'cod-rulebook' ),
		'type'              => 'select',
		'options'           => array(
			'OR'  => __( 'OR — hide when any rule matches', 'cod-rulebook' ),
			'AND' => __( 'AND — hide only when every rule matches', 'cod-rulebook' ),
		),
		'default'           => 'OR',
		'sanitize_callback' => 'codrb_sanitize_operator',
	);
	$fields['codrb_rulebook_link']  = array(
		'title'       => __( 'Fee overrides and hide rules', 'cod-rulebook' ),
		'type'        => 'title',
		'default'     => '',
		'description' => codrb_rulebook_link_html(),
	);
	$fields['codrb_import_title']   = array(
		'title'       => __( 'Import from Smart COD', 'cod-rulebook' ),
		'type'        => 'title',
		'default'     => '',
		'description' => codrb_import_link_html(),
	);
	return $fields;
}

/**
 * Render the import preview link for the settings screen.
 *
 * A link (not a nested form: the settings screen is already one form) into
 * the import handler, which renders its own upload/apply forms.
 *
 * @return string
 */
function codrb_import_link_html() {
	$url = function_exists( 'codrb_import_preview_url' ) ? codrb_import_preview_url() : '';
	if ( '' === $url ) {
		return '';
	}
	$link = '<a class="button button-secondary" href="' . esc_url( $url ) . '">' . esc_html__( 'Preview Smart COD import', 'cod-rulebook' ) . '</a>';
	return '<p>' . esc_html__( 'One click copies the fee and rules a store saved in the free edition of Smart COD, where they are still in the database. Nothing changes until you press Apply on the preview screen.', 'cod-rulebook' ) . '</p><p>' . $link . '</p>';
}

/**
 * Render the link to the Rulebook screen for the COD gateway screen.
 *
 * The per-zone overrides and hide rules are edited there; this screen only
 * links to them so their stored arrays are never rendered or rewritten here.
 *
 * @return string
 */
function codrb_rulebook_link_html() {
	$url = function_exists( 'admin_url' ) ? admin_url( 'admin.php?page=codrb-settings' ) : '';
	if ( '' === $url ) {
		return esc_html__( 'Edit the per-zone fee overrides and hide rules under WooCommerce > COD Rulebook.', 'cod-rulebook' );
	}
	return '<p>' . sprintf(
		/* translators: %s: link to the WooCommerce > COD Rulebook screen. */
		esc_html__( 'Edit the per-zone fee overrides and hide rules under %s.', 'cod-rulebook' ),
		'<a href="' . esc_url( $url ) . '">' . esc_html__( 'WooCommerce > COD Rulebook', 'cod-rulebook' ) . '</a>'
	) . '</p>';
}

/**
 * Cross-field check over the whole sanitized settings array (legacy flow).
 *
 * When min > max both values are restored from storage and an error is
 * reported; every other field saves normally.
 *
 * @param array $settings Sanitized settings about to be stored.
 * @return array
 */
function codrb_cod_sanitized_fields( $settings ) {
	if ( ! is_array( $settings ) ) {
		return $settings;
	}
	$stored = get_option( CODRB_OPTION, array() );
	if ( ! is_array( $stored ) ) {
		$stored = array();
	}
	list( $settings, $error ) = codrb_check_min_max( $settings, $stored );
	if ( null !== $error && class_exists( 'WC_Admin_Settings' ) ) {
		WC_Admin_Settings::add_error( $error );
	}
	return $settings;
}

/**
 * Shared min>max check: restore stored values on violation.
 *
 * A key missing from storage (first save) falls back to '' so the bad
 * pair is never kept.
 *
 * @param array $settings New settings.
 * @param array $stored   Stored container for restoration.
 * @return array{0: array, 1: string|null} Settings + error message or null.
 */
function codrb_check_min_max( $settings, $stored ) {
	$min = isset( $settings['codrb_fee_min'] ) ? $settings['codrb_fee_min'] : '';
	$max = isset( $settings['codrb_fee_max'] ) ? $settings['codrb_fee_max'] : '';
	if ( '' === $min || '' === $max || (float) $min <= (float) $max ) {
		return array( $settings, null );
	}
	if ( array_key_exists( 'codrb_fee_min', $stored ) ) {
		$settings['codrb_fee_min'] = $stored['codrb_fee_min'];
	} else {
		$settings['codrb_fee_min'] = '';
	}
	if ( array_key_exists( 'codrb_fee_max', $stored ) ) {
		$settings['codrb_fee_max'] = $stored['codrb_fee_max'];
	} else {
		$settings['codrb_fee_max'] = '';
	}
	return array( $settings, __( 'COD Rulebook: the minimum fee is above the maximum fee, so both were left unchanged.', 'cod-rulebook' ) );
}

/**
 * Sanitize a checkbox to yes/no.
 *
 * @param mixed $value Posted value ('1' when checked, null when not).
 * @return string
 */
function codrb_sanitize_checkbox( $value ) {
	return $value ? 'yes' : 'no';
}

/**
 * Sanitize a fee amount: empty or a non-negative number.
 *
 * @param mixed $value Posted value.
 * @return string
 * @throws Exception On non-numeric or negative input; the old value is kept.
 */
function codrb_sanitize_amount( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}
	if ( ! is_numeric( $value ) || (float) $value < 0 ) {
		throw new Exception( __( 'COD Rulebook: fee amounts must be empty or a number zero or above.', 'cod-rulebook' ) );
	}
	return $value;
}

/**
 * Sanitize the fee label.
 *
 * @param mixed $value Posted value.
 * @return string
 * @throws Exception On an empty label; the old value is kept.
 */
function codrb_sanitize_label( $value ) {
	$value = sanitize_text_field( (string) $value );
	if ( '' === $value ) {
		throw new Exception( __( 'COD Rulebook: the fee label cannot be empty.', 'cod-rulebook' ) );
	}
	return $value;
}

/**
 * Fee tax class options: slug => display name, without the standard class.
 *
 * WooCommerce names classes with capitals and spaces ("Reduced rate") but
 * taxes fees by slug ("reduced-rate"), so option values must be slugs.
 * Values stored by earlier versions are lowercase names that equal their
 * slug ("books"), and stay valid.
 *
 * @return array
 */
function codrb_tax_class_options() {
	$options = array();
	if ( ! class_exists( 'WC_Tax' ) ) {
		return $options;
	}
	$names = array_values( (array) WC_Tax::get_tax_classes() );
	$slugs = null;
	if ( method_exists( 'WC_Tax', 'get_tax_class_slugs' ) ) {
		$candidate = (array) WC_Tax::get_tax_class_slugs();
		if ( array_values( $candidate ) === $candidate && count( $candidate ) === count( $names ) ) {
			$slugs = array_values( $candidate );
		}
	}
	foreach ( $names as $index => $name ) {
		$name = (string) $name;
		if ( '' === $name ) {
			continue;
		}
		$slug = ( null !== $slugs && isset( $slugs[ $index ] ) && '' !== (string) $slugs[ $index ] )
			? (string) $slugs[ $index ]
			: sanitize_title( $name );
		if ( '' === $slug ) {
			continue;
		}
		$options[ $slug ] = $name;
	}
	return $options;
}

/**
 * Sanitize the fee tax class: standard or a known class slug.
 *
 * @param mixed $value Posted value.
 * @return string
 * @throws Exception On an unknown class; the old value is kept.
 */
function codrb_sanitize_tax_class( $value ) {
	$value = sanitize_title( (string) $value );
	if ( '' === $value ) {
		return '';
	}
	if ( class_exists( 'WC_Tax' ) && ! array_key_exists( $value, codrb_tax_class_options() ) ) {
		throw new Exception( __( 'COD Rulebook: unknown fee tax class.', 'cod-rulebook' ) );
	}
	return $value;
}

/**
 * Sanitize the AND/OR operator.
 *
 * @param mixed $value Posted value.
 * @return string
 * @throws Exception On any other value; the old value is kept.
 */
function codrb_sanitize_operator( $value ) {
	$value = strtoupper( trim( (string) $value ) );
	if ( 'AND' !== $value && 'OR' !== $value ) {
		throw new Exception( __( 'COD Rulebook: the rules operator must be AND or OR.', 'cod-rulebook' ) );
	}
	return $value;
}

/**
 * Sanitize the per-zone fee overrides from their JSON box.
 *
 * Shape: `{ "<zone_id>": { "fixed": "<amount|''>", "percent": "<amount|''>" } }`.
 * Zone 0 ("rest of the world") is valid; other IDs must exist.
 *
 * @param mixed $value Posted JSON string.
 * @return array
 * @throws Exception On malformed data; the old value is kept.
 */
function codrb_sanitize_fee_zones( $value ) {
	if ( is_array( $value ) ) {
		$raw = $value;
	} else {
		$text = trim( (string) $value );
		if ( '' === $text ) {
			return array();
		}
		$raw = json_decode( $text, true );
		if ( ! is_array( $raw ) ) {
			throw new Exception( __( 'COD Rulebook: the per-zone overrides are not valid JSON.', 'cod-rulebook' ) );
		}
	}
	$zones = array();
	foreach ( $raw as $zone_id => $override ) {
		if ( ! ctype_digit( (string) $zone_id ) ) {
			throw new Exception( __( 'COD Rulebook: per-zone override keys must be shipping zone IDs.', 'cod-rulebook' ) );
		}
		$id = (int) $zone_id;
		codrb_assert_zone_exists( $id );
		if ( ! is_array( $override ) ) {
			throw new Exception( __( 'COD Rulebook: each per-zone override needs fixed and percent amounts.', 'cod-rulebook' ) );
		}
		$zones[ $id ] = array(
			'fixed'   => codrb_sanitize_zone_amount( isset( $override['fixed'] ) ? $override['fixed'] : '' ),
			'percent' => codrb_sanitize_zone_amount( isset( $override['percent'] ) ? $override['percent'] : '' ),
		);
	}
	return $zones;
}

/**
 * Sanitize one zone-override amount: empty or a non-negative number.
 *
 * @param mixed $value Raw amount.
 * @return string
 * @throws Exception On invalid input.
 */
function codrb_sanitize_zone_amount( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}
	if ( ! is_numeric( $value ) || (float) $value < 0 ) {
		throw new Exception( __( 'COD Rulebook: per-zone amounts must be empty or a number zero or above.', 'cod-rulebook' ) );
	}
	return $value;
}

/**
 * Reject unknown shipping zone IDs (0 is "rest of the world", always valid).
 *
 * @param int $id Zone ID.
 * @throws Exception On unknown zones when the lookup API exists.
 */
function codrb_assert_zone_exists( $id ) {
	if ( 0 === $id || ! class_exists( 'WC_Shipping_Zones' ) ) {
		return;
	}
	$zone = WC_Shipping_Zones::get_zone( $id );
	if ( ! is_object( $zone ) || ! method_exists( $zone, 'get_id' ) || (int) $zone->get_id() <= 0 ) {
		throw new Exception( __( 'COD Rulebook: unknown shipping zone selected.', 'cod-rulebook' ) );
	}
}

/**
 * Sanitize the hide rules from their JSON box.
 *
 * Empty input means "no rules" (I11: COD always offered). Every rule is
 * validated against its engine shape; IDs must exist; postcode ranges must
 * be numeric with lo <= hi; lists are capped (I21). On any problem the
 * whole field is rejected with a message and the old rules are kept.
 *
 * @param mixed $value Posted JSON string.
 * @return array
 * @throws Exception On malformed data; the old value is kept.
 */
function codrb_sanitize_rules( $value ) {
	if ( is_array( $value ) ) {
		$raw = array_values( $value );
	} else {
		$text = trim( (string) $value );
		if ( '' === $text ) {
			return array();
		}
		$raw = json_decode( $text, true );
		if ( ! is_array( $raw ) ) {
			throw new Exception( __( 'COD Rulebook: the rules are not valid JSON.', 'cod-rulebook' ) );
		}
		$raw = array_values( $raw );
	}
	if ( count( $raw ) > CODRB_MAX_RULES ) {
		throw new Exception( __( 'COD Rulebook: too many rules; the limit is 100.', 'cod-rulebook' ) );
	}
	$rules = array();
	foreach ( $raw as $index => $rule ) {
		$rules[] = codrb_sanitize_rule( $rule, $index );
	}
	return $rules;
}

/**
 * Validate and normalize one rule.
 *
 * @param mixed $rule  Raw rule array.
 * @param int   $index Position in the list, for messages.
 * @return array
 * @throws Exception On any problem.
 */
function codrb_sanitize_rule( $rule, $index ) {
	$label = sprintf(
		/* translators: %d: rule position, starting at 1. */
		__( 'COD Rulebook: rule %d', 'cod-rulebook' ),
		$index + 1
	);
	if ( ! is_array( $rule ) ) {
		throw new Exception( $label . __( ' is malformed.', 'cod-rulebook' ) );
	}
	$type  = isset( $rule['type'] ) ? (string) $rule['type'] : '';
	$clean = array(
		'id'      => codrb_sanitize_rule_id( isset( $rule['id'] ) ? $rule['id'] : '', $index ),
		'type'    => $type,
		'message' => sanitize_text_field( isset( $rule['message'] ) ? (string) $rule['message'] : '' ),
	);
	switch ( $type ) {
		case 'cart_total':
			$clean['condition'] = codrb_sanitize_enum( isset( $rule['condition'] ) ? $rule['condition'] : '', array( 'above', 'below' ), $label );
			$amount             = trim( (string) ( isset( $rule['amount'] ) ? $rule['amount'] : '' ) );
			if ( '' === $amount || ! is_numeric( $amount ) || (float) $amount < 0 ) {
				throw new Exception( $label . __( ' needs a cart total of zero or above.', 'cod-rulebook' ) );
			}
			$clean['amount'] = $amount;
			break;
		case 'products':
		case 'categories':
			$clean['mode'] = codrb_sanitize_enum( isset( $rule['mode'] ) ? $rule['mode'] : '', array( 'any_present', 'none_present' ), $label );
			$clean['ids']  = codrb_sanitize_rule_ids( isset( $rule['ids'] ) ? $rule['ids'] : array(), $type, $label );
			break;
		case 'shipping_zone':
			$clean['mode']     = codrb_sanitize_enum( isset( $rule['mode'] ) ? $rule['mode'] : '', array( 'in', 'not_in' ), $label );
			$clean['zone_ids'] = codrb_sanitize_zone_ids( isset( $rule['zone_ids'] ) ? $rule['zone_ids'] : array(), $label );
			break;
		case 'shipping_method':
			$clean['mode']       = codrb_sanitize_enum( isset( $rule['mode'] ) ? $rule['mode'] : '', array( 'in', 'not_in' ), $label );
			$clean['method_ids'] = codrb_sanitize_tokens( isset( $rule['method_ids'] ) ? $rule['method_ids'] : array(), $label );
			break;
		case 'postcode':
			$clean['mode']     = codrb_sanitize_enum( isset( $rule['mode'] ) ? $rule['mode'] : '', array( 'in', 'not_in' ), $label );
			$clean['patterns'] = codrb_sanitize_patterns( isset( $rule['patterns'] ) ? $rule['patterns'] : array(), $label );
			break;
		case 'country':
			$clean['mode']   = codrb_sanitize_enum( isset( $rule['mode'] ) ? $rule['mode'] : '', array( 'in', 'not_in' ), $label );
			$clean['values'] = codrb_sanitize_country_codes( isset( $rule['values'] ) ? $rule['values'] : array(), $label );
			break;
		case 'state':
		case 'city':
			$clean['mode']   = codrb_sanitize_enum( isset( $rule['mode'] ) ? $rule['mode'] : '', array( 'in', 'not_in' ), $label );
			$clean['values'] = codrb_sanitize_tokens( isset( $rule['values'] ) ? $rule['values'] : array(), $label );
			break;
		case 'user_role':
			$clean['mode'] = codrb_sanitize_enum( isset( $rule['mode'] ) ? $rule['mode'] : '', array( 'in', 'not_in', 'guest', 'logged_in' ), $label );
			if ( 'in' === $clean['mode'] || 'not_in' === $clean['mode'] ) {
				$clean['roles'] = codrb_sanitize_role_slugs( isset( $rule['roles'] ) ? $rule['roles'] : array(), $label );
			} else {
				$clean['roles'] = array();
			}
			break;
		case 'customer_type':
			$clean['kind'] = codrb_sanitize_enum( isset( $rule['kind'] ) ? $rule['kind'] : '', array( 'first_order', 'returning', 'guest' ), $label );
			break;
		case 'virtual':
			$clean['scope'] = codrb_sanitize_enum( isset( $rule['scope'] ) ? $rule['scope'] : '', array( 'contains', 'only' ), $label );
			break;
		default:
			throw new Exception( $label . __( ' has an unknown type.', 'cod-rulebook' ) );
	}
	return $clean;
}

/**
 * Normalize a rule ID, assigning one when missing.
 *
 * @param mixed $id    Raw ID.
 * @param int   $index Position in the list.
 * @return string
 */
function codrb_sanitize_rule_id( $id, $index ) {
	$id = sanitize_key( (string) $id );
	if ( '' === $id ) {
		$id = 'r' . ( $index + 1 );
	}
	return $id;
}

/**
 * Validate one enum field against its allowed values.
 *
 * @param mixed  $value   Raw value.
 * @param array  $allowed Allowed values.
 * @param string $label   Rule label for messages.
 * @return string
 * @throws Exception On any other value.
 */
function codrb_sanitize_enum( $value, $allowed, $label ) {
	$value = (string) $value;
	if ( ! in_array( $value, $allowed, true ) ) {
		throw new Exception( $label . __( ' has an invalid option selected.', 'cod-rulebook' ) );
	}
	return $value;
}

/**
 * Validate product/category ID lists; every ID must exist.
 *
 * @param mixed  $ids   Raw ID list.
 * @param string $kind  'products' or 'categories'.
 * @param string $label Rule label for messages.
 * @return array
 * @throws Exception On empty lists, bad IDs, or unknown IDs.
 */
function codrb_sanitize_rule_ids( $ids, $kind, $label ) {
	if ( ! is_array( $ids ) || empty( $ids ) ) {
		throw new Exception( $label . __( ' needs at least one item selected.', 'cod-rulebook' ) );
	}
	$clean = array();
	foreach ( $ids as $id ) {
		if ( ! ctype_digit( (string) $id ) || (int) $id <= 0 ) {
			throw new Exception( $label . __( ' has an invalid item ID.', 'cod-rulebook' ) );
		}
		$clean[] = (int) $id;
	}
	$clean = array_values( array_unique( $clean ) );
	foreach ( $clean as $id ) {
		$exists = true;
		if ( 'products' === $kind && function_exists( 'wc_get_product' ) ) {
			$exists = (bool) wc_get_product( $id );
		} elseif ( 'categories' === $kind && function_exists( 'get_term' ) ) {
			$term   = get_term( $id, 'product_cat' );
			$exists = ( $term && ! ( $term instanceof WP_Error ) );
		}
		if ( ! $exists ) {
			throw new Exception(
				$label . sprintf(
				/* translators: %d: unknown product or category ID. */
					__( ' refers to item %d, which does not exist.', 'cod-rulebook' ),
					$id
				)
			);
		}
	}
	return $clean;
}

/**
 * Validate shipping zone ID lists; zone 0 is always valid.
 *
 * @param mixed  $ids   Raw zone ID list.
 * @param string $label Rule label for messages.
 * @return array String zone IDs, matching snapshot shape.
 * @throws Exception On empty lists, bad IDs, or unknown zones.
 */
function codrb_sanitize_zone_ids( $ids, $label ) {
	if ( ! is_array( $ids ) || empty( $ids ) ) {
		throw new Exception( $label . __( ' needs at least one shipping zone selected.', 'cod-rulebook' ) );
	}
	$clean = array();
	foreach ( $ids as $id ) {
		if ( ! ctype_digit( (string) $id ) ) {
			throw new Exception( $label . __( ' has an invalid shipping zone.', 'cod-rulebook' ) );
		}
		$id = (int) $id;
		codrb_assert_zone_exists( $id );
		$clean[] = (string) $id;
	}
	return array_values( array_unique( $clean ) );
}

/**
 * Validate non-empty token lists (methods, states, cities).
 *
 * @param mixed  $tokens Raw list.
 * @param string $label  Rule label for messages.
 * @return array
 * @throws Exception On empty lists.
 */
function codrb_sanitize_tokens( $tokens, $label ) {
	if ( ! is_array( $tokens ) ) {
		throw new Exception( $label . __( ' needs at least one value.', 'cod-rulebook' ) );
	}
	$clean = array();
	foreach ( $tokens as $token ) {
		$token = sanitize_text_field( (string) $token );
		if ( '' !== $token ) {
			$clean[] = $token;
		}
	}
	$clean = array_values( array_unique( $clean ) );
	if ( empty( $clean ) ) {
		throw new Exception( $label . __( ' needs at least one value.', 'cod-rulebook' ) );
	}
	return $clean;
}

/**
 * Validate country codes: two letters, normalized to uppercase.
 *
 * @param mixed  $values Raw list.
 * @param string $label  Rule label for messages.
 * @return array
 * @throws Exception On empty lists or malformed codes.
 */
function codrb_sanitize_country_codes( $values, $label ) {
	$tokens = codrb_sanitize_tokens( $values, $label );
	$clean  = array();
	foreach ( $tokens as $token ) {
		if ( 2 !== strlen( $token ) || ! ctype_alpha( $token ) ) {
			throw new Exception(
				$label . sprintf(
				/* translators: %s: malformed country code. */
					__( ' has "%s", which is not a two-letter country code.', 'cod-rulebook' ),
					$token
				)
			);
		}
		$clean[] = strtoupper( $token );
	}
	return array_values( array_unique( $clean ) );
}

/**
 * Validate role slug lists for in/not_in modes.
 *
 * @param mixed  $roles Raw list.
 * @param string $label Rule label for messages.
 * @return array
 * @throws Exception On empty lists.
 */
function codrb_sanitize_role_slugs( $roles, $label ) {
	if ( ! is_array( $roles ) ) {
		throw new Exception( $label . __( ' needs at least one role.', 'cod-rulebook' ) );
	}
	$clean = array();
	foreach ( $roles as $role ) {
		$role = sanitize_key( (string) $role );
		if ( '' !== $role ) {
			$clean[] = $role;
		}
	}
	$clean = array_values( array_unique( $clean ) );
	if ( empty( $clean ) ) {
		throw new Exception( $label . __( ' needs at least one role.', 'cod-rulebook' ) );
	}
	return $clean;
}

/**
 * Validate postcode patterns: exact tokens, wildcards, and numeric ranges.
 *
 * A hyphenated entry that is not a valid `lo-hi` numeric range with lo <= hi
 * (e.g. `abc-def`) is rejected (I20); at runtime such entries would silently
 * match nothing, so the owner hears about them at save instead.
 *
 * @param mixed  $patterns Raw list.
 * @param string $label    Rule label for messages.
 * @return array
 * @throws Exception On empty lists, bad ranges, or over-cap lists.
 */
function codrb_sanitize_patterns( $patterns, $label ) {
	if ( ! is_array( $patterns ) ) {
		throw new Exception( $label . __( ' needs at least one postcode.', 'cod-rulebook' ) );
	}
	$clean = array();
	foreach ( $patterns as $pattern ) {
		$norm = codrb_normalize_token( (string) $pattern );
		if ( '' === $norm ) {
			continue;
		}
		if ( ! preg_match( '/^[\p{L}\p{N} *\-]+$/u', $norm ) ) {
			throw new Exception(
				$label . sprintf(
				/* translators: %s: postcode pattern with unsupported characters. */
					__( ' has "%s", which contains characters not allowed in a postcode.', 'cod-rulebook' ),
					trim( (string) $pattern )
				)
			);
		}
		if ( false !== strpos( $norm, '*' ) ) {
			$clean[] = trim( (string) $pattern );
			continue;
		}
		if ( preg_match( '/^([0-9]+)\s*-\s*([0-9]+)$/', $norm, $m ) ) {
			if ( (int) $m[1] > (int) $m[2] ) {
				throw new Exception(
					$label . sprintf(
					/* translators: %s: reversed postcode range. */
						__( ' has the reversed range "%s".', 'cod-rulebook' ),
						trim( (string) $pattern )
					)
				);
			}
			$clean[] = trim( (string) $pattern );
			continue;
		}
		if ( false !== strpos( $norm, '-' ) ) {
			throw new Exception(
				$label . sprintf(
				/* translators: %s: malformed postcode range. */
					__( ' has "%s", which is not a valid range like 302001-302020.', 'cod-rulebook' ),
					trim( (string) $pattern )
				)
			);
		}
		$clean[] = trim( (string) $pattern );
	}
	$clean = array_values( array_unique( $clean ) );
	if ( empty( $clean ) ) {
		throw new Exception( $label . __( ' needs at least one postcode.', 'cod-rulebook' ) );
	}
	if ( count( $clean ) > CODRB_MAX_PATTERNS ) {
		throw new Exception( __( 'COD Rulebook: a postcode rule holds at most 5000 entries.', 'cod-rulebook' ) );
	}
	return $clean;
}

/**
 * Enqueue the rule-builder assets on our screen and the bridge notice on the COD screen.
 *
 * The builders run only where the JSON boxes live (WooCommerce > COD
 * Rulebook); the COD screen keeps just the bridge notice linking there.
 *
 * @param string $hook Current admin hook suffix (unused; hook signature).
 */
function codrb_admin_assets( $hook ) {
	unset( $hook ); // Hook signature requires the parameter.
	if ( ! function_exists( 'get_current_screen' ) ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen ) {
		return;
	}
	$names = null;
	if ( 'woocommerce_page_codrb-settings' === $screen->id ) {
		$names = array(
			'rulesField' => 'codrb_rules',
			'zonesField' => 'codrb_fee_zones',
		);
	} elseif ( 'woocommerce_page_wc-settings' === $screen->id ) {
		// Reading which settings section is shown; no state changes here.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display gate only.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display gate only.
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		if ( 'checkout' !== $tab || 'cod' !== $section ) {
			return;
		}
		wp_enqueue_script(
			'codrb-admin-bridge',
			plugins_url( 'assets/js/admin-bridge.js', CODRB_FILE ),
			array(),
			CODRB_VERSION,
			true
		);
		wp_localize_script(
			'codrb-admin-bridge',
			'codrbBridge',
			array(
				'text' => __( 'COD Rulebook is active.', 'cod-rulebook' ),
				'link' => __( 'Manage the COD fee and hide rules', 'cod-rulebook' ),
				'url'  => admin_url( 'admin.php?page=codrb-settings' ),
			)
		);
		return;
	}
	if ( null === $names ) {
		return;
	}
	wp_enqueue_script(
		'codrb-admin-rules',
		plugins_url( 'assets/js/admin-rules.js', CODRB_FILE ),
		array(),
		CODRB_VERSION,
		true
	);
	wp_localize_script(
		'codrb-admin-rules',
		'codrbAdmin',
		array(
			'rulesField' => $names['rulesField'],
			'zonesField' => $names['zonesField'],
			'zones'      => codrb_admin_zone_list(),
		)
	);
	wp_enqueue_style(
		'codrb-admin',
		plugins_url( 'assets/css/admin.css', CODRB_FILE ),
		array(),
		CODRB_VERSION
	);
}

/**
 * Shipping zone id => name map for the admin builders.
 *
 * @return array
 */
function codrb_admin_zone_list() {
	$zones = array( '0' => __( 'Rest of the world', 'cod-rulebook' ) );
	if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
		return $zones;
	}
	foreach ( (array) WC_Shipping_Zones::get_zones() as $data ) {
		if ( isset( $data['zone_id'], $data['zone_name'] ) ) {
			$zones[ (string) (int) $data['zone_id'] ] = (string) $data['zone_name'];
		}
	}
	return $zones;
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
