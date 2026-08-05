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

        if (BlueWorx_Feature_Registry::enabled('report_course_completion')) {
            add_action('admin_post_blueworx_export_course_report', [$this, 'export_course_report']);
        }

        if (BlueWorx_Feature_Registry::enabled('report_admin_user_export')) {
            add_action('admin_post_blueworx_export_admin_users', [$this, 'export_admin_user_report']);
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
     * Per-report throttle window in seconds. Short enough to be invisible to a
     * person downloading their reports one after another, long enough to blunt a
     * script hammering the same expensive export.
     */
    private const EXPORT_RATE_LIMIT_SECONDS = 15;

    /**
     * Enforce a per-user, per-report export rate limit via a transient.
     *
     * The slot is keyed by $bucket (the report type) so downloading one report
     * never blocks a *different* report — only repeated hits on the same report
     * within the window are throttled. Calls wp_die(429) and never returns if
     * the user is within the window; otherwise sets the transient and returns.
     *
     * @param string $bucket Report-type key isolating this endpoint's slot.
     */
    private function enforce_export_rate_limit(string $bucket = 'default'): void
    {
        $rate_key = 'wso_export_rl_' . get_current_user_id() . '_' . $bucket;

        if (get_transient($rate_key)) {
            wp_die(esc_html__('Please wait a moment before downloading this report again.', 'blueworx-client-wso'), 429);
        }

        set_transient($rate_key, 1, self::EXPORT_RATE_LIMIT_SECONDS);
    }

    /**
     * Pre-flight gate for course and tournament export endpoints (task 4.3).
     *
     * Enforces, in order:
     *   1. Capability — current user must hold BlueWorx_Config::EXPORT_CAP
     *      (replaces the originals' `current_user_can('administrator')` and,
     *      critically, closes snippet 33's total absence of auth).
     *   2. Nonce — $_GET['_wpnonce'] must verify against $nonce_action.
     *   3. Rate-limit — one export per user per report per throttle window,
     *      keyed by $bucket so distinct reports never block each other.
     *
     * Calls wp_die() and never returns on any failure.
     *
     * @param string $nonce_action Nonce action string; defaults to 'wso_export'.
     * @param string $bucket       Report-type key isolating this endpoint's rate-limit slot.
     */
    private function guard_export(string $nonce_action = 'wso_export', string $bucket = 'default'): void
    {
        if (!current_user_can(BlueWorx_Config::EXPORT_CAP)) {
            wp_die(esc_html__('You do not have permission to export this data.', 'blueworx-client-wso'), 403);
        }

        $this->verify_export_nonce($nonce_action);
        $this->enforce_export_rate_limit($bucket);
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
     * (Country), and filename stem (data_export). The 'default'→all-countries
     * behaviour is preserved only for unrestricted (manage_options) viewers;
     * a scoped viewer's 'default'/omitted country resolves to their own
     * country instead, never to "all".
     */
    public function export_courses(): void
    {
        $this->guard_export('wso_export', 'courses');

        $scope   = new BlueWorx_Report_Scope();
        $country = isset($_GET['country']) ? sanitize_text_field(wp_unslash($_GET['country'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        if (!$scope->is_unrestricted) {
            // A scoped viewer may only ever export their own country. An
            // omitted or 'default' country resolves to their own rather than
            // to "all", so dropping the parameter cannot widen the export.
            if ($country !== '' && $country !== 'default' && $country !== $scope->country) {
                wp_die(esc_html__('You can only export your own country.', 'blueworx-client-wso'), 403);
            }

            // 'default' is also the all-countries sentinel below; treating a
            // scoped country of 'default' as unset (rather than as a real,
            // matching country) stops that sentinel from ever being read out
            // of ACF data and used to unlock the unfiltered view.
            if ($scope->country === '' || $scope->country === 'default') {
                wp_die(
                    esc_html__('Your profile has no country set, so there is nothing to export.', 'blueworx-client-wso'),
                    403
                );
            }

            $country = $scope->country;
        }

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
     *
     * WSO_Tournament_Reporting has no country dimension, so a scoped viewer's
     * request could not be narrowed to their own data — the report is
     * restricted to unrestricted (manage_options) viewers only, expressed via
     * BlueWorx_Report_Scope so all three endpoints agree on that definition.
     */
    public function export_tournament(): void
    {
        $scope = new BlueWorx_Report_Scope();

        if (!$scope->is_unrestricted) {
            wp_die(esc_html__('You do not have permission to export this data.', 'blueworx-client-wso'), 403);
        }

        $this->guard_export('wso_export', 'tournament');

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
     *   - Unrestricted viewers (manage_options) may export any valid region.
     *   - Every other logged-in user — including EXPORT_CAP holders who are
     *     not admins — may export only their own resolved region; an unmapped
     *     or empty region is always denied. EXPORT_CAP does not widen access
     *     here: it only unlocks the course/tournament endpoints.
     *   - Logged-out callers get nothing.
     * Authorisation is checked before the nonce and rate-limit so a denied
     * caller never consumes the shared per-user rate-limit slot; the nonce is
     * still required for everyone who does pass authorisation.
     *
     * Preserves snippet 56's filename stem (data_export_<label>_F_Y.csv),
     * safe-label sanitisation, region key validation, and WSO_Course_Reporting view.
     */
    public function export_region(): void
    {
        if (!is_user_logged_in()) {
            wp_die(esc_html__('You must be logged in to access this feature.', 'blueworx-client-wso'), 403);
        }

        $region_key = isset($_GET['export_region']) ? sanitize_key(wp_unslash($_GET['export_region'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        if (!array_key_exists($region_key, BlueWorx_Report_Scope::REGIONS)) {
            wp_die(esc_html__('Invalid region specified.', 'blueworx-client-wso'), 400);
        }

        // Region-scoped authorisation: unrestricted viewers (manage_options)
        // may export any region; every other caller — EXPORT_CAP holder or
        // not — may only export their own. Resolved through
        // BlueWorx_Report_Scope so this endpoint and the User Database agree
        // on both "who is unrestricted" and "which region a person belongs to".
        $scope = new BlueWorx_Report_Scope();

        if (!$scope->is_unrestricted) {
            $own = BlueWorx_Report_Scope::region_for_country(
                $this->acf_user_value(get_current_user_id(), 'country')
            );

            if ($own === '' || $region_key !== $own) {
                wp_die(esc_html__('You can only export your own region.', 'blueworx-client-wso'), 403);
            }
        }

        $this->verify_export_nonce();
        $this->enforce_export_rate_limit('region');

        $region    = BlueWorx_Report_Scope::REGIONS[$region_key];
        $countries = $region['countries'];
        $label     = $region['label'];

        $safe_label = preg_replace('/[^A-Za-z0-9_\-]/', '_', $label);
        $filename   = 'data_export_' . $safe_label . '_' . gmdate('F_Y') . '.csv';

        $this->stream_report_csv('WSO_Course_Reporting', 'Country', $countries, $filename);
    }

    /**
     * admin_post_blueworx_export_course_report — LearnDash course completion CSV.
     *
     * Gated by report_course_completion (constructor) and EXPORT_CAP + nonce +
     * rate-limit (guard_export). Country resolution mirrors export_courses()
     * exactly: a restricted viewer is forced to their own country and 403s on
     * any other country, on no country, or if their own stored country is
     * literally 'default' (which would otherwise unlock the all-countries
     * sentinel below); an admin uses the requested country, or all countries
     * for 'default'/omitted.
     */
    public function export_course_report(): void
    {
        $this->guard_export('wso_export', 'course_report');

        $scope   = new BlueWorx_Report_Scope();
        $country = isset($_GET['country']) ? sanitize_text_field(wp_unslash($_GET['country'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        if (!$scope->is_unrestricted) {
            // A scoped viewer may only ever export their own country. An
            // omitted or 'default' country resolves to their own rather than
            // to "all", so dropping the parameter cannot widen the export.
            if ($country !== '' && $country !== 'default' && $country !== $scope->country) {
                wp_die(esc_html__('You can only export your own country.', 'blueworx-client-wso'), 403);
            }

            // 'default' is also the all-countries sentinel below; treating a
            // scoped country of 'default' as unset (rather than as a real,
            // matching country) stops that sentinel from ever being read out
            // of ACF data and used to unlock the unfiltered view.
            if ($scope->country === '' || $scope->country === 'default') {
                wp_die(
                    esc_html__('Your profile has no country set, so there is nothing to export.', 'blueworx-client-wso'),
                    403
                );
            }

            $country = $scope->country;
        }

        $filter   = ($country !== '' && $country !== 'default') ? $country : null;
        $filename = 'course_report' . ($filter !== null ? '_' . sanitize_file_name($country) : '_all') . '_' . gmdate('F_Y') . '.csv';

        $this->stream_course_report($filter, $filename);
    }

    /**
     * Run the pivoted LearnDash completion query and return its raw rows.
     *
     * One row per user in scope. Course data is pivoted with MAX(CASE ...):
     * a status rank of 2 (completed) / 1 (row exists, incomplete) / NULL (no
     * row), and the latest activity_completed timestamp. Shared by every
     * completion-based export so they cannot disagree about a user's status.
     *
     * @param string|null $country_filter Country to scope to, or null for all.
     * @return array<int, array<string, mixed>>
     */
    private function fetch_course_pivot_rows(?string $country_filter): array
    {
        global $wpdb;

        // Trusted integer course IDs from the catalog; safe to interpolate.
        $select_courses = [];
        foreach (array_keys(BlueWorx_Course_Catalog::COURSES) as $course_id) {
            $course_id = (int) $course_id;
            $select_courses[] = "MAX(CASE WHEN a.course_id = {$course_id} THEN IF(a.activity_status = 1, 2, 1) END) AS status_{$course_id}";
            $select_courses[] = "MAX(CASE WHEN a.course_id = {$course_id} THEN a.activity_completed END) AS completed_{$course_id}";
        }

        $select = "u.display_name AS display_name, u.user_email AS user_email,"
            . " MAX(CASE WHEN um.meta_key = 'federation' THEN um.meta_value END) AS federation,"
            . " MAX(CASE WHEN um.meta_key = 'country' THEN um.meta_value END) AS country,"
            . " MAX(CASE WHEN um.meta_key = 'level_3_status' THEN um.meta_value END) AS level_3_status,"
            . implode(', ', $select_courses);

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $sql = "SELECT {$select}"
            . " FROM {$wpdb->users} u"
            . " LEFT JOIN {$wpdb->usermeta} um ON um.user_id = u.ID AND um.meta_key IN ('federation', 'country', 'level_3_status')"
            . " LEFT JOIN {$wpdb->prefix}learndash_user_activity a ON a.user_id = u.ID AND a.activity_type = 'course'";

        if ($country_filter !== null) {
            // Restrict to users in one country via an indexed meta join; the
            // country value is the only user-supplied input and is bound.
            $sql .= $wpdb->prepare(
                " INNER JOIN {$wpdb->usermeta} sc ON sc.user_id = u.ID AND sc.meta_key = 'country' AND sc.meta_value = %s",
                $country_filter
            );
        }

        $sql .= " GROUP BY u.ID, u.display_name, u.user_email ORDER BY u.display_name ASC";

        $rows = $wpdb->get_results($sql, ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        return (array) $rows;
    }

    /**
     * admin_post_blueworx_export_admin_users — fixed-column user export.
     *
     * Administrators only: the report has no country dimension to narrow it
     * with, so a scoped viewer (WSO Rep) could not be given a safe version of
     * it and is refused outright — same model as the tournament export.
     *
     * The column set is deliberately fixed (no picker, no filters): name,
     * email, country, then a status and completion date per course, then the
     * Level 3 status. Expiry dates are not included.
     */
    public function export_admin_user_report(): void
    {
        $scope = new BlueWorx_Report_Scope();

        if (!$scope->is_unrestricted) {
            wp_die(esc_html__('You do not have permission to export this data.', 'blueworx-client-wso'), 403);
        }

        $this->guard_export('wso_export', 'admin_users');

        $this->stream_admin_user_report('user_export_all_' . gmdate('F_Y') . '.csv');
    }

    /**
     * Stream the fixed-column administrator user export, then exit.
     *
     * Reuses the shared completion pivot, then emits only the status and
     * completion-date cells for each course — the expiry columns the Course
     * Report carries are dropped here.
     *
     * @param string $filename CSV download filename.
     */
    private function stream_admin_user_report(string $filename): void
    {
        $rows = $this->fetch_course_pivot_rows(null);

        if (empty($rows)) {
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

        // The header labels and the per-row cells are both derived from this
        // one ordered key list, so they cannot disagree on column count.
        $course_keys = [];
        $course_headers = [];
        foreach (BlueWorx_Course_Catalog::COURSES as $course_id => $course) {
            $course_keys[] = 'course_status_' . $course_id;
            $course_keys[] = 'course_completed_' . $course_id;
            $course_headers[] = $course['report_label'];
            $course_headers[] = $course['report_label'] . ' Completion Date';
        }

        $header = array_merge(
            ['User Name', 'User Email', 'Country'],
            $course_headers,
            ['Level 3 Status']
        );
        fputcsv($output, array_map([$this, 'protect_csv_value'], $header));

        foreach ($rows as $row) {
            $cells = BlueWorx_Course_Catalog::cell_values($row);

            $line = [
                (string) ($row['display_name'] ?? ''),
                (string) ($row['user_email'] ?? ''),
                (string) ($row['country'] ?? ''),
            ];

            foreach ($course_keys as $key) {
                $line[] = (string) ($cells[$key] ?? '');
            }

            $line[] = (string) ($row['level_3_status'] ?? '');

            fputcsv($output, array_map([$this, 'protect_csv_value'], $line));
        }

        fclose($output);
        // phpcs:enable WordPress.WP.AlternativeFunctions
        exit;
    }

    /**
     * Build the pivoted LearnDash completion query, format each row against the
     * course catalog, and stream it as a CSV download, then exit.
     *
     * One row per user in scope. Course data is pivoted with MAX(CASE ...):
     * a status rank of 2 (completed) / 1 (row exists, incomplete) / NULL (no
     * row), and the latest activity_completed timestamp. Expiry is computed in
     * PHP so the rule lives in the unit-tested catalog, not in SQL.
     *
     * @param string|null $country_filter Country to scope to, or null for all.
     * @param string      $filename       CSV download filename.
     */
    private function stream_course_report(?string $country_filter, string $filename): void
    {
        $rows = $this->fetch_course_pivot_rows($country_filter);

        if (empty($rows)) {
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

        $header = array_merge(
            ['User Name', 'User Email', 'Federation', 'Country'],
            BlueWorx_Course_Catalog::course_column_headers(),
            ['Level 3 Status']
        );
        fputcsv($output, array_map([$this, 'protect_csv_value'], $header));

        foreach ($rows as $row) {
            fputcsv($output, array_map([$this, 'protect_csv_value'], $this->build_course_report_row($row)));
        }

        fclose($output);
        // phpcs:enable WordPress.WP.AlternativeFunctions
        exit;
    }

    /**
     * Assemble one CSV line from a pivoted query row, in report column order.
     *
     * @param array<string, mixed> $row Associative query row.
     * @return array<int, string>
     */
    private function build_course_report_row(array $row): array
    {
        $line = [
            (string) ($row['display_name'] ?? ''),
            (string) ($row['user_email'] ?? ''),
            (string) ($row['federation'] ?? ''),
            (string) ($row['country'] ?? ''),
        ];

        // Per-course status/date/expiry cells, in report_columns() order —
        // shared with the on-screen table so the two cannot drift.
        foreach (BlueWorx_Course_Catalog::cell_values($row) as $value) {
            $line[] = $value;
        }

        $line[] = (string) ($row['level_3_status'] ?? '');

        return $line;
    }

    // -------------------------------------------------------------------------
    // Pure resolver (no WP calls — unit-testable)
    // -------------------------------------------------------------------------

    /**
     * Return the region key for a given country string, or '' if not found.
     *
     * Delegates to BlueWorx_Report_Scope, which now owns the region map so the
     * User Database and these endpoints cannot disagree about which countries
     * are in which region. Kept as a private method because the existing unit
     * test reaches it by reflection.
     *
     * @param string $country Country name as stored in the database.
     * @return string Region key (e.g. 'europe'), or '' when not matched.
     */
    private function region_for_country(string $country): string
    {
        return BlueWorx_Report_Scope::region_for_country($country);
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

        // rawurlencode() the value before add_query_arg() sees it: WP's
        // add_query_arg() disables its own URL-encoding, so a raw country
        // containing '&' (e.g. "Trinidad & Tobago") would otherwise be split
        // at the ampersand and truncate the query value.
        $url = wp_nonce_url(
            add_query_arg(
                [
                    'action'  => 'blueworx_export_courses',
                    'country' => rawurlencode($country !== '' ? $country : 'default'),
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

        // $region is a safe slug (a BlueWorx_Report_Scope::REGIONS key), but
        // encoded for consistency with render_user_report_button() above.
        $url = wp_nonce_url(
            add_query_arg(
                [
                    'action'        => 'blueworx_export_region',
                    'export_region' => rawurlencode($region),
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
