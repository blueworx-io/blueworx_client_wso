const { test, expect } = require('@playwright/test');
const { createPageWithShortcode, deletePageBySlug } = require('./helpers');

// The design is measured on a WordPress page carrying the shortcode, because
// that is now the only way the page reaches a visitor. The theme wraps it, so
// these numbers are what a real visitor's browser lays out.
const FIXTURE = 'strategy-geometry-fixture';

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

// Every button in the design is a 53px pill with a 3px stroke and a white
// label set in Inter Regular. Three fills: solid blue, or transparent outlined
// in yellow or blue. Read from each button's own artwork, not a page render.
// [label, selector, width, background, border colour]
const BLUE = 'rgb(35, 170, 255)';
const YELLOW = 'rgb(244, 231, 37)';
const CLEAR = 'rgba(0, 0, 0, 0)';
const BUTTONS = [
  ['read the strategy', '.bwstrat-hero .bwstrat-btn:nth-child(1)', 237, BLUE, BLUE],
  ['download summary', '.bwstrat-hero .bwstrat-btn:nth-child(2)', 252, CLEAR, YELLOW],
  ['our four pillars', '.bwstrat-vision .bwstrat-btn:nth-child(1)', 223, CLEAR, BLUE],
  ['partner with WSO', '.bwstrat-vision .bwstrat-btn:nth-child(2)', 233, CLEAR, YELLOW],
  ['read the full strategy', '.bwstrat-delivers .bwstrat-btn:nth-child(1)', 278, BLUE, BLUE],
  ['download the strategy', '.bwstrat-closing .bwstrat-btn:nth-child(1)', 286, BLUE, BLUE],
  ['contact the WSO team', '.bwstrat-closing .bwstrat-btn:nth-child(2)', 275, CLEAR, YELLOW],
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
  test.beforeAll(() => {
    createPageWithShortcode(FIXTURE, 'Strategy geometry fixture', '[wso_strategy]');
  });

  test.afterAll(() => {
    deletePageBySlug(FIXTURE);
  });

  // The page is public, so none of these measurements need a sign-in — and the
  // login round trip was the slowest, least reliable part of this spec.
  test.beforeEach(async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${FIXTURE}/`);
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

  for (const [label, selector, width, background, border] of BUTTONS) {
    test(`the "${label}" button is drawn as the design draws it`, async ({ page }) => {
      const b = await page.evaluate((sel) => {
        const el = document.querySelector(sel);
        const cs = getComputedStyle(el);
        return {
          width: el.getBoundingClientRect().width,
          height: el.getBoundingClientRect().height,
          background: cs.backgroundColor,
          border: cs.borderTopColor,
          borderWidth: cs.borderTopWidth,
          radius: cs.borderTopLeftRadius,
          color: cs.color,
          weight: cs.fontWeight,
        };
      }, selector);

      expect(Math.abs(b.width - width), `width: ${b.width.toFixed(1)} vs ${width}`).toBeLessThanOrEqual(TOLERANCE);
      expect(Math.abs(b.height - 53), `height: ${b.height.toFixed(1)} vs 53`).toBeLessThanOrEqual(TOLERANCE);
      expect(b.background).toBe(background);
      expect(b.border).toBe(border);
      expect(b.borderWidth).toBe('3px');
      expect(b.radius).toBe('999px');
      expect(b.color).toBe('rgb(255, 255, 255)');
      expect(b.weight).toBe('400');
    });
  }

  for (const [label, selector, height] of SECTIONS) {
    test(`the ${label} band is the design's height`, async ({ page }) => {
      // A band's height is the sum of everything stacked inside it, so a bare
      // "983.7 vs 1004" says some block wrapped differently without saying
      // which. The breakdown rides along in the failure message, so the culprit
      // is named on the machine that saw it — which may not be this one.
      const { actual, breakdown } = await page.evaluate((sel) => {
        const section = document.querySelector(sel);
        const parts = [];

        const walk = (node) => {
          for (const child of node.children) {
            const name = child.className || child.tagName.toLowerCase();
            parts.push(`${name}=${child.getBoundingClientRect().height.toFixed(1)}`);

            // Absolutely positioned children are out of flow — they contribute
            // nothing to the height being explained.
            if (getComputedStyle(child).position !== 'absolute') {
              walk(child);
            }
          }
        };
        walk(section);

        return { actual: section.getBoundingClientRect().height, breakdown: parts.join(' ') };
      }, selector);

      expect(
        Math.abs(actual - height),
        `${label}: ${actual.toFixed(1)} vs ${height}\n  ${breakdown}`
      ).toBeLessThanOrEqual(TOLERANCE);
    });
  }
});
