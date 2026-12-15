// Shared sign-in for the wp-admin specs.
//
// The credentials come from the environment because CI passes the disposable
// instance's own admin account through WP_ADMIN_USER / WP_ADMIN_PASS. The
// defaults match what the foundation's wp-test-env.mjs provisions locally, so
// `npm run wp:up && npm test` works with nothing exported.

const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const ADMIN_USER = process.env.WP_ADMIN_USER || 'admin';
const ADMIN_PASS = process.env.WP_ADMIN_PASS || 'wptest-admin-pw';

// The administrator's session, saved once by tests/global-setup.js. Kept in the
// disposable test site's folder, which is never committed or shipped.
const ADMIN_STATE = path.join(__dirname, '..', '.wp-test', 'admin-session.json');

// Gives this test's browser the saved administrator session. Only the tests that
// call it are signed in; every other test still sees the site as a visitor.
// Returns false when there is no saved session to use.
async function useAdminSession(page) {
  let state;
  try {
    state = JSON.parse(fs.readFileSync(ADMIN_STATE, 'utf8'));
  } catch (e) {
    return false;
  }
  if (!state || !Array.isArray(state.cookies) || state.cookies.length === 0) {
    return false;
  }
  await page.context().addCookies(state.cookies);
  return true;
}

async function signInThroughForm(page) {
  await page.goto('/wp-login.php');
  await page.fill('#user_login', ADMIN_USER);
  await page.fill('#user_pass', ADMIN_PASS);
  await page.click('#wp-submit');
  await page.waitForURL(/wp-admin/, { waitUntil: 'commit' });
}

// Signs in as the administrator and lands on wp-admin. Reuses the saved session
// when there is one, and signs in through the form when there is not (or when
// the saved one no longer works).
async function loginAsAdmin(page) {
  if (await useAdminSession(page)) {
    await page.goto('/wp-admin/');
    if (/\/wp-admin\//.test(page.url()) && !/wp-login\.php/.test(page.url())) {
      return;
    }
  }
  await signInThroughForm(page);
  await page.waitForURL(/wp-admin/);
}

// Reads a stored WordPress option back, so a test can assert what a save
// request actually persisted rather than what the page happens to render.
// wp-admin/options.php is core's "read any option" screen, but it refuses to
// show a serialized array's contents — it prints "SERIALIZED DATA" and
// disables the field — and serialized arrays are exactly the shape this
// plugin stores, so it cannot stand in for a real assertion.
//
// This asks WordPress itself, through PHP, rather than opening the database
// directly. An earlier version read the harness's SQLite file through
// node:sqlite, which works locally and fails outright in CI, where Node is
// too old to have that module. Going through PHP also keeps the helper
// honest about storage: it would work just as well against MySQL.
function readOption(optionName) {
  const wpLoad = path.join(__dirname, '..', '.wp-test', 'wp', 'wp-load.php');
  const script = `require ${JSON.stringify(wpLoad)}; $v = get_option(${JSON.stringify(optionName)}, null); echo $v === null ? '' : serialize( $v );`;

  // No try/catch: if PHP is missing or WordPress will not boot, the helper
  // must throw. Returning null on failure would let "the junk is not stored"
  // pass for the wrong reason, which is the exact defect these tests replaced.
  return execFileSync('php', ['-r', script], { encoding: 'utf8' });
}

// Runs a snippet inside a booted WordPress and returns whatever it echoes.
// Same reasoning as readOption(): ask WordPress, so the helper does not care
// which database is underneath.
function wpEval(phpBody) {
  const wpLoad = path.join(__dirname, '..', '.wp-test', 'wp', 'wp-load.php');

  return execFileSync('php', ['-r', `require ${JSON.stringify(wpLoad)}; ${phpBody}`], {
    encoding: 'utf8',
  });
}

// Creates a published WordPress page holding the shortcode — the thing a
// person would make by hand, built through WordPress's own API so the test
// does not depend on the block editor's UI.
function createPageWithShortcode(slug, title, shortcode) {
  const id = wpEval(
    `// An administrator saves pages, so block attributes are stored as typed.
    wp_set_current_user( 1 );
    $id = wp_insert_post( array(
      'post_type'    => 'page',
      'post_status'  => 'publish',
      'post_title'   => ${JSON.stringify(title)},
      'post_name'    => ${JSON.stringify(slug)},
      'post_content' => wp_slash( ${JSON.stringify(shortcode)} ),
    ) );
    echo (int) $id;`
  ).trim();

  if (id === '0' || id === '') {
    throw new Error(`Could not create the test page "${slug}"`);
  }

  return Number(id);
}

// Same as above, for a page whose content is block markup.
function createPageWithBlocks(slug, title, blockMarkupString) {
  return createPageWithShortcode(slug, title, blockMarkupString);
}

// The saved form of a server-rendered block: just its name and attributes.
// Written the way WordPress itself saves them, with < > & escaped, so markup
// typed into a field survives the page being stored.
function blockMarkup(name, attributes = {}) {
  const json = JSON.stringify(attributes)
    .replace(/</g, '\\u003c')
    .replace(/>/g, '\\u003e')
    .replace(/&/g, '\\u0026');
  return `<!-- wp:${name} ${json} /-->`;
}

// The ID of the page with this slug (or path), 0 when there is none.
function pageIdBySlug(slug) {
  return Number(
    wpEval(`$p = get_page_by_path( ${JSON.stringify(slug)}, OBJECT, 'page' ); echo $p ? $p->ID : 0;`).trim()
  );
}

// Runs one step of opening the editor with its own time limit, so a slow or
// stuck load fails naming the step that stalled rather than the whole test.
async function editorStep(name, timeout, run) {
  try {
    await run(timeout);
  } catch (e) {
    throw new Error(`openEditor: ${name} did not happen within ${timeout / 1000}s. ${e.message.split('\n')[0]}`);
  }
}

// Opens the page in the block editor as the administrator, dismisses the
// welcome guide, and returns the editor canvas frame locator. Each stage of the
// load is waited for by what the editor reports, not by one long overall wait.
async function openEditor(page, slug) {
  const id = pageIdBySlug(slug);
  if (!id) {
    throw new Error(`openEditor: there is no page "${slug}"`);
  }
  const url = `/wp-admin/post.php?post=${id}&action=edit`;

  await useAdminSession(page);
  await editorStep('the editor screen loading', 30_000, (timeout) =>
    page.goto(url, { waitUntil: 'domcontentloaded', timeout })
  );
  if (/wp-login\.php/.test(page.url())) {
    // No saved session, or it no longer works: sign in through the form.
    await editorStep('signing in', 30_000, async (timeout) => {
      await page.fill('#user_login', ADMIN_USER, { timeout });
      await page.fill('#user_pass', ADMIN_PASS, { timeout });
      await page.click('#wp-submit', { timeout });
      await page.waitForURL(/wp-admin/, { waitUntil: 'commit', timeout });
    });
    await editorStep('the editor screen loading', 30_000, (timeout) =>
      page.goto(url, { waitUntil: 'domcontentloaded', timeout })
    );
  }

  await editorStep('the editor reporting this page as loaded', 40_000, (timeout) =>
    page.waitForFunction(
      (postId) =>
        !!(window.wp && wp.data && wp.data.select('core/editor')) &&
        wp.data.select('core/editor').getCurrentPostId() === postId &&
        wp.data.select('core/block-editor').getBlocks().length > 0,
      id,
      { timeout }
    )
  );
  await page.evaluate(() => {
    wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
    wp.data.dispatch('core/preferences').set('core/edit-post', 'fullscreenMode', false);
  });

  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  await editorStep('the editor canvas drawing the first block', 15_000, (timeout) =>
    canvas.locator('.block-editor-block-list__layout [data-block]').first().waitFor({ state: 'attached', timeout })
  );
  return canvas;
}

function deletePageBySlug(slug) {
  wpEval(
    `$p = get_page_by_path( ${JSON.stringify(slug)}, OBJECT, 'page' );
    if ( $p ) { wp_delete_post( $p->ID, true ); }`
  );
}

// Plugins the live site runs but the harness does not ship (Elementor, ACF)
// are fetched from wordpress.org through WordPress's own API — the same
// download and unzip a site does — and only on the first run; later runs
// reuse the copy already in .wp-test/. `afterActivate` is PHP run once the
// plugin is on, for plugins that need settling before the next spec.
function activateWpOrgPlugin(slug, file, afterActivate = '') {
  const out = wpEval(
    `require_once ABSPATH . 'wp-admin/includes/plugin.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    if ( ! file_exists( WP_PLUGIN_DIR . '/${file}' ) ) {
      $zip = download_url( 'https://downloads.wordpress.org/plugin/${slug}.latest-stable.zip', 300 );
      if ( is_wp_error( $zip ) ) { echo 'download: ' . $zip->get_error_message(); return; }
      WP_Filesystem();
      $done = unzip_file( $zip, WP_PLUGIN_DIR );
      @unlink( $zip );
      if ( is_wp_error( $done ) ) { echo 'unzip: ' . $done->get_error_message(); return; }
    }
    $r = activate_plugin( '${file}' );
    if ( is_wp_error( $r ) ) { echo 'activate: ' . $r->get_error_message(); return; }
    ${afterActivate}
    echo 'ok';`
  ).trim();

  if (!out.endsWith('ok')) {
    throw new Error(`Could not activate ${slug}: ${out}`);
  }
}

function deactivateWpOrgPlugin(file) {
  wpEval(
    `require_once ABSPATH . 'wp-admin/includes/plugin.php';
    deactivate_plugins( '${file}' );`
  );
}

const ELEMENTOR_FILE = 'elementor/elementor.php';

// Elementor is not part of the harness and never ships with the plugin, but
// the live site still builds pages with it, so the widget specs need the real
// thing.
function activateElementor() {
  // Elementor sends the next wp-admin visit to its welcome screen, which
  // would land on whichever admin spec happens to run next.
  activateWpOrgPlugin('elementor', ELEMENTOR_FILE, `delete_transient( 'elementor_activation_redirect' );`);
}

const ACF_FILE = 'advanced-custom-fields/acf.php';

// The referee profile form is still drawn by ACF on the live site, so the
// specs that cover it need the real plugin.
function activateAcf() {
  activateWpOrgPlugin('advanced-custom-fields', ACF_FILE);
}

function deactivateAcf() {
  deactivateWpOrgPlugin(ACF_FILE);
}

// Switched back off after the widget specs, so every other spec runs against
// the site it was written for.
function deactivateElementor() {
  deactivateWpOrgPlugin(ELEMENTOR_FILE);
}

// A published page built in Elementor holding one widget — the stored shape
// the editor saves, written directly so the test does not drive Elementor's
// editor UI. A section and column rather than a container, because those
// render whether or not the site has Elementor's container feature switched on.
function createElementorPage(slug, title, widgetType, settings) {
  const data = JSON.stringify([
    {
      id: 'a1b2c3d',
      elType: 'section',
      settings: { layout: 'full_width' },
      elements: [
        {
          id: 'b2c3d4e',
          elType: 'column',
          settings: { _column_size: 100 },
          elements: [{ id: 'c3d4e5f', elType: 'widget', widgetType, settings, elements: [] }],
        },
      ],
    },
  ]);

  const id = wpEval(
    `$id = wp_insert_post( array(
      'post_type'   => 'page',
      'post_status' => 'publish',
      'post_title'  => ${JSON.stringify(title)},
      'post_name'   => ${JSON.stringify(slug)},
    ) );
    update_post_meta( $id, '_elementor_edit_mode', 'builder' );
    update_post_meta( $id, '_elementor_version', ELEMENTOR_VERSION );
    update_post_meta( $id, '_elementor_data', wp_slash( ${JSON.stringify(data)} ) );
    echo (int) $id;`
  ).trim();

  if (id === '0' || id === '') {
    throw new Error(`Could not create the Elementor test page "${slug}"`);
  }

  return Number(id);
}

// What a rich-text field may show after a typed <script> tag is taken out. WordPress 7.2 removes the words
// inside the tag as well; older versions leave them as harmless text. The "+" and "and" are drawn by the framework heading.
const STRIPPED = /^(\s|window\.x=1|\+|and)*$/;

module.exports = {
  STRIPPED,
  loginAsAdmin,
  useAdminSession,
  ADMIN_USER,
  ADMIN_PASS,
  ADMIN_STATE,
  readOption,
  wpEval,
  createPageWithShortcode,
  createPageWithBlocks,
  blockMarkup,
  deletePageBySlug,
  pageIdBySlug,
  openEditor,
  activateElementor,
  deactivateElementor,
  createElementorPage,
  activateAcf,
  deactivateAcf,
  activateWpOrgPlugin,
  deactivateWpOrgPlugin,
};
