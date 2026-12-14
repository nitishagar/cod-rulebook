// Classic checkout: fee line, order placement, fee + note on the order.
import { test, expect } from '@playwright/test';
import { site, seedSettings, feeSettings, addProductToCart, fillClassicAddress, loginAsAdmin, openOrderAdmin } from './helpers';

test.beforeEach(async () => {
	seedSettings(feeSettings());
});

test('classic checkout shows fee and records it on the order', async ({ page }) => {
	test.slow(); // Checkout + order + admin login exceeds the default budget under full-suite load.
	const { classicCheckoutUrl } = site();
	await addProductToCart(page);
	await page.goto(classicCheckoutUrl);
	await fillClassicAddress(page);

	// Address fills trigger update_checkout; wait for the payment fragment to
	// settle before clicking, or the click lands on a detached node.
	await page.waitForLoadState('networkidle', { timeout: 30000 }).catch(() => {});
	const cod = page.locator('input[name="payment_method"][value="cod"]');
	for (let i = 0; i < 3 && !(await cod.isChecked()); i++) {
		await page.locator('label[for="payment_method_cod"]').click();
		await page.waitForTimeout(500);
	}
	await expect(cod).toBeChecked({ timeout: 20000 });
	const review = page.locator('#order_review');
	await expect(review.getByText('Cash on delivery fee').first()).toBeVisible({ timeout: 20000 });

	await page.locator('#place_order').click();
	await page.waitForURL('**/order-received/**', { timeout: 60000 });
	const orderId = page.url().match(/order-received\/(\d+)/)?.[1];
	expect(orderId).toBeTruthy();

	await loginAsAdmin(page);
	await openOrderAdmin(page, orderId as string);
	await expect(page.getByText('Cash on delivery fee').first()).toBeVisible({ timeout: 20000 });
	await expect(page.getByText('COD Rulebook:').first()).toBeVisible({ timeout: 20000 });
});
