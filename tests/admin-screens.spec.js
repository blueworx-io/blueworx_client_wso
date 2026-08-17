const { test, expect } = require('@playwright/test');
const { loginAsAdmin } = require('./helpers');

test.beforeEach(async ({ page }) => {
  await loginAsAdmin(page);
});

// Each of the plugin's three top-level admin screens. A screen that 404s or
// white-screens fails here rather than on a live site.
const SCREENS = [
  { name: 'DataTalks Sync', url: '/wp-admin/admin.php?page=blueworx-datatalks-sync' },
  { name: 'BlueWorx Labs', url: '/wp-admin/admin.php?page=blueworx-wso-enhancements' },
  { name: 'Banners', url: '/wp-admin/edit.php?post_type=bw_banner' },
];

for (const screen of SCREENS) {
  test(`the ${screen.name} screen renders`, async ({ page }) => {
    const response = await page.goto(screen.url);

    expect(response.status()).toBeLessThan(400);
    await expect(page.locator('#wpbody-content')).toBeVisible();
    await expect(page.locator('#wpbody-content')).not.toContainText('Fatal error');
    await expect(page.locator('#wpbody-content')).not.toContainText(
      'Sorry, you are not allowed to access this page.'
    );
  });
}

test('the admin menu carries the plugin’s items', async ({ page }) => {
  await page.goto('/wp-admin/');

  const menu = page.locator('#adminmenu');
  await expect(menu).toContainText('DataTalks Sync');
  await expect(menu).toContainText('BlueWorx Labs');
});

test('a new banner can be opened for editing', async ({ page }) => {
  const response = await page.goto('/wp-admin/post-new.php?post_type=bw_banner');

  expect(response.status()).toBeLessThan(400);
  await expect(page.locator('#titlewrap')).toBeVisible();
  await expect(page.locator('#wpbody-content')).not.toContainText('Fatal error');
});
