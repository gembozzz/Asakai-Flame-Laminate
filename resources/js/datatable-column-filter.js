import '../css/datatable-column-filter.css';

const EMPTY_VALUE = '__empty__';
const tableStates = new WeakMap();

const escapeText = (value) => String(value ?? '');
const textFromRenderedValue = (value) => {
    const container = document.createElement('div');
    container.innerHTML = String(value ?? '');

    return normalizeText(container.textContent);
};

const makeButton = (text, className) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = text;
    button.className = className;

    return button;
};

const columnTitle = (header) => {
    const title = header.querySelector('p')?.textContent.trim();
    if (title) {
        return title;
    }

    const clone = header.cloneNode(true);
    clone.querySelectorAll('.datatable-column-filter-button, .dt-column-order').forEach((element) => {
        element.remove();
    });

    return normalizeText(clone.textContent) || 'kolom';
};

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
    state.chipsContainer.hidden = activeFilterCount(state) === 0;
};

const filterParams = (state, exceptColumn = null) => {
    const params = new URLSearchParams();
    for (const [column, values] of state.filters) {
        if (column === exceptColumn || values.length === 0) {
            continue;
        }
        values.forEach((value) => params.append(`${state.filterParam}[${column}][]`, value));
    }

    return params;
};

const normalizeText = (value) => String(value ?? '').replace(/\s+/g, ' ').trim();

const normalizeFilterValue = (value) => {
    const normalized = normalizeText(value).toLocaleLowerCase();
    const compact = normalized.replace(/\s/g, '');
    if (!/^[+-]?(?:\d[\d.,]*|[.,]\d+)$/.test(compact)) {
        return normalized;
    }

    const lastComma = compact.lastIndexOf(',');
    const lastPeriod = compact.lastIndexOf('.');
    let numeric = compact;
    if (lastComma >= 0 && lastPeriod >= 0) {
        const decimalSeparator = lastComma > lastPeriod ? ',' : '.';
        const groupingSeparator = decimalSeparator === ',' ? '.' : ',';
        numeric = compact.split(groupingSeparator).join('');
        numeric = numeric.replace(decimalSeparator, '.');
    } else if (lastComma >= 0) {
        numeric = /,\d{3}$/.test(compact)
            ? compact.replaceAll(',', '')
            : compact.replace(',', '.');
    } else if (lastPeriod >= 0 && /\.\d{3}$/.test(compact)) {
        numeric = compact.replaceAll('.', '');
    }

    const parsed = Number(numeric);
    return Number.isFinite(parsed) ? String(parsed) : normalized;
};

const getClientCellValue = (state, rowIndex, columnIndex, type = 'filter') => (
    state.dataTable.cell(rowIndex, columnIndex).render(type)
);

const matchesSelectedValues = (value, selectedValues) => selectedValues.some((selected) => (
    selected === EMPTY_VALUE
        ? normalizeText(value) === ''
        : normalizeFilterValue(value) === normalizeFilterValue(selected)
));

const getClientOptions = (state, columnIndex, column) => {
    const filterValues = [...state.filters.entries()]
        .filter(([filterColumn, values]) => filterColumn !== column && values.length > 0);
    const globalTerms = normalizeText(state.dataTable.search())
        .toLocaleLowerCase()
        .split(/\s+/)
        .filter(Boolean);
    const values = new Map();
    const rowIndexes = state.dataTable.rows({ search: 'none' }).indexes().toArray();

    rowIndexes.forEach((rowIndex) => {
        if (filterValues.some(([filterColumn, selected]) => {
            const header = state.headers.find((item) => item.column === filterColumn);
            return !header || !matchesSelectedValues(
                textFromRenderedValue(getClientCellValue(state, rowIndex, header.index)),
                selected,
            );
        })) {
            return;
        }

        const searchableValues = state.searchColumns
            .map(({ index }) => textFromRenderedValue(getClientCellValue(state, rowIndex, index)))
            .join(' ')
            .toLocaleLowerCase();
        if (!globalTerms.every((term) => searchableValues.includes(term))) {
            return;
        }

        const header = state.headers.find((item) => item.column === column);
        const rawValue = header
            ? textFromRenderedValue(getClientCellValue(state, rowIndex, columnIndex))
            : '';
        const label = header
            ? textFromRenderedValue(getClientCellValue(state, rowIndex, columnIndex, 'display'))
            : '';
        if (label.toLocaleLowerCase().includes(state.searchInput.value.trim().toLocaleLowerCase())) {
            const value = normalizeText(rawValue) === '' ? EMPTY_VALUE : String(rawValue);
            values.set(value === EMPTY_VALUE ? value : normalizeFilterValue(value), {
                value,
                label: value === EMPTY_VALUE ? '(Kosong)' : label,
            });
        }
    });

    const sortedValues = [...values.values()];
    sortedValues.sort((left, right) => {
        if (left.value === EMPTY_VALUE) return -1;
        if (right.value === EMPTY_VALUE) return 1;
        const leftNumber = Number(normalizeFilterValue(left.value));
        const rightNumber = Number(normalizeFilterValue(right.value));
        if (Number.isFinite(leftNumber) && Number.isFinite(rightNumber)) {
            return leftNumber - rightNumber;
        }
        return left.label.localeCompare(right.label, undefined, { numeric: true, sensitivity: 'base' });
    });

    return {
        values: sortedValues,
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
    Object.entries(state.optionsParams?.() || {}).forEach(([key, value]) => {
        if (Array.isArray(value)) {
            value.forEach((item) => params.append(key, String(item)));
        } else {
            params.set(key, String(value ?? ''));
        }
    });

    state.message.textContent = 'Memuat pilihan...';
    state.message.className = 'datatable-filter-message';
    state.valuesContainer.replaceChildren();
    positionPanel(state);

    try {
        const optionsUrl = new URL(state.optionsUrl, window.location.origin);
        params.forEach((value, key) => optionsUrl.searchParams.append(key, value));
        const response = await fetch(optionsUrl, {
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
            state.message.textContent = 'Hasil dibatasi. Persempit dengan pencarian.';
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
    const singleSelect = state.headers.find(({ column }) => column === state.activeColumn)?.singleSelect;
    state.visibleOptions.forEach(({ value, label }) => {
        const option = document.createElement('label');
        option.className = 'datatable-filter-option';
        const input = document.createElement('input');
        input.type = singleSelect ? 'radio' : 'checkbox';
        if (singleSelect) {
            input.name = `${state.table.id || 'datatable'}-${state.activeColumn}`;
        }
        input.value = escapeText(value);
        input.checked = state.draftValues.includes(input.value);
        input.addEventListener('change', () => {
            if (singleSelect && input.checked) {
                state.draftValues = [input.value];
            } else if (input.checked && !state.draftValues.includes(input.value)) {
                state.draftValues.push(input.value);
            } else if (!input.checked) {
                state.draftValues = state.draftValues.filter((item) => item !== input.value);
            }
            updateSelectAllButton(state);
        });
        const text = document.createElement('span');
        text.textContent = escapeText(label);
        option.append(input, text);
        fragment.append(option);
    });
    state.valuesContainer.replaceChildren(fragment);
    updateSelectAllButton(state);
};

const updateSelectAllButton = (state) => {
    if (state.selectAllButton.hidden) {
        return;
    }

    const currentValues = state.visibleOptions.map(({ value }) => String(value));
    const allSelected = currentValues.length > 0
        && currentValues.every((value) => state.draftValues.includes(value));
    state.selectAllButton.textContent = allSelected ? 'Hapus pilihan tampil' : 'Pilih semua';
    state.selectAllButton.setAttribute('aria-pressed', allSelected ? 'true' : 'false');
};

const createPanel = (state, column, button) => {
    const title = state.headers.find((header) => header.column === column)?.title
        || columnTitle(button.closest('th'));
    state.activeColumn = column;
    state.activeButton = button;
    state.draftValues = [...(state.filters.get(column) || [])];

    const panel = document.createElement('div');
    panel.className = 'datatable-column-filter-panel';
    panel.setAttribute('role', 'group');
    panel.setAttribute('aria-label', `Filter kolom ${title}`);
    const singleSelect = state.headers.find(({ column: headerColumn }) => headerColumn === column)?.singleSelect;
    const heading = document.createElement('div');
    heading.className = 'datatable-filter-heading';
    heading.textContent = `Filter ${title}`;

    const searchInput = document.createElement('input');
    searchInput.type = 'search';
    searchInput.className = 'datatable-filter-search';
    searchInput.placeholder = `Cari ${title.toLowerCase()}...`;
    searchInput.setAttribute('aria-label', `Cari nilai ${title}`);
    const selectAllButton = makeButton('Pilih semua', 'datatable-filter-select-all');
    selectAllButton.hidden = singleSelect;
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
    const panelHost = state.table.closest('[role="dialog"]') || document.body;
    panelHost.append(panel);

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
    const chips = [...state.filters.entries()]
        .filter(([, values]) => values.length > 0)
        .map(([column, values]) => {
            const header = state.headers.find((item) => item.column === column);
            if (!header) {
                return null;
            }

            const chip = makeButton(`${header.title}: ${values.length} dipilih x`, 'datatable-filter-chip');
            chip.title = values.map((value) => value === EMPTY_VALUE ? '(Kosong)' : value).join(', ');
            chip.setAttribute('aria-label', `Hapus filter ${header.title}`);
            chip.addEventListener('click', () => {
                state.filters.delete(column);
                updateAllFilterButtons(state);
                reloadTable(state);
            });

            return chip;
        })
        .filter(Boolean);
    state.chipsContainer.replaceChildren(...chips);
};

const dispatchFilterState = (state) => {
    document.dispatchEvent(new CustomEvent('datatable:column-filters-changed', {
        detail: {
            table: state.table,
            filters: Object.fromEntries(state.filters),
            globalSearch: state.dataTable.search(),
        },
    }));
};

const reloadTable = (state) => {
    if (state.serverSide) {
        state.dataTable.ajax.reload(null, true);
    } else {
        state.headers.forEach((header) => {
            const selectedValues = state.filters.get(header.column) || [];
            const column = state.dataTable.column(header.index);
            if (selectedValues.length === 0) {
                column.search('');
                return;
            }

            column.search((_searchData, _rowData, rowIndex, columnIndex) => (
                matchesSelectedValues(
                    textFromRenderedValue(getClientCellValue(state, rowIndex, columnIndex)),
                    selectedValues,
                )
            ));
        });
        state.dataTable.page(0).draw();
    }

    dispatchFilterState(state);
};

const attachFilterUi = (table, dataTable) => {
    const state = tableStates.get(table);
    if (!state) {
        return;
    }

    state.dataTable = dataTable;
    if (!state.searchListenerAttached) {
        dataTable.on('search', () => dispatchFilterState(state));
        state.searchListenerAttached = true;
    }
    if (!state.resetAllButton) {
        state.resetAllButton = makeButton('Reset semua filter', 'datatable-filter-reset-all');
        state.resetAllButton.hidden = true;
        state.chipsContainer = document.createElement('div');
        state.chipsContainer.className = 'datatable-filter-chips';
        state.chipsContainer.hidden = true;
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
        controls.insertBefore(state.chipsContainer, search || null);
    }
    state.headers = [];
    state.searchColumns = Array.from(table.tHead?.rows[0]?.cells || [])
        .map((header, index) => ({
            index,
            title: columnTitle(header),
        }))
        .filter(({ title }) => !/^(no\.?|action|aksi)$/i.test(title));
    const scrollHeaders = container.querySelectorAll('.dt-scroll-head thead th[data-filterable]');
    const headers = scrollHeaders.length > 0
        ? scrollHeaders
        : container.querySelectorAll('thead th[data-filterable]');
    headers.forEach((header) => {
        const headerIndex = Number(
            header.dataset.dtColumn ?? Array.from(header.parentElement?.children || []).indexOf(header),
        );
        const index = dataTable.column(headerIndex).index();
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
            singleSelect: header.hasAttribute('data-filter-single-select'),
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

export const configureColumnFilters = (table, options, filterOptions = {}) => {
    if (!(table instanceof HTMLTableElement) || !table.hasAttribute('data-datatable-filterable')) {
        return;
    }

    const preserveOrdering = table.hasAttribute('data-datatable-allow-order');
    if (!preserveOrdering) {
        table.querySelectorAll('thead th').forEach((header) => {
            header.dataset.dtOrder = 'disable';
        });
    }

    const state = {
        table,
        filters: new Map(),
        headers: [],
        optionsUrl: table.dataset.datatableFilterOptions,
        filterParam: table.dataset.datatableFilterParam || 'filters',
        optionsParams: filterOptions.optionsParams,
        serverSide: Boolean(table.dataset.datatableAjax),
        dataTable: null,
        panel: null,
        activeButton: null,
        activeColumn: null,
        draftValues: [],
        visibleOptions: [],
        searchController: null,
        searchTimer: null,
        searchListenerAttached: false,
        searchColumns: [],
        chipsContainer: null,
    };
    tableStates.set(table, state);
    if (!preserveOrdering) {
        options.ordering = false;
    }
    if (state.serverSide) {
        const ajaxOptions = typeof options.ajax === 'object' ? options.ajax : {};
        const existingData = ajaxOptions.data;
        options.ajax = {
            ...ajaxOptions,
            url: table.dataset.datatableAjax,
            data(request) {
                if (typeof existingData === 'function') {
                    existingData(request);
                } else if (existingData && typeof existingData === 'object') {
                    Object.assign(request, existingData);
                }
                request[state.filterParam] = Object.fromEntries(state.filters);
            },
        };
    }
};

export const resetColumnFilters = (table, shouldReload = true) => {
    const state = tableStates.get(table);
    if (!state) {
        return;
    }

    state.filters.clear();
    if (state.panel) {
        closePanel(state);
    }
    if (!state.dataTable) {
        return;
    }
    updateAllFilterButtons(state);
    if (shouldReload) {
        reloadTable(state);
    }
};

export const initializeColumnFilters = (table, dataTable) => {
    if (!(table instanceof HTMLTableElement) || !table.hasAttribute('data-datatable-filterable')) {
        return;
    }
    attachFilterUi(table, dataTable);
};
