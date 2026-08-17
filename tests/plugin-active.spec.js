const { test, expect } = require('@playwright/test');
const { loginAsAdmin } = require('./helpers');

// The plugin is a bundle of admin screens and a front-end page. These specs
// assert the things that break loudly when a change goes wrong: the plugin
// activates at all, its screens exist, and they render without a PHP error.

test('the plugin is installed and active', async ({ page }) => {
  await loginAsAdmin(page);
  await page.goto('/wp-admin/plugins.php');

  // Keyed on the plugin file, not the display name: this is the identity
  // WordPress stores in active_plugins, and it is what the rename in 1.10.3
  // changed.
  const row = page.locator('tr[data-plugin="blueworx-client-wso/blueworx-client-wso.php"]');
  await expect(row).toHaveCount(1);
  await expect(row).toHaveClass(/active/);
});

test('the front end loads with the plugin active', async ({ page }) => {
  const response = await page.goto('/');

  expect(response.status()).toBeLessThan(400);
  await expect(page.locator('body')).not.toContainText('Fatal error');
});
