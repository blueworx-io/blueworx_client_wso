const { test, expect } = require('@playwright/test');
const { loginAsAdmin } = require('./helpers');

// The Content screen's whole job now is to hand over a shortcode that can be
// pasted onto a WordPress page. If it stops showing one, the pages this plugin
// builds have no way of reaching a visitor.

const CONTENT_SCREEN = '/wp-admin/admin.php?page=blueworx-content';

test('the Content screen offers the page’s shortcode, ready to copy', async ({ page }) => {
  await loginAsAdmin(page);
  await page.goto(CONTENT_SCREEN);

  await expect(page.locator('text=WSO Strategy 2025–2028')).toBeVisible();

  const field = page.locator('#blueworx-shortcode-wso_strategy');
  await expect(field).toHaveValue('[wso_strategy]');
  await expect(field).toHaveAttribute('readonly', '');
});

test('the Content screen links through to editing the page’s content', async ({ page }) => {
  await loginAsAdmin(page);
  await page.goto(CONTENT_SCREEN);

  // Scoped to the table: the sidebar carries a menu item of the same name.
  await page.click('.blueworx-content-table a:has-text("Edit content")');
  await expect(page.locator('#blueworx-field-hero_title_line_1')).toBeVisible();
});
