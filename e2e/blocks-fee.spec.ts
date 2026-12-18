// Blocks checkout: fee appears for COD, disappears for other methods, lands on the order.
import { test, expect } from '@playwright/test';
import { site, wp, seedSettings, feeSettings, addProductToCart, fillBlocksContact, fillBlocksAddress, selectBlocksMethod, feeVisibleBlocks, loginAsAdmin, openOrderAdmin } from './helpers';

test.beforeEach(async () => {
	seedSettings(feeSettings());
});

test('blocks checkout shows fee only for COD', async ({ page }) => {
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
	await feeVisibleBlocks(page, 'Cash on delivery fee', '20');
	await expect(totals.getByText('Cash on delivery fee')).toHaveCount(1);

	// Woo Blocks can re-render contact fields during payment/total updates; ensure
	// the email value is present immediately before submitting the order.
	await fillBlocksContact(page);
	await page.getByRole('button', { name: /place order/i }).click();
	await expect(page.getByText(/thank you|order received|order complete/i).first()).toBeVisible({ timeout: 60000 });
	const latest = JSON.parse(wp(['wc', 'shop_order', 'list', '--user=admin', '--format=json', '--per_page=1', '--orderby=date', '--order=desc']));
	const orderId = String(latest[0].id);
	expect(orderId).toBeTruthy();

	await loginAsAdmin(page);
	await openOrderAdmin(page, orderId);
	await expect(page.getByText('Cash on delivery fee').first()).toBeVisible({ timeout: 20000 });
	await expect(page.getByText('COD Rulebook:').first()).toBeVisible({ timeout: 20000 });
});
