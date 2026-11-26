const { test, expect } = require('@playwright/test');
const { loginAsAdmin, wpEval } = require('./helpers');

// The plugin installs its own updates: WordPress shows them as switched on with
// nothing to press, and leaves every other plugin's choice alone. This also
// proves the vendored update checker loads on a real WordPress without a fatal.
test('WordPress installs WSO plugin updates by itself, and only this plugin', async ({ page }) => {
  await loginAsAdmin(page);
  // The first visit makes the update checker register this plugin with WordPress
  // (it does so on load-plugins.php); the second shows the result.
  await page.goto('/wp-admin/plugins.php');
  await page.goto('/wp-admin/plugins.php');
  await expect(page.locator('body')).not.toContainText('Fatal error');

  const rows = page.locator('#the-list tr[data-plugin]');
  const own = page.locator('tr[data-plugin="blueworx-client-wso/blueworx-client-wso.php"]');
  await expect(own).toHaveCount(1);
  await expect(own.locator('.column-auto-updates')).toContainText('Auto-updates enabled');
  await expect(own.locator('.column-auto-updates a.toggle-auto-update')).toHaveCount(0);

  const others = await rows.evaluateAll((all) => all
    .filter((r) => r.getAttribute('data-plugin') !== 'blueworx-client-wso/blueworx-client-wso.php')
    .map((r) => r.querySelector('.column-auto-updates')?.textContent.trim() ?? ''));
  for (const text of others) expect(text).not.toBe('Auto-updates enabled');
});

// What the site does with a release, using a pretend GitHub. Each scenario boots
// the real plugin, answers the update checker's GitHub calls with the release
// described, runs the real check, and reports what WordPress would do:
// whether an update is offered, which file it would download, and whether
// WordPress's own automatic updater would install it with nobody pressing
// anything. The install itself is WordPress's, and is not run here: the test
// site's plugin folder is a link to this working copy, and an upgrade would
// delete the folder it replaces.
function pretendRelease(scenario) {
  const out = wpEval(`
    $scenario = ${JSON.stringify(scenario)};
    $plugin   = 'blueworx-client-wso/blueworx-client-wso.php';
    $zip_name = 'blueworx-client-wso-99.0.0.zip';
    $zip_url  = 'https://github.com/blueworx-io/blueworx_client_wso/releases/download/v99.0.0/' . $zip_name;
    $asset    = function ( $name ) use ( $zip_url ) {
      return (object) array(
        'name'                 => $name,
        'url'                  => 'https://api.github.com/assets/1',
        'browser_download_url' => str_replace( 'blueworx-client-wso-99.0.0.zip', $name, $zip_url ),
        'download_count'       => 0,
      );
    };
    $release = function ( $assets ) {
      return array(
        'tag_name'    => 'v99.0.0',
        'zipball_url' => 'https://api.github.com/repos/blueworx-io/blueworx_client_wso/zipball/v99.0.0',
        'created_at'  => '2026-11-26T00:00:00Z',
        'draft'       => false,
        'prerelease'  => false,
        'body'        => 'Pretend release',
        'assets'      => $assets,
      );
    };
    $header = "<?php\\n/**\\n * Plugin Name: BlueWorx Labs | World Squash Officiating\\n * Version: 99.0.0\\n */\\n";
    $json = function ( $code, $body ) {
      return array(
        'headers'  => array(),
        'body'     => wp_json_encode( $body ),
        'response' => array( 'code' => $code, 'message' => '' ),
        'cookies'  => array(),
        'filename' => null,
      );
    };
    $seen = array();
    add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( $scenario, $release, $asset, $zip_name, $header, $json, &$seen ) {
      if ( false === strpos( $url, 'api.github.com/repos/blueworx-io/blueworx_client_wso' ) ) {
        return $pre;
      }
      $seen[] = $url;
      if ( false !== strpos( $url, '/releases' ) ) {
        if ( 'release_with_zip' === $scenario ) {
          return $json( 200, $release( array( $asset( $zip_name ) ) ) );
        }
        if ( 'release_without_zip' === $scenario ) {
          return $json( 200, $release( array() ) );
        }
        if ( 'release_with_other_file' === $scenario ) {
          return $json( 200, $release( array( $asset( 'notes.zip' ) ) ) );
        }
        return $json( 404, array( 'message' => 'Not Found' ) );
      }
      if ( false !== strpos( $url, '/tags' ) ) {
        return $json( 200, array( array(
          'name'        => 'v99.0.0',
          'zipball_url' => 'https://api.github.com/repos/blueworx-io/blueworx_client_wso/zipball/v99.0.0',
        ) ) );
      }
      if ( false !== strpos( $url, '/contents/' ) ) {
        return $json( 200, array( 'encoding' => 'base64', 'content' => base64_encode( $header ) ) );
      }
      return $json( 404, array( 'message' => 'Not Found' ) );
    }, 10, 3 );

    global $blueworx_update_checker;
    $blueworx_update_checker->resetUpdateState();
    $blueworx_update_checker->checkForUpdates();
    $updates = get_site_transient( 'update_plugins' );
    $offer   = isset( $updates->response[ $plugin ] ) ? $updates->response[ $plugin ] : null;

    require_once ABSPATH . 'wp-admin/includes/admin.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-automatic-updater.php';
    // The test site sits inside this repo's working copy, which WordPress would take for a version-control checkout; a live site is not one.
    add_filter( 'automatic_updates_is_vcs_checkout', '__return_false' );
    $updater = new WP_Automatic_Updater();

    $result = array(
      'offered'        => (bool) $offer,
      'version'        => $offer ? $offer->new_version : null,
      'package'        => $offer ? $offer->package : null,
      'installsItself' => $offer ? (bool) $updater->should_update( 'plugin', $offer, WP_PLUGIN_DIR ) : null,
    );

    // Leave the site as it was: no pretend release remembered, so no update notice on the Plugins screen.
    $blueworx_update_checker->resetUpdateState();
    delete_site_transient( 'update_plugins' );
    echo wp_json_encode( $result );
  `);
  return JSON.parse(out.trim().split('\n').pop());
}

test.describe('what the site does with a GitHub release', () => {
  test('a release with the plugin zip is offered, and WordPress installs it by itself', () => {
    const result = pretendRelease('release_with_zip');
    expect(result.offered).toBe(true);
    expect(result.version).toBe('99.0.0');
    expect(result.package).toBe(
      'https://github.com/blueworx-io/blueworx_client_wso/releases/download/v99.0.0/blueworx-client-wso-99.0.0.zip'
    );
    expect(result.installsItself).toBe(true);
  });

  test('a release without the plugin zip is not installed, and GitHub’s source archive is never used', () => {
    expect(pretendRelease('release_without_zip').offered).toBe(false);
    expect(pretendRelease('release_with_other_file').offered).toBe(false);
  });

  test('a tag with no release is never installed', () => {
    expect(pretendRelease('tag_only').offered).toBe(false);
  });

  test('automatic updates are on for this plugin only, and the release is looked for first', () => {
    const out = wpEval(`
      $plugin = 'blueworx-client-wso/blueworx-client-wso.php';
      global $blueworx_update_checker;
      $priority = has_action( 'wp_maybe_auto_update', array( $blueworx_update_checker, 'checkForUpdates' ) );
      echo wp_json_encode( array(
        'own'      => apply_filters( 'auto_update_plugin', false, (object) array( 'plugin' => $plugin ) ),
        'other'    => apply_filters( 'auto_update_plugin', false, (object) array( 'plugin' => 'akismet/akismet.php' ) ),
        'otherOff' => apply_filters( 'auto_update_plugin', null, (object) array( 'plugin' => 'akismet/akismet.php' ) ),
        'theme'    => apply_filters( 'auto_update_plugin', false, (object) array( 'theme' => 'twentytwentyfive' ) ),
        'before'   => false !== $priority && $priority < 10,
      ) );
    `);
    const result = JSON.parse(out.trim().split('\n').pop());
    expect(result.own).toBe(true);
    expect(result.other).toBe(false);
    expect(result.otherOff).toBe(null);
    expect(result.theme).toBe(false);
    expect(result.before).toBe(true);
  });
});
