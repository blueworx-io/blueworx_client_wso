<?php
/**
 * BlueWorx Labs Feature Registry
 *
 * Declares every imported snippet as an on/off toggle (with defaults) and the
 * existing always-on features as locked rows.  Every domain module calls
 * BlueWorx_Feature_Registry::enabled('<slug>') to decide whether to wire hooks.
 *
 * @package BlueWorx_Client_WSO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_Feature_Registry
{
    /** @var string WordPress option key used to persist toggle states. */
    public const OPTION = 'blueworx_labs_features';

    /**
     * Returns the full ordered list of feature groups and their items.
     *
     * Each item shape:
     *   slug        string   Machine-readable identifier.
     *   name        string   Human-readable label for the settings UI.
     *   description string   One-line explanation shown in the UI.
     *   default     '1'|'0'  Factory default when no stored option exists.
     *   lock        bool     true = always enabled; hidden toggle in the UI.
     *
     * @return array<int, array{group: string, page: string, items: list<array{slug: string, name: string, description: string, default: string, lock: bool}>}>
     */
    public static function definitions(): array
    {
        return [
            [
                'group' => 'Courses / LearnDash',
                'page'  => 'Courses',
                'items' => [
                    [
                        'slug'        => 'cert_expiry',
                        'name'        => 'Certificate expiry shortcode',
                        'description' => 'Provides [cert_expire] for LearnDash certificate dates.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'assignment_uploads',
                        'name'        => 'Assignment uploads on profile',
                        'description' => "Lists a user's LearnDash assignment uploads on their admin profile.",
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'level4_banner',
                        'name'        => 'Level 4 status banner',
                        'description' => "Portal banner for users enrolled in the Level 4 course who haven't completed it.",
                        'default'     => '1',
                        'lock'        => false,
                    ],
                ],
            ],
            [
                'group' => 'User Profile & Admin',
                'page'  => 'User Profile & Admin',
                'items' => [
                    [
                        'slug'        => 'acf_profile_form',
                        'name'        => 'Front-end profile form',
                        'description' => '[my_acf_user_form] lets users edit their ACF profile fields on the front end.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'user_list_css',
                        'name'        => 'Users list styling',
                        'description' => 'Custom styling and cleanup for the admin Users list screen.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'acf_user_columns',
                        'name'        => 'ACF columns on Users list',
                        'description' => 'Adds Federation and Latest Course columns to the admin Users list.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'hide_profile_fields',
                        'name'        => 'Hide unused profile elements',
                        'description' => 'Hides default profile fields and bulk actions on the profile and Users screens.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'role_to_level',
                        'name'        => 'Relabel Role as Level',
                        'description' => "Shows 'Level' instead of 'Role' in the admin user interface.",
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'role_totals',
                        'name'        => 'Per-role user totals',
                        'description' => 'Shows the number of users in each role on the Users list.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                ],
            ],
            [
                'group' => 'Frontend',
                'page'  => 'Frontend',
                'items' => [
                    [
                        'slug'        => 'banners',
                        'name'        => 'Banners',
                        'description' => 'Role-targeted promotional banners managed from the Banners screen.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'author_redirect',
                        'name'        => 'Redirect author pages',
                        'description' => '301-redirects author archive pages to the home page.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'hide_weglot_admin',
                        'name'        => 'Hide Weglot in admin',
                        'description' => 'Hides the Weglot language switcher in the WordPress admin.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'country_tiers',
                        'name'        => 'Country tier body classes',
                        'description' => 'Adds tier-1/2/3 body classes based on the visitor\'s country.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'hide_category',
                        'name'        => "Hide 'Category:' prefix",
                        'description' => "Removes the 'Category:' prefix from category archive titles.",
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'login_redirects',
                        'name'        => 'Portal login redirects',
                        'description' => 'Redirects users between the SureCart and SureDash portal pages.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'level3_banner',
                        'name'        => 'Level 3 status banner',
                        'description' => '[acf_show_user] banner shown to users who have not passed Level 3.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'register_link',
                        'name'        => 'Dynamic register link',
                        'description' => '[wso_register_link] PSA SSO registration link shown to logged-out users.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'dashboard_button',
                        'name'        => 'Dashboard button',
                        'description' => '[wso_dashboard_button] portal link shown to logged-in users.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'incomplete_redirect',
                        'name'        => 'Redirect incomplete profiles',
                        'description' => 'Forces users with incomplete profiles to complete them before continuing.',
                        'default'     => '0',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'sso_button_text',
                        'name'        => 'PSA button text',
                        'description' => "Removes 'SSO' from the PSA login button text.",
                        'default'     => '1',
                        'lock'        => false,
                    ],
                ],
            ],
            [
                'group' => 'Reporting',
                'page'  => 'Reporting',
                'items' => [
                    [
                        'slug'        => 'report_user_export',
                        'name'        => 'User report export',
                        'description' => 'CSV export of user course reporting.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'report_continent_export',
                        'name'        => 'Continent report export',
                        'description' => "CSV export of a region/continent's course reporting.",
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'report_buttons',
                        'name'        => 'Reporting dashboard buttons',
                        'description' => 'Dashboard buttons that trigger the reporting CSV exports.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'report_tournament_export',
                        'name'        => 'Tournament report export',
                        'description' => 'CSV export of tournament reporting.',
                        'default'     => '0',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'report_admin_user_export',
                        'name'        => 'Admin user export',
                        'description' => 'Fixed-column CSV of every user\'s course completions. Administrators only.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                    [
                        'slug'        => 'report_course_completion',
                        'name'        => 'Course completion report',
                        'description' => 'CSV report of every user\'s LearnDash course completions, statuses and expiry.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                ],
            ],
            [
                'group' => 'API',
                'page'  => 'API',
                'items' => [
                    [
                        'slug'        => 'federation_api',
                        'name'        => 'Federation user API',
                        'description' => 'REST endpoint returning user data by NGB/PSA id, for federation use.',
                        'default'     => '0',
                        'lock'        => false,
                    ],
                ],
            ],
            [
                'group' => 'Email',
                'page'  => 'Email',
                'items' => [
                    [
                        'slug'        => 'disable_password_emails',
                        'name'        => 'Suppress password emails',
                        'description' => 'Stops password-change and email-change notification emails.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
                ],
            ],
            [
                'group' => 'Always on',
                'page'  => 'Structural',
                'items' => [
                    [
                        'slug'        => 'customer_role',
                        'name'        => 'SureCart customer role',
                        'description' => 'Keeps the sc_customer role on every user.',
                        'default'     => '1',
                        'lock'        => true,
                    ],
                    [
                        'slug'        => 'staff_ordering',
                        'name'        => 'Staff drag ordering & display order',
                        'description' => 'Drag-and-drop staff ordering and front-end order.',
                        'default'     => '1',
                        'lock'        => true,
                    ],
                    [
                        'slug'        => 'level_4_guard',
                        'name'        => 'Level 4/5 upgrade guard',
                        'description' => 'Blocks unapproved Level 4/5 upgrades.',
                        'default'     => '1',
                        'lock'        => true,
                    ],
                    [
                        'slug'        => 'user_database',
                        'name'        => 'User Database',
                        'description' => 'Standalone user intelligence table and CSV export.',
                        'default'     => '1',
                        'lock'        => true,
                    ],
                    [
                        'slug'        => 'datatalks_history',
                        'name'        => 'Signed API history',
                        'description' => 'AWS SigV4 signed DataTalks pushes with rolling history.',
                        'default'     => '1',
                        'lock'        => true,
                    ],
                ],
            ],
        ];
    }

    /**
     * Returns true if the feature identified by $slug is currently enabled.
     *
     * Locked features always return true.  For toggleable features the stored
     * option wins; when no option is stored, the definition default is used.
     *
     * @param string $slug Feature slug as declared in definitions().
     * @return bool
     */
    public static function enabled(string $slug): bool
    {
        foreach (self::definitions() as $group) {
            foreach ($group['items'] as $item) {
                if ($item['slug'] !== $slug) {
                    continue;
                }
                if (!empty($item['lock'])) {
                    return true;
                }
                $stored = get_option(self::OPTION, []);
                $stored = is_array($stored) ? $stored : [];
                if (array_key_exists($slug, $stored)) {
                    return $stored[$slug] === '1';
                }
                return $item['default'] === '1';
            }
        }
        return false;
    }

    /**
     * Returns a slug => bool map for every non-locked feature.
     *
     * @return array<string, bool>
     */
    public static function states(): array
    {
        $states = [];
        foreach (self::definitions() as $group) {
            foreach ($group['items'] as $item) {
                if (empty($item['lock'])) {
                    $states[$item['slug']] = self::enabled($item['slug']);
                }
            }
        }
        return $states;
    }

    /**
     * Sanitize callback for register_setting().
     *
     * Coerces every non-locked slug to '1' or '0'.  Locked slugs are omitted
     * from the stored value — they are never read from the option.
     *
     * @param mixed $input Raw POST data from the settings form.
     * @return array<string, '1'|'0'>
     */
    public static function sanitize($input): array
    {
        $input = is_array($input) ? $input : [];
        $clean = [];
        foreach (self::definitions() as $group) {
            foreach ($group['items'] as $item) {
                if (!empty($item['lock'])) {
                    continue;
                }
                $clean[$item['slug']] = !empty($input[$item['slug']]) ? '1' : '0';
            }
        }
        return $clean;
    }
}
