import DataTable from 'datatables.net';
import '../css/data-tables.css';
import { configureColumnFilters, initializeColumnFilters } from './datatable-column-filter';

document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('warehouse-fabric-app');
    if (!app) return;

    const csrfToken = document.getElementById('warehouse-fabric-csrf').value;
    const filterForm = document.getElementById('warehouse-fabric-filter');
    const startDateInput = document.getElementById('warehouse-fabric-start-date');
    const endDateInput = document.getElementById('warehouse-fabric-end-date');
    const statusInput = document.getElementById('warehouse-fabric-status');
    const fabricCodeInput = document.getElementById('warehouse-fabric-code');
    const colorInput = document.getElementById('warehouse-fabric-color');
    const lotProductionInput = document.getElementById('warehouse-fabric-lot-production');
    const resetButton = document.getElementById('warehouse-fabric-reset');
    const notice = document.getElementById('warehouse-fabric-notice');
    const table = document.getElementById('warehouse-fabric-table');
    const availableCount = document.getElementById('warehouse-fabric-available-count');
    const availableQty = document.getElementById('warehouse-fabric-available-qty');
    const exhaustedCount = document.getElementById('warehouse-fabric-exhausted-count');
    const exportLink = document.getElementById('warehouse-fabric-export');
    const movementsModal = document.getElementById('warehouse-fabric-movements-modal');
    const movementsSubtitle = document.getElementById('warehouse-fabric-movements-subtitle');
    const movementsRows = document.getElementById('warehouse-fabric-movements-rows');
    const movementsEmpty = document.getElementById('warehouse-fabric-movements-empty');
    const closeMovementsButton = document.getElementById('close-warehouse-fabric-movements');

    configureColumnFilters(table, {});
    const dataTable = new DataTable(table, {
        data: [],
        columns: [
            { data: null, orderable: false, searchable: false, render: () => '' },
            { data: 'fabric_code', render: (value, type) => type === 'display' ? `<span class="font-medium text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>` : value },
            { data: 'fabric', render: (value, type) => type === 'display' ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>` : value },
            { data: 'color', render: (value, type) => type === 'display' ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>` : value },
            { data: 'lot_production', render: (value, type) => type === 'display' ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>` : value },
            { data: 'roll_no', render: (value, type) => type === 'display' ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>` : value || '' },
            { data: 'qty', render: (value, type) => type === 'display' ? formatNumber(value) : Number(value) },
            {
                data: 'qty_remaining',
                render: (value, type, row) => type === 'display'
                    ? `<div class="flex items-center gap-2"><span class="text-gray-800 dark:text-white/90">${formatNumber(value)}</span>${row.is_partial ? '<span class="inline-flex rounded-full bg-warning-50 px-2 py-0.5 text-[10px] font-medium text-warning-700 dark:bg-warning-500/15 dark:text-warning-400">Sisa</span>' : ''}</div>`
                    : Number(value),
            },
            { data: 'location', render: (value, type) => type === 'display' ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>` : value || '' },
            {
                data: 'status',
                render: (value, type) => {
                    if (type !== 'display') return value;
                    return value === 'in_stock'
                        ? '<span class="inline-flex rounded-full bg-success-50 px-2.5 py-1 text-xs font-medium text-success-700 dark:bg-success-500/15 dark:text-success-400">Tersedia</span>'
                        : '<span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-300">Habis</span>';
                },
            },
            { data: 'received_at', render: (value, type, row) => type === 'display' ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(row.received_at_display)}</span>` : Number(value) },
            {
                data: null,
                orderable: false,
                searchable: false,
                render: (value, type, row) => type === 'display'
                    ? `<div class="flex items-center gap-2"><button type="button" data-warehouse-fabric-location="${escapeHtml(row.id)}" class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium text-brand-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800">Ubah Lokasi</button><button type="button" data-warehouse-fabric-movements="${escapeHtml(row.id)}" class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium text-brand-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800">Riwayat</button></div>`
                    : '',
            },
        ],
        autoWidth: false,
        scrollX: true,
        order: [[10, 'desc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        layout: { topStart: 'pageLength', topEnd: 'search', bottomStart: 'info', bottomEnd: 'paging' },
        language: {
            emptyTable: 'Belum ada data warehouse fabric.',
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
            status: statusInput.value,
            fabric_code: fabricCodeInput.value.trim(),
            color: colorInput.value.trim(),
            lot_production: lotProductionInput.value.trim(),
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

    function showNotice(message, type = 'error') {
        notice.textContent = message;
        notice.className = type === 'success'
            ? 'mb-5 rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400'
            : 'mb-5 rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400';
    }

    async function loadData() {
        const query = queryString(currentFilters());
        try {
            const data = await requestJson(query ? `${app.dataset.dataUrl}?${query}` : app.dataset.dataUrl);
            dataTable.clear().rows.add(data.items).draw();
            availableCount.textContent = formatNumber(data.summary.available_count);
            availableQty.textContent = formatNumber(data.summary.available_qty);
            exhaustedCount.textContent = formatNumber(data.summary.exhausted_count);
            exportLink.href = query ? `${app.dataset.exportUrl}?${query}` : app.dataset.exportUrl;
            const pdfLink = document.getElementById('warehouse-fabric-pdf');
            if (pdfLink) {
                pdfLink.href = query ? `${pdfLink.dataset.reportPdfUrl}?${query}` : pdfLink.dataset.reportPdfUrl;
            }
            notice.classList.add('hidden');
        } catch (error) {
            showNotice(error.message);
        }
    }

    async function updateLocation(button) {
        const row = dataTable.row(button.closest('tr')).data();
        if (!row) return;
        if (!window.Swal) {
            showNotice('SweetAlert2 tidak tersedia untuk mengubah lokasi.');
            return;
        }

        const result = await window.Swal.fire({
            title: 'Ubah lokasi fabric',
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
            const data = await requestJson(`${app.dataset.locationUrl}/${encodeURIComponent(row.id)}/location`, 'PUT', {
                location: result.value.trim() || null,
            });
            const index = dataTable.row(button.closest('tr')).index();
            const item = dataTable.row(index).data();
            item.location = data.item.location;
            dataTable.row(index).data(item).draw(false);
            showNotice(data.message, 'success');
        } catch (error) {
            showNotice(error.message);
        } finally {
            button.disabled = false;
        }
    }

    async function openMovements(button) {
        const url = app.dataset.movementsUrl.replace('__ID__', encodeURIComponent(button.dataset.warehouseFabricMovements));
        button.disabled = true;
        try {
            const data = await requestJson(url);
            movementsSubtitle.textContent = `${data.roll.fabric_code} · ${data.roll.fabric} · ${data.roll.color} · ${data.roll.label}`;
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
                </tr>`).join('');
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
        fabricCodeInput.value = '';
        colorInput.value = '';
        lotProductionInput.value = '';
        void loadData();
    });
    table.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const locationButton = event.target.closest('[data-warehouse-fabric-location]');
        if (locationButton instanceof HTMLButtonElement) {
            void updateLocation(locationButton);
            return;
        }
        const movementsButton = event.target.closest('[data-warehouse-fabric-movements]');
        if (movementsButton instanceof HTMLButtonElement) void openMovements(movementsButton);
    });
    closeMovementsButton.addEventListener('click', closeMovements);
    movementsModal.addEventListener('click', (event) => {
        if (event.target === movementsModal) closeMovements();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !movementsModal.classList.contains('hidden')) closeMovements();
    });

    void loadData();
});
