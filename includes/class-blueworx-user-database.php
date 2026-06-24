<?php

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_User_Database
{
    private const QUERY_VAR = 'blueworx_user_database';
    private const ROUTE_PATH = 'wso-user-database';
    private const REWRITE_VERSION_OPTION = 'blueworx_user_database_rewrite_version';
    private const REWRITE_VERSION = '1';
    private const SURECART_CACHE_KEY = 'blueworx_user_database_surecart';
    private const SURECART_CACHE_TTL = 15 * MINUTE_IN_SECONDS;
    private const TOTAL_USERS_CACHE_KEY = 'blueworx_user_database_total_users';
    private const TOTAL_USERS_CACHE_TTL = 5 * MINUTE_IN_SECONDS;
    private const PER_PAGE_DEFAULT = 25;
    private const EXPORT_BATCH = 500;
    private const SURECART_PER_PAGE = 100;
    private const SURECART_MAX_PAGES = 200;

    public function __construct()
    {
        add_action('admin_menu', [$this, 'add_admin_link']);
        add_action('init', [$this, 'register_route']);
        add_filter('query_vars', [$this, 'register_query_var']);
        add_action('template_redirect', [$this, 'maybe_render_standalone_page']);
        add_action('wp_ajax_blueworx_load_user_database', [$this, 'ajax_load_users']);
        add_action('admin_post_blueworx_export_user_database', [$this, 'export_users']);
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
            'manage_options',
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

        if (!current_user_can('manage_options')) {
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
    <title><?php esc_html_e('User Database', 'blueworx-client-wso'); ?></title>
    <?php wp_print_styles('blueworx-user-database'); ?>
</head>
<body class="bwudb-standalone">
        <?php $this->render_app_markup(); ?>
    <?php wp_print_scripts('blueworx-user-database'); ?>
</body>
</html>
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
                <div>
                    <p class="bwudb-eyebrow">BLUEWORX / USER INTELLIGENCE</p>
                    <h1>User Database</h1>
                    <p>Search, filter and export WordPress, SureCart and ACF user data.</p>
                </div>
                <div class="bwudb-hero-actions">
                    <a class="button bwudb-back" href="<?php echo esc_url(admin_url()); ?>">
                        &larr; Dashboard
                    </a>
                    <button type="button" class="button bwudb-refresh" id="bwudb-refresh-surecart">
                        Refresh SureCart
                    </button>
                    <a class="button button-primary bwudb-export" id="bwudb-export" href="#">
                        Export CSV
                    </a>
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
                <article>
                    <span>Active subscriptions</span>
                    <strong id="bwudb-active-subscriptions">&mdash;</strong>
                </article>
                <article>
                    <span>SureCart updated</span>
                    <strong class="bwudb-stat-small" id="bwudb-surecart-updated">Not loaded</strong>
                </article>
            </section>

            <section class="bwudb-panel">
                <div class="bwudb-filters">
                    <label class="bwudb-search">
                        <span class="screen-reader-text">Search users</span>
                        <input type="search" id="bwudb-search" placeholder="Search name, email or user ID">
                    </label>

                    <label>
                        <span>Role</span>
                        <select id="bwudb-role">
                            <option value="">All roles</option>
                            <?php foreach ($roles as $role_key => $role_name) : ?>
                                <option value="<?php echo esc_attr($role_key); ?>"><?php echo esc_html($role_name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>
                        <span>Subscription</span>
                        <select id="bwudb-subscription">
                            <option value="">All subscriptions</option>
                            <option value="active">Active</option>
                            <option value="trialing">Trialing</option>
                            <option value="past_due">Past due</option>
                            <option value="canceled">Canceled</option>
                            <option value="none">No subscription</option>
                        </select>
                    </label>

                    <div class="bwudb-columns-wrap">
                        <button type="button" class="button" id="bwudb-columns-toggle" aria-expanded="false">
                            ACF columns
                        </button>
                        <div class="bwudb-columns" id="bwudb-columns" hidden>
                            <strong>Choose ACF fields</strong>
                            <?php if (empty($acf_fields)) : ?>
                                <p>No ACF user fields were found.</p>
                            <?php else : ?>
                                <?php foreach ($acf_fields as $field_name => $field) : ?>
                                    <label>
                                        <input
                                            type="checkbox"
                                            value="<?php echo esc_attr($field_name); ?>"
                                            <?php checked(in_array($field_name, $default_fields, true)); ?>
                                        >
                                        <span><?php echo esc_html($field['label']); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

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
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'You do not have permission to view this data.'], 403);
        }

        check_ajax_referer('blueworx_user_database', 'nonce');

        $request = wp_unslash($_POST);

        wp_send_json_success($this->get_user_page($request));
    }

    public function export_users(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('You do not have permission to export this data.');
        }

        check_admin_referer('blueworx_export_user_database', 'nonce');

        $request = wp_unslash($_GET);
        $params = $this->parse_request($request);
        $acf_fields = $params['acf_fields'];

        // Exports always include subscription data, so make sure a snapshot is
        // available (build one if there is no warm cache).
        $surecart = $this->get_surecart_for_request($params['refresh_surecart'], true);
        $surecart_users = $this->surecart_users($surecart);

        $restriction = ['type' => 'open'];
        if ($params['subscription'] !== '') {
            $resolved = $this->subscription_user_restriction($params['subscription'], $surecart);

            if ($resolved === null) {
                $restriction = ['type' => 'none'];
            } elseif (!empty($resolved)) {
                $restriction = ['type' => 'args', 'args' => $resolved];
            }
        }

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

        fputcsv($output, array_merge([
            'User ID',
            'Name',
            'Username',
            'Email',
            'Role',
            'Registered',
            'SureCart Status',
            'SureCart Plan',
            'SureCart Renewal',
        ], array_map(static function (array $field): string {
            return $field['label'];
        }, $acf_fields)));

        if ($restriction['type'] !== 'none') {
            $role_names = wp_roles()->get_names();
            $page = 1;

            do {
                $query = new WP_User_Query($this->build_export_batch_args($params, $restriction, $page));
                $user_ids = array_map('intval', (array) $query->get_results());

                if (!empty($user_ids)) {
                    cache_users($user_ids);

                    foreach ($user_ids as $user_id) {
                        $user = get_userdata($user_id);
                        if (!$user) {
                            continue;
                        }

                        $row = $this->build_row($user, $surecart_users, $acf_fields, $role_names);
                        $this->write_export_row($output, $row, $acf_fields);
                    }

                    // Free each batch so peak memory stays bounded on large sites.
                    foreach ($user_ids as $user_id) {
                        clean_user_cache($user_id);
                    }
                }

                $page++;
            } while (count($user_ids) === self::EXPORT_BATCH);
        }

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

        // SureCart is only fetched when actually required (an explicit refresh
        // or an active subscription filter); otherwise a warm cache is reused
        // but never built, so a plain table load never waits on the API.
        $needs_surecart = $params['subscription'] !== '';
        $surecart = $this->get_surecart_for_request($params['refresh_surecart'], $needs_surecart);

        $base_args = $this->build_user_query_args($params, $surecart, $params['page']);

        if ($base_args === null) {
            // A subscription filter matched zero users.
            return $this->build_response([], 1, 0, $params, $acf_fields, $surecart);
        }

        $query = new WP_User_Query($base_args);
        $matching = (int) $query->get_total();
        $per_page = $params['per_page'];
        $total_pages = max(1, (int) ceil($matching / $per_page));
        $page = min(max(1, $params['page']), $total_pages);

        $user_ids = array_map('intval', (array) $query->get_results());

        // If the requested page ran past the end of the result set (e.g. a
        // filter shrank it), re-query at the clamped page so the response is
        // still populated.
        if ($page !== $params['page'] && $matching > 0) {
            $query = new WP_User_Query($this->build_user_query_args($params, $surecart, $page));
            $user_ids = array_map('intval', (array) $query->get_results());
        }

        $rows = $this->build_rows($user_ids, $surecart, $acf_fields);

        return $this->build_response($rows, $page, $matching, $params, $acf_fields, $surecart);
    }

    private function build_response(array $rows, int $page, int $matching, array $params, array $acf_fields, array $surecart): array
    {
        $per_page = $params['per_page'];

        return [
            'rows' => $rows,
            'page' => $page,
            'per_page' => $per_page,
            'total_pages' => max(1, (int) ceil($matching / $per_page)),
            'matching' => $matching,
            'total_users' => $this->count_total_users(),
            'active_subscriptions' => $this->count_active_subscriptions($surecart),
            'acf_fields' => $acf_fields,
            'surecart' => [
                'available' => !empty($surecart['available']),
                'loaded' => !empty($surecart['loaded']),
                'updated' => (string) ($surecart['updated'] ?? ''),
                'message' => (string) ($surecart['message'] ?? ''),
            ],
        ];
    }

    private function parse_request(array $request): array
    {
        $sort = sanitize_key((string) ($request['sort'] ?? 'registered'));
        $order = strtolower((string) ($request['order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        [$orderby, $order] = $this->resolve_orderby($sort, $order);

        return [
            'search' => sanitize_text_field((string) ($request['search'] ?? '')),
            'role' => sanitize_key((string) ($request['role'] ?? '')),
            'subscription' => $this->sanitize_subscription((string) ($request['subscription'] ?? '')),
            'sort' => $sort,
            'order' => $order,
            'orderby' => $orderby,
            'page' => max(1, absint($request['page'] ?? 1)),
            'per_page' => $this->sanitize_per_page($request['per_page'] ?? self::PER_PAGE_DEFAULT),
            'acf_fields' => $this->get_selected_acf_fields($request, $this->get_acf_user_fields()),
            'refresh_surecart' => !empty($request['refresh_surecart']),
        ];
    }

    /**
     * Maps a column key to a column WP_User_Query can sort in SQL. Columns that
     * live outside the users table (role, subscription, ACF) are not sortable
     * without loading every user, so they fall back to a stable default.
     */
    private function resolve_orderby(string $sort, string $order): array
    {
        $map = [
            'name' => 'display_name',
            'username' => 'user_login',
            'email' => 'user_email',
            'registered' => 'registered',
            'id' => 'ID',
        ];

        if (isset($map[$sort])) {
            return [$map[$sort], $order];
        }

        return ['registered', 'desc'];
    }

    private function sanitize_subscription(string $value): string
    {
        $value = sanitize_key($value);
        $allowed = ['active', 'trialing', 'past_due', 'canceled', 'none'];

        return in_array($value, $allowed, true) ? $value : '';
    }

    private function sanitize_per_page($value): int
    {
        $value = absint($value);

        return in_array($value, [25, 50, 100], true) ? $value : self::PER_PAGE_DEFAULT;
    }

    /**
     * Builds WP_User_Query arguments for one page. Returns null when a
     * subscription filter is active but matches no users at all.
     */
    /**
     * Shared WP_User_Query arguments (fields, ordering, role and search) used by
     * both the on-screen page query and the CSV export batches so the two can
     * never disagree about which users a filter matches.
     */
    private function build_base_query_args(array $params): array
    {
        $args = [
            'fields' => 'ID',
            'orderby' => $params['orderby'],
            'order' => $params['order'],
        ];

        if ($params['role'] !== '') {
            $args['role'] = $params['role'];
        }

        if ($params['search'] !== '') {
            $args['search'] = '*' . $params['search'] . '*';
            $args['search_columns'] = ['ID', 'user_login', 'user_email', 'user_nicename', 'display_name'];
        }

        return $args;
    }

    private function build_user_query_args(array $params, array $surecart, int $page): ?array
    {
        $args = $this->build_base_query_args($params);
        $args['number'] = $params['per_page'];
        $args['offset'] = ($page - 1) * $params['per_page'];
        $args['count_total'] = true;

        if ($params['subscription'] !== '') {
            $restriction = $this->subscription_user_restriction($params['subscription'], $surecart);

            if ($restriction === null) {
                return null;
            }

            $args = array_merge($args, $restriction);
        }

        return $args;
    }

    private function build_export_batch_args(array $params, array $restriction, int $page): array
    {
        $args = $this->build_base_query_args($params);
        $args['number'] = self::EXPORT_BATCH;
        $args['offset'] = ($page - 1) * self::EXPORT_BATCH;
        $args['count_total'] = false;

        // Export batches always page by ascending ID rather than the on-screen
        // sort, so offset paging stays stable across the whole download even if
        // the chosen sort column has many ties.
        $args['orderby'] = 'ID';
        $args['order'] = 'ASC';

        if ($restriction['type'] === 'args') {
            $args = array_merge($args, $restriction['args']);
        }

        return $args;
    }

    /**
     * Resolves the WP_User_Query restriction for a subscription filter using the
     * SureCart snapshot. Returns null when the filter matches no users, [] when
     * it imposes no restriction, or include/exclude arguments otherwise.
     */
    private function subscription_user_restriction(string $status, array $surecart): ?array
    {
        // Without a loaded snapshot we cannot tell which users match a
        // subscription state. Report "no match" rather than silently treating
        // every user as unsubscribed (which the "none" branch would otherwise
        // do when the SureCart fetch failed).
        if (empty($surecart['loaded'])) {
            return null;
        }

        $users = $this->surecart_users($surecart);

        if ($status === 'none') {
            // "No subscription" means every user who is not in the snapshot.
            $ids = $this->emails_to_user_ids(array_keys($users));

            // 'exclude' here is a WP_User_Query argument over a bounded list of
            // IDs already held in the SureCart snapshot, not a get_posts()
            // post__not_in, so the VIP post__not_in performance guidance does
            // not apply.
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude
            return empty($ids) ? [] : ['exclude' => $ids];
        }

        $emails = [];
        foreach ($users as $email => $data) {
            if (($data['status'] ?? '') === $status) {
                $emails[] = $email;
            }
        }

        $ids = $this->emails_to_user_ids($emails);

        if (empty($ids)) {
            return null;
        }

        return ['include' => $ids];
    }

    private function emails_to_user_ids(array $emails): array
    {
        global $wpdb;

        $emails = array_values(array_unique(array_filter(array_map('strtolower', $emails))));

        if (empty($emails)) {
            return [];
        }

        $ids = [];

        foreach (array_chunk($emails, 500) as $chunk) {
            // The IN() list needs a dynamic placeholder count, so the query is
            // assembled before being handed to $wpdb->prepare(). Every value is
            // still bound through prepare(), so the statement is fully prepared;
            // the interpolation just hides that from the static sniffs. This is
            // a one-off email->ID lookup for filtering/export, so a cache layer
            // is not warranted.
            $placeholders = implode(', ', array_fill(0, count($chunk), '%s'));

            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $found_ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT ID FROM {$wpdb->users} WHERE LOWER(user_email) IN ($placeholders)",
                    $chunk
                )
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

            foreach ((array) $found_ids as $id) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    private function build_rows(array $user_ids, array $surecart, array $acf_fields): array
    {
        if (empty($user_ids)) {
            return [];
        }

        cache_users($user_ids);

        $role_names = wp_roles()->get_names();
        $surecart_users = $this->surecart_users($surecart);

        $rows = [];
        foreach ($user_ids as $user_id) {
            $user = get_userdata($user_id);
            if (!$user) {
                continue;
            }

            $rows[] = $this->build_row($user, $surecart_users, $acf_fields, $role_names);
        }

        return $rows;
    }

    private function build_row(WP_User $user, array $surecart_users, array $acf_fields, array $role_names): array
    {
        $email_key = strtolower((string) $user->user_email);
        $subscription = $surecart_users[$email_key] ?? ['status' => '', 'plan' => '', 'renewal' => ''];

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
            $acf_values[$field_name] = $this->get_acf_value((int) $user->ID, $field_name);
        }

        return [
            'id' => (int) $user->ID,
            'name' => $name,
            'username' => (string) $user->user_login,
            'email' => (string) $user->user_email,
            'role' => $role_label,
            'registered' => $registered_timestamp ? wp_date('j M Y', $registered_timestamp) : '',
            'subscription' => (string) ($subscription['status'] ?? ''),
            'plan' => (string) ($subscription['plan'] ?? ''),
            'renewal' => (string) ($subscription['renewal'] ?? ''),
            'acf' => $acf_values,
            'edit_url' => get_edit_user_link((int) $user->ID),
        ];
    }

    private function write_export_row($output, array $row, array $acf_fields): void
    {
        $line = [
            $row['id'],
            $row['name'],
            $row['username'],
            $row['email'],
            $row['role'],
            $row['registered'],
            $row['subscription'],
            $row['plan'],
            $row['renewal'],
        ];

        foreach (array_keys($acf_fields) as $field_name) {
            $line[] = $row['acf'][$field_name] ?? '';
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
        fputcsv($output, array_map([$this, 'protect_csv_value'], $line));
    }

    private function count_total_users(): int
    {
        $cached = get_transient(self::TOTAL_USERS_CACHE_KEY);
        if ($cached !== false) {
            return (int) $cached;
        }

        // count_users() is scoped to the current site (correct on multisite,
        // unlike a raw COUNT(*) on the network-wide users table) and matches the
        // figure on the Users screen. Cache it briefly so it is not recomputed
        // on every pagination/filter/sort request.
        $counts = count_users();
        $total = (int) ($counts['total_users'] ?? 0);

        set_transient(self::TOTAL_USERS_CACHE_KEY, $total, self::TOTAL_USERS_CACHE_TTL);

        return $total;
    }

    private function count_active_subscriptions(array $surecart): ?int
    {
        if (empty($surecart['loaded'])) {
            return null;
        }

        if (isset($surecart['active_count'])) {
            return (int) $surecart['active_count'];
        }

        return $this->tally_active_subscriptions($this->surecart_users($surecart));
    }

    private function tally_active_subscriptions(array $users): int
    {
        $count = 0;
        foreach ($users as $data) {
            if (in_array($data['status'] ?? '', ['active', 'trialing'], true)) {
                $count++;
            }
        }

        return $count;
    }

    private function surecart_users(array $surecart): array
    {
        return isset($surecart['users']) && is_array($surecart['users']) ? $surecart['users'] : [];
    }

    private function get_surecart_for_request(bool $refresh, bool $require): array
    {
        if ($refresh) {
            return $this->get_surecart_snapshot(true);
        }

        if ($require) {
            return $this->get_surecart_snapshot(false);
        }

        // Plain table load: reuse a warm cache if present, but never trigger a
        // SureCart fetch just to render the list.
        $cached = get_transient(self::SURECART_CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }

        return [
            'available' => $this->surecart_available(),
            'loaded' => false,
            'updated' => '',
            'message' => '',
            'users' => [],
        ];
    }

    private function get_surecart_snapshot(bool $refresh): array
    {
        $cached = get_transient(self::SURECART_CACHE_KEY);

        if (!$refresh && is_array($cached)) {
            return $cached;
        }

        if (!$this->surecart_available()) {
            return [
                'available' => false,
                'loaded' => false,
                'updated' => '',
                'message' => 'SureCart is not available.',
                'users' => [],
            ];
        }

        try {
            $customers_truncated = false;
            $subscriptions_truncated = false;
            $customers = $this->load_surecart_customers($customers_truncated);
            $subscriptions = $this->load_surecart_subscriptions($customers, $subscriptions_truncated);

            $message = '';
            if ($customers_truncated || $subscriptions_truncated) {
                $message = sprintf(
                    /* translators: %s: maximum number of SureCart records loaded. */
                    __('Showing the first %s SureCart records; some subscription data was not loaded.', 'blueworx-client-wso'),
                    number_format_i18n(self::SURECART_MAX_PAGES * self::SURECART_PER_PAGE)
                );
            }

            $snapshot = [
                'available' => true,
                'loaded' => true,
                'updated' => wp_date('j M Y, H:i'),
                'message' => $message,
                'users' => $subscriptions,
                // Cache the derived active count with the snapshot so it is not
                // recomputed across the whole map on every page/filter request.
                'active_count' => $this->tally_active_subscriptions($subscriptions),
            ];

            set_transient(self::SURECART_CACHE_KEY, $snapshot, self::SURECART_CACHE_TTL);

            return $snapshot;
        } catch (Throwable $exception) {
            if (is_array($cached)) {
                $cached['message'] = 'SureCart refresh failed. Showing the last saved data.';

                return $cached;
            }

            $snapshot = [
                'available' => true,
                'loaded' => false,
                'updated' => '',
                'message' => 'SureCart data could not be refreshed.',
                'users' => [],
            ];

            set_transient(self::SURECART_CACHE_KEY, $snapshot, 2 * MINUTE_IN_SECONDS);

            return $snapshot;
        }
    }

    private function surecart_available(): bool
    {
        return class_exists('\SureCart\Models\Customer') && class_exists('\SureCart\Models\Subscription');
    }

    private function load_surecart_customers(bool &$truncated = false): array
    {
        $customers = [];

        foreach ($this->get_surecart_collection('\SureCart\Models\Customer', [], $truncated) as $customer) {
            $id = (string) $this->model_value($customer, 'id');
            $email = sanitize_email((string) $this->model_value($customer, 'email'));

            if ($id !== '' && is_email($email)) {
                $customers[$id] = strtolower($email);
            }
        }

        return $customers;
    }

    private function load_surecart_subscriptions(array $customers, bool &$truncated = false): array
    {
        $users = [];
        $subscriptions = $this->get_surecart_collection(
            '\SureCart\Models\Subscription',
            ['customer', 'price', 'price.product'],
            $truncated
        );

        foreach ($subscriptions as $subscription) {
            $customer = $this->model_value($subscription, 'customer');
            $customer_id = is_string($customer) ? $customer : (string) $this->model_value($customer, 'id');
            $email = is_string($customer) ? ($customers[$customer_id] ?? '') : sanitize_email((string) $this->model_value($customer, 'email'));

            if (!is_email($email) && isset($customers[$customer_id])) {
                $email = $customers[$customer_id];
            }

            if (!is_email($email)) {
                continue;
            }

            $email = strtolower($email);
            $status = sanitize_key((string) $this->model_value($subscription, 'status'));
            $status = $status !== '' ? $status : 'unknown';
            $renewal_sort = absint($this->model_value($subscription, 'current_period_end_at'));
            $renewal = $renewal_sort ? wp_date('j M Y', $renewal_sort) : '';
            $plan = $this->get_surecart_plan_name($subscription);
            $candidate = [
                'status' => $status,
                'plan' => $plan,
                'renewal' => $renewal,
                'renewal_sort' => $renewal_sort,
            ];

            if (!isset($users[$email]) || $this->subscription_priority($status) > $this->subscription_priority($users[$email]['status'])) {
                $users[$email] = $candidate;
            } elseif ($this->subscription_priority($status) === $this->subscription_priority($users[$email]['status'])) {
                // Same standing: merge the plan names (exact match, so "Level 4"
                // is not swallowed by an existing "Level 4/5") and keep the
                // latest renewal date across the matching subscriptions.
                $existing_plans = $users[$email]['plan'] !== '' ? explode(', ', $users[$email]['plan']) : [];

                if ($plan !== '' && !in_array($plan, $existing_plans, true)) {
                    $existing_plans[] = $plan;
                    $users[$email]['plan'] = implode(', ', $existing_plans);
                }

                if ($renewal_sort > $users[$email]['renewal_sort']) {
                    $users[$email]['renewal'] = $renewal;
                    $users[$email]['renewal_sort'] = $renewal_sort;
                }
            }
        }

        return $users;
    }

    private function get_surecart_collection(string $model_class, array $with = [], bool &$truncated = false): array
    {
        $items = [];
        $page = 1;

        do {
            $query = empty($with) ? $model_class::where([]) : $model_class::with($with);
            $response = $query->paginate([
                'page' => $page,
                'per_page' => self::SURECART_PER_PAGE,
            ]);

            if (is_wp_error($response)) {
                throw new RuntimeException(esc_html($response->get_error_message()));
            }

            $data = $this->model_value($response, 'data');
            if ($data instanceof Traversable) {
                $data = iterator_to_array($data);
            }
            $data = is_array($data) ? $data : [];
            $items = array_merge($items, $data);
            $page++;

            // Hard page cap so a runaway/huge store cannot loop forever. If we
            // stop here while the last page was still full, more records exist
            // than we fetched, so flag the result as truncated rather than
            // silently returning an incomplete snapshot.
            if ($page > self::SURECART_MAX_PAGES && count($data) === self::SURECART_PER_PAGE) {
                $truncated = true;
                break;
            }
        } while (count($data) === self::SURECART_PER_PAGE);

        return $items;
    }

    private function get_surecart_plan_name($subscription): string
    {
        $price = $this->model_value($subscription, 'price');
        $product = $this->model_value($price, 'product');
        $name = (string) $this->model_value($product, 'name');

        if ($name === '') {
            $name = (string) $this->model_value($price, 'name');
        }

        return sanitize_text_field($name);
    }

    private function subscription_priority(string $status): int
    {
        $priorities = [
            'active' => 100,
            'trialing' => 90,
            'past_due' => 80,
            'unpaid' => 70,
            'canceled' => 40,
            'completed' => 30,
        ];

        return $priorities[$status] ?? 10;
    }

    private function model_value($model, string $key)
    {
        if (is_array($model)) {
            return $model[$key] ?? null;
        }

        if ($model instanceof ArrayAccess) {
            try {
                if (isset($model[$key])) {
                    return $model[$key];
                }

                $value = $model[$key];
                if ($value !== null) {
                    return $value;
                }
            } catch (Throwable $exception) {
                // Fall through to the object handling below.
            }
        }

        if (is_object($model)) {
            if (isset($model->{$key})) {
                return $model->{$key};
            }

            // SureCart models expose their attributes through a magic __get, so
            // isset() can report false even when the property is readable. Guard
            // the read so an undefined-property notice on a plain object stays
            // harmless. This is what kept subscription status/email empty before.
            $value = @$model->{$key}; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    private function get_acf_user_fields(): array
    {
        $fields = [];

        if (function_exists('acf_get_field_groups') && function_exists('acf_get_fields')) {
            foreach ((array) acf_get_field_groups() as $group) {
                if (!$this->is_user_field_group($group)) {
                    continue;
                }

                foreach ((array) acf_get_fields($group) as $field) {
                    if (empty($field['name'])) {
                        continue;
                    }

                    $fields[sanitize_key($field['name'])] = [
                        'label' => sanitize_text_field($field['label'] ?? $field['name']),
                        'type' => sanitize_key($field['type'] ?? 'text'),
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
                ];
            }
        }

        uasort($fields, static function (array $first, array $second): int {
            return strcasecmp($first['label'], $second['label']);
        });

        return apply_filters('blueworx_user_database_acf_fields', $fields);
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
        $preferred = ['psa_membership_id_2025', 'federation', 'level_3_status', 'level_4_approved'];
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

    private function get_acf_value(int $user_id, string $field_name): string
    {
        $value = null;

        if (function_exists('get_field')) {
            try {
                $value = get_field($field_name, 'user_' . $user_id);
            } catch (Throwable $exception) {
                $value = null;
            }
        }

        if ($value === null) {
            $value = get_user_meta($user_id, $field_name, true);
        }

        return $this->format_value($value);
    }

    private function format_value($value): string
    {
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if ($value === null || $value === '') {
            return '';
        }

        if (is_scalar($value)) {
            return sanitize_text_field((string) $value);
        }

        $json = wp_json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $json ? $json : '';
    }

    private function protect_csv_value($value): string
    {
        $value = (string) $value;

        if ($value === '') {
            return $value;
        }

        // Spreadsheets evaluate a cell as a formula when its first meaningful
        // character is one of = + - @, and they ignore leading whitespace (incl.
        // tab/CR) when deciding. A leading tab/CR is itself a known injection
        // vector, so neutralise both cases with a leading apostrophe.
        $leading = $value[0];
        $first_meaningful = ltrim($value, " \t\r\n");
        $first_meaningful = $first_meaningful !== '' ? $first_meaningful[0] : '';

        if (
            in_array($leading, ["\t", "\r"], true)
            || in_array($first_meaningful, ['=', '+', '-', '@'], true)
        ) {
            return "'" . $value;
        }

        return $value;
    }
}
