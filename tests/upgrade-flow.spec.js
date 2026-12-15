const { test, expect } = require('@playwright/test');
const { wpEval, createPageWithShortcode, deletePageBySlug } = require('./helpers');

// The upgrade flow: a member who has finished their level moves to the next one from the Referee
// Pricing page or the Subscription screen. SureCart and LearnDash are not in the test site, so
// tests/fixtures/surecart-stub.php stands in for the calls the plugin makes to them.
//
// Payment itself stays in SureCart and is not tested here.

const L0 = '58b36ce2-b364-41f8-9e87-49b754376d36';
const L1 = 'f91439df-659f-4f04-a4fc-13d1a4416d9e';
const L2 = 'fb7747a0-3ae0-4b4a-8af3-737e249078a1';
const L3 = 'a01e734e-a9e2-413c-a6b3-50ba8969f36a';
const L4 = '425bbceb-aa96-4db5-b726-cd0fdda70f68';
const COURSE = { 1: 1802, 2: 2039, 3: 3282 };

const PRICING = '/pricing/referee-pricing/';
const SUBSCRIPTION = '/portal/subscription/';
const ORDERS = '/portal/orders/';

const json = (value) => `json_decode( ${JSON.stringify(JSON.stringify(value)).replace(/\$/g, '\\$')}, true )`;

// One member with the given subscription, finished courses and approval; the switch on unless told otherwise.
function setUp({ product = L1, finished = [], approved = false, on = true, error = false, shop = {}, extra = [], ...row } = {}) {
  const subscriptions = product ? [{ id: 'sub-1', customer: 'cust-1', status: 'active', product, ...row }] : [];
  subscriptions.push({ id: 'sub-other', customer: 'cust-2', status: 'active', product: L1 }, ...extra);
  wpEval(`
    $u = get_user_by( 'login', 'wsoreferee' );
    foreach ( ${json(Object.values(COURSE))} as $c ) { delete_user_meta( $u->ID, 'course_completed_' . $c ); delete_user_meta( $u->ID, 'course_' . $c . '_access_from' ); }
    foreach ( ${json(finished)} as $c ) { update_user_meta( $u->ID, 'course_completed_' . $c, 1780000000 ); }
    update_user_meta( $u->ID, 'level_4_approved', ${approved ? 1 : 0} );
    delete_user_meta( $u->ID, '_blueworx_wso_upgrade' );
    update_option( 'wso_test_surecart', ${json({ subscriptions, error, ...shop })} );
    $f = get_option( 'blueworx_labs_features', array() ); $f = is_array( $f ) ? $f : array();
    $f['upgrade_flow'] = ${on ? "'1'" : "'0'"};
    update_option( 'blueworx_labs_features', $f );
  `);
}

async function signIn(page, baseURL) {
  const [name, value] = JSON.parse(wpEval(`
    $u = get_user_by( 'login', 'wsoreferee' );
    echo wp_json_encode( array( LOGGED_IN_COOKIE, wp_generate_auth_cookie( $u->ID, time() + 3600, 'logged_in' ) ) );
  `));
  await page.context().addCookies([{ name, value: encodeURIComponent(value), url: baseURL }]);
}

const card = (page, level) => page.locator(`.wso-upgrade__card[data-level="${level}"]`);

test.describe('Upgrade flow', () => {
  let features;

  test.beforeAll(() => {
    features = wpEval("echo wp_json_encode( get_option( 'blueworx_labs_features', null ) );");
    wpEval(`
      require_once ABSPATH . 'wp-admin/includes/user.php';
      $u = get_user_by( 'login', 'wsoreferee' );
      if ( $u ) { wp_delete_user( $u->ID ); }
      $id = wp_insert_user( array( 'user_login' => 'wsoreferee', 'user_pass' => wp_generate_password(), 'user_email' => 'referee@example.test' ) );
      update_user_meta( $id, 'wso_test_customer', 'cust-1' );
    `);
    for (const slug of ['portal/subscription', 'portal/orders', 'portal', 'pricing/referee-pricing', 'pricing']) {
      deletePageBySlug(slug);
    }
    const pricing = createPageWithShortcode('pricing', 'Pricing', 'Pricing');
    const referee = createPageWithShortcode('referee-pricing', 'Referee Pricing', '<p>The ordinary price list</p>');
    const portal = createPageWithShortcode('portal', 'Portal', 'Portal');
    const subscription = createPageWithShortcode('subscription', 'Subscription', '[wso_test_dashboard]');
    const orders = createPageWithShortcode('orders', 'Orders', '[wso_test_dashboard list="sc-orders-list"]');
    wpEval(`
      wp_update_post( array( 'ID' => ${referee}, 'post_parent' => ${pricing} ) );
      wp_update_post( array( 'ID' => ${subscription}, 'post_parent' => ${portal} ) );
      wp_update_post( array( 'ID' => ${orders}, 'post_parent' => ${portal} ) );
    `);
  });

  test.afterAll(() => {
    for (const slug of ['portal/subscription', 'portal/orders', 'portal', 'pricing/referee-pricing', 'pricing']) {
      deletePageBySlug(slug);
    }
    wpEval(`
      require_once ABSPATH . 'wp-admin/includes/user.php';
      wp_delete_user( get_user_by( 'login', 'wsoreferee' )->ID );
      delete_option( 'wso_test_surecart' );
      $f = json_decode( ${JSON.stringify(features)}, true );
      if ( null === $f ) { delete_option( 'blueworx_labs_features' ); } else { update_option( 'blueworx_labs_features', $f ); }
    `);
  });

  test('it is off until someone switches it on', () => {
    expect(wpEval(`
      $f = get_option( 'blueworx_labs_features', null );
      delete_option( 'blueworx_labs_features' );
      echo BlueWorx_Feature_Registry::enabled( 'upgrade_flow' ) ? 'on' : 'off';
      if ( null !== $f ) { update_option( 'blueworx_labs_features', $f ); }
    `)).toBe('off');
  });

  test.describe('who sees the ordinary price list', () => {
    const ordinary = async (page) => {
      await page.goto(PRICING);
      await expect(page.getByText('The ordinary price list')).toBeVisible();
      await expect(page.locator('.wso-upgrade')).toHaveCount(0);
    };

    test('a visitor who is not signed in', async ({ page }) => {
      setUp({ finished: [COURSE[1]] });
      await ordinary(page);
    });

    test('everyone, while the switch is off', async ({ page, baseURL }) => {
      setUp({ finished: [COURSE[1]], on: false });
      await signIn(page, baseURL);
      await ordinary(page);
      await page.goto(SUBSCRIPTION);
      await expect(page.locator('.wso-upgrade')).toHaveCount(0);
    });

    test('a member with no subscription, or only Level 0', async ({ page, baseURL }) => {
      await signIn(page, baseURL);
      setUp({ product: null });
      await ordinary(page);
      setUp({ product: L0 });
      await ordinary(page);
    });

    test('a member when the shop does not answer', async ({ page, baseURL }) => {
      await signIn(page, baseURL);
      setUp({ finished: [COURSE[1]], error: true });
      await ordinary(page);
      setUp({ finished: [COURSE[1]], shop: { no_prices: true } });
      await ordinary(page);
    });

    test('everyone, when the shop is set to swap plans at renewal instead of straight away', async ({ page, baseURL }) => {
      setUp({ finished: [COURSE[1]], shop: { upgrades: 'pending' } });
      await signIn(page, baseURL);
      await ordinary(page);
    });
  });

  test.describe('choose your level', () => {
    test('a member who finished Level 1 is offered Level 2 at their own country’s price', async ({ page, baseURL }) => {
      setUp({ finished: [COURSE[1]] });
      await signIn(page, baseURL);
      await page.goto(PRICING);

      await expect(page.getByRole('heading', { level: 1, name: 'Choose your level' })).toBeVisible();
      await expect(page.getByText('The ordinary price list')).toHaveCount(0);
      await expect(page.locator('.wso-upgrade__plan')).toContainText('Your plan: Level 1 – Club');
      await expect(page.locator('.wso-upgrade__plan')).toContainText('renews 12 Mar 2027');
      await expect(page.locator('.wso-upgrade__plan')).toContainText('Level 2 is now unlocked');

      await expect(card(page, 1)).toContainText('Your plan');
      await expect(card(page, 1)).toContainText('$12');
      await expect(card(page, 2)).toContainText('Unlocked: you completed Level 1');
      await expect(card(page, 2)).toContainText('$20');
      await expect(card(page, 3)).toContainText('Complete Level 2 to unlock');
      await expect(card(page, 3)).toContainText('$40');
      await expect(card(page, '4/5')).toContainText('Complete Level 3 to unlock');
      await expect(card(page, '4/5')).toContainText('$80');

      const links = page.getByRole('link', { name: /^Upgrade to/ });
      await expect(links).toHaveCount(1);
      const url = new URL(await links.getAttribute('href'), baseURL);
      expect(url.pathname).toBe(SUBSCRIPTION);
      expect(Object.fromEntries(url.searchParams)).toMatchObject({
        action: 'confirm', model: 'subscription', id: 'sub-1', price_id: `price-of-${L2}`,
      });
      expect(url.searchParams.get('nonce')).toMatch(/^[0-9a-f]{10}$/);
    });

    test('a member still on their course is not offered the next level', async ({ page, baseURL }) => {
      setUp();
      await signIn(page, baseURL);
      await page.goto(PRICING);
      await expect(card(page, 2)).toContainText('Complete Level 1 to unlock');
      await expect(page.locator('.wso-upgrade__plan')).not.toContainText('unlocked');
      await expect(page.getByRole('link', { name: /^Upgrade to/ })).toHaveCount(0);
    });

    test('Level 4/5 also needs WSO’s approval', async ({ page, baseURL }) => {
      await signIn(page, baseURL);
      setUp({ product: L3, finished: [COURSE[1], COURSE[2], COURSE[3]] });
      await page.goto(PRICING);
      await expect(card(page, '4/5')).toContainText('Waiting for WSO approval');
      await expect(page.getByRole('link', { name: /^Upgrade to/ })).toHaveCount(0);
      await expect(card(page, 1)).toContainText('Completed');
      await expect(card(page, 2)).toContainText('Completed');

      setUp({ product: L3, finished: [COURSE[3]], approved: true });
      await page.goto(PRICING);
      await expect(page.getByRole('link', { name: 'Upgrade to Level 4/5' })).toHaveAttribute('href', new RegExp(`price_id=price-of-${L4}`));
    });

    test('a subscription that is ending or unpaid cannot be upgraded', async ({ page, baseURL }) => {
      await signIn(page, baseURL);
      for (const row of [{ cancelling: true }, { status: 'past_due' }]) {
        setUp({ finished: [COURSE[1]], ...row });
        await page.goto(PRICING);
        await expect(card(page, 2)).toContainText('Unlocked');
        await expect(page.getByRole('link', { name: /^Upgrade to/ })).toHaveCount(0);
        await expect(card(page, 2)).toContainText('Your Level 1 subscription needs attention first');
        await page.goto(SUBSCRIPTION);
        await expect(page.locator('.wso-upgrade')).toHaveCount(0);
      }
      // A second subscription to the same level that is in order can be upgraded.
      setUp({ finished: [COURSE[1]], cancelling: true, extra: [{ id: 'sub-2', customer: 'cust-1', status: 'active', product: L1 }] });
      await page.goto(PRICING);
      await expect(page.getByRole('link', { name: 'Upgrade to Level 2' })).toHaveAttribute('href', /id=sub-2/);

      setUp({ cancelling: true });
      await page.goto(PRICING);
      await expect(page.locator('.wso-upgrade__plan')).toContainText('ends 12 Mar 2027');
    });
  });

  test.describe('subscription screen', () => {
    test('shows a banner for the level that is unlocked', async ({ page, baseURL }) => {
      setUp({ finished: [COURSE[1]] });
      await signIn(page, baseURL);
      await page.goto(SUBSCRIPTION);
      const banner = page.locator('.wso-upgrade--banner');
      await expect(banner).toContainText('Level 2 is unlocked');
      await expect(banner).toContainText('Upgrade to Level 2 – Tournament');
      await expect(banner.getByRole('link', { name: 'Upgrade to Level 2' })).toHaveAttribute('href', /action=confirm/);
      await expect(banner.getByRole('link', { name: 'Compare all levels' })).toHaveAttribute('href', /\/pricing\/referee-pricing\/$/);
      await expect(page.locator('sc-subscriptions-list')).toBeVisible();

      await page.goto(ORDERS);
      await expect(page.locator('sc-orders-list')).toBeVisible();
      await expect(page.locator('.wso-upgrade')).toHaveCount(0);
    });

    test('shows no banner until the course is finished', async ({ page, baseURL }) => {
      setUp();
      await signIn(page, baseURL);
      await page.goto(SUBSCRIPTION);
      await expect(page.locator('sc-subscriptions-list')).toBeVisible();
      await expect(page.locator('.wso-upgrade')).toHaveCount(0);
    });
  });

  test.describe('review and done', () => {
    test('the review screen explains the swap beside the shop’s own payment summary', async ({ page, baseURL }) => {
      setUp({ finished: [COURSE[1]] });
      await signIn(page, baseURL);
      await page.goto(PRICING);
      await page.getByRole('link', { name: 'Upgrade to Level 2' }).click();

      const review = page.locator('.wso-upgrade--review');
      await expect(review.getByRole('heading', { name: 'Review your upgrade' })).toBeVisible();
      await expect(review.locator('[aria-current="step"]')).toContainText('Review and pay');
      await expect(review.locator('.wso-upgrade__from')).toContainText('Level 1 – Club');
      await expect(review.locator('.wso-upgrade__to')).toContainText('Level 2 – Tournament');
      await expect(review).toContainText('you keep your completed courses');
      await expect(review.locator('.wso-upgrade__pay sc-upcoming-invoice')).toBeVisible();
    });

    test('a locked level or someone else’s subscription gets the shop’s plain screen', async ({ page, baseURL }) => {
      setUp({ finished: [COURSE[1]] });
      await signIn(page, baseURL);
      for (const query of [`id=sub-1&price_id=price-of-${L3}`, `id=sub-other&price_id=price-of-${L2}`]) {
        await page.goto(`${SUBSCRIPTION}?action=confirm&model=subscription&${query}`);
        await expect(page.locator('sc-upcoming-invoice')).toBeVisible();
        await expect(page.locator('.wso-upgrade')).toHaveCount(0);
      }
    });

    test('after paying, the member is told once that they are on the new level', async ({ page, baseURL }) => {
      setUp({ finished: [COURSE[1]] });
      await signIn(page, baseURL);
      await page.goto(PRICING);
      await page.getByRole('link', { name: 'Upgrade to Level 2' }).click();
      await expect(page.locator('.wso-upgrade--review')).toBeVisible();

      // They come back without paying: no message, the offer is still there.
      await page.goto(SUBSCRIPTION);
      await expect(page.locator('.wso-upgrade--done')).toHaveCount(0);
      await expect(page.locator('.wso-upgrade--banner')).toBeVisible();

      wpEval(`
        $o = get_option( 'wso_test_surecart' );
        $o['subscriptions'][0]['product'] = '${L2}';
        $o['subscriptions'][0]['ends'] = '2027-12-11T09:00:00+00:00';
        $o['subscriptions'][0]['paid'] = '$14.50';
        update_option( 'wso_test_surecart', $o );
      `);
      await page.goto(SUBSCRIPTION);
      const done = page.locator('.wso-upgrade--done');
      await expect(done.getByRole('heading', { name: 'You’re on Level 2' })).toBeVisible();
      await expect(done).toContainText('Level 2 – Tournament is open in My courses');
      await expect(done).toContainText('11 Dec 2027 at $20 / year');
      await expect(done).toContainText('$14.50');
      await expect(done.getByRole('link', { name: 'Start Level 2' })).toHaveAttribute('href', /\/portal\/my-courses\/$/);
      await expect(done.getByRole('link', { name: 'View subscription' })).toHaveAttribute('href', /action=edit.*id=sub-1/);

      await page.reload();
      await expect(page.locator('sc-subscriptions-list')).toBeVisible();
      await expect(page.locator('.wso-upgrade--done')).toHaveCount(0);
    });
  });

  test.describe('the done message', () => {
    // What the Subscription screen shows, drawn twice as a page with an SEO plugin would.
    const done = (row) => {
      setUp({ product: L2, finished: [COURSE[1]], ...row });
      return JSON.parse(wpEval(`
        $u = get_user_by( 'login', 'wsoreferee' );
        wp_set_current_user( $u->ID );
        update_user_meta( $u->ID, '_blueworx_wso_upgrade', array( 'id' => 'sub-1', 'level' => 2, 'at' => time() ) );
        $draw = function () { return apply_filters( 'surecart/dashboard/block/before', '', array(), '<sc-subscriptions-list>' ); };
        echo wp_json_encode( array( $draw(), $draw() ) );
      `));
    };

    test('is still there when the page is drawn twice in one visit', () => {
      const [first, second] = done({ paid: '$14.50' });
      expect(first).toContain('Upgrade complete');
      expect(first).toContain('emailed your receipt');
      expect(second).toBe(first);
    });

    test('says nothing about money when nothing has been paid', () => {
      const [html] = done();
      expect(html).toContain('Upgrade complete');
      expect(html).not.toContain('Paid today');
      expect(html).not.toContain('receipt');
    });

    test('waits while the payment has failed', () => {
      const [html] = done({ status: 'past_due', paid: '$14.50' });
      expect(html).not.toContain('Upgrade complete');
    });
  });

  test.describe('courses after the swap', () => {
    // SureCart takes the old level's course away when the product changes, then fires this action.
    const swap = (from, to, course = COURSE[1]) => JSON.parse(wpEval(`
      $u = get_user_by( 'login', 'wsoreferee' );
      $purchase = new class( $u ) {
        public $id = 'purchase-1'; public $live_mode = true; public $revoked = false; public $u;
        public function __construct( $u ) { $this->u = $u; }
        public function getWPUser() { return $this->u; }
      };
      $request = (object) array( 'data' => (object) array(
        'object' => (object) array( 'product' => '${to}' ), 'previous_attributes' => (object) array( 'product' => '${from}' ) ) );
      do_action( 'surecart/purchase_updated', $purchase, $request );
      echo wp_json_encode( sfwd_lms_has_access( ${course}, $u->ID ) );
    `));

    test('a finished course is kept', () => {
      setUp({ product: L2, finished: [COURSE[1]] });
      expect(swap(L1, L2)).toBe(true);
    });

    test('an unfinished course, a step down, or the switch off gives nothing back', () => {
      setUp({ product: L2 });
      expect(swap(L1, L2)).toBe(false);
      setUp({ product: L1, finished: [COURSE[1], COURSE[2]] });
      expect(swap(L2, L1, COURSE[2])).toBe(false);
      setUp({ product: L2, finished: [COURSE[1]], on: false });
      expect(swap(L1, L2)).toBe(false);
    });
  });

  test.describe('layout', () => {
    test('four cards in a row on a desktop, one column on a phone, nothing runs off the side', async ({ page, baseURL }) => {
      setUp({ finished: [COURSE[1]] });
      await signIn(page, baseURL);
      const boxes = async () => Promise.all(['1', '2', '3', '4/5'].map((level) => card(page, level).boundingBox()));
      const overflow = () => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

      await page.setViewportSize({ width: 1440, height: 1000 });
      await page.goto(PRICING);
      const desktop = await boxes();
      expect(new Set(desktop.map((b) => Math.round(b.y))).size).toBe(1);
      for (const box of desktop) expect(Math.abs(box.width - 282)).toBeLessThanOrEqual(2);
      const band = await page.locator('.wso-upgrade--choose').boundingBox();
      expect(Math.abs(band.x)).toBeLessThanOrEqual(1);
      for (const blue of ['.wso-upgrade .wso-eyebrow', '.wso-upgrade__plan a']) {
        await expect(page.locator(blue)).toHaveCSS('color', 'rgb(35, 170, 255)');
      }

      for (const width of [768, 375]) {
        await page.setViewportSize({ width, height: 900 });
        for (const url of [PRICING, SUBSCRIPTION]) {
          await page.goto(url);
          await expect(page.locator('.wso-upgrade').first()).toBeVisible();
          expect(await overflow()).toBeLessThanOrEqual(0);
        }
      }
      await page.goto(PRICING);
      expect(new Set((await boxes()).map((b) => Math.round(b.x))).size).toBe(1);
    });
  });
});
