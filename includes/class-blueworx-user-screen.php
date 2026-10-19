<?php
/**
 * BlueWorx User Screen — front-end user profile and dashboard features.
 *
 * Ports WSO snippets relating to the front-end user experience.
 * Each feature is gated by BlueWorx_Feature_Registry::enabled().
 *
 * Phase 2 tasks ported so far:
 *   2.1 — snippet 09: [my_acf_user_form] shortcode (acf_profile_form).
 *
 * @package BlueWorx_Client_WSO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BlueWorx_User_Screen {

	use BlueWorx_Acf_Reader;
	use BlueWorx_User_Counts;

	/** User field that unlocks Level 4 subscriptions — admin-set only. */
	private const LEVEL_4_APPROVED_FIELD = 'level_4_approved';

	public function __construct( bool $test_mode = false ) {
		if ( $test_mode ) {
			return;
		}

		// Level 4 Approved unlocks Level 4 subscriptions, so only admins may
		// see or change it, and only in wp-admin. Not behind a feature toggle: switching the
		// front-end form off must not reopen it on the wp-admin profile screen.
		add_filter( 'acf/prepare_field/name=' . self::LEVEL_4_APPROVED_FIELD, array( $this, 'hide_level_4_field_from_non_admins' ) );
		add_filter( 'acf/update_value/name=' . self::LEVEL_4_APPROVED_FIELD, array( $this, 'lock_level_4_for_non_admins' ), 99, 3 );

		// Task 2.1 — snippet 09: front-end ACF user profile form.
		if ( BlueWorx_Feature_Registry::enabled( 'acf_profile_form' ) ) {
			add_action( 'template_redirect', array( $this, 'maybe_load_acf_form_head' ) );
			add_shortcode( 'my_acf_user_form', array( $this, 'render_acf_user_form' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'register_acf_profile_form_script' ) );

			// Security hardening: the front-end form is rendered for the current
			// user, but ACF core resolves the save target itself. These two
			// filters ensure a non-privileged submitter can never (a) write
			// another user's profile, nor (b) change the country field that the
			// region-scoped report export authorises against. Run at a late
			// priority so this plugin has the final say over the target.
			add_filter( 'acf/pre_save_post', array( $this, 'clamp_acf_user_form_ownership' ), 99 );
			add_filter( 'acf/update_value/name=country', array( $this, 'lock_country_for_non_admins' ), 99, 3 );
		}

		// Task 2.2 — snippet 15: admin Users-list CSS.
		if ( BlueWorx_Feature_Registry::enabled( 'user_list_css' ) ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_user_list_css' ) );
		}

		// Task 2.3 — snippet 16: ACF columns on admin Users list.
		if ( BlueWorx_Feature_Registry::enabled( 'acf_user_columns' ) ) {
			add_filter( 'manage_users_columns', array( $this, 'add_acf_user_columns' ) );
			add_filter( 'manage_users_custom_column', array( $this, 'render_acf_user_column' ), 10, 3 );
		}

		// Task 2.4 — snippet 21: hide unused profile fields and role nav.
		if ( BlueWorx_Feature_Registry::enabled( 'hide_profile_fields' ) ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_profile_hide_css' ) );
		}

		// Task 2.5 — snippet 22: relabel "Role" as "Level" in admin.
		if ( BlueWorx_Feature_Registry::enabled( 'role_to_level' ) ) {
			add_filter( 'gettext', array( $this, 'relabel_role_as_level' ), 10, 3 );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_role_to_level_js' ) );
		}

		// Task 2.5 — snippet 29: per-role user totals on Users list.
		if ( BlueWorx_Feature_Registry::enabled( 'role_totals' ) ) {
			add_filter( 'views_users', array( $this, 'add_role_total_views' ) );
		}
	}

	// -------------------------------------------------------------------------
	// Task 2.1 — snippet 09: front-end ACF user profile form
	// -------------------------------------------------------------------------

	/**
	 * Post types whose layout is stored by a page builder rather than in
	 * post_content, so the [my_acf_user_form] shortcode cannot be detected
	 * there.
	 *
	 * 'portal' is the SureDash "Space" CPT that hosts the Referee Profile page
	 * (/portal/referee-profile/). Its post_content is an empty string — the
	 * layout lives in the builder — so a has_shortcode() check against
	 * post_content is always false for it.
	 *
	 * @var string[]
	 */
	private const FORM_BUILDER_POST_TYPES = array( 'portal' );

	/**
	 * Decide whether acf_form_head() should run for the current request.
	 *
	 * Kept pure and static so it can be unit-tested without WordPress.
	 *
	 * Two ways to qualify:
	 *   1. The queried post's content contains [my_acf_user_form] — the exact,
	 *      cheap case for classic pages and posts.
	 *   2. The queried post is a builder-driven type (see
	 *      FORM_BUILDER_POST_TYPES) whose post_content is not the source of
	 *      truth, so detection by content is impossible.
	 *
	 * Case 2 exists because relying on case 1 alone silently broke the live
	 * Referee Profile form: with acf_form_head() skipped, ACF enqueues none of
	 * its input assets, so the date_picker field rendered as a bare text input
	 * and the whole form was unstyled. (The form still saved — ACF handles
	 * submission on wp_loaded, independently of acf_form_head().)
	 *
	 * @param string $post_content Raw post_content of the queried object.
	 * @param string $post_type    Post type of the queried object ('' if none).
	 * @return bool
	 */
	public static function should_load_form_head( string $post_content, string $post_type ): bool {
		if ( $post_content !== '' && has_shortcode( $post_content, 'my_acf_user_form' ) ) {
			return true;
		}

		$builder_types = (array) apply_filters(
			'blueworx_acf_profile_form_builder_post_types',
			self::FORM_BUILDER_POST_TYPES
		);

		return in_array( $post_type, $builder_types, true );
	}

	/**
	 * Call acf_form_head() on front-end pages that can render the
	 * [my_acf_user_form] shortcode, for logged-in users only.
	 *
	 * Runs on template_redirect (not init) so get_queried_object_id() is
	 * already populated.
	 */
	public function maybe_load_acf_form_head(): void {
		if ( ! is_user_logged_in() || is_admin() ) {
			return;
		}

		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 ) {
			return;
		}

		$post_content = (string) get_post_field( 'post_content', $post_id );
		$post_type    = (string) get_post_type( $post_id );

		if ( ! self::should_load_form_head( $post_content, $post_type ) ) {
			return;
		}

		if ( function_exists( 'acf_form_head' ) ) {
			acf_form_head();
		}
	}

	/**
	 * Register the ACF profile form JS asset.
	 *
	 * The script is registered here but only enqueued inside render_acf_user_form()
	 * so it loads only on pages that actually render the shortcode.
	 */
	public function register_acf_profile_form_script(): void {
		wp_register_script(
			'blueworx-acf-profile-form',
			BLUEWORX_CLIENT_WSO_URL . 'assets/acf-profile-form.js',
			array(),
			BLUEWORX_CLIENT_WSO_VERSION,
			true // load in footer
		);
	}

	/**
	 * [my_acf_user_form field_group="<id>"] shortcode — ported from WSO snippet 09.
	 *
	 * Renders an ACF form scoped to the current user's profile. Returns '' for
	 * guests, empty/missing field_group, or when ACF is unavailable.
	 *
	 * Hardening over original:
	 * - acf_form() guarded with function_exists.
	 * - acf_form_head() scoped to pages with this shortcode via template_redirect.
	 * - Required-field alert JS enqueued via wp_enqueue_script (not echoed inline).
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string Rendered form HTML, or ''.
	 */
	public function render_acf_user_form( $atts ): string {
		if ( ! is_user_logged_in() ) {
			return '';
		}

		$a = shortcode_atts(
			array( 'field_group' => '' ),
			$atts
		);

		if ( empty( $a['field_group'] ) ) {
			return '';
		}

		if ( ! function_exists( 'acf_form' ) ) {
			return '';
		}

		$uid = get_current_user_id();

		wp_enqueue_script( 'blueworx-acf-profile-form' );

		ob_start();
		acf_form(
			array(
				'post_id'      => 'user_' . $uid,
				'field_groups' => array( (int) $a['field_group'] ),
				'return'       => add_query_arg( 'updated', 'true', get_permalink() ),
				'submit_value' => 'Update Profile',
			)
		);
		return (string) ob_get_clean();
	}

	/**
	 * acf/pre_save_post — force non-privileged front-end saves onto the
	 * submitter's own user object (IDOR clamp).
	 *
	 * render_acf_user_form() renders the form targeting 'user_<current id>',
	 * but ACF core resolves the save target on its own, and on older ACF
	 * versions that target derives from a tamperable hidden field. Without an
	 * edit_users capability check here, a logged-in user could in principle
	 * post a different 'user_<id>' and overwrite another member's profile.
	 *
	 * Only user-object targets are constrained — post, term, and option saves
	 * (which other ACF forms may legitimately use) pass through unchanged, and
	 * privileged users (edit_users) are never restricted.
	 *
	 * @param int|string $post_id ACF save target (e.g. 'user_42', a post ID, 'option').
	 * @return int|string The (possibly clamped) save target.
	 */
	public function clamp_acf_user_form_ownership( $post_id ) {
		if ( is_string( $post_id ) && strpos( $post_id, 'user_' ) === 0 ) {
			if ( ! current_user_can( 'edit_users' ) ) {
				return 'user_' . get_current_user_id();
			}
		}

		return $post_id;
	}

	/**
	 * acf/update_value/name=country — prevent non-privileged users from
	 * changing an already-established country via the front-end profile form.
	 *
	 * The region-scoped report export (BlueWorx_Reporting::export_region)
	 * authorises a user against the region derived from their 'country' field.
	 * If that field were freely self-editable, a user could pivot their export
	 * scope to any region by editing one profile value. This enforces
	 * set-once semantics for non-admins: an empty country may still be set
	 * (so first-time onboarding works), but an existing value is preserved.
	 * Privileged users (edit_users) — e.g. admins on the user-edit screen —
	 * are unaffected and can still correct a member's country.
	 *
	 * @param mixed      $value   Incoming submitted value.
	 * @param int|string $post_id ACF save target.
	 * @param array      $field   ACF field array (unused).
	 * @return mixed The value to store.
	 */
	public function lock_country_for_non_admins( $value, $post_id, $field ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- ACF passes the field array to every acf/update_value filter.
		if ( current_user_can( 'edit_users' ) ) {
			return $value;
		}

		if ( ! is_string( $post_id ) || strpos( $post_id, 'user_' ) !== 0 ) {
			return $value;
		}

		$uid      = (int) substr( $post_id, 5 );
		$existing = get_user_meta( $uid, 'country', true );

		if ( is_string( $existing ) && $existing !== '' ) {
			return $existing;
		}

		return $value;
	}

	/**
	 * acf/prepare_field — show the Level 4 Approved field only on wp-admin
	 * screens, and only to users who can edit other users. It never appears
	 * on the front-end profile form, whoever is viewing it.
	 *
	 * @param array|false $field ACF field array.
	 * @return array|false The field, or false to leave it out.
	 */
	public function hide_level_4_field_from_non_admins( $field ) {
		return is_admin() && current_user_can( 'edit_users' ) ? $field : false;
	}

	/**
	 * acf/update_value — keep the stored Level 4 Approved value when a
	 * non-admin submits one. Hiding the field is not enough on its own: the
	 * value can still be added to the form by hand.
	 *
	 * Returns the stored value rather than null, because ACF treats null as
	 * "delete the value".
	 *
	 * @param mixed      $value   Incoming submitted value.
	 * @param int|string $post_id ACF save target.
	 * @param array      $field   ACF field array (unused).
	 * @return mixed The value to store.
	 */
	public function lock_level_4_for_non_admins( $value, $post_id, $field ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- ACF passes the field array to every acf/update_value filter.
		if ( current_user_can( 'edit_users' ) ) {
			return $value;
		}

		if ( ! is_string( $post_id ) || strpos( $post_id, 'user_' ) !== 0 ) {
			return $value;
		}

		return get_user_meta( (int) substr( $post_id, 5 ), self::LEVEL_4_APPROVED_FIELD, true );
	}

	// -------------------------------------------------------------------------
	// Task 2.4 — snippet 21: hide unused profile fields and role nav
	// -------------------------------------------------------------------------

	/**
	 * Enqueue the profile-hide stylesheet.
	 *
	 * Loaded on profile.php, user-edit.php, and users.php so both CSS blocks
	 * (profile :nth-child selectors and .subsubsub role-nav selectors) are
	 * available on every screen where they could apply. Each block only matches
	 * elements present on the relevant screen, so loading both everywhere is
	 * harmless and keeps this feature independent of the user_list_css toggle.
	 *
	 * CSS source: assets/user-profile-hide.css — ported verbatim from WSO snippet 21.
	 *
	 * @param string $hook The current admin page hook suffix.
	 */
	public function enqueue_profile_hide_css( string $hook ): void {
		if ( $hook !== 'profile.php' && $hook !== 'user-edit.php' && $hook !== 'users.php' ) {
			return;
		}

		wp_enqueue_style(
			'blueworx-user-profile-hide',
			BLUEWORX_CLIENT_WSO_URL . 'assets/user-profile-hide.css',
			array(),
			BLUEWORX_CLIENT_WSO_VERSION
		);
	}

	// -------------------------------------------------------------------------
	// Task 2.2 — snippet 15: admin Users-list CSS
	// -------------------------------------------------------------------------

	/**
	 * Enqueue the admin Users-list stylesheet.
	 *
	 * Scoped to users.php only (the WP admin Users list screen).
	 * CSS source: assets/user-screen.css — ported verbatim from WSO snippet 15.
	 *
	 * @param string $hook The current admin page hook suffix.
	 */
	public function enqueue_user_list_css( string $hook ): void {
		if ( $hook !== 'users.php' ) {
			return;
		}

		wp_enqueue_style(
			'blueworx-user-screen',
			BLUEWORX_CLIENT_WSO_URL . 'assets/user-screen.css',
			array(),
			BLUEWORX_CLIENT_WSO_VERSION
		);
	}

	// -------------------------------------------------------------------------
	// Task 2.3 — snippet 16: ACF columns on admin Users list
	// -------------------------------------------------------------------------

	/**
	 * Add Federation and Latest Course columns to the admin Users list.
	 *
	 * Ported from WSO snippet 16 (manage_users_columns). Column keys and labels
	 * are preserved verbatim from the original.
	 *
	 * @param array $columns Existing columns array.
	 * @return array Modified columns array.
	 */
	public function add_acf_user_columns( array $columns ): array {
		$columns['federation']    = __( 'Federation', 'blueworx-client-wso' );
		$columns['latest_course'] = __( 'Latest Course', 'blueworx-client-wso' );
		return $columns;
	}

	/**
	 * Populate the Federation and Latest Course columns with ACF field values.
	 *
	 * Ported from WSO snippet 16 (manage_users_custom_column). Values are read
	 * via acf_user_value() (guarded + sanitized by BlueWorx_Acf_Reader trait)
	 * and escaped with esc_html() — fixing the stored-XSS gap in the original,
	 * which echoed raw get_field() output.
	 *
	 * Note: manage_users_custom_column is a filter — return the value, do not echo.
	 *
	 * @param string $output      Current column output (empty string for custom columns).
	 * @param string $column_name Current column key.
	 * @param int    $user_id     User ID for the current row.
	 * @return string Column output HTML.
	 */
	public function render_acf_user_column( $output, string $column_name, int $user_id ): string {
		if ( $column_name === 'federation' || $column_name === 'latest_course' ) {
			return esc_html( $this->acf_user_value( $user_id, $column_name ) );
		}
		return $output;
	}

	// -------------------------------------------------------------------------
	// Task 2.5 — snippet 22: relabel "Role" as "Level" in admin
	// -------------------------------------------------------------------------

	/**
	 * Gettext filter: translate "Role" → "Level" in the WP admin.
	 *
	 * Scoped to is_admin() and the 'default' text domain so it does not
	 * clobber unrelated strings in other domains or on the front end.
	 * Only acts when the already-translated string is exactly "Role".
	 *
	 * Ported from WSO snippet 22 (change_role_text_to_level), hardened:
	 * - Scoped to is_admin() (original had no scope guard).
	 * - Scoped to $domain === 'default' (original checked only $text).
	 *
	 * @param string $translation Already-translated string.
	 * @param string $text        Original English string.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public function relabel_role_as_level( string $translation, string $text, string $domain ): string {
		if ( is_admin() && $domain === 'default' && $translation === 'Role' ) {
			return 'Level';
		}
		return $translation;
	}

	/**
	 * Enqueue the role-to-level JS on profile and user-edit screens.
	 *
	 * The script handles the table label that the gettext filter cannot reach
	 * because it is rendered via JS by WP core. Uses a MutationObserver that
	 * disconnects after the first successful relabel (replacing the original
	 * 1-second setInterval from snippet 22).
	 *
	 * @param string $hook The current admin page hook suffix.
	 */
	public function enqueue_role_to_level_js( string $hook ): void {
		if ( $hook !== 'profile.php' && $hook !== 'user-edit.php' ) {
			return;
		}

		wp_enqueue_script(
			'blueworx-role-to-level',
			BLUEWORX_CLIENT_WSO_URL . 'assets/role-to-level.js',
			array(),
			BLUEWORX_CLIENT_WSO_VERSION,
			true // load in footer
		);
	}

	// -------------------------------------------------------------------------
	// Task 2.5 — snippet 29: per-role user totals on Users list
	// -------------------------------------------------------------------------

	/**
	 * Add per-role user counts to the Views links on the admin Users list.
	 *
	 * Ported from WSO snippet 29 (add_user_counts_by_role), hardened:
	 * - count_users() hoisted out of the loop via $this->cached_count_users()
	 *   (original called count_users() inside the loop on every iteration).
	 * - non_sc_customer derived from totals arithmetic rather than a raw $wpdb
	 *   query (avoids an un-prepared query; count is equivalent for this use).
	 * - All output escaped: esc_url() on hrefs, esc_html() on labels/counts.
	 * - Role list and labels preserved verbatim from snippet 29.
	 *
	 * @param array $views Existing view links from WP core.
	 * @return array Modified view links.
	 */
	public function add_role_total_views( array $views ): array {
		$roles = array(
			'administrator'         => 'Administrator',
			'author'                => 'WSO Rep',
			'sc_customer'           => 'New Referee',
			'wso_level_0'           => 'WSO Level 0',
			'wso_level_1'           => 'WSO Level 1',
			'wso_level_2'           => 'WSO Level 2',
			'wso_level_3'           => 'WSO Level 3',
			'wso_appraiser'         => 'WSO Appraiser',
			'wso_level_45'          => 'WSO Level 4+',
			'wso_tournament'        => 'WSO Tournament',
			'wso_introductory'      => 'WSO Introductory',
			'wso_admin'             => 'WSO Admin',
			'squash57_-_fast_track' => 'Squash57 - Fast Track',
			'non_sc_customer'       => 'Non User',
		);

		// Hoist count_users() out of the loop — called once, cached for 5 min.
		$counts = $this->cached_count_users();

		foreach ( $roles as $role => $label ) {
			if ( $role === 'non_sc_customer' ) {
				// Derive non-sc_customer count from totals arithmetic.
				$total      = (int) ( $counts['total_users'] ?? 0 );
				$sc_count   = (int) ( $counts['avail_roles']['sc_customer'] ?? 0 );
				$role_count = $total - $sc_count;

				$views[ $role ] = '<a href="' . esc_url( admin_url( 'users.php?sc_customer_exclude=1' ) ) . '">'
					. esc_html( $label )
					. ' <span class="count">(' . esc_html( (string) $role_count ) . ')</span>'
					. '</a>';
			} else {
				$role_count = (int) ( $counts['avail_roles'][ $role ] ?? 0 );

				$views[ $role ] = '<a href="' . esc_url( admin_url( 'users.php?role=' . $role ) ) . '">'
					. esc_html( $label )
					. ' <span class="count">(' . esc_html( (string) $role_count ) . ')</span>'
					. '</a>';
			}
		}

		return $views;
	}
}
