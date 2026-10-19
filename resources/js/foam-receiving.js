import DataTable from 'datatables.net';
import '../css/data-tables.css';

document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('foam-receiving-app');
    if (!app) return;

    const csrfToken = document.getElementById('foam-receiving-csrf').value;
    const barcodeInput = document.getElementById('foam-receiving-barcode');
    const notice = document.getElementById('foam-receiving-notice');
    const filterForm = document.getElementById('foam-receiving-filter');
    const startDateInput = document.getElementById('foam-receiving-start-date');
    const endDateInput = document.getElementById('foam-receiving-end-date');
    const clearFilterButton = document.getElementById('foam-receiving-clear-filter');
    const cardsContainer = document.getElementById('foam-receiving-cards');
    const emptyState = document.getElementById('foam-receiving-empty');
    const loadMoreButton = document.getElementById('foam-receiving-load-more');
    barcodeInput.disabled = app.dataset.canScan !== '1';
    const canDelete = app.dataset.canDelete === '1';
    const cardStates = new Map();
    let page = 1;
    let hasMore = false;
    let loading = false;
    let noticeTimeout;
    let audioContext;

    function updateClearFilterVisibility() {
        clearFilterButton.classList.toggle(
            'hidden',
            !startDateInput.value && !endDateInput.value,
        );
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (character) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        })[character]);
    }

    function formatNumber(value) {
        return Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 3 });
    }

    function formatDate(date) {
        const [year, month, day] = date.split('-').map(Number);
        const value = new Date(Date.UTC(year, month - 1, day, 12));
        const formatted = new Intl.DateTimeFormat('id-ID', {
            timeZone: 'Asia/Jakarta',
            weekday: 'long',
            day: '2-digit',
            month: 'long',
            year: 'numeric',
        }).format(value);

        return formatted.charAt(0).toLocaleUpperCase('id-ID') + formatted.slice(1);
    }

    function showNotice(message, type) {
        window.clearTimeout(noticeTimeout);
        notice.textContent = message;
        notice.className = type === 'success'
            ? 'mb-5 rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400'
            : type === 'warning'
                ? 'mb-5 rounded-lg border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-700 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-400'
                : 'mb-5 rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400';
        noticeTimeout = window.setTimeout(() => notice.classList.add('hidden'), 4500);
    }

    function flashInput(type) {
        barcodeInput.classList.remove(
            'foam-receiving-scan-success',
            'foam-receiving-scan-error',
            'foam-receiving-scan-warning',
        );
        void barcodeInput.offsetWidth;
        barcodeInput.classList.add(`foam-receiving-scan-${type}`);
        window.setTimeout(() => barcodeInput.classList.remove(`foam-receiving-scan-${type}`), 1500);
    }

    function playTone(type) {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) return;

        audioContext ??= new AudioContextClass();
        if (audioContext.state === 'suspended') {
            audioContext.resume().catch((error) => console.warn('Audio receiving tidak dapat diaktifkan.', error));
        }

        const oscillator = audioContext.createOscillator();
        const gain = audioContext.createGain();
        const start = audioContext.currentTime;
        const frequency = type === 'success' ? 880 : type === 'warning' ? 600 : 260;

        oscillator.type = 'sine';
        oscillator.frequency.setValueAtTime(frequency, start);
        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.exponentialRampToValueAtTime(0.12, start + 0.015);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.16);
        oscillator.connect(gain);
        gain.connect(audioContext.destination);
        oscillator.start(start);
        oscillator.stop(start + 0.17);
    }

    async function requestJson(url, method = 'GET', payload = null) {
        const response = await fetch(url, {
            method,
            headers: {
                'Accept': 'application/json',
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
            throw new Error(data.message || 'Permintaan gagal diproses.');
        }

        return data;
    }

    function renderRow(item) {
        return {
            ...item,
            DT_RowId: `foam-receiving-row-${item.id}`,
        };
    }

    function rowColumns() {
        return [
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
                data: 'roll',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${formatNumber(value)}</span>`
                    : Number(value),
            },
            {
                data: 'qty_foam',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${formatNumber(value)}</span>`
                    : Number(value),
            },
            {
                data: 'size_foam',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>`
                    : value,
            },
            {
                data: 'lot_foaming',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value)}</span>`
                    : value,
            },
            {
                data: 'received_at',
                render: (value, type, row) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(row.received_at_display)}</span>`
                    : Number(value),
            },
            {
                data: 'operator',
                render: (value, type) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>`
                    : value || '',
            },
            {
                data: 'id',
                orderable: false,
                searchable: false,
                render: (id) => canDelete
                    ? `<button type="button" data-foam-receiving-delete="${escapeHtml(id)}" class="inline-flex items-center rounded-lg border border-error-200 px-3 py-1.5 text-xs font-medium text-error-600 transition hover:bg-error-50 dark:border-error-500/30 dark:text-error-400 dark:hover:bg-error-500/10">Hapus</button>`
                    : '<span class="text-gray-400">-</span>',
            },
        ];
    }

    function updateSummary(state, count, rollTotal, totalQty) {
        state.count = Number(count);
        state.rollTotal = Number(rollTotal);
        state.totalQty = Number(totalQty);
        state.summary.textContent = `${state.rollTotal} roll · Total qty: ${formatNumber(state.totalQty)}`;
    }

    function createCard(group) {
        const key = group.date.replaceAll('-', '');
        const card = document.createElement('section');
        card.className = 'overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]';
        card.dataset.receivingDate = group.date;
        card.innerHTML = `
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6 sm:py-5">
                <div>
                    <h3 class="text-base font-medium capitalize text-gray-800 dark:text-white/90">${escapeHtml(formatDate(group.date))}</h3>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400" data-foam-receiving-summary></p>
                </div>
                <a href="${escapeHtml(`${app.dataset.exportUrl}/${encodeURIComponent(group.date)}`)}"
                    class="inline-flex items-center gap-2 rounded-lg bg-success-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">
                    Print Excel
                </a>
            </div>
            <div class="px-5 pb-5 sm:px-6 sm:pb-6">
                <div class="custom-scrollbar data-table-scroll-wrapper overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                    <table id="foam-receiving-table-${key}" class="w-full whitespace-nowrap text-left" style="min-width: 1200px;">
                        <thead>
                            <tr class="border-b border-gray-100 dark:border-gray-800">
                                <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p></th>
                                <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Foam Code</p></th>
                                <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lot Looper</p></th>
                                <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Type Foam</p></th>
                                <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll</p></th>
                                <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty Foam</p></th>
                                <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Size Foam</p></th>
                                <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lot Foaming</p></th>
                                <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Waktu Scan</p></th>
                                <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Operator</p></th>
                                <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p></th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>`;

        const summary = card.querySelector('[data-foam-receiving-summary]');
        const table = card.querySelector('table');
        table.classList.add('display');
        cardsContainer.appendChild(card);
        const dataTable = new DataTable(table, {
            data: group.items.map(renderRow),
            rowId: 'DT_RowId',
            columns: rowColumns(),
            autoWidth: false,
            order: [[8, 'desc']],
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            layout: {
                topStart: 'pageLength',
                topEnd: 'search',
                bottomStart: 'info',
                bottomEnd: 'paging',
            },
            language: {
                emptyTable: 'Belum ada data receiving.',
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
                { targets: [0, 10], orderable: false, searchable: false },
            ],
            drawCallback() {
                const api = this.api();
                const start = api.page.info().start;

                api.rows({ page: 'current' }).nodes().each((row, index) => {
                    row.cells[0].textContent = String(start + index + 1);
                });
            },
        });

        const state = { card, dataTable, summary, count: 0, rollTotal: 0, totalQty: 0 };
        updateSummary(state, group.count, group.roll_total, group.total_qty);
        cardStates.set(group.date, state);
        return state;
    }

    function mergeCardGroup(group) {
        let state = cardStates.get(group.date);
        if (!state) {
            state = createCard(group);
            return state;
        }

        const existingIds = new Set(
            state.dataTable.rows().data().toArray().map((item) => String(item.id)),
        );
        group.items.forEach((item) => {
            if (!existingIds.has(String(item.id))) {
                state.dataTable.row.add(renderRow(item));
            }
        });
        state.dataTable.order([[7, 'desc']]).draw(false);
        updateSummary(state, group.count, group.roll_total, group.total_qty);
        return state;
    }

    function insertCardInDateOrder(group) {
        const existing = cardStates.get(group.date);
        if (existing) return existing;

        const state = createCard(group);
        const nextCard = [...cardsContainer.children]
            .find((card) => card.dataset.receivingDate < group.date);
        if (nextCard) cardsContainer.insertBefore(state.card, nextCard);
        return state;
    }

    function updateEmptyState() {
        emptyState.classList.toggle('hidden', cardStates.size > 0);
    }

    function clearCards() {
        cardStates.forEach((state) => state.dataTable.destroy());
        cardStates.clear();
        cardsContainer.replaceChildren();
    }

    async function loadDates(reset = false) {
        if (loading) return;

        const startDate = startDateInput.value;
        const endDate = endDateInput.value;
        if (Boolean(startDate) !== Boolean(endDate)) {
            showNotice('Pilih kedua tanggal untuk menggunakan filter rentang.', 'error');
            return;
        }
        if (startDate && endDate && startDate > endDate) {
            showNotice('Tanggal awal tidak boleh melewati tanggal akhir.', 'error');
            return;
        }

        if (reset) {
            clearCards();
            page = 1;
            hasMore = false;
        }

        loading = true;
        loadMoreButton.disabled = true;
        filterForm.querySelectorAll('input, button').forEach((control) => {
            control.disabled = true;
        });
        const params = new URLSearchParams({ page: String(page) });
        if (startDate && endDate) {
            params.set('start_date', startDate);
            params.set('end_date', endDate);
        }

        try {
            const data = await requestJson(`${app.dataset.dataUrl}?${params.toString()}`);
            data.dates.forEach(mergeCardGroup);
            page = data.page + 1;
            hasMore = data.has_more;
            loadMoreButton.classList.toggle('hidden', !hasMore);
            updateEmptyState();
        } catch (error) {
            showNotice(error.message, 'error');
        } finally {
            loading = false;
            loadMoreButton.disabled = false;
            filterForm.querySelectorAll('input, button').forEach((control) => {
                control.disabled = false;
            });
        }
    }

    function addReceiving(group, item) {
        const state = insertCardInDateOrder({
            ...group,
            items: [],
        });
        const row = state.dataTable.row.add(renderRow(item));
        state.dataTable.order([[7, 'desc']]).page('first').draw(false);
        const node = row.node();
        if (node) {
            node.classList.add('foam-receiving-row-new');
            window.setTimeout(() => node.classList.remove('foam-receiving-row-new'), 1800);
        }
        updateSummary(state, group.count, group.roll_total, group.total_qty);
        updateEmptyState();
    }

    async function scanBarcode() {
        const barcode = barcodeInput.value;
        if (!barcode.trim()) {
            barcodeInput.value = '';
            barcodeInput.focus();
            return;
        }

        barcodeInput.disabled = true;
        try {
            const data = await requestJson(app.dataset.scanUrl, 'POST', { barcode });
            addReceiving(data.group, data.item);
            const type = data.warning ? 'warning' : 'success';
            showNotice(data.message, type);
            flashInput(type);
            playTone(type);
        } catch (error) {
            showNotice(error.message, 'error');
            flashInput('error');
            playTone('error');
        } finally {
            barcodeInput.value = '';
            barcodeInput.disabled = false;
            barcodeInput.focus();
        }
    }

    async function deleteReceiving(button) {
        const id = button.dataset.foamReceivingDelete;
        const confirmResult = window.Swal
            ? await window.Swal.fire({
                title: 'Hapus data receiving?',
                text: 'Data yang dihapus tidak dapat dikembalikan.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, hapus',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#d92d20',
            })
            : { isConfirmed: window.confirm('Hapus data receiving ini?') };
        if (!confirmResult.isConfirmed) return;

        button.disabled = true;
        try {
            const data = await requestJson(`${app.dataset.deleteUrl}/${encodeURIComponent(id)}`, 'DELETE');
            const card = button.closest('[data-receiving-date]');
            const date = card.dataset.receivingDate;
            const state = cardStates.get(date);
            const row = state.dataTable.row(`#foam-receiving-row-${id}`);
            const item = row.data();
            row.remove().draw(false);
            const count = state.count - 1;
            const rollTotal = state.rollTotal - Number(item.roll);
            const totalQty = state.totalQty - Number(item.qty_foam);

            if (count <= 0) {
                state.dataTable.destroy();
                state.card.remove();
                cardStates.delete(date);
                void loadDates(true);
            } else {
                updateSummary(state, count, rollTotal, totalQty);
            }

            updateEmptyState();
            showNotice(data.message, 'success');
            playTone('success');
        } catch (error) {
            button.disabled = false;
            showNotice(error.message, 'error');
            playTone('error');
        }
    }

    barcodeInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            void scanBarcode();
        }
    });

    filterForm.addEventListener('submit', (event) => {
        event.preventDefault();
        void loadDates(true);
    });

    clearFilterButton.addEventListener('click', () => {
        startDateInput._flatpickr?.clear();
        endDateInput._flatpickr?.clear();
        startDateInput.value = '';
        endDateInput.value = '';
        updateClearFilterVisibility();
        void loadDates(true);
    });

    [startDateInput, endDateInput].forEach((input) => {
        input.addEventListener('input', updateClearFilterVisibility);
        input.addEventListener('change', updateClearFilterVisibility);
    });

    loadMoreButton.addEventListener('click', () => void loadDates());

    cardsContainer.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;

        const button = event.target.closest('[data-foam-receiving-delete]');
        if (button instanceof HTMLButtonElement) void deleteReceiving(button);
    });

    void loadDates(true);
});
