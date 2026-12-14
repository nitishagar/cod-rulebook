<?php
/**
 * Order notes — explain every COD order (I10), retry-safe (I16).
 *
 * Notes attach post-save: Classic on `woocommerce_checkout_order_created`,
 * Blocks on `woocommerce_store_api_checkout_order_processed`. COD-method
 * orders only. Sequential check-then-write on the `_codrb_note_added` flag
 * plus a note-marker second check; the flag write is followed by an
 * explicit `save_meta_data()` (load-bearing: without it the flag stays
 * in-memory and retries duplicate the note).
 *
 * @package Cod_Rulebook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Meta flag marking orders that already carry our note.
 */
const CODRB_NOTE_FLAG = '_codrb_note_added';

/**
 * Marker text identifying our note content (second dedupe check).
 */
const CODRB_NOTE_MARKER = 'COD Rulebook:';

/**
 * Maybe attach the explanation note to a new order.
 *
 * @param object $order WC_Order.
 */
function codrb_maybe_add_order_note( $order ) {
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_payment_method' ) ) {
		return;
	}
	if ( 'cod' !== $order->get_payment_method() ) {
		return;
	}
	if ( method_exists( $order, 'get_meta' ) && $order->get_meta( CODRB_NOTE_FLAG ) ) {
		return;
	}
	if ( codrb_note_marker_present( $order ) ) {
		return;
	}
	$settings               = codrb_get_settings();
	$snapshot               = codrb_snapshot_from_order( $order, (string) $settings['codrb_fee_label'] );
	$snapshot['cod_chosen'] = true;
	$result                 = codrb_evaluate( $snapshot, $settings );
	$parts                  = $result['notes'];
	if ( $result['hide'] ) {
		$parts[] = 'COD was hidden by a rule at note time; order placed anyway.';
	}
	if ( empty( $parts ) ) {
		$parts[] = 'No fee or hide rules matched.';
	}
	$order->add_order_note( CODRB_NOTE_MARKER . ' ' . implode( ' ', $parts ) );
	if ( method_exists( $order, 'update_meta_data' ) ) {
		$order->update_meta_data( CODRB_NOTE_FLAG, '1' );
	}
	if ( method_exists( $order, 'save_meta_data' ) ) {
		$order->save_meta_data();
	}
}

/**
 * Whether any existing note already carries our marker.
 *
 * @param object $order WC_Order.
 * @return bool
 */
function codrb_note_marker_present( $order ) {
	if ( ! method_exists( $order, 'get_id' ) || ! function_exists( 'wc_get_order_notes' ) ) {
		return false;
	}
	try {
		$notes = wc_get_order_notes(
			array(
				'order_id' => $order->get_id(),
				'type'     => 'internal',
				'search'   => CODRB_NOTE_MARKER,
			)
		);
	} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- absent marker check degrades to flag-only.
		return false;
	}
	return is_array( $notes ) && count( $notes ) > 0;
}

add_action( 'woocommerce_checkout_order_created', 'codrb_maybe_add_order_note' );
add_action( 'woocommerce_store_api_checkout_order_processed', 'codrb_maybe_add_order_note' );
