// Shared e2e helpers: site facts, seeding, cart and checkout flows.
import { execFileSync } from 'child_process';
import * as fs from 'fs';
import { Page, expect } from '@playwright/test';

const ROOT = __dirname + '/..';

export function site() {
	return JSON.parse(fs.readFileSync(ROOT + '/e2e/site.json', 'utf8'));
}

export function wp(args: string[]): string {
	return execFileSync('npx', ['wp-env', 'run', 'tests-cli', '--', 'wp', ...args], {
		cwd: ROOT,
		encoding: 'utf8',
		stdio: ['pipe', 'pipe', 'pipe'],
	}).trim();
}

export function seedSettings(codrbKeys: Record<string, unknown>) {
	const raw = wp(['option', 'get', 'woocommerce_cod_settings', '--format=json']);
	let current: Record<string, unknown> = {};
	try {
		current = JSON.parse(raw || '{}') || {};
	} catch {
		current = {};
	}
	wp(['option', 'update', 'woocommerce_cod_settings', JSON.stringify({ ...current, ...codrbKeys }), '--format=json']);
}

export function feeSettings(extra: Record<string, unknown> = {}) {
	return {
		enabled: 'yes',
		codrb_fee_enabled: 'yes',
		codrb_fee_fixed: '20',
		codrb_fee_percent: '',
		codrb_fee_min: '',
		codrb_fee_max: '',
		codrb_fee_label: 'Cash on delivery fee',
		codrb_fee_taxable: 'no',
		codrb_fee_tax_class: '',
		codrb_fee_zones: {},
		codrb_rules_operator: 'OR',
		codrb_rules: [],
		...extra,
	};
}

export async function loginAsAdmin(page: Page) {
	await page.goto('/wp-login.php');
	// WP's wp_attempt_focus() focuses/selects #user_login after 200ms; wait for
	// it so its focus steal cannot land a password fill in the username field.
	await page.waitForFunction(() => document.activeElement?.id === 'user_login');
	await page.locator('#user_login').fill('admin');
	await page.locator('#user_pass').fill('password');
	await page.getByRole('button', { name: 'Log In' }).click();
	await page.waitForURL('**/wp-admin/**');
}

export async function addProductToCart(page: Page) {
	const { productId } = site();
	await page.goto(`/?add-to-cart=${productId}`);
}

export async function fillBlocksContact(page: Page, email = 'buyer@example.test') {
	const emailField = page.getByLabel('Email address', { exact: true });
	await emailField.waitFor({ state: 'visible', timeout: 20000 });
	await emailField.fill(email);
}

export async function fillBlocksAddress(page: Page, postcode = '110001') {
	await page.getByLabel('First name', { exact: true }).fill('Test');
	await page.getByLabel('Last name', { exact: true }).fill('Buyer');
	await page.getByLabel('Address', { exact: true }).fill('221B Test Street');
	await page.getByLabel('City', { exact: true }).fill('New Delhi');
	const postcodeField = page.getByLabel('PIN Code', { exact: true });
	if (await postcodeField.count()) {
		await postcodeField.fill(postcode);
		await postcodeField.press('Tab');
	} else {
		const alt = page.getByLabel(/postal code|postcode/i).first();
		await alt.fill(postcode);
		await alt.press('Tab');
	}
}

async function typeClassicPostcode(page: Page, postcode: string) {
	const pin = page.locator('#billing_postcode');
	await pin.click();
	await pin.clear();
	await pin.pressSequentially(postcode, { delay: 30 });
	await pin.press('Tab');
}

async function postcodeStuck(page: Page, postcode: string, timeout: number): Promise<boolean> {
	return page
		.waitForFunction(
			(want: string) =>
				(document.querySelector('#billing_postcode') as HTMLInputElement | null)?.value === want,
			postcode,
			{ timeout }
		)
		.then(() => true)
		.catch(() => false);
}

export async function fillClassicAddress(page: Page, postcode = '110001') {
	// Let the initial checkout update finish: its fragment replacement
	// would otherwise swallow the keystrokes below.
	await page.locator('form.checkout').waitFor();
	await page.waitForLoadState('networkidle', { timeout: 30000 }).catch(() => {});
	await page.locator('#billing_first_name').fill('Test');
	await page.locator('#billing_last_name').fill('Buyer');
	await page.locator('#billing_address_1').fill('221B Test Street');
	await page.locator('#billing_city').fill('New Delhi');
	// Real keystrokes: Woo's checkout.js only refreshes on genuine change
	// events, which fill() alone does not produce.
	await typeClassicPostcode(page, postcode);
	// Re-type if a concurrent checkout refresh replaced the field mid-entry.
	for (let i = 0; i < 3 && !(await postcodeStuck(page, postcode, 5000)); i++) {
		await typeClassicPostcode(page, postcode);
	}
	if (!(await postcodeStuck(page, postcode, 10000))) {
		throw new Error(`postcode did not stick: wanted ${postcode}`);
	}
	await page.locator('#billing_email').fill('buyer@example.test');
	await page.locator('#billing_phone').fill('9999999999');
}

export async function selectBlocksMethod(page: Page, name: RegExp) {
	const radio = page.getByRole('radio', { name }).first();
	await radio.scrollIntoViewIfNeeded();
	await radio.check({ force: true });
}

export async function feeVisibleBlocks(page: Page, label: string, amount: string) {
	const totals = page.locator('.wc-block-components-totals-wrapper');
	await expect(totals.getByText(label, { exact: false }).first()).toBeVisible({ timeout: 20000 });
	await expect(totals.getByText(amount, { exact: false }).first()).toBeVisible({ timeout: 20000 });
}

export async function openOrderAdmin(page: Page, orderId: string) {
	const hpos = wp(['option', 'get', 'woocommerce_custom_orders_table_enabled']);
	if (hpos === 'yes') {
		await page.goto(`/wp-admin/admin.php?page=wc-orders&action=edit&id=${orderId}`);
	} else {
		await page.goto(`/wp-admin/post.php?post=${orderId}&action=edit`);
	}
}
