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
        data: null
    };

    const elements = {
        search: document.getElementById('bwudb-search'),
        role: document.getElementById('bwudb-role'),
        subscription: document.getElementById('bwudb-subscription'),
        perPage: document.getElementById('bwudb-per-page'),
        head: document.getElementById('bwudb-table-head'),
        body: document.getElementById('bwudb-table-body'),
        prev: document.getElementById('bwudb-prev'),
        next: document.getElementById('bwudb-next'),
        pageLabel: document.getElementById('bwudb-page-label'),
        results: document.getElementById('bwudb-results'),
        exportLink: document.getElementById('bwudb-export'),
        refresh: document.getElementById('bwudb-refresh-surecart'),
        columnsToggle: document.getElementById('bwudb-columns-toggle'),
        columns: document.getElementById('bwudb-columns'),
        notice: document.getElementById('bwudb-notice'),
        totalUsers: document.getElementById('bwudb-total-users'),
        matchingUsers: document.getElementById('bwudb-matching-users'),
        activeSubscriptions: document.getElementById('bwudb-active-subscriptions'),
        surecartUpdated: document.getElementById('bwudb-surecart-updated')
    };

    let searchTimer = 0;

    // Only these columns can be sorted in SQL without loading every user, so
    // they are the only clickable headers. Role, subscription, plan, renewal
    // and ACF columns are display-only.
    const SORTABLE = {
        name: true,
        email: true,
        registered: true
    };

    function selectedAcfFields() {
        return Array.from(elements.columns.querySelectorAll('input:checked')).map(function (input) {
            return input.value;
        });
    }

    function requestParams(refreshSureCart) {
        const params = new URLSearchParams({
            action: 'blueworx_load_user_database',
            nonce: config.nonce,
            search: elements.search.value.trim(),
            role: elements.role.value,
            subscription: elements.subscription.value,
            page: String(state.page),
            per_page: String(state.perPage),
            sort: state.sort,
            order: state.order,
            acf_fields_set: '1',
            refresh_surecart: refreshSureCart ? '1' : ''
        });

        selectedAcfFields().forEach(function (field) {
            params.append('acf_fields[]', field);
        });

        return params;
    }

    async function loadUsers(refreshSureCart) {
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
                body: requestParams(refreshSureCart).toString()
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
        elements.refresh.disabled = loading;
        elements.prev.disabled = loading || !state.data || state.page <= 1;
        elements.next.disabled = loading || !state.data || state.page >= state.data.total_pages;
    }

    function render(data) {
        renderHead(data.acf_fields);
        renderRows(data.rows, data.acf_fields);

        elements.totalUsers.textContent = formatNumber(data.total_users);
        elements.matchingUsers.textContent = formatNumber(data.matching);
        elements.activeSubscriptions.textContent = data.surecart.loaded ? formatNumber(data.active_subscriptions) : '—';
        elements.surecartUpdated.textContent = surecartUpdatedLabel(data.surecart);
        elements.results.textContent = data.matching
            ? 'Showing ' + formatNumber(((data.page - 1) * data.per_page) + 1) + '–' + formatNumber(Math.min(data.page * data.per_page, data.matching)) + ' of ' + formatNumber(data.matching)
            : 'No matching users';
        elements.pageLabel.textContent = 'Page ' + data.page + ' of ' + data.total_pages;
        elements.prev.disabled = data.page <= 1;
        elements.next.disabled = data.page >= data.total_pages;

        if (data.surecart.message) {
            showNotice(data.surecart.message, 'warning');
        }

        updateExportLink();
    }

    function renderHead(acfFields) {
        const columns = [
            ['name', 'User'],
            ['email', 'Email'],
            ['role', 'Role'],
            ['subscription', 'Subscription'],
            ['plan', 'Plan'],
            ['renewal', 'Renews'],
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
            appendStatusCell(tableRow, row.subscription);
            appendTextCell(tableRow, row.plan || '—');
            appendTextCell(tableRow, row.renewal || '—');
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

    function appendStatusCell(row, status) {
        const cell = document.createElement('td');

        // Empty status means SureCart data was not loaded for this view.
        if (!status) {
            cell.textContent = '—';
            row.appendChild(cell);
            return;
        }

        const badge = document.createElement('span');
        const label = status === 'none' ? 'None' : status.replace(/_/g, ' ');

        badge.className = 'bwudb-status is-' + status.replace(/[^a-z0-9_-]/g, '');
        badge.textContent = label;
        cell.appendChild(badge);
        row.appendChild(cell);
    }

    function surecartUpdatedLabel(surecart) {
        if (surecart.loaded && surecart.updated) {
            return surecart.updated;
        }

        if (!surecart.available) {
            return 'Not installed';
        }

        return 'Not loaded';
    }

    function updateExportLink() {
        const params = new URLSearchParams({
            action: 'blueworx_export_user_database',
            nonce: config.exportNonce,
            search: elements.search.value.trim(),
            role: elements.role.value,
            subscription: elements.subscription.value,
            sort: state.sort,
            order: state.order,
            acf_fields_set: '1',
            per_page: String(state.perPage)
        });

        selectedAcfFields().forEach(function (field) {
            params.append('acf_fields[]', field);
        });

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
            loadUsers(false);
        }, 300);
    });

    [elements.role, elements.subscription, elements.perPage].forEach(function (element) {
        element.addEventListener('change', function () {
            state.page = 1;
            state.perPage = Number(elements.perPage.value);
            loadUsers(false);
        });
    });

    elements.columns.addEventListener('change', function () {
        state.page = 1;
        loadUsers(false);
    });

    elements.columnsToggle.addEventListener('click', function () {
        const willOpen = elements.columns.hidden;
        elements.columns.hidden = !willOpen;
        elements.columnsToggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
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
        loadUsers(false);
    });

    elements.prev.addEventListener('click', function () {
        if (state.page > 1) {
            state.page--;
            loadUsers(false);
        }
    });

    elements.next.addEventListener('click', function () {
        if (state.data && state.page < state.data.total_pages) {
            state.page++;
            loadUsers(false);
        }
    });

    elements.refresh.addEventListener('click', function () {
        loadUsers(true);
    });

    state.perPage = Number(elements.perPage.value);
    loadUsers(false);
}());
