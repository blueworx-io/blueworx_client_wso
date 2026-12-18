const { test, expect } = require('@playwright/test');
const { createPageWithBlocks, blockMarkup, deletePageBySlug, openEditor, STRIPPED } = require('./helpers');

const FW = 'blocks-framework-test';
const FW_BLANK = 'blocks-framework-blank';
const FW_EVIL = 'blocks-framework-evil';
const FW_ONE = 'blocks-framework-one';
const FW_NONOTES = 'blocks-framework-nonotes';
const OP = 'blocks-options-test';
const OP_BLANK = 'blocks-options-blank';
const OP_EVIL = 'blocks-options-evil';
const OP_IMAGE = 'blocks-options-image';
const OP_ALT_ONLY = 'blocks-options-altonly';
const OP_ONE = 'blocks-options-one';
const OP_NOCOLUMNS = 'blocks-options-nocolumns';
const OP_LINES = 'blocks-options-lines';
const OP_PRICES = 'blocks-options-prices';
const OP_JUNK = 'blocks-options-junk';

const EVIL = '<script>window.x=1</script>';

const FW_WORDS = {
  eyebrow: 'ONE FRAMEWORK, TWO WAYS TO BE APPRAISED',
  headingOne: 'TECHNICAL',
  headingTwo: 'PRESENTATION',
  statValue: '17',
  statLabel: 'areas of competence',
  text: 'Appraisals break down your performance into two main skillsets.',
  notes: [
    { label: 'SHARED TEMPLATE', text: 'Face-to-face appraisals use the same template.' },
    { label: 'RECOGNITION', text: 'WSO fully recognises completed appraisals.' },
  ],
};

const OPTION_ONE = {
  title: 'In-Person Appraisals',
  intro: 'Face-to-face appraisals allow the appraiser to fully understand each match.',
  detail: '',
  stepsHeading: 'How it works',
  steps: 'A WSO appraiser visits an event.\nWSO will offer feedback.\nAppraisers can appraise many referees.',
  costLabel: 'Cost',
  costNote: 'per appraiser per day',
  prices: '$300',
  costText: 'Plus reimbursement of all out-of-pocket costs.',
  asideHeading: 'When should we book an appraiser?',
  asideText: 'Work well after a training course, see <a href="/products/workshops/">Workshops</a>.',
};

const OPTION_TWO = {
  title: 'Online Appraisals',
  intro: 'This service is designed for those who need appraisals.',
  detail: 'All you need to provide is a high-quality recording.',
  stepsHeading: 'How it works',
  steps: 'You send WSO a recording.\nA WSO appraiser will review the match.',
  costLabel: 'Cost',
  costNote: 'per online appraisal, + VAT in the UK',
  prices: 'Tier 1 | $100\nTier 2 | $80\nTier 3 | $50',
  byCountry: true,
  buttonLabel: 'BOOK ONLINE APPRAISAL',
  costText: 'Your price is set by the country you are in.',
  asideHeading: '',
  asideText: '',
};

const OP_WORDS = {
  eyebrow: "Choose how you're appraised",
  heading: 'FACE TO FACE OR ONLINE',
  optionOne: OPTION_ONE,
  optionTwo: OPTION_TWO,
};

const IMAGE = {
  imageId: 123,
  imageUrl: '/wp-includes/images/w-logo-blue.png',
  imageAlt: 'Two players on court',
};

test.describe('Appraisals section blocks', () => {
  test.beforeAll(() => {
    createPageWithBlocks(FW, 'Framework test', blockMarkup('wso/section-framework', FW_WORDS));
    createPageWithBlocks(FW_BLANK, 'Framework blank', blockMarkup('wso/section-framework', { notes: [] }));
    createPageWithBlocks(
      FW_EVIL,
      'Framework evil',
      blockMarkup('wso/section-framework', {
        eyebrow: EVIL,
        headingOne: EVIL,
        headingTwo: EVIL,
        statValue: EVIL,
        statLabel: EVIL,
        text: EVIL,
        notes: [{ label: EVIL, text: EVIL }],
      })
    );
    createPageWithBlocks(FW_ONE, 'Framework one', blockMarkup('wso/section-framework', { headingOne: 'TECHNICAL' }));
    createPageWithBlocks(FW_NONOTES, 'Framework no notes', blockMarkup('wso/section-framework', { ...FW_WORDS, notes: [] }));

    createPageWithBlocks(OP, 'Options test', blockMarkup('wso/section-options', OP_WORDS));
    createPageWithBlocks(OP_BLANK, 'Options blank', blockMarkup('wso/section-options', { optionOne: {}, optionTwo: {} }));
    createPageWithBlocks(
      OP_EVIL,
      'Options evil',
      blockMarkup('wso/section-options', {
        eyebrow: EVIL,
        heading: EVIL,
        imageUrl: '/x.png',
        imageAlt: '"><script>window.x=1</script>',
        optionOne: {
          title: EVIL,
          intro: EVIL,
          detail: EVIL,
          stepsHeading: EVIL,
          steps: `${EVIL}\nOK`,
          costLabel: EVIL,
          costNote: EVIL,
          prices: `${EVIL} | ${EVIL}`,
          costText: EVIL,
          asideHeading: EVIL,
          asideText: `${EVIL}<em>kept</em>`,
        },
      })
    );
    createPageWithBlocks(OP_IMAGE, 'Options image', blockMarkup('wso/section-options', { ...OP_WORDS, ...IMAGE }));
    createPageWithBlocks(OP_ALT_ONLY, 'Options alt only', blockMarkup('wso/section-options', { imageAlt: 'Just a description' }));
    createPageWithBlocks(
      OP_ONE,
      'Options one',
      blockMarkup('wso/section-options', {
        optionOne: { intro: 'An orphan with no title' },
        optionTwo: OPTION_TWO,
      })
    );
    createPageWithBlocks(OP_NOCOLUMNS, 'Options no columns', blockMarkup('wso/section-options', { heading: 'Just a heading', optionOne: {}, optionTwo: {} }));
    createPageWithBlocks(
      OP_LINES,
      'Options lines',
      blockMarkup('wso/section-options', { optionOne: { title: 'Lines', steps: 'A\r\n\r\n  \nB\n0' } })
    );
    createPageWithBlocks(
      OP_PRICES,
      'Options prices',
      blockMarkup('wso/section-options', {
        optionOne: { title: 'Prices', prices: 'From | $80 | per match\n$300\nEmpty |\n | $5' },
      })
    );
    createPageWithBlocks(OP_JUNK, 'Options junk', blockMarkup('wso/section-options', { heading: 'Junk', optionOne: 'nonsense', optionTwo: ['x'] }));
  });

  test.afterAll(() => {
    [
      FW, FW_BLANK, FW_EVIL, FW_ONE, FW_NONOTES,
      OP, OP_BLANK, OP_EVIL, OP_IMAGE, OP_ALT_ONLY, OP_ONE, OP_NOCOLUMNS, OP_LINES, OP_PRICES, OP_JUNK,
    ].forEach(deletePageBySlug);
  });

  test.describe('framework', () => {
    test('renders the words it is given', async ({ page }) => {
      await page.goto(`/${FW}/`);
      const block = page.locator('.wp-block-wso-section-framework');
      await expect(block.getByText('ONE FRAMEWORK, TWO WAYS TO BE APPRAISED')).toBeVisible();
      await expect(block.locator('h2')).toContainText('TECHNICAL');
      await expect(block.locator('h2')).toContainText('PRESENTATION');
      await expect(block.locator('.wso-framework__stat-value')).toHaveText('17');
      await expect(block.getByText('areas of competence')).toBeVisible();
      await expect(block.getByText('Appraisals break down your performance')).toBeVisible();
      await expect(block.locator('h3')).toHaveText(['SHARED TEMPLATE', 'RECOGNITION']);
      await expect(block.getByText('WSO fully recognises completed appraisals.')).toBeVisible();
    });

    test('the two heading halves read as one heading with an "and" between them', async ({ page }) => {
      await page.goto(`/${FW}/`);
      const block = page.locator('.wp-block-wso-section-framework');
      await expect(block.locator('h2')).toHaveCount(1);
      await expect(block.getByRole('heading', { level: 2, name: 'TECHNICAL and PRESENTATION' })).toHaveCount(1);
      await expect(block.locator('h2 .wso-framework__plus')).toHaveAttribute('aria-hidden', 'true');
    });

    test('there is no plus when only one half of the heading is set', async ({ page }) => {
      await page.goto(`/${FW_ONE}/`);
      const block = page.locator('.wp-block-wso-section-framework');
      await expect(block.locator('h2')).toHaveText('TECHNICAL');
      await expect(block.locator('.wso-framework__plus')).toHaveCount(0);
    });

    test('shows typed markup as text', async ({ page }) => {
      await page.goto(`/${FW_EVIL}/`);
      await page.evaluate(() => new Promise((r) => setTimeout(r, 200)));
      expect(await page.evaluate(() => window.x)).toBeUndefined();
      const block = page.locator('.wp-block-wso-section-framework');
      await expect(block.locator('script')).toHaveCount(0);
      await expect(block.locator('.wso-eyebrow')).toContainText('<script>window.x=1</script>');
      await expect(block.locator('.wso-framework__stat-value')).toContainText('<script>window.x=1</script>');
      await expect(block.locator('h3')).toContainText('<script>window.x=1</script>');
      await expect(block.locator('h2')).toHaveText(STRIPPED);
    });

    test('draws nothing when every field is empty', async ({ page }) => {
      await page.goto(`/${FW_BLANK}/`);
      await expect(page.locator('.wp-block-wso-section-framework')).toHaveCount(0);
      await expect(page.locator('.wso-framework')).toHaveCount(0);
    });

    test('draws no notes list when there are no notes', async ({ page }) => {
      await page.goto(`/${FW_NONOTES}/`);
      await expect(page.locator('.wp-block-wso-section-framework .wso-framework__eyebrow, .wp-block-wso-section-framework .wso-eyebrow')).toBeVisible();
      await expect(page.locator('.wp-block-wso-section-framework .wso-framework__notes')).toHaveCount(0);
      await expect(page.locator('.wp-block-wso-section-framework h3')).toHaveCount(0);
    });

    test('text starts 120px from the left edge at 1440px wide', async ({ page }) => {
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.goto(`/${FW}/`);
      const box = await page.locator('.wp-block-wso-section-framework .wso-eyebrow').boundingBox();
      expect(Math.abs(box.x - 120)).toBeLessThanOrEqual(1);
    });

    test('does not scroll sideways on a phone or at 1024px', async ({ page }) => {
      for (const [width, height] of [[375, 800], [1024, 768]]) {
        await page.setViewportSize({ width, height });
        await page.goto(`/${FW}/`);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBe(true);
      }
    });

    test('appears in the editor without an error', async ({ page }) => {
      const canvas = await openEditor(page, FW);
      await expect(canvas.locator('.wp-block-wso-section-framework')).toBeVisible();
      await expect(canvas.locator('.block-editor-warning')).toHaveCount(0);
    });
  });

  test.describe('options', () => {
    test('renders the words it is given', async ({ page }) => {
      await page.goto(`/${OP}/`);
      const block = page.locator('.wp-block-wso-section-options');
      await expect(block.getByText("Choose how you're appraised")).toBeVisible();
      await expect(block.locator('h2')).toHaveText('FACE TO FACE OR ONLINE');
      await expect(block.locator('h3')).toHaveText(['In-Person Appraisals', 'Online Appraisals']);
      await expect(block.locator('.wso-options__option')).toHaveCount(2);
      await expect(block.getByText('All you need to provide is a high-quality recording.')).toBeVisible();
      await expect(block.locator('.wso-options__option').first().locator('ol li')).toHaveCount(3);
      await expect(block.getByText('per online appraisal, + VAT in the UK')).toBeVisible();
      await expect(block.getByText('Your price is set by the country you are in.')).toBeVisible();
      await expect(block.getByText('When should we book an appraiser?')).toBeVisible();
    });

    test('the option numbers are drawn by CSS, not written in the words', async ({ page }) => {
      await page.goto(`/${OP}/`);
      const options = page.locator('.wp-block-wso-section-options .wso-options__option');
      await expect(options.first()).not.toContainText('01');
      const counter = await options.evaluateAll((els) => ({
        reset: getComputedStyle(els[0].parentElement).counterReset,
        increments: els.map((el) => getComputedStyle(el).counterIncrement),
        shown: els.map((el) => getComputedStyle(el.querySelector('.wso-options__title'), '::before').content),
      }));
      expect(counter.reset).toContain('wso-option');
      expect(counter.increments).toEqual(['wso-option 1', 'wso-option 1']);
      for (const c of counter.shown) {
        expect(c).toContain('counter(wso-option, decimal-leading-zero)');
      }
    });

    test('steps are numbered by CSS in an ordered list', async ({ page }) => {
      await page.goto(`/${OP}/`);
      const list = page.locator('.wp-block-wso-section-options ol.wso-options__steps').first();
      await expect(list).toHaveAttribute('role', 'list');
      await expect(list.locator('> li')).toHaveText([
        'A WSO appraiser visits an event.',
        'WSO will offer feedback.',
        'Appraisers can appraise many referees.',
      ]);
      const counter = await list.locator('> li').evaluateAll((lis) => ({
        reset: getComputedStyle(lis[0].parentElement).counterReset,
        increments: lis.map((li) => getComputedStyle(li).counterIncrement),
        shown: lis.map((li) => getComputedStyle(li, '::before').content),
      }));
      expect(counter.reset).toBe('wso-option-step 0');
      expect(counter.increments).toEqual(Array(3).fill('wso-option-step 1'));
      for (const c of counter.shown) {
        expect(c).toContain('counter(wso-option-step, decimal-leading-zero)');
      }
    });

    test('one price line draws one price with no tier label', async ({ page }) => {
      await page.goto(`/${OP}/`);
      const items = page.locator('.wp-block-wso-section-options .wso-options__option').first().locator('ul.wso-options__prices > li');
      await expect(items).toHaveCount(1);
      await expect(items.first().locator('.wso-options__price-amount')).toHaveText('$300');
      await expect(items.first().locator('.wso-options__price-label')).toHaveCount(0);
      await expect(page.locator('.wp-block-wso-section-options ul.wso-options__prices').first()).toHaveAttribute('role', 'list');
    });

    test('three "Tier | amount" lines draw three labelled prices', async ({ page }) => {
      await page.goto(`/${OP}/`);
      const items = page.locator('.wp-block-wso-section-options .wso-options__option').nth(1).locator('ul.wso-options__prices > li');
      await expect(items).toHaveCount(3);
      await expect(items.first().locator('.wso-options__price-label')).toHaveText('Tier 1');
      await expect(items.first().locator('.wso-options__price-amount')).toHaveText('$100');
      await expect(items.nth(2).locator('.wso-options__price-amount')).toHaveText('$50');
    });

    test('a price line with a label keeps everything after the first bar as the amount', async ({ page }) => {
      await page.goto(`/${OP_PRICES}/`);
      const items = page.locator('.wp-block-wso-section-options ul.wso-options__prices > li');
      // "Empty |" has no amount and is skipped; " | $5" has an amount and no label.
      await expect(items).toHaveCount(3);
      await expect(items.first().locator('.wso-options__price-label')).toHaveText('From');
      await expect(items.first().locator('.wso-options__price-amount')).toHaveText('$80 | per match');
      await expect(items.nth(1).locator('.wso-options__price-amount')).toHaveText('$300');
      await expect(items.nth(1).locator('.wso-options__price-label')).toHaveCount(0);
      await expect(items.nth(2).locator('.wso-options__price-amount')).toHaveText('$5');
    });

    test('steps are read one per line whatever the line endings', async ({ page }) => {
      await page.goto(`/${OP_LINES}/`);
      await expect(page.locator('.wp-block-wso-section-options ol.wso-options__steps > li')).toHaveText(['A', 'B', '0']);
    });

    test('an option with no title is not drawn, and the other takes the full width', async ({ page }) => {
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.goto(`/${OP_ONE}/`);
      const block = page.locator('.wp-block-wso-section-options');
      await expect(block.locator('.wso-options__option')).toHaveCount(1);
      await expect(block.getByText('An orphan with no title')).toHaveCount(0);
      await expect(block.locator('h3')).toHaveText('Online Appraisals');
      const widths = await block.evaluate((el) => ({
        columns: el.querySelector('.wso-options__columns').getBoundingClientRect().width,
        option: el.querySelector('.wso-options__option').getBoundingClientRect().width,
      }));
      expect(Math.abs(widths.columns - widths.option)).toBeLessThanOrEqual(2);
    });

    test('with no options the section still draws its heading, without the columns', async ({ page }) => {
      await page.goto(`/${OP_NOCOLUMNS}/`);
      const block = page.locator('.wp-block-wso-section-options');
      await expect(block.locator('h2')).toHaveText('Just a heading');
      await expect(block.locator('.wso-options__columns')).toHaveCount(0);
    });

    test('an option that is not an object is treated as empty', async ({ page }) => {
      await page.goto(`/${OP_JUNK}/`);
      const block = page.locator('.wp-block-wso-section-options');
      await expect(block.locator('h2')).toHaveText('Junk');
      await expect(block.locator('.wso-options__option')).toHaveCount(0);
    });

    test('a link in the aside text is kept', async ({ page }) => {
      await page.goto(`/${OP}/`);
      const link = page.locator('.wp-block-wso-section-options .wso-options__aside-text a');
      await expect(link).toHaveText('Workshops');
      await expect(link).toHaveAttribute('href', '/products/workshops/');
    });

    test('shows typed markup as text', async ({ page }) => {
      await page.goto(`/${OP_EVIL}/`);
      await page.evaluate(() => new Promise((r) => setTimeout(r, 200)));
      expect(await page.evaluate(() => window.x)).toBeUndefined();
      const block = page.locator('.wp-block-wso-section-options');
      await expect(block.locator('script')).toHaveCount(0);
      await expect(block.locator('.wso-eyebrow')).toContainText('<script>window.x=1</script>');
      await expect(block.locator('h3')).toContainText('<script>window.x=1</script>');
      await expect(block.locator('.wso-options__intro')).toContainText('<script>window.x=1</script>');
      await expect(block.locator('.wso-options__steps li').first()).toContainText('<script>window.x=1</script>');
      await expect(block.locator('.wso-options__price-amount')).toContainText('<script>window.x=1</script>');
      await expect(block.locator('.wso-options__aside-text em')).toHaveText('kept');
      await expect(block.locator('h2')).toHaveText(STRIPPED);
    });

    test('draws nothing when every field is empty', async ({ page }) => {
      await page.goto(`/${OP_BLANK}/`);
      await expect(page.locator('.wp-block-wso-section-options')).toHaveCount(0);
      await expect(page.locator('.wso-options')).toHaveCount(0);
    });

    test('the image carries its description', async ({ page }) => {
      await page.goto(`/${OP_IMAGE}/`);
      const img = page.locator('.wp-block-wso-section-options img');
      await expect(img).toHaveAttribute('alt', IMAGE.imageAlt);
      await expect(img).toHaveAttribute('src', IMAGE.imageUrl);
    });

    test('no image is drawn without an address', async ({ page }) => {
      await page.goto(`/${OP}/`);
      await expect(page.locator('.wp-block-wso-section-options')).toBeVisible();
      await expect(page.locator('.wp-block-wso-section-options img')).toHaveCount(0);
    });

    test('a description with no image draws nothing', async ({ page }) => {
      await page.goto(`/${OP_ALT_ONLY}/`);
      await expect(page.locator('.wp-block-wso-section-options')).toHaveCount(0);
      await expect(page.locator('.wso-options')).toHaveCount(0);
    });

    test('text starts 120px from the left edge at 1440px wide', async ({ page }) => {
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.goto(`/${OP}/`);
      const box = await page.locator('.wp-block-wso-section-options .wso-eyebrow').boundingBox();
      expect(Math.abs(box.x - 120)).toBeLessThanOrEqual(1);
    });

    test('two columns side by side on a wide screen, stacked on a tablet', async ({ page }) => {
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.goto(`/${OP_IMAGE}/`);
      const boxes = async () =>
        page.locator('.wp-block-wso-section-options .wso-options__option').evaluateAll((els) =>
          els.map((el) => {
            const b = el.getBoundingClientRect();
            return { left: b.left, right: b.right, top: b.top, bottom: b.bottom };
          })
        );
      let [one, two] = await boxes();
      expect(Math.abs(one.top - two.top)).toBeLessThanOrEqual(2);
      expect(two.left).toBeGreaterThanOrEqual(one.right);

      await page.setViewportSize({ width: 782, height: 900 });
      [one, two] = await boxes();
      expect(two.top).toBeGreaterThanOrEqual(one.bottom);
      expect(Math.abs(one.left - two.left)).toBeLessThanOrEqual(2);
    });

    test("the two options' cost areas start at the same height on a wide screen", async ({ page }) => {
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.goto(`/${OP}/`);
      const tops = async (selector) =>
        page.locator(`.wp-block-wso-section-options ${selector}`).evaluateAll((els) => els.map((el) => el.getBoundingClientRect().top));
      // The two options differ in length above the cost (intros, a detail paragraph, two and three steps).
      const steps = await page.locator('.wp-block-wso-section-options .wso-options__option').evaluateAll((els) => els.map((el) => el.querySelectorAll('ol li').length));
      expect(steps[0]).not.toBe(steps[1]);
      for (const selector of ['.wso-options__cost', '.wso-options__subheading']) {
        const [one, two] = await tops(selector);
        expect(Math.abs(one - two), `${selector}: ${one} vs ${two}`).toBeLessThanOrEqual(1);
      }
    });

    test('does not scroll sideways on a phone', async ({ page }) => {
      await page.setViewportSize({ width: 375, height: 800 });
      await page.goto(`/${OP_IMAGE}/`);
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      expect(overflow).toBeLessThanOrEqual(0);
    });

    test('the columns do not overlap or scroll sideways at 1024px', async ({ page }) => {
      await page.setViewportSize({ width: 1024, height: 768 });
      await page.goto(`/${OP_IMAGE}/`);
      const r = await page.evaluate(() => {
        const [a, b] = [...document.querySelectorAll('.wso-options__option')].map((el) => el.getBoundingClientRect());
        return { overlaps: a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom, a, b };
      });
      expect(r.overlaps, JSON.stringify(r)).toBe(false);
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBe(true);
    });

    test('heading levels do not skip', async ({ page }) => {
      await page.goto(`/${OP}/`);
      const levels = await page
        .locator('.wp-block-wso-section-options')
        .evaluate((el) => [...el.querySelectorAll('h2, h3, h4')].map((h) => Number(h.tagName[1])));
      expect(levels.length).toBeGreaterThan(4);
      expect(levels[0]).toBe(2);
      for (let i = 1; i < levels.length; i++) {
        expect(levels[i] - levels[i - 1], JSON.stringify(levels)).toBeLessThanOrEqual(1);
      }
    });

    test('appears in the editor without an error', async ({ page }) => {
      const canvas = await openEditor(page, OP);
      await expect(canvas.locator('.wp-block-wso-section-options')).toBeVisible();
      await expect(canvas.locator('.block-editor-warning')).toHaveCount(0);
      await expect(canvas.locator('.wso-options__option')).toHaveCount(2);
    });

    test('editing one option leaves the other untouched', async ({ page }) => {
      const canvas = await openEditor(page, OP);
      await expect(canvas.locator('.wp-block-wso-section-options')).toBeVisible();
      await page.evaluate(() => {
        const block = wp.data.select('core/block-editor').getBlocks()[0];
        wp.data.dispatch('core/block-editor').selectBlock(block.clientId);
        wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/block');
      });
      const toggle = page.getByRole('button', { name: 'Option one', exact: true });
      await expect(toggle).toBeVisible();
      if ((await toggle.getAttribute('aria-expanded')) === 'false') {
        await toggle.click();
      }
      const panel = page.locator('.components-panel__body', { has: toggle });
      await panel.getByLabel('Title', { exact: true }).fill('In-Person Appraisals, changed');

      const stored = await page.evaluate(() => {
        const a = wp.data.select('core/block-editor').getBlocks()[0].attributes;
        return { one: a.optionOne, two: a.optionTwo };
      });
      expect(stored.one.title).toBe('In-Person Appraisals, changed');
      const { title, ...restOne } = OPTION_ONE;
      for (const [k, v] of Object.entries(restOne)) {
        expect(stored.one[k], `optionOne.${k}`).toBe(v);
      }
      expect(stored.two).toEqual(OPTION_TWO);
    });
  });
});
