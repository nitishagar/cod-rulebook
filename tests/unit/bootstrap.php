<?php
/**
 * PHPUnit bootstrap: stub the WordPress surface the includes expect.
 */

define( 'ABSPATH', '/tmp/codrb-test/' );

if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}

if ( ! function_exists( 'get_option' ) ) {
	$GLOBALS['codrb_test_options'] = array();
	function get_option( $key, $fallback = false ) {
		return array_key_exists( $key, $GLOBALS['codrb_test_options'] ) ? $GLOBALS['codrb_test_options'][ $key ] : $fallback;
	}
}

$codrb_root = dirname( dirname( __DIR__ ) );
require_once $codrb_root . '/includes/settings-schema.php';
require_once $codrb_root . '/includes/snapshot.php';
require_once $codrb_root . '/includes/matcher.php';
require_once $codrb_root . '/includes/money.php';
require_once $codrb_root . '/includes/engine.php';
