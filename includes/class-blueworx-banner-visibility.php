<?php
/**
 * BlueWorx Banners — visibility resolution.
 *
 * matches() is a pure function: no WordPress calls, no globals, unit-testable
 * outside WordPress. The WordPress glue that gathers its inputs is added in a
 * later task and lives in this same class.
 *
 * @package BlueWorx_Client_WSO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_Banner_Visibility
{
    /** The only extra conditions a migrated banner may carry. */
    private const CONDITIONS = ['level4_incomplete', 'level3_unpassed'];

    /**
     * Decides whether one banner is visible to one viewer at one placement.
     *
     * Pure — takes the banner record and viewer record described in the plan
     * and returns a boolean. Every check fails toward hiding: a missing key, an
     * unknown condition or an empty role list all return false.
     *
     * @param array  $banner    Banner record.
     * @param array  $viewer    Viewer record.
     * @param string $placement Placement being rendered: portal|shortcode|floating.
     * @return bool
     */
    public static function matches(array $banner, array $viewer, string $placement): bool
    {
        if ($banner === [] || $viewer === []) {
            return false;
        }

        // 1. Published only.
        if (($banner['status'] ?? '') !== 'publish') {
            return false;
        }

        // 2. A banner with no headline has nothing to say.
        if (trim((string) ($banner['headline'] ?? '')) === '') {
            return false;
        }

        // 3. Placement must be the one being rendered.
        if (($banner['placement'] ?? '') !== $placement) {
            return false;
        }

        // 4. Date window. Both bounds are inclusive; blank means unbounded.
        $today = (string) ($viewer['today'] ?? '');
        $start = (string) ($banner['start'] ?? '');
        $end   = (string) ($banner['end'] ?? '');
        if ($today === '') {
            return false;
        }
        if ($start !== '' && $today < $start) {
            return false;
        }
        if ($end !== '' && $today > $end) {
            return false;
        }

        // 5. Role targeting. Logged-out visitors match only the pseudo-role;
        //    logged-in users match on any one of their roles.
        $banner_roles = $banner['roles'] ?? [];
        if (!is_array($banner_roles) || $banner_roles === []) {
            return false;
        }
        $logged_in = !empty($viewer['logged_in']);
        if (!$logged_in) {
            if (!in_array(BlueWorx_Banners::LOGGED_OUT, $banner_roles, true)) {
                return false;
            }
        } else {
            $viewer_roles = $viewer['roles'] ?? [];
            $viewer_roles = is_array($viewer_roles) ? $viewer_roles : [];
            if (array_intersect($banner_roles, $viewer_roles) === []) {
                return false;
            }
        }

        // 6. Path restriction — substring match, same technique as the existing
        //    is_portal_page(). Blank list means no restriction.
        $paths = $banner['paths'] ?? [];
        if (is_array($paths) && $paths !== []) {
            $path  = (string) ($viewer['path'] ?? '');
            $found = false;
            foreach ($paths as $fragment) {
                $fragment = (string) $fragment;
                if ($fragment !== '' && strpos($path, $fragment) !== false) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                return false;
            }
        }

        // 7. Dismissal — only meaningful for dismissible banners, so a stale
        //    record left over from before the toggle was turned off is ignored.
        if (!empty($banner['dismissible'])) {
            $dismissed = $viewer['dismissed'] ?? [];
            $dismissed = is_array($dismissed) ? $dismissed : [];
            if (in_array((int) ($banner['id'] ?? 0), array_map('intval', $dismissed), true)) {
                return false;
            }
        }

        // 8. Migrated extra condition, if any. A blank condition is the normal
        //    case; an unrecognised one fails closed.
        $condition = (string) ($banner['condition'] ?? '');
        if ($condition !== '') {
            if (!in_array($condition, self::CONDITIONS, true)) {
                return false;
            }
            $conditions = $viewer['conditions'] ?? [];
            if (!is_array($conditions) || empty($conditions[$condition])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Converts a banner post into the flat record shape matches() expects.
     *
     * Every enum falls back to its default, so a post saved before a field
     * existed still produces a usable record.
     *
     * @param WP_Post $post A bw_banner post.
     * @return array Banner record.
     */
    public static function record_from_post(WP_Post $post): array
    {
        $id = (int) $post->ID;

        $string = static function (string $key, string $default = '') use ($id): string {
            $value = get_post_meta($id, $key, true);

            return ($value === '' || $value === null) ? $default : (string) $value;
        };
        $list = static function (string $key) use ($id): array {
            $value = get_post_meta($id, $key, true);

            return is_array($value) ? array_values(array_map('strval', $value)) : [];
        };

        return [
            'id'          => $id,
            'status'      => (string) $post->post_status,
            'menu_order'  => (int) $post->menu_order,
            'eyebrow'     => $string('_bw_eyebrow'),
            'headline'    => $string('_bw_headline'),
            'hero_text'   => $string('_bw_hero_text'),
            'sub_text'    => $string('_bw_sub_text'),
            'btn1_label'  => $string('_bw_btn1_label'),
            'btn1_url'    => $string('_bw_btn1_url'),
            'btn2_label'  => $string('_bw_btn2_label'),
            'btn2_url'    => $string('_bw_btn2_url'),
            'type'        => $string('_bw_type', 'stacked'),
            'theme'       => $string('_bw_theme', 'dark'),
            'align'       => $string('_bw_align', 'left'),
            'tone'        => $string('_bw_tone', 'notice'),
            'placement'   => $string('_bw_placement', 'portal'),
            'position'    => $string('_bw_position', 'bottom-right'),
            'paths'       => $list('_bw_paths'),
            'roles'       => $list('_bw_roles'),
            'dismissible' => $string('_bw_dismissible', '1') === '1',
            'start'       => $string('_bw_start'),
            'end'         => $string('_bw_end'),
            'condition'   => $string('_bw_condition'),
        ];
    }

    /**
     * The request path with the query string stripped, matching the technique
     * used by BlueWorx_LearnDash::is_portal_page().
     */
    public static function current_path(): string
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
        return (string) strtok(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? '')), '?');
    }

    /**
     * Banner ids this visitor has dismissed. User meta when logged in, cookie
     * when not.
     *
     * @return list<int>
     */
    public static function dismissed_ids(): array
    {
        $user_id = get_current_user_id();
        if ($user_id > 0) {
            $stored = get_user_meta($user_id, '_bw_dismissed', true);

            return is_array($stored) ? array_values(array_map('intval', $stored)) : [];
        }

        if (empty($_COOKIE['bw_banner_dismissed'])) {
            return [];
        }
        $raw   = sanitize_text_field(wp_unslash($_COOKIE['bw_banner_dismissed']));
        $parts = array_filter(explode(',', $raw), 'is_numeric');

        return array_values(array_map('intval', $parts));
    }

    /**
     * Builds the viewer record for the current request.
     *
     * The two migrated conditions are evaluated here, once per request, and
     * only when they could matter — both are cheap enough to compute eagerly.
     *
     * @return array Viewer record.
     */
    public static function viewer(): array
    {
        $user_id   = get_current_user_id();
        $logged_in = $user_id > 0;

        $roles = [];
        if ($logged_in) {
            $user  = get_userdata($user_id);
            $roles = ($user instanceof WP_User) ? array_values($user->roles) : [];
        }

        return [
            'logged_in'  => $logged_in,
            'roles'      => $roles,
            'path'       => self::current_path(),
            'today'      => wp_date('Y-m-d'),
            'dismissed'  => self::dismissed_ids(),
            'conditions' => [
                'level4_incomplete' => self::level4_incomplete($user_id),
                'level3_unpassed'   => self::level3_unpassed($user_id),
            ],
        ];
    }

    /**
     * True when the user is enrolled in the Level 4 course but has not
     * completed it — the condition the old hardcoded Level 4 banner used.
     *
     * @param int $user_id 0 when logged out.
     */
    private static function level4_incomplete(int $user_id): bool
    {
        if ($user_id <= 0 || !function_exists('sfwd_lms_has_access')) {
            return false;
        }
        $course_id = BlueWorx_Config::LEVEL_4_COURSE_ID;
        if (!sfwd_lms_has_access($course_id, $user_id)) {
            return false;
        }

        return '' === (string) get_user_meta($user_id, 'course_completed_' . $course_id, true);
    }

    /**
     * True when the user's Level 3 ACF status is anything other than 'Passed' —
     * the condition the old [acf_show_user] banner used. Case-sensitive, as the
     * original snippet was.
     *
     * @param int $user_id 0 when logged out.
     */
    private static function level3_unpassed(int $user_id): bool
    {
        if ($user_id <= 0) {
            return false;
        }
        $value = function_exists('get_field')
            ? get_field('level_3_status', 'user_' . $user_id)
            : get_user_meta($user_id, 'level_3_status', true);

        return 'Passed' !== (string) $value;
    }

    /**
     * All banners visible to the current viewer at one placement, in menu order.
     *
     * @param string $placement portal|shortcode|floating.
     * @return list<array> Banner records.
     */
    public static function for_placement(string $placement): array
    {
        $posts = get_posts([
            'post_type'      => BlueWorx_Banners::POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => 50,
            'orderby'        => ['menu_order' => 'ASC', 'date' => 'ASC'],
            'no_found_rows'  => true,
            'meta_key'       => '_bw_placement',
            'meta_value'     => $placement,
        ]);

        $viewer  = self::viewer();
        $matched = [];
        foreach ($posts as $post) {
            $record = self::record_from_post($post);
            if (self::matches($record, $viewer, $placement)) {
                $matched[] = $record;
            }
        }

        return $matched;
    }

    /**
     * One banner by id, as a record — used by the shortcode and the admin
     * preview. Returns [] when the id is not a banner.
     *
     * @param int $id Banner post id.
     * @return array Banner record, or [].
     */
    public static function record_by_id(int $id): array
    {
        $post = get_post($id);
        if (!$post instanceof WP_Post || $post->post_type !== BlueWorx_Banners::POST_TYPE) {
            return [];
        }

        return self::record_from_post($post);
    }
}
