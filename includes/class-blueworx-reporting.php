<?php
/**
 * BlueWorx Reporting — export endpoints and dashboard shortcodes.
 *
 * Ports WSO snippets 56 (continent/region export endpoint + button shortcode)
 * and 36 (national reporting button shortcode).
 * Phase 4.1: export capability registration + region map + pure resolver.
 * Phase 4.3: course and tournament export endpoints.
 * Phase 4.4: continent/region export endpoint + reporting dashboard buttons.
 *
 * @package BlueWorx_Client_WSO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_Reporting
{
    use BlueWorx_Csv_Export, BlueWorx_Acf_Reader;

    /**
     * Region/country map — verbatim from WSO snippet 56.
     * Keys, labels, spellings, and ordering are preserved byte-for-byte,
     * including quirks such as 'Nederlands', 'Panam_North', 'Panam_CS',
     * and comma-containing country names.
     */
    private const REGIONS = [
        'africa' => [
            'label'     => 'Africa',
            'countries' => [
                'Botswana', 'DR Congo', 'Egypt', 'Gambia', 'Kenya', 'Libya',
                'Malawi', 'Mauritius', 'Namibia', 'Nigeria', 'Seychelles',
                'Sierra Leone', 'Uganda', 'Zimbabwe',
            ],
        ],
        'asia' => [
            'label'     => 'Asia',
            'countries' => [
                'Bahrain', 'Bangladesh', 'China', 'Chinese Taipei', 'Hong Kong',
                'India', 'Indonesia', 'Iran, Islamic Republic of', 'Iraq', 'Japan',
                'Jordan', 'South Korea', 'Kuwait', 'Nepal', 'Macao', 'Malaysia',
                'Pakistan', 'Philippines', 'Qatar', 'Saudi Arabia', 'Singapore',
                'Sri Lanka', 'United Arab Emirates', 'Thailand',
            ],
        ],
        'europe' => [
            'label'     => 'Europe',
            'countries' => [
                'Armenia', 'Austria', 'Belarus', 'Belgium', 'Bulgaria', 'Croatia',
                'Cyprus', 'Czech Republic', 'Denmark', 'Estonia', 'Finland', 'France',
                'Germany', 'Gibraltar', 'Greece', 'Guernsey', 'Hungary', 'Iceland',
                'Ireland', 'Isle of Man', 'Israel', 'Italy', 'Jersey', 'Latvia',
                'Liechtenstein', 'Lithuania', 'Luxembourg', 'Malta', 'Monaco',
                'Nederlands', 'Norway', 'Poland', 'Portugal', 'Romania', 'Russia',
                'Scotland', 'Serbia', 'Slovakia', 'Slovenia', 'Spain', 'Sweden',
                'Switzerland', 'Turkey', 'Ukraine', 'Wales',
            ],
        ],
        'oceania' => [
            'label'     => 'Oceania',
            'countries' => [
                'Australia', 'Cook Islands', 'Fiji', 'New Caledonia', 'New Zealand',
                'Norfolk Island', 'Papua New Guinea', 'Samoa', 'French Polynesia',
            ],
        ],
        'panam_north' => [
            'label'     => 'Panam_North',
            'countries' => [ 'Canada', 'Mexico', 'United States' ],
        ],
        'panam_cs' => [
            'label'     => 'Panam_CS',
            'countries' => [
                'Argentina', 'Barbados', 'Bermuda', 'Bolivia', 'Brazil',
                'Virgin Islands, British', 'Cayman Islands', 'Chile', 'Colombia',
                'Costa Rica', 'Ecuador', 'El Salvador', 'Guatemala', 'Guyana',
                'Jamaica', 'Peru', 'St Lucia', 'St Vincent & the Grenadines',
                'Trinidad & Tobago',
            ],
        ],
    ];

    public function __construct(bool $test_mode = false)
    {
        if ($test_mode) {
            return;
        }

        add_action('admin_init', [$this, 'ensure_export_cap']);

        if (BlueWorx_Feature_Registry::enabled('report_user_export')) {
            add_action('admin_post_blueworx_export_courses', [$this, 'export_courses']);
        }

        if (BlueWorx_Feature_Registry::enabled('report_tournament_export')) {
            add_action('admin_post_blueworx_export_tournament', [$this, 'export_tournament']);
        }

        if (BlueWorx_Feature_Registry::enabled('report_continent_export')) {
            add_action('admin_post_blueworx_export_region', [$this, 'export_region']);
        }

        if (BlueWorx_Feature_Registry::enabled('report_buttons')) {
            add_shortcode('user_reporting_shortcode', [$this, 'render_user_report_button']);
            add_shortcode('continent_reporting_shortcode', [$this, 'render_continent_report_button']);
        }
    }

    // -------------------------------------------------------------------------
    // Capability registration
    // -------------------------------------------------------------------------

    /**
     * Activation hook — adds export_wso_reports cap to administrator and author.
     * Safe to call repeatedly; get_role() + add_cap() are both idempotent.
     */
    public static function activate(): void
    {
        foreach (['administrator', 'author'] as $role_name) {
            $role = get_role($role_name);
            if (!$role) {
                continue;
            }
            $role->add_cap(BlueWorx_Config::EXPORT_CAP);
        }
    }

    /**
     * admin_init safety net — adds the cap if missing, so existing installs
     * get it without requiring reactivation. Kept cheap: one get_role() per role.
     */
    public function ensure_export_cap(): void
    {
        foreach (['administrator', 'author'] as $role_name) {
            $role = get_role($role_name);
            if ($role && !$role->has_cap(BlueWorx_Config::EXPORT_CAP)) {
                $role->add_cap(BlueWorx_Config::EXPORT_CAP);
            }
        }
    }

    // -------------------------------------------------------------------------
    // Unified export engine (called by 4.3 / 4.4 endpoints — not wired here)
    // -------------------------------------------------------------------------

    /**
     * Verify the export nonce in $_GET['_wpnonce'] against $action.
     * Calls wp_die(403) and never returns on failure.
     *
     * Extracted from guard_export() so the continent endpoint (export_region)
     * can reuse nonce + rate-limit without also requiring EXPORT_CAP for all
     * users (region-scoped auth is handled separately there).
     *
     * @param string $action Nonce action string; defaults to 'wso_export'.
     */
    private function verify_export_nonce(string $action = 'wso_export'): void
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? '')), $action)) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
            wp_die(esc_html__('Security check failed. Please reload the page and try again.', 'blueworx-client-wso'), 403);
        }
    }

    /**
     * Enforce a per-user 60-second export rate limit via a transient.
     * Calls wp_die(429) and never returns if the user is within the window;
     * otherwise sets the transient and returns.
     */
    private function enforce_export_rate_limit(): void
    {
        $rate_key = 'wso_export_rl_' . get_current_user_id();

        if (get_transient($rate_key)) {
            wp_die(esc_html__('Please wait a moment before downloading another report.', 'blueworx-client-wso'), 429);
        }

        set_transient($rate_key, 1, 60);
    }

    /**
     * Pre-flight gate for course and tournament export endpoints (task 4.3).
     *
     * Enforces, in order:
     *   1. Capability — current user must hold BlueWorx_Config::EXPORT_CAP
     *      (replaces the originals' `current_user_can('administrator')` and,
     *      critically, closes snippet 33's total absence of auth).
     *   2. Nonce — $_GET['_wpnonce'] must verify against $nonce_action.
     *   3. Rate-limit — one export per user per 60 s via a per-user transient
     *      (mirrors snippet 56's wso_export_rl_<id> logic).
     *
     * Calls wp_die() and never returns on any failure.
     *
     * @param string $nonce_action Nonce action string; defaults to 'wso_export'.
     */
    private function guard_export(string $nonce_action = 'wso_export'): void
    {
        if (!current_user_can(BlueWorx_Config::EXPORT_CAP)) {
            wp_die(esc_html__('You do not have permission to export this data.', 'blueworx-client-wso'), 403);
        }

        $this->verify_export_nonce($nonce_action);
        $this->enforce_export_rate_limit();
    }

    /**
     * Query a MySQL VIEW and stream the result as a CSV download, then exit.
     *
     * Auth/nonce are intentionally absent here: guard_export() covers the
     * course/tournament endpoints (task 4.3); the continent endpoint (task 4.4)
     * uses a different, region-scoped auth model and calls this method directly
     * after performing its own checks. Keeping the two concerns separate avoids
     * doubling up the rate-limit transient on the continent path.
     *
     * Batched LIMIT/OFFSET streaming is NOT used: the VIEWs have no primary key
     * or stable ORDER BY, so reliable offset pagination is not possible. A single
     * get_results() call is used instead, with the trait's memory/time-limit lift
     * applied via send_csv_download_headers() to handle large result sets safely.
     *
     * $view_name and $filter_column are TRUSTED CONSTANTS supplied by our own
     * endpoints (never raw user input) and are interpolated with backticks;
     * only the filter VALUES are bound through $wpdb->prepare().
     *
     * @param string      $view_name     MySQL VIEW name (trusted constant).
     * @param string|null $filter_column Column name to filter on (trusted constant), or null for no filter.
     * @param array|null  $filter_values Values to match via IN(); null or empty = no filter.
     * @param string      $filename      CSV filename sent in Content-Disposition.
     */
    private function stream_report_csv(string $view_name, ?string $filter_column, ?array $filter_values, string $filename): void
    {
        global $wpdb;

        if ($filter_column !== null && !empty($filter_values)) {
            $placeholders = implode(', ', array_fill(0, count($filter_values), '%s'));

            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $query = $wpdb->prepare(
                "SELECT * FROM `{$view_name}` WHERE `{$filter_column}` IN ({$placeholders})",
                ...$filter_values
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        } else {
            // $view_name is a trusted constant supplied by our own endpoints (never user
            // input) and is interpolated with backticks; there are no bound values here.
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $query = "SELECT * FROM `{$view_name}`";
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $results = $wpdb->get_results($query, ARRAY_A);

        if (empty($results)) {
            wp_die(esc_html__('No data found.', 'blueworx-client-wso'), 404);
        }

        if (ob_get_length()) {
            ob_end_clean();
        }

        $this->send_csv_download_headers($filename);

        // Streaming a CSV download to the PHP output buffer; the WP_Filesystem
        // API does not apply to an output stream, so direct stream calls are used.
        // phpcs:disable WordPress.WP.AlternativeFunctions
        $output = fopen('php://output', 'w');

        $this->write_csv_bom($output);

        fputcsv($output, array_map([$this, 'protect_csv_value'], array_keys($results[0])));

        foreach ($results as $row) {
            fputcsv($output, array_map([$this, 'protect_csv_value'], $row));
        }

        fclose($output);
        // phpcs:enable WordPress.WP.AlternativeFunctions
        exit;
    }

    // -------------------------------------------------------------------------
    // Export endpoints (task 4.3)
    // -------------------------------------------------------------------------

    /**
     * admin_post_blueworx_export_courses — course report CSV download.
     *
     * Gated by report_user_export feature flag (constructor) and EXPORT_CAP
     * capability + wso_export nonce + rate-limit (guard_export).
     *
     * Preserves snippet 32's view (WSO_Course_Reporting), filter column
     * (Country), 'default'→all behaviour, and filename stem (data_export).
     */
    public function export_courses(): void
    {
        $this->guard_export();

        $country = isset($_GET['country']) ? sanitize_text_field(wp_unslash($_GET['country'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        $filter   = ($country !== '' && $country !== 'default') ? [$country] : null;
        $filename = 'data_export' . ($filter ? '_' . sanitize_file_name($country) : '_all') . '_' . gmdate('F_Y') . '.csv';

        $this->stream_report_csv('WSO_Course_Reporting', 'Country', $filter, $filename);
    }

    /**
     * admin_post_blueworx_export_tournament — tournament report CSV download.
     *
     * Gated by report_tournament_export feature flag (default OFF, constructor)
     * and EXPORT_CAP capability + wso_export nonce + rate-limit (guard_export).
     *
     * Snippet 33 had NO authentication; guard_export() intentionally closes
     * that public leak. Preserves WSO_Tournament_Reporting view, Tournament
     * Accreditation filter column, and tournament_export filename stem.
     */
    public function export_tournament(): void
    {
        $this->guard_export();

        $accreditation = isset($_GET['tournament_accreditation']) ? sanitize_text_field(wp_unslash($_GET['tournament_accreditation'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        $filter   = ($accreditation !== '') ? [$accreditation] : null;
        $filename = 'tournament_export' . ($filter ? '_' . sanitize_file_name($accreditation) : '') . '_' . gmdate('F_Y') . '.csv';

        $this->stream_report_csv('WSO_Tournament_Reporting', 'Tournament Accreditation', $filter, $filename);
    }

    /**
     * admin_post_blueworx_export_region — continent/region report CSV download.
     *
     * Gated by report_continent_export feature flag (constructor).
     * Auth model differs from guard_export():
     *   - All logged-in users may export, but only their own region.
     *   - Users holding EXPORT_CAP may export any valid region.
     * Both paths share nonce verification and the per-user rate limit.
     *
     * Preserves snippet 56's filename stem (data_export_<label>_F_Y.csv),
     * safe-label sanitisation, region key validation, and WSO_Course_Reporting view.
     */
    public function export_region(): void
    {
        $this->verify_export_nonce();
        $this->enforce_export_rate_limit();

        $region_key = isset($_GET['export_region']) ? sanitize_key(wp_unslash($_GET['export_region'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        if (!array_key_exists($region_key, self::REGIONS)) {
            wp_die(esc_html__('Invalid region specified.', 'blueworx-client-wso'), 400);
        }

        // Region-scoped authorisation: privileged users (EXPORT_CAP) may export
        // any region; all other logged-in users may only export their own.
        if (!current_user_can(BlueWorx_Config::EXPORT_CAP)) {
            if (!is_user_logged_in()) {
                wp_die(esc_html__('You must be logged in to access this feature.', 'blueworx-client-wso'), 403);
            }

            $own = $this->region_for_country($this->acf_user_value(get_current_user_id(), 'country'));

            if ($region_key !== $own) {
                wp_die(esc_html__('You can only export your own region.', 'blueworx-client-wso'), 403);
            }
        }

        $region    = self::REGIONS[$region_key];
        $countries = $region['countries'];
        $label     = $region['label'];

        $safe_label = preg_replace('/[^A-Za-z0-9_\-]/', '_', $label);
        $filename   = 'data_export_' . $safe_label . '_' . gmdate('F_Y') . '.csv';

        $this->stream_report_csv('WSO_Course_Reporting', 'Country', $countries, $filename);
    }

    // -------------------------------------------------------------------------
    // Pure resolver (no WP calls — unit-testable)
    // -------------------------------------------------------------------------

    /**
     * Return the region key for a given country string, or '' if not found.
     * Matching is strict / case-sensitive, mirroring the original snippet's
     * in_array( $country, $region['countries'], true ) semantics.
     *
     * @param string $country Country name as stored in the database.
     * @return string Region key (e.g. 'europe'), or '' when not matched.
     */
    private function region_for_country(string $country): string
    {
        if ($country === '') {
            return '';
        }

        foreach (self::REGIONS as $region_key => $region) {
            if (in_array($country, $region['countries'], true)) {
                return $region_key;
            }
        }

        return '';
    }

    // -------------------------------------------------------------------------
    // Dashboard shortcodes (task 4.4 — gated by report_buttons)
    // -------------------------------------------------------------------------

    /**
     * [user_reporting_shortcode] — national reporting download button (snippet 36).
     *
     * Renders a nonced link to admin_post_blueworx_export_courses pre-filtered
     * to the current user's country. Visible only to users holding EXPORT_CAP
     * (replaces the original's administrator||author check to match the endpoint).
     *
     * Markup (classes, text, rel, target) is preserved verbatim from snippet 36.
     *
     * @return string HTML button markup, empty string, or login-required message.
     */
    public function render_user_report_button(): string
    {
        if (!is_user_logged_in()) {
            return '<p class="custom-dashboard-button-error">'
                . esc_html__('Please log in to view this content.', 'blueworx-client-wso')
                . '</p>';
        }

        if (!current_user_can(BlueWorx_Config::EXPORT_CAP)) {
            return '';
        }

        $country = $this->acf_user_value(get_current_user_id(), 'country');

        $url = wp_nonce_url(
            add_query_arg(
                [
                    'action'  => 'blueworx_export_courses',
                    'country' => ($country !== '' ? $country : 'default'),
                ],
                admin_url('admin-post.php')
            ),
            'wso_export'
        );

        return '
            <a href="' . esc_url($url) . '"
               target="_blank"
               rel="noreferrer noopener">
                <span class="elementor-cta__button elementor-button elementor-size-">
                    Download User Report
                </span>
            </a>
        ';
    }

    /**
     * [continent_reporting_shortcode] — continent/region download button (snippet 56).
     *
     * Renders a nonced link to admin_post_blueworx_export_region for the
     * current user's resolved region. Hidden when the user has no mapped region.
     *
     * Markup (classes, text, rel, target) is preserved verbatim from snippet 56.
     *
     * @return string HTML button markup, empty string, or login-required message.
     */
    public function render_continent_report_button(): string
    {
        if (!is_user_logged_in()) {
            return '<p class="custom-dashboard-button-error">'
                . esc_html__('Please log in to view this content.', 'blueworx-client-wso')
                . '</p>';
        }

        $country = $this->acf_user_value(get_current_user_id(), 'country');
        $region  = $this->region_for_country($country);

        if ($region === '') {
            return '';
        }

        $url = wp_nonce_url(
            add_query_arg(
                [
                    'action'        => 'blueworx_export_region',
                    'export_region' => $region,
                ],
                admin_url('admin-post.php')
            ),
            'wso_export'
        );

        return sprintf(
            '<a href="%s" target="_blank" rel="noopener noreferrer">
            <span class="elementor-cta__button elementor-button">%s</span>
        </a>',
            esc_url($url),
            esc_html__('Download Continent Report', 'blueworx-client-wso')
        );
    }
}
