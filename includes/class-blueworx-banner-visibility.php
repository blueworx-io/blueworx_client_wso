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
}
