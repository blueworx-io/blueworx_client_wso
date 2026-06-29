# ACF value-filter dropdowns Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** On the User Database page, let an admin pick specific values for each ACF field toggled on, filtering both the table and the CSV export to matching users.

**Architecture:** Server-side, a new AJAX endpoint enumerates a field's selectable values (ACF choices for choice fields, distinct stored DB values for text fields, cached) and a shared `meta_query` builder applies the chosen values to both the table and export `WP_User_Query`. Client-side, the existing "ACF columns" popover gains an inline value selector under each checked field that lazy-loads its values and sends the selections with every load/export request.

**Tech Stack:** WordPress plugin PHP 7.4 (`WP_User_Query`, `meta_query`, transients), vanilla ES (no build step / no framework), enqueued CSS.

## Global Constraints

- Text Domain is `blueworx-client-wso` (hyphenated) — use it verbatim in every translatable string; never the underscore form.
- No new third-party dependencies; front-end stays vanilla JS, no build step.
- Scope is the User Database standalone page only; do not touch SureCart or any other feature.
- This work changes deployable plugin code: bump the version (this is a feature → minor bump to **1.4.0**), update `readme.txt` changelog + Stable tag, and rebuild the deployment zip via `php -d extension=zip bin/build-plugin-zip.php` (the PowerShell zip cmdlets emit broken paths — use the build script only).
- No automated test harness exists; verify each task with `php -l` / `node --check` and the manual/Playwright steps given.
- Work on a feature branch (e.g. `feat/acf-value-filters`), not `main`. Commits are written into the steps, but get the user's go-ahead before pushing.

---

## File Structure

- `includes/class-blueworx-user-database.php` — all server work: field metadata, value endpoint, value enumeration + caching, `meta_query` builder, request parsing, panel markup.
- `assets/user-database.js` — value selector rendering, lazy fetch, selection state, request params.
- `assets/user-database.css` — inline value selector styling.
- `uninstall.php` — cleanup of the new per-field value transients.
- `blueworx-datatalks-registration.php`, `readme.txt` — version bump + changelog.

---

## Task 1: Backend — field value enumeration endpoint

**Files:**
- Modify: `includes/class-blueworx-user-database.php`

**Interfaces:**
- Consumes: nothing new.
- Produces:
  - `get_acf_user_fields()` now returns, per field: `['label'=>string, 'type'=>string, 'choices'=>array<string,string>, 'multiple'=>bool]`.
  - New AJAX action `blueworx_user_database_field_values` → `ajax_field_values()`, returning `{ values: [{value:string,label:string}], truncated:bool }`.
  - `get_field_values(string $field): array` returning the same `['values'=>[...], 'truncated'=>bool]` shape.
  - Constants `FIELD_VALUES_LIMIT = 200`, `FIELD_VALUES_CACHE_KEY_PREFIX = 'blueworx_user_database_field_values_'`, `FIELD_VALUES_CACHE_TTL = 15 * MINUTE_IN_SECONDS`.
  - The table response's `acf_fields` is slimmed to `{label,type}` only (via `public_acf_fields()`).

- [ ] **Step 1: Add constants**

In the constants block (after `EXPORT_BATCH`), add:

```php
    private const FIELD_VALUES_LIMIT = 200;
    private const FIELD_VALUES_CACHE_KEY_PREFIX = 'blueworx_user_database_field_values_';
    private const FIELD_VALUES_CACHE_TTL = 15 * MINUTE_IN_SECONDS;
```

- [ ] **Step 2: Register the new AJAX action**

In `__construct()`, after the existing `wp_ajax_blueworx_load_user_database` line, add:

```php
        add_action('wp_ajax_blueworx_user_database_field_values', [$this, 'ajax_field_values']);
```

- [ ] **Step 3: Capture choices + multiple in `get_acf_user_fields()`**

Replace the ACF-group field loop body so each field records `choices` and `multiple`. Replace:

```php
                foreach ((array) acf_get_fields($group) as $field) {
                    if (empty($field['name'])) {
                        continue;
                    }

                    $fields[sanitize_key($field['name'])] = [
                        'label' => sanitize_text_field($field['label'] ?? $field['name']),
                        'type' => sanitize_key($field['type'] ?? 'text'),
                    ];
                }
```

with:

```php
                foreach ((array) acf_get_fields($group) as $field) {
                    if (empty($field['name'])) {
                        continue;
                    }

                    $type = sanitize_key($field['type'] ?? 'text');

                    // Choice-type fields expose a value=>label map; true_false has
                    // no choices array but is effectively a 1/0 -> Yes/No choice,
                    // so synthesise one (its stored meta is '1'/'0', not Yes/No).
                    $choices = [];
                    if (!empty($field['choices']) && is_array($field['choices'])) {
                        foreach ($field['choices'] as $choice_value => $choice_label) {
                            $choices[(string) $choice_value] = sanitize_text_field((string) $choice_label);
                        }
                    } elseif ($type === 'true_false') {
                        $choices = ['1' => 'Yes', '0' => 'No'];
                    }

                    // Field types whose meta is stored as a serialized array.
                    $multiple = $type === 'checkbox'
                        || (!empty($field['multiple']) && in_array($type, ['select', 'post_object', 'user'], true));

                    $fields[sanitize_key($field['name'])] = [
                        'label' => sanitize_text_field($field['label'] ?? $field['name']),
                        'type' => $type,
                        'choices' => $choices,
                        'multiple' => $multiple,
                    ];
                }
```

- [ ] **Step 4: Give the hardcoded known-fields fallback the same shape**

Replace:

```php
        foreach ($known_fields as $field_name => $label) {
            if (!isset($fields[$field_name])) {
                $fields[$field_name] = [
                    'label' => $label,
                    'type' => 'text',
                ];
            }
        }
```

with:

```php
        foreach ($known_fields as $field_name => $label) {
            if (!isset($fields[$field_name])) {
                $fields[$field_name] = [
                    'label' => $label,
                    'type' => 'text',
                    'choices' => [],
                    'multiple' => false,
                ];
            }
        }
```

- [ ] **Step 5: Add the AJAX handler and value enumeration**

Add these methods (place them after `count_total_users()`):

```php
    public function ajax_field_values(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'You do not have permission to view this data.'], 403);
        }

        check_ajax_referer('blueworx_user_database', 'nonce');

        $field = sanitize_key((string) ($_POST['field'] ?? ''));

        wp_send_json_success($this->get_field_values($field));
    }

    /**
     * Returns the selectable values for one ACF field. Choice-type fields use
     * their defined choices; text/number fields use the distinct values stored
     * in user meta, capped and cached. Shape: ['values'=>[['value','label']],
     * 'truncated'=>bool].
     */
    private function get_field_values(string $field): array
    {
        $available = $this->get_acf_user_fields();

        if ($field === '' || !isset($available[$field])) {
            return ['values' => [], 'truncated' => false];
        }

        $choices = $available[$field]['choices'] ?? [];
        if (!empty($choices)) {
            $values = [];
            foreach ($choices as $value => $label) {
                $values[] = ['value' => (string) $value, 'label' => (string) $label];
            }

            return ['values' => $values, 'truncated' => false];
        }

        $cache_key = $this->field_values_cache_key($field);
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        global $wpdb;

        // Bounded, cached distinct lookup of a single ACF field's stored values
        // for the filter UI. The LIMIT is one past the cap so truncation can be
        // detected; the result is cached so this never runs on a plain load.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value <> '' ORDER BY meta_value ASC LIMIT %d",
                $field,
                self::FIELD_VALUES_LIMIT + 1
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        $rows = array_map('strval', (array) $rows);
        $truncated = count($rows) > self::FIELD_VALUES_LIMIT;
        if ($truncated) {
            $rows = array_slice($rows, 0, self::FIELD_VALUES_LIMIT);
        }

        $values = [];
        foreach ($rows as $row) {
            $clean = sanitize_text_field($row);
            if ($clean === '') {
                continue;
            }
            $values[] = ['value' => $clean, 'label' => $clean];
        }

        $result = ['values' => $values, 'truncated' => $truncated];
        set_transient($cache_key, $result, self::FIELD_VALUES_CACHE_TTL);

        return $result;
    }

    private function field_values_cache_key(string $field): string
    {
        return self::FIELD_VALUES_CACHE_KEY_PREFIX . md5($field);
    }

    private function public_acf_fields(array $fields): array
    {
        $public = [];
        foreach ($fields as $name => $field) {
            $public[$name] = [
                'label' => $field['label'],
                'type' => $field['type'],
            ];
        }

        return $public;
    }
```

- [ ] **Step 6: Slim the table response's `acf_fields`**

In `build_response()`, replace:

```php
            'acf_fields' => $acf_fields,
```

with:

```php
            'acf_fields' => $this->public_acf_fields($acf_fields),
```

- [ ] **Step 7: Syntax check**

Run: `php -l includes/class-blueworx-user-database.php`
Expected: `No syntax errors detected`

- [ ] **Step 8: Behavioural check (endpoint)**

On `https://worldsquashofficiating.com/wso-user-database/` (logged in as admin), open the browser console and run, replacing `<NONCE>` with `window.blueworxUserDatabase.nonce`:

```js
fetch(blueworxUserDatabase.ajaxUrl, {method:'POST',credentials:'same-origin',
  headers:{'Content-Type':'application/x-www-form-urlencoded'},
  body:new URLSearchParams({action:'blueworx_user_database_field_values',nonce:blueworxUserDatabase.nonce,field:'federation'})})
  .then(r=>r.json()).then(console.log);
```

Expected: `{success:true, data:{values:[...], truncated:false}}` — a choice field returns its ACF choices; a text field (e.g. `latest_course`) returns distinct stored values; an unknown field returns `{values:[],truncated:false}`.

- [ ] **Step 9: Commit**

```bash
git add includes/class-blueworx-user-database.php
git commit -m "feat(user-db): add ACF field value enumeration endpoint"
```

---

## Task 2: Backend — apply value filters to table + export

**Files:**
- Modify: `includes/class-blueworx-user-database.php`

**Interfaces:**
- Consumes: `get_acf_user_fields()` field metadata (`choices`, `multiple`) from Task 1.
- Produces:
  - `parse_request()` result gains `'acf_filter' => array<field, ['values'=>string[], 'multiple'=>bool]>`.
  - `parse_acf_filter(array $request, array $available_fields): array`.
  - `build_meta_query(array $filters): array` returning a `WP_User_Query` `meta_query` (or `[]`).
  - `build_base_query_args()` now sets `meta_query` when filters are present, so both the page query and the export batch query inherit it.

- [ ] **Step 1: Compute fields once and parse the filter in `parse_request()`**

Replace the whole `parse_request()` method:

```php
    private function parse_request(array $request): array
    {
        $sort = sanitize_key((string) ($request['sort'] ?? 'registered'));
        $order = strtolower((string) ($request['order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        [$orderby, $order] = $this->resolve_orderby($sort, $order);

        $fields = $this->get_acf_user_fields();

        return [
            'search' => sanitize_text_field((string) ($request['search'] ?? '')),
            'role' => sanitize_key((string) ($request['role'] ?? '')),
            'sort' => $sort,
            'order' => $order,
            'orderby' => $orderby,
            'page' => max(1, absint($request['page'] ?? 1)),
            'per_page' => $this->sanitize_per_page($request['per_page'] ?? self::PER_PAGE_DEFAULT),
            'acf_fields' => $this->get_selected_acf_fields($request, $fields),
            'acf_filter' => $this->parse_acf_filter($request, $fields),
        ];
    }
```

- [ ] **Step 2: Add `parse_acf_filter()`**

Add after `parse_request()`:

```php
    /**
     * Validates the requested per-field value selections. Drops unknown fields,
     * non-array value lists, and (for choice fields) values the field does not
     * define. Returns map of field => ['values'=>string[], 'multiple'=>bool].
     */
    private function parse_acf_filter(array $request, array $available_fields): array
    {
        $raw = $request['acf_filter'] ?? [];
        if (!is_array($raw)) {
            return [];
        }

        $filters = [];

        foreach ($raw as $field => $values) {
            $field = sanitize_key((string) $field);

            if (!isset($available_fields[$field]) || !is_array($values)) {
                continue;
            }

            $choices = $available_fields[$field]['choices'] ?? [];
            $clean = [];

            foreach ($values as $value) {
                if (!is_scalar($value)) {
                    continue;
                }

                $value = sanitize_text_field((string) $value);
                if ($value === '') {
                    continue;
                }

                // For choice fields, only honour values the field defines.
                if (!empty($choices) && !isset($choices[$value])) {
                    continue;
                }

                $clean[] = $value;
            }

            $clean = array_values(array_unique($clean));

            if (!empty($clean)) {
                $filters[$field] = [
                    'values' => $clean,
                    'multiple' => !empty($available_fields[$field]['multiple']),
                ];
            }
        }

        return $filters;
    }
```

- [ ] **Step 3: Add `build_meta_query()`**

Add after `parse_acf_filter()`:

```php
    /**
     * Builds a WP_User_Query meta_query from validated filters. OR within a
     * field, AND across fields. Scalar fields match exactly; multi-value
     * (serialized) fields match the quoted value within the serialized blob so
     * "Level 4" cannot match "Level 45".
     */
    private function build_meta_query(array $filters): array
    {
        if (empty($filters)) {
            return [];
        }

        $meta_query = ['relation' => 'AND'];

        foreach ($filters as $field => $config) {
            $values = $config['values'];

            if (empty($config['multiple'])) {
                $meta_query[] = [
                    'key' => $field,
                    'value' => $values,
                    'compare' => 'IN',
                ];
                continue;
            }

            $sub = ['relation' => 'OR'];
            foreach ($values as $value) {
                $sub[] = [
                    'key' => $field,
                    'value' => '"' . $value . '"',
                    'compare' => 'LIKE',
                ];
            }
            $meta_query[] = $sub;
        }

        return $meta_query;
    }
```

- [ ] **Step 4: Merge the meta_query into `build_base_query_args()`**

At the end of `build_base_query_args()`, before `return $args;`, add:

```php
        $meta_query = $this->build_meta_query($params['acf_filter'] ?? []);
        if (!empty($meta_query)) {
            // Admin-only, paginated query; meta_query over user meta is the
            // intended mechanism here.
            $args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        }
```

- [ ] **Step 5: Syntax check**

Run: `php -l includes/class-blueworx-user-database.php`
Expected: `No syntax errors detected`

- [ ] **Step 6: Behavioural check (filtered load + export)**

In the browser console on the page, request a filtered page (pick a real field/value from Task 1's output):

```js
fetch(blueworxUserDatabase.ajaxUrl,{method:'POST',credentials:'same-origin',
  headers:{'Content-Type':'application/x-www-form-urlencoded'},
  body:new URLSearchParams([['action','blueworx_load_user_database'],['nonce',blueworxUserDatabase.nonce],
    ['acf_fields_set','1'],['acf_filter[federation][]','England']])})
  .then(r=>r.json()).then(d=>console.log(d.data.matching, d.data.rows.length));
```

Expected: `matching` is ≤ the unfiltered total and rows reflect only matching users. Then build the export URL with the same `acf_filter[...]` param and confirm the CSV download contains only matching rows. Confirm a bogus value (`acf_filter[federation][]=__nope__`) yields `matching: 0`.

- [ ] **Step 7: Commit**

```bash
git add includes/class-blueworx-user-database.php
git commit -m "feat(user-db): filter table and export by ACF field values"
```

---

## Task 3: Front-end — inline value selectors in the ACF panel

**Files:**
- Modify: `includes/class-blueworx-user-database.php` (panel markup only)
- Modify: `assets/user-database.js`
- Modify: `assets/user-database.css`

**Interfaces:**
- Consumes: the `blueworx_user_database_field_values` endpoint (Task 1) and the `acf_filter[field][]` request param the backend reads (Task 2).
- Produces: the working UI. No new server interfaces.

- [ ] **Step 1: Restructure the ACF field rows in `render_app_markup()`**

Replace the field loop inside `#bwudb-columns`:

```php
                                <?php foreach ($acf_fields as $field_name => $field) : ?>
                                    <label>
                                        <input
                                            type="checkbox"
                                            value="<?php echo esc_attr($field_name); ?>"
                                            <?php checked(in_array($field_name, $default_fields, true)); ?>
                                        >
                                        <span><?php echo esc_html($field['label']); ?></span>
                                    </label>
                                <?php endforeach; ?>
```

with:

```php
                                <?php foreach ($acf_fields as $field_name => $field) : ?>
                                    <div class="bwudb-acf-field" data-field="<?php echo esc_attr($field_name); ?>">
                                        <label class="bwudb-acf-field-toggle">
                                            <input
                                                type="checkbox"
                                                value="<?php echo esc_attr($field_name); ?>"
                                                <?php checked(in_array($field_name, $default_fields, true)); ?>
                                            >
                                            <span><?php echo esc_html($field['label']); ?></span>
                                            <em class="bwudb-acf-count" hidden></em>
                                        </label>
                                        <div class="bwudb-acf-values" hidden></div>
                                    </div>
                                <?php endforeach; ?>
```

- [ ] **Step 2: Track selection state and scope the field-toggle reader (user-database.js)**

In the `state` object add `acfFilters: {}`. Then replace `selectedAcfFields()`:

```js
    function selectedAcfFields() {
        return Array.from(elements.columns.querySelectorAll('.bwudb-acf-field-toggle input:checked')).map(function (input) {
            return input.value;
        });
    }
```

Add a module-level value cache near `let searchTimer = 0;`:

```js
    const valueCache = {};
```

- [ ] **Step 3: Append selected values to load + export params**

Add a helper and call it from both param builders. Add near `selectedAcfFields()`:

```js
    function appendAcfFilters(params) {
        Object.keys(state.acfFilters).forEach(function (field) {
            state.acfFilters[field].forEach(function (value) {
                params.append('acf_filter[' + field + '][]', value);
            });
        });
    }
```

In `requestParams()`, after the `selectedAcfFields().forEach(...)` block and before `return params;`, add:

```js
        appendAcfFilters(params);
```

In `updateExportLink()`, after its `selectedAcfFields().forEach(...)` block and before setting `elements.exportLink.href`, add:

```js
        appendAcfFilters(params);
```

- [ ] **Step 4: Add lazy fetch + render of value selectors**

Add these functions (e.g. after `appendAcfFilters`):

```js
    async function fetchFieldValues(field) {
        if (valueCache[field]) {
            return valueCache[field];
        }

        const response = await fetch(config.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: new URLSearchParams({
                action: 'blueworx_user_database_field_values',
                nonce: config.nonce,
                field: field
            }).toString()
        });
        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error('Could not load values.');
        }

        valueCache[field] = result.data;
        return result.data;
    }

    async function showFieldValues(fieldEl, field) {
        const container = fieldEl.querySelector('.bwudb-acf-values');
        container.hidden = false;

        if (container.dataset.loaded === '1' || container.dataset.loading === '1') {
            return;
        }

        container.dataset.loading = '1';
        container.innerHTML = '<p class="bwudb-acf-values-status">Loading values…</p>';

        try {
            const data = await fetchFieldValues(field);
            renderFieldValues(container, field, data);
            container.dataset.loaded = '1';
        } catch (error) {
            container.innerHTML = '<p class="bwudb-acf-values-status">Could not load values.</p>';
        } finally {
            container.dataset.loading = '';
        }
    }

    function renderFieldValues(container, field, data) {
        container.innerHTML = '';

        if (!data.values.length) {
            container.innerHTML = '<p class="bwudb-acf-values-status">No values found.</p>';
            return;
        }

        const search = document.createElement('input');
        search.type = 'search';
        search.className = 'bwudb-acf-values-search';
        search.placeholder = 'Search values';

        const list = document.createElement('div');
        list.className = 'bwudb-acf-values-list';

        const selected = state.acfFilters[field] || [];

        data.values.forEach(function (item) {
            const option = document.createElement('label');
            option.className = 'bwudb-acf-value-option';

            const input = document.createElement('input');
            input.type = 'checkbox';
            input.value = item.value;
            input.checked = selected.indexOf(item.value) !== -1;

            const span = document.createElement('span');
            span.textContent = item.label;

            option.append(input, span);
            list.appendChild(option);
        });

        search.addEventListener('input', function () {
            const query = search.value.trim().toLowerCase();
            list.querySelectorAll('.bwudb-acf-value-option').forEach(function (option) {
                option.hidden = query !== '' && option.textContent.toLowerCase().indexOf(query) === -1;
            });
        });

        container.append(search, list);

        if (data.truncated) {
            const note = document.createElement('p');
            note.className = 'bwudb-acf-values-status';
            note.textContent = 'Showing the first 200 values — use search to refine.';
            container.appendChild(note);
        }
    }

    function hideFieldValues(fieldEl, field) {
        const container = fieldEl.querySelector('.bwudb-acf-values');
        container.hidden = true;
        container.querySelectorAll('.bwudb-acf-value-option input:checked').forEach(function (input) {
            input.checked = false;
        });
        delete state.acfFilters[field];
        updateFieldCount(fieldEl, 0);
    }

    function updateFieldFilter(fieldEl, field) {
        const checked = Array.from(
            fieldEl.querySelectorAll('.bwudb-acf-value-option input:checked')
        ).map(function (input) { return input.value; });

        if (checked.length) {
            state.acfFilters[field] = checked;
        } else {
            delete state.acfFilters[field];
        }

        updateFieldCount(fieldEl, checked.length);
    }

    function updateFieldCount(fieldEl, count) {
        const badge = fieldEl.querySelector('.bwudb-acf-count');
        if (!badge) {
            return;
        }

        if (count > 0) {
            badge.textContent = '· ' + count;
            badge.hidden = false;
        } else {
            badge.textContent = '';
            badge.hidden = true;
        }
    }

    function loadVisibleFieldValues() {
        elements.columns.querySelectorAll('.bwudb-acf-field').forEach(function (fieldEl) {
            const toggle = fieldEl.querySelector('.bwudb-acf-field-toggle input');
            if (toggle && toggle.checked) {
                showFieldValues(fieldEl, fieldEl.dataset.field);
            }
        });
    }
```

- [ ] **Step 5: Rewrite the panel `change` handler to route toggles vs value options**

Replace the existing:

```js
    elements.columns.addEventListener('change', function () {
        state.page = 1;
        loadUsers();
    });
```

with:

```js
    elements.columns.addEventListener('change', function (event) {
        const target = event.target;
        const fieldEl = target.closest('.bwudb-acf-field');
        if (!fieldEl) {
            return;
        }

        const field = fieldEl.dataset.field;

        if (target.matches('.bwudb-acf-field-toggle input')) {
            if (target.checked) {
                showFieldValues(fieldEl, field);
            } else {
                hideFieldValues(fieldEl, field);
            }
        } else if (target.matches('.bwudb-acf-value-option input')) {
            updateFieldFilter(fieldEl, field);
        } else {
            // The value search box fires change on blur; ignore it.
            return;
        }

        state.page = 1;
        loadUsers();
    });
```

- [ ] **Step 6: Load values for checked fields when the popover opens**

Replace the `columnsToggle` click handler:

```js
    elements.columnsToggle.addEventListener('click', function () {
        const willOpen = elements.columns.hidden;
        elements.columns.hidden = !willOpen;
        elements.columnsToggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');

        if (willOpen) {
            loadVisibleFieldValues();
        }
    });
```

- [ ] **Step 7: Add the selector styles (user-database.css)**

Append after the `.bwudb-columns label > span` rule:

```css
.bwudb-acf-field {
    border-bottom: 1px solid #eef1ee;
    padding: 2px 0;
}

.bwudb-acf-field:last-child {
    border-bottom: 0;
}

.bwudb-acf-count {
    color: var(--bw-teal);
    font-size: 11px;
    font-style: normal;
    font-weight: 700;
    margin-left: auto;
}

.bwudb-acf-values {
    margin: 2px 0 8px 24px;
}

.bwudb-acf-values-search {
    margin-bottom: 6px;
    width: 100%;
}

.bwudb-acf-values-list {
    max-height: 160px;
    overflow: auto;
}

.bwudb-acf-value-option {
    align-items: center;
    display: flex;
    gap: 8px;
    padding: 4px 2px;
}

.bwudb-acf-value-option > span {
    color: var(--bw-ink);
    font-size: 13px;
}

.bwudb-acf-values-status {
    color: var(--bw-muted);
    font-size: 12px;
    margin: 4px 0 2px;
}
```

- [ ] **Step 8: Syntax checks**

Run: `node --check assets/user-database.js`
Expected: clean exit (no output).
Run: `php -l includes/class-blueworx-user-database.php`
Expected: `No syntax errors detected`

- [ ] **Step 9: Behavioural check (Playwright/manual)**

On the User Database page: open "ACF columns" → a checked field shows a value list beneath it; the list loads (loading → values). Tick two values of a choice field (e.g. Federation) → the table reloads to matching users and the field shows `· 2`. Add a value from a second field → results narrow further (AND). Type in a field's search box → only the option list filters, no table reload. Click "Export CSV" → the downloaded file matches the on-screen rows. Uncheck a field → its column and value selection clear and the table reloads.

- [ ] **Step 10: Commit**

```bash
git add includes/class-blueworx-user-database.php assets/user-database.js assets/user-database.css
git commit -m "feat(user-db): inline ACF value-filter selectors in the columns panel"
```

---

## Task 4: Cleanup, version bump, and ship

**Files:**
- Modify: `uninstall.php`
- Modify: `blueworx-datatalks-registration.php`
- Modify: `readme.txt`

**Interfaces:**
- Consumes: the transient prefix `FIELD_VALUES_CACHE_KEY_PREFIX` value (`blueworx_user_database_field_values_`) from Task 1.
- Produces: deployable artifact.

- [ ] **Step 1: Clean up the new transients on uninstall**

In `uninstall.php`, add the two field-value prefixes to `$blueworx_prefixes`:

```php
$blueworx_prefixes = [
    '_transient_wso_export_rl_',
    '_transient_timeout_wso_export_rl_',
    '_transient_wso_userdata_',
    '_transient_timeout_wso_userdata_',
    '_transient_blueworx_user_database_field_values_',
    '_transient_timeout_blueworx_user_database_field_values_',
];
```

- [ ] **Step 2: Bump the version**

In `blueworx-datatalks-registration.php` change the header `* Version: 1.3.1` → `* Version: 1.4.0` and `define('BLUEWORX_CLIENT_WSO_VERSION', '1.3.1');` → `define('BLUEWORX_CLIENT_WSO_VERSION', '1.4.0');`.

In `readme.txt` change `Stable tag: 1.3.1` → `Stable tag: 1.4.0` and add above the `= 1.3.1 =` entry:

```
= 1.4.0 =
User Database page (/wso-user-database/): each ACF field you enable as a column now offers an inline value selector so you can filter the table and CSV export to specific values for that field. Choice fields list their defined options; text fields list the distinct values found in the data (cached, capped at 200 with in-list search). Selecting values in one field matches any of them (OR); selecting across fields requires all (AND). The table and export always reflect the same filtered set.
```

- [ ] **Step 3: Syntax check**

Run: `php -l uninstall.php` and `php -l blueworx-datatalks-registration.php`
Expected: `No syntax errors detected` for both.

- [ ] **Step 4: Rebuild the deployment zip**

Run: `php -d extension=zip bin/build-plugin-zip.php`
Expected: `Built …/blueworx-client-wso.zip` with the file count printed.

- [ ] **Step 5: Commit**

```bash
git add uninstall.php blueworx-datatalks-registration.php readme.txt
git commit -m "chore(user-db): uninstall cleanup, bump to 1.4.0 for ACF value filters"
```

---

## Self-Review

**Spec coverage:**
- Interaction in ACF panel → Task 3 (Steps 1, 4–6).
- Hybrid value source (choices vs distinct DB) → Task 1 (Steps 3, 5).
- Inline selector UI + search + count badge → Task 3 (Steps 4, 7).
- Lazy per-field fetch → Task 3 (Steps 4, 6); endpoint Task 1 (Step 5).
- OR-within / AND-across semantics → Task 2 (Step 3).
- Scalar `IN` vs serialized quoted `LIKE` → Task 2 (Step 3).
- Table + export share filtering → Task 2 (Step 4, via `build_base_query_args`).
- `acf_filter` parse + validation → Task 2 (Steps 1–2).
- 200 cap + truncation note → Task 1 (Step 5) + Task 3 (Step 4).
- Per-field transient caching → Task 1 (Step 5); uninstall cleanup → Task 4 (Step 1).
- Edge cases (no values, stale value, unknown field) → Task 2 (Step 2) + Task 3 (renderFieldValues empty branch).
- Version bump + changelog + zip → Task 4.

**Placeholder scan:** none — every code step has complete code; commands have expected output.

**Type consistency:** `get_field_values()`/`ajax_field_values` return `{values:[{value,label}],truncated}`, consumed identically in `fetchFieldValues`/`renderFieldValues`. `parse_acf_filter` produces `field => {values,multiple}`, consumed by `build_meta_query`. `acf_filter[field][]` request key matches between JS `appendAcfFilters` and PHP `parse_acf_filter`. `state.acfFilters` shape (`field => string[]`) is consistent across `updateFieldFilter`, `hideFieldValues`, `appendAcfFilters`, `renderFieldValues`.
