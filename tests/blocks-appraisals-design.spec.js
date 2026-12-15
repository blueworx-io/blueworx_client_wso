const { test, expect } = require('@playwright/test');
const { createPageWithBlocks, pageIdBySlug, wpEval } = require('./helpers');

// The Appraisals page as the Figma design draws it (file 2T8kLnGHB3NBbhyngS0YPJ, page "5.2 · Appraisals"):
// the type scale, the spacing, the hero words together at the bottom, the blue phrase of the opening
// statement on its own line, and a plain face to face photo. Only the page at /appraisals/ looks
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

  test('desktop: the hero is 565px tall, with the breadcrumb and words together at the bottom', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    const hero = await page.locator('.wso-hero').boundingBox();
    const button = await page.locator('.wso-hero__buttons .wso-button').boundingBox();
    const breadcrumb = await page.locator('.wso-hero__breadcrumb').boundingBox();
    const eyebrow = await page.locator('.wso-hero__eyebrow').boundingBox();
    expect(hero.height).toBe(565);
    expect(Math.round(button.height)).toBe(53);
    expect(Math.abs(hero.y + hero.height - (button.y + button.height) - 69)).toBeLessThanOrEqual(1);
    expect(Math.abs(eyebrow.y - (breadcrumb.y + breadcrumb.height) - 16)).toBeLessThanOrEqual(1);
  });

  test('phone: the hero words sit at the bottom and the photo is no longer almost black', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/${SLUG}/`);
    const hero = await page.locator('.wso-hero').boundingBox();
    const button = await page.locator('.wso-hero__buttons').boundingBox();
    expect(hero.y + hero.height - (button.y + button.height)).toBeLessThan(100);
    // The wash over the photo is dark behind the words and thins towards the top, where the photo shows.
    const wash = stopAlphas(await pseudo(page, '.wso-hero', '::before', 'backgroundImage'));
    expect(Math.max(...wash)).toBeGreaterThan(0.85);
    expect(Math.min(...wash)).toBeLessThan(0.4);

    // As drawn: the top of the photo keeps most of its brightness, so it is not nearly black.
    const meanBrightness = async () => {
      const shot = await page.screenshot({ clip: { x: 0, y: hero.y, width: 375, height: 50 } });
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
    await page.addStyleTag({ content: '.wso-hero::before { display: none !important; }' });
    const withoutWash = await meanBrightness();
    expect(withoutWash).toBeGreaterThan(0);
    expect(withWash / withoutWash).toBeGreaterThan(0.6);
  });

  test('phone: every breadcrumb link keeps 4.5:1 contrast even over a white photo, on a narrow phone', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto(`/${SLUG}/`);
    // A longer breadcrumb, as it would be under a parent page.
    await page.locator('.wso-hero__breadcrumb ol').evaluate((ol) => {
      for (const name of ['Products', 'Referee development']) {
        const li = document.createElement('li');
        li.innerHTML = `<a href="#">${name}</a>`;
        ol.appendChild(li);
      }
    });
    const color = await page.locator('.wso-hero__breadcrumb a').first().evaluate((el) => getComputedStyle(el).color);
    const [r, g, b] = color.match(/[0-9.]+/g).map(Number);
    // A white photo is the worst case: hide the real one and the link text, then read what is behind each link.
    await page.addStyleTag({ content: '.wso-hero { background: #fff !important; } .wso-hero__image { visibility: hidden !important; } .wso-hero__breadcrumb a { color: transparent !important; }' });
    const links = page.locator('.wso-hero__breadcrumb a');
    const count = await links.count();
    expect(count).toBe(3);
    const lin = (v) => { const c = v / 255; return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); };
    const linkLum = 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b);
    for (let i = 0; i < count; i += 1) {
      const box = await links.nth(i).boundingBox();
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

  for (const width of [1440, 375]) test(`at ${width}px the blue phrase of the opening statement starts its own line`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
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

  test('the face to face photo is plain, at the size the design draws', async ({ page }) => {
    for (const [width, height] of [[1440, 540], [768, 380], [375, 220]]) {
      await page.setViewportSize({ width, height: 900 });
      await page.goto(`/${SLUG}/`);
      for (const which of ['::before', '::after']) {
        expect(await pseudo(page, '.wso-options__media', which, 'display'), `${which} at ${width}`).toBe('none');
      }
      expect(Math.round((await page.locator('.wso-options__image').boundingBox()).height), String(width)).toBe(height);
    }
  });

  test('every band has the padding and the 5px blue rule the design draws', async ({ page }) => {
    for (const [width, padding, related] of [[1440, '128px', '64px'], [768, '96px', '64px'], [375, '64px', '64px']]) {
      await page.setViewportSize({ width, height: 900 });
      await page.goto(`/${SLUG}/`);
      for (const name of ['statement', 'framework', 'options', 'cta', 'related']) {
        const label = `${name} at ${width}`;
        expect(await style(page, `.wso-${name}`, 'paddingTop'), label).toBe('related' === name ? related : padding);
        expect(await style(page, `.wso-${name}`, 'borderBottomWidth'), label).toBe('5px');
        expect(await style(page, `.wso-${name}`, 'borderBottomColor'), label).toBe('rgb(35, 170, 255)');
      }
    }
  });

  test('tablet: the headings are the size the design draws', async ({ page }) => {
    await page.setViewportSize({ width: 768, height: 900 });
    await page.goto(`/${SLUG}/`);
    expect(await fontSize(page, '.wso-statement__heading')).toBe('32px');
    for (const selector of ['.wso-framework__heading', '.wso-options__heading', '.wso-cta__heading']) {
      expect(await fontSize(page, selector), selector).toBe('40px');
    }
    expect(await fontSize(page, '.wso-framework__stat-value')).toBe('52px');
    expect(await fontSize(page, '.wso-options__title')).toBe('26px');
    expect(await fontSize(page, '.wso-options__price-amount')).toBe('32px');
  });

  test('the comparison heading, the big number and the prices follow the type scale', async ({ page }) => {
    for (const [width, heading, stat, statLabel, price] of [[1440, '48px', '64px', '18px', '36px'], [375, '32px', '40px', '17px', '28px']]) {
      await page.setViewportSize({ width, height: 900 });
      await page.goto(`/${SLUG}/`);
      expect(await fontSize(page, '.wso-options__heading'), String(width)).toBe(heading);
      expect(await fontSize(page, '.wso-framework__stat-value'), String(width)).toBe(stat);
      expect(await fontSize(page, '.wso-framework__stat-label'), String(width)).toBe(statLabel);
      expect(await fontSize(page, '.wso-options__price-amount'), String(width)).toBe(price);
      expect(await fontSize(page, '.wso-options__subheading'), String(width)).toBe('16px');
    }
  });

  test('desktop: the columns are as wide as the design draws them', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    const widths = (selector) => page.locator(selector).evaluateAll((els) => els.map((el) => Math.round(el.getBoundingClientRect().width)));
    expect(await widths('.wso-statement__text')).toEqual([360, 360]);
    expect(await widths('.wso-statement__card')).toEqual([572, 572]);
    expect(await widths('.wso-framework__body')).toEqual([600]);
    expect(await widths('.wso-options__option')).toEqual([572, 572]);
    expect(await widths('.wso-cta__side-text')).toEqual([420]);
  });

  test('desktop: each option runs straight on, with its steps under thin rules', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    // "How it works" follows 16px after the words above it, in both options, whatever their length.
    const gaps = await page.locator('.wso-options__option').evaluateAll((els) =>
      els.map((el) => {
        const words = [...el.querySelectorAll('.wso-options__head p')].pop().getBoundingClientRect();
        return Math.round(el.querySelector('.wso-options__subheading').getBoundingClientRect().top - words.bottom);
      })
    );
    expect(gaps).toEqual([16, 16]);
    expect(await style(page, '.wso-options__step', 'borderTopWidth')).toBe('1px');
    expect(await style(page, '.wso-options__step', 'borderBottomWidth')).toBe('0px');
    expect(await style(page, '.wso-options__subheading', 'borderBottomWidth')).toBe('0px');
    expect(await style(page, '.wso-options__step', 'color')).toBe('rgb(1, 29, 62)');
  });

  test('the call to action has the small slanted panel and a 53px button', async ({ page }) => {
    for (const [width, height] of [[1440, '155px'], [768, '195px']]) {
      await page.setViewportSize({ width, height: 900 });
      await page.goto(`/${SLUG}/`);
      expect(await pseudo(page, '.wso-cta', '::before', 'height'), String(width)).toBe(height);
      expect(await pseudo(page, '.wso-cta', '::before', 'width'), String(width)).toBe('490px');
      expect(Math.round((await page.locator('.wso-cta .wso-button').boundingBox()).height), String(width)).toBe(53);
    }
    expect(await style(page, '.wso-cta__aside', 'borderLeftWidth')).toBe('3px');
  });

  test('the "Also from WSO" links are 18px with 14px words', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    expect(await fontSize(page, '.wso-related__title')).toBe('18px');
    expect(await fontSize(page, '.wso-related__text')).toBe('14px');
  });

  test('a page that is not the Appraisals page keeps the shared sizes and look', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${OTHER}/`);
    expect(await fontSize(page, '.wso-statement__heading')).toBe('44px');
    expect(await page.locator('.wso-statement__heading strong').evaluate((el) => getComputedStyle(el).display)).toBe('inline');
    expect(await pseudo(page, '.wso-options__media', '::before', 'display')).toBe('block');
    expect((await page.locator('.wso-hero').boundingBox()).height).toBe(560);
    expect(await fontSize(page, '.wso-related__title')).toBe('26px');
  });

  test('no sideways scrolling on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/${SLUG}/`);
    const wider = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth);
    expect(wider).toBe(false);
  });
});
