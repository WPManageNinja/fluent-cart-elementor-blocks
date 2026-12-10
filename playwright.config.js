// Browser tests against a local site: `npm run test:e2e`. Env vars: TESTING.md, Browser tests.
const { defineConfig, devices } = require('@playwright/test');

module.exports = defineConfig({
    testDir: 'tests/e2e',
    retries: 0,
    workers: 1,
    timeout: 60000,
    use: {
        baseURL: process.env.FCE_E2E_BASE_URL || 'https://wp.test',
        ignoreHTTPSErrors: true,
        headless: !process.env.HEADED,
        screenshot: 'only-on-failure',
        // Lets the page reach a FluentCart Vite dev server on localhost without a permission prompt.
        launchOptions: { args: ['--disable-features=LocalNetworkAccessChecks,BlockInsecurePrivateNetworkRequests,PrivateNetworkAccessSendPreflights'] },
    },
    projects: [
        { name: 'setup', testMatch: /auth\.setup\.js/ },
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'], storageState: '.auth/admin.json' },
            dependencies: ['setup'],
        },
    ],
});
