const { test, expect } = require('@playwright/test');
const { blockMarkup, createPageWithBlocks, deletePageBySlug, openEditor, useAdminSession, wpEval } = require('./helpers');

// The Event Management page against its Figma design (file IaM3evRwHu0FvMJJq6J4OI), desktop and phone:
// text size, where the hero headline sits, the proof and steps photographs.

const SLUG = 'blocks-em-figma';
const ACCENT = 'rgb(244, 231, 37)';
const PRIMARY = 'rgb(35, 170, 255)';
const DEEP_BLUE = 'rgb(15, 108, 176)';

function patternContent(name) {
  const b64 = wpEval(
    `$p = WP_Block_Patterns_Registry::get_instance()->get_registered( ${JSON.stringify(name)} ); echo $p ? base64_encode( $p['content'] ) : '';`
  ).trim();
  if (!b64) throw new Error(`Pattern ${name} is not registered`);
  return Buffer.from(b64, 'base64').toString('utf8');
}

const DESKTOP = { width: 1440, height: 900 };
const PHONE = { width: 375, height: 800 };

const px = (page, selector, property, pseudo) =>
  page.locator(selector).first().evaluate((el, [p, w]) => getComputedStyle(el, w || null)[p], [property, pseudo]);

const box = (page, selector) => page.locator(selector).first().evaluate((el) => {
  const r = el.getBoundingClientRect();
  return { top: r.top + window.scrollY, bottom: r.bottom + window.scrollY, left: r.left, right: r.right, height: r.height };
});

test.describe('Event Management page matches its Figma design', () => {
  test.beforeAll(() => {
    createPageWithBlocks(SLUG, 'EM figma', patternContent('wso/page-event-management'));
  });
  test.afterAll(() => deletePageBySlug(SLUG));

  test.describe('text size (a fifth smaller than the first build)', () => {
    test('desktop', async ({ page }) => {
      await page.setViewportSize(DESKTOP);
      await page.goto(`/${SLUG}/`);
      expect(await px(page, '.wso-hero__heading', 'fontSize')).toBe('44.8px');
      expect(await px(page, '.wso-hero__text', 'fontSize')).toBe('12.8px');
      expect(await px(page, '.wso-statement__heading', 'fontSize')).toBe('35.2px');
      expect(await px(page, '.wso-proof__heading', 'fontSize')).toBe('22.4px');
      expect(await px(page, '.wso-proof__stat-value', 'fontSize')).toBe('51.2px');
      expect(await px(page, '.wso-steps__heading', 'fontSize')).toBe('35.2px');
    });

    test('phone', async ({ page }) => {
      await page.setViewportSize(PHONE);
      await page.goto(`/${SLUG}/`);
      expect(await px(page, '.wso-hero__heading', 'fontSize')).toBe('27.2px');
      expect(await px(page, '.wso-statement__heading', 'fontSize')).toBe('22.4px');
      expect(await px(page, '.wso-steps__heading', 'fontSize')).toBe('22.4px');
    });

    test('small print never goes below 12px', async ({ page }) => {
      await page.setViewportSize(PHONE);
      await page.goto(`/${SLUG}/`);
      const smallest = await page.evaluate(() =>
        Math.min(...[...document.querySelectorAll('.wso-section :is(p, li, a, span, h3)')]
          .filter((el) => el.textContent.trim() && el.offsetParent)
          .map((el) => parseFloat(getComputedStyle(el).fontSize)))
      );
      expect(smallest).toBeGreaterThanOrEqual(12);
    });

    test('a page not marked for it keeps the normal sizes', async ({ page }) => {
      const slug = 'blocks-em-figma-other';
      createPageWithBlocks(slug, 'Other', patternContent('wso/page-appraisals'));
      try {
        await page.setViewportSize(DESKTOP);
        await page.goto(`/${slug}/`);
        expect(await px(page, '.wso-hero__heading', 'fontSize')).toBe('56px');
      } finally {
        deletePageBySlug(slug);
      }
    });
  });

  for (const [name, size] of [['desktop', DESKTOP], ['phone', PHONE]]) {
    test(`hero: the headline sits at the bottom (${name})`, async ({ page }) => {
      await page.setViewportSize(size);
      await page.goto(`/${SLUG}/`);
      const hero = await box(page, '.wso-hero');
      const button = await box(page, '.wso-hero__button');
      const heading = await box(page, '.wso-hero__heading');
      // The words and button end at the bottom padding of the band, not in its middle.
      expect(hero.bottom - button.bottom).toBeLessThanOrEqual(80);
      if (name === 'desktop') {
        expect((heading.top + heading.bottom) / 2).toBeGreaterThan(hero.top + hero.height / 2);
      }
    });
  }

  for (const [name, size] of [['desktop', DESKTOP], ['phone', PHONE]]) {
    test(`intro: only the closing line is blue, on its own line (${name})`, async ({ page }) => {
      await page.setViewportSize(size);
      await page.goto(`/${SLUG}/`);
      const r = await page.locator('.wso-statement__heading').evaluate((h) => {
        const strong = h.querySelector('strong');
        const first = h.firstChild.textContent;
        return {
          blue: strong.textContent,
          colour: getComputedStyle(strong).color,
          plainColour: getComputedStyle(h).color,
          lead: first,
          strongTop: strong.getBoundingClientRect().top,
          headingTop: h.getBoundingClientRect().top,
          brBeforeStrong: strong.previousElementSibling && strong.previousElementSibling.tagName,
        };
      });
      expect(r.blue).toBe('— to make the process as seamless as possible.');
      // The deeper blue: the light blue is only 2.5:1 on white, too faint for large text.
      expect(r.colour).toBe(DEEP_BLUE);
      expect(r.plainColour).not.toBe(DEEP_BLUE);
      expect(r.lead).toContain('single-fee, turnkey solution for appointing referees');
      expect(r.brBeforeStrong).toBe('BR');
      expect(r.strongTop).toBeGreaterThan(r.headingTop + 5);
    });
  }

  test('the smaller text follows the page, not anything typed on a section', async ({ page }) => {
    // The layout carries no styling setting: a page is the Event Management page because it holds the proof and steps sections.
    const layout = patternContent('wso/page-event-management');
    expect(layout).not.toContain('smallText');
    expect(layout).not.toContain('className');
    // A hero on its own page, even with the class typed by hand as a client could, keeps the normal size.
    const slug = 'blocks-em-figma-class';
    createPageWithBlocks(slug, 'Class only', '<!-- wp:wso/section-hero {"heading":"Hello","className":"wso-text-scaled"} /-->');
    try {
      await page.setViewportSize(DESKTOP);
      await page.goto(`/${slug}/`);
      expect(await px(page, '.wso-hero__heading', 'fontSize')).toBe('56px');
    } finally {
      deletePageBySlug(slug);
    }
  });

  test('a page saved by the previous layout (its own intro wording, no styling setting) gets the design too', async ({ page }) => {
    const slug = 'blocks-em-figma-old';
    // The layout before this one saved the intro with the blue on the middle words, and nothing about text size (its heading is read in the design's way).
    const previous = patternContent('wso/page-event-management').replace(
      /<!-- wp:wso\/section-statement [\s\S]*? \/-->/,
      blockMarkup('wso/section-statement', {
        eyebrow: 'What WSO does for you',
        heading: 'A hassle-free, <strong>single-fee, turnkey solution</strong> for appointing referees — to make the process as seamless as possible.',
        textOne: 'If you are running an event and are not sure which referees to use, WSO Event Management is an ideal solution.',
        textTwo: 'WSO also works closely with many PSA Challenger Tour events.',
      })
    );
    expect(previous).toContain('turnkey solution');
    expect(previous).not.toContain('smallText');
    createPageWithBlocks(slug, 'Old layout', previous);
    try {
      await page.setViewportSize(DESKTOP);
      await page.goto('/' + slug + '/');
      expect(await px(page, '.wso-hero__heading', 'fontSize')).toBe('44.8px');
      expect(await page.locator('[data-wso-small-text]').count()).toBe(6);
      // Its words are the same; the design's blue now sits on the closing line (read when the page is drawn, not re-saved).
      await expect(page.locator('.wso-statement__heading strong')).toHaveText('— to make the process as seamless as possible.');
      expect(await px(page, '.wso-statement__heading', 'fontSize')).toBe('35.2px');
    } finally {
      deletePageBySlug(slug);
    }
  });

  test('a preview is judged by the content being previewed, not the last saved version', async ({ page }) => {
    const slug = 'blocks-em-figma-preview';
    const layout = patternContent('wso/page-event-management');
    // The saved page is a plain hero; the unsaved change (an autosave, which is what Preview shows) is the Event Management layout.
    const id = createPageWithBlocks(slug, 'Preview', '<!-- wp:wso/section-hero {"heading":"Hello"} /-->');
    try {
      // Save the layout as an autosave the way the editor does (the REST autosave), which hands back the Preview link.
      await useAdminSession(page);
      const nonce = (await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
      const saved = await page.request.post('/?rest_route=/wp/v2/pages/' + id + '/autosaves', {
        headers: { 'X-WP-Nonce': nonce },
        data: { content: layout, title: 'Preview' },
      });
      expect(saved.ok()).toBe(true);
      const previewLink = (await saved.json()).preview_link;
      expect(previewLink).toContain('preview_nonce');
      await page.setViewportSize(DESKTOP);
      await page.goto(previewLink);
      expect(await px(page, '.wso-hero__heading', 'fontSize')).toBe('44.8px');
      expect(await page.locator('[data-wso-small-text]').count()).toBe(6);
      // The published page, saved version only, keeps the normal size.
      await page.context().clearCookies();
      await page.goto('/' + slug + '/');
      expect(await px(page, '.wso-hero__heading', 'fontSize')).toBe('56px');
      expect(await page.locator('[data-wso-small-text]').count()).toBe(0);
    } finally {
      deletePageBySlug(slug);
    }
  });

  test('spacing in the saved comments, or a Group around the sections, does not drop the design', async ({ page }) => {
    const slug = 'blocks-em-figma-shape';
    const layout = patternContent('wso/page-event-management');
    // The comments rewritten with extra spaces, and the whole page inside a Group.
    const spaced = layout.replace(/<!-- wp:/g, '<!--   wp:');
    createPageWithBlocks(slug, 'Shape', '<!-- wp:group -->\n<div class="wp-block-group">' + spaced + '</div>\n<!-- /wp:group -->');
    try {
      await page.setViewportSize(DESKTOP);
      await page.goto(`/${slug}/`);
      expect(await px(page, '.wso-hero__heading', 'fontSize')).toBe('44.8px');
    } finally {
      deletePageBySlug(slug);
    }
  });

  test('the editor preview matches the published page', async ({ page }) => {
    const canvas = await openEditor(page, SLUG);
    const hero = canvas.locator('.wp-block-wso-section-hero').first();
    await expect(hero).toHaveAttribute('data-wso-small-text', 'true');
    await expect(canvas.locator('.wp-block-wso-section-statement').first()).toHaveAttribute('data-wso-small-text', 'true');
    expect(await hero.locator('.wso-hero__heading').evaluate((h) => getComputedStyle(h).fontSize)).toBe('44.8px');
  });

  test('the editor checks for the Event Management layout once per update, not once per block', async ({ page }) => {
    await openEditor(page, SLUG);
    const checks = () => page.evaluate(() => window.wsoBlocks.eventPageChecks());
    // Let the editor settle after loading, then make one change.
    await page.waitForTimeout(1000);
    const before = await checks();
    await page.evaluate(() => {
      const first = wp.data.select('core/block-editor').getBlocks()[0];
      wp.data.dispatch('core/block-editor').updateBlockAttributes(first.clientId, { heading: 'Changed once' });
    });
    await page.waitForTimeout(1000);
    const after = await checks();
    expect(after - before).toBe(1);
    // The six sections on this page are all still marked.
    expect(await page.frameLocator('iframe[name="editor-canvas"]').locator('[data-wso-small-text="true"]').count()).toBe(6);
  });

  test('Appraisals keeps its hero centred, not at the bottom', async ({ page }) => {
    const slug = 'blocks-em-figma-ap';
    createPageWithBlocks(slug, 'AP hero', patternContent('wso/page-appraisals'));
    try {
      await page.setViewportSize(DESKTOP);
      await page.goto(`/${slug}/`);
      const hero = await box(page, '.wso-hero');
      const inner = await box(page, '.wso-hero__inner');
      expect(Math.abs((inner.top + inner.bottom) / 2 - (hero.top + hero.bottom) / 2)).toBeLessThanOrEqual(6);
    } finally {
      deletePageBySlug(slug);
    }
  });

  test('hero: the breadcrumb stays at the top', async ({ page }) => {
    await page.setViewportSize(DESKTOP);
    await page.goto(`/${SLUG}/`);
    const hero = await box(page, '.wso-hero');
    const crumb = await box(page, '.wso-hero__breadcrumb');
    expect(crumb.top - hero.top).toBeLessThanOrEqual(80);
  });

  test('proof: on desktop the text is centred in the band', async ({ page }) => {
    await page.setViewportSize(DESKTOP);
    await page.goto(`/${SLUG}/`);
    const band = await box(page, '.wso-proof');
    const inner = await box(page, '.wso-proof__inner');
    expect(Math.abs((inner.top + inner.bottom) / 2 - (band.top + band.bottom) / 2)).toBeLessThanOrEqual(4);
  });

  test('proof: on a phone the photograph has its blue and yellow stripes', async ({ page }) => {
    await page.setViewportSize(PHONE);
    await page.goto(`/${SLUG}/`);
    for (const [which, colour] of [['::before', PRIMARY], ['::after', ACCENT]]) {
      expect(await px(page, '.wso-proof__media', 'display', which)).not.toBe('none');
      expect(await px(page, '.wso-proof__media', 'backgroundColor', which)).toBe(colour);
    }
    expect(await px(page, '.wso-proof__image', 'clipPath')).not.toBe('none');
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
  });

  test('steps: on desktop the photograph is not faded and has its yellow stripe', async ({ page }) => {
    await page.setViewportSize(DESKTOP);
    await page.goto(`/${SLUG}/`);
    expect(await px(page, '.wso-steps__media', 'backgroundImage', '::after')).toBe('none');
    expect(await px(page, '.wso-steps__media', 'backgroundColor', '::after')).toBe(ACCENT);
    expect(await px(page, '.wso-steps__media', 'backgroundColor', '::before')).toBe(PRIMARY);
  });

  test('steps: on a phone the photograph sits above the steps', async ({ page }) => {
    await page.setViewportSize(PHONE);
    await page.goto(`/${SLUG}/`);
    const media = await box(page, '.wso-steps__media');
    const list = await box(page, '.wso-steps__list');
    const heading = await box(page, '.wso-steps__heading');
    expect(media.bottom).toBeLessThanOrEqual(heading.top);
    expect(media.bottom).toBeLessThanOrEqual(list.top);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
  });
});
