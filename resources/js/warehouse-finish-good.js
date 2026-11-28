import DataTable from 'datatables.net';
import '../css/data-tables.css';
import { configureColumnFilters, initializeColumnFilters } from './datatable-column-filter';
import { initializeStockFilterSegments, setFilterSegmentValue } from './stock-filter-segment';
import { chooseWarehouseStockAction, promptWarehouseStockCorrection, warehouseGearIcon } from './warehouse-stock-actions';

document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('warehouse-finish-good-app');
    if (!app) return;
    initializeStockFilterSegments(app);

    const csrf = document.getElementById('warehouse-finish-good-csrf').value;
    const table = document.getElementById('warehouse-finish-good-table');
    const notice = document.getElementById('warehouse-finish-good-notice');
    const form = document.getElementById('warehouse-finish-good-filters');
    const modal = document.getElementById('fg-movements-modal');
    const modalContent = document.getElementById('fg-movements-content');
    const modalSubtitle = document.getElementById('fg-movements-subtitle');
    const canQuality = app.dataset.canQuality === '1';
    const canAdjust = app.dataset.canAdjust === '1';

    configureColumnFilters(table, {});
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
    })[char]);
    const number = (value) => Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
    const icon = {
        history: '<path d="M12 8v4l2.5 1.5M21 12a9 9 0 1 1-2.64-6.36M21 4v5h-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
        quality: '<path d="m12 3 2.7 5.5 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1-4.4-4.3 6.1-.9L12 3Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>',
    };
    const iconButton = (path, title, attrs = '', disabled = false) => `<button type="button" ${attrs} ${disabled ? 'disabled' : ''} title="${esc(title)}" aria-label="${esc(title)}" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-200 text-brand-600 transition hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">${path}</svg></button>`;
    const badge = (text, tone) => `<span class="inline-flex rounded-full px-1.5 py-0.5 text-[9px] font-medium ${tone}">${esc(text)}</span>`;
    const statusBadge = (status) => {
        const values = {
            tersedia: ['Tersedia', 'bg-success-50 text-success-700 dark:bg-success-500/15 dark:text-success-400'],
            sebagian: ['Sebagian', 'bg-warning-50 text-warning-700 dark:bg-warning-500/15 dark:text-warning-400'],
            habis: ['Habis', 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300'],
        };
        const [text, tone] = values[status] || values.habis;
        return badge(text, tone);
    };
    const qualityBadge = (quality) => {
        const values = {
            ok: ['OK', 'bg-success-50 text-success-700 dark:bg-success-500/15 dark:text-success-400'],
            hold: ['Hold', 'bg-warning-50 text-warning-700 dark:bg-warning-500/15 dark:text-warning-400'],
            repair: ['Repair', 'bg-orange-50 text-orange-700 dark:bg-orange-500/15 dark:text-orange-400'],
            ng: ['NG', 'bg-error-50 text-error-700 dark:bg-error-500/15 dark:text-error-400'],
        };
        const [text, tone] = values[quality] || [quality, 'bg-gray-100 text-gray-700'];
        return badge(text, tone);
    };

    const dataTable = new DataTable(table, {
        data: [],
        columns: [
            { data: 'fg_code', render: (value, type, row) => type === 'display'
                ? `<div class="truncate font-semibold text-gray-800 dark:text-white/90">${esc(value)}${row.source_type === 'trial' ? ` ${badge('Trial', 'bg-brand-50 text-brand-700 dark:bg-brand-500/15 dark:text-brand-400')}` : ''}${Number(row.repair_count) > 0 ? ` ${badge(`Repair ${number(row.repair_count)}×`, 'bg-warning-50 text-warning-700 dark:bg-warning-500/15 dark:text-warning-400')}` : ''}</div>` : value },
            { data: null, orderable: false, searchable: false, render: () => '' },
            { data: 'production_date', render: (value) => `<span class="whitespace-nowrap text-gray-800 dark:text-white/90">${esc(value || '-')}</span>` },
            { data: 'shift', render: (value) => `<span class="text-gray-800 dark:text-white/90">${esc(value || '-')}</span>` },
            { data: 'customer', render: (value) => `<span class="block truncate text-gray-800 dark:text-white/90" title="${esc(value)}">${esc(value || '-')}</span>` },
            { data: 'fabric', render: (value) => `<span class="block truncate text-gray-800 dark:text-white/90" title="${esc(value)}">${esc(value || '-')}</span>` },
            { data: 'color', render: (value) => `<span class="block truncate text-gray-800 dark:text-white/90">${esc(value || '-')}</span>` },
            { data: 'ft', render: (value) => `<span class="whitespace-nowrap text-gray-800 dark:text-white/90">${esc(value || '-')}</span>` },
            { data: 'size_foam', render: (value) => `<span class="block truncate text-gray-800 dark:text-white/90">${esc(value || '-')}</span>` },
            { data: 'lot_fabric', render: (value) => `<span class="block truncate text-gray-800 dark:text-white/90" title="${esc(value)}">${esc(value || '-')}</span>` },
            { data: 'qty_initial', className: 'text-right whitespace-nowrap text-gray-800 dark:text-white/90', render: (value) => `${number(value)} m` },
            { data: 'qty_remaining', className: 'text-right whitespace-nowrap text-gray-800 dark:text-white/90', render: (value) => `${number(value)} m` },
            { data: 'stock_status', render: (value) => statusBadge(value) },
            { data: 'quality_status', render: (value) => qualityBadge(value) },
            { data: 'location', render: (value) => `<span class="block truncate text-gray-800 dark:text-white/90" title="${esc(value)}">${esc(value || '-')}</span>` },
            { data: null, orderable: false, searchable: false, render: (_, type, row) => {
                if (type !== 'display') return '';
                return `<div class="flex items-center justify-center gap-1">
                    ${iconButton(icon.history, 'Riwayat', `data-fg-history="${esc(row.id)}"`)}
                    ${canQuality ? iconButton(icon.quality, 'Ubah kualitas', `data-fg-quality="${esc(row.id)}"`) : ''}
                    ${canAdjust ? `<button type="button" data-fg-manage="${esc(row.id)}" title="Kelola stok" aria-label="Kelola stok" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-200 text-brand-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800">${warehouseGearIcon}</button>` : ''}
                </div>`;
            } },
        ],
        autoWidth: false,
        scrollX: true,
        pageLength: 50,
        lengthMenu: [25, 50, 100],
        order: [],
        layout: { topStart: 'pageLength', topEnd: 'search', bottomStart: 'info', bottomEnd: 'paging' },
        language: {
            emptyTable: 'Belum ada data Finish Good.',
            info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ roll',
            infoEmpty: 'Menampilkan 0 sampai 0 dari 0 roll',
            infoFiltered: '(disaring dari _MAX_ roll)',
            lengthMenu: 'Tampilkan _MENU_ roll',
            search: 'Cari tabel:',
            zeroRecords: 'Data tidak ditemukan.',
            paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
        },
        columnDefs: [{ targets: '_all', orderable: false }],
        initComplete() {
            initializeColumnFilters(table, this.api());
        },
        drawCallback() {
            const api = this.api();
            initializeColumnFilters(table, api);
            const start = api.page.info().start;
            api.rows({ page: 'current' }).nodes().each((row, index) => {
                row.cells[1].textContent = String(start + index + 1);
            });
        },
    });

    function filters() {
        return {
            start_date: document.getElementById('fg-filter-start').value,
            end_date: document.getElementById('fg-filter-end').value,
            customer: document.getElementById('fg-filter-customer').value,
            quality_status: document.getElementById('fg-filter-quality').value,
            stock_status: document.getElementById('fg-filter-stock').value,
            source_type: document.getElementById('fg-filter-source').value,
            search: document.getElementById('fg-filter-search').value.trim(),
            fabric: document.getElementById('fg-filter-fabric').value,
            color: document.getElementById('fg-filter-color').value,
        };
    }

    function queryString(values) {
        const query = new URLSearchParams();
        Object.entries(values).forEach(([key, value]) => { if (value) query.set(key, value); });
        return query.toString();
    }

    function updateExportLinks(values) {
        const query = queryString(values);
        document.getElementById('fg-export').href = `${app.dataset.exportUrl}${query ? `?${query}` : ''}`;
        document.getElementById('fg-pdf').href = `${app.dataset.pdfUrl}${query ? `?${query}` : ''}`;
    }

    function showNotice(message, error = true) {
        notice.textContent = message;
        notice.className = error
            ? 'mb-3 rounded-lg border border-error-200 bg-error-50 px-3 py-2 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400'
            : 'mb-3 rounded-lg border border-success-200 bg-success-50 px-3 py-2 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400';
    }

    async function request(url, options = {}) {
        const response = await fetch(url, {
            ...options,
            headers: {
                Accept: 'application/json',
                ...(options.body ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf } : {}),
                ...options.headers,
            },
        });
        const type = response.headers.get('content-type') || '';
        if (!type.includes('application/json')) throw new Error('Respons server tidak valid. Muat ulang halaman.');
        const data = await response.json();
        if (!response.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || data.message || 'Permintaan gagal.');
        return data;
    }

    async function loadData() {
        const activeFilters = filters();
        updateExportLinks(activeFilters);
        try {
            const response = await request(`${app.dataset.dataUrl}?${queryString(activeFilters)}`);
            dataTable.clear();
            dataTable.rows.add(response.items);
            dataTable.draw();
            notice.className = 'mb-3 hidden rounded-lg border px-3 py-2 text-sm';
        } catch (error) {
            showNotice(error.message);
        }
    }

    async function showMovements(id) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        modalContent.innerHTML = '<p class="text-sm text-gray-500">Memuat riwayat...</p>';
        try {
            const data = await request(app.dataset.movementsUrl.replace('__ID__', encodeURIComponent(id)));
            modalSubtitle.textContent = data.finish_good.fg_code;
            const items = data.finish_good.movements;
            modalContent.innerHTML = items.length ? `<div class="overflow-auto"><table class="w-full text-left text-xs"><thead class="bg-gray-50 dark:bg-gray-800"><tr><th class="p-2">Tanggal</th><th class="p-2">Tipe</th><th class="p-2">Qty</th><th class="p-2">Sebelum → Sesudah</th><th class="p-2">DO / Customer</th><th class="p-2">Catatan</th><th class="p-2">User</th><th class="p-2">Scan Join</th></tr></thead><tbody>${items.map((item) => `<tr class="border-t border-gray-100 dark:border-gray-800"><td class="p-2 whitespace-nowrap">${esc(item.created_at)}</td><td class="p-2 whitespace-nowrap">${esc(item.type)}${item.is_voided ? ` ${badge('Dibatalkan', 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300')}` : ''}</td><td class="p-2 whitespace-nowrap">${number(item.qty)} m</td><td class="p-2 whitespace-nowrap">${number(item.qty_before)} → ${number(item.qty_after)} m</td><td class="p-2">${esc(item.reference_no || item.customer || '-')}</td><td class="p-2">${esc(item.notes || '-')}</td><td class="p-2">${esc(item.is_voided && item.voided_by ? `${item.user} · dibatalkan ${item.voided_by}` : item.user)}</td><td class="p-2 whitespace-nowrap">${item.join_scan_url ? `<a class="text-brand-600 underline dark:text-brand-400" href="${esc(item.join_scan_url)}" target="_blank" rel="noopener">Scan #${esc(item.join_scan_id)}</a>` : '-'}</td></tr>`).join('')}</tbody></table></div>` : '<p class="text-sm text-gray-500">Belum ada movement.</p>';
        } catch (error) {
            modalContent.innerHTML = `<p class="text-sm text-error-600">${esc(error.message)}</p>`;
        }
    }

    async function changeQuality(row) {
        const result = await window.Swal.fire({
            title: `Kualitas ${row.fg_code}`,
            html: `<label class="mb-2 block text-left text-sm">Kualitas<select id="fg-quality-value" class="swal2-input"><option value="ok">OK</option><option value="hold">Hold</option><option value="repair">Repair</option><option value="ng">NG</option></select></label><label class="block text-left text-sm">Catatan<textarea id="fg-quality-notes" class="swal2-textarea" maxlength="2000" placeholder="Catatan perubahan"></textarea></label>`,
            showCancelButton: true,
            confirmButtonText: 'Simpan',
            cancelButtonText: 'Batal',
            didOpen: () => { document.getElementById('fg-quality-value').value = row.quality_status; },
            preConfirm: () => ({
                quality_status: document.getElementById('fg-quality-value').value,
                notes: document.getElementById('fg-quality-notes').value,
            }),
        });
        if (!result.isConfirmed) return;
        try {
            const data = await request(app.dataset.qualityUrl.replace('__ID__', encodeURIComponent(row.id)), {
                method: 'PUT', body: JSON.stringify(result.value),
            });
            showNotice(data.message, false);
            await loadData();
        } catch (error) { showNotice(error.message); }
    }

    async function manageStock(row) {
        try {
            const action = await chooseWarehouseStockAction(
                `${row.fg_code} · ${row.fabric || '-'} · sisa ${number(row.qty_remaining)} m`,
            );
            if (action === 'location') {
                const result = await window.Swal.fire({
                    title: `Ubah lokasi ${row.fg_code}`,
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
                const data = await request(app.dataset.locationUrl.replace('__ID__', encodeURIComponent(row.id)), {
                    method: 'PUT',
                    body: JSON.stringify({ location: result.value.trim() || null }),
                });
                showNotice(data.message, false);
                await loadData();
                return;
            }
            if (action !== 'correct') return;

            const correction = await promptWarehouseStockCorrection(
                `${row.fg_code} · ${row.fabric || '-'} · sisa ${number(row.qty_remaining)} m`,
                row.qty_remaining,
                row.qty_initial,
            );
            if (!correction) return;
            const data = await request(app.dataset.adjustUrl.replace('__ID__', encodeURIComponent(row.id)), {
                method: 'POST',
                body: JSON.stringify(correction),
            });
            showNotice(data.message, false);
            await loadData();
        } catch (error) {
            showNotice(error.message);
        }
    }

    form.addEventListener('submit', (event) => { event.preventDefault(); loadData(); });
    document.getElementById('fg-filter-reset').addEventListener('click', () => {
        form.reset();
        form.querySelectorAll('input:not([type="hidden"]), select').forEach((input) => { input.value = ''; });
        setFilterSegmentValue('fg-filter-stock', '');
        document.getElementById('fg-filter-fabric').value = '';
        document.getElementById('fg-filter-color').value = '';
        document.getElementById('fg-filter-hint')?.classList.add('hidden');
        loadData();
    });
    document.getElementById('fg-filter-search').addEventListener('input', () => {
        document.getElementById('fg-filter-fabric').value = '';
        document.getElementById('fg-filter-color').value = '';
        document.getElementById('fg-filter-hint')?.classList.add('hidden');
    });
    table.addEventListener('click', (event) => {
        const history = event.target.closest('[data-fg-history]');
        const quality = event.target.closest('[data-fg-quality]');
        const management = event.target.closest('[data-fg-manage]');
        if (history) showMovements(history.dataset.fgHistory);
        if (quality) {
            const row = dataTable.rows().data().toArray().find((item) => String(item.id) === quality.dataset.fgQuality);
            if (row) changeQuality(row);
        }
        if (management) {
            const row = dataTable.rows().data().toArray().find((item) => String(item.id) === management.dataset.fgManage);
            if (row) manageStock(row);
        }
    });
    modal.querySelector('[data-fg-close-modal]').addEventListener('click', () => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    });
    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    });

    loadData();
});
