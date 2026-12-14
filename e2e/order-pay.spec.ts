// Order-pay scope (I3): zero NEW fee lines, pre-existing lines untouched, hiding applies.
import { test, expect } from '@playwright/test';
import { site, seedSettings, feeSettings, wp } from './helpers';

function orderFees(orderId: string): string {
	return wp(['wc', 'shop_order', 'get', orderId, '--field=fee_lines', '--format=json', '--user=admin']);
}

function makePendingCodOrder(postcode: string): { id: string; key: string } {
	const { productId } = site();
	const id = wp([
		'wc', 'shop_order', 'create', '--user=admin', '--porcelain',
		`--line_items=[{"product_id":${productId},"quantity":1}]`,
		'--status=pending', '--payment_method=cod', '--payment_method_title=Cash on delivery',
		`--billing={"first_name":"Test","last_name":"Buyer","address_1":"221B Test Street","city":"New Delhi","postcode":"${postcode}","country":"IN","email":"buyer@example.test","phone":"9999999999"}`,
	]);
	const key = wp(['eval', `echo wc_get_order(${(id || '').trim()})->get_order_key();`]);
	return { id: (id || '').trim(), key: (key || '').trim() };
}

test.beforeEach(async () => {
	seedSettings(feeSettings({
		codrb_rules: [
			{ id: 'r1', type: 'postcode', mode: 'in', patterns: ['302*'], message: 'No COD for this area.' },
		],
	}));
});

test('order-pay adds no fees and hides per order snapshot', async ({ page }) => {
	// Order-pay renders through the shortcode page (Woo's own /checkout/ is Blocks).
	const { classicCheckoutUrl } = site();
	const hidden = makePendingCodOrder('302010');
	const before = orderFees(hidden.id);
	await page.goto(`${classicCheckoutUrl}order-pay/${hidden.id}/?pay_for_order=true&key=${hidden.key}`);
	await expect(page.locator('input[name="payment_method"][value="cod"]')).toHaveCount(0, { timeout: 20000 } as never);
	expect(orderFees(hidden.id)).toBe(before);

	const shown = makePendingCodOrder('110001');
	await page.goto(`${classicCheckoutUrl}order-pay/${shown.id}/?pay_for_order=true&key=${shown.key}`);
	await expect(page.locator('input[name="payment_method"][value="cod"]')).toHaveCount(1, { timeout: 20000 } as never);
});
