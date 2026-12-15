import DataTable from 'datatables.net';
import '../css/data-tables.css';
import { configureColumnFilters, initializeColumnFilters } from './datatable-column-filter';
import { initializeStockFilterSegments } from './stock-filter-segment';
import { buildFilterUrl, withPageFilters } from './warehouse-query-filters';

document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('warehouse-foam-summary-app');
    if (!app) return;
    initializeStockFilterSegments(app);

    const notice = document.getElementById('warehouse-foam-summary-notice');
    const table = document.getElementById('warehouse-foam-summary-table');
    const typeTotal = document.getElementById('warehouse-foam-summary-types');
    const rollTotal = document.getElementById('warehouse-foam-summary-rolls');
    const qtyTotal = document.getElementById('warehouse-foam-summary-qty');
    const autoLots = document.getElementById('warehouse-foam-summary-auto-lots');
    const detailModal = document.getElementById('warehouse-foam-summary-detail-modal');
    const detailModalSubtitle = document.getElementById('warehouse-foam-summary-detail-subtitle');
    const detailModalContent = document.getElementById('warehouse-foam-summary-detail-content');
    const detailModalClose = detailModal.querySelector('[data-close-warehouse-foam-summary-modal]');
    const detailRequests = new Map();
    let detailRequestSequence = 0;
    let previousBodyOverflow = '';
    let detailDataTable = null;
    configureColumnFilters(table, {});
    const dataTable = new DataTable(table, {
        data: [],
        columns: [
            {
                data: null,
                orderable: false,
                searchable: false,
                render: () => '',
            },
            {
                data: 'foam_code',
                render: (value, type) => type === 'display'
                    ? `<span class="font-medium text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>`
                    : value,
            },
            {
                data: 'type_foam',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>`
                    : value || '',
            },
            {
                data: 'size_foam',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>`
                    : value,
            },
            {
                data: 'lot_count',
                render: (value, type) => type === 'display' ? formatNumber(value) : Number(value),
            },
            {
                data: 'roll_in_stock',
                render: (value, type) => type === 'display' ? formatNumber(value) : Number(value),
            },
            {
                data: 'roll_partial',
                render: (value, type) => type === 'display' ? formatNumber(value) : Number(value),
            },
            {
                data: 'qty_in_stock',
                render: (value, type) => type === 'display' ? formatNumber(value) : Number(value),
            },
            {
                data: 'roll_issued',
                render: (value, type) => type === 'display' ? formatNumber(value) : Number(value),
            },
            {
                data: 'oldest_received_at',
                render: (value) => escapeHtml(value || '-'),
            },
            {
                data: 'newest_received_at',
                render: (value) => escapeHtml(value || '-'),
            },
            {
                data: null,
                orderable: false,
                searchable: false,
                render: () => '<button type="button" data-warehouse-foam-summary-detail class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-gray-200 text-brand-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800" title="Lihat detail stok foam" aria-label="Lihat detail stok foam"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><circle cx="12" cy="12" r="2.5" stroke="currentColor" stroke-width="1.7"/></svg></button>',
            },
        ],
        autoWidth: false,
        scrollX: true,
        order: [[1, 'asc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        layout: {
            topStart: 'pageLength',
            topEnd: 'search',
            bottomStart: 'info',
            bottomEnd: 'paging',
        },
        language: {
            emptyTable: 'Belum ada ringkasan warehouse foam.',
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
        columnDefs: [
            { targets: [0, 11], orderable: false, searchable: false },
            { targets: '_all', orderable: false },
        ],
        initComplete() {
            initializeColumnFilters(table, this.api());
        },
        drawCallback() {
            const api = this.api();
            initializeColumnFilters(table, api);
            const start = api.page.info().start;

            api.rows({ page: 'current' }).nodes().each((row, index) => {
                row.cells[0].textContent = String(start + index + 1);
            });
        },
    });

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (character) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        })[character]);
    }

    function formatNumber(value) {
        return Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 3 });
    }

    async function requestJson(url) {
        const response = await fetch(url, {
            headers: { Accept: 'application/json' },
        });
        const contentType = response.headers.get('content-type') || '';
        if (!contentType.includes('application/json')) {
            throw new Error('Server tidak mengembalikan respons JSON. Periksa sesi login dan konfigurasi endpoint.');
        }

        const data = await response.json();
        if (!response.ok) {
            const validationMessage = Object.values(data.errors || {}).flat()[0];
            throw new Error(validationMessage || data.message || 'Permintaan gagal diproses.');
        }

        return data;
    }

    function showNotice(message) {
        notice.textContent = message;
        notice.className = 'mb-5 rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400';
    }

    async function loadData() {
        try {
            const data = await requestJson(withPageFilters(app.dataset.dataUrl));
            const exportLink = document.getElementById('warehouse-foam-summary-export');
            const pdfLink = document.getElementById('warehouse-foam-summary-pdf');
            if (exportLink) exportLink.href = withPageFilters(exportLink.href);
            if (pdfLink) pdfLink.href = withPageFilters(pdfLink.href);
            dataTable.clear().rows.add(data.items).draw();
            typeTotal.textContent = formatNumber(data.summary.foam_types);
            rollTotal.textContent = formatNumber(data.summary.in_stock_rolls);
            qtyTotal.textContent = formatNumber(data.summary.in_stock_qty);
            autoLots.textContent = formatNumber(data.summary.auto_lots);
            notice.classList.add('hidden');
            detailRequests.clear();
        } catch (error) {
            showNotice(error.message);
        }
    }

    function renderDetails(item, lots) {
        const rows = lots.map((lot) => {
            const warehouseQuery = {
                foam_code: item.foam_code,
                lot_foaming: lot.lot_foaming,
            };
            const warehouseUrl = buildFilterUrl(
                app.dataset.warehouseUrl,
                ['start_date', 'end_date'],
                warehouseQuery,
            );

            return `<tr class="border-b border-gray-100 dark:border-gray-800">
                <td class="px-4 py-3 text-gray-800 dark:text-white/90">${escapeHtml(lot.lot_foaming)}</td>
                <td class="px-4 py-3 text-gray-800 dark:text-white/90">${formatNumber(lot.roll_in_stock)}</td>
                <td class="px-4 py-3 text-gray-800 dark:text-white/90">${formatNumber(lot.roll_partial)}</td>
                <td class="px-4 py-3 text-gray-800 dark:text-white/90">${formatNumber(lot.qty_in_stock)}</td>
                <td class="px-4 py-3 text-gray-800 dark:text-white/90">${formatNumber(lot.roll_issued)}</td>
                <td class="px-4 py-3 text-gray-800 dark:text-white/90">${escapeHtml(lot.oldest_received_at || '-')}</td>
                <td class="px-4 py-3"><a href="${escapeHtml(warehouseUrl)}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Lihat roll di Warehouse Foam</a></td>
            </tr>`;
        }).join('');

        return `<div class="warehouse-foam-summary-detail-table-container min-w-0 max-w-full overflow-x-auto rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900/50">
            <table class="warehouse-foam-summary-detail-data-table display w-full min-w-[900px] text-left text-sm" data-datatable-filterable>
                <thead>
                    <tr class="border-b border-gray-200 dark:border-gray-700">
                        <th data-filterable class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Lot Foaming</th>
                        <th data-filterable class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Roll In Stock</th>
                        <th data-filterable class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Roll Sisa</th>
                        <th data-filterable class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Qty In Stock</th>
                        <th data-filterable class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Roll Issued</th>
                        <th data-filterable class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Masuk Terlama</th>
                        <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Warehouse Foam</th>
                    </tr>
                </thead>
                <tbody>${rows}</tbody>
            </table>
        </div>`;
    }

    function initializeDetailsTable() {
        const table = detailModalContent.querySelector('.warehouse-foam-summary-detail-data-table');
        if (!table) return;

        configureColumnFilters(table, {});
        detailDataTable = new DataTable(table, {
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
                emptyTable: 'Tidak ada rincian lot.',
                info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ lot',
                infoEmpty: 'Menampilkan 0 sampai 0 dari 0 lot',
                infoFiltered: '(disaring dari _MAX_ total lot)',
                lengthMenu: 'Tampilkan _MENU_ lot',
                search: 'Cari lot:',
                zeroRecords: 'Lot yang dicari tidak ditemukan.',
                paginate: {
                    first: 'Pertama',
                    last: 'Terakhir',
                    next: 'Berikutnya',
                    previous: 'Sebelumnya',
                },
            },
            initComplete() {
                initializeColumnFilters(table, this.api());
            },
            drawCallback() {
                initializeColumnFilters(table, this.api());
            },
        });
        requestAnimationFrame(() => detailDataTable?.columns.adjust().draw(false));
    }

    function destroyDetailsTable() {
        if (!detailDataTable) return;
        detailDataTable.destroy();
        detailDataTable = null;
    }

    function closeDetailsModal() {
        detailRequestSequence += 1;
        destroyDetailsTable();
        detailModal.classList.add('hidden');
        detailModal.classList.remove('flex');
        document.body.style.overflow = previousBodyOverflow;
    }

    async function showDetailsModal(item) {
        const requestSequence = ++detailRequestSequence;
        destroyDetailsTable();
        if (detailModal.classList.contains('hidden')) {
            previousBodyOverflow = document.body.style.overflow;
        }
        detailModalSubtitle.textContent = `${item.foam_code} · ${item.type_foam || '-'} · ${item.size_foam}`;
        detailModalContent.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-400">Memuat rincian lot...</p>';
        detailModal.classList.remove('hidden');
        detailModal.classList.add('flex');
        document.body.style.overflow = 'hidden';
        detailModalClose.focus();

        const detailFilters = {
            foam_code: item.foam_code,
            type_foam: item.type_foam ?? '__empty__',
            size_foam: item.size_foam,
        };
        const detailQuery = new URLSearchParams(window.location.search);
        Object.entries(detailFilters).forEach(([key, value]) => detailQuery.set(key, value));
        const query = detailQuery.toString();
        const url = `${app.dataset.detailUrl}?${query}`;
        const key = JSON.stringify(detailFilters);

        if (!detailRequests.has(key)) {
            detailRequests.set(key, requestJson(url));
        }

        try {
            const data = await detailRequests.get(key);
            if (requestSequence === detailRequestSequence && !detailModal.classList.contains('hidden')) {
                detailModalContent.innerHTML = renderDetails(item, data.lots);
                initializeDetailsTable();
            }
        } catch (error) {
            detailRequests.delete(key);
            if (requestSequence === detailRequestSequence && !detailModal.classList.contains('hidden')) {
                detailModalContent.innerHTML = `<p class="text-sm text-error-600 dark:text-error-400">${escapeHtml(error.message)}</p>`;
            }
        }
    }

    table.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;

        const button = event.target.closest('[data-warehouse-foam-summary-detail]');
        if (button instanceof HTMLButtonElement) {
            const item = dataTable.row(button.closest('tr')).data();
            if (item) void showDetailsModal(item);
        }
    });

    detailModal.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        if (event.target === detailModal || event.target.closest('[data-close-warehouse-foam-summary-modal]')) {
            closeDetailsModal();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !detailModal.classList.contains('hidden')) {
            closeDetailsModal();
        }
    });

    void loadData();
});
