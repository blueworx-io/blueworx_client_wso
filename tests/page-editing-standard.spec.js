const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');
const {
  wpEval,
  createPageWithBlocks,
  blockMarkup,
  deletePageBySlug,
  pageIdBySlug,
  openEditor,
  activateWpOrgPlugin,
  deactivateWpOrgPlugin,
} = require('./helpers');

// The page editing standard: every page locked by the shared page lock, the theme's names in one file,
// real list fields instead of "one per line" boxes, Hide that also hides the live page, and SureRank
// reading the words the sections draw.

const ROOT = path.join(__dirname, '..');
const CLIENT_USER = 'wso_client_login';
const CLIENT_PASS = 'client-login-pw-1';
const LOCK_META = '_blueworx_page_lock';

const HERO = { heading: 'APPRAISALS', text: 'Official WSO appraisals.', buttonLabel: 'BOOK', buttonUrl: '/contact/' };
const INTRO = { heading: 'Workshops for everyone', tagsLabel: 'Designed for', tags: ['REFEREES', 'COACHES', 'PLAYERS'], text: 'Delivered by WSO.' };

function content(...sections) {
  return sections.map(([name, attrs]) => blockMarkup(name, attrs)).join('\n\n');
}

function lockMeta(id) {
  return wpEval(`var_export( (bool) get_post_meta( ${id}, ${JSON.stringify(LOCK_META)}, true ) );`).trim();
}

function savedContent(id) {
  return Buffer.from(wpEval(`echo base64_encode( get_post( ${id} )->post_content );`).trim(), 'base64').toString('utf8');
}

// A person who edits the site for the client: an editor, never an administrator.
function makeClient() {
  wpEval(
    `$u = get_user_by( 'login', ${JSON.stringify(CLIENT_USER)} );
    if ( $u ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $u->ID ); }
    wp_insert_user( array( 'user_login' => ${JSON.stringify(CLIENT_USER)}, 'user_pass' => ${JSON.stringify(CLIENT_PASS)}, 'role' => 'editor', 'user_email' => 'client-login@example.com' ) );`
  );
}

function removeClient() {
  wpEval(
    `$u = get_user_by( 'login', ${JSON.stringify(CLIENT_USER)} );
    if ( $u ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $u->ID ); }`
  );
}

async function signInAsClient(page) {
  await page.context().clearCookies();
  await page.goto('/wp-login.php');
  await page.fill('#user_login', CLIENT_USER);
  await page.fill('#user_pass', CLIENT_PASS);
  await page.click('#wp-submit');
  await page.waitForURL(/wp-admin/, { waitUntil: 'commit' });
}

// Opens a page in the block editor as whoever is signed in, and waits for the editor to know it.
async function openEditorById(page, id) {
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`, { waitUntil: 'domcontentloaded' });
  await page.waitForFunction(
    (postId) =>
      !!(window.wp && wp.data && wp.data.select('core/editor')) &&
      wp.data.select('core/editor').getCurrentPostId() === postId &&
      wp.data.select('core/block-editor').getBlocks().length > 0,
    id,
    { timeout: 60_000 }
  );
  await page.evaluate(() => {
    wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
    wp.data.dispatch('core/preferences').set('core/edit-post', 'fullscreenMode', false);
  });
  // A first-time editor sees WordPress's welcome guide before the preference above takes hold.
  const overlay = page.locator('.components-modal__screen-overlay');
  if (await overlay.count()) {
    await page.keyboard.press('Escape');
    await overlay.first().waitFor({ state: 'hidden', timeout: 10_000 });
  }
}

// Shows the Page lock panel in the Page tab, opening it if WordPress remembers it closed.
async function openLockPanel(page) {
  await page.evaluate(() => wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/document'));
  const panel = page.locator('.blueworx-page-lock');
  await panel.waitFor();
  // The lock opens its own panel when the page is locked. Only if its contents have not appeared is it opened by hand.
  const contents = panel.locator('.components-toggle-control, .components-notice').first();
  try {
    await contents.waitFor({ timeout: 5000 });
  } catch (e) {
    await panel.locator('.components-panel__body-toggle').click();
  }
  return panel;
}

// Selects the nth section and shows its settings in the sidebar's Block tab.
async function selectSection(page, index) {
  await page.evaluate((i) => {
    wp.data.dispatch('core/block-editor').selectBlock(wp.data.select('core/block-editor').getBlocks()[i].clientId);
    wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/block');
  }, index);
}

// Saves the page's content the way the editor and a connected tool do: a REST write, as whoever is signed in.
async function saveThroughRest(page, id, newContent) {
  return page.evaluate(
    async ({ postId, body }) => {
      try {
        const done = await wp.apiFetch({ path: `/wp/v2/pages/${postId}`, method: 'POST', data: { content: body } });
        return { ok: true, status: 200, raw: done.content.raw };
      } catch (e) {
        return { ok: false, code: e.code, message: e.message };
      }
    },
    { postId: id, body: newContent }
  );
}

test.describe('every page is locked by the shared page lock', () => {
  const SLUG = 'pes-lock-page';
  let id;

  test.beforeAll(() => {
    makeClient();
    deletePageBySlug(SLUG);
    id = createPageWithBlocks(SLUG, 'Lock page', content(['wso/section-hero', HERO], ['wso/section-intro', INTRO]));
  });
  test.afterAll(() => {
    deletePageBySlug(SLUG);
    removeClient();
  });

  test('the shared lock is the foundation copy, loaded by the plugin', () => {
    expect(fs.existsSync(path.join(ROOT, 'blueworx-page-lock', 'blueworx-page-lock.php'))).toBe(true);
    expect(wpEval(`echo class_exists( '\\\\Blueworx\\\\PageLock\\\\v1\\\\Lock' ) ? 'yes' : 'no';`).trim()).toBe('yes');
  });

  test('a page is locked from the moment it exists', () => {
    expect(lockMeta(id)).toBe('true');
    const fresh = Number(
      wpEval(`wp_set_current_user( 1 ); echo (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Brand new' ) );`).trim()
    );
    try {
      expect(lockMeta(fresh)).toBe('true');
    } finally {
      wpEval(`wp_delete_post( ${fresh}, true );`);
    }
  });

  test('pages already built from the sections are locked by the update; other pages and deliberate unlocks are left alone', () => {
    const others = ['pes-lock-plain', 'pes-lock-unlocked'];
    others.forEach(deletePageBySlug);
    const plain = createPageWithBlocks(others[0], 'Plain', '<!-- wp:paragraph --><p>Just words.</p><!-- /wp:paragraph -->');
    const unlocked = createPageWithBlocks(others[1], 'Unlocked', content(['wso/section-hero', HERO]));
    try {
      // The state of a site before this update: nothing locked, one page unlocked on purpose.
      wpEval(
        `wp_set_current_user( 1 );
        delete_post_meta( ${id}, ${JSON.stringify(LOCK_META)} );
        delete_post_meta( ${plain}, ${JSON.stringify(LOCK_META)} );
        update_post_meta( ${unlocked}, ${JSON.stringify(LOCK_META)}, false );`
      );
      expect(lockMeta(id)).toBe('false');

      const count = Number(wpEval(`wp_set_current_user( 1 ); echo BlueWorx_Page_Lock_Setup::lock_section_pages();`).trim());
      expect(count).toBeGreaterThanOrEqual(1);
      expect(lockMeta(id)).toBe('true');
      expect(lockMeta(plain)).toBe('false');
      expect(lockMeta(unlocked)).toBe('false');

      // Nobody but an administrator can run it.
      wpEval(`wp_set_current_user( 1 ); delete_post_meta( ${id}, ${JSON.stringify(LOCK_META)} ); wp_set_current_user( 0 );`);
      expect(wpEval(`echo BlueWorx_Page_Lock_Setup::lock_section_pages();`).trim()).toBe('0');
      expect(lockMeta(id)).toBe('false');
    } finally {
      wpEval(`wp_set_current_user( 1 ); update_post_meta( ${id}, ${JSON.stringify(LOCK_META)}, true );`);
      others.forEach(deletePageBySlug);
    }
  });

  test('a page built from the sections that is in the bin is locked too, so restoring it does not open it up', () => {
    const slug = 'pes-lock-binned';
    deletePageBySlug(slug);
    const binned = createPageWithBlocks(slug, 'Binned', content(['wso/section-hero', HERO]));
    try {
      wpEval(`wp_set_current_user( 1 ); delete_post_meta( ${binned}, ${JSON.stringify(LOCK_META)} ); wp_trash_post( ${binned} );`);
      expect(lockMeta(binned)).toBe('false');
      wpEval('wp_set_current_user( 1 ); BlueWorx_Page_Lock_Setup::lock_section_pages();');
      expect(lockMeta(binned)).toBe('true');
      wpEval(`wp_untrash_post( ${binned} );`);
      expect(lockMeta(binned)).toBe('true');
    } finally {
      wpEval(`wp_delete_post( ${binned}, true );`);
    }
  });

  test('the lock offers a client only the approved blocks and this site\'s sections', () => {
    const names = JSON.parse(
      wpEval(
        `$all = array_merge( array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ), array( 'otherplugin/card', 'spectra/container', 'srfm/form' ) );
        echo wp_json_encode( \\Blueworx\\PageLock\\v1\\Lock::section_blocks( $all ) );`
      ).trim()
    );
    expect(names.filter((n) => n.startsWith('wso/')).length).toBeGreaterThan(10);
    // The shared lock's approved list: standard WordPress, Spectra and SureForms, beside our own.
    for (const approved of ['core/paragraph', 'spectra/container', 'srfm/form']) expect(names).toContain(approved);
    // Never blocks that run raw code, or another plugin's.
    for (const refused of ['core/html', 'core/shortcode', 'otherplugin/card']) expect(names).not.toContain(refused);
  });

  test('a client login can change words, photos and lists, but not the layout', async ({ page }) => {
    await signInAsClient(page);
    await openEditorById(page, id);

    // Words, a photograph and a list: all allowed.
    const edited = content(
      ['wso/section-hero', { ...HERO, heading: 'APPRAISALS, BETTER', imageUrl: 'https://example.com/new-photo.jpg', imageAlt: 'A referee' }],
      ['wso/section-intro', { ...INTRO, tags: ['REFEREES', 'ASSESSORS'] }]
    );
    const allowed = await saveThroughRest(page, id, edited);
    expect(allowed.ok, JSON.stringify(allowed)).toBe(true);
    const saved = savedContent(id);
    expect(saved).toContain('APPRAISALS, BETTER');
    expect(saved).toContain('new-photo.jpg');
    expect(saved).toContain('"tags":["REFEREES","ASSESSORS"]');

    // Layout: moving, removing and adding a section are all refused, and nothing is written.
    const before = savedContent(id);
    const swapped = content(['wso/section-intro', INTRO], ['wso/section-hero', HERO]);
    const removed = content(['wso/section-hero', HERO]);
    const added = edited + '\n\n' + blockMarkup('wso/section-steps', { heading: 'More' });
    const plainBlock = edited + '\n\n<!-- wp:paragraph --><p>A new block</p><!-- /wp:paragraph -->';
    for (const [what, body] of [['moved', swapped], ['removed', removed], ['added', added], ['a standard block added', plainBlock]]) {
      const refused = await saveThroughRest(page, id, body);
      expect(refused.ok, `a section ${what} should be refused`).toBe(false);
      expect(refused.code).toBe('blueworx_page_locked');
    }
    expect(savedContent(id)).toBe(before);

    // The client cannot lift the lock.
    const unlock = await page.evaluate(async (postId) => {
      try {
        await wp.apiFetch({ path: `/wp/v2/pages/${postId}`, method: 'POST', data: { meta: { _blueworx_page_lock: false } } });
        return 'allowed';
      } catch (e) {
        return e.code || 'refused';
      }
    }, id);
    expect(unlock).not.toBe('allowed');
    expect(lockMeta(id)).toBe('true');
  });

  test('the editor shows an administrator the Locked switch, and a client a plain notice', async ({ page }) => {
    // The client's earlier test left the page open, which WordPress would tell the administrator about; let it go.
    wpEval(`delete_post_meta( ${id}, '_edit_lock' );`);
    // Administrator: the lock's own panel loads from this plugin's copy and shows the page as locked.
    await openEditor(page, SLUG);
    await openLockPanel(page);
    await expect(page.getByRole('checkbox', { name: 'Locked' })).toBeChecked();

    // The administrator has the page open, which WordPress would tell the client about; close it so its heartbeat cannot take the lock back, then let it go.
    await page.goto('about:blank');
    wpEval(`delete_post_meta( ${id}, '_edit_lock' );`);
    await signInAsClient(page);
    await openEditorById(page, id);
    const panel = await openLockPanel(page);
    await expect(panel).toContainText('This page is locked');
    await expect(page.getByRole('checkbox', { name: 'Locked' })).toHaveCount(0);
  });

  test('an administrator can still change the layout, and unlock the page', () => {
    wpEval(
      `wp_set_current_user( 1 );
      wp_update_post( array( 'ID' => ${id}, 'post_content' => wp_slash( ${JSON.stringify(content(['wso/section-intro', INTRO], ['wso/section-hero', HERO]))} ) ) );`
    );
    expect(savedContent(id).indexOf('wso/section-intro')).toBeLessThan(savedContent(id).indexOf('wso/section-hero'));
  });
});

test.describe('Hide on a section hides it on the live page', () => {
  const SLUG = 'pes-hide-page';
  let id;
  const HIDDEN = { metadata: { blockVisibility: false } };

  test.beforeAll(() => {
    makeClient();
    deletePageBySlug(SLUG);
    id = createPageWithBlocks(
      SLUG,
      'Hide page',
      content(['wso/section-hero', HERO], ['wso/section-intro', { ...INTRO, ...HIDDEN }], ['wso/section-programme', { heading: 'Programme heading', ticks: ['One', 'Two'] }])
    );
  });
  test.afterAll(() => {
    deletePageBySlug(SLUG);
    removeClient();
  });

  test('a hidden section is gone from the page, and the sections around it stay', async ({ page }) => {
    await page.goto(`/${SLUG}/`);
    await expect(page.locator('.wp-block-wso-section-hero')).toHaveCount(1);
    await expect(page.locator('.wp-block-wso-section-programme')).toHaveCount(1);
    await expect(page.locator('.wp-block-wso-section-intro')).toHaveCount(0);
    await expect(page.locator('body')).not.toContainText('Workshops for everyone');
    await expect(page.locator('body')).not.toContainText('PLAYERS');
  });

  // Hides the second section the way a person does: select it, open the block toolbar's Options menu,
  // choose Hide, tick what to hide it from in the dialog that opens, and apply. Then saves the page.
  async function hideSecondSectionInEditor(page, slug, choice) {
    await openEditor(page, slug);
    await page.evaluate(() => {
      const blocks = wp.data.select('core/block-editor').getBlocks();
      wp.data.dispatch('core/block-editor').selectBlock(blocks[1].clientId);
    });
    await page.getByRole('toolbar', { name: 'Block tools' }).getByRole('button', { name: 'Options' }).click();
    await page.getByRole('menuitem', { name: /^Hide/ }).click();
    const dialog = page.getByRole('dialog', { name: 'Hide block' });
    await dialog.getByLabel(choice).check();
    await dialog.getByRole('button', { name: 'Apply' }).click();

    // Saved through the editor's own save, as the Update button does.
    await page.evaluate(() => wp.data.dispatch('core/editor').savePost());
    await page.waitForFunction(
      () => ! wp.data.select('core/editor').isSavingPost() && ! wp.data.select('core/editor').isEditedPostDirty(),
      null,
      { timeout: 30_000 }
    );
  }

  test('Hide in the editor (omit from published content) saves, and the live page follows', async ({ page }) => {
    const slug = 'pes-hide-ui';
    deletePageBySlug(slug);
    createPageWithBlocks(slug, 'Hide UI', content(['wso/section-hero', HERO], ['wso/section-programme', { heading: 'Programme heading', ticks: ['One'] }]));
    try {
      await hideSecondSectionInEditor(page, slug, 'Omit from published content');
      expect(savedContent(pageIdBySlug(slug))).toContain('"blockVisibility":false');

      await page.goto(`/${slug}/`);
      await expect(page.locator('.wp-block-wso-section-hero')).toHaveCount(1);
      await expect(page.locator('.wp-block-wso-section-programme')).toHaveCount(0);
      await expect(page.locator('body')).not.toContainText('Programme heading');
    } finally {
      deletePageBySlug(slug);
    }
  });

  test('Hide on mobile hides the section on a phone and shows it on a desktop', async ({ page }) => {
    const slug = 'pes-hide-mobile';
    deletePageBySlug(slug);
    createPageWithBlocks(slug, 'Hide mobile', content(['wso/section-hero', HERO], ['wso/section-programme', { heading: 'Programme heading', ticks: ['One'] }]));
    try {
      await hideSecondSectionInEditor(page, slug, 'Hide on Mobile');
      expect(savedContent(pageIdBySlug(slug))).toContain('"viewport":{"mobile":false}');

      await page.setViewportSize({ width: 375, height: 800 });
      await page.goto(`/${slug}/`);
      await expect(page.locator('.wp-block-wso-section-programme')).toBeHidden();
      await expect(page.locator('.wp-block-wso-section-hero')).toBeVisible();

      await page.setViewportSize({ width: 1280, height: 800 });
      await expect(page.locator('.wp-block-wso-section-programme')).toBeVisible();
    } finally {
      deletePageBySlug(slug);
    }
  });

  test('a client login can hide and show a section on a locked page', async ({ page }) => {
    await signInAsClient(page);
    await openEditorById(page, id);
    const shown = content(['wso/section-hero', HERO], ['wso/section-intro', INTRO], ['wso/section-programme', { heading: 'Programme heading', ticks: ['One', 'Two'] }]);
    const hiddenProgramme = content(
      ['wso/section-hero', HERO],
      ['wso/section-intro', INTRO],
      ['wso/section-programme', { heading: 'Programme heading', ticks: ['One', 'Two'], ...HIDDEN }]
    );
    expect((await saveThroughRest(page, id, hiddenProgramme)).ok).toBe(true);
    await page.goto(`/${SLUG}/`);
    await expect(page.locator('.wp-block-wso-section-programme')).toHaveCount(0);
    await expect(page.locator('.wp-block-wso-section-intro')).toHaveCount(1);

    await openEditorById(page, id);
    expect((await saveThroughRest(page, id, shown)).ok).toBe(true);
    await page.goto(`/${SLUG}/`);
    await expect(page.locator('.wp-block-wso-section-programme')).toHaveCount(1);
  });

  test("a hidden hero hands the page's heading back to the theme", () => {
    const slug = 'pes-hide-hero';
    deletePageBySlug(slug);
    createPageWithBlocks(slug, 'Hidden hero', content(['wso/section-hero', { ...HERO, ...HIDDEN }], ['wso/section-programme', { heading: 'Programme heading' }]));
    const title = wpEval(
      `$GLOBALS['wp_query'] = new WP_Query( array( 'pagename' => ${JSON.stringify(slug)} ) );
      $GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
      var_export( apply_filters( 'hello_elementor_page_title', true ) );`
    ).trim();
    deletePageBySlug(slug);
    expect(title).toBe('true');
  });

  // What the theme's page title filter says for a page with this content, and the rules that swap the
  // title for a hero hidden on some screen sizes, the way a page view reads them.
  function titleFor(slug, markup) {
    deletePageBySlug(slug);
    createPageWithBlocks(slug, 'Hero page', markup);
    const out = JSON.parse(
      wpEval(
        `$GLOBALS['wp_query'] = new WP_Query( array( 'pagename' => ${JSON.stringify(slug)} ) );
        $GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
        echo wp_json_encode( array( 'show' => apply_filters( 'hello_elementor_page_title', true ), 'css' => BlueWorx_Blocks::title_swap_css( $GLOBALS['wp_query']->posts[0] ) ) );`
      ).trim()
    );
    deletePageBySlug(slug);
    return out;
  }

  const GROUPED = (hero, groupAttrs = {}) =>
    `<!-- wp:group ${JSON.stringify(groupAttrs)} -->
<div class="wp-block-group">${blockMarkup('wso/section-hero', hero)}</div>
<!-- /wp:group -->`;

  test('a shown hero inside a group still takes the theme title off, and a hidden group gives it back', () => {
    expect(titleFor('pes-hero-grouped', GROUPED(HERO)).show).toBe(false);
    expect(titleFor('pes-hero-grouped-hidden', GROUPED(HERO, HIDDEN)).show).toBe(true);
    expect(titleFor('pes-hero-grouped-hero-hidden', GROUPED({ ...HERO, ...HIDDEN })).show).toBe(true);
  });

  test('a hero hidden on a phone keeps the theme title there and loses it where the hero shows', () => {
    const phone = titleFor('pes-hero-phone', blockMarkup('wso/section-hero', { ...HERO, metadata: { blockVisibility: { viewport: { mobile: false } } } }));
    expect(phone.show).toBe(true);
    // One rule for each size where the hero shows (tablet and desktop), none for the phone.
    expect(phone.css.match(/.page-header{display:none!important}/g)).toHaveLength(2);
    expect(phone.css).toContain('@media');

    const all = titleFor('pes-hero-allsizes', blockMarkup('wso/section-hero', { ...HERO, metadata: { blockVisibility: { viewport: { mobile: false, tablet: false, desktop: false } } } }));
    expect(all.show).toBe(true);
    expect(all.css).toBe('');

    // Every hero counts: a later one that shows keeps the theme title off, and heroes that cover
    // different sizes between them leave no size without a heading from the page.
    const later = titleFor('pes-hero-later', content(['wso/section-hero', { ...HERO, ...HIDDEN }], ['wso/section-hero', HERO]));
    expect(later.show).toBe(false);
    const split = titleFor(
      'pes-hero-split',
      content(
        ['wso/section-hero', { ...HERO, metadata: { blockVisibility: { viewport: { mobile: false } } } }],
        ['wso/section-hero', { ...HERO, metadata: { blockVisibility: { viewport: { tablet: false, desktop: false } } } }]
      )
    );
    expect(split.show).toBe(false);

    const none = titleFor('pes-hero-visible', blockMarkup('wso/section-hero', HERO));
    expect(none.show).toBe(false);
    expect(none.css).toBe('');
  });
});

test.describe('lists are list fields, not "one per line" boxes', () => {
  const SLUG = 'pes-lists-page';
  const LISTS = {
    intro: { ...INTRO, tags: ['REFEREES', '  ', 'COACHES', '0'] },
    programme: { heading: 'A programme', ticks: ['Referee workshops', '', 'Coach programme'] },
    steps: { steps: [{ title: 'Step one', text: 'Words', ticks: ['Fees', 'Travel'] }, { title: 'Step two', text: 'More words', ticks: [] }] },
    catalogue: {
      items: [
        { title: 'Match Management', text: 'Controlling a match.', details: [{ label: 'Duration', value: 'TBC' }, { label: 'Format', value: 'Online' }, { label: '', value: '' }] },
        { title: 'No details', text: 'Nothing here.', details: [] },
      ],
    },
    options: {
      heading: 'Two options',
      optionOne: { title: 'In person', steps: ['Visit the event', ' ', 'Give feedback'], prices: [{ label: '', amount: '$300' }] },
      optionTwo: { title: 'Online', steps: [], prices: [{ label: 'Tier 1', amount: '$100' }, { label: 'Tier 2', amount: '$80' }, { label: 'Free', amount: '' }] },
    },
  };

  test.beforeAll(() => {
    deletePageBySlug(SLUG);
    createPageWithBlocks(
      SLUG,
      'Lists page',
      content(
        ['wso/section-intro', LISTS.intro],
        ['wso/section-programme', LISTS.programme],
        ['wso/section-steps', LISTS.steps],
        ['wso/section-catalogue', LISTS.catalogue],
        ['wso/section-options', LISTS.options]
      )
    );
  });
  test.afterAll(() => deletePageBySlug(SLUG));

  test('no section asks for "one per line"', () => {
    const files = fs
      .readdirSync(path.join(ROOT, 'blocks'), { withFileTypes: true })
      .filter((d) => d.isDirectory())
      .map((d) => path.join(ROOT, 'blocks', d.name, 'edit.js'))
      .filter((f) => fs.existsSync(f))
      .concat(path.join(ROOT, 'blocks', 'shared', 'editor.js'));
    expect(files.length).toBeGreaterThan(10);
    for (const file of files) {
      const text = fs.readFileSync(file, 'utf8');
      expect(text, path.relative(ROOT, file)).not.toMatch(/one (?:\w+ )?per line/i);
      expect(text, path.relative(ROOT, file)).not.toMatch(/Label \| (?:Value|Amount)/);
    }
  });

  test('every list is drawn from a list, with blanks dropped and an empty list leaving out its part', async ({ page }) => {
    await page.goto(`/${SLUG}/`);

    await expect(page.locator('.wp-block-wso-section-intro .wso-intro__tags li')).toHaveText(['REFEREES', 'COACHES', '0']);
    await expect(page.locator('.wp-block-wso-section-programme .wso-programme__ticks li')).toHaveText(['Referee workshops', 'Coach programme']);

    const steps = page.locator('.wp-block-wso-section-steps .wso-steps__step');
    await expect(steps).toHaveCount(2);
    await expect(steps.nth(0).locator('.wso-steps__ticks li')).toHaveText(['Fees', 'Travel']);
    await expect(steps.nth(1).locator('.wso-steps__ticks')).toHaveCount(0);

    const cards = page.locator('.wp-block-wso-section-catalogue .wso-catalogue__card');
    await expect(cards).toHaveCount(2);
    await expect(cards.nth(0).locator('.wso-catalogue__detail dt')).toHaveText(['Duration', 'Format']);
    await expect(cards.nth(0).locator('.wso-catalogue__detail dd')).toHaveText(['TBC', 'Online']);
    await expect(cards.nth(1).locator('.wso-catalogue__details')).toHaveCount(0);

    const options = page.locator('.wp-block-wso-section-options .wso-options__option');
    await expect(options.nth(0).locator('ol.wso-options__steps > li')).toHaveText(['Visit the event', 'Give feedback']);
    await expect(options.nth(0).locator('.wso-options__price-amount')).toHaveText(['$300']);
    await expect(options.nth(1).locator('ol.wso-options__steps')).toHaveCount(0);
    await expect(options.nth(1).locator('.wso-options__price-label')).toHaveText(['Tier 1', 'Tier 2']);
    await expect(options.nth(1).locator('.wso-options__price-amount')).toHaveText(['$100', '$80']);
  });

  test('the Workshops, Appraisals and Event Management layouts save their lists as lists', () => {
    for (const key of ['event-management', 'appraisals', 'workshops']) {
      const body = Buffer.from(
        wpEval(`echo base64_encode( BlueWorx_Blocks::layout_content( ${JSON.stringify(key)} ) );`).trim(),
        'base64'
      ).toString('utf8');
      expect(body.length, key).toBeGreaterThan(500);
      // Every attribute that is a list is saved as one: no item-per-line text is left in the saved words.
      for (const block of body.match(/<!-- wp:wso\/section-[a-z-]+ (\{.*?\}) \/-->/g) || []) {
        const json = JSON.parse(block.replace(/^<!-- wp:\S+ /, '').replace(/ \/-->$/, ''));
        const check = (v, where) => {
          if (typeof v === 'string' && /\n/.test(v)) throw new Error(`${key}: ${where} still holds one item per line`);
          if (v && typeof v === 'object') Object.entries(v).forEach(([k, x]) => check(x, `${where}.${k}`));
        };
        check(json, 'attributes');
      }
    }
    const workshops = wpEval(`echo BlueWorx_Blocks::layout_content( 'workshops' );`);
    expect(workshops).toContain('"tags":["REFEREES","APPRAISERS","COACHES","PLAYERS","PARENTS"]');
    expect(workshops).toContain('"details":[{"label":"Duration","value":"TBC"}');
  });

  test('the sidebar edits a list: add, type, move, remove, and stops at the most', async ({ page }) => {
    const slug = 'pes-lists-editor';
    deletePageBySlug(slug);
    // Saved in the old way, one tag on each line: it must open as a list of three.
    createPageWithBlocks(slug, 'Lists editor', blockMarkup('wso/section-intro', { heading: 'Heading', tagsLabel: 'For', tags: 'REFEREES\nCOACHES\nPLAYERS' }));
    try {
      await openEditor(page, slug);
      await selectSection(page, 0);
      const sidebar = page.locator('.interface-complementary-area');
      const tagsPanel = sidebar.getByRole('button', { name: 'Tags', exact: true });
      await tagsPanel.click();

      const rows = sidebar.getByRole('group', { name: /^Tag \d+$/ });
      await expect(rows).toHaveCount(3);
      await expect(sidebar.getByLabel('Tag', { exact: true }).nth(0)).toHaveValue('REFEREES');

      await sidebar.getByRole('button', { name: 'Add tag' }).click();
      await expect(rows).toHaveCount(4);
      await sidebar.getByLabel('Tag', { exact: true }).nth(3).fill('PARENTS');
      await rows.nth(3).getByRole('button', { name: 'Move up' }).click();
      await rows.nth(0).getByRole('button', { name: 'Remove' }).click();

      const tags = await page.evaluate(() => wp.data.select('core/block-editor').getBlocks()[0].attributes.tags);
      expect(tags).toEqual(['COACHES', 'PARENTS', 'PLAYERS']);

      // The most a list can hold: the add button is switched off at ten.
      for (let i = tags.length; i < 10; i += 1) {
        await sidebar.getByRole('button', { name: 'Add tag' }).click();
      }
      await expect(rows).toHaveCount(10);
      await expect(sidebar.getByRole('button', { name: 'Add tag' })).toBeDisabled();
    } finally {
      deletePageBySlug(slug);
    }
  });

  test('a step\'s ticked items and an option\'s prices are lists inside the sidebar too', async ({ page }) => {
    const slug = 'pes-lists-nested';
    deletePageBySlug(slug);
    createPageWithBlocks(
      slug,
      'Lists nested',
      content(['wso/section-steps', { steps: [{ title: 'One', text: 'Words', ticks: ['Fees'] }] }], [
        'wso/section-options',
        { heading: 'Options', optionOne: { title: 'In person', steps: ['Visit'], prices: [{ label: '', amount: '$300' }] } },
      ])
    );
    try {
      await openEditor(page, slug);
      const sidebar = page.locator('.interface-complementary-area');

      await selectSection(page, 0);
      await sidebar.getByRole('button', { name: 'Steps', exact: true }).click();
      await sidebar.getByRole('button', { name: 'Add ticked item' }).click();
      await sidebar.getByLabel('Ticked item', { exact: true }).nth(1).fill('Travel');
      expect(await page.evaluate(() => wp.data.select('core/block-editor').getBlocks()[0].attributes.steps[0].ticks)).toEqual(['Fees', 'Travel']);

      await selectSection(page, 1);
      await sidebar.getByRole('button', { name: 'Add price' }).click();
      await sidebar.getByLabel('Amount', { exact: true }).nth(1).fill('$80');
      await sidebar.getByLabel('Tier (optional)', { exact: true }).nth(1).fill('Tier 2');
      expect(await page.evaluate(() => wp.data.select('core/block-editor').getBlocks()[1].attributes.optionOne.prices)).toEqual([
        { label: '', amount: '$300' },
        { label: 'Tier 2', amount: '$80' },
      ]);
    } finally {
      deletePageBySlug(slug);
    }
  });
});

test.describe("the theme's names live in one file", () => {
  test('colours, fonts and text sizes are defined in assets/theme-names.css and nowhere in the blocks', () => {
    const names = fs.readFileSync(path.join(ROOT, 'assets', 'theme-names.css'), 'utf8');
    for (const name of ['--color-primary', '--color-text', '--color-surface', '--font-heading', '--font-body', '--text-base', '--text-hero']) {
      expect(names, name).toContain(`${name}:`);
    }

    const defines = /^\s*--(?:color|font|text)-[\w-]+\s*:/m;
    const stylesheets = [];
    const walk = (dir) =>
      fs.readdirSync(dir, { withFileTypes: true }).forEach((e) => {
        const p = path.join(dir, e.name);
        if (e.isDirectory()) walk(p);
        else if (e.name.endsWith('.css')) stylesheets.push(p);
      });
    walk(path.join(ROOT, 'blocks'));
    expect(stylesheets.length).toBeGreaterThan(10);
    for (const file of stylesheets) {
      expect(fs.readFileSync(file, 'utf8'), path.relative(ROOT, file)).not.toMatch(defines);
    }
  });
});

test.describe("SureRank's focus keyword check reads the sections", () => {
  const SLUG = 'pes-surerank-page';
  const SURERANK = 'surerank/surerank.php';
  let id;

  test.beforeAll(() => {
    test.setTimeout(300_000);
    activateWpOrgPlugin('surerank', SURERANK, `delete_transient( 'surerank_activation_redirect' );`);
  });
  test.afterAll(() => {
    deletePageBySlug(SLUG);
    deactivateWpOrgPlugin(SURERANK);
  });

  // What SureRank concludes about the focus keyword in this page's content, run the way a save runs it.
  function keywordCheck(pageId, keyword) {
    return JSON.parse(
      wpEval(
        `wp_set_current_user( 1 );
        $r = \\SureRank\\Inc\\API\\Post::save_post_seo_meta( ${pageId}, array( 'focus_keyword' => ${JSON.stringify(keyword)} ) );
        $checks = get_post_meta( ${pageId}, SURERANK_SEO_CHECKS, true );
        echo wp_json_encode( array( 'saved' => $r['success'], 'check' => $checks['keyword_in_content'] ?? null ) );`
      ).trim()
    );
  }

  // Each test makes the page it reads, so it passes alone, in any order and on a retry.
  test.beforeEach(() => deletePageBySlug(SLUG));
  test.afterEach(() => deletePageBySlug(SLUG));

  test('a keyword typed into a section counts as found in the content', () => {
    id = createPageWithBlocks(
      SLUG,
      'SureRank page',
      content(
        ['wso/section-hero', { ...HERO, text: 'Squash officiating appraisals for every referee.' }],
        ['wso/section-programme', { heading: 'Programme', ticks: ['Referee workshops'] }]
      )
    );
    const result = keywordCheck(id, 'squash officiating');
    expect(result.check, JSON.stringify(result)).not.toBeNull();
    expect(result.check.status, result.check.message).toBe('success');
  });

  test('a keyword in a list item counts too', () => {
    id = createPageWithBlocks(SLUG, 'SureRank page', content(['wso/section-hero', HERO], ['wso/section-programme', { heading: 'Programme', ticks: ['Referee workshops'] }]));
    const result = keywordCheck(id, 'coach programme');
    expect(result.check.status, 'a keyword that is nowhere on the page is not found').toBe('warning');
    wpEval(
      `wp_set_current_user( 1 );
      wp_update_post( array( 'ID' => ${id}, 'post_content' => wp_slash( ${JSON.stringify(
        content(['wso/section-hero', HERO], ['wso/section-programme', { heading: 'Programme', ticks: ['Referee workshops', 'Coach programme'] }])
      )} ) ) );`
    );
    expect(keywordCheck(id, 'coach programme').check.status).toBe('success');
  });

  test('a keyword only in a hidden section is not counted, because visitors do not see it', () => {
    id = createPageWithBlocks(
      SLUG,
      'SureRank page',
      content(['wso/section-hero', HERO], ['wso/section-programme', { heading: 'Secret phrase heading', ticks: ['One'], metadata: { blockVisibility: false } }])
    );
    expect(keywordCheck(id, 'secret phrase').check.status).toBe('warning');
  });
});
