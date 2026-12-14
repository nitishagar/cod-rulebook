// Recalc probe verdict (2026-12-14, Woo 11.4): selecting a Blocks payment method
// sends NO server request, so server-side fees can never appear without a
// client trigger. blocks/ ships the recalc trigger; this spec pins the
// behavior: totals follow payment-method switches.
import { test, expect } from '@playwright/test';
import { site, seedSettings, feeSettings, addProductToCart, fillBlocksContact, fillBlocksAddress, selectBlocksMethod } from './helpers';

test.beforeEach(async () => {
	seedSettings(feeSettings());
});

test('blocks totals follow payment method via recalc trigger', async ({ page }) => {
	const { blocksCheckoutUrl } = site();
	await addProductToCart(page);
	await page.goto(blocksCheckoutUrl);
	await fillBlocksContact(page);
	await fillBlocksAddress(page);

	// COD is preselected: start from another method to exercise the switch path.
	await selectBlocksMethod(page, /direct bank transfer|cheque/i);
	const totals = page.locator('.wc-block-components-totals-wrapper');
	await expect(totals.getByText('Cash on delivery fee')).toHaveCount(0, { timeout: 20000 } as never);

	await selectBlocksMethod(page, /cash on delivery/i);
	await expect(totals.getByText('Cash on delivery fee').first()).toBeVisible({ timeout: 20000 });

	await selectBlocksMethod(page, /direct bank transfer|cheque/i);
	await expect(totals.getByText('Cash on delivery fee')).toHaveCount(0, { timeout: 20000 } as never);

	await selectBlocksMethod(page, /cash on delivery/i);
	await expect(totals.getByText('Cash on delivery fee').first()).toBeVisible({ timeout: 20000 });
});
