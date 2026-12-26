<?php
/**
 * Hook glue tests: fee, hiding, guards, order-pay, history edges.
 */

use PHPUnit\Framework\TestCase;

final class Codrb_Hooks_Test extends TestCase {
	protected function setUp(): void {
		codrb_test_reset_env();
		Codrb_Fake_Order::reset_store();
	}

	private function cart_env( $overrides = array() ) {
		$cart     = new Codrb_Fake_Cart(
			isset( $overrides['totals'] ) ? $overrides['totals'] : array( 'contents' => 500 ),
			isset( $overrides['items'] ) ? $overrides['items'] : array(),
			array( array( 'contents' => array() ) )
		);
		$session  = new Codrb_Fake_Session(
			array(
				'chosen_payment_method'  => isset( $overrides['chosen'] ) ? $overrides['chosen'] : 'cod',
				'chosen_shipping_methods' => isset( $overrides['methods'] ) ? $overrides['methods'] : array(),
			)
		);
		$customer = new Codrb_Fake_Customer( isset( $overrides['address'] ) ? $overrides['address'] : array() );
		$GLOBALS['codrb_test_env']['cart']     = $cart;
		$GLOBALS['codrb_test_env']['session']  = $session;
		$GLOBALS['codrb_test_env']['customer'] = $customer;
		return $cart;
	}

	private function save_settings( $overrides ) {
		$GLOBALS['codrb_test_options'][ CODRB_OPTION ] = array_merge( codrb_default_settings(), $overrides );
	}

	public function test_hooks_registered() {
		$hooks = $GLOBALS['codrb_test_hooks'];
		$this->assertContains( 'codrb_apply_fee', $hooks['action']['woocommerce_cart_calculate_fees'] );
		$this->assertContains( 'codrb_filter_gateways', $hooks['filter']['woocommerce_available_payment_gateways'] );
		$this->assertContains( 'codrb_maybe_add_order_note', $hooks['action']['woocommerce_checkout_order_created'] );
		$this->assertContains( 'codrb_maybe_add_order_note', $hooks['action']['woocommerce_store_api_checkout_order_processed'] );
	}

	public function test_fee_added_when_cod_chosen_and_no_hide() {
		$cart = $this->cart_env();
		$this->save_settings( array( 'codrb_fee_enabled' => 'yes', 'codrb_fee_fixed' => '20', 'codrb_fee_label' => 'COD fee' ) );
		codrb_apply_fee( $cart );
		$this->assertCount( 1, $cart->fees );
		$this->assertSame( 'COD fee', $cart->fees[0]['label'] );
		$this->assertSame( 20.0, $cart->fees[0]['amount'] );
	}

	public function test_no_fee_when_other_method_chosen() {
		$cart = $this->cart_env( array( 'chosen' => 'stripe' ) );
		$this->save_settings( array( 'codrb_fee_enabled' => 'yes', 'codrb_fee_fixed' => '20' ) );
		codrb_apply_fee( $cart );
		$this->assertCount( 0, $cart->fees );
	}

	public function test_no_fee_when_hide_matches_with_stale_cod_session() {
		$cart = $this->cart_env( array( 'chosen' => 'cod' ) );
		$this->save_settings(
			array(
				'codrb_fee_enabled' => 'yes',
				'codrb_fee_fixed'   => '20',
				'codrb_rules'       => array(
					array( 'id' => 'r1', 'type' => 'cart_total', 'condition' => 'above', 'amount' => '100' ),
				),
			)
		);
		codrb_apply_fee( $cart );
		$this->assertCount( 0, $cart->fees, 'fee suppressed when hide matches (F4)' );
		$gateways = array( 'cod' => 'x', 'stripe' => 'y' );
		$filtered = codrb_filter_gateways( $gateways );
		$this->assertArrayNotHasKey( 'cod', $filtered );
		$this->assertArrayHasKey( 'stripe', $filtered );
	}

	public function test_repeat_calc_yields_single_fee() {
		$cart = $this->cart_env();
		$this->save_settings( array( 'codrb_fee_enabled' => 'yes', 'codrb_fee_fixed' => '20' ) );
		codrb_apply_fee( $cart );
		// Woo clears fees before each recalc; emulate by resetting the recorder.
		$cart->fees = array();
		codrb_apply_fee( $cart );
		$this->assertCount( 1, $cart->fees );
		$this->assertSame( 20.0, $cart->fees[0]['amount'] );
	}

	public function test_threshold_stable_across_recalcs_with_fee_present() {
		// Fee 60 on a 500 total stays applied: pre-fee base never flips (I4 flip-flop).
		$cart = $this->cart_env( array( 'totals' => array( 'contents' => 500 ) ) );
		$this->save_settings(
			array(
				'codrb_fee_enabled' => 'yes',
				'codrb_fee_fixed'   => '60',
				'codrb_rules'       => array(
					array( 'id' => 'r1', 'type' => 'cart_total', 'condition' => 'above', 'amount' => '550' ),
				),
			)
		);
		codrb_apply_fee( $cart );
		$this->assertCount( 1, $cart->fees );
		$cart->fees = array();
		codrb_apply_fee( $cart );
		$this->assertCount( 1, $cart->fees, 'second recalc must not drop the fee (I4)' );
	}

	public function test_fee_hook_inert_on_order_pay() {
		// No hide match + cod session: a cart evaluation WOULD add a fee.
		$cart  = $this->cart_env( array( 'chosen' => 'cod' ) );
		$order = new Codrb_Fake_Order( 7, array( 'total' => 500 ) );
		$GLOBALS['codrb_test_env']['is_order_pay'] = true;
		$GLOBALS['codrb_test_env']['pay_order']    = $order;
		$this->save_settings( array( 'codrb_fee_enabled' => 'yes', 'codrb_fee_fixed' => '20' ) );
		codrb_apply_fee( $cart );
		$this->assertCount( 0, $cart->fees, 'fee hook must return before the engine on order-pay (R3-1)' );
	}

	public function test_hiding_uses_order_snapshot_on_order_pay() {
		$order = new Codrb_Fake_Order(
			9,
			array(
				'total'   => 500,
				'address' => array( 'shipping_postcode' => '302010' ),
			)
		);
		$GLOBALS['codrb_test_env']['is_order_pay'] = true;
		$GLOBALS['codrb_test_env']['pay_order']    = $order;
		$this->save_settings(
			array(
				'codrb_rules' => array(
					array( 'id' => 'r1', 'type' => 'postcode', 'mode' => 'in', 'patterns' => array( '302*' ) ),
				),
			)
		);
		$filtered = codrb_filter_gateways( array( 'cod' => 'x', 'bacs' => 'y' ) );
		$this->assertArrayNotHasKey( 'cod', $filtered, 'order postcode must drive hiding on order-pay (R2-3)' );
		$this->assertArrayHasKey( 'bacs', $filtered );
	}

	public function test_hiding_keeps_cod_when_order_snapshot_clear() {
		$order = new Codrb_Fake_Order(
			10,
			array(
				'total'   => 500,
				'address' => array( 'shipping_postcode' => '110001' ),
			)
		);
		$GLOBALS['codrb_test_env']['is_order_pay'] = true;
		$GLOBALS['codrb_test_env']['pay_order']    = $order;
		$this->save_settings(
			array(
				'codrb_rules' => array(
					array( 'id' => 'r1', 'type' => 'postcode', 'mode' => 'in', 'patterns' => array( '302*' ) ),
				),
			)
		);
		$filtered = codrb_filter_gateways( array( 'cod' => 'x' ) );
		$this->assertArrayHasKey( 'cod', $filtered );
	}

	public function test_inert_without_woo() {
		$this->cart_env();
		$GLOBALS['codrb_test_env']['woo_active'] = false;
		$this->assertFalse( codrb_can_evaluate() );
		$gateways = array( 'cod' => 'x' );
		$this->assertSame( $gateways, codrb_filter_gateways( $gateways ) );
	}

	public function test_inert_without_session() {
		$this->cart_env();
		$GLOBALS['codrb_test_env']['session'] = null;
		$this->assertFalse( codrb_can_evaluate() );
	}

	public function test_inert_in_admin_context() {
		$this->cart_env();
		$GLOBALS['codrb_test_env']['is_admin'] = true;
		$this->assertFalse( codrb_can_evaluate(), 'admin manual-order screens keep COD selectable' );
		$gateways = array( 'cod' => 'x' );
		$this->assertSame( $gateways, codrb_filter_gateways( $gateways ) );
	}

	public function test_inert_on_order_pay_without_order() {
		$this->cart_env();
		$GLOBALS['codrb_test_env']['is_order_pay'] = true;
		$GLOBALS['codrb_test_env']['pay_order']    = null;
		$this->assertFalse( codrb_can_evaluate() );
	}

	public function test_skip_guard_no_query_no_match_on_empty_identity() {
		$this->cart_env( array( 'address' => array( 'billing_email' => '' ) ) );
		$this->save_settings(
			array(
				'codrb_rules' => array(
					array( 'id' => 'r1', 'type' => 'customer_type', 'kind' => 'first_order' ),
				),
			)
		);
		$filtered = codrb_filter_gateways( array( 'cod' => 'x' ) );
		$this->assertArrayHasKey( 'cod', $filtered, 'unknown history must not match (I17)' );
		$this->assertSame( 0, $GLOBALS['codrb_test_env']['orders_calls'], 'empty identity must skip the query (F13)' );
	}

	public function test_guest_with_email_queries_history() {
		$this->cart_env( array( 'address' => array( 'billing_email' => 'a@x.test' ) ) );
		$GLOBALS['codrb_test_env']['guest_total'] = 2;
		$this->save_settings(
			array(
				'codrb_rules' => array(
					array( 'id' => 'r1', 'type' => 'customer_type', 'kind' => 'returning' ),
				),
			)
		);
		$filtered = codrb_filter_gateways( array( 'cod' => 'x' ) );
		$this->assertArrayNotHasKey( 'cod', $filtered );
		$this->assertSame( 1, $GLOBALS['codrb_test_env']['orders_calls'] );
	}

	public function test_guest_history_query_uses_billing_email_api() {
		$this->cart_env( array( 'address' => array( 'billing_email' => 'a@x.test' ) ) );
		$GLOBALS['codrb_test_env']['guest_total'] = 1;
		$this->save_settings(
			array(
				'codrb_rules' => array(
					array( 'id' => 'r1', 'type' => 'customer_type', 'kind' => 'returning' ),
				),
			)
		);
		codrb_filter_gateways( array( 'cod' => 'x' ) );
		$args = $GLOBALS['codrb_test_env']['orders_last_args'];
		$this->assertSame( 'a@x.test', $args['billing_email'] );
		$this->assertArrayNotHasKey( 'meta_key', $args );
		$this->assertArrayNotHasKey( 'meta_value', $args );
	}

	public function test_history_throw_degrades_open() {
		$this->cart_env( array( 'address' => array( 'billing_email' => 'a@x.test' ) ) );
		$GLOBALS['codrb_test_env']['guest_total'] = 'throw';
		$this->save_settings(
			array(
				'codrb_rules' => array(
					array( 'id' => 'r1', 'type' => 'customer_type', 'kind' => 'first_order' ),
				),
			)
		);
		$filtered = codrb_filter_gateways( array( 'cod' => 'x' ) );
		$this->assertArrayHasKey( 'cod', $filtered, 'lookup failure must degrade open (I17)' );
	}

	public function test_non_array_gateways_pass_through() {
		$this->assertNull( codrb_filter_gateways( null ) );
		$this->assertSame( 'x', codrb_filter_gateways( 'x' ) );
	}

	public function test_method_from_body_parses_and_validates() {
		$this->assertSame( 'cod', codrb_method_from_body( '{"payment_method":"cod"}' ) );
		$this->assertSame( '', codrb_method_from_body( '{"id":11,"quantity":1}' ) );
		$this->assertSame( '', codrb_method_from_body( 'not-json' ) );
		$this->assertSame( '', codrb_method_from_body( '{"payment_method":"cod;rm"}' ) );
		$this->assertSame( '', codrb_method_from_body( '{"payment_method":"' . str_repeat( 'a', 65 ) . '"}' ) );
		$this->assertSame( '', codrb_method_from_body( '{"payment_method":42}' ) );
	}

	public function test_chosen_method_prefers_core_and_mirrors() {
		$this->cart_env( array( 'chosen' => 'stripe' ) );
		$this->assertSame( 'stripe', codrb_chosen_method() );
		$this->assertSame( 'stripe', $GLOBALS['codrb_test_env']['session']->get( 'codrb_chosen_method' ) );
	}

	public function test_chosen_method_falls_back_to_mirror() {
		$session = new Codrb_Fake_Session(
			array(
				'chosen_payment_method' => null,
				'codrb_chosen_method'   => 'cod',
			)
		);
		$GLOBALS['codrb_test_env']['woo_active'] = true;
		$GLOBALS['codrb_test_env']['session']    = $session;
		$this->assertSame( 'cod', codrb_chosen_method() );
	}

	public function test_chosen_method_empty_when_nothing_known() {
		$GLOBALS['codrb_test_env']['session'] = new Codrb_Fake_Session();
		$this->assertSame( '', codrb_chosen_method() );
	}

	public function test_fee_passes_tax_slug_to_cart() {
		$GLOBALS['codrb_test_env']['tax_classes'] = array( 'Reduced rate' );
		$cart = $this->cart_env();
		list( $merged, $errors ) = codrb_settings_save_post(
			array(
				'codrb_fee_fixed'     => '20',
				'codrb_fee_label'     => 'COD fee',
				'codrb_fee_tax_class' => 'reduced-rate',
			),
			array_merge( codrb_default_settings(), array( 'codrb_fee_enabled' => 'yes' ) )
		);
		$this->assertSame( array(), $errors );
		$this->assertSame( 'reduced-rate', $merged['codrb_fee_tax_class'] );
		$this->save_settings(
			array(
				'codrb_fee_enabled'   => 'yes',
				'codrb_fee_fixed'     => '20',
				'codrb_fee_taxable'   => 'yes',
				'codrb_fee_tax_class' => $merged['codrb_fee_tax_class'],
			)
		);
		codrb_apply_fee( $cart );
		$this->assertCount( 1, $cart->fees );
		$this->assertSame( 'reduced-rate', $cart->fees[0]['tax_class'] );
		$this->assertTrue( $cart->fees[0]['taxable'] );
	}

	public function test_docs_scope_order_notes_to_checkout() {
		$root   = dirname( dirname( __DIR__ ) );
		$readme = file_get_contents( $root . '/readme.txt' );
		$this->assertNotFalse( $readme );
		$this->assertStringContainsString( 'Every COD order placed at checkout', $readme );
		$site = file_get_contents( $root . '/site/index.html' );
		$this->assertNotFalse( $site );
		$this->assertStringContainsString( 'Every COD order placed at checkout', $site );
	}

	public function test_checkout_fee_item_marked_at_creation() {
		$hooks = $GLOBALS['codrb_test_hooks'];
		$this->assertContains( 'codrb_mark_checkout_fee_item', $hooks['action']['woocommerce_checkout_create_order_fee_item'] );
		$this->save_settings( array( 'codrb_fee_label' => 'COD fee' ) );
		$item = new Codrb_Fake_Fee_Item( 'COD fee', 20 );
		codrb_mark_checkout_fee_item( $item, 'fee_key', new stdClass(), new Codrb_Fake_Order( 30 ) );
		$this->assertSame( 'yes', $item->get_meta( '_codrb_fee' ) );
		$other = new Codrb_Fake_Fee_Item( 'Gift wrap', 5 );
		codrb_mark_checkout_fee_item( $other, 'fee_key_2', new stdClass(), new Codrb_Fake_Order( 30 ) );
		$this->assertSame( '', $other->get_meta( '_codrb_fee' ), 'foreign fee lines stay unmarked' );
	}

	public function test_order_fee_items_marked_for_both_checkouts() {
		$hooks = $GLOBALS['codrb_test_hooks'];
		$this->assertContains( 'codrb_mark_order_fee_items', $hooks['action']['woocommerce_checkout_order_created'] );
		$this->assertContains( 'codrb_mark_order_fee_items', $hooks['action']['woocommerce_store_api_checkout_order_processed'] );
		$this->save_settings( array( 'codrb_fee_label' => 'COD fee' ) );
		$item  = new Codrb_Fake_Fee_Item( 'COD fee', 20 );
		$order = new Codrb_Fake_Order( 31, array( 'total' => 520, 'fees' => array( $item ) ) );
		codrb_mark_order_fee_items( $order );
		$this->assertSame( 'yes', $item->get_meta( '_codrb_fee' ) );
	}
}
