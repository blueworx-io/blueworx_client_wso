# Level 4 status banner — Portal — Design

Date: 2026-07-06
Feature area: Front-end SureDash portal (`/portal/`), LearnDash course 3468
Status: Approved

## Summary

Add a dismiss-free notice banner to the top of the SureDash portal home
(`/portal/`) for logged-in referees who are **enrolled in the Level 4 course
(ID 3468) but have not completed it**. The banner tells them they are not yet a
Level 4 referee until they finish the course and receive their certificate, and
links straight to the course. It disappears automatically once the course is
completed (certificate issued).

The feature follows the existing `sso_button_text` pattern: **PHP decides
whether to show it (server-side, authoritative), JavaScript decides where to
place it (DOM insertion into the portal layout).** It is gated by a new
`level4_banner` toggle in the Feature Registry.

## Decisions (from brainstorming)

- **Trigger:** logged-in, non-admin user, on `/portal/` exactly, enrolled in
  course 3468, course not completed. Style = amber/warning; includes an action
  button and a fine-print line. (Progress bar was considered and dropped — YAGNI.)
- **"Completed" = certificate.** In LearnDash the certificate is awarded on
  course completion, so course completion is the single signal.
- **Placement inside the portal**, not merely top-of-page: inserted into the
  portal's right content column immediately after `.portal_header`. Falls back to
  the top of `.portal-body-container` if that column is not found.
- **Admin bypass:** administrators (`manage_options`) never see it. LearnDash
  grants admins access to *every* course, so `sfwd_lms_has_access()` returns true
  for them regardless of enrollment — without the bypass every admin would see
  the banner.
- **Fail toward hiding:** the banner shows only when we can positively confirm
  "enrolled AND not completed." If LearnDash is inactive or state is
  indeterminate, it does not show — never a false "you're not Level 4" to a
  referee who is.
- Amber styling lives in a real stylesheet (`assets/level4-banner.css`), classes
  prefixed `bw-l4-` to avoid collision with SureDash's `.portal-*` / `.sd-*`.

## Detailed design

### Config (`BlueWorx_Config`)
Add:
- `LEVEL_4_COURSE_ID = 3468`
- `LEVEL_4_COURSE_URL = 'https://worldsquashofficiating.com/courses/wso-level-4-continental/'`
- `PORTAL_PATH = '/portal/'`

### Feature Registry
Add to the **Courses / LearnDash** group:
```
[
  'slug'        => 'level4_banner',
  'name'        => 'Level 4 status banner',
  'description' => "Portal banner for users enrolled in the Level 4 course who haven't completed it.",
  'default'     => '1',
  'lock'        => false,
]
```

### Wiring (`BlueWorx_LearnDash`)
Constructor (when `level4_banner` enabled):
`add_action('wp_enqueue_scripts', [$this, 'maybe_enqueue_level4_banner'])`.

`maybe_enqueue_level4_banner()` — gate order (cheap → expensive), bail early:
1. `is_admin()` → return (defensive; `wp_enqueue_scripts` is front-end only).
2. Not on portal home → return. Portal-home test compares the normalized
   request path (query stripped, `wp_unslash`'d, `sanitize_text_field`) against
   `BlueWorx_Config::PORTAL_PATH`, matching both `/portal/` and `/portal`.
3. `!is_user_logged_in()` → return.
4. `current_user_can('manage_options')` → return (admin bypass).
5. Compute `$enrolled` and `$completed` (see below); call the pure helper
   `should_show(true, false, $enrolled, $completed)`. If false → return.
6. Enqueue CSS + JS; pass the built banner HTML via inline script.

**Enrollment:** `function_exists('sfwd_lms_has_access') && sfwd_lms_has_access(BlueWorx_Config::LEVEL_4_COURSE_ID, $user_id)`. If the function is
absent (LearnDash inactive) → `$enrolled = false` → banner hidden.

**Completion:** LearnDash stores the completion timestamp in user meta
`course_completed_{course_id}`. `$completed = '' !== (string) get_user_meta($user_id, 'course_completed_' . BlueWorx_Config::LEVEL_4_COURSE_ID, true)`.
This meta key is stable across LearnDash versions and needs no function guard.
(Implementer to confirm against the installed LearnDash; if a first-class API is
preferred, swap in a `function_exists`-guarded call with the same boolean result.)

### Pure decision helper (testable)
```
public static function should_show(bool $logged_in, bool $is_admin, bool $enrolled, bool $completed): bool
{
    return $logged_in && !$is_admin && $enrolled && !$completed;
}
```
No WordPress calls — unit-testable outside WP, matching the `resolve_tier()` /
`.superpowers/sdd/tests/` pattern. The WP glue gathers the four booleans and
calls it.

### Banner markup (`build_banner_html()`)
Returns a static, fully-escaped string (no per-user data interpolated). Shape:
```
<div id="bw-l4-banner" class="bw-l4-banner" role="status">
  <span class="bw-l4-icon"><!-- inline shield-with-lock SVG --></span>
  <div class="bw-l4-body">
    <h3 class="bw-l4-title">You’re not a Level 4 referee yet</h3>
    <p class="bw-l4-msg">Complete the WSO Level 4 – Continental course to earn your certificate and unlock Level 4 referee status.</p>
    <a class="bw-l4-cta" href="{LEVEL_4_COURSE_URL}">Continue the Level 4 course →</a>
    <p class="bw-l4-fine">This notice disappears automatically once your certificate is issued.</p>
  </div>
</div>
```
All text via `esc_html__()` (text domain `blueworx-client-wso`); the href via
`esc_url(BlueWorx_Config::LEVEL_4_COURSE_URL)`.

### Enqueue + data hand-off (mirrors `enqueue_sso_button_text`)
- `wp_enqueue_style('blueworx-level4-banner', .../assets/level4-banner.css, [], VERSION)`.
- `wp_register_script('blueworx-level4-banner', .../assets/level4-banner.js, [], VERSION, true)` (footer).
- `wp_add_inline_script('blueworx-level4-banner', 'window.blueworxLevel4 = ' . wp_json_encode(['html' => build_banner_html()]) . ';', 'before')`.
- `wp_enqueue_script('blueworx-level4-banner')`.

### Placement (`assets/level4-banner.js`)
Reads `window.blueworxLevel4.html`. Insertion algorithm:
1. If `#bw-l4-banner` already in the DOM → stop (dedupe).
2. Resolve the main column:
   `document.querySelector('.portal-container .wp-block-column:not(.portal-sidebar)')`,
   preferring `.portal-no-space-wrapper` when present.
3. If found: insert the banner **after `.portal_header`** within that column
   (`header.insertAdjacentHTML('afterend', html)`); if no header, prepend to the
   column.
4. Fallback: prepend to `.portal-body-container`. If nothing matches → do nothing.
5. Run on `DOMContentLoaded`, and wrap in a `MutationObserver` on `document.body`
   to catch late SureDash rendering; **disconnect on first successful insertion**
   and also on a **10-second safety timeout** (verbatim safeguards from the SSO
   script), so it never observes indefinitely.

### Styling (`assets/level4-banner.css`)
Amber/warning box: background `#fff6e6`, `1px` border `#f2dcae`, `5px` left
accent `#d9982b`, text `#6f4e12`; icon `#c9821b`; solid amber CTA button
(`#c9821b` bg, white text); fine print muted. Flex layout (icon + body), sensible
top/bottom margin, responsive stack under ~560px. Scoped entirely under
`.bw-l4-banner`.

## Affected files

- `includes/class-blueworx-config.php` — add the three constants.
- `includes/class-blueworx-feature-registry.php` — add the `level4_banner` item
  to the Courses / LearnDash group.
- `includes/class-blueworx-learndash.php` — constructor hook; `should_show()`
  (pure), `maybe_enqueue_level4_banner()`, `is_portal_home()`,
  `build_banner_html()`.
- `assets/level4-banner.css` — new stylesheet.
- `assets/level4-banner.js` — new placement script.
- `bin/build-plugin-zip.php` — ensure the two new `assets/` files are in the
  packaging allowlist (verify/extend during implementation).
- `.superpowers/sdd/tests/test-level4-banner.php` — unit test for `should_show()`.
- `blueworx-datatalks-registration.php` + `readme.txt` — bump to **1.6.0** and
  add a changelog entry.

## Edge cases

- **LearnDash inactive** → `sfwd_lms_has_access` absent → `$enrolled` false →
  hidden. No fatals (function guarded).
- **Admin on the portal** → hidden via `manage_options` bypass.
- **Enrolled + completed** → hidden (completion meta present).
- **Not enrolled** → hidden.
- **Portal sub-pages** (`/portal/my-courses/` etc.) → hidden; only exact
  `/portal/` matches.
- **SPA navigation** within the portal (SureDash page transitions) → banner is
  injected on the initial full-page load of `/portal/`; client-side navigation to
  a sub-space and back without a reload is out of scope for the MVP (users land on
  `/portal/` fresh via the login redirect). Noted as a possible future
  enhancement, not built now.
- **Selector drift** (SureDash changes its markup) → graceful fallback to the top
  of `.portal-body-container`; if even that is gone, the banner simply doesn't
  render (no error).
- **Duplicate insertion** (observer + DOMContentLoaded both fire) → guarded by the
  `#bw-l4-banner` existence check.

## Testing considerations

No local WP runtime; the design was validated against a static visual mockup
(amber + button + fine print, approved). Automated: `php -l` on changed PHP,
`node --check` on the JS, and a pure unit test for `should_show()` covering the
truth table (logged-out, admin, not-enrolled, completed, and the one true case).

Manual, post-deploy on staging/production:
- Enrolled-incomplete non-admin on `/portal/` sees the amber banner directly under
  the "Hello …" header, above the dashboard content.
- Completed user sees nothing; admin sees nothing; not-enrolled user sees nothing.
- The "Continue the Level 4 course" button opens the course.
- Toggling the `level4_banner` feature off in settings removes it everywhere.
- Placement holds in the real SureDash column; if not, confirm the fallback
  renders it at the top of the portal.
