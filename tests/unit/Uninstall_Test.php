<?php
/**
 * Uninstall cleanup tests: only COD Rulebook keys are removed from shared data.
 */

use PHPUnit\Framework\TestCase;

final class Codrb_Uninstall_Test extends TestCase {
	protected function setUp(): void {
		codrb_test_reset_env();
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'cod-rulebook/cod-rulebook.php' );
		}
		require_once dirname( __DIR__, 2 ) . '/uninstall.php';
	}

	public function test_uninstall_removes_only_plugin_keys_and_preserves_woo_data() {
		$GLOBALS['codrb_test_options'][ CODRB_OPTION ] = array(
			'enabled'           => 'yes',
			'title'             => 'Cash on delivery',
			'codrb_schema_version' => 1,
			'codrb_fee_enabled' => 'yes',
			'codrb_rules'       => array( array( 'id' => 'r1' ) ),
			'unrelated_key'     => 'keep-me',
		);
		codrb_uninstall_cleanup();
		$this->assertSame(
			array(
				'enabled'       => 'yes',
				'title'         => 'Cash on delivery',
				'unrelated_key' => 'keep-me',
			),
			$GLOBALS['codrb_test_options'][ CODRB_OPTION ]
		);
	}

	public function test_uninstall_leaves_non_plugin_option_unchanged() {
		$original                                   = array(
			'enabled' => 'yes',
			'title'   => 'Cash on delivery',
		);
		$GLOBALS['codrb_test_options'][ CODRB_OPTION ] = $original;
		codrb_uninstall_cleanup();
		$this->assertSame( $original, $GLOBALS['codrb_test_options'][ CODRB_OPTION ] );
	}

	public function test_uninstall_ignores_missing_and_non_array_option() {
		$this->assertArrayNotHasKey( CODRB_OPTION, $GLOBALS['codrb_test_options'] );
		codrb_uninstall_cleanup();
		$this->assertArrayNotHasKey( CODRB_OPTION, $GLOBALS['codrb_test_options'] );

		$GLOBALS['codrb_test_options'][ CODRB_OPTION ] = 'not-an-array';
		codrb_uninstall_cleanup();
		$this->assertSame( 'not-an-array', $GLOBALS['codrb_test_options'][ CODRB_OPTION ] );
	}
}
