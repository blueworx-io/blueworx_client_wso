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
