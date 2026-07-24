# User Database Role Scoping and Report Buttons Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Open `/wso-user-database/` to WSO Reps with every data path scoped to their own country, and add one-click report download buttons for the three legacy CSV exports.

**Architecture:** A new `BlueWorx_Report_Scope` class resolves, once per request, what the current viewer may see (`can_view`, `is_unrestricted`, `country`, `region`). Every data path — page gate, both ajax handlers, the user CSV export, the distinct-value scan, the user count, and the three report endpoints — asks it rather than restating the rule. The region map moves onto that class so `BlueWorx_Reporting` and the User Database share one copy.

**Tech Stack:** PHP 7.4-compatible WordPress plugin code (no typed properties, no `readonly`), vanilla ES6 browser JS, plain CSS. Tests are standalone PHP `assert()` scripts run with `php <file>` — there is no PHPUnit in this repo.

## Global Constraints

- Text domain is `blueworx-client-wso` (hyphenated) in every `__()` / `esc_html__()` call. Never the underscore folder name.
- PHP 7.4 compatible: no typed properties, no `readonly`, no enums, no `match`.
- Every new/changed PHP file must pass `php -l`.
- Tests live in `.superpowers/sdd/tests/` as plain `assert()` scripts using absolute `require` paths, matching the existing files there.
- Pure decision logic must be static and free of WordPress calls so it is testable without WordPress. WordPress glue calls the pure function.
- `assets/` and `includes/` are shipped wholesale by `bin/build-plugin-zip.php`, so new files in them need no allowlist change.
- Existing behaviour for administrators must not change: an admin sees every row, every column and every report exactly as today.

---

## File Structure

| File | Responsibility |
|---|---|
| `includes/class-blueworx-report-scope.php` (create) | Region map + pure scope resolution + WP glue. The single answer to "what may this viewer see". |
| `.superpowers/sdd/tests/test-report-scope.php` (create) | Unit tests for `resolve()` and `region_for_country()`. |
| `.superpowers/sdd/tests/test-region.php` (modify) | Add the new `require_once` so the existing region test still loads. |
| `includes/class-blueworx-reporting.php` (modify) | Delegate region lookups to the scope class; enforce scope in the three export endpoints. |
| `includes/class-blueworx-user-database.php` (modify) | Scope the page gate, ajax handlers, query, distinct-value scan, user count; render report buttons. |
| `assets/user-database.js` (modify) | Missing-country notice, `edit_url` fallback, report dropdown toggling. |
| `assets/user-database.css` (modify) | Styles for the report buttons and their dropdown panels. |
| `blueworx-datatalks-registration.php` (modify) | `require_once` the new class; version bump. |
| `readme.txt` (modify) | Changelog entry. |

---

## Task 1: `BlueWorx_Report_Scope` — region map and pure resolver

**Files:**
- Create: `includes/class-blueworx-report-scope.php`
- Test: `.superpowers/sdd/tests/test-report-scope.php`

**Interfaces:**
- Consumes: nothing (first task).
- Produces:
  - `BlueWorx_Report_Scope::REGIONS` — `public const` array, keys `africa|asia|europe|oceania|panam_north|panam_cs`, each `['label' => string, 'countries' => string[]]`.
  - `BlueWorx_Report_Scope::region_for_country(string $country): string` — region key or `''`.
  - `BlueWorx_Report_Scope::region_label(string $region_key): string` — label or `''`.
  - `BlueWorx_Report_Scope::region_countries(string $region_key): array` — country list or `[]`.
  - `BlueWorx_Report_Scope::resolve(bool $is_admin, bool $has_export_cap, string $country): array` — pure; returns `['can_view' => bool, 'is_unrestricted' => bool, 'country' => string, 'region' => string]`.
  - `new BlueWorx_Report_Scope()` — WP glue; exposes public properties `$can_view`, `$is_unrestricted`, `$country`, `$region`.

- [ ] **Step 1: Write the failing test**

Create `.superpowers/sdd/tests/test-report-scope.php`:

```php
<?php
define('ABSPATH', __DIR__);

require_once 'C:/Users/LukeMcfarland/Documents/GitHub/blueworx_client_wso/includes/trait-blueworx-acf-reader.php';
require_once 'C:/Users/LukeMcfarland/Documents/GitHub/blueworx_client_wso/includes/class-blueworx-config.php';
require_once 'C:/Users/LukeMcfarland/Documents/GitHub/blueworx_client_wso/includes/class-blueworx-report-scope.php';

// --- region_for_country() -------------------------------------------------
$region = static function (string $c): string {
    return BlueWorx_Report_Scope::region_for_country($c);
};

assert($region('France') === 'europe',                    'France -> europe');
assert($region('Canada') === 'panam_north',               'Canada -> panam_north');
assert($region('Nederlands') === 'europe',                'quirky spelling Nederlands -> europe');
assert($region('Kenya') === 'africa',                     'Kenya -> africa');
assert($region('Japan') === 'asia',                       'Japan -> asia');
assert($region('Australia') === 'oceania',                'Australia -> oceania');
assert($region('Brazil') === 'panam_cs',                  'Brazil -> panam_cs');
assert($region('Iran, Islamic Republic of') === 'asia',   'comma-containing name matches');
assert($region('Virgin Islands, British') === 'panam_cs', 'comma-containing name matches');
assert($region('Unknown Country XYZ') === '',             'unknown -> empty string');
assert($region('') === '',                                'empty -> empty string');
// Matching is strict and case-sensitive; this is the documented rollout risk.
assert($region('united states') === '',                   'lowercase must NOT match United States');
assert($region('USA') === '',                             'USA is not the mapped spelling');

// --- region_label() / region_countries() ---------------------------------
assert(BlueWorx_Report_Scope::region_label('panam_north') === 'Panam_North', 'label preserved verbatim');
assert(BlueWorx_Report_Scope::region_label('nope') === '',                   'unknown key -> empty label');
assert(in_array('Mexico', BlueWorx_Report_Scope::region_countries('panam_north'), true), 'countries returned');
assert(BlueWorx_Report_Scope::region_countries('nope') === [],               'unknown key -> empty list');

// --- resolve() ------------------------------------------------------------
$r = static function (bool $admin, bool $cap, string $country): array {
    return BlueWorx_Report_Scope::resolve($admin, $cap, $country);
};

// Administrator: sees everything, carries no country/region scope.
$admin = $r(true, true, 'England');
assert($admin['can_view'] === true,          'admin can view');
assert($admin['is_unrestricted'] === true,   'admin unrestricted');
assert($admin['country'] === '',             'admin has no country scope');
assert($admin['region'] === '',              'admin has no region scope');

// Admin without the export cap is still an admin.
$adminNoCap = $r(true, false, '');
assert($adminNoCap['can_view'] === true,        'admin without cap can still view');
assert($adminNoCap['is_unrestricted'] === true, 'admin without cap unrestricted');

// WSO Rep: scoped to their own country and its region.
$rep = $r(false, true, 'France');
assert($rep['can_view'] === true,           'rep can view');
assert($rep['is_unrestricted'] === false,   'rep is restricted');
assert($rep['country'] === 'France',        'rep pinned to own country');
assert($rep['region'] === 'europe',         'rep region derived from country');

// Rep whose country matches no region: still usable, but no region.
$repNoRegion = $r(false, true, 'Atlantis');
assert($repNoRegion['can_view'] === true,         'unmapped country still views');
assert($repNoRegion['country'] === 'Atlantis',    'country preserved');
assert($repNoRegion['region'] === '',             'no region for unmapped country');

// Rep with no country at all: page loads, but scope matches nothing.
$repNoCountry = $r(false, true, '');
assert($repNoCountry['can_view'] === true,       'rep with no country still loads the page');
assert($repNoCountry['is_unrestricted'] === false, 'rep with no country stays restricted');
assert($repNoCountry['country'] === '',          'no country');
assert($repNoCountry['region'] === '',           'no region');

// Everyone else is locked out.
$nobody = $r(false, false, 'France');
assert($nobody['can_view'] === false,        'no cap -> cannot view');
assert($nobody['is_unrestricted'] === false, 'no cap -> restricted');

echo "OK\n";
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php .superpowers/sdd/tests/test-report-scope.php`
Expected: FAIL — PHP fatal error, `Failed opening required '.../includes/class-blueworx-report-scope.php'`.

- [ ] **Step 3: Create the class**

Create `includes/class-blueworx-report-scope.php`:

```php
<?php
/**
 * BlueWorx Report Scope — the single answer to "what may this viewer see".
 *
 * Resolves the current user into a row-level scope used by the User Database
 * page and by the reporting export endpoints. Centralised deliberately: the
 * same rule would otherwise be restated at six call sites and drift apart,
 * and a divergent call site is a data leak rather than a cosmetic bug.
 *
 * Tiers:
 *   manage_options            -> unrestricted (every row, every report)
 *   EXPORT_CAP without admin  -> pinned to their own ACF country and its region
 *   anyone else               -> no access
 *
 * @package BlueWorx_Client_WSO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_Report_Scope
{
    use BlueWorx_Acf_Reader;

    /**
     * Region/country map — verbatim from WSO snippet 56, moved here from
     * BlueWorx_Reporting so the User Database and the reporting endpoints
     * share one copy. Keys, labels, spellings and ordering are preserved
     * byte-for-byte, including quirks such as 'Nederlands', 'Panam_North',
     * 'Panam_CS', and comma-containing country names.
     */
    public const REGIONS = [
        'africa' => [
            'label'     => 'Africa',
            'countries' => [
                'Botswana', 'DR Congo', 'Egypt', 'Gambia', 'Kenya', 'Libya',
                'Malawi', 'Mauritius', 'Namibia', 'Nigeria', 'Seychelles',
                'Sierra Leone', 'Uganda', 'Zimbabwe',
            ],
        ],
        'asia' => [
            'label'     => 'Asia',
            'countries' => [
                'Bahrain', 'Bangladesh', 'China', 'Chinese Taipei', 'Hong Kong',
                'India', 'Indonesia', 'Iran, Islamic Republic of', 'Iraq', 'Japan',
                'Jordan', 'South Korea', 'Kuwait', 'Nepal', 'Macao', 'Malaysia',
                'Pakistan', 'Philippines', 'Qatar', 'Saudi Arabia', 'Singapore',
                'Sri Lanka', 'United Arab Emirates', 'Thailand',
            ],
        ],
        'europe' => [
            'label'     => 'Europe',
            'countries' => [
                'Armenia', 'Austria', 'Belarus', 'Belgium', 'Bulgaria', 'Croatia',
                'Cyprus', 'Czech Republic', 'Denmark', 'Estonia', 'Finland', 'France',
                'Germany', 'Gibraltar', 'Greece', 'Guernsey', 'Hungary', 'Iceland',
                'Ireland', 'Isle of Man', 'Israel', 'Italy', 'Jersey', 'Latvia',
                'Liechtenstein', 'Lithuania', 'Luxembourg', 'Malta', 'Monaco',
                'Nederlands', 'Norway', 'Poland', 'Portugal', 'Romania', 'Russia',
                'Scotland', 'Serbia', 'Slovakia', 'Slovenia', 'Spain', 'Sweden',
                'Switzerland', 'Turkey', 'Ukraine', 'Wales',
            ],
        ],
        'oceania' => [
            'label'     => 'Oceania',
            'countries' => [
                'Australia', 'Cook Islands', 'Fiji', 'New Caledonia', 'New Zealand',
                'Norfolk Island', 'Papua New Guinea', 'Samoa', 'French Polynesia',
            ],
        ],
        'panam_north' => [
            'label'     => 'Panam_North',
            'countries' => [ 'Canada', 'Mexico', 'United States' ],
        ],
        'panam_cs' => [
            'label'     => 'Panam_CS',
            'countries' => [
                'Argentina', 'Barbados', 'Bermuda', 'Bolivia', 'Brazil',
                'Virgin Islands, British', 'Cayman Islands', 'Chile', 'Colombia',
                'Costa Rica', 'Ecuador', 'El Salvador', 'Guatemala', 'Guyana',
                'Jamaica', 'Peru', 'St Lucia', 'St Vincent & the Grenadines',
                'Trinidad & Tobago',
            ],
        ],
    ];

    /** @var bool True when the viewer may open the User Database at all. */
    public $can_view = false;

    /** @var bool True for administrators; no row filtering is applied. */
    public $is_unrestricted = false;

    /** @var string Country the viewer is pinned to; '' when unrestricted or unset. */
    public $country = '';

    /** @var string Region key for $country; '' when unrestricted, unset or unmapped. */
    public $region = '';

    /**
     * Resolve the scope for the current WordPress user.
     *
     * The ACF country is only read for the restricted tier — administrators
     * never need it, and skipping the read keeps the common path to two
     * capability checks.
     */
    public function __construct()
    {
        $is_admin = current_user_can('manage_options');
        $has_cap  = current_user_can(BlueWorx_Config::EXPORT_CAP);

        $country = '';
        if (!$is_admin && $has_cap) {
            $country = $this->acf_user_value(get_current_user_id(), 'country');
        }

        $state = self::resolve($is_admin, $has_cap, $country);

        $this->can_view        = $state['can_view'];
        $this->is_unrestricted = $state['is_unrestricted'];
        $this->country         = $state['country'];
        $this->region          = $state['region'];
    }

    /**
     * Pure scope decision — no WordPress calls, unit-testable outside WP.
     *
     * @param bool   $is_admin       Viewer holds manage_options.
     * @param bool   $has_export_cap Viewer holds BlueWorx_Config::EXPORT_CAP.
     * @param string $country        Viewer's ACF country ('' when unset).
     * @return array{can_view: bool, is_unrestricted: bool, country: string, region: string}
     */
    public static function resolve(bool $is_admin, bool $has_export_cap, string $country): array
    {
        if ($is_admin) {
            return [
                'can_view'        => true,
                'is_unrestricted' => true,
                'country'         => '',
                'region'          => '',
            ];
        }

        if (!$has_export_cap) {
            return [
                'can_view'        => false,
                'is_unrestricted' => false,
                'country'         => '',
                'region'          => '',
            ];
        }

        return [
            'can_view'        => true,
            'is_unrestricted' => false,
            'country'         => $country,
            'region'          => self::region_for_country($country),
        ];
    }

    /**
     * Return the region key for a country, or '' when unmatched.
     *
     * Matching is strict and case-sensitive, preserving snippet 56's
     * in_array( $country, $region['countries'], true ) semantics. This is why
     * 'USA' does not match 'United States'; see the rollout risk in the spec.
     *
     * @param string $country Country name as stored in user meta.
     * @return string Region key (e.g. 'europe'), or '' when not matched.
     */
    public static function region_for_country(string $country): string
    {
        if ($country === '') {
            return '';
        }

        foreach (self::REGIONS as $region_key => $region) {
            if (in_array($country, $region['countries'], true)) {
                return $region_key;
            }
        }

        return '';
    }

    /**
     * Human-readable label for a region key, or '' when the key is unknown.
     *
     * @param string $region_key Region key.
     * @return string
     */
    public static function region_label(string $region_key): string
    {
        return (string) (self::REGIONS[$region_key]['label'] ?? '');
    }

    /**
     * Country list for a region key, or [] when the key is unknown.
     *
     * @param string $region_key Region key.
     * @return array<int, string>
     */
    public static function region_countries(string $region_key): array
    {
        return (array) (self::REGIONS[$region_key]['countries'] ?? []);
    }
}
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `php .superpowers/sdd/tests/test-report-scope.php`
Expected: `OK`

- [ ] **Step 5: Lint and commit**

```bash
php -l includes/class-blueworx-report-scope.php
git add includes/class-blueworx-report-scope.php .superpowers/sdd/tests/test-report-scope.php
git commit -m "feat(scope): add BlueWorx_Report_Scope resolver with region map and unit tests"
```

---

## Task 2: Wire the class in and make `BlueWorx_Reporting` delegate

**Files:**
- Modify: `blueworx-datatalks-registration.php:44-47`
- Modify: `includes/class-blueworx-reporting.php:22-79` (remove `REGIONS`), `:384-397` (`region_for_country`)
- Modify: `.superpowers/sdd/tests/test-region.php:12`

**Interfaces:**
- Consumes: `BlueWorx_Report_Scope::REGIONS`, `BlueWorx_Report_Scope::region_for_country()` from Task 1.
- Produces: `BlueWorx_Reporting::region_for_country()` keeps its existing private signature `(string $country): string` so the existing reflection-based test keeps working.

- [ ] **Step 1: Add the require to the main plugin file**

In `blueworx-datatalks-registration.php`, immediately after the
`require_once __DIR__ . '/includes/trait-blueworx-user-counts.php';` line
(currently line 46), add:

```php
require_once __DIR__ . '/includes/class-blueworx-report-scope.php';
```

The scope class uses the `BlueWorx_Acf_Reader` trait and
`BlueWorx_Config::EXPORT_CAP`, both of which are already required above this
point. It registers no hooks and is not constructed here — callers build
instances on demand.

- [ ] **Step 2: Update the existing region test so it can still load**

In `.superpowers/sdd/tests/test-region.php`, immediately after the
`require_once` of `class-blueworx-config.php` (currently line 12), add:

```php
require_once 'C:/Users/LukeMcfarland/Documents/GitHub/blueworx_client_wso/includes/class-blueworx-report-scope.php';
```

- [ ] **Step 3: Run both tests to verify the state before the change**

Run: `php .superpowers/sdd/tests/test-region.php && php .superpowers/sdd/tests/test-report-scope.php`
Expected: `OK` twice. `test-region.php` still exercises the reporting class's own copy of the map, which has not moved yet.

- [ ] **Step 4: Delete the duplicated region map from `BlueWorx_Reporting`**

In `includes/class-blueworx-reporting.php`, delete the entire
`private const REGIONS = [ ... ];` block together with its docblock — from the
line `    /**` that begins `Region/country map — verbatim from WSO snippet 56.`
down to and including the closing `    ];`. This is the block currently
spanning lines 21-79, leaving `use BlueWorx_Csv_Export, BlueWorx_Acf_Reader;`
directly followed by `public function __construct(bool $test_mode = false)`.

- [ ] **Step 5: Point the remaining references at the scope class**

Still in `includes/class-blueworx-reporting.php`, replace the body of the
private `region_for_country()` method (currently lines 384-397) so the whole
method reads:

```php
    /**
     * Return the region key for a given country string, or '' if not found.
     *
     * Delegates to BlueWorx_Report_Scope, which now owns the region map so the
     * User Database and these endpoints cannot disagree about which countries
     * are in which region. Kept as a private method because the existing unit
     * test reaches it by reflection.
     *
     * @param string $country Country name as stored in the database.
     * @return string Region key (e.g. 'europe'), or '' when not matched.
     */
    private function region_for_country(string $country): string
    {
        return BlueWorx_Report_Scope::region_for_country($country);
    }
```

Then find the two remaining `self::REGIONS` references inside `export_region()`
(currently lines 344 and 362) and change them to `BlueWorx_Report_Scope::REGIONS`:

```php
        if (!array_key_exists($region_key, BlueWorx_Report_Scope::REGIONS)) {
            wp_die(esc_html__('Invalid region specified.', 'blueworx-client-wso'), 400);
        }
```

```php
        $region    = BlueWorx_Report_Scope::REGIONS[$region_key];
```

- [ ] **Step 6: Confirm no `self::REGIONS` references survive**

Run: `grep -n "self::REGIONS" includes/class-blueworx-reporting.php`
Expected: no output (exit status 1).

- [ ] **Step 7: Run the tests to verify they pass**

Run: `php .superpowers/sdd/tests/test-region.php && php .superpowers/sdd/tests/test-report-scope.php`
Expected: `OK` twice. `test-region.php` now proves the delegation returns the same answers the inlined map did.

- [ ] **Step 8: Lint and commit**

```bash
php -l includes/class-blueworx-reporting.php && php -l blueworx-datatalks-registration.php
git add includes/class-blueworx-reporting.php blueworx-datatalks-registration.php .superpowers/sdd/tests/test-region.php
git commit -m "refactor(reporting): move region map onto BlueWorx_Report_Scope and delegate"
```

---

## Task 3: Enforce scope in the three export endpoints

**Files:**
- Modify: `includes/class-blueworx-reporting.php` — `export_courses()` (~line 291), `export_tournament()` (~line 313), `export_region()` (~line 337)

**Interfaces:**
- Consumes: `new BlueWorx_Report_Scope()` with public `$can_view`, `$is_unrestricted`, `$country`, `$region` from Task 1.
- Produces: no new signatures. Behavioural contract for later tasks: a scoped viewer requesting any country other than their own receives `wp_die(..., 403)`; `export_tournament` requires `manage_options`.

- [ ] **Step 1: Scope the course export**

In `includes/class-blueworx-reporting.php`, replace the body of
`export_courses()` (everything between its opening and closing braces) with:

```php
        $this->guard_export();

        $scope   = new BlueWorx_Report_Scope();
        $country = isset($_GET['country']) ? sanitize_text_field(wp_unslash($_GET['country'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        if (!$scope->is_unrestricted) {
            // A scoped viewer may only ever export their own country. An
            // omitted or 'default' country resolves to their own rather than
            // to "all", so dropping the parameter cannot widen the export.
            if ($country !== '' && $country !== 'default' && $country !== $scope->country) {
                wp_die(esc_html__('You can only export your own country.', 'blueworx-client-wso'), 403);
            }

            if ($scope->country === '') {
                wp_die(
                    esc_html__('Your profile has no country set, so there is nothing to export.', 'blueworx-client-wso'),
                    403
                );
            }

            $country = $scope->country;
        }

        $filter   = ($country !== '' && $country !== 'default') ? [$country] : null;
        $filename = 'data_export' . ($filter ? '_' . sanitize_file_name($country) : '_all') . '_' . gmdate('F_Y') . '.csv';

        $this->stream_report_csv('WSO_Course_Reporting', 'Country', $filter, $filename);
```

- [ ] **Step 2: Make the tournament export administrator-only**

Still in `includes/class-blueworx-reporting.php`, insert this block at the very
top of `export_tournament()`, immediately before the existing
`$this->guard_export();` call:

```php
        // WSO_Tournament_Reporting has no country dimension, so a scoped
        // viewer's request could not be narrowed to their own data. The report
        // is therefore administrator-only rather than EXPORT_CAP-wide.
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to export this data.', 'blueworx-client-wso'), 403);
        }

```

- [ ] **Step 3: Make the region export use the shared resolver**

Still in `includes/class-blueworx-reporting.php`, in `export_region()`, replace
this existing block:

```php
        if (!current_user_can(BlueWorx_Config::EXPORT_CAP)) {
            if (!is_user_logged_in()) {
                wp_die(esc_html__('You must be logged in to access this feature.', 'blueworx-client-wso'), 403);
            }

            $own = $this->region_for_country($this->acf_user_value(get_current_user_id(), 'country'));

            if ($region_key !== $own) {
                wp_die(esc_html__('You can only export your own region.', 'blueworx-client-wso'), 403);
            }
        }
```

with a block gated on `$scope->is_unrestricted`, **not** on `EXPORT_CAP`:

```php
        // Region-scoped authorisation. Only an unrestricted viewer (an
        // administrator) may export an arbitrary region; everyone else is held
        // to their own. Gating on EXPORT_CAP here — as this code did
        // previously — let every Rep export all six regions, because the cap
        // sits on the author role and the wso_export nonce is shared, so the
        // restriction was a URL edit away.
        if (!$scope->is_unrestricted) {
            if (!is_user_logged_in()) {
                wp_die(esc_html__('You must be logged in to access this feature.', 'blueworx-client-wso'), 403);
            }

            // Cap holders carry a resolved region on the scope; other
            // logged-in users (who keep own-region access for the legacy
            // continent shortcode) are resolved from their stored country.
            $own = $scope->can_view
                ? $scope->region
                : BlueWorx_Report_Scope::region_for_country(
                    $this->acf_user_value(get_current_user_id(), 'country')
                );

            if ($own === '' || $region_key !== $own) {
                wp_die(esc_html__('You can only export your own region.', 'blueworx-client-wso'), 403);
            }
        }
```

Resolve `$scope` once at the top of the method, and run this authorisation
block **before** `verify_export_nonce()` and `enforce_export_rate_limit()`.
Ordering matters: with the rate limit first, a logged-out caller writes the
shared `wso_export_rl_0` transient, so denied requests burn a 60-second slot
that belongs to every anonymous visitor at once.

The `$own === ''` guard closes a second hole: a logged-in user with an unmapped
country resolves `$own` to `''`, and while `$region_key` is always a valid key
by this point — so the comparison happened to fail — it failed only by
accident. Making it explicit means an unmapped country can never pass.

Resulting model: admin → any region; Rep → own region only; other logged-in
user → own region only; logged out → 403. The middle two rows behaving
identically is intended.

- [ ] **Step 4: Lint**

Run: `php -l includes/class-blueworx-reporting.php`
Expected: `No syntax errors detected in includes/class-blueworx-reporting.php`

- [ ] **Step 5: Re-run the unit tests**

Run: `php .superpowers/sdd/tests/test-region.php && php .superpowers/sdd/tests/test-report-scope.php`
Expected: `OK` twice.

- [ ] **Step 6: Commit**

```bash
git add includes/class-blueworx-reporting.php
git commit -m "feat(reporting): scope course export to own country, restrict tournament export to admins"
```

---

## Task 4: Open the User Database page to Reps

**Files:**
- Modify: `includes/class-blueworx-user-database.php` — `add_admin_link()` (~line 48), `maybe_render_standalone_page()` (~line 91), `ajax_load_users()` (~line 277), `ajax_field_values()` (~line 749), `export_users()` (~line 290)

**Interfaces:**
- Consumes: `new BlueWorx_Report_Scope()` from Task 1.
- Produces: `BlueWorx_User_Database::scope(): BlueWorx_Report_Scope` — private, memoised per request; every later task in this file calls `$this->scope()` rather than constructing its own.

- [ ] **Step 1: Add the memoised scope accessor**

In `includes/class-blueworx-user-database.php`, add a property immediately
after the `FILTERABLE_FIELDS` constant's closing `];` and before
`public function __construct()`:

```php
    /** @var BlueWorx_Report_Scope|null Memoised per-request viewer scope. */
    private $scope = null;
```

Then add this method immediately after the `__construct()` method's closing `}`:

```php
    /**
     * Viewer scope for this request, resolved once and reused.
     *
     * Every data path in this class routes through here so the page gate, the
     * table query, the distinct-value scan, the user count and the CSV export
     * cannot disagree about which rows the viewer is entitled to.
     */
    private function scope(): BlueWorx_Report_Scope
    {
        if ($this->scope === null) {
            $this->scope = new BlueWorx_Report_Scope();
        }

        return $this->scope;
    }
```

- [ ] **Step 2: Let Reps see the Users submenu item**

In the same file, in `add_admin_link()`, change the capability argument of
`add_submenu_page()` from `'manage_options'` to `BlueWorx_Config::EXPORT_CAP`,
so the call reads:

```php
        add_submenu_page(
            'users.php',
            'User Database',
            'User Database',
            BlueWorx_Config::EXPORT_CAP,
            $this->get_page_url()
        );
```

Administrators hold `EXPORT_CAP` (it is granted to the administrator role by
`BlueWorx_Reporting::activate()` and topped up by `ensure_export_cap()`), so
they keep the menu item.

- [ ] **Step 3: Replace the page gate**

In the same file, in `maybe_render_standalone_page()`, replace:

```php
        if (!current_user_can('manage_options')) {
```

with:

```php
        if (!$this->scope()->can_view) {
```

- [ ] **Step 4: Replace the three data-path gates**

In the same file, replace each of these three checks:

```php
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'You do not have permission to view this data.'], 403);
        }
```

(there are two — one in `ajax_load_users()`, one in `ajax_field_values()`) with:

```php
        if (!$this->scope()->can_view) {
            wp_send_json_error(['message' => 'You do not have permission to view this data.'], 403);
        }
```

and in `export_users()` replace:

```php
        if (!current_user_can('manage_options')) {
            wp_die('You do not have permission to export this data.');
        }
```

with:

```php
        if (!$this->scope()->can_view) {
            wp_die('You do not have permission to export this data.');
        }
```

- [ ] **Step 5: Confirm no `manage_options` checks remain in this file**

Run: `grep -n "manage_options" includes/class-blueworx-user-database.php`
Expected: no output (exit status 1).

- [ ] **Step 6: Lint and commit**

```bash
php -l includes/class-blueworx-user-database.php
git add includes/class-blueworx-user-database.php
git commit -m "feat(user-db): gate page and data paths on report scope instead of manage_options"
```

---

## Task 5: Scope the table query, distinct-value scan and user count

**Files:**
- Modify: `includes/class-blueworx-user-database.php` — `build_base_query_args()` (~line 580), `get_field_values()` (~line 768), `field_values_cache_key()` (~line 838), `count_total_users()` (~line 730), `build_response()` (~line 398)

**Interfaces:**
- Consumes: `$this->scope()` from Task 4.
- Produces: the ajax response gains a `scope` key consumed by Task 7's JavaScript:
  `'scope' => ['restricted' => bool, 'country' => string, 'missing_country' => bool]`.

- [ ] **Step 1: Scope the shared query builder**

In `includes/class-blueworx-user-database.php`, in `build_base_query_args()`,
find this existing line:

```php
        $meta_query = $this->build_meta_query($params['acf_filter'] ?? []);
```

and insert immediately after it:

```php
        // Row-level scope. A restricted viewer only ever sees users in their
        // own country.
        $scope = $this->scope();
        if (!$scope->is_unrestricted) {
            if (empty($meta_query)) {
                $meta_query = ['relation' => 'AND'];
            }

            $meta_query[] = [
                'key'     => 'country',
                'value'   => $scope->country,
                'compare' => '=',
            ];
        }
```

Both the on-screen table and the CSV export call this method, so both are
scoped by this single edit.

**The empty-country case must NOT be expressed as a meta clause.** A restricted
viewer whose profile has no country must match nobody, and there is no meta
query that says that: `['key' => 'country', 'compare' => 'NOT EXISTS']` means
"users who have no country meta row", which is the opposite of nothing — and
WordPress ignores a `value` key entirely for `NOT EXISTS`, so a sentinel string
cannot rescue it. Short-circuit instead, immediately after `$args` is
initialised with `fields`, `orderby` and `order` and before any of the `role`,
`search` or `meta_query` work:

```php
        // A restricted viewer with no country on their profile must match
        // nobody. WP_User_Query has no meta clause meaning "nothing", so pin
        // the ID list to a value no user can have; wp_parse_id_list([0]) is
        // non-empty, so this compiles to "AND wp_users.ID IN (0)".
        if (!$scope->is_unrestricted && $scope->country === '') {
            $args['include'] = [0];

            return $args;
        }
```

Both `build_user_query_args()` and `build_export_batch_args()` layer `number`,
`offset` and `count_total` on top of this without re-widening it, so the
short-circuit holds for the table and the export alike.

- [ ] **Step 2: Scope the distinct-value scan**

Still in the same file, in `get_field_values()`, replace the existing
`$wpdb->get_col( $wpdb->prepare( ... ) )` call — the whole statement from
`$rows = $wpdb->get_col(` down to its closing `);` — with:

```php
        $scope = $this->scope();

        if ($scope->is_unrestricted) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value <> '' ORDER BY meta_value ASC LIMIT %d",
                    $field,
                    self::FIELD_VALUES_LIMIT + 1
                )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        } elseif ($scope->country === '') {
            // Restricted viewer with no country: no users are in scope, so no
            // values are either.
            $rows = [];
        } else {
            // Restricted viewer: only values belonging to users in their own
            // country. Without this join a Rep's filter dropdowns would
            // enumerate every country's stored values even though their table
            // shows one country.
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT um.meta_value FROM {$wpdb->usermeta} um"
                    . " INNER JOIN {$wpdb->usermeta} scope"
                    . " ON scope.user_id = um.user_id AND scope.meta_key = 'country' AND scope.meta_value = %s"
                    . " WHERE um.meta_key = %s AND um.meta_value <> ''"
                    . " ORDER BY um.meta_value ASC LIMIT %d",
                    $scope->country,
                    $field,
                    self::FIELD_VALUES_LIMIT + 1
                )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        }
```

- [ ] **Step 3: Key the value cache by scope**

Still in the same file, replace the whole `field_values_cache_key()` method with:

```php
    /**
     * Transient key for one field's distinct values.
     *
     * The scope country is part of the key: without it, the first Rep to open
     * a filter dropdown would populate a cache entry that every other Rep —
     * and the administrators — then read, serving one country's values to
     * another country's user.
     *
     * @param string $field ACF field name.
     * @return string
     */
    private function field_values_cache_key(string $field): string
    {
        $scope = $this->scope();
        $bucket = $scope->is_unrestricted ? '*' : $scope->country;

        return self::FIELD_VALUES_CACHE_KEY_PREFIX . md5($field . '|' . $bucket);
    }
```

- [ ] **Step 4: Scope the "Site users" total**

Still in the same file, replace the whole `count_total_users()` method with:

```php
    /**
     * Total users shown in the "Site users" tile.
     *
     * Unrestricted viewers get the site-wide figure from count_users(), which
     * matches the Users screen. A restricted viewer gets the count of users in
     * their own country instead — showing them the global total would disclose
     * the size of a population they cannot otherwise see. Both figures are
     * cached briefly under scope-specific keys so pagination, filtering and
     * sorting do not recompute them.
     */
    private function count_total_users(): int
    {
        $scope = $this->scope();

        if (!$scope->is_unrestricted && $scope->country === '') {
            return 0;
        }

        $cache_key = self::TOTAL_USERS_CACHE_KEY
            . ($scope->is_unrestricted ? '' : '_' . md5($scope->country));

        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return (int) $cached;
        }

        if ($scope->is_unrestricted) {
            // count_users() is scoped to the current site (correct on multisite,
            // unlike a raw COUNT(*) on the network-wide users table) and matches
            // the figure on the Users screen.
            $counts = count_users();
            $total  = (int) ($counts['total_users'] ?? 0);
        } else {
            $query = new WP_User_Query([
                'fields'      => 'ID',
                'number'      => 1,
                'count_total' => true,
                // Admin-only, cached count over user meta; meta_query is the
                // intended mechanism here.
                'meta_query'  => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                    [
                        'key'     => 'country',
                        'value'   => $scope->country,
                        'compare' => '=',
                    ],
                ],
            ]);

            $total = (int) $query->get_total();
        }

        set_transient($cache_key, $total, self::TOTAL_USERS_CACHE_TTL);

        return $total;
    }
```

- [ ] **Step 5: Tell the front end about the scope**

Still in the same file, in `build_response()`, add a `scope` key so the
returned array reads:

```php
        return [
            'rows' => $rows,
            'page' => $page,
            'per_page' => $per_page,
            'total_pages' => max(1, (int) ceil($matching / $per_page)),
            'matching' => $matching,
            'total_users' => $this->count_total_users(),
            'acf_fields' => $this->public_acf_fields($acf_fields),
            'scope' => [
                'restricted'      => !$this->scope()->is_unrestricted,
                'country'         => $this->scope()->country,
                'missing_country' => !$this->scope()->is_unrestricted && $this->scope()->country === '',
            ],
        ];
```

- [ ] **Step 6: Lint**

Run: `php -l includes/class-blueworx-user-database.php`
Expected: `No syntax errors detected in includes/class-blueworx-user-database.php`

- [ ] **Step 7: Verify the scope reaches every data path**

Run: `grep -c "\$this->scope()" includes/class-blueworx-user-database.php`
Expected: `12` or more — the accessor itself, the page gate, two ajax gates,
the export gate, the query builder, the value scan, the cache key, the count,
and three uses in `build_response()`.

- [ ] **Step 8: Commit**

```bash
git add includes/class-blueworx-user-database.php
git commit -m "feat(user-db): scope table query, value dropdowns and user count to the viewer's country"
```

---

## Task 6: Render the report buttons

**Files:**
- Modify: `includes/class-blueworx-user-database.php` — `render_app_markup()` (~line 165)

**Interfaces:**
- Consumes: `$this->scope()` (Task 4), `BlueWorx_Report_Scope::REGIONS` and `::region_label()` (Task 1), the existing private `get_field_values(string $field): array` returning `['values' => [['value' => string, 'label' => string]], 'truncated' => bool]`.
- Produces: DOM contract for Task 7 and Task 8 — `.bwudb-report-wrap` containing `button.bwudb-report-toggle[aria-expanded]` and `div.bwudb-report-panel[hidden]` holding `a.bwudb-report-option` links. Direct (non-dropdown) buttons are `a.button.bwudb-report-direct`.

- [ ] **Step 1: Add the URL helper**

In `includes/class-blueworx-user-database.php`, add this method immediately
before `render_app_markup()`:

```php
    /**
     * Build a nonced admin-post URL for one of the reporting exports.
     *
     * These point at BlueWorx_Reporting's existing endpoints — the buttons add
     * no new export code, they are a second entry point to the same handlers,
     * and those handlers re-check the viewer's scope themselves.
     *
     * @param string               $action Admin-post action name.
     * @param array<string,string> $args   Extra query arguments.
     * @return string
     */
    private function report_url(string $action, array $args = []): string
    {
        return wp_nonce_url(
            add_query_arg(
                array_merge(['action' => $action], $args),
                admin_url('admin-post.php')
            ),
            'wso_export'
        );
    }
```

- [ ] **Step 2: Add the button renderer**

In the same file, immediately after `report_url()`, add:

```php
    /**
     * Render the report download buttons into the hero.
     *
     * A restricted viewer gets fixed, pre-scoped one-click links: no choices to
     * make, and nothing that depends on the table's current filter state — the
     * point of these buttons is a standard export without configuring the table.
     * An unrestricted viewer gets the same reports as dropdown pickers.
     */
    private function render_report_buttons(): void
    {
        $scope = $this->scope();

        if (!$scope->is_unrestricted) {
            $this->render_scoped_report_buttons($scope);
            return;
        }

        $this->render_report_picker(
            'country',
            __('Country Report', 'blueworx-client-wso'),
            array_merge(
                [['value' => 'default', 'label' => __('All countries', 'blueworx-client-wso')]],
                $this->get_field_values('country')['values']
            ),
            'blueworx_export_courses',
            'country'
        );

        $regions = [];
        foreach (array_keys(BlueWorx_Report_Scope::REGIONS) as $region_key) {
            $regions[] = [
                'value' => $region_key,
                'label' => BlueWorx_Report_Scope::region_label($region_key),
            ];
        }

        $this->render_report_picker(
            'region',
            __('Continent Report', 'blueworx-client-wso'),
            $regions,
            'blueworx_export_region',
            'export_region'
        );

        // Tournament reporting is administrator-only and ships disabled; the
        // button only appears once the feature is switched on in settings.
        if (BlueWorx_Feature_Registry::enabled('report_tournament_export')) {
            $this->render_report_picker(
                'tournament',
                __('Tournament Report', 'blueworx-client-wso'),
                array_merge(
                    [['value' => '', 'label' => __('All accreditations', 'blueworx-client-wso')]],
                    $this->get_field_values('tournament_accreditation')['values']
                ),
                'blueworx_export_tournament',
                'tournament_accreditation'
            );
        }
    }

    /**
     * Fixed, pre-scoped download links for a restricted viewer.
     *
     * The country button is omitted when the viewer has no country (there is
     * nothing to export and the endpoint would 403); the continent button is
     * omitted when their country maps to no region.
     */
    private function render_scoped_report_buttons(BlueWorx_Report_Scope $scope): void
    {
        if ($scope->country !== '') {
            printf(
                '<a class="button bwudb-report-direct" href="%s" target="_blank" rel="noreferrer noopener">%s</a>',
                esc_url($this->report_url('blueworx_export_courses', ['country' => $scope->country])),
                esc_html(
                    sprintf(
                        /* translators: %s: the viewer's own country. */
                        __('Download %s Report', 'blueworx-client-wso'),
                        $scope->country
                    )
                )
            );
        }

        if ($scope->region !== '') {
            printf(
                '<a class="button bwudb-report-direct" href="%s" target="_blank" rel="noreferrer noopener">%s</a>',
                esc_url($this->report_url('blueworx_export_region', ['export_region' => $scope->region])),
                esc_html(
                    sprintf(
                        /* translators: %s: the viewer's own region, e.g. Europe. */
                        __('Download %s Report', 'blueworx-client-wso'),
                        BlueWorx_Report_Scope::region_label($scope->region)
                    )
                )
            );
        }
    }

    /**
     * One dropdown report button: a toggle plus a panel of nonced download links.
     *
     * Markup mirrors the existing Config Report / ACF filter popovers so the
     * same open-close behaviour and styling apply.
     *
     * @param string                              $key       Short identifier used in the data attribute.
     * @param string                              $label     Button text.
     * @param array<int, array{value: string, label: string}> $options Download options.
     * @param string                              $action    Admin-post action name.
     * @param string                              $param     Query argument carrying the option value.
     */
    private function render_report_picker(string $key, string $label, array $options, string $action, string $param): void
    {
        ?>
        <div class="bwudb-report-wrap" data-report="<?php echo esc_attr($key); ?>">
            <button type="button" class="button bwudb-report-toggle" aria-expanded="false">
                <?php echo esc_html($label); ?>
            </button>
            <div class="bwudb-report-panel" hidden>
                <?php foreach ($options as $option) : ?>
                    <a
                        class="bwudb-report-option"
                        href="<?php echo esc_url($this->report_url($action, [$param => $option['value']])); ?>"
                        target="_blank"
                        rel="noreferrer noopener"
                    ><?php echo esc_html($option['label']); ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }
```

- [ ] **Step 3: Call the renderer from the hero**

Still in the same file, in `render_app_markup()`, find the Export CSV anchor:

```php
                    <a class="button button-primary bwudb-export" id="bwudb-export" href="#">
                        Export CSV
                    </a>
```

and insert the renderer call immediately **before** it, so the report buttons
sit between the Config Report button and Export CSV:

```php
                    <?php $this->render_report_buttons(); ?>
```

- [ ] **Step 4: Lint**

Run: `php -l includes/class-blueworx-user-database.php`
Expected: `No syntax errors detected in includes/class-blueworx-user-database.php`

- [ ] **Step 5: Commit**

```bash
git add includes/class-blueworx-user-database.php
git commit -m "feat(user-db): add report download buttons, pre-scoped for Reps and pickers for admins"
```

---

## Task 7: Front-end behaviour

**Files:**
- Modify: `assets/user-database.js` — `elements` map (~line 19), `renderRows()` (~line 395), `render()` (~line 340), event section (~line 475)

**Interfaces:**
- Consumes: the `scope` key added to the ajax response in Task 5, and the `.bwudb-report-wrap` / `.bwudb-report-toggle` / `.bwudb-report-panel` DOM from Task 6.
- Produces: nothing consumed by later tasks.

- [ ] **Step 1: Register the report container**

In `assets/user-database.js`, add one entry to the `elements` object, after the
`acfFilters` line:

```js
        reports: document.querySelectorAll('.bwudb-report-wrap'),
```

- [ ] **Step 2: Close report panels alongside the other popovers**

In the same file, replace the whole `closeAllPopovers` function and add a
report-panel closer above it, so the block reads:

```js
    function closeReportPanels() {
        elements.reports.forEach(function (wrap) {
            wrap.querySelector('.bwudb-report-panel').hidden = true;
            wrap.querySelector('.bwudb-report-toggle').setAttribute('aria-expanded', 'false');
        });
    }

    function closeAllPopovers() {
        closeColumnsPopover();
        closeAcfFilterPanels();
        closeReportPanels();
    }
```

- [ ] **Step 3: Wire the report toggles**

In the same file, in the events section, add immediately after the existing
`elements.columnsToggle.addEventListener('click', ...)` block:

```js
    elements.reports.forEach(function (wrap) {
        wrap.querySelector('.bwudb-report-toggle').addEventListener('click', function (event) {
            event.stopPropagation();
            const panel = wrap.querySelector('.bwudb-report-panel');
            const willOpen = panel.hidden;
            closeAllPopovers();
            if (willOpen) {
                panel.hidden = false;
                wrap.querySelector('.bwudb-report-toggle').setAttribute('aria-expanded', 'true');
            }
        });
    });
```

- [ ] **Step 4: Close report panels on an outside click**

In the same file, extend the existing document click handler so it reads:

```js
    document.addEventListener('click', function (event) {
        if (!event.target.closest('.bwudb-columns-wrap')) {
            closeColumnsPopover();
        }
        if (!event.target.closest('.bwudb-acf-filter')) {
            closeAcfFilterPanels();
        }
        if (!event.target.closest('.bwudb-report-wrap')) {
            closeReportPanels();
        }
    });
```

- [ ] **Step 5: Fall back to plain text when there is no edit link**

`get_edit_user_link()` returns an empty string for a Rep viewing another user,
which would otherwise render an anchor with `href=""` that reloads the page.
In `renderRows()`, replace this existing block:

```js
            const tableRow = document.createElement('tr');
            const userCell = document.createElement('td');
            const userLink = document.createElement('a');
            const userMeta = document.createElement('small');

            userLink.href = row.edit_url;
            userLink.textContent = row.name;
            userLink.className = 'bwudb-user-name';
            userMeta.textContent = '@' + row.username + ' · ID ' + row.id;
            userCell.append(userLink, userMeta);
            tableRow.appendChild(userCell);
```

with:

```js
            const tableRow = document.createElement('tr');
            const userCell = document.createElement('td');
            const userMeta = document.createElement('small');

            // Reps cannot edit users, so get_edit_user_link() returns '' for
            // them; render the name as plain text rather than a dead anchor.
            const userName = document.createElement(row.edit_url ? 'a' : 'span');
            if (row.edit_url) {
                userName.href = row.edit_url;
            }
            userName.textContent = row.name;
            userName.className = 'bwudb-user-name';

            userMeta.textContent = '@' + row.username + ' · ID ' + row.id;
            userCell.append(userName, userMeta);
            tableRow.appendChild(userCell);
```

- [ ] **Step 6: Explain an empty table caused by a missing country**

In the same file, in `render()`, insert immediately after the
`renderRows(data.rows, data.acf_fields);` line:

```js
        // A restricted viewer with no country on their profile matches no
        // users at all. Say so — a silent empty table reads as a bug.
        if (data.scope && data.scope.missing_country) {
            showNotice(
                'Your profile has no country set, so no users can be shown. Add your country to your referee profile and reload this page.',
                'warning'
            );
        }
```

- [ ] **Step 7: Syntax-check the script**

Run: `node --check assets/user-database.js`
Expected: no output (exit status 0).

- [ ] **Step 8: Commit**

```bash
git add assets/user-database.js
git commit -m "feat(user-db): report dropdown behaviour, edit-link fallback and missing-country notice"
```

---

## Task 8: Styles for the report buttons

**Files:**
- Modify: `assets/user-database.css`

**Interfaces:**
- Consumes: the DOM contract from Task 6.
- Produces: nothing consumed by later tasks.

- [ ] **Step 1: Add the report button styles**

In `assets/user-database.css`, add this block immediately after the
`.bwudb-columns label > span { ... }` rule and before the
`.bwudb-acf-filter { ... }` rule:

```css
/* Report download buttons in the hero. The dropdown variant reuses the
   Config Report popover's shape; the direct variant is a plain hero button. */
.bwudb-report-wrap {
    position: relative;
}

.bwudb-report-wrap > .button,
.bwudb .bwudb-report-direct {
    align-items: center;
    background: transparent;
    border-color: rgba(35, 170, 255, 0.45);
    border-radius: 6px;
    color: #fff;
    display: inline-flex;
    font-weight: 600;
    justify-content: center;
    min-height: 40px;
    padding: 0 16px;
    white-space: nowrap;
}

.bwudb-report-wrap > .button:hover,
.bwudb .bwudb-report-direct:hover {
    border-color: var(--bw-blue);
    color: var(--bw-blue);
}

.bwudb-report-panel {
    background: #fff;
    border: 1px solid var(--bw-line);
    border-radius: 8px;
    box-shadow: 0 16px 40px rgba(8, 12, 35, 0.22);
    max-height: 320px;
    min-width: 230px;
    overflow: auto;
    padding: 8px;
    position: absolute;
    right: 0;
    top: calc(100% + 7px);
    z-index: 20;
}

.bwudb-report-option {
    border-radius: 5px;
    color: var(--bw-ink);
    display: block;
    font-size: 13px;
    padding: 7px 10px;
    text-decoration: none;
}

.bwudb-report-option:hover {
    background: #f2f8ff;
    color: var(--bw-navy);
}
```

- [ ] **Step 2: Verify the stylesheet parses**

Single-quote the whole `-r` argument so bash does not expand the PHP variables:

```bash
php -r '$c = file_get_contents("assets/user-database.css");
$open = substr_count($c, "{");
$close = substr_count($c, "}");
echo $open === $close ? "balanced: $open\n" : "UNBALANCED: $open open vs $close close\n";'
```

Expected: `balanced: <n>` — braces match.

- [ ] **Step 3: Preview the page**

A standalone preview harness renders this same hero markup against mock data
without WordPress. If `wsoudb-preview.php` is still in the session scratchpad,
serve it and look at the hero:

```bash
php -S 127.0.0.1:8765 wsoudb-preview.php
```

Note the harness carries its own copy of the hero markup, so the new buttons
must be pasted into it to be previewed. Expected: Dashboard, Config Report, the
report buttons and Export CSV sit on one row; each dropdown opens below its
button and closes on an outside click. If the harness is gone, skip this step
and verify on staging after deployment — do not block the task on it.

- [ ] **Step 4: Commit**

```bash
git add assets/user-database.css
git commit -m "style(user-db): hero styling for report buttons and their dropdown panels"
```

---

## Task 9: Version bump, changelog and deployment zip

**Files:**
- Modify: `blueworx-datatalks-registration.php:5` (plugin header), `:16` (version constant)
- Modify: `readme.txt` — changelog section (~line 26)

**Interfaces:**
- Consumes: all previous tasks.
- Produces: `../blueworx-client-wso.zip` deployment artifact.

- [ ] **Step 1: Bump the version**

This is a feature release, so `1.6.3` becomes `1.7.0`. In
`blueworx-datatalks-registration.php` change the header line:

```php
 * Version: 1.7.0
```

and the constant:

```php
define('BLUEWORX_CLIENT_WSO_VERSION', '1.7.0');
```

- [ ] **Step 2: Verify both versions agree**

Run: `grep -n "1\.7\.0" blueworx-datatalks-registration.php`
Expected: exactly two lines — the `Version:` header and the `define(...)`.

- [ ] **Step 3: Add the changelog entry**

In `readme.txt`, insert immediately after the `== Changelog ==` line and its
blank line, above the `= 1.6.3 =` entry:

```
= 1.7.0 =
User Database (/wso-user-database/): the page is now open to WSO Reps as well as administrators. Reps see only users in their own country — in the table, in the filter dropdowns, in the Site users total and in the CSV export — while administrators continue to see everyone. Added one-click report download buttons to the page header: Reps get their own country and continent reports, administrators get country, continent and (when the tournament export feature is enabled) tournament reports with a dropdown to pick the country, region or accreditation. The buttons ignore the table's filters, so a standard export never needs the table configured first. The tournament report is administrator-only because its data has no country dimension to scope by. A Rep whose profile has no country set now sees an explanatory notice instead of a silently empty table.

```

- [ ] **Step 4: Run the whole test suite**

Run: `for t in .superpowers/sdd/tests/*.php; do echo "== $t"; php "$t" || exit 1; done`
Expected: every test prints `OK`.

- [ ] **Step 5: Lint every changed PHP file**

Run: `php -l blueworx-datatalks-registration.php && php -l includes/class-blueworx-report-scope.php && php -l includes/class-blueworx-reporting.php && php -l includes/class-blueworx-user-database.php`
Expected: `No syntax errors detected` four times.

- [ ] **Step 6: Build the zip**

Run: `php bin/build-plugin-zip.php`
Expected: it reports writing `blueworx-client-wso.zip` to the parent folder. If
PHP reports the zip extension is missing, re-run as
`php -d extension=zip bin/build-plugin-zip.php`.

- [ ] **Step 7: Verify the archive contains the new class and uses forward slashes**

Run:

Single-quote the whole `-r` argument so bash does not expand the PHP variables:

```bash
php -r '$z = new ZipArchive();
$z->open(dirname(getcwd()) . "/blueworx-client-wso.zip");
$bad = 0;
for ($i = 0; $i < $z->numFiles; $i++) {
    if (strpos($z->getNameIndex($i), chr(92)) !== false) { $bad++; }
}
echo "entries=" . $z->numFiles . " backslashes=" . $bad . "\n";
echo "scope class present: " . var_export($z->locateName("blueworx-client-wso/includes/class-blueworx-report-scope.php") !== false, true) . "\n";'
```

Expected: `backslashes=0` and `scope class present: true`. A non-zero backslash
count means the archive is broken on Linux hosts and must not be delivered.

- [ ] **Step 8: Commit**

```bash
git add blueworx-datatalks-registration.php readme.txt
git commit -m "chore: bump to 1.7.0 for User Database role scoping and report buttons"
```

---

## Post-implementation: manual verification on staging

These cannot be exercised without WordPress. Run them before announcing the
release.

- [ ] Administrator: table, columns, filters, Config Report and Export CSV behave exactly as before the change.
- [ ] Administrator: each report dropdown downloads a CSV whose filename matches the spec's table (`data_export_<Country|all>_<Month_Year>.csv`, `data_export_<Region>_<Month_Year>.csv`, `tournament_export[_<Accred>]_<Month_Year>.csv`).
- [ ] WSO Rep with a country set: sees the Users → User Database menu item, opens the page, and sees only their own country's users.
- [ ] WSO Rep: filter dropdown values contain only their own country's values, and the "Site users" tile shows their country's count, not the site total.
- [ ] WSO Rep: Export CSV contains only their own country's users.
- [ ] WSO Rep: their two report buttons download the right CSVs; no Tournament button is present.
- [ ] WSO Rep with no country: page loads, table empty, warning notice shown, no 403.
- [ ] WSO Rep whose country maps to no region: country button present, continent button absent.
- [ ] WSO Rep editing `&country=` in an export URL to another country: 403.
- [ ] Non-admin holding EXPORT_CAP hitting `admin-post.php?action=blueworx_export_tournament`: 403.
- [ ] Logged-in user without EXPORT_CAP opening `/wso-user-database/`: 403.
- [ ] Two Reps in different countries: each sees their own filter values, confirming the scope-keyed transients.
- [ ] `[user_reporting_shortcode]` and `[continent_reporting_shortcode]` still work on the portal for referees who never reach this page.

---

## Self-Review

**Spec coverage:**

| Spec requirement | Task |
|---|---|
| `BlueWorx_Report_Scope` with `can_view` / `is_unrestricted` / `country` / `region` | 1 |
| `REGIONS` + `region_for_country()` move off `BlueWorx_Reporting` | 1, 2 |
| Required before `class-blueworx-user-database.php`, constructed nowhere | 2 |
| Page gate becomes `$scope->can_view` | 4 |
| Submenu registered under `EXPORT_CAP` | 4 |
| `build_base_query_args()` country clause | 5 |
| `get_field_values()` scoped + scope-keyed cache | 5 |
| `count_total_users()` scoped + scope-keyed cache | 5 |
| Ajax handlers and `export_users()` gated on scope | 4 |
| Missing-country notice | 5 (payload), 7 (UI) |
| `edit_url` empty fallback | 7 |
| Rep buttons fixed and pre-scoped; continent hidden when unmapped | 6 |
| Admin dropdown pickers reusing the popover markup | 6, 7, 8 |
| Tournament button admin-only and feature-gated | 6 |
| `export_courses` 403s a scoped viewer requesting another country | 3 |
| Omitted/`default` country resolves to the scoped country | 3 |
| `export_tournament` requires `manage_options` | 3 |
| `export_region` consumes the shared resolver | 3 |
| `region_for_country()` unit tests incl. case-sensitivity | 1 |
| Manual staging checks | Post-implementation |

No gaps.

**Placeholder scan:** No `TBD`, `TODO`, "similar to Task N", or bare
"add error handling" steps. Every code step carries the code.

**Type consistency:** `resolve()` returns the four-key array used identically in
Tasks 1, 3, 4, 5 and 6. `region_for_country()`, `region_label()` and
`region_countries()` keep one signature throughout. `$this->scope()` returns
`BlueWorx_Report_Scope` in every use. The response `scope` key written in Task 5
matches the `data.scope.missing_country` read in Task 7. The
`.bwudb-report-wrap` / `.bwudb-report-toggle` / `.bwudb-report-panel` /
`.bwudb-report-option` / `.bwudb-report-direct` class names are identical
across Tasks 6, 7 and 8.
