const { test, expect } = require('@playwright/test');
const { wpEval, createPageWithShortcode, deletePageBySlug, loginAsAdmin } = require('./helpers');

// The private link that shows WSO a draft page without signing in.

const SLUG = 'draft-preview-test';
let id;

const setStatus = (status) => wpEval(`wp_update_post( array( 'ID' => ${id}, 'post_status' => '${status}' ) );`);
const key = (page) => wpEval(`echo substr( wp_hash( 'wso-draft-${page}' ), 0, 20 );`);

test.describe('Private link to a draft page', () => {
  test.beforeAll(() => {
    createPageWithShortcode(SLUG, 'Draft preview test', 'Words only in the draft');
    id = wpEval(`echo get_page_by_path( '${SLUG}' )->ID;`).trim();
  });
  test.beforeEach(() => setStatus('draft'));
  test.afterAll(() => deletePageBySlug(SLUG));

  test('a visitor with the link sees the draft, and it stays a draft', async ({ page }) => {
    const answer = await page.goto(`/?page_id=${id}&wso-draft=${key(id)}`);
    expect(answer.status()).toBe(200);
    expect(answer.headers()['cache-control']).toContain('no-cache');
    await expect(page.getByText('Words only in the draft')).toBeVisible();
    await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', /noindex/);
    expect(wpEval(`echo get_post_status( ${id} );`).trim()).toBe('draft');
    expect((await page.goto(`/?page_id=${id}`)).status()).toBe(404);
  });

  test('a wrong key, another page’s key or a private page shows nothing', async ({ page }) => {
    for (const wrong of ['', '&wso-draft=', '&wso-draft=wrong', '&wso-draft[]=x', `&wso-draft=${key(Number(id) + 1)}`]) {
      expect((await page.goto(`/?page_id=${id}${wrong}`)).status()).toBe(404);
    }
    setStatus('private');
    expect((await page.goto(`/?page_id=${id}&wso-draft=${key(id)}`)).status()).toBe(404);
  });

  test('the Pages list gives staff the link, for drafts only', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto('/wp-admin/edit.php?post_type=page&s=Draft+preview+test');
    await expect(page.locator(`#post-${id} .wso_private_link a`)).toHaveAttribute('href', new RegExp(`page_id=${id}&wso-draft=${key(id)}$`));
    setStatus('publish');
    await page.reload();
    await expect(page.locator(`#post-${id} .row-title`)).toBeVisible();
    await expect(page.locator('.wso_private_link')).toHaveCount(0);
  });
});
