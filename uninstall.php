<?php
/**
 * Uninstall cleanup for Blueworx - WSO Enhancements.
 *
 * Runs when the plugin is deleted from the WordPress admin. Removes the
 * plugin's stored options and cached data, including the DataTalks API
 * history option which holds member email addresses.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$blueworx_options = array(
	'blueworx_datatalks_sync_settings',
	'blueworx_datatalks_sync_history',
	'blueworx_datatalks_test_buyer_id',
	'blueworx_wso_enhancements_settings',
	'blueworx_wso_customer_role_backfilled',
	'blueworx_user_database_rewrite_version',
	'blueworx_labs_features',        // Phase 0.5: per-snippet feature toggles.
	'blueworx_support_chat_audience',   // Support chat: who sees the chat button.
	'blueworx_federation_course_auth', // Federation API credentials (optional).
	'blueworx_content_pages',          // Content screen: per-page switch and address.
	'blueworx_content_routes_state',   // Fingerprint of the routes last flushed.
	'blueworx_wso_page_lock_done',     // Page lock: version that last locked the existing section pages.
);

foreach ( $blueworx_options as $blueworx_option ) {
	delete_option( $blueworx_option );
}

// One content option per page the plugin serves.
foreach ( array( 'wso_strategy' ) as $blueworx_page_key ) {
	delete_option( 'blueworx_page_content_' . $blueworx_page_key );
}

delete_transient( 'blueworx_user_database_total_users' );
delete_transient( 'blueworx_labs_count_users' ); // Phase 0.4: cached user count.

// Best-effort cleanup of dynamic prefixed transients that cannot be enumerated
// by name. These are keyed per-user (wso_userdata_*) or per-user-action
// (wso_export_rl_*) and were registered by the Phase 4 export rate-limiter and
// Phase 5 userdata cache. Direct $wpdb queries are unavoidable here; this is a
// one-off uninstall routine.
global $wpdb;

$blueworx_prefixes = array(
	'_transient_wso_export_rl_',
	'_transient_timeout_wso_export_rl_',
	'_transient_wso_userdata_',
	'_transient_timeout_wso_userdata_',
	'_transient_blueworx_user_database_field_values_',
	'_transient_timeout_blueworx_user_database_field_values_',
);

foreach ( $blueworx_prefixes as $blueworx_prefix ) {
	$blueworx_like = $wpdb->esc_like( $blueworx_prefix ) . '%';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			$blueworx_like
		)
	);
}

// Remove the export_wso_reports capability that was granted in activate().
// BlueWorx_Config is not loaded during uninstall, so use the literal string.
foreach ( array( 'administrator', 'author' ) as $blueworx_role_slug ) {
	$blueworx_role = get_role( $blueworx_role_slug );
	if ( null !== $blueworx_role ) {
		$blueworx_role->remove_cap( 'export_wso_reports' );
	}
}

// The User Database registered a rewrite rule, so drop it on uninstall.
flush_rewrite_rules();
