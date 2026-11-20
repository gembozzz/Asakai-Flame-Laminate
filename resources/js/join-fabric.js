import { calculateSchProdSchedule } from './sch-prod-schedule.js';

const formatNumber = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
const formatDate = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});
const HIGHLIGHT_TIMEOUT_MS = 1200;
const TABLE_COLUMN_COUNT = 13;
const ACTION_COLUMN_INDEX = 12;
const TABLE_COLUMN_WIDTHS = ['3%', '5%', '5%', '15%', '18%', '8%', '3%', '7%', '6%', '4%', '12%', '4%', '10%'];
const CONFIRMATION_REPAIR = 'repair';
const CONFIRMATION_NEW_ROLL = 'new_roll';
const CONFIRMATION_URGENT = 'urgent';
let scanAudioContext = null;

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
        const error = new Error(firstError(payload));
        error.payload = payload;
        throw error;
    }

    return payload;
}

function showNotice(message, type = 'error', playSound = false) {
    if (playSound) {
        playNotificationSound(type);
    }

    if (!window.Swal?.fire) {
        console.error('SweetAlert2 tidak tersedia untuk notifikasi Join Fabric.', { message, type });
        return;
    }

    const icon = type === 'success' ? 'success' : type === 'warning' ? 'warning' : 'error';
    window.Swal.fire({
        toast: true,
        position: 'top-end',
        icon,
        title: message,
        showConfirmButton: false,
        timer: type === 'error' ? 5000 : 3500,
        timerProgressBar: true,
        width: 'min(28rem, calc(100vw - 2rem))',
    });
}

function renderRow(item, canDelete, canUrgent, canManual) {
    const isRepair = item.scan_type === 'repair';
    const isTrial = item.is_trial === true;
    const isUrgent = item.is_urgent === true;
    const urgentTitle = [
        item.urgent_created_by ? `oleh ${item.urgent_created_by}` : '',
        item.urgent_created_at || '',
        item.urgent_note || '',
    ].filter(Boolean).join(' · ');
    const slotLabel = isRepair
        ? `<span class="mr-1 font-semibold">${escapeHtml(`R${item.repair_no ?? ''}`)}</span>`
        : (item.urgent_label
            ? `<span class="mr-1 font-semibold text-error-700 dark:text-error-300">${escapeHtml(item.urgent_label)}</span>`
            : `<span class="mr-1">${escapeHtml(item.no_urut ?? '')}</span>`);
    const statusBadge = isRepair
        ? '<span class="rounded-full bg-warning-100 px-2 py-0.5 text-[10px] font-semibold text-warning-700 dark:bg-warning-500/15 dark:text-warning-300">REPAIR</span>'
        : (isTrial
            ? ''
            : (isUrgent
                ? `<span title="${escapeHtml(urgentTitle)}" class="rounded-full bg-error-50 px-2 py-0.5 text-[10px] font-semibold text-error-700 dark:bg-error-500/10 dark:text-error-300">URGENT</span>`
                : ''));
    const trialBadge = isTrial
        ? '<span class="rounded-full bg-warning-100 px-2 py-0.5 text-[10px] font-semibold text-warning-700 dark:bg-warning-500/15 dark:text-warning-300">Trial</span>'
        : '';
    const sourceRepairBadge = !isRepair && item.has_repair
        ? '<span title="Scan ini memiliki repair aktif" class="ml-1 rounded-full bg-warning-100 px-2 py-0.5 text-[10px] font-semibold text-warning-700 dark:bg-warning-500/15 dark:text-warning-300">REPAIR</span>'
        : '';
    const cancelButton = canDelete && item.scan_id
        ? window.joinIconActionButton('trash', 'danger', isUrgent ? 'Batalkan produk urgent' : 'Batalkan scan kain', {
            class: 'cancel-fabric-scan',
            'data-scan-id': item.scan_id,
            'data-lot': item.lot_fabric,
            'data-urgent': isUrgent ? '1' : '0',
        })
        : '';
    const positionButton = canUrgent && isUrgent
        ? window.joinIconActionButton('move', 'primary', 'Atur posisi urgent', {
            class: 'move-urgent-position',
            'data-product-uid': item.product_uid,
            'data-anchor-product-uid': item.anchor_product_uid,
            'data-anchor-slot-no': item.anchor_slot_no,
        })
        : '';
    const manualButton = isTrial && (
        canManual || (canDelete && Number(item.manual_entry_count) > 0)
    )
        ? window.joinIconActionButton('pencil', 'primary', Number(item.manual_entry_count) > 0
            ? (canManual ? 'Lihat atau ubah input manual' : 'Lihat input manual')
            : 'Input Manual', {
            class: 'trial-manual-input',
            'data-product-uid': item.product_uid,
        })
        : '';
    const actions = `<div class="join-table-actions">${[positionButton, cancelButton, manualButton].filter(Boolean).join('')}</div>`;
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

    const row = [
        `<span data-row-key="${escapeHtml(item.row_key)}" data-row-state="${item.filled ? 'filled' : 'empty'}">${slotLabel}${statusBadge}${sourceRepairBadge}</span>`,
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
        `<span class="tabular-nums">${item.qty_fabric == null ? (isTrial ? '-' : '') : formatNumber.format(item.qty_fabric)}</span>${item.warehouse_auto_stock ? `<span title="Stok otomatis · Join #${escapeHtml(item.warehouse_auto_ref || '-')}" class="ml-1 inline-flex rounded-full bg-warning-50 px-1.5 py-0.5 text-[10px] font-medium text-warning-700 dark:bg-warning-500/15 dark:text-warning-400">stok otomatis</span>` : ''}`,
        actions,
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
    const scheduleHistory = document.querySelector('#schedule-history');
    const urgentModal = document.querySelector('#urgent-product-modal');
    const manualModal = document.querySelector('#trial-manual-modal');
    const urgentForm = document.querySelector('#urgent-product-form');
    const manualForm = document.querySelector('#trial-manual-form');
    const manualLot = document.querySelector('#manual-lot-fabric');
    const manualQty = document.querySelector('#manual-qty-fabric');
    const manualNotes = document.querySelector('#manual-notes');
    const manualSaveButton = document.querySelector('#trial-manual-save');
    const manualEntryList = document.querySelector('#manual-entry-list');
    const urgentRolls = document.querySelector('#urgent-rolls');
    const urgentAnchor = document.querySelector('#urgent-anchor');
    const urgentPreparation = document.querySelector('#urgent-preparation');
    const urgentNote = document.querySelector('#urgent-note');
    const urgentSaveButton = document.querySelector('#urgent-save-button');
    const scheduleConfiguration = JSON.parse(
        document.querySelector('#join-fabric-schedule-configuration')?.textContent || '{}',
    );
    if (urgentModal && urgentModal.parentElement !== document.body) {
        document.body.append(urgentModal);
    }
    if (manualModal && manualModal.parentElement !== document.body) {
        document.body.append(manualModal);
    }
    const scheduleEmpty = document.querySelector('#schedule-empty');
    const tableContainer = document.querySelector('#schedule-table-container');
    const changeSchedule = document.querySelector('#change-schedule');
    const scanInput = document.querySelector('#fabric-barcode');
    const scanSubmit = document.querySelector('#fabric-scan-submit');
    const csrfToken = document.querySelector('#join-fabric-csrf')?.value || '';
    const canDelete = config.dataset.canDelete === '1';
    const canManual = config.dataset.canManual === '1';
    const canRepair = config.dataset.canRepair === '1';
    const canUrgent = config.dataset.canUrgent === '1';
    const savedScheduleKey = `join-fabric-schedule:${config.dataset.userId}`;

    let schedule = null;
    let items = [];
    let summary = null;
    let manualHistory = [];
    let dataTable = null;
    let columnAdjustTimer = null;
    let pendingSchedule = false;
    let pendingUrgentBarcode = null;
    let pendingUrgentContext = null;
    let pendingManualItem = null;
    let editingManualEntryId = null;
    let highlightedRowKey = null;
    let highlightTimer = null;
    let requestQueue = Promise.resolve();

    window.addEventListener('resize', () => {
        window.clearTimeout(columnAdjustTimer);
        columnAdjustTimer = window.setTimeout(() => {
            if (dataTable?.table().node().isConnected) {
                dataTable.columns.adjust();
            }
        }, 100);
    });

    const urgentFields = {
        rolls: urgentRolls,
        anchor: urgentAnchor,
        preparation: urgentPreparation,
        note: urgentNote,
    };

    const clearUrgentErrors = () => {
        Object.entries(urgentFields).forEach(([name, input]) => {
            const error = document.querySelector(`#urgent-${name}-error`);
            error.textContent = '';
            error.classList.add('hidden');
            input?.classList.remove('border-error-500');
        });
    };

    const showUrgentErrors = (errors = {}) => {
        clearUrgentErrors();
        const mapping = [
            ['rolls', ['urgent.rolls']],
            ['anchor', ['urgent.anchor_product_uid', 'urgent.anchor_slot_no']],
            ['preparation', ['urgent.preparation_menit']],
            ['note', ['urgent.note']],
        ];
        let mapped = false;
        mapping.forEach(([field, keys]) => {
            const message = keys.flatMap((key) => errors[key] || []).find(Boolean);
            if (!message) return;
            mapped = true;
            const input = urgentFields[field];
            const error = document.querySelector(`#urgent-${field}-error`);
            input?.classList.add('border-error-500');
            error.textContent = message;
            error.classList.remove('hidden');
        });
        if (!mapped && Object.keys(errors).length > 0) {
            showNotice(firstError({ errors }), 'error');
        }
    };

    const setUrgentItemInformation = (item) => {
        const fields = {
            id_barang: 'id',
            customer: 'customer',
            model: 'model',
            fabric_code: 'fabric-code',
            fabric: 'fabric',
            color: 'color',
            ft: 'ft',
            foam: 'foam',
            wip_code: 'wip-code',
            qty_roll: 'qty-roll',
            speed: 'speed',
        };
        Object.entries(fields).forEach(([source, target]) => {
            const value = item[source] ?? (source === 'qty_roll' ? item.qty_per_roll : null);
            document.querySelector(`#urgent-info-${target}`).textContent = value === null || value === ''
                ? '-'
                : String(value);
        });
    };

    const closeUrgentModal = (clearPending = true) => {
        urgentModal.classList.add('hidden');
        urgentModal.classList.remove('flex');
        if (clearPending) {
            pendingUrgentBarcode = null;
            pendingUrgentContext = null;
        }
        scanInput?.focus();
    };

    const anchorOptionValue = (anchor) => `${anchor.product_uid || ''}|${anchor.slot_no}`;

    const estimateAnchorTime = (anchor) => {
        if (!anchor || Number(anchor.slot_no) === 0) {
            return scheduleConfiguration.start_time || '07:30';
        }
        if (!anchor.slice_start_time || !anchor.slice_finish_time) {
            return scheduleConfiguration.start_time || '07:30';
        }
        const toMinutes = (time) => {
            const [hour, minute] = time.split(':').map(Number);
            return hour * 60 + minute;
        };
        const start = toMinutes(anchor.slice_start_time);
        const finish = toMinutes(anchor.slice_finish_time);
        const slotStart = Number(anchor.slice_slot_start || anchor.slot_no);
        const slotEnd = Number(anchor.slice_slot_end || anchor.slot_no);
        const slotCount = Math.max(1, slotEnd - slotStart + 1);
        const completedSlots = Math.min(slotCount, Math.max(1, Number(anchor.slot_no) - slotStart + 1));
        const estimated = Math.round(start + ((finish - start) * completedSlots / slotCount));
        return `${String(Math.floor(estimated / 60)).padStart(2, '0')}:${String(estimated % 60).padStart(2, '0')}`;
    };

    const updateUrgentPreview = () => {
        if (!pendingUrgentContext) return;
        const { item, anchors } = pendingUrgentContext;
        const rolls = Number(urgentRolls.value) || 0;
        const qtyPerRoll = Number(item.qty_per_roll ?? item.qty_roll) || 0;
        const totalMeter = rolls * qtyPerRoll;
        document.querySelector('#urgent-meter-preview').textContent =
            `Meter rencana: ${formatNumber.format(totalMeter)} m`;

        const selectedAnchor = anchors.find((anchor) => anchorOptionValue(anchor) === urgentAnchor.value);
        const previewStart = estimateAnchorTime(selectedAnchor);
        const preparation = Number(urgentPreparation.value) || 0;
        const times = calculateSchProdSchedule([{
            meter: totalMeter,
            roll: rolls,
            speed: Number(item.speed),
            preparation_menit: preparation,
            preparation_segments: [preparation],
        }], {
            ...scheduleConfiguration,
            start_time: previewStart,
        }).products[0];
        const preview = document.querySelector('#urgent-time-preview');
        const overtimeWarning = document.querySelector('#urgent-overtime-warning');
        if (!times.start_time) {
            preview.textContent = 'Perkiraan jam belum tersedia; periksa Qty/Roll dan Speed Item Master.';
            overtimeWarning.classList.add('hidden');
            overtimeWarning.textContent = '';
            return;
        }
        preview.textContent = `Perkiraan mulai ${times.start_time} · selesai ${times.finish_time || 'melewati batas waktu'}`;
        overtimeWarning.classList.toggle('hidden', times.time_status !== 'needs_reschedule');
        overtimeWarning.textContent = times.time_status === 'needs_reschedule'
            ? 'Jadwal diperkirakan melewati batas lembur 18:00.'
            : '';
    };

    const openUrgentModal = (result, barcode) => {
        const item = result.item_master || {};
        const anchors = Array.isArray(result.anchors) ? result.anchors : [];
        const defaultUrgent = result.urgent || {};
        const defaultAnchor = anchors.find((anchor) => (
            (anchor.product_uid || null) === (defaultUrgent.anchor_product_uid || null)
            && Number(anchor.slot_no) === Number(defaultUrgent.anchor_slot_no || 0)
        )) || anchors[0];
        pendingUrgentBarcode = barcode;
        pendingUrgentContext = { item, anchors, schedule: result.schedule };
        setUrgentItemInformation(item);
        urgentAnchor.innerHTML = anchors.map((anchor) => {
            const label = Number(anchor.slot_no) === 0
                ? '0 (di awal)'
                : `No. ${anchor.label.replace('setelah No. ', '')} · ID ${anchor.id_barang || '-'} · ${anchor.customer || '-'}`;
            const selected = anchor === defaultAnchor ? ' selected' : '';
            return `<option value="${escapeHtml(anchorOptionValue(anchor))}"${selected}>${escapeHtml(label)}</option>`;
        }).join('');
        urgentRolls.value = '1';
        urgentPreparation.value = '0';
        urgentNote.value = '';
        urgentSaveButton.disabled = false;
        urgentSaveButton.textContent = 'Simpan & Lanjutkan Scan';
        clearUrgentErrors();
        updateUrgentPreview();
        urgentModal.classList.remove('hidden');
        urgentModal.classList.add('flex');
        window.requestAnimationFrame(() => urgentRolls.focus());
    };

    urgentRolls?.addEventListener('input', updateUrgentPreview);
    urgentPreparation?.addEventListener('input', updateUrgentPreview);
    urgentAnchor?.addEventListener('change', updateUrgentPreview);
    urgentForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        if (!pendingUrgentBarcode || !pendingUrgentContext) return;
        clearUrgentErrors();
        const rolls = Number(urgentRolls.value);
        const preparation = Number(urgentPreparation.value);
        if (!Number.isInteger(rolls) || rolls < 1 || rolls > 50) {
            showUrgentErrors({ 'urgent.rolls': ['Jumlah roll harus bilangan bulat antara 1 dan 50.'] });
            urgentRolls.focus();
            return;
        }
        if (!Number.isInteger(preparation) || preparation < 0 || preparation > 1440) {
            showUrgentErrors({ 'urgent.preparation_menit': ['Preparation harus bilangan bulat antara 0 dan 1440 menit.'] });
            urgentPreparation.focus();
            return;
        }
        const [anchorUid, anchorSlot] = urgentAnchor.value.split('|');
        const urgentParameters = {
            rolls,
            anchor_product_uid: anchorUid || null,
            anchor_slot_no: Number(anchorSlot),
            preparation_menit: preparation,
            note: urgentNote.value.trim(),
        };
        submitScan(
            pendingUrgentBarcode,
            CONFIRMATION_URGENT,
            urgentParameters,
            pendingUrgentContext.schedule,
        );
    });

    urgentModal?.querySelectorAll('[data-close-urgent-modal]').forEach((button) => {
        button.addEventListener('click', () => closeUrgentModal());
    });
    urgentModal?.addEventListener('click', (event) => {
        if (event.target === urgentModal) closeUrgentModal();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && urgentModal && !urgentModal.classList.contains('hidden')) {
            closeUrgentModal();
        }
        if (event.key === 'Escape' && manualModal && !manualModal.classList.contains('hidden')) {
            closeManualModal();
        }
    });

    const renderManualEntries = (item) => {
        const entries = Array.isArray(item?.manual_entries) ? item.manual_entries : [];
        manualEntryList.innerHTML = entries.length === 0
            ? '<p class="rounded-lg border border-dashed border-gray-300 px-3 py-4 text-center text-xs text-gray-500 dark:border-gray-700 dark:text-gray-400">Belum ada input manual.</p>'
            : entries.map((entry) => `
                <article class="rounded-lg border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-800/50">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-gray-800 dark:text-white/90">${escapeHtml(entry.lot_fabric)} · ${formatNumber.format(entry.qty_fabric)} m</p>
                            <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">${escapeHtml(entry.user || 'pengguna')} · ${escapeHtml(entry.scanned_at || 'waktu tidak diketahui')}</p>
                            ${entry.notes ? `<p class="mt-1 break-words text-xs text-gray-600 dark:text-gray-300">${escapeHtml(entry.notes)}</p>` : ''}
                        </div>
                        <div class="flex shrink-0 gap-1">
                            ${canManual ? window.joinIconActionButton('pencil', 'neutral', 'Edit input manual', {
                                class: 'edit-manual-entry',
                                'data-entry-id': entry.id,
                            }) : ''}
                            ${canDelete ? window.joinIconActionButton('trash', 'danger', 'Hapus input manual', {
                                class: 'delete-manual-entry',
                                'data-entry-id': entry.id,
                                'data-lot': entry.lot_fabric,
                            }) : ''}
                        </div>
                    </div>
                </article>
            `).join('');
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
        editingManualEntryId = null;
        document.querySelector('#manual-info-customer').textContent = item.customer || '-';
        document.querySelector('#manual-info-fabric').textContent = item.fabric || item.fabric_code || '-';
        document.querySelector('#manual-info-color').textContent = item.color || '-';
        const meter = item.schedule_meter == null ? '-' : `${formatNumber.format(item.schedule_meter)} m`;
        const rolls = item.schedule_roll == null ? '-' : `${formatNumber.format(item.schedule_roll)} roll`;
        document.querySelector('#manual-info-schedule').textContent = `${meter} / ${rolls}`;
        manualLot.value = '';
        manualQty.value = '';
        manualNotes.value = '';
        document.querySelector('#manual-form-error').classList.add('hidden');
        document.querySelector('#trial-manual-form-title').textContent = 'Tambah input';
        manualSaveButton.textContent = 'Simpan';
        manualSaveButton.disabled = !canManual;
        manualLot.disabled = !canManual;
        manualQty.disabled = !canManual;
        manualNotes.disabled = !canManual;
        renderManualEntries(item);
        manualModal.classList.remove('hidden');
        manualModal.classList.add('flex');
        window.requestAnimationFrame(() => manualLot.focus());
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
            applyResult(result);
            pendingManualItem = result.item || pendingManualItem;
            editingManualEntryId = null;
            manualLot.value = '';
            manualQty.value = '';
            manualNotes.value = '';
            document.querySelector('#trial-manual-form-title').textContent = 'Tambah input';
            manualSaveButton.textContent = 'Simpan';
            renderManualEntries(pendingManualItem);
        } catch (error) {
            errorElement.textContent = error.message;
            errorElement.classList.remove('hidden');
            showNotice(error.message, 'error');
        } finally {
            manualSaveButton.disabled = !canManual;
            manualSaveButton.textContent = editingManualEntryId ? 'Simpan Perubahan' : 'Simpan';
        }
    });

    manualEntryList?.addEventListener('click', (event) => {
        const editButton = event.target.closest('.edit-manual-entry');
        if (editButton && canManual && pendingManualItem) {
            const entry = pendingManualItem.manual_entries?.find(
                (candidate) => String(candidate.id) === editButton.dataset.entryId,
            );
            if (!entry) {
                showNotice('Input manual tidak ditemukan. Muat ulang schedule lalu coba kembali.', 'error');
                return;
            }
            editingManualEntryId = entry.id;
            manualLot.value = entry.lot_fabric || '';
            manualQty.value = entry.qty_fabric ?? '';
            manualNotes.value = entry.notes || '';
            document.querySelector('#trial-manual-form-title').textContent = 'Edit input';
            manualSaveButton.textContent = 'Simpan Perubahan';
            manualLot.focus();
            return;
        }

        const deleteButton = event.target.closest('.delete-manual-entry');
        if (!deleteButton || !canDelete) {
            return;
        }
        enqueue(async () => {
            if (!window.Swal?.fire) {
                throw new Error('SweetAlert2 tidak tersedia untuk konfirmasi penghapusan input manual.');
            }
            const confirmation = await window.Swal.fire({
                title: 'Hapus input manual?',
                text: `Input lot ${deleteButton.dataset.lot} akan ditandai dibatalkan dan tetap tercatat di riwayat.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, hapus',
                cancelButtonText: 'Kembali',
                confirmButtonColor: '#f04438',
                cancelButtonColor: '#667085',
                reverseButtons: true,
                focusCancel: true,
            });
            if (!confirmation.isConfirmed) {
                return;
            }

            const url = config.dataset.manualDeleteUrlTemplate.replace(
                '__SCAN_ID__',
                encodeURIComponent(deleteButton.dataset.entryId),
            );
            const result = await requestJson(url, 'DELETE', csrfToken);
            applyResult(result, true);
            pendingManualItem = result.item || pendingManualItem;
            editingManualEntryId = null;
            manualLot.value = '';
            manualQty.value = '';
            manualNotes.value = '';
            document.querySelector('#trial-manual-form-title').textContent = 'Tambah input';
            manualSaveButton.textContent = 'Simpan';
            renderManualEntries(pendingManualItem);
        }).catch((error) => showNotice(error.message, 'error'));
    });

    manualModal?.querySelectorAll('[data-close-manual-modal]').forEach((button) => {
        button.addEventListener('click', closeManualModal);
    });
    manualModal?.addEventListener('click', (event) => {
        if (event.target === manualModal) closeManualModal();
    });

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

        scheduleSummary.textContent = `${schedule.prod_id} · ${schedule.shift} · Revisi ${schedule.revisi} · ${formatNumber.format(summary.product_count)} produk · Roll scan Regular: ${formatNumber.format(summary.actual_roll)} / ${formatNumber.format(summary.target_roll)} · Trial: ${formatNumber.format(summary.trial_actual_roll || 0)} / ${formatNumber.format(summary.trial_target_roll || 0)} roll · Total kain: ${formatNumber.format(summary.actual_meter)} m · Repair: ${formatNumber.format(summary.repair_roll || 0)} roll`;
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

    const drawItems = () => {
        if (!dataTable) {
            const error = new Error('DataTables belum siap saat data Join Fabric akan ditampilkan.');
            console.error('Gagal merender tabel Join Fabric.', error);
            showNotice(error.message, 'error');
            return;
        }

        try {
            const rows = items.map((item) => renderRow(item, canDelete, canUrgent, canManual));
            const headerCount = Array.from(table.tHead?.rows[0]?.cells ?? []).length;
            if (headerCount !== TABLE_COLUMN_COUNT || rows.some((row) => row.length !== headerCount)) {
                throw new Error(`Skema tabel tidak cocok: ${headerCount} header dan ${rows[0]?.length ?? 0} sel data.`);
            }

            dataTable.clear();
            dataTable.rows.add(rows);
            dataTable.draw(false);
            dataTable.columns.adjust();
        } catch (error) {
            console.error('Gagal merender tabel Join Fabric.', error);
            showNotice(`Data tabel Join Fabric gagal ditampilkan: ${error.message}`, 'error');
        }
    };

    const applyResult = (result, canceled = false, scanned = false) => {
        items = result.items;
        summary = result.summary;
        const previousRevision = schedule?.revisi;
        let revisionChanged = false;
        if (Array.isArray(result.manual_history)) {
            manualHistory = result.manual_history;
        }
        if (result.schedule) {
            revisionChanged = previousRevision !== undefined
                && Number(previousRevision) !== Number(result.schedule.revisi);
            schedule = result.schedule;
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
        drawItems();
        updateSummary();
        updateScheduleHistory();
        if (highlightedRowKey) {
            highlightTimer = window.setTimeout(() => {
                highlightedRowKey = null;
                drawItems();
            }, HIGHLIGHT_TIMEOUT_MS);
        }
        showNotice(
            `${result.message}${revisionChanged ? ' Jadwal telah diperbarui ke revisi terbaru.' : ''}`,
            'success',
            scanned,
        );
    };

    const loadSchedule = async (scheduleCode = scheduleInput.value.trim(), identity = null, restoring = false) => {
        if ((!scheduleCode && !identity) || pendingSchedule) {
            return;
        }

        pendingSchedule = true;
        scheduleSubmit.disabled = true;
        scheduleSubmit.textContent = 'Memuat...';

        try {
            const result = await requestJson(config.dataset.resolveUrl, 'POST', csrfToken, identity
                ? { schedule_date: identity.schedule_date, shift: identity.shift }
                : { schedule_code: scheduleCode });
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
            updateSummary();
            updateScheduleHistory();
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
            const localDate = new Date();
            const today = [
                localDate.getFullYear(),
                String(localDate.getMonth() + 1).padStart(2, '0'),
                String(localDate.getDate()).padStart(2, '0'),
            ].join('-');
            const scheduleMessage = schedule.schedule_date !== today
                ? `${result.message} Jadwal ini bukan untuk hari ini (${schedule.schedule_date}).`
                : result.message;
            showNotice(scheduleMessage, 'success', !restoring);
            if (items.length > 0) {
                window.setTimeout(() => scanInput?.focus(), 50);
            }
        } catch (error) {
            if (restoring) {
                window.localStorage.removeItem(savedScheduleKey);
                window.history.replaceState(null, '', window.location.pathname);
                showNotice(`${error.message} Jadwal tersimpan telah dibersihkan.`, 'error');
                return;
            }
            showNotice(error.message, 'error', true);
            scheduleInput.select();
            scheduleInput.focus();
        } finally {
            pendingSchedule = false;
            scheduleSubmit.disabled = false;
            scheduleSubmit.textContent = 'Buka Schedule';
        }
    };

    const submitScan = async (
        barcode,
        confirmationType = null,
        urgent = null,
        confirmedSchedule = null,
        autoStockConfirmed = false,
    ) => {
        try {
            if (confirmationType === CONFIRMATION_URGENT) {
                urgentSaveButton.disabled = true;
                urgentSaveButton.textContent = 'Menyimpan...';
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
                    showNotice('Scan dibatalkan; stok tidak berubah.', 'warning');
                }
                return;
            }
            if (result.confirmation_required === CONFIRMATION_REPAIR) {
                if (!canRepair) {
                    throw new Error('Hubungi supervisor untuk mengonfirmasi scan repair.');
                }
                const source = result.duplicate || {};
                const sourceDescription = `${source.schedule_date || '-'}, ${source.shift || '-'}, ${source.schedule || 'jadwal sebelumnya'} (slot ${source.slot_no || '-'})`;
                if (!window.Swal?.fire) {
                    throw new Error('SweetAlert2 tidak tersedia untuk konfirmasi scan repair.');
                }
                const dialog = await window.Swal.fire({
                    title: 'Barcode sudah pernah discan',
                    text: `Scan asal: ${sourceDescription}. Apakah ini barang repair? Stok Warehouse tidak akan dikurangi lagi.`,
                    icon: 'warning',
                    showDenyButton: result.allow_new_roll === true,
                    showCancelButton: true,
                    confirmButtonText: 'Ya, repair',
                    denyButtonText: 'Bukan repair, ini roll baru',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#f04438',
                    cancelButtonColor: '#667085',
                    reverseButtons: true,
                    focusCancel: true,
                });
                const choice = dialog.isConfirmed ? CONFIRMATION_REPAIR : (dialog.isDenied ? CONFIRMATION_NEW_ROLL : null);
                if (choice) {
                    await submitScan(barcode, choice);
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
                pendingUrgentBarcode = barcode;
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
                openUrgentModal(result, barcode);
                return;
            }
            applyResult(result, false, true);
            if (confirmationType === CONFIRMATION_URGENT) {
                closeUrgentModal();
            }
        } catch (error) {
            if (confirmationType === CONFIRMATION_URGENT && pendingUrgentBarcode) {
                urgentSaveButton.disabled = false;
                urgentSaveButton.textContent = 'Simpan & Lanjutkan Scan';
                const validationErrors = error.payload?.errors || {};
                if (Object.keys(validationErrors).length > 0) {
                    showUrgentErrors(validationErrors);
                    return;
                }
            }
            const noticeType = error.message.includes('melebihi sisa stok') ? 'warning' : 'error';
            showNotice(error.message, noticeType, true);
        } finally {
            if (!pendingUrgentBarcode) {
                scanInput?.focus();
            }
        }
    };

    const enqueue = (callback) => {
        requestQueue = requestQueue.then(callback).catch((error) => {
            showNotice(error.message, 'error');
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
        scheduleSection.classList.remove('hidden');
        scheduleInput.value = '';
        scheduleInput.focus();
    });

    const query = new URLSearchParams(window.location.search);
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
    if (identityToRestore?.schedule_date && identityToRestore?.shift) {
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

        const positionButton = event.target.closest('.move-urgent-position');
        if (positionButton && canUrgent) {
            event.preventDefault();
            enqueue(async () => {
                if (!window.Swal?.fire) {
                    throw new Error('Dialog pengaturan posisi tidak tersedia. Muat ulang halaman atau hubungi supervisor.');
                }

                const positions = [{ uid: '', slot: 0, label: '0 (di awal)' }];
                items.filter((item) => !item.is_urgent && item.product_uid && item.slot_no !== null).forEach((item) => {
                    positions.push({
                        uid: item.product_uid,
                        slot: Number(item.slot_no),
                        label: `setelah No. ${item.no_urut}`,
                    });
                });
                const selectedPosition = `${positionButton.dataset.anchorProductUid || ''}|${positionButton.dataset.anchorSlotNo || 0}`;
                const options = positions.map((position) => {
                    const value = `${position.uid}|${position.slot}`;
                    return `<option value="${escapeHtml(value)}" ${value === selectedPosition ? 'selected' : ''}>${escapeHtml(position.label)}</option>`;
                }).join('');
                const dialog = await window.Swal.fire({
                    title: 'Atur posisi urgent',
                    html: `<label class="block text-left text-sm">Sisipkan setelah No.<select id="urgent-position" class="swal2-select !mx-0 !mt-2 !w-full">${options}</select></label>`,
                    showCancelButton: true,
                    confirmButtonText: 'Simpan posisi',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#465fff',
                    cancelButtonColor: '#667085',
                    reverseButtons: true,
                    focusCancel: true,
                    preConfirm: () => {
                        const [anchorProductUid, anchorSlot] = document.querySelector('#urgent-position').value.split('|');
                        return {
                            anchor_product_uid: anchorProductUid || null,
                            anchor_slot_no: Number(anchorSlot),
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
                applyResult(result);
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
                text: button.dataset.urgent === '1'
                    ? `Produk urgent ini akan dihapus dari jadwal. Semua scan urgent untuk produk ini dibatalkan dan stoknya dikembalikan, termasuk lot ${button.dataset.lot}.`
                    : `Pemakaian lot ${button.dataset.lot} akan dibatalkan. Jika ini scan reguler, stok akan dikembalikan; scan repair tidak mengubah stok.`,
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
                applyResult(result, true);
            } catch (error) {
                showNotice(error.message, 'error');
            } finally {
                scanInput?.focus();
            }
        });
    });
}

initializeJoinFabric();
