import DataTable from 'datatables.net';
import '../css/data-tables.css';
import '../css/datatable-column-filter.css';
import { configureColumnFilters, initializeColumnFilters, resetColumnFilters } from './datatable-column-filter';

const app = document.getElementById('production-scan-report');

if (app) {
    const tableElement = document.getElementById('production-scan-report-table');
    const filterForm = document.getElementById('production-scan-report-filters');
    const resetButton = document.getElementById('report-reset-filters');
    const errorMessage = document.getElementById('report-filter-error');
    const startDate = document.getElementById('report-start-date');
    const endDate = document.getElementById('report-end-date');
    const widgets = [...app.querySelectorAll('[data-report-search-select]')];
    const scheduleWidget = widgets.find((widget) => widget.dataset.field === 'schedule_id');
    const toolbarWidgets = widgets.filter((widget) => widget !== scheduleWidget);
    const widgetStates = new Map(widgets.map((widget) => [widget, {
        values: [],
        labels: new Map(),
        draftValues: [],
        draftLabels: new Map(),
        visibleOptions: [],
        panel: null,
        searchInput: null,
        valuesContainer: null,
        message: null,
        selectAllButton: null,
        searchController: null,
        searchTimer: null,
    }]));
    const optionCache = new Map();
    const cacheDuration = 30_000;
    let activeWidget = null;

    function showError(message) {
        errorMessage.textContent = message;
        errorMessage.classList.remove('hidden');
    }

    function clearError() {
        errorMessage.textContent = '';
        errorMessage.classList.add('hidden');
    }

    function selectedFilters(exceptField = '') {
        return Object.fromEntries(
            toolbarWidgets
                .filter((widget) => widget.dataset.field !== exceptField)
                .map((widget) => [widget.dataset.field, widgetStates.get(widget).values])
                .filter(([, values]) => values.length > 0),
        );
    }

    function optionsUrl(widget, searchText) {
        const params = new URLSearchParams();
        const field = widget.dataset.field;
        params.set('field', field);
        params.set('option_search', searchText);
        params.set('start_date', startDate.value || '');
        params.set('end_date', endDate.value || '');

        if (field !== 'schedule_id' && widgetStates.get(scheduleWidget)?.values[0]) {
            params.set('schedule_id', widgetStates.get(scheduleWidget).values[0]);
        }

        if (field !== 'schedule_id') {
            Object.entries(selectedFilters(field)).forEach(([filter, values]) => {
                values.forEach((value) => params.append(`filters[${filter}][]`, value));
            });
        }

        return `${app.dataset.optionsUrl}?${params.toString()}`;
    }

    async function fetchOptions(widget, searchText = '') {
        const url = optionsUrl(widget, searchText);
        const cached = optionCache.get(url);
        if (cached && cached.expiresAt > Date.now()) {
            return cached.result;
        }

        const response = await fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!response.ok) {
            let message = `Pilihan ${widget.dataset.field} gagal dimuat (${response.status}).`;
            try {
                const body = await response.json();
                message = body.message || message;
            } catch {
                // Keep the HTTP error visible when the response is not JSON.
            }
            throw new Error(message);
        }

        const result = await response.json();
        if (!Array.isArray(result.options)) {
            throw new Error(`Respons pilihan ${widget.dataset.field} tidak valid.`);
        }
        if (optionCache.size > 100) {
            optionCache.clear();
        }
        optionCache.set(url, { result, expiresAt: Date.now() + cacheDuration });

        return result;
    }

    function updateSelectedLabel(widget) {
        const state = widgetStates.get(widget);
        const label = widget.querySelector('[data-report-select-label]');
        const allLabel = widget.querySelector('[data-report-select-all-label]').textContent.trim();
        const valueLabel = state.values.length === 0
            ? allLabel
            : state.values.length === 1
                ? state.labels.get(state.values[0]) || state.values[0]
                : `${state.values.length} dipilih`;
        label.textContent = valueLabel;
        label.classList.toggle('text-gray-500', state.values.length === 0);
        label.classList.toggle('dark:text-gray-400', state.values.length === 0);
    }

    function positionPanel(widget) {
        const state = widgetStates.get(widget);
        if (!state.panel) {
            return;
        }

        const anchor = widget.querySelector('[data-report-select-trigger]').getBoundingClientRect();
        const margin = 8;
        const panel = state.panel;
        const panelWidth = panel.getBoundingClientRect().width;
        const panelHeight = panel.getBoundingClientRect().height;
        let left = Math.min(anchor.left, window.innerWidth - panelWidth - margin);
        let top = anchor.bottom + 6;

        left = Math.max(margin, left);
        if (top + panelHeight > window.innerHeight - margin && anchor.top - panelHeight - 6 > margin) {
            top = anchor.top - panelHeight - 6;
        }
        top = Math.max(margin, Math.min(top, window.innerHeight - margin - panelHeight));
        panel.style.left = `${left}px`;
        panel.style.top = `${top}px`;
        panel.style.maxHeight = `${Math.max(0, window.innerHeight - margin * 2)}px`;
    }

    function closeWidget(widget, restoreFocus = false) {
        const state = widgetStates.get(widget);
        state.searchController?.abort();
        window.clearTimeout(state.searchTimer);
        state.panel?.remove();
        state.panel = null;
        state.searchInput = null;
        state.valuesContainer = null;
        state.message = null;
        state.selectAllButton = null;
        state.draftValues = [];
        state.draftLabels.clear();
        widget.querySelector('[data-report-select-trigger]').setAttribute('aria-expanded', 'false');
        if (activeWidget === widget) {
            activeWidget = null;
        }
        if (restoreFocus) {
            widget.querySelector('[data-report-select-trigger]').focus();
        }
    }

    function updateSelectAllButton(widget) {
        const state = widgetStates.get(widget);
        if (!state.selectAllButton) {
            return;
        }

        const visibleValues = state.visibleOptions.map(({ value }) => String(value));
        const allSelected = visibleValues.length > 0
            && visibleValues.every((value) => state.draftValues.includes(value));
        state.selectAllButton.textContent = allSelected ? 'Hapus pilihan tampil' : 'Pilih semua';
        state.selectAllButton.setAttribute('aria-pressed', allSelected ? 'true' : 'false');
    }

    function renderOptions(widget, options) {
        const state = widgetStates.get(widget);
        state.visibleOptions = options;
        const fragment = document.createDocumentFragment();
        options.forEach(({ value, label }) => {
            const option = document.createElement('label');
            option.className = 'datatable-filter-option';
            const input = document.createElement('input');
            input.type = widget.dataset.singleSelect === 'true' ? 'radio' : 'checkbox';
            input.name = widget.id;
            input.value = String(value);
            input.checked = state.draftValues.includes(input.value);
            input.addEventListener('change', () => {
                if (widget.dataset.singleSelect === 'true' && input.checked) {
                    state.draftValues = [input.value];
                    state.draftLabels = new Map([[input.value, String(label)]]);
                } else if (input.checked && !state.draftValues.includes(input.value)) {
                    state.draftValues.push(input.value);
                    state.draftLabels.set(input.value, String(label));
                } else if (!input.checked) {
                    state.draftValues = state.draftValues.filter((item) => item !== input.value);
                    state.draftLabels.delete(input.value);
                }
                updateSelectAllButton(widget);
            });

            const text = document.createElement('span');
            text.textContent = String(label);
            option.append(input, text);
            fragment.append(option);
        });
        state.valuesContainer.replaceChildren(fragment);
        updateSelectAllButton(widget);
    }

    async function refreshWidget(widget, searchText = '') {
        const state = widgetStates.get(widget);
        state.searchController?.abort();
        const controller = new AbortController();
        state.searchController = controller;
        state.message.textContent = 'Memuat pilihan...';
        state.message.className = 'datatable-filter-message';
        state.valuesContainer.replaceChildren();

        try {
            const result = await fetchOptions(widget, searchText);
            if (state.searchController !== controller || !state.panel) {
                return;
            }
            renderOptions(widget, result.options);
            state.message.textContent = result.options.length === 0
                ? 'Tidak ada nilai yang cocok.'
                : result.truncated
                    ? 'Hasil dibatasi. Persempit pencarian.'
                    : `${result.options.length} nilai tersedia.`;
            state.message.className = `datatable-filter-message${result.truncated ? ' is-warning' : ''}`;
            positionPanel(widget);
        } catch (error) {
            if (error.name === 'AbortError' || !state.panel) {
                return;
            }
            state.message.textContent = error.message || 'Pilihan gagal dimuat.';
            state.message.className = 'datatable-filter-message is-error';
            positionPanel(widget);
        } finally {
            if (state.searchController === controller) {
                state.searchController = null;
            }
        }
    }

    function createPanel(widget) {
        const state = widgetStates.get(widget);
        const trigger = widget.querySelector('[data-report-select-trigger]');
        const label = widget.dataset.filterTitle;
        state.draftValues = [...state.values];
        state.draftLabels = new Map(state.labels);

        const panel = document.createElement('div');
        panel.id = trigger.getAttribute('aria-controls');
        panel.className = 'datatable-column-filter-panel';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', `Filter ${label}`);

        const heading = document.createElement('div');
        heading.className = 'datatable-filter-heading';
        heading.textContent = `Filter ${label}`;

        const searchInput = document.createElement('input');
        searchInput.type = 'search';
        searchInput.className = 'datatable-filter-search';
        searchInput.placeholder = `Cari ${label.toLowerCase()}...`;
        searchInput.setAttribute('aria-label', `Cari ${label}`);

        const selectAllButton = document.createElement('button');
        selectAllButton.type = 'button';
        selectAllButton.className = 'datatable-filter-select-all';
        selectAllButton.textContent = 'Pilih semua';
        selectAllButton.hidden = widget.dataset.singleSelect === 'true';
        selectAllButton.addEventListener('click', () => {
            const visibleValues = state.visibleOptions.map(({ value }) => String(value));
            const allSelected = visibleValues.length > 0
                && visibleValues.every((value) => state.draftValues.includes(value));
            if (allSelected) {
                state.draftValues = state.draftValues.filter((value) => !visibleValues.includes(value));
                visibleValues.forEach((value) => state.draftLabels.delete(value));
            } else {
                state.visibleOptions.forEach(({ value, label: optionLabel }) => {
                    const stringValue = String(value);
                    if (!state.draftValues.includes(stringValue)) {
                        state.draftValues.push(stringValue);
                    }
                    state.draftLabels.set(stringValue, String(optionLabel));
                });
            }
            renderOptions(widget, state.visibleOptions);
        });

        const message = document.createElement('p');
        message.className = 'datatable-filter-message';
        message.setAttribute('role', 'status');
        const valuesContainer = document.createElement('div');
        valuesContainer.className = 'datatable-filter-values';

        const footer = document.createElement('div');
        footer.className = 'datatable-filter-footer';
        const resetButton = document.createElement('button');
        resetButton.type = 'button';
        resetButton.className = 'datatable-filter-secondary';
        resetButton.textContent = 'Reset';
        resetButton.addEventListener('click', () => {
            state.draftValues = [];
            state.draftLabels.clear();
            renderOptions(widget, state.visibleOptions);
        });
        const cancelButton = document.createElement('button');
        cancelButton.type = 'button';
        cancelButton.className = 'datatable-filter-secondary';
        cancelButton.textContent = 'Batal';
        cancelButton.addEventListener('click', () => closeWidget(widget, true));
        const applyButton = document.createElement('button');
        applyButton.type = 'button';
        applyButton.className = 'datatable-filter-apply';
        applyButton.textContent = 'Terapkan';
        applyButton.addEventListener('click', () => {
            state.values = [...new Set(state.draftValues)];
            state.labels = new Map(
                state.values.map((value) => [value, state.draftLabels.get(value) || value]),
            );
            updateSelectedLabel(widget);
            closeWidget(widget);
            if (widget === scheduleWidget) {
                void refreshToolbarOptions();
            } else {
                dataTable.ajax.reload();
                void refreshToolbarOptions();
            }
        });

        footer.append(resetButton, cancelButton, applyButton);
        panel.append(heading, searchInput, selectAllButton, message, valuesContainer, footer);
        document.body.append(panel);
        state.panel = panel;
        state.searchInput = searchInput;
        state.valuesContainer = valuesContainer;
        state.message = message;
        state.selectAllButton = selectAllButton;
        activeWidget = widget;
        trigger.setAttribute('aria-expanded', 'true');
        positionPanel(widget);
        searchInput.focus();
        void refreshWidget(widget);

        searchInput.addEventListener('input', () => {
            window.clearTimeout(state.searchTimer);
            state.searchTimer = window.setTimeout(() => {
                void refreshWidget(widget, searchInput.value.trim());
            }, 250);
        });
    }

    async function refreshToolbarOptions() {
        try {
            for (const widget of toolbarWidgets) {
                const state = widgetStates.get(widget);
                if (state.values.length === 0) {
                    continue;
                }
                const results = await Promise.all(state.values.map((value) => fetchOptions(widget, value)));
                const availableValues = new Set(results.flatMap((result) => (
                    result.options.map((option) => String(option.value))
                )));
                const remainingValues = state.values.filter((value) => availableValues.has(value));
                if (remainingValues.length !== state.values.length) {
                    state.values = remainingValues;
                    state.labels = new Map(
                        remainingValues.map((value) => [value, state.labels.get(value) || value]),
                    );
                    updateSelectedLabel(widget);
                }
            }
        } catch (error) {
            showError(error.message || 'Pilihan filter gagal dimuat.');
        }
    }

    async function refreshScheduleOptions() {
        if (!scheduleWidget) {
            return;
        }
        const state = widgetStates.get(scheduleWidget);
        try {
            if (state.values.length > 0) {
                const selectedValue = state.values[0];
                const result = await fetchOptions(scheduleWidget, selectedValue);
                if (!result.options.some((option) => String(option.value) === selectedValue)) {
                    state.values = [];
                    state.labels.clear();
                    updateSelectedLabel(scheduleWidget);
                }
            }
        } catch (error) {
            showError(error.message || 'Daftar schedule gagal dimuat.');
        }
    }

    const headers = [...tableElement.querySelectorAll('thead th')];
    const columns = headers.map((header) => {
        const key = header.dataset.datatableColumn;
        return {
            data: key,
            searchable: key !== 'row_number',
            orderable: key !== 'row_number',
            render: DataTable.render.text(),
        };
    });
    const timestampColumn = headers.findIndex((header) => header.dataset.datatableColumn === 'scanned_at');
    tableElement.classList.add('display');

    const tableOptions = {
        autoWidth: false,
        processing: true,
        serverSide: true,
        ajax: {
            url: app.dataset.dataUrl,
            data(request) {
                request.start_date = startDate.value || '';
                request.end_date = endDate.value || '';
                request.schedule_id = widgetStates.get(scheduleWidget)?.values[0] || '';
                request.filters = selectedFilters();
            },
            error(_xhr, _status, error) {
                showError(error || 'Data report gagal dimuat. Periksa filter atau coba kembali.');
            },
        },
        columns,
        order: timestampColumn >= 0 ? [[timestampColumn, 'desc']] : [],
        pageLength: 25,
        lengthMenu: [10, 25, 50, 100],
        layout: {
            topStart: 'pageLength',
            topEnd: 'search',
            bottomStart: 'info',
            bottomEnd: 'paging',
        },
        language: {
            emptyTable: 'Belum ada data scan untuk filter ini.',
            info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ data',
            infoEmpty: 'Menampilkan 0 sampai 0 dari 0 data',
            infoFiltered: '(disaring dari _MAX_ total data)',
            lengthMenu: 'Baris per halaman _MENU_',
            search: 'Cari:',
            zeroRecords: 'Data yang dicari tidak ditemukan.',
            processing: 'Memuat data...',
            paginate: {
                first: 'Pertama',
                last: 'Terakhir',
                next: 'Berikutnya',
                previous: 'Sebelumnya',
            },
        },
        initComplete() {
            initializeColumnFilters(tableElement, this.api());
        },
        drawCallback() {
            initializeColumnFilters(tableElement, this.api());
        },
    };

    configureColumnFilters(tableElement, tableOptions, {
        optionsParams() {
            const params = {
                start_date: startDate.value || '',
                end_date: endDate.value || '',
                schedule_id: widgetStates.get(scheduleWidget)?.values[0] || '',
            };
            Object.entries(selectedFilters()).forEach(([field, values]) => {
                params[`filters[${field}][]`] = values;
            });

            return params;
        },
    });

    const dataTable = new DataTable(tableElement, tableOptions);

    widgets.forEach((widget) => {
        widget.querySelector('[data-report-select-trigger]').addEventListener('click', () => {
            const opening = activeWidget !== widget;
            if (activeWidget) {
                closeWidget(activeWidget);
            }
            if (opening) {
                createPanel(widget);
            }
        });
    });

    document.addEventListener('pointerdown', (event) => {
        if (!activeWidget || !(event.target instanceof Node)) {
            return;
        }
        const state = widgetStates.get(activeWidget);
        if (!state.panel?.contains(event.target) && !activeWidget.contains(event.target)) {
            closeWidget(activeWidget);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && activeWidget) {
            event.preventDefault();
            closeWidget(activeWidget, true);
        }
    });
    document.addEventListener('scroll', () => {
        if (activeWidget) {
            positionPanel(activeWidget);
        }
    }, true);
    window.addEventListener('resize', () => {
        if (activeWidget) {
            positionPanel(activeWidget);
        }
    });

    startDate.addEventListener('change', async () => {
        optionCache.clear();
        await refreshScheduleOptions();
        await refreshToolbarOptions();
    });
    endDate.addEventListener('change', async () => {
        optionCache.clear();
        await refreshScheduleOptions();
        await refreshToolbarOptions();
    });

    filterForm.addEventListener('submit', (event) => {
        event.preventDefault();
        clearError();
        if (startDate.value && endDate.value && startDate.value > endDate.value) {
            showError('Tanggal awal tidak boleh melewati tanggal akhir.');
            return;
        }
        dataTable.ajax.reload();
        void refreshToolbarOptions();
    });

    resetButton.addEventListener('click', async () => {
        clearError();
        [startDate, endDate].forEach((input) => {
            if (input._flatpickr) {
                input._flatpickr.clear();
            } else {
                input.value = '';
            }
        });
        widgets.forEach((widget) => {
            const state = widgetStates.get(widget);
            state.values = [];
            state.labels.clear();
            updateSelectedLabel(widget);
            closeWidget(widget);
        });
        resetColumnFilters(tableElement, false);
        const searchInput = tableElement.closest('.dt-container')?.querySelector('.dt-search input');
        if (searchInput) {
            searchInput.value = '';
        }
        dataTable.search('');
        optionCache.clear();
        await refreshScheduleOptions();
        dataTable.ajax.reload();
    });
}
