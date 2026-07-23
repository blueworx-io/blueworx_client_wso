# Level 4 Status Banner Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Show an amber notice at the top of the SureDash portal (`/portal/`) to logged-in referees who are enrolled in the Level 4 course (ID 3468) but have not completed it, telling them they are not yet a Level 4 referee and linking to the course.

**Architecture:** Follows the existing `sso_button_text` pattern — PHP decides *whether* to show the banner (server-side, authoritative: enrolled AND not completed AND not admin), and a small JavaScript file decides *where* to place it (inserted into the portal's main content column after `.portal_header`, with a top-of-portal fallback). Gated by a new `level4_banner` Feature Registry toggle. The core show/hide decision is a pure static method, unit-tested outside WordPress.

**Tech Stack:** PHP 7.4+ (WordPress plugin), vanilla JS (no build step), plain CSS. LearnDash (`sfwd_lms_has_access`, `course_completed_{id}` user meta). Standalone PHP `assert()` test harness under `.superpowers/sdd/tests/`.

## Global Constraints

- **Plugin version after this work = `1.6.0`** — the `Version:` header, the `BLUEWORX_CLIENT_WSO_VERSION` constant, and the readme `Stable tag:` must all read `1.6.0`.
- **Text domain = `blueworx-client-wso`** (hyphenated) on every `esc_html__()` / translation call. Never the underscore folder name.
- **CSS classes prefixed `bw-l4-`** to avoid collision with SureDash's `.portal-*` / `.sd-*` classes.
- **Level 4 course ID = `3468`**; course URL = `https://worldsquashofficiating.com/courses/wso-level-4-continental/` (exact).
- **PHP-gates / JS-places**; **fail toward hiding** (show only when enrolled AND not-completed are both positively confirmed); **admin bypass** via `current_user_can('manage_options')`.
- **No new runtime dependencies.** New assets live in `assets/`, which the existing `bin/build-plugin-zip.php` allowlist already ships whole — no build-script change.
- **Verification:** `php -l` on every changed PHP file, `node --check` on the JS, and the `should_show()` unit test. There is no local WP runtime — behavioural checks are manual post-deploy.
- **Copy strings (verbatim, all via `esc_html__`):**
  - Title: `You're not a Level 4 referee yet`
  - Message: `Complete the WSO Level 4 – Continental course to earn your certificate and unlock Level 4 referee status.`
  - Button: `Continue the Level 4 course`
  - Fine print: `This notice disappears automatically once your certificate is issued.`

---

## File Structure

- `includes/class-blueworx-config.php` — add three constants (course id, course url, portal path).
- `includes/class-blueworx-feature-registry.php` — add the `level4_banner` toggle to the Courses / LearnDash group.
- `includes/class-blueworx-learndash.php` — constructor hook + `should_show()` (pure) + `maybe_enqueue_level4_banner()` + `is_portal_home()` + `build_banner_html()`.
- `assets/level4-banner.js` — DOM placement (create).
- `assets/level4-banner.css` — amber styling (create).
- `.superpowers/sdd/tests/test-level4-banner.php` — unit test for `should_show()` (create).
- `blueworx-datatalks-registration.php` + `readme.txt` — version bump to 1.6.0 + changelog.

---

## Task 1: Config constants + Feature Registry toggle

**Files:**
- Modify: `includes/class-blueworx-config.php`
- Modify: `includes/class-blueworx-feature-registry.php`

**Interfaces:**
- Produces: `BlueWorx_Config::LEVEL_4_COURSE_ID` (int `3468`), `BlueWorx_Config::LEVEL_4_COURSE_URL` (string), `BlueWorx_Config::PORTAL_PATH` (string `'/portal/'`); Feature Registry slug `level4_banner`.

- [ ] **Step 1: Add the constants to `BlueWorx_Config`**

In `includes/class-blueworx-config.php`, add these lines immediately after the `EXPORT_CAP` constant (before the closing `}` of the class):

```php
    /** LearnDash course id for WSO Level 4 – Continental. */
    public const LEVEL_4_COURSE_ID = 3468;

    /** Public URL of the Level 4 course (for the portal banner CTA). */
    public const LEVEL_4_COURSE_URL = 'https://worldsquashofficiating.com/courses/wso-level-4-continental/';

    /** Request path of the SureDash portal home. */
    public const PORTAL_PATH = '/portal/';
```

- [ ] **Step 2: Add the `level4_banner` toggle to the registry**

In `includes/class-blueworx-feature-registry.php`, inside the `'group' => 'Courses / LearnDash'` block, add a third item to its `'items'` array, right after the `assignment_uploads` item (after its closing `],`):

```php
                    [
                        'slug'        => 'level4_banner',
                        'name'        => 'Level 4 status banner',
                        'description' => "Portal banner for users enrolled in the Level 4 course who haven't completed it.",
                        'default'     => '1',
                        'lock'        => false,
                    ],
```

- [ ] **Step 3: Lint both files**

Run: `php -l includes/class-blueworx-config.php && php -l includes/class-blueworx-feature-registry.php`
Expected: `No syntax errors detected` for both.

- [ ] **Step 4: Commit**

```bash
git add includes/class-blueworx-config.php includes/class-blueworx-feature-registry.php
git commit -m "feat(level4-banner): add config constants and feature toggle"
```

---

## Task 2: `should_show()` pure decision helper (TDD)

**Files:**
- Modify: `includes/class-blueworx-learndash.php`
- Create: `.superpowers/sdd/tests/test-level4-banner.php`

**Interfaces:**
- Produces: `BlueWorx_LearnDash::should_show(bool $logged_in, bool $is_admin, bool $enrolled, bool $completed): bool` — returns true only when `$logged_in && !$is_admin && $enrolled && !$completed`.

- [ ] **Step 1: Write the failing test**

Create `.superpowers/sdd/tests/test-level4-banner.php` (absolute require path matches the sibling tests):

```php
<?php
define('ABSPATH', __DIR__);

require 'C:/Users/LukeMcfarland/Documents/GitHub/blueworx_client_wso/includes/class-blueworx-learndash.php';

// should_show(bool $logged_in, bool $is_admin, bool $enrolled, bool $completed): bool
$show = function (bool $l, bool $a, bool $e, bool $c): bool {
    return BlueWorx_LearnDash::should_show($l, $a, $e, $c);
};

// The ONE case that shows: logged-in, not admin, enrolled, not completed.
assert($show(true,  false, true,  false) === true,  "enrolled+incomplete non-admin should show");

// Every other case hides:
assert($show(false, false, true,  false) === false, "logged-out should hide");
assert($show(true,  true,  true,  false) === false, "admin should hide");
assert($show(true,  false, false, false) === false, "not-enrolled should hide");
assert($show(true,  false, true,  true)  === false, "completed should hide");
assert($show(true,  false, false, true)  === false, "not-enrolled+completed should hide");

echo "OK\n";
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php .superpowers/sdd/tests/test-level4-banner.php`
Expected: FAIL — PHP fatal error, `Call to undefined method BlueWorx_LearnDash::should_show()`.

- [ ] **Step 3: Add the pure helper**

In `includes/class-blueworx-learndash.php`, add this method inside the class, immediately after the `__construct()` method's closing `}`:

```php
    /**
     * Pure show/hide decision for the Level 4 portal banner.
     *
     * No WordPress calls — unit-testable outside WP. The WP glue in
     * maybe_enqueue_level4_banner() gathers these four booleans and calls this.
     *
     * @param bool $logged_in Visitor is logged in.
     * @param bool $is_admin  Visitor can manage_options (never shown to admins).
     * @param bool $enrolled  Visitor is enrolled in / has access to course 3468.
     * @param bool $completed Visitor has completed course 3468.
     * @return bool True only when a logged-in, non-admin, enrolled, not-yet-complete user.
     */
    public static function should_show(bool $logged_in, bool $is_admin, bool $enrolled, bool $completed): bool
    {
        return $logged_in && !$is_admin && $enrolled && !$completed;
    }
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `php .superpowers/sdd/tests/test-level4-banner.php`
Expected: `OK`

- [ ] **Step 5: Lint and commit**

```bash
php -l includes/class-blueworx-learndash.php
git add includes/class-blueworx-learndash.php .superpowers/sdd/tests/test-level4-banner.php
git commit -m "feat(level4-banner): add should_show decision helper with unit test"
```

---

## Task 3: PHP gating, enqueue, and banner markup

**Files:**
- Modify: `includes/class-blueworx-learndash.php`

**Interfaces:**
- Consumes: `BlueWorx_Config::LEVEL_4_COURSE_ID`, `BlueWorx_Config::LEVEL_4_COURSE_URL`, `BlueWorx_Config::PORTAL_PATH` (Task 1); `BlueWorx_Feature_Registry::enabled()`; `self::should_show()` (Task 2); the `BLUEWORX_CLIENT_WSO_URL` / `BLUEWORX_CLIENT_WSO_VERSION` constants from the main plugin file.
- Produces: enqueues style/script handle `blueworx-level4-banner`; emits `window.blueworxLevel4 = { html: "…" }` inline before `assets/level4-banner.js` (consumed by Task 4).

- [ ] **Step 1: Wire the hook in the constructor**

In `includes/class-blueworx-learndash.php`, inside `__construct()`, add this block immediately after the `assignment_uploads` `if` block (before the constructor's closing `}`):

```php
        if (BlueWorx_Feature_Registry::enabled('level4_banner')) {
            add_action('wp_enqueue_scripts', [$this, 'maybe_enqueue_level4_banner']);
        }
```

- [ ] **Step 2: Add the gating + enqueue method**

Add this method to the class (e.g. after `should_show()` from Task 2):

```php
    /**
     * On the portal home, enqueue the Level 4 banner for enrolled-but-incomplete
     * referees. PHP decides whether to show it; assets/level4-banner.js decides
     * where to place it (mirrors enqueue_sso_button_text).
     *
     * All LearnDash access is function_exists-guarded and the decision fails
     * toward hiding — the banner shows only when enrollment is confirmed AND the
     * course is confirmed not-completed.
     */
    public function maybe_enqueue_level4_banner(): void
    {
        if (is_admin()) {
            return;
        }
        if (!$this->is_portal_home()) {
            return;
        }

        $user_id   = get_current_user_id();
        $logged_in = $user_id > 0;
        $is_admin  = current_user_can('manage_options');
        $course_id = BlueWorx_Config::LEVEL_4_COURSE_ID;

        $enrolled = $logged_in
            && function_exists('sfwd_lms_has_access')
            && sfwd_lms_has_access($course_id, $user_id);

        // LearnDash stores the completion timestamp in this user-meta key.
        $completed = $logged_in
            && '' !== (string) get_user_meta($user_id, 'course_completed_' . $course_id, true);

        if (!self::should_show($logged_in, $is_admin, $enrolled, $completed)) {
            return;
        }

        wp_enqueue_style(
            'blueworx-level4-banner',
            BLUEWORX_CLIENT_WSO_URL . 'assets/level4-banner.css',
            [],
            BLUEWORX_CLIENT_WSO_VERSION
        );

        wp_register_script(
            'blueworx-level4-banner',
            BLUEWORX_CLIENT_WSO_URL . 'assets/level4-banner.js',
            [],
            BLUEWORX_CLIENT_WSO_VERSION,
            true // load in footer
        );

        wp_add_inline_script(
            'blueworx-level4-banner',
            'window.blueworxLevel4 = ' . wp_json_encode(['html' => $this->build_banner_html()]) . ';',
            'before'
        );

        wp_enqueue_script('blueworx-level4-banner');
    }
```

- [ ] **Step 3: Add the portal-home path check**

Add this private method to the class:

```php
    /**
     * True when the current request is the SureDash portal home (/portal/),
     * accepting both the trailing-slash and non-slash forms. Query string is
     * stripped before comparison.
     */
    private function is_portal_home(): bool
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
        $path = strtok(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? '')), '?');
        return $path === BlueWorx_Config::PORTAL_PATH
            || $path === rtrim(BlueWorx_Config::PORTAL_PATH, '/');
    }
```

- [ ] **Step 4: Add the markup builder**

Add this private method to the class. Copy strings are verbatim from Global Constraints; no per-user data is interpolated:

```php
    /**
     * Build the static, fully-escaped banner markup. Passed to the placement
     * script as a JSON string; no dynamic user data is interpolated.
     */
    private function build_banner_html(): string
    {
        $svg = '<svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . '<path d="M12 2.5 4.5 5.5v5.5c0 4.6 3.2 7.9 7.5 9.5 4.3-1.6 7.5-4.9 7.5-9.5V5.5L12 2.5Z"/>'
            . '<rect x="9" y="11" width="6" height="5" rx="1"/>'
            . '<path d="M10 11V9.5a2 2 0 0 1 4 0V11"/>'
            . '</svg>';

        return '<div id="bw-l4-banner" class="bw-l4-banner" role="status">'
            . '<span class="bw-l4-icon">' . $svg . '</span>'
            . '<div class="bw-l4-body">'
            . '<h3 class="bw-l4-title">' . esc_html__('You\'re not a Level 4 referee yet', 'blueworx-client-wso') . '</h3>'
            . '<p class="bw-l4-msg">' . esc_html__('Complete the WSO Level 4 – Continental course to earn your certificate and unlock Level 4 referee status.', 'blueworx-client-wso') . '</p>'
            . '<a class="bw-l4-cta" href="' . esc_url(BlueWorx_Config::LEVEL_4_COURSE_URL) . '">'
            . esc_html__('Continue the Level 4 course', 'blueworx-client-wso')
            . ' <span aria-hidden="true">&rarr;</span></a>'
            . '<p class="bw-l4-fine">' . esc_html__('This notice disappears automatically once your certificate is issued.', 'blueworx-client-wso') . '</p>'
            . '</div>'
            . '</div>';
    }
```

- [ ] **Step 5: Lint and re-run the unit test**

Run: `php -l includes/class-blueworx-learndash.php && php .superpowers/sdd/tests/test-level4-banner.php`
Expected: `No syntax errors detected` then `OK` (the pure test still passes; the new WP-glue methods are not exercised by it and require no WP stubs to load).

- [ ] **Step 6: Commit**

```bash
git add includes/class-blueworx-learndash.php
git commit -m "feat(level4-banner): gate, enqueue, and build the portal banner"
```

---

## Task 4: JavaScript placement script

**Files:**
- Create: `assets/level4-banner.js`

**Interfaces:**
- Consumes: `window.blueworxLevel4.html` (set by Task 3's inline script).
- Produces: inserts the banner (id `bw-l4-banner`) into the portal DOM once.

- [ ] **Step 1: Write the placement script**

Create `assets/level4-banner.js` (mirrors the `sso-button-text.js` observer + 10s safety-timeout pattern):

```js
(function () {
  var cfg = window.blueworxLevel4;
  if (!cfg || !cfg.html) {
    return;
  }

  // Insert the banner once. Returns true when placed (or already present).
  function place() {
    if (document.getElementById('bw-l4-banner')) {
      return true;
    }

    // Portal main content column = the non-sidebar column of the portal container.
    var column = document.querySelector('.portal-container .portal-no-space-wrapper')
      || document.querySelector('.portal-container .wp-block-column:not(.portal-sidebar)');

    if (column) {
      var header = column.querySelector('.portal_header');
      if (header && header.parentNode === column) {
        header.insertAdjacentHTML('afterend', cfg.html);
      } else {
        column.insertAdjacentHTML('afterbegin', cfg.html);
      }
      return true;
    }

    // Fallback: top of the whole portal block.
    var portal = document.querySelector('.portal-body-container');
    if (portal) {
      portal.insertAdjacentHTML('afterbegin', cfg.html);
      return true;
    }

    return false;
  }

  // Try immediately (script loads in the footer, so the portal is usually present).
  if (place()) {
    return;
  }

  // Watch for late SureDash rendering.
  var observer = new MutationObserver(function () {
    if (place()) {
      observer.disconnect();
    }
  });

  // Safety timeout: stop observing after 10 seconds to avoid observing indefinitely.
  setTimeout(function () {
    observer.disconnect();
  }, 10000);

  observer.observe(document.documentElement, {
    childList: true,
    subtree: true
  });
})();
```

- [ ] **Step 2: Syntax-check the script**

Run: `node --check assets/level4-banner.js`
Expected: no output, exit code 0.

- [ ] **Step 3: Commit**

```bash
git add assets/level4-banner.js
git commit -m "feat(level4-banner): add portal placement script"
```

---

## Task 5: CSS stylesheet

**Files:**
- Create: `assets/level4-banner.css`

**Interfaces:**
- Consumes: the class names in Task 3's markup (`bw-l4-banner`, `bw-l4-icon`, `bw-l4-body`, `bw-l4-title`, `bw-l4-msg`, `bw-l4-cta`, `bw-l4-fine`).

- [ ] **Step 1: Write the stylesheet**

Create `assets/level4-banner.css` (amber/warning, everything scoped under `.bw-l4-banner`):

```css
.bw-l4-banner {
    display: flex;
    align-items: flex-start;
    gap: 16px;
    margin: 0 0 20px;
    padding: 18px 20px;
    border: 1px solid #f2dcae;
    border-left: 5px solid #d9982b;
    border-radius: 12px;
    background: #fff6e6;
    color: #6f4e12;
    font-size: 14.5px;
    line-height: 1.5;
}

.bw-l4-banner .bw-l4-icon {
    flex: none;
    width: 40px;
    height: 40px;
    color: #c9821b;
}

.bw-l4-banner .bw-l4-icon svg {
    display: block;
    width: 100%;
    height: 100%;
}

.bw-l4-banner .bw-l4-body {
    flex: 1;
    min-width: 0;
}

.bw-l4-banner .bw-l4-title {
    margin: 0 0 4px;
    font-size: 17px;
    font-weight: 700;
    line-height: 1.3;
    color: #5e400d;
}

.bw-l4-banner .bw-l4-msg {
    margin: 0;
    font-size: 14.5px;
}

.bw-l4-banner .bw-l4-cta {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    margin-top: 14px;
    padding: 9px 16px;
    border-radius: 8px;
    background: #c9821b;
    color: #fff;
    font-weight: 600;
    text-decoration: none;
}

.bw-l4-banner .bw-l4-cta:hover {
    filter: brightness(1.06);
}

.bw-l4-banner .bw-l4-fine {
    margin: 10px 0 0;
    font-size: 12px;
    opacity: 0.8;
}

@media (max-width: 560px) {
    .bw-l4-banner {
        flex-direction: column;
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add assets/level4-banner.css
git commit -m "feat(level4-banner): add amber banner styles"
```

---

## Task 6: Version bump + changelog

**Files:**
- Modify: `blueworx-datatalks-registration.php`
- Modify: `readme.txt`

- [ ] **Step 1: Bump the main plugin file to 1.6.0**

In `blueworx-datatalks-registration.php`:
- Change the header line `* Version: 1.5.1` to `* Version: 1.6.0`.
- Change `define('BLUEWORX_CLIENT_WSO_VERSION', '1.5.1');` to `define('BLUEWORX_CLIENT_WSO_VERSION', '1.6.0');`.

- [ ] **Step 2: Bump the readme stable tag**

In `readme.txt`, change `Stable tag: 1.5.1` to `Stable tag: 1.6.0`.

- [ ] **Step 3: Add the changelog entry**

In `readme.txt`, immediately after the `== Changelog ==` line and its blank line (before `= 1.5.1 =`), insert:

```
= 1.6.0 =
Portal (/portal/): referees enrolled in the Level 4 – Continental course who haven't completed it now see an amber notice at the top of the portal explaining they are not yet a Level 4 referee until they finish the course and receive their certificate, with a button through to the course. It hides automatically on completion, is never shown to admins, and can be toggled off under Courses / LearnDash in the Labs settings.

```

- [ ] **Step 4: Lint and commit**

Run: `php -l blueworx-datatalks-registration.php`
Expected: `No syntax errors detected`

```bash
git add blueworx-datatalks-registration.php readme.txt
git commit -m "chore(level4-banner): bump to 1.6.0 and update changelog"
```

---

## Task 7: Build the deployment zip

**Files:** none (runs the existing build script).

- [ ] **Step 1: Build the zip**

Run: `php bin/build-plugin-zip.php`
(If the zip extension is not enabled: `php -d extension=zip bin/build-plugin-zip.php`.)
Expected: `Built …/blueworx-client-wso.zip` with a file count that includes the two new `assets/level4-banner.*` files. The script overwrites the single fixed-name zip, so no stale zip remains.

- [ ] **Step 2: Confirm the new assets are packaged**

Run: `php -r "$z=new ZipArchive; $z->open(dirname(getcwd()).'/blueworx-client-wso.zip'); var_dump($z->locateName('blueworx-client-wso/assets/level4-banner.js') !== false, $z->locateName('blueworx-client-wso/assets/level4-banner.css') !== false);"`
Expected: `bool(true)` twice.

(No commit — the zip is a build artifact outside the repo.)

---

## Self-Review

**Spec coverage:**
- Config constants → Task 1. ✓
- Feature toggle (Courses / LearnDash, default on) → Task 1. ✓
- `BlueWorx_LearnDash` wiring + PHP gate + enqueue + markup → Task 3. ✓
- Fail-toward-hiding / function-guarded LearnDash / admin bypass → Task 3 (`maybe_enqueue_level4_banner`) + Task 2 (`should_show`). ✓
- Completion via `course_completed_{id}` meta → Task 3, Step 2. ✓
- Portal-home-only gate → Task 3, Step 3 (`is_portal_home`). ✓
- JS placement (main column after `.portal_header`, fallback to `.portal-body-container`, dedupe, observer + 10s timeout) → Task 4. ✓
- Amber styling, `bw-l4-` prefixed → Task 5. ✓
- Pure helper + unit test → Task 2. ✓
- Version bump 1.6.0 + changelog → Task 6. ✓
- Packaging (assets shipped, no build-script change) → Task 7 verifies. ✓

**Placeholder scan:** none — every code step shows the full content; no TBD/TODO/"handle edge cases".

**Type consistency:** `should_show(bool, bool, bool, bool): bool` is defined identically in Task 2 (method + test) and called with the same 4-arg shape in Task 3. Handle `blueworx-level4-banner`, global `window.blueworxLevel4.html`, element id `bw-l4-banner`, and the `bw-l4-*` classes match across Tasks 3/4/5. Config constant names match between Task 1 and Task 3.
