# ACF filters in the bar + per-column sorting Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Move ACF value filters into the filter bar for an allowlist of 7 fields, move + rename the column picker to the hero ("Config Report"), default-show the 7 filterable fields, and make every column sortable except Role (ACF columns sort by stored value).

**Architecture:** Backend gains a `filterable` flag (allowlist of 7 fields), default columns = that allowlist, and ACF meta-column sorting via a named `OR EXISTS/NOT EXISTS` meta_query clause referenced by `orderby` (includes users without the value; numeric fields sort numerically; export keeps ID paging). Front-end builds bar filter dropdowns only for filterable shown columns, makes all `acf_*` headers sortable (Role stays static), and moves/renames the column picker. The value endpoint, `valueCache`, `state.acfFilters`, and `acf_filter[][]` params are reused.

**Tech Stack:** WordPress plugin PHP 7.4 (`WP_User_Query`/`WP_Meta_Query`), vanilla ES (no build step), enqueued CSS.

## Global Constraints

- Text Domain `blueworx-client-wso` (hyphenated) — verbatim in any translatable string.
- No new dependencies; vanilla JS, no build step.
- Scope: User Database page only; do not touch SureCart or other features.
- Version bump to **1.5.0** synced across `blueworx-datatalks-registration.php` (`* Version:` + `BLUEWORX_CLIENT_WSO_VERSION`) and `readme.txt` (`Stable tag:`).
- Build the zip only via `php -d extension=zip bin/build-plugin-zip.php`.
- No automated test harness / no local WP runtime: verify with `php -l` / `node --check`; behavioural checks are manual post-deploy.
- Branch `feat/acf-filters-to-bar` (already created); commit per the steps; end each commit message with `Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>`.
- Filterable allowlist (ACF field names): `country`, `federation`, `level_3_status`, `level_4_approved`, `psa_group_communications`, `tournament_accreditation`, `latest_course`.

---

## Task 1: Backend — filterable flag, default columns, ACF meta sorting

**Files:** Modify `includes/class-blueworx-user-database.php`

**Interfaces produced:** `get_acf_user_fields()` entries gain `'filterable' => bool`; `parse_request()` result gains `'sort_meta' => string` and `'sort_meta_numeric' => bool`; `build_base_query_args(array $params, bool $with_sort = true)`.

- [ ] **Step 1: Add the filterable allowlist constant**

In the constants block (after `FIELD_VALUES_CACHE_TTL`), add:

```php
    private const FILTERABLE_FIELDS = [
        'country',
        'federation',
        'level_3_status',
        'level_4_approved',
        'psa_group_communications',
        'tournament_accreditation',
        'latest_course',
    ];
```

- [ ] **Step 2: Mark fields filterable in `get_acf_user_fields()`**

At the start of `get_acf_user_fields()`, after `$fields = [];`, add:

```php
        $filterable = array_map('sanitize_key', (array) apply_filters('blueworx_user_database_filterable_fields', self::FILTERABLE_FIELDS));
```

In the ACF loop, replace:

```php
                foreach ((array) acf_get_fields($group) as $field) {
                    if (empty($field['name'])) {
                        continue;
                    }

                    $type = sanitize_key($field['type'] ?? 'text');
```

with (compute `$name` up front, used for the key and the filterable check):

```php
                foreach ((array) acf_get_fields($group) as $field) {
                    if (empty($field['name'])) {
                        continue;
                    }

                    $name = sanitize_key($field['name']);
                    $type = sanitize_key($field['type'] ?? 'text');
```

and replace the field assignment:

```php
                    $fields[sanitize_key($field['name'])] = [
                        'label' => sanitize_text_field($field['label'] ?? $field['name']),
                        'type' => $type,
                        'choices' => $choices,
                        'multiple' => $multiple,
                    ];
```

with:

```php
                    $fields[$name] = [
                        'label' => sanitize_text_field($field['label'] ?? $field['name']),
                        'type' => $type,
                        'choices' => $choices,
                        'multiple' => $multiple,
                        'filterable' => in_array($name, $filterable, true),
                    ];
```

Then in the `$known_fields` fallback, replace:

```php
                $fields[$field_name] = [
                    'label' => $label,
                    'type' => 'text',
                    'choices' => [],
                    'multiple' => false,
                ];
```

with:

```php
                $fields[$field_name] = [
                    'label' => $label,
                    'type' => 'text',
                    'choices' => [],
                    'multiple' => false,
                    'filterable' => in_array($field_name, $filterable, true),
                ];
```

- [ ] **Step 3: Default columns = the filterable allowlist**

Replace `get_default_acf_fields()`:

```php
    private function get_default_acf_fields(array $fields): array
    {
        $preferred = ['psa_membership_id_2025', 'federation', 'level_3_status', 'level_4_approved'];
        $selected = array_values(array_intersect($preferred, array_keys($fields)));

        if (empty($selected)) {
            $selected = array_slice(array_keys($fields), 0, 4);
        }

        return $selected;
    }
```

with:

```php
    private function get_default_acf_fields(array $fields): array
    {
        $preferred = array_map('sanitize_key', (array) apply_filters('blueworx_user_database_filterable_fields', self::FILTERABLE_FIELDS));
        $selected = array_values(array_intersect($preferred, array_keys($fields)));

        if (empty($selected)) {
            $selected = array_slice(array_keys($fields), 0, 4);
        }

        return $selected;
    }
```

- [ ] **Step 4: Teach `resolve_orderby()` ACF columns**

Replace `resolve_orderby()`:

```php
    /**
     * Maps a column key to a column WP_User_Query can sort in SQL. Columns that
     * live outside the users table (role, ACF) are not sortable without loading
     * every user, so they fall back to a stable default.
     */
    private function resolve_orderby(string $sort, string $order): array
    {
        $map = [
            'name' => 'display_name',
            'username' => 'user_login',
            'email' => 'user_email',
            'registered' => 'registered',
            'id' => 'ID',
        ];

        if (isset($map[$sort])) {
            return [$map[$sort], $order];
        }

        return ['registered', 'desc'];
    }
```

with:

```php
    /**
     * Maps a column key to ordering. Users-table columns sort directly; an
     * "acf_<field>" key sorts by that field's stored meta value (handled via a
     * named meta_query clause in build_base_query_args, referenced as
     * 'bwudb_sort'). Returns [$orderby, $order, $sort_meta] where $sort_meta is
     * the ACF field name to sort by, or '' for a users-table sort. Role is not
     * sortable and falls back to the default.
     */
    private function resolve_orderby(string $sort, string $order, array $fields): array
    {
        $map = [
            'name' => 'display_name',
            'username' => 'user_login',
            'email' => 'user_email',
            'registered' => 'registered',
            'id' => 'ID',
        ];

        if (isset($map[$sort])) {
            return [$map[$sort], $order, ''];
        }

        if (strpos($sort, 'acf_') === 0) {
            $field = substr($sort, 4);
            if (isset($fields[$field])) {
                return ['bwudb_sort', $order, $field];
            }
        }

        return ['registered', 'desc', ''];
    }
```

- [ ] **Step 5: Thread sort_meta through `parse_request()`**

Replace `parse_request()`:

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

with:

```php
    private function parse_request(array $request): array
    {
        $sort = sanitize_key((string) ($request['sort'] ?? 'registered'));
        $order = strtolower((string) ($request['order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        $fields = $this->get_acf_user_fields();
        [$orderby, $order, $sort_meta] = $this->resolve_orderby($sort, $order, $fields);

        return [
            'search' => sanitize_text_field((string) ($request['search'] ?? '')),
            'role' => sanitize_key((string) ($request['role'] ?? '')),
            'sort' => $sort,
            'order' => $order,
            'orderby' => $orderby,
            'sort_meta' => $sort_meta,
            'sort_meta_numeric' => $sort_meta !== '' && (($fields[$sort_meta]['type'] ?? '') === 'number'),
            'page' => max(1, absint($request['page'] ?? 1)),
            'per_page' => $this->sanitize_per_page($request['per_page'] ?? self::PER_PAGE_DEFAULT),
            'acf_fields' => $this->get_selected_acf_fields($request, $fields),
            'acf_filter' => $this->parse_acf_filter($request, $fields),
        ];
    }
```

- [ ] **Step 6: Add the sort clause in `build_base_query_args()` (+ export opts out)**

Replace `build_base_query_args()` signature + body:

```php
    private function build_base_query_args(array $params): array
    {
        $args = [
            'fields' => 'ID',
            'orderby' => $params['orderby'],
            'order' => $params['order'],
        ];

        if ($params['role'] !== '') {
            $args['role'] = $params['role'];
        }

        if ($params['search'] !== '') {
            $args['search'] = '*' . $params['search'] . '*';
            $args['search_columns'] = ['ID', 'user_login', 'user_email', 'user_nicename', 'display_name'];
        }

        $meta_query = $this->build_meta_query($params['acf_filter'] ?? []);
        if (!empty($meta_query)) {
            // Admin-only, paginated query; meta_query over user meta is the
            // intended mechanism here.
            $args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        }

        return $args;
    }
```

with:

```php
    private function build_base_query_args(array $params, bool $with_sort = true): array
    {
        $args = [
            'fields' => 'ID',
            'orderby' => $params['orderby'],
            'order' => $params['order'],
        ];

        if ($params['role'] !== '') {
            $args['role'] = $params['role'];
        }

        if ($params['search'] !== '') {
            $args['search'] = '*' . $params['search'] . '*';
            $args['search_columns'] = ['ID', 'user_login', 'user_email', 'user_nicename', 'display_name'];
        }

        $meta_query = $this->build_meta_query($params['acf_filter'] ?? []);

        // Sort by an ACF column's stored value while still including users who
        // have no value for it (the OR NOT EXISTS branch). The named 'bwudb_sort'
        // clause is what $params['orderby'] references for this case.
        if ($with_sort && ($params['sort_meta'] ?? '') !== '') {
            if (empty($meta_query)) {
                $meta_query = ['relation' => 'AND'];
            }

            $meta_query[] = [
                'relation' => 'OR',
                'bwudb_sort' => [
                    'key' => $params['sort_meta'],
                    'compare' => 'EXISTS',
                    'type' => !empty($params['sort_meta_numeric']) ? 'NUMERIC' : 'CHAR',
                ],
                'bwudb_sort_missing' => [
                    'key' => $params['sort_meta'],
                    'compare' => 'NOT EXISTS',
                ],
            ];
        }

        if (!empty($meta_query)) {
            // Admin-only, paginated query; meta_query over user meta is the
            // intended mechanism here.
            $args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        }

        return $args;
    }
```

Then in `build_export_batch_args()`, replace:

```php
        $args = $this->build_base_query_args($params);
        $args['number'] = self::EXPORT_BATCH;
```

with (export pages by ascending ID and must not pull in the sort clause):

```php
        $args = $this->build_base_query_args($params, false);
        $args['number'] = self::EXPORT_BATCH;
```

(`build_user_query_args()` keeps calling `build_base_query_args($params)` — the default `$with_sort = true`.)

- [ ] **Step 7: Syntax check + commit**

Run: `php -l includes/class-blueworx-user-database.php`
Expected: `No syntax errors detected`

```bash
git add includes/class-blueworx-user-database.php
git commit -m "feat(user-db): filterable allowlist, default columns, ACF meta sorting"
```

---

## Task 2: Front-end — bar filters (filterable only) + sortable ACF headers + Config Report

**Files:** Modify `includes/class-blueworx-user-database.php` (`render_app_markup()`), `assets/user-database.js` (full rewrite), `assets/user-database.css`.

**Interfaces consumed:** `get_acf_user_fields()` `filterable` flag (Task 1); ACF sort accepted server-side (Task 1); value endpoint + `acf_filter[][]` (unchanged).

- [ ] **Step 1: Replace the hero + filter-bar markup (PHP)**

In `render_app_markup()`, replace the exact block from `<section class="bwudb-hero">` through the closing `</div>` of `.bwudb-filters` (currently lines ~163–242) with:

```php
            <section class="bwudb-hero">
                <div class="bwudb-hero-bg" aria-hidden="true"></div>
                <div>
                    <p class="bwudb-eyebrow">BLUEWORX / USER INTELLIGENCE</p>
                    <h1>User Database</h1>
                    <p>Search, filter and export WordPress and ACF user data.</p>
                </div>
                <div class="bwudb-hero-actions">
                    <a class="button bwudb-back" href="<?php echo esc_url(admin_url()); ?>">
                        &larr; Dashboard
                    </a>
                    <div class="bwudb-columns-wrap">
                        <button type="button" class="button bwudb-config-toggle" id="bwudb-columns-toggle" aria-expanded="false">
                            Config Report
                        </button>
                        <div class="bwudb-columns" id="bwudb-columns" hidden>
                            <strong>Choose ACF fields</strong>
                            <?php if (empty($acf_fields)) : ?>
                                <p>No ACF user fields were found.</p>
                            <?php else : ?>
                                <?php foreach ($acf_fields as $field_name => $field) : ?>
                                    <label class="bwudb-acf-field-toggle" data-field="<?php echo esc_attr($field_name); ?>" data-filterable="<?php echo !empty($field['filterable']) ? '1' : '0'; ?>">
                                        <input
                                            type="checkbox"
                                            value="<?php echo esc_attr($field_name); ?>"
                                            <?php checked(in_array($field_name, $default_fields, true)); ?>
                                        >
                                        <span><?php echo esc_html($field['label']); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <a class="button button-primary bwudb-export" id="bwudb-export" href="#">
                        Export CSV
                    </a>
                </div>
            </section>

            <section class="bwudb-stats" aria-label="User totals">
                <article>
                    <span>Site users</span>
                    <strong id="bwudb-total-users">&mdash;</strong>
                </article>
                <article>
                    <span>Matching users</span>
                    <strong id="bwudb-matching-users">&mdash;</strong>
                </article>
            </section>

            <section class="bwudb-panel">
                <div class="bwudb-filters">
                    <label class="bwudb-search">
                        <span class="screen-reader-text">Search users</span>
                        <input type="search" id="bwudb-search" placeholder="Search name, email or user ID">
                    </label>

                    <label class="bwudb-filter-role">
                        <span>Role</span>
                        <select id="bwudb-role">
                            <option value="">All roles</option>
                            <?php foreach ($roles as $role_key => $role_name) : ?>
                                <option value="<?php echo esc_attr($role_key); ?>"><?php echo esc_html($role_name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <div class="bwudb-acf-filters" id="bwudb-acf-filters"></div>

                    <label class="bwudb-per-page">
                        <span>Rows</span>
                        <select id="bwudb-per-page">
                            <option value="25">25</option>
                            <option value="50">50</option>
                            <option value="100">100</option>
                        </select>
                    </label>
                </div>
```

- [ ] **Step 2: Verify PHP + commit-with-Task-2 (defer commit to Step 5)**

Run: `php -l includes/class-blueworx-user-database.php`
Expected: `No syntax errors detected`

- [ ] **Step 3: Overwrite `assets/user-database.js` in full**

Overwrite `assets/user-database.js` with exactly:

```js
(function () {
    'use strict';

    const config = window.blueworxUserDatabase;
    if (!config) {
        return;
    }

    const state = {
        page: 1,
        perPage: 25,
        sort: 'registered',
        order: 'desc',
        loading: false,
        data: null,
        acfFilters: {}
    };

    const elements = {
        search: document.getElementById('bwudb-search'),
        role: document.getElementById('bwudb-role'),
        perPage: document.getElementById('bwudb-per-page'),
        head: document.getElementById('bwudb-table-head'),
        body: document.getElementById('bwudb-table-body'),
        prev: document.getElementById('bwudb-prev'),
        next: document.getElementById('bwudb-next'),
        pageLabel: document.getElementById('bwudb-page-label'),
        results: document.getElementById('bwudb-results'),
        exportLink: document.getElementById('bwudb-export'),
        columnsToggle: document.getElementById('bwudb-columns-toggle'),
        columns: document.getElementById('bwudb-columns'),
        acfFilters: document.getElementById('bwudb-acf-filters'),
        notice: document.getElementById('bwudb-notice'),
        totalUsers: document.getElementById('bwudb-total-users'),
        matchingUsers: document.getElementById('bwudb-matching-users')
    };

    let searchTimer = 0;
    const valueCache = {};

    // Users-table columns sort directly; ACF columns (acf_*) sort by meta value
    // server-side. Role is not sortable.
    const SORTABLE = {
        name: true,
        email: true,
        registered: true
    };

    function isSortable(key) {
        return SORTABLE[key] === true || key.indexOf('acf_') === 0;
    }

    function selectedAcfFields() {
        return Array.from(elements.columns.querySelectorAll('.bwudb-acf-field-toggle input:checked')).map(function (input) {
            return input.value;
        });
    }

    // Shown columns that are also on the filter allowlist (data-filterable="1").
    function filterableShownFields() {
        return Array.from(elements.columns.querySelectorAll('.bwudb-acf-field-toggle[data-filterable="1"] input:checked')).map(function (input) {
            return input.value;
        });
    }

    function fieldLabel(field) {
        const span = elements.columns.querySelector('.bwudb-acf-field-toggle[data-field="' + field + '"] span');
        return span ? span.textContent : field;
    }

    function appendAcfFilters(params) {
        Object.keys(state.acfFilters).forEach(function (field) {
            state.acfFilters[field].forEach(function (value) {
                params.append('acf_filter[' + field + '][]', value);
            });
        });
    }

    function requestParams() {
        const params = new URLSearchParams({
            action: 'blueworx_load_user_database',
            nonce: config.nonce,
            search: elements.search.value.trim(),
            role: elements.role.value,
            page: String(state.page),
            per_page: String(state.perPage),
            sort: state.sort,
            order: state.order,
            acf_fields_set: '1'
        });

        selectedAcfFields().forEach(function (field) {
            params.append('acf_fields[]', field);
        });

        appendAcfFilters(params);

        return params;
    }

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

    // --- ACF value-filter dropdowns in the bar -----------------------------

    function createAcfFilter(field) {
        const wrap = document.createElement('div');
        wrap.className = 'bwudb-acf-filter';
        wrap.dataset.field = field;

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'button bwudb-acf-filter-toggle';
        button.setAttribute('aria-expanded', 'false');
        button.textContent = fieldLabel(field);

        const count = document.createElement('em');
        count.className = 'bwudb-acf-filter-count';
        count.hidden = true;
        button.appendChild(count);

        const panel = document.createElement('div');
        panel.className = 'bwudb-acf-filter-panel';
        panel.hidden = true;

        wrap.append(button, panel);
        updateAcfFilterCount(wrap, (state.acfFilters[field] || []).length);

        return wrap;
    }

    // Rebuild the bar's filter dropdowns to match the shown, filterable columns,
    // preserving active selections and dropping filters for hidden fields.
    function syncAcfFilters() {
        const fields = filterableShownFields();

        Array.from(elements.acfFilters.children).forEach(function (wrap) {
            if (fields.indexOf(wrap.dataset.field) === -1) {
                delete state.acfFilters[wrap.dataset.field];
                wrap.remove();
            }
        });

        fields.forEach(function (field) {
            let wrap = elements.acfFilters.querySelector('.bwudb-acf-filter[data-field="' + field + '"]');
            if (!wrap) {
                wrap = createAcfFilter(field);
            }
            elements.acfFilters.appendChild(wrap);
        });
    }

    function renderFilterPanel(panel, field, data) {
        panel.innerHTML = '';

        if (!data.values.length) {
            panel.innerHTML = '<p class="bwudb-acf-values-status">No values found.</p>';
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

        panel.append(search, list);

        if (data.truncated) {
            const note = document.createElement('p');
            note.className = 'bwudb-acf-values-status';
            note.textContent = 'Showing the first 200 values — use search to refine.';
            panel.appendChild(note);
        }
    }

    async function loadFilterPanel(wrap) {
        const field = wrap.dataset.field;
        const panel = wrap.querySelector('.bwudb-acf-filter-panel');

        if (panel.dataset.loaded === '1' || panel.dataset.loading === '1') {
            return;
        }

        panel.dataset.loading = '1';
        panel.innerHTML = '<p class="bwudb-acf-values-status">Loading values…</p>';

        try {
            const data = await fetchFieldValues(field);
            renderFilterPanel(panel, field, data);
            panel.dataset.loaded = '1';
        } catch (error) {
            panel.innerHTML = '<p class="bwudb-acf-values-status">Could not load values.</p>';
        } finally {
            panel.dataset.loading = '';
        }
    }

    function toggleAcfFilter(wrap) {
        const panel = wrap.querySelector('.bwudb-acf-filter-panel');
        const button = wrap.querySelector('.bwudb-acf-filter-toggle');
        const willOpen = panel.hidden;

        closeAllPopovers();

        if (willOpen) {
            panel.hidden = false;
            button.setAttribute('aria-expanded', 'true');
            loadFilterPanel(wrap);
        }
    }

    function updateAcfFilterCount(wrap, count) {
        const badge = wrap.querySelector('.bwudb-acf-filter-count');
        if (!badge) {
            return;
        }

        if (count > 0) {
            badge.textContent = ' · ' + count;
            badge.hidden = false;
        } else {
            badge.textContent = '';
            badge.hidden = true;
        }
    }

    function closeColumnsPopover() {
        elements.columns.hidden = true;
        elements.columnsToggle.setAttribute('aria-expanded', 'false');
    }

    function closeAcfFilterPanels() {
        elements.acfFilters.querySelectorAll('.bwudb-acf-filter-panel').forEach(function (panel) {
            panel.hidden = true;
        });
        elements.acfFilters.querySelectorAll('.bwudb-acf-filter-toggle').forEach(function (button) {
            button.setAttribute('aria-expanded', 'false');
        });
    }

    function closeAllPopovers() {
        closeColumnsPopover();
        closeAcfFilterPanels();
    }

    // --- table load + render -----------------------------------------------

    async function loadUsers() {
        if (state.loading) {
            return;
        }

        state.loading = true;
        setLoading(true);
        hideNotice();

        try {
            const response = await fetch(config.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                },
                body: requestParams().toString()
            });
            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.data && result.data.message ? result.data.message : 'User data could not be loaded.');
            }

            state.data = result.data;
            state.page = result.data.page;
            render(result.data);
        } catch (error) {
            showNotice(error.message || 'User data could not be loaded.', 'error');
            elements.body.innerHTML = '<tr><td class="bwudb-empty">Unable to load user data.</td></tr>';
        } finally {
            state.loading = false;
            setLoading(false);
        }
    }

    function setLoading(loading) {
        document.querySelector('.bwudb-panel').classList.toggle('is-loading', loading);
        elements.prev.disabled = loading || !state.data || state.page <= 1;
        elements.next.disabled = loading || !state.data || state.page >= state.data.total_pages;
    }

    function render(data) {
        renderHead(data.acf_fields);
        renderRows(data.rows, data.acf_fields);

        elements.totalUsers.textContent = formatNumber(data.total_users);
        elements.matchingUsers.textContent = formatNumber(data.matching);
        elements.results.textContent = data.matching
            ? 'Showing ' + formatNumber(((data.page - 1) * data.per_page) + 1) + '–' + formatNumber(Math.min(data.page * data.per_page, data.matching)) + ' of ' + formatNumber(data.matching)
            : 'No matching users';
        elements.pageLabel.textContent = 'Page ' + data.page + ' of ' + data.total_pages;
        elements.prev.disabled = data.page <= 1;
        elements.next.disabled = data.page >= data.total_pages;

        updateExportLink();
    }

    function renderHead(acfFields) {
        const columns = [
            ['name', 'User'],
            ['email', 'Email'],
            ['role', 'Role'],
            ['registered', 'Joined']
        ];

        Object.keys(acfFields).forEach(function (fieldName) {
            columns.push(['acf_' + fieldName, acfFields[fieldName].label]);
        });

        const row = document.createElement('tr');
        columns.forEach(function (column) {
            const cell = document.createElement('th');
            const key = column[0];

            if (isSortable(key)) {
                const button = document.createElement('button');
                const isCurrent = state.sort === key;

                button.type = 'button';
                button.dataset.sort = key;
                button.textContent = column[1] + (isCurrent ? (state.order === 'asc' ? ' ↑' : ' ↓') : '');
                button.setAttribute('aria-label', 'Sort by ' + column[1]);
                cell.appendChild(button);
            } else {
                const span = document.createElement('span');
                span.className = 'bwudb-th-static';
                span.textContent = column[1];
                cell.appendChild(span);
            }

            row.appendChild(cell);
        });

        elements.head.replaceChildren(row);
    }

    function renderRows(rows, acfFields) {
        if (!rows.length) {
            elements.body.innerHTML = '<tr><td class="bwudb-empty">No users match these filters.</td></tr>';
            return;
        }

        const fragment = document.createDocumentFragment();

        rows.forEach(function (row) {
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

            appendTextCell(tableRow, row.email, 'bwudb-email');
            appendTextCell(tableRow, row.role || '—');
            appendTextCell(tableRow, row.registered || '—');

            Object.keys(acfFields).forEach(function (fieldName) {
                appendTextCell(tableRow, row.acf[fieldName] || '—', 'bwudb-acf-value');
            });

            fragment.appendChild(tableRow);
        });

        elements.body.replaceChildren(fragment);
    }

    function appendTextCell(row, value, className) {
        const cell = document.createElement('td');
        cell.textContent = value;
        if (className) {
            cell.className = className;
        }
        row.appendChild(cell);
    }

    function updateExportLink() {
        const params = new URLSearchParams({
            action: 'blueworx_export_user_database',
            nonce: config.exportNonce,
            search: elements.search.value.trim(),
            role: elements.role.value,
            sort: state.sort,
            order: state.order,
            acf_fields_set: '1',
            per_page: String(state.perPage)
        });

        selectedAcfFields().forEach(function (field) {
            params.append('acf_fields[]', field);
        });

        appendAcfFilters(params);

        elements.exportLink.href = config.exportUrl + '?' + params.toString();
    }

    function showNotice(message, type) {
        elements.notice.hidden = false;
        elements.notice.className = 'bwudb-notice is-' + type;
        elements.notice.textContent = message;
    }

    function hideNotice() {
        elements.notice.hidden = true;
        elements.notice.textContent = '';
    }

    function formatNumber(value) {
        return new Intl.NumberFormat().format(value || 0);
    }

    // --- events ------------------------------------------------------------

    elements.search.addEventListener('input', function () {
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(function () {
            state.page = 1;
            loadUsers();
        }, 300);
    });

    [elements.role, elements.perPage].forEach(function (element) {
        element.addEventListener('change', function () {
            state.page = 1;
            state.perPage = Number(elements.perPage.value);
            loadUsers();
        });
    });

    elements.columnsToggle.addEventListener('click', function (event) {
        event.stopPropagation();
        const willOpen = elements.columns.hidden;
        closeAllPopovers();
        if (willOpen) {
            elements.columns.hidden = false;
            elements.columnsToggle.setAttribute('aria-expanded', 'true');
        }
    });

    elements.columns.addEventListener('change', function (event) {
        if (!event.target.matches('.bwudb-acf-field-toggle input')) {
            return;
        }
        syncAcfFilters();
        state.page = 1;
        loadUsers();
    });

    elements.acfFilters.addEventListener('click', function (event) {
        const button = event.target.closest('.bwudb-acf-filter-toggle');
        if (!button) {
            return;
        }
        event.stopPropagation();
        toggleAcfFilter(button.closest('.bwudb-acf-filter'));
    });

    elements.acfFilters.addEventListener('change', function (event) {
        const input = event.target;
        if (!input.matches('.bwudb-acf-value-option input')) {
            return;
        }

        const wrap = input.closest('.bwudb-acf-filter');
        const field = wrap.dataset.field;
        const checked = Array.from(
            wrap.querySelectorAll('.bwudb-acf-value-option input:checked')
        ).map(function (i) { return i.value; });

        if (checked.length) {
            state.acfFilters[field] = checked;
        } else {
            delete state.acfFilters[field];
        }

        updateAcfFilterCount(wrap, checked.length);
        state.page = 1;
        loadUsers();
    });

    document.addEventListener('click', function (event) {
        if (!event.target.closest('.bwudb-columns-wrap')) {
            closeColumnsPopover();
        }
        if (!event.target.closest('.bwudb-acf-filter')) {
            closeAcfFilterPanels();
        }
    });

    elements.head.addEventListener('click', function (event) {
        const button = event.target.closest('button[data-sort]');
        if (!button) {
            return;
        }

        if (state.sort === button.dataset.sort) {
            state.order = state.order === 'asc' ? 'desc' : 'asc';
        } else {
            state.sort = button.dataset.sort;
            state.order = 'asc';
        }

        state.page = 1;
        loadUsers();
    });

    elements.prev.addEventListener('click', function () {
        if (state.page > 1) {
            state.page--;
            loadUsers();
        }
    });

    elements.next.addEventListener('click', function () {
        if (state.data && state.page < state.data.total_pages) {
            state.page++;
            loadUsers();
        }
    });

    syncAcfFilters();
    state.perPage = Number(elements.perPage.value);
    loadUsers();
}());
```

- [ ] **Step 4: Verify JS**

Run: `node --check assets/user-database.js`
Expected: clean exit.

- [ ] **Step 5: CSS edits**

Apply the CSS changes in `assets/user-database.css`:

5a. In `.bwudb-hero { ... }` change `overflow: hidden;` to `overflow: visible;`.

5b. Replace the `.bwudb-hero::after { ... }` rule with the clipped background layer + ring:

```css
.bwudb-hero-bg {
    border-radius: 14px 14px 0 0;
    inset: 0;
    overflow: hidden;
    pointer-events: none;
    position: absolute;
}

.bwudb-hero-bg::after {
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 50%;
    content: "";
    height: 260px;
    position: absolute;
    right: 22%;
    top: -170px;
    width: 260px;
}
```

5c. Replace `.bwudb-columns-wrap > .button { min-height: 38px; }` with:

```css
.bwudb-columns-wrap > .button {
    align-items: center;
    background: transparent;
    border-color: #65716a;
    border-radius: 6px;
    color: #fff;
    display: inline-flex;
    font-weight: 600;
    justify-content: center;
    min-height: 40px;
    padding: 0 16px;
    white-space: nowrap;
}

.bwudb-columns-wrap > .button:hover {
    border-color: #fff;
    color: #fff;
}
```

5d. Replace the `.bwudb-filters { ... }` rule (the grid version) with the flex version + child sizing:

```css
.bwudb-filters {
    align-items: flex-end;
    background: var(--bw-paper);
    border-bottom: 1px solid var(--bw-line);
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    padding: 18px 20px;
    position: sticky;
    top: 0;
    z-index: 30;
}

.bwudb-search {
    flex: 1 1 260px;
}

.bwudb-filter-role,
.bwudb-per-page {
    flex: 0 0 auto;
}

.bwudb-acf-filters {
    display: contents;
}
```

5e. Replace the dead in-panel selector block (`.bwudb-acf-field`, `.bwudb-acf-field:last-child`, `.bwudb-acf-count`, `.bwudb-acf-values`, `.bwudb-acf-values-search`) with the bar filter dropdown styles (the `.bwudb-acf-values-list`, `.bwudb-acf-value-option`, `.bwudb-acf-value-option > span`, `.bwudb-acf-values-status` rules that follow are reused — keep them):

```css
.bwudb-acf-filter {
    flex: 0 0 auto;
    position: relative;
}

.bwudb-acf-filter-toggle {
    min-height: 38px;
    white-space: nowrap;
}

.bwudb-acf-filter-count {
    color: var(--bw-teal);
    font-style: normal;
    font-weight: 700;
}

.bwudb-acf-filter-panel {
    background: #fff;
    border: 1px solid var(--bw-line);
    border-radius: 8px;
    box-shadow: 0 16px 40px rgba(23, 33, 28, 0.16);
    left: 0;
    max-height: 320px;
    min-width: 240px;
    overflow: auto;
    padding: 12px;
    position: absolute;
    top: calc(100% + 7px);
    z-index: 25;
}

.bwudb-acf-values-search {
    margin-bottom: 6px;
    width: 100%;
}
```

5f. In `@media (max-width: 1000px)`, remove these two now-dead rules:

```css
    .bwudb-filters {
        grid-template-columns: 1fr 1fr;
    }

    .bwudb-search {
        grid-column: 1 / -1;
    }
```

5g. In `@media (max-width: 720px)`, change:

```css
    .bwudb-filters,
    .bwudb-stats {
        grid-template-columns: 1fr;
    }
```

to:

```css
    .bwudb-stats {
        grid-template-columns: 1fr;
    }
```

- [ ] **Step 6: Verify + commit**

Run: `php -l includes/class-blueworx-user-database.php` and `node --check assets/user-database.js` (both clean).

```bash
git add includes/class-blueworx-user-database.php assets/user-database.js assets/user-database.css
git commit -m "feat(user-db): bar filters for allowlist fields, sortable ACF columns, Config Report header button"
```

- [ ] **Step 7: Behavioural check (human, post-deploy)**

7 filter dropdowns visible by default and filter table+export; non-filter ACF columns (after enabling them) have no dropdown but sort; every ACF header click sorts asc/desc (Membership IDs numerically); Role not clickable; Config Report between Dashboard/Export CSV opens un-clipped; toggling a column syncs its bar dropdown.

---

## Task 3: Version bump, changelog, rebuild zip

**Files:** Modify `blueworx-datatalks-registration.php`, `readme.txt`.

- [ ] **Step 1: Bump to 1.5.0**

In `blueworx-datatalks-registration.php`: `* Version: 1.4.0` → `* Version: 1.5.0`; `define('BLUEWORX_CLIENT_WSO_VERSION', '1.4.0');` → `'1.5.0'`.

In `readme.txt`: `Stable tag: 1.4.0` → `Stable tag: 1.5.0` and add above `= 1.4.0 =`:

```
= 1.5.0 =
User Database page (/wso-user-database/): ACF value filters moved into the filter bar as dropdowns next to Role — for the fields that support filtering (Country, Federation, Level 3 Status, Level 4 Approved, PSA Group Communications, Tournament Accreditation, WSO Level), shown one per visible column. The column picker moved into the header between "Dashboard" and "Export CSV" and is renamed "Config Report"; the seven filterable fields now show as columns by default. Every column is now sortable (ascending/descending) except Role, including all ACF data columns (numeric fields sort numerically). Filtering behaviour and CSV parity are unchanged.
```

- [ ] **Step 2: Syntax check**

Run: `php -l blueworx-datatalks-registration.php`
Expected: `No syntax errors detected`

- [ ] **Step 3: Rebuild the zip**

Run: `php -d extension=zip bin/build-plugin-zip.php`
Expected: `Built …blueworx-client-wso.zip` with file count.

- [ ] **Step 4: Commit**

```bash
git add blueworx-datatalks-registration.php readme.txt
git commit -m "chore(user-db): bump to 1.5.0 for bar filters + sortable columns"
```

---

## Self-Review

**Spec coverage:** filterable allowlist → T1 S1–S2; default columns → T1 S3; ACF meta sorting (numeric, include-missing, export opt-out) → T1 S4–S6; bar relocation + Config Report move/rename + data-filterable → T2 S1; filter dropdowns for filterable shown columns → T2 S3 (`filterableShownFields`, `syncAcfFilters`); sortable ACF headers, Role static → T2 S3 (`isSortable`, `renderHead`); hero un-clip + bar flex + styles → T2 S5; version/changelog/zip → T3.

**Placeholder scan:** none — full file + exact before/after blocks.

**Type consistency:** `sort_meta`/`sort_meta_numeric` produced in `parse_request` (T1 S5) and consumed in `build_base_query_args` (T1 S6); `'bwudb_sort'` orderby (T1 S4) matches the named meta_query clause (T1 S6); `data-filterable` written in markup (T2 S1) read by `filterableShownFields` (T2 S3); `isSortable`/`acf_` prefix consistent between `renderHead` and the server `acf_<field>` sort key (T1 S4); CSS classes (`.bwudb-hero-bg`, `.bwudb-acf-filters`, `.bwudb-acf-filter*`, `.bwudb-config-toggle`) consistent across markup/JS/CSS.
