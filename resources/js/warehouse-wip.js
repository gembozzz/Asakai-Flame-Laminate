import DataTable from 'datatables.net';
import '../css/data-tables.css';
import { configureColumnFilters, initializeColumnFilters } from './datatable-column-filter';
import { initializeStockFilterSegments } from './stock-filter-segment';
import { withPageFilters } from './warehouse-query-filters';
import { chooseWarehouseStockAction, promptWarehouseStockCorrection, warehouseGearIcon } from './warehouse-stock-actions';

document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('warehouse-wip-app');
    if (!app) return;
    initializeStockFilterSegments(app);

    const csrfToken = document.getElementById('warehouse-wip-csrf').value;
    const notice = document.getElementById('warehouse-wip-notice');
    const table = document.getElementById('warehouse-wip-table');
    const availableRolls = document.getElementById('warehouse-wip-available-rolls');
    const availableQty = document.getElementById('warehouse-wip-available-qty');
    const exhaustedRolls = document.getElementById('warehouse-wip-exhausted-rolls');
    const autoLots = document.getElementById('warehouse-wip-auto-lots');
    const movementsModal = document.getElementById('warehouse-wip-movements-modal');
    const movementsSubtitle = document.getElementById('warehouse-wip-movements-subtitle');
    const movementsContent = document.getElementById('warehouse-wip-movements-content');
    const materialsModal = document.getElementById('warehouse-wip-materials-modal');
    const materialsSubtitle = document.getElementById('warehouse-wip-materials-subtitle');
    const materialsContent = document.getElementById('warehouse-wip-materials-content');
    const closeModalButton = movementsModal.querySelector('[data-close-warehouse-wip-modal]');
    const closeMaterialsButton = materialsModal.querySelector('[data-close-warehouse-wip-materials]');
    const canUpdate = app.dataset.canUpdate === '1';
    let movementRequestSequence = 0;
    let materialsRequestSequence = 0;
    let previousBodyOverflow = '';

    configureColumnFilters(table, {});
    const dataTable = new DataTable(table, {
        data: [],
        rowId: 'DT_RowId',
        columns: [
            { data: null, orderable: false, searchable: false, render: () => '' },
            {
                data: 'wip_code',
                render: (value, type) => type === 'display'
                    ? `<span class="font-medium text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>`
                    : value,
            },
            {
                data: 'roll_no',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">Roll #${formatNumber(value)}</span>`
                    : Number(value),
            },
            {
                data: 'qty',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${formatNumber(value)} m</span>`
                    : Number(value),
            },
            {
                data: 'qty_remaining',
                render: (value, type, row) => {
                    if (type !== 'display') return Number(value);
                    const partial = row.is_partial
                        ? '<span class="inline-flex rounded-full bg-warning-50 px-2 py-0.5 text-[10px] font-medium text-warning-700 dark:bg-warning-500/15 dark:text-warning-400">Sisa</span>'
                        : '';

                    return `<div class="flex items-center gap-2"><span class="text-gray-800 dark:text-white/90">${formatNumber(value)} m</span>${partial}</div>`;
                },
            },
            {
                data: 'lot_production',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>`
                    : value || '',
            },
            {
                data: 'schwip_id',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>`
                    : value || '',
            },
            {
                data: 'location',
                render: (value, type, row) => {
                    if (type !== 'display') return value || '';
                    const completeButton = canUpdate && row.source === 'auto_scan' && !row.completed_at
                        ? `<button type="button" data-warehouse-wip-complete="${escapeHtml(row.id)}" class="inline-flex h-8 items-center rounded-lg border border-warning-200 px-2 text-xs font-medium text-warning-700 hover:bg-warning-50 dark:border-warning-500/30 dark:text-warning-400">Lengkapi</button>`
                        : '';
                    return `<div class="flex items-center gap-2"><span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>${completeButton}</div>`;
                },
            },
            {
                data: 'status',
                render: (value, type) => {
                    if (type !== 'display') return value;
                    if (value === 'cancelled') {
                        return '<span class="inline-flex rounded-full bg-error-50 px-2.5 py-1 text-xs font-medium text-error-700 dark:bg-error-500/15 dark:text-error-400">Dibatalkan</span>';
                    }

                    return value === 'in_stock'
                        ? '<span class="inline-flex rounded-full bg-success-50 px-2.5 py-1 text-xs font-medium text-success-700 dark:bg-success-500/15 dark:text-success-400">Tersedia</span>'
                        : '<span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-300">Habis</span>';
                },
            },
            {
                data: 'produced_at',
                render: (value, type, row) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(row.produced_at_display)}</span>`
                    : Number(value),
            },
            {
                data: 'source',
                render: (value, type, row) => type === 'display'
                    ? value === 'auto_scan'
                        ? `<span title="${escapeHtml(row.auto_reference_label || `Join #${row.auto_ref || '-'}`)}" class="inline-flex rounded-full bg-warning-50 px-2.5 py-1 text-xs font-medium text-warning-700 dark:bg-warning-500/15 dark:text-warning-400">${row.completed_at ? 'Auto (dilengkapi)' : 'Auto'}</span>`
                        : '<span class="text-gray-600 dark:text-gray-400">Manual</span>'
                    : value,
            },
            {
                data: null,
                orderable: false,
                searchable: false,
                render: (value, type, row) => type === 'display'
                    ? `<div class="inline-flex items-center gap-1">
                        <button type="button" data-warehouse-wip-materials="${escapeHtml(row.id)}" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-gray-200 text-brand-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800" title="Material WIP" aria-label="Material WIP">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5ZM3 12l9 5 9-5M3 16l9 5 9-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                        <button type="button" data-warehouse-wip-movements="${escapeHtml(row.id)}" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-gray-200 text-brand-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800" title="Riwayat WIP" aria-label="Riwayat WIP">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 8v4l2.5 1.5M21 12a9 9 0 1 1-2.64-6.36M21 4v5h-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                        ${canUpdate && row.status !== 'cancelled' ? `<button type="button" data-warehouse-wip-manage="${escapeHtml(row.id)}" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-gray-200 text-brand-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800" title="Kelola stok WIP" aria-label="Kelola stok WIP">${warehouseGearIcon}</button>` : ''}
                    </div>`
                    : '',
            },
        ],
        autoWidth: false,
        order: [[9, 'desc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        layout: { topStart: 'pageLength', topEnd: 'search', bottomStart: 'info', bottomEnd: 'paging' },
        language: {
            emptyTable: 'Belum ada data Warehouse WIP.',
            info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ data',
            infoEmpty: 'Menampilkan 0 sampai 0 dari 0 data',
            infoFiltered: '(disaring dari _MAX_ total data)',
            lengthMenu: 'Tampilkan _MENU_ data',
            search: 'Cari:',
            zeroRecords: 'Data yang dicari tidak ditemukan.',
            paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
        },
        columnDefs: [
            { targets: [0, 11], orderable: false, searchable: false },
            { targets: '_all', orderable: false },
        ],
        initComplete() {
            const api = this.api();
            initializeColumnFilters(table, api);
            requestAnimationFrame(() => api.columns.adjust());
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

    function formatNumber(value, maximumFractionDigits = 2) {
        return Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits });
    }

    async function requestJson(url, options = {}) {
        const response = await fetch(url, {
            ...options,
            headers: {
                Accept: 'application/json',
                ...(options.body ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken } : {}),
                ...options.headers,
            },
        });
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

    function showNotice(message, isError = true) {
        notice.textContent = message;
        notice.className = isError
            ? 'mb-5 rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400'
            : 'mb-5 rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400';
    }

    async function loadData() {
        try {
            const response = await requestJson(withPageFilters(app.dataset.dataUrl));
            const exportLink = document.getElementById('warehouse-wip-export');
            const pdfLink = document.getElementById('warehouse-wip-pdf');
            if (exportLink) exportLink.href = withPageFilters(exportLink.href);
            if (pdfLink) pdfLink.href = withPageFilters(pdfLink.href);
            dataTable.clear();
            dataTable.rows.add(response.items.map((item) => ({ ...item, DT_RowId: `warehouse-wip-${item.id}` })));
            dataTable.draw();
            dataTable.columns.adjust();
            availableRolls.textContent = formatNumber(response.summary.available_rolls);
            availableQty.textContent = `${formatNumber(response.summary.available_qty)} m`;
            exhaustedRolls.textContent = formatNumber(response.summary.exhausted_rolls);
            autoLots.textContent = formatNumber(response.summary.auto_lots);
            notice.className = 'mb-5 hidden rounded-lg border px-4 py-3 text-sm';
        } catch (error) {
            showNotice(error.message);
        }
    }

    async function changeLocation(id) {
        const row = dataTable.rows().data().toArray().find((item) => String(item.id) === String(id));
        if (!row) return;
        const result = await window.Swal.fire({
            title: 'Ubah Lokasi WIP',
            input: 'text',
            inputLabel: `${row.wip_code} · Roll #${row.roll_no}`,
            inputValue: row.location || '',
            inputAttributes: { maxlength: 50, autocapitalize: 'off' },
            showCancelButton: true,
            confirmButtonText: 'Simpan',
            cancelButtonText: 'Batal',
            inputValidator: (value) => value.length > 50 ? 'Lokasi maksimal 50 karakter.' : undefined,
        });
        if (!result.isConfirmed) return;

        try {
            const response = await requestJson(`${app.dataset.locationUrl}/${encodeURIComponent(id)}/location`, {
                method: 'PUT',
                body: JSON.stringify({ location: result.value || null }),
            });
            showNotice(response.message, false);
            await loadData();
        } catch (error) {
            showNotice(error.message);
        }
    }

    async function manageStock(button) {
        const row = dataTable.row(button.closest('tr')).data();
        if (!row) return;
        try {
            const action = await chooseWarehouseStockAction(`${row.wip_code} · Roll #${row.roll_no} · ${row.lot_production || '-'} · sisa ${formatNumber(row.qty_remaining)} m`);
            if (action === 'location') {
                await changeLocation(row.id);
                return;
            }
            if (action !== 'correct') return;

            const correction = await promptWarehouseStockCorrection(
                `${row.wip_code} · Roll #${row.roll_no} · sisa ${formatNumber(row.qty_remaining)} m`,
                row.qty_remaining,
                row.qty,
            );
            if (!correction) return;
            const response = await requestJson(`${app.dataset.adjustUrl}/${encodeURIComponent(row.id)}/adjust`, {
                method: 'POST',
                body: JSON.stringify(correction),
            });
            showNotice(response.message, false);
            await loadData();
        } catch (error) {
            showNotice(error.message);
        }
    }

    async function completeAuto(id) {
        const row = dataTable.rows().data().toArray().find((item) => String(item.id) === String(id));
        if (!row || !window.Swal?.fire) return;
        const result = await window.Swal.fire({
            title: 'Lengkapi stok WIP',
            html: `<input id="auto-wip-location" class="swal2-input" placeholder="Lokasi" value="${escapeHtml(row.location || '')}"><input id="auto-wip-date" class="swal2-input" type="date">`,
            showCancelButton: true,
            confirmButtonText: 'Simpan',
            cancelButtonText: 'Batal',
            preConfirm: () => ({
                location: document.getElementById('auto-wip-location').value || null,
                produced_at: document.getElementById('auto-wip-date').value || null,
            }),
        });
        if (!result.isConfirmed) return;
        try {
            const response = await requestJson(`${app.dataset.completeUrl}/${encodeURIComponent(row.id)}/complete-auto`, {
                method: 'PUT',
                body: JSON.stringify(result.value),
            });
            showNotice(response.message, false);
            await loadData();
        } catch (error) {
            showNotice(error.message);
        }
    }

    function renderMovements(data) {
        if (!data.movements.length) {
            return '<p class="text-sm text-gray-500 dark:text-gray-400">Belum ada riwayat pergerakan.</p>';
        }

        const rows = data.movements.map((movement) => `<tr class="border-b border-gray-100 dark:border-gray-800">
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(movement.created_at)}</td>
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(movement.type)}</td>
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${formatNumber(movement.qty)} m</td>
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${formatNumber(movement.qty_before)} → ${formatNumber(movement.qty_after)} m</td>
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(movement.reference)}</td>
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(movement.note)}</td>
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(movement.user)}</td>
        </tr>`).join('');

        return `<div class="warehouse-wip-table-scroll min-w-0"><table class="w-full min-w-[900px] whitespace-nowrap text-left">
            <thead><tr class="border-b border-gray-100 dark:border-gray-800">
                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Tanggal</th>
                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Tipe</th>
                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Qty</th>
                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Perubahan Sisa</th>
                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Referensi</th>
                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Catatan</th>
                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">User</th>
            </tr></thead><tbody>${rows}</tbody></table></div>`;
    }

    function renderMaterials(data) {
        const warnings = data.warnings.length
            ? `<div class="mb-5 rounded-xl border border-warning-200 bg-warning-50 p-4 text-sm text-warning-800 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-300">
                <p class="font-semibold">Perhatian material</p>
                <ul class="mt-2 list-inside list-disc space-y-1">${data.warnings.map((warning) => {
                    const cause = warning.type === 'shortage'
                        ? `kekurangan scrim ${formatNumber(warning.meters)} m`
                        : 'tidak ada pencatatan movement scrim';
                    return `<li>${escapeHtml(warning.foam_code_scan)} · ${escapeHtml(warning.scanned_at)}: ${cause}</li>`;
                }).join('')}</ul>
            </div>`
            : '';
        const foamRows = data.foam.map((scan) => `<tr class="border-b border-gray-100 dark:border-gray-800">
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">
                <span>${escapeHtml(scan.foam_code_scan || '-')}</span>
                ${scan.is_alt ? '<span class="ml-1 inline-flex rounded-full bg-warning-50 px-2 py-0.5 text-[10px] font-medium text-warning-700 dark:bg-warning-500/15 dark:text-warning-400">Alt</span>' : ''}
            </td>
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(scan.lot_looper || '-')}</td>
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(scan.lot_foaming || '-')}</td>
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${formatNumber(scan.aktual, 3)} m</td>
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(scan.scanned_at)}</td>
        </tr>`).join('');
        const scrimRows = data.scrim.map((roll) => `<tr class="border-b border-gray-100 dark:border-gray-800">
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(roll.scrim_code || '-')}</td>
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(roll.lot_production || '-')}</td>
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(roll.roll_no || '-')}</td>
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${formatNumber(roll.meters_used)} m</td>
            <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${roll.source_scans.map((scan) => `${escapeHtml(scan.foam_code_scan)} · ${escapeHtml(scan.scanned_at)}`).join('<br>')}</td>
        </tr>`).join('');
        const emptyMessage = data.message
            ? `<div class="mb-5 rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">${escapeHtml(data.message)}</div>`
            : '';

        return `${emptyMessage}${warnings}
            <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-sm font-medium text-gray-700 dark:border-gray-800 dark:bg-white/[0.03] dark:text-gray-300">${formatNumber(data.totals.foam_rolls)} roll foam · ${formatNumber(data.totals.foam_meters, 3)} m</div>
                <div class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-sm font-medium text-gray-700 dark:border-gray-800 dark:bg-white/[0.03] dark:text-gray-300">${formatNumber(data.totals.scrim_rolls)} roll scrim · ${formatNumber(data.totals.scrim_meters)} m</div>
                <div class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-sm font-medium text-gray-700 dark:border-gray-800 dark:bg-white/[0.03] dark:text-gray-300">Selisih catatan · ${formatNumber(data.totals.difference)} m</div>
            </div>
            <section class="mb-6">
                <h4 class="mb-3 text-base font-semibold text-gray-800 dark:text-white/90">Foam</h4>
                ${data.foam.length
                    ? `<div class="warehouse-wip-table-scroll min-w-0 rounded-xl border border-gray-100 dark:border-gray-800"><table class="w-full min-w-[700px] whitespace-nowrap text-left">
                        <thead class="sticky top-0 bg-gray-50 dark:bg-gray-800"><tr>
                            <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Foam Code</th><th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Lot Looper</th><th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Lot Foaming</th><th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Aktual (m)</th><th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Waktu Scan</th>
                        </tr></thead><tbody>${foamRows}</tbody></table></div>`
                    : '<p class="rounded-xl border border-gray-100 px-4 py-3 text-sm text-gray-500 dark:border-gray-800 dark:text-gray-400">Tidak ada data foam untuk roll ini.</p>'}
            </section>
            <section>
                <h4 class="mb-3 text-base font-semibold text-gray-800 dark:text-white/90">Scrim</h4>
                ${data.scrim.length
                    ? `<div class="warehouse-wip-table-scroll min-w-0 rounded-xl border border-gray-100 dark:border-gray-800"><table class="w-full min-w-[650px] whitespace-nowrap text-left">
                        <thead class="sticky top-0 bg-gray-50 dark:bg-gray-800"><tr>
                            <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Scrim Code</th><th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Lot Production</th><th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">No. Roll</th><th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Meter Terpakai</th><th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Scan Asal</th>
                        </tr></thead><tbody>${scrimRows}</tbody></table></div>`
                    : '<p class="rounded-xl border border-gray-100 px-4 py-3 text-sm text-gray-500 dark:border-gray-800 dark:text-gray-400">Scrim tidak tercatat untuk roll WIP ini.</p>'}
            </section>`;
    }

    async function openMovements(id) {
        const requestId = ++movementRequestSequence;
        movementsSubtitle.textContent = 'Memuat riwayat...';
        movementsContent.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-400">Memuat riwayat stok...</p>';
        previousBodyOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        movementsModal.classList.remove('hidden');
        movementsModal.classList.add('flex');
        try {
            const url = app.dataset.movementsUrl.replace('__ID__', encodeURIComponent(id));
            const response = await requestJson(url);
            if (requestId !== movementRequestSequence) return;
            movementsSubtitle.textContent = `${response.wip.wip_code} · Roll #${response.wip.roll_no} · Lot ${response.wip.lot_production}`;
            movementsContent.innerHTML = renderMovements(response);
        } catch (error) {
            if (requestId === movementRequestSequence) {
                movementsSubtitle.textContent = '';
                movementsContent.innerHTML = `<p class="text-sm text-error-600 dark:text-error-400">${escapeHtml(error.message)}</p>`;
            }
        }
    }

    async function openMaterials(id) {
        const requestId = ++materialsRequestSequence;
        materialsSubtitle.textContent = 'Memuat material...';
        materialsContent.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-400">Memuat material roll...</p>';
        previousBodyOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        materialsModal.classList.remove('hidden');
        materialsModal.classList.add('flex');
        try {
            const url = app.dataset.materialsUrl.replace('__ID__', encodeURIComponent(id));
            const response = await requestJson(url);
            if (requestId !== materialsRequestSequence) return;
            materialsSubtitle.textContent = `${response.wip.wip_code} · Roll ${response.wip.roll_no} · ${response.wip.lot_production} · ${formatNumber(response.wip.qty)} m`;
            materialsContent.innerHTML = renderMaterials(response);
        } catch (error) {
            if (requestId === materialsRequestSequence) {
                materialsSubtitle.textContent = '';
                materialsContent.innerHTML = `<p class="text-sm text-error-600 dark:text-error-400">${escapeHtml(error.message)}</p>`;
            }
        }
    }

    function closeMovements() {
        movementRequestSequence += 1;
        movementsModal.classList.add('hidden');
        movementsModal.classList.remove('flex');
        document.body.style.overflow = previousBodyOverflow;
    }

    function closeMaterials() {
        materialsRequestSequence += 1;
        materialsModal.classList.add('hidden');
        materialsModal.classList.remove('flex');
        document.body.style.overflow = previousBodyOverflow;
    }

    table.addEventListener('click', (event) => {
        const manageButton = event.target.closest('[data-warehouse-wip-manage]');
        if (manageButton) {
            manageStock(manageButton);
            return;
        }
        const completeButton = event.target.closest('[data-warehouse-wip-complete]');
        if (completeButton) {
            completeAuto(completeButton.dataset.warehouseWipComplete);
            return;
        }
        const movementButton = event.target.closest('[data-warehouse-wip-movements]');
        if (movementButton) {
            openMovements(movementButton.dataset.warehouseWipMovements);
            return;
        }
        const materialsButton = event.target.closest('[data-warehouse-wip-materials]');
        if (materialsButton) openMaterials(materialsButton.dataset.warehouseWipMaterials);
    });

    closeModalButton.addEventListener('click', closeMovements);
    movementsModal.addEventListener('click', (event) => {
        if (event.target === movementsModal) closeMovements();
    });
    closeMaterialsButton.addEventListener('click', closeMaterials);
    materialsModal.addEventListener('click', (event) => {
        if (event.target === materialsModal) closeMaterials();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !movementsModal.classList.contains('hidden')) closeMovements();
        if (event.key === 'Escape' && !materialsModal.classList.contains('hidden')) closeMaterials();
    });

    loadData();
});
