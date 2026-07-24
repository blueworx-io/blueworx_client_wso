# User Database role scoping and report buttons — design

**Date:** 2026-07-23
**Status:** Approved for planning
**Affects:** `BlueWorx_User_Database`, `BlueWorx_Reporting`, new `BlueWorx_Report_Scope`

## Problem

`/wso-user-database/` is gated on `manage_options`, so only administrators can
reach it. The three legacy CSV exports it should absorb had a wider audience:
the country course report and the tournament report were open to administrators
and authors ("WSO Rep"), and the continent report was open to every logged-in
user for their own region.

We want the page open to WSO Reps, with each viewer restricted to the data they
are entitled to, and one-click download buttons for the reports so nobody has to
configure the table to get a standard export.

## The three legacy reports

| Report | Source view | Filter | Filename stem |
|---|---|---|---|
| Country course | `WSO_Course_Reporting` | `Country = X`; `default`/omitted = all | `data_export_<Country\|all>_<Month_Year>.csv` |
| Tournament | `WSO_Tournament_Reporting` | `Tournament Accreditation = X`; omitted = all | `tournament_export[_<Accred>]_<Month_Year>.csv` |
| Continent | `WSO_Course_Reporting` | `Country IN (region list)` | `data_export_<Region>_<Month_Year>.csv` |

These are MySQL views, not WordPress tables. Their columns cannot be inspected
from the development machine; the design deliberately avoids assuming any
column beyond the two filter columns already in use.

## Decisions

| Question | Decision |
|---|---|
| Who may open the page | Administrator (all rows); `EXPORT_CAP` holder without `manage_options`, i.e. WSO Rep (own country only); everyone else 403 |
| Columns for Reps | Identical to admin — same columns, same Config Report picker |
| Report button parameters | Reps: fixed, pre-scoped, one click. Admins: dropdown picker per report |
| Tournament report for Reps | Not offered. Admin-only button |
| Rep with missing/unmatched country | Page loads, table empty, explanatory notice. Continent button hidden when the country matches no region |

Rationale for the column decision: the country CSV export already hands a Rep
the same population, so suppressing columns on screen protects nothing while
creating a second UI to maintain.

Rationale for tournament being admin-only: `WSO_Tournament_Reporting` has no
country dimension, so a Rep-facing button could not be scoped without assuming
a `Country` column we cannot verify. No Rep-facing tournament button existed
before, and `report_tournament_export` defaults off.

## Architecture

### `BlueWorx_Report_Scope` (new)

A single resolver answering "what may this person see", consumed by every path
that reads user data. Chosen over inline per-call-site checks because the same
rule would otherwise be restated in six places (page gate, `ajax_load_users`,
`ajax_field_values`, `export_users`, `export_courses`, `export_region`) and
drift — a Rep hitting `ajax_field_values` directly would enumerate every
country's values while their table showed one country.

Rejected alternative: a global `pre_get_users` filter. It would catch paths we
forget, but also rewrite the main Users screen and other plugins' user queries.
Blast radius too wide.

```
BlueWorx_Report_Scope::for_current_user(): self

  ->can_view        bool    may open the page at all
  ->is_unrestricted bool    true for manage_options
  ->country         string  '' when unrestricted or unset
  ->region          string  '' when unrestricted, unset, or unmatched
```

Resolution order:

1. `manage_options` → `can_view = true`, `is_unrestricted = true`, country and
   region `''`.
2. `EXPORT_CAP` → `can_view = true`, `is_unrestricted = false`, country from the
   ACF `country` field via `BlueWorx_Acf_Reader::acf_user_value()`, region from
   `region_for_country()`.
3. Otherwise → `can_view = false`.

`REGIONS` and `region_for_country()` move out of `BlueWorx_Reporting` and onto
`BlueWorx_Report_Scope` as a public constant and a public static method, so both
modules use one region map. `BlueWorx_Reporting` keeps its current behaviour by
delegating to them.

Unlike the other classes in `includes/`, this one registers no hooks and is not
constructed in the main plugin file — callers obtain instances only through the
static factory. It is `require_once`d before
`class-blueworx-user-database.php`.

### Page and table scoping

- The gate at `class-blueworx-user-database.php:101` becomes `$scope->can_view`
  instead of `current_user_can('manage_options')`.
- `add_admin_link()` registers the Users submenu under `EXPORT_CAP` so Reps see
  the menu item.
- `build_base_query_args()` gains one clause: when `!is_unrestricted`, AND a
  `meta_query` row of `country = $scope->country` into the existing meta query.
  The on-screen table and the user CSV export both route through this method,
  so one edit scopes both.
- `get_field_values()` does **not** route through `build_base_query_args()` — it
  runs its own raw `DISTINCT meta_value` scan over `wp_usermeta`. When scoped it
  must join to the viewer's country so a Rep's filter dropdowns cannot enumerate
  values belonging to other countries, and its transient cache key must include
  the scope country so one Rep's cached list is never served to another. This
  path only bites for fields with no ACF choices (choice fields return their
  defined options and touch no user data), but it must be closed regardless.
- `count_total_users()` (the "Site users" tile) counts every user on the site.
  When scoped it must count only the viewer's country, and its transient key
  must likewise include the scope country.
- A scoped user with an empty country produces a query matching nothing. The
  response carries a flag that renders a notice explaining the profile country
  is missing, with a link to the referee profile — a silent empty table would
  read as a bug.
- `ajax_load_users`, `ajax_field_values` and `export_users` replace their
  `current_user_can('manage_options')` checks with `$scope->can_view`.
- `get_edit_user_link()` returns `''` for a Rep viewing another user, so
  `row.edit_url` being empty must render the name as plain text rather than a
  dead link. This is a change in `renderRows()` in `assets/user-database.js`.

### Report buttons

Three buttons in the hero beside Export CSV, rendered server-side from the
scope. No new export endpoints — they link to the existing `admin_post`
handlers with the existing `wso_export` nonce.

Rep view:

- **Download Country Report** → `blueworx_export_courses` with `country` fixed
  to their own.
- **Download Continent Report** → `blueworx_export_region` with `export_region`
  fixed to their own region. Hidden when `region` is `''`.
- No tournament button.

Admin view — each button opens a dropdown, reusing the existing
`.bwudb-acf-filter-panel` popover markup and JavaScript so no new CSS is needed:

- **Country Report** → "All countries" plus the ACF `country` field's choices,
  sourced from the existing `get_field_values('country')`.
- **Continent Report** → the six region labels from `REGIONS`.
- **Tournament Report** → "All accreditations" plus the
  `tournament_accreditation` field's choices. Rendered only when
  `BlueWorx_Feature_Registry::enabled('report_tournament_export')`, which
  defaults off and must be switched on for this button to appear.

The buttons never read table state. This is deliberate: the requirement is a
standard export without configuring the table.

### Server-side enforcement

Buttons are UI, not security. Each endpoint independently re-derives the scope:

- `export_courses` — when `!is_unrestricted`, the requested `country` must equal
  `$scope->country`, else `wp_die(403)`. An omitted or `default` country
  resolves to the scoped country rather than "all".
- `export_region` — the pre-existing code gated its own-region check behind
  `!current_user_can(EXPORT_CAP)`, so a Rep skipped it entirely and could
  export any of the six regions. `EXPORT_CAP` is on the `author` role and the
  `wso_export` nonce is shared, so this was reachable by editing the URL. The
  gate becomes `$scope->is_unrestricted`, giving: admin → any region; Rep →
  own region only; other logged-in user → own region only; logged out → 403.
  An unmapped or empty region is always denied. Authorisation runs before the
  nonce check and the rate limit so denied callers cannot burn the shared
  anonymous rate-limit slot.
- `export_tournament` — requires `manage_options` rather than `EXPORT_CAP`.
- `export_users` (the user-table CSV) — scoped through
  `build_base_query_args()` as above.

A Rep editing `&country=` in the URL therefore gets a 403, not another
country's data.

## Error handling

| Condition | Behaviour |
|---|---|
| Not logged in | `auth_redirect()` (unchanged) |
| Logged in, no `EXPORT_CAP` | `wp_die` 403, unchanged copy |
| Rep, no ACF country | Page loads, 0 rows, notice naming the cause and linking to the referee profile |
| Rep, country matches no region | Page and country report work; continent button hidden |
| Rep requests another country's export | `wp_die` 403 |
| Non-admin requests tournament export | `wp_die` 403 |
| Report view returns no rows | Existing `wp_die` 404 "No data found." |

## Testing

Unit-testable without WordPress:

- `region_for_country()` — known country, unknown country, empty string, and a
  case-mismatched value (`"united states"` must not match `"United States"`).

Requires WordPress; verify manually on staging:

- Scope resolution for each of the three tiers.
- Rep sees only their country in the table, in the field-value dropdowns, in
  the "Site users" tile and in the user CSV export.
- Two Reps in different countries do not see each other's cached field values
  (exercises the scope-keyed transients).
- Rep with no country: empty table plus notice, not a 403 and not a silent
  blank.
- Rep URL-editing `&country=` to another country: 403.
- Non-admin hitting `admin_post_blueworx_export_tournament`: 403.
- Admin pickers produce the same CSVs the legacy URLs did — compare filenames
  and header rows against the table above.

## Known risk

The ACF `country` field's stored values and the `REGIONS` country strings are
independent lists matched strictly and case-sensitively. Mismatches
(`"USA"` vs `"United States"`, `"Netherlands"` vs `"Nederlands"`) silently hide
the continent button for affected Reps. This design does not reconcile them; an
audit of distinct stored country values against the region map was offered and
deferred. Worth doing before or soon after rollout.

## Out of scope

- Reconciling ACF country values with the region map.
- Any change to the `WSO_Course_Reporting` / `WSO_Tournament_Reporting` views.
- Removing the legacy dashboard shortcodes; `[user_reporting_shortcode]` and
  `[continent_reporting_shortcode]` keep working for referees who are not Reps
  and never reach this page.
