const { test: setup, expect } = require('@playwright/test');

setup('log in as admin', async ({ page, context, baseURL }) => {
    if (process.env.FCE_E2E_FC_TREE) {
        await context.addCookies([{ name: 'fc_tree', value: process.env.FCE_E2E_FC_TREE, url: baseURL }]);
    }
    await page.goto('/wp-login.php');
    await page.fill('#user_login', process.env.FCE_E2E_USER || 'admin');
    await page.fill('#user_pass', process.env.FCE_E2E_PASS || '123456');
    await page.click('#wp-submit');
    await expect(page.locator('#wpadminbar')).toBeVisible();
    await context.storageState({ path: '.auth/admin.json' });
});
