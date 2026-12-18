const { defineConfig } = require('@playwright/test');

module.exports = defineConfig({
	testDir: 'e2e',
	testMatch: '*.spec.ts',
	globalSetup: require.resolve('./e2e/seed.js'),
	fullyParallel: false,
	workers: 1,
	retries: 0,
	timeout: 90000,
	use: {
		baseURL: process.env.WP_BASE_URL || 'http://localhost:8889',
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
	},
});
