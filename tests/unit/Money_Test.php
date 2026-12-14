<?php
/**
 * Money tests: fixed + percent, clamp order, rounding, zero-drop.
 */

use PHPUnit\Framework\TestCase;

final class Codrb_Money_Test extends TestCase {
	public function test_fixed_only() {
		$this->assertSame( 49.0, codrb_fee_amount( '49', '', 1000, '', '', 2 ) );
	}

	public function test_percent_only_on_prefee_base() {
		$this->assertSame( 20.0, codrb_fee_amount( '', '2', 1000, '', '', 2 ) );
	}

	public function test_fixed_plus_percent_then_clamp_then_round() {
		// 10 + 2.5% of 1001 = 35.025 -> clamp [5, 30] -> 30.00.
		$this->assertSame( 30.0, codrb_fee_amount( '10', '2.5', 1001, '5', '30', 2 ) );
		// Min clamp: 1 + 0% -> 1 -> min 5.
		$this->assertSame( 5.0, codrb_fee_amount( '1', '', 100, '5', '', 2 ) );
	}

	public function test_rounding_to_decimals() {
		$this->assertSame( 33.33, codrb_fee_amount( '', '3.333', 1000, '', '', 2 ) );
		$this->assertSame( 33.0, codrb_fee_amount( '', '3.333', 1000, '', '', 0 ) );
	}

	public function test_zero_and_negative_drop_to_zero() {
		$this->assertSame( 0.0, codrb_fee_amount( '', '', 1000, '', '', 2 ) );
		$this->assertSame( 0.0, codrb_fee_amount( '-5', '', 1000, '', '', 2 ) );
		$this->assertSame( 0.0, codrb_fee_amount( 'not-a-number', 'also-bad', 1000, '', '', 2 ) );
	}

	public function test_non_numeric_min_max_ignored() {
		$this->assertSame( 10.0, codrb_fee_amount( '10', '', 100, 'low', 'high', 2 ) );
	}
}
