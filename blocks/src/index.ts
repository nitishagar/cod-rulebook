/**
 * Blocks recalc trigger (no rule logic here — the server decides).
 *
 * Woo 11 sends no server request when the Blocks payment method changes, so
 * totals would never pick up the COD fee. This subscribes to the payment
 * store's active method and, on change, PUTs the method to the checkout
 * endpoint (recalc only) and refreshes the cart store from the response.
 *
 * Store key + selector verified against installed Woo 11.4
 * (assets/client/blocks/wc-blocks-data.js): `wc/store/payment`,
 * `getActivePaymentMethod`.
 */
import { subscribe, select, dispatch } from '@wordpress/data';
import apiFetch from '@wordpress/api-fetch';

const PAYMENT_STORE = 'wc/store/payment';
const CART_STORE = 'wc/store/cart';

type PaymentSelectors = {
	getActivePaymentMethod?: () => string;
};

type CartDispatchers = {
	invalidateResolutionForStore?: () => void;
};

function activeMethod(): string {
	try {
		const selectors = select( PAYMENT_STORE ) as unknown as PaymentSelectors;
		if ( selectors && typeof selectors.getActivePaymentMethod === 'function' ) {
			return selectors.getActivePaymentMethod() || '';
		}
	} catch ( e ) {
		// Store unavailable (not a Blocks checkout) — stay inert.
	}
	return '';
}

let lastMethod = '';
let inflight = false;

subscribe( () => {
	const current = activeMethod();
	if ( ! current || current === lastMethod || inflight ) {
		return;
	}
	lastMethod = current;
	inflight = true;
	apiFetch( {
		path: '/wc/store/v1/checkout?__experimental_calc_totals=true',
		method: 'PUT',
		data: { payment_method: current },
	} )
		.then( () => {
			try {
				const cart = dispatch( CART_STORE ) as unknown as CartDispatchers;
				if ( cart && typeof cart.invalidateResolutionForStore === 'function' ) {
					cart.invalidateResolutionForStore();
				}
			} catch ( e ) {
				// Cart store unavailable — nothing to refresh.
			}
		} )
		.catch( () => {
			// Recalc failed — leave totals as-is rather than flashing errors.
		} )
		.finally( () => {
			inflight = false;
		} );
} );
