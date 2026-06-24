<?php

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_WSO_Enhancements
{
    use BlueWorx_Admin_Settings_Style;

    private const OPTION_NAME = 'blueworx_wso_enhancements_settings';
    private const CUSTOMER_ROLE = 'sc_customer';
    private const LEVEL_4_APPROVED_FIELD = 'level_4_approved';
    private const STAFF_POST_TYPE = 'wso-staff';
    private const ROLE_BACKFILL_OPTION = 'blueworx_wso_customer_role_backfilled';
    private const ROLE_BACKFILL_ACTION = 'blueworx_wso_backfill_customer_role';
    private const LEVEL_4_PRICE_IDS = [
        'a57c9245-cc11-4082-bd33-0a4548afbe90',
        '63651b8d-2482-4dd2-9fda-9520c539455f',
        '281fc074-1f30-4e62-9f78-55b6c6f2df31',
    ];

    public function __construct()
    {
        add_action('init', [$this, 'add_staff_ordering_support'], 20);
        add_action('admin_menu', [$this, 'add_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_staff_ordering_assets']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_settings_assets']);
        add_action('wp_ajax_blueworx_save_staff_order', [$this, 'ajax_save_staff_order']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_level_4_guard']);
        add_action('load-settings_page_blueworx-wso-enhancements', [$this, 'ensure_all_users_have_customer_role']);
        add_action(self::ROLE_BACKFILL_ACTION, [$this, 'run_customer_role_backfill']);
        add_action('pre_get_posts', [$this, 'order_staff_queries_by_menu_order'], 20);
        add_action('user_register', [$this, 'ensure_customer_role'], 30, 1);
        add_action('profile_update', [$this, 'ensure_customer_role'], 30, 1);
        add_action('set_user_role', [$this, 'restore_customer_role_after_role_change'], 30, 3);
        add_action('remove_user_role', [$this, 'restore_customer_role_after_role_removal'], 30, 2);
        add_action('surecart/checkout_confirmed', [$this, 'create_profile_after_checkout'], 20, 2);
        add_filter('surecart/request/model', [$this, 'block_unapproved_level_4_requests'], 10, 2);
    }

    public function add_staff_ordering_support(): void
    {
        add_post_type_support(self::STAFF_POST_TYPE, 'page-attributes');
    }

    public function enqueue_staff_ordering_assets(string $hook): void
    {
        if (
            $hook !== 'edit.php'
            || !$this->is_staff_admin_screen()
            || !$this->is_unfiltered_staff_order_screen()
            || !$this->current_user_can_edit_staff()
        ) {
            return;
        }

        // Read-only WP list-table pagination parameter; no state change here.
        $paged = isset($_GET['paged']) ? absint(wp_unslash($_GET['paged'])) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $paged = max(1, $paged);
        $per_page = (int) get_user_option('edit_' . self::STAFF_POST_TYPE . '_per_page');
        $per_page = $per_page > 0 ? $per_page : 20;
        $menu_order_offset = ($paged - 1) * $per_page;

        wp_enqueue_style(
            'blueworx-staff-order',
            BLUEWORX_CLIENT_WSO_URL . 'assets/staff-order.css',
            [],
            BLUEWORX_CLIENT_WSO_VERSION
        );

        wp_enqueue_script(
            'blueworx-staff-order',
            BLUEWORX_CLIENT_WSO_URL . 'assets/staff-order.js',
            ['jquery', 'jquery-ui-sortable'],
            BLUEWORX_CLIENT_WSO_VERSION,
            true
        );

        wp_localize_script('blueworx-staff-order', 'blueworxStaffOrder', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('blueworx_save_staff_order'),
            'menuOrderOffset' => $menu_order_offset,
        ]);
    }

    public function ajax_save_staff_order(): void
    {
        if (!$this->current_user_can_edit_staff()) {
            wp_send_json_error();
        }

        check_ajax_referer('blueworx_save_staff_order', 'nonce');

        $post_ids = array_values(array_unique(array_filter(array_map('absint', (array) ($_POST['post_ids'] ?? [])))));
        $menu_order_offset = absint($_POST['menu_order_offset'] ?? 0);

        if (empty($post_ids)) {
            wp_send_json_error();
        }

        foreach ($post_ids as $post_id) {
            if (get_post_type($post_id) !== self::STAFF_POST_TYPE || !current_user_can('edit_post', $post_id)) {
                wp_send_json_error();
            }
        }

        foreach ($post_ids as $index => $post_id) {
            wp_update_post([
                'ID' => $post_id,
                'menu_order' => $menu_order_offset + $index,
            ]);
        }

        wp_send_json_success();
    }

    public function order_staff_queries_by_menu_order(WP_Query $query): void
    {
        if ($this->query_is_for_staff($query)) {
            $query->set('orderby', [
                'menu_order' => 'ASC',
                'title' => 'ASC',
            ]);
            $query->set('order', 'ASC');
        }
    }

    private function is_staff_admin_screen(): bool
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        return $screen && $screen->post_type === self::STAFF_POST_TYPE && $screen->base === 'edit';
    }

    private function current_user_can_edit_staff(): bool
    {
        $post_type = get_post_type_object(self::STAFF_POST_TYPE);

        if (!$post_type || empty($post_type->cap->edit_others_posts)) {
            return current_user_can('edit_others_posts');
        }

        return current_user_can($post_type->cap->edit_others_posts);
    }

    private function is_unfiltered_staff_order_screen(): bool
    {
        $allowed_query_args = ['post_type', 'paged', 'mode'];

        // Read-only inspection of the current admin list-table URL; no form is processed.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        foreach (array_keys($_GET) as $query_arg) {
            if (!in_array($query_arg, $allowed_query_args, true)) {
                return false;
            }
        }

        $is_unfiltered = empty($_GET['orderby']) && empty($_GET['order']);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        return $is_unfiltered;
    }

    private function query_is_for_staff(WP_Query $query): bool
    {
        if (is_admin()) {
            global $pagenow;

            return $pagenow === 'edit.php'
                && $query->is_main_query()
                && !$query->get('orderby')
                && $query->get('post_type') === self::STAFF_POST_TYPE;
        }

        $post_type = $query->get('post_type');

        return $post_type === self::STAFF_POST_TYPE
            || (is_array($post_type) && in_array(self::STAFF_POST_TYPE, $post_type, true));
    }

    public function add_settings_page(): void
    {
        add_options_page(
            'WSO Enhancements',
            'WSO Enhancements',
            'manage_options',
            'blueworx-wso-enhancements',
            [$this, 'render_settings_page']
        );
    }

    public function enqueue_settings_assets(string $hook): void
    {
        $this->enqueue_admin_settings_style($hook, 'settings_page_blueworx-wso-enhancements');
    }

    public function register_settings(): void
    {
        register_setting(
            'blueworx_wso_enhancements',
            self::OPTION_NAME,
            [$this, 'sanitize_settings']
        );
    }

    public function sanitize_settings($settings): array
    {
        // WordPress passes null when the settings form submits no fields for
        // this option (e.g. the only checkbox is unticked), so this parameter
        // must not be type-hinted as array or saving would fatal.
        $settings = is_array($settings) ? $settings : [];

        return [
            'create_profile_after_checkout' => !empty($settings['create_profile_after_checkout']) ? '1' : '0',
        ];
    }

    public function render_settings_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = $this->get_settings();
        $function_inventory = $this->get_function_inventory();
        ?>
        <div class="wrap">
            <h1>WSO Enhancements</h1>

            <form method="post" action="options.php">
                <?php settings_fields('blueworx_wso_enhancements'); ?>
                <div class="blueworx-settings-shell">
                    <div class="blueworx-panel">
                        <div class="blueworx-panel-header">
                            <div>
                                <h2>User Profiles</h2>
                                <p>Controls how WSO users are created and protected.</p>
                            </div>
                            <div class="blueworx-save-top">
                                <?php submit_button('Save Changes', 'primary', 'submit', false); ?>
                            </div>
                        </div>
                        <div class="blueworx-panel-body">
                            <div class="blueworx-toggle-row">
                                <div>
                                    <strong>SureCart Customer Role</strong>
                                    <span>All users must have the sc_customer role.</span>
                                </div>
                                <label class="blueworx-switch" aria-label="All users must have the sc_customer role">
                                    <input type="checkbox" checked disabled>
                                    <span class="blueworx-switch-slider"></span>
                                </label>
                            </div>
                            <div class="blueworx-toggle-row">
                                <div>
                                    <strong>Create WordPress profiles after checkout</strong>
                                    <span>When enabled, paid SureCart checkouts create a WordPress profile if one does not already exist.</span>
                                </div>
                                <label class="blueworx-switch" aria-label="Create WordPress profiles after checkout">
                                    <input type="checkbox" name="<?php echo esc_attr(self::OPTION_NAME); ?>[create_profile_after_checkout]" value="1" <?php checked($settings['create_profile_after_checkout'], '1'); ?>>
                                    <span class="blueworx-switch-slider"></span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
            </form>

            <div class="blueworx-settings-shell">
                <div class="blueworx-panel">
                    <div class="blueworx-panel-header">
                        <div>
                            <h2>Plugin functions</h2>
                            <p>A record of every feature Blueworx - WSO Enhancements adds to this site.</p>
                        </div>
                    </div>
                    <div class="blueworx-panel-body">
                        <?php foreach ($function_inventory as $group) : ?>
                            <div class="blueworx-fn-group">
                                <div class="blueworx-fn-group-head">
                                    <h3><?php echo esc_html($group['group']); ?></h3>
                                    <span><?php echo esc_html($group['page']); ?></span>
                                </div>
                                <ul class="blueworx-fn-list">
                                    <?php foreach ($group['items'] as $item) : ?>
                                        <?php
                                        $status = $item['status'];
                                        $status_labels = [
                                            'active' => 'Active',
                                            'disabled' => 'Disabled',
                                            'always' => 'Always on',
                                        ];
                                        $status_label = $status_labels[$status] ?? 'Always on';
                                        ?>
                                        <li>
                                            <div class="blueworx-fn-text">
                                                <strong><?php echo esc_html($item['name']); ?></strong>
                                                <span><?php echo esc_html($item['description']); ?></span>
                                            </div>
                                            <span class="blueworx-fn-status is-<?php echo esc_attr($status); ?>"><?php echo esc_html($status_label); ?></span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    private function get_function_inventory(): array
    {
        $datatalks = get_option('blueworx_datatalks_sync_settings', []);
        $datatalks = is_array($datatalks) ? $datatalks : [];
        $datatalks_users = ($datatalks['enabled'] ?? '0') === '1';
        $datatalks_courses = ($datatalks['learndash_enabled'] ?? '0') === '1';

        $settings = $this->get_settings();
        $create_profiles = ($settings['create_profile_after_checkout'] ?? '1') === '1';

        return [
            [
                'group' => 'DataTalks Sync',
                'page' => 'Settings → DataTalks Sync',
                'items' => [
                    [
                        'name' => 'New user sync',
                        'description' => 'Sends each new WordPress user to the DataTalks profiles API.',
                        'status' => $datatalks_users ? 'active' : 'disabled',
                    ],
                    [
                        'name' => 'Profile update sync',
                        'description' => 'Pushes profile and ACF field changes to DataTalks.',
                        'status' => $datatalks_users ? 'active' : 'disabled',
                    ],
                    [
                        'name' => 'LearnDash course sync',
                        'description' => 'Sends completed LearnDash courses as the latest course.',
                        'status' => $datatalks_courses ? 'active' : 'disabled',
                    ],
                    [
                        'name' => 'Signed API history',
                        'description' => 'AWS SigV4 signed requests with a rolling 250-row push history, run in the background.',
                        'status' => 'always',
                    ],
                ],
            ],
            [
                'group' => 'WSO Enhancements',
                'page' => 'Settings → WSO Enhancements',
                'items' => [
                    [
                        'name' => 'SureCart customer role',
                        'description' => 'Keeps the sc_customer role on every user and backfills existing users once.',
                        'status' => 'always',
                    ],
                    [
                        'name' => 'Checkout profile creation',
                        'description' => 'Creates a WordPress profile after a paid SureCart checkout if one does not exist.',
                        'status' => $create_profiles ? 'active' : 'disabled',
                    ],
                    [
                        'name' => 'Staff drag ordering',
                        'description' => 'Drag-and-drop ordering for WSO staff in the admin list.',
                        'status' => 'always',
                    ],
                    [
                        'name' => 'Staff display order',
                        'description' => 'Orders WSO staff queries by their saved menu order on the front end.',
                        'status' => 'always',
                    ],
                    [
                        'name' => 'Level 4/5 upgrade guard',
                        'description' => 'Hides and server-side blocks Level 4/5 upgrades for unapproved users.',
                        'status' => 'always',
                    ],
                ],
            ],
            [
                'group' => 'User Database',
                'page' => 'Users → User Database',
                'items' => [
                    [
                        'name' => 'User intelligence table',
                        'description' => 'Search, filter and sort combined WordPress, SureCart and ACF user data.',
                        'status' => 'always',
                    ],
                    [
                        'name' => 'CSV export',
                        'description' => 'Exports the filtered user list with CSV-injection protection.',
                        'status' => 'always',
                    ],
                    [
                        'name' => 'SureCart snapshot',
                        'description' => 'Caches SureCart customers and subscriptions for 15 minutes.',
                        'status' => 'always',
                    ],
                ],
            ],
        ];
    }

    public function ensure_customer_role(int $user_id): void
    {
        $role = get_role(self::CUSTOMER_ROLE);
        $user = get_userdata($user_id);

        if (!$role || !$user || in_array(self::CUSTOMER_ROLE, (array) $user->roles, true)) {
            return;
        }

        $user->add_role(self::CUSTOMER_ROLE);
    }

    public function ensure_all_users_have_customer_role(): void
    {
        if (!current_user_can('manage_options') || !get_role(self::CUSTOMER_ROLE)) {
            return;
        }

        // New and updated users keep the role via the user_register /
        // profile_update / set_user_role hooks, so the full backfill only needs
        // to run once rather than on every settings-page load.
        if (get_option(self::ROLE_BACKFILL_OPTION)) {
            return;
        }

        if (function_exists('as_enqueue_async_action')) {
            try {
                if (as_enqueue_async_action(self::ROLE_BACKFILL_ACTION, [], 'blueworx-wso')) {
                    update_option(self::ROLE_BACKFILL_OPTION, '1', false);
                    return;
                }
            } catch (Throwable $exception) {
                // Fall back to running inline below.
            }
        }

        $this->run_customer_role_backfill();
        update_option(self::ROLE_BACKFILL_OPTION, '1', false);
    }

    public function run_customer_role_backfill(): void
    {
        if (!get_role(self::CUSTOMER_ROLE)) {
            return;
        }

        $paged = 1;

        do {
            $query = new WP_User_Query([
                'fields' => 'ID',
                'number' => 200,
                'paged' => $paged,
            ]);

            $user_ids = $query->get_results();

            foreach ($user_ids as $user_id) {
                $this->ensure_customer_role((int) $user_id);
            }

            $paged++;
        } while (!empty($user_ids));
    }

    public function restore_customer_role_after_role_change(int $user_id, string $role, array $old_roles): void
    {
        $this->ensure_customer_role($user_id);
    }

    public function restore_customer_role_after_role_removal(int $user_id, string $role): void
    {
        if ($role === self::CUSTOMER_ROLE) {
            $this->ensure_customer_role($user_id);
        }
    }

    public function create_profile_after_checkout($checkout, $request): void
    {
        $settings = $this->get_settings();

        if (($settings['create_profile_after_checkout'] ?? '1') !== '1') {
            return;
        }

        $checkout = $this->load_checkout_customer($checkout);
        $email = $this->get_checkout_email($checkout, $request);

        if ($email === '') {
            return;
        }

        $user_id = email_exists($email);

        if (!$user_id) {
            $name = $this->get_checkout_name($checkout, $request);
            $user_id = $this->create_user_from_checkout($email, $name);
        }

        if ($user_id && !is_wp_error($user_id)) {
            $this->ensure_customer_role((int) $user_id);
        }
    }

    public function enqueue_level_4_guard(): void
    {
        // Check the cheap page test first so the overwhelming majority of
        // front-end requests bail out before any SureCart or ACF lookups run.
        if (!$this->is_surecart_dashboard_page() || $this->current_user_can_access_level_4()) {
            return;
        }

        wp_enqueue_script(
            'blueworx-level-4-guard',
            BLUEWORX_CLIENT_WSO_URL . 'assets/level-4-guard.js',
            [],
            BLUEWORX_CLIENT_WSO_VERSION,
            true
        );

        wp_localize_script('blueworx-level-4-guard', 'blueworxLevel4Guard', [
            'priceIds' => self::LEVEL_4_PRICE_IDS,
        ]);
    }

    private function is_surecart_dashboard_page(): bool
    {
        // is_page() is cheap and false for the home page, posts, archives and
        // every REST/AJAX request, so we never resolve the SureCart dashboard
        // id (which can hit the SureCart API) unless we are on a singular page.
        if (!is_page()) {
            return false;
        }

        $dashboard_page_id = $this->get_surecart_dashboard_page_id();

        return $dashboard_page_id > 0 && is_page($dashboard_page_id);
    }

    private function get_surecart_dashboard_page_id(): int
    {
        static $dashboard_page_id = null;

        if ($dashboard_page_id !== null) {
            return $dashboard_page_id;
        }

        // Prefer the stored option (a plain DB read). Only fall back to the
        // SureCart pages API when the option is missing, and cache the result
        // for the rest of the request so it never runs more than once.
        $dashboard_page_id = (int) get_option('surecart_dashboard_page_id');

        if ($dashboard_page_id <= 0 && class_exists('\SureCart')) {
            try {
                $pages = \SureCart::pages();
                $dashboard_page_id = $pages ? (int) $pages->getId('dashboard') : 0;
            } catch (Throwable $exception) {
                $dashboard_page_id = 0;
            }
        }

        return $dashboard_page_id;
    }

    public function block_unapproved_level_4_requests($model, $request)
    {
        if ($this->current_user_can_access_level_4() || !$request instanceof WP_REST_Request) {
            return $model;
        }

        if (!in_array($request->get_method(), ['POST', 'PATCH', 'PUT'], true)) {
            return $model;
        }

        $request_data = [
            'body' => $request->get_body_params(),
            'json' => $request->get_json_params(),
            'params' => $request->get_params(),
            'model' => $this->normalize_data_for_search($model),
        ];

        if (!$this->contains_level_4_price_id($request_data)) {
            return $model;
        }

        return new WP_Error(
            'level_4_not_approved',
            __('You are not approved to upgrade to Level 4/5 yet.', 'blueworx-client-wso'),
            ['status' => 403]
        );
    }

    private function get_settings(): array
    {
        $settings = get_option(self::OPTION_NAME, []);

        return wp_parse_args($settings, [
            'create_profile_after_checkout' => '1',
        ]);
    }

    private function current_user_can_access_level_4(): bool
    {
        // The approval state cannot change within a single request, so resolve
        // it once. Without this the ACF lookup ran on every front-end page load
        // and on every SureCart REST request for the same user.
        static $can_access = null;

        if ($can_access !== null) {
            return $can_access;
        }

        $can_access = $this->resolve_level_4_access();

        return $can_access;
    }

    private function resolve_level_4_access(): bool
    {
        $user_id = get_current_user_id();

        if (!$user_id) {
            return false;
        }

        if (function_exists('get_field')) {
            $acf_value = get_field(self::LEVEL_4_APPROVED_FIELD, 'user_' . $user_id);

            if ($acf_value !== null) {
                return $this->is_truthy_value($acf_value);
            }
        }

        return $this->is_truthy_value(get_user_meta($user_id, self::LEVEL_4_APPROVED_FIELD, true));
    }

    private function is_truthy_value($value): bool
    {
        return in_array($value, [true, 1, '1', 'true', 'yes', 'on'], true);
    }

    private function contains_level_4_price_id($data): bool
    {
        if (is_string($data)) {
            return in_array($data, self::LEVEL_4_PRICE_IDS, true);
        }

        if (is_array($data)) {
            foreach ($data as $value) {
                if ($this->contains_level_4_price_id($value)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function normalize_data_for_search($data)
    {
        if (is_array($data)) {
            return $data;
        }

        if ($data instanceof ArrayAccess) {
            $normalized = [];

            foreach (self::LEVEL_4_PRICE_IDS as $price_id) {
                if (isset($data[$price_id])) {
                    $normalized[] = $price_id;
                }
            }

            return $normalized;
        }

        if (is_object($data)) {
            return get_object_vars($data);
        }

        return $data;
    }

    private function load_checkout_customer($checkout)
    {
        if (!class_exists('\SureCart\Models\Checkout') || empty($checkout->id)) {
            return $checkout;
        }

        try {
            $loaded_checkout = \SureCart\Models\Checkout::with(['customer'])->find($checkout->id);

            return $loaded_checkout ?: $checkout;
        } catch (Throwable $exception) {
            return $checkout;
        }
    }

    private function get_checkout_email($checkout, $request): string
    {
        $email = '';

        if (!empty($checkout->customer->email)) {
            $email = (string) $checkout->customer->email;
        } elseif (!empty($checkout->email)) {
            $email = (string) $checkout->email;
        } elseif ($request instanceof WP_REST_Request) {
            $email = (string) ($request->get_param('email') ?: '');
        }

        $email = sanitize_email($email);

        return is_email($email) ? $email : '';
    }

    private function get_checkout_name($checkout, $request): string
    {
        if (!empty($checkout->customer->name)) {
            return sanitize_text_field((string) $checkout->customer->name);
        }

        if (!empty($checkout->name)) {
            return sanitize_text_field((string) $checkout->name);
        }

        if ($request instanceof WP_REST_Request) {
            return sanitize_text_field((string) ($request->get_param('name') ?: ''));
        }

        return '';
    }

    private function create_user_from_checkout(string $email, string $name)
    {
        [$first_name, $last_name] = $this->split_name($name);
        $display_name = trim($first_name . ' ' . $last_name);

        if ($display_name === '') {
            $display_name = $email;
        }

        return wp_insert_user([
            'user_login' => $this->get_unique_user_login($email),
            'user_pass' => wp_generate_password(24, true),
            'user_email' => $email,
            'display_name' => $display_name,
            'first_name' => $first_name,
            'last_name' => $last_name,
            'role' => get_role(self::CUSTOMER_ROLE) ? self::CUSTOMER_ROLE : get_option('default_role', 'subscriber'),
        ]);
    }

    private function split_name(string $name): array
    {
        $name = trim($name);

        if ($name === '') {
            return ['', ''];
        }

        $parts = preg_split('/\s+/', $name, 2);

        return [
            $parts[0] ?? '',
            $parts[1] ?? '',
        ];
    }

    private function get_unique_user_login(string $email): string
    {
        $email_parts = explode('@', $email);
        $base = sanitize_user($email_parts[0] ?? '', true);

        if ($base === '') {
            $base = 'wso_customer';
        }

        $login = $base;
        $suffix = 1;

        while (username_exists($login)) {
            $login = $base . $suffix;
            $suffix++;
        }

        return $login;
    }
}
