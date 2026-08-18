const { test, expect } = require('@playwright/test');
const { loginAsAdmin } = require('./helpers');

// The WSO Strategy page and the Content screen that controls it. These specs
// drive the two things that can quietly break: the switch must produce a real
// 404, and a changed address must work straight away without resaving
// permalinks.

const CONTENT_SCREEN = '/wp-admin/admin.php?page=blueworx-content';

async function setPage(page, { visible, slug }) {
  await page.goto(CONTENT_SCREEN);

  const toggle = page.locator('input[name="blueworx_enabled[wso_strategy]"]');
  if (visible) {
    await toggle.check();
  } else {
    await toggle.uncheck();
  }

  if (slug !== undefined) {
    await page.fill('input[name="blueworx_slug[wso_strategy]"]', slug);
  }

  await page.click('#submit');
  await page.waitForURL(/blueworx-content=/);
}

test.describe('WSO Strategy page', () => {
  test.beforeEach(async ({ page }) => {
    await loginAsAdmin(page);
    await setPage(page, { visible: true, slug: 'wso-strategy' });
  });

  test.afterEach(async ({ page }) => {
    await setPage(page, { visible: true, slug: 'wso-strategy' });
  });

  test('renders every section of the design', async ({ page }) => {
    const response = await page.goto('/wso-strategy/');
    expect(response.status()).toBe(200);

    await expect(page.locator('#bwstrat-hero-title')).toContainText('For referees. For players.');
    await expect(page.getByText('The vision')).toBeVisible();
    await expect(page.locator('#wso-strategy-priorities')).toBeVisible();

    // All four pillars, in order.
    const pillars = page.locator('.bwstrat-pillar__title');
    await expect(pillars).toHaveCount(4);
    await expect(pillars).toHaveText(['Officials', 'Partnerships', 'Organisation', 'Products']);

    // The five things WSO delivers.
    await expect(page.locator('.bwstrat-timeline__item')).toHaveCount(5);

    await expect(page.getByRole('heading', { name: /One global standard/ })).toBeVisible();
  });

  test('stands alone, with no theme header or footer', async ({ page }) => {
    await page.goto('/wso-strategy/');

    // The page draws its own document deliberately: the theme's header and
    // footer are absent, and the page body is the first thing in it.
    await expect(page.locator('body')).toHaveClass(/blueworx-strategy/);
    await expect(page.locator('main.bwstrat')).toHaveCount(1);
    await expect(page.locator('html')).toHaveCount(1);

    // wp_head() still runs, so the stylesheet — and anything else the site
    // hooks in, like analytics or a consent banner — is present.
    await expect(page.locator('link[href*="strategy-page.css"]')).toHaveCount(1);

    // Nothing renders above the hero.
    const firstChild = await page.evaluate(() => document.body.firstElementChild.tagName);
    expect(firstChild).toBe('MAIN');
  });

  test('does not scroll sideways on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/wso-strategy/');

    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth
    );
    expect(overflow).toBeLessThanOrEqual(1);
  });

  test('switching it off makes the address a real 404', async ({ page }) => {
    await setPage(page, { visible: false });

    const response = await page.goto('/wso-strategy/');
    expect(response.status()).toBe(404);
    await expect(page.locator('.bwstrat')).toHaveCount(0);
  });

  test('a changed address works immediately', async ({ page }) => {
    await setPage(page, { visible: true, slug: 'our-strategy' });

    const moved = await page.goto('/our-strategy/');
    expect(moved.status()).toBe(200);
    await expect(page.locator('#bwstrat-hero-title')).toContainText('For referees. For players.');

    // And the old address stops answering.
    const old = await page.goto('/wso-strategy/');
    expect(old.status()).toBe(404);
  });
});

test('the Content screen lists the page and its address', async ({ page }) => {
  await loginAsAdmin(page);
  await page.goto(CONTENT_SCREEN);

  await expect(page.locator('#wpbody-content')).toContainText('WSO Strategy 2025–2028');
  await expect(page.locator('input[name="blueworx_slug[wso_strategy]"]')).toHaveValue('wso-strategy');
  await expect(page.locator('#adminmenu')).toContainText('Content');
});
