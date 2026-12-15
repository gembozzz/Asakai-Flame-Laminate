import DataTable from 'datatables.net';
import '../css/data-tables.css';

document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('warehouse-finish-good-shipping-app');
    if (!app) return;

    const csrf = document.getElementById('fg-shipping-csrf').value;
    const notice = document.getElementById('fg-shipping-notice');
    const scanInput = document.getElementById('fg-shipping-scan');
    const rollBody = document.getElementById('fg-shipping-rolls');
    const canShip = app.dataset.canShip === '1';
    const rolls = [];
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
    })[char]);
    const number = (value) => Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
    const historyTable = new DataTable(document.getElementById('fg-shipping-history-table'), {
        data: [],
        columns: [
            { data: 'shipment_date' },
            { data: 'reference_no', render: (value) => `<span class="block truncate" title="${esc(value)}">${esc(value || '-')}</span>` },
            { data: 'customer', render: (value) => `<span class="block truncate" title="${esc(value)}">${esc(value || '-')}</span>` },
            { data: 'fg_code', render: (value) => `<span class="block truncate">${esc(value)}</span>` },
            { data: 'fabric', render: (value) => `<span class="block truncate">${esc(value)}</span>` },
            { data: 'color', render: (value) => `<span class="block truncate">${esc(value)}</span>` },
            { data: 'lot_fabric', render: (value) => `<span class="block truncate">${esc(value)}</span>` },
            { data: 'qty', className: 'text-right', render: (value) => `${number(value)} m` },
        ],
        autoWidth: false,
        scrollX: false,
        pageLength: 50,
        lengthMenu: [25, 50, 100],
        order: [],
        layout: { topStart: 'pageLength', topEnd: 'search', bottomStart: 'info', bottomEnd: 'paging' },
        language: {
            emptyTable: 'Belum ada riwayat pengiriman.',
            info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ roll',
            infoEmpty: 'Menampilkan 0 sampai 0 dari 0 roll',
            infoFiltered: '(disaring dari _MAX_ roll)',
            lengthMenu: 'Tampilkan _MENU_ roll',
            search: 'Cari tabel:',
            zeroRecords: 'Data tidak ditemukan.',
            paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
        },
        columnDefs: [{ targets: '_all', orderable: false }],
    });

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
        const contentType = response.headers.get('content-type') || '';
        if (!contentType.includes('application/json')) throw new Error('Respons server tidak valid. Muat ulang halaman.');
        const data = await response.json();
        if (!response.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || data.message || 'Permintaan gagal.');
        return data;
    }

    function renderRolls() {
        if (!rolls.length) {
            rollBody.innerHTML = '<tr><td colspan="6" class="px-3 py-5 text-center text-gray-500">Belum ada roll yang discan.</td></tr>';
        } else {
            rollBody.innerHTML = rolls.map((item, index) => `<tr class="border-t border-gray-100 dark:border-gray-800">
                <td class="truncate px-2 py-2 font-medium text-gray-800 dark:text-white/90">${esc(item.fg_code)}</td>
                <td class="truncate px-2 py-2">${esc(item.fabric || '-')} / ${esc(item.color || '-')}</td>
                <td class="truncate px-2 py-2">${esc(item.lot_fabric || '-')}</td>
                <td class="whitespace-nowrap px-2 py-2">${number(item.qty_remaining)} m</td>
                <td class="px-2 py-2"><input data-roll-qty="${index}" type="number" min="0.01" max="${esc(item.qty_remaining)}" step="0.01" value="${esc(item.qty_to_ship)}" class="h-8 w-full rounded border border-gray-300 bg-transparent px-2 text-right text-xs dark:border-gray-700 dark:text-white/90" aria-label="Qty keluar ${esc(item.fg_code)}"></td>
                <td class="px-2 py-2 text-center"><button type="button" data-remove-roll="${index}" title="Hapus roll" aria-label="Hapus roll" class="h-7 w-7 rounded border border-gray-200 text-error-600 dark:border-gray-700">×</button></td>
            </tr>`).join('');
        }
        const total = rolls.reduce((sum, item) => sum + Number(item.qty_to_ship), 0);
        document.getElementById('fg-shipping-total').textContent = `${rolls.length} roll · ${number(total)} m`;
    }

    async function addScan(value) {
        const code = value.trim().toUpperCase();
        if (!code) return;
        try {
            const response = await request(app.dataset.lookupUrl, {
                method: 'POST',
                body: JSON.stringify({ fg_code: code }),
            });
            if (rolls.some((item) => String(item.id) === String(response.item.id))) {
                throw new Error(`${code} sudah ada dalam daftar pengiriman.`);
            }
            rolls.push({ ...response.item, qty_to_ship: response.item.qty_remaining });
            renderRolls();
            notice.className = 'mb-3 hidden rounded-lg border px-3 py-2 text-sm';
        } catch (error) {
            showNotice(error.message);
        } finally {
            scanInput.value = '';
            scanInput.focus();
        }
    }

    function historyFilters() {
        return {
            start_date: document.getElementById('fg-history-start').value,
            end_date: document.getElementById('fg-history-end').value,
            customer: document.getElementById('fg-history-customer').value.trim(),
            reference_no: document.getElementById('fg-history-reference').value.trim(),
        };
    }

    function queryString(filters) {
        const query = new URLSearchParams();
        Object.entries(filters).forEach(([key, value]) => { if (value) query.set(key, value); });
        return query.toString();
    }

    function updateHistoryLinks(filters) {
        const suffix = queryString(filters);
        document.getElementById('fg-shipping-export').href = `${app.dataset.exportUrl}${suffix ? `?${suffix}` : ''}`;
        document.getElementById('fg-shipping-pdf').href = `${app.dataset.pdfUrl}${suffix ? `?${suffix}` : ''}`;
    }

    async function loadHistory() {
        const filters = historyFilters();
        const query = queryString(filters);
        updateHistoryLinks(filters);
        try {
            const response = await request(`${app.dataset.historyUrl}${query ? `?${query}` : ''}`);
            historyTable.clear();
            historyTable.rows.add(response.items);
            historyTable.draw();
        } catch (error) {
            showNotice(error.message);
        }
    }

    scanInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            addScan(scanInput.value);
        }
    });
    rollBody.addEventListener('input', (event) => {
        if (event.target.matches('[data-roll-qty]')) {
            const item = rolls[Number(event.target.dataset.rollQty)];
            const qty = Number(event.target.value);
            item.qty_to_ship = qty;
            if (qty <= 0 || qty > Number(item.qty_remaining)) {
                event.target.setCustomValidity(`Qty harus lebih dari nol dan tidak melebihi ${number(item.qty_remaining)} m.`);
            } else {
                event.target.setCustomValidity('');
            }
            const total = [...rollBody.querySelectorAll('[data-roll-qty]')].reduce((sum, input) => sum + Number(input.value || 0), 0);
            document.getElementById('fg-shipping-total').textContent = `${rolls.length} roll · ${number(total)} m`;
        }
    });
    rollBody.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-roll]');
        if (!button) return;
        rolls.splice(Number(button.dataset.removeRoll), 1);
        renderRolls();
    });

    document.getElementById('fg-shipping-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!canShip) {
            showNotice('Akun Anda tidak memiliki izin untuk mengirim Finish Good.');
            return;
        }
        const customer = document.getElementById('fg-shipping-customer').value.trim();
        const referenceNo = document.getElementById('fg-shipping-reference').value.trim();
        const shipmentDate = document.getElementById('fg-shipping-date').value;
        if (!customer || !referenceNo || !shipmentDate) {
            showNotice('Customer, nomor DO, dan tanggal pengiriman wajib diisi.');
            return;
        }
        if (!rolls.length) {
            showNotice('Scan minimal satu roll Finish Good.');
            return;
        }
        const items = [...rollBody.querySelectorAll('[data-roll-qty]')];
        const shipmentRolls = items.map((input) => ({
            finish_good_id: rolls[Number(input.dataset.rollQty)].id,
            qty: Number(input.value),
        }));
        const invalid = shipmentRolls.find((item, index) => item.qty <= 0 || item.qty > Number(rolls[index].qty_remaining));
        if (invalid) {
            showNotice(`Qty ${rolls[shipmentRolls.indexOf(invalid)].fg_code} harus lebih dari nol dan tidak boleh melebihi sisa.`);
            return;
        }

        try {
            const result = await request(app.dataset.storeUrl, {
                method: 'POST',
                body: JSON.stringify({
                    customer,
                    reference_no: referenceNo,
                    shipment_date: shipmentDate,
                    rolls: shipmentRolls,
                }),
            });
            showNotice(result.message, false);
            document.getElementById('fg-shipping-success-text').textContent = `${result.roll_count} roll · ${number(result.total_qty)} m telah dikirim.`;
            document.getElementById('fg-shipping-success').classList.remove('hidden');
            const filters = { start_date: shipmentDate, end_date: shipmentDate, customer, reference_no: referenceNo };
            const suffix = queryString(filters);
            document.getElementById('fg-shipping-print-list').href = `${app.dataset.pdfUrl}${suffix ? `?${suffix}` : ''}`;
            document.getElementById('fg-history-start').value = shipmentDate;
            document.getElementById('fg-history-end').value = shipmentDate;
            document.getElementById('fg-history-customer').value = customer;
            document.getElementById('fg-history-reference').value = referenceNo;
            rolls.splice(0, rolls.length);
            renderRolls();
            await loadHistory();
        } catch (error) {
            showNotice(error.message);
        }
    });
    document.getElementById('fg-shipping-history-filters').addEventListener('submit', (event) => {
        event.preventDefault();
        loadHistory();
    });
    document.getElementById('fg-history-reset').addEventListener('click', () => {
        document.getElementById('fg-shipping-history-filters').reset();
        loadHistory();
    });

    loadHistory();
    const initialCode = new URLSearchParams(window.location.search).get('fg_code');
    if (initialCode) addScan(initialCode);
});
