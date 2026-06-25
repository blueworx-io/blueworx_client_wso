<?php
/**
 * BlueWorx Frontend display tweaks.
 *
 * Ports WSO snippets 27 (author_redirect), 48 (hide_category),
 * 30 (hide_weglot_admin), and 31 (country_tiers). Each feature is
 * independently gated by BlueWorx_Feature_Registry::enabled().
 *
 * @package BlueWorx_Client_WSO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_Frontend
{
    use BlueWorx_Acf_Reader;

    /**
     * Tier-1 country slugs (verbatim from WSO snippet 31).
     *
     * NOTE: 'isle of man' uses spaces in the original snippet list; the input
     * country is normalised to hyphens before comparison, so 'isle of man' will
     * not match 'isle-of-man' — this quirk is preserved verbatim from the source.
     *
     * @var list<string>
     */
    private const TIER_1_COUNTRIES = ['australia', 'austria', 'belgium', 'canada', 'china', 'chinese-taipei', 'denmark', 'england', 'finland', 'france', 'germany', 'gibraltar', 'guernsey', 'hong-kong', 'iceland', 'ireland', 'isle of man', 'italy', 'japan', 'jersey', 'south-korea', 'kuwait', 'liechtenstein', 'luxembourg', 'macau', 'malta', 'monaco', 'netherlands', 'new-zealand', 'norway', 'poland', 'portugal', 'qatar', 'scotland', 'singapore', 'spain', 'sweden', 'switzerland', 'usa', 'wales'];

    /**
     * Tier-2 country slugs (verbatim from WSO snippet 31).
     *
     * @var list<string>
     */
    private const TIER_2_COUNTRIES = ['argentina', 'armenia', 'bahamas', 'bahrain', 'barbados', 'belarus', 'bermuda', 'bolivia', 'brazil', 'british-virgin-islands', 'bulgaria', 'cayman-islands', 'chile', 'colombia', 'costa-rica', 'croatia', 'cyprus', 'czech-republic', 'dominica', 'dominican-republic', 'ecuador', 'egypt', 'el-salvador', 'estonia', 'georgia', 'greece', 'guatemala', 'guyana', 'hungary', 'india', 'indonesia', 'israel', 'jamaica', 'latvia', 'lithuania', 'malaysia', 'mexico', 'namibia', 'new-caledonia', 'oman', 'pakistan', 'panama', 'paraguay', 'peru', 'romania', 'russia', 'saint-lucia', 'saint-vincent-and-the-grenadines', 'saudi-arabia', 'serbia', 'seychelles', 'slovakia', 'slovenia', 'south-africa', 'sri-lanka', 'tahiti', 'thailand', 'trinidad-and-tobago', 'turkey', 'ukraine', 'uruguay'];

    /**
     * Tier-3 country slugs (verbatim from WSO snippet 31).
     *
     * @var list<string>
     */
    private const TIER_3_COUNTRIES = ['afghanistan', 'algeria', 'antigua-and-barbuda', 'aruba', 'azerbaijan', 'bangladesh', 'botswana', 'brunei-darussalam', 'cambodia', 'cook-islands', 'democratic-republic-of-congo', 'fiji', 'ghana', 'haiti', 'honduras', 'iran', 'iraq', 'jordan', 'kazakhstan', 'kenya', 'lebanon', 'lesotho', 'libya', 'north-macedonia', 'madagascar', 'malawi', 'mauritius', 'mongolia', 'montenegro', 'morocco', 'myanmar', 'nepal', 'nigeria', 'norfolk-island', 'palestine', 'papua-new-guinea', 'philippines', 'samoa', 'sierra-leone', 'solomon-islands', 'somalia', 'sudan', 'swaziland', 'tanzania', 'tonga', 'uganda', 'vanuatu', 'venezuela', 'vietnam', 'zambia', 'zimbabwe'];

    public function __construct(bool $test_mode = false)
    {
        if ($test_mode) {
            return;
        }

        if (BlueWorx_Feature_Registry::enabled('author_redirect')) {
            add_action('template_redirect', [$this, 'author_redirect']);
        }

        if (BlueWorx_Feature_Registry::enabled('hide_category')) {
            add_filter('get_the_archive_title', [$this, 'hide_category']);
        }

        if (BlueWorx_Feature_Registry::enabled('hide_weglot_admin')) {
            add_action('admin_enqueue_scripts', [$this, 'enqueue_hide_weglot_admin']);
        }

        if (BlueWorx_Feature_Registry::enabled('country_tiers')) {
            add_filter('body_class', [$this, 'add_country_tier_body_class']);
        }

        if (BlueWorx_Feature_Registry::enabled('login_redirects')) {
            add_action('template_redirect', [$this, 'handle_login_redirects']);
        }
    }

    /**
     * 301-redirect author archive pages to the home page.
     *
     * Ported from WSO snippet 27. Hardening over original: uses
     * wp_safe_redirect() instead of wp_redirect() for security.
     */
    public function author_redirect(): void
    {
        if (is_author()) {
            wp_safe_redirect(home_url(), 301);
            exit;
        }
    }

    /**
     * Remove the "Category:" prefix from category archive titles.
     *
     * Ported from WSO snippet 48. Behaviour preserved: on category archives
     * the title is replaced with the bare category name via single_cat_title().
     *
     * @param string $title The current archive title.
     * @return string
     */
    public function hide_category(string $title): string
    {
        if (is_category()) {
            $title = single_cat_title('', false);
        }
        return $title;
    }

    /**
     * Enqueue a small stylesheet that hides the Weglot switcher in the admin.
     *
     * Ported from WSO snippet 30. Plugin-Check-clean: uses wp_enqueue_style()
     * instead of echoing a <style> tag in admin_head. The is_admin() guard from
     * the original is dropped — admin_enqueue_scripts only fires in the admin.
     * Selector is verbatim from the original: #weglot-switcher-1.
     */
    public function enqueue_hide_weglot_admin(): void
    {
        wp_enqueue_style(
            'blueworx-hide-weglot',
            BLUEWORX_CLIENT_WSO_URL . 'assets/hide-weglot-admin.css',
            [],
            BLUEWORX_CLIENT_WSO_VERSION
        );
    }

    /**
     * Append a tier-1/2/3 body class based on the visitor's country.
     *
     * Ported from WSO snippet 31. The wp_head console.log debug block from the
     * original has been intentionally removed.
     *
     * SECURITY NOTE: HTTP_X_FORWARDED_COUNTRY is set by a trusted reverse proxy
     * on this site, but the header is client-spoofable in environments without
     * such a proxy and MUST NOT be used for any security or access-control
     * decision — use it for cosmetic/display purposes only.
     *
     * @param array $classes Existing body classes.
     * @return array
     */
    public function add_country_tier_body_class(array $classes): array
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
        $raw     = isset($_SERVER['HTTP_X_FORWARDED_COUNTRY'])
            ? sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_COUNTRY']))
            : '';
        $classes[] = $this->resolve_tier($raw);
        return $classes;
    }

    /**
     * Redirect logged-in users from portal-login and customer-dashboard pages.
     *
     * Ported from WSO snippet 52. Debug console.log blocks from the original
     * have been intentionally removed — they leaked the current user's roles to
     * the browser. Redirect logic and targets are preserved exactly:
     *
     *   /portal-login/        → /customer-dashboard/ (always, regardless of auth)
     *   /customer-dashboard/  → /portal/             (logged-in users only)
     *
     * URI is normalised (query-string stripped, unslashed) before comparison so
     * that ?query params do not prevent matching.
     */
    public function handle_login_redirects(): void
    {
        $uri = strtok(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), '?'); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated

        if ($uri === BlueWorx_Config::PORTAL_LOGIN_PATH) {
            wp_safe_redirect(BlueWorx_Config::CUSTOMER_DASHBOARD_URL);
            exit;
        }

        if (is_user_logged_in()) {
            if ($uri === BlueWorx_Config::CUSTOMER_DASHBOARD_PATH) {
                wp_safe_redirect(BlueWorx_Config::PORTAL_URL);
                exit;
            }
        }
    }

    /**
     * Resolve a country string to its tier slug.
     *
     * Pure method (no WP calls) — safe to unit-test outside WordPress.
     * Normalises the input by lowercasing and replacing spaces with hyphens
     * (matching the original snippet's str_replace behaviour), then checks
     * membership in the constant lists. Defaults to 'tier-1' when the country
     * is absent, empty, or unknown.
     *
     * @param string $country Raw country value from the forwarded header.
     * @return string 'tier-1', 'tier-2', or 'tier-3'.
     */
    private function resolve_tier(string $country): string
    {
        $normalised = str_replace(' ', '-', strtolower($country));

        if (in_array($normalised, self::TIER_2_COUNTRIES, true)) {
            return 'tier-2';
        }

        if (in_array($normalised, self::TIER_3_COUNTRIES, true)) {
            return 'tier-3';
        }

        return 'tier-1';
    }
}
