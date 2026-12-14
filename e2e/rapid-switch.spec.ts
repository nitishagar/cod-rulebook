// Fee-timing race: rapid method switches converge to exactly one correct fee line.
import { test, expect } from '@playwright/test';
import { site, seedSettings, feeSettings, addProductToCart, fillBlocksContact, fillBlocksAddress, selectBlocksMethod } from './helpers';

test.beforeEach(async () => {
	seedSettings(feeSettings());
});

test('rapid switches leave one fee line', async ({ page }) => {
	const { blocksCheckoutUrl } = site();
	await addProductToCart(page);
	await page.goto(blocksCheckoutUrl);
	await fillBlocksContact(page);
	await fillBlocksAddress(page);

	await selectBlocksMethod(page, /direct bank transfer|cheque/i);
	for (let i = 0; i < 5; i++) {
		await selectBlocksMethod(page, /cash on delivery/i);
		await selectBlocksMethod(page, /direct bank transfer|cheque/i);
	}
	await selectBlocksMethod(page, /cash on delivery/i);

	const totals = page.locator('.wc-block-components-totals-wrapper');
	await expect(totals.getByText('Cash on delivery fee')).toHaveCount(1, { timeout: 30000 } as never);
	await expect(totals.getByText('20', { exact: false }).first()).toBeVisible({ timeout: 20000 });
});
