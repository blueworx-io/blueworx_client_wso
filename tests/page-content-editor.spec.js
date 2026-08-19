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

    await setButton(page, 'btn_hero_1', '', '');
  });

  test('a button with no link stays greyed out rather than dead', async ({ page }) => {
    await setButton(page, 'btn_hero_1', 'No link yet', '');

    await page.goto('/wso-strategy/');
    const button = page.locator('.bwstrat-hero .bwstrat-btn').first();
    await expect(button).toHaveText('No link yet');
    await expect(button).toHaveClass(/bwstrat-btn--disabled/);
    await expect(button).toHaveAttribute('aria-disabled', 'true');

    await setButton(page, 'btn_hero_1', '', '');
  });
});
