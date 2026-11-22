import DataTable from 'datatables.net';
import '../css/data-tables.css';
import { configureColumnFilters, initializeColumnFilters } from './datatable-column-filter';
import { initializeStockFilterSegments, setFilterSegmentValue } from './stock-filter-segment';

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
    const canShip = app.dataset.canShip === '1';
    const canAdjust = app.dataset.canAdjust === '1';
    const canLabel = app.dataset.canLabel === '1';

    configureColumnFilters(table, {});
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
    })[char]);
    const number = (value) => Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
    const icon = {
        history: '<path d="M12 8v4l2.5 1.5M21 12a9 9 0 1 1-2.64-6.36M21 4v5h-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
        quality: '<path d="m12 3 2.7 5.5 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1-4.4-4.3 6.1-.9L12 3Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>',
        ship: '<path d="M3 12h13m0 0-4-4m4 4-4 4M17 6h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1h-3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
        adjust: '<path d="M4 7h16M4 17h16M9 4v6m6 4v6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>',
        label: '<path d="M20 13 13 20l-9-9V4h7l9 9Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><circle cx="8" cy="8" r="1" fill="currentColor"/>',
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
                const blocked = row.quality_status !== 'ok' || Number(row.qty_remaining) <= 0;
                const reason = row.quality_status !== 'ok'
                    ? `Tidak dapat dikirim: kualitas ${row.quality_status.toUpperCase()}`
                    : 'Stok habis';
                return `<div class="flex items-center justify-center gap-1">
                    ${iconButton(icon.history, 'Riwayat', `data-fg-history="${esc(row.id)}"`)}
                    ${canQuality ? iconButton(icon.quality, 'Ubah kualitas', `data-fg-quality="${esc(row.id)}"`) : ''}
                    ${canShip ? iconButton(icon.ship, blocked ? reason : 'Kirim / keluarkan', `data-fg-ship="${esc(row.id)}"`, blocked) : ''}
                    ${canAdjust ? iconButton(icon.adjust, 'Penyesuaian', `data-fg-adjust="${esc(row.id)}"`) : ''}
                    ${canLabel ? `<a href="${app.dataset.labelUrl.replace('__ID__', encodeURIComponent(row.id))}" target="_blank" rel="noopener" title="Cetak label" aria-label="Cetak label" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-200 text-brand-600 hover:bg-gray-50 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-gray-800"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">${icon.label}</svg></a>` : ''}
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
            initializeColumnFilters(table, this.api());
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

    async function adjust(row) {
        const result = await window.Swal.fire({
            title: `Penyesuaian ${row.fg_code}`,
            html: '<label class="mb-2 block text-left text-sm">Perubahan qty (meter, + / -)<input id="fg-adjust-qty" type="number" step="0.01" class="swal2-input" required></label><label class="block text-left text-sm">Alasan wajib<textarea id="fg-adjust-reason" class="swal2-textarea" maxlength="2000" required></textarea></label>',
            showCancelButton: true,
            confirmButtonText: 'Catat penyesuaian',
            cancelButtonText: 'Batal',
            preConfirm: () => {
                const qty = Number(document.getElementById('fg-adjust-qty').value);
                const reason = document.getElementById('fg-adjust-reason').value.trim();
                if (!qty || !reason) return window.Swal.showValidationMessage('Qty dan alasan wajib diisi.');
                return { qty, reason };
            },
        });
        if (!result.isConfirmed) return;
        try {
            const data = await request(app.dataset.adjustUrl.replace('__ID__', encodeURIComponent(row.id)), {
                method: 'POST', body: JSON.stringify(result.value),
            });
            showNotice(data.message, false);
            await loadData();
        } catch (error) { showNotice(error.message); }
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
        const adjustment = event.target.closest('[data-fg-adjust]');
        const ship = event.target.closest('[data-fg-ship]');
        if (history) showMovements(history.dataset.fgHistory);
        if (ship) {
            const row = dataTable.rows().data().toArray().find((item) => String(item.id) === ship.dataset.fgShip);
            if (row) window.location.href = `${app.dataset.shippingUrl}?fg_code=${encodeURIComponent(row.fg_code)}`;
        }
        if (quality) {
            const row = dataTable.rows().data().toArray().find((item) => String(item.id) === quality.dataset.fgQuality);
            if (row) changeQuality(row);
        }
        if (adjustment) {
            const row = dataTable.rows().data().toArray().find((item) => String(item.id) === adjustment.dataset.fgAdjust);
            if (row) adjust(row);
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
