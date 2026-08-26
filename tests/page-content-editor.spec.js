const { test, expect } = require('@playwright/test');
const { loginAsAdmin, readOption, createPageWithShortcode, deletePageBySlug, wpEval } = require('./helpers');

const EDITOR = '/wp-admin/admin.php?page=blueworx-content-edit&content_page=wso_strategy';
const STORAGE_OPTION = 'blueworx_page_content_wso_strategy';
// The page reaches a visitor only through a WordPress page carrying the
// shortcode, so that is where these tests read the front end.
const FRONT = 'strategy-editor-fixture';

// Leaves the field as the test found it, so a failure here cannot leak into
// the geometry suite, which measures the page as shipped.
async function setField(page, fieldId, value) {
  await page.goto(EDITOR);
  await page.fill(`#blueworx-field-${fieldId}`, value);
  await page.click('#submit');
  await expect(page.locator('.notice-success')).toBeVisible();
}

test.describe('page content editor', () => {
  test.beforeAll(async ({ browser }) => {
    createPageWithShortcode(FRONT, 'Strategy editor fixture', '[wso_strategy]');

    const page = await browser.newPage();
    await loginAsAdmin(page);
    await page.goto('/wp-admin/media-new.php?browser-uploader');
    // A jpg, not the svg the brief suggested — WordPress refuses svg uploads
    // by default ("Sorry, you are not allowed to upload this file type"),
    // which left the library empty and the image test starved of a fixture.
    await page.setInputFiles('#async-upload', 'assets/images/strategy-pillar-02.jpg');
    await page.click('#html-upload');
    await page.close();
  });

  test.afterAll(() => {
    deletePageBySlug(FRONT);

    // Unconditionally, not through the editor screen: a test that fails part
    // way through never reaches its own tidy-up, and the overrides it left
    // behind used to leak into the geometry suite — which then reported the
    // design as broken when it was only reading someone else's test copy.
    wpEval("delete_option( 'blueworx_page_content_wso_strategy' );");
  });

  test.beforeEach(async ({ page }) => {
    await loginAsAdmin(page);
  });

  test.afterEach(async ({ page }) => {
    await setField(page, 'hero_title_line_1', '');
  });

  test('an edited headline reaches the front end', async ({ page }) => {
    await setField(page, 'hero_title_line_1', 'Edited by the test.');

    await page.goto(`/${FRONT}/`);
    await expect(page.locator('#bwstrat-hero-title')).toContainText('Edited by the test.');
    await expect(page.locator('#bwstrat-hero-title')).not.toContainText('For referees. For players.');
  });

  test('clearing the field restores the shipped default', async ({ page }) => {
    await setField(page, 'hero_title_line_1', 'Temporary.');
    await setField(page, 'hero_title_line_1', '');

    await page.goto(`/${FRONT}/`);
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

    await page.goto(`/${FRONT}/`);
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

    await page.goto(`/${FRONT}/`);
    const button = page.locator('.bwstrat-hero .bwstrat-btn').first();
    await expect(button).toHaveText('Read it now');
    await expect(button).toHaveAttribute('href', 'https://example.org/strategy.pdf');

    await setButton(page, 'btn_hero_1', HERO_BTN1_DEFAULT_LABEL, HERO_BTN1_DEFAULT_URL);
  });

  test('a button with no link stays greyed out rather than dead', async ({ page }) => {
    await setButton(page, 'btn_hero_1', 'No link yet', '');

    await page.goto(`/${FRONT}/`);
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

    await page.goto(`/${FRONT}/`);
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

  async function setButtonVisible(page, fieldIds, visible) {
    await page.goto(EDITOR);
    for (const fieldId of fieldIds) {
      await page.setChecked(`#blueworx-field-${fieldId}-visible`, visible);
    }
    await page.click('#submit');
    await expect(page.locator('.notice-success')).toBeVisible();
  }

  test('a button switched off in the editor stops appearing on the page', async ({ page }) => {
    await setButtonVisible(page, ['btn_delivers_1'], false);

    await page.goto(`/${FRONT}/`);
    await expect(page.locator('.bwstrat-delivers .bwstrat-btn')).toHaveCount(0);
    // Only that button: the rest of the page is untouched.
    await expect(page.locator('.bwstrat-closing .bwstrat-btn')).toHaveCount(2);

    await setButtonVisible(page, ['btn_delivers_1'], true);

    await page.goto(`/${FRONT}/`);
    await expect(page.locator('.bwstrat-delivers .bwstrat-btn')).toHaveCount(1);
  });

  test('a row with every button switched off leaves no empty gap behind', async ({ page }) => {
    // An empty <p class="bwstrat-actions"> would still carry the design's
    // spacing, so the whole row has to go, not just the buttons inside it.
    await setButtonVisible(page, ['btn_closing_1', 'btn_closing_2'], false);

    await page.goto(`/${FRONT}/`);
    await expect(page.locator('.bwstrat-closing .bwstrat-actions')).toHaveCount(0);

    await setButtonVisible(page, ['btn_closing_1', 'btn_closing_2'], true);

    await page.goto(`/${FRONT}/`);
    await expect(page.locator('.bwstrat-closing .bwstrat-btn')).toHaveCount(2);
  });

  test('the switch shows the state actually in force when the screen reopens', async ({ page }) => {
    await page.goto(EDITOR);
    // Everything ships switched on, so a page nobody has edited shows every
    // switch ticked — the state that matches what the front end renders.
    await expect(page.locator('#blueworx-field-btn_hero_1-visible')).toBeChecked();

    await setButtonVisible(page, ['btn_hero_1'], false);

    await page.goto(EDITOR);
    await expect(page.locator('#blueworx-field-btn_hero_1-visible')).not.toBeChecked();
    // Switching a button off must not disturb its wording or its link.
    await expect(page.locator('#blueworx-field-btn_hero_1-label')).toHaveValue(HERO_BTN1_DEFAULT_LABEL);
    await expect(page.locator('#blueworx-field-btn_hero_1-url')).toHaveValue(HERO_BTN1_DEFAULT_URL);

    await setButtonVisible(page, ['btn_hero_1'], true);
  });

  // The picker writes the attachment id into a type="hidden" input, which
  // Playwright's fill() refuses to act on (hidden elements never pass its
  // visibility check). Setting the value directly on the DOM node is the
  // same outcome the picker itself achieves.
  async function setHiddenImageField(page, fieldId, value) {
    await page.locator(`#blueworx-field-${fieldId}`).evaluate((el, v) => {
      el.value = v;
    }, value);
  }

  test('a chosen image replaces the shipped one, and a deleted one falls back', async ({ page }) => {
    // The media modal is JS-heavy and slow on the harness, so the test sets the
    // hidden id field directly — the same value the picker writes.
    await page.goto(EDITOR);
    const attachmentId = await page.evaluate(async () => {
      const res = await fetch('/wp-json/wp/v2/media?per_page=1', { credentials: 'same-origin' });
      const items = await res.json();
      return items.length ? items[0].id : 0;
    });
    // beforeAll uploads an attachment, so a missing one here is a real
    // failure, not a reason to skip — a skipped test is not a passing test.
    expect(attachmentId).toBeTruthy();

    await setHiddenImageField(page, 'img_pillar_1', String(attachmentId));
    await page.click('#submit');
    await expect(page.locator('.notice-success')).toBeVisible();

    await page.goto(`/${FRONT}/`);
    const src = await page.locator('.bwstrat-pillar:nth-child(1) img').getAttribute('src');
    expect(src).not.toContain('strategy-pillar-01.jpg');

    // An id that no longer resolves must not blank the page.
    await page.goto(EDITOR);
    await setHiddenImageField(page, 'img_pillar_1', '999999');
    await page.click('#submit');

    await page.goto(`/${FRONT}/`);
    await expect(page.locator('.bwstrat-pillar:nth-child(1) img')).toHaveAttribute('src', /strategy-pillar-01\.jpg/);

    await page.goto(EDITOR);
    await setHiddenImageField(page, 'img_pillar_1', '');
    await page.click('#submit');
  });

  test('the editor screen enqueues the media library and the picker script', async ({ page }) => {
    // Regression test: this screen's enqueue gate used to compare against a
    // hand-built hook string ('blueworx-content_page_blueworx-content-edit')
    // that WordPress never actually generates — it derives a submenu's hook
    // from the parent menu's TITLE ("Content"), not its slug, so the real
    // hook is 'content_page_blueworx-content-edit'. wp_enqueue_media() and
    // the picker script silently never ran, and "Choose image" did nothing.
    // The image test above can't catch this because it sets the hidden
    // field's value directly and never depends on the script being loaded.
    await page.goto(EDITOR);

    await expect(page.locator('script[src*="admin-content-editor.js"]')).toHaveCount(1);

    const mediaIsAvailable = await page.evaluate(() => typeof window.wp !== 'undefined' && typeof window.wp.media === 'function');
    expect(mediaIsAvailable).toBe(true);
  });

  test('the clear button empties the hidden field and the preview', async ({ page }) => {
    // Exercises the real picker script's clear handler without driving the
    // media modal, which is JS-heavy and not worth automating here — this
    // and the enqueue test above cover the wiring that actually shipped
    // broken (the script never loading), without the modal's fragility.
    await page.goto(EDITOR);
    await setHiddenImageField(page, 'img_pillar_1', '123');

    await page.click('.blueworx-clear-image[data-field="img_pillar_1"]');

    await expect(page.locator('#blueworx-field-img_pillar_1')).toHaveValue('');
    await expect(page.locator('#blueworx-preview-img_pillar_1')).toBeEmpty();

    // Leave the field as the test found it.
    await page.click('#submit');
  });

  test('a field the page never declared is not stored', async ({ page }) => {
    await page.goto(EDITOR);
    await page.evaluate(() => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'blueworx_content[not_a_real_field]';
      input.value = 'should never be stored';
      document.querySelector('form').appendChild(input);
    });
    await page.click('#submit');
    await expect(page.locator('.notice-success')).toBeVisible();

    // Nothing renders an unknown id, so a front-end (or edit-screen) assertion
    // alone can't tell a real allowlist apart from a save that blindly copied
    // $_POST — both would look identical from there. Reading the stored option
    // back is what actually proves the allowlist ran: an undeclared key must
    // never reach storage in the first place.
    const stored = readOption(STORAGE_OPTION);
    expect(stored).not.toContain('not_a_real_field');
    expect(stored).not.toContain('should never be stored');

    await page.goto(`/${FRONT}/`);
    await expect(page.locator('body')).not.toContainText('should never be stored');
  });

  // A signed-out visitor is turned away by WordPress's own login wall, before
  // any of this plugin's code runs — so a test for that asserts nothing about
  // us and passes with our own checks deleted. The one below exercises OUR
  // guard instead: a save
  // request that reaches admin-post.php authenticated, but without a nonce
  // check_admin_referer() accepts, must be refused and must store nothing.
  test('a save request with an invalid nonce is refused and stores nothing', async ({ page }) => {
    const before = readOption(STORAGE_OPTION);

    const response = await page.request.post('/wp-admin/admin-post.php', {
      form: {
        action: 'blueworx_save_page_content',
        content_page: 'wso_strategy',
        _wpnonce: 'not-a-real-nonce',
        'blueworx_content[hero_title_line_1]': 'Should never be saved.',
      },
    });

    expect(response.status()).toBe(403);
    expect(await response.text()).toContain('The link you followed has expired.');

    const after = readOption(STORAGE_OPTION);
    expect(after).toBe(before);
    expect(after).not.toContain('Should never be saved.');
  });
});
