import DataTable from 'datatables.net';
import '../css/data-tables.css';
import { configureColumnFilters, initializeColumnFilters } from './datatable-column-filter';

document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('warehouse-fabric-summary-app');
    if (!app) return;

    const filterForm = document.getElementById('warehouse-fabric-summary-filter');
    const startDateInput = document.getElementById('warehouse-fabric-summary-start-date');
    const endDateInput = document.getElementById('warehouse-fabric-summary-end-date');
    const fabricCodeInput = document.getElementById('warehouse-fabric-summary-code');
    const colorInput = document.getElementById('warehouse-fabric-summary-color');
    const showZeroInput = document.getElementById('warehouse-fabric-summary-show-zero');
    const resetButton = document.getElementById('warehouse-fabric-summary-reset');
    const notice = document.getElementById('warehouse-fabric-summary-notice');
    const table = document.getElementById('warehouse-fabric-summary-table');
    const typeTotal = document.getElementById('warehouse-fabric-summary-types');
    const availableTotal = document.getElementById('warehouse-fabric-summary-available');
    const qtyTotal = document.getElementById('warehouse-fabric-summary-qty');
    const exportLink = document.getElementById('warehouse-fabric-summary-export');
    const detailModal = document.getElementById('warehouse-fabric-summary-detail-modal');
    const detailSubtitle = document.getElementById('warehouse-fabric-summary-detail-subtitle');
    const detailContent = document.getElementById('warehouse-fabric-summary-detail-content');
    const detailRequests = new Map();
    let detailRequestSequence = 0;
    let previousBodyOverflow = '';
    let detailDataTable = null;

    configureColumnFilters(table, {});
    const dataTable = new DataTable(table, {
        data: [],
        columns: [
            { data: null, orderable: false, searchable: false, render: () => '' },
            { data: 'fabric_code', render: (value, type) => type === 'display' ? `<span class="font-medium text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>` : value },
            { data: 'fabric', render: (value, type) => type === 'display' ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>` : value },
            { data: 'color', render: (value, type) => type === 'display' ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>` : value },
            { data: 'lot_count', render: (value, type) => type === 'display' ? formatNumber(value) : Number(value) },
            { data: 'available_count', render: (value, type) => type === 'display' ? formatNumber(value) : Number(value) },
            { data: 'available_qty', render: (value, type) => type === 'display' ? formatNumber(value) : Number(value) },
            { data: 'exhausted_count', render: (value, type) => type === 'display' ? formatNumber(value) : Number(value) },
            { data: 'oldest_received_at', render: (value) => escapeHtml(value || '-') },
            { data: 'newest_received_at', render: (value) => escapeHtml(value || '-') },
            {
                data: null,
                orderable: false,
                searchable: false,
                render: () => '<button type="button" data-warehouse-fabric-summary-detail class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium text-brand-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800">Detail</button>',
            },
        ],
        autoWidth: false,
        scrollX: true,
        order: [[1, 'asc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        layout: { topStart: 'pageLength', topEnd: 'search', bottomStart: 'info', bottomEnd: 'paging' },
        language: {
            emptyTable: 'Belum ada ringkasan warehouse fabric.',
            info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ data',
            infoEmpty: 'Menampilkan 0 sampai 0 dari 0 data',
            infoFiltered: '(disaring dari _MAX_ total data)',
            lengthMenu: 'Tampilkan _MENU_ data',
            search: 'Cari:',
            zeroRecords: 'Data yang dicari tidak ditemukan.',
            paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
        },
        columnDefs: [
            { targets: [0, 10], orderable: false, searchable: false },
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
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
        })[character]);
    }

    function formatNumber(value) {
        return Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
    }

    function currentFilters() {
        return {
            start_date: startDateInput.value,
            end_date: endDateInput.value,
            fabric_code: fabricCodeInput.value.trim(),
            color: colorInput.value.trim(),
            show_zero: showZeroInput.checked ? '1' : '',
        };
    }

    function queryString(filters) {
        const query = new URLSearchParams();
        Object.entries(filters).forEach(([key, value]) => {
            if (value) query.set(key, value);
        });
        return query.toString();
    }

    async function requestJson(url) {
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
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

    function updateExportLinks(filters) {
        const query = queryString(filters);
        if (exportLink) exportLink.href = query ? `${app.dataset.exportUrl}?${query}` : app.dataset.exportUrl;
        const pdfLink = document.getElementById('warehouse-fabric-summary-pdf');
        if (pdfLink) {
            pdfLink.href = query ? `${pdfLink.dataset.reportPdfUrl}?${query}` : pdfLink.dataset.reportPdfUrl;
        }
    }

    async function loadData() {
        const filters = currentFilters();
        const query = queryString(filters);
        try {
            const data = await requestJson(query ? `${app.dataset.dataUrl}?${query}` : app.dataset.dataUrl);
            dataTable.clear().rows.add(data.items).draw();
            typeTotal.textContent = formatNumber(data.summary.fabric_types);
            availableTotal.textContent = formatNumber(data.summary.available_count);
            qtyTotal.textContent = formatNumber(data.summary.available_qty);
            updateExportLinks(filters);
            notice.classList.add('hidden');
            detailRequests.clear();
        } catch (error) {
            showNotice(error.message);
        }
    }

    function renderLots(item, lots) {
        const rows = lots.map((lot) => {
            const warehouseQuery = new URLSearchParams({
                fabric_code: item.fabric_code,
                color: item.color,
                lot_production: lot.lot_production,
            });
            const warehouseUrl = `${app.dataset.warehouseUrl}?${warehouseQuery.toString()}`;
            return `<tr class="border-b border-gray-100 dark:border-gray-800">
                <td class="whitespace-nowrap px-4 py-3 text-gray-800 dark:text-white/90">${escapeHtml(lot.lot_production)}</td>
                <td class="px-4 py-3 text-gray-800 dark:text-white/90">${formatNumber(lot.roll_count)}</td>
                <td class="px-4 py-3 text-gray-800 dark:text-white/90">${formatNumber(lot.available_count)}</td>
                <td class="px-4 py-3 text-gray-800 dark:text-white/90">${formatNumber(lot.available_qty)}</td>
                <td class="px-4 py-3 text-gray-800 dark:text-white/90">${formatNumber(lot.exhausted_count)}</td>
                <td class="whitespace-nowrap px-4 py-3 text-gray-800 dark:text-white/90">${escapeHtml(lot.oldest_received_at || '-')}</td>
                <td class="px-4 py-3"><a href="${escapeHtml(warehouseUrl)}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Lihat di Warehouse Fabric</a></td>
            </tr>`;
        }).join('');

        return `<div class="warehouse-scrim-summary-detail-table-container rounded-xl border border-gray-200 dark:border-gray-800">
            <table class="warehouse-fabric-summary-detail-data-table display w-full min-w-[1050px] text-left text-sm" data-datatable-filterable>
                <thead class="bg-gray-50 dark:bg-gray-800/60"><tr class="border-b border-gray-200 dark:border-gray-700">
                    <th data-filterable class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Lot Production</th>
                    <th data-filterable class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Jumlah Roll</th>
                    <th data-filterable class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Roll Tersedia</th>
                    <th data-filterable class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Meter Tersedia</th>
                    <th data-filterable class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Roll Habis</th>
                    <th data-filterable class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Masuk Terlama</th>
                    <th class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Warehouse Fabric</th>
                </tr></thead>
                <tbody>${rows}</tbody>
            </table>
        </div>`;
    }

    function initializeDetailsTable() {
        const detailTable = detailContent.querySelector('.warehouse-fabric-summary-detail-data-table');
        if (!detailTable) return;
        configureColumnFilters(detailTable, {});
        detailDataTable = new DataTable(detailTable, {
            autoWidth: false,
            order: [[0, 'asc']],
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            scrollX: true,
            layout: { topStart: 'pageLength', topEnd: 'search', bottomStart: 'info', bottomEnd: 'paging' },
            language: {
                emptyTable: 'Tidak ada rincian lot.',
                info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ lot',
                infoEmpty: 'Menampilkan 0 sampai 0 dari 0 lot',
                infoFiltered: '(disaring dari _MAX_ total lot)',
                lengthMenu: 'Tampilkan _MENU_ lot',
                search: 'Cari lot:',
                zeroRecords: 'Lot yang dicari tidak ditemukan.',
                paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
            },
            initComplete() {
                initializeColumnFilters(detailTable, this.api());
            },
            drawCallback() {
                initializeColumnFilters(detailTable, this.api());
            },
        });
    }

    function destroyDetailsTable() {
        if (!detailDataTable) return;
        detailDataTable.destroy();
        detailDataTable = null;
    }

    function closeDetailsModal() {
        detailRequestSequence++;
        destroyDetailsTable();
        detailModal.classList.add('hidden');
        detailModal.classList.remove('flex');
        document.body.style.overflow = previousBodyOverflow;
    }

    async function showDetailsModal(item) {
        const requestSequence = ++detailRequestSequence;
        destroyDetailsTable();
        if (detailModal.classList.contains('hidden')) previousBodyOverflow = document.body.style.overflow;
        detailSubtitle.textContent = `${item.fabric_code} · ${item.fabric} · ${item.color}`;
        detailContent.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-400">Memuat rincian lot...</p>';
        detailModal.classList.remove('hidden');
        detailModal.classList.add('flex');
        document.body.style.overflow = 'hidden';
        detailModal.querySelector('[data-close-warehouse-fabric-summary-modal]').focus();

        const filters = { ...currentFilters(), fabric_code: item.fabric_code, fabric: item.fabric, color: item.color };
        const query = queryString(filters);
        const key = JSON.stringify(filters);
        if (!detailRequests.has(key)) detailRequests.set(key, requestJson(`${app.dataset.detailUrl}?${query}`));

        try {
            const data = await detailRequests.get(key);
            if (requestSequence === detailRequestSequence && !detailModal.classList.contains('hidden')) {
                detailContent.innerHTML = renderLots(item, data.lots);
                initializeDetailsTable();
            }
        } catch (error) {
            detailRequests.delete(key);
            if (requestSequence === detailRequestSequence && !detailModal.classList.contains('hidden')) {
                detailContent.innerHTML = `<p class="text-sm text-error-600 dark:text-error-400">${escapeHtml(error.message)}</p>`;
            }
        }
    }

    filterForm.addEventListener('submit', (event) => {
        event.preventDefault();
        void loadData();
    });
    resetButton.addEventListener('click', () => {
        startDateInput._flatpickr?.clear();
        endDateInput._flatpickr?.clear();
        startDateInput.value = '';
        endDateInput.value = '';
        fabricCodeInput.value = '';
        colorInput.value = '';
        showZeroInput.checked = false;
        void loadData();
    });
    table.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const button = event.target.closest('[data-warehouse-fabric-summary-detail]');
        if (!(button instanceof HTMLButtonElement)) return;
        const item = dataTable.row(button.closest('tr')).data();
        if (item) void showDetailsModal(item);
    });
    detailModal.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        if (event.target === detailModal || event.target.closest('[data-close-warehouse-fabric-summary-modal]')) closeDetailsModal();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !detailModal.classList.contains('hidden')) closeDetailsModal();
    });

    void loadData();
});
