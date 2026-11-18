const { test, expect } = require('@playwright/test');
const {
  loginAsAdmin,
  createPageWithBlocks,
  createPageWithShortcode,
  blockMarkup,
  deletePageBySlug,
} = require('./helpers');

// The Content screen's whole job now is to hand over a shortcode that can be
// pasted onto a WordPress page. If it stops showing one, the pages this plugin
// builds have no way of reaching a visitor.

const CONTENT_SCREEN = '/wp-admin/admin.php?page=blueworx-content';

test('the Content screen offers the page’s shortcode, ready to copy', async ({ page }) => {
  await loginAsAdmin(page);
  await page.goto(CONTENT_SCREEN);

  await expect(page.locator('text=WSO Strategy 2025–2028')).toBeVisible();

  const field = page.locator('#blueworx-shortcode-wso_strategy');
  await expect(field).toHaveValue('[wso_strategy]');
  await expect(field).toHaveAttribute('readonly', '');
});

test('the Content screen links through to editing the page’s content', async ({ page }) => {
  await loginAsAdmin(page);
  await page.goto(CONTENT_SCREEN);

  // Scoped to the table: the sidebar carries a menu item of the same name.
  await page.click('.blueworx-content-table a:has-text("Edit content")');
  await expect(page.locator('#blueworx-field-hero_title_line_1')).toBeVisible();
});

// The Event Management, Appraisals and Workshops pages are not shortcodes: they are
// layouts filled in once and then edited in the page editor. The Content
// screen offers them as a starting point and lists the pages already made.

const LAYOUTS = [
  { key: 'event-management', label: 'Event Management page', title: 'Event Management', heading: 'EVENT MANAGEMENT' },
  { key: 'appraisals', label: 'Appraisals page', title: 'Appraisals', heading: 'APPRAISALS' },
  { key: 'workshops', label: 'Workshops page', title: 'Workshops', heading: 'WORKSHOPS' },
];

test('the Content screen offers each page layout with a way to start a page from it', async ({ page }) => {
  await loginAsAdmin(page);
  await page.goto(CONTENT_SCREEN);

  for (const layout of LAYOUTS) {
    const row = page.locator(`#blueworx-layout-${layout.key}`);
    await expect(row).toContainText(layout.label);
    const link = row.locator('a', { hasText: 'Create a page from this layout' });
    const href = new URL(await link.getAttribute('href'));
    expect(href.pathname).toBe('/wp-admin/post-new.php');
    expect(Object.fromEntries(href.searchParams)).toEqual({ post_type: 'page', wso_layout: layout.key });
  }
});

async function newPageBlocks(page, query) {
  await loginAsAdmin(page);
  await page.goto(`/wp-admin/post-new.php?${query}`, { waitUntil: 'domcontentloaded' });
  await page.waitForFunction(
    () => !!(window.wp && wp.data && wp.data.select('core/editor') && wp.data.select('core/editor').getCurrentPostId()),
    null,
    { timeout: 40_000 }
  );
  return page.evaluate(() => ({
    title: wp.data.select('core/editor').getEditedPostAttribute('title'),
    blocks: wp.data.select('core/block-editor').getBlocks().map((b) => ({ name: b.name, heading: b.attributes.heading })),
  }));
}

for (const layout of LAYOUTS) {
  test(`starting a page from the ${layout.title} layout opens a new page already holding it`, async ({ page }) => {
    const { title, blocks } = await newPageBlocks(page, `post_type=page&wso_layout=${layout.key}`);

    expect(title).toBe(layout.title);
    expect(blocks.length).toBeGreaterThan(3);
    expect(blocks[0]).toEqual({ name: 'wso/section-hero', heading: layout.heading });
    expect(blocks.every((b) => b.name.startsWith('wso/section-'))).toBe(true);
  });
}

test('a layout name the plugin does not know leaves a new page empty', async ({ page }) => {
  const { title, blocks } = await newPageBlocks(page, 'post_type=page&wso_layout=not-a-layout');

  expect(title).toBe('');
  expect(blocks.filter((b) => b.name.startsWith('wso/'))).toEqual([]);
});

test('the Content screen lists the pages built from the sections, and no others', async ({ page }) => {
  deletePageBySlug('content-screen-sections-page');
  deletePageBySlug('content-screen-plain-page');
  const id = createPageWithBlocks(
    'content-screen-sections-page',
    'Sections page for the Content screen',
    blockMarkup('wso/section-hero', { heading: 'HELLO' })
  );
  createPageWithShortcode('content-screen-plain-page', 'Plain page for the Content screen', '<p>Just words.</p>');

  try {
    await loginAsAdmin(page);
    await page.goto(CONTENT_SCREEN);

    const list = page.locator('.blueworx-layout-pages');
    const row = list.locator('tr', { hasText: 'Sections page for the Content screen' });
    await expect(row).toBeVisible();
    const edit = new URL(await row.locator('a', { hasText: 'Edit' }).getAttribute('href'));
    expect(edit.pathname).toBe('/wp-admin/post.php');
    expect(Object.fromEntries(edit.searchParams)).toEqual({ post: String(id), action: 'edit' });
    await expect(row.locator('a', { hasText: 'View' })).toBeVisible();
    await expect(list).not.toContainText('Plain page for the Content screen');
  } finally {
    deletePageBySlug('content-screen-sections-page');
    deletePageBySlug('content-screen-plain-page');
  }
});
