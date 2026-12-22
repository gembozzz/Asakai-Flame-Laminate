const formatNumber = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
const formatDate = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});
const formatRepairDate = (value) => {
    if (!value) return '-';
    const date = new Date(`${value}T00:00:00`);
    return Number.isNaN(date.getTime())
        ? String(value)
        : new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short' }).format(date);
};
const HIGHLIGHT_TIMEOUT_MS = 1500;
const TABLE_COLUMN_COUNT = 14;
const ACTION_COLUMN_INDEX = 13;
const TABLE_COLUMN_WIDTHS = ['4%', '4.5%', '4.5%', '12%', '8%', '6%', '3%', '6%', '12.5%', '11.5%', '6%', '5%', '9%', '8%'];
const CONFIRMATION_URGENT = 'urgent';
const REVISION_POLL_INTERVAL_MS = 15_000;
let scanAudioContext = null;
let refreshScheduleForRevision = null;

function prepareScanAudio() {
    const AudioContextClass = window.AudioContext || window.webkitAudioContext;
    if (!AudioContextClass) {
        return;
    }

    try {
        scanAudioContext ??= new AudioContextClass();
        if (scanAudioContext.state === 'suspended') {
            scanAudioContext.resume().catch((error) => {
                console.warn('Audio scan Join Fabric tidak dapat diaktifkan.', error);
            });
        }
    } catch (error) {
        scanAudioContext = null;
        console.warn('Audio scan Join Fabric tidak tersedia.', error);
    }
}

function playNotificationSound(type) {
    prepareScanAudio();
    if (!scanAudioContext) {
        return;
    }

    const play = () => {
        if (scanAudioContext.state !== 'running') {
            return;
        }

        const notes = type === 'success'
            ? [{ frequency: 880, delay: 0 }, { frequency: 1175, delay: 0.14 }]
            : [{ frequency: 220, delay: 0 }, { frequency: 165, delay: 0.18 }];
        const start = scanAudioContext.currentTime;

        notes.forEach(({ frequency, delay }) => {
            const oscillator = scanAudioContext.createOscillator();
            const gain = scanAudioContext.createGain();
            const noteStart = start + delay;

            oscillator.type = 'sine';
            oscillator.frequency.setValueAtTime(frequency, noteStart);
            gain.gain.setValueAtTime(0.0001, noteStart);
            gain.gain.exponentialRampToValueAtTime(0.12, noteStart + 0.015);
            gain.gain.exponentialRampToValueAtTime(0.0001, noteStart + 0.15);
            oscillator.connect(gain);
            gain.connect(scanAudioContext.destination);
            oscillator.start(noteStart);
            oscillator.stop(noteStart + 0.16);
        });
    };

    if (scanAudioContext.state === 'running') {
        play();
    } else {
        scanAudioContext.resume().then(play).catch((error) => {
            console.warn('Audio notifikasi Join Fabric tidak dapat diputar.', error);
        });
    }
}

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
        if (payload?.errors?.schedule_stale && refreshScheduleForRevision) {
            const refreshed = await refreshScheduleForRevision();
            const error = new Error(refreshed
                ? 'Jadwal terbaru sudah dimuat. Tindakan belum disimpan; ulangi tindakan pada revisi terbaru.'
                : firstError(payload));
            error.payload = payload;
            error.scheduleRefreshed = refreshed;
            throw error;
        }
        const error = new Error(firstError(payload));
        error.payload = payload;
        throw error;
    }

    return payload;
}

function showNotice(message, type = 'error', playSound = false, toast = false) {
    if (playSound) {
        playNotificationSound(type);
    }

    if (toast) {
        return window.AppAlerts.toast(message, type);
    }

    return window.AppAlerts.notify(message, type);
}

function renderRow(item, rowNumber, canDelete, canUrgent, canManual) {
    const isTrial = item.is_trial === true;
    const isUrgent = item.is_urgent === true;
    const isRepair = item.remark === 'repair';
    const hasScheduleNumber = item.display_no_urut !== null && item.display_no_urut !== undefined;
    const displayNumber = hasScheduleNumber ? item.display_no_urut : rowNumber;
    const hasScanData = hasCompleteScanData(item);
    const hasRepairScan = item.repair_qty !== null && item.repair_qty !== undefined;
    const urgentTitle = [
        item.urgent_created_by ? `oleh ${item.urgent_created_by}` : '',
        item.urgent_created_at || '',
        item.urgent_note || '',
    ].filter(Boolean).join(' · ');
    const urgentRemark = !isTrial && isUrgent
        ? `<span title="${escapeHtml(urgentTitle)}" class="text-xs text-gray-600 dark:text-gray-400">URGENT</span>`
        : '';
    const trialBadge = isTrial
        ? '<span class="rounded-full bg-warning-100 px-2 py-0.5 text-[10px] font-semibold text-warning-700 dark:bg-warning-500/15 dark:text-warning-300">Trial</span>'
        : '';
    const cancelButton = canDelete && item.scan_id
        ? window.joinIconActionButton('trash', 'danger', isRepair ? 'Hapus scan repair' : (isUrgent ? 'Batalkan produk urgent' : 'Batalkan scan kain'), {
            class: 'cancel-fabric-scan',
            'data-scan-id': item.scan_id,
            'data-lot': item.lot_fabric,
            'data-urgent': isUrgent ? '1' : '0',
            'data-repair': isRepair ? '1' : '0',
        })
        : '';
    const activeManualEntries = (Array.isArray(item.manual_entries) ? item.manual_entries : [])
        .filter((entry) => !entry.canceled_at);
    const latestManualEntry = activeManualEntries[activeManualEntries.length - 1];
    const positionButton = canUrgent && isUrgent
        ? window.joinIconActionButton('move', 'primary', 'Atur posisi urgent', {
            class: 'move-urgent-position',
            'data-product-uid': item.product_uid,
        })
        : '';
    const manualButton = isTrial && (
        canManual || (canDelete && Number(item.manual_entry_count) > 0)
    )
        ? window.joinIconActionButton('edit', 'primary', Number(item.manual_entry_count) > 0
            ? (canManual ? 'Lihat atau ubah input manual' : 'Lihat input manual')
            : 'Input Manual', {
            class: 'trial-manual-input',
            'data-product-uid': item.product_uid,
        })
        : '';
    const cancelManualButton = isTrial && canDelete && latestManualEntry
        ? window.joinIconActionButton('trash', 'danger', 'Batalkan input Trial', {
            class: 'cancel-trial-manual-entry',
            'data-entry-id': latestManualEntry.id,
            'data-lot': latestManualEntry.lot_fabric,
        })
        : '';
    const actions = `<div class="join-table-actions">${[positionButton, cancelButton, manualButton, cancelManualButton].filter(Boolean).join('')}</div>`;
    const emptyValue = (value) => {
        const text = value === null || value === undefined ? '' : String(value);
        const display = text || (isTrial ? '-' : '');
        return `<span class="join-cell-truncate" title="${escapeHtml(text)}">${escapeHtml(display)}</span>`;
    };
    const itemId = item.id_barang === null || item.id_barang === undefined
        ? ''
        : String(item.id_barang).trim();
    const idCell = isTrial
        ? `<span>${itemId ? emptyValue(item.id_barang) : ''}${trialBadge}</span>`
        : `<span>${emptyValue(item.id_barang)}</span>`;
    const repairTooltip = [
        item.repair_note || '',
        item.label_qty_fabric != null ? `label ${formatNumber.format(item.label_qty_fabric)} M` : '',
    ].filter(Boolean).join(' · ');
    const repairOrigin = hasRepairScan
        ? `<span class="mt-1 block text-[10px] text-gray-500 dark:text-gray-400">repair ke-${escapeHtml(item.repair_seq || '?')} dari scan tgl ${escapeHtml(formatRepairDate(item.repair_source_schedule_date))}</span>`
        : '';
    const remarkContent = hasRepairScan
        ? `<span title="${escapeHtml(repairTooltip)}" class="inline-flex whitespace-nowrap rounded-full bg-warning-100 px-2 py-0.5 text-[10px] font-semibold text-warning-700 dark:bg-warning-500/15 dark:text-warning-300">REPAIR · ${formatNumber.format(Number(item.repair_qty) || 0)} M</span>${repairOrigin}`
        : isRepair
            ? '<span class="inline-flex whitespace-nowrap rounded-full bg-warning-100 px-2 py-0.5 text-[10px] font-semibold text-warning-700 dark:bg-warning-500/15 dark:text-warning-300">REPAIR</span>'
        : (!hasScanData
                ? '<span class="text-xs text-gray-500 dark:text-gray-400" title="Slot schedule belum diisi">Slot kosong</span>'
                : '');
    const remarkCell = [urgentRemark, remarkContent].filter(Boolean).join(' ');

    const row = [
        `<span data-row-key="${escapeHtml(item.row_key)}" data-row-state="${hasScanData ? 'filled' : 'empty'}" data-repair-status="${isRepair ? 'repair' : 'normal'}" class="inline-block min-w-[2rem] whitespace-nowrap"><span data-row-number${hasScheduleNumber ? ' data-schedule-number="true"' : ''}>${escapeHtml(displayNumber)}</span></span>`,
        `<span class="tabular-nums">${escapeHtml(isTrial ? (item.schedule_time || item.scanned_at || '') : (item.scanned_at || ''))}</span>`,
        idCell,
        `<span>${emptyValue(item.customer)}</span>`,
        `<span>${emptyValue(item.fabric || item.fabric_code)}</span>`,
        `<span>${emptyValue(item.color)}</span>`,
        `<span>${emptyValue(item.ft)}</span>`,
        `<span>${emptyValue(item.foam)}</span>`,
        `<span>${emptyValue(item.size_foam)}</span>`,
        `<span>${emptyValue(item.scrim)}</span>`,
        emptyValue(item.lot_fabric),
        `<span class="tabular-nums inline-block min-w-[3rem] whitespace-nowrap text-center">${item.qty_fabric == null ? (isTrial ? '-' : '') : formatNumber.format(item.qty_fabric)}</span>`,
        `<span class="sr-only">${isRepair ? 'REPAIR' : 'NORMAL'}</span>${remarkCell}`,
        actions,
    ];

    if (row.length !== TABLE_COLUMN_COUNT) {
        throw new Error(`Baris Join Fabric memiliki ${row.length} sel; seharusnya ${TABLE_COLUMN_COUNT}.`);
    }

    return row;
}

function hasCompleteScanData(item) {
    return [item.scanned_at, item.lot_fabric, item.qty_fabric].every((value) => (
        value !== null && value !== undefined && String(value).trim() !== ''
    ));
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
    const scheduleHistory = document.querySelector('#schedule-history');
    const manualModal = document.querySelector('#trial-manual-modal');
    const commonBarcodeModal = document.querySelector('#common-barcode-modal');
    const commonItems = document.querySelector('#common-barcode-items');
    const commonPreview = document.querySelector('#common-barcode-preview');
    const commonError = document.querySelector('#common-barcode-error');
    const manualForm = document.querySelector('#trial-manual-form');
    const manualLot = document.querySelector('#manual-lot-fabric');
    const manualQty = document.querySelector('#manual-qty-fabric');
    const manualNotes = document.querySelector('#manual-notes');
    const manualSaveButton = document.querySelector('#trial-manual-save');
    if (manualModal && manualModal.parentElement !== document.body) {
        document.body.append(manualModal);
    }
    const scheduleEmpty = document.querySelector('#schedule-empty');
    const tableContainer = document.querySelector('#schedule-table-container');
    const tableScroll = table.closest('.join-table-scroll');
    const contentArea = document.querySelector('.content-area');
    const appHeader = contentArea?.querySelector(':scope > header');
    const pageHeading = document.querySelector('.join-fabric-page-heading');
    const scheduleCardHeader = document.querySelector('#join-fabric-schedule-header');
    const stickyControls = document.querySelector('#join-fabric-sticky-controls');
    const changeSchedule = document.querySelector('#change-schedule');
    const scanInput = document.querySelector('#fabric-barcode');
    const scanSubmit = document.querySelector('#fabric-scan-submit');
    const csrfToken = document.querySelector('#join-fabric-csrf')?.value || '';
    const canDelete = config.dataset.canDelete === '1';
    const canManual = config.dataset.canManual === '1';
    const statusFilter = document.querySelector('#join-fabric-status-filter');
    const statusSegment = document.querySelector('[data-status-segment]');
    const tableProgress = document.querySelector('#join-fabric-table-progress');
    const picSummary = document.querySelector('#join-fabric-pic-summary');
    const picRows = document.querySelector('#join-fabric-pic-rows');
    const achievementCards = document.querySelector('#join-fabric-achievement-cards');
    const achievementSchedule = document.querySelector('#join-fabric-achievement-schedule');
    const achievementActual = document.querySelector('#join-fabric-achievement-actual');
    const achievementValue = document.querySelector('#join-fabric-achievement-value');
    const achievementProgress = document.querySelector('.join-fabric-achievement-progress');
    const achievementBar = document.querySelector('#join-fabric-achievement-bar');
    const showEmptySlotsToggle = document.querySelector('#join-fabric-show-empty-slots');
    const showEmptySlotsSegment = document.querySelector('[data-empty-slots-segment]');
    const canUrgent = config.dataset.canUrgent === '1';
    const savedScheduleKey = `join-fabric-schedule:${config.dataset.userId}`;
    const stickyHeader = document.createElement('div');
    const stickyHeaderTable = document.createElement('table');
    stickyHeader.className = 'join-fabric-sticky-header';
    stickyHeader.setAttribute('aria-hidden', 'true');
    stickyHeaderTable.className = 'join-compact-table join-compact-table--main join-compact-table--fabric-main';
    stickyHeader.append(stickyHeaderTable);
    document.body.append(stickyHeader);

    let schedule = null;
    let items = [];
    let summary = null;
    let manualHistory = [];
    let dataTable = null;
    let columnAdjustTimer = null;
    let pendingSchedule = false;
    let checkingScheduleRevision = false;
    let pendingUrgentBarcode = null;
    let pendingManualItem = null;
    let pendingCommonBarcode = null;
    let completedCommonBarcode = null;
    let commonLabelPreview = null;
    let editingManualEntryId = null;
    let highlightedRowKey = null;
    let highlightTimer = null;
    let requestQueue = Promise.resolve();
    let activeQueuedActions = 0;
    let lastBarcode = '';
    let lastBarcodeAt = 0;
    let showEmptySlots = false;
    let stickyHeaderFrame = null;

    const visibleScheduleItems = () => (showEmptySlots
        ? items
        : items.filter((item) => item.is_trial === true || hasCompleteScanData(item)));

    const refreshStickyHeader = () => {
        if (!table.tHead) {
            return;
        }

        const colgroup = table.querySelector('colgroup')?.cloneNode(true);
        const thead = table.tHead.cloneNode(true);
        thead.querySelectorAll('[id]').forEach((element) => element.removeAttribute('id'));
        stickyHeaderTable.replaceChildren(...[colgroup, thead].filter(Boolean));
    };

    const updateStickyHeader = () => {
        stickyHeaderFrame = null;
        const appHeaderBottom = appHeader?.getBoundingClientRect().bottom ?? 0;
        const extendedStickyHeader = window.matchMedia('(min-width: 1024px)').matches
            && pageHeading?.classList.contains('has-active-schedule');
        if (extendedStickyHeader) {
            const pageHeadingHeight = pageHeading.getBoundingClientRect().height;
            const scheduleHeaderTop = appHeaderBottom + pageHeadingHeight;
            const scheduleHeaderHeight = scheduleCardHeader?.getBoundingClientRect().height ?? 0;
            pageHeading.style.setProperty('--join-fabric-page-heading-top', `${appHeaderBottom}px`);
            scheduleCardHeader?.style.setProperty('--join-fabric-schedule-header-top', `${scheduleHeaderTop}px`);
            stickyControls?.style.setProperty('--join-fabric-sticky-top', `${scheduleHeaderTop + scheduleHeaderHeight}px`);
        } else {
            stickyControls?.style.setProperty('--join-fabric-sticky-top', `${appHeaderBottom}px`);
        }
        if (!dataTable || !tableScroll || !table.tHead || scheduleContent.classList.contains('hidden')
            || tableContainer.classList.contains('hidden')) {
            stickyHeader.classList.remove('is-visible');
            return;
        }

        const headerRect = table.tHead.getBoundingClientRect();
        const tableRect = table.getBoundingClientRect();
        const scrollRect = tableScroll.getBoundingClientRect();
        const controlsRect = stickyControls?.getBoundingClientRect();
        const stickyTop = extendedStickyHeader
            ? Math.max(
                appHeaderBottom,
                pageHeading.getBoundingClientRect().bottom,
                scheduleCardHeader?.getBoundingClientRect().bottom ?? 0,
                controlsRect?.bottom ?? 0,
            )
            : controlsRect && controlsRect.top <= appHeaderBottom + 1
                ? Math.max(appHeaderBottom, controlsRect.bottom)
                : appHeaderBottom;
        const headerHeight = headerRect.height;
        if (headerRect.bottom > stickyTop || tableRect.bottom <= stickyTop + headerHeight) {
            stickyHeader.classList.remove('is-visible');
            return;
        }

        const sourceHeaders = [...table.tHead.rows[0].cells];
        const stickyHeaders = [...(stickyHeaderTable.tHead?.rows[0]?.cells ?? [])];
        const stickyColumns = [...(stickyHeaderTable.querySelector('colgroup')?.children ?? [])];
        sourceHeaders.forEach((header, index) => {
            const width = `${header.getBoundingClientRect().width}px`;
            if (stickyHeaders[index]) stickyHeaders[index].style.width = width;
            if (stickyColumns[index]) stickyColumns[index].style.width = width;
        });

        stickyHeader.style.top = `${stickyTop}px`;
        stickyHeader.style.left = `${scrollRect.left}px`;
        stickyHeader.style.width = `${scrollRect.width}px`;
        stickyHeader.style.height = `${headerHeight}px`;
        stickyHeaderTable.style.setProperty('width', `${tableRect.width}px`, 'important');
        stickyHeaderTable.style.transform = `translateX(${tableRect.left - scrollRect.left}px)`;
        stickyHeader.classList.add('is-visible');
    };

    const scheduleStickyHeaderUpdate = () => {
        if (stickyHeaderFrame === null) {
            stickyHeaderFrame = window.requestAnimationFrame(updateStickyHeader);
        }
    };

    stickyHeader.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }
        const cell = event.target.closest('th');
        const index = cell ? [...cell.parentElement.cells].indexOf(cell) : -1;
        if (index >= 0) {
            table.tHead.rows[0].cells[index]?.click();
        }
    });
    contentArea?.addEventListener('scroll', scheduleStickyHeaderUpdate, { passive: true });
    tableScroll?.addEventListener('scroll', scheduleStickyHeaderUpdate, { passive: true });
    window.addEventListener('scroll', scheduleStickyHeaderUpdate, { passive: true });
    window.addEventListener('resize', scheduleStickyHeaderUpdate);

    const updateStatusSegment = () => {
        const buttons = [...(statusSegment?.querySelectorAll('[data-status-option]') ?? [])];
        buttons.forEach((button) => {
            const active = button.dataset.statusOption === statusFilter?.value;
            button.setAttribute('aria-checked', String(active));
            button.tabIndex = active ? 0 : -1;
            button.classList.toggle('bg-brand-50', active);
            button.classList.toggle('text-brand-600', active);
            button.classList.toggle('dark:bg-brand-500/15', active);
            button.classList.toggle('dark:text-brand-400', active);
            button.classList.toggle('text-gray-500', !active);
            button.classList.toggle('dark:text-gray-400', !active);
        });
    };

    const updateShowEmptySlotsSegment = () => {
        const buttons = [...(showEmptySlotsSegment?.querySelectorAll('[data-empty-slots-option]') ?? [])];
        buttons.forEach((button) => {
            const active = button.dataset.emptySlotsOption === (showEmptySlots ? '1' : '0');
            button.setAttribute('aria-checked', String(active));
            button.tabIndex = active ? 0 : -1;
            button.classList.toggle('bg-brand-50', active);
            button.classList.toggle('text-brand-600', active);
            button.classList.toggle('dark:bg-brand-500/15', active);
            button.classList.toggle('dark:text-brand-400', active);
            button.classList.toggle('text-gray-500', !active);
            button.classList.toggle('dark:text-gray-400', !active);
        });
    };

    if (showEmptySlotsToggle) {
        showEmptySlotsToggle.checked = showEmptySlots;
    }
    updateStatusSegment();
    updateShowEmptySlotsSegment();
    statusSegment?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-status-option]');
        if (!button || !statusFilter) return;

        statusFilter.value = button.dataset.statusOption;
        statusFilter.dispatchEvent(new Event('change', { bubbles: true }));
    });
    statusSegment?.addEventListener('keydown', (event) => {
        const button = event.target.closest('[data-status-option]');
        if (!button || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;

        event.preventDefault();
        const buttons = [...statusSegment.querySelectorAll('[data-status-option]')];
        const currentIndex = buttons.indexOf(button);
        const nextIndex = (currentIndex + (event.key === 'ArrowRight' ? 1 : -1) + buttons.length) % buttons.length;
        buttons[nextIndex].click();
        buttons[nextIndex].focus();
    });
    showEmptySlotsSegment?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-empty-slots-option]');
        if (!button || !showEmptySlotsToggle) return;

        showEmptySlotsToggle.checked = button.dataset.emptySlotsOption === '1';
        showEmptySlotsToggle.dispatchEvent(new Event('change', { bubbles: true }));
    });
    showEmptySlotsSegment?.addEventListener('keydown', (event) => {
        const button = event.target.closest('[data-empty-slots-option]');
        if (!button || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;

        event.preventDefault();
        const buttons = [...showEmptySlotsSegment.querySelectorAll('[data-empty-slots-option]')];
        const nextButton = buttons.find((option) => option !== button);
        nextButton?.click();
        nextButton?.focus();
    });

    window.addEventListener('resize', () => {
        window.clearTimeout(columnAdjustTimer);
        columnAdjustTimer = window.setTimeout(() => {
            if (dataTable?.table().node().isConnected) {
                dataTable.columns.adjust();
            }
        }, 100);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && manualModal && !manualModal.classList.contains('hidden')) {
            closeManualModal();
        }
        if (event.key === 'Escape' && commonBarcodeModal && !commonBarcodeModal.classList.contains('hidden')) {
            closeCommonBarcodeModal();
        }
    });

    const renderManualEditor = (item, entry = null) => {
        const entries = (Array.isArray(item?.manual_entries) ? item.manual_entries : [])
            .filter((candidate) => !candidate.canceled_at);
        const selectedEntry = entry
            ? entries.find((candidate) => String(candidate.id) === String(entry.id)) || null
            : null;
        editingManualEntryId = selectedEntry?.id ?? null;

        manualLot.value = selectedEntry?.lot_fabric || '';
        manualQty.value = selectedEntry?.qty_fabric ?? '';
        manualNotes.value = selectedEntry?.notes || '';
        document.querySelector('#trial-manual-form-title').textContent = selectedEntry ? 'Edit input' : 'Tambah input';
        document.querySelector('#manual-entry-meta').textContent = selectedEntry
            ? `${selectedEntry.user || 'pengguna'} · ${selectedEntry.scanned_at || 'waktu tidak diketahui'}`
            : '';
        manualSaveButton.textContent = selectedEntry ? 'Simpan Perubahan' : 'Simpan';
        manualSaveButton.disabled = !canManual;
        manualLot.disabled = !canManual;
        manualQty.disabled = !canManual;
        manualNotes.disabled = !canManual;
    };

    const closeManualModal = () => {
        manualModal.classList.add('hidden');
        manualModal.classList.remove('flex');
        pendingManualItem = null;
        editingManualEntryId = null;
        scanInput?.focus();
    };

    const openManualModal = (item) => {
        pendingManualItem = item;
        document.querySelector('#manual-info-customer').textContent = item.customer || '-';
        document.querySelector('#manual-info-fabric').textContent = item.fabric || item.fabric_code || '-';
        document.querySelector('#manual-info-color').textContent = item.color || '-';
        const meter = item.schedule_meter == null ? '-' : `${formatNumber.format(item.schedule_meter)} m`;
        const rolls = item.schedule_roll == null ? '-' : `${formatNumber.format(item.schedule_roll)} roll`;
        document.querySelector('#manual-info-schedule').textContent = `${meter} / ${rolls}`;
        document.querySelector('#manual-form-error').classList.add('hidden');
        const activeEntries = (Array.isArray(item.manual_entries) ? item.manual_entries : [])
            .filter((entry) => !entry.canceled_at);
        renderManualEditor(item, activeEntries[activeEntries.length - 1] || null);
        manualModal.classList.remove('hidden');
        manualModal.classList.add('flex');
        window.requestAnimationFrame(() => manualLot.focus());
    };

    const closeCommonBarcodeModal = () => {
        commonBarcodeModal?.classList.add('hidden');
        commonBarcodeModal?.classList.remove('flex');
        pendingCommonBarcode = null;
        completedCommonBarcode = null;
        commonLabelPreview = null;
        if (scanInput) {
            scanInput.disabled = !schedule;
            if (scanSubmit) {
                scanSubmit.disabled = !schedule;
            }
            if (schedule) {
                scanInput.focus();
            }
        }
    };

    const setCommonButtonVisible = (selector, visible) => {
        const button = document.querySelector(selector);
        button.classList.toggle('hidden', !visible);
        button.classList.toggle('inline-flex', visible);
    };

    const openCommonItemSelection = (rawBarcode, result) => {
        pendingCommonBarcode = rawBarcode;
        completedCommonBarcode = null;
        commonLabelPreview = null;
        commonItems.replaceChildren();
        commonError.textContent = '';
        commonError.classList.add('hidden');
        commonPreview.classList.add('hidden');
        document.querySelector('[data-common-items-section]').classList.remove('hidden');
        setCommonButtonVisible('[data-common-back]', false);
        setCommonButtonVisible('[data-common-print]', false);
        setCommonButtonVisible('[data-common-continue]', false);
        document.querySelector('[data-common-lot]').textContent = result.lot_fabric || '-';
        document.querySelector('[data-common-qty]').textContent = `${formatNumber.format(result.qty_fabric || 0)} m`;

        const options = Array.isArray(result.items) ? result.items : [];
        if (options.length === 0) {
            commonError.textContent = 'Tidak ada item schedule dengan slot tersedia. Periksa schedule atau muat ulang halaman.';
            commonError.classList.remove('hidden');
        } else {
            commonItems.innerHTML = options.map((item) => `
                <button type="button" data-common-item-id="${escapeHtml(item.id_barang)}"
                    class="flex w-full items-center justify-between gap-3 rounded-lg border border-gray-200 bg-white px-3 py-3 text-left text-sm transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:hover:bg-gray-700">
                    <span class="min-w-0">
                        <span class="block font-semibold text-gray-800 dark:text-white/90">${escapeHtml(item.id_barang)} · ${escapeHtml(item.customer || '-')}</span>
                        <span class="mt-1 block truncate text-xs text-gray-500 dark:text-gray-400">${escapeHtml(item.model || '-')} · ${escapeHtml(item.fabric || item.fabric_code || '-')} · ${escapeHtml(item.color || '-')}</span>
                    </span>
                    <span class="shrink-0 rounded-md bg-brand-50 px-2 py-1 text-xs font-medium text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">${formatNumber.format(item.available_rolls)} slot</span>
                </button>
            `).join('');
        }

        commonBarcodeModal.classList.remove('hidden');
        commonBarcodeModal.classList.add('flex');
        scanInput.disabled = true;
        if (scanSubmit) {
            scanSubmit.disabled = true;
        }
    };

    const showCommonBarcodePreview = (preview) => {
        commonLabelPreview = preview;
        completedCommonBarcode = preview.barcode;
        const title = document.querySelector('[data-common-title]');
        const qr = document.querySelector('[data-common-qr]');
        const lines = document.querySelector('[data-common-lines]');
        title.textContent = preview.title;
        qr.src = preview.qr_code;
        document.querySelector('[data-common-payload]').textContent = preview.barcode;
        lines.replaceChildren(...preview.lines.map((line) => {
            const element = document.createElement('div');
            element.className = 'max-h-[6.4mm] overflow-hidden break-words leading-[3.2mm]';
            element.textContent = line;
            return element;
        }));
        document.querySelector('[data-common-items-section]').classList.add('hidden');
        commonPreview.classList.remove('hidden');
        setCommonButtonVisible('[data-common-back]', true);
        setCommonButtonVisible('[data-common-print]', true);
        setCommonButtonVisible('[data-common-continue]', true);
    };

    manualForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!canManual || !pendingManualItem) {
            return;
        }

        const errorElement = document.querySelector('#manual-form-error');
        errorElement.textContent = '';
        errorElement.classList.add('hidden');
        manualSaveButton.disabled = true;
        manualSaveButton.textContent = 'Menyimpan...';
        const body = {
            schedule_code: schedule.prod_id,
            product_uid: pendingManualItem.product_uid,
            lot_fabric: manualLot.value.trim(),
            qty_fabric: manualQty.value,
            notes: manualNotes.value.trim() || null,
        };
        const url = editingManualEntryId
            ? config.dataset.manualUpdateUrlTemplate.replace('__SCAN_ID__', encodeURIComponent(editingManualEntryId))
            : config.dataset.manualStoreUrl;
        try {
            const result = await requestJson(url, editingManualEntryId ? 'PUT' : 'POST', csrfToken, body);
            applyResult(result, false, true);
            pendingManualItem = result.item || pendingManualItem;
            const activeEntries = (Array.isArray(pendingManualItem.manual_entries) ? pendingManualItem.manual_entries : [])
                .filter((entry) => !entry.canceled_at);
            renderManualEditor(pendingManualItem, activeEntries[activeEntries.length - 1] || null);
        } catch (error) {
            errorElement.textContent = error.message;
            errorElement.classList.remove('hidden');
            showNotice(error.message, 'error', false, true);
        } finally {
            manualSaveButton.disabled = !canManual;
            manualSaveButton.textContent = editingManualEntryId ? 'Simpan Perubahan' : 'Simpan';
        }
    });

    manualModal?.querySelectorAll('[data-close-manual-modal]').forEach((button) => {
        button.addEventListener('click', closeManualModal);
    });
    manualModal?.addEventListener('click', (event) => {
        if (event.target === manualModal) closeManualModal();
    });

    const styleJoinFabricRow = (row) => {
        const marker = row.querySelector('[data-row-key]');
        if (!marker) {
            return;
        }

        row.dataset.rowKey = marker.dataset.rowKey;
        row.classList.remove(
            'join-fabric-row--filled',
            'join-fabric-row--empty',
            'join-fabric-row--repair',
            'join-fabric-row--highlighted',
        );
        row.classList.add(
            'border-b',
            'border-gray-100',
            'dark:border-gray-800',
            marker.dataset.rowState === 'filled'
                ? 'join-fabric-row--filled'
                : 'join-fabric-row--empty',
        );
        if (marker.dataset.repairStatus === 'repair') {
            row.classList.add('join-fabric-row--repair');
        }
        if (marker.dataset.rowKey === highlightedRowKey) {
            row.classList.add('join-fabric-row--highlighted');
        }
    };

    table.addEventListener('datatable:configuring', (event) => {
        const headers = Array.from(table.tHead?.rows[0]?.cells ?? []);
        if (headers.length !== TABLE_COLUMN_COUNT) {
            throw new Error(`Tabel Join Fabric memiliki ${headers.length} header; seharusnya ${TABLE_COLUMN_COUNT}.`);
        }

        event.detail.options.columns = Array.from({ length: TABLE_COLUMN_COUNT }, (_, index) => ({
            data: index,
            defaultContent: '',
            width: TABLE_COLUMN_WIDTHS[index],
        }));
        event.detail.options.ordering = false;
        event.detail.options.paging = false;
        event.detail.options.searching = true;
        event.detail.options.layout = {
            topStart: null,
            topEnd: null,
            bottomStart: null,
            bottomEnd: null,
        };
        event.detail.options.columnDefs = [
            {
                targets: 0,
                orderable: false,
                searchable: false,
                createdCell: (cell) => cell.classList.add('sticky', 'left-0', 'z-10', 'whitespace-nowrap', 'bg-white', 'dark:bg-gray-900'),
            },
            {
                targets: 11,
                createdCell: (cell) => cell.classList.add('whitespace-nowrap', 'text-center', 'tabular-nums'),
            },
            {
                targets: 12,
                orderable: false,
                searchable: true,
            },
            {
                targets: ACTION_COLUMN_INDEX,
                orderable: false,
                searchable: false,
                createdCell: (cell) => cell.classList.add('sticky', 'right-0', 'z-10', 'bg-white', 'dark:bg-gray-900'),
            },
        ];
        event.detail.options.createdRow = styleJoinFabricRow;
    });

    table.addEventListener('datatable:initialized', (event) => {
        dataTable = event.detail.dataTable;
        refreshStickyHeader();
        scheduleStickyHeaderUpdate();
        dataTable.on('draw', () => {
            const filteredRows = dataTable.rows({ search: 'applied', order: 'applied' }).nodes().toArray();
            filteredRows.forEach((row, index) => {
                const number = row.cells[0]?.querySelector('[data-row-number]');
                if (number && number.dataset.scheduleNumber !== 'true') {
                    number.textContent = String(index + 1);
                }
            });

            const emptyCell = table.querySelector('.dt-empty, .dataTables_empty');
            if (emptyCell && dataTable.rows().count() === 0) {
                emptyCell.textContent = 'Belum ada item yang discan. Scan barcode kain untuk memulai.';
            }
            refreshStickyHeader();
            scheduleStickyHeaderUpdate();
        });
        statusFilter?.addEventListener('change', () => {
            updateStatusSegment();
            if (!dataTable) {
                return;
            }
            const patterns = {
                all: '',
                normal: '^NORMAL',
                repair: '^REPAIR',
            };
            const selected = statusFilter.value;
            dataTable.column(12).search(patterns[selected] ?? '', true, false).draw();
        });
        showEmptySlotsToggle?.addEventListener('change', () => {
            showEmptySlots = showEmptySlotsToggle.checked;
            updateShowEmptySlotsSegment();
            drawItems();
        });
        if (items.length > 0) {
            drawItems();
        }
    }, { once: true });

    const updateTableProgress = () => {
        if (!tableProgress || !summary) {
            return;
        }

        const regularTarget = Math.max(Number(summary.target_roll) || 0, 0);
        const trialTarget = Math.max(Number(summary.trial_target_roll) || 0, 0);
        const totalSlots = regularTarget + trialTarget;
        const regularSlots = new Set();
        let trialScans = 0;

        items.forEach((item) => {
            if (!hasCompleteScanData(item)) {
                return;
            }
            if (item.is_trial) {
                trialScans += Math.max(Number(item.manual_entry_count) || 0, 1);
                return;
            }

            const slotNo = Number(item.slot_no);
            const productTarget = Number(item.product_target_roll);
            if (Number.isInteger(slotNo) && slotNo > 0 && slotNo <= productTarget) {
                regularSlots.add(`${item.product_uid || item.id}:${slotNo}`);
            }
        });

        const scannedSlots = Math.min(totalSlots, regularSlots.size + Math.min(trialScans, trialTarget));
        tableProgress.textContent = `Terscan ${formatNumber.format(scannedSlots)} dari ${formatNumber.format(totalSlots)} slot · Sisa ${formatNumber.format(Math.max(totalSlots - scannedSlots, 0))}`;
    };

    const updateAchievementCard = () => {
        if (!achievementCards || !summary || !achievementSchedule || !achievementActual
            || !achievementValue || !achievementProgress || !achievementBar) {
            return;
        }

        const scheduleMeter = Math.max(Number(summary.target_meter) || 0, 0);
        const actualMeter = Math.max(Number(summary.actual_meter) || 0, 0);
        const achievement = scheduleMeter > 0 ? actualMeter / scheduleMeter * 100 : null;
        const progress = achievement === null ? 0 : Math.min(100, achievement);

        achievementSchedule.textContent = `${formatNumber.format(scheduleMeter)} m`;
        achievementActual.textContent = `${formatNumber.format(actualMeter)} m`;
        achievementValue.textContent = achievement === null ? '-' : `${formatNumber.format(achievement)}%`;
        achievementBar.style.transform = `scaleX(${progress / 100})`;
        achievementProgress.setAttribute('aria-valuenow', String(progress));
        achievementCards.classList.remove('hidden');
    };

    const updatePicSummary = () => {
        if (!picSummary || !picRows || !summary) {
            return;
        }

        const picCounts = new Map();
        const addScan = (name) => {
            const pic = String(name ?? '').trim();
            if (pic) {
                picCounts.set(pic, (picCounts.get(pic) ?? 0) + 1);
            }
        };
        items.forEach((item) => {
            if (item.is_trial) {
                (item.manual_entries ?? []).forEach((entry) => addScan(entry.user));
            } else if (item.scan_id) {
                addScan(item.scan_user);
            }
        });

        picRows.replaceChildren();
        const rows = [...picCounts.entries()].sort(([leftName, leftCount], [rightName, rightCount]) => (
            rightCount - leftCount || leftName.localeCompare(rightName)
        ));
        if (rows.length === 0) {
            const row = picRows.insertRow();
            const cell = row.insertCell();
            cell.colSpan = 2;
            cell.textContent = 'Belum ada scan';
        } else {
            rows.forEach(([name, count]) => {
                const row = picRows.insertRow();
                row.insertCell().textContent = name;
                row.insertCell().textContent = formatNumber.format(count);
            });
        }
        picSummary.classList.remove('hidden');
    };

    const updateScheduleHistory = () => {
        if (!scheduleHistory || !schedule) {
            return;
        }
        const revisions = schedule.revision_history || [];
        scheduleHistory.dataset.revisionHistory = JSON.stringify(revisions);
        scheduleHistory.dataset.manualHistory = JSON.stringify(manualHistory);
        scheduleHistory.dataset.revisionTitle = `Riwayat revisi · ${schedule.schedule_date} · ${schedule.shift}`;
        scheduleHistory.classList.toggle('hidden', revisions.length === 0 && manualHistory.length === 0);
    };

    const focusHighlightedRow = () => {
        if (!highlightedRowKey || !dataTable) {
            return;
        }

        window.requestAnimationFrame(() => {
            window.setTimeout(() => {
                const appliedRows = dataTable.rows({ search: 'applied', order: 'applied' }).nodes().toArray();
                const highlightedRow = appliedRows.find((row) => row.dataset.rowKey === highlightedRowKey);
                if (!highlightedRow) {
                    return;
                }

                highlightedRow.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' });
            }, 50);
        });
    };

    const drawItems = () => {
        if (!dataTable) {
            const error = new Error('DataTables belum siap saat data Join Fabric akan ditampilkan.');
            console.error('Gagal merender tabel Join Fabric.', error);
            showNotice(error.message, 'error');
            return;
        }

        try {
            const visibleItems = visibleScheduleItems();
            const rows = visibleItems.map((item, index) => renderRow(item, index + 1, canDelete, canUrgent, canManual));
            const headerCount = Array.from(table.tHead?.rows[0]?.cells ?? []).length;
            if (headerCount !== TABLE_COLUMN_COUNT || rows.some((row) => row.length !== headerCount)) {
                throw new Error(`Skema tabel tidak cocok: ${headerCount} header dan ${rows[0]?.length ?? 0} sel data.`);
            }

            dataTable.clear();
            dataTable.rows.add(rows);
            dataTable.draw(false);
            dataTable.columns.adjust();
            focusHighlightedRow();
        } catch (error) {
            console.error('Gagal merender tabel Join Fabric.', error);
            showNotice(`Data tabel Join Fabric gagal ditampilkan: ${error.message}`, 'error');
        }
    };

    const drawUpdatedItems = (updatedItems, removedRowKeys = []) => {
        if (!dataTable) {
            drawItems();
            return;
        }

        const updatedByKey = new Map(updatedItems.map((item) => [item.row_key, item]));
        const removedKeys = new Set(removedRowKeys);
        const visibleItems = visibleScheduleItems();
        const visibleByKey = new Map(visibleItems.map((item, index) => [
            item.row_key,
            { item, rowNumber: index + 1 },
        ]));
        const updatedKeys = new Set();
        const rowsToRemove = [];
        const rowsToStyle = [];
        const rowsToAdd = [];

        dataTable.rows({ search: 'none' }).every(function () {
            const rowData = this.data();
            const rowKey = rowData?.[0]?.match(/data-row-key="([^"]*)"/)?.[1];
            if (removedKeys.has(rowKey)) {
                rowsToRemove.push(this);
                return;
            }

            const visibleRow = visibleByKey.get(rowKey);
            if (!visibleRow) {
                if (updatedByKey.has(rowKey)) {
                    rowsToRemove.push(this);
                }
                return;
            }

            this.data(renderRow(visibleRow.item, visibleRow.rowNumber, canDelete, canUrgent, canManual));
            updatedKeys.add(rowKey);
            rowsToStyle.push(this);
        });

        rowsToRemove.forEach((row) => row.remove());
        updatedItems.forEach((item) => {
            const visibleRow = visibleByKey.get(item.row_key);
            if (visibleRow && !updatedKeys.has(item.row_key)) {
                rowsToAdd.push(renderRow(visibleRow.item, visibleRow.rowNumber, canDelete, canUrgent, canManual));
            }
        });
        if (rowsToAdd.length > 0) {
            dataTable.rows.add(rowsToAdd);
        }

        dataTable.draw(false);
        dataTable.columns.adjust();
        rowsToStyle.forEach((row) => {
            const node = row.node();
            if (node) {
                styleJoinFabricRow(node);
            }
        });
        focusHighlightedRow();
    };

    const drawOrderedItems = (updatedItems) => {
        if (!dataTable) {
            drawItems();
            return;
        }

        const updatedByKey = new Map(updatedItems.map((item) => [item.row_key, item]));
        const currentRowsByKey = new Map();
        dataTable.rows({ search: 'none' }).every(function () {
            const rowData = this.data();
            const rowKey = rowData?.[0]?.match(/data-row-key="([^"]*)"/)?.[1];
            if (rowKey) {
                currentRowsByKey.set(rowKey, rowData);
            }
        });

        const visibleItems = visibleScheduleItems();
        const rows = visibleItems.map((item, index) => (
            updatedByKey.has(item.row_key) || !currentRowsByKey.has(item.row_key)
                ? renderRow(item, index + 1, canDelete, canUrgent, canManual)
                : currentRowsByKey.get(item.row_key)
        ));

        dataTable.clear();
        dataTable.rows.add(rows);
        dataTable.draw(false);
        dataTable.columns.adjust();
        focusHighlightedRow();
    };

    const applyResult = (result, canceled = false, scanned = false, notifyAsCrud = false) => {
        const isPartialUpdate = Array.isArray(result.updated_items);
        const removedRowKeys = Array.isArray(result.removed_row_keys) ? result.removed_row_keys : [];
        const orderedRowKeys = Array.isArray(result.ordered_row_keys) ? result.ordered_row_keys : null;
        if (Array.isArray(result.items)) {
            items = result.items;
        } else if (isPartialUpdate) {
            const removedKeys = new Set(removedRowKeys);
            const updatedByKey = new Map(result.updated_items.map((item) => [item.row_key, item]));
            items = items
                .filter((item) => !removedKeys.has(item.row_key))
                .map((item) => updatedByKey.get(item.row_key) || item);
            const existingKeys = new Set(items.map((item) => item.row_key));
            result.updated_items.forEach((item) => {
                if (!existingKeys.has(item.row_key)) {
                    items.push(item);
                }
            });
            if (orderedRowKeys) {
                const itemsByKey = new Map(items.map((item) => [item.row_key, item]));
                items = orderedRowKeys.map((rowKey) => itemsByKey.get(rowKey)).filter(Boolean);
            }
        }
        summary = result.summary;
        const previousRevision = schedule?.revisi;
        let revisionChanged = false;
        if (Array.isArray(result.manual_history)) {
            manualHistory = result.manual_history;
        }
        if (result.schedule) {
            revisionChanged = previousRevision !== undefined
                && Number(previousRevision) !== Number(result.schedule.revisi);
            schedule = {
                ...schedule,
                ...result.schedule,
                revision_history: result.schedule.revision_history ?? schedule?.revision_history ?? [],
            };
            scheduleInput.value = schedule.prod_id;
            const identity = {
                schedule_date: schedule.schedule_date,
                shift: schedule.shift,
            };
            window.localStorage.setItem(savedScheduleKey, JSON.stringify(identity));
            const query = new URLSearchParams(identity);
            window.history.replaceState(null, '', `${window.location.pathname}?${query.toString()}`);
        }
        highlightedRowKey = canceled || !result.item ? null : result.item.row_key;
        window.clearTimeout(highlightTimer);
        if (orderedRowKeys) {
            drawOrderedItems(result.updated_items);
        } else if (isPartialUpdate) {
            drawUpdatedItems(result.updated_items, removedRowKeys);
        } else {
            drawItems();
        }
        updateTableProgress();
        updateAchievementCard();
        updatePicSummary();
        updateScheduleHistory();
        if (highlightedRowKey) {
            const rowKey = highlightedRowKey;
            highlightTimer = window.setTimeout(() => {
                highlightedRowKey = null;
                dataTable.rows().nodes().toArray().forEach((row) => {
                    const marker = row.querySelector('[data-row-key]');
                    if (marker?.dataset.rowKey !== rowKey) {
                        return;
                    }

                    styleJoinFabricRow(row);
                });
            }, HIGHLIGHT_TIMEOUT_MS);
        }
        showNotice(
            `${result.message}${revisionChanged ? ' Jadwal telah diperbarui ke revisi terbaru.' : ''}`,
            'success',
            scanned,
            scanned || notifyAsCrud,
        );
    };

    const loadSchedule = async (
        scheduleCode = scheduleInput.value.trim(),
        identity = null,
        restoring = false,
        automaticRefresh = false,
    ) => {
        if ((!scheduleCode && !identity) || pendingSchedule) {
            return false;
        }

        pendingSchedule = true;
        scheduleSubmit.disabled = true;
        scheduleSubmit.textContent = 'Memuat...';

        try {
            const exactRevision = new URLSearchParams(window.location.search).get('exact_revision') === '1';
            const result = await requestJson(config.dataset.resolveUrl, 'POST', csrfToken, identity
                ? { schedule_date: identity.schedule_date, shift: identity.shift }
                : { schedule_code: scheduleCode, exact_revision: exactRevision });
            schedule = result.schedule;
            items = result.items;
            summary = result.summary;
            manualHistory = result.manual_history || [];
            scheduleInput.value = schedule.prod_id;
            const selectedIdentity = {
                schedule_date: schedule.schedule_date,
                shift: schedule.shift,
            };
            window.localStorage.setItem(savedScheduleKey, JSON.stringify(selectedIdentity));
            const query = new URLSearchParams(selectedIdentity);
            window.history.replaceState(null, '', `${window.location.pathname}?${query.toString()}`);
            const date = new Date(`${schedule.schedule_date}T00:00:00`);
            scheduleHeading.textContent = formatDate.format(date);
            updateTableProgress();
            updateAchievementCard();
            updatePicSummary();
            updateScheduleHistory();
            scheduleSection.classList.add('hidden');
            scheduleContent.classList.remove('hidden');
            pageHeading?.classList.add('has-active-schedule');
            const targetSlotCount = Math.max(Number(summary.target_roll) || 0, 0)
                + Math.max(Number(summary.trial_target_roll) || 0, 0);
            const hasScannedRows = items.some((item) => hasCompleteScanData(item));
            const hasScheduleRows = targetSlotCount > 0 || hasScannedRows;
            scheduleEmpty.classList.toggle('hidden', hasScheduleRows);
            tableContainer.classList.toggle('hidden', !hasScheduleRows);
            if (scanInput) {
                scanInput.disabled = targetSlotCount === 0;
            }
            if (scanSubmit) {
                scanSubmit.disabled = targetSlotCount === 0;
            }
            drawItems();
            scheduleStickyHeaderUpdate();
            if (requestedScanId) {
                const targetScan = items.find((item) => String(item.scan_id) === requestedScanId);
                if (targetScan) {
                    highlightedRowKey = targetScan.row_key;
                    drawItems();
                    window.setTimeout(() => {
                        highlightedRowKey = null;
                        drawItems();
                    }, HIGHLIGHT_TIMEOUT_MS);
                }
            }
            const localDate = new Date();
            const today = [
                localDate.getFullYear(),
                String(localDate.getMonth() + 1).padStart(2, '0'),
                String(localDate.getDate()).padStart(2, '0'),
            ].join('-');
            const scheduleMessage = automaticRefresh
                ? `Jadwal diperbarui otomatis ke revisi ${schedule.revisi}.`
                : schedule.schedule_date !== today
                    ? `${result.message} Jadwal ini bukan untuk hari ini (${schedule.schedule_date}).`
                    : result.message;
            showNotice(scheduleMessage, 'success', !restoring, !restoring && !automaticRefresh);
            if (items.length > 0) {
                window.setTimeout(() => scanInput?.focus(), 50);
            }
            return true;
        } catch (error) {
            if (restoring) {
                window.localStorage.removeItem(savedScheduleKey);
                window.history.replaceState(null, '', window.location.pathname);
                showNotice(`${error.message} Jadwal tersimpan telah dibersihkan.`, 'error');
                return false;
            }
            showNotice(error.message, 'error', true, true);
            scheduleInput.select();
            scheduleInput.focus();
            return false;
        } finally {
            pendingSchedule = false;
            scheduleSubmit.disabled = false;
            scheduleSubmit.textContent = 'Buka Schedule';
        }
    };
    refreshScheduleForRevision = () => {
        if (!schedule) {
            return Promise.resolve(false);
        }

        return loadSchedule('', {
            schedule_date: schedule.schedule_date,
            shift: schedule.shift,
        }, true);
    };
    const canCheckScheduleRevision = () => schedule
        && !pendingSchedule
        && activeQueuedActions === 0
        && !pendingManualItem
        && !pendingUrgentBarcode
        && (!manualModal || manualModal.classList.contains('hidden'))
        && !window.Swal?.isVisible()
        && !scanInput?.value.trim();
    const checkScheduleRevision = async () => {
        if (checkingScheduleRevision || document.hidden || !canCheckScheduleRevision()) {
            return;
        }

        checkingScheduleRevision = true;
        try {
            const identity = {
                schedule_date: schedule.schedule_date,
                shift: schedule.shift,
            };
            const result = await requestJson(config.dataset.revisionUrl, 'POST', csrfToken, identity);
            if (
                result.schedule.prod_id !== schedule.prod_id
                || Number(result.schedule.revisi) !== Number(schedule.revisi)
                || Number(result.schedule.schedule_version) !== Number(schedule.schedule_version)
            ) {
                if (canCheckScheduleRevision()) {
                    await loadSchedule('', identity, false, true);
                }
            }
        } catch (error) {
            console.warn('Pemeriksaan revisi Join Fabric gagal.', error);
        } finally {
            checkingScheduleRevision = false;
        }
    };
    window.setInterval(checkScheduleRevision, REVISION_POLL_INTERVAL_MS);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            checkScheduleRevision();
        }
    });
    window.addEventListener('focus', checkScheduleRevision);

    const processDuplicateLabel = async (barcode, result) => {
        if (!window.Swal?.fire) {
            throw new Error('SweetAlert2 tidak tersedia untuk konfirmasi label duplikat.');
        }
        if (result.anomaly || !result.finish_good) {
            const message = 'Hasil Finish Good untuk label ini tidak ditemukan';
            await window.Swal.fire({
                icon: 'error',
                title: message,
                text: 'Tidak ada data yang disimpan. Hubungi administrator dan periksa log aplikasi.',
                confirmButtonText: 'Tutup',
            });
            scanInput?.focus();
            return;
        }

        const label = result.label;
        const firstScan = result.previous_scans?.[0] || {};
        const previousLines = (result.previous_scans || []).map((scan) => {
            const detail = scan.type === 'repair' ? ` · repair ke-${scan.repair_seq}` : ' · normal';
            const canceled = scan.canceled ? ' · dibatalkan' : '';
            return `<li>${escapeHtml(scan.schedule_date || '-')} · ${escapeHtml(scan.schedule || '-')} · ${escapeHtml(scan.scanned_at || '-')} · ${escapeHtml(scan.user || '-')}${detail}${canceled}</li>`;
        }).join('');
        const nextRepair = Number(result.repair_count || 0) + 1;
        const dialog = await window.Swal.fire({
            icon: 'warning',
            title: 'Label sudah pernah discan',
            html: `<p class="text-sm text-gray-700 dark:text-gray-200">Label <strong>${escapeHtml(label.id_barang)}|${escapeHtml(label.lot)}|${formatNumber.format(label.qty)}</strong> sudah discan pada <strong>${escapeHtml(firstScan.schedule_date || '-')} / ${escapeHtml(firstScan.schedule || '-')}</strong> oleh <strong>${escapeHtml(firstScan.user || '-')}</strong>.</p><ul class="mt-3 list-disc space-y-1 pl-5 text-left text-xs text-gray-600 dark:text-gray-300">${previousLines}</ul>${result.repair_count ? `<p class="mt-3 text-xs text-gray-600 dark:text-gray-300">Catatan repair berikutnya: repair ke-${nextRepair}.</p>` : ''}`,
            showDenyButton: true,
            confirmButtonText: 'Ini item REPAIR',
            denyButtonText: 'Kesalahan scan 2 kali',
            confirmButtonColor: '#f79009',
            denyButtonColor: '#667085',
            reverseButtons: true,
            focusDeny: true,
            allowEscapeKey: true,
            allowOutsideClick: true,
        });

        if (dialog.isDenied) {
            showNotice('Scan dibatalkan; tidak ada data atau stok yang berubah.', 'warning', false, true);
            scanInput?.focus();
            return;
        }
        if (!dialog.isConfirmed) {
            scanInput?.focus();
            return;
        }

        const repairForm = await window.Swal.fire({
            title: `Repair ke-${nextRepair}`,
            html: `<p class="mb-3 text-left text-xs text-gray-600 dark:text-gray-300">Label ${escapeHtml(label.id_barang)} · ${escapeHtml(label.lot)} · ${formatNumber.format(label.qty)} M</p><label class="block text-left text-sm">Qty repair (M)<input id="join-fabric-repair-qty" type="number" min="0.01" max="${Number(label.qty)}" step="0.01" value="${Number(label.qty)}" class="swal2-input !mx-0 !mt-2 !w-full"></label><label class="mt-3 block text-left text-sm">Catatan repair<textarea id="join-fabric-repair-note" maxlength="2000" class="swal2-textarea !mx-0 !mt-2 !w-full" placeholder="Wajib, minimal 3 karakter"></textarea></label>`,
            showCancelButton: true,
            confirmButtonText: 'Simpan repair',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#f79009',
            cancelButtonColor: '#667085',
            reverseButtons: true,
            focusConfirm: false,
            didOpen: () => document.querySelector('#join-fabric-repair-qty')?.focus(),
            preConfirm: () => {
                const qty = Number(document.querySelector('#join-fabric-repair-qty')?.value);
                const note = document.querySelector('#join-fabric-repair-note')?.value.trim() || '';
                if (!Number.isFinite(qty) || qty <= 0 || qty > Number(label.qty)) {
                    window.Swal.showValidationMessage('Qty repair harus lebih dari 0 dan tidak boleh melebihi qty label.');
                    return false;
                }
                if (note.length < 3) {
                    window.Swal.showValidationMessage('Catatan repair wajib diisi minimal 3 karakter.');
                    return false;
                }

                return { qty, note };
            },
        });
        if (!repairForm.isConfirmed) {
            scanInput?.focus();
            return;
        }

        const saved = await requestJson(config.dataset.repairStoreUrl, 'POST', csrfToken, {
            schedule_code: schedule.prod_id,
            barcode,
            repair_qty: repairForm.value.qty,
            repair_note: repairForm.value.note,
        });
        applyResult(saved, false, true);
        scanInput?.focus();
    };

    const submitScan = async (
        barcode,
        confirmationType = null,
        urgent = null,
        confirmedSchedule = null,
        autoStockConfirmed = false,
    ) => {
        try {
            if (barcode.split('|', 1)[0].trim().toUpperCase() === 'TRIAL') {
                const result = await requestJson(config.dataset.trialQrUrl, 'POST', csrfToken, {
                    schedule_code: schedule.prod_id,
                    qr: barcode,
                });
                applyResult(result, false, true);
                if (canManual && result.item?.is_trial) {
                    openManualModal(result.item);
                }
                return;
            }

            const result = await requestJson(config.dataset.scanUrl, 'POST', csrfToken, {
                schedule_code: schedule.prod_id,
                barcode,
                ...(confirmationType ? { confirmation_type: confirmationType } : {}),
                ...(autoStockConfirmed ? { auto_stock_confirmed: true } : {}),
                ...(urgent ? {
                    urgent,
                    confirmation_revision: confirmedSchedule?.revisi,
                    confirmation_schedule_version: confirmedSchedule?.schedule_version,
                } : {}),
            });
            if (result.common_item_selection_required) {
                openCommonItemSelection(barcode, result);
                return;
            }
            if (result.confirmation_required === 'auto_stock_adjustment') {
                if (!window.Swal?.fire) {
                    throw new Error('SweetAlert2 tidak tersedia untuk konfirmasi penambahan stok otomatis.');
                }
                const confirmation = await window.Swal.fire({
                    icon: 'warning',
                    title: 'Stok warehouse kurang',
                    text: result.message,
                    showCancelButton: true,
                    confirmButtonText: 'Lanjutkan',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#f79009',
                    reverseButtons: true,
                });
                if (confirmation.isConfirmed) {
                    await submitScan(barcode, confirmationType, urgent, confirmedSchedule, true);
                } else {
                    if (confirmationType === CONFIRMATION_URGENT) {
                        pendingUrgentBarcode = null;
                    }
                    showNotice('Scan dibatalkan; stok tidak berubah.', 'warning', false, true);
                }
                return;
            }
            if (result.confirmation_required === CONFIRMATION_URGENT) {
                if (config.dataset.canUrgent !== '1') {
                    throw new Error('Hubungi supervisor untuk mencatat barang urgent.');
                }
                if (!window.Swal?.fire) {
                    throw new Error('Dialog konfirmasi urgent tidak tersedia. Muat ulang halaman atau hubungi supervisor.');
                }
                const item = result.item_master || {};
                const itemInfo = [
                    item.customer || '-',
                    item.model || '-',
                    item.fabric || '-',
                    item.color || '-',
                ].join(' · ');
                const dialog = await window.Swal.fire({
                    title: `ID ${escapeHtml(item.id_barang)} tidak ada di jadwal`,
                    html: `<p class="mx-auto max-w-full truncate text-sm text-gray-600 dark:text-gray-300" title="${escapeHtml(itemInfo)}">${escapeHtml(itemInfo)}</p><p class="mt-2 text-sm text-gray-700 dark:text-gray-200">Apakah ini barang urgent?</p>`,
                    width: 'min(32rem, calc(100vw - 2rem))',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, urgent',
                    cancelButtonText: 'Batal',
                    focusConfirm: true,
                    allowEscapeKey: true,
                    allowOutsideClick: true,
                    reverseButtons: false,
                });
                if (!dialog.isConfirmed) {
                    pendingUrgentBarcode = null;
                    scanInput.value = '';
                    scanInput.focus();
                    return;
                }
                const anchors = Array.isArray(result.anchors) ? result.anchors : [];
                if (anchors.length === 0) {
                    throw new Error('Pilihan urutan urgent tidak tersedia. Muat ulang jadwal lalu scan kembali.');
                }
                const positionItemInfo = [
                    item.customer || '-',
                    item.model || '-',
                    item.fabric || item.fabric_code || '-',
                    item.color || '-',
                ].join(' · ');
                const position = await window.Swal.fire({
                    title: 'Atur urutan barang urgent',
                    html: `<p class="mx-auto max-w-full break-all text-sm text-gray-600 dark:text-gray-300">ID ${escapeHtml(item.id_barang)} · Barcode ${escapeHtml(barcode)}</p><p class="mt-1 mx-auto max-w-full break-words text-sm text-gray-600 dark:text-gray-300">${escapeHtml(positionItemInfo)}</p><div class="mt-4 w-full max-w-full text-left text-sm" style="display:block; width:100%; max-width:100%; margin-top:32px; box-sizing:border-box; white-space:nowrap; overflow:hidden;"><label for="urgent-position-input" style="display:inline-block; width:72px; margin:0; vertical-align:middle;">No Urut</label><input id="urgent-position-input" type="text" maxlength="32" autocomplete="off" placeholder="Contoh: 36A atau 37b" class="swal2-input !m-0 !max-w-none" style="display:inline-block; width:calc(100% - 82px); max-width:calc(100% - 82px); min-width:0; margin:0; vertical-align:middle; box-sizing:border-box;"></div>`,
                    width: 'min(32rem, calc(100vw - 2rem))',
                    showCancelButton: true,
                    confirmButtonText: 'Simpan & Lanjutkan Scan',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#465fff',
                    cancelButtonColor: '#667085',
                    reverseButtons: true,
                    focusCancel: true,
                    preConfirm: () => {
                        const value = document.querySelector('#urgent-position-input')?.value.trim() || '';
                        const match = value.match(/^(0|[1-9][0-9]*)([a-z]{1,8})$/i);
                        if (!match) {
                            window.Swal.showValidationMessage('Masukkan urutan seperti 36A atau 37b.');
                            return false;
                        }
                        if (!anchors.some((anchor) => Number(anchor.number) === Number(match[1]))) {
                            window.Swal.showValidationMessage(`Nomor dasar ${match[1]} tidak ditemukan pada jadwal.`);
                            return false;
                        }

                        return { position: value };
                    },
                });
                if (!position.isConfirmed) {
                    scanInput?.focus();
                    return;
                }
                pendingUrgentBarcode = barcode;
                await submitScan(
                    barcode,
                    CONFIRMATION_URGENT,
                    { rolls: 1, ...position.value },
                    result.schedule,
                );
                return;
            }
            applyResult(result, false, true);
            if (confirmationType === CONFIRMATION_URGENT) {
                pendingUrgentBarcode = null;
            }
        } catch (error) {
            if (confirmationType === CONFIRMATION_URGENT) {
                pendingUrgentBarcode = null;
            }
            if (error.message === 'Label sudah discan.') {
                try {
                    const duplicate = await requestJson(config.dataset.scanCheckUrl, 'POST', csrfToken, {
                        schedule_code: schedule.prod_id,
                        barcode,
                    });
                    if (duplicate.duplicate) {
                        await processDuplicateLabel(barcode, duplicate);
                    } else {
                        showNotice(error.message, 'error', false, true);
                    }
                } catch (checkError) {
                    showNotice(checkError.message, 'error', false, true);
                }
                return;
            }
            const noticeType = error.scheduleRefreshed || error.message.includes('melebihi sisa stok')
                ? 'warning'
                : 'error';
            showNotice(error.message, noticeType, true, true);
        } finally {
            if (!pendingUrgentBarcode) {
                scanInput?.focus();
            }
        }
    };

    commonItems?.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-common-item-id]');
        if (!(button instanceof HTMLButtonElement) || !pendingCommonBarcode) {
            return;
        }

        commonItems.querySelectorAll('button').forEach((option) => {
            option.disabled = true;
        });
        commonError.textContent = '';
        commonError.classList.add('hidden');

        try {
            const preview = await requestJson(config.dataset.commonPreviewUrl, 'POST', csrfToken, {
                schedule_code: schedule.prod_id,
                barcode: pendingCommonBarcode,
                item_id: button.dataset.commonItemId,
            });
            showCommonBarcodePreview(preview);
        } catch (error) {
            commonError.textContent = error.message;
            commonError.classList.remove('hidden');
            commonItems.querySelectorAll('button').forEach((option) => {
                option.disabled = false;
            });
            showNotice(error.message, 'error', false, true);
        }
    });

    document.querySelectorAll('[data-common-close]').forEach((button) => {
        button.addEventListener('click', closeCommonBarcodeModal);
    });
    commonBarcodeModal?.addEventListener('click', (event) => {
        if (event.target === commonBarcodeModal) {
            closeCommonBarcodeModal();
        }
    });
    document.querySelector('[data-common-back]')?.addEventListener('click', () => {
        completedCommonBarcode = null;
        commonLabelPreview = null;
        commonPreview.classList.add('hidden');
        document.querySelector('[data-common-items-section]').classList.remove('hidden');
        setCommonButtonVisible('[data-common-back]', false);
        setCommonButtonVisible('[data-common-print]', false);
        setCommonButtonVisible('[data-common-continue]', false);
        commonItems.querySelectorAll('button').forEach((option) => {
            option.disabled = false;
        });
    });
    document.querySelector('[data-common-continue]')?.addEventListener('click', () => {
        if (!completedCommonBarcode) {
            showNotice('Pilih item schedule untuk melengkapi barcode terlebih dahulu.', 'error');
            return;
        }
        const barcode = completedCommonBarcode;
        closeCommonBarcodeModal();
        enqueue(() => submitScan(barcode));
    });
    document.querySelector('[data-common-print]')?.addEventListener('click', () => {
        if (!commonLabelPreview) {
            showNotice('Preview barcode lengkap belum tersedia.', 'error');
            return;
        }

        const printWindow = window.open('', '_blank');
        if (!printWindow) {
            showNotice('Browser memblokir jendela cetak. Izinkan pop-up lalu coba kembali.', 'error');
            return;
        }
        printWindow.opener = null;
        const label = commonLabelPreview;
        const lines = label.lines.map((line) => `<div class="line">${escapeHtml(line)}</div>`).join('');
        printWindow.document.write(`<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Label ${escapeHtml(label.item.id_barang)}</title><style>@page{size:100mm 50mm;margin:0}html,body{width:100mm;height:50mm;margin:0;padding:0}body{color:#000;background:#fff;font-family:Arial,sans-serif}.label{box-sizing:border-box;position:relative;width:100mm;height:50mm;overflow:hidden}.qr{position:absolute;top:10mm;left:6.5mm;width:30mm;height:30mm}.content{position:absolute;top:11.5mm;right:2mm;bottom:4mm;left:40mm;overflow:hidden}.title,.line{overflow:hidden;overflow-wrap:break-word}.title{max-height:8.4mm;line-height:4.2mm;margin-bottom:1mm;font-size:12pt;font-weight:bold}.line{max-height:6.4mm;line-height:3.2mm;margin-bottom:.6mm;font-size:9pt}</style></head><body><main class="label"><img class="qr" src="${escapeHtml(label.qr_code)}" alt="QR barcode lengkap"><section class="content"><div class="title">${escapeHtml(label.title)}</div>${lines}</section></main></body></html>`);
        printWindow.document.close();
        const qrImage = printWindow.document.querySelector('.qr');
        const printLabel = () => {
            printWindow.focus();
            printWindow.print();
        };
        const failPrint = () => {
            printWindow.close();
            showNotice('QR label tidak berhasil dimuat untuk dicetak.', 'error');
        };
        if (qrImage.complete) {
            if (qrImage.naturalWidth > 0) {
                printLabel();
            } else {
                failPrint();
            }
            return;
        }
        qrImage.addEventListener('load', printLabel, { once: true });
        qrImage.addEventListener('error', failPrint, { once: true });
    });

    const enqueue = (callback) => {
        activeQueuedActions += 1;
        requestQueue = requestQueue
            .then(callback)
            .catch((error) => {
                showNotice(error.message, 'error', false, true);
            })
            .finally(() => {
                activeQueuedActions -= 1;
            });
    };

    let scanProcessing = false;
    const setScanProcessing = (processing) => {
        scanProcessing = processing;
        if (scanInput) {
            scanInput.disabled = processing;
        }
        if (scanSubmit) {
            scanSubmit.disabled = processing;
            scanSubmit.textContent = processing ? 'Memproses...' : 'Scan';
        }
    };

    const handleScan = () => {
        if (!scanInput) {
            return;
        }
        if (scanProcessing) {
            return;
        }
        const barcode = scanInput.value.trim();
        if (!barcode || scanInput.disabled) {
            scanInput.focus();
            return;
        }
        const now = Date.now();
        if (barcode === lastBarcode && now - lastBarcodeAt < 1000) {
            scanInput.focus();
            return;
        }
        lastBarcode = barcode;
        lastBarcodeAt = now;
        setScanProcessing(true);
        enqueue(async () => {
            try {
                await submitScan(barcode);
            } finally {
                setScanProcessing(false);
                scanInput.value = '';
                if (schedule) {
                    scanInput.disabled = false;
                    scanSubmit.disabled = false;
                    scanInput.focus();
                }
            }
        });
    };

    scheduleInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            prepareScanAudio();
            loadSchedule();
        }
    });
    scheduleSubmit.addEventListener('click', () => {
        prepareScanAudio();
        loadSchedule();
    });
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
        picSummary?.classList.add('hidden');
        achievementCards?.classList.add('hidden');
        window.localStorage.removeItem(savedScheduleKey);
        window.history.replaceState(null, '', window.location.pathname);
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
        pageHeading?.classList.remove('has-active-schedule');
        scheduleSection.classList.remove('hidden');
        scheduleInput.value = '';
        scheduleInput.focus();
        scheduleStickyHeaderUpdate();
    });

    const query = new URLSearchParams(window.location.search);
    const requestedScanId = query.get('scan_id');
    const urlIdentity = {
        schedule_date: query.get('schedule_date'),
        shift: query.get('shift'),
    };
    const savedIdentity = (() => {
        const serializedIdentity = window.localStorage.getItem(savedScheduleKey);
        if (!serializedIdentity) {
            return null;
        }

        try {
            return JSON.parse(serializedIdentity);
        } catch {
            window.localStorage.removeItem(savedScheduleKey);
            showNotice('Data jadwal tersimpan rusak dan telah dibersihkan. Pilih jadwal kembali.', 'error');
            return null;
        }
    })();
    const identityToRestore = urlIdentity.schedule_date && urlIdentity.shift
        ? urlIdentity
        : savedIdentity;
    const exactRevisionCode = query.get('schedule_code')?.trim();
    if (exactRevisionCode && query.get('exact_revision') === '1') {
        loadSchedule(exactRevisionCode, null, true);
    } else if (identityToRestore?.schedule_date && identityToRestore?.shift) {
        loadSchedule('', identityToRestore, true);
    }

    table.addEventListener('click', (event) => {
        const manualButton = event.target.closest('.trial-manual-input');
        if (manualButton && (canManual || canDelete)) {
            event.preventDefault();
            const item = items.find((candidate) => (
                candidate.is_trial && candidate.product_uid === manualButton.dataset.productUid
            ));
            if (item) {
                openManualModal(item);
            } else {
                showNotice('Baris Trial tidak ditemukan. Muat ulang schedule lalu coba kembali.', 'error');
            }
            return;
        }

        const manualCancelButton = event.target.closest('.cancel-trial-manual-entry');
        if (manualCancelButton && canDelete) {
            event.preventDefault();
            enqueue(async () => {
                if (!window.Swal?.fire) {
                    throw new Error('SweetAlert2 tidak tersedia untuk konfirmasi pembatalan input Trial.');
                }
                const confirmation = await window.Swal.fire({
                    title: 'Batalkan input Trial?',
                    text: `Input lot ${manualCancelButton.dataset.lot} akan dibatalkan dan tetap tercatat di riwayat.`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, batalkan',
                    cancelButtonText: 'Kembali',
                    confirmButtonColor: '#f04438',
                    cancelButtonColor: '#667085',
                    reverseButtons: true,
                    focusCancel: true,
                });
                if (!confirmation.isConfirmed) {
                    return;
                }

                try {
                    const deleteUrl = config.dataset.manualDeleteUrlTemplate.replace(
                        '__SCAN_ID__',
                        encodeURIComponent(manualCancelButton.dataset.entryId),
                    );
                    const result = await requestJson(deleteUrl, 'DELETE', csrfToken);
                    applyResult(result, true, false, true);
                } catch (error) {
                    showNotice(error.message, 'error', false, true);
                } finally {
                    scanInput?.focus();
                }
            });
            return;
        }

        const positionButton = event.target.closest('.move-urgent-position');
        if (positionButton && canUrgent) {
            event.preventDefault();
            enqueue(async () => {
                if (!window.Swal?.fire) {
                    throw new Error('Dialog pengaturan posisi tidak tersedia. Muat ulang halaman atau hubungi supervisor.');
                }

                const urgentItem = items.find((item) => (
                    item.is_urgent && item.product_uid === positionButton.dataset.productUid
                ));
                if (!urgentItem) {
                    throw new Error('Produk urgent tidak ditemukan. Muat ulang jadwal lalu coba kembali.');
                }
                const availableNumbers = new Set(
                    items
                        .filter((item) => !item.is_urgent && !item.is_trial && item.product_uid && item.slot_no !== null)
                        .map((item) => Number(item.no_urut)),
                );
                const itemInfo = [
                    urgentItem.customer || '-',
                    urgentItem.model || '-',
                    urgentItem.fabric || urgentItem.fabric_code || '-',
                    urgentItem.color || '-',
                ].join(' · ');
                const currentPosition = urgentItem.urgent_label || urgentItem.display_no_urut || '';
                const dialog = await window.Swal.fire({
                    title: 'Atur urutan barang urgent',
                    html: `<p class="mx-auto max-w-full break-all text-sm text-gray-600 dark:text-gray-300">ID ${escapeHtml(urgentItem.id_barang)} · Lot ${escapeHtml(urgentItem.lot_fabric || '-')}</p><p class="mt-1 mx-auto max-w-full break-words text-sm text-gray-600 dark:text-gray-300">${escapeHtml(itemInfo)}</p><div class="mt-4 w-full max-w-full text-left text-sm" style="display:block; width:100%; max-width:100%; margin-top:32px; box-sizing:border-box; white-space:nowrap; overflow:hidden;"><label for="urgent-position-input" style="display:inline-block; width:72px; margin:0; vertical-align:middle;">No Urut</label><input id="urgent-position-input" type="text" maxlength="32" autocomplete="off" value="${escapeHtml(currentPosition)}" placeholder="Contoh: 36A atau 37b" class="swal2-input !m-0 !max-w-none" style="display:inline-block; width:calc(100% - 82px); max-width:calc(100% - 82px); min-width:0; margin:0; vertical-align:middle; box-sizing:border-box;"></div>`,
                    width: 'min(32rem, calc(100vw - 2rem))',
                    showCancelButton: true,
                    confirmButtonText: 'Simpan posisi',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#465fff',
                    cancelButtonColor: '#667085',
                    reverseButtons: true,
                    focusCancel: true,
                    preConfirm: () => {
                        const value = document.querySelector('#urgent-position-input')?.value.trim() || '';
                        const match = value.match(/^(0|[1-9][0-9]*)([a-z]{1,8})$/i);
                        if (!match) {
                            window.Swal.showValidationMessage('Masukkan urutan seperti 36A atau 37b.');
                            return false;
                        }
                        const baseNumber = Number(match[1]);
                        if (baseNumber !== 0 && !availableNumbers.has(baseNumber)) {
                            window.Swal.showValidationMessage(`Nomor dasar ${match[1]} tidak ditemukan pada jadwal.`);
                            return false;
                        }

                        return {
                            position: value,
                            expected_revision: Number(schedule.revisi),
                            expected_schedule_version: Number(schedule.schedule_version),
                        };
                    },
                });
                if (!dialog.isConfirmed) {
                    return;
                }

                const url = config.dataset.positionUrlTemplate.replace(
                    '__PRODUCT_UID__',
                    encodeURIComponent(positionButton.dataset.productUid),
                );
                const result = await requestJson(url, 'POST', csrfToken, {
                    schedule_code: schedule.prod_id,
                    ...dialog.value,
                });
                applyResult(result, false, false, true);
            });
            return;
        }

        const button = event.target.closest('.cancel-fabric-scan');
        if (!button || !canDelete) {
            return;
        }
        event.preventDefault();
        enqueue(async () => {
            if (!window.Swal?.fire) {
                throw new Error('SweetAlert2 tidak tersedia untuk konfirmasi pembatalan scan.');
            }
            const confirmation = await window.Swal.fire({
                title: button.dataset.urgent === '1' ? 'Batalkan produk urgent?' : 'Batalkan scan kain?',
                text: button.dataset.repair === '1'
                    ? `Scan repair lot ${button.dataset.lot} dan catatan riwayatnya akan dibatalkan; stok tidak berubah.`
                    : button.dataset.urgent === '1'
                    ? `Produk urgent ini akan dihapus dari jadwal. Semua scan urgent untuk produk ini dibatalkan dan stoknya dikembalikan, termasuk lot ${button.dataset.lot}.`
                    : `Pemakaian lot ${button.dataset.lot} akan dibatalkan dan stok reguler dikembalikan.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, batalkan',
                cancelButtonText: 'Kembali',
                confirmButtonColor: '#f04438',
                cancelButtonColor: '#667085',
                reverseButtons: true,
                focusCancel: true,
            });
            if (!confirmation.isConfirmed) {
                return;
            }

            try {
                const deleteUrl = config.dataset.deleteUrlTemplate.replace('__SCAN_ID__', encodeURIComponent(button.dataset.scanId));
                const result = await requestJson(deleteUrl, 'DELETE', csrfToken);
                applyResult(result, true, false, true);
            } catch (error) {
                showNotice(error.message, 'error', false, true);
            } finally {
                scanInput?.focus();
            }
        });
    });
}

initializeJoinFabric();
