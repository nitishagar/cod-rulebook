<?php
/**
 * PHPUnit bootstrap: controllable WP/Woo stub surface for unit tests.
 */

define( 'ABSPATH', '/tmp/codrb-test/' );

$GLOBALS['codrb_test_options'] = array();
$GLOBALS['codrb_test_options_read'] = array();
$GLOBALS['codrb_test_transients'] = array();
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
		'orders_last_args'  => array(),
		'price_decimals'    => 2,
		'zone_id'           => null,
		'zone_by_instance'  => array(),
		'products'          => array(),
		'terms'             => array(),
		'zones'             => array(),
		'tax_classes'       => array(),
	);
}

function codrb_test_reset_env() {
	$GLOBALS['codrb_test_env']        = codrb_test_default_env();
	$GLOBALS['codrb_test_options']      = array();
	$GLOBALS['codrb_test_options_read'] = array();
	$GLOBALS['codrb_test_transients']   = array();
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
		$GLOBALS['codrb_test_options_read'][] = $key;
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
		$GLOBALS['codrb_test_env']['orders_last_args'] = $args;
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

		public static function get_zone( $id ) {
			$map = $GLOBALS['codrb_test_env']['zones'];
			if ( ! isset( $map[ (int) $id ] ) ) {
				return null;
			}
			return new Codrb_Fake_Zone( (int) $id );
		}
	}
}

if ( ! class_exists( 'WC_Tax' ) ) {
	class WC_Tax {
		public static function get_tax_classes() {
			return $GLOBALS['codrb_test_env']['tax_classes'];
		}
	}
}

if ( ! class_exists( 'WC_Admin_Settings' ) ) {
	class WC_Admin_Settings {
		public static $errors = array();

		public static function add_error( $text ) {
			self::$errors[] = $text;
		}

		public static function reset_errors() {
			self::$errors = array();
		}
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( $key, $value ) {
		$GLOBALS['codrb_test_options'][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $key, $value, $expiration = 0 ) {
		$GLOBALS['codrb_test_transients'][ $key ] = array(
			'value'      => $value,
			'expiration' => (int) $expiration,
		);
		return true;
	}
}

if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $key ) {
		return isset( $GLOBALS['codrb_test_transients'][ $key ] ) ? $GLOBALS['codrb_test_transients'][ $key ]['value'] : false;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( $key ) {
		unset( $GLOBALS['codrb_test_transients'][ $key ] );
		return true;
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $options = 0, $depth = 512 ) {
		return json_encode( $data, $options, $depth );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $value ) {
		$value = (string) $value;
		$value = preg_replace( '/<[^>]*>/', '', $value );
		$value = trim( (string) $value );
		return preg_replace( '/[\r\n\t ]+/', ' ', (string) $value );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $value ) {
		$value = strtolower( (string) $value );
		return preg_replace( '/[^a-z0-9_\-]/', '', $value );
	}
}

if ( ! function_exists( 'sanitize_title' ) ) {
	function sanitize_title( $title ) {
		$title = strtolower( (string) $title );
		$title = str_replace( array( ' ', '_' ), '-', $title );
		$title = preg_replace( '/[^a-z0-9\-]/', '', (string) $title );
		return trim( (string) $title, '-' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return (string) $url;
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return (string) $text;
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return (string) $text;
	}
}

if ( ! function_exists( 'selected' ) ) {
	function selected( $selected, $current, $echo = true ) {
		$result = (string) $selected === (string) $current ? ' selected="selected"' : '';
		if ( $echo ) {
			echo $result;
		}
		return $result;
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return $value;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = null ) {
		return $text;
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability ) {
		return true;
	}
}

if ( ! function_exists( 'check_admin_referer' ) ) {
	function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) {
		return 1;
	}
}

if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( $nonce, $action = -1 ) {
		return 1;
	}
}

if ( ! class_exists( 'Codrb_Test_Redirect' ) ) {
	class Codrb_Test_Redirect extends Exception {
		public $url;
		public function __construct( $url ) {
			$this->url = $url;
			parent::__construct( 'redirect' );
		}
	}
}

if ( ! function_exists( 'wp_safe_redirect' ) ) {
	function wp_safe_redirect( $url ) {
		throw new Codrb_Test_Redirect( $url );
	}
}

if ( ! function_exists( 'wp_die' ) ) {
	function wp_die( $message = '' ) {
		throw new Exception( (string) $message );
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) {
		return 'http://example.test/wp-admin/' . ltrim( (string) $path, '/' );
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $args, $url = '' ) {
		$parts = array();
		foreach ( (array) $args as $key => $value ) {
			$parts[] = rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $value );
		}
		return $url . ( false === strpos( (string) $url, '?' ) ? '?' : '&' ) . implode( '&', $parts );
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = null ) {
		return $text;
	}
}

if ( ! function_exists( 'current_time' ) ) {
	function current_time( $type ) {
		return 'mysql' === $type ? gmdate( 'Y-m-d H:i:s' ) : time();
	}
}

if ( ! function_exists( 'esc_sql' ) ) {
	function esc_sql( $value ) {
		return is_array( $value ) ? array_map( 'esc_sql', $value ) : str_replace( "'", "\\'", (string) $value );
	}
}

if ( ! function_exists( 'get_term' ) ) {
	function get_term( $id, $taxonomy = '' ) {
		$map = $GLOBALS['codrb_test_env']['terms'];
		if ( ! isset( $map[ (int) $id ] ) ) {
			return null;
		}
		$term             = new stdClass();
		$term->term_id    = (int) $id;
		$term->taxonomy   = $taxonomy;
		return $term;
	}
}

if ( ! function_exists( 'wc_get_product' ) ) {
	function wc_get_product( $id ) {
		$map = $GLOBALS['codrb_test_env']['products'];
		if ( ! isset( $map[ (int) $id ] ) ) {
			return false;
		}
		$product     = new stdClass();
		$product->id = (int) $id;
		return $product;
	}
}

if ( ! class_exists( 'Codrb_Fake_Wpdb' ) ) {
	class Codrb_Fake_Wpdb {
		public $options = 'wp_options';

		public function esc_like( $text ) {
			return addcslashes( (string) $text, '%_' );
		}

		public function prepare( $query ) {
			$args = func_get_args();
			array_shift( $args );
			if ( isset( $args[0] ) && is_array( $args[0] ) ) {
				$args = $args[0];
			}
			$i = 0;
			return preg_replace_callback(
				'/%[sd]/',
				function () use ( &$args, &$i ) {
					$arg = isset( $args[ $i ] ) ? $args[ $i ] : '';
					$i++;
					if ( is_int( $arg ) ) {
						return (string) (int) $arg;
					}
					return "'" . str_replace( "'", "\\'", (string) $arg ) . "'";
				},
				$query
			);
		}

		public function get_col( $query ) {
			preg_match_all( "/LIKE\\s+'%([^%]*)%'/i", (string) $query, $m );
			$frags = array_map( 'strtolower', $m[1] );
			$out   = array();
			foreach ( array_keys( $GLOBALS['codrb_test_options'] ) as $name ) {
				foreach ( $frags as $fragment ) {
					if ( '' !== $fragment && false !== strpos( strtolower( (string) $name ), $fragment ) ) {
						$out[] = $name;
						break;
					}
				}
			}
			return $out;
		}
	}
}
$GLOBALS['wpdb'] = new Codrb_Fake_Wpdb();

$codrb_root = dirname( dirname( __DIR__ ) );
require_once $codrb_root . '/includes/settings-schema.php';
require_once $codrb_root . '/includes/snapshot.php';
require_once $codrb_root . '/includes/matcher.php';
require_once $codrb_root . '/includes/money.php';
require_once $codrb_root . '/includes/engine.php';
require_once $codrb_root . '/includes/hooks.php';
require_once $codrb_root . '/includes/notes.php';
require_once $codrb_root . '/includes/triggers.php';
require_once $codrb_root . '/includes/settings.php';
require_once $codrb_root . '/includes/import.php';
require_once $codrb_root . '/includes/admin-screen.php';
require_once $codrb_root . '/tests/unit/Fakes.php';
