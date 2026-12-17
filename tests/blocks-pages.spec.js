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
    // The hero's, the call to action's, and the checkout button for the visitor's own country.
    buttons: 3,
    sentences: {
      hero: 'Official WSO appraisals with expert feedback — face to face at your event, or online from a recording of your match.',
      statement: 'They are an excellent tool for gaining insight into areas of strength and areas which require extra attention.',
      framework: 'WSO fully recognises completed and signed-off appraisals as part of your practical work. Appraisals will count towards your practical portfolio.',
      options: 'A WSO appraiser will review the match.',
      cta: 'Tell us whether you need an appraiser at your event or an online appraisal of a recorded match, and WSO will arrange it.',
      related: 'Turnkey referee appointments for your event',
    },
  },
  {
    slug: 'blocks-page-workshops',
    pattern: 'wso/page-workshops',
    search: 'Workshops',
    sections: ['hero', 'intro', 'catalogue', 'addons', 'programme', 'process', 'testimonials', 'request', 'related'],
    // Two in the hero, one on each of the five workshop cards, the programme's, and the request fallback.
    buttons: 9,
    sentences: {
      hero: 'Defined WSO workshops, delivered in person or online. Choose the workshop that fits your group, add what you need, and WSO handles the rest.',
      intro: 'Workshops are delivered In-Person or Online by WSO’s expert referees or coaches, using the rules and their interpretations to help inform and educate.',
      catalogue: 'Recognising and judging interference with confidence.',
      addons: 'A check-in after the workshop to turn learning into practice.',
      programme: 'They are developed specifically to suit your individual needs to help prepare your personnel to achieve their best performance possible.',
      process: 'Tell us about your group, dates and location.',
      testimonials: 'I’d really recommend investing in this kind of course for any grassroots, amateur club who host tournaments.',
      request: 'Tell us which workshop you would like and any add-ons, and WSO will come back to you to confirm dates and price.',
      related: 'Official WSO appraisals, face to face or online',
    },
  },
  {
    slug: 'blocks-page-courses',
    pattern: 'wso/page-courses',
    search: 'Courses',
    sections: ['hero', 'jumpbar', 'courses', 'courses', 'spotlight'],
    // A VIEW COURSE button on every card whose address is known (every one of them), and Register interest.
    buttons: 10,
    sentences: {
      hero: 'Courses for referees, players and fans, all in one place. Pick the path that fits you and start learning online today.',
      jumpbar: 'Jump to For Referees For Players For Fans',
      courses: 'From your first look at the rules to refereeing on the world stage. Courses are listed in the order most referees take them.',
      spotlight: 'A short guide to the rules, the calls and the language of the game, so every let, stroke and no let makes sense from the gallery or the couch.',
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
          // A card in a swipe slider can sit past the screen edge, so it only has to fit its own card.
          .filter((h) => h.scrollWidth > h.clientWidth + 1 || (!h.closest('.wso-courses__viewport') && h.getBoundingClientRect().right > 376))
          .map((h) => h.textContent.trim())
      );
      expect(overflowing).toEqual([]);
    });

    test('the main buttons lead somewhere', async ({ page }) => {
      await page.goto(`/${pg.slug}/`);
      // A checkout button gets its link once the visitor's country is known.
      await expect(page.locator('.wso-options__buy[aria-disabled]')).toHaveCount(0);
      const hrefs = await page.evaluate(() =>
        [...document.querySelectorAll('[class*="wp-block-wso-section-"] .wso-button')].filter((b) => b.offsetParent || !b.closest('[data-wso-tier]')).map(
          (b) => ({ tag: b.tagName, href: b.getAttribute('href') || '' })
        )
      );
      expect(hrefs).toHaveLength(pg.buttons || 2);
      for (const b of hrefs) {
        expect(b.tag).toBe('A');
        expect(b.href).not.toBe('');
      }
    });

    test('buttons are comfortable to tap on a phone', async ({ page }) => {
      await page.setViewportSize({ width: 375, height: 800 });
      await page.goto(`/${pg.slug}/`);
      const boxes = await page.evaluate(() =>
        [...document.querySelectorAll('.wso-button')].filter((b) => b.offsetParent || !b.closest('[data-wso-tier]')).map((b) => {
          const r = b.getBoundingClientRect();
          return { h: r.height, w: r.width };
        })
      );
      expect(boxes.length).toBe(pg.buttons || 2);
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
      await expect(canvas.locator('[data-type^="wso/section-"]')).toHaveCount(pg.sections.length);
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

    test('each page pattern is registered in the WSO pages category', () => {
      // Read straight from WordPress's pattern registries: the editor's inserter is filled from them.
      const registered = JSON.parse(
        wpEval(
          `$p = WP_Block_Patterns_Registry::get_instance()->get_registered( ${JSON.stringify(pg.pattern)} );
          $c = WP_Block_Pattern_Categories_Registry::get_instance()->get_registered( 'wso-pages' );
          echo wp_json_encode( array(
            'title'      => $p ? $p['title'] : null,
            'categories' => $p ? $p['categories'] : array(),
            'category'   => $c ? $c['label'] : null,
          ) );`
        ).trim()
      );
      expect(registered.title).toBe(`${pg.search} page`);
      expect(registered.categories).toEqual(['wso-pages']);
      expect(registered.category).toBe('WSO pages');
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
    await expect(link).toHaveAttribute('href', '/workshops/');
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

  test('a call to action factor that wraps starts at the left edge, never with a "/"', async ({ page }) => {
    // The Event Management page's smaller text no longer wraps the factors at 375px, so this checks the
    // wrapping rule on the same page without its proof and steps sections, which draw it at the normal text sizes.
    const slug = 'blocks-page-em-wrap';
    deletePageBySlug(slug);
    createPageWithBlocks(slug, 'EM wrap', patternContent('wso/page-event-management').replace(/<!-- wp:wso\/section-(proof|steps) [^\n]*\/-->/g, ''));
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/${slug}/`);
    const r = await page.evaluate(() => {
      const list = document.querySelector('.wso-cta__factors');
      const left = list.getBoundingClientRect().left;
      const items = [...list.querySelectorAll('li')];
      const firstTop = items[0].getBoundingClientRect().top;
      return items.map((li) => {
        const box = li.getBoundingClientRect();
        return {
          after: getComputedStyle(li, '::after').content,
          before: getComputedStyle(li, '::before').content,
          lines: box.height / parseFloat(getComputedStyle(li).lineHeight),
          wrapped: box.top > firstTop + 1,
          offset: Math.round(box.left - left),
        };
      });
    });
    expect(r).toHaveLength(3);
    r.forEach((f, i) => {
      if (i < r.length - 1) {
        expect(f.after).toMatch(/^"\/"/);
      } else {
        expect(f.after).toBe('none');
      }
      expect(f.before).toBe('none');
      expect(f.lines).toBeLessThan(1.5);
      if (f.wrapped) {
        expect(f.offset).toBe(0);
      }
    });
    // At 375px the three factors do not fit on one line, so the wrapping case is really exercised.
    expect(r.some((f) => f.wrapped)).toBe(true);
    deletePageBySlug(slug);
  });

  test('photographs below the fold load lazily; the hero photograph loads first', async ({ page }) => {
    for (const slug of [EM, AP]) {
      await page.goto(`/${slug}/`);
      const imgs = await page.evaluate(() =>
        [...document.querySelectorAll('[class*="wp-block-wso-section-"] img')].map((i) => ({
          section: i.closest('[class*="wp-block-wso-section-"]').className.match(/wp-block-wso-section-\w+/)[0],
          loading: i.getAttribute('loading'),
          decoding: i.getAttribute('decoding'),
          priority: i.getAttribute('fetchpriority'),
        }))
      );
      expect(imgs.length).toBeGreaterThan(1);
      for (const img of imgs) {
        // The steps and proof photographs load at once and decode when asked to: left lazy, or to WordPress's
        // background decoding, they stayed blank until scrolled to, so a page check saw an empty half.
        const paintsAtOnce = ['wp-block-wso-section-steps', 'wp-block-wso-section-proof'].includes(img.section);
        expect(img.decoding, img.section).toBe(paintsAtOnce ? 'auto' : 'async');
        if (paintsAtOnce) {
          expect(img.loading, img.section).toBe('eager');
        } else if (img.section === 'wp-block-wso-section-hero') {
          expect(img.loading, img.section).toBeNull();
          expect(img.priority, img.section).toBe('high');
        } else {
          expect(img.loading, img.section).toBe('lazy');
        }
      }
    }
  });

  test('the related links are headed by their own h2, which still looks like a small label', async ({ page }) => {
    await page.goto(`/${EM}/`);
    const label = page.locator('.wp-block-wso-section-related .wso-related__label');
    await expect(label).toHaveText('Also from WSO');
    const r = await label.evaluate((el) => {
      const cs = getComputedStyle(el);
      const title = el.closest('section').querySelector('.wso-related__title');
      return { tag: el.tagName, size: cs.fontSize, color: cs.color, weight: cs.fontWeight, titleTag: title.tagName };
    });
    expect(r).toEqual({ tag: 'H2', size: '12px', color: 'rgb(35, 170, 255)', weight: '700', titleTag: 'H3' });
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
  { slug: 'blocks-page-style-ws', pattern: 'wso/page-workshops' },
  { slug: 'blocks-page-style-co', pattern: 'wso/page-courses' },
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
        expect(edges).toHaveLength((patternContent(p.pattern).match(/<!-- wp:wso\/section-/g) || []).length);
        for (let i = 1; i < edges.length; i++) {
          expect(Math.abs(edges[i].top - edges[i - 1].bottom)).toBeLessThanOrEqual(1);
        }
      });
    }
  }

  // Rules an Elementor site kit writes (one class plus an element), which beat a single-class block rule.
  const ELEMENTOR_KIT = `
    .elementor-kit-1 :is(h1,h2,h3,h4,p,li){color:red;font:10px serif;text-transform:lowercase;margin:40px 0;line-height:3}
    .elementor-kit-1 a{color:red;text-decoration:none}
    .elementor-kit-1 a:hover{color:red}
    .entry-content h2{letter-spacing:4px}
  `;

  // The text that shows whether a section kept its own look: each section's heading, its first
  // paragraph and eyebrow, the buttons, a related title, the factors and the appraisal aside link.
  const STYLED = [
    '[class*="wp-block-wso-section-"] :is(h1,h2):first-of-type',
    '[class*="wp-block-wso-section-"] p:not(.wso-eyebrow)',
    '.wso-eyebrow',
    '.wso-button',
    '.wso-related__title',
    '.wso-cta__factors li',
    '.wso-steps__title',
    '.wso-options__aside-text a',
  ];

  const snapshot = (page) =>
    page.evaluate((selectors) => {
      const out = {};
      for (const sel of selectors) {
        // One per section, so every section is covered without reading every paragraph.
        const seen = new Set();
        document.querySelectorAll(sel).forEach((el) => {
          const section = el.closest('[class*="wp-block-wso-section-"]');
          if (seen.has(section)) {
            return;
          }
          seen.add(section);
          const cs = getComputedStyle(el);
          out[`${sel} @ ${section.className.match(/wp-block-wso-section-\w+/)[0]}`] = {
            color: cs.color,
            size: cs.fontSize,
            family: cs.fontFamily.split(',')[0].replace(/["']/g, '').trim(),
            weight: cs.fontWeight,
            transform: cs.textTransform,
            decoration: cs.textDecorationLine,
            spacing: cs.letterSpacing,
            margin: [cs.marginTop, cs.marginRight, cs.marginBottom, cs.marginLeft].join(' '),
            lineHeight: cs.lineHeight,
          };
        });
      }
      return out;
    }, STYLED);

  const hovered = async (page, sel) => {
    const el = page.locator(sel).first();
    await el.scrollIntoViewIfNeeded();
    await el.hover();
    const got = await el.evaluate((n) => {
      const cs = getComputedStyle(n);
      return { color: cs.color, decoration: cs.textDecorationLine };
    });
    await page.mouse.move(0, 0);
    return got;
  };

  for (const p of SECTION_PAGES) {
    test(`an Elementor site kit does not change how the sections look (${p.pattern})`, async ({ page }) => {
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.goto(`/${p.slug}/`);
      await page.evaluate(() => document.body.classList.add('elementor-kit-1'));

      const links = ['.wso-button', '.wso-options__aside-text a'];
      const before = await snapshot(page);
      const beforeHover = {};
      for (const sel of links) {
        if ((await page.locator(sel).count()) > 0) {
          beforeHover[sel] = await hovered(page, sel);
        }
      }
      expect(Object.keys(before).length).toBeGreaterThan(10);

      await page.addStyleTag({ content: ELEMENTOR_KIT });
      expect(await snapshot(page)).toEqual(before);
      for (const sel of Object.keys(beforeHover)) {
        expect(await hovered(page, sel), `${sel} while hovered`).toEqual(beforeHover[sel]);
      }
    });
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

// The live site runs a classic theme, where WordPress (before 6.8, or when a site opts out of loading
// block styles on demand) loads every block's styles on every page. A test-only option, read by the
// mu-plugin tests/global-setup.js writes into the test site, switches the harness to that behaviour.
function loadEveryBlockStyle(on) {
  wpEval(on ? `update_option( 'wso_test_load_all_block_assets', 1 );` : `delete_option( 'wso_test_load_all_block_assets' );`);
}

test.describe('the sections on a live site', () => {
  const PLAIN = 'blocks-page-plain';
  const WITH = 'blocks-page-with-sections';
  test.beforeAll(() => {
    deletePageBySlug(PLAIN);
    deletePageBySlug(WITH);
    createPageWithBlocks(PLAIN, 'Plain page', '<!-- wp:paragraph --><p>Just words.</p><!-- /wp:paragraph -->');
    createPageWithBlocks(WITH, 'Page with sections', patternContent('wso/page-event-management'));
  });
  test.afterAll(() => {
    loadEveryBlockStyle(false);
    deletePageBySlug(PLAIN);
    deletePageBySlug(WITH);
  });

  // The plugin's own stylesheets on the page: linked, or printed inline by WordPress.
  const sheets = (page) =>
    page.evaluate(() => ({
      links: [...document.querySelectorAll('link[rel="stylesheet"]')]
        .map((l) => l.href)
        .filter((h) => /\/blueworx[-_]client[-_]wso\/blocks\//.test(h)),
      handles: [
        'wso-theme-names',
        'wso-block-tokens',
        'wso-block-section',
        'wso-section-hero-style',
        'wso-section-related-style',
        'wso-section-options-style',
        'blueworx-inter',
      ].filter((h) => document.getElementById(`${h}-css`) || document.getElementById(`${h}-inline-css`)),
      inter: [...document.querySelectorAll('link[rel="stylesheet"]')].filter((l) => l.href.includes('fonts.googleapis.com/css2?family=Inter')).length,
    }));

  for (const loadAll of [true, false]) {
    test(`styles and font load only on pages holding the sections (${loadAll ? 'every block style loaded everywhere, as on a classic theme' : 'block styles loaded on demand'})`, async ({ page }) => {
      loadEveryBlockStyle(loadAll);
      try {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto(`/${PLAIN}/`);
        expect(await sheets(page)).toEqual({ links: [], handles: [], inter: 0 });

        await page.goto(`/${WITH}/`);
        const got = await sheets(page);
        expect(got.handles).toEqual(
          expect.arrayContaining(['wso-theme-names', 'wso-block-tokens', 'wso-block-section', 'wso-section-hero-style', 'wso-section-related-style', 'blueworx-inter'])
        );
        // The Event Management page has no options section. Loading every block's styles brings that
        // block's too (which shows this mode is really in force); loading on demand leaves it out.
        expect(got.handles.includes('wso-section-options-style')).toBe(loadAll);
        expect(got.inter).toBe(1);
        // And the page is drawn with them.
        const hero = await page.evaluate(() => {
          const cs = getComputedStyle(document.querySelector('.wso-hero__heading'));
          return { size: cs.fontSize, family: cs.fontFamily.split(',')[0].replace(/["']/g, '').trim() };
        });
        // The Event Management page uses the design's smaller text sizes.
        expect(hero).toEqual({ size: '44.8px', family: 'Inter' });
      } finally {
        loadEveryBlockStyle(false);
      }
    });
  }

  test('the Inter font loads in the editor canvas too', async ({ page }) => {
    const canvas = await openEditor(page, WITH);
    await expect(canvas.locator('link[href*="fonts.googleapis.com/css2?family=Inter"]')).toHaveCount(1);
  });

  test("the theme's own page title is hidden on a page that starts with a hero", () => {
    const title = (slug) =>
      wpEval(
        `$GLOBALS['wp_query'] = new WP_Query( array( 'pagename' => ${JSON.stringify(slug)} ) );
        $GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
        var_export( apply_filters( 'hello_elementor_page_title', true ) );`
      ).trim();
    expect(title(WITH)).toBe('false');
    expect(title(PLAIN)).toBe('true');
  });
});

// The addresses the live site answers on. A layout is copied into a page as it is, so a wrong one here is a dead link on the site.
test.describe('links in the page layouts', () => {
  const links = (name) => [...patternContent(name).matchAll(/"(?:buttonUrl|url)":"([^"#]+)"/g)].map((m) => m[1]);

  test('every VIEW COURSE button goes to its own course', () => {
    const course = (slug) => `https://worldsquashofficiating.com/courses/${slug}/`;
    expect(links('wso/page-courses')).toEqual([
      course('wso-level-0-rules'),
      course('wso-level-1-club'),
      course('wso-level-2-tournament'),
      course('wso-level-3-national'),
      course('wso-level-4-continental'),
      course('squash57-fast-track-course'),
      course('wso-level-0-rules'),
      course('player-certificate-introductory-level'),
      course('player-certificate-tournament-level'),
      '/contact/',
    ]);
  });

  test('the product pages link to each other where they really are', () => {
    expect(links('wso/page-event-management')).toEqual(expect.arrayContaining(['/workshops/', '/appraisals/']));
    expect(links('wso/page-appraisals')).toEqual(expect.arrayContaining(['/workshops/', '/event-management/']));
    expect(links('wso/page-workshops')).toEqual(expect.arrayContaining(['/event-management/', '/appraisals/']));
    for (const name of ['wso/page-event-management', 'wso/page-appraisals', 'wso/page-workshops']) {
      expect(patternContent(name), name).not.toContain('/products/event-management');
      expect(patternContent(name), name).not.toContain('/products/appraisals');
      expect(patternContent(name), name).not.toContain('/products/workshops/');
    }
  });

  test('the Level 0 banner sends people to the Level 1 course', () => {
    expect(wpEval('echo BlueWorx_Config::LEVEL_1_COURSE_URL;').trim()).toBe('https://worldsquashofficiating.com/courses/wso-level-1-club/');
  });
});
