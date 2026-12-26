// Order-pay scope (I3): zero NEW fee lines, pre-existing lines untouched, hiding applies.
import { test, expect } from '@playwright/test';
import { site, seedSettings, feeSettings, wp, loginAsAdmin, openOrderAdmin } from './helpers';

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

test('renaming the fee label keeps the pre-fee total on pay pages', async ({ page }) => {
	// Hide rule just above the goods total: only a fee counted as goods hides COD.
	seedSettings(feeSettings({
		codrb_fee_label: 'Old label',
		codrb_rules: [
			{ id: 'r1', type: 'cart_total', condition: 'above', amount: '510', message: '' },
		],
	}));
	const { productId, classicCheckoutUrl } = site();
	// Pending order with 500 of goods plus our marked 20 fee, as checkout leaves it.
	const id = wp([
		'wc', 'shop_order', 'create', '--user=admin', '--porcelain',
		`--line_items=[{"product_id":${productId},"quantity":1}]`,
		'--status=pending', '--payment_method=cod', '--payment_method_title=Cash on delivery',
		'--billing={"first_name":"Test","last_name":"Buyer","address_1":"221B Test Street","city":"New Delhi","postcode":"110001","country":"IN","email":"buyer@example.test","phone":"9999999999"}',
	]).trim();
	wp(['eval', `$o=wc_get_order(${(id || '').trim()});$f=new WC_Order_Item_Fee();$f->set_name("Old label");$f->set_total(20);$f->update_meta_data("_codrb_fee","yes");$o->add_item($f);$o->calculate_totals();$o->save();echo "FEE:".count($o->get_fees());`]);
	seedSettings({ codrb_fee_label: 'New label' });

	const key = wp(['eval', `echo wc_get_order(${(id || '').trim()})->get_order_key();`]);
	await page.goto(`${classicCheckoutUrl}order-pay/${id}/?pay_for_order=true&key=${key}`);
	await expect(page.locator('input[name="payment_method"][value="cod"]')).toHaveCount(1, { timeout: 20000 } as never);

	// The mark stays internal: it must not show on the order screen.
	await loginAsAdmin(page);
	await openOrderAdmin(page, id);
	expect(await page.locator('#wpbody-content').innerText()).not.toContain('_codrb_fee');
});
