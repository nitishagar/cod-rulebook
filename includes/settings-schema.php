<?php
/**
 * Settings contract — the single source of truth for option keys, schema, and defaults.
 *
 * Owned by Phase 1. Phase 2 glue, Phase 3 seed script, and Phase 4 UI all read
 * this contract; no phase invents keys. Container option is WooCommerce's own
 * `woocommerce_cod_settings` (single native save flow); every key we own is
 * prefixed `codrb_`.
 *
 * @package Cod_Rulebook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Container option holding our settings alongside Woo's COD gateway settings.
 */
const CODRB_OPTION = 'woocommerce_cod_settings';

/**
 * Schema version marker. Bumped when the shape changes.
 */
const CODRB_SCHEMA_VERSION = 1;

/**
 * Full default settings. Every `codrb_*` key the plugin reads is listed here.
 *
 * Rule shape (each entry of `codrb_rules`):
 *   id, type, message + type fields:
 *   - cart_total:      condition (above|below), amount
 *   - products:        mode (any_present|none_present), ids[]
 *   - categories:      mode (any_present|none_present), ids[]
 *   - shipping_zone:   mode (in|not_in), zone_ids[]
 *   - shipping_method: mode (in|not_in), method_ids[]
 *   - postcode:        mode (in|not_in), patterns[] (exact, ranges A-B, wildcards *)
 *   - country/state/city: mode (in|not_in), values[]
 *   - user_role:       mode (in|not_in|guest|logged_in), roles[]
 *   - customer_type:   kind (first_order|returning|guest)
 *   - virtual:         scope (contains|only)
 *
 * @return array
 */
function codrb_default_settings() {
	return array(
		'codrb_schema_version' => CODRB_SCHEMA_VERSION,
		'codrb_fee_enabled'    => 'no',
		'codrb_fee_fixed'      => '',
		'codrb_fee_percent'    => '',
		'codrb_fee_min'        => '',
		'codrb_fee_max'        => '',
		'codrb_fee_label'      => 'Cash on delivery fee',
		'codrb_fee_taxable'    => 'no',
		'codrb_fee_tax_class'  => '',
		'codrb_fee_zones'      => array(),
		'codrb_rules_operator' => 'OR',
		'codrb_rules'          => array(),
	);
}

/**
 * Read settings: stored container values merged over defaults.
 *
 * Unknown stored keys are ignored; missing keys fall back to defaults, so an
 * older stored shape always yields a complete, evaluable array.
 *
 * @return array
 */
function codrb_get_settings() {
	$defaults = codrb_default_settings();
	$stored   = get_option( CODRB_OPTION, array() );
	if ( ! is_array( $stored ) ) {
		return $defaults;
	}
	$settings = $defaults;
	foreach ( $defaults as $key => $default ) {
		if ( array_key_exists( $key, $stored ) ) {
			$settings[ $key ] = $stored[ $key ];
		}
	}
	if ( ! is_array( $settings['codrb_rules'] ) ) {
		$settings['codrb_rules'] = array();
	}
	if ( ! is_array( $settings['codrb_fee_zones'] ) ) {
		$settings['codrb_fee_zones'] = array();
	}
	if ( 'AND' !== $settings['codrb_rules_operator'] ) {
		$settings['codrb_rules_operator'] = 'OR';
	}
	return $settings;
}
