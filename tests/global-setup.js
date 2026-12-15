// Runs once before the suite.
//
// 1. Writes a small test-only mu-plugin into the disposable test site. It lives
//    in .wp-test/, which is never part of the plugin, so it cannot reach a
//    release. It stops the editor fetching patterns from wordpress.org (a slow
//    outside call on every editor load), and lets a test switch the site to
//    "load every block's styles on every page", the way a classic theme on
//    older WordPress does.
// 2. Signs in as the administrator once and saves the session, so the specs
//    that need wp-admin reuse it instead of signing in through the form each time.

const fs = require('fs');
const path = require('path');
const { chromium } = require('@playwright/test');
const { ADMIN_USER, ADMIN_PASS, ADMIN_STATE } = require('./helpers');

const WP_CONTENT = path.join(__dirname, '..', '.wp-test', 'wp', 'wp-content');

const SURECART_STUB = path.join(__dirname, 'fixtures', 'surecart-stub.php');

const MU_PLUGIN = `<?php
/**
 * Plugin Name: WSO test harness helpers
 * Description: Written by tests/global-setup.js into the disposable test site only. Never shipped.
 */

// The editor's pattern inserter otherwise asks wordpress.org for patterns on every load.
add_filter( 'should_load_remote_block_patterns', '__return_false' );

// A test turns this option on to load every block's styles on every page, as a
// classic theme does on WordPress before 6.8 (or on a site that opts out of
// loading them on demand).
if ( get_option( 'wso_test_load_all_block_assets' ) ) {
	add_filter( 'should_load_separate_core_block_assets', '__return_false', 99 );
	add_filter( 'should_load_block_assets_on_demand', '__return_false', 99 );
}

// The foundation's test site switches every automatic update off, to keep WordPress on the
// version it was made with. Plugin updates are what auto-updates.spec.js checks, so they go
// back on here; WordPress itself still stays put.
add_filter( 'automatic_updater_disabled', '__return_false' );
add_filter( 'auto_update_core', '__return_false' );

// The upgrade flow's specs stand in for SureCart and LearnDash while this option is set.
if ( get_option( 'wso_test_surecart' ) ) {
	require_once ${JSON.stringify(SURECART_STUB)};
}
`;

function writeMuPlugin() {
  if (!fs.existsSync(WP_CONTENT)) {
    console.warn('global-setup: no .wp-test site found, so the test-only mu-plugin was not written.');
    return;
  }
  const dir = path.join(WP_CONTENT, 'mu-plugins');
  fs.mkdirSync(dir, { recursive: true });
  fs.writeFileSync(path.join(dir, 'wso-test-harness.php'), MU_PLUGIN);
}

async function signInOnce(baseURL) {
  try {
    fs.unlinkSync(ADMIN_STATE);
  } catch (e) {
    // Nothing saved yet.
  }
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage({ baseURL });
    await page.goto('/wp-login.php', { timeout: 60_000 });
    await page.fill('#user_login', ADMIN_USER);
    await page.fill('#user_pass', ADMIN_PASS);
    await page.click('#wp-submit');
    await page.waitForURL(/wp-admin/, { waitUntil: 'commit', timeout: 60_000 });
    fs.mkdirSync(path.dirname(ADMIN_STATE), { recursive: true });
    await page.context().storageState({ path: ADMIN_STATE });
  } catch (e) {
    // Not fatal: the helpers fall back to signing in through the form.
    console.warn(`global-setup: could not sign in once for the suite (${e.message}).`);
  } finally {
    await browser.close();
  }
}

module.exports = async (config) => {
  writeMuPlugin();
  const baseURL = config.projects[0].use.baseURL;
  await signInOnce(baseURL);
};
