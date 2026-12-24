// Settings screen save + Smart COD import preview/apply.
import { test, expect } from '@playwright/test';
import * as fs from 'fs';
import { wp, seedSettings, feeSettings, loginAsAdmin } from './helpers';

const SETTINGS_URL = '/wp-admin/admin.php?page=codrb-settings';
const COD_URL = '/wp-admin/admin.php?page=wc-settings&tab=checkout&section=cod';
const FIXTURES = 'tests/fixtures/smart-cod/';

function savedSettings(): Record<string, unknown> {
	return JSON.parse(wp(['option', 'get', 'woocommerce_cod_settings', '--format=json']));
}

test.beforeEach(async () => {
	seedSettings(feeSettings());
	for (const key of ['smart_cod_settings', 'my_smart_cod_stuff']) {
		try {
			wp(['option', 'delete', key]);
		} catch {
			// Absent already.
		}
	}
});

test('UI save writes the contract shape', async ({ page }) => {
	await loginAsAdmin(page);
	await page.goto(SETTINGS_URL);
	await expect(page.locator('input[name="codrb_fee_fixed"]')).toBeVisible({ timeout: 20000 });

	await page.locator('input[name="codrb_fee_fixed"]').fill('25');

	// Rule builder (proves the admin JS enqueued): cart total below 500.
	await page.locator('.codrb-rules .codrb-add').click();
	const row = page.locator('.codrb-rules .codrb-rule').last();
	await row.locator('.codrb-type').selectOption('cart_total');
	await row.locator('.codrb-operands select').first().selectOption('below');
	await row.locator('input[placeholder="Amount"]').fill('500');

	await page.locator('input[name="codrb_save"]').click();
	await expect(page.getByText('Settings saved.')).toBeVisible({ timeout: 20000 });

	const body = await page.locator('#wpbody-content').innerText();
	expect(body).not.toContain('Notice:');
	expect(body).not.toContain('Warning:');

	const saved = savedSettings();
	expect(saved.codrb_fee_fixed).toBe('25');
	expect(saved.codrb_rules_operator).toBe('OR');
	const rules = saved.codrb_rules as Array<Record<string, unknown>>;
	expect(rules).toHaveLength(1);
	expect(rules[0].type).toBe('cart_total');
	expect(rules[0].condition).toBe('below');
	expect(rules[0].amount).toBe('500');
});

test('invalid fee is rejected with a message and keeps the old value', async ({ page }) => {
	await loginAsAdmin(page);
	await page.goto(SETTINGS_URL);
	await expect(page.locator('input[name="codrb_fee_fixed"]')).toBeVisible({ timeout: 20000 });

	await page.locator('input[name="codrb_fee_fixed"]').fill('abc');
	await page.locator('input[name="codrb_save"]').click();
	await expect(page.getByText('must be empty or a number zero or above')).toBeVisible({ timeout: 20000 });

	expect(savedSettings().codrb_fee_fixed).toBe('20');
});

test('import preview and apply from a database row', async ({ page }) => {
	wp(['option', 'update', 'smart_cod_settings', fs.readFileSync(FIXTURES + 'options-row.json', 'utf8'), '--format=json']);

	await loginAsAdmin(page);
	await page.goto(SETTINGS_URL);
	await page.getByRole('link', { name: 'Preview Smart COD import' }).click();

	await expect(page.getByText('Source: option:smart_cod_settings')).toBeVisible({ timeout: 20000 });
	await expect(page.getByText('COD charges')).toBeVisible();
	await expect(page.getByText('3 imported rule(s)')).toBeVisible();

	await page.getByRole('button', { name: 'Apply import' }).click();
	await expect(page.getByText(/imported 10 settings and rules/)).toBeVisible({ timeout: 20000 });

	const saved = savedSettings();
	expect(saved.codrb_fee_fixed).toBe('30');
	expect(saved.codrb_fee_label).toBe('COD charges');
	expect(saved.codrb_rules).toHaveLength(3);
});

test('import preview and apply from an uploaded backup', async ({ page }) => {
	await loginAsAdmin(page);
	await page.goto(SETTINGS_URL);

	await page.locator('input[name="codrb_backup"]').setInputFiles(FIXTURES + 'backup-upload.json');
	await page.getByRole('button', { name: 'Preview backup' }).click();

	await expect(page.getByText('Source: upload:backup-upload.json')).toBeVisible({ timeout: 20000 });
	await expect(page.getByText('Cash handling')).toBeVisible();
	await expect(page.getByText(/cod_fee_max/)).toBeVisible();
	await expect(page.locator('input[name="payload"]')).toHaveCount(0);

	await page.getByRole('button', { name: 'Apply import' }).click();
	await expect(page.getByText(/imported \d+ settings and rules/)).toBeVisible({ timeout: 20000 });

	const saved = savedSettings();
	expect(saved.codrb_fee_fixed).toBe('25');
	expect(saved.codrb_rules).toHaveLength(1);
});

test('import shows nothing-found when no source exists', async ({ page }) => {
	await loginAsAdmin(page);
	await page.goto(SETTINGS_URL);
	await page.getByRole('link', { name: 'Preview Smart COD import' }).click();
	await expect(page.getByText('Nothing found')).toBeVisible({ timeout: 20000 });
});

test('COD form fields pluck default without warning', async () => {
	const out = wp([
		'eval',
		'set_error_handler(function($errno,$errstr){if($errno===E_WARNING&&strpos($errstr,"Undefined array key")!==false){$GLOBALS["codrb_default_warnings"]=($GLOBALS["codrb_default_warnings"]??0)+1;}return true;});$GLOBALS["codrb_default_warnings"]=0;$gw=WC()->payment_gateways()->payment_gateways()["cod"];$fields=$gw->get_form_fields();wp_list_pluck($fields,"default");restore_error_handler();echo "DEFAULT_WARNINGS:".$GLOBALS["codrb_default_warnings"];',
	]);
	expect(out).toContain('DEFAULT_WARNINGS:0');
});

test('COD screen links to the Rulebook screen', async ({ page }) => {
	await loginAsAdmin(page);
	await page.goto(COD_URL);
	const link = page.getByRole('link', { name: 'Manage the COD fee and hide rules' });
	await expect(link).toBeVisible({ timeout: 20000 });
	await link.click();
	await expect(page.locator('input[name="codrb_fee_fixed"]')).toBeVisible({ timeout: 20000 });
});

test('import preview renders through the registered admin page route', async ({ page }) => {
	wp(['option', 'update', 'smart_cod_settings', fs.readFileSync(FIXTURES + 'options-row.json', 'utf8'), '--format=json']);
	await loginAsAdmin(page);
	await page.goto(SETTINGS_URL);
	await page.getByRole('link', { name: 'Preview Smart COD import' }).click();
	await expect(page).toHaveURL(/admin\.php\?page=codrb-import/, { timeout: 20000 });
	await expect(page.getByText('Source: option:smart_cod_settings')).toBeVisible();
	const body = await page.locator('body').innerText();
	expect(body).not.toContain('Fatal error');
	expect(await page.locator('#wpbody-content script:not([src])').count()).toBe(0);
});

test('COD bridge notice is rendered from enqueued script, not a raw inline script', async ({ page }) => {
	await loginAsAdmin(page);
	await page.goto(COD_URL);
	await expect(page.getByText('COD Rulebook is active.')).toBeVisible({ timeout: 20000 });
	expect(await page.locator('script[src*="admin-bridge.js"]').count()).toBeGreaterThan(0);
	const html = await page.content();
	expect(html).not.toContain('document.addEventListener("DOMContentLoaded",function(){var host=document.getElementById');
	expect(await page.locator('#wpbody-content script:not([src])').count()).toBe(0);
});
