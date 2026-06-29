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

    elements.columnsToggle.addEventListener('click', function () {
        const willOpen = elements.columns.hidden;
        elements.columns.hidden = !willOpen;
        elements.columnsToggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');

        if (willOpen) {
            loadVisibleFieldValues();
        }
    });

    document.addEventListener('click', function (event) {
        if (!event.target.closest('.bwudb-columns-wrap')) {
            elements.columns.hidden = true;
            elements.columnsToggle.setAttribute('aria-expanded', 'false');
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

    state.perPage = Number(elements.perPage.value);
    loadUsers();
}());
