<?php
/**
 * Snapshot helpers — pure array operations shared by every evaluation surface.
 *
 * The snapshot is the engine's entire input besides settings. Cart/checkout
 * surfaces build it from WC_Cart (Phase 2 glue); order-pay builds it from
 * WC_Order. The pre-fee total is composed ONLY from fee-excluded parts —
 * never from `get_total()`, which is stale and possibly fee-inclusive while
 * `woocommerce_cart_calculate_fees` runs.
 *
 * @package Cod_Rulebook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Compose the pre-fee total from fee-excluded parts.
 *
 * Fee-exclusion re-confirmed against installed Woo source (see glue comment).
 *
 * @param float $contents_total Cart contents total (excludes fees).
 * @param float $shipping_total Shipping total (excludes fees).
 * @param float $contents_tax   Cart contents tax (excludes fees).
 * @param float $shipping_tax   Shipping tax (excludes fees).
 * @return float
 */
function codrb_prefee_total( $contents_total, $shipping_total, $contents_tax, $shipping_tax ) {
	return (float) $contents_total + (float) $shipping_total + (float) $contents_tax + (float) $shipping_tax;
}

/**
 * Empty snapshot: every field defined so missing inputs are explicit (I19).
 *
 * @return array
 */
function codrb_default_snapshot() {
	return array(
		'prefee_total'        => 0.0,
		'currency_decimals'   => 2,
		'lines'               => array(),
		'shipping_zone_id'    => null,
		'shipping_method_ids' => array(),
		'postcode'            => '',
		'country'             => '',
		'state'               => '',
		'city'                => '',
		'is_logged_in'        => false,
		'roles'               => array(),
		'order_count'         => 0,
		'guest_order_count'   => 0,
		'history_unknown'     => false,
		'email'               => '',
		'cod_chosen'          => false,
		'is_order_pay'        => false,
	);
}
