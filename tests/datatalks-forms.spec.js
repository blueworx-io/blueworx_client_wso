const { test, expect } = require('@playwright/test');
const { loginAsAdmin, wpEval, readOption } = require('./helpers');

// SureForms sign-ups to DataTalks. SureForms itself is not installed in the
// harness, so these specs create forms the way SureForms stores them (a
// `sureforms_form` post whose content is its blocks) and fire the hook
// SureForms fires once it accepts a submission (srfm_submission_accepted). DataTalks is never called: the web
// request is caught inside WordPress and recorded instead.

const OPTION = 'blueworx_datatalks_sync_settings';
const SCREEN = '/wp-admin/admin.php?page=blueworx-datatalks-sync';

// Forms are stored as SureForms stores them: one block per field, each with a block ID, slug and label.
const block = (type, attrs) => `<!-- wp:srfm/${type} ${JSON.stringify(attrs)} /-->`;
const EMAIL = block('email', { block_id: 'e1a2b3c4', slug: 'email', label: 'Email', required: true });
const BILLING_EMAIL = block('email', { block_id: 'b1a2b3c4', slug: 'billing-email', label: 'Billing email' });
const COMPANY = block('input', { block_id: 'c0a2b3c4', slug: 'company-name', label: 'Company Name' });
const FIRST = block('input', { block_id: 'f1a2b3c4', slug: 'first-name', label: 'First name', required: true });
const LAST = block('input', { block_id: 'a1a2b3c4', slug: 'last-name', label: 'Last name' });
const NOTES = block('textarea', { block_id: '71a2b3c4', slug: 'notes', label: 'Notes' });
const GDPR = block('gdpr', { block_id: '91a2b3c4', slug: 'consent', label: 'I agree to hear from WSO' });
const AGE_BOX = block('checkbox', { block_id: 'd1a2b3c4', slug: 'over-18', label: 'I am over 18', required: true });

const CONSENT = [COMPANY, FIRST, LAST, EMAIL, BILLING_EMAIL, NOTES, GDPR].join('');
const NO_CONSENT = [FIRST, EMAIL].join('');
const AGE_ONLY = [FIRST, EMAIL, AGE_BOX].join('');
// An older SureForms names submitted fields by their slug alone, and a French site's Email field has a French slug.
const OLD_STYLE = [
  block('input', { block_id: '11a2b3c4', slug: 'prenom', label: 'Prénom' }),
  block('email', { block_id: '12a2b3c4', slug: 'courriel', label: 'Courriel', required: true }),
  block('gdpr', { block_id: '13a2b3c4', slug: 'accord', label: 'J’accepte de recevoir les e-mails marketing de WSO' }),
].join('');
// No field labelled as a person's name at all.
const NO_NAME = [COMPANY, EMAIL, GDPR].join('');
// A form whose marketing box starts ticked: the plugin does not judge it.
const PRECHECKED = [FIRST, EMAIL, block('gdpr', { block_id: '91a2b3c4', slug: 'consent', label: 'I agree to hear from WSO', checked: true })].join('');
// A text field that happens to use the slug "email", next to the real Email field with another slug.
const TRAP = [
  block('input', { block_id: '21a2b3c4', slug: 'email', label: 'Email address (text)' }),
  block('email', { block_id: '22a2b3c4', slug: 'mail-main', label: 'Email', required: true }),
  block('gdpr', { block_id: '23a2b3c4', slug: 'consent', label: 'I agree to hear from WSO' }),
].join('');

let formA;
let formB;
let formC;
let formD;
let formE;
let formF;
let formG;
let formH;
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
function submit(formId, data, hooks = 'accepted', before = '') {
  const out = wpEval(
    `${before}
    $sent = array();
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

// SureForms names a submitted field after its block ID, then its label (base64) and slug.
const KEY = {
  email: 'srfm-email-e1a2b3c4-lbl-RW1haWw-email',
  billing: 'srfm-email-b1a2b3c4-lbl-QmlsbGluZw-billing-email',
  company: 'srfm-input-c0a2b3c4-lbl-Q29tcGFueQ-company-name',
  first: 'srfm-input-f1a2b3c4-lbl-Rmlyc3Q-first-name',
  last: 'srfm-input-a1a2b3c4-lbl-TGFzdA-last-name',
  notes: 'srfm-textarea-71a2b3c4-lbl-Tm90ZXM-notes',
  consent: 'srfm-gdpr-91a2b3c4-lbl-Q29uc2VudA-consent',
};
const SUBMISSION = {
  [KEY.email]: 'ref.sign.up@example.test',
  [KEY.first]: 'Ada',
  [KEY.last]: 'Lovelace',
  [KEY.consent]: 'true',
};

test.describe('SureForms sign-ups to DataTalks', () => {
  test.beforeAll(() => {
    formA = createForm('Refinar Spring', CONSENT);
    formB = createForm('Refinar Autumn', CONSENT);
    formC = createForm('Contact us', NO_CONSENT);
    formD = createForm('Inscription', OLD_STYLE);
    formE = createForm('Company only', NO_NAME);
    formF = createForm('Age check', AGE_ONLY);
    formG = createForm('Prechecked', PRECHECKED);
    formH = createForm('Trap slug', TRAP);
  });

  test.afterAll(() => {
    wpEval(
      `foreach ( array( ${formA}, ${formB}, ${formC}, ${formD}, ${formE}, ${formF}, ${formG}, ${formH} ) as $id ) { wp_delete_post( $id, true ); }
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

  test('an Active form sends every submission: the plugin does not read or judge any consent box', () => {
    // The client owns the consent box on their forms. Whatever a form holds, and whatever
    // was ticked, an Active form sends and an Inactive form does not.
    setSettings([formC, formF, formG]);

    expect(submit(formC, { [KEY.email]: 'plain@example.test', [KEY.first]: 'Pat' })).toHaveLength(1); // no checkbox on the form
    expect(submit(formF, { [KEY.email]: 'age@example.test', 'srfm-checkbox-d1a2b3c4-lbl-QWdl-over-18': 'true' })).toHaveLength(1);
    expect(submit(formG, { [KEY.email]: 'pre@example.test', [KEY.consent]: 'true' })).toHaveLength(1);
    expect(submit(formA, { [KEY.email]: 'inactive@example.test', [KEY.consent]: 'true' })).toHaveLength(0);
  });

  test('older SureForms (no accepted hook) still sends, and both hooks send once', () => {
    setSettings([formA]);

    expect(submit(formA, SUBMISSION, 'response')).toHaveLength(1);
    expect(submit(formA, SUBMISSION, 'both')).toHaveLength(1);
    expect(submit(formB, SUBMISSION, 'response')).toHaveLength(0);
  });

  test('the two real hook formats both work, including slug-only field names and a non-English Email slug', () => {
    setSettings([formD]);
    const oldKeys = { prenom: 'Zoé', courriel: 'zoe@example.test', accord: 'on' };

    for (const hooks of ['accepted', 'response']) {
      const sent = submit(formD, oldKeys, hooks);
      expect(sent).toHaveLength(1);
      expect(sent[0].body.data.email).toBe('zoe@example.test');
    }

    // The same form, with the newer block-ID names.
    const sent = submit(formD, {
      'srfm-email-12a2b3c4-lbl-Q291cnJpZWw-courriel': 'zoe@example.test',
      'srfm-gdpr-13a2b3c4-lbl-QWNjb3Jk-accord': 'true',
    });
    expect(sent).toHaveLength(1);
  });

  test('slug-keyed data: a text field called "email" is not the Email field', () => {
    setSettings([formH]);

    // The real Email field (slug mail-main) is blank; the text field with slug "email" must not stand in for it.
    expect(submit(formH, { email: 'trap@example.test', 'mail-main': '', consent: 'on' }, 'response')).toHaveLength(0);

    const sent = submit(formH, { email: 'not-used@example.test', 'mail-main': 'real@example.test', consent: 'on' }, 'response');
    expect(sent).toHaveLength(1);
    expect(sent[0].body.data.email).toBe('real@example.test');
  });

  test('only the field ID in its own place counts, not the same text inside another field’s key', () => {
    setSettings([formA]);

    // The Email field's ID inside another key does not make that key the Email field.
    const sent = submit(formA, { ...SUBMISSION, [KEY.email]: '', 'srfm-input-77a2b3c4-lbl-eHg-e1a2b3c4': 'other@example.test' });
    expect(sent).toHaveLength(0);
  });

  const repeater = (inner) => `<!-- wp:srfm/repeater {"block_id":"9a9a9a9a","slug":"people","label":"People"} -->${inner}<!-- /wp:srfm/repeater -->`;
  const R = 'srfm-repeater-9a9a9a9a-lbl-UGVvcGxl-people';

  test('an Email field inside a repeater is still read', () => {
    const id = createForm('Repeater form', [FIRST, repeater(EMAIL)].join(''));
    try {
      setSettings([id]);
      // The repeater nests its rows.
      const nested = submit(id, { [R]: { 0: { [KEY.email]: 'rep@example.test' } } });
      expect(nested).toHaveLength(1);
      expect(nested[0].body.data.email).toBe('rep@example.test');
      // A list of values for the field.
      const listed = submit(id, { [KEY.email]: ['list@example.test'] });
      expect(listed).toHaveLength(1);
      expect(listed[0].body.data.email).toBe('list@example.test');
      // Two different addresses in the rows are still not told apart.
      expect(submit(id, { [R]: [{ [KEY.email]: 'a@example.test' }, { [KEY.email]: 'b@example.test' }] })).toHaveLength(0);
    } finally {
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('an Email field named with a trailing number is still read', () => {
    setSettings([formA]);

    const sent = submit(formA, { 'srfm-email-e1a2b3c4-0': 'numbered@example.test' });
    expect(sent).toHaveLength(1);
    expect(sent[0].body.data.email).toBe('numbered@example.test');
  });

  test('the name sent comes from the same repeater row as the email', () => {
    const id = createForm('Names in rows', repeater([FIRST, EMAIL].join('')));
    try {
      setSettings([id]);
      // Row 0 holds the email; the only first name is in row 1.
      const other = submit(id, { [R]: { 0: { [KEY.email]: 'a@example.test' }, 1: { [KEY.first]: 'Grace' } } });
      expect(other).toHaveLength(1);
      expect(other[0].body.data.email).toBe('a@example.test');
      expect(other[0].body.data.first_name || '').toBe('');
      // The name in the email's own row is used.
      const own = submit(id, { [R]: { 0: { [KEY.email]: 'a@example.test', [KEY.first]: 'Ada' }, 1: { [KEY.first]: 'Grace' } } });
      expect(own).toHaveLength(1);
      expect(own[0].body.data.first_name).toBe('Ada');
    } finally {
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('two rows with the same email never lend each other a name part', () => {
    const id = createForm('Shared email rows', repeater([FIRST, LAST, EMAIL].join('')));
    try {
      setSettings([id]);
      const mixed = submit(id, {
        [R]: {
          0: { [KEY.email]: 'shared@example.test', [KEY.first]: 'Ada' },
          1: { [KEY.email]: 'shared@example.test', [KEY.last]: 'Lovelace' },
        },
      });
      expect(mixed).toHaveLength(1);
      expect(mixed[0].body.data.first_name || '').toBe('');
      expect(mixed[0].body.data.last_name || '').toBe('');
      // Rows that agree on the name keep it.
      const same = submit(id, {
        [R]: {
          0: { [KEY.email]: 'shared@example.test', [KEY.first]: 'Ada', [KEY.last]: 'Lovelace' },
          1: { [KEY.email]: 'shared@example.test', [KEY.first]: 'Ada', [KEY.last]: 'Lovelace' },
        },
      });
      expect(same[0].body.data.first_name).toBe('Ada');
      expect(same[0].body.data.last_name).toBe('Lovelace');
    } finally {
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('the plugin does not need the optional Ctype extension', () => {
    const fs = require('fs');
    const path = require('path');
    const dir = path.join(__dirname, '..', 'includes');
    for (const file of fs.readdirSync(dir).filter((f) => f.endsWith('.php'))) {
      expect(fs.readFileSync(path.join(dir, file), 'utf8'), file).not.toMatch(/\bctype_[a-z]+\s*\(/);
    }
  });

  test('the plugin no longer reads consent wording', () => {
    const fs = require('fs');
    const path = require('path');
    const source = fs.readFileSync(path.join(__dirname, '..', 'includes', 'class-blueworx-datatalks-sync.php'), 'utf8');
    expect(source).not.toMatch(/has_marketing_consent|label_asks_for_marketing|consent_fields\(|chosen_consent_field/);
  });

  test('a company name is never sent as the person’s name', () => {
    setSettings([formA, formE]);

    const sent = submit(formA, { ...SUBMISSION, [KEY.company]: 'Acme Ltd' });
    expect(sent).toHaveLength(1);
    expect(sent[0].body.data.first_name).toBe('Ada');
    expect(JSON.stringify(sent[0].body)).not.toContain('Acme');

    // Only a company name on the form: the name is left blank, not guessed.
    const none = submit(formE, {
      'srfm-input-c0a2b3c4-lbl-Q29tcGFueQ-company-name': 'Acme Ltd',
      'srfm-email-e1a2b3c4-lbl-RW1haWw-email': 'who@example.test',
    });
    expect(none).toHaveLength(1);
    expect(none[0].body.data.first_name).toBe('');
    expect(none[0].body.data.last_name).toBe('');
    expect(JSON.stringify(none[0].body)).not.toContain('Acme');
  });

  test('an unrelated text field with "email" in its name is not the sign-up address', () => {
    setSettings([formA]);

    expect(
      submit(formA, { ...SUBMISSION, [KEY.email]: '', 'srfm-input-77a2b3c4-lbl-eHg-email-me-later': 'other@example.test' })
    ).toHaveLength(0);
  });

  test('two different emails in one submission send nothing', () => {
    setSettings([formA]);

    expect(submit(formA, { [KEY.email]: 'one@example.test', [KEY.billing]: 'two@example.test' })).toHaveLength(0);
  });

  test('only the form email field is used, and names are sent as submitted', () => {
    setSettings([formA]);

    // An address typed in a notes field is not the sign-up.
    expect(submit(formA, { [KEY.email]: '', [KEY.notes]: 'Call me on ref.other@example.test' })).toHaveLength(0);

    const sent = submit(formA, {
      [KEY.email]: 'oconnor@example.test',
      [KEY.first]: 'Sean',
      [KEY.last]: 'A &amp; B',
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

    const sent = submit(formA, { [KEY.email]: 'member.match@example.test', [KEY.first]: 'Mia' });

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
    expect(submit(formC, SUBMISSION)).toHaveLength(0);
  });

  test('a form taken off the Active list stops sending', () => {
    setSettings([formA, formB]);
    expect(submit(formB, SUBMISSION)).toHaveLength(1);

    setSettings([formA]);
    expect(submit(formB, SUBMISSION)).toHaveLength(0);
  });

  test('a post that is not a SureForms form is never sent, even if its ID is on the list', () => {
    const pageId = Number(wpEval(`wp_set_current_user( 1 ); echo (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Not a form' ) );`).trim());
    try {
      setSettings([pageId]);
      expect(submit(pageId, SUBMISSION)).toHaveLength(0);
    } finally {
      wpEval(`wp_delete_post( ${pageId}, true );`);
    }
  });

  test('the screen shows which forms are Active and saves the picks', async ({ page }) => {
    setSettings([formA]);
    await loginAsAdmin(page);
    await page.goto(SCREEN);

    const rowA = page.locator(`tr[data-form-id="${formA}"]`);
    const rowB = page.locator(`tr[data-form-id="${formB}"]`);
    const rowC = page.locator(`tr[data-form-id="${formC}"]`);

    // The plain line beside the picker.
    await expect(page.locator('#blueworx-datatalks-forms')).toContainText(
      'Only switch on forms that have a compulsory marketing consent box. Everyone who submits an active form is added to WSO marketing.'
    );

    await expect(rowA.locator('.blueworx-form-status')).toHaveText('Active');
    await expect(rowB.locator('.blueworx-form-status')).toHaveText('Inactive');
    await expect(rowC.locator('.blueworx-form-status')).toHaveText('Inactive');
    // No consent box is read or chosen here: every form can be switched on.
    await expect(rowC.locator('input[type="checkbox"]')).toBeEnabled();
    await expect(page.locator('#blueworx-datatalks-forms select')).toHaveCount(0);

    // More than one form can be picked, and a form can be taken off again.
    await rowB.locator('input[type="checkbox"]').check();
    await page.locator('input#submit').first().click();
    await page.waitForURL(/settings-updated/);

    await expect(rowA.locator('.blueworx-form-status')).toHaveText('Active');
    await expect(rowB.locator('.blueworx-form-status')).toHaveText('Active');
    expect(submit(formB, SUBMISSION)).toHaveLength(1);

    await rowA.locator('input[type="checkbox"]').uncheck();
    await page.locator('input#submit').first().click();
    await page.waitForURL(/settings-updated/);

    await expect(rowA.locator('.blueworx-form-status')).toHaveText('Inactive');
    await expect(rowB.locator('.blueworx-form-status')).toHaveText('Active');
    expect(submit(formA, SUBMISSION)).toHaveLength(0);

    const stored = readOption(OPTION);
    expect(stored).toContain(`"sureforms_forms";a:1:{i:0;i:${formB};}`);
    expect(stored).not.toContain('sureforms_consent');
  });

  test('a repeater that submits one list per field keeps each list position as its own row', () => {
    const id = createForm('List rows', repeater([FIRST, EMAIL].join('')));
    try {
      setSettings([id]);
      // The only email is in the first row and the only name is in the second: two different people.
      const apart = submit(id, { people: { email: ['first.row@example.test', ''], 'first-name': ['', 'Grace'] } });
      expect(apart).toHaveLength(1);
      expect(apart[0].body.data.email).toBe('first.row@example.test');
      expect(apart[0].body.data.first_name || '').toBe('');
      // A name in the email's own position is used.
      const same = submit(id, { people: { email: ['first.row@example.test', ''], 'first-name': ['Ada', 'Grace'] } });
      expect(same).toHaveLength(1);
      expect(same[0].body.data.first_name).toBe('Ada');
    } finally {
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('an email subfield of another block is not the form’s Email field', () => {
    const other = '<!-- wp:site/emergency {"slug":"emergency-contact","label":"Emergency contact"} /-->';
    const id = createForm('Emergency contact', [FIRST, EMAIL, other].join(''));
    try {
      setSettings([id]);
      // The form's own Email field is blank: the emergency contact is not added to marketing instead.
      expect(submit(id, { [KEY.email]: '', 'emergency-contact': { email: 'emergency@example.test' } })).toHaveLength(0);
      // With the Email field filled in, only that address is sent.
      const sent = submit(id, { [KEY.email]: 'me@example.test', 'emergency-contact': { email: 'emergency@example.test' } });
      expect(sent).toHaveLength(1);
      expect(sent[0].body.data.email).toBe('me@example.test');
    } finally {
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('after an upgrade, a form that showed Inactive stays off until an admin switches it on', () => {
    // Settings saved by the old version: forms ticked, with the consent box picked for some of them.
    const legacy = (forms, picks) =>
      wpEval(
        `update_option( ${JSON.stringify(OPTION)}, array(
          'enabled' => '0', 'learndash_enabled' => '0',
          'sureforms_forms' => ${JSON.stringify(forms)},
          'sureforms_consent' => array_map( 'strval', (array) json_decode( ${JSON.stringify(JSON.stringify(picks))}, true ) ),
          'access_key' => 'test-access', 'secret_key' => 'test-secret', 'region' => 'eu-west-1', 'service' => 'execute-api',
        ) );
        delete_option( 'blueworx_datatalks_sync_history' );`
      );
    // formA was Active (box picked and present). formB had no box picked, formC has no box at all,
    // and formG's picked box starts ticked: all three were Inactive.
    legacy([formA, formB, formC, formG], { [formA]: '91a2b3c4', [formG]: '91a2b3c4' });
    expect(submit(formA, SUBMISSION)).toHaveLength(1);
    expect(submit(formB, SUBMISSION)).toHaveLength(0);
    expect(submit(formC, SUBMISSION)).toHaveLength(0);
    expect(submit(formG, SUBMISSION)).toHaveLength(0);
    // A pick whose box has gone from the form is off too.
    legacy([formA], { [formA]: 'gone0000' });
    expect(submit(formA, SUBMISSION)).toHaveLength(0);
  });

  // Settings as the old version saved them: forms ticked, with the consent box picked for some of them.
  const legacy = (forms, picks) =>
    wpEval(
      `update_option( ${JSON.stringify(OPTION)}, array(
        'enabled' => '0', 'learndash_enabled' => '0',
        'sureforms_forms' => ${JSON.stringify(forms)},
        'sureforms_consent' => array_map( 'strval', (array) json_decode( ${JSON.stringify(JSON.stringify(picks))}, true ) ),
        'access_key' => 'test-access', 'secret_key' => 'test-secret', 'region' => 'eu-west-1', 'service' => 'execute-api',
      ) );
      delete_option( 'blueworx_datatalks_sync_history' );`
    );

  test('the upgrade is saved once: a form left off stays off even if its box is edited later', () => {
    legacy([formA, formG], { [formA]: '91a2b3c4', [formG]: '91a2b3c4' });
    expect(submit(formA, SUBMISSION)).toHaveLength(1);

    const stored = readOption(OPTION);
    expect(stored).not.toContain('sureforms_consent');
    expect(stored).toContain(`"sureforms_forms";a:1:{i:0;i:${formA};}`);

    // formG's box started ticked, so it was Inactive. Fixing the box does not switch the form on.
    const fixed = PRECHECKED.replace(',"checked":true', '');
    wpEval(`wp_set_current_user( 1 ); wp_update_post( array( 'ID' => ${formG}, 'post_content' => wp_slash( ${JSON.stringify(fixed)} ) ) );`);
    try {
      expect(submit(formG, SUBMISSION)).toHaveLength(0);
    } finally {
      wpEval(`wp_set_current_user( 1 ); wp_update_post( array( 'ID' => ${formG}, 'post_content' => wp_slash( ${JSON.stringify(PRECHECKED)} ) ) );`);
    }
  });

  test('after an upgrade, a form that was Active with a custom consent box offered by the site stays Active', () => {
    const id = createForm('Custom box', EMAIL);
    const plugin = `<?php add_filter( "blueworx_datatalks_form_consent_fields", function ( $fields ) {
  $fields[] = array( "type" => "srfm/custom-box", "block_id" => "c1c1c1c1", "slug" => "wso-ok", "label" => "Send me WSO marketing", "required" => true, "checked" => false );
  return $fields;
} );`;
    wpEval(
      `wp_mkdir_p( WPMU_PLUGIN_DIR );
      file_put_contents( WPMU_PLUGIN_DIR . '/blueworx-test-boxes.php', base64_decode( '${Buffer.from(plugin).toString('base64')}' ) );`
    );
    try {
      legacy([id], { [id]: 'c1c1c1c1' });
      expect(submit(id, { [KEY.email]: 'custom@example.test' })).toHaveLength(1);
      expect(readOption(OPTION)).toContain(`i:${id};`);
      expect(readOption(OPTION)).not.toContain('sureforms_consent');
    } finally {
      wpEval(`@unlink( WPMU_PLUGIN_DIR . '/blueworx-test-boxes.php' ); wp_delete_post( ${id}, true );`);
    }
  });

  test('after an upgrade, a saved pick that more than one field carries stays off', () => {
    const box = (label) => `<!-- wp:srfm/checkbox ${JSON.stringify({ slug: 'wso-ok', label, required: true })} /-->`;
    const twin = createForm('Shared slug', [EMAIL, box('Send me WSO marketing'), '<!-- wp:srfm/input {"slug":"wso-ok","label":"Other"} /-->'].join(''));
    const alone = createForm('Own slug', [EMAIL, box('Send me WSO marketing')].join(''));
    try {
      legacy([twin, alone], { [twin]: 'slug:wso-ok', [alone]: 'slug:wso-ok' });
      expect(submit(alone, { [KEY.email]: 'alone@example.test', 'wso-ok': 'on' })).toHaveLength(1);
      expect(submit(twin, { [KEY.email]: 'twin@example.test', 'wso-ok': 'on' })).toHaveLength(0);
    } finally {
      wpEval(`wp_delete_post( ${twin}, true ); wp_delete_post( ${alone}, true );`);
    }
  });

  test('a field in a group and a field beside it, at the same list position of a repeater, are one row', () => {
    const group = `<!-- wp:srfm/group {"block_id":"8a8a8a8a","slug":"extras","label":"Extras"} -->${EMAIL}<!-- /wp:srfm/group -->`;
    const id = createForm('Group lists', repeater([FIRST, group].join('')));
    try {
      setSettings([id]);
      const sent = submit(id, { people: { 'first-name': ['Ada', 'Grace'], extras: { email: ['pos0@example.test', ''] } } });
      expect(sent).toHaveLength(1);
      expect(sent[0].body.data.email).toBe('pos0@example.test');
      expect(sent[0].body.data.first_name).toBe('Ada');
      // The repeater's name left out of the submission: the group is still not part of the row.
      const flat = submit(id, { 'first-name': ['Ada', 'Grace'], extras: { email: ['pos0@example.test', ''] } });
      expect(flat).toHaveLength(1);
      expect(flat[0].body.data.first_name).toBe('Ada');
      // A name only at the other position is another person's.
      const apart = submit(id, { people: { 'first-name': ['', 'Grace'], extras: { email: ['pos0@example.test', ''] } } });
      expect(apart).toHaveLength(1);
      expect(apart[0].body.data.first_name || '').toBe('');
    } finally {
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('after an upgrade, a custom box with its own block ID that shares the picked slug keeps the form off', () => {
    const id = createForm('Slug clash', [EMAIL, '<!-- wp:srfm/checkbox {"slug":"wso-ok","label":"Send me WSO marketing","required":true} /-->'].join(''));
    const plugin = `<?php add_filter( "blueworx_datatalks_form_consent_fields", function ( $fields ) {
  $fields[] = array( "type" => "srfm/custom-box", "block_id" => "c2c2c2c2", "slug" => "wso-ok", "label" => "Another box", "required" => true, "checked" => false );
  return $fields;
} );`;
    wpEval(
      `wp_mkdir_p( WPMU_PLUGIN_DIR );
      file_put_contents( WPMU_PLUGIN_DIR . '/blueworx-test-boxes.php', base64_decode( '${Buffer.from(plugin).toString('base64')}' ) );`
    );
    try {
      legacy([id], { [id]: 'slug:wso-ok' });
      expect(submit(id, { [KEY.email]: 'clash@example.test', 'wso-ok': 'on' })).toHaveLength(0);
    } finally {
      wpEval(`@unlink( WPMU_PLUGIN_DIR . '/blueworx-test-boxes.php' ); wp_delete_post( ${id}, true );`);
    }
  });

  test('two repeaters without block IDs never share a row', () => {
    const named = (slug, inner) => `<!-- wp:srfm/repeater ${JSON.stringify({ slug, label: slug })} -->${inner}<!-- /wp:srfm/repeater -->`;
    const id = createForm('Two slug repeaters', [named('ra', EMAIL), named('rb', FIRST)].join(''));
    try {
      setSettings([id]);
      const sent = submit(id, { ra: { email: ['a@example.test'] }, rb: { 'first-name': ['Grace'] } });
      expect(sent).toHaveLength(1);
      expect(sent[0].body.data.email).toBe('a@example.test');
      expect(sent[0].body.data.first_name || '').toBe('');
    } finally {
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('two repeaters with neither a block ID nor a name in the submission still keep their rows apart', () => {
    const bare = (inner) => `<!-- wp:srfm/repeater {"label":"Bare"} -->${inner}<!-- /wp:srfm/repeater -->`;
    const id = createForm('Bare repeaters', [bare(EMAIL), bare(FIRST)].join(''));
    try {
      setSettings([id]);
      const sent = submit(id, { email: ['a@example.test'], 'first-name': ['Grace'] });
      expect(sent).toHaveLength(1);
      expect(sent[0].body.data.email).toBe('a@example.test');
      expect(sent[0].body.data.first_name || '').toBe('');
    } finally {
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('a field in a group inside a repeater with no block ID still shares its row with the field beside it', () => {
    const group = `<!-- wp:srfm/group {"block_id":"8a8a8a8a","slug":"extras","label":"Extras"} -->${FIRST}<!-- /wp:srfm/group -->`;
    const id = createForm('Bare repeater group', `<!-- wp:srfm/repeater {"label":"Bare"} -->${EMAIL}${group}<!-- /wp:srfm/repeater -->`);
    try {
      setSettings([id]);
      const sent = submit(id, { email: ['a@example.test'], extras: { 'first-name': ['Ada'] } });
      expect(sent).toHaveLength(1);
      expect(sent[0].body.data.first_name).toBe('Ada');
    } finally {
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });
});
