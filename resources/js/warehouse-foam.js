import DataTable from 'datatables.net';
import '../css/data-tables.css';
import { configureColumnFilters, initializeColumnFilters } from './datatable-column-filter';

document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('warehouse-foam-app');
    if (!app) return;

    const csrfToken = document.getElementById('warehouse-foam-csrf').value;
    const filterForm = document.getElementById('warehouse-foam-filter');
    const startDateInput = document.getElementById('warehouse-foam-start-date');
    const endDateInput = document.getElementById('warehouse-foam-end-date');
    const statusInput = document.getElementById('warehouse-foam-status');
    const foamCodeInput = document.getElementById('warehouse-foam-foam-code');
    const lotFoamingInput = document.getElementById('warehouse-foam-lot-foaming');
    const resetButton = document.getElementById('warehouse-foam-reset-filter');
    const notice = document.getElementById('warehouse-foam-notice');
    const table = document.getElementById('warehouse-foam-table');
    const inStockRolls = document.getElementById('warehouse-foam-in-stock-rolls');
    const inStockQty = document.getElementById('warehouse-foam-in-stock-qty');
    const issuedRolls = document.getElementById('warehouse-foam-issued-rolls');
    const exportLink = document.getElementById('warehouse-foam-export');
    const movementsModal = document.getElementById('warehouse-foam-movements-modal');
    const movementsSubtitle = document.getElementById('warehouse-foam-movements-subtitle');
    const movementsContent = document.getElementById('warehouse-foam-movements-content');
    const movementsClose = movementsModal.querySelector('[data-close-warehouse-foam-movements]');
    let movementRequestSequence = 0;
    let previousBodyOverflow = '';
    const canUpdate = app.dataset.canUpdate === '1';
    const canIssue = app.dataset.canIssue === '1';
    const canUndoIssue = app.dataset.canUndoIssue === '1';
    configureColumnFilters(table, {});
    const dataTable = new DataTable(table, {
        data: [],
        rowId: 'DT_RowId',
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
                data: 'lot_looper',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>`
                    : value || '',
            },
            {
                data: 'type_foam',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>`
                    : value || '',
            },
            {
                data: 'qty',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${formatNumber(value)}</span>`
                    : Number(value),
            },
            {
                data: 'qty_remaining',
                render: (value, type, row) => type === 'display'
                    ? `<div class="flex items-center gap-2"><span class="text-gray-800 dark:text-white/90">${formatNumber(value)}</span>${row.is_partial ? '<span class="inline-flex rounded-full bg-warning-50 px-2 py-0.5 text-[10px] font-medium text-warning-700 dark:bg-warning-500/15 dark:text-warning-400">Sisa</span>' : ''}</div>`
                    : Number(value),
            },
            {
                data: 'size_foam',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>`
                    : value,
            },
            {
                data: 'width_foam',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>`
                    : value || '',
            },
            {
                data: 'lot_foaming',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>`
                    : value,
            },
            {
                data: 'location',
                render: (value, type, row) => type === 'display'
                    ? `<div class="flex items-center gap-2"><span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>${canUpdate ? `<button type="button" data-warehouse-foam-location="${escapeHtml(row.id)}" class="rounded-lg border border-gray-200 px-2.5 py-1 text-xs font-medium text-brand-600 hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800">Ubah Lokasi</button>` : ''}</div>`
                    : value || '',
            },
            {
                data: 'status',
                render: (value, type) => {
                    if (type !== 'display') return value;

                    return value === 'in_stock'
                        ? `<span class="inline-flex rounded-full bg-success-50 px-2.5 py-1 text-xs font-medium text-success-700 dark:bg-success-500/15 dark:text-success-400">In Stock</span>`
                        : '<span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-300">Issued</span>';
                },
            },
            {
                data: 'received_at',
                render: (value, type, row) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(row.received_at_display)}</span>`
                    : Number(value),
            },
            {
                data: null,
                orderable: false,
                searchable: false,
                render: (value, type, row) => {
                    if (type !== 'display') return '';
                    let statusAction = '';
                    if (row.status === 'in_stock' && canIssue) {
                        statusAction = `<button type="button" data-warehouse-foam-issue="${escapeHtml(row.id)}" class="rounded-lg border border-warning-200 px-3 py-1.5 text-xs font-medium text-warning-700 transition hover:bg-warning-50 dark:border-warning-500/30 dark:text-warning-400 dark:hover:bg-warning-500/10">Keluarkan</button>`;
                    } else if (row.status === 'issued' && canUndoIssue) {
                        statusAction = `<button type="button" data-warehouse-foam-undo="${escapeHtml(row.id)}" class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Batalkan Keluar</button>`;
                    }

                    return `<div class="flex items-center gap-2 whitespace-nowrap">${statusAction}<button type="button" data-warehouse-foam-movements="${escapeHtml(row.id)}" class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs font-medium text-brand-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800" aria-label="Riwayat stok"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 8v4l2.5 1.5M21 12a9 9 0 1 1-2.64-6.36M21 4v5h-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Riwayat</span></button></div>`;
                },
            },
        ],
        autoWidth: false,
        scrollX: true,
        order: [[11, 'desc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        layout: {
            topStart: 'pageLength',
            topEnd: 'search',
            bottomStart: 'info',
            bottomEnd: 'paging',
        },
        language: {
            emptyTable: 'Belum ada data warehouse foam.',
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

    function currentFilters() {
        return {
            start_date: startDateInput.value,
            end_date: endDateInput.value,
            status: statusInput.value,
            foam_code: foamCodeInput.value,
            lot_foaming: lotFoamingInput.value,
        };
    }

    function queryString(filters) {
        const query = new URLSearchParams();
        Object.entries(filters).forEach(([key, value]) => {
            if (value) query.set(key, value);
        });

        return query.toString();
    }

    async function requestJson(url, method = 'GET', payload = null) {
        const response = await fetch(url, {
            method,
            headers: {
                Accept: 'application/json',
                ...(payload ? { 'Content-Type': 'application/json' } : {}),
                ...(method !== 'GET' ? { 'X-CSRF-TOKEN': csrfToken } : {}),
            },
            ...(payload ? { body: JSON.stringify(payload) } : {}),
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

    function showNotice(message, type) {
        notice.textContent = message;
        notice.className = type === 'success'
            ? 'mb-5 rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400'
            : 'mb-5 rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400';
    }

    function updateExportLink(filters) {
        if (!exportLink) return;

        const query = queryString(filters);
        exportLink.href = query ? `${app.dataset.exportUrl}?${query}` : app.dataset.exportUrl;
        const pdfLink = document.getElementById('warehouse-foam-pdf');
        if (pdfLink) {
            pdfLink.href = query ? `${pdfLink.dataset.reportPdfUrl}?${query}` : pdfLink.dataset.reportPdfUrl;
        }
    }

    async function loadData() {
        const filters = currentFilters();
        const query = queryString(filters);
        const url = query ? `${app.dataset.dataUrl}?${query}` : app.dataset.dataUrl;

        try {
            const data = await requestJson(url);
            dataTable.clear().rows.add(data.items).draw();
            inStockRolls.textContent = formatNumber(data.summary.in_stock_rolls);
            inStockQty.textContent = formatNumber(data.summary.in_stock_qty);
            issuedRolls.textContent = formatNumber(data.summary.issued_rolls);
            updateExportLink(filters);
            notice.classList.add('hidden');
        } catch (error) {
            showNotice(error.message, 'error');
        }
    }

    async function saveLocation(button) {
        const row = dataTable.row(button.closest('tr')).data();
        const result = await window.Swal.fire({
            title: 'Ubah lokasi foam',
            input: 'text',
            inputValue: row.location || '',
            inputAttributes: { maxlength: 50, autocapitalize: 'off' },
            inputPlaceholder: 'Contoh: A-01-02',
            showCancelButton: true,
            confirmButtonText: 'Simpan',
            cancelButtonText: 'Batal',
            inputValidator: (value) => value.length > 50 ? 'Lokasi maksimal 50 karakter.' : undefined,
        });
        if (!result.isConfirmed) return;

        button.disabled = true;
        try {
            const data = await requestJson(
                `${app.dataset.updateUrl}/${encodeURIComponent(row.id)}/location`,
                'PUT',
                { location: result.value.trim() || null },
            );
            showNotice(data.message, 'success');
            await loadData();
        } catch (error) {
            showNotice(error.message, 'error');
            button.disabled = false;
        }
    }

    async function changeIssueStatus(button, undo = false) {
        const row = dataTable.row(button.closest('tr')).data();
        const result = await window.Swal.fire({
            title: undo ? 'Batalkan pengeluaran?' : 'Keluarkan roll foam?',
            text: `${row.foam_code} · Lot ${row.lot_looper || '-'}`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: undo ? 'Ya, kembalikan' : 'Ya, keluarkan',
            cancelButtonText: 'Batal',
            confirmButtonColor: undo ? '#465fff' : '#d92d20',
        });
        if (!result.isConfirmed) return;

        button.disabled = true;
        const baseUrl = undo ? app.dataset.undoIssueUrl : app.dataset.issueUrl;
        const actionPath = undo ? 'undo-issue' : 'issue';
        try {
            const data = await requestJson(
                `${baseUrl}/${encodeURIComponent(row.id)}/${actionPath}`,
                'POST',
            );
            showNotice(data.message, 'success');
            await loadData();
        } catch (error) {
            showNotice(error.message, 'error');
            button.disabled = false;
        }
    }

    function renderMovements(movements) {
        const typeLabels = {
            in: 'Masuk',
            out: 'Keluar',
            reverse: 'Pembatalan',
            adjustment: 'Penyesuaian',
        };
        const rows = movements.map((movement) => `<tr class="border-b border-gray-100 dark:border-gray-800">
            <td class="whitespace-nowrap px-4 py-3 text-gray-800 dark:text-white/90">${escapeHtml(movement.created_at || '-')}</td>
            <td class="whitespace-nowrap px-4 py-3 text-gray-800 dark:text-white/90">${typeLabels[movement.type] || escapeHtml(movement.type)}</td>
            <td class="whitespace-nowrap px-4 py-3 text-gray-800 dark:text-white/90">${formatNumber(movement.qty)}</td>
            <td class="whitespace-nowrap px-4 py-3 text-gray-800 dark:text-white/90">${formatNumber(movement.qty_before)}</td>
            <td class="whitespace-nowrap px-4 py-3 text-gray-800 dark:text-white/90">${formatNumber(movement.qty_after)}</td>
            <td class="px-4 py-3 text-gray-800 dark:text-white/90">${escapeHtml(movement.reference_label || '-')}</td>
            <td class="whitespace-nowrap px-4 py-3 text-gray-800 dark:text-white/90">${escapeHtml(movement.user || '-')}</td>
            <td class="min-w-48 px-4 py-3 text-gray-500 dark:text-gray-400">${escapeHtml(movement.note || '-')}</td>
        </tr>`).join('');

        return `<div class="custom-scrollbar overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-800">
            <table class="w-full min-w-[1050px] text-left text-sm">
                <thead class="bg-gray-50 dark:bg-gray-800/60">
                    <tr class="border-b border-gray-200 dark:border-gray-700">
                        <th class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Waktu</th>
                        <th class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Tipe</th>
                        <th class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Qty</th>
                        <th class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Sebelum</th>
                        <th class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Sesudah</th>
                        <th class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Referensi</th>
                        <th class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">User</th>
                        <th class="whitespace-nowrap px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Catatan</th>
                    </tr>
                </thead>
                <tbody>${rows || '<tr><td colspan="8" class="px-4 py-5 text-center text-gray-500 dark:text-gray-400">Belum ada riwayat pergerakan stok.</td></tr>'}</tbody>
            </table>
        </div>`;
    }

    function closeMovementsModal() {
        movementRequestSequence += 1;
        movementsModal.classList.add('hidden');
        movementsModal.classList.remove('flex');
        document.body.style.overflow = previousBodyOverflow;
    }

    async function showMovements(button) {
        const row = dataTable.row(button.closest('tr')).data();
        const requestSequence = ++movementRequestSequence;
        if (movementsModal.classList.contains('hidden')) {
            previousBodyOverflow = document.body.style.overflow;
        }
        movementsSubtitle.textContent = `${row.foam_code} · Lot Looper ${row.lot_looper || '-'} · Lot Foaming ${row.lot_foaming}`;
        movementsContent.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-400">Memuat riwayat stok...</p>';
        movementsModal.classList.remove('hidden');
        movementsModal.classList.add('flex');
        document.body.style.overflow = 'hidden';
        movementsClose.focus();

        try {
            const data = await requestJson(
                `${app.dataset.movementsUrl}/${encodeURIComponent(row.id)}/movements`,
            );
            if (requestSequence === movementRequestSequence && !movementsModal.classList.contains('hidden')) {
                movementsContent.innerHTML = renderMovements(data.movements);
            }
        } catch (error) {
            if (requestSequence === movementRequestSequence && !movementsModal.classList.contains('hidden')) {
                movementsContent.innerHTML = `<p class="text-sm text-error-600 dark:text-error-400">${escapeHtml(error.message)}</p>`;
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
        statusInput.value = '';
        foamCodeInput.value = '';
        lotFoamingInput.value = '';
        void loadData();
    });

    table.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;

        const locationButton = event.target.closest('[data-warehouse-foam-location]');
        const issueButton = event.target.closest('[data-warehouse-foam-issue]');
        const undoButton = event.target.closest('[data-warehouse-foam-undo]');
        const movementsButton = event.target.closest('[data-warehouse-foam-movements]');
        if (locationButton instanceof HTMLButtonElement) void saveLocation(locationButton);
        if (issueButton instanceof HTMLButtonElement) void changeIssueStatus(issueButton);
        if (undoButton instanceof HTMLButtonElement) void changeIssueStatus(undoButton, true);
        if (movementsButton instanceof HTMLButtonElement) void showMovements(movementsButton);
    });

    movementsModal.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        if (event.target === movementsModal || event.target.closest('[data-close-warehouse-foam-movements]')) {
            closeMovementsModal();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !movementsModal.classList.contains('hidden')) {
            closeMovementsModal();
        }
    });

    void loadData();
});
