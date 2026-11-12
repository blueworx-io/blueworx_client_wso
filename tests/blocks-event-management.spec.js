const { test, expect } = require('@playwright/test');
const { createPageWithBlocks, blockMarkup, deletePageBySlug, openEditor } = require('./helpers');

const PROOF = 'blocks-proof-test';
const PROOF_BLANK = 'blocks-proof-blank';
const PROOF_EVIL = 'blocks-proof-evil';
const PROOF_IMAGE = 'blocks-proof-image';
const STEPS = 'blocks-steps-test';
const STEPS_BLANK = 'blocks-steps-blank';
const STEPS_EVIL = 'blocks-steps-evil';
const STEPS_IMAGE = 'blocks-steps-image';
const STEPS_LINES = 'blocks-steps-lines';
const PROOF_ALT_ONLY = 'blocks-proof-altonly';

const PROOF_WORDS = {
  eyebrow: 'A requirement at major events',
  heading: 'WSO is the official appointing body for PSA Squash Tour World Events.',
  statValue: '60+',
  statLabel: 'events managed by WSO per season, on average',
};

const STEPS_WORDS = {
  eyebrow: 'How it works',
  heading: 'ONE FEE.<br>A COMPLETE PACKAGE.',
  text: 'WSO offers a complete package for a single fee.',
  steps: [
    { title: 'Tell us about your event', text: 'Share your event details.', ticks: '' },
    { title: 'One fee covers the officiating', text: 'The single fee includes:', ticks: 'Referee Fees\nTravel and Expenses\nWSO Management' },
    { title: 'WSO appoints your officiating team', text: 'We collaborate with you.', ticks: '' },
  ],
};

const IMAGE = {
  imageId: 123,
  imageUrl: '/wp-includes/images/w-logo-blue.png',
  imageAlt: 'A referee at work',
};

// Does the text column (the union of these elements) overlap the image? Returns both boxes.
async function overlapOf(page, textSelectors, imgSelector) {
  return page.evaluate(
    ([texts, img]) => {
      const boxes = texts.map((sel) => document.querySelector(sel).getBoundingClientRect());
      const text = {
        left: Math.min(...boxes.map((b) => b.left)),
        right: Math.max(...boxes.map((b) => b.right)),
        top: Math.min(...boxes.map((b) => b.top)),
        bottom: Math.max(...boxes.map((b) => b.bottom)),
      };
      const i = document.querySelector(img).getBoundingClientRect();
      const overlaps = text.left < i.right && i.left < text.right && text.top < i.bottom && i.top < text.bottom;
      return { overlaps, text, img: { left: i.left, right: i.right, top: i.top, bottom: i.bottom } };
    },
    [textSelectors, imgSelector]
  );
}

const EVIL = '<script>window.x=1</script>';

test.describe('Event Management section blocks', () => {
  test.beforeAll(() => {
    createPageWithBlocks(PROOF, 'Proof test', blockMarkup('wso/section-proof', PROOF_WORDS));
    createPageWithBlocks(PROOF_BLANK, 'Proof blank', blockMarkup('wso/section-proof', {}));
    createPageWithBlocks(
      PROOF_EVIL,
      'Proof evil',
      blockMarkup('wso/section-proof', {
        eyebrow: EVIL,
        heading: EVIL,
        statValue: EVIL,
        statLabel: EVIL,
        imageUrl: '/x.png',
        imageAlt: '"><script>window.x=1</script>',
      })
    );
    createPageWithBlocks(PROOF_IMAGE, 'Proof image', blockMarkup('wso/section-proof', { ...PROOF_WORDS, ...IMAGE }));

    createPageWithBlocks(STEPS, 'Steps test', blockMarkup('wso/section-steps', STEPS_WORDS));
    createPageWithBlocks(STEPS_BLANK, 'Steps blank', blockMarkup('wso/section-steps', { steps: [] }));
    createPageWithBlocks(
      STEPS_EVIL,
      'Steps evil',
      blockMarkup('wso/section-steps', {
        eyebrow: EVIL,
        heading: EVIL,
        text: EVIL,
        steps: [{ title: EVIL, text: EVIL, ticks: `${EVIL}\nOK` }],
        imageUrl: '/x.png',
        imageAlt: '"><script>window.x=1</script>',
      })
    );
    createPageWithBlocks(STEPS_IMAGE, 'Steps image', blockMarkup('wso/section-steps', { ...STEPS_WORDS, ...IMAGE }));
    createPageWithBlocks(
      STEPS_LINES,
      'Steps lines',
      blockMarkup('wso/section-steps', { steps: [{ title: 'Ticks', text: '', ticks: 'A\r\n\r\n  \nB\n0' }] })
    );
    createPageWithBlocks(PROOF_ALT_ONLY, 'Proof alt only', blockMarkup('wso/section-proof', { imageAlt: 'Just a description' }));
  });

  test.afterAll(() => {
    [PROOF, PROOF_BLANK, PROOF_EVIL, PROOF_IMAGE, STEPS, STEPS_BLANK, STEPS_EVIL, STEPS_IMAGE, STEPS_LINES, PROOF_ALT_ONLY].forEach(deletePageBySlug);
  });

  test.describe('proof', () => {
    test('renders the words it is given', async ({ page }) => {
      await page.goto(`/${PROOF}/`);
      const block = page.locator('.wp-block-wso-section-proof');
      await expect(block.getByText('A requirement at major events')).toBeVisible();
      await expect(block.locator('h2')).toHaveText('WSO is the official appointing body for PSA Squash Tour World Events.');
      await expect(block.locator('.wso-proof__stat-value')).toHaveText('60+');
      await expect(block.getByText('events managed by WSO per season, on average')).toBeVisible();
    });

    test('shows typed markup as text', async ({ page }) => {
      await page.goto(`/${PROOF_EVIL}/`);
      await page.evaluate(() => new Promise((r) => setTimeout(r, 200)));
      expect(await page.evaluate(() => window.x)).toBeUndefined();
      const block = page.locator('.wp-block-wso-section-proof');
      await expect(block.locator('script')).toHaveCount(0);
      await expect(block.locator('.wso-eyebrow')).toContainText('<script>window.x=1</script>');
      await expect(block.locator('.wso-proof__stat-value')).toContainText('<script>window.x=1</script>');
      await expect(block.locator('h2')).toContainText('window.x=1');
    });

    test('draws nothing when every field is empty', async ({ page }) => {
      await page.goto(`/${PROOF_BLANK}/`);
      await expect(page.locator('.wp-block-wso-section-proof')).toHaveCount(0);
      await expect(page.locator('.wso-proof')).toHaveCount(0);
    });

    test('the image carries its description', async ({ page }) => {
      await page.goto(`/${PROOF_IMAGE}/`);
      const img = page.locator('.wp-block-wso-section-proof img');
      await expect(img).toHaveAttribute('alt', IMAGE.imageAlt);
      await expect(img).toHaveAttribute('src', IMAGE.imageUrl);
    });

    test('no image is drawn without an address', async ({ page }) => {
      await page.goto(`/${PROOF}/`);
      await expect(page.locator('.wp-block-wso-section-proof')).toBeVisible();
      await expect(page.locator('.wp-block-wso-section-proof img')).toHaveCount(0);
    });

    test('text starts 95px from the left edge at 1440px wide', async ({ page }) => {
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.goto(`/${PROOF}/`);
      const box = await page.locator('.wp-block-wso-section-proof .wso-eyebrow').boundingBox();
      expect(Math.abs(box.x - 95)).toBeLessThanOrEqual(1);
    });

    test('does not scroll sideways on a phone', async ({ page }) => {
      await page.setViewportSize({ width: 375, height: 800 });
      await page.goto(`/${PROOF_IMAGE}/`);
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      expect(overflow).toBeLessThanOrEqual(0);
    });

    test('a description with no image draws nothing', async ({ page }) => {
      await page.goto(`/${PROOF_ALT_ONLY}/`);
      await expect(page.locator('.wp-block-wso-section-proof')).toHaveCount(0);
      await expect(page.locator('.wso-proof')).toHaveCount(0);
    });

    for (const [width, height] of [[1024, 768], [1280, 800]]) {
      test(`text and photograph do not overlap on a small laptop (${width}px)`, async ({ page }) => {
        await page.setViewportSize({ width, height });
        await page.goto(`/${PROOF_IMAGE}/`);
        const r = await overlapOf(
          page,
          ['.wso-proof .wso-eyebrow', '.wso-proof__heading', '.wso-proof__stat-value', '.wso-proof__stat-label'],
          '.wso-proof__image'
        );
        expect(r.overlaps, JSON.stringify(r)).toBe(false);
      });
    }

    test('no sideways scrolling at 1024px', async ({ page }) => {
      await page.setViewportSize({ width: 1024, height: 768 });
      await page.goto(`/${PROOF_IMAGE}/`);
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBe(true);
    });

    test('appears in the editor without an error', async ({ page }) => {
      const canvas = await openEditor(page, PROOF);
      await expect(canvas.locator('.wp-block-wso-section-proof')).toBeVisible();
      await expect(canvas.locator('.block-editor-warning')).toHaveCount(0);
    });
  });

  test.describe('steps', () => {
    test('renders the words it is given', async ({ page }) => {
      await page.goto(`/${STEPS}/`);
      const block = page.locator('.wp-block-wso-section-steps');
      await expect(block.getByText('How it works')).toBeVisible();
      await expect(block.locator('h2')).toContainText('ONE FEE.');
      await expect(block.locator('h2')).toContainText('A COMPLETE PACKAGE.');
      await expect(block.locator('h2 br')).toHaveCount(1);
      await expect(block.getByText('WSO offers a complete package for a single fee.')).toBeVisible();
      await expect(block.locator('h3').first()).toHaveText('Tell us about your event');
    });

    test('numbers follow the order of the steps', async ({ page }) => {
      await page.goto(`/${STEPS}/`);
      const items = page.locator('.wp-block-wso-section-steps ol.wso-steps__list > li');
      await expect(items).toHaveCount(3);
      await expect(items.nth(1).locator('h3')).toHaveText('One fee covers the officiating');
      // The numbers are drawn by CSS, so they are not in the words.
      await expect(items.first()).not.toContainText('01');
      // The browser reports the counter expression rather than its result, so check the counter itself:
      // it is started on the list, counted on every step, shown by each step's ::before, and the steps stack in order.
      const counter = await items.evaluateAll((lis) => ({
        reset: getComputedStyle(lis[0].parentElement).counterReset,
        increments: lis.map((li) => getComputedStyle(li).counterIncrement),
        shown: lis.map((li) => getComputedStyle(li, '::before').content),
        tops: lis.map((li) => li.getBoundingClientRect().top),
      }));
      expect(counter.reset).toBe('wso-step 0');
      expect(counter.increments).toEqual(['wso-step 1', 'wso-step 1', 'wso-step 1']);
      expect(counter.shown).toEqual(Array(3).fill('counter(wso-step, decimal-leading-zero)'));
      expect(counter.tops[1]).toBeGreaterThan(counter.tops[0]);
      expect(counter.tops[2]).toBeGreaterThan(counter.tops[1]);
    });

    test("a step's ticks become a list, one per line", async ({ page }) => {
      await page.goto(`/${STEPS}/`);
      const ticks = page.locator('.wp-block-wso-section-steps ol.wso-steps__list > li').nth(1).locator('ul li');
      await expect(ticks).toHaveText(['Referee Fees', 'Travel and Expenses', 'WSO Management']);
    });

    test('a step with no ticks has no tick list', async ({ page }) => {
      await page.goto(`/${STEPS}/`);
      const first = page.locator('.wp-block-wso-section-steps ol.wso-steps__list > li').first();
      await expect(first.locator('ul')).toHaveCount(0);
    });

    test('draws no list when there are no steps', async ({ page }) => {
      await page.goto(`/${STEPS}/`);
      await expect(page.locator('.wp-block-wso-section-steps ol')).toHaveCount(1);
      const slug = 'blocks-steps-nolist';
      createPageWithBlocks(slug, 'No list', blockMarkup('wso/section-steps', { eyebrow: 'How it works', steps: [] }));
      try {
        await page.goto(`/${slug}/`);
        await expect(page.locator('.wp-block-wso-section-steps .wso-eyebrow')).toBeVisible();
        await expect(page.locator('.wp-block-wso-section-steps ol')).toHaveCount(0);
      } finally {
        deletePageBySlug(slug);
      }
    });

    test('shows typed markup as text', async ({ page }) => {
      await page.goto(`/${STEPS_EVIL}/`);
      await page.evaluate(() => new Promise((r) => setTimeout(r, 200)));
      expect(await page.evaluate(() => window.x)).toBeUndefined();
      const block = page.locator('.wp-block-wso-section-steps');
      await expect(block.locator('script')).toHaveCount(0);
      await expect(block.locator('.wso-eyebrow')).toContainText('<script>window.x=1</script>');
      await expect(block.locator('h3')).toContainText('<script>window.x=1</script>');
      await expect(block.locator('ul li').first()).toContainText('<script>window.x=1</script>');
      await expect(block.locator('h2')).toContainText('window.x=1');
    });

    test('draws nothing when every field is empty', async ({ page }) => {
      await page.goto(`/${STEPS_BLANK}/`);
      await expect(page.locator('.wp-block-wso-section-steps')).toHaveCount(0);
      await expect(page.locator('.wso-steps')).toHaveCount(0);
    });

    test('the image carries its description', async ({ page }) => {
      await page.goto(`/${STEPS_IMAGE}/`);
      const img = page.locator('.wp-block-wso-section-steps img');
      await expect(img).toHaveAttribute('alt', IMAGE.imageAlt);
      await expect(img).toHaveAttribute('src', IMAGE.imageUrl);
    });

    test('no image is drawn without an address', async ({ page }) => {
      await page.goto(`/${STEPS}/`);
      await expect(page.locator('.wp-block-wso-section-steps')).toBeVisible();
      await expect(page.locator('.wp-block-wso-section-steps img')).toHaveCount(0);
    });

    test('text starts 60px from the left edge at 1440px wide', async ({ page }) => {
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.goto(`/${STEPS}/`);
      const box = await page.locator('.wp-block-wso-section-steps .wso-eyebrow').boundingBox();
      expect(Math.abs(box.x - 60)).toBeLessThanOrEqual(1);
    });

    test('does not scroll sideways on a phone', async ({ page }) => {
      await page.setViewportSize({ width: 375, height: 800 });
      await page.goto(`/${STEPS_IMAGE}/`);
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      expect(overflow).toBeLessThanOrEqual(0);
    });

    test('ticks are read one per line whatever the line endings', async ({ page }) => {
      await page.goto(`/${STEPS_LINES}/`);
      await expect(page.locator('.wp-block-wso-section-steps .wso-steps__ticks li')).toHaveText(['A', 'B', '0']);
    });

    for (const [width, height] of [[1024, 768], [1280, 800]]) {
      test(`text and photograph do not overlap on a small laptop (${width}px)`, async ({ page }) => {
        await page.setViewportSize({ width, height });
        await page.goto(`/${STEPS_IMAGE}/`);
        const r = await overlapOf(
          page,
          ['.wso-steps .wso-eyebrow', '.wso-steps__heading', '.wso-steps__text', '.wso-steps__list'],
          '.wso-steps__image'
        );
        expect(r.overlaps, JSON.stringify(r)).toBe(false);
      });
    }

    test('no sideways scrolling at 1024px', async ({ page }) => {
      await page.setViewportSize({ width: 1024, height: 768 });
      await page.goto(`/${STEPS_IMAGE}/`);
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBe(true);
    });

    test('the lists keep their meaning for screen readers', async ({ page }) => {
      await page.goto(`/${STEPS}/`);
      await expect(page.locator('.wp-block-wso-section-steps ol.wso-steps__list')).toHaveAttribute('role', 'list');
      await expect(page.locator('.wp-block-wso-section-steps ul.wso-steps__ticks')).toHaveAttribute('role', 'list');
    });

    test('appears in the editor without an error', async ({ page }) => {
      const canvas = await openEditor(page, STEPS);
      await expect(canvas.locator('.wp-block-wso-section-steps')).toBeVisible();
      await expect(canvas.locator('.block-editor-warning')).toHaveCount(0);
    });
  });
});
