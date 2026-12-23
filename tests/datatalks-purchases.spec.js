const { test, expect } = require('@playwright/test');
const { loginAsAdmin, wpEval } = require('./helpers');

// Course purchases to DataTalks. SureCart is not in the harness, so these specs
// stand in for its customer lookup and fire the actions SureCart fires. DataTalks
// is never called: the web request is caught inside WordPress and recorded instead.

const OPTION = 'blueworx_datatalks_sync_settings';
const SCREEN = '/wp-admin/admin.php?page=blueworx-datatalks-sync';

// Country price tier 2 products, as SureCart knows them.
const LEVEL_0 = '58b36ce2-b364-41f8-9e87-49b754376d36';
const LEVEL_1 = 'f91439df-659f-4f04-a4fc-13d1a4416d9e';
const LEVEL_1_TIER_1 = 'b9cc3deb-b32f-46f8-b896-fc19a9acbc3b';
const LEVEL_2 = 'fb7747a0-3ae0-4b4a-8af3-737e249078a1';
const TOURNAMENT = 'b050c47d-9577-4a46-b4c8-37c2dc2122cc';
const INTRODUCTORY = '5591f146-bad0-4b4d-b281-a0a3d61671fc';

// Bought a minute ago, in the two ways SureCart writes a date, and as DataTalks is sent it.
const BOUGHT_AT = Math.floor(Date.now() / 1000) - 60;
const BOUGHT_ISO = new Date(BOUGHT_AT * 1000).toISOString().replace('.000Z', '+00:00');
const BOUGHT_SENT = BOUGHT_ISO.slice(0, 19).replace('T', ' ');

const STUBS = `
  eval( 'namespace SureCart\\\\Models;
    class Customer {
      public static function find( $id ) {
        if ( isset( $GLOBALS["customers"][ $id ] ) ) { return (object) $GLOBALS["customers"][ $id ]; }
        return new \\\\WP_Error( "not_found", "No customer" );
      }
    }' );
  $GLOBALS['customers'] = array( 'cust-1' => array( 'email' => 'buyer@example.test', 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'name' => 'Ada Lovelace' ) );
  function wso_purchase( array $values = array() ) {
    return (object) array_merge( array(
      'id' => 'purchase-1', 'live_mode' => true, 'revoked' => false, 'product_id' => '${LEVEL_1}',
      'customer_id' => 'cust-1', 'customer' => 'cust-1', 'created_at' => ${BOUGHT_AT},
    ), $values );
  }
  function wso_swap( $purchase, $from, $to ) {
    do_action( 'surecart/purchase_updated', $purchase, (object) array( 'data' => (object) array(
      'object' => (object) array( 'product' => $to ), 'previous_attributes' => (object) array( 'product' => $from ),
    ) ) );
  }
  $sent = array();
  $code = 200;
  add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( &$sent, &$code ) {
    $sent[] = array( 'url' => $url, 'body' => json_decode( $args['body'], true ) );
    return array( 'headers' => array(), 'body' => 'ok', 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
  }, 10, 3 );
  // Runs what was queued, as WordPress Cron would.
  // A job that schedules a retry leaves the retry waiting for the next run.
  $run_queue = function () {
    foreach ( _get_cron_array() as $time => $events ) {
      foreach ( $events['blueworx_datatalks_process_purchase_sync'] ?? array() as $job ) {
        wp_unschedule_event( $time, 'blueworx_datatalks_process_purchase_sync', $job['args'] );
        do_action_ref_array( 'blueworx_datatalks_process_purchase_sync', $job['args'] );
      }
    }
  };
`;

// Credentials are fake: the request never leaves WordPress.
function setSettings(overrides = {}) {
  wpEval(`
    update_option( ${JSON.stringify(OPTION)}, array_merge( array(
      'access_key' => 'test-access',
      'secret_key' => 'test-secret',
      'region'     => 'eu-west-1',
      'service'    => 'execute-api',
    ), json_decode( ${JSON.stringify(JSON.stringify(overrides))}, true ) ) );
    delete_option( 'blueworx_datatalks_sync_history' );
    wp_unschedule_hook( 'blueworx_datatalks_process_purchase_sync' );
    delete_metadata( 'user', 0, 'blueworx_datatalks_last_purchase_at', '', true );
    global $wpdb;
    $wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE '%blueworx_datatalks_purchase_%'" );
  `);
}

// The buyer's website account: the shop's customer is matched to it by email.
function makeBuyerAccount() {
  return Number(wpEval(`
    delete_option( ${JSON.stringify(OPTION)} );
    $user = get_user_by( 'email', 'buyer@example.test' );
    echo $user ? $user->ID : wp_insert_user( array( 'user_login' => 'wso-buyer-test', 'user_email' => 'buyer@example.test', 'user_pass' => wp_generate_password() ) );
  `));
}

const readOption = (name) => JSON.parse(wpEval(`echo wp_json_encode( get_option( '${name}' ) );`));

// Runs the snippet, then the queue, and returns what would have gone to DataTalks.
function send(snippet) {
  return JSON.parse(wpEval(`${STUBS} ${snippet} $run_queue(); echo wp_json_encode( $sent );`));
}

const bought = (values = '') => `do_action( 'surecart/purchase_created', wso_purchase( array( ${values} ) ) );`;

test.describe('Course purchases to DataTalks', () => {
  let buyerId;

  test.beforeAll(() => {
    buyerId = makeBuyerAccount();
  });

  test.beforeEach(() => setSettings({ purchases_enabled: '1' }));

  test.afterAll(() => {
    wpEval(`
      require_once ABSPATH . 'wp-admin/includes/user.php';
      foreach ( array( 'buyer@example.test', 'wso-test-buyer@example.com' ) as $email ) {
        $user = get_user_by( 'email', $email );
        if ( $user ) { wp_delete_user( $user->ID ); }
      }
    `);
    wpEval(`delete_option( ${JSON.stringify(OPTION)} ); delete_option( 'blueworx_datatalks_sync_history' );`);
  });

  test('a Level 1 buyer is sent with their name, email, site user ID (sso_id), what they bought and when, and nothing else', () => {
    const sent = send(bought());

    expect(sent).toHaveLength(1);
    expect(sent[0].url).toContain('api.datatalks.se');
    const { profile_updated: updated, ...data } = sent[0].body.data;
    expect(sent[0].body.type).toBe('wso_profile');
    expect(updated).toMatch(/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/);
    expect(data).toEqual({
      name: 'Ada Lovelace',
      first_name: 'Ada',
      last_name: 'Lovelace',
      email: 'buyer@example.test',
      sso_id: String(buyerId),
      latest_purchase: 'WSO Level 1 – Club',
      purchase_date: BOUGHT_SENT,
    });
  });

  test('both player certificates are sent', () => {
    const sent = send(
      bought(`'id' => 'p-t', 'product_id' => '${TOURNAMENT}'`) + bought(`'id' => 'p-i', 'product_id' => '${INTRODUCTORY}'`)
    );

    expect(sent.map((s) => s.body.data.latest_purchase).sort()).toEqual([
      'Player Certificate – Introductory Level',
      'Player Certificate – Tournament Level',
    ]);
  });

  test('nothing is sent while the switch is off, or before any setting was ever saved for it', () => {
    setSettings({ enabled: '1', purchases_enabled: '0' });
    expect(send(bought())).toHaveLength(0);
    setSettings({ enabled: '1', learndash_enabled: '1' });
    expect(send(bought())).toHaveLength(0);
  });

  test('switching it off also stops a purchase that is already waiting', () => {
    expect(
      send(`${bought()} $s = get_option( '${OPTION}' ); $s['purchases_enabled'] = '0'; update_option( '${OPTION}', $s );`)
    ).toHaveLength(0);
  });

  test('Level 0, other products, test purchases and refunded ones are not sent', () => {
    expect(
      send(
        bought(`'id' => 'a', 'product_id' => '${LEVEL_0}'`) +
          bought("'id' => 'b', 'product_id' => 'something-else'") +
          bought("'id' => 'c', 'live_mode' => false") +
          bought("'id' => 'd', 'revoked' => true") +
          "do_action( 'surecart/purchase_created', null );"
      )
    ).toHaveLength(0);
  });

  test('a purchase SureCart reports twice is sent once, and again only if the first try failed', () => {
    expect(send(`${bought()} ${bought()} $run_queue(); ${bought()}`)).toHaveLength(1);

    setSettings({ purchases_enabled: '1' });
    expect(send(`$code = 500; ${bought()} $run_queue(); $code = 200; ${bought()}`)).toHaveLength(2);
  });

  test('moving up a level is sent as a new purchase, dated today', () => {
    const sent = send(`wso_swap( wso_purchase( array( 'product_id' => '${LEVEL_2}' ) ), '${LEVEL_1}', '${LEVEL_2}' );`);

    expect(sent).toHaveLength(1);
    expect(sent[0].body.data.latest_purchase).toBe('WSO Level 2 – Tournament');
    expect(sent[0].body.data.purchase_date.slice(0, 10)).toBe(new Date().toISOString().slice(0, 10));
  });

  test('moving down, changing country price, or an update with no product change is not sent', () => {
    expect(
      send(
        `wso_swap( wso_purchase(), '${LEVEL_2}', '${LEVEL_1}' );
        wso_swap( wso_purchase(), '${LEVEL_1_TIER_1}', '${LEVEL_1}' );
        do_action( 'surecart/purchase_updated', wso_purchase(), (object) array( 'data' => (object) array( 'object' => (object) array( 'product' => '${LEVEL_1}' ) ) ) );
        do_action( 'surecart/purchase_updated', wso_purchase() );`
      )
    ).toHaveLength(0);
  });

  test('a buyer with no name is sent by email, and a date in words is understood', () => {
    const sent = send(
      `$GLOBALS['customers']['cust-1'] = array( 'email' => 'buyer@example.test', 'first_name' => null, 'last_name' => null, 'name' => null );
      ${bought(`'created_at' => '${BOUGHT_ISO}'`)}`
    );

    expect(sent[0].body.data.name).toBe('buyer@example.test');
    expect(sent[0].body.data.purchase_date).toBe(BOUGHT_SENT);
  });

  test('a buyer whose name is in one field keeps their name', () => {
    const sent = send(
      `$GLOBALS['customers']['cust-1'] = array( 'email' => 'buyer@example.test', 'first_name' => null, 'last_name' => null, 'name' => 'Ada Lovelace' );
      ${bought()}`
    );
    expect(sent[0].body.data.name).toBe('Ada Lovelace');
  });

  test('an old order that SureCart reports again is not sent', () => {
    expect(send(bought("'created_at' => time() - 8 * DAY_IN_SECONDS"))).toHaveLength(0);
  });

  test('a buyer already sent for a level is not sent again after a country price change', () => {
    expect(send(`${bought()} $run_queue(); ${bought(`'product_id' => '${LEVEL_1_TIER_1}'`)}`)).toHaveLength(1);
  });

  test('an upgrade reported twice at once is sent once', () => {
    // The second report arrives while the first is still being sent.
    expect(
      send(`$again = true;
        add_filter( 'pre_http_request', function ( $pre ) use ( &$again ) {
          if ( $again ) {
            $again = false;
            do_action( 'blueworx_datatalks_process_purchase_sync', 'purchase-1', '${LEVEL_2}', 'cust-1', time() + 5 );
          }
          return $pre;
        }, 5 );
        wso_swap( wso_purchase( array( 'product_id' => '${LEVEL_2}' ) ), '${LEVEL_1}', '${LEVEL_2}' );`)
    ).toHaveLength(1);
  });

  test('a buyer with no site account is skipped, with a line in the sync log, and nothing is sent', () => {
    const sent = send(
      `$GLOBALS['customers']['cust-2'] = array( 'email' => 'guest-buyer@example.test', 'first_name' => 'Guest', 'last_name' => 'Buyer', 'name' => 'Guest Buyer' );
      ${bought("'customer_id' => 'cust-2', 'customer' => 'cust-2'")}
      $run_queue(); $run_queue(); $run_queue();`
    );
    expect(sent).toHaveLength(0);

    const [record] = readOption('blueworx_datatalks_sync_history');
    expect(record).toMatchObject({ trigger: 'Purchase: WSO Level 1 – Club', email: 'guest-buyer@example.test', status: 'Skipped' });
    expect(record.message).toContain('no website account');
  });

  test('an account made just after the purchase is reported is found on the retry', () => {
    const sent = send(
      `$GLOBALS['customers']['cust-2'] = array( 'email' => 'late-buyer@example.test', 'first_name' => 'Late', 'last_name' => 'Buyer', 'name' => 'Late Buyer' );
      ${bought("'customer_id' => 'cust-2', 'customer' => 'cust-2'")}
      $run_queue();
      $late = wp_insert_user( array( 'user_login' => 'wso-late-buyer', 'user_email' => 'late-buyer@example.test', 'user_pass' => wp_generate_password() ) );`
    );
    expect(sent).toHaveLength(1);
    expect(sent[0].body.data.email).toBe('late-buyer@example.test');
    expect(sent[0].body.data.sso_id).toBe(wpEval("echo get_user_by( 'email', 'late-buyer@example.test' )->ID;"));
    expect(readOption('blueworx_datatalks_sync_history').filter((r) => r.status === 'Skipped')).toHaveLength(0);
    wpEval("require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( get_user_by( 'email', 'late-buyer@example.test' )->ID );");
  });

  test('the account SureCart has linked to the purchase wins over one with the same email', () => {
    const sent = send(
      `eval( 'namespace SureCart\\\\Models;
        class Purchase {
          public static function find( $id ) { return new self(); }
          public function getWPUser() { return get_user_by( "login", "wso-linked-buyer" ); }
        }' );
      require_once ABSPATH . 'wp-admin/includes/user.php';
      foreach ( array( 'wso-linked-buyer' ) as $l ) { $old = get_user_by( 'login', $l ); if ( $old ) { wp_delete_user( $old->ID ); } }
      wp_insert_user( array( 'user_login' => 'wso-linked-buyer', 'user_email' => 'other-address@example.test', 'user_pass' => wp_generate_password() ) );
      ${bought()}`
    );
    const linkedId = wpEval("echo get_user_by( 'login', 'wso-linked-buyer' )->ID;");
    expect(sent).toHaveLength(1);
    expect(sent[0].body.data.email).toBe('buyer@example.test');
    expect(sent[0].body.data.sso_id).toBe(linkedId);
    expect(sent[0].body.data.sso_id).not.toBe(String(buyerId));
    wpEval("require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( get_user_by( 'login', 'wso-linked-buyer' )->ID );");
  });

  test('a failed SureCart purchase lookup never falls back to the email account', () => {
    const sent = send(
      `eval( 'namespace SureCart\\\\Models;
        class Purchase { public static function find( $id ) { return new \\\\WP_Error( "x", "down" ); } }' );
      ${bought()}
      $run_queue(); $run_queue(); $run_queue(); $run_queue();`
    );
    expect(sent).toHaveLength(0);
    expect(readOption('blueworx_datatalks_sync_history')[0].status).toBe('Skipped');
  });

  test('a purchase reported again while its retry is waiting is not logged as skipped', () => {
    send(
      `$GLOBALS['customers']['cust-2'] = array( 'email' => 'nobody-yet@example.test', 'first_name' => 'No', 'last_name' => 'Body', 'name' => 'No Body' );
      foreach ( array( 1, 2 ) as $n ) { do_action( 'blueworx_datatalks_process_purchase_sync', 'purchase-9', '${LEVEL_1}', 'cust-2', ${BOUGHT_AT} ); }`
    );
    expect(readOption('blueworx_datatalks_sync_history') || []).toHaveLength(0);
  });

  test('a sale that waited for its account does not replace a newer purchase', () => {
    const sent = send(
      `${bought(`'id' => 'new', 'product_id' => '${LEVEL_2}', 'created_at' => time()`)}
      $run_queue();
      ${bought("'id' => 'old', 'created_at' => time() - 3600")}`
    );
    expect(sent).toHaveLength(1);
    expect(sent[0].body.data.latest_purchase).toBe('WSO Level 2 – Tournament');
    expect(readOption('blueworx_datatalks_sync_history')[0]).toMatchObject({ status: 'Skipped', email: 'buyer@example.test' });
  });

  test('a buyer the shop cannot find is written down as failed, and nothing is sent', () => {
    expect(send(bought("'customer_id' => 'nobody', 'customer' => 'nobody'"))).toHaveLength(0);

    const [record] = readOption('blueworx_datatalks_sync_history');
    expect(record.trigger).toBe('Purchase: WSO Level 1 – Club');
    expect(record.status).toBe('Failed');
  });

  test('one made-up buyer can be sent from the screen while the switch is off, and the answer is shown', async ({ page }) => {
    setSettings({ purchases_enabled: '0' });
    await loginAsAdmin(page);
    await page.goto(SCREEN);
    await expect(page.getByRole('button', { name: 'Send a test purchase' })).toBeVisible();

    // The made-up buyer is never sent as a registration, and survives its email being edited or its username being taken.
    wpEval(`
      $user = get_user_by( 'email', 'wso-test-buyer@example.com' );
      if ( $user ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $user->ID ); }
      delete_option( 'blueworx_datatalks_test_buyer_id' );
      wp_insert_user( array( 'user_login' => 'wso-test-buyer', 'user_email' => 'someone-else@example.test', 'user_pass' => wp_generate_password() ) );
      update_option( '${OPTION}', array_merge( get_option( '${OPTION}' ), array( 'enabled' => '1' ) ) );
    `);

    for (const [code, result, status] of [[200, 'accepted', 'Success'], [400, 'refused', 'Failed']]) {
      const { sent, to, jobs } = JSON.parse(wpEval(`${STUBS}
        $code = ${code};
        wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID );
        $_REQUEST['_wpnonce'] = wp_create_nonce( 'blueworx_datatalks_test_purchase' );
        add_filter( 'wp_redirect', function ( $to ) use ( &$sent ) { $jobs = 0; foreach ( _get_cron_array() as $events ) { $jobs += count( $events['blueworx_datatalks_process_sync'] ?? array() ); } echo wp_json_encode( array( 'sent' => $sent, 'to' => $to, 'jobs' => $jobs ) ); exit; } );
        do_action( 'admin_post_blueworx_datatalks_test_purchase' );
      `));
      expect(sent).toHaveLength(1);
      const testUserId = wpEval("echo get_user_by( 'email', 'wso-test-buyer@example.com' )->ID;");
      expect(sent).toHaveLength(1);
      expect(jobs).toBe(0);
      expect(sent[0].body.data).toMatchObject({ email: 'wso-test-buyer@example.com', sso_id: testUserId, latest_purchase: 'WSO Level 1 – Club' });
      expect(Object.keys(sent[0].body.data).sort()).toEqual(['email', 'first_name', 'last_name', 'latest_purchase', 'name', 'profile_updated', 'purchase_date', 'sso_id']);
      expect(to).toContain(`blueworx_test_purchase=${result}`);
      expect(readOption('blueworx_datatalks_sync_history')[0]).toMatchObject({ trigger: 'Test purchase', status });
    }

    // Editing the test buyer's email does not make the next test make another account.
    const before = wpEval("echo get_option( 'blueworx_datatalks_test_buyer_id' );");
    wpEval(`wp_update_user( array( 'ID' => ${before}, 'user_email' => 'renamed-test-buyer@example.test' ) ); echo 1;`);
    expect(wpEval(`
      $c = new ReflectionClass( 'BlueWorx_DataTalks_Sync' ); $o = $c->newInstanceWithoutConstructor();
      $m = $c->getMethod( 'get_test_buyer_id' ); $m->setAccessible( true ); echo $m->invoke( $o );
    `)).toBe(before);
    wpEval("require_once ABSPATH . 'wp-admin/includes/user.php'; foreach ( array( 'wso-test-buyer', get_userdata( (int) get_option( 'blueworx_datatalks_test_buyer_id' ) )->user_login ) as $l ) { $u = get_user_by( 'login', $l ); if ( $u ) { wp_delete_user( $u->ID ); } }");

    await page.goto(`${SCREEN}&blueworx_test_purchase=accepted`);
    await expect(page.getByText('DataTalks accepted the test buyer')).toBeVisible();
    expect(readOption(OPTION).purchases_enabled).toBe('0');
  });

  test('the switch is on the DataTalks screen, starts off, and saves both on its own and with the form', async ({ page }) => {
    setSettings();
    await loginAsAdmin(page);
    await page.goto(SCREEN);
    const toggle = page.locator(`input[name="${OPTION}[purchases_enabled]"]`);
    await expect(toggle).not.toBeChecked();

    const saved = page.waitForResponse((r) => r.url().includes('admin-ajax.php') && (r.request().postData() || '').includes('blueworx_datatalks_toggle'));
    await toggle.evaluate((el) => el.click());
    expect((await (await saved).json()).data).toEqual({ purchases_enabled: '1' });
    expect(readOption(OPTION).purchases_enabled).toBe('1');
    expect(readOption(OPTION).enabled).toBe('0');

    await page.reload();
    await expect(toggle).toBeChecked();
    await page.getByRole('button', { name: 'Save Changes' }).click();
    await page.waitForLoadState();
    expect(readOption(OPTION).purchases_enabled).toBe('1');
  });
});
