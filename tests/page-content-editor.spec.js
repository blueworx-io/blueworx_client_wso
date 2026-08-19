const { test, expect } = require('@playwright/test');
const { loginAsAdmin } = require('./helpers');

const EDITOR = '/wp-admin/admin.php?page=blueworx-content-edit&content_page=wso_strategy';

// Leaves the field as the test found it, so a failure here cannot leak into
// the geometry suite, which measures the page as shipped.
async function setField(page, fieldId, value) {
  await page.goto(EDITOR);
  await page.fill(`#blueworx-field-${fieldId}`, value);
  await page.click('#submit');
  await expect(page.locator('.notice-success')).toBeVisible();
}

test.describe('page content editor', () => {
  test.beforeEach(async ({ page }) => {
    await loginAsAdmin(page);
  });

  test.afterEach(async ({ page }) => {
    await setField(page, 'hero_title_line_1', '');
  });

  test('an edited headline reaches the front end', async ({ page }) => {
    await setField(page, 'hero_title_line_1', 'Edited by the test.');

    await page.goto('/wso-strategy/');
    await expect(page.locator('#bwstrat-hero-title')).toContainText('Edited by the test.');
    await expect(page.locator('#bwstrat-hero-title')).not.toContainText('For referees. For players.');
  });

  test('clearing the field restores the shipped default', async ({ page }) => {
    await setField(page, 'hero_title_line_1', 'Temporary.');
    await setField(page, 'hero_title_line_1', '');

    await page.goto('/wso-strategy/');
    await expect(page.locator('#bwstrat-hero-title')).toContainText('For referees. For players.');
  });

  test('a field in each section can be edited', async ({ page }) => {
    const edits = [
      ['vision_statement', 'A new vision statement.', '#bwstrat-vision-title'],
      ['pillar_3_title', 'Renamed pillar.', '.bwstrat-pillar:nth-child(3) .bwstrat-pillar__title'],
      ['deliverable_2_body', 'A new delivery line.', '.bwstrat-timeline__item:nth-child(2) .bwstrat-timeline__body'],
      ['closing_lede', 'A new closing line.', '.bwstrat-closing__lede'],
    ];

    for (const [fieldId, value] of edits) {
      await setField(page, fieldId, value);
    }

    await page.goto('/wso-strategy/');
    for (const [, value, selector] of edits) {
      await expect(page.locator(selector)).toContainText(value);
    }

    for (const [fieldId] of edits) {
      await setField(page, fieldId, '');
    }
  });

  // btn_hero_1's shipped values — used to genuinely revert the button after a
  // test, not blank it. A blank box is now a deliberate "clear this link"
  // signal (see class-blueworx-page-content.php: button()), so retyping the
  // exact shipped text is what makes the override stop existing again.
  const HERO_BTN1_DEFAULT_LABEL = 'Read the strategy';
  const HERO_BTN1_DEFAULT_URL = '#wso-strategy-priorities';

  async function setButton(page, fieldId, label, url) {
    await page.goto(EDITOR);
    await page.fill(`#blueworx-field-${fieldId}-label`, label);
    await page.fill(`#blueworx-field-${fieldId}-url`, url);
    await page.click('#submit');
    await expect(page.locator('.notice-success')).toBeVisible();
  }

  test('a button takes a new label and link', async ({ page }) => {
    await setButton(page, 'btn_hero_1', 'Read it now', 'https://example.org/strategy.pdf');

    await page.goto('/wso-strategy/');
    const button = page.locator('.bwstrat-hero .bwstrat-btn').first();
    await expect(button).toHaveText('Read it now');
    await expect(button).toHaveAttribute('href', 'https://example.org/strategy.pdf');

    await setButton(page, 'btn_hero_1', HERO_BTN1_DEFAULT_LABEL, HERO_BTN1_DEFAULT_URL);
  });

  test('a button with no link stays greyed out rather than dead', async ({ page }) => {
    await setButton(page, 'btn_hero_1', 'No link yet', '');

    await page.goto('/wso-strategy/');
    const button = page.locator('.bwstrat-hero .bwstrat-btn').first();
    await expect(button).toHaveText('No link yet');
    await expect(button).toHaveClass(/bwstrat-btn--disabled/);
    await expect(button).toHaveAttribute('aria-disabled', 'true');

    await setButton(page, 'btn_hero_1', HERO_BTN1_DEFAULT_LABEL, HERO_BTN1_DEFAULT_URL);
  });

  test('a never-edited button shows its shipped link on the edit screen', async ({ page }) => {
    // The regression this guards: the URL box used to be pre-filled from the
    // raw stored value, which is empty for a button nobody has touched yet —
    // even though the button is live on the front end with a real link.
    await page.goto(EDITOR);
    await expect(page.locator('#blueworx-field-btn_hero_1-label')).toHaveValue(HERO_BTN1_DEFAULT_LABEL);
    await expect(page.locator('#blueworx-field-btn_hero_1-url')).toHaveValue(HERO_BTN1_DEFAULT_URL);
  });

  test('editing only a button label leaves its link intact', async ({ page }) => {
    await page.goto(EDITOR);
    await page.fill('#blueworx-field-btn_hero_1-label', 'New label only');
    // The URL box is left as the screen pre-filled it — the shipped link —
    // not retyped, exactly as an admin who only meant to change the wording
    // would leave it.
    await page.click('#submit');
    await expect(page.locator('.notice-success')).toBeVisible();

    await page.goto('/wso-strategy/');
    const button = page.locator('.bwstrat-hero .bwstrat-btn').first();
    await expect(button).toHaveText('New label only');
    await expect(button).toHaveAttribute('href', HERO_BTN1_DEFAULT_URL);
    await expect(button).not.toHaveClass(/bwstrat-btn--disabled/);

    await setButton(page, 'btn_hero_1', HERO_BTN1_DEFAULT_LABEL, HERO_BTN1_DEFAULT_URL);
  });

  test('reopening the edit screen after a save shows the values actually in force', async ({ page }) => {
    await setButton(page, 'btn_hero_1', 'Reopen check', 'https://example.org/reopen.pdf');

    await page.goto(EDITOR);
    await expect(page.locator('#blueworx-field-btn_hero_1-label')).toHaveValue('Reopen check');
    await expect(page.locator('#blueworx-field-btn_hero_1-url')).toHaveValue('https://example.org/reopen.pdf');

    await setButton(page, 'btn_hero_1', HERO_BTN1_DEFAULT_LABEL, HERO_BTN1_DEFAULT_URL);
  });
});
