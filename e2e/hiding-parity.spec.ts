// Hiding parity: the same carts hide/show COD identically on both checkouts.
import { test, expect } from '@playwright/test';
import { site, seedSettings, feeSettings, addProductToCart, fillBlocksContact, fillBlocksAddress, fillClassicAddress } from './helpers';

const HIDE_RULES = [
	{ id: 'r1', type: 'postcode', mode: 'in', patterns: ['302*'], message: 'No COD for this area.' },
];

test.beforeEach(async () => {
	seedSettings(feeSettings({ codrb_rules: HIDE_RULES }));
});

test('matching postcode hides COD on classic checkout only', async ({ page }) => {
	const { classicCheckoutUrl } = site();
	await addProductToCart(page);
	await page.goto(classicCheckoutUrl);
	await fillClassicAddress(page, '302010');
	await expect(page.locator('input[name="payment_method"][value="cod"]')).toHaveCount(0, { timeout: 20000 } as never);
	await fillClassicAddress(page, '110001');
	await expect(page.locator('input[name="payment_method"][value="cod"]')).toHaveCount(1, { timeout: 20000 } as never);
});

test('matching postcode hides COD on blocks checkout only', async ({ page }) => {
	const { blocksCheckoutUrl } = site();
	await addProductToCart(page);
	await page.goto(blocksCheckoutUrl);
	await fillBlocksContact(page);
	await fillBlocksAddress(page, '302010');
	await expect(page.getByRole('radio', { name: /cash on delivery/i })).toHaveCount(0, { timeout: 20000 } as never);
	await fillBlocksAddress(page, '110001');
	await expect(page.getByRole('radio', { name: /cash on delivery/i })).toHaveCount(1, { timeout: 20000 } as never);
});
