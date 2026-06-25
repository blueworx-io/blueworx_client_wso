<?php
/**
 * BlueWorx Reporting — continent/region export scaffold.
 *
 * Ports WSO snippet 56 (continent reporting endpoint).
 * Phase 4.1: export capability registration + region map + pure resolver.
 * Export endpoints are wired in 4.3/4.4 — not yet.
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

        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? '')), $nonce_action)) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
            wp_die(esc_html__('Security check failed. Please reload the page and try again.', 'blueworx-client-wso'), 403);
        }

        $rate_key = 'wso_export_rl_' . get_current_user_id();

        if (get_transient($rate_key)) {
            wp_die(esc_html__('Please wait a moment before downloading another report.', 'blueworx-client-wso'), 429);
        }

        set_transient($rate_key, 1, 60);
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
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $query = "SELECT * FROM `{$view_name}`";
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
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
}
