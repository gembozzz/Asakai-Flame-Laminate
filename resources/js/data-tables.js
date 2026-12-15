import DataTable from 'datatables.net';
import '../css/data-tables.css';
import { configureColumnFilters, initializeColumnFilters } from './datatable-column-filter';

const scrollDataTables = new Set();
let scrollAdjustTimer;

const actionColumnLabels = new Set(['action', 'actions', 'aksi']);

const applyActionColumnSizing = (table) => {
    const headers = Array.from(table.tHead?.rows[0]?.cells ?? []);
    const actionColumn = headers.findIndex((header) => actionColumnLabels.has(
        header.textContent?.trim().toLowerCase(),
    ));

    if (actionColumn < 0) {
        return -1;
    }

    headers[actionColumn].classList.add('table-action-column');
    Array.from(table.tBodies).forEach((body) => {
        Array.from(body.rows).forEach((row) => {
            row.cells[actionColumn]?.classList.add('table-action-column');
        });
    });

    return actionColumn;
};

window.addEventListener('resize', () => {
    window.clearTimeout(scrollAdjustTimer);
    scrollAdjustTimer = window.setTimeout(() => {
        scrollDataTables.forEach((dataTable) => {
            if (dataTable.table().node().isConnected) {
                dataTable.columns.adjust().draw(false);
            } else {
                scrollDataTables.delete(dataTable);
            }
        });
    }, 100);
});

window.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)) {
        return;
    }

    const trigger = event.target.closest('[data-datatable-edit-event]');

    if (!(trigger instanceof HTMLElement)) {
        return;
    }

    const eventName = trigger.dataset.datatableEditEvent;
    const payload = trigger.dataset.datatableEditPayload;

    if (!eventName || !payload) {
        return;
    }

    window.dispatchEvent(new CustomEvent(eventName, {
        detail: JSON.parse(payload),
    }));
}, true);

const initializeDataTables = () => {
    document.querySelectorAll('table:not([data-datatable])').forEach(applyActionColumnSizing);

    document.querySelectorAll('table[data-datatable]').forEach((table) => {
        table.querySelectorAll('tbody tr[data-datatable-empty-state]').forEach((row) => row.remove());
        table.classList.add('display');

        const headers = Array.from(table.tHead?.rows[0]?.cells ?? []);
        const numberColumn = headers.findIndex((header) => {
            const label = header.textContent?.trim().toLowerCase();

            return label === 'no' || label === 'no.';
        });
        const actionColumn = applyActionColumnSizing(table);
        const nonInteractiveColumns = [numberColumn, actionColumn]
            .filter((column) => column >= 0)
            .map((column) => ({
                targets: column,
                orderable: false,
                searchable: false,
            }));
        const disabledOrderingColumns = table.hasAttribute('data-datatable-no-order')
            ? [{ targets: '_all', orderable: false }]
            : [];
        const stickyRightColumns = headers
            .map((header, column) => ({ header, column }))
            .filter(({ header }) => header.classList.contains('sticky') && header.classList.contains('right-0'))
            .map(({ column }) => ({
                targets: column,
                createdCell(cell) {
                    cell.classList.add('sticky', 'right-0', 'z-10', 'bg-white', 'dark:bg-gray-900');
                },
            }));
        const stickyLeftColumns = headers
            .map((header, column) => ({ header, column }))
            .filter(({ header }) => header.classList.contains('sticky') && header.classList.contains('left-0'))
            .map(({ column }) => ({
                targets: column,
                createdCell(cell) {
                    cell.classList.add('sticky', 'left-0', 'z-10', 'bg-white', 'dark:bg-gray-900');
                },
            }));
        const hiddenColumns = headers
            .map((header, column) => ({ header, column }))
            .filter(({ header }) => header.hasAttribute('data-datatable-hidden-column'))
            .map(({ column }) => ({
                targets: column,
                visible: false,
            }));
        const actionColumnSizing = actionColumn < 0 ? [] : [{
            targets: actionColumn,
            width: '1%',
            createdCell(cell) {
                cell.classList.add('table-action-column');
            },
        }];
        const ajaxUrl = table.dataset.datatableAjax;
        const serverSide = Boolean(ajaxUrl);
        const configuredPageLength = table.dataset.datatablePageLength;
        const rowCount = table.tBodies[0]?.rows.length ?? 0;
        const pageLength = configuredPageLength === 'auto'
            ? (rowCount > 25 ? 50 : rowCount > 10 ? 25 : 10)
            : Number(configuredPageLength) || 10;
        const topEndSelector = table.dataset.datatableTopEnd;
        const topEnd = topEndSelector
            ? document.querySelector(topEndSelector)
            : (table.hasAttribute('data-datatable-no-search') ? null : 'search');
        const paginationEnabled = !table.hasAttribute('data-datatable-no-pagination');

        const configEvent = new CustomEvent('datatable:configuring', {
            detail: { options: {} },
        });
        table.dispatchEvent(configEvent);
        configureColumnFilters(table, configEvent.detail.options);
        const columnDefs = [
            ...(configEvent.detail.options.columnDefs ?? [
                ...disabledOrderingColumns,
                ...nonInteractiveColumns,
                ...stickyLeftColumns,
                ...stickyRightColumns,
            ]),
            ...actionColumnSizing,
            ...hiddenColumns,
        ];

        const dataTable = new DataTable(table, {
            autoWidth: false,
            order: [],
            pageLength,
            ...(serverSide && {
                ajax: ajaxUrl,
                columns: headers.map((header) => ({
                    data: header.dataset.datatableColumn,
                })),
                processing: true,
                serverSide: true,
            }),
            searching: !table.hasAttribute('data-datatable-no-search'),
            scrollX: table.hasAttribute('data-datatable-scroll'),
            paging: paginationEnabled,
            lengthMenu: [10, 25, 50, 100],
            layout: {
                topStart: paginationEnabled ? 'pageLength' : null,
                topEnd,
                bottomStart: 'info',
                bottomEnd: paginationEnabled ? 'paging' : null,
            },
            language: {
                emptyTable: 'Belum ada data untuk ditampilkan.',
                info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ data',
                infoEmpty: 'Menampilkan 0 sampai 0 dari 0 data',
                infoFiltered: '(disaring dari _MAX_ total data)',
                lengthMenu: 'Tampilkan _MENU_ data',
                search: 'Cari:',
                zeroRecords: 'Data yang dicari tidak ditemukan.',
                paginate: {
                    first: 'Pertama',
                    last: 'Terakhir',
                    next: 'Berikutnya',
                    previous: 'Sebelumnya',
                },
            },
            initComplete() {
                initializeColumnFilters(table, this.api());

                if (table.dataset.datatableScrollStart === 'left') {
                    const scrollBody = this.api().table().container().querySelector('.dt-scroll-body');
                    if (scrollBody) {
                        requestAnimationFrame(() => {
                            scrollBody.scrollLeft = 0;
                        });
                    }
                }
            },
            drawCallback() {
                initializeColumnFilters(table, this.api());
                if (numberColumn < 0) {
                    return;
                }

                const api = this.api();
                const start = api.page.info().start;

                api.rows({ page: 'current' }).nodes().each((row, index) => {
                    if (row.cells[numberColumn].querySelector('[data-row-key]')) {
                        return;
                    }

                    row.cells[numberColumn].textContent = String(start + index + 1);
                });
            },
            ...configEvent.detail.options,
            columnDefs,
        });
        if (table.hasAttribute('data-datatable-scroll')) {
            scrollDataTables.add(dataTable);
            requestAnimationFrame(() => dataTable.columns.adjust());
        }
        table.dispatchEvent(new CustomEvent('datatable:initialized', {
            detail: { dataTable },
        }));
    });
};

let wipPickerInstance = null;
let wipPickerPromise = null;

let itemMasterPickerInstance = null;

const initializeItemMasterPicker = () => {
    const table = document.getElementById('item-master-picker-table');
    const errorMessage = document.getElementById('item-master-picker-error');

    if (!table || itemMasterPickerInstance) {
        return;
    }

    const options = {
        autoWidth: false,
        ajax: {
            url: table.dataset.datatableAjax,
            dataSrc: 'data',
            error() {
                errorMessage.textContent = 'Daftar Item Master gagal dimuat.';
                errorMessage.classList.remove('hidden');
            },
        },
        columns: [
            { data: 'id_barang', render: DataTable.render.text() },
            { data: 'customer', render: DataTable.render.text() },
            { data: 'model', render: DataTable.render.text() },
            { data: 'fabric_code', render: DataTable.render.text() },
            { data: 'fabric', render: DataTable.render.text() },
            { data: 'color', render: DataTable.render.text() },
            { data: 'wip_code', render: DataTable.render.text() },
            {
                data: null,
                orderable: false,
                searchable: false,
                render() {
                    return '<button type="button" class="btn-select-item-master rounded-lg bg-brand-500 px-3 py-2 text-xs font-medium text-white transition hover:bg-brand-600">Pilih</button>';
                },
            },
        ],
        processing: true,
        serverSide: true,
        order: [[0, 'asc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        layout: {
            topStart: 'pageLength',
            topEnd: 'search',
            bottomStart: 'info',
            bottomEnd: 'paging',
        },
        language: {
            emptyTable: 'Belum ada data Item Master.',
            info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ data',
            infoEmpty: 'Menampilkan 0 sampai 0 dari 0 data',
            infoFiltered: '(disaring dari _MAX_ total data)',
            lengthMenu: 'Tampilkan _MENU_ data',
            search: 'Cari:',
            zeroRecords: 'Item Master yang dicari tidak ditemukan.',
            paginate: {
                first: 'Pertama',
                last: 'Terakhir',
                next: 'Berikutnya',
                previous: 'Sebelumnya',
            },
        },
    };
    configureColumnFilters(table, options);
    itemMasterPickerInstance = new DataTable(table, options);
    initializeColumnFilters(table, itemMasterPickerInstance);

    table.tBodies[0].addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }

        const button = event.target.closest('.btn-select-item-master');
        if (!button) {
            return;
        }

        const item = itemMasterPickerInstance.row(button.closest('tr')).data();
        if (!item) {
            return;
        }

        window.dispatchEvent(new CustomEvent('sch-prod:item-master-selected', {
            detail: { id_barang: item.id_barang },
        }));
    });
};

window.addEventListener('sch-prod:item-master-picker-open', () => {
    initializeItemMasterPicker();
    itemMasterPickerInstance?.columns.adjust();
});

const initializeWipPicker = async () => {
    const table = document.getElementById('wip-picker-table');
    const errorMessage = document.getElementById('wip-picker-error');

    if (!table || wipPickerInstance || wipPickerPromise) {
        return wipPickerPromise;
    }

    errorMessage.classList.add('hidden');
    errorMessage.textContent = '';
    wipPickerPromise = (async () => {
        try {
            const response = await fetch(table.dataset.wipListUrl, {
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                throw new Error('Gagal memuat daftar WIP.');
            }

            const items = await response.json();
            const tbody = table.tBodies[0];

            items.forEach((item) => {
                const row = tbody.insertRow();
                row.classList.add('wip-picker-row');

                [item.wip_code, item.foam_code, item.foam_alt, item.foam].forEach((value) => {
                    const cell = row.insertCell();
                    cell.textContent = value ?? '';
                });
                const actionCell = row.insertCell();
                const selectButton = document.createElement('button');
                selectButton.type = 'button';
                selectButton.className = 'btn-select-wip rounded-lg bg-brand-500 px-3 py-2 text-xs font-medium text-white transition hover:bg-brand-600';
                selectButton.textContent = 'Pilih';
                selectButton.setAttribute('aria-label', `Pilih WIP ${item.wip_code}`);
                actionCell.appendChild(selectButton);
            });

            wipPickerInstance = new DataTable(table, {
                autoWidth: false,
                order: [[0, 'asc']],
                pageLength: 10,
                lengthMenu: [10, 25, 50, 100],
                layout: {
                    topStart: 'pageLength',
                    topEnd: 'search',
                    bottomStart: 'info',
                    bottomEnd: 'paging',
                },
                language: {
                    emptyTable: 'Belum ada data WIP.',
                    info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ data',
                    infoEmpty: 'Menampilkan 0 sampai 0 dari 0 data',
                    infoFiltered: '(disaring dari _MAX_ total data)',
                    lengthMenu: 'Tampilkan _MENU_ data',
                    search: 'Cari:',
                    zeroRecords: 'WIP yang dicari tidak ditemukan.',
                    paginate: {
                        first: 'Pertama',
                        last: 'Terakhir',
                        next: 'Berikutnya',
                        previous: 'Sebelumnya',
                    },
                },
                columnDefs: [{
                    targets: 4,
                    orderable: false,
                    searchable: false,
                }],
            });

            tbody.addEventListener('click', (event) => {
                if (!(event.target instanceof Element)) {
                    return;
                }

                const row = event.target.closest('tr');

                if (!row || !row.cells.length || !row.cells[0].textContent.trim()) {
                    return;
                }

                window.dispatchEvent(new CustomEvent('sch-wip:select', {
                    detail: {
                        wip_code: row.cells[0].textContent.trim(),
                    },
                }));
            });
            window.dispatchEvent(new Event('sch-wip:picker-shown'));
        } catch (error) {
            errorMessage.textContent = error.message || 'Gagal memuat daftar WIP.';
            errorMessage.classList.remove('hidden');
            wipPickerPromise = null;
        }
    })();

    return wipPickerPromise;
};

window.addEventListener('sch-wip:open-picker', initializeWipPicker);
window.addEventListener('sch-wip:picker-shown', () => {
    wipPickerInstance?.columns.adjust().draw(false);
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeDataTables);
} else {
    initializeDataTables();
}
