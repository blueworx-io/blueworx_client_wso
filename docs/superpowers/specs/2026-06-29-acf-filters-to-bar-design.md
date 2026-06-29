# ACF filters in the filter bar + per-column sorting — User Database — Design

Date: 2026-06-29
Feature area: User Database standalone page (`/wso-user-database/`)
Status: Approved (revised after live feedback)

## Summary

Three combined changes to the v1.4.0 ACF value-filter feature on the User
Database page:

1. **Relocate** the per-field value-filter selectors out of the column-picker
   popover into the filter bar (next to Role), and move + rename the
   column-picker button to the hero between "← Dashboard" and "Export CSV" as
   "Config Report".
2. **Restrict filters** to a fixed allowlist of 7 ACF fields; only these get a
   value-filter dropdown (when shown as a column).
3. **Make every column sortable except Role** — including all ACF data columns,
   sorted by their stored value in SQL (numeric fields numerically).

## Decisions (from brainstorming)

- **Filterable allowlist (7 fields, by ACF field name):** `country`,
  `federation`, `level_3_status`, `level_4_approved`, `psa_group_communications`,
  `tournament_accreditation`, `latest_course` (label "WSO Level").
- **Default columns = the 7 filterable fields** (those that exist), so all 7
  filter dropdowns are visible on load; users can add/remove columns in Config
  Report.
- **Sorting:** all columns sortable EXCEPT Role. The 7 filterable columns are
  ALSO sortable (filter + sort). ACF columns sort by usermeta value; `number`
  fields sort numerically. Users with no value for the sorted field are included
  and group at MySQL's natural NULL position (top on ascending, bottom on
  descending).
- **Role** is left non-sortable (roles are stored as serialized capabilities;
  no clean SQL sort).
- Bar filter control = labelled button + popover (search + value checkbox-list),
  reusing the existing lazy fetch, `valueCache`, 200-cap, and `acf_filter[][]`
  request param. Backend filter semantics unchanged.

## Detailed design

### Hero actions
Order: `← Dashboard` · `Config Report` · `Export CSV`. The renamed column-picker
button (`#bwudb-columns-toggle`) and its popover (`#bwudb-columns`) move into the
hero. The hero's `overflow: hidden` (for the decorative ring) is moved to a
dedicated clipped background layer (`.bwudb-hero-bg`) so the Config Report
dropdown can open over the page un-clipped.

### Config Report popover (column picker)
Column checkboxes only (one per available ACF field). Each toggle carries
`data-field` and `data-filterable` ("1"/"0"). Toggling a column shows/hides the
table column, syncs the bar filter dropdowns (only filterable shown fields get
one), and reloads.

### Filter bar
Flex-wrap layout: Search (grows) · Role · `#bwudb-acf-filters` (dynamic
dropdowns, `display: contents`) · Rows. JS builds one `.bwudb-acf-filter`
(button + count badge + popover) per shown **filterable** column, in column
order.

### Bar filter dropdown
Button (field label + `· N` count when active) → popover with search box + value
checkbox-list, lazy-loaded once via `blueworx_user_database_field_values`
(cached), 200-cap truncation note. Ticking values updates `state.acfFilters`,
resets to page 1, reloads table + export. In-list search filters options
client-side only. Outside-click closes any open popover; opening one closes
others.

### Filterable allowlist (backend)
`get_acf_user_fields()` adds `'filterable' => bool` per field (true if the field
name is in the allowlist), exposed via
`apply_filters('blueworx_user_database_filterable_fields', $allowlist)`. The
allowlist is the 7 fields above. The flag is surfaced to the front-end via the
`data-filterable` attribute on each Config Report checkbox (not via the table
response payload).

### Default columns (backend)
`get_default_acf_fields()` returns the filterable allowlist intersected with the
available fields (preserving allowlist order); falls back to the first few
available fields if none match.

### Sorting (backend)
- A column sort key is one of `name|username|email|registered|id` (users-table
  columns, as today) or `acf_<field>` for an ACF column.
- `resolve_orderby($sort, $order, $fields)` returns `[$orderby, $order,
  $sort_meta]`. For `acf_<field>` where `<field>` is available, it returns
  `['bwudb_sort', $order, $field]`; otherwise the existing column mapping with
  `$sort_meta = ''`.
- `parse_request()` stores `sort_meta` and `sort_meta_numeric`
  (`$fields[$sort_meta]['type'] === 'number'`).
- `build_base_query_args($params, $with_sort = true)`: when `$with_sort` and
  `sort_meta !== ''`, append a nested `OR` clause to the meta_query:
  `bwudb_sort` = `['key'=>$field,'compare'=>'EXISTS','type'=>NUMERIC|CHAR]` and
  `bwudb_sort_missing` = `['key'=>$field,'compare'=>'NOT EXISTS']`, with
  `orderby => 'bwudb_sort'`. The OR includes users without the value; the named
  clause drives the order. Filter clauses (AND) and the sort clause coexist in
  one meta_query.
- CSV export calls `build_base_query_args($params, false)` (it already overrides
  orderby to ascending ID for stable paging), so the sort clause is not added to
  export.

### Sorting (front-end)
`renderHead()` makes a column sortable when its key is in `SORTABLE`
(name/email/registered) OR begins with `acf_`. Role renders as a static header.
Sortable ACF headers send `sort=acf_<field>`; the existing head-click handler and
asc/desc toggle are unchanged.

## Affected files

- `includes/class-blueworx-user-database.php`:
  - `get_acf_user_fields()` — add `filterable`; `get_default_acf_fields()` —
    default to the filterable allowlist; new `FILTERABLE_FIELDS` const + filter.
  - `resolve_orderby()` / `parse_request()` / `build_base_query_args()` /
    `build_user_query_args()` / `build_export_batch_args()` — ACF meta sorting.
  - `render_app_markup()` — hero (bg layer + Config Report button/popover with
    `data-filterable`), bar (`#bwudb-acf-filters`).
- `assets/user-database.js` — bar filter dropdowns built from filterable shown
  columns; sortable ACF headers; popover open/close; state/endpoint reused.
- `assets/user-database.css` — hero overflow/ring rework; bar flex; filter
  dropdown + Config Report hero-button styles; remove dead in-panel styles.
- `blueworx-datatalks-registration.php`, `readme.txt` — bump to 1.5.0 + changelog.

## Edge cases

- A shown column that is not filterable → sortable header, no bar dropdown.
- Toggling a filterable column off → removes its bar dropdown and clears its
  filter; the column is also no longer sortable (it's gone).
- Sorting by an ACF field with many missing values → included, grouped at the
  NULL position; in-SQL + paginated, so it stays fast.
- Numeric ACF fields (`number` type: PSA Membership IDs) sort numerically, not
  lexically.
- Export ignores the ACF sort (pages by ascending ID) — unchanged.

## Testing considerations

No automated harness / no local WP runtime: verify with `php -l` + `node --check`;
behavioural checks are manual post-deploy. Manual: 7 filter dropdowns visible by
default and filter table+export; non-filter ACF columns have no dropdown but sort;
clicking any ACF header sorts asc/desc (numeric fields numerically); Role is not
clickable; Config Report opens un-clipped between Dashboard and Export CSV.
