/**
 * Classic recalc trigger (no rule logic here — the server decides).
 *
 * Classic checkout does not refresh totals when the payment method changes,
 * so the COD fee would never appear in the review table. Nudge Woo's own
 * update flow on method switch; skipped on order-pay pages (no fee there).
 */
(function () {
	document.addEventListener( 'change', function ( event ) {
		if ( ! event.target || event.target.name !== 'payment_method' ) {
			return;
		}
		if ( document.body.classList.contains( 'woocommerce-order-pay' ) ) {
			return;
		}
		if ( window.jQuery ) {
			window.jQuery( document.body ).trigger( 'update_checkout' );
		}
	} );
})();
