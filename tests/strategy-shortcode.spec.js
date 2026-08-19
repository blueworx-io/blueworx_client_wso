const { test, expect } = require('@playwright/test');
const { createPageWithShortcode, deletePageBySlug } = require('./helpers');

// The point of the shortcode is that the page stops drawing its own document
// and lets the theme supply the header, navigation and footer — so these tests
// check the page through a real WordPress page, the way a visitor meets it.
//
// The harness only ships WordPress's default themes, so what is proven here is
// that the page nests correctly inside a theme, not that it nests correctly
// inside the live site's theme. The breakout CSS is written to survive any
// theme; the live site still wants looking at by eye.

const SLUG = 'strategy-shortcode-test';

test.describe('WSO Strategy shortcode', () => {
  test.beforeAll(() => {
    createPageWithShortcode(SLUG, 'Strategy shortcode test', '[wso_strategy]');
  });

  test.afterAll(() => {
    deletePageBySlug(SLUG);
  });

  test('renders every section of the design', async ({ page }) => {
    await page.goto(`/${SLUG}/`);

    for (const selector of [
      '.bwstrat-hero',
      '.bwstrat-vision',
      '.bwstrat-priorities',
      '.bwstrat-delivers',
      '.bwstrat-closing',
    ]) {
      await expect(page.locator(selector)).toBeVisible();
    }

    await expect(page.locator('#bwstrat-hero-title')).toContainText('For referees. For players.');
    await expect(page.locator('.bwstrat-pillar')).toHaveCount(4);
  });

  test('carries the theme’s own header and footer', async ({ page }) => {
    await page.goto(`/${SLUG}/`);

    // Whatever the theme calls them, a themed page has a banner and a
    // contentinfo landmark; the standalone document has neither.
    await expect(page.locator('header, [role="banner"], .wp-block-template-part').first()).toBeVisible();
    await expect(page.locator('footer, [role="contentinfo"]').first()).toBeVisible();
  });

  test('the page stylesheet is loaded', async ({ page }) => {
    await page.goto(`/${SLUG}/`);

    const hasStyles = await page.evaluate(() => {
      const hero = document.querySelector('.bwstrat-hero');
      return hero ? getComputedStyle(hero).position === 'relative' : false;
    });
    expect(hasStyles).toBe(true);
  });

  test('the bands still run the full width inside the theme', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto(`/${SLUG}/`);

    // A theme wraps page content in a fixed-width container. The bands must
    // break back out of it, or the design is pinched into a column.
    // Measured by what is PAINTED, not by the box. An earlier version of this
    // test read getBoundingClientRect().width and passed while the band was
    // visibly pinched into the theme's column — the box was full width, an
    // ancestor was clipping it. Asking the browser what is actually at the
    // left and right edges cannot be fooled that way.
    await page.locator('.bwstrat-vision').scrollIntoViewIfNeeded();

    const edges = await page.evaluate(() => {
      const band = document.querySelector('.bwstrat-vision');
      const box = band.getBoundingClientRect();

      // elementFromPoint reads viewport coordinates and returns null for
      // anything off-screen, so the probe has to sit inside the viewport —
      // getting this wrong makes the test report "not full width" for a band
      // that is simply below the fold.
      const y = Math.min(Math.max(box.top + box.height / 2, 1), document.documentElement.clientHeight - 1);
      const inside = (x) => {
        const el = document.elementFromPoint(x, y);
        return !!el && (el === band || band.contains(el));
      };

      return { left: inside(4), right: inside(document.documentElement.clientWidth - 4) };
    });

    expect(edges).toEqual({ left: true, right: true });
  });

  test('does not scroll sideways on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`/${SLUG}/`);

    const overflows = await page.evaluate(
      () => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1
    );
    expect(overflows).toBe(false);
  });
});
