const formatNumber = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
const formatDate = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});
const MESSAGE_TIMEOUT_MS = 6000;
const HIGHLIGHT_TIMEOUT_MS = 1200;
const TABLE_COLUMN_COUNT = 13;
const ACTION_COLUMN_INDEX = 12;

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;',
    })[character]);
}

function firstError(payload) {
    return Object.values(payload?.errors ?? {}).flat().find(Boolean)
        || payload?.message
        || 'Permintaan gagal diproses.';
}

async function requestJson(url, method, csrfToken, body = null) {
    const response = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            ...(body === null ? {} : { 'Content-Type': 'application/json' }),
        },
        ...(body === null ? {} : { body: JSON.stringify(body) }),
    });

    let payload;
    try {
        payload = await response.json();
    } catch {
        throw new Error(`Respons server tidak valid (${response.status}).`);
    }

    if (!response.ok) {
        throw new Error(firstError(payload));
    }

    return payload;
}

function showNotice(element, message, type) {
    if (!element) {
        return;
    }

    window.clearTimeout(element.hideTimer);
    element.textContent = message;
    element.className = 'mb-5 rounded-lg border px-4 py-3 text-sm';
    element.classList.add(
        ...(type === 'error'
            ? ['border-error-200', 'bg-error-50', 'text-error-700', 'dark:border-error-500/30', 'dark:bg-error-500/10', 'dark:text-error-300']
            : ['border-success-200', 'bg-success-50', 'text-success-700', 'dark:border-success-500/30', 'dark:bg-success-500/10', 'dark:text-success-300']),
    );
    element.hideTimer = window.setTimeout(() => element.classList.add('hidden'), MESSAGE_TIMEOUT_MS);
}

function renderRow(item, canDelete) {
    const cancelButton = canDelete && item.scan_id
        ? `<button type="button" class="cancel-fabric-scan inline-flex rounded-md border border-error-300 px-2 py-1 text-xs font-medium text-error-700 transition hover:bg-error-50 dark:border-error-500/40 dark:text-error-300 dark:hover:bg-error-500/10" data-scan-id="${escapeHtml(item.scan_id)}" data-lot="${escapeHtml(item.lot_fabric)}">Batalkan</button>`
        : '';

    const row = [
        `<span data-row-key="${escapeHtml(item.row_key)}" data-row-state="${item.filled ? 'filled' : 'empty'}"></span>`,
        `<span class="tabular-nums">${escapeHtml(item.scanned_at || '')}</span>`,
        `<span>${escapeHtml(item.id_barang)}</span>`,
        `<span>${escapeHtml(item.customer || '')}</span>`,
        `<span>${escapeHtml(item.fabric || item.fabric_code || '')}</span>`,
        `<span>${escapeHtml(item.color || '')}</span>`,
        `<span>${escapeHtml(item.ft || '')}</span>`,
        `<span>${escapeHtml(item.foam || '')}</span>`,
        `<span>${escapeHtml(item.size_foam || '')}</span>`,
        `<span>${escapeHtml(item.scrim || '')}</span>`,
        `<span class="block max-w-48 truncate" title="${escapeHtml(item.lot_fabric ?? '')}">${escapeHtml(item.lot_fabric ?? '')}</span>`,
        `<span class="tabular-nums">${item.qty_fabric == null ? '' : formatNumber.format(item.qty_fabric)}</span>`,
        cancelButton,
    ];

    if (row.length !== TABLE_COLUMN_COUNT) {
        throw new Error(`Baris Join Fabric memiliki ${row.length} sel; seharusnya ${TABLE_COLUMN_COUNT}.`);
    }

    return row;
}

function initializeJoinFabric() {
    const table = document.querySelector('#join-fabric-table');
    const config = document.querySelector('#join-fabric-config');
    if (!table || !config) {
        return;
    }

    const scheduleSection = document.querySelector('#schedule-scan-section');
    const scheduleInput = document.querySelector('#schedule-code');
    const scheduleSubmit = document.querySelector('#schedule-submit');
    const scheduleContent = document.querySelector('#schedule-content');
    const scheduleHeading = document.querySelector('#schedule-heading');
    const scheduleSummary = document.querySelector('#schedule-summary');
    const scheduleEmpty = document.querySelector('#schedule-empty');
    const tableContainer = document.querySelector('#schedule-table-container');
    const changeSchedule = document.querySelector('#change-schedule');
    const scanInput = document.querySelector('#fabric-barcode');
    const scanSubmit = document.querySelector('#fabric-scan-submit');
    const notice = document.querySelector('#join-fabric-notice');
    const tableError = document.querySelector('#join-fabric-table-error');
    const csrfToken = document.querySelector('#join-fabric-csrf')?.value || '';
    const canDelete = config.dataset.canDelete === '1';

    let schedule = null;
    let items = [];
    let summary = null;
    let dataTable = null;
    let pendingSchedule = false;
    let highlightedRowKey = null;
    let highlightTimer = null;
    let requestQueue = Promise.resolve();

    table.addEventListener('datatable:configuring', (event) => {
        const headers = Array.from(table.tHead?.rows[0]?.cells ?? []);
        if (headers.length !== TABLE_COLUMN_COUNT) {
            throw new Error(`Tabel Join Fabric memiliki ${headers.length} header; seharusnya ${TABLE_COLUMN_COUNT}.`);
        }

        event.detail.options.columns = Array.from({ length: TABLE_COLUMN_COUNT }, (_, index) => ({
            data: index,
            defaultContent: '',
        }));
        event.detail.options.columnDefs = [
            {
                targets: 0,
                orderable: false,
                searchable: false,
                createdCell: (cell) => cell.classList.add('sticky', 'left-0', 'z-10', 'bg-white', 'dark:bg-gray-900'),
            },
            {
                targets: ACTION_COLUMN_INDEX,
                orderable: false,
                searchable: false,
                createdCell: (cell) => cell.classList.add('sticky', 'right-0', 'z-10', 'bg-white', 'dark:bg-gray-900'),
            },
        ];
        event.detail.options.createdRow = (row) => {
            const marker = row.querySelector('[data-row-key]');
            if (!marker) {
                return;
            }

            row.dataset.rowKey = marker.dataset.rowKey;
            row.classList.add(
                'border-b',
                'border-gray-100',
                'dark:border-gray-800',
                ...(marker.dataset.rowState === 'filled'
                    ? ['bg-white', 'dark:bg-transparent']
                    : ['bg-gray-50/40', 'text-gray-400', 'dark:bg-white/[0.01]', 'dark:text-gray-500']),
            );
            if (marker.dataset.rowKey === highlightedRowKey) {
                row.classList.add('bg-success-50/70', 'dark:bg-success-500/10');
            }
        };
    });

    table.addEventListener('datatable:initialized', (event) => {
        dataTable = event.detail.dataTable;
        if (items.length > 0) {
            drawItems();
        }
    }, { once: true });

    const updateSummary = () => {
        if (!schedule || !summary) {
            return;
        }

        scheduleSummary.textContent = `${schedule.prod_id} · ${schedule.shift} · Revisi ${schedule.revisi} · ${formatNumber.format(summary.product_count)} produk · Roll scan: ${formatNumber.format(summary.actual_roll)} / ${formatNumber.format(summary.target_roll)} · Total kain: ${formatNumber.format(summary.actual_meter)} m`;
    };

    const drawItems = () => {
        if (!dataTable) {
            const error = new Error('DataTables belum siap saat data Join Fabric akan ditampilkan.');
            console.error('Gagal merender tabel Join Fabric.', error);
            tableError.textContent = error.message;
            tableError.classList.remove('hidden');
            return;
        }

        try {
            const rows = items.map((item) => renderRow(item, canDelete));
            const headerCount = Array.from(table.tHead?.rows[0]?.cells ?? []).length;
            if (headerCount !== TABLE_COLUMN_COUNT || rows.some((row) => row.length !== headerCount)) {
                throw new Error(`Skema tabel tidak cocok: ${headerCount} header dan ${rows[0]?.length ?? 0} sel data.`);
            }

            dataTable.clear();
            dataTable.rows.add(rows);
            dataTable.draw(false);
            dataTable.columns.adjust();
            tableError.classList.add('hidden');
            tableError.textContent = '';
        } catch (error) {
            console.error('Gagal merender tabel Join Fabric.', error);
            tableError.textContent = `Data tabel Join Fabric gagal ditampilkan: ${error.message}`;
            tableError.classList.remove('hidden');
        }
    };

    const applyResult = (result, canceled = false) => {
        items = result.items;
        summary = result.summary;
        highlightedRowKey = canceled || !result.item ? null : result.item.row_key;
        window.clearTimeout(highlightTimer);
        drawItems();
        updateSummary();
        if (highlightedRowKey) {
            highlightTimer = window.setTimeout(() => {
                highlightedRowKey = null;
                drawItems();
            }, HIGHLIGHT_TIMEOUT_MS);
        }
        showNotice(notice, result.message, 'success');
    };

    const loadSchedule = async () => {
        const scheduleCode = scheduleInput.value.trim();
        if (!scheduleCode || pendingSchedule) {
            return;
        }

        pendingSchedule = true;
        scheduleSubmit.disabled = true;
        scheduleSubmit.textContent = 'Memuat...';

        try {
            const result = await requestJson(scheduleInput.dataset.resolveUrl, 'POST', csrfToken, {
                schedule_code: scheduleCode,
            });
            schedule = result.schedule;
            items = result.items;
            summary = result.summary;
            const date = new Date(`${schedule.schedule_date}T00:00:00`);
            scheduleHeading.textContent = formatDate.format(date);
            updateSummary();
            scheduleSection.classList.add('hidden');
            scheduleContent.classList.remove('hidden');
            scheduleEmpty.classList.toggle('hidden', items.length > 0);
            tableContainer.classList.toggle('hidden', items.length === 0);
            if (scanInput) {
                scanInput.disabled = items.length === 0;
            }
            if (scanSubmit) {
                scanSubmit.disabled = items.length === 0;
            }
            drawItems();
            showNotice(notice, result.message, 'success');
            if (items.length > 0) {
                window.setTimeout(() => scanInput?.focus(), 50);
            }
        } catch (error) {
            showNotice(notice, error.message, 'error');
            scheduleInput.select();
            scheduleInput.focus();
        } finally {
            pendingSchedule = false;
            scheduleSubmit.disabled = false;
            scheduleSubmit.textContent = 'Buka Schedule';
        }
    };

    const submitScan = async (barcode) => {
        try {
            const result = await requestJson(config.dataset.scanUrl, 'POST', csrfToken, {
                schedule_code: schedule.prod_id,
                barcode,
            });
            applyResult(result);
        } catch (error) {
            showNotice(notice, error.message, 'error');
        } finally {
            scanInput?.focus();
        }
    };

    const enqueue = (callback) => {
        requestQueue = requestQueue.then(callback).catch((error) => {
            showNotice(notice, error.message, 'error');
        });
    };

    const handleScan = () => {
        if (!scanInput) {
            return;
        }
        const barcode = scanInput.value.trim();
        scanInput.value = '';
        if (!barcode || scanInput.disabled) {
            scanInput.focus();
            return;
        }
        enqueue(() => submitScan(barcode));
    };

    scheduleInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            loadSchedule();
        }
    });
    scheduleSubmit.addEventListener('click', loadSchedule);
    if (scanInput) {
    scanInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            handleScan();
        }
    });
    }
    scanSubmit?.addEventListener('click', handleScan);

    changeSchedule.addEventListener('click', () => {
        schedule = null;
        items = [];
        summary = null;
        if (scanInput) {
            scanInput.value = '';
            scanInput.disabled = true;
        }
        if (scanSubmit) {
            scanSubmit.disabled = true;
        }
        if (dataTable) {
            dataTable.clear().draw(false);
        }
        scheduleContent.classList.add('hidden');
        scheduleSection.classList.remove('hidden');
        scheduleInput.value = '';
        scheduleInput.focus();
    });

    table.addEventListener('click', (event) => {
        const button = event.target.closest('.cancel-fabric-scan');
        if (!button || !canDelete) {
            return;
        }
        event.preventDefault();
        enqueue(async () => {
            let confirmed = false;
            if (window.Swal) {
                const result = await window.Swal.fire({
                    title: 'Batalkan scan kain?',
                    text: `Pemakaian lot ${button.dataset.lot} akan dibatalkan dan stok dikembalikan.`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, batalkan',
                    cancelButtonText: 'Kembali',
                });
                confirmed = result.isConfirmed;
            } else {
                confirmed = window.confirm(`Batalkan scan lot ${button.dataset.lot} dan kembalikan stok?`);
            }

            if (!confirmed) {
                return;
            }

            try {
                const deleteUrl = config.dataset.deleteUrlTemplate.replace('__SCAN_ID__', encodeURIComponent(button.dataset.scanId));
                const result = await requestJson(deleteUrl, 'DELETE', csrfToken);
                applyResult(result, true);
            } catch (error) {
                showNotice(notice, error.message, 'error');
            } finally {
                scanInput?.focus();
            }
        });
    });
}

initializeJoinFabric();
