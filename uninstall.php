<?php
/**
 * Uninstall cleanup for Blueworx - WSO Enhancements.
 *
 * Runs when the plugin is deleted from the WordPress admin. Removes the
 * plugin's stored options and cached data, including the DataTalks API
 * history option which holds member email addresses.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$blueworx_options = [
    'blueworx_datatalks_sync_settings',
    'blueworx_datatalks_sync_history',
    'blueworx_wso_enhancements_settings',
    'blueworx_wso_customer_role_backfilled',
    'blueworx_user_database_rewrite_version',
];

foreach ($blueworx_options as $blueworx_option) {
    delete_option($blueworx_option);
}

delete_transient('blueworx_user_database_surecart');
delete_transient('blueworx_user_database_total_users');

// The User Database registered a rewrite rule, so drop it on uninstall.
flush_rewrite_rules();
