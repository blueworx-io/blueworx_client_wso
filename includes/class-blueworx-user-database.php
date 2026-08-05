<?php

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_User_Database
{
    use BlueWorx_Acf_Reader;
    use BlueWorx_Csv_Export;

    private const QUERY_VAR = 'blueworx_user_database';
    private const ROUTE_PATH = 'wso-user-database';
    private const REWRITE_VERSION_OPTION = 'blueworx_user_database_rewrite_version';
    private const REWRITE_VERSION = '1';
    private const TOTAL_USERS_CACHE_KEY = 'blueworx_user_database_total_users';
    private const TOTAL_USERS_CACHE_TTL = 5 * MINUTE_IN_SECONDS;
    private const PER_PAGE_DEFAULT = 25;
    private const EXPORT_BATCH = 500;
    private const FIELD_VALUES_LIMIT = 200;
    private const FIELD_VALUES_CACHE_KEY_PREFIX = 'blueworx_user_database_field_values_';
    private const FIELD_VALUES_CACHE_TTL = 15 * MINUTE_IN_SECONDS;
    private const FILTERABLE_FIELDS = [
        'country',
        'federation',
        'level_3_status',
        'level_4_approved',
        'psa_group_communications',
        'tournament_accreditation',
        'latest_course',
    ];

    /**
     * The ONLY ACF fields a restricted viewer (WSO Rep) may see. A Rep's field
     * list is reduced to this allowlist at the get_acf_user_fields() boundary,
     * so any field not named here — sensitive PII (date of birth, address,
     * phone, gender), internal identifiers, and any ACF field added in future —
     * is never exposed to a Rep as a table column, filter chip, Report Settings
     * option, value dropdown, sort key or CSV column, even via a crafted
     * request. Fail-closed by design: new fields are administrator-only until
     * explicitly added here. The core Role column is hidden from Reps separately
     * (it is not an ACF field): server-side in the CSV export and client-side in
     * the table.
     */
    private const REP_VISIBLE_FIELDS = [
        'country',
        'federation',
        'level_3_status',
        'level_4_approved',
        'tournament_accreditation',
        'latest_course',
    ];

    /**
     * Display-label overrides for the report UI, keyed by ACF field name. Lets
     * the report relabel a field without editing its ACF definition, which the
     * profile form and other consumers share. Applied for every viewer.
     */
    private const FIELD_LABEL_OVERRIDES = [
        'latest_course' => 'Latest WSO Course',
    ];

    /** @var BlueWorx_Report_Scope|null Memoised per-request viewer scope. */
    private $scope = null;

    public function __construct()
    {
        add_action('admin_menu', [$this, 'add_admin_link']);
        add_action('init', [$this, 'register_route']);
        add_filter('query_vars', [$this, 'register_query_var']);
        add_action('template_redirect', [$this, 'maybe_render_standalone_page']);
        add_action('wp_ajax_blueworx_load_user_database', [$this, 'ajax_load_users']);
        add_action('wp_ajax_blueworx_user_database_field_values', [$this, 'ajax_field_values']);
        add_action('admin_post_blueworx_export_user_database', [$this, 'export_users']);
    }

    /**
     * Viewer scope for this request, resolved once and reused.
     *
     * Every data path in this class routes through here so the page gate, the
     * table query, the distinct-value scan, the user count and the CSV export
     * cannot disagree about which rows the viewer is entitled to.
     */
    private function scope(): BlueWorx_Report_Scope
    {
        if ($this->scope === null) {
            $this->scope = new BlueWorx_Report_Scope();
        }

        return $this->scope;
    }

    /**
     * Adds a Users submenu item that links straight to the standalone front-end
     * page instead of rendering inside wp-admin.
     */
    public function add_admin_link(): void
    {
        add_submenu_page(
            'users.php',
            'User Database',
            'User Database',
            BlueWorx_Config::EXPORT_CAP,
            $this->get_page_url()
        );
    }

    public function register_route(): void
    {
        add_rewrite_rule('^' . self::ROUTE_PATH . '/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top');
        $this->maybe_flush_rewrite_rules();
    }

    public function register_query_var(array $vars): array
    {
        $vars[] = self::QUERY_VAR;

        return $vars;
    }

    private function maybe_flush_rewrite_rules(): void
    {
        if (get_option(self::REWRITE_VERSION_OPTION) === self::REWRITE_VERSION) {
            return;
        }

        flush_rewrite_rules(false);
        update_option(self::REWRITE_VERSION_OPTION, self::REWRITE_VERSION, false);
    }

    public function get_page_url(): string
    {
        if (get_option('permalink_structure')) {
            return home_url('/' . self::ROUTE_PATH . '/');
        }

        return add_query_arg(self::QUERY_VAR, '1', home_url('/'));
    }

    public function maybe_render_standalone_page(): void
    {
        if (!get_query_var(self::QUERY_VAR)) {
            return;
        }

        if (!is_user_logged_in()) {
            auth_redirect();
        }

        if (!$this->scope()->can_view) {
            wp_die(
                esc_html__('You do not have permission to view this page.', 'blueworx-client-wso'),
                esc_html__('Access denied', 'blueworx-client-wso'),
                ['response' => 403]
            );
        }

        nocache_headers();
        $this->render_standalone_page();
        exit;
    }

    private function render_standalone_page(): void
    {
        $config = [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'exportUrl' => admin_url('admin-post.php'),
            'nonce' => wp_create_nonce('blueworx_user_database'),
            'exportNonce' => wp_create_nonce('blueworx_export_user_database'),
        ];

        wp_register_style(
            'blueworx-user-database',
            BLUEWORX_CLIENT_WSO_URL . 'assets/user-database.css',
            [],
            BLUEWORX_CLIENT_WSO_VERSION
        );
        wp_register_script(
            'blueworx-user-database',
            BLUEWORX_CLIENT_WSO_URL . 'assets/user-database.js',
            [],
            BLUEWORX_CLIENT_WSO_VERSION,
            true
        );

        // Hand the front-end app its config as escaped JSON, printed just before
        // the app script runs.
        wp_add_inline_script(
            'blueworx-user-database',
            'window.blueworxUserDatabase = ' . wp_json_encode($config) . ';',
            'before'
        );

        wp_enqueue_style('blueworx-user-database');
        wp_enqueue_script('blueworx-user-database');
        ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?php esc_html_e('WSO User Database', 'blueworx-client-wso'); ?></title>
    <?php wp_print_styles('blueworx-user-database'); ?>
</head>
<body class="bwudb-standalone">
        <?php $this->render_app_markup(); ?>
    <?php wp_print_scripts('blueworx-user-database'); ?>
</body>
</html>
        <?php
    }

    /**
     * Build a nonced admin-post URL for one of the reporting exports.
     *
     * These point at BlueWorx_Reporting's existing endpoints — the buttons add
     * no new export code, they are a second entry point to the same handlers,
     * and those handlers re-check the viewer's scope themselves.
     *
     * add_query_arg() builds its query string via _http_build_query() with
     * URL-encoding disabled, so a raw value containing '&' (e.g. an ACF
     * country of "Trinidad & Tobago") would be emitted as a bare separator
     * and truncate the value. Every value is rawurlencode()'d first so
     * add_query_arg() — which does no encoding of its own — cannot mangle it.
     *
     * @param string               $action Admin-post action name.
     * @param array<string,string> $args   Extra query arguments.
     * @return string
     */
    private function report_url(string $action, array $args = []): string
    {
        $query_args = array_map('rawurlencode', array_merge(['action' => $action], $args));

        return wp_nonce_url(
            add_query_arg(
                $query_args,
                admin_url('admin-post.php')
            ),
            'wso_export'
        );
    }

    /**
     * Inline gear glyph for the Report Settings toggle, so it reads as a
     * settings control rather than another download button. Returns a static,
     * self-contained SVG string (currentColor, decorative) — no user data, so
     * it is echoed without escaping at the call site.
     *
     * @return string
     */
    private function settings_gear_icon(): string
    {
        return '<svg class="bwudb-gear" viewBox="0 0 24 24" width="15" height="15" aria-hidden="true" focusable="false">'
            . '<path fill="currentColor" d="M19.14 12.94a7.5 7.5 0 0 0 0-1.88l2.03-1.58a.5.5 0 0 0 .12-.64l-1.92-3.32a.5.5 0 0 0-.6-.22l-2.39.96a7 7 0 0 0-1.62-.94l-.36-2.54a.5.5 0 0 0-.5-.42h-3.84a.5.5 0 0 0-.5.42l-.36 2.54a7 7 0 0 0-1.62.94l-2.39-.96a.5.5 0 0 0-.6.22L2.31 8.86a.5.5 0 0 0 .12.64l2.03 1.58a7.5 7.5 0 0 0 0 1.88l-2.03 1.58a.5.5 0 0 0-.12.64l1.92 3.32a.5.5 0 0 0 .6.22l2.39-.96a7 7 0 0 0 1.62.94l.36 2.54a.5.5 0 0 0 .5.42h3.84a.5.5 0 0 0 .5-.42l.36-2.54a7 7 0 0 0 1.62-.94l2.39.96a.5.5 0 0 0 .6-.22l1.92-3.32a.5.5 0 0 0-.12-.64l-2.03-1.58ZM12 15.5A3.5 3.5 0 1 1 12 8.5a3.5 3.5 0 0 1 0 7Z"/>'
            . '</svg>';
    }

    /**
     * Render the report download buttons into the hero.
     *
     * A restricted viewer gets fixed, pre-scoped one-click links: no choices to
     * make, and nothing that depends on the table's current filter state — the
     * point of these buttons is a standard export without configuring the table.
     * An unrestricted viewer gets the same reports as dropdown pickers.
     */
    private function render_report_buttons(): void
    {
        $scope = $this->scope();

        if (!$scope->is_unrestricted) {
            $this->render_scoped_report_buttons($scope);
            return;
        }

        // Fixed-column administrator export: one click, no options, so it is a
        // direct link rather than a picker.
        if (BlueWorx_Feature_Registry::enabled('report_admin_user_export')) {
            printf(
                '<a class="button bwudb-report-direct" href="%s" target="_blank" rel="noreferrer noopener">%s</a>',
                esc_url($this->report_url('blueworx_export_admin_users')),
                esc_html__('WSO User Export', 'blueworx-client-wso')
            );
        }

        if (BlueWorx_Feature_Registry::enabled('report_user_export')) {
            $this->render_report_picker(
                'country',
                __('Country Report', 'blueworx-client-wso'),
                array_merge(
                    [['value' => 'default', 'label' => __('All countries', 'blueworx-client-wso')]],
                    $this->get_field_values('country')['values']
                ),
                'blueworx_export_courses',
                'country'
            );
        }

        if (BlueWorx_Feature_Registry::enabled('report_continent_export')) {
            $regions = [];
            foreach (array_keys(BlueWorx_Report_Scope::REGIONS) as $region_key) {
                $regions[] = [
                    'value' => $region_key,
                    'label' => BlueWorx_Report_Scope::region_display_label($region_key),
                ];
            }

            $this->render_report_picker(
                'region',
                __('Continent Report', 'blueworx-client-wso'),
                $regions,
                'blueworx_export_region',
                'export_region'
            );
        }

        // Tournament reporting is administrator-only and ships disabled; the
        // button only appears once the feature is switched on in settings.
        if (BlueWorx_Feature_Registry::enabled('report_tournament_export')) {
            $this->render_report_picker(
                'tournament',
                __('Tournament Report', 'blueworx-client-wso'),
                array_merge(
                    [['value' => '', 'label' => __('All accreditations', 'blueworx-client-wso')]],
                    $this->get_field_values('tournament_accreditation')['values']
                ),
                'blueworx_export_tournament',
                'tournament_accreditation'
            );
        }

        if (BlueWorx_Feature_Registry::enabled('report_course_completion')) {
            $this->render_report_picker(
                'course',
                __('Course Report', 'blueworx-client-wso'),
                array_merge(
                    [['value' => 'default', 'label' => __('All countries', 'blueworx-client-wso')]],
                    $this->get_field_values('country')['values']
                ),
                'blueworx_export_course_report',
                'country'
            );
        }
    }

    /**
     * Fixed, pre-scoped download links for a restricted viewer.
     *
     * The country button is omitted when the viewer has no country (there is
     * nothing to export and the endpoint would 403) or when report_user_export
     * is disabled (the admin_post hook is never registered, so the link would
     * be dead); the continent button is likewise omitted when their country
     * maps to no region or report_continent_export is disabled.
     */
    private function render_scoped_report_buttons(BlueWorx_Report_Scope $scope): void
    {
        if ($scope->country !== '' && BlueWorx_Feature_Registry::enabled('report_user_export')) {
            printf(
                '<a class="button bwudb-report-direct" href="%s" target="_blank" rel="noreferrer noopener">%s</a>',
                esc_url($this->report_url('blueworx_export_courses', ['country' => $scope->country])),
                esc_html(
                    sprintf(
                        /* translators: %s: the viewer's own country. */
                        __('Download %s Report', 'blueworx-client-wso'),
                        $scope->country
                    )
                )
            );
        }

        if ($scope->region !== '' && BlueWorx_Feature_Registry::enabled('report_continent_export')) {
            printf(
                '<a class="button bwudb-report-direct" href="%s" target="_blank" rel="noreferrer noopener">%s</a>',
                esc_url($this->report_url('blueworx_export_region', ['export_region' => $scope->region])),
                esc_html(
                    sprintf(
                        /* translators: %s: the viewer's own region, e.g. Europe. */
                        __('Download %s Report', 'blueworx-client-wso'),
                        BlueWorx_Report_Scope::region_display_label($scope->region)
                    )
                )
            );
        }

        if ($scope->country !== '' && BlueWorx_Feature_Registry::enabled('report_course_completion')) {
            printf(
                '<a class="button bwudb-report-direct" href="%s" target="_blank" rel="noreferrer noopener">%s</a>',
                esc_url($this->report_url('blueworx_export_course_report', ['country' => $scope->country])),
                esc_html(
                    sprintf(
                        /* translators: %s: the viewer's own country. */
                        __('Download %s Course Report', 'blueworx-client-wso'),
                        $scope->country
                    )
                )
            );
        }
    }

    /**
     * One dropdown report button: a toggle plus a panel of nonced download links.
     *
     * Markup mirrors the existing Config Report / ACF filter popovers so the
     * same open-close behaviour and styling apply.
     *
     * @param string                              $key       Short identifier used in the data attribute.
     * @param string                              $label     Button text.
     * @param array<int, array{value: string, label: string}> $options Download options.
     * @param string                              $action    Admin-post action name.
     * @param string                              $param     Query argument carrying the option value.
     */
    private function render_report_picker(string $key, string $label, array $options, string $action, string $param): void
    {
        ?>
        <div class="bwudb-report-wrap" data-report="<?php echo esc_attr($key); ?>">
            <button type="button" class="button bwudb-report-toggle" aria-expanded="false">
                <?php echo esc_html($label); ?>
            </button>
            <div class="bwudb-report-panel" hidden>
                <?php foreach ($options as $option) : ?>
                    <a
                        class="bwudb-report-option"
                        href="<?php echo esc_url($this->report_url($action, [$param => $option['value']])); ?>"
                        target="_blank"
                        rel="noreferrer noopener"
                    ><?php echo esc_html($option['label']); ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    private function render_app_markup(): void
    {
        $roles = wp_roles()->get_names();
        $acf_fields = $this->get_acf_user_fields();
        $default_fields = $this->get_default_acf_fields($acf_fields);
        ?>
        <div class="bwudb">
            <section class="bwudb-hero">
                <div class="bwudb-hero-bg" aria-hidden="true"></div>
                <div>
                    <p class="bwudb-eyebrow">WSO USER REPORTING</p>
                    <h1>WSO User Database</h1>
                    <p>Search, filter and export WSO user data.</p>
                </div>
                <div class="bwudb-hero-actions">
                    <div class="bwudb-actions-row bwudb-actions-reports">
                        <?php $this->render_report_buttons(); ?>
                    </div>
                    <div class="bwudb-actions-row bwudb-actions-main">
                    <?php
                    // The Dashboard link points at wp-admin, which is an
                    // administrator destination. A restricted viewer (WSO Rep)
                    // has no business there, so the link is not rendered for
                    // them at all rather than merely hidden.
                    ?>
                    <?php if ($this->scope()->is_unrestricted) : ?>
                    <a class="button bwudb-back" href="<?php echo esc_url(admin_url()); ?>">
                        &larr; Dashboard
                    </a>
                    <?php endif; ?>
                    <?php
                    // Report Settings (column configuration) is an administrator
                    // control. A restricted viewer (WSO Rep) gets a fixed report
                    // view, so the toggle is hidden for them. The picker markup
                    // still renders (hidden) so its default-checked fields keep
                    // driving the Rep's columns and filter chips client-side.
                    ?>
                    <div class="bwudb-columns-wrap"<?php echo $this->scope()->is_unrestricted ? '' : ' hidden'; ?>>
                        <button type="button" class="button bwudb-config-toggle" id="bwudb-columns-toggle" aria-expanded="false">
                            <?php echo $this->settings_gear_icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG constant ?>
                            <span>Report Settings</span>
                        </button>
                        <div class="bwudb-columns" id="bwudb-columns" hidden>
                            <strong>Choose ACF fields</strong>
                            <?php if (empty($acf_fields)) : ?>
                                <p>No ACF user fields were found.</p>
                            <?php else : ?>
                                <?php foreach ($acf_fields as $field_name => $field) : ?>
                                    <label class="bwudb-acf-field-toggle" data-field="<?php echo esc_attr($field_name); ?>" data-filterable="<?php echo !empty($field['filterable']) ? '1' : '0'; ?>">
                                        <input
                                            type="checkbox"
                                            value="<?php echo esc_attr($field_name); ?>"
                                            <?php checked(in_array($field_name, $default_fields, true)); ?>
                                        >
                                        <span><?php echo esc_html($field['label']); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            <?php endif; ?>

                            <strong class="bwudb-columns-group">Course completion columns</strong>
                            <?php foreach ($this->course_columns_all() as $course_key => $course_column) : ?>
                                <label class="bwudb-course-col-toggle" data-field="<?php echo esc_attr($course_key); ?>">
                                    <input type="checkbox" value="<?php echo esc_attr($course_key); ?>" checked>
                                    <span><?php echo esc_html($course_column['label']); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <a class="button button-primary bwudb-export" id="bwudb-export" href="#">
                        Export CSV
                    </a>
                    </div>
                </div>
            </section>

            <section class="bwudb-stats" aria-label="User totals">
                <article>
                    <span>Site users</span>
                    <strong id="bwudb-total-users">&mdash;</strong>
                </article>
                <article>
                    <span>Matching users</span>
                    <strong id="bwudb-matching-users">&mdash;</strong>
                </article>
            </section>

            <section class="bwudb-panel">
                <div class="bwudb-filters">
                    <label class="bwudb-search">
                        <span class="screen-reader-text">Search users</span>
                        <input type="search" id="bwudb-search" placeholder="Search name, email or user ID">
                    </label>

                    <?php if ($this->scope()->is_unrestricted) : ?>
                    <label class="bwudb-filter-role">
                        <span>Role</span>
                        <select id="bwudb-role">
                            <option value="">All roles</option>
                            <?php foreach ($roles as $role_key => $role_name) : ?>
                                <option value="<?php echo esc_attr($role_key); ?>"><?php echo esc_html($role_name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <?php endif; ?>

                    <div class="bwudb-acf-filters" id="bwudb-acf-filters"></div>

                    <label class="bwudb-per-page">
                        <span>Rows</span>
                        <select id="bwudb-per-page">
                            <option value="25">25</option>
                            <option value="50">50</option>
                            <option value="100">100</option>
                        </select>
                    </label>
                </div>

                <div class="bwudb-notice" id="bwudb-notice" hidden></div>

                <div class="bwudb-table-scroll">
                    <table class="bwudb-table">
                        <thead id="bwudb-table-head"></thead>
                        <tbody id="bwudb-table-body">
                            <tr>
                                <td class="bwudb-loading">Loading user data&hellip;</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <footer class="bwudb-footer">
                    <span id="bwudb-results">Loading users&hellip;</span>
                    <nav class="bwudb-pagination" aria-label="User database pages">
                        <button type="button" class="button" id="bwudb-prev">Previous</button>
                        <span id="bwudb-page-label">Page 1</span>
                        <button type="button" class="button" id="bwudb-next">Next</button>
                    </nav>
                </footer>
            </section>
        </div>
        <?php
    }

    public function ajax_load_users(): void
    {
        if (!$this->scope()->can_view) {
            wp_send_json_error(['message' => 'You do not have permission to view this data.'], 403);
        }

        check_ajax_referer('blueworx_user_database', 'nonce');

        $request = wp_unslash($_POST);

        wp_send_json_success($this->get_user_page($request));
    }

    public function export_users(): void
    {
        if (!$this->scope()->can_view) {
            wp_die('You do not have permission to export this data.');
        }

        check_admin_referer('blueworx_export_user_database', 'nonce');

        $request = wp_unslash($_GET);
        $params = $this->parse_request($request);
        $acf_fields = $params['acf_fields'];
        // Course-completion columns are part of the table configuration, so the
        // CSV carries exactly the ones currently selected — same keys, same
        // order as the on-screen table. The header labels and the per-row cells
        // are both taken from this one resolved list so they cannot disagree on
        // how many columns there are.
        $course_columns = $this->public_course_columns($params['course_columns']);
        $course_keys = array_column($course_columns, 'key');

        $filename = 'blueworx-users-' . gmdate('Y-m-d') . '.csv';

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        if (function_exists('wp_raise_memory_limit')) {
            wp_raise_memory_limit('admin');
        }

        // The export streams in batches and can be large, so lift the time limit
        // for the duration of the download where the host allows it.
        if (function_exists('set_time_limit')) {
            @set_time_limit(0); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_set_time_limit, Squiz.PHP.DiscouragedFunctions.Discouraged
        }

        // Streaming a CSV download to the PHP output buffer; the WP_Filesystem
        // API does not apply to an output stream, so direct stream calls are used.
        // phpcs:disable WordPress.WP.AlternativeFunctions
        $output = fopen('php://output', 'w');

        // Role is hidden from restricted viewers (WSO Reps), matching the
        // on-screen table; the header and every row must agree on its presence.
        $show_role = $this->scope()->is_unrestricted;

        $header = array_merge(
            ['User ID', 'Name', 'Username', 'Email'],
            $show_role ? ['Role'] : [],
            ['Registered']
        );

        fputcsv($output, array_merge(
            $header,
            array_map(static function (array $field): string {
                return $field['label'];
            }, $acf_fields),
            array_map(static function (array $column): string {
                return $column['label'];
            }, $course_columns)
        ));

        $role_names = wp_roles()->get_names();
        $page = 1;

        do {
            $query = new WP_User_Query($this->build_export_batch_args($params, $page));
            $user_ids = array_map('intval', (array) $query->get_results());

            if (!empty($user_ids)) {
                cache_users($user_ids);

                // One pivoted LearnDash query per batch, mirroring the table.
                $course_cells = $this->get_course_cells($user_ids, $course_keys);

                foreach ($user_ids as $user_id) {
                    $user = get_userdata($user_id);
                    if (!$user) {
                        continue;
                    }

                    $row = $this->build_row($user, $acf_fields, $role_names, $course_cells[$user_id] ?? []);
                    $this->write_export_row($output, $row, $acf_fields, $course_keys);
                }

                // Free each batch so peak memory stays bounded on large sites.
                foreach ($user_ids as $user_id) {
                    clean_user_cache($user_id);
                }
            }

            $page++;
        } while (count($user_ids) === self::EXPORT_BATCH);

        fclose($output);
        // phpcs:enable WordPress.WP.AlternativeFunctions
        exit;
    }

    /**
     * Returns a single page of users, fully resolved server-side so only the
     * rows on screen are ever hydrated.
     */
    private function get_user_page(array $request): array
    {
        $params = $this->parse_request($request);
        $acf_fields = $params['acf_fields'];

        $query = new WP_User_Query($this->build_user_query_args($params, $params['page']));
        $matching = (int) $query->get_total();
        $per_page = $params['per_page'];
        $total_pages = max(1, (int) ceil($matching / $per_page));
        $page = min(max(1, $params['page']), $total_pages);

        $user_ids = array_map('intval', (array) $query->get_results());

        // If the requested page ran past the end of the result set (e.g. a
        // filter shrank it), re-query at the clamped page so the response is
        // still populated.
        if ($page !== $params['page'] && $matching > 0) {
            $query = new WP_User_Query($this->build_user_query_args($params, $page));
            $user_ids = array_map('intval', (array) $query->get_results());
        }

        $course_columns = $params['course_columns'];
        $rows = $this->build_rows($user_ids, $acf_fields, $course_columns);

        return $this->build_response($rows, $page, $matching, $params, $acf_fields, $course_columns);
    }

    private function build_response(array $rows, int $page, int $matching, array $params, array $acf_fields, array $course_columns = []): array
    {
        $per_page = $params['per_page'];

        return [
            'rows' => $rows,
            'page' => $page,
            'per_page' => $per_page,
            'total_pages' => max(1, (int) ceil($matching / $per_page)),
            'matching' => $matching,
            'total_users' => $this->count_total_users(),
            'acf_fields' => $this->public_acf_fields($acf_fields),
            'course_columns' => $this->public_course_columns($course_columns),
            'scope' => [
                'restricted'      => !$this->scope()->is_unrestricted,
                'country'         => $this->scope()->country,
                'missing_country' => !$this->scope()->is_unrestricted && $this->scope()->country === '',
            ],
        ];
    }

    private function parse_request(array $request): array
    {
        $sort = sanitize_key((string) ($request['sort'] ?? 'registered'));
        $order = strtolower((string) ($request['order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        $fields = $this->get_acf_user_fields();
        [$orderby, $order, $sort_meta] = $this->resolve_orderby($sort, $order, $fields);

        // The Role filter is administrator-only. Drop it for a restricted
        // viewer so a crafted role= request cannot narrow their table (and, by
        // inference, disclose the role membership the hidden Role column and
        // Role-less CSV withhold).
        $role = $this->scope()->is_unrestricted
            ? sanitize_key((string) ($request['role'] ?? ''))
            : '';

        return [
            'search' => sanitize_text_field((string) ($request['search'] ?? '')),
            'role' => $role,
            'sort' => $sort,
            'order' => $order,
            'orderby' => $orderby,
            'sort_meta' => $sort_meta,
            'sort_meta_numeric' => $sort_meta !== '' && (($fields[$sort_meta]['type'] ?? '') === 'number'),
            'page' => max(1, absint($request['page'] ?? 1)),
            'per_page' => $this->sanitize_per_page($request['per_page'] ?? self::PER_PAGE_DEFAULT),
            'acf_fields' => $this->get_selected_acf_fields($request, $fields),
            'acf_filter' => $this->parse_acf_filter($request, $fields),
            'course_columns' => $this->get_selected_course_columns($request),
        ];
    }

    /**
     * Validates the requested per-field value selections. Drops unknown fields,
     * non-array value lists, and (for choice fields) values the field does not
     * define. Returns map of field => ['values'=>string[], 'multiple'=>bool].
     */
    private function parse_acf_filter(array $request, array $available_fields): array
    {
        $raw = $request['acf_filter'] ?? [];
        if (!is_array($raw)) {
            return [];
        }

        $filters = [];

        foreach ($raw as $field => $values) {
            $field = sanitize_key((string) $field);

            if (!isset($available_fields[$field]) || !is_array($values)) {
                continue;
            }

            $choices = $available_fields[$field]['choices'] ?? [];
            $clean = [];

            foreach ($values as $value) {
                if (!is_scalar($value)) {
                    continue;
                }

                $value = sanitize_text_field((string) $value);
                if ($value === '') {
                    continue;
                }

                // For choice fields, only honour values the field defines.
                if (!empty($choices) && !isset($choices[$value])) {
                    continue;
                }

                $clean[] = $value;
            }

            $clean = array_values(array_unique($clean));

            if (!empty($clean)) {
                $filters[$field] = [
                    'values' => $clean,
                    'multiple' => !empty($available_fields[$field]['multiple']),
                ];
            }
        }

        return $filters;
    }

    /**
     * Builds a WP_User_Query meta_query from validated filters. OR within a
     * field, AND across fields. Scalar fields match exactly; multi-value
     * (serialized) fields match the quoted value within the serialized blob so
     * "Level 4" cannot match "Level 45".
     */
    private function build_meta_query(array $filters): array
    {
        if (empty($filters)) {
            return [];
        }

        $meta_query = ['relation' => 'AND'];

        foreach ($filters as $field => $config) {
            $values = $config['values'];

            if (empty($config['multiple'])) {
                // Scalar field: exact match against any selected value. This
                // matches only users with a stored meta row equal to a selected
                // value; users who never saved the field (no meta row) are not
                // matched even when the column would display a default — e.g. a
                // true_false field renders unset as "No" but has no '0' row.
                $meta_query[] = [
                    'key' => $field,
                    'value' => $values,
                    'compare' => 'IN',
                ];
                continue;
            }

            $sub = ['relation' => 'OR'];
            foreach ($values as $value) {
                $sub[] = [
                    'key' => $field,
                    'value' => '"' . $value . '"',
                    'compare' => 'LIKE',
                ];
            }
            $meta_query[] = $sub;
        }

        return $meta_query;
    }

    /**
     * Maps a column key to ordering. Users-table columns sort directly; an
     * "acf_<field>" key sorts by that field's stored meta value (handled via a
     * named meta_query clause in build_base_query_args, referenced as
     * 'bwudb_sort'). Returns [$orderby, $order, $sort_meta] where $sort_meta is
     * the ACF field name to sort by, or '' for a users-table sort. Role is not
     * sortable and falls back to the default.
     */
    private function resolve_orderby(string $sort, string $order, array $fields): array
    {
        $map = [
            'name' => 'display_name',
            'username' => 'user_login',
            'email' => 'user_email',
            'registered' => 'registered',
            'id' => 'ID',
        ];

        if (isset($map[$sort])) {
            return [$map[$sort], $order, ''];
        }

        if (strpos($sort, 'acf_') === 0) {
            $field = substr($sort, 4);
            if (isset($fields[$field])) {
                return ['bwudb_sort', $order, $field];
            }
        }

        return ['registered', 'desc', ''];
    }

    private function sanitize_per_page($value): int
    {
        $value = absint($value);

        return in_array($value, [25, 50, 100], true) ? $value : self::PER_PAGE_DEFAULT;
    }

    /**
     * Shared WP_User_Query arguments (fields, ordering, role and search) used by
     * both the on-screen page query and the CSV export batches so the two can
     * never disagree about which users a filter matches.
     */
    private function build_base_query_args(array $params, bool $with_sort = true): array
    {
        $args = [
            'fields' => 'ID',
            'orderby' => $params['orderby'],
            'order' => $params['order'],
        ];

        // Row-level scope. A restricted viewer with no country on their
        // profile must match zero rows. "Match nobody" cannot be expressed as
        // a meta_query clause here: WP_Meta_Query ignores 'value' for
        // NOT EXISTS, so a `['key' => 'country', 'compare' => 'NOT EXISTS']`
        // clause actually matches every user who has no 'country' meta row at
        // all — the opposite of what's intended, and a real data leak.
        // include => [0] is the WP_User_Query idiom for "no results": it
        // becomes `AND wp_users.ID IN (0)`, which no row can satisfy.
        $scope = $this->scope();
        if (!$scope->is_unrestricted && $scope->country === '') {
            $args['include'] = [0];

            return $args;
        }

        if ($params['role'] !== '') {
            $args['role'] = $params['role'];
        }

        if ($params['search'] !== '') {
            $args['search'] = '*' . $params['search'] . '*';
            $args['search_columns'] = ['ID', 'user_login', 'user_email', 'user_nicename', 'display_name'];
        }

        $meta_query = $this->build_meta_query($params['acf_filter'] ?? []);

        // Row-level scope for a restricted viewer with a country: pin every
        // result to it, ANDed onto any existing ACF filters.
        if (!$scope->is_unrestricted) {
            if (empty($meta_query)) {
                $meta_query = ['relation' => 'AND'];
            }

            $meta_query[] = [
                'key'     => 'country',
                'value'   => $scope->country,
                'compare' => '=',
            ];
        }

        // Sort by an ACF column's stored value while still including users who
        // have no value for it (the OR NOT EXISTS branch). The named 'bwudb_sort'
        // clause is what $params['orderby'] references for this case.
        if ($with_sort && ($params['sort_meta'] ?? '') !== '') {
            if (empty($meta_query)) {
                $meta_query = ['relation' => 'AND'];
            }

            $meta_query[] = [
                'relation' => 'OR',
                'bwudb_sort' => [
                    'key' => $params['sort_meta'],
                    'compare' => 'EXISTS',
                    'type' => !empty($params['sort_meta_numeric']) ? 'NUMERIC' : 'CHAR',
                ],
                'bwudb_sort_missing' => [
                    'key' => $params['sort_meta'],
                    'compare' => 'NOT EXISTS',
                ],
            ];
        }

        if (!empty($meta_query)) {
            // Admin-only, paginated query; meta_query over user meta is the
            // intended mechanism here.
            $args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        }

        return $args;
    }

    private function build_user_query_args(array $params, int $page): array
    {
        $args = $this->build_base_query_args($params);
        $args['number'] = $params['per_page'];
        $args['offset'] = ($page - 1) * $params['per_page'];
        $args['count_total'] = true;

        return $args;
    }

    private function build_export_batch_args(array $params, int $page): array
    {
        $args = $this->build_base_query_args($params, false);
        $args['number'] = self::EXPORT_BATCH;
        $args['offset'] = ($page - 1) * self::EXPORT_BATCH;
        $args['count_total'] = false;

        // Export batches always page by ascending ID rather than the on-screen
        // sort, so offset paging stays stable across the whole download even if
        // the chosen sort column has many ties.
        $args['orderby'] = 'ID';
        $args['order'] = 'ASC';

        return $args;
    }

    private function build_rows(array $user_ids, array $acf_fields, array $course_columns = []): array
    {
        if (empty($user_ids)) {
            return [];
        }

        cache_users($user_ids);

        $role_names = wp_roles()->get_names();

        // One pivoted LearnDash query for the whole page, keyed by user ID; each
        // row then reads its own pre-computed course cells (only the selected
        // columns). Empty when no course columns are shown, so the query is
        // skipped entirely.
        $course_cells = $this->get_course_cells($user_ids, $course_columns);

        $rows = [];
        foreach ($user_ids as $user_id) {
            $user = get_userdata($user_id);
            if (!$user) {
                continue;
            }

            $rows[] = $this->build_row($user, $acf_fields, $role_names, $course_cells[$user_id] ?? []);
        }

        return $rows;
    }

    private function build_row(WP_User $user, array $acf_fields, array $role_names, array $course_values = []): array
    {
        $name = trim((string) $user->display_name);
        if ($name === '') {
            $name = (string) $user->user_login;
        }

        $roles = [];
        foreach ((array) $user->roles as $user_role) {
            $roles[] = translate_user_role($role_names[$user_role] ?? $user_role);
        }
        $role_label = implode(', ', $roles);

        $registered_timestamp = strtotime((string) $user->user_registered) ?: 0;

        $acf_values = [];
        foreach (array_keys($acf_fields) as $field_name) {
            $acf_values[$field_name] = $this->acf_user_value((int) $user->ID, $field_name);
        }

        return [
            'id' => (int) $user->ID,
            'name' => $name,
            'username' => (string) $user->user_login,
            'email' => (string) $user->user_email,
            'role' => $role_label,
            'registered' => $registered_timestamp ? wp_date('j M Y', $registered_timestamp) : '',
            'acf' => $acf_values,
            // Pre-formatted per-course cells (only the selected course columns),
            // keyed by BlueWorx_Course_Catalog::report_columns() keys.
            'courses' => $course_values,
            // Only unrestricted viewers (admins) get a clickable profile link.
            // A Rep gets '' for every row — including their own profile, which
            // get_edit_user_link() would otherwise return — so the front end
            // renders every name as plain text.
            'edit_url' => $this->scope()->is_unrestricted ? get_edit_user_link((int) $user->ID) : '',
        ];
    }

    /**
     * @param resource            $output
     * @param array<int, string>  $course_columns Selected course column keys, in table order.
     */
    private function write_export_row($output, array $row, array $acf_fields, array $course_columns = []): void
    {
        // Mirror the header: Role is present only for unrestricted viewers.
        $line = array_merge(
            [$row['id'], $row['name'], $row['username'], $row['email']],
            $this->scope()->is_unrestricted ? [$row['role']] : [],
            [$row['registered']]
        );

        foreach (array_keys($acf_fields) as $field_name) {
            $line[] = $row['acf'][$field_name] ?? '';
        }

        foreach ($course_columns as $course_key) {
            $line[] = $row['courses'][$course_key] ?? '';
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
        fputcsv($output, array_map([$this, 'protect_csv_value'], $line));
    }

    /**
     * Total users shown in the "Site users" tile.
     *
     * Unrestricted viewers get the site-wide figure from count_users(), which
     * matches the Users screen. A restricted viewer gets the count of users in
     * their own country instead — showing them the global total would disclose
     * the size of a population they cannot otherwise see. Both figures are
     * cached briefly under scope-specific keys so pagination, filtering and
     * sorting do not recompute them.
     */
    private function count_total_users(): int
    {
        $scope = $this->scope();

        if (!$scope->is_unrestricted && $scope->country === '') {
            return 0;
        }

        $cache_key = self::TOTAL_USERS_CACHE_KEY
            . ($scope->is_unrestricted ? '' : '_' . md5($scope->country));

        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return (int) $cached;
        }

        if ($scope->is_unrestricted) {
            // count_users() is scoped to the current site (correct on multisite,
            // unlike a raw COUNT(*) on the network-wide users table) and matches
            // the figure on the Users screen.
            $counts = count_users();
            $total  = (int) ($counts['total_users'] ?? 0);
        } else {
            $query = new WP_User_Query([
                'fields'      => 'ID',
                'number'      => 1,
                'count_total' => true,
                // Admin-only, cached count over user meta; meta_query is the
                // intended mechanism here.
                'meta_query'  => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                    [
                        'key'     => 'country',
                        'value'   => $scope->country,
                        'compare' => '=',
                    ],
                ],
            ]);

            $total = (int) $query->get_total();
        }

        set_transient($cache_key, $total, self::TOTAL_USERS_CACHE_TTL);

        return $total;
    }

    public function ajax_field_values(): void
    {
        if (!$this->scope()->can_view) {
            wp_send_json_error(['message' => 'You do not have permission to view this data.'], 403);
        }

        check_ajax_referer('blueworx_user_database', 'nonce');

        $field = sanitize_key((string) ($_POST['field'] ?? ''));

        wp_send_json_success($this->get_field_values($field));
    }

    /**
     * Returns the selectable values for one ACF field. Choice-type fields use
     * their defined choices; text/number fields use the distinct values stored
     * in user meta, capped and cached. Shape: ['values'=>[['value','label']],
     * 'truncated'=>bool].
     */
    private function get_field_values(string $field): array
    {
        $available = $this->get_acf_user_fields();

        if ($field === '' || !isset($available[$field])) {
            return ['values' => [], 'truncated' => false];
        }

        $choices = $available[$field]['choices'] ?? [];
        if (!empty($choices)) {
            $values = [];
            foreach ($choices as $value => $label) {
                $values[] = ['value' => (string) $value, 'label' => (string) $label];
            }

            return ['values' => $values, 'truncated' => false];
        }

        // A multi-value (serialized) field with no choices cannot yield useful
        // selectable values from a DISTINCT scan — it would return raw
        // serialized blobs — so report none rather than scanning. Built-in
        // multi-value fields (checkbox / multi-select) always carry choices and
        // are handled above; this guards a field registered via the
        // blueworx_user_database_acf_fields filter as multiple without choices.
        if (!empty($available[$field]['multiple'])) {
            return ['values' => [], 'truncated' => false];
        }

        $cache_key = $this->field_values_cache_key($field);
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        global $wpdb;

        // Bounded, cached distinct lookup of a single ACF field's stored values
        // for the filter UI. The LIMIT is one past the cap so truncation can be
        // detected; the result is cached so this never runs on a plain load.
        $scope = $this->scope();

        if ($scope->is_unrestricted) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value <> '' ORDER BY meta_value ASC LIMIT %d",
                    $field,
                    self::FIELD_VALUES_LIMIT + 1
                )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        } elseif ($scope->country === '') {
            // Restricted viewer with no country: no users are in scope, so no
            // values are either.
            $rows = [];
        } else {
            // Restricted viewer: only values belonging to users in their own
            // country. Without this join a Rep's filter dropdowns would
            // enumerate every country's stored values even though their table
            // shows one country.
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT um.meta_value FROM {$wpdb->usermeta} um"
                    . " INNER JOIN {$wpdb->usermeta} sc"
                    . " ON sc.user_id = um.user_id AND sc.meta_key = 'country' AND sc.meta_value = %s"
                    . " WHERE um.meta_key = %s AND um.meta_value <> ''"
                    . " ORDER BY um.meta_value ASC LIMIT %d",
                    $scope->country,
                    $field,
                    self::FIELD_VALUES_LIMIT + 1
                )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        $rows = array_map('strval', (array) $rows);
        $truncated = count($rows) > self::FIELD_VALUES_LIMIT;
        if ($truncated) {
            $rows = array_slice($rows, 0, self::FIELD_VALUES_LIMIT);
        }

        $values = [];
        foreach ($rows as $row) {
            $clean = sanitize_text_field($row);
            if ($clean === '') {
                continue;
            }
            $values[] = ['value' => $clean, 'label' => $clean];
        }

        $result = ['values' => $values, 'truncated' => $truncated];
        set_transient($cache_key, $result, self::FIELD_VALUES_CACHE_TTL);

        return $result;
    }

    /**
     * Transient key for one field's distinct values.
     *
     * The scope country is part of the key: without it, the first Rep to open
     * a filter dropdown would populate a cache entry that every other Rep —
     * and the administrators — then read, serving one country's values to
     * another country's user.
     *
     * The bucket carries a tier prefix ('u|' unrestricted, 'c|' restricted) so
     * the unrestricted bucket can never collide with a restricted viewer whose
     * stored country happened to be the sentinel value.
     *
     * @param string $field ACF field name.
     * @return string
     */
    private function field_values_cache_key(string $field): string
    {
        $scope = $this->scope();
        $bucket = $scope->is_unrestricted ? 'u|' : 'c|' . $scope->country;

        return self::FIELD_VALUES_CACHE_KEY_PREFIX . md5($field . '|' . $bucket);
    }

    private function public_acf_fields(array $fields): array
    {
        $public = [];
        foreach ($fields as $name => $field) {
            $public[$name] = [
                'label' => $field['label'],
                'type' => $field['type'],
            ];
        }

        return $public;
    }

    /**
     * All available per-course columns, keyed by column key. Sourced from
     * BlueWorx_Course_Catalog so the table, the column picker and the CSV export
     * share one ordered definition. Available to every viewer (admins and Reps
     * both receive the country-scoped Course Report), so it carries no
     * per-viewer restriction of its own — the table's country scope already
     * limits which users' rows a Rep sees.
     *
     * @return array<string, array{label: string}>
     */
    private function course_columns_all(): array
    {
        $columns = [];
        foreach (BlueWorx_Course_Catalog::report_columns() as $column) {
            $columns[$column['key']] = ['label' => $column['label']];
        }

        return $columns;
    }

    /**
     * Validate the requested course columns against the known keys. On the
     * initial load (no course_columns_set flag) every column is shown; once the
     * picker has posted a selection an empty list means "none". Order follows
     * course_columns_all() regardless of request order.
     *
     * @param array $request
     * @return array<int, string>
     */
    private function get_selected_course_columns(array $request): array
    {
        $all = array_keys($this->course_columns_all());

        if (!empty($request['course_columns_set'])) {
            $requested = isset($request['course_columns']) ? (array) $request['course_columns'] : [];
        } else {
            $requested = $all;
        }

        $requested = array_map('sanitize_key', $requested);

        return array_values(array_intersect($all, $requested));
    }

    /**
     * Public-facing (ordered) course columns for the response — the selected
     * keys with their labels, in course_columns_all() order.
     *
     * @param array<int, string> $selected_keys
     * @return array<int, array{key: string, label: string}>
     */
    private function public_course_columns(array $selected_keys): array
    {
        $all = $this->course_columns_all();

        $public = [];
        foreach ($selected_keys as $key) {
            if (isset($all[$key])) {
                $public[] = ['key' => $key, 'label' => $all[$key]['label']];
            }
        }

        return $public;
    }

    /**
     * Pivot the LearnDash course activity for one page of users into per-user,
     * pre-formatted course cells (only the selected columns). Mirrors the Course
     * Report export's pivot, but constrained to the supplied user IDs — which are
     * already country-scoped for a Rep, so no country clause is needed here.
     * Returns [] when there are no users or no course columns are shown, skipping
     * the query entirely.
     *
     * @param array<int, int>    $user_ids     User IDs on the current page.
     * @param array<int, string> $selected_keys Selected course column keys.
     * @return array<int, array<string, string>> Map of user ID => (column key => value).
     */
    private function get_course_cells(array $user_ids, array $selected_keys): array
    {
        if (empty($user_ids) || empty($selected_keys)) {
            return [];
        }

        global $wpdb;

        // Trusted integer course IDs from the catalog; safe to interpolate.
        $select_courses = [];
        foreach (array_keys(BlueWorx_Course_Catalog::COURSES) as $course_id) {
            $course_id = (int) $course_id;
            $select_courses[] = "MAX(CASE WHEN a.course_id = {$course_id} THEN IF(a.activity_status = 1, 2, 1) END) AS status_{$course_id}";
            $select_courses[] = "MAX(CASE WHEN a.course_id = {$course_id} THEN a.activity_completed END) AS completed_{$course_id}";
        }

        $ids_placeholder = implode(', ', array_fill(0, count($user_ids), '%d'));

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $sql = "SELECT u.ID AS user_id, " . implode(', ', $select_courses)
            . " FROM {$wpdb->users} u"
            . " LEFT JOIN {$wpdb->prefix}learndash_user_activity a ON a.user_id = u.ID AND a.activity_type = 'course'"
            . " WHERE u.ID IN ({$ids_placeholder})"
            . " GROUP BY u.ID";

        $results = $wpdb->get_results(
            $wpdb->prepare($sql, ...array_map('intval', $user_ids)),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        $selected = array_flip($selected_keys);

        $cells = [];
        foreach ((array) $results as $row) {
            $cells[(int) $row['user_id']] = array_intersect_key(
                BlueWorx_Course_Catalog::cell_values($row),
                $selected
            );
        }

        return $cells;
    }

    private function get_acf_user_fields(): array
    {
        $fields = [];
        $filterable = array_map('sanitize_key', (array) apply_filters('blueworx_user_database_filterable_fields', self::FILTERABLE_FIELDS));

        if (function_exists('acf_get_field_groups') && function_exists('acf_get_fields')) {
            foreach ((array) acf_get_field_groups() as $group) {
                if (!$this->is_user_field_group($group)) {
                    continue;
                }

                foreach ((array) acf_get_fields($group) as $field) {
                    if (empty($field['name'])) {
                        continue;
                    }

                    $name = sanitize_key($field['name']);
                    $type = sanitize_key($field['type'] ?? 'text');

                    // Choice-type fields expose a value=>label map; true_false has
                    // no choices array but is effectively a 1/0 -> Yes/No choice,
                    // so synthesise one (its stored meta is '1'/'0', not Yes/No).
                    $choices = [];
                    if (!empty($field['choices']) && is_array($field['choices'])) {
                        foreach ($field['choices'] as $choice_value => $choice_label) {
                            $choices[(string) $choice_value] = sanitize_text_field((string) $choice_label);
                        }
                    } elseif ($type === 'true_false') {
                        $choices = ['1' => 'Yes', '0' => 'No'];
                    }

                    // Field types whose meta is stored as a serialized array.
                    $multiple = $type === 'checkbox'
                        || (!empty($field['multiple']) && in_array($type, ['select', 'post_object', 'user'], true));

                    $fields[$name] = [
                        'label' => sanitize_text_field($field['label'] ?? $field['name']),
                        'type' => $type,
                        'choices' => $choices,
                        'multiple' => $multiple,
                        'filterable' => in_array($name, $filterable, true),
                    ];
                }
            }
        }

        $known_fields = [
            'psa_membership_id_2025' => 'PSA Membership ID',
            'federation' => 'Federation',
            'latest_course' => 'Latest Course',
            'level_3_status' => 'Level 3 Status',
            'level_4_approved' => 'Level 4 Approved',
        ];

        foreach ($known_fields as $field_name => $label) {
            if (!isset($fields[$field_name])) {
                $fields[$field_name] = [
                    'label' => $label,
                    'type' => 'text',
                    'choices' => [],
                    'multiple' => false,
                    'filterable' => in_array($field_name, $filterable, true),
                ];
            }
        }

        uasort($fields, static function (array $first, array $second): int {
            return strcasecmp($first['label'], $second['label']);
        });

        $fields = apply_filters('blueworx_user_database_acf_fields', $fields);

        // Display-label overrides (e.g. latest_course -> "Latest WSO Course").
        // Applied after the filter so a relabel is not lost to a re-sort; the
        // list is already sorted by the ACF label, which is close enough.
        foreach (self::FIELD_LABEL_OVERRIDES as $override_name => $override_label) {
            if (isset($fields[$override_name])) {
                $fields[$override_name]['label'] = $override_label;
            }
        }

        // A restricted viewer (WSO Rep) sees only the rep-visible allowlist.
        // This one boundary feeds every field-aware path — columns, filter
        // chips, the Report Settings picker, value dropdowns, selection/sort
        // validation and the CSV columns — so reducing to the allowlist here
        // removes everything else everywhere at once and fails closed: any
        // field not on the list (PII, internal IDs, or a field added later) is
        // never exposed to a Rep, even via a crafted request.
        if (!$this->scope()->is_unrestricted) {
            $allowlist = array_map(
                'sanitize_key',
                (array) apply_filters('blueworx_user_database_rep_visible_fields', self::REP_VISIBLE_FIELDS)
            );
            $fields = array_intersect_key($fields, array_flip($allowlist));
        }

        return $fields;
    }

    private function is_user_field_group(array $group): bool
    {
        foreach ((array) ($group['location'] ?? []) as $rule_group) {
            foreach ((array) $rule_group as $rule) {
                $param = (string) ($rule['param'] ?? '');
                if (in_array($param, ['user_form', 'user_role', 'current_user_role'], true)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function get_default_acf_fields(array $fields): array
    {
        $preferred = array_map('sanitize_key', (array) apply_filters('blueworx_user_database_filterable_fields', self::FILTERABLE_FIELDS));
        $selected = array_values(array_intersect($preferred, array_keys($fields)));

        if (empty($selected)) {
            $selected = array_slice(array_keys($fields), 0, 4);
        }

        return $selected;
    }

    private function get_selected_acf_fields(array $request, array $available_fields): array
    {
        if (isset($request['acf_fields'])) {
            $selected = (array) $request['acf_fields'];
        } elseif (!empty($request['acf_fields_set'])) {
            $selected = [];
        } else {
            $selected = $this->get_default_acf_fields($available_fields);
        }

        $selected = array_values(array_unique(array_map('sanitize_key', $selected)));

        return array_intersect_key($available_fields, array_flip($selected));
    }

}
