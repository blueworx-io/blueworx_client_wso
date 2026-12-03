const { test, expect } = require('@playwright/test');
const {
  createPageWithBlocks,
  blockMarkup,
  deletePageBySlug,
  openEditor,
  wpEval,
  activateWpOrgPlugin,
  deactivateWpOrgPlugin,
} = require('./helpers');

// The request section's settings: a dropdown of SureForms forms by name, saved as the form's ID.

const REQUEST = {
  anchor: 'request',
  heading: 'REQUEST A WORKSHOP',
  formId: 0,
  buttonLabel: 'Enquire now',
  buttonUrl: '/contact/',
};

// Selects the request block in the editor so its settings show in the sidebar.
async function selectRequestBlock(page) {
  await page.evaluate(() => {
    const be = wp.data.select('core/block-editor');
    const block = be.getBlocks().find((b) => b.name === 'wso/section-request');
    wp.data.dispatch('core/block-editor').selectBlock(block.clientId);
    const edit = wp.data.dispatch('core/edit-post');
    if (edit && edit.openGeneralSidebar) {
      edit.openGeneralSidebar('edit-post/block');
    }
  });
}

function requestFormId(page) {
  return page.evaluate(
    () => wp.data.select('core/block-editor').getBlocks().find((b) => b.name === 'wso/section-request').attributes.formId
  );
}

test.describe('Request section form dropdown, SureForms off', () => {
  const slug = 'blocks-request-picker-off';

  test.beforeAll(() => {
    createPageWithBlocks(slug, 'Request picker off', blockMarkup('wso/section-request', { ...REQUEST, formId: 42 }));
  });
  test.afterAll(() => deletePageBySlug(slug));

  test('shows a short note instead of the dropdown, and keeps the saved ID', async ({ page }) => {
    await openEditor(page, slug);
    await selectRequestBlock(page);
    await expect(page.locator('.wso-form-picker-note')).toContainText('SureForms is switched off');
    await expect(page.getByLabel('SureForms form')).toHaveCount(0);
    expect(await requestFormId(page)).toBe(42);
  });
});

test.describe('Request section form dropdown, SureForms on', () => {
  const slug = 'blocks-request-picker-on';
  let formId = 0;
  let otherId = 0;
  let dupeId = 0;
  let privateId = 0;
  let markupId = 0;

  test.beforeAll(() => {
    test.setTimeout(300000);
    activateWpOrgPlugin('sureforms', 'sureforms/sureforms.php', `update_option( '__srfm_do_redirect', false );`);
    const make = (title, status = 'publish') =>
      parseInt(
        wpEval(
          `echo (int) wp_insert_post( array(
            'post_type'    => 'sureforms_form',
            'post_status'  => ${JSON.stringify(status)},
            'post_title'   => ${JSON.stringify(title)},
            'post_content' => '<!-- wp:srfm/input {"block_id":"pk${title.length}a","label":"Organisation"} /-->',
          ) );`
        ).trim(),
        10
      );
    formId = make('Picker workshop request');
    otherId = make('Picker A & B');
    dupeId = make('Picker A & B');
    privateId = make('Picker private form', 'private');
    markupId = make('Picker &lt;!--&lt;script&gt; form');
    // A page that still holds an ID someone typed, which is not a form on this site.
    createPageWithBlocks(slug, 'Request picker on', blockMarkup('wso/section-request', { ...REQUEST, formId: 987654 }));
  });

  test.afterAll(() => {
    deletePageBySlug(slug);
    wpEval(`wp_delete_post( ${formId}, true ); wp_delete_post( ${otherId}, true ); wp_delete_post( ${dupeId}, true ); wp_delete_post( ${privateId}, true ); wp_delete_post( ${markupId}, true );`);
    deactivateWpOrgPlugin('sureforms/sureforms.php');
  });

  test('lists the forms by name, picks one, and saves its ID', async ({ page }) => {
    expect(formId).toBeGreaterThan(0);
    await openEditor(page, slug);
    await selectRequestBlock(page);

    const select = page.getByLabel('SureForms form');
    await expect(select).toBeVisible();
    // The two same-named forms may come in either order.
    const labels = (await select.locator('option').allTextContents()).map((t) => t.trim());
    expect(labels).toEqual(
      expect.arrayContaining([
        'No form: show the button instead',
        `Picker A & B (form ${otherId})`,
        `Picker A & B (form ${dupeId})`,
        'Picker workshop request',
        'Form 987654 (not in the list)',
      ])
    );
    expect(labels).toContain('Picker <!--<script> form');
    await expect(select.locator('option', { hasText: 'Picker private form' })).toHaveCount(0);
    // Still on the typed ID until someone chooses.
    expect(await requestFormId(page)).toBe(987654);

    await select.selectOption({ label: 'Picker workshop request' });
    expect(await requestFormId(page)).toBe(formId);

    await select.selectOption({ label: 'No form: show the button instead' });
    expect(await requestFormId(page)).toBe(0);
  });

  test('form names reach the editor script with angle brackets and ampersands encoded', () => {
    // Read the script WordPress prints ahead of the editor script: a raw "<!--<script>" in a name
    // would put the browser in a state where the closing </script> is swallowed.
    const printed = wpEval(
      `wp_set_current_user( 1 ); wp_register_script( 'wso-blocks-editor', '' );
      ( new BlueWorx_Blocks() )->print_form_choices();
      echo implode( "\n", (array) wp_scripts()->get_data( 'wso-blocks-editor', 'before' ) );`
    );
    expect(printed).toContain('wsoFormChoices');
    expect(printed).toContain('Picker');
    expect(printed).not.toContain('<');
    expect(printed).not.toContain('&');
  });

  test('a picked form is saved with the page and shown on the front', async ({ page }) => {
    await openEditor(page, slug);
    await selectRequestBlock(page);
    await page.getByLabel('SureForms form').selectOption({ label: 'Picker workshop request' });
    await page.evaluate(() => wp.data.dispatch('core/editor').savePost());
    await page.waitForFunction(() => !wp.data.select('core/editor').isSavingPost() && !wp.data.select('core/editor').isEditedPostDirty());

    const saved = wpEval(
      `$p = get_page_by_path( ${JSON.stringify(slug)} ); echo $p->post_content;`
    );
    expect(saved).toContain(`"formId":${formId}`);

    await page.goto(`/${slug}/`);
    const s = page.locator('.wso-request');
    await expect(s.locator('.wso-request__form form')).toHaveCount(1);
    await expect(s.locator('.wso-request__form')).toContainText('Organisation');
    await expect(s.locator('a.wso-button')).toHaveCount(0);
  });
});
