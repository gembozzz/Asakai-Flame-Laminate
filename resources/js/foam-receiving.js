import DataTable from 'datatables.net';
import '../css/data-tables.css';
import { configureColumnFilters, initializeColumnFilters } from './datatable-column-filter';

document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('foam-receiving-app');
    if (!app) return;

    const csrfToken = document.getElementById('foam-receiving-csrf').value;
    const barcodeInput = document.getElementById('foam-receiving-barcode');
    const receivingNumberInput = document.getElementById('foam-receiving-number');
    const completeBatchButton = document.getElementById('foam-receiving-complete-batch');
    const filterForm = document.getElementById('foam-receiving-filter');
    const startDateInput = document.getElementById('foam-receiving-start-date');
    const endDateInput = document.getElementById('foam-receiving-end-date');
    const clearFilterButton = document.getElementById('foam-receiving-clear-filter');
    const cardsContainer = document.getElementById('foam-receiving-cards');
    const emptyState = document.getElementById('foam-receiving-empty');
    const loadMoreButton = document.getElementById('foam-receiving-load-more');
    const canScan = app.dataset.canScan === '1';
    barcodeInput.disabled = true;
    const canDelete = app.dataset.canDelete === '1';
    const cardStates = new Map();
    let page = 1;
    let hasMore = false;
    let loading = false;
    let activeBatchId = null;
    let audioContext;

    async function refreshReceivingNumber() {
        if (!canScan) return;
        let loaded = false;
        try {
            const response = await fetch(app.dataset.nextNumberUrl, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok) throw new Error('Nomor receiving foam gagal disiapkan.');
            const data = await response.json();
            receivingNumberInput.value = data.receiving_no || '';
            activeBatchId = data.batch_id || null;
            setButtonVisibility(completeBatchButton, Boolean(activeBatchId));
            loaded = true;
        } catch (error) {
            showNotice(error.message, 'error');
        } finally {
            barcodeInput.disabled = !loaded;
            if (loaded) barcodeInput.focus();
        }
    }

    function setButtonVisibility(button, visible) {
        button.classList.toggle('hidden', !visible);
        button.classList.toggle('inline-flex', visible);
    }

    function updateClearFilterVisibility() {
        setButtonVisibility(clearFilterButton, Boolean(startDateInput.value || endDateInput.value));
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
        window.AppAlerts.notify(message, type);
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
                data: 'receiving_no',
                render: (value, type) => type === 'display'
                    ? `<span class="font-medium text-gray-800 dark:text-white/90">${escapeHtml(value || '-')}</span>`
                    : value || '',
            },
            {
                data: 'receiving_date',
                render: (value, type, row) => type === 'display'
                    ? `<span class="text-gray-800 dark:text-white/90">${escapeHtml(row.receiving_date_display || '-')}</span>`
                    : Number(value),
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
                    ? `<button type="button" data-foam-receiving-delete="${escapeHtml(id)}" aria-label="Hapus receiving" class="inline-flex h-9 items-center justify-center rounded-lg bg-error-500 px-3 text-xs font-medium text-white transition hover:bg-error-600"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M14.7223 12.7585C14.7426 12.3448 14.4237 11.9929 14.01 11.9726C13.5963 11.9522 13.2444 12.2711 13.2241 12.6848L12.9999 17.2415C12.9796 17.6552 13.2985 18.0071 13.7122 18.0274C14.1259 18.0478 14.4778 17.7289 14.4981 17.3152L14.7223 12.7585Z" fill="#ffffff"/><path d="M9.98802 11.9726C9.5743 11.9929 9.25542 12.3448 9.27577 12.7585L9.49993 17.3152C9.52028 17.7289 9.87216 18.0478 10.2859 18.0274C10.6996 18.0071 11.0185 17.6552 10.9981 17.2415L10.774 12.6848C10.7536 12.2711 10.4017 11.9726 9.98802 11.9726Z" fill="#ffffff"/><path fill-rule="evenodd" clip-rule="evenodd" d="M10.249 2C9.00638 2 7.99902 3.00736 7.99902 4.25V5H5.5C4.25736 5 3.25 6.00736 3.25 7.25C3.25 8.28958 3.95503 9.16449 4.91303 9.42267L5.54076 19.8848C5.61205 21.0729 6.59642 22 7.78672 22H16.2113C17.4016 22 18.386 21.0729 18.4573 19.8848L19.085 9.42267C20.043 9.16449 20.748 8.28958 20.748 7.25C20.748 6.00736 19.7407 5 18.498 5H15.999V4.25C15.999 3.00736 14.9917 2 13.749 2H10.249ZM14.499 5V4.25C14.499 3.83579 14.1632 3.5 13.749 3.5H10.249C9.83481 3.5 9.49902 3.83579 9.49902 4.25V5H14.499ZM5.5 6.5C5.08579 6.5 4.75 6.83579 4.75 7.25C4.75 7.66421 5.08579 8 5.5 8H18.498C18.9123 8 19.248 7.66421 19.248 7.25C19.248 6.83579 18.9123 6.5 18.498 6.5H5.5ZM6.42037 9.5H17.5777L16.96 19.7949C16.9362 20.191 16.6081 20.5 16.2113 20.5H7.78672C7.38995 20.5 7.06183 20.191 7.03807 19.7949L6.42037 9.5Z" fill="#ffffff"/></svg></button>`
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
                <div class="flex flex-wrap items-center gap-3">
                    <a href="${escapeHtml(`${app.dataset.exportUrl}/${encodeURIComponent(group.date)}`)}"
                        class="inline-flex items-center gap-2 rounded-lg bg-success-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">
                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path d="M10 2.5a.5.5 0 0 1 .5.5v8.793l2.146-2.147a.5.5 0 0 1 .708.708l-3 3a.5.5 0 0 1-.708 0l-3-3a.5.5 0 1 1 .708-.708L9.5 11.793V3a.5.5 0 0 1 .5-.5Z" />
                            <path d="M3 14.5A1.5 1.5 0 0 1 4.5 13h2a.5.5 0 0 1 0 1h-2a.5.5 0 0 0-.5.5v2a.5.5 0 0 0 .5.5h11a.5.5 0 0 0 .5-.5v-2a.5.5 0 0 0-.5-.5h-2a.5.5 0 0 1 0-1h2a1.5 1.5 0 0 1 1.5 1.5v2a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 3 16.5v-2Z" />
                        </svg>
                        Download Excel
                    </a>
                    <a href="${escapeHtml(`${app.dataset.exportUrl}/${encodeURIComponent(group.date)}/pdf`)}"
                        target="_blank" rel="noopener"
                        class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-gray-50 px-4 py-2 text-sm font-medium text-gray-700 shadow-theme-xs transition hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">
                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path d="M5 2.5A1.5 1.5 0 0 0 3.5 4v12A1.5 1.5 0 0 0 5 17.5h10a1.5 1.5 0 0 0 1.5-1.5V7l-4.5-4.5H5Zm6.5 1.75L14.75 7.5H12a.5.5 0 0 1-.5-.5V4.25ZM5 4h5v3a1.5 1.5 0 0 0 1.5 1.5h3.5V16H5V4Z" />
                            <path d="M6.5 11a.5.5 0 0 1 .5-.5h6a.5.5 0 0 1 0 1H7a.5.5 0 0 1-.5-.5Zm0 2.5A.5.5 0 0 1 7 13h6a.5.5 0 0 1 0 1H7a.5.5 0 0 1-.5-.5Z" />
                        </svg>
                        Print PDF
                    </a>
                </div>
            </div>
            <div class="px-5 pb-5 sm:px-6 sm:pb-6">
                <div class="custom-scrollbar data-table-scroll-wrapper overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                    <table id="foam-receiving-table-${key}" class="w-full whitespace-nowrap text-left" style="min-width: 1200px;" data-datatable-filterable>
                        <thead>
                            <tr class="border-b border-gray-100 dark:border-gray-800">
                                <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p></th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Receiving No</p></th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Tanggal Receiving</p></th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Foam Code</p></th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lot Looper</p></th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Type Foam</p></th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll</p></th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty Foam</p></th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Size Foam</p></th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lot Foaming</p></th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Operator</p></th>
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
        configureColumnFilters(table, {});
        const dataTable = new DataTable(table, {
            data: group.items.map(renderRow),
            rowId: 'DT_RowId',
            columns: rowColumns(),
            autoWidth: false,
            order: [[1, 'desc']],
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
                { targets: [0, 11], orderable: false, searchable: false },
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
        state.dataTable.order([[1, 'desc']]).draw(false);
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
            setButtonVisibility(loadMoreButton, hasMore);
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
        state.dataTable.order([[2, 'desc']]).page('first').draw(false);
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
            const data = await requestJson(app.dataset.scanUrl, 'POST', {
                barcode,
                batch_id: activeBatchId,
            });
            activeBatchId = data.batch.id;
            receivingNumberInput.value = data.batch.receiving_no;
            setButtonVisibility(completeBatchButton, true);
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

    async function completeReceivingBatch() {
        if (!activeBatchId) return;

        completeBatchButton.disabled = true;
        barcodeInput.disabled = true;
        try {
            const url = app.dataset.completeBatchUrl.replace('__BATCH_ID__', String(activeBatchId));
            const data = await requestJson(url, 'POST', {});
            activeBatchId = null;
            receivingNumberInput.value = data.receiving_no;
            setButtonVisibility(completeBatchButton, false);
            showNotice(data.message, 'success');
        } catch (error) {
            showNotice(error.message, 'error');
        } finally {
            completeBatchButton.disabled = false;
            barcodeInput.disabled = !canScan;
            barcodeInput.focus();
        }
    }

    async function deleteReceiving(button) {
        const id = button.dataset.foamReceivingDelete;
        if (!window.Swal) {
            console.error('SweetAlert2 tidak tersedia untuk konfirmasi hapus receiving.');
            return;
        }
        const confirmResult = await window.Swal.fire({
            title: 'Hapus data receiving?',
            text: 'Data yang dihapus tidak dapat dikembalikan.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, hapus',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#d92d20',
        });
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
    completeBatchButton.addEventListener('click', () => void completeReceivingBatch());

    cardsContainer.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;

        const button = event.target.closest('[data-foam-receiving-delete]');
        if (button instanceof HTMLButtonElement) void deleteReceiving(button);
    });

    void refreshReceivingNumber();
    void loadDates(true);
});
