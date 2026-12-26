<?php
/**
 * Hook glue — thin Woo entry points around the pure engine.
 *
 * Fee on `woocommerce_cart_calculate_fees`, hiding on
 * `woocommerce_available_payment_gateways`, both through the shared
 * `codrb_can_evaluate()` guard. Snapshots are built from the cart on
 * cart/checkout surfaces and from the order on order-pay.
 *
 * Fee-exclusion of the four pre-fee getters re-confirmed against Woo trunk:
 * `WC_Cart_Totals::calculate()` pushes contents/shipping totals + taxes
 * before the fee hook fires (`class-wc-cart-totals.php`, fee hook via
 * `WC_Cart::calculate_fees()` → `woocommerce_cart_calculate_fees`);
 * `get_total()` is stale inside the hook and is never used here.
 *
 * @package Cod_Rulebook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Order fee item meta marking our own fee lines.
 *
 * The leading underscore keeps it off the order screen, like other
 * internal item meta. The pay-page snapshot reads it so a later label
 * rename cannot turn our old fee into goods.
 */
const CODRB_FEE_META = '_codrb_fee';

/**
 * Shared entry guard: true when evaluation is safe and meaningful.
 *
 * Inert without Woo, in admin-save contexts (so manual-order screens keep
 * COD selectable), and when neither a cart+session nor an order-pay order
 * is available.
 *
 * @return bool
 */
function codrb_can_evaluate() {
	if ( ! function_exists( 'WC' ) || ! WC() ) {
		return false;
	}
	if ( function_exists( 'is_admin' ) && is_admin() && ! defined( 'DOING_AJAX' ) ) {
		return false;
	}
	if ( codrb_is_order_pay() ) {
		return null !== codrb_pay_order();
	}
	$wc = WC();
	return isset( $wc->cart, $wc->session ) && is_object( $wc->cart ) && is_object( $wc->session );
}

/**
 * Whether the current page is pay-for-order.
 *
 * @return bool
 */
function codrb_is_order_pay() {
	return function_exists( 'is_checkout_pay_page' ) && is_checkout_pay_page();
}

/**
 * The order being paid on an order-pay page, or null.
 *
 * @return object|null Order object or null.
 */
function codrb_pay_order() {
	$order_id = function_exists( 'get_query_var' ) ? absint( get_query_var( 'order-pay' ) ) : 0;
	if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
		return null;
	}
	$order = wc_get_order( $order_id );
	return $order ? $order : null;
}

/**
 * Resolve the customer-chosen payment method id.
 *
 * The core `chosen_payment_method` session key is empty on every Store API
 * totals calculation in Woo 11 (verified by probe), so on REST requests we
 * additionally accept the method from the checkout request body, mirror it
 * into our own session key, and fall back to the mirror when the core key
 * is empty. Whenever the core key is present it wins and re-syncs the
 * mirror, so the fallback can never go stale against it.
 *
 * @return string Method id or ''.
 */
function codrb_chosen_method() {
	$session = WC()->session;
	$core    = is_object( $session ) ? $session->get( 'chosen_payment_method' ) : null;
	if ( is_string( $core ) && '' !== $core ) {
		if ( is_object( $session ) && method_exists( $session, 'set' ) ) {
			$session->set( 'codrb_chosen_method', $core );
		}
		return $core;
	}
	$from_body = codrb_store_api_body_method();
	if ( '' !== $from_body ) {
		if ( is_object( $session ) && method_exists( $session, 'set' ) ) {
			$session->set( 'codrb_chosen_method', $from_body );
		}
		return $from_body;
	}
	$mirror = is_object( $session ) ? $session->get( 'codrb_chosen_method' ) : null;
	return is_string( $mirror ) ? $mirror : '';
}

/**
 * Read the payment method from the current Store API request body (once).
 *
 * Only the Store API checkout route sends `payment_method`; cart bodies do
 * not, so this never misfires on add-item/coupon requests.
 *
 * @return string Method id or ''.
 */
function codrb_store_api_body_method() {
	static $cached = null;
	if ( null !== $cached ) {
		return $cached;
	}
	$cached = '';
	if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
		return $cached;
	}
	$raw = file_get_contents( 'php://input' );
	if ( ! is_string( $raw ) || '' === $raw ) {
		return $cached;
	}
	$cached = codrb_method_from_body( $raw );
	return $cached;
}

/**
 * Parse and validate a payment method id from a raw JSON body (pure).
 *
 * @param string $raw_body Raw request body.
 * @return string Method id or ''.
 */
function codrb_method_from_body( $raw_body ) {
	$decoded = json_decode( $raw_body, true );
	if ( ! is_array( $decoded ) || ! isset( $decoded['payment_method'] ) || ! is_string( $decoded['payment_method'] ) ) {
		return '';
	}
	$method = $decoded['payment_method'];
	if ( strlen( $method ) > 64 || 1 !== preg_match( '/^[a-z0-9_-]+$/i', $method ) ) {
		return '';
	}
	return $method;
}

/**
 * Fee callback for `woocommerce_cart_calculate_fees`.
 *
 * Inert on order-pay (I3: pay pages add zero fee lines). Otherwise adds one
 * fee line exactly when COD is chosen and no hide rule matches (I1).
 *
 * @param object $cart WC_Cart.
 */
function codrb_apply_fee( $cart ) {
	if ( codrb_is_order_pay() ) {
		return;
	}
	if ( ! codrb_can_evaluate() ) {
		return;
	}
	$chosen = codrb_chosen_method();
	if ( 'cod' !== $chosen ) {
		return;
	}
	$settings               = codrb_get_settings();
	$snapshot               = codrb_snapshot_from_cart( $cart );
	$snapshot['cod_chosen'] = true;
	$result                 = codrb_evaluate( $snapshot, $settings );
	if ( $result['hide'] || null === $result['fee'] ) {
		return;
	}
	$cart->add_fee(
		$result['fee']['label'],
		$result['fee']['amount'],
		$result['fee']['taxable'],
		$result['fee']['tax_class']
	);
}

/**
 * Gateway filter for `woocommerce_available_payment_gateways`.
 *
 * Removes only `cod` when a hide rule matches (I2). Runs on cart, checkout,
 * and order-pay (order snapshot branch).
 *
 * @param mixed $gateways Available gateways.
 * @return mixed
 */
function codrb_filter_gateways( $gateways ) {
	if ( ! is_array( $gateways ) || ! isset( $gateways['cod'] ) ) {
		return $gateways;
	}
	if ( ! codrb_can_evaluate() ) {
		return $gateways;
	}
	if ( codrb_is_order_pay() ) {
		$order = codrb_pay_order();
		if ( null === $order ) {
			return $gateways;
		}
		$snapshot = codrb_snapshot_from_order( $order, (string) codrb_get_settings()['codrb_fee_label'] );
	} else {
		$snapshot = codrb_snapshot_from_cart( WC()->cart );
	}
	$result = codrb_evaluate( $snapshot, codrb_get_settings() );
	if ( $result['hide'] ) {
		unset( $gateways['cod'] );
	}
	return $gateways;
}

/**
 * Build a snapshot from the cart.
 *
 * @param object $cart WC_Cart.
 * @return array
 */
function codrb_snapshot_from_cart( $cart ) {
	$snapshot                      = codrb_default_snapshot();
	$snapshot['prefee_total']      = codrb_prefee_total(
		$cart->get_cart_contents_total(),
		$cart->get_shipping_total(),
		$cart->get_cart_contents_tax(),
		$cart->get_shipping_tax()
	);
	$snapshot['currency_decimals'] = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
	$snapshot['lines']             = codrb_cart_lines( $cart );

	$chosen_methods = WC()->session->get( 'chosen_shipping_methods' );
	if ( is_array( $chosen_methods ) ) {
		$snapshot['shipping_method_ids'] = array_values( $chosen_methods );
	}
	$snapshot['shipping_zone_id'] = codrb_cart_zone_id( $cart );

	$customer = WC()->customer;
	if ( is_object( $customer ) ) {
		$snapshot['postcode'] = $customer->get_shipping_postcode() ? $customer->get_shipping_postcode() : $customer->get_billing_postcode();
		$snapshot['country']  = $customer->get_shipping_country() ? $customer->get_shipping_country() : $customer->get_billing_country();
		$snapshot['state']    = $customer->get_shipping_state() ? $customer->get_shipping_state() : $customer->get_billing_state();
		$snapshot['city']     = $customer->get_shipping_city() ? $customer->get_shipping_city() : $customer->get_billing_city();
		$snapshot['email']    = $customer->get_billing_email() ? $customer->get_billing_email() : '';
	}

	$snapshot['is_logged_in'] = function_exists( 'is_user_logged_in' ) && is_user_logged_in();
	if ( $snapshot['is_logged_in'] ) {
		$user_id           = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;
		$user              = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$snapshot['roles'] = ( is_object( $user ) && isset( $user->roles ) && is_array( $user->roles ) ) ? $user->roles : array();
		$history           = codrb_registered_history( $user_id );
	} else {
		$history = codrb_guest_history( $snapshot['email'] );
	}
	$snapshot['order_count']       = $history['count'];
	$snapshot['guest_order_count'] = $history['count'];
	$snapshot['history_unknown']   = $history['unknown'];
	return $snapshot;
}

/**
 * Cart lines in snapshot shape.
 *
 * @param object $cart WC_Cart.
 * @return array
 */
function codrb_cart_lines( $cart ) {
	$lines = array();
	$items = $cart->get_cart();
	if ( ! is_array( $items ) ) {
		return $lines;
	}
	foreach ( $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$product = isset( $item['data'] ) ? $item['data'] : null;
		$lines[] = array(
			'product_id'   => isset( $item['product_id'] ) ? (int) $item['product_id'] : 0,
			'variation_id' => isset( $item['variation_id'] ) ? (int) $item['variation_id'] : 0,
			'category_ids' => is_object( $product ) && method_exists( $product, 'get_category_ids' ) ? array_map( 'intval', (array) $product->get_category_ids() ) : array(),
			'qty'          => isset( $item['quantity'] ) ? (int) $item['quantity'] : 1,
			'virtual'      => is_object( $product ) && method_exists( $product, 'is_virtual' ) && $product->is_virtual(),
			'downloadable' => is_object( $product ) && method_exists( $product, 'is_downloadable' ) && $product->is_downloadable(),
		);
	}
	return $lines;
}

/**
 * Resolve the cart's shipping zone ID, or null when unresolvable (open).
 *
 * @param object $cart WC_Cart.
 * @return string|null
 */
function codrb_cart_zone_id( $cart ) {
	try {
		if ( ! method_exists( $cart, 'get_shipping_packages' ) || ! class_exists( 'WC_Shipping_Zones' ) ) {
			return null;
		}
		$packages = $cart->get_shipping_packages();
		if ( ! is_array( $packages ) || empty( $packages ) ) {
			return null;
		}
		$zone = WC_Shipping_Zones::get_zone_matching_package( reset( $packages ) );
		if ( ! is_object( $zone ) || ! method_exists( $zone, 'get_id' ) ) {
			return null;
		}
		return (string) $zone->get_id();
	} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- degrade open by design.
		return null;
	}
}

/**
 * Prior-order count for a registered user. Throws degrade to unknown.
 *
 * @param int $user_id User ID.
 * @return array{count: int, unknown: bool}
 */
function codrb_registered_history( $user_id ) {
	try {
		if ( $user_id <= 0 || ! function_exists( 'wc_get_customer_order_count' ) ) {
			return array(
				'count'   => 0,
				'unknown' => true,
			);
		}
		return array(
			'count'   => (int) wc_get_customer_order_count( $user_id ),
			'unknown' => false,
		);
	} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- degrade open by design.
		return array(
			'count'   => 0,
			'unknown' => true,
		);
	}
}

/**
 * Prior-order count for a guest email. Empty email skips the query (unknown).
 *
 * @param string $email Guest billing email.
 * @return array{count: int, unknown: bool}
 */
function codrb_guest_history( $email ) {
	try {
		if ( '' === trim( (string) $email ) || ! function_exists( 'wc_get_orders' ) ) {
			return array(
				'count'   => 0,
				'unknown' => true,
			);
		}
		$query = wc_get_orders(
			array(
				'billing_email' => $email,
				'limit'         => 1,
				'paginate'      => true,
			)
		);
		$total = ( is_object( $query ) && isset( $query->total ) ) ? (int) $query->total : 0;
		return array(
			'count'   => $total,
			'unknown' => false,
		);
	} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- degrade open by design.
		return array(
			'count'   => 0,
			'unknown' => true,
		);
	}
}

/**
 * Whether an order fee item is ours (carries our mark).
 *
 * @param object $fee_item Order fee item.
 * @return bool
 */
function codrb_is_own_fee_item( $fee_item ) {
	return is_object( $fee_item )
		&& method_exists( $fee_item, 'get_meta' )
		&& 'yes' === $fee_item->get_meta( CODRB_FEE_META );
}

/**
 * Build a snapshot from an order (order-pay surface).
 *
 * The pre-fee total is the order total minus our own fee lines, so
 * thresholds never read fee-inclusive values (I4 on the order surface).
 * Marked lines are ours whatever they are named; only orders without any
 * marked line fall back to matching the current label.
 *
 * @param object $order     WC_Order.
 * @param string $fee_label Our configured fee label.
 * @return array
 */
function codrb_snapshot_from_order( $order, $fee_label ) {
	$snapshot                 = codrb_default_snapshot();
	$snapshot['is_order_pay'] = true;

	$fees       = $order->get_fees();
	$has_marked = false;
	if ( is_array( $fees ) ) {
		foreach ( $fees as $fee_item ) {
			if ( codrb_is_own_fee_item( $fee_item ) ) {
				$has_marked = true;
				break;
			}
		}
	}
	$total = (float) $order->get_total();
	foreach ( (array) $fees as $fee_item ) {
		if ( ! is_object( $fee_item ) || ! method_exists( $fee_item, 'get_name' ) || ! method_exists( $fee_item, 'get_total' ) ) {
			continue;
		}
		if ( codrb_is_own_fee_item( $fee_item ) || ( ! $has_marked && $fee_item->get_name() === $fee_label ) ) {
			$total -= (float) $fee_item->get_total();
		}
	}
	$snapshot['prefee_total']      = $total;
	$snapshot['currency_decimals'] = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
	$snapshot['lines']             = codrb_order_lines( $order );

	$method_ids  = array();
	$instance_id = 0;
	foreach ( $order->get_shipping_methods() as $method ) {
		if ( ! is_object( $method ) ) {
			continue;
		}
		$method_ids[] = $method->get_method_id() . ':' . $method->get_instance_id();
		if ( 0 === $instance_id ) {
			$instance_id = (int) $method->get_instance_id();
		}
	}
	$snapshot['shipping_method_ids'] = $method_ids;
	$snapshot['shipping_zone_id']    = codrb_order_zone_id( $instance_id );

	$snapshot['postcode'] = $order->get_shipping_postcode() ? $order->get_shipping_postcode() : $order->get_billing_postcode();
	$snapshot['country']  = $order->get_shipping_country() ? $order->get_shipping_country() : $order->get_billing_country();
	$snapshot['state']    = $order->get_shipping_state() ? $order->get_shipping_state() : $order->get_billing_state();
	$snapshot['city']     = $order->get_shipping_city() ? $order->get_shipping_city() : $order->get_billing_city();
	$snapshot['email']    = $order->get_billing_email() ? $order->get_billing_email() : '';

	$user_id                       = (int) $order->get_user_id();
	$snapshot['is_logged_in']      = $user_id > 0;
	$history                       = $user_id > 0 ? codrb_registered_history( $user_id ) : codrb_guest_history( $snapshot['email'] );
	$snapshot['order_count']       = $history['count'];
	$snapshot['guest_order_count'] = $history['count'];
	$snapshot['history_unknown']   = $history['unknown'];
	return $snapshot;
}

/**
 * Order items in snapshot line shape.
 *
 * @param object $order WC_Order.
 * @return array
 */
function codrb_order_lines( $order ) {
	$lines = array();
	foreach ( $order->get_items() as $item ) {
		if ( ! is_object( $item ) ) {
			continue;
		}
		$product = method_exists( $item, 'get_product' ) ? $item->get_product() : null;
		$lines[] = array(
			'product_id'   => method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0,
			'variation_id' => method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0,
			'category_ids' => is_object( $product ) && method_exists( $product, 'get_category_ids' ) ? array_map( 'intval', (array) $product->get_category_ids() ) : array(),
			'qty'          => method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 1,
			'virtual'      => is_object( $product ) && method_exists( $product, 'is_virtual' ) && $product->is_virtual(),
			'downloadable' => is_object( $product ) && method_exists( $product, 'is_downloadable' ) && $product->is_downloadable(),
		);
	}
	return $lines;
}

/**
 * Resolve an order's shipping zone ID from a method instance, or null.
 *
 * @param int $instance_id Shipping method instance ID.
 * @return string|null
 */
function codrb_order_zone_id( $instance_id ) {
	try {
		if ( $instance_id <= 0 || ! class_exists( 'WC_Shipping_Zones' ) ) {
			return null;
		}
		$zone = WC_Shipping_Zones::get_zone_by( 'instance_id', $instance_id );
		if ( ! is_object( $zone ) || ! method_exists( $zone, 'get_id' ) ) {
			return null;
		}
		return (string) $zone->get_id();
	} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- degrade open by design.
		return null;
	}
}

/**
 * Mark our fee line as Woo copies cart fees onto a new order.
 *
 * Runs before Woo saves the item, so update_meta_data() is enough; Woo
 * persists it with the item. Only the line named with our current label
 * is marked. The pay page creates no fee lines, so it needs no marking —
 * the snapshot just reads the marks left at checkout.
 *
 * @param object $item        WC_Order_Item_Fee being created.
 * @param string $cart_fee_key Cart fee key (unused; hook signature).
 * @param object $cart_fee    Cart fee object (unused; hook signature).
 * @param object $order       WC_Order (unused; hook signature).
 */
function codrb_mark_checkout_fee_item( $item, $cart_fee_key, $cart_fee, $order ) {
	unset( $cart_fee_key, $cart_fee, $order ); // Hook signature requires the parameters.
	if ( ! is_object( $item ) || ! method_exists( $item, 'get_name' ) || ! method_exists( $item, 'update_meta_data' ) ) {
		return;
	}
	if ( $item->get_name() !== (string) codrb_get_settings()['codrb_fee_label'] ) {
		return;
	}
	$item->update_meta_data( CODRB_FEE_META, 'yes' );
}

/**
 * Mark our fee lines on a new order (classic + Store API backstop).
 *
 * The item-level hook above may not fire on every creation path, so both
 * order-processed hooks re-mark any unmarked line carrying our label.
 *
 * @param object $order WC_Order.
 */
function codrb_mark_order_fee_items( $order ) {
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_fees' ) ) {
		return;
	}
	$label = (string) codrb_get_settings()['codrb_fee_label'];
	foreach ( (array) $order->get_fees() as $fee_item ) {
		if ( ! is_object( $fee_item ) || ! method_exists( $fee_item, 'get_name' ) || ! method_exists( $fee_item, 'update_meta_data' ) ) {
			continue;
		}
		if ( codrb_is_own_fee_item( $fee_item ) ) {
			continue;
		}
		if ( $fee_item->get_name() !== $label ) {
			continue;
		}
		$fee_item->update_meta_data( CODRB_FEE_META, 'yes' );
		if ( method_exists( $fee_item, 'save' ) ) {
			$fee_item->save();
		}
	}
}

add_action( 'woocommerce_cart_calculate_fees', 'codrb_apply_fee' );
add_filter( 'woocommerce_available_payment_gateways', 'codrb_filter_gateways' );
add_action( 'woocommerce_checkout_create_order_fee_item', 'codrb_mark_checkout_fee_item', 10, 4 );
add_action( 'woocommerce_checkout_order_created', 'codrb_mark_order_fee_items' );
add_action( 'woocommerce_store_api_checkout_order_processed', 'codrb_mark_order_fee_items' );
