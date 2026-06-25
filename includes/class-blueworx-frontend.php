<?php
/**
 * BlueWorx Frontend display tweaks.
 *
 * Ports WSO snippets 27 (author_redirect), 48 (hide_category), and
 * 30 (hide_weglot_admin). Each feature is independently gated by
 * BlueWorx_Feature_Registry::enabled().
 *
 * @package BlueWorx_Client_WSO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_Frontend
{
    use BlueWorx_Acf_Reader;

    public function __construct(bool $test_mode = false)
    {
        if ($test_mode) {
            return;
        }

        if (BlueWorx_Feature_Registry::enabled('author_redirect')) {
            add_action('template_redirect', [$this, 'author_redirect']);
        }

        if (BlueWorx_Feature_Registry::enabled('hide_category')) {
            add_filter('get_the_archive_title', [$this, 'hide_category']);
        }

        if (BlueWorx_Feature_Registry::enabled('hide_weglot_admin')) {
            add_action('admin_enqueue_scripts', [$this, 'enqueue_hide_weglot_admin']);
        }
    }

    /**
     * 301-redirect author archive pages to the home page.
     *
     * Ported from WSO snippet 27. Hardening over original: uses
     * wp_safe_redirect() instead of wp_redirect() for security.
     */
    public function author_redirect(): void
    {
        if (is_author()) {
            wp_safe_redirect(home_url(), 301);
            exit;
        }
    }

    /**
     * Remove the "Category:" prefix from category archive titles.
     *
     * Ported from WSO snippet 48. Behaviour preserved: on category archives
     * the title is replaced with the bare category name via single_cat_title().
     *
     * @param string $title The current archive title.
     * @return string
     */
    public function hide_category(string $title): string
    {
        if (is_category()) {
            $title = single_cat_title('', false);
        }
        return $title;
    }

    /**
     * Enqueue a small stylesheet that hides the Weglot switcher in the admin.
     *
     * Ported from WSO snippet 30. Plugin-Check-clean: uses wp_enqueue_style()
     * instead of echoing a <style> tag in admin_head. The is_admin() guard from
     * the original is dropped — admin_enqueue_scripts only fires in the admin.
     * Selector is verbatim from the original: #weglot-switcher-1.
     */
    public function enqueue_hide_weglot_admin(): void
    {
        wp_enqueue_style(
            'blueworx-hide-weglot',
            BLUEWORX_CLIENT_WSO_URL . 'assets/hide-weglot-admin.css',
            [],
            BLUEWORX_CLIENT_WSO_VERSION
        );
    }
}
