const { test, expect } = require('@playwright/test');
const { createPageWithBlocks, blockMarkup, deletePageBySlug, openEditor } = require('./helpers');

const EVIL = '<script>window.x=1</script>';

const STATEMENT = {
  eyebrow: 'What is a WSO appraisal?',
  heading: 'Our appraisals are the standard and <strong>required to confirm your levels</strong>',
  textOne: 'First column words.',
  textTwo: 'Second column words.',
  cards: [
    { label: "If you're delivering a pathway", text: 'Pathway card words.' },
    { label: "If you're an individual", text: 'Individual card words.' },
  ],
};

const CTA = {
  eyebrow: 'Cost',
  heading: 'What it costs',
  text: 'Left words about cost.',
  factors: [{ label: 'Referees' }, { label: 'Duration' }, { label: 'Courts' }],
  sideText: 'Side words.',
  buttonLabel: 'Enquire now',
  buttonUrl: 'https://example.com/enquire',
};

const RELATED = {
  label: 'Also from WSO',
  items: [
    { title: 'Workshops', text: 'A catalogue of workshops', url: 'https://example.com/workshops' },
    { title: 'Appraisals', text: 'Official appraisals', url: 'https://example.com/appraisals' },
  ],
};

const PAGES = {
  statement: ['blocks-shared-statement', 'wso/section-statement', STATEMENT],
  cta: ['blocks-shared-cta', 'wso/section-cta', CTA],
  related: ['blocks-shared-related', 'wso/section-related', RELATED],
};

const evilOf = (obj) =>
  Object.fromEntries(Object.entries(obj).map(([k, v]) => [k, typeof v === 'string' ? EVIL : v]));

test.describe('Shared section blocks', () => {
  test.beforeAll(() => {
    for (const [key, [slug, name, words]] of Object.entries(PAGES)) {
      createPageWithBlocks(slug, `Shared ${key}`, blockMarkup(name, words));
      createPageWithBlocks(`${slug}-blank`, `Shared ${key} blank`, blockMarkup(name, {}));
      createPageWithBlocks(`${slug}-evil`, `Shared ${key} evil`, blockMarkup(name, evilOf(words)));
    }
  });

  test.afterAll(() => {
    for (const [slug] of Object.values(PAGES)) {
      [slug, `${slug}-blank`, `${slug}-evil`, `${slug}-empty`].forEach(deletePageBySlug);
    }
  });

  async function noScriptRan(page) {
    await page.evaluate(() => new Promise((r) => setTimeout(r, 200)));
    expect(await page.evaluate(() => window.x)).toBeUndefined();
  }

  test.describe('statement', () => {
    const [slug, name] = PAGES.statement;
    const root = '.wp-block-wso-section-statement';

    test('renders the words it is given', async ({ page }) => {
      await page.goto(`/${slug}/`);
      const s = page.locator(root);
      await expect(s.getByText('What is a WSO appraisal?')).toBeVisible();
      await expect(s.locator('h2')).toContainText('Our appraisals are the standard and required to confirm your levels');
      await expect(s.getByText('First column words.')).toBeVisible();
      await expect(s.getByText('Second column words.')).toBeVisible();
      await expect(s.locator('.wso-statement__cards h3')).toHaveText(["If you're delivering a pathway", "If you're an individual"]);
      await expect(s.getByText('Individual card words.')).toBeVisible();
    });

    test('shows typed markup as text', async ({ page }) => {
      await page.goto(`/${slug}-evil/`);
      await noScriptRan(page);
      const s = page.locator(root);
      await expect(s.locator('script')).toHaveCount(0);
      await expect(s.locator('h2')).toContainText('window.x=1');
      await expect(s.locator('.wso-eyebrow')).toContainText(EVIL);
      await expect(s.locator('.wso-statement__text').first()).toContainText('window.x=1');
    });

    test('shows typed markup in the cards as text', async ({ page }) => {
      const evil = `${slug}-evilcards`;
      createPageWithBlocks(evil, 'Evil cards', blockMarkup(name, { cards: [{ label: EVIL, text: EVIL }] }));
      try {
        await page.goto(`/${evil}/`);
        await noScriptRan(page);
        await expect(page.locator(`${root} .wso-statement__cards h3`)).toContainText(EVIL);
        await expect(page.locator(`${root} script`)).toHaveCount(0);
      } finally {
        deletePageBySlug(evil);
      }
    });

    test('draws no list when the list is empty', async ({ page }) => {
      const empty = `${slug}-empty`;
      createPageWithBlocks(empty, 'Empty list', blockMarkup(name, { ...STATEMENT, cards: [] }));
      await page.goto(`/${empty}/`);
      await expect(page.locator(root)).toHaveCount(1);
      await expect(page.locator('.wso-statement__cards')).toHaveCount(0);
    });

    test('draws nothing when every field is empty', async ({ page }) => {
      await page.goto(`/${slug}-blank/`);
      await expect(page.locator(root)).toHaveCount(0);
      await expect(page.locator('.wso-statement')).toHaveCount(0);
    });

    test('a section holding only spaces draws nothing', async ({ page }) => {
      const sp = `${slug}-spaces`;
      createPageWithBlocks(
        sp,
        'Spaces',
        blockMarkup(name, { eyebrow: '   ', heading: ' ', textOne: '  ', textTwo: ' ', cards: [{ label: ' ', text: ' ' }] })
      );
      try {
        await page.goto(`/${sp}/`);
        await expect(page.locator(root)).toHaveCount(0);
      } finally {
        deletePageBySlug(sp);
      }
    });

    test('a list field that is not text is ignored without an error', async ({ page }) => {
      const nt = `${slug}-nottext`;
      createPageWithBlocks(nt, 'Not text', blockMarkup(name, { cards: [{ label: ['x'], text: 'Kept' }] }));
      try {
        await page.goto(`/${nt}/`);
        await expect(page.locator(`${root} .wso-statement__card-text`)).toHaveText('Kept');
        await expect(page.locator(`${root} .wso-statement__card-label`)).toHaveCount(0);
        await expect(page.locator('body')).not.toContainText('Array to string');
        await expect(page.locator('body')).not.toContainText('Warning:');
      } finally {
        deletePageBySlug(nt);
      }
    });

    test('bold words in the heading are highlighted', async ({ page }) => {
      await page.goto(`/${slug}/`);
      const heading = page.locator(`${root} h2`);
      const strong = heading.locator('strong');
      await expect(strong).toHaveText('required to confirm your levels');
      const colours = await page.evaluate(() => {
        const h = document.querySelector('.wp-block-wso-section-statement h2');
        return [getComputedStyle(h).color, getComputedStyle(h.querySelector('strong')).color];
      });
      expect(colours[0]).not.toBe(colours[1]);
    });

    test('text starts 120px from the left edge at 1440px wide', async ({ page }) => {
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.goto(`/${slug}/`);
      const box = await page.locator(`${root} h2`).boundingBox();
      expect(Math.abs(box.x - 120)).toBeLessThanOrEqual(1);
    });

    test('appears in the editor without an error', async ({ page }) => {
      const canvas = await openEditor(page, slug);
      await expect(canvas.locator(root)).toBeVisible();
      await expect(canvas.locator('.block-editor-warning')).toHaveCount(0);
    });
  });

  test.describe('call to action', () => {
    const [slug, name] = PAGES.cta;
    const root = '.wp-block-wso-section-cta';

    test('renders the words it is given', async ({ page }) => {
      await page.goto(`/${slug}/`);
      const s = page.locator(root);
      await expect(s.getByText('Cost', { exact: true })).toBeVisible();
      await expect(s.locator('h2')).toHaveText('What it costs');
      await expect(s.getByText('Left words about cost.')).toBeVisible();
      await expect(s.locator('.wso-cta__factors li')).toHaveText(['Referees', 'Duration', 'Courts']);
      await expect(s.getByText('Side words.')).toBeVisible();
      await expect(s.getByRole('link', { name: 'Enquire now' })).toHaveAttribute('href', 'https://example.com/enquire');
    });

    test('shows typed markup as text', async ({ page }) => {
      await page.goto(`/${slug}-evil/`);
      await noScriptRan(page);
      const s = page.locator(root);
      await expect(s.locator('script')).toHaveCount(0);
      await expect(s.locator('h2')).toContainText('window.x=1');
      await expect(s.locator('.wso-cta__text')).toContainText('window.x=1');
      await expect(s.locator('.wso-cta__side-text')).toContainText('window.x=1');
    });

    test('shows typed markup in the factors as text', async ({ page }) => {
      const evil = `${slug}-evilfactors`;
      createPageWithBlocks(evil, 'Evil factors', blockMarkup(name, { factors: [{ label: EVIL }] }));
      try {
        await page.goto(`/${evil}/`);
        await noScriptRan(page);
        await expect(page.locator(`${root} .wso-cta__factors li`)).toContainText(EVIL);
        await expect(page.locator(`${root} script`)).toHaveCount(0);
      } finally {
        deletePageBySlug(evil);
      }
    });

    test('draws no list when the list is empty', async ({ page }) => {
      const empty = `${slug}-empty`;
      createPageWithBlocks(empty, 'Empty list', blockMarkup(name, { ...CTA, factors: [] }));
      await page.goto(`/${empty}/`);
      await expect(page.locator(root)).toHaveCount(1);
      await expect(page.locator('.wso-cta__factors')).toHaveCount(0);
    });

    test('draws nothing when every field is empty', async ({ page }) => {
      await page.goto(`/${slug}-blank/`);
      await expect(page.locator(root)).toHaveCount(0);
      await expect(page.locator('.wso-cta')).toHaveCount(0);
    });

    test('the call to action carries its background shape', async ({ page }) => {
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.goto(`/${slug}/`);
      const shape = await page.evaluate(() => {
        const cs = getComputedStyle(document.querySelector('.wp-block-wso-section-cta'), '::before');
        return { content: cs.content, width: parseFloat(cs.width), height: parseFloat(cs.height), clip: cs.clipPath };
      });
      expect(shape.content).not.toBe('none');
      expect(shape.width).toBeGreaterThan(0);
      expect(shape.height).toBeGreaterThan(0);
      expect(shape.clip).toContain('polygon');
    });

    test('draws no button without both label and address', async ({ page }) => {
      const nb = `${slug}-nobutton`;
      createPageWithBlocks(nb, 'No button', blockMarkup(name, { heading: 'Hi', buttonLabel: 'Go' }));
      try {
        await page.goto(`/${nb}/`);
        await expect(page.locator(`${root} h2`)).toHaveText('Hi');
        await expect(page.locator(`${root} .wso-button`)).toHaveCount(0);
      } finally {
        deletePageBySlug(nb);
      }
    });

    test('text starts 120px from the left edge at 1440px wide', async ({ page }) => {
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.goto(`/${slug}/`);
      const box = await page.locator(`${root} h2`).boundingBox();
      expect(Math.abs(box.x - 120)).toBeLessThanOrEqual(1);
    });

    test('appears in the editor without an error', async ({ page }) => {
      const canvas = await openEditor(page, slug);
      await expect(canvas.locator(root)).toBeVisible();
      await expect(canvas.locator('.block-editor-warning')).toHaveCount(0);
    });
  });

  test.describe('related links', () => {
    const [slug, name] = PAGES.related;
    const root = '.wp-block-wso-section-related';

    test('renders the words it is given', async ({ page }) => {
      await page.goto(`/${slug}/`);
      const s = page.locator(root);
      await expect(s.getByText('Also from WSO')).toBeVisible();
      await expect(s.locator('.wso-related__list li')).toHaveCount(2);
      await expect(s.locator('h3')).toHaveText(['Workshops', 'Appraisals']);
      await expect(s.getByText('A catalogue of workshops')).toBeVisible();
      await expect(s.getByRole('link', { name: /Workshops/ })).toHaveAttribute('href', 'https://example.com/workshops');
    });

    test('shows typed markup as text', async ({ page }) => {
      const evil = `${slug}-evilitems`;
      createPageWithBlocks(
        evil,
        'Evil items',
        blockMarkup(name, { label: EVIL, items: [{ title: EVIL, text: EVIL, url: 'https://example.com/a' }] })
      );
      try {
        await page.goto(`/${evil}/`);
        await noScriptRan(page);
        const s = page.locator(root);
        await expect(s.locator('script')).toHaveCount(0);
        await expect(s.locator('.wso-eyebrow')).toContainText(EVIL);
        await expect(s.locator('h3')).toContainText(EVIL);
        await expect(s.locator('.wso-related__text')).toContainText(EVIL);
      } finally {
        deletePageBySlug(evil);
      }
    });

    test('draws no list when the list is empty', async ({ page }) => {
      const empty = `${slug}-empty`;
      createPageWithBlocks(empty, 'Empty list', blockMarkup(name, { label: 'Also from WSO', items: [] }));
      await page.goto(`/${empty}/`);
      await expect(page.locator(root)).toHaveCount(1);
      await expect(page.locator('.wso-related__list')).toHaveCount(0);
    });

    test('draws nothing when every field is empty', async ({ page }) => {
      await page.goto(`/${slug}-blank/`);
      await expect(page.locator(root)).toHaveCount(0);
      await expect(page.locator('.wso-related')).toHaveCount(0);
    });

    test('an item without an address is drawn as text, not a link', async ({ page }) => {
      const nl = `${slug}-nolink`;
      createPageWithBlocks(nl, 'No link', blockMarkup(name, { items: [{ title: 'Plain', text: 'No address here' }] }));
      try {
        await page.goto(`/${nl}/`);
        await expect(page.locator(`${root} h3`)).toHaveText('Plain');
        await expect(page.locator(`${root} .wso-related__list a`)).toHaveCount(0);
      } finally {
        deletePageBySlug(nl);
      }
    });

    test('text starts 120px from the left edge at 1440px wide', async ({ page }) => {
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.goto(`/${slug}/`);
      const box = await page.locator(`${root} .wso-eyebrow`).boundingBox();
      expect(Math.abs(box.x - 120)).toBeLessThanOrEqual(1);
    });

    test('appears in the editor without an error', async ({ page }) => {
      const canvas = await openEditor(page, slug);
      await expect(canvas.locator(root)).toBeVisible();
      await expect(canvas.locator('.block-editor-warning')).toHaveCount(0);
    });
  });
});
