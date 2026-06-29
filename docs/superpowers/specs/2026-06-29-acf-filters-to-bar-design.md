# ACF filters in the filter bar — User Database — Design

Date: 2026-06-29
Feature area: User Database standalone page (`/wso-user-database/`)
Status: Approved (pending spec review)

## Summary

Relocate the per-ACF-field value-filter selectors built in v1.4.0 from inside the
"ACF columns" popover out into the filter bar (next to Role), one dropdown per
shown ACF column. Move the column-picker button out of the bar into the hero
actions, between "← Dashboard" and "Export CSV", and rename it from
"ACF columns" to "Config Report". The backend (value endpoint, request param,
`meta_query` filtering) is unchanged — this is a front-end relocation only.

## Goals

- A value-filter dropdown for each shown ACF column appears in the filter bar.
- The column-picker button lives in the hero between Dashboard and Export CSV and
  is labelled "Config Report".
- The "Config Report" popover picks columns only (no value lists inside it).
- Filtering behaviour, semantics, endpoint, and CSV parity are preserved exactly.

## Non-goals

- No backend changes; no change to filter semantics (OR within a field, AND across).
- No new fields become filterable beyond what is shown as a column.
- No change to any page other than the User Database standalone page.

## Decisions (from brainstorming)

1. Bar filters = **one per shown ACF column**, dynamic: toggling a column in
   Config Report adds/removes both its table column and its bar filter dropdown.
2. Each bar filter is a **labelled button + popover** (field label + active-count
   badge → popover with search box + value checkbox-list), reusing the existing
   lazy fetch, in-memory cache, and 200-value cap with in-list search.
3. The **Config Report** button moves to the hero actions (between Dashboard and
   Export CSV) and is renamed; its popover contains column checkboxes only.
4. The hero's overflow clipping is reworked so the Config Report dropdown can open
   over the page without being cut off (see Detailed design).

## Detailed design

### Hero actions

Order becomes: `← Dashboard` · `Config Report` · `Export CSV`. The Config Report
button is the former `#bwudb-columns-toggle` (renamed text, moved here), and its
column-picker popover (`#bwudb-columns`) moves with it, anchored under the button.

Because `.bwudb-hero` uses `overflow: hidden` (to clip the decorative ring), a
dropdown anchored inside it would be clipped. Move the decorative ring into a
dedicated absolutely-positioned background layer that clips itself, and set the
hero to `overflow: visible`, so the Config Report popover can overflow the hero.
The ring's appearance is preserved.

### Config Report popover (column picker)

Reverts to column checkboxes only — one checkbox per available ACF field, as
before v1.4.0. The inline value-selector containers are removed from here.
Toggling a checkbox shows/hides the table column AND adds/removes that field's
filter dropdown in the bar, then reloads the table (page reset to 1).

### Filter bar

The bar changes from a fixed CSS grid to a wrap-friendly flex layout so a variable
number of dropdowns flow and wrap cleanly. Order: Search (grows) · Role ·
[ACF filter dropdowns, one per shown column, in column order] · Rows. A container
`#bwudb-acf-filters` holds the dynamic dropdowns; JS rebuilds it whenever the set
of shown columns changes.

### Per-field bar filter dropdown

Each is a `.bwudb-acf-filter` wrapper (position: relative) containing:
- a toggle button: field label + a hidden `.bwudb-acf-filter-count` badge that
  shows `· N` when N values are selected;
- a popover panel (absolutely positioned under the button, hidden by default)
  holding the search box + value checkbox-list, lazy-loaded on first open via the
  existing `blueworx_user_database_field_values` endpoint (cached in the existing
  in-memory `valueCache`), with the 200-cap truncation note.

Interactions:
- Click the button → toggle its popover; first open lazy-loads its values.
- Tick/untick a value → update `state.acfFilters[field]`, refresh the count
  badge, reset to page 1, reload the table (and export link).
- In-list search filters the visible options client-side only (no reload).
- Click outside closes any open popover (same pattern as the existing columns
  popover); opening one filter popover closes any other that is open.

### State & requests

`state.acfFilters` (`field => string[]`), `appendAcfFilters()`, `fetchFieldValues`,
`renderFieldValues` value-list rendering, and the `acf_filter[field][]` request
params are reused unchanged. `selectedAcfFields()` continues to read the Config
Report column checkboxes.

### Dynamic rebuild

On load and whenever Config Report checkboxes change, JS syncs `#bwudb-acf-filters`
to the set of shown columns: create a filter dropdown for each newly-shown field
(preserving any existing selection in `state.acfFilters`), and remove the dropdown
for any field no longer shown, clearing its entry in `state.acfFilters`.

## Affected files

- `includes/class-blueworx-user-database.php` — `render_app_markup()` only: move the
  Config Report button + popover into the hero; revert the popover to column
  checkboxes; add the `#bwudb-acf-filters` container to the bar; add the hero
  background-ring element.
- `assets/user-database.js` — render/sync bar filter dropdowns; move toggle/open
  logic from the in-panel selectors to the bar dropdowns; keep state/endpoint/params.
- `assets/user-database.css` — hero overflow/ring rework; bar flex layout; bar
  filter button + popover styles; remove the now-unused in-panel value-selector
  styles.
- Version bump + readme changelog + rebuilt zip per project deployment rules.

## Edge cases

- High-cardinality text column (e.g. PSA Membership ID) still gets a bar dropdown;
  its list is capped at 200 with in-list search (unchanged behaviour).
- A field unchecked in Config Report: its bar dropdown is removed and its filter
  cleared, so the next load is not silently filtered by a hidden field.
- Sticky filter bar: filter popovers must layer above table rows (z-index) and
  must not be clipped by the bar.
- Multiple open popovers: opening one and clicking elsewhere closes it; the Config
  Report popover and the bar filter popovers share the same outside-click close.

## Testing considerations

- No automated harness / no local WP runtime: verify with `php -l` + `node --check`;
  behavioural checks are manual post-deploy.
- Manual: Config Report sits between Dashboard and Export CSV and opens un-clipped;
  toggling a column adds/removes its bar dropdown; ticking values filters table +
  export identically; in-list search does not reload; high-cardinality field capped
  at 200; unchecking a filtered column clears its filter.
