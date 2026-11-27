const { test, expect } = require('@playwright/test');
const { createPageWithBlocks, blockMarkup, deletePageBySlug, wpEval } = require('./helpers');

const SLUG = 'support-chat-test';

// Only the support_chat choice is changed by these tests; every other saved choice is left as it was,
// and the whole stored value is put back afterwards.
let savedFeatures = '';
function setChat(value) {
  wpEval(
    `$f = get_option( 'blueworx_labs_features', array() ); $f = is_array( $f ) ? $f : array();
    if ( null === ${value === null ? 'null' : "'" + value + "'"} ) { unset( $f['support_chat'] ); } else { $f['support_chat'] = ${value === null ? 'null' : "'" + value + "'"}; }
    update_option( 'blueworx_labs_features', $f );`
  );
}
const WIDGET = 'https://handover.support/widget/v1mpQUvwYkpwcGZ8KA1N3mGA.js';
const EMBED = 'https://wso.handover.support/?embed=1';

// The chat service is somebody else's site: the tests never call it.
test.beforeEach(async ({ page }) => {
  await page.route('https://handover.support/**', (route) =>
    route.fulfill({ status: 200, contentType: 'text/javascript', body: 'window.__wsoChatLoaded = true;' })
  );
  await page.route('https://wso.handover.support/**', (route) =>
    route.fulfill({ status: 200, contentType: 'text/html', body: '<p>chat</p>' })
  );
});

test.describe('Support chat', () => {
  test.beforeAll(() => {
    createPageWithBlocks(SLUG, 'Support chat test', blockMarkup('wso/support-chat'));
    savedFeatures = wpEval(`echo base64_encode( serialize( get_option( 'blueworx_labs_features', null ) ) );`).trim();
    setChat(null);
  });

  test.afterAll(() => {
    deletePageBySlug(SLUG);
    wpEval(`$v = unserialize( base64_decode( '${savedFeatures}' ) ); if ( null === $v ) { delete_option( 'blueworx_labs_features' ); } else { update_option( 'blueworx_labs_features', $v ); }`);
  });

  test('the chat button script loads on every page, asynchronously', async ({ page }) => {
    for (const url of ['/', `/${SLUG}/`]) {
      await page.goto(url);
      const script = page.locator(`script[src^="${WIDGET}"]`);
      await expect(script).toHaveCount(1);
      await expect(script).toHaveAttribute('async', /.*/);
      expect(await page.evaluate(() => window.__wsoChatLoaded)).toBe(true);
    }
  });

  test('switching the setting off removes the chat script', async ({ page }) => {
    setChat('0');
    try {
      await page.goto('/');
      await expect(page.locator('script[src*="handover.support"]')).toHaveCount(0);
    } finally {
      setChat(null);
    }
  });

  test('the setting is on the BlueWorx Labs screen, switched on', async ({ page }) => {
    const { loginAsAdmin } = require('./helpers');
    await loginAsAdmin(page);
    await page.goto('/wp-admin/admin.php?page=blueworx-wso-enhancements');
    const toggle = page.getByLabel('Support chat', { exact: true });
    await expect(toggle).toBeChecked();
  });

  test('the support chat block draws the chat window at full width', async ({ page }) => {
    await page.setViewportSize({ width: 1200, height: 900 });
    await page.goto(`/${SLUG}/`);
    const frame = page.locator('iframe.wso-support-chat__frame');
    await expect(frame).toHaveCount(1);
    await expect(frame).toHaveAttribute('src', EMBED);
    await expect(frame).toHaveAttribute('title', 'Support chat');
    const wrap = page.locator('.wp-block-wso-support-chat');
    const box = await frame.boundingBox();
    const wrapBox = await wrap.boundingBox();
    expect(Math.round(box.width)).toBe(Math.round(wrapBox.width));
    expect(Math.round(box.height)).toBe(640);
    const style = await frame.evaluate((el) => {
      const s = getComputedStyle(el);
      return { radius: s.borderTopLeftRadius, border: s.borderTopWidth };
    });
    expect(style.radius).toBe('12px');
    expect(style.border).toBe('0px');
  });

  test('the block stylesheet loads only on a page that holds the block', async ({ page }) => {
    await page.goto('/');
    await expect(page.locator('link[href*="blocks/support-chat/style.css"]')).toHaveCount(0);
    await page.goto(`/${SLUG}/`);
    await expect(page.locator('link[href*="blocks/support-chat/style.css"]')).toHaveCount(1);
  });

  test('the block is offered in the editor', async ({ page }) => {
    const { loginAsAdmin } = require('./helpers');
    await loginAsAdmin(page);
    await page.goto('/wp-admin/post-new.php?post_type=page');
    await page.waitForFunction(() => window.wp && wp.blocks && wp.blocks.getBlockType('wso/support-chat'), null, { timeout: 40000 });
  });
});
