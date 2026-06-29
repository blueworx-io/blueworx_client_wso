# ACF value-filter dropdowns — User Database — Design

Date: 2026-06-29
Feature area: User Database standalone page (`/wso-user-database/`)
Status: Approved (pending spec review)

## Summary

On the User Database page, the "ACF columns" popover lets an admin toggle ACF
user fields on as table/export columns. This feature adds a per-field **value
selector**: when a field is toggled on, a value selector appears beneath it so
the admin can pick specific values to filter by. The on-screen table and the
CSV export are both restricted to users whose ACF values match the selection.

## Goals

- For each ACF field toggled on, allow selecting one or more of its values.
- Filtering applies to **both** the live table and the CSV export, using one
  shared query path (what you see is what you export).
- Work for every ACF field type via a hybrid value source.
- Keep plain table loads cheap — no value enumeration unless a field's selector
  is actually opened.

## Non-goals

- No change to the site-wide SureCart features or any page other than the
  User Database standalone page.
- No new filtering for the built-in WordPress columns (User, Email, Role,
  Joined) — those keep their existing controls.
- No saved/named filter presets (YAGNI).

## Decisions (from brainstorming)

1. **Filter scope:** table **and** export (live, WYSIWYG).
2. **Value source:** **hybrid** — ACF defined `choices` for choice-type fields
   (select / radio / checkbox / button_group); distinct stored DB values for
   text/number fields.
3. **Selector UI:** **inline in the ACF columns panel** — a value selector
   appears indented under each checked field, styled like the existing panel
   (search box + checkbox list).
4. **Value fetch:** **lazy per-field AJAX** on first expand, cached client- and
   server-side. (Chosen over computing all values at page render or bundling
   them into the main table response.)
5. **Matching semantics:** OR within a field, AND across fields.
6. **High-cardinality cap:** distinct-value lists capped at 200 with an in-list
   search box; overflow shows the first 200 with a "refine with search" note.

## Detailed design

### Interaction (ACF columns popover)

Each field row keeps its on/off checkbox. When checked, a value selector is
revealed beneath it, indented:

- A small text input that filters the visible value options client-side.
- A checkbox list of the field's values (value + human label).

Behaviour:

- **Checked, no values ticked** → column shown, no filtering on that field
  (current behaviour preserved).
- **Checked, ≥1 value ticked** → column shown *and* table/export restricted to
  users whose value for that field matches one of the ticked values.
- **Unchecked** → column hidden and the field's value selection cleared.
- A small active-filter indicator (e.g. `Federation · 2`) shows the number of
  ticked values for a field.

Opening a field's selector for the first time triggers the lazy value fetch
(below); a brief loading state is shown until the list arrives.

### Value sources (hybrid)

`get_acf_user_fields()` is extended to capture, per field: `choices`
(associative value⇒label, empty for non-choice fields) and a `multiple` flag
(true for field types that store an array — checkbox, multi-select,
button_group with multiple, etc.).

- **Choice fields** (`choices` non-empty): selector list is the ACF choices.
  Cheap, complete, no DB scan.
- **Text/number fields** (no `choices`): selector list is the distinct values
  actually stored, via:

  ```sql
  SELECT DISTINCT meta_value
  FROM {$wpdb->usermeta}
  WHERE meta_key = %s AND meta_value <> ''
  ORDER BY meta_value
  LIMIT 201
  ```

  201 rows are requested so 200 returned-plus-one signals truncation. Value and
  label are the same string for these fields.

Multi-value fields are virtually always choice-type, so the distinct-DB-values
path only runs for scalar fields and never has to unpack serialized blobs.

### Matching semantics & query construction

A new helper `build_meta_query(array $filters): array` builds a
`WP_User_Query` `meta_query` from the requested per-field selections:

- One sub-clause per filtered field, combined with `relation => 'AND'`.
- Within a field, selected values combined with `relation => 'OR'`.
- **Scalar field:** a single clause `['key' => $field, 'value' => $values,
  'compare' => 'IN']`.
- **Multi-value (serialized) field:** one `LIKE` clause per value matching the
  serialized representation with surrounding quotes
  (`'value' => '"' . $value . '"', 'compare' => 'LIKE'`) so `Level 4` cannot
  match `Level 45`, OR-combined.

The result is merged into `build_base_query_args()`, so both the on-screen page
query and the export batch query inherit identical filtering. `acf_filter` is
parsed in `parse_request()` and validated: only keys that are currently
available ACF fields are kept; values are sanitised; for choice fields, values
not in the field's `choices` are dropped.

### Data flow / endpoints

- **New AJAX action** `wp_ajax_blueworx_user_database_field_values`
  → handler `ajax_field_values()`.
  - Capability check (`manage_options`) + `check_ajax_referer('blueworx_user_database', 'nonce')`, identical to `ajax_load_users()`.
  - Input: `field` (sanitised key, must be an available ACF field).
  - Output: `{ values: [{ value, label }], truncated: bool }`.
  - Server-side cached in a transient keyed by field
    (`blueworx_user_database_field_values_{field}`), ~15 min TTL.
- **Existing load + export requests** gain `acf_filter[<field>][]=<value>`
  parameters. `ajax_load_users()` and `export_users()` both pass the parsed
  filters into `build_meta_query()` via `build_base_query_args()`.

### Front-end (user-database.js)

- The ACF columns panel rendering is extended so each field row can host its
  value selector container.
- On first expand of a field, fetch its values via the new endpoint, render the
  search box + checkbox list, and cache the list in memory for the session.
- Track selected values per field in `state` (e.g. `state.acfFilters = { field: [values] }`).
- `requestParams()` and `updateExportLink()` append `acf_filter[field][]` for
  each selected value.
- The in-list search box only filters the visible option list client-side; it
  never reloads table data. Ticking/unticking a value changes the selection,
  resets to page 1, and reloads the table.

### Performance & caching

- Distinct-value queries run only on first expand of a text/number field, then
  served from the per-field transient. The `LIKE`-based serialized matching and
  `IN` matching run inside the existing `WP_User_Query`, which is already
  paginated server-side.
- The 200-value cap bounds payload size and DOM size; the in-list search box
  helps locate values within the cap.
- Existing total-users and table behaviour/caching is unchanged.

### Edge cases

- Field with no choices and no stored values → selector shows "No values
  found"; filtering is unavailable for it.
- A previously-ticked value that no longer exists in data → simply yields zero
  matches (correct, no error).
- `acf_filter` referencing a field that is not currently an available ACF field
  → dropped during validation.
- Export always reflects the same `acf_filter`, so a filtered CSV matches the
  filtered table exactly.
- Truncated distinct lists are flagged so the admin knows the list is partial.

## Affected files

- `includes/class-blueworx-user-database.php`
  - Extend `get_acf_user_fields()` to capture `choices` + `multiple`.
  - New `ajax_field_values()` handler + `wp_ajax_…` registration in constructor.
  - New `get_field_values(string $field): array` (choices vs distinct-DB) with
    transient caching, and `field_values_cache_key()`.
  - New `build_meta_query(array $filters): array`; call it from
    `build_base_query_args()`.
  - Parse + validate `acf_filter` in `parse_request()`.
  - Render value-selector containers in `render_app_markup()` ACF panel.
- `assets/user-database.js`
  - Lazy fetch + render value selectors, track `acfFilters`, include them in
    load + export params.
- `assets/user-database.css`
  - Styles for the inline value selector (indented list, search box, count
    badge) consistent with the existing `.bwudb-columns` popover.
- `uninstall.php`
  - The per-field value transients are short-lived and prefixed; add cleanup of
    the `blueworx_user_database_field_values_*` prefix alongside the existing
    transient cleanup.
- Version bump + readme changelog + rebuilt deployment zip per project
  deployment rules.

## Testing considerations

- Choice field (e.g. Federation): selector lists ACF choices; ticking a subset
  filters table + export to those users.
- Text field (e.g. Latest Course): selector lists distinct stored values;
  filtering matches exactly.
- Multi-value field: ticking "Level 4" does not match "Level 45".
- Multiple fields ticked → AND across fields; multiple values in one field → OR.
- Export CSV equals the on-screen filtered set.
- High-cardinality field → list capped at 200 with truncation note; in-list
  search narrows options.
- Plain table load (no selector opened) issues no distinct-value query.
- Capability/nonce enforced on the new endpoint.
