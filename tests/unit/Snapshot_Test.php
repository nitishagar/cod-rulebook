<?php
/**
 * Snapshot tests: pre-fee composition and defined empty states.
 */

use PHPUnit\Framework\TestCase;

final class Codrb_Snapshot_Test extends TestCase {
	protected function setUp(): void {
		codrb_test_reset_env();
		Codrb_Fake_Order::reset_store();
	}

	public function test_prefee_total_sums_parts() {
		$this->assertSame( 1150.5, codrb_prefee_total( 1000.0, 100.0, 40.5, 10.0 ) );
	}

	public function test_order_snapshot_subtracts_marked_fee_after_rename() {
		$fee = new Codrb_Fake_Fee_Item( 'Old label', 20 );
		$fee->update_meta_data( '_codrb_fee', 'yes' );
		$order    = new Codrb_Fake_Order( 21, array( 'total' => 520, 'fees' => array( $fee ) ) );
		$snapshot = codrb_snapshot_from_order( $order, 'New label' );
		$this->assertSame( 500.0, $snapshot['prefee_total'] );
	}

	public function test_order_snapshot_prefers_marks_over_current_label() {
		$marked = new Codrb_Fake_Fee_Item( 'Old label', 20 );
		$marked->update_meta_data( '_codrb_fee', 'yes' );
		$other    = new Codrb_Fake_Fee_Item( 'New label', 15 );
		$order    = new Codrb_Fake_Order( 22, array( 'total' => 535, 'fees' => array( $marked, $other ) ) );
		$snapshot = codrb_snapshot_from_order( $order, 'New label' );
		$this->assertSame( 515.0, $snapshot['prefee_total'] );
		// Orders without any marked line keep matching the label as before.
		$legacy   = new Codrb_Fake_Order( 23, array( 'total' => 520, 'fees' => array( new Codrb_Fake_Fee_Item( 'Current label', 20 ) ) ) );
		$snapshot = codrb_snapshot_from_order( $legacy, 'Current label' );
		$this->assertSame( 500.0, $snapshot['prefee_total'] );
	}

	public function test_default_snapshot_defines_everything() {
		$snapshot = codrb_default_snapshot();
		foreach ( array( 'prefee_total', 'currency_decimals', 'lines', 'shipping_zone_id', 'shipping_method_ids', 'postcode', 'country', 'state', 'city', 'is_logged_in', 'roles', 'order_count', 'guest_order_count', 'history_unknown', 'email', 'cod_chosen', 'is_order_pay' ) as $key ) {
			$this->assertArrayHasKey( $key, $snapshot, "missing $key" );
		}
		$this->assertSame( 0.0, $snapshot['prefee_total'] );
		$this->assertSame( array(), $snapshot['lines'] );
		$this->assertNull( $snapshot['shipping_zone_id'] );
	}
}
