# Import & Audit WSO Code Snippets — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Port all 24 active WSO "Code Snippets" into the `blueworx-client-wso` plugin as per-snippet-toggleable, audited, hardened features tracked on a renamed "BlueWorx Labs" settings page.

**Architecture:** Mirror the existing plugin (plain `final` classes, one per domain, instantiated in the bootstrap, hooks wired in the constructor, settings in per-feature option arrays, `blueworx-switch` toggle UI). A central `BlueWorx_Feature_Registry` stores every snippet's on/off state; each domain class checks the registry before wiring its hooks. Cross-cutting logic (guarded ACF read, CSV hardening, cached `count_users()`, site config) lives in shared traits/classes so nothing is duplicated.

**Tech Stack:** PHP (WordPress plugin), no build step, no PHPUnit. Verification is `php -l` syntax checks, pure-PHP logic tests (with stubbed WP functions) for WordPress-independent units, a static-review checklist per task, and user staging smoke-tests at each phase checkpoint.

## Global Constraints

- **PHP floor 7.4** (`readme.txt: Requires PHP: 7.4`). Do NOT use PHP 8.0+ syntax: no `match`, constructor promotion, named args, nullsafe `?->`, `str_contains`/`str_starts_with`/`str_ends_with` (use `strpos`/`substr`). Typed properties, arrow fns, `??`, spread are fine.
- **Text domain:** `blueworx-client-wso` (every translatable string).
- **File preamble:** every PHP file starts with `if (!defined('ABSPATH')) { exit; }`; classes are `final`; no namespaces (match existing).
- **Constants already defined in the bootstrap:** `BLUEWORX_CLIENT_WSO_VERSION`, `BLUEWORX_CLIENT_WSO_FILE`, `BLUEWORX_CLIENT_WSO_DIR`, `BLUEWORX_CLIENT_WSO_URL`.
- **Preserve site-specific values BYTE-FOR-BYTE** as listed per snippet in the spec (`docs/superpowers/specs/2026-06-24-import-wso-code-snippets-design.md` §4) and in each source snippet file (`<scratchpad>/snippets/<id>-*.php`). This includes deliberate quirks: snippet 31 `'isle of man'` spacing, snippet 56 `Nederlands` spelling and `Panam_North`/`Panam_CS` casing, all ACF field names, page IDs, URLs, price IDs, role slugs, WP Data Tables view names, PSA OAuth params, course-ID map.
- **Every feature is gated by its registry toggle** (`BlueWorx_Feature_Registry::enabled('<slug>')`) checked before wiring hooks/shortcodes/routes. Defaults per spec §5: all ON except `report_tournament_export`, `federation_api`, `incomplete_redirect` (OFF).
- **Secure-by-default fixes** (agreed) are applied where flagged ⚠ in the spec; everything else preserves observable behaviour.
- **No new runtime dependencies.** Reuse WP core + the plugin's existing helpers/traits.
- **Version target 1.2.0.** Keep the header version, `BLUEWORX_CLIENT_WSO_VERSION`, and `readme.txt` `Stable tag` in sync; add a changelog entry; extend `uninstall.php` for new options/transients.
- **Source snippet files** (verbatim originals) live at:
  `C:/Users/LUKEMC~1/AppData/Local/Temp/claude/c--Users-LukeMcfarland-Documents-GitHub-blueworx-client-wso/4d6dc916-c3a9-437e-a74c-2553286de05c/scratchpad/snippets/`
  (referred to below as `<SNIPPETS>/`). If that path is gone, re-extract from `C:/Users/LukeMcfarland/Downloads/world-squash-officiating.code-snippets.json`.

---

## How to verify each task (no WP runtime)

Each port task ends with this cycle (substitute real paths):

1. `php -l <changed-file>` → `No syntax errors detected`.
2. Pure-logic tasks only: run the task's `php <test-file>` harness → all assertions print `OK`.
3. **Static-review checklist**

> **Unit-test convention:** production PHP files keep the standard guard `if (!defined('ABSPATH')) { exit; }` with **no** test-specific escape hatch. Pure-PHP test harnesses make the file loadable by declaring `define('ABSPATH', __DIR__);` (plus any required WP-function stubs) **before** the `require`. Where a task's code/test below still shows a `BLUEWORX_*_TEST` escape hatch, ignore it and apply this convention instead. (the task lists the specific items): values preserved verbatim; hooks/shortcodes/routes registered only when the toggle is enabled; every `get_field()`/`acf_form*()` guarded with `function_exists`; all dynamic output escaped (`esc_html`/`esc_url`/`esc_attr`); no `console.log`/debug `<script>` echoes; capability checks use real capabilities.
4. Commit.

Staging smoke-tests happen at phase checkpoints, not per task.

---

# Phase 0 — Foundation

Delivers the shared infrastructure every later phase consumes: site config, shared traits, the feature registry, and the renamed "BlueWorx Labs" page. After Phase 0 the page renders (with the existing always-on features locked and the 24 new toggles, inert until their modules land in later phases).

### Task 0.1: Site config constants

**Files:**
- Create: `includes/class-blueworx-config.php`
- Modify: `blueworx-datatalks-registration.php` (require the new file)

**Interfaces:**
- Produces: `BlueWorx_Config` with public constants used across modules:
  `HOST`, `PORTAL_URL`, `CUSTOMER_DASHBOARD_URL`, `PORTAL_LOGIN_PATH`, `CUSTOMER_DASHBOARD_PATH`, `REFEREE_PROFILE_URL`, `REGISTER_SUCCESS_URL`, `PSA_OAUTH_BASE`, `PSA_OAUTH_CLIENT_ID`, `SSO_BUTTON_SELECTOR`, `EXPORT_CAP`, and `acf_fields()` returning the field-name constants.

- [ ] **Step 1: Create the config class** (values copied verbatim from spec §4 Phase 3 / snippet files)

```php
<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Centralised site-specific configuration shared across BlueWorx Labs
 * modules. Values are copied verbatim from the original WSO code snippets
 * and MUST match the live site exactly.
 */
final class BlueWorx_Config
{
    public const HOST = 'https://worldsquashofficiating.com';
    public const PORTAL_URL = 'https://worldsquashofficiating.com/portal/';
    public const CUSTOMER_DASHBOARD_URL = 'https://worldsquashofficiating.com/customer-dashboard/';
    public const REFEREE_PROFILE_URL = 'https://worldsquashofficiating.com/portal/referee-profile/';
    public const REGISTER_SUCCESS_URL = 'https://worldsquashofficiating.com/customer-dashboard/register-success/';
    public const PORTAL_LOGIN_PATH = '/portal-login/';
    public const CUSTOMER_DASHBOARD_PATH = '/customer-dashboard/';

    public const PSA_OAUTH_BASE = 'https://account.psasquashtour.com/oauth/authorize';
    public const PSA_OAUTH_CLIENT_ID = 'M04EkdsDkt0IziiG9B7qRcULR-gev1HkTQAob3ggLY8';

    public const SSO_BUTTON_SELECTOR = '.mo_oauth_login_button_text_widget';

    /** Custom capability gating the reporting CSV exports. */
    public const EXPORT_CAP = 'export_wso_reports';
}
```

- [ ] **Step 2: Require it first in the bootstrap** — in `blueworx-datatalks-registration.php`, add immediately after the `require_once __DIR__ . '/includes/trait-blueworx-admin-settings-style.php';` line:

```php
require_once __DIR__ . '/includes/class-blueworx-config.php';
```

- [ ] **Step 3:** `php -l includes/class-blueworx-config.php` → no errors.
- [ ] **Step 4: Commit**

```bash
git add includes/class-blueworx-config.php blueworx-datatalks-registration.php
git commit -m "feat: add centralised BlueWorx site config constants"
```

### Task 0.2: Shared guarded ACF reader trait

**Files:**
- Create: `includes/trait-blueworx-acf-reader.php`
- Modify: `includes/class-blueworx-user-database.php` (use the trait, delete its private copies)
- Modify: `blueworx-datatalks-registration.php` (require the trait)
- Test: `<scratchpad>/tests/test-acf-reader.php`

**Interfaces:**
- Produces: trait `BlueWorx_Acf_Reader` with `protected function acf_user_value(int $user_id, string $field_name): string` and `protected function format_acf_value($value): string` — identical logic to the current `get_acf_value()`/`format_value()` in User Database (guard `function_exists('get_field')`, fall back to `get_user_meta`, format bool→Yes/No, scalars via `sanitize_text_field`, arrays via `wp_json_encode`).
- Consumed by: Tasks 2.x (ACF columns, role totals), 3.x (level-3 banner, incomplete redirect), 5.x (federation API).

- [ ] **Step 1: Write the failing pure-PHP test** (stubs WP functions, then includes the trait via an anonymous host class)

```php
<?php
// <scratchpad>/tests/test-acf-reader.php
define('ABSPATH', __DIR__);
$GLOBALS['__meta'] = [];
function get_user_meta($id, $key, $single = false) { return $GLOBALS['__meta'][$id][$key] ?? ''; }
function sanitize_text_field($s) { return trim(preg_replace('/[\r\n\t]+/', ' ', (string) $s)); }
function wp_json_encode($d, $f = 0) { return json_encode($d, $f); }
// get_field intentionally NOT defined → exercises the function_exists guard + meta fallback.

require __DIR__ . '/../../../<path-to-repo>/includes/trait-blueworx-acf-reader.php';

$host = new class { use BlueWorx_Acf_Reader; public function v($id,$f){return $this->acf_user_value($id,$f);} };

$GLOBALS['__meta'][7] = ['federation' => 'England', 'flag' => true, 'empty' => ''];
assert($host->v(7, 'federation') === 'England');
assert($host->v(7, 'flag') === 'Yes');     // bool true → "Yes"
assert($host->v(7, 'empty') === '');
assert($host->v(7, 'missing') === '');
echo "OK\n";
```

- [ ] **Step 2: Run it, expect failure** — `php <scratchpad>/tests/test-acf-reader.php` → fatal "trait not found" / file missing.

- [ ] **Step 3: Create the trait** (copy the exact bodies of `get_acf_value` and `format_value` from `class-blueworx-user-database.php:1169-1205`, renamed):

```php
<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Guarded ACF user-field reader shared across BlueWorx Labs modules. Reads
 * via ACF when available, falls back to user meta, and always returns a
 * sanitised scalar string.
 */
trait BlueWorx_Acf_Reader
{
    protected function acf_user_value(int $user_id, string $field_name): string
    {
        $value = null;

        if (function_exists('get_field')) {
            try {
                $value = get_field($field_name, 'user_' . $user_id);
            } catch (Throwable $exception) {
                $value = null;
            }
        }

        if ($value === null) {
            $value = get_user_meta($user_id, $field_name, true);
        }

        return $this->format_acf_value($value);
    }

    protected function format_acf_value($value): string
    {
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if ($value === null || $value === '') {
            return '';
        }

        if (is_scalar($value)) {
            return sanitize_text_field((string) $value);
        }

        $json = wp_json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $json ? $json : '';
    }
}
```

> Note: the test makes the file loadable by declaring `define('ABSPATH', __DIR__);` before the `require` (already shown in the Step 1 harness). The production file keeps the standard `if (!defined('ABSPATH')) { exit; }` guard — no test-specific escape hatch.

- [ ] **Step 4: Run the test, expect OK** — `php <scratchpad>/tests/test-acf-reader.php` → `OK`.

- [ ] **Step 5: Wire the trait into User Database** — in `class-blueworx-user-database.php`: add `use BlueWorx_Acf_Reader;` at the top of the class body; delete the private `get_acf_value()` (1169-1186) and `format_value()` (1188-1205); replace the one call site `$this->get_acf_value(...)` (line 716) with `$this->acf_user_value(...)`. Require the trait in the bootstrap before `class-blueworx-user-database.php`:

```php
require_once __DIR__ . '/includes/trait-blueworx-acf-reader.php';
```

- [ ] **Step 6:** `php -l` both changed files → no errors. Static check: User Database still resolves ACF values identically (same logic moved, one call site renamed).

- [ ] **Step 7: Commit**

```bash
git add includes/trait-blueworx-acf-reader.php includes/class-blueworx-user-database.php blueworx-datatalks-registration.php
git commit -m "refactor: extract guarded ACF reader into shared trait"
```

### Task 0.3: Shared CSV-export trait

**Files:**
- Create: `includes/trait-blueworx-csv-export.php`
- Modify: `includes/class-blueworx-user-database.php` (use the trait, delete its private `protect_csv_value`)
- Modify: `blueworx-datatalks-registration.php` (require the trait)
- Test: `<scratchpad>/tests/test-csv-export.php`

**Interfaces:**
- Produces: trait `BlueWorx_Csv_Export` with `protected function protect_csv_value($value): string` (exact copy of `class-blueworx-user-database.php:1207-1231`) and `protected function send_csv_download_headers(string $filename): void` (the `nocache_headers()` + `Content-Type`/`Content-Disposition` + `X-Content-Type-Options: nosniff` + `X-Robots-Tag: noindex` + memory/time-limit preamble extracted from `export_users()` 329-341, plus the UTF-8 BOM write helper `write_csv_bom($output)`).
- Consumed by: Tasks 4.x (reporting exports).

- [ ] **Step 1: Write the failing pure-PHP test for `protect_csv_value`**

```php
<?php
// <scratchpad>/tests/test-csv-export.php
define('ABSPATH', __DIR__);
require __DIR__ . '/../../../<path-to-repo>/includes/trait-blueworx-csv-export.php';
$h = new class { use BlueWorx_Csv_Export; public function p($v){return $this->protect_csv_value($v);} };
assert($h->p('England') === 'England');
assert($h->p('=SUM(A1)') === "'=SUM(A1)");
assert($h->p('+1') === "'+1");
assert($h->p('-1') === "'-1");
assert($h->p('@x') === "'@x");
assert($h->p("\t=evil") === "'\t=evil");   // leading tab
assert($h->p('') === '');
echo "OK\n";
```

- [ ] **Step 2: Run it, expect failure** (file missing).

- [ ] **Step 3: Create the trait** — copy `protect_csv_value` verbatim from User Database; add the headers/BOM helpers. Keep the standard `if (!defined('ABSPATH')) { exit; }` guard (the test defines `ABSPATH` before requiring).

```php
trait BlueWorx_Csv_Export
{
    protected function protect_csv_value($value): string
    {
        // ... exact body from class-blueworx-user-database.php:1207-1231 ...
    }

    protected function send_csv_download_headers(string $filename): void
    {
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex');

        if (function_exists('wp_raise_memory_limit')) {
            wp_raise_memory_limit('admin');
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(0); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_set_time_limit, Squiz.PHP.DiscouragedFunctions.Discouraged
        }
    }

    protected function write_csv_bom($output): void
    {
        // UTF-8 BOM so Excel opens the export with correct encoding.
        fwrite($output, "\xEF\xBB\xBF"); // phpcs:ignore WordPress.WP.AlternativeFunctions
    }
}
```

- [ ] **Step 4: Run the test, expect OK.**

- [ ] **Step 5: Wire into User Database** — add `use BlueWorx_Csv_Export;` to the class; delete its private `protect_csv_value()` (1207-1231); its `write_export_row()` already calls `$this->protect_csv_value(...)` so no further change. Require the trait in the bootstrap before User Database.

- [ ] **Step 6:** `php -l` changed files; static check: User Database export still maps each cell through `protect_csv_value`.

- [ ] **Step 7: Commit**

```bash
git add includes/trait-blueworx-csv-export.php includes/class-blueworx-user-database.php blueworx-datatalks-registration.php
git commit -m "refactor: extract CSV hardening into shared trait"
```

### Task 0.4: Cached `count_users()` helper trait

**Files:**
- Create: `includes/trait-blueworx-user-counts.php`
- Modify: `blueworx-datatalks-registration.php` (require it)
- Test: `<scratchpad>/tests/test-user-counts.php`

**Interfaces:**
- Produces: trait `BlueWorx_User_Counts` with `protected function cached_count_users(): array` — returns `count_users()` cached in transient `blueworx_labs_count_users` for 300s.
- Consumed by: Task 2.5 (role totals).

- [ ] **Step 1: Write the failing test** (stub `count_users`/transients; assert the underlying `count_users` is called once across two calls)

```php
<?php
define('ABSPATH', __DIR__);
$GLOBALS['__t'] = []; $GLOBALS['__calls'] = 0;
function get_transient($k){ return $GLOBALS['__t'][$k] ?? false; }
function set_transient($k,$v,$ttl){ $GLOBALS['__t'][$k]=$v; return true; }
function count_users(){ $GLOBALS['__calls']++; return ['total_users'=>3,'avail_roles'=>['administrator'=>1,'sc_customer'=>2]]; }
require __DIR__ . '/../../../<path-to-repo>/includes/trait-blueworx-user-counts.php';
$h = new class { use BlueWorx_User_Counts; public function c(){return $this->cached_count_users();} };
$a = $h->c(); $b = $h->c();
assert($a['avail_roles']['sc_customer'] === 2);
assert($GLOBALS['__calls'] === 1); // cached on the second call
echo "OK\n";
```

- [ ] **Step 2: Run, expect failure.**
- [ ] **Step 3: Create the trait**

```php
trait BlueWorx_User_Counts
{
    protected function cached_count_users(): array
    {
        $cached = get_transient('blueworx_labs_count_users');
        if (is_array($cached)) {
            return $cached;
        }

        $counts = count_users();
        $counts = is_array($counts) ? $counts : [];
        set_transient('blueworx_labs_count_users', $counts, 300);

        return $counts;
    }
}
```
(Keep the standard `if (!defined('ABSPATH')) { exit; }` guard; the test defines `ABSPATH` before requiring.)

- [ ] **Step 4: Run, expect OK.**
- [ ] **Step 5:** require in bootstrap; `php -l`.
- [ ] **Step 6: Commit**

```bash
git add includes/trait-blueworx-user-counts.php blueworx-datatalks-registration.php
git commit -m "feat: add cached count_users helper trait"
```

### Task 0.5: Feature registry

**Files:**
- Create: `includes/class-blueworx-feature-registry.php`
- Modify: `blueworx-datatalks-registration.php` (require it)
- Test: `<scratchpad>/tests/test-feature-registry.php`

**Interfaces:**
- Produces:
  - `BlueWorx_Feature_Registry::OPTION = 'blueworx_labs_features'`
  - `public static function definitions(): array` — ordered list of groups, each `['group'=>string,'page'=>string,'items'=>[ ['slug'=>string,'name'=>string,'description'=>string,'default'=>'1'|'0','lock'=>bool], ... ]]`. Includes the 24 snippet toggles (defaults per spec §5) AND the existing always-on features as `lock=true` rows.
  - `public static function enabled(string $slug): bool` — reads the option, falls back to the definition default; `lock` items always return true.
  - `public static function states(): array` — `slug => bool` for all non-locked items.
  - `public static function sanitize($input): array` — for `register_setting`.
- Consumed by: every domain class (gate hooks) and the BlueWorx Labs page (Task 0.6).

- [ ] **Step 1: Write the failing test** (stub `get_option`)

```php
<?php
define('ABSPATH', __DIR__);
$GLOBALS['__opt'] = [];
function get_option($k,$d=false){ return array_key_exists($k,$GLOBALS['__opt']) ? $GLOBALS['__opt'][$k] : $d; }
require __DIR__ . '/../../../<path-to-repo>/includes/class-blueworx-feature-registry.php';

// Default: cert_expiry ON, federation_api OFF, structural lock always on.
assert(BlueWorx_Feature_Registry::enabled('cert_expiry') === true);
assert(BlueWorx_Feature_Registry::enabled('federation_api') === false);
assert(BlueWorx_Feature_Registry::enabled('report_tournament_export') === false);
assert(BlueWorx_Feature_Registry::enabled('incomplete_redirect') === false);

// Stored override wins for non-locked items.
$GLOBALS['__opt']['blueworx_labs_features'] = ['cert_expiry' => '0', 'federation_api' => '1'];
assert(BlueWorx_Feature_Registry::enabled('cert_expiry') === false);
assert(BlueWorx_Feature_Registry::enabled('federation_api') === true);

// sanitize coerces to '1'/'0' for every known non-locked slug.
$clean = BlueWorx_Feature_Registry::sanitize(['cert_expiry' => 'on']);
assert($clean['cert_expiry'] === '1');
assert($clean['federation_api'] === '0');
echo "OK\n";
```

- [ ] **Step 2: Run, expect failure.**

- [ ] **Step 3: Create the registry.** Declare all 24 slugs grouped by module with the exact defaults below, plus locked rows for existing always-on features. (Keep the standard `if (!defined('ABSPATH')) { exit; }` guard; the test defines `ABSPATH` before requiring.)

Slugs, groups, defaults (default `'1'` unless noted):

| group | slug | default |
|---|---|---|
| LearnDash | `cert_expiry`, `assignment_uploads` | 1, 1 |
| User Profile & Admin | `acf_profile_form`, `user_list_css`, `acf_user_columns`, `hide_profile_fields`, `role_to_level`, `role_totals` | all 1 |
| Frontend | `author_redirect`, `hide_weglot_admin`, `country_tiers`, `hide_category`, `login_redirects`, `level3_banner`, `register_link`, `dashboard_button`, `sso_button_text` | all 1 |
| Frontend | `incomplete_redirect` | **0** |
| Reporting | `report_user_export`, `report_continent_export`, `report_buttons` | 1, 1, 1 |
| Reporting | `report_tournament_export` | **0** |
| API | `federation_api` | **0** |
| Email | `disable_password_emails` | 1 |

Use this shape for `definitions()`; `enabled()`/`states()`/`sanitize()` derive from it:

```php
final class BlueWorx_Feature_Registry
{
    public const OPTION = 'blueworx_labs_features';

    public static function definitions(): array
    {
        return [
            [
                'group' => 'Courses / LearnDash',
                'page'  => 'Courses',
                'items' => [
                    ['slug' => 'cert_expiry', 'name' => 'Certificate expiry shortcode', 'description' => 'Provides the [cert_expire] shortcode for LearnDash certificate dates.', 'default' => '1', 'lock' => false],
                    ['slug' => 'assignment_uploads', 'name' => 'Assignment uploads on profile', 'description' => 'Lists a user\'s LearnDash assignment uploads on their admin profile.', 'default' => '1', 'lock' => false],
                ],
            ],
            // ... remaining groups, one item per slug in the table above ...
            [
                'group' => 'Always on',
                'page'  => 'Structural',
                'items' => [
                    ['slug' => 'customer_role', 'name' => 'SureCart customer role', 'description' => 'Keeps the sc_customer role on every user.', 'default' => '1', 'lock' => true],
                    ['slug' => 'staff_ordering', 'name' => 'Staff drag ordering & display order', 'description' => 'Drag-and-drop staff ordering and front-end order.', 'default' => '1', 'lock' => true],
                    ['slug' => 'level_4_guard', 'name' => 'Level 4/5 upgrade guard', 'description' => 'Blocks unapproved Level 4/5 upgrades.', 'default' => '1', 'lock' => true],
                    ['slug' => 'user_database', 'name' => 'User Database', 'description' => 'Standalone user intelligence table, CSV export and SureCart snapshot.', 'default' => '1', 'lock' => true],
                    ['slug' => 'datatalks_history', 'name' => 'Signed API history', 'description' => 'AWS SigV4 signed DataTalks pushes with rolling history.', 'default' => '1', 'lock' => true],
                ],
            ],
        ];
    }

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
```

- [ ] **Step 4: Run the test, expect OK.** (Fill in all 24 items so the asserted slugs resolve.)
- [ ] **Step 5:** require in bootstrap (before the WSO Enhancements class); `php -l`.
- [ ] **Step 6: Commit**

```bash
git add includes/class-blueworx-feature-registry.php blueworx-datatalks-registration.php
git commit -m "feat: add BlueWorx Labs feature registry with per-snippet toggles"
```

### Task 0.6: Rename page to "BlueWorx Labs" + render the toggle registry

**Files:**
- Modify: `includes/class-blueworx-wso-enhancements.php` (page title/menu/h1; replace static inventory with the registry form; register the registry setting)

**Interfaces:**
- Consumes: `BlueWorx_Feature_Registry::definitions()/states()/sanitize()`.

- [ ] **Step 1: Rename the page** — in `add_settings_page()` (185-191) change the page title and menu title args from `'WSO Enhancements'` to `'BlueWorx Labs'`; in `render_settings_page()` change `<h1>WSO Enhancements</h1>` (230) to `<h1>BlueWorx Labs</h1>`. Keep the slug `blueworx-wso-enhancements` and the `manage_options` cap unchanged.

- [ ] **Step 2: Register the registry setting** — in `register_settings()` (199-206) add:

```php
register_setting(
    'blueworx_labs_features',
    BlueWorx_Feature_Registry::OPTION,
    [BlueWorx_Feature_Registry::class, 'sanitize']
);
```

- [ ] **Step 3: Replace the static "Plugin functions" inventory** — replace the `get_function_inventory()` rendering block (271-310) with a form that renders grouped toggles from the registry. Each non-locked item is a `blueworx-switch` checkbox named `BlueWorx_Feature_Registry::OPTION . '[' . $slug . ']'`, checked when its state is true; locked items render a disabled, checked switch with an "Always on" status (reuse the existing `.blueworx-fn-*`/`.blueworx-switch` markup from lines 280-307 and 246-265). Wrap in `<form method="post" action="options.php"><?php settings_fields('blueworx_labs_features'); ?> ... <?php submit_button('Save Changes'); ?></form>`.

```php
<div class="blueworx-settings-shell">
    <div class="blueworx-panel">
        <div class="blueworx-panel-header">
            <div>
                <h2>Plugin functions</h2>
                <p>Every feature BlueWorx Labs adds to this site. Toggle optional features on or off.</p>
            </div>
        </div>
        <div class="blueworx-panel-body">
            <form method="post" action="options.php">
                <?php settings_fields('blueworx_labs_features'); ?>
                <?php foreach (BlueWorx_Feature_Registry::definitions() as $group) : ?>
                    <div class="blueworx-fn-group">
                        <div class="blueworx-fn-group-head">
                            <h3><?php echo esc_html($group['group']); ?></h3>
                            <span><?php echo esc_html($group['page']); ?></span>
                        </div>
                        <ul class="blueworx-fn-list">
                            <?php foreach ($group['items'] as $item) :
                                $locked = !empty($item['lock']);
                                $on = $locked ? true : BlueWorx_Feature_Registry::enabled($item['slug']);
                                $field = BlueWorx_Feature_Registry::OPTION . '[' . $item['slug'] . ']';
                            ?>
                                <li>
                                    <div class="blueworx-fn-text">
                                        <strong><?php echo esc_html($item['name']); ?></strong>
                                        <span><?php echo esc_html($item['description']); ?></span>
                                    </div>
                                    <label class="blueworx-switch" aria-label="<?php echo esc_attr($item['name']); ?>">
                                        <input type="checkbox" name="<?php echo esc_attr($field); ?>" value="1" <?php checked($on); ?> <?php disabled($locked); ?>>
                                        <span class="blueworx-switch-slider"></span>
                                    </label>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
                <?php submit_button('Save Changes'); ?>
            </form>
        </div>
    </div>
</div>
```

- [ ] **Step 4: Delete the now-unused `get_function_inventory()` method** (315-405). (Its data is superseded by the registry.)

- [ ] **Step 5:** `php -l includes/class-blueworx-wso-enhancements.php`. Static check: page renders, slug unchanged, registry setting registered under group `blueworx_labs_features`, locked rows disabled+checked.

- [ ] **Step 6: Commit**

```bash
git add includes/class-blueworx-wso-enhancements.php
git commit -m "feat: rename settings page to BlueWorx Labs and render feature toggle registry"
```

**Phase 0 checkpoint:** Activate on staging; confirm the page now reads "BlueWorx Labs", shows grouped toggles (24 optional + locked always-on rows), and saving persists `blueworx_labs_features`. No feature behaviour has changed yet.

---

# Phase 1 — Courses / LearnDash

**New file:** `includes/class-blueworx-learndash.php` (instantiated in the bootstrap once both tasks land).

### Task 1.1: Certificate-expiry shortcode (snippet 06)

**Files:**
- Create: `includes/class-blueworx-learndash.php`
- Modify: `blueworx-datatalks-registration.php`
- Test: `<scratchpad>/tests/test-cert-expiry.php`

**Interfaces:**
- Produces: `BlueWorx_LearnDash` with constructor that registers `[cert_expire]` only when `BlueWorx_Feature_Registry::enabled('cert_expiry')`; method `render_cert_expire(array $atts, ?string $content): string`.

- [ ] **Step 1: Write the failing pure-logic test** for the date computation (stub `do_shortcode`, `shortcode_atts`)

```php
<?php
define('ABSPATH', __DIR__);
function shortcode_atts($d,$a){ return array_merge($d, is_array($a)?$a:[]); }
function do_shortcode($c){ return $GLOBALS['__inner']; }   // simulate inner [courseinfo]
require __DIR__ . '/../../../<path-to-repo>/includes/class-blueworx-learndash.php';
$o = new BlueWorx_LearnDash(true); // test-mode ctor that skips add_shortcode (see step 3)
$GLOBALS['__inner'] = '2023-06-01';
assert($o->render_cert_expire(['offset'=>'+2 years','format'=>'Y-m-d'], 'x') === '2025-06-01');
$GLOBALS['__inner'] = '';                 // empty completion → empty out
assert($o->render_cert_expire(['offset'=>'+2 years','format'=>'M j, Y'], 'x') === '');
$GLOBALS['__inner'] = 'not-a-date';       // unparseable → empty (hardened)
assert($o->render_cert_expire(['offset'=>'+2 years','format'=>'M j, Y'], 'x') === '');
echo "OK\n";
```

- [ ] **Step 2: Run, expect failure.**

- [ ] **Step 3: Implement** the class. Preserve the snippet 06 attributes/defaults (`offset` default `''`→ but documented `+2 years`; `format` default `'M j, Y'`). Harden: `strtotime($content)` false → return `''` (so inactive LearnDash can't emit a 1970 date). Use bare `date()` (NOT `wp_date()`) to stay byte-identical to the original. Read `<SNIPPETS>/06-courses-page-add-wso-certificate-expiry-snippet.php` for the exact original.

```php
final class BlueWorx_LearnDash
{
    public function __construct(bool $test_mode = false)
    {
        if ($test_mode) {
            return;
        }
        if (BlueWorx_Feature_Registry::enabled('cert_expiry')) {
            add_shortcode('cert_expire', [$this, 'render_cert_expire']);
        }
        if (BlueWorx_Feature_Registry::enabled('assignment_uploads')) {
            add_action('show_user_profile', [$this, 'render_user_assignments']);
            add_action('edit_user_profile', [$this, 'render_user_assignments']);
        }
    }

    public function render_cert_expire($atts, $content = null): string
    {
        $atts = shortcode_atts(['offset' => '+2 years', 'format' => 'M j, Y'], $atts);
        $resolved = trim((string) do_shortcode((string) $content));
        if ($resolved === '') {
            return '';
        }
        $timestamp = strtotime($resolved);
        if ($timestamp === false) {
            return '';
        }
        $expiry = strtotime($atts['offset'], $timestamp);
        if ($expiry === false) {
            return '';
        }
        return date($atts['format'], $expiry); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- byte-identical to original snippet
    }

    // render_user_assignments added in Task 1.2
}
```
(Keep the standard `if (!defined('ABSPATH')) { exit; }` guard; the test defines `ABSPATH` before requiring. The test-mode constructor flag lets the test skip `add_shortcode`/`add_action`.)

> Original snippet used `$atts['offset']`/`$atts['format']` with documented example `+2 years` / `M j, Y`; using those as `shortcode_atts` defaults preserves output when authors pass them and removes undefined-index notices when they don't.

- [ ] **Step 4: Run the test, expect OK.**
- [ ] **Step 5:** `php -l`. (Bootstrap wiring happens in Task 1.2's commit to avoid a half-built class instantiation.)
- [ ] **Step 6: Commit**

```bash
git add includes/class-blueworx-learndash.php
git commit -m "feat: port WSO certificate-expiry shortcode (snippet 06)"
```

### Task 1.2: Assignment uploads on profile (snippet 40)

**Files:**
- Modify: `includes/class-blueworx-learndash.php` (add `render_user_assignments`)
- Modify: `blueworx-datatalks-registration.php` (require + instantiate `BlueWorx_LearnDash`)

**Interfaces:**
- Consumes: `BlueWorx_Feature_Registry::enabled('assignment_uploads')` (already gated in the constructor from Task 1.1).
- Produces: `public function render_user_assignments(WP_User $user): void`.

- [ ] **Step 1: Implement** `render_user_assignments` preserving snippet 40 behaviour: `manage_options` gate, query `sfwd-assignment` posts authored by `$user->ID`, print `<h2>User Assignments</h2>` + `<ul>` of `get_edit_post_link()` links with `esc_url`/`esc_html`. Add `rel="noopener noreferrer"` to the `target="_blank"` link; add `'no_found_rows' => true`. Keep `posts_per_page => -1` (preserves behaviour). Read `<SNIPPETS>/40-learndash-show-assignment-uploads-on-profile.php`.

```php
public function render_user_assignments($user): void
{
    if (!current_user_can('manage_options') || !($user instanceof WP_User)) {
        return;
    }

    $assignments = get_posts([
        'post_type'      => 'sfwd-assignment',
        'posts_per_page' => -1,
        'post_status'    => 'any',
        'author'         => $user->ID,
        'no_found_rows'  => true,
    ]);

    if (empty($assignments)) {
        return;
    }

    echo '<h2>' . esc_html__('User Assignments', 'blueworx-client-wso') . '</h2>';
    echo '<ul>';
    foreach ($assignments as $assignment) {
        $edit_link = get_edit_post_link($assignment->ID);
        if (!$edit_link) {
            continue;
        }
        echo '<li><a href="' . esc_url($edit_link) . '" target="_blank" rel="noopener noreferrer">'
            . esc_html(get_the_title($assignment)) . '</a></li>';
    }
    echo '</ul>';
}
```

- [ ] **Step 2: Wire the bootstrap** — in `blueworx-datatalks-registration.php` add `require_once __DIR__ . '/includes/class-blueworx-learndash.php';` with the other requires and `new BlueWorx_LearnDash();` with the other instantiations.

- [ ] **Step 3:** `php -l` both files. Static check: gated by toggle; output escaped; `manage_options` enforced.

- [ ] **Step 4: Commit**

```bash
git add includes/class-blueworx-learndash.php blueworx-datatalks-registration.php
git commit -m "feat: port LearnDash assignment uploads on profile (snippet 40)"
```

**Phase 1 checkpoint:** Staging — `[cert_expire]` renders expiry dates; a user with assignments shows the "User Assignments" list on their admin profile; toggling either feature off removes it.

---

# Phase 2 — User Profile & Admin

**New file:** `includes/class-blueworx-user-screen.php` (admin user-list/profile tweaks + front-end ACF form). Uses `BlueWorx_Acf_Reader`, `BlueWorx_User_Counts`. New assets: `assets/user-screen.css`, `assets/role-to-level.js`, `assets/acf-profile-form.js`.

Each task gates on its registry slug, ports the source snippet verbatim except the listed changes, then `php -l` + static checklist + commit. Source files: `<SNIPPETS>/09,15,16,21,22,29-*.php`. Spec detail: §4 Phase 2.

### Task 2.1: Scaffold the class + front-end ACF profile form (snippet 09)
- Create `class-blueworx-user-screen.php` with `use BlueWorx_Acf_Reader, BlueWorx_User_Counts;` and a constructor that gates each of the six features by its slug. Wire bootstrap (require + `new BlueWorx_User_Screen();`).
- Port 09: `[my_acf_user_form field_group="<id>"]`; guard `acf_form_head()`/`acf_form()` with `function_exists`; only call `acf_form_head()` when the queried post contains the shortcode (`has_shortcode( get_post_field('post_content', get_queried_object_id()), 'my_acf_user_form')`); enqueue the required-field-alert JS as `assets/acf-profile-form.js` via `wp_enqueue_script` + `wp_add_inline_script` (drop the two empty `acf.addAction` no-ops); preserve tag, `field_group` int cast, submit label "Update Profile", `?updated=true` redirect, and the `.acf-field[data-required="1"]`/`.acf-label label` JS selectors.
- Verify: `php -l`; static checklist (ACF guarded, JS enqueued not echoed, values preserved). Commit.

### Task 2.2: Users-list CSS (snippet 15)
- Create `assets/user-screen.css` with the snippet-15 `<style>` body **verbatim** (column widths, SureMembers/bulk-action hides, the four `#acf-field_*` keys). Enqueue via `admin_enqueue_scripts` gated to `$hook === 'users.php'` and `enabled('user_list_css')`. Add a code comment flagging the brittle `#acf-field_*` keys.
- Verify + commit.

### Task 2.3: ACF columns on Users list (snippet 16)
- Add `manage_users_columns` (Federation/Latest Course) + `manage_users_custom_column` populated via `$this->acf_user_value($user_id, 'federation'|'latest_course')` (trait → guarded + **escaped** — fixes the stored-XSS gap; output `esc_html`). Gate `enabled('acf_user_columns')`.
- Verify (static: output escaped, ACF guarded via trait) + commit.

### Task 2.4: Hide profile elements + role nav (snippet 21)
- Append the two snippet-21 CSS blocks to `assets/user-screen.css` **verbatim** (`:nth-child` profile selectors; `.subsubsub` role-nav selectors). Enqueue the profile rules gated to `profile.php`/`user-edit.php` and the nav rules to `users.php`, under `enabled('hide_profile_fields')`. Comment the `:nth-child` brittleness.
- Verify + commit.

### Task 2.5: Role→Level relabel (snippet 22) + role totals (snippet 29)
- Port 22: register the `gettext` filter `'Role'`→`'Level'` **scoped** to `is_admin()` + the `'default'` text domain (so it doesn't clobber unrelated strings); create `assets/role-to-level.js` doing a one-shot relabel on `DOMContentLoaded` with a `MutationObserver` that disconnects after the first match (replacing the 1s `setInterval`), enqueued on `profile.php`/`user-edit.php`. Preserve the mapping and the `#your-profile > table:nth-child(8) ...` selector. Gate `enabled('role_to_level')`.
- Port 29: `views_users` filter adding the verbatim role→label map (+`non_sc_customer`→"Non User", link `sc_customer_exclude=1`); **hoist `count_users()` out of the loop** using `$this->cached_count_users()`; for `non_sc_customer` derive from totals where possible or run the prepared+annotated `$wpdb` query (mirror `emails_to_user_ids()` annotations); `esc_url`/`esc_html` all output. Gate `enabled('role_totals')`. Keep the dead `sc_customer_exclude=1` link target as-is.
- Optional pure test: a `country`/role-count helper is not pure here (WP-coupled) → static review only.
- Verify (`php -l`; static: count_users hoisted; output escaped; values verbatim) + commit (one commit per snippet: `role_to_level`, then `role_totals`).

**Phase 2 checkpoint:** Staging — Users list shows Federation/Latest Course columns and per-role totals; "Role" reads "Level"; hidden profile/bulk elements gone; `[my_acf_user_form]` saves ACF (and triggers DataTalks sync). Each toggle flips its feature. With ACF disabled, no fatals.

---

# Phase 3 — Frontend display & redirects

**New file:** `includes/class-blueworx-frontend.php` (uses `BlueWorx_Acf_Reader`, `BlueWorx_Config`). New assets: `assets/sso-button-text.js`. Source: `<SNIPPETS>/27,30,31,48,52,53,59,61,62,63-*.php`. Spec: §4 Phase 3.

### Task 3.1: Scaffold + simple display tweaks (snippets 27, 48, 30)
- Create `class-blueworx-frontend.php` with `use BlueWorx_Acf_Reader;`, constructor gating all ten Phase-3 features by slug; wire bootstrap.
- 27 `author_redirect`: `template_redirect` → `is_author()` → `wp_safe_redirect(home_url(), 301); exit;`.
- 48 `hide_category`: `get_the_archive_title` filter → `single_cat_title('', false)` on `is_category()`.
- 30 `hide_weglot_admin`: add `#weglot-switcher-1{display:none!important;}` to enqueued admin CSS (reuse the admin-settings stylesheet or a small admin enqueue) gated to admin; drop the redundant `is_admin()`.
- Verify + commit.

### Task 3.2: Country tiers (snippet 31)
- Port the `body_class` filter adding `tier-1/2/3` from `HTTP_X_FORWARDED_COUNTRY`, default `tier-1`. Move the three country lists into a class constant declared once (copy **verbatim**, incl. `'isle of man'`). Drop the `array_map('strtolower')` on already-lowercase literals. **Remove** the `wp_head` `console.log` debug block. Add a comment that the header is client-spoofable.
- Pure test `<scratchpad>/tests/test-country-tier.php`: assert `resolve_tier('france')==='tier-1'`, `resolve_tier('india')==='tier-2'`, `resolve_tier('kenya')==='tier-3'`, `resolve_tier('')==='tier-1'`, `resolve_tier('atlantis')==='tier-1'`. (Implement the lookup as a pure `private function resolve_tier(string $country): string` so it is testable.)
- Verify (test OK; `php -l`; lists verbatim; no console.log) + commit.

### Task 3.3: Login redirects (snippet 52)
- Port the `template_redirect` redirects using `BlueWorx_Config` paths/URLs. **Delete** the `<script>console.log(...)</script>` blocks (they leak user roles). Normalise URI via `strtok(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), '?')`. Use `wp_safe_redirect`. Gate `login_redirects`.
- Verify (static: no debug output; redirects intact; config used) + commit.

### Task 3.4: Level-3 banner (snippet 53)
- Port `[acf_show_user field="..."]…[/acf_show_user]`: logged-in + role `wso_level_3` + ACF field `!== 'Passed'` (case-sensitive) → `do_shortcode($content)`, else `''`. Read the ACF value via `$this->acf_user_value()` (trait → guarded + meta fallback — fixes the fatal-without-ACF defect). `sanitize_key()` the `field` attribute. Constants for role/sentinel. Gate `level3_banner`.
- Verify (static: ACF guarded via trait; role/sentinel verbatim) + commit.

### Task 3.5: Register link + dashboard button (snippets 59, 61)
- 59 `register_link`: `[wso_register_link]`, logged-out only, build the PSA OAuth URL from `BlueWorx_Config` (base, client_id, `redirect_uri`=`REGISTER_SUCCESS_URL`, `response_type=code&prompt=signup`), `esc_url`. Verbatim params.
- 61 `dashboard_button`: `[wso_dashboard_button]`, logged-in only, link `BlueWorx_Config::PORTAL_URL`, **verbatim** markup/classes (`uicore-cta-wrapper`, `uicore-btn uicore-inverted`, `elementor-button-text`).
- Verify + commit.

### Task 3.6: Redirect incomplete users (snippet 62)
- Port the `template_redirect` gate + `[profile_completion_banner]`. Required ACF fields `federation/country/date_of_birth/gender` read via `$this->acf_user_value()` (guarded). ⚠ Replace `current_user_can('administrator')` bypass with `current_user_can('manage_options')`. Memoise completeness per request (static cache keyed by user id). `wp_unslash` the URI; `wp_safe_redirect` to `BlueWorx_Config::REFEREE_PROFILE_URL`. **Default OFF** (slug `incomplete_redirect`). Skip on admin/AJAX/REST/logged-out.
- Verify (static: ACF guarded; manage_options bypass; memoised; default off) + commit.

### Task 3.7: SSO button text (snippet 63)
- Create `assets/sso-button-text.js` from the snippet body **minus** the `console.*` calls, and add a `MutationObserver` disconnect/timeout so it can't observe the whole document indefinitely; keep selector `BlueWorx_Config::SSO_BUTTON_SELECTOR` and the `'SSO'` literal. Enqueue/print in the front-end `<head>` (e.g. `wp_enqueue_script` with `wp_scripts()->add_data` for head, or `wp_print_scripts`) gated to `sso_button_text` and front-end only.
- Verify (static: no console.*; observer disconnects; front-end head only) + commit.

**Phase 3 checkpoint:** Staging — author pages 301 to home; "Category:" prefix gone; Weglot switcher hidden in admin; body gets correct `tier-*`; login redirects work with no debug output; Level-3 banner shows for unpassed `wso_level_3` users; register/dashboard shortcodes render per auth state; SSO button text drops "SSO"; enabling `incomplete_redirect` forces profile completion. ACF off → no fatals.

---

# Phase 4 — Reporting

**New file:** `includes/class-blueworx-reporting.php` (`use BlueWorx_Csv_Export, BlueWorx_Acf_Reader;`). Unifies the three exports on snippet 56's hardened pattern. Source: `<SNIPPETS>/32,33,36,56-*.php`. Spec: §4 Phase 4.

### Task 4.1: Export capability + region map + scaffold
- Create the class; register the `export_wso_reports` capability on the administrator and `author` roles via an activation routine (add to plugin activation; also add the cap if missing on `admin_init` as a safety net). Add the snippet-56 region map as a class constant **verbatim** (`africa/asia/europe/oceania/panam_north/panam_cs` + labels + country lists, incl. `Nederlands`, `Panam_*` casing, comma-named countries). Wire bootstrap.
- Pure test `<scratchpad>/tests/test-region.php`: `region_for_country('France')==='europe'`, `region_for_country('Canada')==='panam_north'`, `region_for_country('Nederlands')==='europe'`, unknown → `''`. (Implement `private function region_for_country(string $c): string` pure.)
- Verify (test OK; map verbatim) + commit.

### Task 4.2: Unified secure export engine
- Implement one private `stream_report_csv(string $view, string $filter_column, ?array $filter_values, string $filename): void` using the `BlueWorx_Csv_Export` trait: `current_user_can(EXPORT_CAP)` (or the region-scoped check for continent), nonce check, per-user 60s rate-limit transient `wso_export_rl_<id>`, `send_csv_download_headers()`, `write_csv_bom()`, **batched** `WP_User`-style streaming from the WP Data Tables view via `$wpdb` with the prepared `IN()` idiom (mirror `emails_to_user_ids()` annotations), every cell through `protect_csv_value()`, `exit`.
- Verify (`php -l`; static: nonce+cap+rate-limit+BOM+nosniff+noindex+protect_csv_value all present) + commit.

### Task 4.3: Course (32) + Tournament (33) endpoints
- 32 `report_user_export`: `admin_post`/`admin_post_nopriv`? No — require auth: register `admin_post_blueworx_export_courses` (logged-in only) → `stream_report_csv('WSO_Course_Reporting','Country', country filter, 'data_export_<country|all>_F_Y.csv')`. ⚠ capability `EXPORT_CAP` (replaces the role-as-cap bug). Preserve view/column/filename.
- 33 `report_tournament_export` (**default OFF**): `admin_post_blueworx_export_tournament` → `stream_report_csv('WSO_Tournament_Reporting','Tournament Accreditation', accreditation filter, 'tournament_export_..._F_Y.csv')`. ⚠ now requires auth + `EXPORT_CAP` (closes the public leak). Preserve view/column/filename.
- Verify + commit (one per endpoint).

### Task 4.4: Continent endpoint (56) + dashboard buttons (36, 56 button)
- 56 `report_continent_export`: `admin_post_blueworx_export_region` → validate `export_region` against the region map, ⚠ **scope to the caller's own resolved region** (or `EXPORT_CAP` for admins), nonce `wso_export`, then `stream_report_csv('WSO_Course_Reporting','Country', region country list, 'data_export_<label>_F_Y.csv')`. Preserve region keys/labels/filename.
- Buttons `report_buttons`: one shortcode set unifying snippet 36 (`user_reporting_shortcode`) and 56's button (`continent_reporting_shortcode`). Read `country` via `$this->acf_user_value()` (guarded). Build URLs with `admin_url('admin-post.php')` + `add_query_arg` + `wp_nonce_url`/`_wpnonce` matching the endpoints. Preserve tags, link text "Download User Report", Elementor classes.
- Verify (static: continent scoped to caller; buttons carry nonce + correct cap audience; ACF guarded) + commit.

**Phase 4 checkpoint:** Staging — exports require login + the export capability; tournament export no longer public; continent export limited to the caller's region; buttons download correctly with nonces; CSV cells with leading `=`/`+`/`-`/`@`/tab are apostrophe-protected; `report_tournament_export` stays off until enabled.

---

# Phase 5 — Federation API

**New file:** `includes/class-blueworx-federation-api.php` (`use BlueWorx_Acf_Reader;`). Source: `<SNIPPETS>/41-*.php`. Spec: §4 Phase 5. **Default OFF.**

### Task 5.1: `wso/v1/user-by-id` endpoint
- Register `rest_api_init` → `register_rest_route('wso/v1', '/user-by-id', [...])` only when `enabled('federation_api')`. ⚠ `permission_callback` = `current_user_can('manage_options')` (replaces `current_user_can('administrator')`). Lookup order `national_governing_body_id`→`psa_membership_id`→`psa_membership_id_2025`; return display name + ACF fields via `$this->acf_user_value()` (guarded). Course-progress: move the external host to a constant/option (default the verbatim `worldsquashofficiating.com` URL); ⚠ replace the caller `Authorization`-header passthrough with a server-held credential option (only fall back to current behaviour if none configured). Preserve namespace/route, all meta keys, the verbatim course-ID→name map, transient key + 300s TTL. Validate ID input format; don't cache the course-progress error branch.
- Pure test `<scratchpad>/tests/test-course-map.php`: assert `course_name('3282')==='WSO Level 3 – National'` and unknown id → original id. (Implement `private function course_name(string $id): string` pure over the constant map.)
- Verify (test OK; `php -l`; static: manage_options; ACF guarded; no header passthrough; values verbatim; default OFF) + commit. Wire bootstrap.

**Phase 5 checkpoint:** Staging — with `federation_api` enabled and an admin session, `GET /wp-json/wso/v1/user-by-id?psa_membership_id=…` returns the user record; anonymous/non-admin gets 401/403; disabled by default.

---

# Phase 6 — Email + release

### Task 6.1: Suppress password emails (snippet 57)
**Files:** Modify `includes/class-blueworx-wso-enhancements.php`.
- On `init`, when `enabled('disable_password_emails')`, add `add_filter('send_password_change_email','__return_false')`, `add_filter('send_email_change_email','__return_false')`, `add_filter('retrieve_password_notification_email','__return_false')`, and `remove_action('after_password_reset','wp_password_change_notification')`. (Late `init` registration for load-order safety; keep `__return_false`.)
- Verify (`php -l`; static: gated; registered on init) + commit.

### Task 6.2: Release housekeeping
**Files:** `blueworx-datatalks-registration.php`, `readme.txt`, `uninstall.php`.
- Bump version to **1.2.0** in the plugin header, `BLUEWORX_CLIENT_WSO_VERSION`, and `readme.txt` `Stable tag`; add a `= 1.2.0 =` changelog entry summarising the snippet import + secure-by-default fixes.
- Extend `uninstall.php`: add `'blueworx_labs_features'` and any new option(s) to `$blueworx_options`; add `delete_transient('blueworx_labs_count_users');` and a cleanup loop for `wso_export_rl_*` / `wso_userdata_*` transients (documented best-effort).
- Verify (`php -l` all PHP files via a loop; versions in sync) + commit.

### Task 6.3: Final lint pass (presented, not auto-fixed)
- Run `php -l` over every PHP file. If a PHPCS/WordPress-coding-standards tool is available, run it once and **present** findings to the user per the user's linting rule (do not auto-fix in a loop). Commit only after the user decides.

**Phase 6 checkpoint / release:** Full staging smoke-test across all toggles; then build the deployment zip per the WordPress-plugin deployment rule (bump done, zip at `<plugin-parent-dir>/blueworx_client_wso.zip`, remove older zips).

---

## Self-review notes (coverage check)

- All 24 snippets mapped to a task (Phase 1: 06,40 · Phase 2: 09,15,16,21,22,29 · Phase 3: 27,30,31,48,52,53,59,61,62,63 · Phase 4: 32,33,36,56 · Phase 5: 41 · Phase 6: 57). ✓
- Page rename + per-snippet toggles: Task 0.5/0.6. ✓
- Fold overlaps: ACF reader trait (0.2) used by 16/29/53/62/41; CSV trait (0.3) by reporting; cached count_users (0.4) by 29; Level-4 pattern reused conceptually by 53/62. ✓
- Secure-by-default ⚠ items: 33 (4.3), 56 (4.4), 32/36 cap (4.3/4.4), 41 (5.1), 62 (3.6). ✓
- Defaults OFF: 33, 41, 62 encoded in the registry (0.5). ✓
- Verification adapted to no-WP-runtime: `php -l` + pure-logic tests (acf reader, csv, counts, registry, cert-expiry, country tier, region, course map) + static checklists + staging checkpoints. ✓
- Version/readme/uninstall + zip: Task 6.2/6.3 + checkpoint. ✓
