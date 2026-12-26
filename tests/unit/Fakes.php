<?php
/**
 * Fake Woo objects for hook/note unit tests.
 *
 * Fake orders persist meta + notes in a static store keyed by order ID, so a
 * FRESH instance simulates a separate request (required by the I16 tests).
 */

class Codrb_Fake_Product {
	private $cats;
	private $virtual;
	private $downloadable;

	public function __construct( $cats = array(), $virtual = false, $downloadable = false ) {
		$this->cats         = $cats;
		$this->virtual      = $virtual;
		$this->downloadable = $downloadable;
	}

	public function get_category_ids() {
		return $this->cats;
	}

	public function is_virtual() {
		return $this->virtual;
	}

	public function is_downloadable() {
		return $this->downloadable;
	}
}

class Codrb_Fake_Cart {
	public $totals;
	public $items;
	public $packages;
	public $fees = array();

	public function __construct( $totals = array(), $items = array(), $packages = array() ) {
		$this->totals   = array_merge(
			array(
				'contents'      => 0.0,
				'shipping'      => 0.0,
				'contents_tax'  => 0.0,
				'shipping_tax'  => 0.0,
			),
			$totals
		);
		$this->items    = $items;
		$this->packages = $packages;
	}

	public function get_cart_contents_total() {
		return $this->totals['contents'];
	}

	public function get_shipping_total() {
		return $this->totals['shipping'];
	}

	public function get_cart_contents_tax() {
		return $this->totals['contents_tax'];
	}

	public function get_shipping_tax() {
		return $this->totals['shipping_tax'];
	}

	public function get_cart() {
		return $this->items;
	}

	public function get_shipping_packages() {
		return $this->packages;
	}

	public function add_fee( $label, $amount, $taxable = false, $tax_class = '' ) {
		$this->fees[] = array(
			'label'     => $label,
			'amount'    => $amount,
			'taxable'   => $taxable,
			'tax_class' => $tax_class,
		);
	}
}

class Codrb_Fake_Session {
	private $data;

	public function __construct( $data = array() ) {
		$this->data = $data;
	}

	public function get( $key ) {
		return array_key_exists( $key, $this->data ) ? $this->data[ $key ] : null;
	}

	public function set( $key, $value ) {
		$this->data[ $key ] = $value;
	}
}

class Codrb_Fake_Customer {
	private $address;

	public function __construct( $address = array() ) {
		$this->address = array_merge(
			array(
				'shipping_postcode' => '',
				'billing_postcode'  => '',
				'shipping_country'  => '',
				'billing_country'   => '',
				'shipping_state'    => '',
				'billing_state'     => '',
				'shipping_city'     => '',
				'billing_city'      => '',
				'billing_email'     => '',
			),
			$address
		);
	}

	public function get_shipping_postcode() {
		return $this->address['shipping_postcode'];
	}

	public function get_billing_postcode() {
		return $this->address['billing_postcode'];
	}

	public function get_shipping_country() {
		return $this->address['shipping_country'];
	}

	public function get_billing_country() {
		return $this->address['billing_country'];
	}

	public function get_shipping_state() {
		return $this->address['shipping_state'];
	}

	public function get_billing_state() {
		return $this->address['billing_state'];
	}

	public function get_shipping_city() {
		return $this->address['shipping_city'];
	}

	public function get_billing_city() {
		return $this->address['billing_city'];
	}

	public function get_billing_email() {
		return $this->address['billing_email'];
	}
}

class Codrb_Fake_Zone {
	private $id;

	public function __construct( $id ) {
		$this->id = $id;
	}

	public function get_id() {
		return $this->id;
	}
}

class Codrb_Fake_Fee_Item {
	private $name;
	private $total;
	private $meta;

	public function __construct( $name, $total, $meta = array() ) {
		$this->name  = $name;
		$this->total = $total;
		$this->meta  = $meta;
	}

	public function get_name() {
		return $this->name;
	}

	public function get_total() {
		return $this->total;
	}

	public function get_meta( $key ) {
		return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : '';
	}

	public function update_meta_data( $key, $value ) {
		$this->meta[ $key ] = $value;
	}

	public function save() {
		return true;
	}
}

class Codrb_Fake_Shipping_Method {
	private $method_id;
	private $instance_id;

	public function __construct( $method_id, $instance_id ) {
		$this->method_id   = $method_id;
		$this->instance_id = $instance_id;
	}

	public function get_method_id() {
		return $this->method_id;
	}

	public function get_instance_id() {
		return $this->instance_id;
	}
}

class Codrb_Fake_Order_Item {
	private $product_id;
	private $variation_id;
	private $product;
	private $qty;

	public function __construct( $product_id, $variation_id, $product, $qty = 1 ) {
		$this->product_id   = $product_id;
		$this->variation_id = $variation_id;
		$this->product      = $product;
		$this->qty          = $qty;
	}

	public function get_product_id() {
		return $this->product_id;
	}

	public function get_variation_id() {
		return $this->variation_id;
	}

	public function get_product() {
		return $this->product;
	}

	public function get_quantity() {
		return $this->qty;
	}
}

class Codrb_Fake_Order {
	public static $store = array();

	private $id;
	private $payment_method;
	private $total;
	private $items;
	private $fees;
	private $shipping;
	private $address;
	private $user_id;
	private $pending_meta = array();
	public $save_calls = 0;

	public function __construct( $id, $args = array() ) {
		$this->id             = (int) $id;
		$this->payment_method = isset( $args['payment_method'] ) ? $args['payment_method'] : 'cod';
		$this->total          = isset( $args['total'] ) ? $args['total'] : 0;
		$this->items          = isset( $args['items'] ) ? $args['items'] : array();
		$this->fees           = isset( $args['fees'] ) ? $args['fees'] : array();
		$this->shipping       = isset( $args['shipping'] ) ? $args['shipping'] : array();
		$this->address        = isset( $args['address'] ) ? $args['address'] : array();
		$this->user_id        = isset( $args['user_id'] ) ? (int) $args['user_id'] : 0;
		if ( ! isset( self::$store[ $this->id ] ) ) {
			self::$store[ $this->id ] = array(
				'meta'  => array(),
				'notes' => array(),
			);
		}
	}

	public static function reset_store() {
		self::$store = array();
	}

	public static function search_notes( $order_id, $search ) {
		$found = array();
		if ( ! isset( self::$store[ $order_id ] ) ) {
			return $found;
		}
		foreach ( self::$store[ $order_id ]['notes'] as $note ) {
			if ( '' === $search || false !== strpos( $note, $search ) ) {
				$found[] = $note;
			}
		}
		return $found;
	}

	public function get_id() {
		return $this->id;
	}

	public function get_payment_method() {
		return $this->payment_method;
	}

	public function get_total() {
		return $this->total;
	}

	public function get_items() {
		return $this->items;
	}

	public function get_fees() {
		return $this->fees;
	}

	public function get_shipping_methods() {
		return $this->shipping;
	}

	public function get_shipping_postcode() {
		return isset( $this->address['shipping_postcode'] ) ? $this->address['shipping_postcode'] : '';
	}

	public function get_billing_postcode() {
		return isset( $this->address['billing_postcode'] ) ? $this->address['billing_postcode'] : '';
	}

	public function get_shipping_country() {
		return isset( $this->address['shipping_country'] ) ? $this->address['shipping_country'] : '';
	}

	public function get_billing_country() {
		return isset( $this->address['billing_country'] ) ? $this->address['billing_country'] : '';
	}

	public function get_shipping_state() {
		return isset( $this->address['shipping_state'] ) ? $this->address['shipping_state'] : '';
	}

	public function get_billing_state() {
		return isset( $this->address['billing_state'] ) ? $this->address['billing_state'] : '';
	}

	public function get_shipping_city() {
		return isset( $this->address['shipping_city'] ) ? $this->address['shipping_city'] : '';
	}

	public function get_billing_city() {
		return isset( $this->address['billing_city'] ) ? $this->address['billing_city'] : '';
	}

	public function get_billing_email() {
		return isset( $this->address['billing_email'] ) ? $this->address['billing_email'] : '';
	}

	public function get_user_id() {
		return $this->user_id;
	}

	public function get_meta( $key ) {
		if ( array_key_exists( $key, $this->pending_meta ) ) {
			return $this->pending_meta[ $key ];
		}
		return isset( self::$store[ $this->id ]['meta'][ $key ] ) ? self::$store[ $this->id ]['meta'][ $key ] : '';
	}

	public function update_meta_data( $key, $value ) {
		$this->pending_meta[ $key ] = $value;
	}

	public function save_meta_data() {
		foreach ( $this->pending_meta as $key => $value ) {
			self::$store[ $this->id ]['meta'][ $key ] = $value;
		}
		$this->pending_meta = array();
		$this->save_calls++;
	}

	public function add_order_note( $note ) {
		self::$store[ $this->id ]['notes'][] = $note;
		return count( self::$store[ $this->id ]['notes'] );
	}
}
