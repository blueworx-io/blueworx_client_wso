<?php
/**
 * BlueWorx Frontend display tweaks.
 *
 * Ports WSO snippets 27 (author_redirect), 48 (hide_category),
 * 30 (hide_weglot_admin), 31 (country_tiers), 52 (login_redirects),
 * 53 (level3_banner), 59 (register_link), 61 (dashboard_button),
 * 62 (incomplete_redirect), and 63 (sso_button_text). Each feature is
 * independently gated by BlueWorx_Feature_Registry::enabled().
 *
 * @package BlueWorx_Client_WSO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BlueWorx_Frontend {

	use BlueWorx_Acf_Reader;

	/**
	 * ACF field names that must all be non-empty for a profile to be considered
	 * complete. Verbatim set from WSO snippet 62.
	 *
	 * @var list<string>
	 */
	private const REQUIRED_PROFILE_FIELDS = array(
		'federation',
		'country',
		'date_of_birth',
		'gender',
	);

	/**
	 * Role slug required to see the Level-3 status banner (verbatim from WSO snippet 53).
	 *
	 * @var string
	 */
	private const LEVEL3_ROLE = 'wso_level_3';

	/**
	 * ACF sentinel value indicating the user has passed Level 3 (verbatim from WSO snippet 53).
	 * Comparison is case-sensitive — 'Passed' will NOT match 'passed'.
	 *
	 * @var string
	 */
	private const LEVEL3_PASSED_SENTINEL = 'Passed';

	/**
	 * Tier-1 country slugs (verbatim from WSO snippet 31).
	 *
	 * NOTE: 'isle of man' uses spaces in the original snippet list; the input
	 * country is normalised to hyphens before comparison, so 'isle of man' will
	 * not match 'isle-of-man' — this quirk is preserved verbatim from the source.
	 *
	 * @var list<string>
	 */
	private const TIER_1_COUNTRIES = array( 'australia', 'austria', 'belgium', 'canada', 'china', 'chinese-taipei', 'denmark', 'england', 'finland', 'france', 'germany', 'gibraltar', 'guernsey', 'hong-kong', 'iceland', 'ireland', 'isle of man', 'italy', 'japan', 'jersey', 'south-korea', 'kuwait', 'liechtenstein', 'luxembourg', 'macau', 'malta', 'monaco', 'netherlands', 'new-zealand', 'norway', 'poland', 'portugal', 'qatar', 'scotland', 'singapore', 'spain', 'sweden', 'switzerland', 'usa', 'wales' );

	/**
	 * Tier-2 country slugs (verbatim from WSO snippet 31).
	 *
	 * @var list<string>
	 */
	private const TIER_2_COUNTRIES = array( 'argentina', 'armenia', 'bahamas', 'bahrain', 'barbados', 'belarus', 'bermuda', 'bolivia', 'brazil', 'british-virgin-islands', 'bulgaria', 'cayman-islands', 'chile', 'colombia', 'costa-rica', 'croatia', 'cyprus', 'czech-republic', 'dominica', 'dominican-republic', 'ecuador', 'egypt', 'el-salvador', 'estonia', 'georgia', 'greece', 'guatemala', 'guyana', 'hungary', 'india', 'indonesia', 'israel', 'jamaica', 'latvia', 'lithuania', 'malaysia', 'mexico', 'namibia', 'new-caledonia', 'oman', 'pakistan', 'panama', 'paraguay', 'peru', 'romania', 'russia', 'saint-lucia', 'saint-vincent-and-the-grenadines', 'saudi-arabia', 'serbia', 'seychelles', 'slovakia', 'slovenia', 'south-africa', 'sri-lanka', 'tahiti', 'thailand', 'trinidad-and-tobago', 'turkey', 'ukraine', 'uruguay' );

	/**
	 * Tier-3 country slugs (verbatim from WSO snippet 31).
	 *
	 * @var list<string>
	 */
	private const TIER_3_COUNTRIES = array( 'afghanistan', 'algeria', 'antigua-and-barbuda', 'aruba', 'azerbaijan', 'bangladesh', 'botswana', 'brunei-darussalam', 'cambodia', 'cook-islands', 'democratic-republic-of-congo', 'fiji', 'ghana', 'haiti', 'honduras', 'iran', 'iraq', 'jordan', 'kazakhstan', 'kenya', 'lebanon', 'lesotho', 'libya', 'north-macedonia', 'madagascar', 'malawi', 'mauritius', 'mongolia', 'montenegro', 'morocco', 'myanmar', 'nepal', 'nigeria', 'norfolk-island', 'palestine', 'papua-new-guinea', 'philippines', 'samoa', 'sierra-leone', 'solomon-islands', 'somalia', 'sudan', 'swaziland', 'tanzania', 'tonga', 'uganda', 'vanuatu', 'venezuela', 'vietnam', 'zambia', 'zimbabwe' );

	public function __construct( bool $test_mode = false ) {
		if ( $test_mode ) {
			return;
		}

		if ( BlueWorx_Feature_Registry::enabled( 'author_redirect' ) ) {
			add_action( 'template_redirect', array( $this, 'author_redirect' ) );
		}

		if ( BlueWorx_Feature_Registry::enabled( 'hide_category' ) ) {
			add_filter( 'get_the_archive_title', array( $this, 'hide_category' ) );
		}

		if ( BlueWorx_Feature_Registry::enabled( 'hide_weglot_admin' ) ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_hide_weglot_admin' ) );
		}

		if ( BlueWorx_Feature_Registry::enabled( 'country_tiers' ) ) {
			add_filter( 'body_class', array( $this, 'add_country_tier_body_class' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_country_tier' ) );
			add_action( 'wp_ajax_blueworx_country_tier', array( $this, 'ajax_country_tier' ) );
			add_action( 'wp_ajax_nopriv_blueworx_country_tier', array( $this, 'ajax_country_tier' ) );
		}

		if ( BlueWorx_Feature_Registry::enabled( 'login_redirects' ) ) {
			add_action( 'template_redirect', array( $this, 'handle_login_redirects' ) );
		}

		if ( BlueWorx_Feature_Registry::enabled( 'level3_banner' ) ) {
			add_shortcode( 'acf_show_user', array( $this, 'render_level3_banner' ) );
		}

		if ( BlueWorx_Feature_Registry::enabled( 'register_link' ) ) {
			add_shortcode( 'wso_register_link', array( $this, 'render_register_link' ) );
		}

		if ( BlueWorx_Feature_Registry::enabled( 'dashboard_button' ) ) {
			add_shortcode( 'wso_dashboard_button', array( $this, 'render_dashboard_button' ) );
		}

		if ( BlueWorx_Feature_Registry::enabled( 'incomplete_redirect' ) ) {
			add_action( 'template_redirect', array( $this, 'redirect_incomplete_profiles' ) );
			add_shortcode( 'profile_completion_banner', array( $this, 'render_profile_completion_banner' ) );
		}

		if ( BlueWorx_Feature_Registry::enabled( 'sso_button_text' ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_sso_button_text' ) );
		}
	}

	/**
	 * 301-redirect author archive pages to the home page.
	 *
	 * Ported from WSO snippet 27. Hardening over original: uses
	 * wp_safe_redirect() instead of wp_redirect() for security.
	 */
	public function author_redirect(): void {
		if ( is_author() ) {
			wp_safe_redirect( home_url(), 301 );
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
	public function hide_category( string $title ): string {
		if ( is_category() ) {
			$title = single_cat_title( '', false );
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
	public function enqueue_hide_weglot_admin(): void {
		wp_enqueue_style(
			'blueworx-hide-weglot',
			BLUEWORX_CLIENT_WSO_URL . 'assets/hide-weglot-admin.css',
			array(),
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
	public function add_country_tier_body_class( array $classes ): array {
		$classes[] = self::get_visitor_tier();
		return $classes;
	}

	/**
	 * The visitor's price tier, from the country the server puts on each request.
	 *
	 * @return string 'tier-1', 'tier-2', or 'tier-3'.
	 */
	public static function get_visitor_tier(): string {
		$raw = isset( $_SERVER['HTTP_X_FORWARDED_COUNTRY'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_COUNTRY'] ) )
			: '';

		return self::resolve_tier( $raw );
	}

	/**
	 * The server keeps one copy of a page for every visitor, so the tier class on it can be the one of whoever
	 * opened it first. On a page with country prices this script asks for the visitor's own tier and corrects it.
	 */
	public function enqueue_country_tier(): void {
		// Without the script nothing can tell whose price a stored page holds, so a checkout link stays out of reach.
		wp_register_style( 'blueworx-country-tier', false, array(), BLUEWORX_CLIENT_WSO_VERSION );
		wp_enqueue_style( 'blueworx-country-tier' );
		wp_add_inline_style( 'blueworx-country-tier', 'body:not(.wso-tier-known) :is(#tier-1-content, #tier-2-content, #tier-3-content) a[href*="price_id"] { visibility: hidden; }' );

		// Printed in the head, not fetched: it must be listening before a price can be pressed.
		wp_register_script( 'blueworx-country-tier', false, array(), BLUEWORX_CLIENT_WSO_VERSION, false );
		wp_enqueue_script( 'blueworx-country-tier' );
		wp_add_inline_script(
			'blueworx-country-tier',
			'window.blueworxCountryTier = ' . wp_json_encode( array( 'url' => admin_url( 'admin-ajax.php?action=blueworx_country_tier' ) ) ) . ';'
				. (string) file_get_contents( dirname( __DIR__ ) . '/assets/country-tier.js' ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of this plugin, not an address.
		);
	}

	public function ajax_country_tier(): void {
		nocache_headers();
		wp_send_json_success( array( 'tier' => self::get_visitor_tier() ) );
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
	public function handle_login_redirects(): void {
		$uri = strtok( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), '?' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated

		if ( $uri === BlueWorx_Config::PORTAL_LOGIN_PATH ) {
			wp_safe_redirect( BlueWorx_Config::CUSTOMER_DASHBOARD_URL );
			exit;
		}

		if ( is_user_logged_in() ) {
			if ( $uri === BlueWorx_Config::CUSTOMER_DASHBOARD_PATH ) {
				wp_safe_redirect( BlueWorx_Config::PORTAL_URL );
				exit;
			}
		}
	}

	/**
	 * Shortcode handler: [acf_show_user field="..."]…[/acf_show_user]
	 *
	 * Ported from WSO snippet 53. Shows the wrapped $content only when all three
	 * conditions hold:
	 *   1. The visitor is logged in.
	 *   2. The user has the role defined by self::LEVEL3_ROLE ('wso_level_3').
	 *   3. The ACF field value does NOT equal the sentinel self::LEVEL3_PASSED_SENTINEL
	 *      ('Passed', case-sensitive).
	 *
	 * Fix over original: ACF is read via $this->acf_user_value() (the
	 * BlueWorx_Acf_Reader trait), which guards the get_field() call with
	 * function_exists() and falls back to get_user_meta() — eliminating the
	 * fatal-when-ACF-inactive defect in the original snippet.
	 *
	 * The 'field' shortcode attribute is sanitised with sanitize_key() before use.
	 *
	 * @param array       $atts    Shortcode attributes.
	 * @param string|null $content Enclosed content.
	 * @return string
	 */
	public function render_level3_banner( array $atts, ?string $content = null ): string {
		$atts = shortcode_atts(
			array( 'field' => '' ),
			$atts,
			'acf_show_user'
		);

		$field = sanitize_key( $atts['field'] );
		if ( empty( $field ) ) {
			return '';
		}

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return ''; // not logged in
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return '';
		}

		// Require role self::LEVEL3_ROLE ('wso_level_3') — verbatim from snippet 53.
		if ( ! in_array( self::LEVEL3_ROLE, (array) $user->roles, true ) ) {
			return '';
		}

		// Read ACF field via guarded trait method (fix: no fatal when ACF is inactive).
		$value = $this->acf_user_value( $user_id, $field );

		// Show content only if NOT self::LEVEL3_PASSED_SENTINEL ('Passed') — case-sensitive, verbatim from snippet 53.
		if ( $value !== self::LEVEL3_PASSED_SENTINEL ) {
			return do_shortcode( (string) $content );
		}

		return '';
	}

	/**
	 * Shortcode handler: [wso_register_link]
	 *
	 * Ported from WSO snippet 59. Shows a PSA OAuth registration link to
	 * logged-out visitors only; returns '' for logged-in users.
	 *
	 * The OAuth URL is built from BlueWorx_Config constants:
	 *   - PSA_OAUTH_BASE      → base URL
	 *   - PSA_OAUTH_CLIENT_ID → client_id param
	 *   - REGISTER_SUCCESS_URL → redirect_uri param
	 * Query parameters (verbatim from snippet 59):
	 *   client_id, redirect_uri, response_type=code, prompt=signup
	 *
	 * @return string
	 */
	public function render_register_link(): string {
		if ( is_user_logged_in() ) {
			return '';
		}

		$url = add_query_arg(
			array(
				'client_id'     => BlueWorx_Config::PSA_OAUTH_CLIENT_ID,
				'redirect_uri'  => BlueWorx_Config::REGISTER_SUCCESS_URL,
				'response_type' => 'code',
				'prompt'        => 'signup',
			),
			BlueWorx_Config::PSA_OAUTH_BASE
		);

		return '<a href="' . esc_url( $url ) . '">Register</a>';
	}

	/**
	 * Shortcode handler: [wso_dashboard_button]
	 *
	 * Ported from WSO snippet 61. Shows a styled dashboard button to
	 * logged-in users only; returns '' for logged-out visitors.
	 *
	 * Link target: BlueWorx_Config::PORTAL_URL
	 * Markup/classes preserved verbatim from snippet 61:
	 *   uicore-cta-wrapper, uicore-btn uicore-inverted, elementor-button-text
	 *
	 * @return string
	 */
	public function render_dashboard_button(): string {
		if ( ! is_user_logged_in() ) {
			return '';
		}

		return '
    <div class="uicore-cta-wrapper">
        <a href="' . esc_url( BlueWorx_Config::PORTAL_URL ) . '" target="_self" class="uicore-btn uicore-inverted">
            <span class="elementor-button-text">
                Dashboard
            </span>
        </a>
    </div>';
	}

	/**
	 * Check whether the given user has completed all required ACF profile fields.
	 *
	 * Memoised per request, keyed by user ID. An empty string from the guarded
	 * trait method (acf_user_value) is treated as incomplete, matching the
	 * original snippet's empty() check.
	 *
	 * Ported from WSO snippet 62 (wso_user_profile_is_complete). Fix over
	 * original: ACF read via guarded trait instead of bare get_field().
	 *
	 * @param int $user_id WordPress user ID.
	 * @return bool True when all required fields are non-empty.
	 */
	private function is_profile_complete( int $user_id ): bool {
		static $cache = array();

		if ( isset( $cache[ $user_id ] ) ) {
			return $cache[ $user_id ];
		}

		if ( ! $user_id ) {
			$cache[ $user_id ] = true;

			return true;
		}

		foreach ( self::REQUIRED_PROFILE_FIELDS as $field_name ) {
			$value = $this->acf_user_value( $user_id, $field_name );
			if ( empty( $value ) ) {
				$cache[ $user_id ] = false;

				return false;
			}
		}

		$cache[ $user_id ] = true;

		return true;
	}

	/**
	 * Redirect logged-in users to the referee-profile page until all required
	 * ACF fields are completed.
	 *
	 * Ported from WSO snippet 62 (wso_force_profile_completion_redirect).
	 * Hardening over original:
	 *   - Admin bypass uses current_user_can('manage_options') instead of
	 *     current_user_can('administrator') (capability, not role name).
	 *   - DOING_AJAX check replaced with wp_doing_ajax() (modern WP API).
	 *   - $_SERVER['REQUEST_URI'] is wp_unslash'd before use.
	 *   - Redirect target is BlueWorx_Config::REFEREE_PROFILE_URL (constant).
	 *   - ACF read via guarded trait (is_profile_complete helper).
	 * Skip conditions preserved: admin, AJAX, REST, logged-out, manage_options.
	 * Page exemption preserved: no redirect when already on the referee-profile page.
	 */
	public function redirect_incomplete_profiles(): void {
		if ( is_admin() ) {
			return;
		}

		if ( wp_doing_ajax() ) {
			return;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		if ( ! is_user_logged_in() ) {
			return;
		}

		$user_id = get_current_user_id();

		if ( current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( $this->is_profile_complete( $user_id ) ) {
			return;
		}

		// Allow access to the required profile page itself (verbatim exemption from snippet 62).
		$required_page_path = wp_parse_url( BlueWorx_Config::REFEREE_PROFILE_URL, PHP_URL_PATH );
		$current_page_path  = strtok( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), '?' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		if ( $current_page_path === $required_page_path ) {
			return;
		}

		wp_safe_redirect( BlueWorx_Config::REFEREE_PROFILE_URL );
		exit;
	}

	/**
	 * Shortcode handler: [profile_completion_banner]
	 *
	 * Ported from WSO snippet 62 (wso_profile_completion_banner_shortcode).
	 * Renders a yellow warning banner when the current user is logged in but
	 * has not completed all required profile fields. Returns '' otherwise.
	 *
	 * Markup and inline styles are preserved verbatim from snippet 62.
	 * No dynamic user data is interpolated into the output — the message text
	 * is a static translated string via esc_html__().
	 *
	 * @return string
	 */
	public function render_profile_completion_banner(): string {
		if ( ! is_user_logged_in() ) {
			return '';
		}

		$user_id = get_current_user_id();

		if ( $this->is_profile_complete( $user_id ) ) {
			return '';
		}

		return '
        <div style="
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeeba;
            padding: 15px 20px;
            margin-bottom: 20px;
            border-radius: 6px;
            font-size: 16px;
            line-height: 1.5;
        ">
            <strong>' . esc_html__( 'Profile incomplete:', 'blueworx-client-wso' ) . '</strong> ' . esc_html__( 'Please complete your federation, country, date of birth, and gender before continuing.', 'blueworx-client-wso' ) . '
        </div>
    ';
	}

	/**
	 * Enqueue the SSO button text script in the front-end <head>.
	 *
	 * Ported from WSO snippet 63. Plugin-Check-clean: uses wp_enqueue_script()
	 * with wp_add_inline_script() instead of echoing a raw <script> tag.
	 * Loaded in the <head> (in_footer = false) to match the original
	 * site-head-js scope. The CSS selector is passed via window.blueworxSso
	 * so the JS file avoids hardcoding it. Console logging from the original
	 * has been intentionally removed. The MutationObserver disconnects on
	 * first successful replacement and is also guarded by a 10-second safety
	 * timeout so it never observes the document indefinitely.
	 */
	public function enqueue_sso_button_text(): void {
		if ( is_admin() ) {
			return;
		}

		wp_register_script(
			'blueworx-sso-button-text',
			BLUEWORX_CLIENT_WSO_URL . 'assets/sso-button-text.js',
			array(),
			BLUEWORX_CLIENT_WSO_VERSION,
			false // load in <head>, matching the original site-head-js scope
		);

		wp_add_inline_script(
			'blueworx-sso-button-text',
			'window.blueworxSso = ' . wp_json_encode( array( 'selector' => BlueWorx_Config::SSO_BUTTON_SELECTOR ) ) . ';',
			'before'
		);

		wp_enqueue_script( 'blueworx-sso-button-text' );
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
	private static function resolve_tier( string $country ): string {
		$normalised = str_replace( ' ', '-', strtolower( $country ) );

		if ( in_array( $normalised, self::TIER_2_COUNTRIES, true ) ) {
			return 'tier-2';
		}

		if ( in_array( $normalised, self::TIER_3_COUNTRIES, true ) ) {
			return 'tier-3';
		}

		return 'tier-1';
	}
}
