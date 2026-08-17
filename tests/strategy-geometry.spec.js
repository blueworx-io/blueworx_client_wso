const { test, expect } = require('@playwright/test');
const { loginAsAdmin } = require('./helpers');

// The page is a direct implementation of a Figma design, and the numbers below
// are that design's own geometry at a 1440 viewport, read from the Figma node
// rather than measured off a screenshot. They exist so a later change to the
// stylesheet cannot quietly walk the layout away from the design: anything that
// shifts a landmark by more than a couple of pixels fails here.
//
// Source: figma.com/design/IaM3evRwHu0FvMJJq6J4OI node 184-591.

const TOLERANCE = 3;

// [label, section, selector, top offset within the section]
const LANDMARKS = [
  ['hero breadcrumb', '.bwstrat-hero', '.bwstrat-crumbs', 321.2],
  ['hero headline', '.bwstrat-hero', '#bwstrat-hero-title', 380.9],
  ['hero buttons', '.bwstrat-hero', '.bwstrat-actions', 607],
  ['vision eyebrow', '.bwstrat-vision', '.bwstrat-eyebrow', 94.6],
  ['vision statement', '.bwstrat-vision', '#bwstrat-vision-title', 132.8],
  ['priorities title', '.bwstrat-priorities', '#bwstrat-priorities-title', 108.9],
  ['pillar cards', '.bwstrat-priorities', '.bwstrat-pillars', 282.4],
  ['delivers title', '.bwstrat-delivers', '#bwstrat-delivers-title', 112.8],
  ['delivers note', '.bwstrat-delivers', '.bwstrat-delivers__note', 733.7],
  ['closing title', '.bwstrat-closing', '#bwstrat-closing-title', 94.4],
];

// [label, selector, x, width] — the design's horizontal grid.
const COLUMNS = [
  ['hero content', '.bwstrat-hero__inner', 60, 1320],
  ['pillar 1', '.bwstrat-pillar:nth-child(1)', 100, 292],
  ['pillar 2', '.bwstrat-pillar:nth-child(2)', 416, 292],
  ['pillar 3', '.bwstrat-pillar:nth-child(3)', 732, 292],
  ['pillar 4', '.bwstrat-pillar:nth-child(4)', 1048, 292],
  ['delivers photo', '.bwstrat-delivers__media', 755, 685],
];

// Section heights, including the 5px divider that closes each band.
const SECTIONS = [
  ['hero', '.bwstrat-hero', 737],
  ['vision', '.bwstrat-vision', 470],
  ['priorities', '.bwstrat-priorities', 871],
  ['delivers', '.bwstrat-delivers', 1004],
  ['closing', '.bwstrat-closing', 505],
];

test.describe('WSO Strategy page matches the design at 1440', () => {
  test.beforeEach(async ({ page }) => {
    await loginAsAdmin(page);
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/wso-strategy/');
    // Inter is loaded from Google Fonts; measuring before it lands reports the
    // fallback's metrics and every assertion below drifts.
    await page.evaluate(() => document.fonts.ready);
    await expect(page.locator('#bwstrat-hero-title')).toBeVisible();
  });

  for (const [label, section, selector, expected] of LANDMARKS) {
    test(`${label} sits at the design's height`, async ({ page }) => {
      const top = await page.evaluate(([sec, sel]) => {
        const s = document.querySelector(sec);
        const el = s.querySelector(sel);
        return el.getBoundingClientRect().top - s.getBoundingClientRect().top;
      }, [section, selector]);

      expect(Math.abs(top - expected), `${label}: ${top.toFixed(1)} vs ${expected}`).toBeLessThanOrEqual(TOLERANCE);
    });
  }

  for (const [label, selector, x, width] of COLUMNS) {
    test(`${label} sits on the design's grid`, async ({ page }) => {
      const box = await page.evaluate((sel) => {
        const r = document.querySelector(sel).getBoundingClientRect();
        return { x: r.x, width: r.width };
      }, selector);

      expect(Math.abs(box.x - x), `${label} x: ${box.x.toFixed(1)} vs ${x}`).toBeLessThanOrEqual(TOLERANCE);
      expect(Math.abs(box.width - width), `${label} width: ${box.width.toFixed(1)} vs ${width}`).toBeLessThanOrEqual(TOLERANCE);
    });
  }

  for (const [label, selector, height] of SECTIONS) {
    test(`the ${label} band is the design's height`, async ({ page }) => {
      const actual = await page.evaluate((sel) => document.querySelector(sel).getBoundingClientRect().height, selector);

      expect(Math.abs(actual - height), `${label}: ${actual.toFixed(1)} vs ${height}`).toBeLessThanOrEqual(TOLERANCE);
    });
  }
});
