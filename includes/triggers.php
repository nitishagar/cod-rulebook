<?php
/**
 * Checkout triggers — client nudges that ask the server to recalculate.
 *
 * Neither trigger carries rule logic; the server decides every fee and hide.
 * Blocks needs a trigger because method switches send no request at all;
 * classic needs one because method switches do not refresh the review.
 *
 * @package Cod_Rulebook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enqueue the Blocks recalc trigger when the Checkout block is present.
 */
function codrb_enqueue_blocks_assets() {
	if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
		return;
	}
	if ( ! has_block( 'woocommerce/checkout' ) ) {
		return;
	}
	$asset_file = CODRB_DIR . '/blocks/build/index.asset.php';
	$asset      = file_exists( $asset_file ) ? require $asset_file : array();
	$deps       = isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? $asset['dependencies'] : array( 'wp-api-fetch', 'wp-data' );
	$version    = isset( $asset['version'] ) ? $asset['version'] : CODRB_VERSION;
	wp_enqueue_script(
		'codrb-blocks-recalc',
		plugins_url( 'blocks/build/index.js', CODRB_FILE ),
		$deps,
		$version,
		true
	);
}

/**
 * Enqueue the classic recalc trigger on shortcode checkouts (never order-pay).
 */
function codrb_enqueue_classic_assets() {
	if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
		return;
	}
	if ( function_exists( 'is_checkout_pay_page' ) && is_checkout_pay_page() ) {
		return;
	}
	if ( has_block( 'woocommerce/checkout' ) ) {
		return;
	}
	wp_enqueue_script(
		'codrb-classic-recalc',
		plugins_url( 'assets/js/classic-recalc.js', CODRB_FILE ),
		array( 'jquery' ),
		CODRB_VERSION,
		true
	);
}

add_action( 'wp_enqueue_scripts', 'codrb_enqueue_blocks_assets' );
add_action( 'wp_enqueue_scripts', 'codrb_enqueue_classic_assets' );
