const { test, expect } = require('@playwright/test');
const { ADMIN_USER, ADMIN_PASS, createPageWithBlocks, blockMarkup, deletePageBySlug, wpEval } = require('./helpers');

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

function pageId(slug) {
  return Number(wpEval(`$p = get_page_by_path( ${JSON.stringify(slug)}, OBJECT, 'page' ); echo $p ? $p->ID : 0;`).trim());
}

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
    const parentId = pageId(PARENT_SLUG);
    createPageWithBlocks(CHILD_SLUG, 'Event Management', blockMarkup('wso/section-hero', { heading: 'Child hero' }));
    const childId = pageId(CHILD_SLUG);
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
    await expect(hero.locator('h1')).toContainText('window.x=1');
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

  test.describe('in the editor', () => {
    async function openEditor(page, slug) {
      // Not loginAsAdmin: that waits for the dashboard to finish loading, which can stall on a second sign-in.
      await page.goto('/wp-login.php');
      await page.fill('#user_login', ADMIN_USER);
      await page.fill('#user_pass', ADMIN_PASS);
      await page.click('#wp-submit');
      await page.waitForURL(/wp-admin/, { waitUntil: 'commit' });
      await page.goto(`/wp-admin/post.php?post=${pageId(slug)}&action=edit`);
      await page.waitForFunction(() => window.wp && wp.data && wp.data.select('core/block-editor').getBlocks().length > 0);
      await page.evaluate(() => {
        wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
        wp.data.dispatch('core/preferences').set('core/edit-post', 'fullscreenMode', false);
      });
    }

    test('appears in the editor without an error', async ({ page }) => {
      await openEditor(page, SLUG);
      const canvas = page.frameLocator('iframe[name="editor-canvas"]');
      await expect(canvas.locator('.wp-block-wso-section-hero')).toBeVisible();
      await expect(canvas.locator('.block-editor-warning')).toHaveCount(0);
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
