<?php
/**
 * Plugin Name: BlueWorx Labs | World Squash Officiating
 * Description: Custom BlueWorx WordPress functions, including DataTalks user registration sync.
 * Version: 1.22.0
 * Author: BlueWorx
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: blueworx-client-wso
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BLUEWORX_CLIENT_WSO_VERSION', '1.22.0' );
define( 'BLUEWORX_CLIENT_WSO_FILE', __FILE__ );
define( 'BLUEWORX_CLIENT_WSO_DIR', plugin_dir_path( __FILE__ ) );
define( 'BLUEWORX_CLIENT_WSO_URL', plugin_dir_url( __FILE__ ) );

if (
	class_exists( 'BlueWorx_DataTalks_Sync', false )
	|| class_exists( 'BlueWorx_WSO_Enhancements', false )
	|| class_exists( 'BlueWorx_User_Database', false )
) {
	add_action(
		'admin_notices',
		static function (): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			echo '<div class="notice notice-warning"><p>';
			echo esc_html__( 'A second copy of Blueworx - WSO Enhancements was detected. Keep only the blueworx-client-wso plugin folder.', 'blueworx-client-wso' );
			echo '</p></div>';
		}
	);

	return;
}

/*
 * Updates. The update checker watches this repo's GitHub Releases and offers the
 * zip attached to the newest one; includes/auto-updates.php then makes WordPress
 * install it without anybody pressing Update. See docs/wordpress-auto-updates.md
 * in the foundation.
 *
 * File scope on purpose: the library's `use` import cannot sit inside a function.
 */
require_once plugin_dir_path( __FILE__ ) . 'plugin-update-checker/plugin-update-checker.php';

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

$blueworx_update_checker = PucFactory::buildUpdateChecker(
	'https://github.com/blueworx-io/blueworx_client_wso/',
	__FILE__,
	'blueworx-client-wso' // Must equal the plugin's folder name on the site and the release zip's folder.
);

// Our repos are public, so no token is needed. Only if a repo is ever made private: a read-only token in wp-config.php.
if ( defined( 'BLUEWORX_PLUGIN_UPDATE_TOKEN' ) && BLUEWORX_PLUGIN_UPDATE_TOKEN ) {
	$blueworx_update_checker->setAuthentication( BLUEWORX_PLUGIN_UPDATE_TOKEN );
}

// Install only the zip this plugin's release workflow attaches to a GitHub Release. Never GitHub's
// source archive (wrong folder name, ships dev files), and never a release without that zip.
$blueworx_update_checker->getVcsApi()->enableReleaseAssets(
	'/blueworx-client-wso-[0-9][^\/]*\.zip$/',
	\YahnisElsts\PluginUpdateChecker\v5p7\Vcs\Api::REQUIRE_RELEASE_ASSETS
);

// Look at published releases only. By default the checker falls back to the newest tag, or to the
// branch itself, when no release is found; a tag that never went through the release workflow has
// no checked zip, and an install nobody presses must never run one.
add_filter(
	'puc_vcs_update_detection_strategies-blueworx-client-wso',
	static function ( $strategies ) {
		return array_intersect_key( (array) $strategies, array( 'latest_release' => true ) );
	}
);

// WordPress installs automatic updates in its own twice-daily pass, separate from the checker's own
// schedule. Look for a new release at the start of that pass so a release is installed in that same pass.
add_action( 'wp_maybe_auto_update', array( $blueworx_update_checker, 'checkForUpdates' ), 5 );

require_once __DIR__ . '/includes/auto-updates.php';

require_once __DIR__ . '/includes/trait-blueworx-admin-settings-style.php';
require_once __DIR__ . '/includes/class-blueworx-config.php';
require_once __DIR__ . '/includes/class-blueworx-course-catalog.php';
require_once __DIR__ . '/includes/class-blueworx-feature-registry.php';
require_once __DIR__ . '/includes/class-blueworx-banners.php';
require_once __DIR__ . '/includes/class-blueworx-banner-visibility.php';
require_once __DIR__ . '/includes/class-blueworx-banner-renderer.php';
require_once __DIR__ . '/includes/class-blueworx-datatalks-sync.php';
require_once __DIR__ . '/includes/class-blueworx-wso-enhancements.php';
require_once __DIR__ . '/includes/trait-blueworx-acf-reader.php';
require_once __DIR__ . '/includes/trait-blueworx-csv-export.php';
require_once __DIR__ . '/includes/trait-blueworx-user-counts.php';
require_once __DIR__ . '/includes/class-blueworx-report-scope.php';
require_once __DIR__ . '/includes/class-blueworx-user-database.php';
require_once __DIR__ . '/includes/class-blueworx-learndash.php';
require_once __DIR__ . '/includes/class-blueworx-federation-api.php';
require_once __DIR__ . '/includes/class-blueworx-user-screen.php';
require_once __DIR__ . '/includes/class-blueworx-frontend.php';
require_once __DIR__ . '/includes/class-blueworx-reporting.php';
require_once __DIR__ . '/includes/class-blueworx-page-content.php';
require_once __DIR__ . '/includes/class-blueworx-content.php';
require_once __DIR__ . '/includes/class-blueworx-strategy-page.php';
require_once __DIR__ . '/includes/class-blueworx-hero.php';
require_once __DIR__ . '/includes/class-blueworx-blocks.php';
require_once __DIR__ . '/includes/class-blueworx-page-lock-setup.php';
// The shared page lock, copied whole from the foundation's page-lock/ folder. Never edit it here.
require_once __DIR__ . '/blueworx-page-lock/blueworx-page-lock.php';

new BlueWorx_DataTalks_Sync();
new BlueWorx_WSO_Enhancements();
new BlueWorx_User_Database();
new BlueWorx_LearnDash();
new BlueWorx_Federation_API();
new BlueWorx_User_Screen();
new BlueWorx_Frontend();
new BlueWorx_Reporting();
new BlueWorx_Banners();
new BlueWorx_Content();
new BlueWorx_Strategy_Page();
new BlueWorx_Hero();
new BlueWorx_Blocks();
new BlueWorx_Page_Lock_Setup();
register_activation_hook( BLUEWORX_CLIENT_WSO_FILE, array( 'BlueWorx_Reporting', 'activate' ) );
