<?php
/**
 * Import tests: probe, scan, mapper, and merge on SYNTHETIC fixtures (Q1).
 */

use PHPUnit\Framework\TestCase;

final class Codrb_Import_Test extends TestCase {
	protected function setUp(): void {
		codrb_test_reset_env();
	}

	private function fixture( $name ) {
		$raw = file_get_contents( dirname( __DIR__ ) . '/fixtures/smart-cod/' . $name );
		$this->assertNotFalse( $raw );
		return json_decode( $raw, true );
	}

	public function test_candidate_keys_and_markers() {
		$this->assertNotEmpty( codrb_import_candidate_keys() );
		$this->assertTrue( codrb_import_looks_like_smart_cod( $this->fixture( 'options-row.json' ) ) );
		$this->assertFalse( codrb_import_looks_like_smart_cod( array( 'unrelated' => 1 ) ) );
		$this->assertFalse( codrb_import_looks_like_smart_cod( 'nope' ) );
	}

	public function test_probe_finds_candidate_key() {
		$GLOBALS['codrb_test_options']['smart_cod_settings'] = $this->fixture( 'options-row.json' );
		$source = codrb_import_source_from_probe();
		$this->assertTrue( $source['found'] );
		$this->assertSame( 'option:smart_cod_settings', $source['label'] );
		$this->assertSame( '30', $source['mapped']['settings']['codrb_fee_fixed'] );
	}

	public function test_probe_ignores_non_allowlisted_and_decoy_options() {
		$GLOBALS['codrb_test_options']['my_smart_cod_stuff']          = $this->fixture( 'options-row.json' );
		$GLOBALS['codrb_test_options']['ai_connector_openai_api_key'] = $this->fixture( 'options-row.json' );
		$source = codrb_import_source_from_probe();
		$this->assertFalse( $source['found'] );
		$this->assertSame( array( 'smart_cod_settings', 'woocommerce_smart_cod_settings', 'smartcod_settings', 'scod_settings', 'woo_smart_cod_settings' ), $GLOBALS['codrb_test_options_read'] );
		$this->assertNotContains( 'my_smart_cod_stuff', $GLOBALS['codrb_test_options_read'] );
		$this->assertNotContains( 'ai_connector_openai_api_key', $GLOBALS['codrb_test_options_read'] );
	}

	public function test_probe_nothing_found() {
		$GLOBALS['codrb_test_options']['unrelated_option'] = array( 'a' => 1 );
		$source = codrb_import_source_from_probe();
		$this->assertFalse( $source['found'] );
		$this->assertSame( array(), $source['mapped']['settings'] );
		$this->assertSame( array(), $source['mapped']['rules'] );
	}

	public function test_parse_json() {
		$this->assertSame( array( 'a' => 1 ), codrb_import_parse_json( '{"a": 1}' ) );
		$this->expectException( Exception::class );
		codrb_import_parse_json( '{oops' );
	}

	public function test_map_options_row() {
		$mapped = codrb_import_map_smart_cod( $this->fixture( 'options-row.json' ) );
		$this->assertSame(
			array(
				'codrb_fee_enabled' => 'yes',
				'codrb_fee_fixed'   => '30',
				'codrb_fee_percent' => '2',
				'codrb_fee_min'     => '',
				'codrb_fee_max'     => '100',
				'codrb_fee_label'   => 'COD charges',
				'codrb_fee_taxable' => 'no',
			),
			$mapped['settings']
		);
		$this->assertCount( 3, $mapped['rules'] );
		$this->assertSame( 'postcode', $mapped['rules'][0]['type'] );
		$this->assertSame( array( '302*', '110001-110010' ), $mapped['rules'][0]['patterns'] );
		$this->assertSame( 'cart_total', $mapped['rules'][1]['type'] );
		$this->assertSame( 'below', $mapped['rules'][1]['condition'] );
		$this->assertSame( '499', $mapped['rules'][1]['amount'] );
		$this->assertSame( 'user_role', $mapped['rules'][2]['type'] );
		$this->assertSame( array( 'subscriber' ), $mapped['rules'][2]['roles'] );
		$this->assertSame( array(), $mapped['skipped'] );
	}

	public function test_map_backup_upload_skips_bad_values() {
		$mapped = codrb_import_map_smart_cod( $this->fixture( 'backup-upload.json' ) );
		$this->assertSame( '25', $mapped['settings']['codrb_fee_fixed'] );
		$this->assertArrayNotHasKey( 'codrb_fee_max', $mapped['settings'] );
		$this->assertSame( 'yes', $mapped['settings']['codrb_fee_taxable'] );
		$this->assertCount( 1, $mapped['rules'] );
		$this->assertSame( 'postcode', $mapped['rules'][0]['type'] );
		$this->assertCount( 2, $mapped['skipped'] );
		$this->assertStringContainsString( 'cod_fee_max', $mapped['skipped'][0] );
		$this->assertStringContainsString( 'hide_cod_user_roles', $mapped['skipped'][1] );
	}

	public function test_map_ignores_unknown_keys_and_missing_lists() {
		$mapped = codrb_import_map_smart_cod( array( 'cod_fee_fixed' => '5', 'whatever' => 'x' ) );
		$this->assertSame( array( 'codrb_fee_fixed' => '5' ), $mapped['settings'] );
		$this->assertSame( array(), $mapped['rules'] );
		$this->assertSame( array(), $mapped['skipped'] );
	}

	public function test_coerce_checkbox() {
		$this->assertSame( 'yes', codrb_import_coerce_checkbox( 'yes' ) );
		$this->assertSame( 'yes', codrb_import_coerce_checkbox( true ) );
		$this->assertSame( 'yes', codrb_import_coerce_checkbox( '1' ) );
		$this->assertSame( 'no', codrb_import_coerce_checkbox( 'no' ) );
		$this->assertSame( 'no', codrb_import_coerce_checkbox( false ) );
		$this->assertSame( 'no', codrb_import_coerce_checkbox( '' ) );
		$this->assertSame( 'no', codrb_import_coerce_checkbox( '0' ) );
	}

	public function test_merge_overrides_settings_and_replaces_rules() {
		$current = array_merge(
			codrb_default_settings(),
			array(
				'enabled'       => 'yes',
				'codrb_fee_fixed' => '1',
				'codrb_rules'   => array( array( 'id' => 'old' ) ),
			)
		);
		$mapped  = array(
			'settings' => array( 'codrb_fee_fixed' => '30' ),
			'rules'    => array( array( 'id' => 'new' ) ),
			'skipped'  => array(),
		);
		$merged  = codrb_import_merge( $current, $mapped );
		$this->assertSame( 'yes', $merged['enabled'] );
		$this->assertSame( '30', $merged['codrb_fee_fixed'] );
		$this->assertSame( array( array( 'id' => 'new' ) ), $merged['codrb_rules'] );
	}

	public function test_merge_keeps_rules_when_none_mapped() {
		$current = array_merge( codrb_default_settings(), array( 'codrb_rules' => array( array( 'id' => 'old' ) ) ) );
		$merged  = codrb_import_merge( $current, array( 'settings' => array(), 'rules' => array(), 'skipped' => array() ) );
		$this->assertSame( array( array( 'id' => 'old' ) ), $merged['codrb_rules'] );
	}

	public function test_string_list() {
		$this->assertNull( codrb_import_string_list( null ) );
		$this->assertSame( array( 'a', 'b' ), codrb_import_string_list( "a,\n b " ) );
		$this->assertSame( array( 'x' ), codrb_import_string_list( array( ' x ', '' ) ) );
		$this->assertSame( array(), codrb_import_string_list( 42 ) );
	}

	public function test_map_from_json_skips_postcode_markup() {
		$raw    = json_encode( array( 'cod_fee_fixed' => '5', 'hide_cod_postcodes' => array( '302001', '<script>alert(1)</script>' ) ) );
		$mapped = codrb_import_map_smart_cod( codrb_import_parse_json( $raw ) );
		$this->assertSame( array( 'codrb_fee_fixed' => '5' ), $mapped['settings'] );
		$this->assertSame( array(), $mapped['rules'] );
		$this->assertNotEmpty( $mapped['skipped'] );
		$this->assertStringContainsString( 'hide_cod_postcodes', $mapped['skipped'][0] );
	}

	public function test_resolver_rejects_decoy_without_reading_option() {
		$GLOBALS['codrb_test_options']['ai_connector_openai_api_key'] = $this->fixture( 'options-row.json' );
		$resolved = codrb_import_resolve_option_source( 'ai_connector_openai_api_key' );
		$this->assertSame( 'gone', $resolved['status'] );
		$this->assertNotContains( 'ai_connector_openai_api_key', $GLOBALS['codrb_test_options_read'] );
	}

	public function test_apply_step_decoy_source_key_never_reads_option() {
		$GLOBALS['codrb_test_options']['ai_connector_openai_api_key'] = $this->fixture( 'options-row.json' );
		$_POST = array( 'source_key' => 'ai_connector_openai_api_key' );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		try {
			codrb_import_apply_step();
			$this->fail( 'expected redirect' );
		} catch ( Codrb_Test_Redirect $e ) {
			$this->assertStringContainsString( 'codrb_import=gone', $e->url );
		} finally {
			$_POST = array();
			unset( $_SERVER['REQUEST_METHOD'] );
		}
		$this->assertNotContains( 'ai_connector_openai_api_key', $GLOBALS['codrb_test_options_read'] );
	}

	public function test_apply_step_forged_payload_does_not_import() {
		$_POST = array(
			'payload' => json_encode(
				array(
					'cod_fee_fixed'      => '999',
					'hide_cod_postcodes' => array( '302001<script>alert(1)</script>' ),
				)
			),
		);
		$_SERVER['REQUEST_METHOD'] = 'POST';
		try {
			codrb_import_apply_step();
			$this->fail( 'expected redirect' );
		} catch ( Codrb_Test_Redirect $e ) {
			$this->assertStringContainsString( 'codrb_import=gone', $e->url );
		} finally {
			$_POST = array();
			unset( $_SERVER['REQUEST_METHOD'] );
		}
		$this->assertArrayNotHasKey( CODRB_OPTION, $GLOBALS['codrb_test_options'] );
	}

	public function test_apply_step_skips_bad_min_max_and_flags_redirect() {
		$GLOBALS['codrb_test_options'][ CODRB_OPTION ] = array_merge(
			codrb_default_settings(),
			array( 'codrb_fee_min' => '5', 'codrb_fee_max' => '50', 'codrb_fee_fixed' => '1' )
		);
		$GLOBALS['codrb_test_options']['smart_cod_settings'] = array(
			'cod_fee_fixed' => '30',
			'cod_fee_min'   => '100',
			'cod_fee_max'   => '10',
		);
		$_POST                     = array( 'source_key' => 'smart_cod_settings' );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		try {
			codrb_import_apply_step();
			$this->fail( 'expected redirect' );
		} catch ( Codrb_Test_Redirect $e ) {
			$this->assertStringContainsString( 'codrb_import=done', $e->url );
			$this->assertStringContainsString( 'codrb_minmax=skipped', $e->url );
		} finally {
			$_POST = array();
			unset( $_SERVER['REQUEST_METHOD'] );
		}
		$saved = $GLOBALS['codrb_test_options'][ CODRB_OPTION ];
		$this->assertSame( '30', $saved['codrb_fee_fixed'], 'everything else still imports' );
		$this->assertSame( '5', $saved['codrb_fee_min'] );
		$this->assertSame( '50', $saved['codrb_fee_max'] );

		// A valid imported pair still imports, with no skip flag.
		$GLOBALS['codrb_test_options']['smart_cod_settings'] = array(
			'cod_fee_fixed' => '30',
			'cod_fee_min'   => '2',
			'cod_fee_max'   => '40',
		);
		$_POST                     = array( 'source_key' => 'smart_cod_settings' );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		try {
			codrb_import_apply_step();
			$this->fail( 'expected redirect' );
		} catch ( Codrb_Test_Redirect $e ) {
			$this->assertStringContainsString( 'codrb_import=done', $e->url );
			$this->assertStringNotContainsString( 'codrb_minmax', $e->url );
		} finally {
			$_POST = array();
			unset( $_SERVER['REQUEST_METHOD'] );
		}
		$saved = $GLOBALS['codrb_test_options'][ CODRB_OPTION ];
		$this->assertSame( '2', $saved['codrb_fee_min'] );
		$this->assertSame( '40', $saved['codrb_fee_max'] );
	}

	public function test_result_notice_mentions_skipped_min_max() {
		$_GET = array(
			'page'         => 'codrb-settings',
			'codrb_import' => 'done',
			'codrb_mapped' => '3',
			'codrb_minmax' => 'skipped',
		);
		ob_start();
		codrb_import_result_notice();
		$out  = ob_get_clean();
		$_GET = array();
		$this->assertStringContainsString( 'minimum and maximum', $out );
		$this->assertStringContainsString( 'not imported', $out );
	}

	public function test_apply_step_after_upload_preview_imports_from_user_transient_and_deletes_it() {
		$GLOBALS['codrb_test_env']['user_id'] = 7;
		$mapped                               = codrb_import_map_smart_cod( $this->fixture( 'backup-upload.json' ) );
		codrb_import_store_upload_mapped( $mapped );
		$this->assertArrayHasKey( 'codrb_import_7', $GLOBALS['codrb_test_transients'] );
		$this->assertSame( 600, $GLOBALS['codrb_test_transients']['codrb_import_7']['expiration'] );
		$_POST = array();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		try {
			codrb_import_apply_step();
			$this->fail( 'expected redirect' );
		} catch ( Codrb_Test_Redirect $e ) {
			$this->assertStringContainsString( 'codrb_import=done', $e->url );
		} finally {
			$_POST = array();
			unset( $_SERVER['REQUEST_METHOD'] );
		}
		$saved = $GLOBALS['codrb_test_options'][ CODRB_OPTION ];
		$this->assertSame( '25', $saved['codrb_fee_fixed'] );
		$this->assertCount( 1, $saved['codrb_rules'] );
		$this->assertArrayNotHasKey( 'codrb_import_7', $GLOBALS['codrb_test_transients'] );
		$_POST = array();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		try {
			codrb_import_apply_step();
			$this->fail( 'expected redirect on consumed transient' );
		} catch ( Codrb_Test_Redirect $e ) {
			$this->assertStringContainsString( 'codrb_import=gone', $e->url );
		} finally {
			$_POST = array();
			unset( $_SERVER['REQUEST_METHOD'] );
		}
	}
}
