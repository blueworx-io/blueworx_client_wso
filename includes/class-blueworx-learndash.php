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
        if (BlueWorx_Feature_Registry::enabled('level4_banner')) {
            add_action('wp_enqueue_scripts', [$this, 'maybe_enqueue_level4_banner']);
        }
    }

    /**
     * Pure show/hide decision for the Level 4 portal banner.
     *
     * No WordPress calls — unit-testable outside WP. The WP glue in
     * maybe_enqueue_level4_banner() gathers these three booleans and calls this.
     *
     * Admin status deliberately does NOT gate the banner: enrolled-but-incomplete
     * admins see the real banner too. (The manage_options flag still drives the
     * ?wso_level4_preview override and the console diagnostics in the WP glue.)
     *
     * @param bool $logged_in Visitor is logged in.
     * @param bool $enrolled  Visitor is enrolled in / has access to course 3468.
     * @param bool $completed Visitor has completed course 3468.
     * @return bool True for any logged-in, enrolled, not-yet-complete user.
     */
    public static function should_show(bool $logged_in, bool $enrolled, bool $completed): bool
    {
        return $logged_in && $enrolled && !$completed;
    }

    /**
     * On the portal home, enqueue the Level 4 banner for enrolled-but-incomplete
     * referees. PHP decides whether to show it; assets/level4-banner.js decides
     * where to place it (mirrors enqueue_sso_button_text).
     *
     * All LearnDash access is function_exists-guarded and the decision fails
     * toward hiding — the banner shows only when enrollment is confirmed AND the
     * course is confirmed not-completed.
     *
     * Admin diagnostics (never exposed to regular referees):
     *   - ?wso_level4_preview=1 force-renders the banner for a manage_options
     *     user regardless of enrollment/completion, so placement/styling can be
     *     confirmed on the real portal.
     *   - For any manage_options user on the portal, a `debug` payload is passed
     *     to the script so the browser console reports whether the banner was
     *     inserted (and where) or, if hidden, the viewer's Level 4 state.
     */
    public function maybe_enqueue_level4_banner(): void
    {
        if (is_admin()) {
            return;
        }
        if (!$this->is_portal_page()) {
            return;
        }

        $user_id   = get_current_user_id();
        $logged_in = $user_id > 0;
        $is_admin  = current_user_can('manage_options');
        $course_id = BlueWorx_Config::LEVEL_4_COURSE_ID;

        $enrolled = $logged_in
            && function_exists('sfwd_lms_has_access')
            && sfwd_lms_has_access($course_id, $user_id);

        // LearnDash stores the completion timestamp in this user-meta key.
        $completed = $logged_in
            && '' !== (string) get_user_meta($user_id, 'course_completed_' . $course_id, true);

        $show = self::should_show($logged_in, $enrolled, $completed);

        // Admin-only preview override: ?wso_level4_preview=1 force-renders the
        // banner. Read-only display toggle gated by manage_options — no nonce needed.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $preview = $is_admin
            && isset($_GET['wso_level4_preview'])
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            && '1' === sanitize_text_field(wp_unslash($_GET['wso_level4_preview']));

        $render = $show || $preview;

        // Regular (non-admin) users who won't see the banner get nothing enqueued.
        // Admins always continue so the console diagnostics can explain the state.
        if (!$render && !$is_admin) {
            return;
        }

        $payload = ['render' => $render];
        if ($render) {
            $payload['html'] = $this->build_banner_html();
        }
        // Diagnostics are attached for admins only — never leaked to referees.
        if ($is_admin) {
            $payload['debug'] = [
                'logged_in'   => $logged_in,
                'is_admin'    => $is_admin,
                'on_portal'   => true,
                'course_id'   => $course_id,
                'enrolled'    => $enrolled,
                'completed'   => $completed,
                'should_show' => $show,
                'preview'     => $preview,
                'rendered'    => $render,
            ];
        }

        wp_register_script(
            'blueworx-level4-banner',
            BLUEWORX_CLIENT_WSO_URL . 'assets/level4-banner.js',
            [],
            BLUEWORX_CLIENT_WSO_VERSION,
            true // load in footer
        );

        wp_add_inline_script(
            'blueworx-level4-banner',
            'window.blueworxLevel4 = ' . wp_json_encode($payload) . ';',
            'before'
        );

        // The stylesheet is only needed when the banner actually renders.
        if ($render) {
            wp_enqueue_style(
                'blueworx-level4-banner',
                BLUEWORX_CLIENT_WSO_URL . 'assets/level4-banner.css',
                [],
                BLUEWORX_CLIENT_WSO_VERSION
            );
        }

        wp_enqueue_script('blueworx-level4-banner');
    }

    /**
     * True anywhere under the SureDash portal — any request whose path contains
     * "/portal/", covering the portal home and every sub-page (Subscription,
     * Referee Profile, My Courses, …). The bare "/portal" home matches too.
     * Query string is stripped before comparison.
     */
    private function is_portal_page(): bool
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
        $path = strtok(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? '')), '?');
        // Appending a slash lets the trailing-slash-less "/portal" home match the
        // "/portal/" needle without a separate comparison.
        return strpos((string) $path . '/', BlueWorx_Config::PORTAL_PATH) !== false;
    }

    /**
     * Build the static, fully-escaped banner markup. Passed to the placement
     * script as a JSON string; no dynamic user data is interpolated.
     */
    private function build_banner_html(): string
    {
        $svg = '<svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . '<path d="M12 2.5 4.5 5.5v5.5c0 4.6 3.2 7.9 7.5 9.5 4.3-1.6 7.5-4.9 7.5-9.5V5.5L12 2.5Z"/>'
            . '<rect x="9" y="11" width="6" height="5" rx="1"/>'
            . '<path d="M10 11V9.5a2 2 0 0 1 4 0V11"/>'
            . '</svg>';

        return '<div id="bw-l4-banner" class="bw-l4-banner" role="status">'
            . '<span class="bw-l4-icon">' . $svg . '</span>'
            . '<div class="bw-l4-body">'
            . '<h3 class="bw-l4-title">' . esc_html__('You\'re not a Level 4 referee yet', 'blueworx-client-wso') . '</h3>'
            . '<p class="bw-l4-msg">' . esc_html__('Complete the WSO Level 4 – Continental course to earn your certificate and unlock Level 4 referee status.', 'blueworx-client-wso') . '</p>'
            . '<a class="bw-l4-cta" href="' . esc_url(BlueWorx_Config::LEVEL_4_COURSE_URL) . '">'
            . esc_html__('Continue the Level 4 course', 'blueworx-client-wso')
            . ' <span aria-hidden="true">&rarr;</span></a>'
            . '<p class="bw-l4-fine">' . esc_html__('This notice disappears automatically once your certificate is issued.', 'blueworx-client-wso') . '</p>'
            . '</div>'
            . '</div>';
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

        echo '<h2>' . esc_html__('User Assignments', 'blueworx-client-wso') . '</h2>';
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
