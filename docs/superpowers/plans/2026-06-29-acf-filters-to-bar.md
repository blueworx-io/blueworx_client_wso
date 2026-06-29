# ACF filters in the filter bar Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Move the per-ACF-field value-filter selectors out of the "ACF columns" popover into the filter bar (one dropdown per shown column), and move + rename the column-picker button to the hero as "Config Report".

**Architecture:** Pure front-end relocation. The PHP markup moves the column-picker button/popover into the hero, reverts the popover to column checkboxes only, and adds an empty `#bwudb-acf-filters` container to the bar. The JS builds one filter dropdown (button + popover) per shown column into that container, reusing the existing value endpoint, `valueCache`, `state.acfFilters`, and `acf_filter[field][]` request params. CSS reworks the hero so its dropdown isn't clipped, switches the bar to a wrap-friendly flex layout, and styles the bar dropdowns. Backend is unchanged.

**Tech Stack:** WordPress plugin PHP 7.4 (markup only), vanilla ES (no build step), enqueued CSS.

## Global Constraints

- Text Domain is `blueworx-client-wso` (hyphenated) — verbatim in any translatable string; never the underscore form.
- No new third-party dependencies; front-end stays vanilla JS, no build step.
- Scope is the User Database standalone page only; do not touch SureCart or any other feature, and do not change the backend (endpoint, `parse_acf_filter`, `build_meta_query`).
- Version bump: this is a noticeable UX change → minor bump to **1.5.0**, kept in sync across `blueworx-datatalks-registration.php` (`* Version:` header AND `BLUEWORX_CLIENT_WSO_VERSION`) and `readme.txt` (`Stable tag:`).
- Build the zip ONLY via `php -d extension=zip bin/build-plugin-zip.php`.
- No automated test harness / no local WP runtime: verify with `php -l` / `node --check`; behavioural checks are manual post-deploy.
- Work on branch `feat/acf-filters-to-bar` (already created). Commit per the steps.

---

## File Structure

- `includes/class-blueworx-user-database.php` — `render_app_markup()` only: hero (add bg layer; add Config Report button + popover; revert popover to column checkboxes) and filter bar (Role keeps a class; add `#bwudb-acf-filters`; remove the old columns-wrap from the bar).
- `assets/user-database.js` — full rewrite of the selector logic: build/sync bar filter dropdowns, open/close popovers, value selection → state → reload. Table load/render unchanged.
- `assets/user-database.css` — hero overflow/ring rework; bar flex layout; Config Report hero-button + bar filter dropdown styles; remove dead in-panel selector styles.
- `blueworx-datatalks-registration.php`, `readme.txt` — version bump + changelog.

---

## Task 1: Relocate ACF value filters to the bar; move/rename Config Report

**Files:**
- Modify: `includes/class-blueworx-user-database.php` (`render_app_markup()` markup)
- Modify: `assets/user-database.js` (full rewrite)
- Modify: `assets/user-database.css`

**Interfaces:**
- Consumes (unchanged, backend): AJAX action `blueworx_user_database_field_values` returning `{ values:[{value,label}], truncated }`; load/export accept `acf_filter[<field>][]=<value>`.
- Produces: bar dropdowns driven by the Config Report column checkboxes; `state.acfFilters` (`field => string[]`) unchanged.

- [ ] **Step 1: Replace the hero + filter-bar markup (PHP)**

In `includes/class-blueworx-user-database.php`, replace this exact block (the `<section class="bwudb-hero">` opening through the closing `</div>` of `.bwudb-filters`):

```php
            <section class="bwudb-hero">
                <div>
                    <p class="bwudb-eyebrow">BLUEWORX / USER INTELLIGENCE</p>
                    <h1>User Database</h1>
                    <p>Search, filter and export WordPress and ACF user data.</p>
                </div>
                <div class="bwudb-hero-actions">
                    <a class="button bwudb-back" href="<?php echo esc_url(admin_url()); ?>">
                        &larr; Dashboard
                    </a>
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

                    <label>
                        <span>Role</span>
                        <select id="bwudb-role">
                            <option value="">All roles</option>
                            <?php foreach ($roles as $role_key => $role_name) : ?>
                                <option value="<?php echo esc_attr($role_key); ?>"><?php echo esc_html($role_name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <div class="bwudb-columns-wrap">
                        <button type="button" class="button" id="bwudb-columns-toggle" aria-expanded="false">
                            ACF columns
                        </button>
                        <div class="bwudb-columns" id="bwudb-columns" hidden>
                            <strong>Choose ACF fields</strong>
                            <?php if (empty($acf_fields)) : ?>
                                <p>No ACF user fields were found.</p>
                            <?php else : ?>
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
                            <?php endif; ?>
                        </div>
                    </div>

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

with:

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
                                    <label class="bwudb-acf-field-toggle" data-field="<?php echo esc_attr($field_name); ?>">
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

- [ ] **Step 2: Verify PHP syntax**

Run: `php -l includes/class-blueworx-user-database.php`
Expected: `No syntax errors detected`

- [ ] **Step 3: Replace `assets/user-database.js` in full**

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

    // Only these columns can be sorted in SQL without loading every user, so
    // they are the only clickable headers. Role and ACF columns are
    // display-only.
    const SORTABLE = {
        name: true,
        email: true,
        registered: true
    };

    function selectedAcfFields() {
        return Array.from(elements.columns.querySelectorAll('.bwudb-acf-field-toggle input:checked')).map(function (input) {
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

    // Rebuild the bar's filter dropdowns to match the shown ACF columns,
    // preserving active selections and dropping filters for hidden fields.
    function syncAcfFilters() {
        const fields = selectedAcfFields();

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
            // Re-append in column order.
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

            if (SORTABLE[column[0]]) {
                const button = document.createElement('button');
                const isCurrent = state.sort === column[0];

                button.type = 'button';
                button.dataset.sort = column[0];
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

    // Config Report popover (column picker) open/close.
    elements.columnsToggle.addEventListener('click', function (event) {
        event.stopPropagation();
        const willOpen = elements.columns.hidden;
        closeAllPopovers();
        if (willOpen) {
            elements.columns.hidden = false;
            elements.columnsToggle.setAttribute('aria-expanded', 'true');
        }
    });

    // Toggling a column rebuilds the bar's filter dropdowns and reloads.
    elements.columns.addEventListener('change', function (event) {
        if (!event.target.matches('.bwudb-acf-field-toggle input')) {
            return;
        }
        syncAcfFilters();
        state.page = 1;
        loadUsers();
    });

    // Bar filter dropdowns: toggle a panel; update selection on value change.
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

    // Close any open popover when clicking outside it.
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

- [ ] **Step 4: Verify JS syntax**

Run: `node --check assets/user-database.js`
Expected: clean exit (no output).

- [ ] **Step 5: CSS — hero overflow + decorative ring rework**

In `assets/user-database.css`, change the hero to allow overflow and move the ring into a clipped background layer.

5a. Change `overflow: hidden;` to `overflow: visible;` inside the `.bwudb-hero {` rule:

```css
.bwudb-hero {
    align-items: flex-end;
    background:
        linear-gradient(120deg, rgba(185, 242, 39, 0.12), transparent 44%),
        #17211c;
    border-radius: 14px 14px 0 0;
    color: #fff;
    display: flex;
    justify-content: space-between;
    min-height: 172px;
    overflow: visible;
    padding: 32px 36px;
    position: relative;
}
```

5b. Replace the `.bwudb-hero::after { ... }` rule with a background layer that owns the clipping, plus the ring on that layer. Replace:

```css
.bwudb-hero::after {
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

with:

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

- [ ] **Step 6: CSS — Config Report button styling in the hero**

Replace the bar-era columns button rule:

```css
.bwudb-columns-wrap > .button {
    min-height: 38px;
}
```

with the hero secondary-button styling:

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

- [ ] **Step 7: CSS — bar to flex layout**

Replace the `.bwudb-filters {` rule:

```css
.bwudb-filters {
    align-items: flex-end;
    background: var(--bw-paper);
    border-bottom: 1px solid var(--bw-line);
    display: grid;
    gap: 12px;
    grid-template-columns: minmax(260px, 2fr) minmax(150px, 1fr) auto auto;
    padding: 18px 20px;
    position: sticky;
    top: 0;
    z-index: 30;
}
```

with:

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

- [ ] **Step 8: CSS — bar filter dropdown styles; remove dead in-panel styles**

Replace this block (the dead in-panel selector styles):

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
```

with the bar filter dropdown styles (the value-list styles that follow — `.bwudb-acf-values-list`, `.bwudb-acf-value-option`, `.bwudb-acf-values-status` — are reused and stay):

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

- [ ] **Step 9: CSS — drop dead grid rules from the responsive blocks**

In the `@media (max-width: 1000px)` block, remove these two rules (flex-wrap now handles narrow layout):

```css
    .bwudb-filters {
        grid-template-columns: 1fr 1fr;
    }

    .bwudb-search {
        grid-column: 1 / -1;
    }
```

In the `@media (max-width: 720px)` block, remove the `.bwudb-filters` grid rule from the combined selector. Change:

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

- [ ] **Step 10: Verify CSS-adjacent syntax + commit**

Run: `php -l includes/class-blueworx-user-database.php` (Expected: No syntax errors) and `node --check assets/user-database.js` (Expected: clean).

```bash
git add includes/class-blueworx-user-database.php assets/user-database.js assets/user-database.css
git commit -m "feat(user-db): move ACF value filters to the bar; rename column picker to Config Report"
```
End the commit message with:
`Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>`

- [ ] **Step 11: Behavioural check (human, post-deploy)**

Not runnable locally. After deploy: Config Report sits between Dashboard and Export CSV and opens un-clipped; the bar shows a filter dropdown per shown column; ticking values filters table + export; toggling a column in Config Report adds/removes its bar dropdown and clears its filter when removed; in-list search does not reload; clicking outside closes open popovers.

---

## Task 2: Version bump, changelog, rebuild zip

**Files:**
- Modify: `blueworx-datatalks-registration.php`
- Modify: `readme.txt`

**Interfaces:** none.

- [ ] **Step 1: Bump version to 1.5.0**

In `blueworx-datatalks-registration.php`: change `* Version: 1.4.0` → `* Version: 1.5.0` and `define('BLUEWORX_CLIENT_WSO_VERSION', '1.4.0');` → `define('BLUEWORX_CLIENT_WSO_VERSION', '1.5.0');`.

In `readme.txt`: change `Stable tag: 1.4.0` → `Stable tag: 1.5.0` and add this entry directly above `= 1.4.0 =`:

```
= 1.5.0 =
User Database page (/wso-user-database/): the per-field ACF value filters now appear as dropdowns in the filter bar next to Role — one per shown ACF column — instead of inside the column picker. The column picker button moved into the page header between "Dashboard" and "Export CSV" and is renamed "Config Report"; it now chooses which ACF columns show, and each shown column gets its own value-filter dropdown in the bar. Filtering behaviour is unchanged (table and export stay in sync).
```

- [ ] **Step 2: Syntax check**

Run: `php -l blueworx-datatalks-registration.php`
Expected: `No syntax errors detected`

- [ ] **Step 3: Rebuild the zip**

Run: `php -d extension=zip bin/build-plugin-zip.php`
Expected: `Built …blueworx-client-wso.zip` with a file count.

- [ ] **Step 4: Commit**

```bash
git add blueworx-datatalks-registration.php readme.txt
git commit -m "chore(user-db): bump to 1.5.0 for bar-based ACF filters"
```
End the commit message with:
`Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>`

---

## Self-Review

**Spec coverage:**
- Value dropdowns → bar, one per shown column → Task 1 Steps 1, 3 (`syncAcfFilters`, `createAcfFilter`).
- Config Report button moved to hero between Dashboard/Export + renamed → Task 1 Step 1.
- Config Report popover = column checkboxes only → Task 1 Step 1 (markup) + Step 3 (no inline value selectors).
- Dynamic add/remove on column toggle, clears filter on remove → Task 1 Step 3 (`syncAcfFilters` deletes `state.acfFilters[field]`).
- Lazy fetch + cache + 200-cap reused → Task 1 Step 3 (`fetchFieldValues`, `renderFilterPanel`).
- Hero overflow rework so dropdown isn't clipped → Task 1 Steps 5a/5b.
- Bar flex layout → Task 1 Step 7.
- Outside-click + single-open popovers → Task 1 Step 3 (`closeAllPopovers`, document handler).
- Backend unchanged → confirmed (no PHP method changes beyond markup).
- Version bump + changelog + zip → Task 2.

**Placeholder scan:** none — full file content and exact before/after blocks provided.

**Type consistency:** `state.acfFilters` (`field => string[]`), `acf_filter[field][]` param, `fetchFieldValues`→`{values,truncated}`, and class names (`.bwudb-acf-filter`, `.bwudb-acf-filter-toggle`, `.bwudb-acf-filter-count`, `.bwudb-acf-filter-panel`, `.bwudb-acf-field-toggle`, `.bwudb-acf-filters`, `.bwudb-hero-bg`, `.bwudb-config-toggle`) are consistent between the PHP markup, JS, and CSS steps.
