const { test, expect } = require('@playwright/test');
const { loginAsAdmin } = require('./helpers');

// The plugin installs its own updates: WordPress shows them as switched on with
// nothing to press, and leaves every other plugin's choice alone. This also
// proves the vendored update checker loads on a real WordPress without a fatal.
test('WordPress installs WSO plugin updates by itself, and only this plugin', async ({ page }) => {
  await loginAsAdmin(page);
  // The first visit makes the update checker register this plugin with WordPress
  // (it does so on load-plugins.php); the second shows the result.
  await page.goto('/wp-admin/plugins.php');
  await page.goto('/wp-admin/plugins.php');
  await expect(page.locator('body')).not.toContainText('Fatal error');

  const rows = page.locator('#the-list tr[data-plugin]');
  const own = page.locator('tr[data-plugin="blueworx-client-wso/blueworx-client-wso.php"]');
  await expect(own).toHaveCount(1);
  await expect(own.locator('.column-auto-updates')).toContainText('Auto-updates enabled');
  await expect(own.locator('.column-auto-updates a.toggle-auto-update')).toHaveCount(0);

  const others = await rows.evaluateAll((all) => all
    .filter((r) => r.getAttribute('data-plugin') !== 'blueworx-client-wso/blueworx-client-wso.php')
    .map((r) => r.querySelector('.column-auto-updates')?.textContent.trim() ?? ''));
  for (const text of others) expect(text).not.toBe('Auto-updates enabled');
});
