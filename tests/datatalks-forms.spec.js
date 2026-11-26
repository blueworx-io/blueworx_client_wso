const { test, expect } = require('@playwright/test');
const { loginAsAdmin, wpEval, readOption } = require('./helpers');

// SureForms sign-ups to DataTalks. SureForms itself is not installed in the
// harness, so these specs create forms the way SureForms stores them (a
// `sureforms_form` post whose content is its blocks) and fire the hook
// SureForms fires once it accepts a submission (srfm_submission_accepted). DataTalks is never called: the web
// request is caught inside WordPress and recorded instead.

const OPTION = 'blueworx_datatalks_sync_settings';
const SCREEN = '/wp-admin/admin.php?page=blueworx-datatalks-sync';

const CONSENT = '<!-- wp:srfm/input {"required":true} /--><!-- wp:srfm/gdpr {"required":true} /-->';
const NO_CONSENT = '<!-- wp:srfm/input {"required":true} /-->';

let formA;
let formB;
let formC;

function createForm(title, content) {
  return Number(
    wpEval(
      `wp_set_current_user( 1 );
      echo (int) wp_insert_post( array(
        'post_type'    => 'sureforms_form',
        'post_status'  => 'publish',
        'post_title'   => ${JSON.stringify(title)},
        'post_content' => wp_slash( ${JSON.stringify(content)} ),
      ) );`
    ).trim()
  );
}

// Credentials are fake: the request never leaves WordPress.
function setSettings(activeIds) {
  wpEval(
    `update_option( ${JSON.stringify(OPTION)}, array(
      'enabled'           => '0',
      'learndash_enabled' => '0',
      'sureforms_forms'   => ${JSON.stringify(activeIds)},
      'access_key'        => 'test-access',
      'secret_key'        => 'test-secret',
      'region'            => 'eu-west-1',
      'service'           => 'execute-api',
    ) );
    delete_option( 'blueworx_datatalks_sync_history' );
    wp_unschedule_hook( 'blueworx_datatalks_process_form_sync' );`
  );
}

// Submits a form the way SureForms does, lets the queued job run, and returns
// the bodies of the requests that would have gone to DataTalks.
function submit(formId, data, hooks = 'accepted') {
  const out = wpEval(
    `$sent = array();
    add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( &$sent ) {
      $sent[] = array( 'url' => $url, 'body' => json_decode( $args['body'], true ) );
      return array( 'headers' => array(), 'body' => 'ok', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
    }, 10, 3 );
    $fields = json_decode( ${JSON.stringify(JSON.stringify(data))}, true );
    if ( in_array( ${JSON.stringify(hooks)}, array( 'accepted', 'both' ), true ) ) {
      do_action( 'srfm_submission_accepted', 5, ${formId}, $fields );
    }
    if ( in_array( ${JSON.stringify(hooks)}, array( 'response', 'both' ), true ) ) {
      do_action( 'srfm_form_submit', array( 'success' => true, 'form_id' => ${formId}, 'entry_id' => 5, 'data' => $fields ) );
    }
    foreach ( _get_cron_array() as $time => $events ) {
      foreach ( $events as $hook => $jobs ) {
        if ( 'blueworx_datatalks_process_form_sync' === $hook ) {
          foreach ( $jobs as $job ) {
            do_action_ref_array( $hook, $job['args'] );
          }
        }
      }
    }
    wp_unschedule_hook( 'blueworx_datatalks_process_form_sync' );
    echo wp_json_encode( $sent );`
  );
  return JSON.parse(out);
}

const SUBMISSION = {
  'srfm-input-email-1': 'ref.sign.up@example.test',
  'srfm-input-first-name-2': 'Ada',
  'srfm-input-last-name-3': 'Lovelace',
};

test.describe('SureForms sign-ups to DataTalks', () => {
  test.beforeAll(() => {
    formA = createForm('Refinar Spring', CONSENT);
    formB = createForm('Refinar Autumn', CONSENT);
    formC = createForm('Contact us', NO_CONSENT);
  });

  test.afterAll(() => {
    wpEval(
      `foreach ( array( ${formA}, ${formB}, ${formC} ) as $id ) { wp_delete_post( $id, true ); }
      delete_option( ${JSON.stringify(OPTION)} );
      delete_option( 'blueworx_datatalks_sync_history' );`
    );
  });

  test('an Active form sends the person to DataTalks', () => {
    setSettings([formA]);

    const sent = submit(formA, SUBMISSION);

    expect(sent).toHaveLength(1);
    expect(sent[0].url).toContain('api.datatalks.se');
    expect(sent[0].body.data.email).toBe('ref.sign.up@example.test');
    expect(sent[0].body.data.first_name).toBe('Ada');
    expect(sent[0].body.data.last_name).toBe('Lovelace');
  });

  test('older SureForms (no accepted hook) still sends, and both hooks send once', () => {
    setSettings([formA]);

    expect(submit(formA, SUBMISSION, 'response')).toHaveLength(1);
    expect(submit(formA, SUBMISSION, 'both')).toHaveLength(1);
    expect(submit(formB, SUBMISSION, 'response')).toHaveLength(0);
  });

  test('two different emails in one submission send nothing', () => {
    setSettings([formA]);

    expect(
      submit(formA, { 'srfm-input-email-1': 'one@example.test', 'srfm-input-billing-email-2': 'two@example.test' })
    ).toHaveLength(0);
  });

  test('only the form email field is used, and names are sent as submitted', () => {
    setSettings([formA]);

    // An address typed in a notes field is not the sign-up.
    expect(
      submit(formA, { 'srfm-input-email-1': '', 'srfm-textarea-9': 'Call me on ref.other@example.test' })
    ).toHaveLength(0);

    const sent = submit(formA, {
      'srfm-input-email-1': 'oconnor@example.test',
      'srfm-input-first-name-2': 'Sean',
      'srfm-input-last-name-3': 'A &amp; B',
    });
    expect(sent).toHaveLength(1);
    expect(sent[0].body.data.last_name).toBe('A &amp; B');
  });

  test('a form sign-up never carries the matching account’s profile details', () => {
    setSettings([formA]);
    wpEval(
      `if ( ! get_user_by( 'email', 'member.match@example.test' ) ) {
        $id = wp_insert_user( array( 'user_login' => 'member-match', 'user_pass' => wp_generate_password(), 'user_email' => 'member.match@example.test' ) );
        update_user_meta( $id, 'federation', 'Secret Federation' );
        update_user_meta( $id, 'latest_course', 'Secret Course' );
      }`
    );

    const sent = submit(formA, { 'srfm-input-email-1': 'member.match@example.test', 'srfm-input-first-name-2': 'Mia' });

    wpEval(
      `require_once ABSPATH . 'wp-admin/includes/user.php';
      $u = get_user_by( 'email', 'member.match@example.test' );
      if ( $u ) { wp_delete_user( $u->ID ); }`
    );
    expect(sent).toHaveLength(1);
    expect(sent[0].body.data.first_name).toBe('Mia');
    expect(JSON.stringify(sent[0].body)).not.toContain('Secret');
    expect(sent[0].body.data).not.toHaveProperty('federation');
  });

  test('an Inactive form sends nothing', () => {
    setSettings([formA]);

    expect(submit(formB, SUBMISSION)).toHaveLength(0);
  });

  test('a form with no consent checkbox sends nothing, even if it was ticked', () => {
    setSettings([formC]);

    expect(submit(formC, SUBMISSION)).toHaveLength(0);
  });

  test('a form taken off the Active list stops sending', () => {
    setSettings([formA, formB]);
    expect(submit(formB, SUBMISSION)).toHaveLength(1);

    setSettings([formA]);
    expect(submit(formB, SUBMISSION)).toHaveLength(0);
  });

  test('the screen shows which forms are Active and saves the picks', async ({ page }) => {
    setSettings([formA]);
    await loginAsAdmin(page);
    await page.goto(SCREEN);

    const rowA = page.locator(`tr[data-form-id="${formA}"]`);
    const rowB = page.locator(`tr[data-form-id="${formB}"]`);
    const rowC = page.locator(`tr[data-form-id="${formC}"]`);

    await expect(rowA.locator('.blueworx-form-status')).toHaveText('Active');
    await expect(rowB.locator('.blueworx-form-status')).toHaveText('Inactive');
    await expect(rowC.locator('.blueworx-form-status')).toHaveText('Inactive');
    await expect(rowC.locator('input[type="checkbox"]')).toBeDisabled();

    // More than one form can be picked, and a form can be taken off again.
    await rowB.locator('input[type="checkbox"]').check();
    await page.locator('input#submit').first().click();
    await page.waitForURL(/settings-updated/);

    await expect(rowA.locator('.blueworx-form-status')).toHaveText('Active');
    await expect(rowB.locator('.blueworx-form-status')).toHaveText('Active');

    await rowA.locator('input[type="checkbox"]').uncheck();
    await page.locator('input#submit').first().click();
    await page.waitForURL(/settings-updated/);

    await expect(rowA.locator('.blueworx-form-status')).toHaveText('Inactive');
    await expect(rowB.locator('.blueworx-form-status')).toHaveText('Active');

    const stored = readOption(OPTION);
    expect(stored).toContain(`"sureforms_forms";a:1:{i:0;i:${formB};}`);
  });
});
