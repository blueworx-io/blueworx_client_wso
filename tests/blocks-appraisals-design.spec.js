const { test, expect } = require('@playwright/test');
const { createPageWithBlocks, pageIdBySlug, wpEval } = require('./helpers');

// The Appraisals page as the Figma design draws it (file 2T8kLnGHB3NBbhyngS0YPJ, page "5.2 · Appraisals"):
// the type scale, the hero words at the bottom, the blue phrase of the opening statement on its
// own line, and no yellow stripe on the face to face photo. Only the page at /appraisals/ looks
// like this; the other product pages keep their own look.

const SLUG = 'appraisals';
const OTHER = 'blocks-appraisals-design-other';

// The Appraisals layout exactly as a new page starts from it.
function layout() {
  const b64 = wpEval(`echo base64_encode( BlueWorx_Blocks::layout_content( 'appraisals' ) );`).trim();
  return Buffer.from(b64, 'base64').toString('utf8');
}

// Every colour stop's opacity in a computed gradient, in order.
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
  return page.locator(selector).first().evaluate((el, [w, p]) => getComputedStyle(el, w)[p], [which, property]);
}

function fontSize(page, selector) {
  return page.locator(selector).first().evaluate((el) => getComputedStyle(el).fontSize);
}

function style(page, selector, property) {
  return page.locator(selector).first().evaluate((el, p) => getComputedStyle(el)[p], property);
}

test.describe('Appraisals page matches the Figma design', () => {
  // Only the pages this suite makes are removed, by id. An address that is already taken is never reused,
  // so a page already on the test site is neither checked in its place nor deleted.
  const made = [];

  test.beforeAll(() => {
    for (const slug of [SLUG, OTHER]) {
      if (pageIdBySlug(slug)) {
        throw new Error(`The test site already has a page at /${slug}/; remove it before running this suite.`);
      }
    }
    made.push(createPageWithBlocks(SLUG, 'Appraisals', layout()));
    made.push(createPageWithBlocks(OTHER, 'Not the Appraisals page', layout()));
  });

  test.afterAll(() => {
    for (const id of made) {
      wpEval(`wp_delete_post( ${Number(id)}, true );`);
    }
  });

  test('desktop: headings are the size the design draws', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    expect(await fontSize(page, '.wso-hero__heading')).toBe('64px');
    expect(await fontSize(page, '.wso-statement__heading')).toBe('36px');
    expect(await fontSize(page, '.wso-framework__heading')).toBe('48px');
    expect(await fontSize(page, '.wso-cta__heading')).toBe('48px');
    expect(await fontSize(page, '.wso-options__title')).toBe('28px');
  });

  test('desktop: the intro heading has a line of 1.15 and is at most 1000px wide', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    expect(await style(page, '.wso-statement__heading', 'lineHeight')).toBe('41.4px');
    expect(await style(page, '.wso-statement__heading', 'maxWidth')).toBe('1000px');
    const width = await page.locator('.wso-statement__heading').evaluate((el) => el.getBoundingClientRect().width);
    expect(width).toBeLessThanOrEqual(1000);
  });

  test('desktop and phone: body, small and eyebrow text are the size the design draws', async ({ page }) => {
    for (const width of [1440, 375]) {
      await page.setViewportSize({ width, height: 900 });
      await page.goto(`/${SLUG}/`);
      // Body: 16px on a line of 1.6.
      for (const selector of ['.wso-framework__text', '.wso-options__intro', '.wso-cta__side-text']) {
        expect(await fontSize(page, selector), selector).toBe('16px');
        expect(await style(page, selector, 'lineHeight'), selector).toBe('25.6px');
      }
      // Small: 14px on a line of 1.5.
      for (const selector of ['.wso-statement__text', '.wso-statement__card-text', '.wso-framework__note-text', '.wso-options__detail', '.wso-options__step', '.wso-options__cost-text', '.wso-options__aside-text']) {
        expect(await fontSize(page, selector), selector).toBe('14px');
        expect(await style(page, selector, 'lineHeight'), selector).toBe('21px');
      }
      // Eyebrows, and the small headings over the notes: 14px semibold.
      for (const selector of ['.wso-hero__eyebrow', '.wso-statement__eyebrow', '.wso-framework__eyebrow', '.wso-options__eyebrow', '.wso-cta__eyebrow', '.wso-statement__card-label', '.wso-framework__note-label']) {
        expect(await fontSize(page, selector), selector).toBe('14px');
        expect(await style(page, selector, 'fontWeight'), selector).toBe('600');
      }
    }
  });

  test('phone: the headings are the size the design draws', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/${SLUG}/`);
    expect(await fontSize(page, '.wso-hero__heading')).toBe('40px');
    expect(await fontSize(page, '.wso-statement__heading')).toBe('28px');
    expect(await fontSize(page, '.wso-framework__heading')).toBe('32px');
    expect(await fontSize(page, '.wso-cta__heading')).toBe('32px');
    expect(await fontSize(page, '.wso-options__title')).toBe('22px');
  });

  test('desktop: the hero words sit at the bottom of the hero', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    const hero = await page.locator('.wso-hero').boundingBox();
    const button = await page.locator('.wso-hero__buttons').boundingBox();
    const breadcrumb = await page.locator('.wso-hero__breadcrumb').boundingBox();
    // The buttons end one padding above the bottom edge; the breadcrumb stays at the top.
    expect(hero.y + hero.height - (button.y + button.height)).toBeLessThan(100);
    expect(breadcrumb.y - hero.y).toBeLessThan(100);
  });

  test('phone: the hero words sit at the bottom and the photo is no longer almost black', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/${SLUG}/`);
    const hero = await page.locator('.wso-hero').boundingBox();
    const button = await page.locator('.wso-hero__buttons').boundingBox();
    expect(hero.y + hero.height - (button.y + button.height)).toBeLessThan(100);
    // Two washes are laid over the photo: the main one running up from the bottom, and a backing that
    // belongs to the breadcrumb, so it follows the breadcrumb however many rows it wraps to.
    const mainWash = stopAlphas(await pseudo(page, '.wso-hero', '::before', 'backgroundImage'));
    const topWash = stopAlphas(await pseudo(page, '.wso-hero__breadcrumb', '::before', 'backgroundImage'));
    // Dark behind the words at the bottom, clear enough at the top for the photo to show.
    expect(Math.max(...mainWash)).toBeGreaterThan(0.85);
    expect(Math.min(...mainWash)).toBeLessThan(0.4);
    // The backing is heavy behind the breadcrumb and gone just below it.
    expect(topWash[0]).toBeGreaterThan(0.8);
    expect(topWash[topWash.length - 1]).toBe(0);
    // The breadcrumb link is a light grey on the dark wash.
    const link = await page.locator('.wso-hero__breadcrumb a').evaluate((el) => getComputedStyle(el).color);
    expect(link).toBe('rgb(207, 211, 226)');

    // Both washes together, as drawn: the band of the photo straight below the breadcrumb keeps most of
    // its brightness compared with the same band with no wash at all, so it is not nearly black.
    const meanBrightness = async () => {
      const crumb = await page.locator('.wso-hero__breadcrumb').boundingBox();
      const shot = await page.screenshot({ clip: { x: 0, y: crumb.y + crumb.height, width: 375, height: 50 } });
      return page.evaluate(async (b64) => {
        const img = new Image();
        img.src = `data:image/png;base64,${b64}`;
        await img.decode();
        const canvas = document.createElement('canvas');
        canvas.width = img.width;
        canvas.height = img.height;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(img, 0, 0);
        const data = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
        let sum = 0;
        for (let i = 0; i < data.length; i += 4) sum += data[i] * 0.2126 + data[i + 1] * 0.7152 + data[i + 2] * 0.0722;
        return sum / (data.length / 4);
      }, shot.toString('base64'));
    };
    const withWash = await meanBrightness();
    await page.addStyleTag({ content: '.wso-hero::before, .wso-hero__breadcrumb::before, .wso-hero__eyebrow::before { display: none !important; }' });
    const withoutWash = await meanBrightness();
    expect(withoutWash).toBeGreaterThan(0);
    expect(withWash / withoutWash).toBeGreaterThan(0.65);
  });

  test('phone: every breadcrumb link keeps 4.5:1 contrast even over a white photo, wrapped to several rows', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto(`/${SLUG}/`);
    // A long breadcrumb that wraps onto several rows.
    await page.locator('.wso-hero__breadcrumb ol').evaluate((ol) => {
      for (let i = 1; i <= 8; i += 1) {
        const li = document.createElement('li');
        li.innerHTML = `<a href="#">Section number ${i}</a>`;
        ol.appendChild(li);
      }
    });
    // A white photo is the worst case: hide the real one and the link text, then read what is behind each link.
    await page.addStyleTag({ content: '.wso-hero { background: #fff !important; } .wso-hero__image { visibility: hidden !important; } .wso-hero__breadcrumb a { color: transparent !important; }' });
    const links = page.locator('.wso-hero__breadcrumb a');
    const count = await links.count();
    expect(count).toBeGreaterThan(8);
    const rows = new Set();
    // The link colour, rgb(207, 211, 226).
    const lin = (v) => { const c = v / 255; return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); };
    const linkLum = 0.2126 * lin(207) + 0.7152 * lin(211) + 0.0722 * lin(226);
    for (let i = 0; i < count; i += 1) {
      const box = await links.nth(i).boundingBox();
      rows.add(Math.round(box.y));
      const shot = await page.screenshot({ clip: { x: box.x, y: box.y, width: box.width, height: box.height } });
      const lightest = await page.evaluate(async (b64) => {
        const img = new Image();
        img.src = `data:image/png;base64,${b64}`;
        await img.decode();
        const canvas = document.createElement('canvas');
        canvas.width = img.width;
        canvas.height = img.height;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(img, 0, 0);
        const data = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
        const l = (v) => { const c = v / 255; return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); };
        let max = 0;
        for (let k = 0; k < data.length; k += 4) max = Math.max(max, 0.2126 * l(data[k]) + 0.7152 * l(data[k + 1]) + 0.0722 * l(data[k + 2]));
        return max;
      }, shot.toString('base64'));
      expect((linkLum + 0.05) / (lightest + 0.05)).toBeGreaterThanOrEqual(4.5);
    }
    expect(rows.size).toBeGreaterThanOrEqual(4);
  });

  test('phone: the yellow label above the headline keeps 4.5:1 contrast even over a white photo', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/${SLUG}/`);
    const label = page.locator('.wso-hero__eyebrow');
    const color = await label.evaluate((el) => getComputedStyle(el).color);
    const [r, g, b] = color.match(/[0-9.]+/g).map(Number);
    const lin = (v) => { const c = v / 255; return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); };
    const labelLum = 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b);
    // A white photo is the worst case: hide the real one and the label text, then read what is behind the label.
    await page.addStyleTag({ content: '.wso-hero { background: #fff !important; } .wso-hero__image { visibility: hidden !important; } .wso-hero__eyebrow { color: transparent !important; }' });
    const box = await label.boundingBox();
    const shot = await page.screenshot({ clip: { x: box.x, y: box.y, width: box.width, height: box.height } });
    const lightest = await page.evaluate(async (b64) => {
      const img = new Image();
      img.src = `data:image/png;base64,${b64}`;
      await img.decode();
      const canvas = document.createElement('canvas');
      canvas.width = img.width;
      canvas.height = img.height;
      const ctx = canvas.getContext('2d');
      ctx.drawImage(img, 0, 0);
      const data = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
      const l = (v) => { const c = v / 255; return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); };
      let max = 0;
      for (let k = 0; k < data.length; k += 4) max = Math.max(max, 0.2126 * l(data[k]) + 0.7152 * l(data[k + 1]) + 0.0722 * l(data[k + 2]));
      return max;
    }, shot.toString('base64'));
    expect((labelLum + 0.05) / (lightest + 0.05)).toBeGreaterThanOrEqual(4.5);
  });

  for (const withLabel of [true, false]) test(`phone: the fades behind the breadcrumb and label darken only the photo, never the headline (${withLabel ? 'with' : 'without'} the label)`, async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto(`/${SLUG}/`);
    // A long breadcrumb that wraps onto several rows, so it sits close to the headline.
    await page.locator('.wso-hero__breadcrumb ol').evaluate((ol) => {
      for (let i = 1; i <= 8; i += 1) {
        const li = document.createElement('li');
        li.innerHTML = `<a href="#">Section number ${i}</a>`;
        ol.appendChild(li);
      }
    });
    // Pure red words on a white hero with no photo and no main wash: only the two fades can change a letter.
    await page.addStyleTag({ content: '.wso-hero { background: #fff !important; min-height: 0 !important; } .wso-hero__image, .wso-hero::before { display: none !important; } .wso-hero__heading, .wso-hero__heading * { color: #f00 !important; } .wso-hero__eyebrow, .wso-hero__breadcrumb a, .wso-hero__breadcrumb li { color: transparent !important; }' + (withLabel ? '' : ' .wso-hero__eyebrow { display: none !important; }') });
    const box = await page.locator('.wso-hero__heading').boundingBox();
    const above = await page.locator(withLabel ? '.wso-hero__eyebrow' : '.wso-hero__breadcrumb').boundingBox();
    // The headline is close enough to the label (or the breadcrumb) for its fade to reach the headline's box.
    expect(box.y - (above.y + above.height)).toBeLessThan(24);
    const clip = { x: box.x, y: box.y, width: box.width, height: Math.min(box.height, 40) };
    const withFades = await page.screenshot({ clip });
    // The same words with both fades switched off are the reference for which pixels are inside a letter.
    await page.addStyleTag({ content: '.wso-hero__breadcrumb::before, .wso-hero__eyebrow::before { display: none !important; }' });
    const reference = await page.screenshot({ clip });
    const dimmed = await page.evaluate(async ([a, r]) => {
      const read = async (b64) => {
        const img = new Image();
        img.src = `data:image/png;base64,${b64}`;
        await img.decode();
        const canvas = document.createElement('canvas');
        canvas.width = img.width;
        canvas.height = img.height;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(img, 0, 0);
        return ctx.getImageData(0, 0, canvas.width, canvas.height).data;
      };
      const drawn = await read(a);
      const plain = await read(r);
      let letters = 0;
      let changed = 0;
      for (let k = 0; k < plain.length; k += 4) {
        // A pixel wholly inside a letter (the edges blend with the page behind, which is not the point here).
        if (plain[k] > 245 && plain[k + 1] < 15 && plain[k + 2] < 15) {
          letters += 1;
          // However the fade tints it (darker, or towards the ink blue), it should still be the same red.
          if (Math.abs(drawn[k] - plain[k]) > 20 || Math.abs(drawn[k + 1] - plain[k + 1]) > 20 || Math.abs(drawn[k + 2] - plain[k + 2]) > 20) changed += 1;
        }
      }
      return { letters, changed };
    }, [withFades.toString('base64'), reference.toString('base64')]);
    // A fade painted over any part of the letters, even only the tops, would change many of their pixels
    // (a handful of smoothed edge pixels is allowed).
    expect(dimmed.letters).toBeGreaterThan(50);
    expect(dimmed.changed).toBeLessThanOrEqual(dimmed.letters * 0.01);
  });

  test('desktop: the blue phrase of the opening statement starts its own line', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    // The blue phrase starts below the words before it, and the full stop after it stays on its last line.
    const lines = await page.locator('.wso-statement__heading').evaluate((el) => {
      const blue = el.querySelector('strong');
      const rect = (node, from, to) => {
        const range = document.createRange();
        range.setStart(node, from);
        range.setEnd(node, to);
        return range.getBoundingClientRect();
      };
      const before = blue.previousSibling;
      const after = blue.nextSibling;
      const blueText = blue.firstChild;
      return {
        beforeTop: rect(before, before.length - 2, before.length - 1).top,
        lineHeight: parseFloat(getComputedStyle(el).lineHeight),
        blueTop: rect(blueText, 0, 1).top,
        blueLastTop: rect(blueText, blueText.length - 1, blueText.length).top,
        stopTop: after ? rect(after, 0, 1).top : null,
        stop: after ? after.textContent.charAt(0) : '',
      };
    });
    // Glyph boxes overlap a little on a tight line, so measure by whole lines: the phrase starts a line below.
    expect(lines.blueTop).toBeGreaterThanOrEqual(lines.beforeTop + lines.lineHeight * 0.9);
    if (lines.stop === '.') {
      expect(Math.abs(lines.stopTop - lines.blueLastTop)).toBeLessThan(2);
    }
  });

  test('desktop: a heading that starts with the blue phrase, or already breaks before it, gets no extra blank line', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    const gaps = await page.locator('.wso-statement__heading').evaluate((el) => {
      const rect = (node, from, to) => {
        const range = document.createRange();
        range.setStart(node, from);
        range.setEnd(node, to);
        return range.getBoundingClientRect();
      };
      const lineHeight = parseFloat(getComputedStyle(el).lineHeight);
      el.innerHTML = '<strong>Starts bold</strong> and carries on.';
      const first = el.querySelector('strong').firstChild;
      const startGap = rect(first, 0, 1).top - el.getBoundingClientRect().top;
      el.innerHTML = 'Words<br><strong>Bold after a break</strong>.';
      const words = el.firstChild;
      const bold = el.querySelector('strong').firstChild;
      const breakGap = rect(bold, 0, 1).top - rect(words, 0, 1).bottom;
      return { startGap, breakGap, lineHeight };
    });
    // The first words sit at the very top, and the bold words on the line straight under the break.
    expect(gaps.startGap).toBeLessThan(gaps.lineHeight / 2);
    expect(gaps.breakGap).toBeLessThan(gaps.lineHeight / 2);
  });

  test('phone: the blue phrase still runs on in the heading', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/${SLUG}/`);
    expect(await page.locator('.wso-statement__heading strong').evaluate((el) => getComputedStyle(el).display)).toBe('inline');
    expect(await pseudo(page, '.wso-statement__heading strong', '::before', 'content')).toBe('none');
  });

  test('desktop: the face to face photo has no yellow stripe, only the blue panel', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    const stripe = await pseudo(page, '.wso-options__media', '::before', 'content');
    const stripeShown = await pseudo(page, '.wso-options__media', '::before', 'display');
    expect(stripe === 'none' || stripeShown === 'none').toBe(true);
    expect(await pseudo(page, '.wso-options__media', '::after', 'backgroundImage')).toContain('linear-gradient');
  });

  test('a page that is not the Appraisals page keeps the shared sizes and look', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${OTHER}/`);
    expect(await fontSize(page, '.wso-statement__heading')).toBe('44px');
    expect(await page.locator('.wso-statement__heading strong').evaluate((el) => getComputedStyle(el).display)).toBe('inline');
    expect(await pseudo(page, '.wso-options__media', '::before', 'display')).toBe('block');
  });

  test('no sideways scrolling on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/${SLUG}/`);
    const wider = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth);
    expect(wider).toBe(false);
  });
});
