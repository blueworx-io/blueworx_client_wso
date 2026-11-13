const { test, expect } = require('@playwright/test');
const { createPageWithBlocks, blockMarkup, deletePageBySlug } = require('./helpers');

// The shading laid over each photograph, as drawn in the Figma product page designs.

const SLUG = 'blocks-photo-shading';

const IMAGE = {
  imageId: 123,
  imageUrl: '/wp-includes/images/w-logo-blue.png',
  imageAlt: 'A referee at work',
};

const ACCENT = 'rgb(244, 231, 37)';

// Every colour stop's opacity in a computed gradient, in order.
// Chrome writes stops either as rgba(r, g, b, a) or as color(srgb r g b / a); a stop with neither is opaque.
function stopAlphas(gradient) {
  const stops = gradient.match(/rgba?\([^)]*\)|color\([^)]*\)/g) || [];
  return stops.map((stop) => {
    const slash = stop.match(/\/\s*([\d.]+)\s*\)$/);
    if (slash) return Number(slash[1]);
    const rgba = stop.match(/^rgba\([^,]+,[^,]+,[^,]+,\s*([\d.]+)\)$/);
    return rgba ? Number(rgba[1]) : 1;
  });
}

function pseudo(page, selector, which, property) {
  return page.locator(selector).evaluate((el, [w, p]) => getComputedStyle(el, w)[p], [which, property]);
}

test.describe('Photo shading', () => {
  test.beforeAll(() => {
    createPageWithBlocks(
      SLUG,
      'Photo shading',
      blockMarkup('wso/section-hero', { heading: 'Event Management', ...IMAGE }) +
        blockMarkup('wso/section-steps', {
          heading: 'One fee.',
          steps: [{ title: 'Tell us about your event', text: '', ticks: '' }],
          ...IMAGE,
        }) +
        blockMarkup('wso/section-options', {
          heading: 'Face to face or online',
          optionOne: { title: 'In-Person Appraisals' },
          ...IMAGE,
        })
    );
  });

  test.afterAll(() => deletePageBySlug(SLUG));

  test('the hero wash is dark behind the words and fades so the photo shows on the right', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    const wash = await pseudo(page, '.wso-hero', '::before', 'backgroundImage');
    expect(wash).toContain('linear-gradient');
    const alphas = stopAlphas(wash);
    expect(alphas.length).toBe(3);
    expect(alphas[0]).toBeGreaterThan(0.9);
    expect(alphas[2]).toBeLessThan(0.3);
  });

  test('the hero blue panel shades from light to dark blue', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    expect(await pseudo(page, '.wso-hero__edge', '::after', 'backgroundImage')).toContain('linear-gradient');
  });

  test('on a phone the hero wash stays dark across the whole width, so the words stay readable', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/${SLUG}/`);
    const wash = await pseudo(page, '.wso-hero', '::before', 'backgroundImage');
    const alphas = stopAlphas(wash);
    const color = await pseudo(page, '.wso-hero', '::before', 'backgroundColor');
    // Either a flat colour or a gradient, but nowhere lighter than the old flat wash.
    if (alphas.length) {
      expect(Math.min(...alphas)).toBeGreaterThanOrEqual(0.8);
    } else {
      expect(color).not.toBe('rgba(0, 0, 0, 0)');
    }
  });

  test('the steps photo is shaded dark at the top and bottom', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    const shade = await pseudo(page, '.wso-steps__media', '::after', 'backgroundImage');
    expect(shade).toContain('linear-gradient');
    const alphas = stopAlphas(shade);
    expect(alphas[0]).toBe(1);
    expect(alphas[alphas.length - 1]).toBe(1);
    expect(Math.min(...alphas)).toBeLessThan(0.25);
  });

  test('the options photo has a yellow stripe beside its blue panel', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    expect(await pseudo(page, '.wso-options__media', '::before', 'content')).not.toBe('none');
    expect(await pseudo(page, '.wso-options__media', '::before', 'backgroundColor')).toBe(ACCENT);
    expect(await pseudo(page, '.wso-options__media', '::after', 'backgroundImage')).toContain('linear-gradient');
  });
});
