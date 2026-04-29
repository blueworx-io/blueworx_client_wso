<?php
/**
 * Plugin Name: Blueworx - WSO Enhancements
 * Description: Custom BlueWorx WordPress functions, including DataTalks user registration sync.
 * Version: 1.0.5
 * Author: BlueWorx
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_Custom_Functions
{
    private const OPTION_NAME = 'blueworx_datatalks_sync_settings';
    private const LOG_OPTION = 'blueworx_datatalks_sync_history';
    private const MAX_LOG_RECORDS = 250;
    private const CUSTOMER_ROLE = 'sc_customer';

    public function __construct()
    {
        add_action('admin_menu', [$this, 'add_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('load-settings_page_blueworx-wso-enhancements', [$this, 'ensure_all_users_have_customer_role']);
        add_action('wp_ajax_blueworx_datatalks_toggle', [$this, 'ajax_update_integration_toggle']);
        add_action('user_register', [$this, 'sync_new_user'], 20, 1);
        add_action('profile_update', [$this, 'sync_updated_user'], 20, 1);
        add_action('acf/save_post', [$this, 'sync_acf_user_profile'], 20, 1);
        add_action('learndash_course_completed', [$this, 'sync_completed_learndash_course'], 20, 1);
        add_action('user_register', [$this, 'ensure_customer_role'], 30, 1);
        add_action('profile_update', [$this, 'ensure_customer_role'], 30, 1);
        add_action('set_user_role', [$this, 'restore_customer_role_after_role_change'], 30, 3);
        add_action('remove_user_role', [$this, 'restore_customer_role_after_role_removal'], 30, 2);
    }

    public function add_settings_page(): void
    {
        add_options_page(
            'DataTalks Sync',
            'DataTalks Sync',
            'manage_options',
            'blueworx-datatalks-sync',
            [$this, 'render_settings_page']
        );

        add_options_page(
            'WSO Enhancements',
            'WSO Enhancements',
            'manage_options',
            'blueworx-wso-enhancements',
            [$this, 'render_wso_enhancements_page']
        );
    }

    public function register_settings(): void
    {
        register_setting(
            'blueworx_datatalks_sync',
            self::OPTION_NAME,
            [$this, 'sanitize_settings']
        );
    }

    public function sanitize_settings(array $settings): array
    {
        return [
            'enabled' => !empty($settings['enabled']) ? '1' : '0',
            'learndash_enabled' => !empty($settings['learndash_enabled']) ? '1' : '0',
            'access_key' => sanitize_text_field($settings['access_key'] ?? ''),
            'secret_key' => sanitize_text_field($settings['secret_key'] ?? ''),
            'region' => sanitize_text_field($settings['region'] ?? 'eu-west-1'),
            'service' => sanitize_text_field($settings['service'] ?? 'execute-api'),
        ];
    }

    public function render_wso_enhancements_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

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
                    border-bottom: 1px solid #dcdcde;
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
                    background: #2271b1;
                    border-radius: 999px;
                    cursor: not-allowed;
                    display: block;
                    height: 26px;
                    opacity: 0.75;
                    position: relative;
                    width: 48px;
                }

                .blueworx-switch-slider::before {
                    background: #fff;
                    border-radius: 50%;
                    content: "";
                    height: 20px;
                    left: 25px;
                    position: absolute;
                    top: 3px;
                    width: 20px;
                }
            </style>

            <div class="blueworx-settings-shell">
                <div class="blueworx-panel">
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
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_settings_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = $this->get_settings();
        $history = $this->get_history();
        ?>
        <div class="wrap">
            <h1>DataTalks Sync</h1>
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

                .blueworx-panel-header p {
                    color: #646970;
                    margin: 6px 0 0;
                }

                .blueworx-panel-body {
                    padding: 16px 22px 20px;
                }

                .blueworx-config-grid {
                    display: grid;
                    gap: 16px;
                    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
                }

                .blueworx-config-field label {
                    display: block;
                    font-weight: 600;
                    margin-bottom: 6px;
                }

                .blueworx-config-field input {
                    max-width: none;
                    width: 100%;
                }

                .blueworx-readonly-field {
                    background: #f6f7f7;
                    border: 1px solid #dcdcde;
                    border-radius: 4px;
                    box-sizing: border-box;
                    color: #2c3338;
                    display: inline-block;
                    min-height: 36px;
                    max-width: none;
                    padding: 7px 10px;
                    width: 100%;
                }

                .blueworx-toggle-row {
                    align-items: center;
                    display: flex;
                    gap: 14px;
                    justify-content: space-between;
                    padding-top: 12px;
                }

                .blueworx-toggle-control {
                    align-items: flex-end;
                    display: flex;
                    flex-direction: column;
                    gap: 6px;
                }

                .blueworx-toggle-row strong {
                    display: block;
                    font-size: 15px;
                    margin-bottom: 4px;
                }

                .blueworx-toggle-row span {
                    color: #646970;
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

                .blueworx-history-table {
                    margin-top: 0;
                }

                .blueworx-history-status {
                    border-radius: 999px;
                    display: inline-block;
                    font-size: 12px;
                    font-weight: 600;
                    line-height: 1;
                    padding: 5px 9px;
                }

                .blueworx-history-status.is-success {
                    background: #edfaef;
                    color: #0a7a28;
                }

                .blueworx-history-status.is-failed {
                    background: #fcf0f1;
                    color: #b32d2e;
                }

                .blueworx-empty-history {
                    color: #646970;
                    margin: 0;
                }

                .blueworx-history-divider {
                    border-top: 2px solid #c3c4c7;
                    margin-top: 22px;
                    padding-top: 18px;
                }

                .blueworx-save-top .submit {
                    margin: 0;
                    padding: 0;
                }

                .blueworx-toggle-message {
                    color: #646970;
                    display: none;
                    min-height: 18px;
                }

                .blueworx-toggle-message.is-visible {
                    display: block;
                }
            </style>
            <form method="post" action="options.php">
                <?php settings_fields('blueworx_datatalks_sync'); ?>
                <div class="blueworx-settings-shell">
                    <div class="blueworx-panel">
                        <div class="blueworx-panel-header">
                            <div>
                                <h2>API Configuration</h2>
                                <p>These details are used to connect WordPress to DataTalks.</p>
                            </div>
                            <div class="blueworx-save-top">
                                <?php submit_button('Save Changes', 'primary', 'submit', false); ?>
                            </div>
                        </div>
                        <div class="blueworx-panel-body">
                            <div class="blueworx-config-grid">
                                <div class="blueworx-config-field">
                                    <label>Base URL</label>
                                    <span class="blueworx-readonly-field"><?php echo esc_html($this->get_base_url()); ?></span>
                                </div>
                                <div class="blueworx-config-field">
                                    <label for="blueworx-datatalks-access-key">Access Key</label>
                                    <input class="regular-text" id="blueworx-datatalks-access-key" name="<?php echo esc_attr(self::OPTION_NAME); ?>[access_key]" type="text" value="<?php echo esc_attr($settings['access_key']); ?>">
                                </div>
                                <div class="blueworx-config-field">
                                    <label for="blueworx-datatalks-secret-key">Secret Key</label>
                                    <input class="regular-text" id="blueworx-datatalks-secret-key" name="<?php echo esc_attr(self::OPTION_NAME); ?>[secret_key]" type="password" value="<?php echo esc_attr($settings['secret_key']); ?>">
                                </div>
                                <div class="blueworx-config-field">
                                    <label for="blueworx-datatalks-region">Region</label>
                                    <input class="regular-text" id="blueworx-datatalks-region" name="<?php echo esc_attr(self::OPTION_NAME); ?>[region]" type="text" value="<?php echo esc_attr($settings['region']); ?>" placeholder="eu-west-1">
                                </div>
                                <div class="blueworx-config-field">
                                    <label for="blueworx-datatalks-service">Service</label>
                                    <input class="regular-text" id="blueworx-datatalks-service" name="<?php echo esc_attr(self::OPTION_NAME); ?>[service]" type="text" value="<?php echo esc_attr($settings['service']); ?>" placeholder="execute-api">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="blueworx-panel">
                        <div class="blueworx-panel-header">
                            <h2>Integrations</h2>
                            <p>Choose which DataTalks actions should run automatically.</p>
                        </div>
                        <div class="blueworx-panel-body">
                            <div class="blueworx-toggle-row">
                                <div>
                                    <strong>Send new users to DataTalks</strong>
                                    <span>When enabled, each new WordPress user is sent to DataTalks.</span>
                                </div>
                                <div class="blueworx-toggle-control">
                                    <label class="blueworx-switch" aria-label="Send new users to DataTalks">
                                        <input type="checkbox" name="<?php echo esc_attr(self::OPTION_NAME); ?>[enabled]" value="1" <?php checked($settings['enabled'], '1'); ?>>
                                        <span class="blueworx-switch-slider"></span>
                                    </label>
                                    <span class="blueworx-toggle-message" aria-live="polite"></span>
                                </div>
                            </div>
                            <div class="blueworx-toggle-row">
                                <div>
                                    <strong>Send LearnDash course completions to DataTalks</strong>
                                    <span>When enabled, completed LearnDash courses are sent as the latest course.</span>
                                </div>
                                <div class="blueworx-toggle-control">
                                    <label class="blueworx-switch" aria-label="Send LearnDash course completions to DataTalks">
                                        <input type="checkbox" name="<?php echo esc_attr(self::OPTION_NAME); ?>[learndash_enabled]" value="1" <?php checked($settings['learndash_enabled'], '1'); ?>>
                                        <span class="blueworx-switch-slider"></span>
                                    </label>
                                    <span class="blueworx-toggle-message" aria-live="polite"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>

            <div class="blueworx-history-divider"></div>
            <div class="blueworx-settings-shell">
                <div class="blueworx-panel">
                    <div class="blueworx-panel-header">
                        <h2>API History</h2>
                        <p>Latest DataTalks API pushes from this site.</p>
                    </div>
                    <div class="blueworx-panel-body">
                        <?php if (!empty($history)) : ?>
                            <table class="widefat striped blueworx-history-table">
                                <thead>
                                    <tr>
                                        <th>Date/time</th>
                                        <th>Trigger</th>
                                        <th>User ID</th>
                                        <th>Email</th>
                                        <th>Status</th>
                                        <th>Code</th>
                                        <th>Message</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($history as $record) : ?>
                                        <tr>
                                            <td><?php echo esc_html($record['created_at'] ?? ''); ?></td>
                                            <td><?php echo esc_html($record['trigger'] ?? ''); ?></td>
                                            <td><?php echo esc_html($record['user_id'] ?? ''); ?></td>
                                            <td><?php echo esc_html($record['email'] ?? ''); ?></td>
                                            <td>
                                                <?php
                                                $status = $record['status'] ?? 'Failed';
                                                $status_class = strtolower($status) === 'success' ? 'is-success' : 'is-failed';
                                                ?>
                                                <span class="blueworx-history-status <?php echo esc_attr($status_class); ?>"><?php echo esc_html($status); ?></span>
                                            </td>
                                            <td><?php echo esc_html($record['response_code'] ?? ''); ?></td>
                                            <td><?php echo esc_html($record['message'] ?? ''); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else : ?>
                            <p class="blueworx-empty-history">No API pushes recorded yet.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <script>
                (function () {
                    const toggles = document.querySelectorAll('input[name="<?php echo esc_js(self::OPTION_NAME); ?>[enabled]"], input[name="<?php echo esc_js(self::OPTION_NAME); ?>[learndash_enabled]"]');

                    if (!toggles.length) {
                        return;
                    }

                    toggles.forEach(function (toggle) {
                        toggle.addEventListener('change', function () {
                            const message = toggle.closest('.blueworx-toggle-control').querySelector('.blueworx-toggle-message');
                            const formData = new FormData();
                            formData.append('action', 'blueworx_datatalks_toggle');
                            formData.append('nonce', '<?php echo esc_js(wp_create_nonce('blueworx_datatalks_toggle')); ?>');
                            formData.append('setting', toggle.name.indexOf('[learndash_enabled]') !== -1 ? 'learndash_enabled' : 'enabled');
                            formData.append('enabled', toggle.checked ? '1' : '0');

                            toggle.disabled = true;
                            message.textContent = 'Saving...';
                            message.classList.add('is-visible');

                            fetch(ajaxurl, {
                                method: 'POST',
                                credentials: 'same-origin',
                                body: formData
                            })
                                .then(function (response) {
                                    return response.json();
                                })
                                .then(function (data) {
                                    if (!data || !data.success) {
                                        toggle.checked = !toggle.checked;
                                        message.textContent = 'Could not save.';
                                        message.classList.add('is-visible');
                                        return;
                                    }

                                    message.textContent = 'Saved.';
                                    message.classList.add('is-visible');
                                })
                                .catch(function () {
                                    toggle.checked = !toggle.checked;
                                    message.textContent = 'Could not save.';
                                    message.classList.add('is-visible');
                                })
                                .finally(function () {
                                    toggle.disabled = false;
                                    window.setTimeout(function () {
                                        message.textContent = '';
                                        message.classList.remove('is-visible');
                                    }, 2000);
                                });
                        });
                    });
                })();
            </script>
        </div>
        <?php
    }

    public function ajax_update_integration_toggle(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error();
        }

        check_ajax_referer('blueworx_datatalks_toggle', 'nonce');

        $settings = $this->get_settings();
        $setting = sanitize_key($_POST['setting'] ?? 'enabled');

        if (!in_array($setting, ['enabled', 'learndash_enabled'], true)) {
            wp_send_json_error();
        }

        $settings[$setting] = !empty($_POST['enabled']) ? '1' : '0';

        update_option(self::OPTION_NAME, $settings, false);
        wp_send_json_success([$setting => $settings[$setting]]);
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

    public function sync_new_user(int $user_id): void
    {
        $this->sync_user($user_id, 'Registration');
    }

    public function sync_updated_user(int $user_id): void
    {
        $has_acf_data = isset($_POST['acf'], $_POST['_acf_nonce'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_acf_nonce'])), 'acf_nonce');

        if ($has_acf_data) {
            return;
        }

        $this->sync_user($user_id, 'Profile update');
    }

    public function sync_acf_user_profile($post_id): void
    {
        if (!is_string($post_id) || strpos($post_id, 'user_') !== 0) {
            return;
        }

        $user_id = (int) substr($post_id, 5);
        if ($user_id > 0) {
            $this->sync_user($user_id, 'Profile update');
        }
    }

    public function sync_completed_learndash_course(array $data): void
    {
        $user_id = 0;
        $course_name = '';

        if (!empty($data['user']) && $data['user'] instanceof WP_User) {
            $user_id = (int) $data['user']->ID;
        }

        if (!empty($data['course']) && $data['course'] instanceof WP_Post) {
            $course_name = get_the_title($data['course']);
        }

        if ($user_id > 0 && $course_name !== '') {
            $this->sync_user($user_id, 'Course completed', [
                'latest_course' => $course_name,
            ], 'learndash_enabled');
        }
    }

    private function sync_user(int $user_id, string $trigger, array $payload_overrides = [], string $enabled_setting = 'enabled'): void
    {
        $settings = $this->get_settings();

        if (($settings[$enabled_setting] ?? '0') !== '1' || !$this->has_required_settings($settings)) {
            return;
        }

        $user = get_userdata($user_id);
        if (!$user) {
            return;
        }

        $payload = $this->build_payload($user, $payload_overrides);
        $response = $this->send_signed_request($settings, $payload);

        if (is_wp_error($response)) {
            $this->add_history_record([
                'trigger' => $trigger,
                'user_id' => $user_id,
                'email' => $user->user_email,
                'status' => 'Failed',
                'response_code' => '',
                'message' => $response->get_error_message(),
            ]);
            return;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $status = $code >= 200 && $code < 300 ? 'Success' : 'Failed';

        $this->add_history_record([
            'trigger' => $trigger,
            'user_id' => $user_id,
            'email' => $user->user_email,
            'status' => $status,
            'response_code' => (string) $code,
            'message' => $this->shorten_message($body),
        ]);
    }

    private function get_settings(): array
    {
        $settings = get_option(self::OPTION_NAME, []);

        return wp_parse_args($settings, [
            'enabled' => '0',
            'learndash_enabled' => '0',
            'access_key' => '',
            'secret_key' => '',
            'region' => 'eu-west-1',
            'service' => 'execute-api',
        ]);
    }

    private function has_required_settings(array $settings): bool
    {
        return !empty($settings['access_key'])
            && !empty($settings['secret_key'])
            && !empty($settings['region'])
            && !empty($settings['service']);
    }

    private function get_history(): array
    {
        $history = get_option(self::LOG_OPTION, []);

        return is_array($history) ? $history : [];
    }

    private function add_history_record(array $record): void
    {
        $history = $this->get_history();
        array_unshift($history, [
            'created_at' => current_time('mysql'),
            'trigger' => sanitize_text_field($record['trigger'] ?? ''),
            'user_id' => (int) ($record['user_id'] ?? 0),
            'email' => sanitize_email($record['email'] ?? ''),
            'status' => sanitize_text_field($record['status'] ?? 'Failed'),
            'response_code' => sanitize_text_field($record['response_code'] ?? ''),
            'message' => $this->shorten_message($record['message'] ?? ''),
        ]);

        $history = array_slice($history, 0, self::MAX_LOG_RECORDS);
        update_option(self::LOG_OPTION, $history, false);
    }

    private function shorten_message(string $message): string
    {
        $message = trim(wp_strip_all_tags($message));

        if ($message === '') {
            return 'No message returned.';
        }

        return mb_substr($message, 0, 180);
    }

    private function build_payload(WP_User $user, array $data_overrides = []): array
    {
        $first_name = (string) get_user_meta($user->ID, 'first_name', true);
        $last_name = (string) get_user_meta($user->ID, 'last_name', true);
        $display_name = trim($first_name . ' ' . $last_name);

        if ($display_name === '') {
            $display_name = $user->display_name ?: $user->user_login;
        }

        $data = [
            'name' => $display_name,
            'first_name' => $first_name,
            'last_name' => $last_name,
            'email' => $user->user_email,
            'sso_id' => (string) $user->ID,
            'psa_membership_id' => (int) get_user_meta($user->ID, 'psa_membership_id_2025', true),
            'federation' => (string) get_user_meta($user->ID, 'federation', true),
            'latest_course' => (string) get_user_meta($user->ID, 'latest_course', true),
            'level_3_status' => (string) get_user_meta($user->ID, 'level_3_status', true),
            'registration_date' => gmdate('Y-m-d H:i:s', strtotime($user->user_registered)),
            'profile_updated' => gmdate('Y-m-d H:i:s'),
        ];

        if (!empty($data_overrides)) {
            $data = array_merge($data, $data_overrides);
        }

        return [
            'type' => 'wso_profile',
            'data' => $data,
        ];
    }

    private function send_signed_request(array $settings, array $payload)
    {
        $url = $this->get_base_url();
        $body = wp_json_encode($payload);
        $headers = $this->build_aws_headers($settings, $url, $body);

        return wp_remote_post($url, [
            'timeout' => 20,
            'headers' => $headers,
            'body' => $body,
        ]);
    }

    private function build_aws_headers(array $settings, string $url, string $body): array
    {
        $parts = wp_parse_url($url);
        $host = $parts['host'] ?? '';
        $path = $parts['path'] ?? '/';
        $query = $parts['query'] ?? '';
        $amz_date = gmdate('Ymd\THis\Z');
        $date_stamp = gmdate('Ymd');
        $payload_hash = hash('sha256', $body);

        $canonical_headers = [
            'content-type' => 'application/json',
            'host' => $host,
            'x-amz-content-sha256' => $payload_hash,
            'x-amz-date' => $amz_date,
        ];

        ksort($canonical_headers);

        $canonical_header_string = '';
        foreach ($canonical_headers as $key => $value) {
            $canonical_header_string .= $key . ':' . trim($value) . "\n";
        }

        $signed_headers = implode(';', array_keys($canonical_headers));
        $canonical_request = "POST\n"
            . $this->aws_uri_encode($path, false) . "\n"
            . $this->canonical_query_string($query) . "\n"
            . $canonical_header_string . "\n"
            . $signed_headers . "\n"
            . $payload_hash;

        $credential_scope = $date_stamp . '/' . $settings['region'] . '/' . $settings['service'] . '/aws4_request';
        $string_to_sign = "AWS4-HMAC-SHA256\n"
            . $amz_date . "\n"
            . $credential_scope . "\n"
            . hash('sha256', $canonical_request);

        $signing_key = $this->get_signature_key($settings['secret_key'], $date_stamp, $settings['region'], $settings['service']);
        $signature = hash_hmac('sha256', $string_to_sign, $signing_key);

        return [
            'Content-Type' => 'application/json',
            'Host' => $host,
            'X-Amz-Content-Sha256' => $payload_hash,
            'X-Amz-Date' => $amz_date,
            'Authorization' => 'AWS4-HMAC-SHA256 Credential=' . $settings['access_key'] . '/' . $credential_scope . ', SignedHeaders=' . $signed_headers . ', Signature=' . $signature,
        ];
    }

    private function get_base_url(): string
    {
        return 'https://api.datatalks.se/v3/profiles';
    }

    private function get_signature_key(string $secret_key, string $date_stamp, string $region, string $service): string
    {
        $k_date = hash_hmac('sha256', $date_stamp, 'AWS4' . $secret_key, true);
        $k_region = hash_hmac('sha256', $region, $k_date, true);
        $k_service = hash_hmac('sha256', $service, $k_region, true);

        return hash_hmac('sha256', 'aws4_request', $k_service, true);
    }

    private function canonical_query_string(string $query): string
    {
        if ($query === '') {
            return '';
        }

        parse_str($query, $params);
        ksort($params);

        $pairs = [];
        foreach ($params as $key => $value) {
            $pairs[] = $this->aws_uri_encode((string) $key, true) . '=' . $this->aws_uri_encode((string) $value, true);
        }

        return implode('&', $pairs);
    }

    private function aws_uri_encode(string $value, bool $encode_slash): string
    {
        $encoded = rawurlencode($value);
        $encoded = str_replace('%7E', '~', $encoded);

        if (!$encode_slash) {
            $encoded = str_replace('%2F', '/', $encoded);
        }

        return $encoded;
    }
}

new BlueWorx_Custom_Functions();
