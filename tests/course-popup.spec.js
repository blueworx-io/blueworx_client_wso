const { test, expect } = require('@playwright/test');
const { wpEval, createPageWithShortcode, deletePageBySlug, loginAsAdmin } = require('./helpers');

// The end of course popup, and the previews WSO can open before it and the upgrade flow are switched on.
// SureCart and LearnDash are stood in for by tests/fixtures/surecart-stub.php. Payment is not tested here.

const L1 = 'f91439df-659f-4f04-a4fc-13d1a4416d9e';
const L2 = 'fb7747a0-3ae0-4b4a-8af3-737e249078a1';
const LEVEL_0 = 1085, LEVEL_1 = 1802, LEVEL_2 = 2039, INTRODUCTORY = 2271, TOURNAMENT = 4886;
const HOME = '/popup-test/';
const PRICING = '/pricing/referee-pricing/';
const META = '_blueworx_wso_course_popup_';

const json = (value) => `json_decode( ${JSON.stringify(JSON.stringify(value)).replace(/\$/g, '\\$')}, true )`;

// One member who has just finished a course.
function finish(course, { product = null, popup = true, upgrades = true, owns = [], daysAgo = 0, was = '' } = {}) {
  const subscriptions = product ? [{ id: 'sub-1', customer: 'cust-1', status: 'active', product }] : [];
  wpEval(`
    $f = get_option( 'blueworx_labs_features', array() ); $f = is_array( $f ) ? $f : array();
    $f['course_popup'] = ${popup ? "'1'" : "'0'"}; $f['upgrade_flow'] = ${upgrades ? "'1'" : "'0'"};
    update_option( 'blueworx_labs_features', $f );
    update_option( 'wso_test_surecart', ${json({ subscriptions, was })} );
  `);
  wpEval(`
    $u = get_user_by( 'login', 'wsopopup' );
    foreach ( array_keys( BlueWorx_Course_Catalog::COURSES ) as $c ) { delete_user_meta( $u->ID, '${META}' . $c ); }
    foreach ( array( 1085, 1802, 2039, 3282, 2271, 4886 ) as $c ) { delete_user_meta( $u->ID, 'course_completed_' . $c ); delete_user_meta( $u->ID, 'course_' . $c . '_access_from' ); }
    foreach ( ${json(owns)} as $c ) { update_user_meta( $u->ID, 'course_' . $c . '_access_from', time() ); }
    update_user_meta( $u->ID, 'course_completed_${course}', time() );
    do_action( 'learndash_course_completed', array( 'user' => $u, 'course' => (object) array( 'ID' => ${course} ), 'progress' => array() ) );
    $m = get_user_meta( $u->ID, '${META}${course}', true );
    if ( $m && ${daysAgo} ) { $m['at'] -= ${daysAgo} * DAY_IN_SECONDS; update_user_meta( $u->ID, '${META}${course}', $m ); }
  `);
}

const pending = () => wpEval(`echo strpos( implode( ' ', array_keys( get_user_meta( get_user_by( 'login', 'wsopopup' )->ID ) ) ), '${META}' ) !== false ? 'yes' : 'no';`);

async function signIn(page, baseURL) {
  const [name, value] = JSON.parse(wpEval(`
    $u = get_user_by( 'login', 'wsopopup' );
    echo wp_json_encode( array( LOGGED_IN_COOKIE, wp_generate_auth_cookie( $u->ID, time() + 3600, 'logged_in' ) ) );
  `));
  await page.context().addCookies([{ name, value: encodeURIComponent(value), url: baseURL }]);
}

const popup = (page) => page.locator('dialog.wso-popup');

test.describe('End of course popup', () => {
  let features;

  test.beforeAll(() => {
    features = wpEval("echo wp_json_encode( get_option( 'blueworx_labs_features', null ) );");
    wpEval(`
      require_once ABSPATH . 'wp-admin/includes/user.php';
      $u = get_user_by( 'login', 'wsopopup' ); if ( $u ) { wp_delete_user( $u->ID ); }
      $id = wp_insert_user( array( 'user_login' => 'wsopopup', 'user_pass' => wp_generate_password(), 'user_email' => 'popup@example.test' ) );
      update_user_meta( $id, 'wso_test_customer', 'cust-1' );
    `);
    for (const slug of ['popup-test', 'pricing/referee-pricing', 'pricing']) deletePageBySlug(slug);
    createPageWithShortcode('popup-test', 'Popup test', '<p>My courses</p>');
    const pricing = createPageWithShortcode('pricing', 'Pricing', 'Pricing');
    const referee = createPageWithShortcode('referee-pricing', 'Referee Pricing', '<p>The ordinary price list</p>');
    wpEval(`wp_update_post( array( 'ID' => ${referee}, 'post_parent' => ${pricing} ) );`);
  });

  test.afterAll(() => {
    for (const slug of ['popup-test', 'pricing/referee-pricing', 'pricing']) deletePageBySlug(slug);
    wpEval(`
      require_once ABSPATH . 'wp-admin/includes/user.php';
      wp_delete_user( get_user_by( 'login', 'wsopopup' )->ID );
      delete_option( 'wso_test_surecart' );
      $f = json_decode( ${JSON.stringify(features)}, true );
      if ( null === $f ) { delete_option( 'blueworx_labs_features' ); } else { update_option( 'blueworx_labs_features', $f ); }
    `);
  });

  test('a member who finishes Level 1 is offered Level 2, once', async ({ page, baseURL }) => {
    finish(LEVEL_1, { product: L1 });
    await signIn(page, baseURL);
    const seen = page.waitForResponse((r) => r.url().includes('admin-ajax.php') && r.request().method() === 'POST');
    await page.goto(HOME);
    await expect(popup(page)).toBeVisible();
    await expect(page.getByRole('dialog', { name: 'You’ve completed Level 1 – Club' })).toBeVisible();
    await expect(page.locator('#wso-popup-title')).toBeFocused();
    await expect(popup(page).getByRole('link', { name: 'Download certificate' })).toHaveAttribute('href', /certificate-1802/);
    await expect(popup(page).locator('.wso-popup__label')).toHaveText('Level 2 · Unlocked');
    await expect(popup(page).locator('.wso-popup__price')).toHaveText('$20 / year');
    await expect(popup(page)).toContainText('pro-rata credit for your unused time');
    await expect(popup(page).getByRole('link', { name: 'Upgrade to Level 2' })).toHaveAttribute('href', /portal\/subscription\/.*action=confirm.*price-of-fb7747a0/);
    expect((await seen).ok()).toBe(true);

    await popup(page).getByRole('button', { name: 'Maybe later' }).click();
    await expect(popup(page)).toBeHidden();
    expect(pending()).toBe('no');
    await page.goto(HOME);
    await expect(popup(page)).toHaveCount(0);
  });

  test('it closes from the cross, the Escape key and the dimmed page', async ({ page, baseURL }) => {
    await signIn(page, baseURL);
    for (const close of [
      () => popup(page).getByRole('button', { name: 'Close' }).click(),
      () => page.keyboard.press('Escape'),
      () => page.mouse.click(5, 5),
    ]) {
      finish(LEVEL_1, { product: L1 });
      await page.goto(HOME);
      await expect(popup(page)).toBeVisible();
      await close();
      await expect(popup(page)).toBeHidden();
    }
  });

  test('two courses finished together are both kept, and shown one at a time', async ({ page, baseURL }) => {
    finish(INTRODUCTORY);
    wpEval(`
      $u = get_user_by( 'login', 'wsopopup' );
      update_user_meta( $u->ID, 'course_completed_${LEVEL_0}', time() );
      do_action( 'learndash_course_completed', array( 'user' => $u, 'course' => (object) array( 'ID' => ${LEVEL_0} ), 'progress' => array() ) );
    `);
    await signIn(page, baseURL);
    // Finished in the same second, so either may come first.
    const shown = [];
    for (let i = 0; i < 2; i++) {
      const seen = page.waitForResponse((r) => r.url().includes('admin-ajax.php') && (r.request().postData() || '').includes('blueworx_course_popup_seen'));
      await page.goto(HOME);
      shown.push(await popup(page).getByRole('link', { name: /^Get / }).textContent());
      await seen;
    }
    expect(shown.sort()).toEqual(['Get Level 1', 'Get Tournament Level']);
    expect(pending()).toBe('no');
  });

  test('a price on sale shows the old price struck through', async ({ page, baseURL }) => {
    finish(LEVEL_1, { product: L1, was: '$28' });
    await signIn(page, baseURL);
    await page.goto(HOME);
    await expect(popup(page).locator('.wso-popup__label')).toHaveText('Level 2 · Offer price');
    await expect(popup(page).locator('del')).toContainText('$28 / year');
    await expect(popup(page).locator('strong')).toHaveText('$20 / year');
  });

  test('finishing Level 0 offers Level 1 at the country’s own price', async ({ page, baseURL }) => {
    finish(LEVEL_0, { upgrades: false });
    await signIn(page, baseURL);
    await page.setExtraHTTPHeaders({ 'X-Forwarded-Country': 'Kenya' });
    await page.goto(HOME);
    await expect(popup(page).locator('.wso-popup__price')).toHaveText('$6 / year');
    const href = await popup(page).getByRole('link', { name: 'Get Level 1' }).getAttribute('href');
    expect(href).toContain('/customer-dashboard/checkout/?line_items%5B0%5D%5Bprice_id%5D=price-of-8c23ac08');
    expect(href).toContain('line_items%5B0%5D%5Bquantity%5D=1');
    await expect(popup(page)).not.toContainText('swaps your');
  });

  test('finishing the introductory certificate offers the tournament one', async ({ page, baseURL }) => {
    finish(INTRODUCTORY);
    await signIn(page, baseURL);
    await page.goto(HOME);
    await expect(popup(page).locator('.wso-popup__price')).toHaveText('$15');
    await expect(popup(page).getByRole('link', { name: 'Get Tournament Level' })).toHaveAttribute('href', /price-of-b050c47d/);
  });

  test.describe('nothing is shown', () => {
    const none = async (page) => {
      await page.goto(HOME);
      await expect(page.getByText('My courses')).toBeVisible();
      await expect(popup(page)).toHaveCount(0);
    };

    test('while it is switched off, or when a next level cannot be bought', async ({ page, baseURL }) => {
      await signIn(page, baseURL);
      finish(LEVEL_1, { product: L1, popup: false });
      await none(page);
      finish(LEVEL_1, { product: L1, upgrades: false });
      await none(page);
      finish(LEVEL_1);
      await none(page);
    });

    test('when they already have the next course, or finished long ago', async ({ page, baseURL }) => {
      await signIn(page, baseURL);
      finish(LEVEL_0, { owns: [LEVEL_1] });
      await none(page);
      finish(INTRODUCTORY, { owns: [TOURNAMENT] });
      await none(page);
      finish(TOURNAMENT);
      await none(page);
      finish(LEVEL_1, { product: L2 });
      await none(page);
      finish(LEVEL_1, { product: L1, owns: [LEVEL_2] });
      await none(page);
      finish(LEVEL_1, { product: L1, daysAgo: 8 });
      await none(page);
      expect(pending()).toBe('no');
    });

    test('when the shop does not answer, until it is asked again an hour later', async ({ page, baseURL }) => {
      await signIn(page, baseURL);
      finish(LEVEL_1, { product: L1 });
      wpEval("update_option( 'wso_test_surecart', array_merge( get_option( 'wso_test_surecart' ), array( 'error' => true ) ) );");
      await none(page);
      wpEval("update_option( 'wso_test_surecart', array_merge( get_option( 'wso_test_surecart' ), array( 'error' => false ) ) );");
      await none(page);
      wpEval(`delete_user_meta( get_user_by( 'login', 'wsopopup' )->ID, '_blueworx_wso_popup_wait_${LEVEL_1}' );`);
      await page.goto(HOME);
      await expect(popup(page)).toBeVisible();
    });

    test('when the course has been reset since', async ({ page, baseURL }) => {
      await signIn(page, baseURL);
      finish(LEVEL_0);
      wpEval(`delete_user_meta( get_user_by( 'login', 'wsopopup' )->ID, 'course_completed_${LEVEL_0}' );`);
      await none(page);
      expect(pending()).toBe('no');
    });

    test('to a visitor', async ({ page }) => {
      finish(LEVEL_1, { product: L1 });
      await none(page);
      expect(pending()).toBe('yes');
    });
  });

  test('on a phone it sits at the bottom of the screen', async ({ page, baseURL }) => {
    await page.setViewportSize({ width: 375, height: 812 });
    finish(LEVEL_1, { product: L1 });
    await signIn(page, baseURL);
    await page.goto(HOME);
    const box = await popup(page).boundingBox();
    expect(box.x).toBe(16);
    expect(Math.round(box.y + box.height)).toBe(812);
    const button = await popup(page).locator('.wso-popup__button').boundingBox();
    expect(Math.round(button.width)).toBe(Math.round(box.width) - 48);
  });

  test.describe('previews', () => {
    const key = () => wpEval("echo substr( wp_hash( 'wso-upgrade-preview' ), 0, 20 );");
    const STEPS = { choose: 'Choose your level', banner: 'Level 2 is ready', review: 'Order summary', done: 'Level 2' };

    test.beforeEach(() => finish(LEVEL_1, { popup: false, upgrades: false }));

    test('nobody sees one without the key', async ({ page }) => {
      for (const extra of ['', '&key=wrong', '&key[]=x']) {
        await page.goto(`${PRICING}?wso-preview=choose${extra}`);
        await expect(page.getByText('The ordinary price list')).toBeVisible();
        await expect(page.locator('.wso-upgrade, .wso-upgrade-bar')).toHaveCount(0);
      }
    });

    test('with the link, a visitor can walk through every step while it is all switched off', async ({ page }) => {
      const answer = await page.goto(`${PRICING}?wso-preview=choose&tier=2&key=${key()}`);
      expect(answer.headers()['cache-control']).toContain('no-cache');
      await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', /noindex/);
      await expect(page.getByRole('heading', { name: 'Choose your level' })).toBeVisible();
      await expect(page.getByText('The ordinary price list')).toHaveCount(0);
      await expect(page.locator('.wso-upgrade__card[data-level="2"]')).toContainText('$20');
      await page.locator('.wso-upgrade__card[data-level="2"]').getByRole('link', { name: 'Upgrade to Level 2' }).click();
      await expect(page.locator('.wso-upgrade__button--primary')).toHaveText('Pay and upgrade');
      // $20 less 8 of Level 1's 12 months at $12.
      await expect(page.locator('.wso-upgrade-frame')).toContainText('$12');
      await page.getByRole('link', { name: 'Pay and upgrade' }).click();
      await expect(page).toHaveURL(/wso-preview=done/);
      await expect(page.locator('.wso-upgrade-frame')).toContainText('Level 2');
      await page.getByRole('link', { name: '2. Subscriptions' }).click();
      await expect(page.locator('.wso-upgrade-frame').getByRole('link', { name: 'Upgrade to Level 2' })).toHaveAttribute('href', /wso-preview=review/);
      await page.getByRole('link', { name: 'Tier 1 prices' }).click();
      await expect(page.locator('.wso-upgrade-frame')).toContainText('Level 2');
      const outside = await page.locator('.wso-upgrade-frame a, .wso-upgrade-bar a').evaluateAll((all) => all.map((a) => a.href).filter((h) => !h.includes('wso-preview=')));
      expect(outside).toEqual([]);
    });

    test('the popup can be seen with and without a discount', async ({ page }) => {
      await page.goto(`${PRICING}?wso-preview=popup&tier=2&key=${key()}`);
      await expect(popup(page)).toBeVisible();
      await expect(popup(page).locator('.wso-popup__price')).toHaveText('$20 / year');
      await page.goto(`${PRICING}?wso-preview=popup-offer&tier=2&key=${key()}`);
      await expect(popup(page).locator('del')).toContainText('$20 / year');
      await expect(popup(page).locator('strong')).toHaveText('$16 / year');
    });

    test('staff get the link to share; the people they send it to do not', async ({ page }) => {
      await loginAsAdmin(page);
      await page.goto(`${PRICING}?wso-preview=choose`);
      await expect(page.locator('.wso-upgrade-bar code')).toContainText(key());
      await page.context().clearCookies();
      await page.goto(`${PRICING}?wso-preview=choose&key=${key()}`);
      await expect(page.locator('.wso-upgrade-bar')).toBeVisible();
      await expect(page.locator('.wso-upgrade-bar code')).toHaveCount(0);
    });
  });
});
