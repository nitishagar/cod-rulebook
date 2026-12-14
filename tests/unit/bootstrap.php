<?php
/**
 * PHPUnit bootstrap: controllable WP/Woo stub surface for unit tests.
 */

define( 'ABSPATH', '/tmp/codrb-test/' );

$GLOBALS['codrb_test_options'] = array();
$GLOBALS['codrb_test_env']     = codrb_test_default_env();
$GLOBALS['codrb_test_hooks']   = array(
	'action' => array(),
	'filter' => array(),
);

/**
 * Default stub environment. Tests override keys per case.
 */
function codrb_test_default_env() {
	return array(
		'is_admin'          => false,
		'woo_active'        => true,
		'cart'              => null,
		'session'           => null,
		'customer'          => null,
		'is_order_pay'      => false,
		'pay_order'         => null,
		'logged_in'         => false,
		'user_id'           => 0,
		'roles'             => array(),
		'order_count'       => 0,
		'guest_total'       => 0,
		'orders_calls'      => 0,
		'price_decimals'    => 2,
		'zone_id'           => null,
		'zone_by_instance'  => array(),
	);
}

function codrb_test_reset_env() {
	$GLOBALS['codrb_test_env']     = codrb_test_default_env();
	$GLOBALS['codrb_test_options'] = array();
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $callback ) {
		$GLOBALS['codrb_test_hooks']['action'][ $hook ][] = $callback;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook, $callback ) {
		$GLOBALS['codrb_test_hooks']['filter'][ $hook ][] = $callback;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $key, $fallback = false ) {
		return array_key_exists( $key, $GLOBALS['codrb_test_options'] ) ? $GLOBALS['codrb_test_options'][ $key ] : $fallback;
	}
}

if ( ! function_exists( 'WC' ) ) {
	function WC() {
		if ( empty( $GLOBALS['codrb_test_env']['woo_active'] ) ) {
			return null;
		}
		$wc           = new stdClass();
		$wc->cart     = $GLOBALS['codrb_test_env']['cart'];
		$wc->session  = $GLOBALS['codrb_test_env']['session'];
		$wc->customer = $GLOBALS['codrb_test_env']['customer'];
		return $wc;
	}
}

if ( ! function_exists( 'is_admin' ) ) {
	function is_admin() {
		return ! empty( $GLOBALS['codrb_test_env']['is_admin'] );
	}
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
	function is_user_logged_in() {
		return ! empty( $GLOBALS['codrb_test_env']['logged_in'] );
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		return (int) $GLOBALS['codrb_test_env']['user_id'];
	}
}

if ( ! function_exists( 'wp_get_current_user' ) ) {
	function wp_get_current_user() {
		$user        = new stdClass();
		$user->roles = $GLOBALS['codrb_test_env']['roles'];
		return $user;
	}
}

if ( ! function_exists( 'is_checkout_pay_page' ) ) {
	function is_checkout_pay_page() {
		return ! empty( $GLOBALS['codrb_test_env']['is_order_pay'] );
	}
}

if ( ! function_exists( 'get_query_var' ) ) {
	function get_query_var( $key ) {
		if ( 'order-pay' === $key && $GLOBALS['codrb_test_env']['pay_order'] ) {
			return $GLOBALS['codrb_test_env']['pay_order']->get_id();
		}
		return '';
	}
}

if ( ! function_exists( 'absint' ) ) {
	function absint( $value ) {
		return abs( (int) $value );
	}
}

if ( ! function_exists( 'wc_get_order' ) ) {
	function wc_get_order( $order_id ) {
		$order = $GLOBALS['codrb_test_env']['pay_order'];
		return ( $order && (int) $order_id === (int) $order->get_id() ) ? $order : false;
	}
}

if ( ! function_exists( 'wc_get_customer_order_count' ) ) {
	function wc_get_customer_order_count( $user_id ) {
		$value = $GLOBALS['codrb_test_env']['order_count'];
		if ( 'throw' === $value ) {
			throw new Exception( 'stub order-count failure' );
		}
		return (int) $value;
	}
}

if ( ! function_exists( 'wc_get_orders' ) ) {
	function wc_get_orders( $args ) {
		$GLOBALS['codrb_test_env']['orders_calls']++;
		$value = $GLOBALS['codrb_test_env']['guest_total'];
		if ( 'throw' === $value ) {
			throw new Exception( 'stub orders failure' );
		}
		$result        = new stdClass();
		$result->total = (int) $value;
		return $result;
	}
}

if ( ! function_exists( 'wc_get_price_decimals' ) ) {
	function wc_get_price_decimals() {
		return (int) $GLOBALS['codrb_test_env']['price_decimals'];
	}
}

if ( ! function_exists( 'wc_get_order_notes' ) ) {
	function wc_get_order_notes( $args ) {
		return Codrb_Fake_Order::search_notes(
			isset( $args['order_id'] ) ? (int) $args['order_id'] : 0,
			isset( $args['search'] ) ? (string) $args['search'] : ''
		);
	}
}

if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
	class WC_Shipping_Zones {
		public static function get_zone_matching_package( $package ) {
			$id = $GLOBALS['codrb_test_env']['zone_id'];
			if ( null === $id ) {
				return null;
			}
			return new Codrb_Fake_Zone( $id );
		}

		public static function get_zone_by( $by, $id ) {
			$map = $GLOBALS['codrb_test_env']['zone_by_instance'];
			if ( 'instance_id' !== $by || ! isset( $map[ (int) $id ] ) ) {
				return null;
			}
			return new Codrb_Fake_Zone( $map[ (int) $id ] );
		}
	}
}

$codrb_root = dirname( dirname( __DIR__ ) );
require_once $codrb_root . '/includes/settings-schema.php';
require_once $codrb_root . '/includes/snapshot.php';
require_once $codrb_root . '/includes/matcher.php';
require_once $codrb_root . '/includes/money.php';
require_once $codrb_root . '/includes/engine.php';
require_once $codrb_root . '/includes/hooks.php';
require_once $codrb_root . '/includes/notes.php';
require_once $codrb_root . '/includes/triggers.php';
require_once $codrb_root . '/tests/unit/Fakes.php';
