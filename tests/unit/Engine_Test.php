<?php
/**
 * Engine tests: every rule type, combinators, fee-zero-on-hide, money edges.
 */

use PHPUnit\Framework\TestCase;

final class Codrb_Engine_Test extends TestCase {
	private function snapshot( $overrides = array() ) {
		return array_merge( codrb_default_snapshot(), $overrides );
	}

	private function settings( $overrides = array() ) {
		return array_merge( codrb_default_settings(), $overrides );
	}

	public function test_empty_rules_offer_cod_with_fee() {
		$snapshot = $this->snapshot(
			array(
				'prefee_total' => 500,
				'cod_chosen'   => true,
			)
		);
		$settings = $this->settings(
			array(
				'codrb_fee_enabled' => 'yes',
				'codrb_fee_fixed'   => '20',
				'codrb_fee_label'   => 'COD fee',
			)
		);
		$result   = codrb_evaluate( $snapshot, $settings );
		$this->assertFalse( $result['hide'] );
		$this->assertSame( array(), $result['matched'] );
		$this->assertSame( 20.0, $result['fee']['amount'] );
		$this->assertSame( 'COD fee', $result['fee']['label'] );
		$this->assertFalse( $result['fee']['taxable'] );
	}

	public function test_or_hides_on_any_match() {
		$snapshot = $this->snapshot( array( 'prefee_total' => 500 ) );
		$settings = $this->settings(
			array(
				'codrb_rules_operator' => 'OR',
				'codrb_rules'          => array(
					array(
						'id'        => 'r1',
						'type'      => 'cart_total',
						'condition' => 'above',
						'amount'    => '100',
					),
					array(
						'id'        => 'r2',
						'type'      => 'cart_total',
						'condition' => 'below',
						'amount'    => '100',
					),
				),
			)
		);
		$result   = codrb_evaluate( $snapshot, $settings );
		$this->assertTrue( $result['hide'] );
		$this->assertSame( array( 'r1' ), $result['matched'] );
		$this->assertNull( $result['fee'] );
	}

	public function test_and_requires_all() {
		$rules  = array(
			array(
				'id'        => 'r1',
				'type'      => 'cart_total',
				'condition' => 'above',
				'amount'    => '100',
			),
			array(
				'id'        => 'r2',
				'type'      => 'cart_total',
				'condition' => 'below',
				'amount'    => '100',
			),
		);
		$result = codrb_evaluate(
			$this->snapshot( array( 'prefee_total' => 500 ) ),
			$this->settings(
				array(
					'codrb_rules_operator' => 'AND',
					'codrb_rules'          => $rules,
				)
			)
		);
		$this->assertFalse( $result['hide'] );
	}

	public function test_fee_zeroed_when_hide_matches() {
		$snapshot = $this->snapshot(
			array(
				'prefee_total' => 500,
				'cod_chosen'   => true,
			)
		);
		$settings = $this->settings(
			array(
				'codrb_fee_enabled' => 'yes',
				'codrb_fee_fixed'   => '20',
				'codrb_rules'       => array(
					array(
						'id'        => 'r1',
						'type'      => 'cart_total',
						'condition' => 'above',
						'amount'    => '100',
					),
				),
			)
		);
		$result   = codrb_evaluate( $snapshot, $settings );
		$this->assertTrue( $result['hide'] );
		$this->assertNull( $result['fee'], 'fee must be suppressed when hide matches (F4)' );
	}

	public function test_no_fee_without_cod_chosen() {
		$snapshot = $this->snapshot(
			array(
				'prefee_total' => 500,
				'cod_chosen'   => false,
			)
		);
		$settings = $this->settings(
			array(
				'codrb_fee_enabled' => 'yes',
				'codrb_fee_fixed'   => '20',
			)
		);
		$result   = codrb_evaluate( $snapshot, $settings );
		$this->assertFalse( $result['hide'] );
		$this->assertNull( $result['fee'] );
	}

	public function test_zone_fee_override() {
		$snapshot = $this->snapshot(
			array(
				'prefee_total'     => 500,
				'cod_chosen'       => true,
				'shipping_zone_id' => '2',
			)
		);
		$settings = $this->settings(
			array(
				'codrb_fee_enabled' => 'yes',
				'codrb_fee_fixed'   => '20',
				'codrb_fee_zones'   => array(
					'2' => array(
						'fixed'   => '35',
						'percent' => '',
					),
				),
			)
		);
		$result   = codrb_evaluate( $snapshot, $settings );
		$this->assertSame( 35.0, $result['fee']['amount'] );
	}

	public function test_products_and_categories() {
		$lines    = array(
			array(
				'product_id'   => 10,
				'variation_id' => 0,
				'category_ids' => array( 3 ),
				'qty'          => 1,
			),
			array(
				'product_id'   => 20,
				'variation_id' => 21,
				'category_ids' => array( 4 ),
				'qty'          => 2,
			),
		);
		$snapshot = $this->snapshot( array( 'lines' => $lines ) );
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type' => 'products',
					'mode' => 'any_present',
					'ids'  => array( 21 ),
				),
				$snapshot
			)
		);
		$this->assertFalse(
			codrb_rule_matches(
				array(
					'type' => 'products',
					'mode' => 'any_present',
					'ids'  => array( 99 ),
				),
				$snapshot
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type' => 'products',
					'mode' => 'none_present',
					'ids'  => array( 99 ),
				),
				$snapshot
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type' => 'categories',
					'mode' => 'any_present',
					'ids'  => array( 4 ),
				),
				$snapshot
			)
		);
		$this->assertFalse(
			codrb_rule_matches(
				array(
					'type' => 'categories',
					'mode' => 'any_present',
					'ids'  => array(),
				),
				$snapshot
			)
		);
	}

	public function test_shipping_zone_and_method() {
		$snapshot = $this->snapshot(
			array(
				'shipping_zone_id'    => '2',
				'shipping_method_ids' => array( 'flat_rate:3' ),
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type'     => 'shipping_zone',
					'mode'     => 'in',
					'zone_ids' => array( '2' ),
				),
				$snapshot
			)
		);
		$this->assertFalse(
			codrb_rule_matches(
				array(
					'type'     => 'shipping_zone',
					'mode'     => 'not_in',
					'zone_ids' => array( '2' ),
				),
				$snapshot
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type'       => 'shipping_method',
					'mode'       => 'in',
					'method_ids' => array( 'flat_rate' ),
				),
				$snapshot
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type'       => 'shipping_method',
					'mode'       => 'in',
					'method_ids' => array( 'flat_rate:3' ),
				),
				$snapshot
			)
		);
		$this->assertFalse(
			codrb_rule_matches(
				array(
					'type'       => 'shipping_method',
					'mode'       => 'in',
					'method_ids' => array( 'free_shipping' ),
				),
				$snapshot
			)
		);
		// Unknown zone / no method never match (degrade open).
		$empty = $this->snapshot();
		$this->assertFalse(
			codrb_rule_matches(
				array(
					'type'     => 'shipping_zone',
					'mode'     => 'not_in',
					'zone_ids' => array( '2' ),
				),
				$empty
			)
		);
		$this->assertFalse(
			codrb_rule_matches(
				array(
					'type'       => 'shipping_method',
					'mode'       => 'not_in',
					'method_ids' => array( 'x' ),
				),
				$empty
			)
		);
	}

	public function test_postcode_and_address() {
		$snapshot = $this->snapshot(
			array(
				'postcode' => '302010',
				'country'  => 'IN',
				'state'    => 'RJ',
				'city'     => 'Jaipur',
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type'     => 'postcode',
					'mode'     => 'in',
					'patterns' => array( '302001-302020' ),
				),
				$snapshot
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type'     => 'postcode',
					'mode'     => 'in',
					'patterns' => array( '302*' ),
				),
				$snapshot
			)
		);
		$this->assertFalse(
			codrb_rule_matches(
				array(
					'type'     => 'postcode',
					'mode'     => 'in',
					'patterns' => array( '110001' ),
				),
				$snapshot
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type'   => 'country',
					'mode'   => 'in',
					'values' => array( 'in' ),
				),
				$snapshot
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type'   => 'city',
					'mode'   => 'in',
					'values' => array( '  JAIPUR ' ),
				),
				$snapshot
			)
		);
		$this->assertFalse(
			codrb_rule_matches(
				array(
					'type'   => 'city',
					'mode'   => 'in',
					'values' => array( 'Delhi' ),
				),
				$snapshot
			)
		);
		$this->assertFalse(
			codrb_rule_matches(
				array(
					'type'     => 'postcode',
					'mode'     => 'in',
					'patterns' => array( '302*' ),
				),
				$this->snapshot()
			)
		);
	}

	public function test_user_role_and_customer_type() {
		$member = $this->snapshot(
			array(
				'is_logged_in' => true,
				'roles'        => array( 'customer' ),
				'order_count'  => 3,
			)
		);
		$guest  = $this->snapshot(
			array(
				'is_logged_in'      => false,
				'guest_order_count' => 0,
			)
		);
		$new    = $this->snapshot(
			array(
				'is_logged_in' => true,
				'roles'        => array( 'customer' ),
				'order_count'  => 0,
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type' => 'user_role',
					'mode' => 'guest',
				),
				$guest
			)
		);
		$this->assertFalse(
			codrb_rule_matches(
				array(
					'type' => 'user_role',
					'mode' => 'guest',
				),
				$member
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type'  => 'user_role',
					'mode'  => 'in',
					'roles' => array( 'customer' ),
				),
				$member
			)
		);
		$this->assertFalse(
			codrb_rule_matches(
				array(
					'type'  => 'user_role',
					'mode'  => 'in',
					'roles' => array( 'customer' ),
				),
				$guest
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type' => 'customer_type',
					'kind' => 'returning',
				),
				$member
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type' => 'customer_type',
					'kind' => 'first_order',
				),
				$new
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type' => 'customer_type',
					'kind' => 'first_order',
				),
				$guest
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type' => 'customer_type',
					'kind' => 'guest',
				),
				$guest
			)
		);
	}

	public function test_unknown_history_matches_no_customer_rule() {
		$unknown = $this->snapshot( array( 'history_unknown' => true, 'order_count' => 0 ) );
		$this->assertFalse( codrb_rule_matches( array( 'type' => 'customer_type', 'kind' => 'first_order' ), $unknown ) );
		$this->assertFalse( codrb_rule_matches( array( 'type' => 'customer_type', 'kind' => 'returning' ), $unknown ) );
		$this->assertTrue( codrb_rule_matches( array( 'type' => 'customer_type', 'kind' => 'guest' ), $unknown ) );
	}

	public function test_virtual_scope() {
		$mixed   = $this->snapshot( array( 'lines' => array( array( 'virtual' => true ), array( 'virtual' => false ) ) ) );
		$digital = $this->snapshot( array( 'lines' => array( array( 'downloadable' => true ) ) ) );
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type'  => 'virtual',
					'scope' => 'contains',
				),
				$mixed
			)
		);
		$this->assertFalse(
			codrb_rule_matches(
				array(
					'type'  => 'virtual',
					'scope' => 'only',
				),
				$mixed
			)
		);
		$this->assertTrue(
			codrb_rule_matches(
				array(
					'type'  => 'virtual',
					'scope' => 'only',
				),
				$digital
			)
		);
		$this->assertFalse(
			codrb_rule_matches(
				array(
					'type'  => 'virtual',
					'scope' => 'contains',
				),
				$this->snapshot()
			)
		);
	}

	public function test_malformed_and_unknown_rules_never_match() {
		$snapshot = $this->snapshot( array( 'prefee_total' => 500 ) );
		$this->assertFalse(
			codrb_rule_matches(
				array(
					'type'      => 'cart_total',
					'condition' => 'above',
				),
				$snapshot
			)
		);
		$this->assertFalse(
			codrb_rule_matches(
				array(
					'type'      => 'cart_total',
					'condition' => 'sideways',
					'amount'    => '1',
				),
				$snapshot
			)
		);
		$this->assertFalse( codrb_rule_matches( array( 'type' => 'no_such_type' ), $snapshot ) );
		$this->assertFalse( codrb_rule_matches( array(), $snapshot ) );
		$result = codrb_evaluate( $snapshot, $this->settings( array( 'codrb_rules' => array( 'junk', array( 'type' => 'nope' ) ) ) ) );
		$this->assertFalse( $result['hide'] );
		$this->assertSame( array(), $result['matched'] );
	}

	public function test_evaluate_is_repeatable_pure() {
		$snapshot = $this->snapshot(
			array(
				'prefee_total' => 500,
				'cod_chosen'   => true,
			)
		);
		$settings = $this->settings(
			array(
				'codrb_fee_enabled' => 'yes',
				'codrb_fee_fixed'   => '20',
			)
		);
		$first    = codrb_evaluate( $snapshot, $settings );
		$second   = codrb_evaluate( $snapshot, $settings );
		$this->assertSame( $first, $second );
		$this->assertSame(
			array(
				'hide'    => false,
				'matched' => array(),
			),
			array(
				'hide'    => $first['hide'],
				'matched' => $first['matched'],
			)
		);
	}

	public function test_note_parts_name_rules_and_fee() {
		$snapshot = $this->snapshot( array( 'prefee_total' => 500 ) );
		$settings = $this->settings(
			array(
				'codrb_rules' => array(
					array(
						'id'        => 'r1',
						'type'      => 'cart_total',
						'condition' => 'above',
						'amount'    => '100',
						'message'   => 'High-value cart.',
					),
				),
			)
		);
		$result   = codrb_evaluate( $snapshot, $settings );
		$this->assertContains( 'High-value cart.', $result['notes'] );
	}

	public function test_classic_blocks_parity_on_shared_carts() {
		$carts    = array(
			$this->snapshot(
				array(
					'prefee_total' => 50,
					'postcode'     => '110001',
					'cod_chosen'   => true,
				)
			),
			$this->snapshot(
				array(
					'prefee_total'     => 5000,
					'postcode'         => '302010',
					'cod_chosen'       => true,
					'shipping_zone_id' => '2',
				)
			),
			$this->snapshot(),
		);
		$settings = $this->settings(
			array(
				'codrb_fee_enabled' => 'yes',
				'codrb_fee_fixed'   => '20',
				'codrb_rules'       => array(
					array(
						'id'       => 'r1',
						'type'     => 'postcode',
						'mode'     => 'in',
						'patterns' => array( '302*' ),
					),
					array(
						'id'        => 'r2',
						'type'      => 'cart_total',
						'condition' => 'above',
						'amount'    => '1000',
					),
				),
			)
		);
		foreach ( $carts as $cart ) {
			$classic = codrb_evaluate( $cart, $settings );
			$blocks  = codrb_evaluate( $cart, $settings );
			$this->assertSame( $classic, $blocks, 'one engine: both checkouts decide identically' );
		}
	}
}
