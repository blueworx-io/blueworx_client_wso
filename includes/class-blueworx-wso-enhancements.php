<?php

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_WSO_Enhancements
{
    private const OPTION_NAME = 'blueworx_wso_enhancements_settings';
    private const CUSTOMER_ROLE = 'sc_customer';
    private const LEVEL_4_APPROVED_FIELD = 'level_4_approved';
    private const STAFF_POST_TYPE = 'wso-staff';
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
        add_action('wp_ajax_blueworx_save_staff_order', [$this, 'ajax_save_staff_order']);
        add_action('wp_footer', [$this, 'hide_level_4_upgrade_choices'], 30);
        add_action('load-settings_page_blueworx-wso-enhancements', [$this, 'ensure_all_users_have_customer_role']);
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
        if ($hook !== 'edit.php' || !$this->is_staff_admin_screen()) {
            return;
        }

        wp_enqueue_script('jquery-ui-sortable');

        $nonce = wp_create_nonce('blueworx_save_staff_order');
        $ajax_url = admin_url('admin-ajax.php');
        $paged = max(1, isset($_GET['paged']) ? absint($_GET['paged']) : 1);
        $per_page = (int) get_user_option('edit_' . self::STAFF_POST_TYPE . '_per_page');
        $per_page = $per_page > 0 ? $per_page : 20;
        $menu_order_offset = ($paged - 1) * $per_page;
        $script = <<<JS
(function ($) {
    $(function () {
        const list = $('#the-list');

        if (!list.length || typeof list.sortable !== 'function') {
            return;
        }

        $('<div class="notice notice-info blueworx-staff-order-notice"><p>Drag staff rows to change the website order.</p></div>').insertBefore('.wp-list-table');

        list.sortable({
            axis: 'y',
            cursor: 'move',
            distance: 5,
            helper: 'clone',
            items: 'tr',
            opacity: 0.85,
            update: function () {
                const postIds = list.sortable('toArray').map(function (rowId) {
                    return rowId.replace('post-', '');
                });

                $.post('{$ajax_url}', {
                    action: 'blueworx_save_staff_order',
                    nonce: '{$nonce}',
                    menu_order_offset: {$menu_order_offset},
                    post_ids: postIds
                });
            }
        }).disableSelection();
    });
})(jQuery);
JS;

        $style = <<<CSS
.post-type-wso-staff #the-list tr {
    cursor: move;
    user-select: none;
}

.blueworx-staff-order-notice {
    margin-top: 10px;
}
CSS;

        wp_add_inline_script('jquery-ui-sortable', $script);
        wp_add_inline_style('common', $style);
    }

    public function ajax_save_staff_order(): void
    {
        if (!$this->current_user_can_edit_staff()) {
            wp_send_json_error();
        }

        check_ajax_referer('blueworx_save_staff_order', 'nonce');

        $post_ids = array_map('absint', (array) ($_POST['post_ids'] ?? []));
        $menu_order_offset = absint($_POST['menu_order_offset'] ?? 0);

        foreach ($post_ids as $index => $post_id) {
            if (get_post_type($post_id) !== self::STAFF_POST_TYPE) {
                continue;
            }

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

        if (!$post_type || empty($post_type->cap->edit_posts)) {
            return current_user_can('edit_posts');
        }

        return current_user_can($post_type->cap->edit_posts);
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

    public function register_settings(): void
    {
        register_setting(
            'blueworx_wso_enhancements',
            self::OPTION_NAME,
            [$this, 'sanitize_settings']
        );
    }

    public function sanitize_settings(array $settings): array
    {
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
        ?>
        <div class="wrap">
            <h1>WSO Enhancements</h1>
            <style>
                .blueworx-settings-shell {
                    margin-top: 18px;
                    width: 100%;
                }

                .blueworx-panel {
                    background: #fff;
                    border: 1px solid #dcdcde;
                    border-radius: 8px;
                    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
                    margin-bottom: 18px;
                    overflow: hidden;
                }

                .blueworx-panel-header {
                    align-items: center;
                    border-bottom: 1px solid #dcdcde;
                    display: flex;
                    gap: 18px;
                    justify-content: space-between;
                    padding: 18px 22px;
                }

                .blueworx-panel-header h2 {
                    font-size: 18px;
                    line-height: 1.3;
                    margin: 0;
                }

                .blueworx-panel-header p,
                .blueworx-toggle-row span {
                    color: #646970;
                }

                .blueworx-panel-body {
                    padding: 16px 22px 20px;
                }

                .blueworx-toggle-row {
                    align-items: center;
                    display: flex;
                    gap: 14px;
                    justify-content: space-between;
                    padding-top: 12px;
                }

                .blueworx-toggle-row:first-child {
                    padding-top: 0;
                }

                .blueworx-toggle-row strong {
                    display: block;
                    font-size: 15px;
                    margin-bottom: 4px;
                }

                .blueworx-switch input {
                    display: none;
                }

                .blueworx-switch-slider {
                    background: #8c8f94;
                    border-radius: 999px;
                    cursor: pointer;
                    display: block;
                    height: 26px;
                    position: relative;
                    width: 48px;
                }

                .blueworx-switch-slider::before {
                    background: #fff;
                    border-radius: 50%;
                    content: "";
                    height: 20px;
                    left: 3px;
                    position: absolute;
                    top: 3px;
                    transition: transform 0.15s ease;
                    width: 20px;
                }

                .blueworx-switch input:checked + .blueworx-switch-slider {
                    background: #2271b1;
                }

                .blueworx-switch input:checked + .blueworx-switch-slider::before {
                    transform: translateX(22px);
                }

                .blueworx-switch input:disabled + .blueworx-switch-slider {
                    cursor: not-allowed;
                    opacity: 0.75;
                }

                .blueworx-save-top .submit {
                    margin: 0;
                    padding: 0;
                }
            </style>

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
        </div>
        <?php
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

    public function hide_level_4_upgrade_choices(): void
    {
        if ($this->current_user_can_access_level_4()) {
            return;
        }

        $price_ids = wp_json_encode(self::LEVEL_4_PRICE_IDS);

        if (!$price_ids) {
            return;
        }
        ?>
        <script>
        (function () {
            const logPrefix = '[BlueWorx Level 4]';
            const blockedLevel4Prices = new Set(<?php echo $price_ids; ?>);
            const observedRoots = new WeakSet();
            let runCount = 0;

            console.log(logPrefix, 'Hide script started for unapproved user.', Array.from(blockedLevel4Prices));

            function isCurrentChoice(choice) {
                return choice.hasAttribute('checked') || Boolean(choice.querySelector('input[checked], input:checked'));
            }

            function getChoiceText(choice) {
                return (choice.textContent || '').replace(/\s+/g, ' ').trim();
            }

            function getMatchReason(choice) {
                const priceId = choice.getAttribute('value') || '';
                const text = getChoiceText(choice);

                if (blockedLevel4Prices.has(priceId)) {
                    return 'price ID';
                }

                if (text.indexOf('Level 4/5') !== -1) {
                    return 'text';
                }

                return '';
            }

            function watchRoot(root) {
                if (!root || !root.querySelectorAll) {
                    return;
                }

                if (!observedRoots.has(root)) {
                    observedRoots.add(root);

                    new MutationObserver(run).observe(root, {
                        childList: true,
                        subtree: true
                    });
                }
            }

            function findRoots(root, roots) {
                if (!root || !root.querySelectorAll) {
                    return;
                }

                watchRoot(root);
                roots.push(root);

                root.querySelectorAll('*').forEach(function (node) {
                    if (node.shadowRoot) {
                        findRoots(node.shadowRoot, roots);
                    }
                });
            }

            function handleChoice(choice) {
                const matchReason = getMatchReason(choice);

                if (!matchReason) {
                    return false;
                }

                const priceId = choice.getAttribute('value') || 'no price ID';

                if (choice.dataset.blueworxLevel4Found !== '1') {
                    console.log(logPrefix, 'Found Level 4/5 choice by ' + matchReason + ':', priceId, getChoiceText(choice));
                    choice.dataset.blueworxLevel4Found = '1';
                }

                if (isCurrentChoice(choice)) {
                    if (choice.dataset.blueworxLevel4Kept !== '1') {
                        console.log(logPrefix, 'Keeping Level 4/5 because it is the current plan:', priceId);
                        choice.dataset.blueworxLevel4Kept = '1';
                    }
                    return true;
                }

                if (choice.dataset.blueworxLevel4Removed !== '1') {
                    console.log(logPrefix, 'Removing hidden Level 4/5 upgrade choice:', priceId);
                    choice.dataset.blueworxLevel4Removed = '1';
                    choice.remove();
                }

                return true;
            }

            function hideBlockedChoices() {
                const roots = [];
                let scannedChoices = 0;
                let matchedChoices = 0;

                findRoots(document, roots);

                roots.forEach(function (root) {
                    root.querySelectorAll('sc-choice').forEach(function (choice) {
                        scannedChoices++;

                        if (handleChoice(choice)) {
                            matchedChoices++;
                        }
                    });
                });

                if (runCount < 20 || matchedChoices > 0) {
                    console.log(logPrefix, 'Scan complete. Choices scanned:', scannedChoices, 'Level 4/5 matches:', matchedChoices, 'Roots watched:', roots.length);
                }

                runCount++;
            }

            function startRetryScan() {
                let retries = 0;
                const retryTimer = window.setInterval(function () {
                    hideBlockedChoices();
                    retries++;

                    if (retries >= 20) {
                        window.clearInterval(retryTimer);
                        console.log(logPrefix, 'Retry scan finished.');
                    }
                }, 500);
            }

            function run() {
                hideBlockedChoices();
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', function () {
                    run();
                    startRetryScan();
                });
            } else {
                run();
                startRetryScan();
            }
        })();
        </script>
        <?php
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
            __('You are not approved to upgrade to Level 4/5 yet.', 'blueworx-wso-enhancements'),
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
