<?php
/**
 * Settings sanitize tests: every callback incl. rejections (I6-save, I20-save).
 */

use PHPUnit\Framework\TestCase;

final class Codrb_Settings_Test extends TestCase {
	protected function setUp(): void {
		codrb_test_reset_env();
		$GLOBALS['codrb_test_env']['products']    = array( 12 => true );
		$GLOBALS['codrb_test_env']['terms']       = array( 5 => true );
		$GLOBALS['codrb_test_env']['zones']       = array( 0 => true, 3 => true );
		$GLOBALS['codrb_test_env']['tax_classes'] = array( 'reduced' );
		WC_Admin_Settings::reset_errors();
	}

	public function test_settings_hooks_registered() {
		$hooks = $GLOBALS['codrb_test_hooks'];
		$this->assertContains( 'codrb_cod_form_fields', $hooks['filter']['woocommerce_settings_api_form_fields_cod'] );
		$this->assertContains( 'codrb_cod_sanitized_fields', $hooks['filter']['woocommerce_settings_api_sanitized_fields_cod'] );
		$this->assertContains( 'codrb_admin_assets', $hooks['action']['admin_enqueue_scripts'] );
	}

	public function test_every_cod_form_field_has_default() {
		$fields  = codrb_cod_form_fields( array() );
		$missing = array();
		foreach ( $fields as $key => $field ) {
			if ( ! array_key_exists( 'default', $field ) ) {
				$missing[] = $key;
			}
		}
		$this->assertSame( array(), $missing );
	}

	public function test_checkbox() {
		$this->assertSame( 'yes', codrb_sanitize_checkbox( '1' ) );
		$this->assertSame( 'no', codrb_sanitize_checkbox( null ) );
		$this->assertSame( 'no', codrb_sanitize_checkbox( '' ) );
	}

	public function test_amount_accepts_empty_and_numbers() {
		$this->assertSame( '', codrb_sanitize_amount( '' ) );
		$this->assertSame( '', codrb_sanitize_amount( null ) );
		$this->assertSame( '20', codrb_sanitize_amount( '20' ) );
		$this->assertSame( '12.5', codrb_sanitize_amount( ' 12.5 ' ) );
		$this->assertSame( '0', codrb_sanitize_amount( '0' ) );
	}

	public function test_amount_rejects_text() {
		$this->expectException( Exception::class );
		codrb_sanitize_amount( 'abc' );
	}

	public function test_amount_rejects_negative() {
		$this->expectException( Exception::class );
		codrb_sanitize_amount( '-5' );
	}

	public function test_label_strips_and_rejects_empty() {
		$this->assertSame( 'Fee', codrb_sanitize_label( ' <b>Fee</b> ' ) );
		try {
			codrb_sanitize_label( '   ' );
			$this->fail( 'empty label must throw' );
		} catch ( Exception $e ) {
			$this->assertStringContainsString( 'label cannot be empty', $e->getMessage() );
		}
	}

	public function test_operator() {
		$this->assertSame( 'AND', codrb_sanitize_operator( 'AND' ) );
		$this->assertSame( 'OR', codrb_sanitize_operator( 'or' ) );
		try {
			codrb_sanitize_operator( 'XOR' );
			$this->fail( 'bad operator must throw' );
		} catch ( Exception $e ) {
			$this->assertStringContainsString( 'AND or OR', $e->getMessage() );
		}
	}

	public function test_tax_class() {
		$this->assertSame( '', codrb_sanitize_tax_class( '' ) );
		$this->assertSame( 'reduced', codrb_sanitize_tax_class( 'reduced' ) );
		try {
			codrb_sanitize_tax_class( 'nope' );
			$this->fail( 'unknown class must throw' );
		} catch ( Exception $e ) {
			$this->assertStringContainsString( 'tax class', $e->getMessage() );
		}
	}

	public function test_fee_zones_empty() {
		$this->assertSame( array(), codrb_sanitize_fee_zones( '' ) );
		$this->assertSame( array(), codrb_sanitize_fee_zones( null ) );
	}

	public function test_fee_zones_valid() {
		$clean = codrb_sanitize_fee_zones( '{"3": {"fixed": "10", "percent": ""}, "0": {"fixed": "", "percent": "1"}}' );
		$this->assertSame(
			array(
				3 => array( 'fixed' => '10', 'percent' => '' ),
				0 => array( 'fixed' => '', 'percent' => '1' ),
			),
			$clean
		);
	}

	public function test_fee_zones_rejects_bad_json() {
		$this->expectException( Exception::class );
		codrb_sanitize_fee_zones( '{nope' );
	}

	public function test_fee_zones_rejects_unknown_zone() {
		$this->expectException( Exception::class );
		codrb_sanitize_fee_zones( '{"9": {"fixed": "10", "percent": ""}}' );
	}

	public function test_fee_zones_rejects_bad_amount() {
		$this->expectException( Exception::class );
		codrb_sanitize_fee_zones( '{"3": {"fixed": "-2", "percent": ""}}' );
	}

	public function test_rules_empty_is_no_rules() {
		$this->assertSame( array(), codrb_sanitize_rules( '' ) );
		$this->assertSame( array(), codrb_sanitize_rules( null ) );
		$this->assertSame( array(), codrb_sanitize_rules( '[]' ) );
	}

	public function test_rules_valid_mixed_set() {
		$raw = json_encode(
			array(
				array(
					'id'        => 'r1',
					'type'      => 'cart_total',
					'condition' => 'below',
					'amount'    => '500',
					'message'   => 'Small <b>order</b>',
				),
				array(
					'type'     => 'postcode',
					'mode'     => 'in',
					'patterns' => array( '302001', '302010-302020', '1234*' ),
				),
				array(
					'id'   => 'r3',
					'type' => 'customer_type',
					'kind' => 'first_order',
				),
			)
		);
		$clean = codrb_sanitize_rules( $raw );
		$this->assertCount( 3, $clean );
		$this->assertSame( 'below', $clean[0]['condition'] );
		$this->assertSame( '500', $clean[0]['amount'] );
		$this->assertSame( 'Small order', $clean[0]['message'] );
		$this->assertSame( 'r2', $clean[1]['id'] );
		$this->assertSame( array( '302001', '302010-302020', '1234*' ), $clean[1]['patterns'] );
		$this->assertSame( 'first_order', $clean[2]['kind'] );
	}

	public function test_rules_rejects_bad_json() {
		$this->expectException( Exception::class );
		codrb_sanitize_rules( '[oops' );
	}

	public function test_rules_rejects_unknown_type() {
		$this->expectException( Exception::class );
		codrb_sanitize_rules( '[{"type": "telepathy"}]' );
	}

	public function test_rules_rejects_bad_cart_total() {
		try {
			codrb_sanitize_rules( '[{"type": "cart_total", "condition": "around", "amount": "5"}]' );
			$this->fail( 'bad condition must throw' );
		} catch ( Exception $e ) {
			$this->assertStringContainsString( 'rule 1', $e->getMessage() );
		}
		try {
			codrb_sanitize_rules( '[{"type": "cart_total", "condition": "above", "amount": "-5"}]' );
			$this->fail( 'negative amount must throw' );
		} catch ( Exception $e ) {
			$this->assertStringContainsString( 'rule 1', $e->getMessage() );
		}
	}

	public function test_rules_product_ids_must_exist() {
		$clean = codrb_sanitize_rules( '[{"type": "products", "mode": "any_present", "ids": [12, "12"]}]' );
		$this->assertSame( array( 12 ), $clean[0]['ids'] );
		try {
			codrb_sanitize_rules( '[{"type": "products", "mode": "any_present", "ids": [12, 99]}]' );
			$this->fail( 'unknown product must throw' );
		} catch ( Exception $e ) {
			$this->assertStringContainsString( '99', $e->getMessage() );
		}
		try {
			codrb_sanitize_rules( '[{"type": "categories", "mode": "none_present", "ids": [7]}]' );
			$this->fail( 'unknown category must throw' );
		} catch ( Exception $e ) {
			$this->assertStringContainsString( '7', $e->getMessage() );
		}
		$clean = codrb_sanitize_rules( '[{"type": "categories", "mode": "none_present", "ids": [5]}]' );
		$this->assertSame( array( 5 ), $clean[0]['ids'] );
	}

	public function test_rules_zone_ids_allow_zero_and_reject_unknown() {
		$clean = codrb_sanitize_rules( '[{"type": "shipping_zone", "mode": "in", "zone_ids": ["0", 3]}]' );
		$this->assertSame( array( '0', '3' ), $clean[0]['zone_ids'] );
		$this->expectException( Exception::class );
		codrb_sanitize_rules( '[{"type": "shipping_zone", "mode": "in", "zone_ids": [9]}]' );
	}

	public function test_rules_method_state_city_tokens() {
		$clean = codrb_sanitize_rules( '[{"type": "shipping_method", "mode": "not_in", "method_ids": ["flat_rate", "flat_rate:3"]}]' );
		$this->assertSame( array( 'flat_rate', 'flat_rate:3' ), $clean[0]['method_ids'] );
		$clean = codrb_sanitize_rules( '[{"type": "city", "mode": "in", "values": [" Jaipur ", ""]}]' );
		$this->assertSame( array( 'Jaipur' ), $clean[0]['values'] );
		$this->expectException( Exception::class );
		codrb_sanitize_rules( '[{"type": "state", "mode": "in", "values": []}]' );
	}

	public function test_rules_postcode_rejects_abc_def() {
		try {
			codrb_sanitize_rules( '[{"type": "postcode", "mode": "in", "patterns": ["abc-def"]}]' );
			$this->fail( 'abc-def must throw' );
		} catch ( Exception $e ) {
			$this->assertStringContainsString( 'abc-def', $e->getMessage() );
		}
	}

	public function test_rules_postcode_rejects_reversed_range() {
		$this->expectException( Exception::class );
		codrb_sanitize_rules( '[{"type": "postcode", "mode": "in", "patterns": ["302020-302001"]}]' );
	}

	public function test_rules_postcode_caps_and_empties() {
		try {
			codrb_sanitize_rules( '[{"type": "postcode", "mode": "in", "patterns": ["  ", ""]}]' );
			$this->fail( 'empty patterns must throw' );
		} catch ( Exception $e ) {
			$this->assertStringContainsString( 'at least one postcode', $e->getMessage() );
		}
		$many = array();
		for ( $i = 0; $i < CODRB_MAX_PATTERNS + 1; $i++ ) {
			$many[] = (string) ( 100000 + $i );
		}
		try {
			codrb_sanitize_rules( json_encode( array( array( 'type' => 'postcode', 'mode' => 'in', 'patterns' => $many ) ) ) );
			$this->fail( 'over-cap patterns must throw' );
		} catch ( Exception $e ) {
			$this->assertStringContainsString( '5000', $e->getMessage() );
		}
	}

	public function test_rules_country_codes_coerced_and_checked() {
		$clean = codrb_sanitize_rules( '[{"type": "country", "mode": "in", "values": ["in", "AE"]}]' );
		$this->assertSame( array( 'IN', 'AE' ), $clean[0]['values'] );
		$this->expectException( Exception::class );
		codrb_sanitize_rules( '[{"type": "country", "mode": "in", "values": ["XYZ"]}]' );
	}

	public function test_rules_user_role_modes() {
		$clean = codrb_sanitize_rules( '[{"type": "user_role", "mode": "guest"}]' );
		$this->assertSame( array(), $clean[0]['roles'] );
		$clean = codrb_sanitize_rules( '[{"type": "user_role", "mode": "in", "roles": ["Customer", ""]}]' );
		$this->assertSame( array( 'customer' ), $clean[0]['roles'] );
		$this->expectException( Exception::class );
		codrb_sanitize_rules( '[{"type": "user_role", "mode": "in", "roles": []}]' );
	}

	public function test_rules_customer_type_and_virtual() {
		$clean = codrb_sanitize_rules( '[{"type": "virtual", "scope": "only"}]' );
		$this->assertSame( 'only', $clean[0]['scope'] );
		$this->expectException( Exception::class );
		codrb_sanitize_rules( '[{"type": "customer_type", "kind": "vip"}]' );
	}

	public function test_rules_cap() {
		$many = array();
		for ( $i = 0; $i < CODRB_MAX_RULES + 1; $i++ ) {
			$many[] = array( 'type' => 'virtual', 'scope' => 'contains' );
		}
		$this->expectException( Exception::class );
		codrb_sanitize_rules( json_encode( $many ) );
	}

	public function test_min_max_violation_restores_and_reports() {
		$GLOBALS['codrb_test_options'][ CODRB_OPTION ] = array_merge(
			codrb_default_settings(),
			array( 'codrb_fee_min' => '5', 'codrb_fee_max' => '50' )
		);
		$out = codrb_cod_sanitized_fields(
			array(
				'codrb_fee_min'   => '100',
				'codrb_fee_max'   => '10',
				'codrb_fee_fixed' => '20',
			)
		);
		$this->assertSame( '5', $out['codrb_fee_min'] );
		$this->assertSame( '50', $out['codrb_fee_max'] );
		$this->assertSame( '20', $out['codrb_fee_fixed'] );
		$this->assertCount( 1, WC_Admin_Settings::$errors );
		$this->assertStringContainsString( 'minimum fee is above the maximum', WC_Admin_Settings::$errors[0] );
	}

	public function test_screen_save_applies_post_over_stored() {
		$stored = array_merge(
			codrb_default_settings(),
			array(
				'enabled'         => 'yes',
				'codrb_fee_fixed' => '20',
				'codrb_rules'     => array(),
			)
		);
		list( $merged, $errors ) = codrb_settings_save_post(
			array(
				'codrb_fee_enabled' => '1',
				'codrb_fee_fixed'   => '25',
				'codrb_fee_label'   => 'COD fee',
				'codrb_rules'       => '[{"type": "virtual", "scope": "only"}]',
			),
			$stored
		);
		$this->assertSame( array(), $errors );
		$this->assertSame( 'yes', $merged['enabled'] );
		$this->assertSame( 'yes', $merged['codrb_fee_enabled'] );
		$this->assertSame( 'no', $merged['codrb_fee_taxable'] );
		$this->assertSame( '25', $merged['codrb_fee_fixed'] );
		$this->assertSame( 'COD fee', $merged['codrb_fee_label'] );
		$this->assertSame( 'only', $merged['codrb_rules'][0]['scope'] );
	}

	public function test_screen_save_rejects_bad_fields_and_keeps_old() {
		$stored = array_merge( codrb_default_settings(), array( 'codrb_fee_fixed' => '20' ) );
		list( $merged, $errors ) = codrb_settings_save_post(
			array(
				'codrb_fee_fixed' => 'abc',
				'codrb_fee_min'   => '100',
				'codrb_fee_max'   => '10',
			),
			$stored
		);
		$this->assertSame( '20', $merged['codrb_fee_fixed'] );
		$this->assertSame( '', $merged['codrb_fee_min'] );
		$this->assertSame( '', $merged['codrb_fee_max'] );
		$this->assertCount( 2, $errors );
	}

	public function test_min_max_ok_passes_through() {
		$in  = array( 'codrb_fee_min' => '5', 'codrb_fee_max' => '50' );
		$out = codrb_cod_sanitized_fields( $in );
		$this->assertSame( $in, $out );
		$this->assertSame( array(), WC_Admin_Settings::$errors );
		$out = codrb_cod_sanitized_fields( array( 'codrb_fee_min' => '', 'codrb_fee_max' => '50' ) );
		$this->assertSame( '', $out['codrb_fee_min'] );
	}

	public function test_postcode_patterns_reject_markup() {
		try {
			codrb_sanitize_rules( '[{"type":"postcode","mode":"in","patterns":["302001<script>alert(1)</script>"]}]' );
			$this->fail( 'markup postcode pattern must throw' );
		} catch ( Exception $e ) {
			$this->assertStringContainsString( 'postcode', $e->getMessage() );
		}
		$stored = array_merge(
			codrb_default_settings(),
			array( 'codrb_rules' => array( array( 'id' => 'r1', 'type' => 'virtual', 'scope' => 'only', 'message' => '' ) ) )
		);
		$post = codrb_settings_posted_fields(
			array( 'codrb_rules' => json_encode( array( array( 'type' => 'postcode', 'mode' => 'in', 'patterns' => array( '302001<b>x</b>' ) ) ) ) )
		);
		list( $merged, $errors ) = codrb_settings_save_post( $post, $stored );
		$this->assertNotEmpty( $errors );
		$this->assertSame( $stored['codrb_rules'], $merged['codrb_rules'] );
		$post = codrb_settings_posted_fields(
			array( 'codrb_rules' => json_encode( array( array( 'type' => 'postcode', 'mode' => 'in', 'patterns' => array( '302001<script>alert(1)</script>' ) ) ) ) )
		);
		list( $merged, $errors ) = codrb_settings_save_post( $post, $stored );
		$this->assertNotEmpty( $errors );
		$this->assertSame( $stored['codrb_rules'], $merged['codrb_rules'] );
	}

	public function test_posted_fields_extractor_drops_unknown_and_sanitizes() {
		$post = codrb_settings_posted_fields(
			array(
				'codrb_fee_fixed'   => ' 25 ',
				'codrb_fee_label'   => ' <b>Fee</b> ',
				'codrb_fee_enabled' => '1',
				'codrb_rules'       => '[]',
				'evil_key'          => 'do not pass',
			)
		);
		$this->assertSame( array( 'codrb_fee_enabled', 'codrb_fee_fixed', 'codrb_fee_label', 'codrb_rules' ), array_keys( $post ) );
		$this->assertSame( '25', $post['codrb_fee_fixed'] );
		$this->assertSame( 'Fee', $post['codrb_fee_label'] );
		$this->assertArrayNotHasKey( 'evil_key', $post );
	}

	public function test_cod_form_fields_omit_json_boxes_and_link_to_rulebook() {
		$fields = codrb_cod_form_fields( array() );
		$this->assertArrayNotHasKey( 'codrb_fee_zones', $fields, 'stored arrays cannot render on the PHP COD screen' );
		$this->assertArrayNotHasKey( 'codrb_rules', $fields, 'stored arrays cannot render on the PHP COD screen' );
		$this->assertArrayHasKey( 'codrb_rulebook_link', $fields );
		$this->assertStringContainsString( 'codrb-settings', $fields['codrb_rulebook_link']['description'] );
		$this->assertArrayHasKey( 'codrb_rules_operator', $fields, 'scalar fields stay on the COD screen' );
	}

	public function test_cod_screen_save_preserves_stored_zones_and_rules() {
		$zones = array( 3 => array( 'fixed' => '5', 'percent' => '' ) );
		$rules = array( array( 'id' => 'r1', 'type' => 'virtual', 'scope' => 'only', 'message' => '' ) );
		$GLOBALS['codrb_test_options'][ CODRB_OPTION ] = array_merge(
			codrb_default_settings(),
			array(
				'codrb_fee_fixed' => '20',
				'codrb_fee_zones' => $zones,
				'codrb_rules'     => $rules,
			)
		);
		// Simulate Woo's process_admin_options(): init_settings() loads the
		// stored container, then only keys present in form_fields() are
		// rewritten from POST (missing input falls back to the field
		// default, exactly like get_field_value()).
		$fields   = codrb_cod_form_fields( array() );
		$settings = get_option( CODRB_OPTION, array() );
		$post     = array();
		foreach ( $fields as $key => $field ) {
			if ( ! is_array( $field ) || ! isset( $field['type'] ) || 'title' === $field['type'] ) {
				continue;
			}
			$raw = array_key_exists( $key, $post ) ? $post[ $key ] : ( isset( $field['default'] ) ? $field['default'] : '' );
			try {
				$settings[ $key ] = call_user_func( $field['sanitize_callback'], $raw );
			} catch ( Exception $e ) {
				// Woo keeps the old value when a sanitizer throws.
			}
		}
		$this->assertSame( $zones, $settings['codrb_fee_zones'] );
		$this->assertSame( $rules, $settings['codrb_rules'] );
	}

	public function test_min_max_violation_with_empty_storage_clears_both() {
		list( $settings, $error ) = codrb_check_min_max(
			array( 'codrb_fee_min' => '100', 'codrb_fee_max' => '10' ),
			array()
		);
		$this->assertSame( '', $settings['codrb_fee_min'] );
		$this->assertSame( '', $settings['codrb_fee_max'] );
		$this->assertNotNull( $error );
	}

	public function test_min_max_violation_with_partial_storage() {
		list( $settings, $error ) = codrb_check_min_max(
			array( 'codrb_fee_min' => '100', 'codrb_fee_max' => '10' ),
			array( 'codrb_fee_min' => '5' )
		);
		$this->assertSame( '5', $settings['codrb_fee_min'] );
		$this->assertSame( '', $settings['codrb_fee_max'] );
		$this->assertNotNull( $error );
	}

	public function test_tax_class_options_use_slugs_with_name_labels() {
		$GLOBALS['codrb_test_env']['tax_classes'] = array( 'Reduced rate', 'Zero rate', 'books' );
		$fields = codrb_cod_form_fields( array() );
		$this->assertSame(
			array(
				''             => 'Standard',
				'reduced-rate' => 'Reduced rate',
				'zero-rate'    => 'Zero rate',
				'books'        => 'books',
			),
			$fields['codrb_fee_tax_class']['options']
		);
	}

	public function test_tax_class_sanitizer_accepts_slugs_and_legacy_names() {
		$GLOBALS['codrb_test_env']['tax_classes'] = array( 'Reduced rate', 'books' );
		$this->assertSame( 'reduced-rate', codrb_sanitize_tax_class( 'reduced-rate' ) );
		$this->assertSame( 'reduced-rate', codrb_sanitize_tax_class( 'Reduced rate' ) );
		$this->assertSame( 'books', codrb_sanitize_tax_class( 'books' ), 'lowercase names stored by earlier versions stay valid' );
		try {
			codrb_sanitize_tax_class( 'nope' );
			$this->fail( 'unknown class must throw' );
		} catch ( Exception $e ) {
			$this->assertStringContainsString( 'tax class', $e->getMessage() );
		}
	}

	public function test_tax_class_row_uses_slug_values() {
		$GLOBALS['codrb_test_env']['tax_classes'] = array( 'Reduced rate', 'books' );
		ob_start();
		codrb_render_tax_class_row( 'reduced-rate' );
		$out = ob_get_clean();
		$this->assertStringContainsString( 'value="reduced-rate" selected="selected"', $out );
		$this->assertStringContainsString( '>Reduced rate</option>', $out );
		ob_start();
		codrb_render_tax_class_row( 'books' );
		$legacy = ob_get_clean();
		$this->assertStringContainsString( 'value="books" selected="selected"', $legacy );
	}
}
