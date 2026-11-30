import DataTable from 'datatables.net';
import '../css/data-tables.css';
import { configureColumnFilters, initializeColumnFilters } from './datatable-column-filter';
import { initializeStockFilterSegments } from './stock-filter-segment';
import { withPageFilters } from './warehouse-query-filters';
import { chooseWarehouseStockAction, promptWarehouseStockCorrection, warehouseGearIcon } from './warehouse-stock-actions';

document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('warehouse-scrim-app');
    if (!app) return;
    initializeStockFilterSegments(app);

    const csrfToken = document.getElementById('warehouse-scrim-csrf').value;
    const notice = document.getElementById('warehouse-scrim-notice');
    const table = document.getElementById('warehouse-scrim-table');
    const availableCount = document.getElementById('warehouse-scrim-available-count');
    const availableQty = document.getElementById('warehouse-scrim-available-qty');
    const exhaustedCount = document.getElementById('warehouse-scrim-exhausted-count');
    const canUpdate = app.dataset.canUpdate === '1';
    const movementsModal = document.getElementById('warehouse-scrim-movements-modal');
    const movementsSubtitle = document.getElementById('warehouse-scrim-movements-subtitle');
    const movementsRows = document.getElementById('warehouse-scrim-movements-rows');
    const movementsEmpty = document.getElementById('warehouse-scrim-movements-empty');

    configureColumnFilters(table, {});
    const dataTable = new DataTable(table, {
        data: [],
        columns: [
            { data: null, orderable: false, searchable: false, render: () => '' },
            {
                data: 'scrim_code',
                render: (value, type) => type === 'display'
                    ? `<span class="font-medium text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>`
                    : value,
            },
            {
                data: 'scrim_type',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>`
                    : value,
            },
            { data: 'scrim_width', render: (value, type) => type === 'display' ? (value === null ? '-' : formatNumber(value)) : Number(value || 0) },
            {
                data: 'lot_production',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>`
                    : value || '',
            },
            {
                data: 'roll_no',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>`
                    : value || '',
            },
            { data: 'qty', render: (value, type) => type === 'display' ? formatNumber(value) : Number(value) },
            {
                data: 'qty_remaining',
                render: (value, type, row) => type === 'display'
                    ? `<div class="flex items-center gap-2"><span class="text-gray-800 dark:text-white/90">${formatNumber(value)}</span>${row.is_partial ? '<span class="inline-flex rounded-full bg-warning-50 px-2 py-0.5 text-[10px] font-medium text-warning-700 dark:bg-warning-500/15 dark:text-warning-400">Sisa</span>' : ''}</div>`
                    : Number(value),
            },
            {
                data: 'location',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>`
                    : value || '',
            },
            {
                data: 'status',
                render: (value, type) => {
                    if (type !== 'display') return value;

                    return value === 'in_stock'
                        ? '<span class="inline-flex rounded-full bg-success-50 px-2.5 py-1 text-xs font-medium text-success-700 dark:bg-success-500/15 dark:text-success-400">Tersedia</span>'
                        : '<span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-300">Habis</span>';
                },
            },
            {
                data: 'received_at',
                render: (value, type, row) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(row.received_at_display)}</span>`
                    : Number(value),
            },
            {
                data: 'source',
                render: (value, type, row) => type === 'display'
                    ? value === 'auto_scan'
                        ? `<span title="Join Foam #${escapeHtml(row.auto_ref || '-')}" class="inline-flex rounded-full bg-warning-50 px-2.5 py-1 text-xs font-medium text-warning-700 dark:bg-warning-500/15 dark:text-warning-400">${row.completed_at ? 'Auto (dilengkapi)' : 'Auto'}</span>`
                        : '<span class="text-gray-600 dark:text-gray-400">Manual</span>'
                    : value,
            },
            {
                data: null,
                orderable: false,
                searchable: false,
                render: (value, type, row) => {
                    if (type !== 'display') return '';
                    const completeAction = canUpdate && row.source === 'auto_scan' && !row.completed_at
                        ? `<button type="button" data-warehouse-scrim-complete="${escapeHtml(row.id)}" class="inline-flex h-8 items-center rounded-lg border border-warning-200 px-2 text-xs font-medium text-warning-700 hover:bg-warning-50 dark:border-warning-500/30 dark:text-warning-400" title="Lengkapi data auto">Lengkapi</button>`
                        : '';
                    const manageButton = canUpdate
                        ? `<button type="button" data-warehouse-scrim-manage="${escapeHtml(row.id)}" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-200 text-brand-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800" title="Kelola stok scrim" aria-label="Kelola stok scrim">${warehouseGearIcon}</button>`
                        : '';
                    const movementsButton = `<button type="button" data-warehouse-scrim-movements="${escapeHtml(row.id)}" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-200 text-brand-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800" title="Riwayat stok scrim" aria-label="Riwayat stok scrim"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 8v4l2.5 1.5M21 12a9 9 0 1 1-2.64-6.36M21 4v5h-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg></button>`;

                    return `<div class="flex items-center gap-1 whitespace-nowrap">${completeAction}${manageButton}${movementsButton}</div>`;
                },
            },
        ],
        autoWidth: false,
        order: [[10, 'desc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        layout: {
            topStart: 'pageLength',
            topEnd: 'search',
            bottomStart: 'info',
            bottomEnd: 'paging',
        },
        language: {
            emptyTable: 'Belum ada data warehouse scrim.',
            info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ data',
            infoEmpty: 'Menampilkan 0 sampai 0 dari 0 data',
            infoFiltered: '(disaring dari _MAX_ total data)',
            lengthMenu: 'Tampilkan _MENU_ data',
            search: 'Cari:',
            zeroRecords: 'Data yang dicari tidak ditemukan.',
            paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
        },
        columnDefs: [
            { targets: [0, 12], orderable: false, searchable: false },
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

    async function openMovements(button) {
        const url = app.dataset.movementsUrl.replace('__ID__', encodeURIComponent(button.dataset.warehouseScrimMovements));
        button.disabled = true;
        try {
            const data = await requestJson(url);
            movementsSubtitle.textContent = `${data.roll.scrim_code} · ${data.roll.label}`;
            movementsRows.innerHTML = data.movements.map((movement) => `
                <tr>
                    <td class="whitespace-nowrap px-4 py-3 text-sm text-gray-500 dark:text-gray-400">${escapeHtml(movement.created_at)}</td>
                    <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(movement.type)}</td>
                    <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${formatNumber(movement.qty)}</td>
                    <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${formatNumber(movement.qty_before)}</td>
                    <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${formatNumber(movement.qty_after)}</td>
                    <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(movement.reference)}</td>
                    <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(movement.user)}</td>
                    <td class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">${escapeHtml(movement.note)}</td>
                </tr>
            `).join('');
            movementsEmpty.classList.toggle('hidden', data.movements.length > 0);
            movementsModal.classList.remove('hidden');
            movementsModal.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        } catch (error) {
            showNotice(error.message);
        } finally {
            button.disabled = false;
        }
    }

    function closeMovements() {
        movementsModal.classList.add('hidden');
        movementsModal.classList.remove('flex');
        document.body.classList.remove('overflow-hidden');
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

    function showNotice(message, type = 'error') {
        notice.textContent = message;
        notice.className = type === 'success'
            ? 'mb-5 rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400'
            : 'mb-5 rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400';
    }

    async function loadData() {
        try {
            const data = await requestJson(withPageFilters(app.dataset.dataUrl));
            const exportLink = document.getElementById('warehouse-scrim-export');
            const pdfLink = document.getElementById('warehouse-scrim-pdf');
            if (exportLink) exportLink.href = withPageFilters(exportLink.href);
            if (pdfLink) pdfLink.href = withPageFilters(pdfLink.href);
            dataTable.clear().rows.add(data.items).draw();
            dataTable.columns.adjust();
            availableCount.textContent = formatNumber(data.summary.available_count);
            availableQty.textContent = formatNumber(data.summary.available_qty);
            exhaustedCount.textContent = formatNumber(data.summary.exhausted_count);
            notice.classList.add('hidden');
        } catch (error) {
            showNotice(error.message);
        }
    }

    async function updateLocation(button) {
        const row = dataTable.row(button.closest('tr')).data();
        if (!row) return;

        const result = await window.Swal.fire({
            title: 'Ubah lokasi scrim',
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
                `${app.dataset.locationUrl}/${encodeURIComponent(row.id)}/location`,
                'PUT',
                { location: result.value.trim() || null },
            );
            showNotice(data.message, 'success');
            await loadData();
        } catch (error) {
            showNotice(error.message);
            button.disabled = false;
        }
    }

    async function completeAuto(button) {
        const row = dataTable.row(button.closest('tr')).data();
        if (!row || !window.Swal?.fire) return;

        const result = await window.Swal.fire({
            title: 'Lengkapi stok Scrim',
            input: 'text',
            inputValue: row.lot_production || '',
            inputAttributes: { maxlength: 255, autocapitalize: 'off' },
            inputPlaceholder: 'Lot Production',
            inputValidator: (value) => String(value ?? '').trim() ? undefined : 'Lot Production wajib diisi.',
            showCancelButton: true,
            confirmButtonText: 'Simpan',
            cancelButtonText: 'Batal',
        });
        if (!result.isConfirmed) return;

        button.disabled = true;
        try {
            const response = await requestJson(
                `${app.dataset.completeUrl}/${encodeURIComponent(row.id)}/complete-auto`,
                'PUT',
                { lot_production: result.value.trim() },
            );
            showNotice(response.message, 'success');
            await loadData();
        } catch (error) {
            showNotice(error.message);
            button.disabled = false;
        }
    }

    async function manageStock(button) {
        const row = dataTable.row(button.closest('tr')).data();
        if (!row) return;
        try {
            const action = await chooseWarehouseStockAction(`${row.scrim_code} · ${row.scrim_type} · ${row.lot_production} · sisa ${formatNumber(row.qty_remaining)} m`);
            if (action === 'location') {
                await updateLocation(button);
                return;
            }
            if (action !== 'correct') return;

            const correction = await promptWarehouseStockCorrection(
                `${row.scrim_code} · ${row.lot_production} · sisa ${formatNumber(row.qty_remaining)} m`,
                row.qty_remaining,
                row.qty,
            );
            if (!correction) return;
            const result = await requestJson(`${app.dataset.adjustUrl}/${encodeURIComponent(row.id)}/adjust`, 'POST', correction);
            showNotice(result.message, 'success');
            await loadData();
        } catch (error) {
            showNotice(error.message);
        }
    }

    table.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const completeButton = event.target.closest('[data-warehouse-scrim-complete]');
        if (completeButton instanceof HTMLButtonElement) {
            void completeAuto(completeButton);
            return;
        }
        const manageButton = event.target.closest('[data-warehouse-scrim-manage]');
        if (manageButton instanceof HTMLButtonElement) {
            void manageStock(manageButton);
            return;
        }
        const movementsButton = event.target.closest('[data-warehouse-scrim-movements]');
        if (movementsButton instanceof HTMLButtonElement) {
            void openMovements(movementsButton);
            return;
        }
    });

    document.getElementById('close-warehouse-scrim-movements').addEventListener('click', closeMovements);
    movementsModal.addEventListener('click', (event) => {
        if (event.target === movementsModal) closeMovements();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !movementsModal.classList.contains('hidden')) closeMovements();
    });

    void loadData();
});
