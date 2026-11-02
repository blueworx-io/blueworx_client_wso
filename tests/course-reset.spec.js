const { test, expect } = require('@playwright/test');
const { wpEval, createPageWithShortcode, deletePageBySlug } = require('./helpers');

// Referees reset a course they have passed so they can take it again and get
// a certificate with the new date. LearnDash is a paid plugin, so the harness
// cannot download it; these specs drive the completion record LearnDash
// stores on the user (course_completed_<id>), which is what the certificate,
// the banners and this panel all read.

const SLUG = 'course-reset-test';
const REFEREE = 'course-reset-referee';
const REFEREE_PASS = 'course-reset-pw-123';
const PASSED = 1802; // WSO Level 1 – Club
const NOT_TAKEN = 2039; // WSO Level 2 – Tournament

function refereeId() {
  return Number(wpEval(`$u = get_user_by( 'login', ${JSON.stringify(REFEREE)} ); echo $u ? $u->ID : 0;`).trim());
}

function completedOn(courseId) {
  return wpEval(`echo get_user_meta( ${refereeId()}, 'course_completed_${courseId}', true );`).trim();
}

async function loginAsReferee(page) {
  await page.goto('/wp-login.php');
  await page.fill('#user_login', REFEREE);
  await page.fill('#user_pass', REFEREE_PASS);
  await page.click('#wp-submit');
  await page.waitForURL((url) => !url.pathname.endsWith('wp-login.php'));
}

test.describe('Course reset panel', () => {
  test.beforeAll(() => {
    createPageWithShortcode(SLUG, 'Course reset test', '[wso_course_reset]');
    wpEval(
      `if ( ! get_user_by( 'login', ${JSON.stringify(REFEREE)} ) ) {
        wp_insert_user( array(
          'user_login' => ${JSON.stringify(REFEREE)},
          'user_pass'  => ${JSON.stringify(REFEREE_PASS)},
          'user_email' => 'course-reset-referee@example.test',
          'role'       => 'subscriber',
        ) );
      }`
    );
  });

  test.beforeEach(() => {
    wpEval(
      `$id = ${refereeId()};
      update_user_meta( $id, 'course_completed_${PASSED}', 1700000000 );
      delete_user_meta( $id, 'course_completed_${NOT_TAKEN}' );`
    );
  });

  test.afterAll(() => {
    deletePageBySlug(SLUG);
    wpEval(
      `require_once ABSPATH . 'wp-admin/includes/user.php';
      $u = get_user_by( 'login', ${JSON.stringify(REFEREE)} );
      if ( $u ) { wp_delete_user( $u->ID ); }`
    );
  });

  test('shows nothing to a visitor who is not signed in', async ({ page }) => {
    await page.goto(`/${SLUG}/`);
    await expect(page.locator('.bw-course-reset')).toHaveCount(0);
  });

  test('lists only the courses the referee has passed', async ({ page }) => {
    await loginAsReferee(page);
    await page.goto(`/${SLUG}/`);

    const panel = page.locator('.bw-course-reset');
    await expect(panel).toContainText('WSO Level 1 – Club');
    await expect(panel).not.toContainText('WSO Level 2 – Tournament');
    await expect(panel.getByRole('button', { name: /Reset WSO Level 1/ })).toBeVisible();
  });

  test('resetting a course clears the pass so it can be taken again', async ({ page }) => {
    await loginAsReferee(page);
    await page.goto(`/${SLUG}/`);

    page.once('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: /Reset WSO Level 1/ }).click();

    await expect(page.locator('.bw-course-reset')).toContainText('has been reset');
    await expect(page.getByRole('button', { name: /Reset WSO Level 1/ })).toHaveCount(0);
    expect(completedOn(PASSED)).toBe('');
  });

  test('saying no at "are you sure" leaves the course alone', async ({ page }) => {
    await loginAsReferee(page);
    await page.goto(`/${SLUG}/`);

    page.once('dialog', (dialog) => dialog.dismiss());
    await page.getByRole('button', { name: /Reset WSO Level 1/ }).click();

    await expect(page.locator('.bw-course-reset')).toContainText('WSO Level 1 – Club');
    expect(completedOn(PASSED)).toBe('1700000000');
  });

  test('a reset request without a valid security token is ignored', async ({ page }) => {
    await loginAsReferee(page);
    await page.goto(`/${SLUG}/`);

    await page.evaluate(() => {
      document.querySelector('.bw-course-reset input[name="_wpnonce"]').value = 'forged';
      document.querySelector('.bw-course-reset form').submit();
    });
    await page.waitForLoadState();

    expect(completedOn(PASSED)).toBe('1700000000');
  });
});
