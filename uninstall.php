<?php
/**
 * Uninstall cleanup for COD Rulebook.
 *
 * Removes only this plugin's `codrb_*` keys from WooCommerce's shared
 * `woocommerce_cod_settings` container. Other gateway settings and all other
 * options are left untouched; short-lived import preview transients expire
 * naturally after ten minutes.
 *
 * @package Cod_Rulebook
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove COD Rulebook keys from the shared COD gateway settings container.
 */
function codrb_uninstall_cleanup() {
	$option   = 'woocommerce_cod_settings';
	$settings = get_option( $option, null );
	if ( ! is_array( $settings ) ) {
		return;
	}
	$kept = array();
	foreach ( $settings as $key => $value ) {
		if ( 0 !== strpos( (string) $key, 'codrb_' ) ) {
			$kept[ $key ] = $value;
		}
	}
	if ( count( $kept ) !== count( $settings ) ) {
		update_option( $option, $kept );
	}
}

if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_sites' ) ) {
	$codrb_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $codrb_site_ids as $codrb_site_id ) {
		switch_to_blog( (int) $codrb_site_id );
		codrb_uninstall_cleanup();
		restore_current_blog();
	}
} else {
	codrb_uninstall_cleanup();
}
