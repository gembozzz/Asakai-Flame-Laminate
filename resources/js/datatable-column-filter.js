import '../css/datatable-column-filter.css';

const EMPTY_VALUE = '__empty__';
const tableStates = new WeakMap();

const escapeText = (value) => String(value ?? '');

const makeButton = (text, className) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = text;
    button.className = className;

    return button;
};

const columnTitle = (header) => header.querySelector('p')?.textContent.trim() || 'kolom';

const updateFilterButton = (button, title, selectedCount) => {
    button.setAttribute('aria-label', `Filter kolom ${title}`);
    button.setAttribute('aria-expanded', 'false');
    button.classList.toggle('is-active', selectedCount > 0);
    const count = button.querySelector('[data-filter-count]');
    count.textContent = selectedCount ? String(selectedCount) : '';
    count.classList.toggle('hidden', selectedCount === 0);
};

const activeFilterCount = (state) => [...state.filters.values()]
    .filter((values) => values.length > 0)
    .length;

const updateResetAllButton = (state) => {
    state.resetAllButton.hidden = activeFilterCount(state) === 0;
};

const filterParams = (state, exceptColumn = null) => {
    const params = new URLSearchParams();
    for (const [column, values] of state.filters) {
        if (column === exceptColumn || values.length === 0) {
            continue;
        }
        values.forEach((value) => params.append(`filters[${column}][]`, value));
    }

    return params;
};

const normalizeText = (value) => String(value ?? '').replace(/\s+/g, ' ').trim();

const matchesSelectedValues = (value, selectedValues) => selectedValues.some((selected) => (
    selected === EMPTY_VALUE ? value === '' : value === selected
));

const getClientOptions = (state, columnIndex, column) => {
    const filterValues = [...state.filters.entries()]
        .filter(([filterColumn, values]) => filterColumn !== column && values.length > 0);
    const globalTerms = normalizeText(state.dataTable.search())
        .toLocaleLowerCase()
        .split(/\s+/)
        .filter(Boolean);
    const values = new Set();
    const nodes = state.dataTable.rows().nodes().toArray();

    nodes.forEach((row) => {
        const rowValues = [...row.cells].map((cell) => normalizeText(cell.textContent));
        if (filterValues.some(([filterColumn, selected]) => {
            const header = state.headers.find((item) => item.column === filterColumn);
            return !header || !matchesSelectedValues(rowValues[header.index] || '', selected);
        })) {
            return;
        }

        const searchableValues = rowValues.filter((_, index) => {
            const header = state.headers.find((item) => item.index === index);
            return header && !header.excludeFromSearch;
        }).join(' ').toLocaleLowerCase();
        if (!globalTerms.every((term) => searchableValues.includes(term))) {
            return;
        }

        const value = rowValues[columnIndex] || '';
        if (value.toLocaleLowerCase().includes(state.searchInput.value.trim().toLocaleLowerCase())) {
            values.add(value === '' ? EMPTY_VALUE : value);
        }
    });

    const sortedValues = [...values];
    sortedValues.sort((left, right) => {
        if (left === EMPTY_VALUE) return -1;
        if (right === EMPTY_VALUE) return 1;
        const leftNumber = Number(left);
        const rightNumber = Number(right);
        if (left !== '' && right !== '' && Number.isFinite(leftNumber) && Number.isFinite(rightNumber)) {
            return leftNumber - rightNumber;
        }
        return left.localeCompare(right, undefined, { numeric: true, sensitivity: 'base' });
    });

    return {
        values: sortedValues.map((value) => ({
            value,
            label: value === EMPTY_VALUE ? '(Kosong)' : value,
        })),
        truncated: false,
    };
};

const positionPanel = (state) => {
    if (!state.panel || !state.activeButton) {
        return;
    }

    const anchor = state.activeButton.getBoundingClientRect();
    const panel = state.panel;
    const margin = 8;
    const panelWidth = panel.getBoundingClientRect().width;
    let left = anchor.left;
    let top = anchor.bottom + 6;

    if (left + panelWidth > window.innerWidth - margin) {
        left = window.innerWidth - panelWidth - margin;
    }
    if (left < margin) {
        left = margin;
    }

    panel.style.maxHeight = `${Math.max(0, window.innerHeight - top - margin)}px`;
    panel.style.left = `${left}px`;
    panel.style.top = `${top}px`;
};

const closePanel = (state, restoreFocus = false) => {
    state.searchController?.abort();
    window.clearTimeout(state.searchTimer);
    state.panel?.remove();
    state.panel = null;
    state.activeColumn = null;
    if (state.activeButton) {
        state.activeButton.setAttribute('aria-expanded', 'false');
    }
    const button = state.activeButton;
    state.activeButton = null;
    state.draftValues = [];

    if (restoreFocus) {
        button?.focus();
    }
};

const fetchOptions = async (state) => {
    if (!state.panel || !state.activeColumn) {
        return;
    }

    state.searchController?.abort();
    const controller = new AbortController();
    state.searchController = controller;
    const search = state.searchInput.value.trim();
    if (!state.serverSide) {
        const header = state.headers.find((item) => item.column === state.activeColumn);
        if (!header) {
            state.message.textContent = 'Kolom filter tidak tersedia.';
            state.message.className = 'datatable-filter-message is-error';
            return;
        }
        const result = getClientOptions(state, header.index, state.activeColumn);
        state.visibleOptions = result.values;
        renderOptions(state);
        state.message.textContent = state.visibleOptions.length
            ? `${state.visibleOptions.length} nilai tersedia.`
            : 'Tidak ada nilai yang cocok.';
        state.message.className = 'datatable-filter-message';
        positionPanel(state);
        return;
    }

    const params = filterParams(state, state.activeColumn);
    params.set('column', state.activeColumn);
    params.set('option_search', search);
    params.set('global_search', state.dataTable.search());

    state.message.textContent = 'Memuat pilihan...';
    state.message.className = 'datatable-filter-message';
    state.valuesContainer.replaceChildren();
    positionPanel(state);

    try {
        const response = await fetch(`${state.optionsUrl}?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        });
        const result = await response.json();
        if (!response.ok) {
            const validationMessage = Object.values(result.errors || {}).flat()[0];
            throw new Error(validationMessage || result.message || 'Pilihan filter gagal dimuat.');
        }
        if (state.searchController !== controller || !state.panel) {
            return;
        }

        state.visibleOptions = result.values || [];
        renderOptions(state);
        if (result.truncated) {
            state.message.textContent = 'Menampilkan 500 nilai pertama. Persempit dengan pencarian.';
            state.message.className = 'datatable-filter-message is-warning';
        } else if (state.visibleOptions.length === 0) {
            state.message.textContent = 'Tidak ada nilai yang cocok.';
            state.message.className = 'datatable-filter-message';
        } else {
            state.message.textContent = `${state.visibleOptions.length} nilai tersedia.`;
            state.message.className = 'datatable-filter-message';
        }
        positionPanel(state);
    } catch (error) {
        if (error.name === 'AbortError' || !state.panel) {
            return;
        }
        state.message.textContent = error.message || 'Pilihan filter gagal dimuat.';
        state.message.className = 'datatable-filter-message is-error';
        positionPanel(state);
    } finally {
        if (state.searchController === controller) {
            state.searchController = null;
        }
    }
};

const renderOptions = (state) => {
    const fragment = document.createDocumentFragment();
    state.visibleOptions.forEach(({ value, label }) => {
        const option = document.createElement('label');
        option.className = 'datatable-filter-option';
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.value = escapeText(value);
        checkbox.checked = state.draftValues.includes(checkbox.value);
        checkbox.addEventListener('change', () => {
            if (checkbox.checked && !state.draftValues.includes(checkbox.value)) {
                state.draftValues.push(checkbox.value);
            } else if (!checkbox.checked) {
                state.draftValues = state.draftValues.filter((item) => item !== checkbox.value);
            }
            updateSelectAllButton(state);
        });
        const text = document.createElement('span');
        text.textContent = escapeText(label);
        option.append(checkbox, text);
        fragment.append(option);
    });
    state.valuesContainer.replaceChildren(fragment);
    updateSelectAllButton(state);
};

const updateSelectAllButton = (state) => {
    const currentValues = state.visibleOptions.map(({ value }) => String(value));
    const allSelected = currentValues.length > 0
        && currentValues.every((value) => state.draftValues.includes(value));
    state.selectAllButton.textContent = allSelected ? 'Hapus pilihan tampil' : 'Pilih semua';
    state.selectAllButton.setAttribute('aria-pressed', allSelected ? 'true' : 'false');
};

const createPanel = (state, column, button) => {
    const title = columnTitle(button.closest('th'));
    state.activeColumn = column;
    state.activeButton = button;
    state.draftValues = [...(state.filters.get(column) || [])];

    const panel = document.createElement('div');
    panel.className = 'datatable-column-filter-panel';
    panel.setAttribute('role', 'group');
    panel.setAttribute('aria-label', `Filter kolom ${title}`);
    const heading = document.createElement('div');
    heading.className = 'datatable-filter-heading';
    heading.textContent = `Filter ${title}`;

    const searchInput = document.createElement('input');
    searchInput.type = 'search';
    searchInput.className = 'datatable-filter-search';
    searchInput.placeholder = `Cari ${title.toLowerCase()}...`;
    searchInput.setAttribute('aria-label', `Cari nilai ${title}`);

    const selectAllButton = makeButton('Pilih semua', 'datatable-filter-select-all');
    selectAllButton.addEventListener('click', () => {
        const currentValues = state.visibleOptions.map(({ value }) => String(value));
        const allSelected = currentValues.length > 0
            && currentValues.every((value) => state.draftValues.includes(value));
        state.draftValues = allSelected
            ? state.draftValues.filter((value) => !currentValues.includes(value))
            : [...new Set([...state.draftValues, ...currentValues])];
        renderOptions(state);
    });

    const message = document.createElement('p');
    message.className = 'datatable-filter-message';
    message.setAttribute('role', 'status');
    const valuesContainer = document.createElement('div');
    valuesContainer.className = 'datatable-filter-values';

    const footer = document.createElement('div');
    footer.className = 'datatable-filter-footer';
    const resetButton = makeButton('Reset', 'datatable-filter-secondary');
    const cancelButton = makeButton('Batal', 'datatable-filter-secondary');
    const applyButton = makeButton('Terapkan', 'datatable-filter-apply');
    resetButton.addEventListener('click', () => {
        state.filters.delete(column);
        updateAllFilterButtons(state);
        closePanel(state);
        reloadTable(state);
    });
    cancelButton.addEventListener('click', () => closePanel(state));
    applyButton.addEventListener('click', () => {
        if (state.draftValues.length > 0) {
            state.filters.set(column, [...new Set(state.draftValues)]);
        } else {
            state.filters.delete(column);
        }
        updateAllFilterButtons(state);
        closePanel(state);
        reloadTable(state);
    });
    footer.append(resetButton, cancelButton, applyButton);
    panel.append(heading, searchInput, selectAllButton, message, valuesContainer, footer);
    document.body.append(panel);

    state.panel = panel;
    state.searchInput = searchInput;
    state.selectAllButton = selectAllButton;
    state.message = message;
    state.valuesContainer = valuesContainer;
    button.setAttribute('aria-expanded', 'true');
    positionPanel(state);
    searchInput.focus();
    fetchOptions(state);

    searchInput.addEventListener('input', () => {
        window.clearTimeout(state.searchTimer);
        state.searchTimer = window.setTimeout(() => fetchOptions(state), 250);
    });
};

const updateAllFilterButtons = (state) => {
    state.headers.forEach(({ column, title, button }) => {
        updateFilterButton(button, title, state.filters.get(column)?.length || 0);
    });
    updateResetAllButton(state);
};

const clientFilterExpression = (values) => {
    const patterns = values.map((value) => (
        value === EMPTY_VALUE ? '^\\s*$' : `^${value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}$`
    ));

    return patterns.length ? `(?:${patterns.join('|')})` : '';
};

const reloadTable = (state) => {
    if (state.serverSide) {
        state.dataTable.ajax.reload(null, true);
        return;
    }

    state.headers.forEach(({ column, index }) => {
        const values = state.filters.get(column) || [];
        state.dataTable.column(index).search(clientFilterExpression(values), true, false);
    });
    state.dataTable.draw();
};

const attachFilterUi = (table, dataTable) => {
    const state = tableStates.get(table);
    if (!state) {
        return;
    }

    state.dataTable = dataTable;
    if (!state.resetAllButton) {
        state.resetAllButton = makeButton('Reset semua filter', 'datatable-filter-reset-all');
        state.resetAllButton.hidden = true;
        state.resetAllButton.addEventListener('click', () => {
            state.filters.clear();
            updateAllFilterButtons(state);
            reloadTable(state);
        });
    }

    const container = dataTable.table().container();
    const controls = container.querySelector('.dt-layout-row:first-child .dt-layout-end');
    if (controls && !state.resetAllButton.isConnected) {
        const search = controls.querySelector('.dt-search');
        controls.insertBefore(state.resetAllButton, search || null);
    }

    state.headers = [];
    const scrollHeaders = container.querySelectorAll('.dt-scroll-head thead th[data-filterable]');
    const headers = scrollHeaders.length > 0
        ? scrollHeaders
        : container.querySelectorAll('thead th[data-filterable]');
    headers.forEach((header) => {
        const index = Number(header.dataset.dtColumn ?? Array.from(header.parentElement?.children || []).indexOf(header));
        const column = header.dataset.datatableColumn || String(index);
        const title = columnTitle(header);
        const headerControls = header.querySelector('.dt-column-header');
        const sortIndicator = headerControls?.querySelector('.dt-column-order');
        let button = header.querySelector('.datatable-column-filter-button');
        if (!button) {
            button = document.createElement('button');
            button.type = 'button';
            button.className = 'datatable-column-filter-button';
            button.setAttribute('aria-haspopup', 'true');
            button.setAttribute('aria-expanded', 'false');
            button.innerHTML = '<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 4h14l-5.5 6.3v4.2l-3 1.5v-5.7L3 4Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg><span data-filter-count class="hidden"></span>';
            button.addEventListener('click', (event) => {
                event.preventDefault();
                event.stopPropagation();
                if (state.activeButton === button) {
                    closePanel(state);
                    return;
                }
                closePanel(state);
                createPanel(state, column, button);
            });
        }

        header.querySelector('p')?.classList.add('inline');
        header.classList.add('datatable-filterable-header');
        if (headerControls) {
            headerControls.insertBefore(button, sortIndicator || null);
        } else {
            header.append(button);
        }
        const label = title.toLocaleLowerCase();
        state.headers.push({
            column,
            title,
            button,
            index,
            excludeFromSearch: /^(no\.?|action|aksi)$/.test(label),
        });
    });
    updateAllFilterButtons(state);

    if (state.uiListenersAttached) {
        return;
    }
    state.uiListenersAttached = true;
    document.addEventListener('pointerdown', (event) => {
        if (!state.panel || !(event.target instanceof Node)) {
            return;
        }
        if (!state.panel.contains(event.target) && !state.activeButton?.contains(event.target)) {
            closePanel(state);
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && state.panel) {
            event.preventDefault();
            closePanel(state, true);
        }
    });
    document.addEventListener('scroll', () => positionPanel(state), true);
    window.addEventListener('resize', () => positionPanel(state));
};

export const configureColumnFilters = (table, options) => {
    if (!(table instanceof HTMLTableElement) || !table.hasAttribute('data-datatable-filterable')) {
        return;
    }

    const state = {
        filters: new Map(),
        headers: [],
        optionsUrl: table.dataset.datatableFilterOptions,
        serverSide: Boolean(table.dataset.datatableAjax),
        dataTable: null,
        panel: null,
        activeButton: null,
        activeColumn: null,
        draftValues: [],
        visibleOptions: [],
        searchController: null,
        searchTimer: null,
    };
    tableStates.set(table, state);
    if (state.serverSide) {
        options.ajax = {
            url: table.dataset.datatableAjax,
            data(request) {
                request.filters = Object.fromEntries(state.filters);
            },
        };
    }
};

export const initializeColumnFilters = (table, dataTable) => {
    if (!(table instanceof HTMLTableElement) || !table.hasAttribute('data-datatable-filterable')) {
        return;
    }
    attachFilterUi(table, dataTable);
};
