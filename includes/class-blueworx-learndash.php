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

    /**
     * Render assignment uploads section on the user's admin profile page.
     *
     * Ported from WSO snippet 40. Hardening over original:
     * - `$user instanceof WP_User` guard added.
     * - `'no_found_rows' => true` added for performance.
     * - `rel="noopener noreferrer"` added to target="_blank" link.
     * - Title and link text escaped with esc_html/esc_url.
     *
     * @param WP_User $user The user whose profile is being displayed.
     */
    public function render_user_assignments(WP_User $user): void
    {
        if (!current_user_can('manage_options') || !($user instanceof WP_User)) {
            return;
        }

        $assignments = get_posts([
            'post_type'      => 'sfwd-assignment',
            'posts_per_page' => -1,
            'post_status'    => 'any',
            'author'         => $user->ID,
            'no_found_rows'  => true,
        ]);

        if (empty($assignments)) {
            return;
        }

        echo '<h2>' . esc_html__('User Assignments', 'blueworx_client_wso') . '</h2>';
        echo '<ul>';
        foreach ($assignments as $assignment) {
            $edit_link = get_edit_post_link($assignment->ID);
            if (!$edit_link) {
                continue;
            }
            echo '<li><a href="' . esc_url($edit_link) . '" target="_blank" rel="noopener noreferrer">'
                . esc_html(get_the_title($assignment)) . '</a></li>';
        }
        echo '</ul>';
    }
}
