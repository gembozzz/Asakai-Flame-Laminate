import DataTable from 'datatables.net';
import '../css/data-tables.css';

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
    document.querySelectorAll('table[data-datatable]').forEach((table) => {
        table.querySelectorAll('tbody tr[data-datatable-empty-state]').forEach((row) => row.remove());
        table.classList.add('display');

        const headers = Array.from(table.tHead?.rows[0]?.cells ?? []);
        const numberColumn = headers.findIndex((header) => {
            const label = header.textContent?.trim().toLowerCase();

            return label === 'no' || label === 'no.';
        });
        const actionColumn = headers.findIndex((header) => {
            const label = header.textContent?.trim().toLowerCase();

            return label === 'action' || label === 'aksi';
        });
        const nonInteractiveColumns = [numberColumn, actionColumn]
            .filter((column) => column >= 0)
            .map((column) => ({
                targets: column,
                orderable: false,
                searchable: false,
            }));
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
        const ajaxUrl = table.dataset.datatableAjax;
        const serverSide = Boolean(ajaxUrl);
        const pageLength = Number(table.dataset.datatablePageLength) || 10;
        const topEndSelector = table.dataset.datatableTopEnd;
        const topEnd = topEndSelector
            ? document.querySelector(topEndSelector)
            : (table.hasAttribute('data-datatable-no-search') ? null : 'search');

        const configEvent = new CustomEvent('datatable:configuring', {
            detail: { options: {} },
        });
        table.dispatchEvent(configEvent);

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
            scrollX: table.hasAttribute('data-datatable-scroll'),
            lengthMenu: [10, 25, 50, 100],
            layout: {
                topStart: 'pageLength',
                topEnd,
                bottomStart: 'info',
                bottomEnd: 'paging',
            },
            columnDefs: [...nonInteractiveColumns, ...stickyLeftColumns, ...stickyRightColumns],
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
            drawCallback() {
                if (numberColumn < 0) {
                    return;
                }

                const api = this.api();
                const start = api.page.info().start;

                api.rows({ page: 'current' }).nodes().each((row, index) => {
                    row.cells[numberColumn].textContent = String(start + index + 1);
                });
            },
            ...configEvent.detail.options,
        });
        table.dispatchEvent(new CustomEvent('datatable:initialized', {
            detail: { dataTable },
        }));
    });
};

let wipPickerInstance = null;
let wipPickerPromise = null;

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
