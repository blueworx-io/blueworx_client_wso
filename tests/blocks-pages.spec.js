const { test, expect } = require('@playwright/test');
const { createPageWithBlocks, deletePageBySlug, openEditor, wpEval } = require('./helpers');

// Each page is made from the pattern WordPress has registered, read back
// through PHP, so these tests cover exactly what a person gets from the inserter.
function patternContent(name) {
  const b64 = wpEval(
    `$p = WP_Block_Patterns_Registry::get_instance()->get_registered( ${JSON.stringify(name)} ); echo $p ? base64_encode( $p['content'] ) : '';`
  ).trim();
  if (!b64) {
    throw new Error(`Pattern ${name} is not registered`);
  }
  return Buffer.from(b64, 'base64').toString('utf8');
}

const PAGES = [
  {
    slug: 'blocks-page-event-management',
    pattern: 'wso/page-event-management',
    search: 'Event Management',
    sections: ['hero', 'statement', 'proof', 'steps', 'cta', 'related'],
    sentences: {
      hero: 'The right referees, available and at your event — WSO removes the stress for you and makes it an enjoyable experience.',
      statement:
        'WSO also works closely with many PSA Challenger Tour events, collaborating with you to appoint the best officiating team available for the event.',
      proof: 'WSO is the official appointing body for PSA Squash Tour World Events and major World Squash Championships.',
      steps: 'WSO offers a complete package for a single fee to make appointing referees as logistically seamless as possible.',
      cta: 'Cost varies depending on the number of referees required, the duration of the event, and the number of courts required.',
      related: 'A catalogue of defined WSO workshops',
    },
  },
  {
    slug: 'blocks-page-appraisals',
    pattern: 'wso/page-appraisals',
    search: 'Appraisals',
    sections: ['hero', 'statement', 'framework', 'options', 'cta', 'related'],
    sentences: {
      hero: 'Official WSO appraisals with expert feedback — face to face at your event, or online from a recording of your match.',
      statement: 'They are an excellent tool for gaining insight into areas of strength and areas which require extra attention.',
      framework: 'WSO fully recognises completed and signed-off appraisals as part of your practical work. Appraisals will count towards your practical portfolio.',
      options: 'A WSO appraiser will review the match.',
      cta: 'Tell us whether you need an appraiser at your event or an online appraisal of a recorded match, and WSO will arrange it.',
      related: 'Turnkey referee appointments for your event',
    },
  },
];

for (const pg of PAGES) {
  test.describe(`${pg.pattern} page`, () => {
    test.beforeAll(() => {
      deletePageBySlug(pg.slug);
      createPageWithBlocks(pg.slug, `${pg.search} test`, patternContent(pg.pattern));
    });
    test.afterAll(() => deletePageBySlug(pg.slug));

    test('every section of the design is drawn, in order', async ({ page }) => {
      await page.goto(`/${pg.slug}/`);
      const classes = await page.evaluate(() =>
        [...document.querySelectorAll('[class*="wp-block-wso-section-"]')].map((el) =>
          [...el.classList].find((c) => c.startsWith('wp-block-wso-section-'))
        )
      );
      expect(classes).toEqual(pg.sections.map((s) => `wp-block-wso-section-${s}`));
    });

    test('one h1, and no heading level is skipped', async ({ page }) => {
      await page.goto(`/${pg.slug}/`);
      const levels = await page.evaluate(() =>
        [...document.querySelectorAll('[class*="wp-block-wso-section-"] :is(h1,h2,h3,h4,h5,h6)')].map((h) =>
          Number(h.tagName.slice(1))
        )
      );
      expect(levels.filter((l) => l === 1)).toHaveLength(1);
      expect(levels[0]).toBe(1);
      for (let i = 1; i < levels.length; i++) {
        expect(levels[i] - levels[i - 1]).toBeLessThanOrEqual(1);
      }
    });

    test('every image has alt text', async ({ page }) => {
      await page.goto(`/${pg.slug}/`);
      const alts = await page.evaluate(() =>
        [...document.querySelectorAll('[class*="wp-block-wso-section-"] img')].map((i) => i.getAttribute('alt') || '')
      );
      expect(alts.length).toBeGreaterThan(0);
      for (const alt of alts) {
        expect(alt.trim()).not.toBe('');
      }
    });

    test('no sideways scrolling on a phone', async ({ page }) => {
      await page.setViewportSize({ width: 375, height: 800 });
      await page.goto(`/${pg.slug}/`);
      const width = await page.evaluate(() => document.documentElement.scrollWidth);
      expect(width).toBeLessThanOrEqual(375);
    });

    test('headings stay inside the screen on a phone', async ({ page }) => {
      await page.setViewportSize({ width: 375, height: 800 });
      await page.goto(`/${pg.slug}/`);
      const overflowing = await page.evaluate(() =>
        [...document.querySelectorAll('[class*="wp-block-wso-section-"] :is(h1,h2,h3)')]
          .filter((h) => h.scrollWidth > h.clientWidth + 1 || h.getBoundingClientRect().right > 376)
          .map((h) => h.textContent.trim())
      );
      expect(overflowing).toEqual([]);
    });

    test('the main buttons lead somewhere', async ({ page }) => {
      await page.goto(`/${pg.slug}/`);
      const hrefs = await page.evaluate(() =>
        [...document.querySelectorAll('.wp-block-wso-section-hero .wso-button, .wp-block-wso-section-cta .wso-button')].map(
          (b) => ({ tag: b.tagName, href: b.getAttribute('href') || '' })
        )
      );
      expect(hrefs).toHaveLength(2);
      for (const b of hrefs) {
        expect(b.tag).toBe('A');
        expect(b.href).not.toBe('');
      }
    });

    test('buttons are comfortable to tap on a phone', async ({ page }) => {
      await page.setViewportSize({ width: 375, height: 800 });
      await page.goto(`/${pg.slug}/`);
      const boxes = await page.evaluate(() =>
        [...document.querySelectorAll('.wso-button')].map((b) => {
          const r = b.getBoundingClientRect();
          return { h: r.height, w: r.width };
        })
      );
      expect(boxes.length).toBe(2);
      for (const b of boxes) {
        expect(b.h).toBeGreaterThanOrEqual(44);
        expect(b.w).toBeLessThan(375 - 48);
      }
    });

    test('the wording matches what was approved', async ({ page }) => {
      await page.goto(`/${pg.slug}/`);
      for (const section of pg.sections) {
        const text = await page.locator(`.wp-block-wso-section-${section}`).first().innerText();
        expect(text.replace(/\s+/g, ' ')).toContain(pg.sentences[section]);
      }
    });

    test('the editor accepts the page without marking any section invalid', async ({ page }) => {
      const canvas = await openEditor(page, pg.slug);
      await expect(canvas.locator('[data-type^="wso/section-"]')).toHaveCount(6);
      await expect(canvas.locator('.block-editor-warning')).toHaveCount(0);
      await expect(page.locator('.block-editor-warning')).toHaveCount(0);
      const invalid = await page.evaluate(() =>
        wp.data
          .select('core/block-editor')
          .getBlocks()
          .filter((b) => !b.isValid).length
      );
      expect(invalid).toBe(0);
    });

    test('the pattern is offered in the editor', async ({ page }) => {
      // The editor fills its pattern inserter from this same list. (The harness's inserter
      // panel stays empty for every pattern, core ones included, so the list is asked for directly.)
      await openEditor(page, pg.slug);
      const offered = await page.evaluate(async (name) => {
        const all = await wp.apiFetch({ path: "/wp/v2/block-patterns/patterns" });
        const cats = await wp.apiFetch({ path: "/wp/v2/block-patterns/categories" });
        const found = all.find((p) => p.name === name);
        return { title: found ? found.title : null, categories: found ? found.categories : [], hasCategory: cats.some((c) => c.name === "wso-pages" && c.label === "WSO pages") };
      }, pg.pattern);
      expect(offered.title).toBe(`${pg.search} page`);
      expect(offered.categories).toEqual(["wso-pages"]);
      expect(offered.hasCategory).toBe(true);
    });
  });
}

test.describe('page specifics', () => {
  const EM = 'blocks-page-em-specific';
  const AP = 'blocks-page-ap-specific';
  test.beforeAll(() => {
    deletePageBySlug(EM);
    deletePageBySlug(AP);
    createPageWithBlocks(EM, 'EM specific', patternContent('wso/page-event-management'));
    createPageWithBlocks(AP, 'AP specific', patternContent('wso/page-appraisals'));
  });
  test.afterAll(() => {
    deletePageBySlug(EM);
    deletePageBySlug(AP);
  });

  test('the Workshops link sits inside the appraisal aside', async ({ page }) => {
    await page.goto(`/${AP}/`);
    const link = page.locator('.wso-options__aside-text a');
    await expect(link).toHaveText('Workshops');
    await expect(link).toHaveAttribute('href', '/products/workshops/');
  });

  test('the two options stack on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/${AP}/`);
    const xs = await page.evaluate(() =>
      [...document.querySelectorAll('.wso-options__option')].map((o) => Math.round(o.getBoundingClientRect().x))
    );
    expect(xs).toHaveLength(2);
    expect(xs[0]).toBe(xs[1]);
  });

  test('the two options share the same vertical rhythm side by side', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${AP}/`);
    const gap = await page.evaluate(() => {
      const o = document.querySelector('.wso-options__option');
      const head = o.querySelector('.wso-options__head').getBoundingClientRect();
      const how = o.querySelector('.wso-options__how').getBoundingClientRect();
      return how.top - head.bottom;
    });
    // The groups sit one margin apart (48px), not a margin plus the grid's row gap.
    expect(gap).toBeLessThanOrEqual(80);
  });

  test('the related links stack on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/${EM}/`);
    const ys = await page.evaluate(() =>
      [...document.querySelectorAll('.wso-related__item')].map((o) => Math.round(o.getBoundingClientRect().x))
    );
    expect(new Set(ys).size).toBe(1);
  });

  test('the call to action sides stack on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/${EM}/`);
    const r = await page.evaluate(() => {
      const inner = document.querySelector('.wso-cta__inner');
      const kids = [...inner.children].map((c) => c.getBoundingClientRect());
      return { n: kids.length, stacked: kids[1].top >= kids[0].bottom - 1 };
    });
    expect(r.n).toBe(2);
    expect(r.stacked).toBe(true);
  });

  test('keyboard focus reaches the buttons and links', async ({ page }) => {
    await page.goto(`/${EM}/`);
    const focusable = await page.evaluate(() =>
      [...document.querySelectorAll('[class*="wp-block-wso-section-"] a[href]')].every((a) => a.tabIndex >= 0)
    );
    expect(focusable).toBe(true);
  });
});

// Rules a host theme typically carries, with no !important, at ordinary theme specificity.
const HOSTILE_THEME = `
  body { font-weight: 300; color: rgb(120,120,120); font-family: serif; letter-spacing: 2px; text-transform: uppercase; font-style: italic; }
  p { margin: 40px 0; color: rgb(120,120,120); }
  h1, h2, h3 { font-family: serif; font-weight: 300; color: rgb(120,120,120); letter-spacing: 2px; margin: 40px 0; }
  li { margin: 20px 0; }
  a { text-decoration: none; }
  :where(.is-layout-flow) > * + * { margin-block-start: 40px; }
  .is-layout-flow > * + *, .entry-content > * + *, .wp-site-blocks > * + * { margin-block-start: 40px; margin-block-end: 40px; }
`;

const SECTION_PAGES = [
  { slug: 'blocks-page-style-em', pattern: 'wso/page-event-management' },
  { slug: 'blocks-page-style-ap', pattern: 'wso/page-appraisals' },
];

test.describe('theme independence', () => {
  test.beforeAll(() => {
    for (const p of SECTION_PAGES) {
      deletePageBySlug(p.slug);
      createPageWithBlocks(p.slug, p.slug, patternContent(p.pattern));
    }
  });
  test.afterAll(() => SECTION_PAGES.forEach((p) => deletePageBySlug(p.slug)));

  const read = (page, sel) =>
    page.evaluate((s) => {
      const el = document.querySelector(s);
      const cs = getComputedStyle(el);
      return {
        color: cs.color,
        weight: cs.fontWeight,
        spacing: cs.letterSpacing,
        transform: cs.textTransform,
        family: cs.fontFamily.split(',')[0].replace(/["']/g, '').trim(),
        marginTop: cs.marginTop,
      };
    }, sel);

  test('sections keep their own text style whatever the theme does', async ({ page }) => {
    await page.goto(`/${SECTION_PAGES[0].slug}/`);
    await page.addStyleTag({ content: HOSTILE_THEME });
    const checks = [
      ['.wso-statement__text', { color: 'rgb(74, 74, 74)', weight: '400', transform: 'none' }],
      ['.wso-statement__heading', { color: 'rgb(1, 29, 62)', weight: '700', transform: 'none' }],
      ['.wso-steps__text', { color: 'rgb(230, 230, 230)', weight: '400', transform: 'none' }],
      ['.wso-steps__heading', { color: 'rgb(255, 255, 255)', weight: '700', transform: 'uppercase' }],
      ['.wso-cta__text', { color: 'rgb(230, 230, 230)', weight: '400', transform: 'none' }],
      ['.wso-cta__heading', { color: 'rgb(255, 255, 255)', weight: '700', transform: 'uppercase' }],
    ];
    for (const [sel, want] of checks) {
      const got = await read(page, sel);
      expect(got, sel).toMatchObject({ ...want, spacing: 'normal', family: 'Inter' });
    }
    // The link inside the appraisal aside is still recognisably a link.
    await page.goto(`/${SECTION_PAGES[1].slug}/`);
    await page.addStyleTag({ content: HOSTILE_THEME });
    const deco = await page.evaluate(() => getComputedStyle(document.querySelector('.wso-options__aside-text a')).textDecorationLine);
    expect(deco).toBe('underline');
  });

  for (const hostile of [false, true]) {
    for (const p of SECTION_PAGES) {
      test(`sections sit flush against each other (${p.pattern}${hostile ? ', hostile theme' : ''})`, async ({ page }) => {
        await page.goto(`/${p.slug}/`);
        if (hostile) {
          await page.addStyleTag({ content: HOSTILE_THEME });
        }
        const edges = await page.evaluate(() =>
          [...document.querySelectorAll('[class*="wp-block-wso-section-"]')].map((el) => {
            const r = el.getBoundingClientRect();
            return { top: r.top + window.scrollY, bottom: r.bottom + window.scrollY };
          })
        );
        expect(edges).toHaveLength(6);
        for (let i = 1; i < edges.length; i++) {
          expect(Math.abs(edges[i].top - edges[i - 1].bottom)).toBeLessThanOrEqual(1);
        }
      });
    }
  }

  test('the call to action factors stand out from the paragraph above them', async ({ page }) => {
    await page.goto(`/${SECTION_PAGES[0].slug}/`);
    const r = await page.evaluate(() => {
      const f = getComputedStyle(document.querySelector('.wso-cta__factors li'));
      const p = getComputedStyle(document.querySelector('.wso-cta__text'));
      return { factor: parseFloat(f.fontSize), para: parseFloat(p.fontSize), weight: Number(f.fontWeight), color: f.color };
    });
    expect(r.factor).toBeGreaterThan(r.para);
    expect(r.weight).toBeGreaterThanOrEqual(700);
    expect(r.color).toBe('rgb(255, 255, 255)');
  });
});
