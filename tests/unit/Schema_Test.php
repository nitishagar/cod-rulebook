<?php
/**
 * Settings contract tests: defaults complete, stored merge ignores unknowns.
 */

use PHPUnit\Framework\TestCase;

final class Codrb_Schema_Test extends TestCase {
	protected function tearDown(): void {
		$GLOBALS['codrb_test_options'] = array();
	}

	public function test_defaults_cover_every_key() {
		$defaults = codrb_default_settings();
		foreach ( array( 'codrb_schema_version', 'codrb_fee_enabled', 'codrb_fee_fixed', 'codrb_fee_percent', 'codrb_fee_min', 'codrb_fee_max', 'codrb_fee_label', 'codrb_fee_taxable', 'codrb_fee_tax_class', 'codrb_fee_zones', 'codrb_rules_operator', 'codrb_rules' ) as $key ) {
			$this->assertArrayHasKey( $key, $defaults, "missing $key" );
		}
		$this->assertSame( 'OR', $defaults['codrb_rules_operator'] );
		$this->assertSame( array(), $defaults['codrb_rules'] );
	}

	public function test_get_settings_merges_stored_over_defaults() {
		$GLOBALS['codrb_test_options'][ CODRB_OPTION ] = array(
			'codrb_fee_enabled' => 'yes',
			'codrb_fee_fixed'   => '25',
			'some_future_key'   => 'kept-out',
		);
		$settings                                      = codrb_get_settings();
		$this->assertSame( 'yes', $settings['codrb_fee_enabled'] );
		$this->assertSame( '25', $settings['codrb_fee_fixed'] );
		$this->assertSame( '', $settings['codrb_fee_percent'] );
		$this->assertArrayNotHasKey( 'some_future_key', $settings );
	}

	public function test_get_settings_repairs_bad_shapes() {
		$GLOBALS['codrb_test_options'][ CODRB_OPTION ] = array(
			'codrb_rules'          => 'not-an-array',
			'codrb_rules_operator' => 'XOR',
		);
		$settings                                      = codrb_get_settings();
		$this->assertSame( array(), $settings['codrb_rules'] );
		$this->assertSame( 'OR', $settings['codrb_rules_operator'] );
	}
}
