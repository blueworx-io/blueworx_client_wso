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
// A marketing box that starts ticked is not consent.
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
// The consent box the admin has picked on each form (block ID), where one is picked.
const PICK = {};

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
  const picks = {};
  for (const id of activeIds) {
    if (PICK[id]) picks[id] = PICK[id];
  }
  wpEval(
    `update_option( ${JSON.stringify(OPTION)}, array(
      'enabled'           => '0',
      'learndash_enabled' => '0',
      'sureforms_forms'   => ${JSON.stringify(activeIds)},
      'sureforms_consent' => array_map( 'strval', (array) json_decode( ${JSON.stringify(JSON.stringify(picks))}, true ) ),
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
    PICK[formA] = '91a2b3c4';
    PICK[formB] = '91a2b3c4';
    PICK[formD] = '13a2b3c4';
    PICK[formE] = '91a2b3c4';
    PICK[formG] = '91a2b3c4';
    PICK[formH] = '23a2b3c4';
    // formC has no checkbox to pick, and nobody picked the age box on formF.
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

  test('consent must be ticked in the submission itself', () => {
    setSettings([formA]);

    const left = { ...SUBMISSION };
    delete left[KEY.consent];
    expect(submit(formA, left)).toHaveLength(0); // box hidden or missing
    expect(submit(formA, { ...SUBMISSION, [KEY.consent]: '' })).toHaveLength(0);
    expect(submit(formA, { ...SUBMISSION, [KEY.consent]: 'false' })).toHaveLength(0);
    expect(submit(formA, SUBMISSION)).toHaveLength(1);
  });

  test('a required box nobody picked as the marketing consent does not make a form sendable', () => {
    setSettings([formF]);

    expect(submit(formF, { [KEY.email]: 'age@example.test', 'srfm-checkbox-d1a2b3c4-lbl-QWdl-over-18': 'true' })).toHaveLength(0);
  });

  test('a marketing box that starts ticked makes the form ineligible', () => {
    setSettings([formG]);

    expect(submit(formG, { [KEY.email]: 'pre@example.test', [KEY.consent]: 'true' })).toHaveLength(0);
  });

  test('slug-keyed data: a text field called "email" is not the Email field', () => {
    setSettings([formH]);

    // The real Email field (slug mail-main) is blank; the text field with slug "email" must not stand in for it.
    expect(submit(formH, { email: 'trap@example.test', 'mail-main': '', consent: 'on' }, 'response')).toHaveLength(0);

    const sent = submit(formH, { email: 'not-used@example.test', 'mail-main': 'real@example.test', consent: 'on' }, 'response');
    expect(sent).toHaveLength(1);
    expect(sent[0].body.data.email).toBe('real@example.test');
  });

  test('a box whose wording changes to something else stops qualifying', () => {
    setSettings([formA]);
    expect(submit(formA, SUBMISSION)).toHaveLength(1);

    const original = CONSENT;
    const reworded = CONSENT.replace('I agree to hear from WSO', 'I am over 18');
    const setContent = (content) =>
      wpEval(`wp_set_current_user( 1 ); wp_update_post( array( 'ID' => ${formA}, 'post_content' => wp_slash( ${JSON.stringify(content)} ) ) );`);
    setContent(reworded);
    try {
      expect(submit(formA, SUBMISSION)).toHaveLength(0);
    } finally {
      setContent(original);
    }
    expect(submit(formA, SUBMISSION)).toHaveLength(1);
  });

  test('only the field ID in its own place counts, not the same text inside another field’s key', () => {
    setSettings([formA]);
    const left = { ...SUBMISSION };
    delete left[KEY.consent];

    // The consent box's ID appears in another field's slug part: that field is not the consent box.
    expect(submit(formA, { ...left, 'srfm-input-77a2b3c4-lbl-eHg-91a2b3c4': 'true' })).toHaveLength(0);
    // The Email field's ID inside another key does not make that key the Email field.
    const sent = submit(formA, { ...SUBMISSION, [KEY.email]: '', 'srfm-input-77a2b3c4-lbl-eHg-e1a2b3c4': 'other@example.test' });
    expect(sent).toHaveLength(0);
  });

  test('a custom box offered by a site follows the same rules', () => {
    PICK[formC] = 'c1c1c1c1';
    const offer = (checked, label) => `add_filter( 'blueworx_datatalks_form_consent_fields', function ( $fields ) {
      $fields[] = array( 'type' => 'srfm/custom-box', 'block_id' => 'c1c1c1c1', 'slug' => 'wso-ok', 'label' => ${JSON.stringify(label)}, 'required' => true, 'checked' => ${checked} );
      return $fields;
    } );`;
    const data = { [KEY.email]: 'custom@example.test', 'srfm-custom-box-c1c1c1c1-lbl-eHg-wso-ok': 'true' };
    // The form needs an Email field with this key.
    wpEval(`wp_set_current_user( 1 ); wp_update_post( array( 'ID' => ${formC}, 'post_content' => wp_slash( ${JSON.stringify(EMAIL)} ) ) );`);
    setSettings([formC]);

    try {
      expect(submit(formC, data, 'accepted', offer('false', 'Send me WSO marketing'))).toHaveLength(1);
      expect(submit(formC, data, 'accepted', offer('true', 'Send me WSO marketing'))).toHaveLength(0); // starts ticked
      expect(submit(formC, data, 'accepted', offer('false', 'I am over 18'))).toHaveLength(0); // not marketing wording
      expect(submit(formC, { [KEY.email]: 'custom@example.test' }, 'accepted', offer('false', 'Send me WSO marketing'))).toHaveLength(0); // not ticked
    } finally {
      delete PICK[formC];
      wpEval(`wp_set_current_user( 1 ); wp_update_post( array( 'ID' => ${formC}, 'post_content' => wp_slash( ${JSON.stringify(NO_CONSENT)} ) ) );`);
    }
  });

  // Runs one submission against a throwaway form whose consent box has the given wording.
  function sendsWithLabel(label) {
    const content = [FIRST, EMAIL, block('gdpr', { block_id: '91a2b3c4', slug: 'consent', label })].join('');
    const id = createForm('Wording check', content);
    PICK[id] = '91a2b3c4';
    try {
      setSettings([id]);
      return submit(id, { [KEY.email]: 'wording@example.test', [KEY.consent]: 'true' }).length === 1;
    } finally {
      delete PICK[id];
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  }

  test('a consent box must say the person agrees to hear from WSO', () => {
    for (const label of [
      'I agree to receive marketing emails', // does not name WSO
      'I agree to hear from the Squash Federation', // another organisation
      'I accept the WSO terms and conditions', // nothing about hearing from WSO
      'Please do not send me WSO marketing', // a refusal
      'I am over 18',
    ]) {
      expect(sendsWithLabel(label), label).toBe(false);
    }
  });

  test('clearly worded WSO opt-ins are accepted', () => {
    for (const label of [
      'WSO may email me about courses and events',
      'Keep me posted on World Squash Officiating news',
      'Yes, I would like to receive updates from WSO (you can unsubscribe at any time)',
      'I agree to receive WSO&#039;s newsletter',
    ]) {
      expect(sendsWithLabel(label), label).toBe(true);
    }
  });

  test('an Email field and the consent box inside a repeater are still read', () => {
    const repeater = (inner) => `<!-- wp:srfm/repeater {"block_id":"9a9a9a9a","slug":"people","label":"People"} -->${inner}<!-- /wp:srfm/repeater -->`;
    const id = createForm('Repeater form', [FIRST, repeater([EMAIL, GDPR].join(''))].join(''));
    PICK[id] = '91a2b3c4';
    try {
      setSettings([id]);
      // The repeater nests its rows.
      const nested = submit(id, { 'srfm-repeater-9a9a9a9a-lbl-UGVvcGxl-people': { 0: { [KEY.email]: 'rep@example.test', [KEY.consent]: 'true' } } });
      expect(nested).toHaveLength(1);
      expect(nested[0].body.data.email).toBe('rep@example.test');
      // A list of values for the field.
      const listed = submit(id, { [KEY.email]: ['list@example.test'], [KEY.consent]: ['true'] });
      expect(listed).toHaveLength(1);
      expect(listed[0].body.data.email).toBe('list@example.test');
      // Two different addresses in the rows are still not told apart.
      expect(
        submit(id, { 'srfm-repeater-9a9a9a9a-lbl-UGVvcGxl-people': [{ [KEY.email]: 'a@example.test', [KEY.consent]: 'true' }, { [KEY.email]: 'b@example.test', [KEY.consent]: 'true' }] })
      ).toHaveLength(0);
      // A box that was not ticked in the repeater row sends nothing.
      expect(submit(id, { 'srfm-repeater-9a9a9a9a-lbl-UGVvcGxl-people': { 0: { [KEY.email]: 'rep@example.test' } } })).toHaveLength(0);
    } finally {
      delete PICK[id];
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('a custom consent box with no block ID can be picked by its slug, and follows the same rules', () => {
    const offer = (extra) => `add_filter( 'blueworx_datatalks_form_consent_fields', function ( $fields ) {
      $fields[] = array( 'type' => 'site/consent', 'slug' => 'wso-ok', 'label' => 'Send me WSO marketing', 'required' => true${extra} );
      return $fields;
    } );`;
    const withClash = [EMAIL, block('input', { block_id: '31a2b3c4', slug: 'wso-ok', label: 'Something else' })].join('');
    const id = createForm('Custom slug box', EMAIL);
    PICK[id] = 'slug:wso-ok';
    const data = { [KEY.email]: 'slug@example.test', 'wso-ok': 'on' };
    const setContent = (content) =>
      wpEval(`wp_set_current_user( 1 ); wp_update_post( array( 'ID' => ${id}, 'post_content' => wp_slash( ${JSON.stringify(content)} ) ) );`);
    try {
      setSettings([id]);
      expect(submit(id, data, 'accepted', offer(''))).toHaveLength(1);
      expect(submit(id, { [KEY.email]: 'slug@example.test' }, 'accepted', offer(''))).toHaveLength(0); // not ticked
      expect(submit(id, data, 'accepted', offer(", 'checked' => true"))).toHaveLength(0); // starts ticked
      expect(submit(id, data, 'accepted', offer(", 'label' => 'I am over 18'"))).toHaveLength(0); // wording
      setContent(withClash); // another field shares the slug: cannot tell them apart
      expect(submit(id, data, 'accepted', offer(''))).toHaveLength(0);
    } finally {
      delete PICK[id];
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('the opt-in itself must name WSO as the sender, and an unrelated promise does not undo it', () => {
    for (const label of [
      'I accept the WSO terms and agree to hear from my club',
      'I accept the WSO terms to hear from my club',
      'I agree to hear from WSO partners',
    ]) {
      expect(sendsWithLabel(label), label).toBe(false);
    }
    expect(sendsWithLabel('I agree to receive WSO news. WSO will never share my email')).toBe(true);
  });

  test('a repeated consent tick must come from the row that supplied the email', () => {
    const repeater = (inner) => `<!-- wp:srfm/repeater {"block_id":"9a9a9a9a","slug":"people","label":"People"} -->${inner}<!-- /wp:srfm/repeater -->`;
    const R = 'srfm-repeater-9a9a9a9a-lbl-UGVvcGxl-people';
    const id = createForm('Repeater rows', [FIRST, repeater([EMAIL, GDPR].join(''))].join(''));
    const outer = createForm('Consent outside the repeater', [GDPR, repeater(EMAIL)].join(''));
    PICK[id] = '91a2b3c4';
    PICK[outer] = '91a2b3c4';
    try {
      setSettings([id, outer]);
      // Row 0 has the only email, but its box is not ticked; row 1 ticked a box and gave no email.
      expect(submit(id, { [R]: { 0: { [KEY.email]: 'row0@example.test' }, 1: { [KEY.consent]: 'true' } } })).toHaveLength(0);
      // The tick in the email's own row counts, whatever the other row holds.
      const same = submit(id, { [R]: { 0: { [KEY.email]: 'row1@example.test', [KEY.consent]: 'true' }, 1: { [KEY.consent]: 'false' } } });
      expect(same).toHaveLength(1);
      expect(same[0].body.data.email).toBe('row1@example.test');
      // A box outside the repeater covers the whole form.
      expect(submit(outer, { [KEY.consent]: 'true', [R]: { 0: { [KEY.email]: 'out@example.test' } } })).toHaveLength(1);
      expect(submit(outer, { [R]: { 0: { [KEY.email]: 'out@example.test' } } })).toHaveLength(0);
    } finally {
      delete PICK[id];
      delete PICK[outer];
      wpEval(`wp_delete_post( ${id}, true ); wp_delete_post( ${outer}, true );`);
    }
  });

  test('a custom box sharing its slug with another field of the same type is not trusted', () => {
    // Two boxes of one type with no block ID and one slug; the site offers only one of them.
    const twin = (label) => `<!-- wp:srfm/checkbox ${JSON.stringify({ slug: 'wso-ok', label, required: true })} /-->`;
    const id = createForm('Twin slugs', [EMAIL, twin('Send me WSO marketing'), twin('Remember me')].join(''));
    PICK[id] = 'slug:wso-ok';
    const offerOne = `add_filter( 'blueworx_datatalks_form_consent_fields', function ( $fields ) {
      return array( array( 'type' => 'srfm/checkbox', 'slug' => 'wso-ok', 'label' => 'Send me WSO marketing', 'required' => true ) );
    } );`;
    try {
      setSettings([id]);
      expect(submit(id, { [KEY.email]: 'twin@example.test', 'wso-ok': 'on' }, 'accepted', offerOne)).toHaveLength(0);
      // Take the twin away and the same box is accepted, so the slug being shared was the only reason.
      wpEval(`wp_set_current_user( 1 ); wp_update_post( array( 'ID' => ${id}, 'post_content' => wp_slash( ${JSON.stringify([EMAIL, twin('Send me WSO marketing')].join(''))} ) ) );`);
      expect(submit(id, { [KEY.email]: 'twin@example.test', 'wso-ok': 'on' }, 'accepted', offerOne)).toHaveLength(1);
    } finally {
      delete PICK[id];
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('a number that is a list position is not a field slug', () => {
    const offer = `add_filter( 'blueworx_datatalks_form_consent_fields', function ( $fields ) {
      $fields[] = array( 'type' => 'site/consent', 'slug' => '7', 'label' => 'Send me WSO marketing', 'required' => true );
      return $fields;
    } );`;
    const id = createForm('Numeric slug', EMAIL);
    PICK[id] = 'slug:7';
    try {
      setSettings([id]);
      // The box is missing, but an unrelated list has an item at position 7.
      expect(submit(id, { [KEY.email]: 'num@example.test', [KEY.notes]: { 7: 'x' } }, 'accepted', offer)).toHaveLength(0);
      // The box itself, named by its number at the top level, still counts.
      expect(submit(id, { [KEY.email]: 'num@example.test', 7: 'on' }, 'accepted', offer)).toHaveLength(1);
    } finally {
      delete PICK[id];
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('a slug and a block ID that are the same text stay two different choices, through the settings screen', async ({ page }) => {
    const id = createForm('Round trip', EMAIL);
    const plugin = `<?php add_filter( "blueworx_datatalks_form_consent_fields", function ( $fields, $form_id ) {
  if ( (int) get_option( "blueworx_test_boxes_form" ) !== (int) $form_id ) { return $fields; }
  $fields[] = array( "type" => "srfm/custom-box", "block_id" => "wso-ok", "slug" => "by-block", "label" => "Send me WSO marketing (block ID)", "required" => true );
  $fields[] = array( "type" => "srfm/custom-slug", "slug" => "wso-ok", "label" => "Send me WSO marketing (slug)", "required" => true );
  return $fields;
}, 10, 2 );`;
    wpEval(
      `wp_mkdir_p( WPMU_PLUGIN_DIR );
      file_put_contents( WPMU_PLUGIN_DIR . '/blueworx-test-boxes.php', base64_decode( '${Buffer.from(plugin).toString('base64')}' ) );
      update_option( 'blueworx_test_boxes_form', ${id} );`
    );
    try {
      setSettings([]);
      await loginAsAdmin(page);
      await page.goto(SCREEN);
      const row = page.locator(`tr[data-form-id="${id}"]`);
      await row.locator('select').selectOption({ label: 'Send me WSO marketing (slug)' });
      await row.locator('input[type="checkbox"]').check();
      await page.locator('input#submit').first().click();
      await page.waitForURL(/settings-updated/);

      await expect(row.locator('.blueworx-form-status')).toHaveText('Active');
      expect(readOption(OPTION)).toContain('slug:wso-ok');
      await expect(row.locator('select option:checked')).toHaveText('Send me WSO marketing (slug)');

      // The slug box is the one that counts, not the block ID box with the same text.
      expect(submit(id, { [KEY.email]: 'rt@example.test', 'srfm-custom-box-wso-ok-lbl-eHg-by-block': 'true' })).toHaveLength(0);
      expect(submit(id, { [KEY.email]: 'rt@example.test', 'wso-ok': 'on' })).toHaveLength(1);

      // Choosing the other one saves a different value.
      await row.locator('select').selectOption({ label: 'Send me WSO marketing (block ID)' });
      await page.locator('input#submit').first().click();
      await page.waitForURL(/settings-updated/);
      await expect(row.locator('select option:checked')).toHaveText('Send me WSO marketing (block ID)');
      expect(submit(id, { [KEY.email]: 'rt@example.test', 'srfm-custom-box-wso-ok-lbl-eHg-by-block': 'true' })).toHaveLength(1);
      expect(submit(id, { [KEY.email]: 'rt@example.test', 'wso-ok': 'on' })).toHaveLength(0);
    } finally {
      wpEval(
        `@unlink( WPMU_PLUGIN_DIR . '/blueworx-test-boxes.php' ); delete_option( 'blueworx_test_boxes_form' ); wp_delete_post( ${id}, true );`
      );
    }
  });

  test('a sender other than WSO, or a refusal worded as a preference, does not qualify; privacy promises and brackets do not matter', () => {
    for (const label of [
      'I agree to receive WSO news from my club',
      'I would prefer not to receive WSO marketing emails',
      'WSO will never use my email for third-party marketing',
    ]) {
      expect(sendsWithLabel(label), label).toBe(false);
    }
    for (const label of [
      'I agree to receive WSO news. WSO will never use my email for third-party marketing',
      'I agree to receive emails (including offers) from WSO',
    ]) {
      expect(sendsWithLabel(label), label).toBe(true);
    }
  });

  test('an Email field named with a trailing number is still read', () => {
    setSettings([formA]);

    const sent = submit(formA, { 'srfm-email-e1a2b3c4-0': 'numbered@example.test', [KEY.consent]: 'true' });
    expect(sent).toHaveLength(1);
    expect(sent[0].body.data.email).toBe('numbered@example.test');

    // A numbered repeat is its own row: a tick from row 1 is not consent for the email in row 0.
    expect(submit(formA, { 'srfm-email-e1a2b3c4-0': 'numbered@example.test', 'srfm-gdpr-91a2b3c4-1': 'true' })).toHaveLength(0);
    expect(submit(formA, { 'srfm-email-e1a2b3c4-0': 'numbered@example.test', 'srfm-gdpr-91a2b3c4-0': 'true' })).toHaveLength(1);
    expect(submit(formA, { 'srfm-email-e1a2b3c4-1': 'numbered@example.test', 'srfm-gdpr-91a2b3c4-1': 'true' })).toHaveLength(1);
  });

  test('an email supplied by a site filter takes only a tick from outside the repeater rows', () => {
    const repeater = (inner) => `<!-- wp:srfm/repeater {"block_id":"9a9a9a9a","slug":"people","label":"People"} -->${inner}<!-- /wp:srfm/repeater -->`;
    const R = 'srfm-repeater-9a9a9a9a-lbl-UGVvcGxl-people';
    const id = createForm('Filtered email', [GDPR, repeater(block('input', { block_id: '41a2b3c4', slug: 'friend', label: 'Friend' }))].join(''));
    PICK[id] = '91a2b3c4';
    const filter = `add_filter( 'blueworx_datatalks_form_contact', function ( $contact ) {
      $contact['email'] = 'filtered@example.test';
      return $contact;
    } );`;
    try {
      setSettings([id]);
      expect(submit(id, { [R]: { 0: { [KEY.consent]: 'true' } } }, 'accepted', filter)).toHaveLength(0);
      expect(submit(id, { [KEY.consent]: 'true', [R]: { 0: { 'srfm-input-41a2b3c4-lbl-RnJpZW5k-friend': 'x' } } }, 'accepted', filter)).toHaveLength(1);
    } finally {
      delete PICK[id];
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('a consent box in a group counts for the email beside the group in the same repeater row', () => {
    const wrap = (name, attrs, inner) => `<!-- wp:${name} ${JSON.stringify(attrs)} -->${inner}<!-- /wp:${name} -->`;
    const R = 'srfm-repeater-9a9a9a9a-lbl-UGVvcGxl-people';
    const content = wrap('srfm/repeater', { block_id: '9a9a9a9a', slug: 'people', label: 'People' }, EMAIL + wrap('srfm/group', { block_id: '8a8a8a8a', slug: 'extras', label: 'Extras' }, GDPR));
    const id = createForm('Grouped consent', content);
    PICK[id] = '91a2b3c4';
    try {
      setSettings([id]);
      const same = submit(id, { [R]: { 0: { [KEY.email]: 'grp@example.test', 'srfm-group-8a8a8a8a-lbl-RXh0cmFz-extras': { [KEY.consent]: 'true' } } } });
      expect(same).toHaveLength(1);
      expect(same[0].body.data.email).toBe('grp@example.test');
      // The group's tick is in another row.
      expect(
        submit(id, { [R]: { 0: { [KEY.email]: 'grp@example.test' }, 1: { 'srfm-group-8a8a8a8a-lbl-RXh0cmFz-extras': { [KEY.consent]: 'true' } } } })
      ).toHaveLength(0);
    } finally {
      delete PICK[id];
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('a custom block outside SureForms that shares the slug also makes it untrustworthy', () => {
    const box = `<!-- wp:srfm/checkbox ${JSON.stringify({ slug: 'wso-ok', label: 'Send me WSO marketing', required: true })} /-->`;
    const other = '<!-- wp:site/consent {"slug":"wso-ok"} /-->';
    const id = createForm('Foreign twin', [EMAIL, box, other].join(''));
    PICK[id] = 'slug:wso-ok';
    const data = { [KEY.email]: 'foreign@example.test', 'wso-ok': 'on' };
    try {
      setSettings([id]);
      expect(submit(id, data)).toHaveLength(0);
      wpEval(`wp_set_current_user( 1 ); wp_update_post( array( 'ID' => ${id}, 'post_content' => wp_slash( ${JSON.stringify([EMAIL, box].join(''))} ) ) );`);
      expect(submit(id, data)).toHaveLength(1);
    } finally {
      delete PICK[id];
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('a custom block ID that reads like a slug pick cannot stand in for the slug box', () => {
    const offer = `add_filter( 'blueworx_datatalks_form_consent_fields', function ( $fields ) {
      $fields[] = array( 'type' => 'srfm/custom-box', 'block_id' => 'slug:wso-ok', 'slug' => 'by-block', 'label' => 'Send me WSO marketing (block ID)', 'required' => true );
      $fields[] = array( 'type' => 'srfm/custom-slug', 'slug' => 'wso-ok', 'label' => 'Send me WSO marketing (slug)', 'required' => true );
      return $fields;
    } );`;
    const id = createForm('Lookalike ID', EMAIL);
    PICK[id] = 'slug:wso-ok';
    try {
      setSettings([id]);
      expect(submit(id, { [KEY.email]: 'look@example.test', 'srfm-custom-box-slug:wso-ok-lbl-eHg-by-block': 'true' }, 'accepted', offer)).toHaveLength(0);
      expect(submit(id, { [KEY.email]: 'look@example.test', 'wso-ok': 'on' }, 'accepted', offer)).toHaveLength(1);
    } finally {
      delete PICK[id];
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('a form is not sent when its consent box cannot be found in the submission', () => {
    setSettings([formA]);
    wpEval(`update_option( ${JSON.stringify(OPTION)}, array_merge( get_option( ${JSON.stringify(OPTION)} ), array( 'sureforms_consent' => array( ${formA} => 'gone0000' ) ) ) );`);

    expect(submit(formA, SUBMISSION)).toHaveLength(0);
  });

  test('contact about a booking is not an opt-in, and World Squash Federation is not WSO', () => {
    for (const label of [
      'I acknowledge that WSO will contact me to confirm my booking',
      'I agree that WSO will contact me to confirm my booking',
      'WSO may contact me to confirm my booking',
      'I agree to receive news from World Squash Federation',
    ]) {
      expect(sendsWithLabel(label), label).toBe(false);
    }
    expect(sendsWithLabel('I agree to receive news from World Squash Officiating'), 'full name').toBe(true);
  });

  test('a list in one opt-in statement stays together', () => {
    for (const label of [
      'I agree to receive newsletters and event invitations from WSO',
      'I agree to receive news, offers & events from WSO',
      'I agree to receive emails or texts from WSO',
    ]) {
      expect(sendsWithLabel(label), label).toBe(true);
    }
    // A second, separate statement still does not borrow the first one's sender.
    expect(sendsWithLabel('I accept the WSO terms and agree to hear from my club')).toBe(false);
  });

  test('the name sent comes from the same repeater row as the email', () => {
    const repeater = (inner) => `<!-- wp:srfm/repeater {"block_id":"9a9a9a9a","slug":"people","label":"People"} -->${inner}<!-- /wp:srfm/repeater -->`;
    const R = 'srfm-repeater-9a9a9a9a-lbl-UGVvcGxl-people';
    const id = createForm('Names in rows', repeater([FIRST, EMAIL, GDPR].join('')));
    PICK[id] = '91a2b3c4';
    try {
      setSettings([id]);
      // Row 0 holds the email and consent; the only first name is in row 1.
      const other = submit(id, { [R]: { 0: { [KEY.email]: 'a@example.test', [KEY.consent]: 'true' }, 1: { [KEY.first]: 'Grace' } } });
      expect(other).toHaveLength(1);
      expect(other[0].body.data.email).toBe('a@example.test');
      expect(other[0].body.data.first_name || '').toBe('');
      // The name in the email's own row is used.
      const own = submit(id, { [R]: { 0: { [KEY.email]: 'a@example.test', [KEY.consent]: 'true', [KEY.first]: 'Ada' }, 1: { [KEY.first]: 'Grace' } } });
      expect(own).toHaveLength(1);
      expect(own[0].body.data.first_name).toBe('Ada');
    } finally {
      delete PICK[id];
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('an exact block ID wins over a numbered one', () => {
    const offer = `add_filter( 'blueworx_datatalks_form_consent_fields', function ( $fields ) {
      $fields[] = array( 'type' => 'srfm/custom-box', 'block_id' => 'marketing', 'slug' => 'm-one', 'label' => 'Send me WSO marketing', 'required' => true );
      $fields[] = array( 'type' => 'srfm/custom-box', 'block_id' => 'marketing-1', 'slug' => 'm-two', 'label' => 'Send me WSO news', 'required' => true );
      return $fields;
    } );`;
    wpEval(`wp_set_current_user( 1 ); wp_update_post( array( 'ID' => ${formC}, 'post_content' => wp_slash( ${JSON.stringify(EMAIL)} ) ) );`);
    try {
      PICK[formC] = 'marketing';
      setSettings([formC]);
      const second = { [KEY.email]: 'num@example.test', 'srfm-custom-box-marketing-1': 'true' };
      const first = { [KEY.email]: 'num@example.test', 'srfm-custom-box-marketing': 'true' };
      // Ticking "marketing-1" is not ticking "marketing".
      expect(submit(formC, second, 'accepted', offer)).toHaveLength(0);
      expect(submit(formC, first, 'accepted', offer)).toHaveLength(1);
      PICK[formC] = 'marketing-1';
      setSettings([formC]);
      expect(submit(formC, second, 'accepted', offer)).toHaveLength(1);
      expect(submit(formC, first, 'accepted', offer)).toHaveLength(0);
    } finally {
      delete PICK[formC];
      wpEval(`wp_set_current_user( 1 ); wp_update_post( array( 'ID' => ${formC}, 'post_content' => wp_slash( ${JSON.stringify(NO_CONSENT)} ) ) );`);
    }
  });

  test('a slug with a percent sign is saved exactly as offered, through the settings screen', async ({ page }) => {
    const id = createForm('Percent slug', EMAIL);
    const plugin = `<?php add_filter( "blueworx_datatalks_form_consent_fields", function ( $fields, $form_id ) {
  if ( (int) get_option( "blueworx_test_boxes_form" ) !== (int) $form_id ) { return $fields; }
  $fields[] = array( "type" => "srfm/custom-slug", "slug" => "caf%c3%a9", "label" => "Send me WSO marketing", "required" => true );
  return $fields;
}, 10, 2 );`;
    wpEval(
      `wp_mkdir_p( WPMU_PLUGIN_DIR );
      file_put_contents( WPMU_PLUGIN_DIR . '/blueworx-test-boxes.php', base64_decode( '${Buffer.from(plugin).toString('base64')}' ) );
      update_option( 'blueworx_test_boxes_form', ${id} );`
    );
    try {
      setSettings([]);
      await loginAsAdmin(page);
      await page.goto(SCREEN);
      const row = page.locator(`tr[data-form-id="${id}"]`);
      await row.locator('select').selectOption({ label: 'Send me WSO marketing' });
      await row.locator('input[type="checkbox"]').check();
      await page.locator('input#submit').first().click();
      await page.waitForURL(/settings-updated/);

      await expect(row.locator('.blueworx-form-status')).toHaveText('Active');
      expect(readOption(OPTION)).toContain('slug:caf%c3%a9');
      expect(submit(id, { [KEY.email]: 'pct@example.test', 'caf%c3%a9': 'on' })).toHaveLength(1);
    } finally {
      wpEval(
        `@unlink( WPMU_PLUGIN_DIR . '/blueworx-test-boxes.php' ); delete_option( 'blueworx_test_boxes_form' ); wp_delete_post( ${id}, true );`
      );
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

  test('permission must come in the same statement, and booking updates are not marketing', () => {
    for (const label of [
      'I agree to the privacy policy. WSO will email me about my application',
      'I agree to receive booking updates from WSO',
    ]) {
      expect(sendsWithLabel(label), label).toBe(false);
    }
    for (const label of [
      'I agree to receive emails about upcoming events and ticket sales from WSO',
      'I would love to receive the WSO newsletter',
    ]) {
      expect(sendsWithLabel(label), label).toBe(true);
    }
  });

  test('what the person agrees to must be the contact, and only WSO\'s own message has to be marketing', () => {
    for (const label of [
      'I accept the privacy policy, which explains how WSO will contact me about this form',
      'I agree that WSO may contact me about my booking and my club may send me event invitations',
      'WSO might email me about events',
      'I do not agree to receive WSO news',
    ]) {
      expect(sendsWithLabel(label), label).toBe(false);
    }
    for (const label of [
      'I agree to receive the WSO newsletter (we will never share your details)',
      'I consent to WSO sending me marketing emails',
    ]) {
      expect(sendsWithLabel(label), label).toBe(true);
    }
  });

  test('policy wording, refusals in brackets, shared booking details and other senders in one sentence', () => {
    for (const label of [
      'I accept the privacy policy, which explains when WSO may email me about events',
      'I agree to receive WSO newsletters (do not email me)',
      'I agree to receive WSO updates and reminders about my booking',
      'I consent to my club sending me marketing emails and to WSO notifying the organisers of my attendance',
      'I do not consent to WSO newsletters and WSO offers',
    ]) {
      expect(sendsWithLabel(label), label).toBe(false);
    }
    for (const label of [
      'I consent to marketing emails that WSO might send me',
      'I agree to receive the WSO newsletter, and WSO will never share my details',
      'I agree to receive newsletters and booking confirmations from WSO',
    ]) {
      expect(sendsWithLabel(label), label).toBe(true);
    }
  });

  test('flat numbered rows of two repeaters are different rows', () => {
    const repeater = (id, inner) => `<!-- wp:srfm/repeater {"block_id":"${id}","slug":"r-${id}","label":"R"} -->${inner}<!-- /wp:srfm/repeater -->`;
    const apart = createForm('Two repeaters', [repeater('aaaa1111', EMAIL), repeater('bbbb2222', GDPR)].join(''));
    const together = createForm('One repeater', repeater('aaaa1111', [EMAIL, GDPR].join('')));
    PICK[apart] = '91a2b3c4';
    PICK[together] = '91a2b3c4';
    try {
      setSettings([apart, together]);
      const flat = { 'srfm-email-e1a2b3c4-0': 'rows@example.test', 'srfm-gdpr-91a2b3c4-0': 'true' };
      expect(submit(apart, flat)).toHaveLength(0);
      expect(submit(together, flat)).toHaveLength(1);
      expect(submit(together, { 'srfm-email-e1a2b3c4-0': 'rows@example.test', 'srfm-gdpr-91a2b3c4-1': 'true' })).toHaveLength(0);
    } finally {
      delete PICK[apart];
      delete PICK[together];
      wpEval(`wp_delete_post( ${apart}, true ); wp_delete_post( ${together}, true );`);
    }
  });
  test('a note or promise to the reader never cancels an opt-in, and permission has to come from WSO\'s own part', () => {
    for (const label of [
      'I would like to receive WSO newsletters (you can unsubscribe if you no longer wish to receive them)',
      'I would like to receive WSO newsletters (we will not contact you more than once a month)',
      'I accept the privacy policy, which explains how WSO uses my data, and wish to receive WSO newsletters',
      'I accept the privacy policy, which explains how WSO uses my data, and subscribe to WSO news',
    ]) {
      expect(sendsWithLabel(label), label).toBe(true);
    }
    for (const label of [
      "I'd like my club to send me offers, and WSO will email me event updates",
      "I agree to receive WSO emails about my booking and my club's newsletter",
      'I accept the privacy policy, which explains how we use your data, and when WSO may email me about events',
    ]) {
      expect(sendsWithLabel(label), label).toBe(false);
    }
  });
  test('each item of a list keeps its own sender', () => {
    expect(sendsWithLabel('I agree to receive newsletters from WSO and event invitations from my club')).toBe(true);
    expect(sendsWithLabel('I agree to receive newsletters from my club and event invitations from my sponsors')).toBe(false);
  });

  test('two rows with the same email never lend each other a name part', () => {
    const repeater = (inner) => `<!-- wp:srfm/repeater {"block_id":"9a9a9a9a","slug":"people","label":"People"} -->${inner}<!-- /wp:srfm/repeater -->`;
    const R = 'srfm-repeater-9a9a9a9a-lbl-UGVvcGxl-people';
    const id = createForm('Shared email rows', repeater([FIRST, LAST, EMAIL, GDPR].join('')));
    PICK[id] = '91a2b3c4';
    try {
      setSettings([id]);
      const mixed = submit(id, {
        [R]: {
          0: { [KEY.email]: 'shared@example.test', [KEY.consent]: 'true', [KEY.first]: 'Ada' },
          1: { [KEY.email]: 'shared@example.test', [KEY.consent]: 'true', [KEY.last]: 'Lovelace' },
        },
      });
      expect(mixed).toHaveLength(1);
      expect(mixed[0].body.data.first_name || '').toBe('');
      expect(mixed[0].body.data.last_name || '').toBe('');
      // Rows that agree on the name keep it.
      const same = submit(id, {
        [R]: {
          0: { [KEY.email]: 'shared@example.test', [KEY.consent]: 'true', [KEY.first]: 'Ada', [KEY.last]: 'Lovelace' },
          1: { [KEY.email]: 'shared@example.test', [KEY.consent]: 'true', [KEY.first]: 'Ada', [KEY.last]: 'Lovelace' },
        },
      });
      expect(same[0].body.data.first_name).toBe('Ada');
      expect(same[0].body.data.last_name).toBe('Lovelace');
    } finally {
      delete PICK[id];
      wpEval(`wp_delete_post( ${id}, true );`);
    }
  });

  test('a longer block ID that carries a label marker is its own box', () => {
    const offer = `add_filter( 'blueworx_datatalks_form_consent_fields', function ( $fields ) {
      $fields[] = array( 'type' => 'srfm/custom-box', 'block_id' => 'marketing', 'slug' => 'm-one', 'label' => 'Send me WSO marketing', 'required' => true );
      $fields[] = array( 'type' => 'srfm/custom-box', 'block_id' => 'marketing-lbl-extra', 'slug' => 'm-two', 'label' => 'Send me WSO news', 'required' => true );
      return $fields;
    } );`;
    wpEval(`wp_set_current_user( 1 ); wp_update_post( array( 'ID' => ${formC}, 'post_content' => wp_slash( ${JSON.stringify(EMAIL)} ) ) );`);
    try {
      PICK[formC] = 'marketing';
      setSettings([formC]);
      expect(submit(formC, { [KEY.email]: 'lbl@example.test', 'srfm-custom-box-marketing-lbl-extra': 'true' }, 'accepted', offer)).toHaveLength(0);
      expect(submit(formC, { [KEY.email]: 'lbl@example.test', 'srfm-custom-box-marketing': 'true' }, 'accepted', offer)).toHaveLength(1);
      expect(submit(formC, { [KEY.email]: 'lbl@example.test', 'srfm-custom-box-marketing-lbl-eHg-m-one': 'true' }, 'accepted', offer)).toHaveLength(1);
    } finally {
      delete PICK[formC];
      wpEval(`wp_set_current_user( 1 ); wp_update_post( array( 'ID' => ${formC}, 'post_content' => wp_slash( ${JSON.stringify(NO_CONSENT)} ) ) );`);
    }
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
      'srfm-gdpr-91a2b3c4-lbl-Q29uc2VudA-consent': 'true',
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

    expect(
      submit(formA, { [KEY.email]: 'one@example.test', [KEY.billing]: 'two@example.test', [KEY.consent]: 'true' })
    ).toHaveLength(0);
  });

  test('only the form email field is used, and names are sent as submitted', () => {
    setSettings([formA]);

    // An address typed in a notes field is not the sign-up.
    expect(
      submit(formA, { [KEY.email]: '', [KEY.notes]: 'Call me on ref.other@example.test', [KEY.consent]: 'true' })
    ).toHaveLength(0);

    const sent = submit(formA, {
      [KEY.email]: 'oconnor@example.test',
      [KEY.first]: 'Sean',
      [KEY.last]: 'A &amp; B',
      [KEY.consent]: 'true',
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

    const sent = submit(formA, { [KEY.email]: 'member.match@example.test', [KEY.first]: 'Mia', [KEY.consent]: 'true' });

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
    // A required box that only confirms age is not a marketing consent box, so it is not on offer.
    await expect(page.locator(`tr[data-form-id="${formF}"] input[type="checkbox"]`)).toBeDisabled();
    // A box that starts ticked cannot be picked: the form has no usable box, so it stays off.
    await expect(page.locator(`tr[data-form-id="${formG}"] input[type="checkbox"]`)).toBeDisabled();

    // A form ticked without a consent box picked is refused, with a message.
    await rowB.locator('input[type="checkbox"]').check();
    await page.locator('input#submit').first().click();
    await page.waitForURL(/settings-updated/);
    await expect(page.locator('#setting-error-blueworx_form_' + formB)).toContainText('choose its marketing consent checkbox');
    await expect(rowB.locator('.blueworx-form-status')).toHaveText('Inactive');

    // More than one form can be picked, and a form can be taken off again.
    await rowB.locator('select').selectOption('91a2b3c4');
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
