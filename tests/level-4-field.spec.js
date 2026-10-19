const crypto = require('crypto');
const { test, expect } = require('@playwright/test');
const {
  loginAsAdmin,
  wpEval,
  createPageWithShortcode,
  deletePageBySlug,
  activateAcf,
  deactivateAcf,
} = require('./helpers');

// "Level 4 Approved" decides who may buy Level 4 subscriptions, so it is an
// admin decision. The live form showed it to every referee, who could tick it
// and save. These specs build the same shape of form — an ACF user field group
// rendered by [my_acf_user_form] — and check it from both sides.

const SLUG = 'level-4-field-test';
const GROUP_KEY = 'group_bw_test_level4';
const LEVEL_4_KEY = 'field_bw_test_level4';
const REFEREE_LOGIN = 'level4-test-referee';
const REFEREE_PASS = `level4-test-${crypto.randomUUID()}`;

let groupId;
let refereeId;

function level4Value() {
  return wpEval(`echo get_user_meta( ${refereeId}, 'level_4_approved', true );`).trim();
}

async function loginAsReferee(page) {
  await page.goto('/wp-login.php');
  await page.fill('#user_login', REFEREE_LOGIN);
  await page.fill('#user_pass', REFEREE_PASS);
  await page.click('#wp-submit');
  await page.waitForLoadState();
}

test.describe('Level 4 Approved field', () => {
  test.beforeAll(() => {
    // The first run downloads ACF.
    test.setTimeout(300_000);
    activateAcf();

    groupId = Number(
      wpEval(
        `$old = acf_get_field_group( '${GROUP_KEY}' );
        if ( $old ) { acf_delete_field_group( $old['ID'] ); }
        $group = acf_import_field_group( array(
          'key'      => '${GROUP_KEY}',
          'title'    => 'Referee Details (test)',
          'fields'   => array(
            array( 'key' => 'field_bw_test_country', 'label' => 'Country', 'name' => 'country', 'type' => 'text' ),
            array( 'key' => '${LEVEL_4_KEY}', 'label' => 'Level 4 Approved', 'name' => 'level_4_approved', 'type' => 'true_false', 'message' => 'Is this user eligible for Level 4 Subscriptions', 'ui' => 0 ),
          ),
          'location' => array( array( array( 'param' => 'user_form', 'operator' => '==', 'value' => 'all' ) ) ),
        ) );
        echo (int) $group['ID'];`
      ).trim()
    );

    // The profile fields the site insists on are filled in, so the referee is
    // not sent off to finish their profile before reaching the test page.
    refereeId = Number(
      wpEval(
        `$old = get_user_by( 'login', '${REFEREE_LOGIN}' );
        if ( $old ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $old->ID ); }
        $id = wp_insert_user( array(
          'user_login' => '${REFEREE_LOGIN}',
          'user_pass'  => '${REFEREE_PASS}',
          'user_email' => '${REFEREE_LOGIN}@example.test',
          'role'       => 'subscriber',
        ) );
        foreach ( array( 'federation' => 'England Squash', 'country' => 'England', 'date_of_birth' => '19900101', 'gender' => 'Prefer not to say' ) as $k => $v ) {
          update_user_meta( $id, $k, $v );
        }
        echo (int) $id;`
      ).trim()
    );

    deletePageBySlug(SLUG);
    createPageWithShortcode(SLUG, 'Level 4 field test', `[my_acf_user_form field_group="${groupId}"]`);
  });

  test.afterAll(() => {
    deletePageBySlug(SLUG);
    wpEval(
      `require_once ABSPATH . 'wp-admin/includes/user.php';
      wp_delete_user( ${refereeId} );
      acf_delete_field_group( ${groupId} );`
    );
    deactivateAcf();
  });

  test('referees do not see it on the profile form', async ({ page }) => {
    await loginAsReferee(page);
    await page.goto(`/${SLUG}/`);

    // The rest of the form is still there — only the Level 4 box is gone.
    await expect(page.locator('.acf-form')).toBeVisible();
    await expect(page.getByText('Country', { exact: true })).toBeVisible();
    await expect(page.getByText('Level 4 Approved')).toHaveCount(0);
  });

  test('admins do not see it on the profile form either', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(`/${SLUG}/`);

    await expect(page.locator('.acf-form')).toBeVisible();
    await expect(page.getByText('Country', { exact: true })).toBeVisible();
    await expect(page.getByText('Level 4 Approved')).toHaveCount(0);
  });

  test('a referee cannot approve themselves by sending the field anyway', async ({ page }) => {
    await loginAsReferee(page);
    await page.goto(`/${SLUG}/`);

    // What a referee could add with the browser's developer tools.
    await page.evaluate((key) => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = `acf[${key}]`;
      input.value = '1';
      document.querySelector('.acf-form').appendChild(input);
    }, LEVEL_4_KEY);
    await page.locator('.acf-form [type="submit"]').click();
    await page.waitForURL(/updated=true/);

    expect(level4Value()).not.toBe('1');
  });

  test('admins can still set it on the user’s wp-admin page', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(`/wp-admin/user-edit.php?user_id=${refereeId}`);

    const box = page.getByLabel('Is this user eligible for Level 4 Subscriptions');
    await expect(box).toBeVisible();
    await box.check();
    await page.click('#submit');
    await page.waitForURL(/updated=1/);

    expect(level4Value()).toBe('1');
  });
});
