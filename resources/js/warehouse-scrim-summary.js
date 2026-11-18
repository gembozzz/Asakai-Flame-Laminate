import DataTable from 'datatables.net';
import '../css/data-tables.css';
import { configureColumnFilters, initializeColumnFilters } from './datatable-column-filter';
import { buildFilterUrl, withPageFilters } from './warehouse-query-filters';

document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('warehouse-scrim-summary-app');
    if (!app) return;

    const notice = document.getElementById('warehouse-scrim-summary-notice');
    const table = document.getElementById('warehouse-scrim-summary-table');
    const typeTotal = document.getElementById('warehouse-scrim-summary-types');
    const availableTotal = document.getElementById('warehouse-scrim-summary-available');
    const qtyTotal = document.getElementById('warehouse-scrim-summary-qty');
    const exhaustedTotal = document.getElementById('warehouse-scrim-summary-exhausted');
    const detailModal = document.getElementById('warehouse-scrim-summary-detail-modal');
    const detailSubtitle = document.getElementById('warehouse-scrim-summary-detail-subtitle');
    const detailContent = document.getElementById('warehouse-scrim-summary-detail-content');
    const detailClose = detailModal.querySelector('[data-close-warehouse-scrim-summary-modal]');
    const detailRequests = new Map();
    let detailRequestSequence = 0;
    let previousBodyOverflow = '';
    let detailDataTable = null;

    configureColumnFilters(table, {});
    const dataTable = new DataTable(table, {
        data: [],
        columns: [
            { data: null, orderable: false, searchable: false, render: () => '' },
            { data: 'scrim_code', render: (value, type) => type === 'display' ? `<span class="font-medium text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>` : value },
            { data: 'scrim_type', render: (value, type) => type === 'display' ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>` : value },
            { data: 'scrim_width', render: (value, type) => type === 'display' ? formatNumber(value) : Number(value) },
            { data: 'roll_count', render: (value, type) => type === 'display' ? formatNumber(value) : Number(value) },
            { data: 'available_count', render: (value, type) => type === 'display' ? formatNumber(value) : Number(value) },
            { data: 'available_qty', render: (value, type) => type === 'display' ? formatNumber(value) : Number(value) },
            { data: 'exhausted_count', render: (value, type) => type === 'display' ? formatNumber(value) : Number(value) },
            { data: 'oldest_received_at', render: (value) => escapeHtml(value || '-') },
            { data: 'newest_received_at', render: (value) => escapeHtml(value || '-') },
            {
                data: null,
                orderable: false,
                searchable: false,
                render: () => '<button type="button" data-warehouse-scrim-summary-detail class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-gray-200 text-brand-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800" title="Lihat detail stok scrim" aria-label="Lihat detail stok scrim"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><circle cx="12" cy="12" r="2.5" stroke="currentColor" stroke-width="1.7"/></svg></button>',
            },
        ],
        autoWidth: false,
        scrollX: true,
        order: [[1, 'asc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        layout: { topStart: 'pageLength', topEnd: 'search', bottomStart: 'info', bottomEnd: 'paging' },
        language: {
            emptyTable: 'Belum ada ringkasan warehouse scrim.',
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
            const exportLink = document.getElementById('warehouse-scrim-summary-export');
            const pdfLink = document.getElementById('warehouse-scrim-summary-pdf');
            if (exportLink) exportLink.href = withPageFilters(exportLink.href);
            if (pdfLink) pdfLink.href = withPageFilters(pdfLink.href);
            dataTable.clear().rows.add(data.items).draw();
            typeTotal.textContent = formatNumber(data.summary.scrim_types);
            availableTotal.textContent = formatNumber(data.summary.available_count);
            qtyTotal.textContent = formatNumber(data.summary.available_qty);
            exhaustedTotal.textContent = formatNumber(data.summary.exhausted_count);
            notice.classList.add('hidden');
            detailRequests.clear();
        } catch (error) {
            showNotice(error.message);
        }
    }

    function renderRolls(item, rolls) {
        const rows = rolls.map((roll) => {
            const warehouseQuery = {
                scrim_code: item.scrim_code,
                lot_production: roll.lot_production,
                roll_no: roll.roll_no || '',
            };
            const warehouseUrl = buildFilterUrl(
                app.dataset.warehouseUrl,
                ['start_date', 'end_date'],
                warehouseQuery,
            );

            return `<tr class="border-b border-gray-100 dark:border-gray-800">
                <td class="whitespace-nowrap px-4 py-3 text-gray-800 dark:text-white/90">${escapeHtml(roll.lot_production)}</td>
                <td class="whitespace-nowrap px-4 py-3 text-gray-800 dark:text-white/90">${escapeHtml(roll.roll_no || '-')}</td>
                <td class="px-4 py-3 text-gray-800 dark:text-white/90">${formatNumber(roll.available_count)}</td>
                <td class="px-4 py-3 text-gray-800 dark:text-white/90">${formatNumber(roll.available_qty)}</td>
                <td class="whitespace-nowrap px-4 py-3 text-gray-800 dark:text-white/90">${escapeHtml(roll.oldest_received_at || '-')}</td>
                <td class="px-4 py-3"><a href="${escapeHtml(warehouseUrl)}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Lihat di Warehouse Scrim</a></td>
            </tr>`;
        }).join('');

        return `<div class="warehouse-scrim-summary-detail-table-container min-w-0 max-w-full overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-800">
            <table class="warehouse-scrim-summary-detail-data-table display w-full min-w-[1050px] text-left text-sm" data-datatable-filterable>
                <thead class="bg-gray-50 dark:bg-gray-800/60"><tr class="border-b border-gray-200 dark:border-gray-700">
                    <th data-filterable class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Roll Production</th>
                    <th data-filterable class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">No. Roll</th>
                    <th data-filterable class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Roll Tersedia</th>
                    <th data-filterable class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Meter Tersedia</th>
                    <th data-filterable class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Tanggal Masuk</th>
                    <th class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Warehouse Scrim</th>
                </tr></thead>
                <tbody>${rows}</tbody>
            </table>
        </div>`;
    }

    function initializeDetailsTable() {
        const table = detailContent.querySelector('.warehouse-scrim-summary-detail-data-table');
        if (!table) return;

        configureColumnFilters(table, {});
        detailDataTable = new DataTable(table, {
            autoWidth: false,
            order: [[0, 'asc']],
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            layout: { topStart: 'pageLength', topEnd: 'search', bottomStart: 'info', bottomEnd: 'paging' },
            language: {
                emptyTable: 'Tidak ada rincian roll.',
                info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ roll',
                infoEmpty: 'Menampilkan 0 sampai 0 dari 0 roll',
                infoFiltered: '(disaring dari _MAX_ total roll)',
                lengthMenu: 'Tampilkan _MENU_ roll',
                search: 'Cari roll:',
                zeroRecords: 'Roll yang dicari tidak ditemukan.',
                paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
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
        detailSubtitle.textContent = `${item.scrim_code} · ${item.scrim_type} · ${formatNumber(item.scrim_width)}`;
        detailContent.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-400">Memuat rincian roll...</p>';
        detailModal.classList.remove('hidden');
        detailModal.classList.add('flex');
        document.body.style.overflow = 'hidden';
        detailClose.focus();

        const filters = {
            scrim_code: item.scrim_code,
            scrim_type: item.scrim_type,
            scrim_width: item.scrim_width,
        };
        const detailQuery = new URLSearchParams(window.location.search);
        Object.entries(filters).forEach(([key, value]) => detailQuery.set(key, value));
        const query = detailQuery.toString();
        const url = `${app.dataset.detailUrl}?${query}`;
        const key = JSON.stringify(filters);
        if (!detailRequests.has(key)) detailRequests.set(key, requestJson(url));

        try {
            const data = await detailRequests.get(key);
            if (requestSequence === detailRequestSequence && !detailModal.classList.contains('hidden')) {
                detailContent.innerHTML = renderRolls(item, data.rolls);
                initializeDetailsTable();
            }
        } catch (error) {
            detailRequests.delete(key);
            if (requestSequence === detailRequestSequence && !detailModal.classList.contains('hidden')) {
                detailContent.innerHTML = `<p class="text-sm text-error-600 dark:text-error-400">${escapeHtml(error.message)}</p>`;
            }
        }
    }

    table.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const button = event.target.closest('[data-warehouse-scrim-summary-detail]');
        if (!(button instanceof HTMLButtonElement)) return;
        const item = dataTable.row(button.closest('tr')).data();
        if (item) void showDetailsModal(item);
    });

    detailModal.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        if (event.target === detailModal || event.target.closest('[data-close-warehouse-scrim-summary-modal]')) {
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
