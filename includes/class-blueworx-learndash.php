<?php
/**
 * BlueWorx LearnDash integrations.
 *
 * Ports WSO snippets 06 (cert_expire) and 40 (assignment uploads).
 * Each feature is gated by BlueWorx_Feature_Registry::enabled().
 *
 * @package BlueWorx_Client_WSO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_LearnDash
{
    public function __construct(bool $test_mode = false)
    {
        if ($test_mode) {
            return;
        }
        if (BlueWorx_Feature_Registry::enabled('cert_expiry')) {
            add_shortcode('cert_expire', [$this, 'render_cert_expire']);
        }
        if (BlueWorx_Feature_Registry::enabled('assignment_uploads')) {
            add_action('show_user_profile', [$this, 'render_user_assignments']);
            add_action('edit_user_profile', [$this, 'render_user_assignments']);
        }
    }

    /**
     * [cert_expire] shortcode — ported from WSO snippet 06.
     *
     * Usage: [cert_expire offset="+2 years" format="M j, Y"][courseinfo show="completed_on" format="Y-m-d"][/cert_expire]
     *
     * Hardening over original: if do_shortcode resolves to empty or strtotime()
     * returns false, returns '' (prevents 1970 date from an inactive LearnDash).
     *
     * @param array       $atts    Shortcode attributes.
     * @param string|null $content Inner shortcode content.
     * @return string Formatted expiry date, or '' when the date cannot be resolved.
     */
    public function render_cert_expire($atts, $content = null): string
    {
        $atts     = shortcode_atts(['offset' => '+2 years', 'format' => 'M j, Y'], $atts);
        $resolved = trim((string) do_shortcode((string) $content));
        if ($resolved === '') {
            return '';
        }
        $timestamp = strtotime($resolved);
        if ($timestamp === false) {
            return '';
        }
        $expiry = strtotime($atts['offset'], $timestamp);
        if ($expiry === false) {
            return '';
        }
        return date($atts['format'], $expiry); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- byte-identical to original snippet
    }

    // render_user_assignments added in Task 1.2
}
