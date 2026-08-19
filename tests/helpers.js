// Shared sign-in for the wp-admin specs.
//
// The credentials come from the environment because CI passes the disposable
// instance's own admin account through WP_ADMIN_USER / WP_ADMIN_PASS. The
// defaults match what the foundation's wp-test-env.mjs provisions locally, so
// `npm run wp:up && npm test` works with nothing exported.

const ADMIN_USER = process.env.WP_ADMIN_USER || 'admin';
const ADMIN_PASS = process.env.WP_ADMIN_PASS || 'wptest-admin-pw';

async function loginAsAdmin(page) {
  await page.goto('/wp-login.php');
  await page.fill('#user_login', ADMIN_USER);
  await page.fill('#user_pass', ADMIN_PASS);
  await page.click('#wp-submit');
  await page.waitForURL(/wp-admin/);
}

const path = require('path');
const { execFileSync } = require('child_process');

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
    `$id = wp_insert_post( array(
      'post_type'    => 'page',
      'post_status'  => 'publish',
      'post_title'   => ${JSON.stringify(title)},
      'post_name'    => ${JSON.stringify(slug)},
      'post_content' => ${JSON.stringify(shortcode)},
    ) );
    echo (int) $id;`
  ).trim();

  if (id === '0' || id === '') {
    throw new Error(`Could not create the test page "${slug}"`);
  }

  return Number(id);
}

function deletePageBySlug(slug) {
  wpEval(
    `$p = get_page_by_path( ${JSON.stringify(slug)}, OBJECT, 'page' );
    if ( $p ) { wp_delete_post( $p->ID, true ); }`
  );
}

module.exports = {
  loginAsAdmin,
  ADMIN_USER,
  ADMIN_PASS,
  readOption,
  wpEval,
  createPageWithShortcode,
  deletePageBySlug,
};
