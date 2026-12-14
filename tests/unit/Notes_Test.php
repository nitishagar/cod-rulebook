<?php
/**
 * Order note tests: content, flag persistence, marker second check.
 */

use PHPUnit\Framework\TestCase;

final class Codrb_Notes_Test extends TestCase {
	protected function setUp(): void {
		codrb_test_reset_env();
		Codrb_Fake_Order::reset_store();
		$GLOBALS['codrb_test_options'][ CODRB_OPTION ] = codrb_default_settings();
	}

	public function test_cod_order_gets_note_flag_and_save() {
		$order = new Codrb_Fake_Order( 11, array( 'payment_method' => 'cod', 'total' => 500 ) );
		codrb_maybe_add_order_note( $order );
		$notes = Codrb_Fake_Order::search_notes( 11, '' );
		$this->assertCount( 1, $notes );
		$this->assertStringStartsWith( CODRB_NOTE_MARKER, $notes[0] );
		$this->assertSame( '1', $order->get_meta( CODRB_NOTE_FLAG ) );
		$this->assertSame( 1, $order->save_calls, 'flag write must be followed by save_meta_data (R3-2)' );
	}

	public function test_sequential_double_create_writes_one_note() {
		$first = new Codrb_Fake_Order( 12, array( 'payment_method' => 'cod', 'total' => 500 ) );
		codrb_maybe_add_order_note( $first );
		// Fresh instance = separate request: only persisted state is visible.
		$second = new Codrb_Fake_Order( 12, array( 'payment_method' => 'cod', 'total' => 500 ) );
		codrb_maybe_add_order_note( $second );
		$this->assertCount( 1, Codrb_Fake_Order::search_notes( 12, '' ), 'second sequential fire must short-circuit on the flag (I16)' );
	}

	public function test_marker_without_flag_writes_no_duplicate() {
		$seed = new Codrb_Fake_Order( 13, array( 'payment_method' => 'cod', 'total' => 500 ) );
		$seed->add_order_note( CODRB_NOTE_MARKER . ' older note.' );
		$fresh = new Codrb_Fake_Order( 13, array( 'payment_method' => 'cod', 'total' => 500 ) );
		codrb_maybe_add_order_note( $fresh );
		$this->assertCount( 1, Codrb_Fake_Order::search_notes( 13, '' ), 'marker second check must prevent duplicates (R3-2)' );
	}

	public function test_non_cod_orders_get_no_note() {
		$order = new Codrb_Fake_Order( 14, array( 'payment_method' => 'stripe', 'total' => 500 ) );
		codrb_maybe_add_order_note( $order );
		$this->assertCount( 0, Codrb_Fake_Order::search_notes( 14, '' ) );
		$this->assertSame( 0, $order->save_calls );
	}

	public function test_note_names_fee_and_rules() {
		$GLOBALS['codrb_test_options'][ CODRB_OPTION ] = array_merge(
			codrb_default_settings(),
			array(
				'codrb_fee_enabled' => 'yes',
				'codrb_fee_fixed'   => '20',
				'codrb_fee_label'   => 'COD fee',
			)
		);
		$order = new Codrb_Fake_Order( 15, array( 'payment_method' => 'cod', 'total' => 500 ) );
		codrb_maybe_add_order_note( $order );
		$notes = Codrb_Fake_Order::search_notes( 15, '' );
		$this->assertCount( 1, $notes );
		$this->assertStringContainsString( 'COD fee', $notes[0] );
		$this->assertStringContainsString( '20', $notes[0] );
	}
}
