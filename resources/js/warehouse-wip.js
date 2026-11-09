import DataTable from 'datatables.net';
import '../css/data-tables.css';
import { configureColumnFilters, initializeColumnFilters } from './datatable-column-filter';

document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('warehouse-wip-app');
    if (!app) return;

    const csrfToken = document.getElementById('warehouse-wip-csrf').value;
    const filterForm = document.getElementById('warehouse-wip-filter');
    const startDateInput = document.getElementById('warehouse-wip-start-date');
    const endDateInput = document.getElementById('warehouse-wip-end-date');
    const statusInput = document.getElementById('warehouse-wip-status');
    const wipCodeInput = document.getElementById('warehouse-wip-code');
    const lotInput = document.getElementById('warehouse-wip-lot');
    const showCancelledInput = document.getElementById('warehouse-wip-show-cancelled');
    const notice = document.getElementById('warehouse-wip-notice');
    const table = document.getElementById('warehouse-wip-table');
    const availableRolls = document.getElementById('warehouse-wip-available-rolls');
    const availableQty = document.getElementById('warehouse-wip-available-qty');
    const exhaustedRolls = document.getElementById('warehouse-wip-exhausted-rolls');
    const exportLink = document.getElementById('warehouse-wip-export');
    const pdfLink = document.getElementById('warehouse-wip-pdf');
    const movementsModal = document.getElementById('warehouse-wip-movements-modal');
    const movementsSubtitle = document.getElementById('warehouse-wip-movements-subtitle');
    const movementsContent = document.getElementById('warehouse-wip-movements-content');
    const closeModalButton = movementsModal.querySelector('[data-close-warehouse-wip-modal]');
    const canUpdate = app.dataset.canUpdate === '1';
    let movementRequestSequence = 0;
    let previousBodyOverflow = '';

    document.querySelectorAll('#warehouse-wip-app [data-date-filter]').forEach((input) => {
        if (typeof window.flatpickr === 'function') {
            window.flatpickr(input, {
                dateFormat: 'Y-m-d',
                allowInput: true,
                disableMobile: true,
                onReady: (_, __, picker) => {
                    const inputId = input.id || input.name;
                    if (!inputId) return;

                    const fieldLabel = input.labels?.[0]?.textContent?.trim() || input.name;
                    const month = picker.calendarContainer.querySelector('.flatpickr-monthDropdown-months');
                    const year = picker.calendarContainer.querySelector('.numInput.cur-year');
                    if (month) {
                        month.id = `${inputId}-calendar-month`;
                        month.setAttribute('aria-label', `Bulan kalender ${fieldLabel}`);
                    }
                    if (year) {
                        year.id = `${inputId}-calendar-year`;
                        year.setAttribute('aria-label', `Tahun kalender ${fieldLabel}`);
                    }
                },
            });
        }
    });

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
                    const editButton = canUpdate
                        ? `<button type="button" data-warehouse-wip-location="${escapeHtml(row.id)}" class="rounded-lg border border-gray-200 px-2.5 py-1 text-xs font-medium text-brand-600 hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800">Ubah Lokasi</button>`
                        : '';

                    return `<div class="flex items-center gap-2"><span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>${editButton}</div>`;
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
                data: null,
                orderable: false,
                searchable: false,
                render: (value, type, row) => type === 'display'
                    ? `<button type="button" data-warehouse-wip-movements="${escapeHtml(row.id)}" class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs font-medium text-brand-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800" aria-label="Riwayat WIP"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 8v4l2.5 1.5M21 12a9 9 0 1 1-2.64-6.36M21 4v5h-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Riwayat</span></button>`
                    : '',
            },
        ],
        autoWidth: false,
        scrollX: true,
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

    function currentFilters() {
        return {
            start_date: startDateInput.value.trim(),
            end_date: endDateInput.value.trim(),
            status: statusInput.value,
            wip_code: wipCodeInput.value.trim(),
            lot_production: lotInput.value.trim(),
            show_cancelled: showCancelledInput.checked ? '1' : '',
        };
    }

    function queryString(filters) {
        const query = new URLSearchParams();
        Object.entries(filters).forEach(([key, value]) => {
            if (value) query.set(key, value);
        });

        return query.toString();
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

    function updateExportLinks(filters) {
        const query = queryString(filters);
        [exportLink, pdfLink].forEach((link) => {
            if (link) link.href = `${link.href.split('?')[0]}${query ? `?${query}` : ''}`;
        });
    }

    async function loadData() {
        const filters = currentFilters();
        const query = queryString(filters);
        try {
            const response = await requestJson(`${app.dataset.dataUrl}${query ? `?${query}` : ''}`);
            dataTable.clear();
            dataTable.rows.add(response.items.map((item) => ({ ...item, DT_RowId: `warehouse-wip-${item.id}` })));
            dataTable.draw();
            availableRolls.textContent = formatNumber(response.summary.available_rolls);
            availableQty.textContent = `${formatNumber(response.summary.available_qty)} m`;
            exhaustedRolls.textContent = formatNumber(response.summary.exhausted_rolls);
            updateExportLinks(filters);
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

    function closeMovements() {
        movementRequestSequence += 1;
        movementsModal.classList.add('hidden');
        movementsModal.classList.remove('flex');
        document.body.style.overflow = previousBodyOverflow;
    }

    filterForm.addEventListener('submit', (event) => {
        event.preventDefault();
        loadData();
    });

    document.getElementById('warehouse-wip-reset').addEventListener('click', () => {
        filterForm.reset();
        startDateInput._flatpickr?.clear();
        endDateInput._flatpickr?.clear();
        loadData();
    });

    table.addEventListener('click', (event) => {
        const locationButton = event.target.closest('[data-warehouse-wip-location]');
        if (locationButton) {
            changeLocation(locationButton.dataset.warehouseWipLocation);
            return;
        }
        const movementButton = event.target.closest('[data-warehouse-wip-movements]');
        if (movementButton) openMovements(movementButton.dataset.warehouseWipMovements);
    });

    closeModalButton.addEventListener('click', closeMovements);
    movementsModal.addEventListener('click', (event) => {
        if (event.target === movementsModal) closeMovements();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !movementsModal.classList.contains('hidden')) closeMovements();
    });

    loadData();
});
