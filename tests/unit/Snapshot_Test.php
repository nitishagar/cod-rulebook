<?php
/**
 * Snapshot tests: pre-fee composition and defined empty states.
 */

use PHPUnit\Framework\TestCase;

final class Codrb_Snapshot_Test extends TestCase {
	public function test_prefee_total_sums_parts() {
		$this->assertSame( 1150.5, codrb_prefee_total( 1000.0, 100.0, 40.5, 10.0 ) );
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
