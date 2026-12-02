const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');
const { createPageWithBlocks, deletePageBySlug, wpEval } = require('./helpers');

// The Event Management page as the 1.19.1 layout (13 Nov) saved it: the intro blue on "single-fee, turnkey solution",
// the ticked items as one string, a style-less section list. The live page was saved like this and keeps its words
// forever, so the later fixes have to reach content saved this way, with WSO's words unchanged.
const FIXTURE = path.join(__dirname, 'fixtures', 'event-management-1.19.1.html');
const SLUG = 'blocks-em-legacy';
const DESKTOP = { width: 1440, height: 900 };
const PHONE = { width: 375, height: 800 };
const BLUE_LINE = '— to make the process as seamless as possible.';
const INTRO_TEXT = 'A hassle-free, single-fee, turnkey solution for appointing referees — to make the process as seamless as possible.';

function legacyContent() {
  const images = wpEval('echo BLUEWORX_CLIENT_WSO_URL;').trim() + 'assets/images/products/';
  return fs.readFileSync(FIXTURE, 'utf8').split('{{IMAGES}}').join(images);
}

const storedContent = (slug) =>
  wpEval(`$p = get_page_by_path( ${JSON.stringify(slug)}, OBJECT, 'page' ); echo $p ? base64_encode( $p->post_content ) : '';`).trim();

// How much the pixels of the picture vary: a photograph varies a lot, an empty dark band hardly at all.
async function pictureVariance(page, selector) {
  const png = (await page.locator(selector).screenshot()).toString('base64');
  return page.evaluate(async (data) => {
    const img = new Image();
    img.src = 'data:image/png;base64,' + data;
    await img.decode();
    const c = document.createElement('canvas');
    c.width = img.width;
    c.height = img.height;
    const ctx = c.getContext('2d');
    ctx.drawImage(img, 0, 0);
    // The right-hand half of the band, clear of the slanted edge.
    const x = Math.floor(img.width * 0.6);
    const w = img.width - x;
    const { data: px } = ctx.getImageData(x, 0, w, img.height);
    let sum = 0;
    let sumSq = 0;
    const n = px.length / 4;
    for (let i = 0; i < px.length; i += 4) {
      const l = (px[i] + px[i + 1] + px[i + 2]) / 3;
      sum += l;
      sumSq += l * l;
    }
    const mean = sum / n;
    return sumSq / n - mean * mean;
  }, png);
}

// The 13 Nov page with a different intro heading.
function withIntro(heading) {
  return legacyContent().replace(/"heading":"A hassle-free[^"]*"/, () => '"heading":' + JSON.stringify(heading));
}

test.describe('a page saved by the 13 Nov (1.19.1) layout gets the current design', () => {
  test.beforeAll(() => {
    createPageWithBlocks(SLUG, 'EM legacy', legacyContent());
  });
  test.afterAll(() => deletePageBySlug(SLUG));

  test('the saved page really is the old layout', () => {
    const saved = Buffer.from(storedContent(SLUG), 'base64').toString('utf8');
    expect(saved).toContain('single-fee, turnkey solution');
    // The ticked items are one string with a line break between them (written \n in the saved block).
    const lineBreak = String.fromCharCode(92) + 'n';
    expect(saved).toContain(['Referee Fees', 'Travel and Expenses', 'WSO Management'].join(lineBreak));
  });

  for (const [name, viewport] of [['desktop', DESKTOP], ['phone', PHONE]]) {
    test(`${name}: the blue highlight is the closing line, on a new line, with the same words`, async ({ page }) => {
      await page.setViewportSize(viewport);
      await page.goto(`/${SLUG}/`);
      const r = await page.locator('.wso-statement__heading').evaluate((h) => {
        const strong = h.querySelector('strong');
        return {
          text: h.textContent.replace(/\s+/g, ' ').trim(),
          blue: strong ? strong.textContent : '',
          before: strong && strong.previousElementSibling ? strong.previousElementSibling.tagName : '',
          strongTop: strong ? strong.getBoundingClientRect().top : 0,
          headingTop: h.getBoundingClientRect().top,
        };
      });
      expect(r.blue).toBe(BLUE_LINE);
      expect(r.before).toBe('BR');
      expect(r.strongTop).toBeGreaterThan(r.headingTop + 5);
      // WSO's words are the same words.
      expect(r.text.split(' ').join('')).toBe(INTRO_TEXT.split(' ').join(''));
    });

    test(`${name}: the steps photograph is drawn, and the ticked items read as a list`, async ({ page }) => {
      await page.setViewportSize(viewport);
      await page.goto(`/${SLUG}/`);
      await expect(page.locator('.wso-steps__ticks li')).toHaveText(['Referee Fees', 'Travel and Expenses', 'WSO Management']);
      // Looked at where it is, without scrolling to it first, as a page check or a screenshot taker does.
      const image = page.locator('.wso-steps__image');
      expect(await image.getAttribute('loading')).toBe('eager');
      expect(await image.getAttribute('decoding')).toBe('auto');
      // Loaded while the page is still at the top: the photograph does not wait to be scrolled to.
      expect(await page.evaluate(() => window.scrollY)).toBe(0);
      await expect.poll(() => image.evaluate((i) => i.complete && i.naturalWidth > 0), { timeout: 15000 }).toBe(true);
      const media = await page.locator('.wso-steps__media').evaluate((m) => {
        const r = m.getBoundingClientRect();
        return { width: r.width, height: r.height };
      });
      expect(media.width).toBeGreaterThan(300);
      expect(media.height).toBeGreaterThan(150);
      expect(await pictureVariance(page, '.wso-steps__media')).toBeGreaterThan(200);
    });
  }

  test('the saved page itself is not rewritten: the new reading happens when it is drawn', () => {
    const saved = Buffer.from(storedContent(SLUG), 'base64').toString('utf8');
    expect(saved).toBe(legacyContent());
  });

  // The same words written another way (a typed-out dash, other spacing) are still the first layout's intro.
  const FIRST_INTRO = 'A hassle-free, <strong>single-fee, turnkey solution</strong> for appointing referees — to make the process as seamless as possible.';
  const NBSP = String.fromCharCode(160);
  const sameWords = {
    'a typed-out dash': FIRST_INTRO.replace('—', '&mdash;'),
    'extra spaces': FIRST_INTRO.replace('referees —', 'referees   —').replace('hassle-free, ', 'hassle-free,  '),
    'a non-breaking space': FIRST_INTRO.replace('referees —', 'referees' + NBSP + '—'),
  };
  for (const [how, heading] of Object.entries(sameWords)) {
    test(`the first layout's intro written with ${how} is still redrawn`, async ({ page }) => {
      const slug = 'blocks-em-legacy-variant';
      createPageWithBlocks(slug, 'EM legacy variant', withIntro(heading));
      try {
        await page.setViewportSize(DESKTOP);
        await page.goto(`/${slug}/`);
        await expect(page.locator('.wso-statement__heading strong')).toHaveText(BLUE_LINE);
        expect(await page.locator('.wso-statement__heading br').count()).toBe(1);
      } finally {
        deletePageBySlug(slug);
      }
    });
  }

  test('an intro that differs in its markup (bold written as b) is left as written', async ({ page }) => {
    const slug = 'blocks-em-legacy-markup';
    createPageWithBlocks(slug, 'EM legacy markup', withIntro(FIRST_INTRO.replace('<strong>', '<b>').replace('</strong>', '</b>')));
    try {
      await page.setViewportSize(DESKTOP);
      await page.goto(`/${slug}/`);
      await expect(page.locator('.wso-statement__heading b')).toHaveText('single-fee, turnkey solution');
      expect(await page.locator('.wso-statement__heading br').count()).toBe(0);
    } finally {
      deletePageBySlug(slug);
    }
  });

  test('wording WSO has changed is left exactly as they wrote it', async ({ page }) => {
    const slug = 'blocks-em-legacy-edited';
    const own = 'WSO also hand-picks, <strong>every single referee</strong> for your event.';
    const edited = legacyContent().replace(
      /"heading":"A hassle-free[^"]*"/,
      '"heading":' + JSON.stringify(own)
    );
    expect(edited).not.toContain('turnkey');
    createPageWithBlocks(slug, 'EM legacy edited', edited);
    try {
      await page.setViewportSize(DESKTOP);
      await page.goto(`/${slug}/`);
      await expect(page.locator('.wso-statement__heading strong')).toHaveText('every single referee');
      expect(await page.locator('.wso-statement__heading br').count()).toBe(0);
    } finally {
      deletePageBySlug(slug);
    }
  });
});
