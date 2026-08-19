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
const { DatabaseSync } = require('node:sqlite');

// Reads a stored WordPress option straight out of the harness's own SQLite
// file — the only place left to see what a save request actually persisted.
// wp-admin/options.php is the core "read any option back" screen, but it
// refuses to show a serialized array's real content (it prints "SERIALIZED
// DATA" and disables the field), which is exactly the shape our plugin
// options are, so it can't stand in for a real assertion here. The harness
// is a disposable, file-backed SQLite WordPress (see playwright.config.js),
// so its option table is a stable, direct source of truth for what got
// stored — not an incidental implementation detail.
function readOption(optionName) {
  const dbPath = path.join(__dirname, '..', '.wp-test', 'wp', 'wp-content', 'database', '.ht.sqlite');
  const db = new DatabaseSync(dbPath, { readOnly: true });
  try {
    const row = db.prepare('SELECT option_value FROM wp_options WHERE option_name = ?').get(optionName);
    return row ? row.option_value : null;
  } finally {
    db.close();
  }
}

module.exports = { loginAsAdmin, ADMIN_USER, ADMIN_PASS, readOption };
