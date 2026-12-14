// Listing screenshots → assets-src/. Skipped in normal runs; use npm run screenshots.
import { test, expect } from '@playwright/test';
import * as fs from 'fs';
import { site, wp, seedSettings, feeSettings, addProductToCart, fillClassicAddress, fillBlocksContact, fillBlocksAddress, loginAsAdmin, selectBlocksMethod } from './helpers';

test.use({ viewport: { width: 1280, height: 900 } });

test.beforeEach(async () => {
	test.skip(process.env.SCREENSHOTS !== '1', 'screenshot run only');
});

const RULES = [
	{ id: 'r1', type: 'postcode', mode: 'in', patterns: ['302*'], message: 'No COD for this area.' },
	{ id: 'r2', type: 'cart_total', condition: 'below', amount: '499', message: 'Below free-COD threshold.' },
];

test('shot 1: settings screen', async ({ page }) => {
	seedSettings(feeSettings({ codrb_fee_enabled: 'yes', codrb_rules: RULES }));
	await loginAsAdmin(page);
	await page.goto('/wp-admin/admin.php?page=codrb-settings');
	await expect(page.locator('.codrb-rules .codrb-rule')).toHaveCount(2, { timeout: 20000 });
	await page.locator('text=Hide-COD rules').scrollIntoViewIfNeeded();
	await page.screenshot({ path: 'assets-src/screenshot-1.png' });
});

test('shot 2: classic checkout fee', async ({ page }) => {
	seedSettings(feeSettings({ codrb_fee_enabled: 'yes' }));
	const { classicCheckoutUrl } = site();
	await addProductToCart(page);
	await page.goto(classicCheckoutUrl);
	await fillClassicAddress(page);
	await page.locator('label[for="payment_method_cod"]').click();
	const review = page.locator('#order_review');
	await expect(review.getByText('Cash on delivery fee').first()).toBeVisible({ timeout: 20000 });
	await review.scrollIntoViewIfNeeded();
	await page.screenshot({ path: 'assets-src/screenshot-2.png' });
});

test('shot 3: blocks hides COD for blocked postcode', async ({ page }) => {
	seedSettings(feeSettings({
		codrb_fee_enabled: 'yes',
		codrb_rules: [{ id: 'r1', type: 'postcode', mode: 'in', patterns: ['302*'], message: '' }],
	}));
	const { blocksCheckoutUrl } = site();
	await addProductToCart(page);
	await page.goto(blocksCheckoutUrl);
	await fillBlocksContact(page);
	await fillBlocksAddress(page, '302010');
	await selectBlocksMethod(page, /direct bank transfer/i);
	await expect(page.getByRole('radio', { name: /cash on delivery/i })).toHaveCount(0, { timeout: 20000 });
	await page.locator('.wc-block-checkout__payment-method').first().scrollIntoViewIfNeeded().catch(() => {});
	await page.screenshot({ path: 'assets-src/screenshot-3.png' });
});

test('shot 4: import preview', async ({ page }) => {
	wp(['option', 'update', 'smart_cod_settings', fs.readFileSync('tests/fixtures/smart-cod/options-row.json', 'utf8'), '--format=json']);
	await loginAsAdmin(page);
	await page.goto('/wp-admin/admin.php?page=codrb-settings');
	await page.getByRole('link', { name: 'Preview Smart COD import' }).click();
	await expect(page.getByText('Source: option:smart_cod_settings')).toBeVisible({ timeout: 20000 });
	await page.screenshot({ path: 'assets-src/screenshot-4.png' });
	try {
		wp(['option', 'delete', 'smart_cod_settings']);
	} catch {
		// Already gone.
	}
});
