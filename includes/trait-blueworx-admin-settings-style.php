<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shared helper for enqueuing the plugin's admin settings stylesheet on a
 * specific settings page. Used by both BlueWorx_DataTalks_Sync and
 * BlueWorx_WSO_Enhancements so the handle, path and version live in one place.
 */
trait BlueWorx_Admin_Settings_Style
{
    protected function enqueue_admin_settings_style(string $hook, string $page_hook): void
    {
        if ($hook !== $page_hook) {
            return;
        }

        wp_enqueue_style(
            'blueworx-admin-settings',
            BLUEWORX_CLIENT_WSO_URL . 'assets/admin-settings.css',
            [],
            BLUEWORX_CLIENT_WSO_VERSION
        );
    }
}
