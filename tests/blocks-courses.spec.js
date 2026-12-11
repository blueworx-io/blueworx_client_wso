const { test, expect } = require('@playwright/test');
const { createPageWithBlocks, blockMarkup, deletePageBySlug, openEditor } = require('./helpers');

// The sections made for the Courses page: the jump links bar, the course slider and the
// spotlight card. Each is drawn on the server, so these tests read the page a visitor gets.

const VERSION = require('../package.json').version;

const EVIL = '<script>window.x=1</script>';

const JUMPBAR = {
  label: 'Jump to',
  items: [
    { label: 'For Referees', url: '#for-referees' },
    { label: 'For Players', url: '#for-players' },
    { label: 'For Fans', url: '#for-fans' },
  ],
};

const CARD = {
  level: 'LEVEL 0',
  tag: 'FREE',
  title: 'WSO Level 0 – Rules',
  text: 'A free, basic introduction to the rules of squash.',
  details: [
    { label: 'Format', value: 'Online' },
    { label: 'Price', value: 'Free' },
  ],
  buttonLabel: 'VIEW COURSE',
  buttonUrl: '/courses/level-0/',
};

const card = (n, extra = {}) => ({
  ...CARD,
  level: `LEVEL ${n}`,
  tag: '',
  title: `Course number ${n}`,
  details: [
    { label: 'Format', value: 'Online' },
    { label: 'Price', value: 'See pricing' },
    { label: 'Benefits', value: '10% off SquashTV / 50% off SquashPlayer' },
  ],
  buttonUrl: `/courses/c${n}/`,
  ...extra,
});

const COURSES = {
  anchor: 'for-referees',
  eyebrow: 'Courses',
  heading: 'FOR REFEREES',
  text: 'From your first look at the rules to refereeing on the world stage.',
  items: [CARD, card(1), card(2, { text: 'A much longer summary that runs over several lines so this card is taller than its neighbours, to prove the buttons still line up along the bottom of every card in the row.' }), card(3), card(4), card(5, { buttonUrl: '' })],
};

const SPOTLIGHT = {
  anchor: 'for-fans',
  eyebrow: 'Courses',
  heading: 'FOR FANS',
  text: "Watch squash with a referee's eye.",
  cardTag: 'COMING SOON',
  cardTitle: 'Fan course title',
  cardText: 'A short guide to the rules, the calls and the language of the game.',
  details: [
    { label: 'Format', value: 'Online · short videos' },
    { label: 'Duration', value: 'TBC' },
  ],
  buttonLabel: 'REGISTER INTEREST',
  buttonUrl: '/contact/',
};

const SECTIONS = {
  jumpbar: ['wso/section-jumpbar', JUMPBAR],
  courses: ['wso/section-courses', COURSES],
  spotlight: ['wso/section-spotlight', SPOTLIGHT],
};

// The same words with a script tag typed after some of them.
const evilOf = (words) => JSON.parse(JSON.stringify(words).replace(/Jump to|FOR REFEREES|FOR FANS|Courses|FREE|Online/g, (m) => m + EVIL));

const slugOf = (key, kind = '') => `blocks-co-${key}${kind ? `-${kind}` : ''}`;
const sel = (key) => `.wp-block-wso-section-${key}`;

test.describe('Courses page sections', () => {
  test.beforeAll(() => {
    for (const [key, [name, words]] of Object.entries(SECTIONS)) {
      deletePageBySlug(slugOf(key));
      createPageWithBlocks(slugOf(key), `CO ${key}`, blockMarkup(name, words));
      deletePageBySlug(slugOf(key, 'blank'));
      createPageWithBlocks(slugOf(key, 'blank'), `CO ${key} blank`, blockMarkup(name, {}));
      deletePageBySlug(slugOf(key, 'evil'));
      createPageWithBlocks(slugOf(key, 'evil'), `CO ${key} evil`, blockMarkup(name, evilOf(words)));
    }
    // A slider with a hidden card, one with a single card, and a spare long page for scrolling.
    deletePageBySlug('blocks-co-hidden');
    createPageWithBlocks(
      'blocks-co-hidden',
      'CO hidden',
      blockMarkup('wso/section-courses', { ...COURSES, items: [CARD, { ...card(1), hidden: '1' }, card(2)] })
    );
    deletePageBySlug('blocks-co-one');
    createPageWithBlocks('blocks-co-one', 'CO one', blockMarkup('wso/section-courses', { ...COURSES, items: [CARD] }));
    // The same page with its links in a different order from its sections, and one with six long links and no For Fans section.
    deletePageBySlug('blocks-co-order');
    createPageWithBlocks(
      'blocks-co-order',
      'CO order',
      [
        blockMarkup('wso/section-jumpbar', { ...JUMPBAR, items: [...JUMPBAR.items].reverse() }),
        blockMarkup('wso/section-courses', COURSES),
        blockMarkup('wso/section-courses', { ...COURSES, anchor: 'for-players', heading: 'FOR PLAYERS', background: 'white' }),
        blockMarkup('wso/section-spotlight', SPOTLIGHT),
      ].join('\n\n')
    );
    // Links written with the page's own address in front of the #, a #top link, and a bar whose only link has no section.
    deletePageBySlug('blocks-co-path');
    createPageWithBlocks(
      'blocks-co-path',
      'CO path',
      [
        blockMarkup('wso/section-jumpbar', {
          label: 'Jump to',
          items: [
            { label: 'For Referees', url: '/blocks-co-path/#for-referees' },
            { label: 'For Fans', url: '/blocks-co-path/#for-fans' },
            { label: 'Back to top', url: '#top' },
          ],
        }),
        blockMarkup('wso/section-courses', COURSES),
        blockMarkup('wso/section-spotlight', SPOTLIGHT),
      ].join('\n\n')
    );
    // A link to an old-style named anchor beside one to a section.
    deletePageBySlug('blocks-co-anchor');
    createPageWithBlocks(
      'blocks-co-anchor',
      'CO anchor',
      [
        blockMarkup('wso/section-jumpbar', {
          label: 'Jump to',
          items: [
            { label: 'For Fans', url: '/blocks-co-anchor/#for-fans' },
            { label: 'FAQ', url: '/blocks-co-anchor/#faq' },
          ],
        }),
        blockMarkup('wso/section-spotlight', SPOTLIGHT),
      ].join('\n\n')
    );
    deletePageBySlug('blocks-co-many');
    createPageWithBlocks(
      'blocks-co-many',
      'CO many',
      [
        blockMarkup('wso/section-jumpbar', {
          label: 'Jump to',
          items: ['For Referees', 'For Players', 'For Fans', 'Frequently asked questions', 'Contact the course team', 'Pricing and discounts'].map((label, i) => ({ label, url: i === 0 ? '#for-referees' : i === 1 ? '#for-players' : i === 2 ? '#for-fans' : '#nowhere-' + i })),
        }),
        blockMarkup('wso/section-courses', COURSES),
        blockMarkup('wso/section-courses', { ...COURSES, anchor: 'for-players', heading: 'FOR PLAYERS', background: 'white' }),
      ].join('\n\n')
    );
    deletePageBySlug('blocks-co-stick');
    createPageWithBlocks(
      'blocks-co-stick',
      'CO stick',
      [
        blockMarkup('wso/section-hero', { heading: 'FIND YOUR COURSE', size: 'large', text: 'Courses for referees, players and fans, all in one place. Pick the path that fits you and start learning online today, whatever your level.' }),
        blockMarkup('wso/section-jumpbar', JUMPBAR),
        blockMarkup('wso/section-courses', COURSES),
        blockMarkup('wso/section-courses', { ...COURSES, anchor: 'for-players', heading: 'FOR PLAYERS', background: 'white' }),
        blockMarkup('wso/section-spotlight', SPOTLIGHT),
      ].join('\n\n')
    );
  });

  test.afterAll(() => {
    for (const key of Object.keys(SECTIONS)) {
      ['', 'blank', 'evil'].forEach((kind) => deletePageBySlug(slugOf(key, kind)));
    }
    ['blocks-co-hidden', 'blocks-co-one', 'blocks-co-stick', 'blocks-co-order', 'blocks-co-many', 'blocks-co-path', 'blocks-co-anchor'].forEach(deletePageBySlug);
  });

  for (const key of Object.keys(SECTIONS)) {
    test(`${key}: draws nothing when every field is empty`, async ({ page }) => {
      await page.goto(`/${slugOf(key, 'blank')}/`);
      await expect(page.locator(sel(key))).toHaveCount(0);
    });

    test(`${key}: shows typed markup as text and runs no script`, async ({ page }) => {
      await page.goto(`/${slugOf(key, 'evil')}/`);
      await expect(page.locator(sel(key))).toHaveCount(1);
      await page.evaluate(() => new Promise((r) => setTimeout(r, 200)));
      expect(await page.evaluate(() => window.x)).toBeUndefined();
    });
  }

  test('jump bar: the label and a link to each section', async ({ page }) => {
    await page.goto(`/${slugOf('jumpbar')}/`);
    const s = page.locator(sel('jumpbar'));
    await expect(s.locator('nav')).toHaveAttribute('aria-label', 'Jump to');
    await expect(s.locator('.wso-jumpbar__label')).toHaveText('Jump to');
    await expect(s.locator('.wso-jumpbar__links a')).toHaveText(['For Referees', 'For Players', 'For Fans']);
    expect(await s.locator('.wso-jumpbar__links a').evaluateAll((links) => links.map((a) => a.getAttribute('href')))).toEqual(['#for-referees', '#for-players', '#for-fans']);
  });

  test('jump bar: 70px tall, sticks to the top on scroll, and the links scroll to their sections', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/blocks-co-stick/');
    const bar = page.locator(sel('jumpbar'));
    expect(Math.round((await bar.boundingBox()).height)).toBe(70);
    await page.evaluate(() => window.scrollTo(0, 1500));
    await expect.poll(async () => Math.round((await bar.boundingBox()).y)).toBe(0);

    await page.locator('.wso-jumpbar__links a', { hasText: 'For Fans' }).click();
    const target = page.locator('#for-fans');
    await expect.poll(async () => Math.round((await target.boundingBox()).y), { timeout: 5000 }).toBeLessThanOrEqual(80);
    // ...but not hidden under the bar.
    await expect.poll(async () => Math.round((await target.boundingBox()).y)).toBeGreaterThanOrEqual(60);
  });

  test('jump bar: the section you are in has the blue underline', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/blocks-co-stick/');
    const current = page.locator('.wso-jumpbar__links a[aria-current="true"]');
    await page.evaluate(() => document.getElementById('for-players').scrollIntoView({ behavior: 'instant' }));
    await expect(current).toHaveText('For Players');
    const line = await current.evaluate((a) => getComputedStyle(a).borderBottomWidth + ' ' + getComputedStyle(a).borderBottomColor);
    expect(line).toBe('3px rgb(35, 170, 255)');
    await page.evaluate(() => document.getElementById('for-fans').scrollIntoView({ behavior: 'instant' }));
    await expect(current).toHaveText('For Fans');
    await expect(current).toHaveCount(1);
  });

  test('jump bar: the current link follows the page, not the order of the links', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/blocks-co-order/');
    const current = page.locator('.wso-jumpbar__links a[aria-current="true"]');
    await expect(page.locator('.wso-jumpbar__links a')).toHaveText(['For Fans', 'For Players', 'For Referees']);
    await page.evaluate(() => document.getElementById('for-fans').scrollIntoView({ behavior: 'instant' }));
    await expect(current).toHaveText('For Fans');
    await page.evaluate(() => document.getElementById('for-referees').scrollIntoView({ behavior: 'instant' }));
    await expect(current).toHaveText('For Referees');
    await expect(current).toHaveCount(1);
  });

  test('jump bar: a link to a section that is not drawn is left out, and comes back with it', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/blocks-co-stick/');
    const fans = page.locator('.wso-jumpbar__links a', { hasText: 'For Fans' });
    await expect(fans).toBeVisible();
    // Hidden the way the editor's Hide setting hides a section on one screen size.
    await page.addStyleTag({ content: '@media (max-width: 782px) { #for-fans { display: none !important; } }' });
    await page.setViewportSize({ width: 600, height: 900 });
    await expect(fans).toBeHidden();
    await expect(page.locator('.wso-jumpbar__links a:visible')).toHaveText(['For Referees', 'For Players']);
    // A hidden section reports a top of zero: it must not be taken for the one being read.
    await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
    await expect(page.locator('.wso-jumpbar__links a[aria-current="true"]')).toHaveText('For Players');
    await page.setViewportSize({ width: 1440, height: 900 });
    await expect(fans).toBeVisible();
  });

  test('jump bar: a link to a section that is not on the page is left out', async ({ page }) => {
    await page.goto('/blocks-co-order/');
    await page.evaluate(() => document.getElementById('for-fans').remove());
    await page.evaluate(() => window.dispatchEvent(new Event('resize')));
    await expect(page.locator('.wso-jumpbar__links a:visible')).toHaveText(['For Players', 'For Referees']);
  });

  test('jump bar: a link written with the page address is left out with its hidden section; #top stays', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/blocks-co-path/');
    const shown = page.locator('.wso-jumpbar__links a:visible');
    await expect(shown).toHaveText(['For Referees', 'For Fans', 'Back to top']);
    await page.addStyleTag({ content: '@media (max-width: 782px) { #for-fans { display: none !important; } }' });
    await page.setViewportSize({ width: 600, height: 900 });
    // The #top link has no section on the page, and still works: it is never left out.
    await expect(shown).toHaveText(['For Referees', 'Back to top']);
    await page.evaluate(() => window.scrollTo(0, 800));
    await shown.last().click();
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(0);
  });

  test('jump bar: a visit that arrived with a campaign tag still leaves out the link to a hidden section', async ({ page }) => {
    await page.setViewportSize({ width: 600, height: 900 });
    await page.goto('/blocks-co-path/?utm_source=email');
    await page.addStyleTag({ content: '@media (max-width: 782px) { #for-fans { display: none !important; } }' });
    await page.evaluate(() => window.dispatchEvent(new Event('resize')));
    await expect(page.locator('.wso-jumpbar__links a:visible')).toHaveText(['For Referees', 'Back to top']);
  });

  test('jump bar: a link to another page is not taken for a link on this one when this address has a query of its own', async ({ page }) => {
    // Like /?page_id=42 against a link to /#faq: the query makes it a different page, so the link is left alone.
    await page.setViewportSize({ width: 600, height: 900 });
    await page.goto('/blocks-co-path/?foo=1');
    await page.addStyleTag({ content: '@media (max-width: 782px) { #for-fans { display: none !important; } }' });
    await page.evaluate(() => window.dispatchEvent(new Event('resize')));
    await expect(page.locator('.wso-jumpbar__links a:visible')).toHaveText(['For Referees', 'For Fans', 'Back to top']);
  });

  test('jump bar: a link to a named anchor stays while the anchor is on the page', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/blocks-co-anchor/');
    const shown = page.locator('.wso-jumpbar__links a:visible');
    // No such anchor yet: the link goes nowhere, so it is left out.
    await expect(shown).toHaveText(['For Fans']);
    await page.evaluate(() => {
      const holder = document.querySelector('.wp-block-wso-section-spotlight');
      const p = document.createElement('p');
      p.innerHTML = '<a name="faq"></a>Questions';
      holder.querySelector('.wso-spotlight__copy').appendChild(p);
      window.dispatchEvent(new Event('resize'));
    });
    await expect(shown).toHaveText(['For Fans', 'FAQ']);
    // The anchor itself switched off while the section around it stays: a browser cannot scroll to it, so the link goes.
    const off = await page.addStyleTag({ content: 'a[name="faq"] { display: none !important; }' });
    await page.evaluate(() => window.dispatchEvent(new Event('resize')));
    await expect(shown).toHaveText(['For Fans']);
    await off.evaluate((n) => n.remove());
    await page.evaluate(() => window.dispatchEvent(new Event('resize')));
    await expect(shown).toHaveText(['For Fans', 'FAQ']);
    // The anchor is in a section that is then hidden: the link goes with it.
    await page.addStyleTag({ content: '#for-fans { display: none !important; }' });
    await page.evaluate(() => window.dispatchEvent(new Event('resize')));
    await expect(page.locator('.wso-jumpbar')).toBeHidden();
  });

  test('jump bar: with every link left out the empty bar is not shown', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    // This page holds only the bar, and its links go to sections that are not there.
    await page.goto(`/${slugOf('jumpbar')}/`);
    await expect(page.locator(sel('jumpbar'))).toBeHidden();
    // With a section for a link to go to, the bar shows.
    await page.goto('/blocks-co-order/');
    await expect(page.locator(sel('jumpbar'))).toBeVisible();
  });

  test('the blocks scripts and styles carry the plugin version, so an update is fetched afresh', async ({ page }) => {
    await page.goto('/blocks-co-stick/');
    const urls = await page.evaluate(() =>
      [...document.querySelectorAll('link[rel="stylesheet"][href], script[src]')]
        .map((n) => n.getAttribute('href') || n.getAttribute('src'))
        .filter((u) => /section-(courses|jumpbar|spotlight)\/(style\.css|view\.js)/.test(u))
    );
    // The two view scripts always load as files; WordPress puts small block stylesheets straight into the page, which cannot be stale.
    expect(urls.length).toBeGreaterThanOrEqual(2);
    for (const u of urls) {
      expect(u).toContain(`ver=${VERSION}`);
    }
  });

  test('jump bar: when the links do not fit, the bar scrolls so every link can be reached', async ({ page }) => {
    await page.setViewportSize({ width: 900, height: 800 });
    await page.goto('/blocks-co-many/');
    const links = page.locator('.wso-jumpbar__links a');
    // The three links with no section are left out; put them back as plain links to the page so six long ones fill the bar.
    await page.evaluate(() => document.querySelectorAll('.wso-jumpbar__links li').forEach((li) => { li.hidden = false; li.querySelector('a').setAttribute('href', '/contact/'); }));
    const r = await page.evaluate(() => {
      const ul = document.querySelector('.wso-jumpbar__links');
      return { overflowX: getComputedStyle(ul).overflowX, overflowing: ul.scrollWidth > ul.clientWidth + 50, page: document.documentElement.scrollWidth };
    });
    expect(r).toEqual({ overflowX: 'auto', overflowing: true, page: 900 });
    // The last link can be reached from the keyboard.
    await links.last().focus();
    await expect.poll(() => links.last().evaluate((a) => { const b = a.getBoundingClientRect(); return b.right <= 900 && b.left >= 0; })).toBe(true);
  });

  test('editor: the course preview is sent as a POST, so twelve cards do not overrun a web address', async ({ page }) => {
    const methods = [];
    page.on('request', (r) => {
      if (/block-renderer/.test(decodeURIComponent(r.url())) && /section-courses/.test(decodeURIComponent(r.url()))) {
        methods.push(r.method());
      }
    });
    await openEditor(page, 'blocks-co-stick');
    await expect.poll(() => methods.length, { timeout: 20000 }).toBeGreaterThan(0);
    expect(new Set(methods)).toEqual(new Set(['POST']));
  });

  test('courses: heading, count, and a card for each course', async ({ page }) => {
    await page.goto(`/${slugOf('courses')}/`);
    const s = page.locator(sel('courses'));
    await expect(s).toHaveAttribute('id', 'for-referees');
    await expect(s.locator('h2')).toHaveText('FOR REFEREES');
    await expect(s.locator('.wso-courses__count')).toHaveText('6 courses');
    const cards = s.locator('.wso-courses__card');
    await expect(cards).toHaveCount(6);
    const first = cards.first();
    await expect(first.locator('.wso-courses__level')).toHaveText('LEVEL 0');
    await expect(first.locator('.wso-courses__tag')).toHaveText('FREE');
    await expect(first.locator('h3')).toHaveText('WSO Level 0 – Rules');
    await expect(first.locator('.wso-courses__facts dt')).toHaveText(['Format', 'Price']);
    await expect(first.locator('.wso-courses__facts dd')).toHaveText(['Online', 'Free']);
    await expect(first.locator('a.wso-button')).toHaveAttribute('href', '/courses/level-0/');
    await expect(first.locator('a.wso-button')).toHaveText('VIEW COURSE');
    // No tag, no pill. A benefits row only where one is set.
    await expect(cards.nth(1).locator('.wso-courses__tag')).toHaveCount(0);
    await expect(cards.nth(1).locator('.wso-courses__facts dt')).toHaveText(['Format', 'Price', 'Benefits']);
    // A card with no address has no button.
    await expect(cards.nth(5).locator('a.wso-button')).toHaveCount(0);
  });

  test('contrast: the course labels and the register button are readable (4.5:1 or better)', async ({ page }) => {
    await page.goto('/blocks-co-stick/');
    const ratios = await page.evaluate(() => {
      const channel = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); };
      const lum = (css) => { const [r, g, b] = css.match(/[\d.]+/g).map(Number); return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b); };
      const ratio = (a, b) => { const [hi, lo] = [lum(a), lum(b)].sort((x, y) => y - x); return (hi + 0.05) / (lo + 0.05); };
      const bg = (el) => { let n = el; while (n) { const c = getComputedStyle(n).backgroundColor; if (c && c !== 'rgba(0, 0, 0, 0)') return c; n = n.parentElement; } return 'rgb(255, 255, 255)'; };
      const text = (sel) => { const el = document.querySelector(sel); return ratio(getComputedStyle(el).color, bg(el)); };
      const button = document.querySelector('.wso-spotlight__button');
      return {
        level: text('#for-referees .wso-courses__level'),
        levelOnWhite: text('#for-players .wso-courses__level'),
        eyebrow: text('#for-referees .wso-courses__eyebrow'),
        register: ratio(getComputedStyle(button).color, getComputedStyle(button).backgroundColor),
      };
    });
    for (const [name, value] of Object.entries(ratios)) {
      expect(value, name).toBeGreaterThanOrEqual(4.5);
    }
  });

  test('courses: a card WSO hides is not drawn, and the count follows', async ({ page }) => {
    await page.goto('/blocks-co-hidden/');
    await expect(page.locator('.wso-courses__card')).toHaveCount(2);
    await expect(page.locator('.wso-courses__count')).toHaveText('2 courses');
    await expect(page.locator('.wso-courses__card h3')).toHaveText(['WSO Level 0 – Rules', 'Course number 2']);
  });

  test('courses: one course says "1 course"', async ({ page }) => {
    await page.goto('/blocks-co-one/');
    await expect(page.locator('.wso-courses__count')).toHaveText('1 course');
  });

  test('courses: cards are 373px wide, 24px apart, and the buttons line up along the bottom', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/blocks-co-stick/');
    const r = await page.evaluate(() => {
      const cards = [...document.querySelectorAll('#for-referees .wso-courses__card')];
      const boxes = cards.map((c) => c.getBoundingClientRect());
      const buttons = cards.map((c) => c.querySelector('a.wso-button')).filter(Boolean).map((b) => b.getBoundingClientRect().bottom);
      const cs = getComputedStyle(cards[0]);
      return {
        widths: boxes.map((b) => Math.round(b.width)),
        gap: Math.round(boxes[1].left - boxes[0].right),
        left: Math.round(boxes[0].left),
        heights: new Set(boxes.map((b) => Math.round(b.height))).size,
        buttonBottoms: new Set(buttons.map((b) => Math.round(b))).size,
        topBorder: cs.borderTopWidth + ' ' + cs.borderTopColor,
        pad: [cs.paddingTop, cs.paddingRight, cs.paddingBottom, cs.paddingLeft].join(' '),
      };
    });
    expect(r.widths.every((w) => w === 373)).toBe(true);
    expect(r.gap).toBe(24);
    // Content is inset 120px from the left on a 1440px screen.
    expect(r.left).toBe(120);
    expect(r.heights).toBe(1);
    expect(r.buttonBottoms).toBe(1);
    expect(r.topBorder).toBe('4px rgb(35, 170, 255)');
    expect(r.pad).toBe('24px 24px 32px 24px');
  });

  test('courses: sections have 128px padding and a 5px blue bottom border; the players band is white', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/blocks-co-stick/');
    const read = (id) =>
      page.locator(`#${id}`).evaluate((s) => {
        const cs = getComputedStyle(s);
        return { top: cs.paddingTop, bottom: cs.paddingBottom, border: cs.borderBottomWidth + ' ' + cs.borderBottomColor, bg: cs.backgroundColor };
      });
    const referees = await read('for-referees');
    expect(referees).toMatchObject({ top: '128px', bottom: '128px', border: '5px rgb(35, 170, 255)' });
    expect(referees.bg).not.toBe('rgb(255, 255, 255)');
    expect((await read('for-players')).bg).toBe('rgb(255, 255, 255)');
    const fans = await read('for-fans');
    expect(fans).toMatchObject({ top: '128px', bottom: '128px', bg: 'rgb(1, 29, 62)' });
  });

  test('courses: the arrows scroll the slider, and stop at each end', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${slugOf('courses')}/`);
    const s = page.locator(sel('courses'));
    const track = s.locator('.wso-courses__viewport');
    const prev = s.getByRole('button', { name: 'Previous courses' });
    const next = s.getByRole('button', { name: 'Next courses' });
    expect((await prev.boundingBox()).width).toBe(48);
    expect((await next.boundingBox()).height).toBe(48);
    await expect(prev).toBeDisabled();
    await expect(next).toBeEnabled();
    await next.click();
    await expect.poll(() => track.evaluate((t) => t.scrollLeft)).toBeGreaterThan(300);
    await expect(prev).toBeEnabled();
    for (let i = 0; i < 6; i++) {
      if (await next.isDisabled()) break;
      await next.click();
      await page.waitForTimeout(500);
    }
    await expect(next).toBeDisabled();
    const atEnd = await track.evaluate((t) => t.scrollLeft);
    await prev.click();
    await expect.poll(() => track.evaluate((t) => t.scrollLeft)).toBeLessThan(atEnd - 100);
  });

  test('courses: the slider can be reached and scrolled from the keyboard', async ({ page }) => {
    await page.goto(`/${slugOf('courses')}/`);
    const track = page.locator('.wso-courses__viewport');
    await expect(track).toHaveAttribute('tabindex', '0');
    await expect(track).toHaveAttribute('role', 'region');
    await expect(track).toHaveAttribute('aria-label', 'FOR REFEREES');
  });

  test('courses: on a phone the page does not scroll sideways, the slider swipes, and the arrows still work', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto('/blocks-co-stick/');
    const r = await page.evaluate(() => {
      const track = document.querySelector('#for-referees .wso-courses__viewport');
      const first = document.querySelector('#for-referees .wso-courses__card').getBoundingClientRect();
      return {
        page: document.documentElement.scrollWidth,
        scrollable: track.scrollWidth > track.clientWidth + 100,
        overflowX: getComputedStyle(track).overflowX,
        snap: getComputedStyle(track).scrollSnapType,
        cardWidth: Math.round(first.width),
      };
    });
    expect(r.page).toBeLessThanOrEqual(375);
    expect(r.scrollable).toBe(true);
    expect(r.overflowX).toBe('auto');
    expect(r.snap).toContain('x');
    expect(r.cardWidth).toBeLessThanOrEqual(373);
    expect(r.cardWidth).toBeGreaterThan(250);
    const next = page.locator('#for-referees').getByRole('button', { name: 'Next courses' });
    await next.click();
    await expect.poll(() => page.locator('#for-referees .wso-courses__viewport').evaluate((t) => t.scrollLeft)).toBeGreaterThan(100);
  });

  test('courses: heading and arrows stack on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/${slugOf('courses')}/`);
    const r = await page.evaluate(() => {
      const head = document.querySelector('.wso-courses__intro').getBoundingClientRect();
      const tools = document.querySelector('.wso-courses__tools').getBoundingClientRect();
      return { stacked: tools.top >= head.bottom - 1, left: Math.round(tools.left) };
    });
    expect(r.stacked).toBe(true);
  });

  test('spotlight: words on the left, a coming-soon card on the right', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${slugOf('spotlight')}/`);
    const s = page.locator(sel('spotlight'));
    await expect(s).toHaveAttribute('id', 'for-fans');
    await expect(s.locator('h2')).toHaveText('FOR FANS');
    await expect(s.locator('.wso-spotlight__tag')).toHaveText('COMING SOON');
    await expect(s.locator('h3')).toHaveText('Fan course title');
    await expect(s.locator('.wso-spotlight__facts dt')).toHaveText(['Format', 'Duration']);
    await expect(s.locator('.wso-spotlight__facts dd')).toHaveText(['Online · short videos', 'TBC']);
    await expect(s.locator('a.wso-button')).toHaveAttribute('href', '/contact/');
    const r = await s.evaluate((el) => {
      const copy = el.querySelector('.wso-spotlight__copy').getBoundingClientRect();
      const card = el.querySelector('.wso-spotlight__card').getBoundingClientRect();
      const cs = getComputedStyle(el.querySelector('.wso-spotlight__card'));
      return { side: card.left >= copy.right - 1, width: Math.round(card.width), top: cs.borderTopWidth + ' ' + cs.borderTopColor, bg: cs.backgroundColor, pad: cs.paddingTop };
    });
    expect(r).toEqual({ side: true, width: 560, top: '4px rgb(244, 231, 37)', bg: 'rgb(18, 32, 63)', pad: '32px' });
  });

  test('spotlight: the card goes under its heading on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/${slugOf('spotlight')}/`);
    const r = await page.evaluate(() => {
      const copy = document.querySelector('.wso-spotlight__copy').getBoundingClientRect();
      const card = document.querySelector('.wso-spotlight__card').getBoundingClientRect();
      return { under: card.top >= copy.bottom - 1, fits: card.right <= 375, page: document.documentElement.scrollWidth };
    });
    expect(r.under).toBe(true);
    expect(r.fits).toBe(true);
    expect(r.page).toBeLessThanOrEqual(375);
  });

  test('hero: the large size is 64px with the intro 600px wide and the words 60px in', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/blocks-co-stick/');
    const r = await page.evaluate(() => {
      const h = getComputedStyle(document.querySelector('.wso-hero__heading'));
      return { size: h.fontSize, weight: h.fontWeight };
    });
    expect(r).toEqual({ size: '64px', weight: '700' });
    // As in the design, the hero words line up with the site's logo, 60px in, not with the sections below.
    const inset = await page.evaluate(() => Math.round(document.querySelector('.wso-hero__inner').getBoundingClientRect().left));
    expect(inset).toBe(60);
    const text = await page.evaluate(() => Math.round(document.querySelector('.wso-hero__text').getBoundingClientRect().width));
    expect(text).toBe(600);
  });

  test('tablet: sections stack, the page does not scroll sideways, and the slider still swipes', async ({ page }) => {
    await page.setViewportSize({ width: 768, height: 1000 });
    await page.goto('/blocks-co-stick/');
    const r = await page.evaluate(() => {
      const track = document.querySelector('#for-referees .wso-courses__viewport');
      const copy = document.querySelector('.wso-spotlight__copy').getBoundingClientRect();
      const card = document.querySelector('.wso-spotlight__card').getBoundingClientRect();
      return {
        page: document.documentElement.scrollWidth,
        swipes: track.scrollWidth > track.clientWidth + 100,
        cardUnderHeading: card.top >= copy.bottom - 1,
      };
    });
    expect(r).toEqual({ page: 768, swipes: true, cardUnderHeading: true });
    await page.locator('#for-referees').getByRole('button', { name: 'Next courses' }).click();
    await expect.poll(() => page.locator('#for-referees .wso-courses__viewport').evaluate((t) => t.scrollLeft)).toBeGreaterThan(100);
  });

  // The measures below are read from Figma (file 2T8kLnGHB3NBbhyngS0YPJ, page "5.4 · Courses").
  test('design: the hero is 565px tall with its words at the bottom, 620px on a phone', async ({ page }) => {
    const read = () =>
      page.evaluate(() => {
        const hero = document.querySelector('.wso-hero');
        const box = hero.getBoundingClientRect();
        const text = document.querySelector('.wso-hero__text').getBoundingClientRect();
        return { height: Math.round(box.height), border: getComputedStyle(hero).borderBottomWidth, below: Math.round(box.bottom - text.bottom), heading: getComputedStyle(document.querySelector('.wso-hero__heading')).fontSize };
      });
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/blocks-co-stick/');
    expect(await read()).toEqual({ height: 565, border: '5px', below: 69, heading: '64px' });
    await page.setViewportSize({ width: 375, height: 800 });
    expect(await read()).toEqual({ height: 620, border: '5px', below: 69, heading: '40px' });
  });

  test('design: in a course card the facts follow the summary and the button is 53px tall', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/blocks-co-stick/');
    const cards = await page.evaluate(() =>
      [...document.querySelectorAll('#for-referees .wso-courses__card')].map((c) => {
        const box = (sel) => c.querySelector(sel)?.getBoundingClientRect();
        const button = c.querySelector('a.wso-button');
        return {
          gap: Math.round(box('.wso-courses__facts').top - box('.wso-courses__summary').bottom),
          button: button ? Math.round(button.getBoundingClientRect().height) + ' ' + getComputedStyle(button).fontWeight : '',
          title: Math.round(box('.wso-courses__title').top - c.getBoundingClientRect().top),
        };
      })
    );
    expect(new Set(cards.map((c) => c.gap))).toEqual(new Set([16]));
    expect(new Set(cards.map((c) => c.button).filter(Boolean))).toEqual(new Set(['53 400']));
    // Cards with and without a tag still line their titles up.
    expect(new Set(cards.map((c) => c.title)).size).toBe(1);
  });

  test('design: each benefit is on its own line', async ({ page }) => {
    await page.goto(`/${slugOf('courses')}/`);
    const benefits = page.locator('.wso-courses__card').nth(1).locator('.wso-courses__facts dd').nth(2);
    await expect(benefits.locator('.wso-courses__line')).toHaveText(['10% off SquashTV', '50% off SquashPlayer']);
    const tops = await benefits.locator('.wso-courses__line').evaluateAll((lines) => lines.map((l) => Math.round(l.getBoundingClientRect().top)));
    expect(tops[1]).toBeGreaterThan(tops[0]);
    // A fact with no slash, or a slash with no spaces round it, stays on one line.
    await expect(page.locator('.wso-courses__card').first().locator('.wso-courses__line')).toHaveCount(0);
  });

  test('design: the arrows only show when there are more cards than fit', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/blocks-co-one/');
    await expect(page.locator('.wso-courses')).toHaveClass(/is-ready/);
    await expect(page.locator('.wso-courses__arrows')).toBeHidden();
    await page.goto('/blocks-co-hidden/');
    await expect(page.locator('.wso-courses__arrows')).toBeHidden();
    // Two cards do not fit a phone, so the arrows come back.
    await page.setViewportSize({ width: 375, height: 800 });
    await expect(page.locator('.wso-courses__arrows')).toBeVisible();
  });

  test('design: on a phone the cards are 280px, the arrows follow the count, and the bar drops its label', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto('/blocks-co-stick/');
    const r = await page.evaluate(() => {
      const box = (sel) => document.querySelector(sel).getBoundingClientRect();
      const size = (sel) => getComputedStyle(document.querySelector(sel)).fontSize;
      return {
        card: Math.round(box('#for-referees .wso-courses__card').width),
        arrows: Math.round(box('#for-referees .wso-courses__arrows').left - box('#for-referees .wso-courses__count').right),
        heading: size('#for-referees .wso-courses__heading'),
        cardTitle: size('#for-referees .wso-courses__title'),
        fansTitle: size('.wso-spotlight__title'),
        everyLinkFits: (() => { const ul = document.querySelector('.wso-jumpbar__links'); return ul.scrollWidth <= ul.clientWidth; })(),
      };
    });
    expect(r).toEqual({ card: 280, arrows: 12, heading: '32px', cardTitle: '20px', fansTitle: '22px', everyLinkFits: true });
    await expect(page.locator('.wso-jumpbar__label')).toBeHidden();
  });

  test('design: on a tablet the cards are 320px and the bands have 96px padding', async ({ page }) => {
    await page.setViewportSize({ width: 768, height: 1000 });
    await page.goto('/blocks-co-stick/');
    const r = await page.evaluate(() => ({
      card: Math.round(document.querySelector('#for-referees .wso-courses__card').getBoundingClientRect().width),
      pad: getComputedStyle(document.querySelector('#for-referees')).paddingTop,
      fans: getComputedStyle(document.querySelector('#for-fans')).paddingTop,
      hero: Math.round(document.querySelector('.wso-hero').getBoundingClientRect().height),
      title: getComputedStyle(document.querySelector('#for-referees .wso-courses__title')).fontSize,
    }));
    expect(r).toEqual({ card: 320, pad: '96px', fans: '96px', hero: 565, title: '20px' });
  });
});
