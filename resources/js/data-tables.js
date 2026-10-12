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
            return header.textContent?.trim().toLowerCase() === 'action';
        });
        const nonInteractiveColumns = [numberColumn, actionColumn]
            .filter((column) => column >= 0)
            .map((column) => ({
                targets: column,
                orderable: false,
                searchable: false,
            }));
        const ajaxUrl = table.dataset.datatableAjax;
        const serverSide = Boolean(ajaxUrl);
        const pageLength = Number(table.dataset.datatablePageLength) || 10;

        new DataTable(table, {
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
                topEnd: 'search',
                bottomStart: 'info',
                bottomEnd: 'paging',
            },
            columnDefs: nonInteractiveColumns,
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
        });
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeDataTables);
} else {
    initializeDataTables();
}
