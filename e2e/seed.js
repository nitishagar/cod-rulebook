// Playwright globalSetup: wait for the site, write baseline settings.
const { execFileSync } = require('child_process');

const ROOT = __dirname + '/..';

function wp(args, input) {
	return execFileSync('npx', ['wp-env', 'run', 'tests-cli', '--', 'wp', ...args], {
		cwd: ROOT,
		input,
		encoding: 'utf8',
		stdio: ['pipe', 'pipe', 'pipe'],
	}).trim();
}

function seedSettings(codrbKeys) {
	const raw = wp(['option', 'get', 'woocommerce_cod_settings', '--format=json']);
	let current = {};
	try {
		current = JSON.parse(raw || '{}') || {};
	} catch {
		current = {};
	}
	const merged = JSON.stringify(Object.assign({}, current, codrbKeys));
	wp(['option', 'update', 'woocommerce_cod_settings', merged, '--format=json']);
}

function waitForSite(tries = 60) {
	const http = require('http');
	const base = (process.env.WP_BASE_URL || 'http://localhost:8889').replace(/\/+$/, '');
	return new Promise((resolve, reject) => {
		let n = 0;
		const tick = () => {
			n++;
			const req = http.get(base + '/wp-admin/', (res) => {
				res.resume();
				if (res.statusCode && res.statusCode < 500) return resolve();
				if (n >= tries) return reject(new Error('site never came up'));
				setTimeout(tick, 5000);
			});
			req.on('error', () => {
				if (n >= tries) return reject(new Error('site never came up'));
				setTimeout(tick, 5000);
			});
		};
		tick();
	});
}

async function globalSetup() {
	await waitForSite();
	// Baseline: fee enabled (fixed 20 INR), no rules. Specs re-seed per case.
	seedSettings({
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
	});
}

module.exports = globalSetup;
module.exports.seedSettings = seedSettings;
module.exports.wp = wp;
