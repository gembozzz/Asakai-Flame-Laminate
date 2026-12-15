import DataTable from 'datatables.net';
import '../css/data-tables.css';
import { configureColumnFilters, initializeColumnFilters } from './datatable-column-filter';
import { initializeStockFilterSegments } from './stock-filter-segment';
import { buildFilterUrl, withPageFilters } from './warehouse-query-filters';

document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('warehouse-wip-summary-app');
    if (!app) return;
    initializeStockFilterSegments(app);

    const notice = document.getElementById('warehouse-wip-summary-notice');
    const table = document.getElementById('warehouse-wip-summary-table');
    const codeTotal = document.getElementById('warehouse-wip-summary-codes');
    const rollTotal = document.getElementById('warehouse-wip-summary-rolls');
    const qtyTotal = document.getElementById('warehouse-wip-summary-qty');
    const exhaustedTotal = document.getElementById('warehouse-wip-summary-exhausted');
    const autoLots = document.getElementById('warehouse-wip-summary-auto-lots');
    const detailModal = document.getElementById('warehouse-wip-summary-detail-modal');
    const detailSubtitle = document.getElementById('warehouse-wip-summary-detail-subtitle');
    const detailContent = document.getElementById('warehouse-wip-summary-detail-content');
    const closeModalButton = detailModal.querySelector('[data-close-warehouse-wip-summary-modal]');
    let detailRequestSequence = 0;
    let previousBodyOverflow = '';
    let detailDataTable = null;
    const detailRequests = new Map();

    configureColumnFilters(table, {});
    const dataTable = new DataTable(table, {
        data: [],
        columns: [
            { data: null, orderable: false, searchable: false, render: () => '' },
            {
                data: 'wip_code',
                render: (value, type) => type === 'display'
                    ? `<span class="font-medium text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>`
                    : value,
            },
            { data: 'lot_count', render: (value, type) => type === 'display' ? formatNumber(value) : Number(value) },
            { data: 'available_rolls', render: (value, type) => type === 'display' ? formatNumber(value) : Number(value) },
            { data: 'available_qty', render: (value, type) => type === 'display' ? `${formatNumber(value)} m` : Number(value) },
            { data: 'exhausted_rolls', render: (value, type) => type === 'display' ? formatNumber(value) : Number(value) },
            { data: 'oldest_produced_at', render: (value) => escapeHtml(value || '-') },
            { data: 'newest_produced_at', render: (value) => escapeHtml(value || '-') },
            {
                data: null,
                orderable: false,
                searchable: false,
                render: (value, type) => type === 'display'
                    ? '<button type="button" data-warehouse-wip-summary-detail class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-gray-200 text-brand-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800" title="Lihat detail stok WIP" aria-label="Lihat detail stok WIP"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><circle cx="12" cy="12" r="2.5" stroke="currentColor" stroke-width="1.7"/></svg></button>'
                    : '',
            },
        ],
        autoWidth: false,
        scrollX: true,
        order: [[1, 'asc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        layout: { topStart: 'pageLength', topEnd: 'search', bottomStart: 'info', bottomEnd: 'paging' },
        language: {
            emptyTable: 'Belum ada ringkasan Warehouse WIP.',
            info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ data',
            infoEmpty: 'Menampilkan 0 sampai 0 dari 0 data',
            infoFiltered: '(disaring dari _MAX_ total data)',
            lengthMenu: 'Tampilkan _MENU_ data',
            search: 'Cari:',
            zeroRecords: 'Data yang dicari tidak ditemukan.',
            paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
        },
        columnDefs: [
            { targets: [0, 8], orderable: false, searchable: false },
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
        return Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
    }

    async function requestJson(url) {
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        const contentType = response.headers.get('content-type') || '';
        if (!contentType.includes('application/json')) {
            throw new Error('Server tidak mengembalikan respons JSON. Periksa sesi login dan konfigurasi endpoint.');
        }
        const data = await response.json();
        if (!response.ok) {
            throw new Error(Object.values(data.errors || {}).flat()[0] || data.message || 'Permintaan gagal diproses.');
        }
        return data;
    }

    function showNotice(message) {
        notice.textContent = message;
        notice.className = 'mb-5 rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400';
    }

    async function loadData() {
        try {
            const response = await requestJson(withPageFilters(app.dataset.dataUrl));
            const exportLink = document.getElementById('warehouse-wip-summary-export');
            const pdfLink = document.getElementById('warehouse-wip-summary-pdf');
            if (exportLink) exportLink.href = withPageFilters(exportLink.href);
            if (pdfLink) pdfLink.href = withPageFilters(pdfLink.href);
            dataTable.clear();
            dataTable.rows.add(response.items);
            dataTable.draw();
            codeTotal.textContent = formatNumber(response.summary.wip_codes);
            rollTotal.textContent = formatNumber(response.summary.available_rolls);
            qtyTotal.textContent = `${formatNumber(response.summary.available_qty)} m`;
            exhaustedTotal.textContent = formatNumber(response.summary.exhausted_rolls);
            autoLots.textContent = formatNumber(response.summary.auto_lots);
            notice.className = 'mb-5 hidden rounded-lg border px-4 py-3 text-sm';
            detailRequests.clear();
        } catch (error) {
            showNotice(error.message);
        }
    }

    function renderLots(row, lots) {
        if (!lots.length) return '<p class="text-sm text-gray-500 dark:text-gray-400">Tidak ada rincian lot pada filter ini.</p>';
        const rows = lots.map((lot) => {
            const warehouseQuery = {
                wip_code: row.wip_code,
                lot_production: lot.lot_production || '',
            };
            const warehouseUrl = buildFilterUrl(
                app.dataset.warehouseUrl,
                ['start_date', 'end_date', 'stock'],
                warehouseQuery,
            );

            return `<tr class="border-b border-gray-100 dark:border-gray-800">
                <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(lot.lot_production || '-')}</td>
                <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${formatNumber(lot.total_rolls)}</td>
                <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${formatNumber(lot.available_rolls)}</td>
                <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${formatNumber(lot.available_qty)} m</td>
                <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${formatNumber(lot.exhausted_rolls)}</td>
                <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(lot.oldest_produced_at || '-')}</td>
                <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(lot.newest_produced_at || '-')}</td>
                <td class="px-4 py-3"><a href="${escapeHtml(warehouseUrl)}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Lihat roll di Warehouse WIP</a></td>
            </tr>`;
        }).join('');

        return `<div class="warehouse-wip-summary-detail-table-container min-w-0 max-w-full overflow-x-auto rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900/50">
            <table class="warehouse-wip-summary-detail-data-table display w-full min-w-[1100px] text-left text-sm" data-datatable-filterable>
                <thead>
                    <tr class="border-b border-gray-200 dark:border-gray-700">
                        <th data-filterable class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Lot Production</th>
                        <th data-filterable class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Jumlah Roll</th>
                        <th data-filterable class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Roll Tersedia</th>
                        <th data-filterable class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Meter Tersedia</th>
                        <th data-filterable class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Roll Habis</th>
                        <th data-filterable class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Masuk Terlama</th>
                        <th data-filterable class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Masuk Terbaru</th>
                        <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Warehouse WIP</th>
                    </tr>
                </thead>
                <tbody>${rows}</tbody>
            </table>
        </div>`;
    }

    function initializeDetailsTable() {
        const detailTable = detailContent.querySelector('.warehouse-wip-summary-detail-data-table');
        if (!detailTable) return;

        configureColumnFilters(detailTable, {});
        detailDataTable = new DataTable(detailTable, {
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
                initializeColumnFilters(detailTable, this.api());
            },
            drawCallback() {
                initializeColumnFilters(detailTable, this.api());
            },
        });
        requestAnimationFrame(() => detailDataTable?.columns.adjust().draw(false));
    }

    function destroyDetailsTable() {
        if (!detailDataTable) return;
        detailDataTable.destroy();
        detailDataTable = null;
    }

    async function openDetail(row) {
        const requestId = ++detailRequestSequence;
        destroyDetailsTable();
        if (detailModal.classList.contains('hidden')) {
            previousBodyOverflow = document.body.style.overflow;
        }
        const detailFilters = { wip_code: row.wip_code };
        const cacheKey = JSON.stringify(detailFilters);
        detailSubtitle.textContent = row.wip_code;
        detailContent.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-400">Memuat rincian lot...</p>';
        detailModal.classList.remove('hidden');
        detailModal.classList.add('flex');
        document.body.style.overflow = 'hidden';
        closeModalButton.focus();

        if (!detailRequests.has(cacheKey)) {
            const detailQuery = new URLSearchParams(window.location.search);
            Object.entries(detailFilters).forEach(([key, value]) => detailQuery.set(key, value));
            const query = detailQuery.toString();
            detailRequests.set(cacheKey, requestJson(`${app.dataset.detailUrl}?${query}`));
        }

        try {
            const data = await detailRequests.get(cacheKey);
            if (requestId === detailRequestSequence && !detailModal.classList.contains('hidden')) {
                detailContent.innerHTML = renderLots(row, data.lots);
                initializeDetailsTable();
            }
        } catch (error) {
            detailRequests.delete(cacheKey);
            if (requestId === detailRequestSequence) {
                detailContent.innerHTML = `<p class="text-sm text-error-600 dark:text-error-400">${escapeHtml(error.message)}</p>`;
            }
        }
    }

    function closeDetail() {
        detailRequestSequence += 1;
        destroyDetailsTable();
        detailModal.classList.add('hidden');
        detailModal.classList.remove('flex');
        document.body.style.overflow = previousBodyOverflow;
    }

    table.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const button = event.target.closest('[data-warehouse-wip-summary-detail]');
        if (!(button instanceof HTMLButtonElement)) return;
        const rowElement = button.closest('tr');
        const row = dataTable.row(rowElement).data();
        if (row) void openDetail(row);
    });
    detailModal.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        if (event.target === detailModal || event.target.closest('[data-close-warehouse-wip-summary-modal]')) {
            closeDetail();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !detailModal.classList.contains('hidden')) closeDetail();
    });

    loadData();
});
