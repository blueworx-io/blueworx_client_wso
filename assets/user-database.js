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
        reports: document.querySelectorAll('.bwudb-report-wrap'),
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

    // Course-completion columns are display-only (no sort/filter); read the
    // picker's checked course toggles so the request asks for exactly those.
    function selectedCourseColumns() {
        return Array.from(elements.columns.querySelectorAll('.bwudb-course-col-toggle input:checked')).map(function (input) {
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

    // The search, sort and column configuration currently driving the table.
    // Both the table request and the CSV export link are built from this one
    // function so the download can never carry a different set of columns or
    // filters than the rows on screen.
    function appendConfigParams(params) {
        params.set('search', elements.search.value.trim());
        params.set('role', elements.role ? elements.role.value : '');
        params.set('sort', state.sort);
        params.set('order', state.order);
        params.set('acf_fields_set', '1');
        params.set('course_columns_set', '1');

        selectedAcfFields().forEach(function (field) {
            params.append('acf_fields[]', field);
        });

        selectedCourseColumns().forEach(function (key) {
            params.append('course_columns[]', key);
        });

        appendAcfFilters(params);

        return params;
    }

    function requestParams() {
        return appendConfigParams(new URLSearchParams({
            action: 'blueworx_load_user_database',
            nonce: config.nonce,
            page: String(state.page),
            per_page: String(state.perPage)
        }));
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
        renderHead(data.acf_fields, data.course_columns);
        renderRows(data.rows, data.acf_fields, data.course_columns);

        // A restricted viewer with no country on their profile matches no
        // users at all. Say so — a silent empty table reads as a bug.
        if (data.scope && data.scope.missing_country) {
            showNotice(
                'Your profile has no country set, so no users can be shown. Add your country to your referee profile and reload this page.',
                'warning'
            );
        }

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

    // Role is hidden from restricted viewers (WSO Reps). renderHead and
    // renderRows both consult this so the header and body never disagree on
    // the column count.
    function showRoleColumn() {
        return !(state.data && state.data.scope && state.data.scope.restricted);
    }

    function renderHead(acfFields, courseColumns) {
        const columns = [
            ['name', 'User'],
            ['email', 'Email'],
            ['role', 'Role'],
            ['registered', 'Joined']
        ].filter(function (column) {
            return column[0] !== 'role' || showRoleColumn();
        });

        Object.keys(acfFields).forEach(function (fieldName) {
            columns.push(['acf_' + fieldName, acfFields[fieldName].label]);
        });

        // Course-completion columns follow the ACF columns. Their keys are not
        // sortable (isSortable returns false), so they render as static headers.
        (courseColumns || []).forEach(function (column) {
            columns.push([column.key, column.label]);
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

    function renderRows(rows, acfFields, courseColumns) {
        if (!rows.length) {
            elements.body.innerHTML = '<tr><td class="bwudb-empty">No users match these filters.</td></tr>';
            return;
        }

        const fragment = document.createDocumentFragment();

        rows.forEach(function (row) {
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

            appendTextCell(tableRow, row.email, 'bwudb-email');
            if (showRoleColumn()) {
                appendTextCell(tableRow, row.role || '—');
            }
            appendTextCell(tableRow, row.registered || '—');

            Object.keys(acfFields).forEach(function (fieldName) {
                appendTextCell(tableRow, row.acf[fieldName] || '—', 'bwudb-acf-value');
            });

            (courseColumns || []).forEach(function (column) {
                const value = row.courses ? row.courses[column.key] : '';
                appendTextCell(tableRow, value || '—', 'bwudb-course-value');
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
        const params = appendConfigParams(new URLSearchParams({
            action: 'blueworx_export_user_database',
            nonce: config.exportNonce,
            per_page: String(state.perPage)
        }));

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

    // elements.role is absent for restricted viewers (the Role filter is not
    // rendered for WSO Reps), so filter it out before binding.
    [elements.role, elements.perPage].filter(Boolean).forEach(function (element) {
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

    elements.columns.addEventListener('change', function (event) {
        if (event.target.matches('.bwudb-acf-field-toggle input')) {
            // ACF columns can be filtered, so keep the filter bar in step.
            syncAcfFilters();
        } else if (!event.target.matches('.bwudb-course-col-toggle input')) {
            return;
        }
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
        if (!event.target.closest('.bwudb-report-wrap')) {
            closeReportPanels();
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
