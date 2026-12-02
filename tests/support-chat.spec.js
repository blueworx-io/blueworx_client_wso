const { test, expect } = require('@playwright/test');
const { createPageWithBlocks, blockMarkup, deletePageBySlug, wpEval } = require('./helpers');

const SLUG = 'support-chat-test';
const ROW_SLUG = 'support-chat-row-test';
const CONSTRAINED_SLUG = 'support-chat-constrained-test';

// Only the support_chat choice is changed by these tests; every other saved choice is left as it was.
// What was saved for it (or that nothing was) is read before anything else, exactly as stored and
// including its type, and put back exactly afterwards.
let saved = null; // null until read: if setup fails first, cleanup changes nothing.
function readSaved() {
  return wpEval(
    `$all = get_option( 'blueworx_labs_features', null );
    $has = is_array( $all ) && array_key_exists( 'support_chat', $all );
    echo base64_encode( serialize( array( 'option' => null !== $all, 'has' => $has, 'value' => $has ? $all['support_chat'] : null ) ) );`
  ).trim();
}
function restoreSaved(encoded) {
  wpEval(
    `$s = unserialize( base64_decode( '${encoded}' ) );
    $all = get_option( 'blueworx_labs_features', array() ); $all = is_array( $all ) ? $all : array();
    if ( $s['has'] ) { $all['support_chat'] = $s['value']; } else { unset( $all['support_chat'] ); }
    if ( ! $s['option'] && ! $all ) { delete_option( 'blueworx_labs_features' ); } else { update_option( 'blueworx_labs_features', $all ); }`
  );
}
function setChat(value) {
  const php = value === null ? 'null' : "'" + value + "'";
  wpEval(
    `$f = get_option( 'blueworx_labs_features', array() ); $f = is_array( $f ) ? $f : array();
    if ( null === ${php} ) { unset( $f['support_chat'] ); } else { $f['support_chat'] = ${php}; }
    update_option( 'blueworx_labs_features', $f );`
  );
}
// Who sees the chat is its own saved choice. Read before anything else, exactly as stored (or that nothing was),
// and put back exactly afterwards.
const AUDIENCE_OPTION = 'blueworx_support_chat_audience';
let savedAudience = null; // null until read: if setup fails first, cleanup changes nothing.
function readAudience() {
  return wpEval(
    `$v = get_option( '${AUDIENCE_OPTION}', null );
    echo base64_encode( serialize( array( 'has' => null !== $v, 'value' => $v ) ) );`
  ).trim();
}
function restoreAudience(encoded) {
  wpEval(
    `$s = unserialize( base64_decode( '${encoded}' ) );
    if ( $s['has'] ) { update_option( '${AUDIENCE_OPTION}', $s['value'] ); } else { delete_option( '${AUDIENCE_OPTION}' ); }`
  );
}
function setAudience(value) {
  wpEval(
    value === null
      ? `delete_option( '${AUDIENCE_OPTION}' );`
      : `update_option( '${AUDIENCE_OPTION}', '${value}' );`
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
    saved = readSaved();
    savedAudience = readAudience();
    createPageWithBlocks(SLUG, 'Support chat test', blockMarkup('wso/support-chat'));
    createPageWithBlocks(
      ROW_SLUG,
      'Support chat row test',
      '<!-- wp:group {"layout":{"type":"flex","flexWrap":"nowrap"}} --><div class="wp-block-group">' + blockMarkup('wso/support-chat') + '</div><!-- /wp:group -->'
    );
    createPageWithBlocks(
      CONSTRAINED_SLUG,
      'Support chat constrained test',
      '<!-- wp:group {"layout":{"type":"constrained","contentSize":"300px"}} --><div class="wp-block-group">' + blockMarkup('wso/support-chat') + '</div><!-- /wp:group -->'
    );
    setChat(null);
    // The tests below that look at the page as a visitor need the chat shown to everyone.
    setAudience('everyone');
  });

  test.afterAll(() => {
    deletePageBySlug(SLUG);
    deletePageBySlug(ROW_SLUG);
    deletePageBySlug(CONSTRAINED_SLUG);
    if (saved !== null) {
      restoreSaved(saved);
    }
    if (savedAudience !== null) {
      restoreAudience(savedAudience);
    }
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

  test('the chat block adds no stylesheet to the page, so the frame is right as it appears', async ({ page }) => {
    for (const url of ['/', `/${SLUG}/`]) {
      await page.goto(url);
      await expect(page.locator('link[rel="stylesheet"][href*="blocks/support-chat/"]')).toHaveCount(0);
    }
    await page.goto(`/${SLUG}/`);
    await expect(page.locator('iframe.wso-support-chat__frame')).toHaveAttribute('style', /border-radius:\s*12px/);
  });

  test('the chat window stays full width inside a Row or Group', async ({ page }) => {
    await page.setViewportSize({ width: 1200, height: 900 });
    await page.goto(`/${ROW_SLUG}/`);
    const row = page.locator('.wp-block-group.is-layout-flex:has(> .wp-block-wso-support-chat)');
    const frame = page.locator('iframe.wso-support-chat__frame');
    await expect(frame).toHaveCount(1);
    const rowBox = await row.boundingBox();
    const box = await frame.boundingBox();
    expect(Math.round(box.width)).toBe(Math.round(rowBox.width));
  });

  test('the chat window is not held to the text width inside a Group with a narrow text column', async ({ page }) => {
    await page.setViewportSize({ width: 1200, height: 900 });
    await page.goto(`/${CONSTRAINED_SLUG}/`);
    const group = page.locator('.wp-block-group.is-layout-constrained:has(> .wp-block-wso-support-chat)');
    const frame = page.locator('iframe.wso-support-chat__frame');
    await expect(frame).toHaveCount(1);
    const groupBox = await group.boundingBox();
    const box = await frame.boundingBox();
    expect(groupBox.width).toBeGreaterThan(400);
    expect(Math.round(box.width)).toBe(Math.round(groupBox.width));
  });

  test('the tests cannot reach the live chat service', async ({ page }) => {
    await page.goto('about:blank');
    await page.unroute('https://handover.support/**');
    // Out of the browser at the real address this would answer; here the connection must be refused.
    const reached = await page.evaluate(() =>
      fetch('https://handover.support/widget/v1mpQUvwYkpwcGZ8KA1N3mGA.js', { mode: 'no-cors' }).then(() => true, () => false)
    );
    expect(reached).toBe(false);
  });

  test('the chat hosts do not resolve at all in the test browser, so nothing can be served from them', async ({ page }) => {
    await page.unroute('https://handover.support/**');
    await page.unroute('https://wso.handover.support/**');
    for (const url of ['https://handover.support/', 'https://wso.handover.support/?embed=1']) {
      // Not "refused": the name must not resolve to anything, this machine included.
      await expect(page.goto(url)).rejects.toThrow(/ERR_NAME_NOT_RESOLVED/);
    }
  });

  test('putting the setting back restores exactly what was saved, whatever its type', async () => {
    const original = readSaved();
    try {
      wpEval("$f = get_option( 'blueworx_labs_features', array() ); $f = is_array( $f ) ? $f : array(); $f['support_chat'] = 1; update_option( 'blueworx_labs_features', $f );");
      const withInt = readSaved();
      setChat('0');
      restoreSaved(withInt);
      expect(readSaved()).toBe(withInt);
      wpEval("$f = get_option( 'blueworx_labs_features', array() ); unset( $f['support_chat'] ); update_option( 'blueworx_labs_features', $f );");
      const absent = readSaved();
      setChat('1');
      restoreSaved(absent);
      expect(readSaved()).toBe(absent);
    } finally {
      restoreSaved(original);
    }
  });

  test.describe('who sees the chat', () => {
    test.afterEach(() => {
      setAudience('everyone');
      setChat(null);
    });

    test('a site that has never chosen shows the chat to admins only: a visitor gets no chat script', async ({ page }) => {
      setAudience(null);
      await page.goto('/');
      await expect(page.locator('script[src*="handover.support"]')).toHaveCount(0);
    });

    test('with Admins only a signed-in admin gets the chat script and a visitor does not', async ({ page, browser }) => {
      setAudience('admins');
      const visitor = await browser.newPage();
      try {
        await visitor.goto('/');
        await expect(visitor.locator('script[src*="handover.support"]')).toHaveCount(0);
      } finally {
        await visitor.close();
      }
      const { loginAsAdmin } = require('./helpers');
      await loginAsAdmin(page);
      await page.goto('/');
      await expect(page.locator(`script[src^="${WIDGET}"]`)).toHaveCount(1);
    });

    test('with Everyone a visitor gets the chat script', async ({ page }) => {
      setAudience('everyone');
      await page.goto('/');
      await expect(page.locator(`script[src^="${WIDGET}"]`)).toHaveCount(1);
    });

    test('the off switch still hides the chat from an admin, whoever it is set for', async ({ page }) => {
      setAudience('everyone');
      setChat('0');
      const { loginAsAdmin } = require('./helpers');
      await loginAsAdmin(page);
      await page.goto('/');
      await expect(page.locator('script[src*="handover.support"]')).toHaveCount(0);
    });

    test('an unknown saved value is treated as Admins only', async ({ page }) => {
      setAudience('somebody-else');
      await page.goto('/');
      await expect(page.locator('script[src*="handover.support"]')).toHaveCount(0);
    });

    test('the choice is on the BlueWorx Labs screen beside the chat switch, Admins only to start with, and saves', async ({ page }) => {
      setAudience(null);
      // Saving the screen writes every feature switch, not only the chat one. Keep the whole option exactly as it
      // was (or absent) and put it back afterwards, so the other switches go back to their defaults.
      const wholeOption = wpEval(
        `$v = get_option( 'blueworx_labs_features', null );
        echo base64_encode( serialize( array( 'has' => null !== $v, 'value' => $v ) ) );`
      ).trim();
      try {
      const { loginAsAdmin } = require('./helpers');
      await loginAsAdmin(page);
      await page.goto('/wp-admin/admin.php?page=blueworx-wso-enhancements');
      const select = page.getByLabel('Who sees the support chat');
      await expect(select).toHaveValue('admins');
      await select.selectOption('everyone');
      await select.locator('xpath=ancestor::form').getByRole('button', { name: 'Save Changes' }).click();
      await page.waitForURL(/settings-updated/);
      await expect(page.getByLabel('Who sees the support chat')).toHaveValue('everyone');
      expect(wpEval(`echo get_option( '${AUDIENCE_OPTION}' );`).trim()).toBe('everyone');
      // The chat switch next to it is still saved as before.
      await expect(page.getByLabel('Support chat', { exact: true })).toBeChecked();
      } finally {
        wpEval(
          `$s = unserialize( base64_decode( '${wholeOption}' ) );
          if ( $s['has'] ) { update_option( 'blueworx_labs_features', $s['value'] ); } else { delete_option( 'blueworx_labs_features' ); }`
        );
      }
      // Every feature switch is back exactly as it was before the save.
      expect(
        wpEval(
          `$v = get_option( 'blueworx_labs_features', null );
          echo base64_encode( serialize( array( 'has' => null !== $v, 'value' => $v ) ) );`
        ).trim()
      ).toBe(wholeOption);
    });
  });

  test('the block is offered in the editor', async ({ page }) => {
    const { loginAsAdmin } = require('./helpers');
    await loginAsAdmin(page);
    await page.goto('/wp-admin/post-new.php?post_type=page');
    await page.waitForFunction(() => window.wp && wp.blocks && wp.blocks.getBlockType('wso/support-chat'), null, { timeout: 40000 });
  });
});
