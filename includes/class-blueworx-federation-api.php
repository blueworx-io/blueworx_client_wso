<?php
/**
 * BlueWorx Federation User API.
 *
 * Exposes GET wso/v1/user-by-id for National Governing Body lookups.
 * Ported from WSO snippet 41 with the following hardening:
 *
 *   - Feature-gated (default OFF) via BlueWorx_Feature_Registry::enabled('federation_api').
 *   - permission_callback uses current_user_can('manage_options') — not 'administrator'.
 *   - Input ids validated against /^[A-Za-z0-9_\-]{1,64}$/ to reject injection payloads.
 *   - ACF fields read via the guarded BlueWorx_Acf_Reader trait (no raw get_fields()).
 *   - Course-progress Authorization header sourced from the 'blueworx_federation_course_auth'
 *     option; caller's HTTP_AUTHORIZATION is used only as a fallback (security note below).
 *   - Transient is set ONLY when course progress retrieval succeeded; error branch is not cached.
 *   - Course IDs not found in COURSE_MAP are silently dropped (matching the snippet).
 *   - External host URL stored as COURSE_PROGRESS_URL constant (overridable for testing).
 *
 * @package BlueWorx_Client_WSO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_Federation_API
{
    use BlueWorx_Acf_Reader;

    /**
     * Default URL template for the LearnDash course-progress endpoint.
     * Accepts one sprintf() integer placeholder for the WP user ID.
     */
    private const COURSE_PROGRESS_URL = 'https://worldsquashofficiating.com/wp-json/ldlms/v2/users/%d/course-progress';

    /**
     * Verbatim course ID → course name map (from WSO snippet 41).
     * En-dashes (U+2013, \xe2\x80\x93) preserved exactly.
     */
    private const COURSE_MAP = [
        '2271' => 'Player Certificate – Introductory Level',
        '4886' => 'Player Certificate – Tournament Level',
        '3468' => 'WSO Level 4 & Level 5 – Continental / World',
        '3282' => 'WSO Level 3 – National',
        '2039' => 'WSO Level 2 – Tournament',
        '1802' => 'WSO Level 1 – Club',
        '1085' => 'WSO Level 0 – Rules',
    ];

    /**
     * @param bool $test_mode When true, skip hook registration (for unit tests).
     */
    public function __construct(bool $test_mode = false)
    {
        if ($test_mode) {
            return;
        }
        if (BlueWorx_Feature_Registry::enabled('federation_api')) {
            add_action('rest_api_init', [$this, 'register_routes']);
        }
    }

    /**
     * Register the REST route.
     */
    public function register_routes(): void
    {
        register_rest_route('wso/v1', '/user-by-id', [
            'methods'             => 'GET',
            'callback'            => [$this, 'get_user_by_id'],
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'args' => [
                'ngb_id' => [
                    'required' => false,
                    'type'     => 'string',
                ],
                'psa_membership_id' => [
                    'required' => false,
                    'type'     => 'string',
                ],
                'psa_membership_id_2025' => [
                    'required' => false,
                    'type'     => 'string',
                ],
            ],
        ]);
    }

    /**
     * REST callback: look up a user by NGB/PSA id and return their profile +
     * LearnDash course progress.
     *
     * @param WP_REST_Request $request Incoming REST request.
     * @return WP_REST_Response|WP_Error
     */
    public function get_user_by_id(WP_REST_Request $request)
    {
        // ── 1. Sanitise inputs ───────────────────────────────────────────────
        $ngb_id    = sanitize_text_field((string) ($request['ngb_id'] ?? ''));
        $psa_id    = sanitize_text_field((string) ($request['psa_membership_id'] ?? ''));
        $psa_2025  = sanitize_text_field((string) ($request['psa_membership_id_2025'] ?? ''));

        // ── 2. Require at least one id ───────────────────────────────────────
        if ($ngb_id === '' && $psa_id === '' && $psa_2025 === '') {
            return new WP_Error(
                'missing_id',
                'You must provide ngb_id, psa_membership_id, or psa_membership_id_2025.',
                ['status' => 400]
            );
        }

        // ── 3. Validate id format ────────────────────────────────────────────
        // Pick whichever id will be used for the lookup, then validate it.
        if ($ngb_id !== '') {
            $chosen_id = $ngb_id;
        } elseif ($psa_id !== '') {
            $chosen_id = $psa_id;
        } else {
            $chosen_id = $psa_2025;
        }

        if (!preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $chosen_id)) {
            return new WP_Error(
                'invalid_id',
                'The provided id contains invalid characters or is too long.',
                ['status' => 400]
            );
        }

        // ── 4. Resolve meta key/value (priority: ngb > psa > psa_2025) ──────
        if ($ngb_id !== '') {
            $meta_key   = 'national_governing_body_id';
            $meta_value = $ngb_id;
        } elseif ($psa_id !== '') {
            $meta_key   = 'psa_membership_id';
            $meta_value = $psa_id;
        } else {
            $meta_key   = 'psa_membership_id_2025';
            $meta_value = $psa_2025;
        }

        // ── 5. Transient cache ───────────────────────────────────────────────
        $cache_key = 'wso_userdata_' . md5($meta_key . '_' . $meta_value);
        $cached    = get_transient($cache_key);

        if ($cached !== false && $cached !== null) {
            return rest_ensure_response($cached);
        }

        // ── 6. Look up user ──────────────────────────────────────────────────
        // A meta_key/meta_value lookup is required to resolve a referee by their
        // external federation identifier; the result is bounded to one row and
        // cached in a transient above, so the slow-query sniffs are suppressed.
        $users = get_users([
            'meta_key'   => $meta_key,   // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            'meta_value' => $meta_value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            'number'     => 1,
        ]);

        if (empty($users)) {
            return new WP_Error('not_found', 'User not found', ['status' => 404]);
        }

        $user    = $users[0];
        $user_id = $user->ID;

        // ── 7. Build user profile via guarded ACF trait ──────────────────────
        $response = [
            'user' => [
                'name'         => $user->display_name,
                'user_details' => array_filter([
                    'national_governing_body_id' => $this->acf_user_value($user_id, 'national_governing_body_id'),
                    'spin_code'                  => $this->acf_user_value($user_id, 'spin_code'),
                    'psa_membership_id'          => $this->acf_user_value($user_id, 'psa_membership_id'),
                    'psa_membership_id_2025'     => $this->acf_user_value($user_id, 'psa_membership_id_2025'),
                    'federation'                 => $this->acf_user_value($user_id, 'federation'),
                    'country'                    => $this->acf_user_value($user_id, 'country'),
                    'latest_course'              => $this->acf_user_value($user_id, 'latest_course'),
                    'level_3_status'             => $this->acf_user_value($user_id, 'level_3_status'),
                ]),
            ],
        ];

        // ── 8. Fetch course progress ─────────────────────────────────────────
        $url = sprintf(self::COURSE_PROGRESS_URL, (int) $user_id);

        // Server-held credential is preferred.  Caller's Authorization header is
        // used only as a fallback so that existing integrations continue to work
        // until the option is configured.
        // SECURITY NOTE: relying on the caller's HTTP_AUTHORIZATION header means
        // the credential travels in the inbound request; set the
        // 'blueworx_federation_course_auth' option to a server-side credential
        // to avoid this.
        $auth = (string) get_option('blueworx_federation_course_auth', '');
        if ($auth === '') {
            $auth = sanitize_text_field(wp_unslash($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
        }

        $request_args = ['headers' => []];
        if ($auth !== '') {
            $request_args['headers']['Authorization'] = $auth;
        }

        $course_response = wp_remote_get($url, $request_args);

        $course_progress_ok = false;

        if (
            !is_wp_error($course_response)
            && wp_remote_retrieve_response_code($course_response) === 200
        ) {
            $raw_courses = json_decode(wp_remote_retrieve_body($course_response), true);

            if (is_array($raw_courses)) {
                $mapped = [];
                foreach ($raw_courses as $item) {
                    $course_id   = (string) ($item['course'] ?? '');
                    $course_name = $this->course_name($course_id);
                    if ($course_name === '') {
                        // Unknown course — drop it (matches snippet behaviour).
                        continue;
                    }
                    unset($item['last_step'], $item['steps_total'], $item['steps_completed'], $item['_links']);
                    $item['course'] = $course_name;
                    $mapped[]       = $item;
                }
                $response['course_progress'] = array_values($mapped);
                $course_progress_ok = true;
            }
        }

        if (!$course_progress_ok) {
            $response['course_progress'] = 'Error retrieving course progress.';
        }

        // ── 9. Cache only on success; never cache the error branch ───────────
        if ($course_progress_ok) {
            set_transient($cache_key, $response, 300);
        }

        return rest_ensure_response($response);
    }

    /**
     * Map a course ID string to its human-readable name.
     *
     * Returns '' for any id not present in COURSE_MAP (unknown courses are
     * dropped by the caller).
     *
     * @param string $course_id Numeric course ID as a string.
     * @return string Course name, or '' if not in the map.
     */
    private function course_name(string $course_id): string
    {
        return self::COURSE_MAP[$course_id] ?? '';
    }
}
