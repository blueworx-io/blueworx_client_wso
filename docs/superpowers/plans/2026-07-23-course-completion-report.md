# Course Completion Report Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a plugin-built "Course Report" CSV — one row per user in scope, each course's Passed/Incomplete status, completion date, and expiry — downloadable from the User Database page.

**Architecture:** A new pure `BlueWorx_Course_Catalog` owns the course list, labels, expiry rules and report column headers. A new `admin_post` endpoint in `BlueWorx_Reporting` runs one pivoted `$wpdb` query over `wp_learndash_user_activity`, formats rows against the catalog, and streams a CSV through the existing `BlueWorx_Csv_Export` helpers. A button in the User Database hero reuses the role-scoping report-button machinery.

**Tech Stack:** PHP 7.4-compatible WordPress plugin code. Tests are standalone PHP `assert()` scripts run with `php <file>` — no PHPUnit.

## Global Constraints

- Continues on branch `feat/user-db-role-scoping` (this builds on its report-button + scope code). Same 1.7.0 release.
- Text domain is `blueworx-client-wso` (hyphenated) in every `__()` / `esc_html__()` call. Never the underscore folder name.
- PHP 7.4 compatible: no typed properties, no `readonly`, no enums, no `match`.
- Every new/changed PHP file must pass `php -l`.
- Tests live in `.superpowers/sdd/tests/` as plain `assert()` scripts with absolute `require` paths, matching the existing files there. `.superpowers/` is entirely git-ignored — never stage test files.
- Pure decision logic is static and free of WordPress calls, so it is unit-testable without WordPress.
- All SQL values that derive from user input are bound via `$wpdb->prepare()`; trusted integer course IDs from the catalog may be interpolated after an `(int)` cast.
- CSV output uses the existing `BlueWorx_Csv_Export` trait helpers (`send_csv_download_headers()`, `write_csv_bom()`, `protect_csv_value()`).
- `report_course_completion` feature flag defaults **on**; it gates both the endpoint registration and the button.
- Administrators are unaffected by scope; a restricted viewer (WSO Rep) may export only their own country.
- Course full labels use an en-dash (U+2013, bytes `\xe2\x80\x93`) exactly, to preserve `BlueWorx_Federation_API` behaviour.

---

## File Structure

| File | Responsibility |
|---|---|
| `includes/class-blueworx-course-catalog.php` (create) | Ordered course list; report/full labels; expiry rule; status rank→label; report column headers. Pure, no WordPress. |
| `.superpowers/sdd/tests/test-course-catalog.php` (create) | Unit tests for the catalog. |
| `includes/class-blueworx-federation-api.php` (modify) | `course_name()` delegates to the catalog; drop the private `COURSE_MAP`. |
| `.superpowers/sdd/tests/test-course-map.php` (modify) | Require the catalog so the existing federation test still loads. |
| `includes/class-blueworx-feature-registry.php` (modify) | Add the `report_course_completion` slug (Reporting group, default on). |
| `.superpowers/sdd/tests/test-feature-registry.php` (modify) | Bump the non-locked-slug count 25 → 26. |
| `includes/class-blueworx-reporting.php` (modify) | Register + implement `export_course_report()` and the pivot-and-stream. |
| `includes/class-blueworx-user-database.php` (modify) | Render the Course Report button (admin picker / rep one-click). |
| `blueworx-datatalks-registration.php` (modify) | `require_once` the catalog; version stays 1.7.0. |
| `readme.txt` (modify) | Extend the 1.7.0 changelog entry. |

---

## Task 1: `BlueWorx_Course_Catalog` — course list, labels, expiry, headers (TDD)

**Files:**
- Create: `includes/class-blueworx-course-catalog.php`
- Test: `.superpowers/sdd/tests/test-course-catalog.php`

**Interfaces:**
- Consumes: nothing.
- Produces:
  - `BlueWorx_Course_Catalog::COURSES` — ordered `public const [int id => ['report_label'=>string,'full_label'=>string,'expiry_years'=>int]]`.
  - `report_label(int $id): string` — report label, `''` if unknown.
  - `full_label(int $id): string` — full course name, `''` if unknown.
  - `expires(int $id): bool` — true when `expiry_years > 0`.
  - `expiry_timestamp(int $id, int $completed_ts): ?int` — `$completed_ts + expiry_years years`, or `null` for a non-expiring course or `$completed_ts <= 0`.
  - `status_label($rank): string` — `2`+ → `'Passed'`, `1` → `'Incomplete'`, else `''`.
  - `course_column_headers(): array` — the ordered per-course header strings (19 of them).

- [ ] **Step 1: Write the failing test**

Create `.superpowers/sdd/tests/test-course-catalog.php`:

```php
<?php
define('ABSPATH', __DIR__);

require 'C:/Users/LukeMcfarland/Documents/GitHub/blueworx_client_wso/includes/class-blueworx-course-catalog.php';

// --- labels ---------------------------------------------------------------
assert(BlueWorx_Course_Catalog::report_label(1085) === 'Level 0',            'report_label L0');
assert(BlueWorx_Course_Catalog::report_label(3468) === 'Level 4/5',          'report_label L4/5');
assert(BlueWorx_Course_Catalog::report_label(2271) === 'Introductory Level', 'report_label intro');
assert(BlueWorx_Course_Catalog::report_label(4886) === 'Tournament Level',   'report_label tournament');
assert(BlueWorx_Course_Catalog::report_label(9999) === '',                   'report_label unknown -> empty');

// Full label must keep the en-dash byte-for-byte (federation API depends on it).
assert(BlueWorx_Course_Catalog::full_label(3282) === "WSO Level 3 \xe2\x80\x93 National", 'full_label L3 en-dash');
assert(BlueWorx_Course_Catalog::full_label(2271) === "Player Certificate \xe2\x80\x93 Introductory Level", 'full_label intro');
assert(BlueWorx_Course_Catalog::full_label(9999) === '', 'full_label unknown -> empty');

// --- expiry ---------------------------------------------------------------
assert(BlueWorx_Course_Catalog::expires(1802) === true,  'L1 expires');
assert(BlueWorx_Course_Catalog::expires(3282) === true,  'L3 expires');
assert(BlueWorx_Course_Catalog::expires(2271) === true,  'intro expires');
assert(BlueWorx_Course_Catalog::expires(1085) === false, 'L0 never expires');
assert(BlueWorx_Course_Catalog::expires(3468) === false, 'L4/5 never expires');

// A fixed completion timestamp: 2021-02-03 00:00:00 UTC.
$done = 1612310400;
assert(BlueWorx_Course_Catalog::expiry_timestamp(1802, $done) === strtotime('+2 years', $done), 'L1 +2y');
assert(BlueWorx_Course_Catalog::expiry_timestamp(3282, $done) === strtotime('+2 years', $done), 'L3 +2y');
assert(BlueWorx_Course_Catalog::expiry_timestamp(2271, $done) === strtotime('+3 years', $done), 'intro +3y');
assert(BlueWorx_Course_Catalog::expiry_timestamp(4886, $done) === strtotime('+3 years', $done), 'tournament +3y');
assert(BlueWorx_Course_Catalog::expiry_timestamp(1085, $done) === null, 'L0 no expiry');
assert(BlueWorx_Course_Catalog::expiry_timestamp(3468, $done) === null, 'L4/5 no expiry');
assert(BlueWorx_Course_Catalog::expiry_timestamp(1802, 0) === null,     'no completion -> no expiry');
assert(BlueWorx_Course_Catalog::expiry_timestamp(9999, $done) === null, 'unknown course -> no expiry');

// --- status rank ----------------------------------------------------------
assert(BlueWorx_Course_Catalog::status_label(2) === 'Passed',     'rank 2 -> Passed');
assert(BlueWorx_Course_Catalog::status_label(1) === 'Incomplete', 'rank 1 -> Incomplete');
assert(BlueWorx_Course_Catalog::status_label(0) === '',           'rank 0 -> blank');
assert(BlueWorx_Course_Catalog::status_label(null) === '',        'null -> blank');
assert(BlueWorx_Course_Catalog::status_label('') === '',          'empty -> blank');

// --- column headers -------------------------------------------------------
$expected = [
    'Level 0', 'Level 0 Completion Date',
    'Level 1', 'Level 1 Completion Date', 'Level 1 Expiry Date',
    'Level 2', 'Level 2 Completion Date', 'Level 2 Expiry Date',
    'Level 3', 'Level 3 Completion Date', 'Level 3 Expiry Date',
    'Level 4/5', 'Level 4/5 Completion Date',
    'Introductory Level', 'Introductory Level Completion Date', 'Introductory Level Expiry Date',
    'Tournament Level', 'Tournament Level Completion Date', 'Tournament Level Expiry Date',
];
assert(BlueWorx_Course_Catalog::course_column_headers() === $expected, 'course column headers match, in order');
assert(count(BlueWorx_Course_Catalog::course_column_headers()) === 19, '19 course columns');

echo "OK\n";
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php .superpowers/sdd/tests/test-course-catalog.php`
Expected: FAIL — `Failed opening required '.../includes/class-blueworx-course-catalog.php'`.

- [ ] **Step 3: Create the class**

Create `includes/class-blueworx-course-catalog.php`:

```php
<?php
/**
 * BlueWorx Course Catalog — the single source of truth for WSO LearnDash
 * courses: their IDs, report and full labels, expiry rules, and the derived
 * report column headers.
 *
 * Pure and WordPress-free so it is unit-testable, and shared so the Course
 * Report and BlueWorx_Federation_API cannot disagree about a course name.
 *
 * @package BlueWorx_Client_WSO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_Course_Catalog
{
    /**
     * Ordered course list. Order is the Course Report's column order:
     * Level 0 -> 4/5, then Introductory, then Tournament. Full labels keep the
     * en-dash (U+2013) exactly. expiry_years of 0 means the course never
     * expires (no expiry column in the report).
     */
    public const COURSES = [
        1085 => ['report_label' => 'Level 0',            'full_label' => "WSO Level 0 \xe2\x80\x93 Rules",                              'expiry_years' => 0],
        1802 => ['report_label' => 'Level 1',            'full_label' => "WSO Level 1 \xe2\x80\x93 Club",                               'expiry_years' => 2],
        2039 => ['report_label' => 'Level 2',            'full_label' => "WSO Level 2 \xe2\x80\x93 Tournament",                         'expiry_years' => 2],
        3282 => ['report_label' => 'Level 3',            'full_label' => "WSO Level 3 \xe2\x80\x93 National",                           'expiry_years' => 2],
        3468 => ['report_label' => 'Level 4/5',          'full_label' => "WSO Level 4 & Level 5 \xe2\x80\x93 Continental / World",       'expiry_years' => 0],
        2271 => ['report_label' => 'Introductory Level', 'full_label' => "Player Certificate \xe2\x80\x93 Introductory Level",          'expiry_years' => 3],
        4886 => ['report_label' => 'Tournament Level',   'full_label' => "Player Certificate \xe2\x80\x93 Tournament Level",            'expiry_years' => 3],
    ];

    public static function report_label(int $id): string
    {
        return (string) (self::COURSES[$id]['report_label'] ?? '');
    }

    public static function full_label(int $id): string
    {
        return (string) (self::COURSES[$id]['full_label'] ?? '');
    }

    public static function expires(int $id): bool
    {
        return (int) (self::COURSES[$id]['expiry_years'] ?? 0) > 0;
    }

    /**
     * Expiry timestamp for a completion, or null when the course does not
     * expire or there is no real completion.
     *
     * @param int $id           Course ID.
     * @param int $completed_ts Unix completion timestamp; <= 0 means none.
     * @return int|null
     */
    public static function expiry_timestamp(int $id, int $completed_ts): ?int
    {
        $years = (int) (self::COURSES[$id]['expiry_years'] ?? 0);

        if ($years <= 0 || $completed_ts <= 0) {
            return null;
        }

        return strtotime('+' . $years . ' years', $completed_ts) ?: null;
    }

    /**
     * Map a status rank to its label. The pivot query emits 2 for a completed
     * course, 1 for an existing-but-incomplete one, and NULL when the user has
     * no activity row for the course.
     *
     * @param mixed $rank
     * @return string
     */
    public static function status_label($rank): string
    {
        $rank = (int) $rank;

        if ($rank >= 2) {
            return 'Passed';
        }

        if ($rank === 1) {
            return 'Incomplete';
        }

        return '';
    }

    /**
     * The ordered per-course report column headers: for each course, its label
     * and "<label> Completion Date", plus "<label> Expiry Date" when it expires.
     *
     * @return array<int, string>
     */
    public static function course_column_headers(): array
    {
        $headers = [];

        foreach (self::COURSES as $course) {
            $headers[] = $course['report_label'];
            $headers[] = $course['report_label'] . ' Completion Date';

            if ((int) $course['expiry_years'] > 0) {
                $headers[] = $course['report_label'] . ' Expiry Date';
            }
        }

        return $headers;
    }
}
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `php .superpowers/sdd/tests/test-course-catalog.php`
Expected: `OK`

- [ ] **Step 5: Lint and commit**

```bash
php -l includes/class-blueworx-course-catalog.php
git add includes/class-blueworx-course-catalog.php
git commit -m "feat(course-catalog): shared WSO course list, labels, expiry and report headers"
```

---

## Task 2: `BlueWorx_Federation_API` delegates to the catalog

**Files:**
- Modify: `includes/class-blueworx-federation-api.php` — `COURSE_MAP` const (lines 36-47), `course_name()` (lines 254-257)
- Modify: `.superpowers/sdd/tests/test-course-map.php` — add the catalog require

**Interfaces:**
- Consumes: `BlueWorx_Course_Catalog::full_label(int $id): string` from Task 1.
- Produces: `BlueWorx_Federation_API::course_name(string $course_id): string` unchanged in signature and output.

- [ ] **Step 1: Add the catalog require to the existing federation test**

`test-course-map.php` requires the federation class, which will now reference
`BlueWorx_Course_Catalog`. In `.superpowers/sdd/tests/test-course-map.php`,
immediately before the line
`require 'C:/Users/LukeMcfarland/Documents/GitHub/blueworx_client_wso/includes/class-blueworx-federation-api.php';`
add:

```php
require 'C:/Users/LukeMcfarland/Documents/GitHub/blueworx_client_wso/includes/class-blueworx-course-catalog.php';
```

- [ ] **Step 2: Run the federation test to confirm the current state**

Run: `php .superpowers/sdd/tests/test-course-map.php`
Expected: `OK` — federation still uses its own map, and the added require is harmless.

- [ ] **Step 3: Remove the duplicated map**

In `includes/class-blueworx-federation-api.php`, delete the `COURSE_MAP`
constant and its docblock — the block from the `/**` line documenting
"Verbatim course ID → course name map (from WSO snippet 41)." down to and
including the closing `];` (currently lines 35-47).

- [ ] **Step 4: Delegate `course_name()` to the catalog**

Still in `includes/class-blueworx-federation-api.php`, replace the
`course_name()` method (currently lines 254-257) with:

```php
    private function course_name(string $course_id): string
    {
        // Delegates to BlueWorx_Course_Catalog, the single source of truth for
        // course names, so this endpoint and the Course Report cannot disagree.
        return BlueWorx_Course_Catalog::full_label((int) $course_id);
    }
```

- [ ] **Step 5: Confirm the map is gone**

Run: `grep -n "COURSE_MAP" includes/class-blueworx-federation-api.php`
Expected: no output (exit status 1).

- [ ] **Step 6: Run the federation test to verify delegation is faithful**

Run: `php .superpowers/sdd/tests/test-course-map.php`
Expected: `OK` — `course_name('3282')` still returns `WSO Level 3 – National`, unknown still returns `''`. This proves the catalog's `full_label` matches the map it replaced.

- [ ] **Step 7: Lint and commit**

```bash
php -l includes/class-blueworx-federation-api.php
git add includes/class-blueworx-federation-api.php
git commit -m "refactor(federation-api): delegate course names to BlueWorx_Course_Catalog"
```

---

## Task 3: Feature flag `report_course_completion`

**Files:**
- Modify: `includes/class-blueworx-feature-registry.php` — Reporting group `items` array (~line 190-219)
- Modify: `.superpowers/sdd/tests/test-feature-registry.php` — the count assertion (line 32)

**Interfaces:**
- Consumes: nothing.
- Produces: `BlueWorx_Feature_Registry::enabled('report_course_completion')` — true by default.

- [ ] **Step 1: Update the count assertion first (red)**

In `.superpowers/sdd/tests/test-feature-registry.php`, change:

```php
assert(count($states) === 25);
```

to:

```php
assert(count($states) === 26);
```

- [ ] **Step 2: Run the registry test to verify it fails**

Run: `php .superpowers/sdd/tests/test-feature-registry.php`
Expected: FAIL — an `AssertionError` on the count (still 25 non-locked slugs).

- [ ] **Step 3: Add the feature slug**

In `includes/class-blueworx-feature-registry.php`, in the `'Reporting'` group's
`items` array, immediately after the `report_tournament_export` item's closing
`],`, add:

```php
                    [
                        'slug'        => 'report_course_completion',
                        'name'        => 'Course completion report',
                        'description' => 'CSV report of every user\'s LearnDash course completions, statuses and expiry.',
                        'default'     => '1',
                        'lock'        => false,
                    ],
```

- [ ] **Step 4: Run the registry test to verify it passes**

Run: `php .superpowers/sdd/tests/test-feature-registry.php`
Expected: `OK` — 26 non-locked slugs.

- [ ] **Step 5: Lint and commit**

```bash
php -l includes/class-blueworx-feature-registry.php
git add includes/class-blueworx-feature-registry.php
git commit -m "feat(reporting): add report_course_completion feature flag (default on)"
```

---

## Task 4: Course Report export endpoint

**Files:**
- Modify: `includes/class-blueworx-reporting.php` — constructor registration block (~line 92-101), and add `export_course_report()` + `stream_course_report()` near the other export endpoints (after `export_region()`, ~line 370)

**Interfaces:**
- Consumes: `new BlueWorx_Report_Scope()` (public `$is_unrestricted`, `$country`); `BlueWorx_Course_Catalog::COURSES`, `course_column_headers()`, `status_label()`, `expiry_timestamp()`; the trait helpers `guard_export()`, `send_csv_download_headers()`, `write_csv_bom()`, `protect_csv_value()`.
- Produces: `admin_post_blueworx_export_course_report` → `export_course_report()`.

- [ ] **Step 1: Register the endpoint behind the flag**

In `includes/class-blueworx-reporting.php`, in the constructor, immediately
after the `report_continent_export` registration block (the
`if (BlueWorx_Feature_Registry::enabled('report_continent_export')) { ... }`),
add:

```php
        if (BlueWorx_Feature_Registry::enabled('report_course_completion')) {
            add_action('admin_post_blueworx_export_course_report', [$this, 'export_course_report']);
        }
```

- [ ] **Step 2: Add the endpoint handler**

In `includes/class-blueworx-reporting.php`, immediately after the
`export_region()` method's closing `}`, add:

```php
    /**
     * admin_post_blueworx_export_course_report — LearnDash course completion CSV.
     *
     * Gated by report_course_completion (constructor) and EXPORT_CAP + nonce +
     * rate-limit (guard_export). Country resolution mirrors export_courses():
     * a restricted viewer is forced to their own country and 403s on any other;
     * an admin uses the requested country, or all countries for 'default'/none.
     */
    public function export_course_report(): void
    {
        $this->guard_export();

        $scope   = new BlueWorx_Report_Scope();
        $country = isset($_GET['country']) ? sanitize_text_field(wp_unslash($_GET['country'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        if (!$scope->is_unrestricted) {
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

        $filter   = ($country !== '' && $country !== 'default') ? $country : null;
        $filename = 'course_report' . ($filter !== null ? '_' . sanitize_file_name($country) : '_all') . '_' . gmdate('F_Y') . '.csv';

        $this->stream_course_report($filter, $filename);
    }

    /**
     * Build the pivoted LearnDash completion query, format each row against the
     * course catalog, and stream it as a CSV download, then exit.
     *
     * One row per user in scope. Course data is pivoted with MAX(CASE ...):
     * a status rank of 2 (completed) / 1 (row exists, incomplete) / NULL (no
     * row), and the latest activity_completed timestamp. Expiry is computed in
     * PHP so the rule lives in the unit-tested catalog, not in SQL.
     *
     * @param string|null $country_filter Country to scope to, or null for all.
     * @param string      $filename       CSV download filename.
     */
    private function stream_course_report(?string $country_filter, string $filename): void
    {
        global $wpdb;

        // Trusted integer course IDs from the catalog; safe to interpolate.
        $select_courses = [];
        foreach (array_keys(BlueWorx_Course_Catalog::COURSES) as $course_id) {
            $course_id = (int) $course_id;
            $select_courses[] = "MAX(CASE WHEN a.course_id = {$course_id} THEN IF(a.activity_status = 1, 2, 1) END) AS status_{$course_id}";
            $select_courses[] = "MAX(CASE WHEN a.course_id = {$course_id} THEN a.activity_completed END) AS completed_{$course_id}";
        }

        $select = "u.display_name AS display_name, u.user_email AS user_email,"
            . " MAX(CASE WHEN um.meta_key = 'federation' THEN um.meta_value END) AS federation,"
            . " MAX(CASE WHEN um.meta_key = 'country' THEN um.meta_value END) AS country,"
            . " MAX(CASE WHEN um.meta_key = 'level_3_status' THEN um.meta_value END) AS level_3_status,"
            . implode(', ', $select_courses);

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $sql = "SELECT {$select}"
            . " FROM {$wpdb->users} u"
            . " LEFT JOIN {$wpdb->usermeta} um ON um.user_id = u.ID AND um.meta_key IN ('federation', 'country', 'level_3_status')"
            . " LEFT JOIN {$wpdb->prefix}learndash_user_activity a ON a.user_id = u.ID AND a.activity_type = 'course'";

        if ($country_filter !== null) {
            // Restrict to users in one country via an indexed meta join; the
            // country value is the only user-supplied input and is bound.
            $sql .= $wpdb->prepare(
                " INNER JOIN {$wpdb->usermeta} sc ON sc.user_id = u.ID AND sc.meta_key = 'country' AND sc.meta_value = %s",
                $country_filter
            );
        }

        $sql .= " GROUP BY u.ID, u.display_name, u.user_email ORDER BY u.display_name ASC";

        $rows = $wpdb->get_results($sql, ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        if (empty($rows)) {
            wp_die(esc_html__('No data found.', 'blueworx-client-wso'), 404);
        }

        if (ob_get_length()) {
            ob_end_clean();
        }

        $this->send_csv_download_headers($filename);

        // Streaming a CSV download to the PHP output buffer; the WP_Filesystem
        // API does not apply to an output stream, so direct stream calls are used.
        // phpcs:disable WordPress.WP.AlternativeFunctions
        $output = fopen('php://output', 'w');

        $this->write_csv_bom($output);

        $header = array_merge(
            ['User Name', 'User Email', 'Federation', 'Country'],
            BlueWorx_Course_Catalog::course_column_headers(),
            ['Level 3 Status']
        );
        fputcsv($output, array_map([$this, 'protect_csv_value'], $header));

        foreach ($rows as $row) {
            fputcsv($output, array_map([$this, 'protect_csv_value'], $this->build_course_report_row($row)));
        }

        fclose($output);
        // phpcs:enable WordPress.WP.AlternativeFunctions
        exit;
    }

    /**
     * Assemble one CSV line from a pivoted query row, in report column order.
     *
     * @param array<string, mixed> $row Associative query row.
     * @return array<int, string>
     */
    private function build_course_report_row(array $row): array
    {
        $line = [
            (string) ($row['display_name'] ?? ''),
            (string) ($row['user_email'] ?? ''),
            (string) ($row['federation'] ?? ''),
            (string) ($row['country'] ?? ''),
        ];

        foreach (BlueWorx_Course_Catalog::COURSES as $course_id => $course) {
            $completed = (int) ($row['completed_' . $course_id] ?? 0);

            $line[] = BlueWorx_Course_Catalog::status_label($row['status_' . $course_id] ?? null);
            $line[] = $completed > 0 ? gmdate('Y-m-d', $completed) : '';

            if ((int) $course['expiry_years'] > 0) {
                $expiry = BlueWorx_Course_Catalog::expiry_timestamp((int) $course_id, $completed);
                $line[] = $expiry !== null ? gmdate('Y-m-d', $expiry) : '';
            }
        }

        $line[] = (string) ($row['level_3_status'] ?? '');

        return $line;
    }
```

- [ ] **Step 3: Lint**

Run: `php -l includes/class-blueworx-reporting.php`
Expected: `No syntax errors detected in includes/class-blueworx-reporting.php`

- [ ] **Step 4: Re-run the reporting-adjacent unit tests**

Run: `php .superpowers/sdd/tests/test-region.php && php .superpowers/sdd/tests/test-report-scope.php && php .superpowers/sdd/tests/test-course-catalog.php`
Expected: `OK` three times.

- [ ] **Step 5: Trace the four personas (no DB here — reason it through)**

Confirm in your report: an admin with `country=default`/omitted streams all users; an admin with `country=France` scopes via the `sc` join; a Rep is forced to `$scope->country` and 403s on another country or on no country; the header row and every data row have the same column count (4 + 19 + 1 = 24). No user value reaches the SQL except `$country_filter`, which is bound via `prepare()`.

- [ ] **Step 6: Commit**

```bash
git add includes/class-blueworx-reporting.php
git commit -m "feat(reporting): course completion CSV export endpoint, scoped by country"
```

---

## Task 5: Course Report button on the User Database page

**Files:**
- Modify: `includes/class-blueworx-user-database.php` — `render_report_buttons()` (~line 246-300) and `render_scoped_report_buttons()` (~line 300-330)

**Interfaces:**
- Consumes: `render_report_picker()`, `render_scoped_report_buttons()`, `report_url()`, `$this->scope()`, `$this->get_field_values('country')`, `BlueWorx_Feature_Registry::enabled()`.
- Produces: nothing consumed later.

- [ ] **Step 1: Add the admin picker**

In `includes/class-blueworx-user-database.php`, in `render_report_buttons()`,
after the Tournament picker block (the
`if (BlueWorx_Feature_Registry::enabled('report_tournament_export')) { ... }`)
and before the method's closing `}`, add:

```php
        if (BlueWorx_Feature_Registry::enabled('report_course_completion')) {
            $this->render_report_picker(
                'course',
                __('Course Report', 'blueworx-client-wso'),
                array_merge(
                    [['value' => 'default', 'label' => __('All countries', 'blueworx-client-wso')]],
                    $this->get_field_values('country')['values']
                ),
                'blueworx_export_course_report',
                'country'
            );
        }
```

This is the last block before the method's closing `}`. It runs only for an
unrestricted viewer: `render_report_buttons()` early-returns into
`render_scoped_report_buttons()` for a Rep at the top of the method, so
everything below that return is the admin path.

- [ ] **Step 2: Add the Rep one-click button**

Still in `includes/class-blueworx-user-database.php`, in
`render_scoped_report_buttons()`, after the continent-button block and before
the method's closing `}`, add:

```php
        if ($scope->country !== '' && BlueWorx_Feature_Registry::enabled('report_course_completion')) {
            printf(
                '<a class="button bwudb-report-direct" href="%s" target="_blank" rel="noreferrer noopener">%s</a>',
                esc_url($this->report_url('blueworx_export_course_report', ['country' => $scope->country])),
                esc_html(
                    sprintf(
                        /* translators: %s: the viewer's own country. */
                        __('Download %s Course Report', 'blueworx-client-wso'),
                        $scope->country
                    )
                )
            );
        }
```

- [ ] **Step 3: Lint**

Run: `php -l includes/class-blueworx-user-database.php`
Expected: `No syntax errors detected in includes/class-blueworx-user-database.php`

- [ ] **Step 4: Run the user-database unit test**

Run: `php .superpowers/sdd/tests/test-user-db-scope-query.php`
Expected: `OK`

- [ ] **Step 5: Commit**

```bash
git add includes/class-blueworx-user-database.php
git commit -m "feat(user-db): Course Report button, admin picker and Rep one-click"
```

---

## Task 6: Wire the require, changelog, and rebuild the zip

**Files:**
- Modify: `blueworx-datatalks-registration.php` — require block (~line 40-52)
- Modify: `readme.txt` — 1.7.0 changelog entry (~line 29)

**Interfaces:**
- Consumes: all previous tasks.
- Produces: `../blueworx-client-wso.zip`.

- [ ] **Step 1: Require the catalog before its consumers**

In `blueworx-datatalks-registration.php`, immediately after the
`require_once __DIR__ . '/includes/class-blueworx-config.php';` line, add:

```php
require_once __DIR__ . '/includes/class-blueworx-course-catalog.php';
```

The catalog is pure and must load before `class-blueworx-federation-api.php`
and `class-blueworx-reporting.php`, which now reference it.

- [ ] **Step 2: Verify the load order resolves**

Run: `grep -n "class-blueworx-course-catalog\|class-blueworx-federation-api\|class-blueworx-reporting" blueworx-datatalks-registration.php`
Expected: the catalog require line number is lower than both the federation-api and reporting require lines.

- [ ] **Step 3: Extend the changelog**

In `readme.txt`, at the end of the existing `= 1.7.0 =` entry (append to that
paragraph, before the blank line above `= 1.6.3 =`), add:

```
 Added a Course Report download: a CSV of every user's LearnDash course completions — Passed/Incomplete status, completion date, and expiry date for the courses that expire (Level 1/2/3 after two years, Introductory and Tournament after three) — plus Federation, Country and Level 3 Status. Country-scoped like the other reports; administrators pick a country or all, Reps get their own.
```

- [ ] **Step 4: Run the whole test suite**

Run: `for t in .superpowers/sdd/tests/*.php; do echo "== $t"; php "$t" || exit 1; done`
Expected: every test prints `OK`.

- [ ] **Step 5: Lint every changed PHP file**

Run: `php -l blueworx-datatalks-registration.php && php -l includes/class-blueworx-course-catalog.php && php -l includes/class-blueworx-federation-api.php && php -l includes/class-blueworx-feature-registry.php && php -l includes/class-blueworx-reporting.php && php -l includes/class-blueworx-user-database.php`
Expected: `No syntax errors detected` six times.

- [ ] **Step 6: Rebuild the zip**

Run: `php -d extension=zip bin/build-plugin-zip.php`
Expected: it reports writing `blueworx-client-wso.zip` to the parent folder.

- [ ] **Step 7: Verify the new class ships with forward-slash paths**

Run:

```bash
php -d extension=zip -r '$z = new ZipArchive();
$z->open(dirname(getcwd()) . "/blueworx-client-wso.zip");
$bad = 0;
for ($i = 0; $i < $z->numFiles; $i++) {
    if (strpos($z->getNameIndex($i), chr(92)) !== false) { $bad++; }
}
echo "entries=" . $z->numFiles . " backslashes=" . $bad . "\n";
echo "catalog present: " . var_export($z->locateName("blueworx-client-wso/includes/class-blueworx-course-catalog.php") !== false, true) . "\n";'
```

Expected: `backslashes=0` and `catalog present: true`.

- [ ] **Step 8: Commit**

```bash
git add blueworx-datatalks-registration.php readme.txt
git commit -m "chore(course-report): wire course catalog require and document the report"
```

---

## Post-implementation: manual verification on staging

Cannot be exercised without WordPress + LearnDash data.

- [ ] Admin: Course Report picker downloads `course_report_all_<Month_Year>.csv` (all countries) and `course_report_<Country>_<Month_Year>.csv` for a chosen country; the 24 columns appear in the spec's order.
- [ ] Spot-check one referee against the old view: Passed/Incomplete and completion dates match; expiry lands +2y (Level 1/2/3) and +3y (Introductory/Tournament); Level 0 and Level 4/5 have no expiry column.
- [ ] A never-started course shows blank status and blank date.
- [ ] WSO Rep: sees a "Download <country> Course Report" button, gets only their own country, and URL-editing `country` to another country returns 403.
- [ ] Disabling `report_course_completion` in settings removes both the button and the endpoint (the link 403s/404s only if crafted, and the button is gone).

---

## Self-Review

**Spec coverage:**

| Spec requirement | Task |
|---|---|
| New plugin-built Course Report CSV, wide, one row per user | 4 |
| Identifying columns User Name/Email/Federation/Country | 4 |
| Per-course Status + Completion Date; Expiry only for expiring courses | 1 (headers), 4 (rows) |
| Expiry rule L1/2/3 +2y, Intro/Tournament +3y, L0/L4-5 none | 1 |
| Level 3 Status final column | 4 |
| All users in scope, blank where no activity (left join) | 4 |
| Access: EXPORT_CAP + flag; admin any country, Rep own only, 403 on mismatch | 4 |
| Shared course catalog; federation-api delegates; datatalks-sync left alone | 1, 2 |
| `report_course_completion` flag, default on, gates endpoint + button | 3, 4, 5 |
| Filename `course_report_<Country\|all>_<Month_Year>.csv` | 4 |
| Button: admin picker / Rep one-click, reusing report machinery | 5 |
| 404 on no data; 403s per the error table | 4 |
| Pure unit tests for expiry, labels, status, headers | 1 |
| en-dash preserved for federation-api parity | 1, 2 |

No gaps.

**Placeholder scan:** No `TBD`/`TODO`/"similar to"/bare "handle errors". Every code step carries its code.

**Type consistency:** `BlueWorx_Course_Catalog` method names and signatures (`report_label`, `full_label`, `expires`, `expiry_timestamp`, `status_label`, `course_column_headers`, `COURSES`) are identical across Tasks 1, 2, 4. The query aliases `status_<id>` / `completed_<id>` written in Task 4's SQL match the keys read in `build_course_report_row()`. The action `blueworx_export_course_report` is identical in the Task 4 registration, the Task 4 handler, and the Task 5 button URLs. The flag `report_course_completion` is identical across Tasks 3, 4, 5.
