const { test, expect } = require('@playwright/test');
const { createPageWithBlocks, blockMarkup, deletePageBySlug, wpEval, pageIdBySlug, openEditor, STRIPPED } = require('./helpers');

const SLUG = 'blocks-hero-test';
const BLANK_SLUG = 'blocks-hero-blank';
const PARENT_SLUG = 'blocks-hero-parent';
const CHILD_SLUG = 'blocks-hero-child';
const EVIL_SLUG = 'blocks-hero-evil';
const IMAGE_SLUG = 'blocks-hero-image';

const WORDS = {
  eyebrow: 'Referee appointments, handled',
  heading: 'Event <em>management</em>',
  text: 'The right referees, available and at your event.',
  buttonLabel: 'Request a quote',
  buttonUrl: 'https://example.com/quote',
};

const IMAGE = {
  imageId: 123,
  imageUrl: '/wp-includes/images/w-logo-blue.png',
  imageAlt: 'A referee at work',
};

test.describe('Hero section block', () => {
  test.beforeAll(() => {
    createPageWithBlocks(SLUG, 'Hero test', blockMarkup('wso/section-hero', WORDS));
    createPageWithBlocks(BLANK_SLUG, 'Hero blank', blockMarkup('wso/section-hero', {}));
    createPageWithBlocks(
      EVIL_SLUG,
      'Hero evil',
      blockMarkup('wso/section-hero', {
        eyebrow: '<script>window.x=1</script>',
        heading: '<script>window.x=1</script>',
        text: '<script>window.x=1</script>',
        imageUrl: '/x.png',
        imageAlt: '"><script>window.x=1</script>',
      })
    );
    createPageWithBlocks(IMAGE_SLUG, 'Hero image', blockMarkup('wso/section-hero', { ...WORDS, ...IMAGE }));

    createPageWithBlocks(PARENT_SLUG, 'Products', '');
    const parentId = pageIdBySlug(PARENT_SLUG);
    createPageWithBlocks(CHILD_SLUG, 'Event Management', blockMarkup('wso/section-hero', { heading: 'Child hero' }));
    const childId = pageIdBySlug(CHILD_SLUG);
    wpEval(`wp_update_post( array( 'ID' => ${childId}, 'post_parent' => ${parentId} ) );`);
  });

  test.afterAll(() => {
    [SLUG, BLANK_SLUG, EVIL_SLUG, IMAGE_SLUG].forEach(deletePageBySlug);
    deletePageBySlug(`${PARENT_SLUG}/${CHILD_SLUG}`);
    deletePageBySlug(PARENT_SLUG);
  });

  test('renders the words it is given', async ({ page }) => {
    await page.goto(`/${SLUG}/`);
    const hero = page.locator('.wp-block-wso-section-hero');
    await expect(hero.getByText('Referee appointments, handled')).toBeVisible();
    await expect(hero.locator('h1')).toHaveText('Event management');
    await expect(hero.locator('h1 em')).toHaveText('management');
    await expect(hero.getByText('The right referees, available and at your event.')).toBeVisible();
    await expect(hero.getByRole('link', { name: 'Request a quote' })).toHaveAttribute('href', 'https://example.com/quote');
  });

  test('draws a second, outlined button beside the first', async ({ page }) => {
    const slug = 'blocks-hero-twobuttons';
    createPageWithBlocks(
      slug,
      'Two buttons',
      blockMarkup('wso/section-hero', { ...WORDS, buttonTwoLabel: 'Build a custom programme', buttonTwoUrl: '#custom-programme' })
    );
    try {
      await page.goto(`/${slug}/`);
      const buttons = page.locator('.wp-block-wso-section-hero .wso-button');
      await expect(buttons).toHaveCount(2);
      const second = buttons.nth(1);
      await expect(second).toHaveText('Build a custom programme');
      await expect(second).toHaveAttribute('href', '#custom-programme');
      await expect(second).toHaveClass(/wso-button--outline/);
    } finally {
      deletePageBySlug(slug);
    }
  });

  test('draws no second button without both label and address', async ({ page }) => {
    const slug = 'blocks-hero-halfsecond';
    createPageWithBlocks(slug, 'Half second', blockMarkup('wso/section-hero', { ...WORDS, buttonTwoLabel: 'Go' }));
    try {
      await page.goto(`/${slug}/`);
      await expect(page.locator('.wp-block-wso-section-hero .wso-button')).toHaveCount(1);
    } finally {
      deletePageBySlug(slug);
    }
  });

  test('draws no button without both label and address', async ({ page }) => {
    const slug = 'blocks-hero-nobutton';
    createPageWithBlocks(slug, 'No button', blockMarkup('wso/section-hero', { heading: 'Hi', buttonLabel: 'Go' }));
    try {
      await page.goto(`/${slug}/`);
      await expect(page.locator('.wp-block-wso-section-hero h1')).toHaveText('Hi');
      await expect(page.locator('.wp-block-wso-section-hero .wso-button')).toHaveCount(0);
    } finally {
      deletePageBySlug(slug);
    }
  });

  test('draws nothing when every attribute is empty', async ({ page }) => {
    await page.goto(`/${BLANK_SLUG}/`);
    await expect(page.locator('.wp-block-wso-section-hero')).toHaveCount(0);
    await expect(page.locator('.wso-hero')).toHaveCount(0);
    await expect(page.getByRole('navigation', { name: 'Breadcrumb' })).toHaveCount(0);
  });

  test('draws nothing when every field holds only spaces', async ({ page }) => {
    const slug = 'blocks-hero-spaces';
    createPageWithBlocks(
      slug,
      'Hero spaces',
      blockMarkup('wso/section-hero', { eyebrow: '  ', heading: ' ', text: '   ', buttonLabel: ' ', buttonUrl: ' ', imageUrl: ' ', imageAlt: ' ' })
    );
    try {
      await page.goto(`/${slug}/`);
      await expect(page.locator('.wso-hero')).toHaveCount(0);
    } finally {
      deletePageBySlug(slug);
    }
  });

  test('draws an image with its description only when one is chosen', async ({ page }) => {
    await page.goto(`/${IMAGE_SLUG}/`);
    const img = page.locator('.wp-block-wso-section-hero img.wso-hero__image');
    await expect(img).toHaveAttribute('alt', 'A referee at work');
    await expect(img).toHaveAttribute('src', IMAGE.imageUrl);

    await page.goto(`/${SLUG}/`);
    await expect(page.locator('.wp-block-wso-section-hero img')).toHaveCount(0);
  });

  test('shows typed markup as text', async ({ page }) => {
    await page.goto(`/${EVIL_SLUG}/`);
    await page.evaluate(() => new Promise((r) => setTimeout(r, 200)));
    expect(await page.evaluate(() => window.x)).toBeUndefined();
    const hero = page.locator('.wp-block-wso-section-hero');
    await expect(hero.locator('script')).toHaveCount(0);
    await expect(hero.locator('h1')).toHaveText(STRIPPED);
    await expect(hero.locator('.wso-eyebrow')).toContainText('<script>window.x=1</script>');
    await expect(hero.locator('img.wso-hero__image')).toHaveAttribute('alt', '"><script>window.x=1</script>');
  });

  test('breadcrumb lists the parent page', async ({ page }) => {
    await page.goto(`/${PARENT_SLUG}/${CHILD_SLUG}/`);
    const crumbs = page.getByRole('navigation', { name: 'Breadcrumb' }).locator('li');
    await expect(crumbs).toHaveText(['Home', 'Products', 'Event Management']);
    await expect(crumbs.nth(1).locator('a')).toHaveAttribute('href', /blocks-hero-parent\/$/);
    await expect(crumbs.nth(2)).toHaveAttribute('aria-current', 'page');
  });

  test('text starts 60px from the left edge at 1440px wide', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    const box = await page.locator('.wp-block-wso-section-hero h1').boundingBox();
    expect(Math.abs(box.x - 60)).toBeLessThanOrEqual(1);
  });

  test('block-level markup in the heading is not drawn', async ({ page }) => {
    const slug = 'blocks-hero-blocklevel';
    createPageWithBlocks(slug, 'Block level', blockMarkup('wso/section-hero', { heading: '<div>x</div><img src="/a.png">' }));
    try {
      await page.goto(`/${slug}/`);
      const h1 = page.locator('.wp-block-wso-section-hero h1');
      await expect(h1).toContainText('x');
      await expect(h1.locator('div, img')).toHaveCount(0);
    } finally {
      deletePageBySlug(slug);
    }
  });

  test.describe('in the editor', () => {
    test('appears in the editor without an error', async ({ page }) => {
      const canvas = await openEditor(page, SLUG);
      await expect(canvas.locator('.wp-block-wso-section-hero')).toBeVisible();
      await expect(canvas.locator('.block-editor-warning')).toHaveCount(0);
    });

    test('a line break cannot be typed into the eyebrow', async ({ page }) => {
      const canvas = await openEditor(page, SLUG);
      const eyebrow = canvas.locator('.wso-hero__eyebrow');
      await eyebrow.click();
      await page.keyboard.press('End');
      await page.keyboard.type(' first');
      await page.keyboard.press('Shift+Enter');
      await page.keyboard.type('second');
      const stored = await page.evaluate(() => wp.data.select('core/block-editor').getBlocks()[0].attributes.eyebrow);
      const text = String(stored);
      expect(text).toContain('first');
      expect(text).toContain('second');
      expect(text).not.toContain('<br');
      expect(text).not.toMatch(/[\r\n]/);
    });

    test('choosing a new image without a description does not keep the old description', async ({ page }) => {
      await openEditor(page, IMAGE_SLUG);
      const got = await page.evaluate(() => {
        let reported = null;
        const panel = wsoBlocks.imageControl({
          label: 'Image',
          id: 123,
          url: '/old.png',
          alt: 'The old photograph',
          onChange: (v) => { reported = v; },
        });
        // PanelBody > MediaUploadCheck > MediaUpload: the picker hands its choice to onSelect.
        const kids = [].concat(panel.props.children);
        const upload = kids[0].props.children;
        upload.props.onSelect({ id: 456, url: '/new.png' });
        const withoutAlt = reported;
        upload.props.onSelect({ id: 789, url: '/other.png', alt: 'The new photograph' });
        return { withoutAlt, withAlt: reported };
      });
      expect(got.withoutAlt).toEqual({ imageId: 456, imageUrl: '/new.png', imageAlt: '' });
      expect(got.withAlt).toEqual({ imageId: 789, imageUrl: '/other.png', imageAlt: 'The new photograph' });
    });

    test('editing the image description keeps the chosen image', async ({ page }) => {
      await openEditor(page, IMAGE_SLUG);
      await page.evaluate(() => {
        const block = wp.data.select('core/block-editor').getBlocks()[0];
        wp.data.dispatch('core/block-editor').selectBlock(block.clientId);
        wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/block');
      });
      await page.getByRole('button', { name: 'Image', exact: true }).click();
      const alt = page.getByLabel('Image description (alt text)');
      await alt.fill('A new description');

      const attrs = await page.evaluate(() => wp.data.select('core/block-editor').getBlocks()[0].attributes);
      expect(attrs.imageId).toBe(123);
      expect(attrs.imageUrl).toBe('/wp-includes/images/w-logo-blue.png');
      expect(attrs.imageAlt).toBe('A new description');
    });
  });
});
