import DataTable from 'datatables.net';
import '../css/data-tables.css';
import { configureColumnFilters, initializeColumnFilters } from './datatable-column-filter';

const TABLE_COLUMN_WIDTHS = ['3%', '9%', '8%', '6%', '4%', '5%', '5%', '5%', '5%', '3%', '4%', '6%', '5%', '4%', '4%', '4%', '8%', '12%'];

const bootJoinWip = () => {
    const config = window.joinWipPageConfig;
    const scanForm = document.getElementById('join-wip-scan-form');
    if (!config || !scanForm) {
        return;
    }

    const notice = document.getElementById('join-wip-notice');
    const scanSection = document.getElementById('join-wip-scan-section');
    const content = document.getElementById('join-wip-schedule-content');
    const scanInput = document.getElementById('join-wip-schedule-code');
    const submitButton = document.getElementById('join-wip-schedule-submit');
    const savedScheduleKey = `join-wip-schedule:${config.userId}`;
    const table = document.getElementById('join-wip-table');
    const tbody = table.querySelector('tbody');
    const actualModal = document.getElementById('join-wip-actual-modal');
    const actualForm = document.getElementById('join-wip-actual-form');
    const actualMeter = document.getElementById('join-wip-actual-meter');
    const rollSelect = document.getElementById('join-wip-roll-select');
    const defectModal = document.getElementById('join-wip-defect-modal');
    const defectForm = document.getElementById('join-wip-defect-form');
    const historyModal = document.getElementById('join-wip-history-modal');
    const historyContent = document.getElementById('join-wip-history-content');
    const defectEntry = document.getElementById('join-wip-defect-entry');
    const defectFields = document.getElementById('join-wip-defect-fields');
    const modals = [actualModal, defectModal, historyModal];
    document.body.append(...modals);
    let schedule = null;
    let permissions = {};
    let dataTable = null;
    let columnAdjustTimer = null;
    let defectHistory = [];
    let activeHistoryRow = null;
    let activeDefectRow = null;
    let notificationAudioContext = null;

    window.addEventListener('resize', () => {
        window.clearTimeout(columnAdjustTimer);
        columnAdjustTimer = window.setTimeout(() => {
            if (dataTable?.table().node().isConnected) {
                dataTable.columns.adjust().draw(false);
            }
        }, 100);
    });

    const prepareNotificationAudio = () => {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) {
            return;
        }

        try {
            notificationAudioContext ??= new AudioContextClass();
            if (notificationAudioContext.state === 'suspended') {
                notificationAudioContext.resume().catch((error) => {
                    console.warn('Audio notifikasi Join WIP tidak dapat diaktifkan.', error);
                });
            }
        } catch (error) {
            notificationAudioContext = null;
            console.warn('Audio notifikasi Join WIP tidak tersedia.', error);
        }
    };
    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;',
    })[character]);
    const formatMeter = (value) => `${Number(value || 0).toLocaleString('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    })} m`;
    const formatNumber = (value, maximumFractionDigits = 2) => Number(value || 0).toLocaleString('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits,
    });
    const flashScanInput = (kind) => {
        scanInput.classList.remove('join-wip-scan-success', 'join-wip-scan-error');
        void scanInput.offsetWidth;
        scanInput.classList.add(kind === 'success' ? 'join-wip-scan-success' : 'join-wip-scan-error');
        window.setTimeout(() => scanInput.classList.remove('join-wip-scan-success', 'join-wip-scan-error'), 1500);
    };
    const playNotificationSound = (kind) => {
        prepareNotificationAudio();
        if (!notificationAudioContext) return;

        try {
            const play = () => {
                if (notificationAudioContext.state !== 'running') {
                    return;
                }
                const notes = kind === 'success'
                    ? [{ frequency: 880, delay: 0 }, { frequency: 1175, delay: 0.14 }]
                    : [{ frequency: 220, delay: 0 }, { frequency: 165, delay: 0.18 }];
                const start = notificationAudioContext.currentTime;
                notes.forEach(({ frequency, delay }) => {
                    const oscillator = notificationAudioContext.createOscillator();
                    const gain = notificationAudioContext.createGain();
                    const noteStart = start + delay;
                    oscillator.type = 'sine';
                    oscillator.frequency.setValueAtTime(frequency, noteStart);
                    gain.gain.setValueAtTime(0.0001, noteStart);
                    gain.gain.exponentialRampToValueAtTime(0.12, noteStart + 0.015);
                    gain.gain.exponentialRampToValueAtTime(0.0001, noteStart + 0.15);
                    oscillator.connect(gain);
                    gain.connect(notificationAudioContext.destination);
                    oscillator.start(noteStart);
                    oscillator.stop(noteStart + 0.16);
                });
            };
            if (notificationAudioContext.state === 'running') {
                play();
            } else {
                notificationAudioContext.resume().then(play).catch((error) => {
                    console.warn('Audio notifikasi Join WIP tidak dapat diputar.', error);
                });
            }
        } catch (error) {
            console.warn('Audio notifikasi Join WIP tidak tersedia.', error);
        }
    };
    const showNotice = (message, kind = 'error') => {
        const icon = kind === 'success' ? 'success' : kind === 'warning' ? 'warning' : 'error';
        playNotificationSound(kind);
        if (window.Swal?.fire) {
            window.Swal.fire({
                toast: true,
                position: 'top-end',
                icon,
                title: message,
                showConfirmButton: false,
                timer: kind === 'error' ? 5000 : 3500,
                timerProgressBar: true,
                width: 'min(28rem, calc(100vw - 2rem))',
            });
            return;
        }
        notice.className = kind === 'success'
            ? 'mb-5 rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400'
            : kind === 'warning'
                ? 'mb-5 rounded-lg border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-700 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-400'
                : 'mb-5 rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400';
        notice.textContent = message;
        notice.classList.remove('hidden');
    };
    const request = async (url, method = 'GET', body = null) => {
        const response = await fetch(url, {
            method,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': config.csrfToken,
            },
            body: body === null ? null : JSON.stringify(body),
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            const messages = Object.values(result.errors || {}).flat();
            throw new Error(messages[0] || result.message || 'Permintaan tidak berhasil.');
        }

        return result;
    };
    const alertUser = async (icon, title, text) => {
        await showNotice(`${title}: ${text}`, icon);
    };
    const showModal = (modal) => {
        document.body.append(modal);
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.classList.add('overflow-hidden');
    };
    const closeModal = (modal) => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        if (modals.every((item) => item.classList.contains('hidden'))) {
            document.body.classList.remove('overflow-hidden');
        }
    };
    const rowUrl = (template, id) => template.replace('__ID__', encodeURIComponent(id));
    const updateSummary = (summary) => {
        document.getElementById('join-wip-summary-target').textContent = formatMeter(summary.target_meter);
        document.getElementById('join-wip-summary-actual').textContent = formatMeter(summary.actual_meter);
        document.getElementById('join-wip-summary-defect').textContent = formatMeter(summary.defect_meter);
        document.getElementById('join-wip-summary-good').textContent = formatMeter(summary.good_meter);
    };
    const actionButtons = (row) => {
        const buttons = [];
        if (permissions.entry) {
            buttons.push(window.joinIconActionButton('clipboard-check', 'primary', 'Input Actual', {
                'data-join-wip-action': 'actual',
                'data-row-id': row.entry_row_id,
            }));
        }
        if (permissions.defect) {
            buttons.push(window.joinIconActionButton('warning', 'warning', 'Input Defect', {
                'data-join-wip-action': 'defect',
                'data-row-id': row.entry_row_id,
            }));
        }
        buttons.push(window.joinIconActionButton('history', 'neutral', 'Riwayat', {
            'data-join-wip-action': 'history',
            'data-row-id': row.entry_row_id,
        }));

        return `<div class="join-table-actions">${buttons.join('')}</div>`;
    };
    const textCell = (value) => {
        const text = String(value ?? '');
        return `<span class="join-cell-truncate" title="${escapeHtml(text)}">${escapeHtml(text || '-')}</span>`;
    };
    const rowStatus = (row) => {
        const actualMeter = Number(row.actual_meter);
        const complete = Number(row.meter) > 0 && actualMeter >= Number(row.meter);
        const classes = complete
            ? 'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400'
            : actualMeter > 0
                ? 'bg-warning-50 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400'
                : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300';

        return `<span class="rounded-full px-2.5 py-1 text-xs font-medium ${classes}">${escapeHtml(formatMeter(actualMeter))}</span>`;
    };
    const rowData = (row, index) => ({
        number: index + 1,
        wip_code: `<span class="join-cell-truncate font-medium text-gray-800 dark:text-white/90" title="${escapeHtml(row.wip_code)}">${escapeHtml(row.wip_code || '-')}</span>${Number(row.source_count) > 1 ? `<span class="block text-[10px] text-gray-500 dark:text-gray-400">${row.source_count} baris produksi</span>` : ''}${row.specification_conflict ? '<span class="block text-[10px] text-warning-600 dark:text-warning-400">Spesifikasi sumber berbeda</span>' : ''}`,
        foam_code: textCell(row.foam_code),
        type_foam: textCell(row.type_foam),
        width: textCell(row.width),
        thickness: textCell(row.thickness),
        scrim: textCell(row.scrim),
        scrim_code: textCell(row.scrim_code),
        scrim_width: textCell(row.scrim_width),
        wip_ft: textCell(row.wip_ft),
        roll: textCell(row.roll),
        meter: textCell(formatMeter(row.meter)),
        actual: textCell(formatMeter(row.actual_meter)),
        defect: textCell(formatMeter(row.defect_meter)),
        good: textCell(formatMeter(row.good_meter)),
        status: rowStatus(row),
        stock: escapeHtml(row.stock?.available_display || '0 roll / 0 m'),
        actions: actionButtons(row),
    });
    const initializeTable = (items) => {
        const rows = items.map(rowData);
        if (dataTable) {
            dataTable.clear().rows.add(rows).draw();
            return;
        }

        configureColumnFilters(table, {});
        dataTable = new DataTable(table, {
            data: rows,
            columns: [
                { data: 'number', width: TABLE_COLUMN_WIDTHS[0] },
                { data: 'wip_code', width: TABLE_COLUMN_WIDTHS[1] },
                { data: 'foam_code', width: TABLE_COLUMN_WIDTHS[2] },
                { data: 'type_foam', width: TABLE_COLUMN_WIDTHS[3] },
                { data: 'width', width: TABLE_COLUMN_WIDTHS[4] },
                { data: 'thickness', width: TABLE_COLUMN_WIDTHS[5] },
                { data: 'scrim', width: TABLE_COLUMN_WIDTHS[6] },
                { data: 'scrim_code', width: TABLE_COLUMN_WIDTHS[7] },
                { data: 'scrim_width', width: TABLE_COLUMN_WIDTHS[8] },
                { data: 'wip_ft', width: TABLE_COLUMN_WIDTHS[9] },
                { data: 'roll', width: TABLE_COLUMN_WIDTHS[10] },
                { data: 'meter', width: TABLE_COLUMN_WIDTHS[11] },
                { data: 'actual', width: TABLE_COLUMN_WIDTHS[12] },
                { data: 'defect', width: TABLE_COLUMN_WIDTHS[13] },
                { data: 'good', width: TABLE_COLUMN_WIDTHS[14] },
                { data: 'status', width: TABLE_COLUMN_WIDTHS[15] },
                { data: 'stock', width: TABLE_COLUMN_WIDTHS[16] },
                { data: 'actions', width: TABLE_COLUMN_WIDTHS[17] },
            ],
            autoWidth: false,
            order: [],
            pageLength: 10,
            scrollX: false,
            lengthMenu: [10, 25, 50, 100],
            columnDefs: [
                { targets: [0, 17], orderable: false, searchable: false },
                {
                    targets: 0,
                    createdCell(cell) {
                        cell.classList.add('sticky', 'left-0', 'z-10', 'bg-white', 'dark:bg-gray-900');
                    },
                },
                {
                    targets: 17,
                    createdCell(cell) {
                        cell.classList.add('sticky', 'right-0', 'z-10', 'whitespace-nowrap', 'text-center', 'bg-white', 'dark:bg-gray-900');
                    },
                },
            ],
            language: {
                emptyTable: 'Schedule ini belum memiliki baris Join WIP.',
                info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ data',
                infoEmpty: 'Menampilkan 0 sampai 0 dari 0 data',
                lengthMenu: 'Tampilkan _MENU_ data',
                search: 'Cari:',
                zeroRecords: 'Data yang dicari tidak ditemukan.',
                paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
            },
            initComplete() {
                initializeColumnFilters(table, this.api());
            },
            drawCallback() {
                initializeColumnFilters(table, this.api());
            },
        });
    };
    const loadSchedule = async (code, { notify = true, restoring = false } = {}) => {
        submitButton.disabled = true;
        try {
            const result = await request(config.scheduleUrl, 'POST', { schedule_code: code });
            schedule = result;
            scanInput.value = result.schedule.code;
            window.localStorage.setItem(savedScheduleKey, result.schedule.code);
            permissions = result.permissions || {};
            document.getElementById('join-wip-schedule-heading').textContent = `${result.schedule.date} · ${result.schedule.shift} · Revisi ${result.schedule.revision}`;
            document.getElementById('join-wip-schedule-code-label').textContent = `${result.schedule.code} · ${result.schedule.production_code}`;
            updateSummary(result.summary);
            const hasRows = result.items.length !== 0;
            document.getElementById('join-wip-empty').classList.toggle('hidden', hasRows);
            document.getElementById('join-wip-table-container').classList.toggle('hidden', !hasRows);
            content.classList.remove('hidden');
            if (hasRows) {
                initializeTable(result.items);
                window.requestAnimationFrame(() => {
                    dataTable.columns.adjust().draw(false);
                    const scrollBody = table.closest('.dt-container')?.querySelector('.dt-scroll-body');
                    if (scrollBody) scrollBody.scrollLeft = 0;
                });
            } else if (dataTable) {
                dataTable.clear().draw();
            }
            scanSection.classList.add('hidden');
            if (notify) {
                showNotice(`Schedule ${result.schedule.code} berhasil dimuat.`, 'success');
            }
        } catch (error) {
            await showNotice(error.message);
            flashScanInput('error');
            if (restoring) {
                console.error('Gagal memulihkan schedule Join WIP tersimpan.', error);
            }
        } finally {
            submitButton.disabled = false;
            scanInput.focus();
        }
    };
    const findRow = (id) => schedule?.items.find((row) => String(row.entry_row_id) === String(id));
    const applyProgress = (scheduleRowId, progress) => {
        if (!schedule || !progress) {
            return;
        }

        const rowIndex = schedule.items.findIndex((row) => {
            const sourceIds = row.schedule_row_ids || [row.entry_row_id];
            return sourceIds.some((id) => String(id) === String(scheduleRowId));
        });
        if (rowIndex < 0) {
            return;
        }

        const row = schedule.items[rowIndex];
        for (const key of ['actual_meter', 'defect_meter', 'good_meter']) {
            schedule.summary[key] = Math.max(
                0,
                Number((Number(schedule.summary[key] || 0) - Number(row[key] || 0) + Number(progress[key] || 0)).toFixed(2)),
            );
        }
        schedule.items[rowIndex] = { ...row, ...progress };
        if (dataTable) {
            dataTable.row(rowIndex).data(rowData(schedule.items[rowIndex], rowIndex)).draw(false);
        }
        updateSummary(schedule.summary);
    };
    const updateDefectPreview = () => {
        const selected = defectHistory.find((entry) => String(entry.id) === defectEntry.value);
        const actual = Number(selected?.actual_meter || 0);
        let total = 0;
        defectFields.querySelectorAll('[data-defect-meter]').forEach((input) => {
            const value = Number(input.value);
            if (Number.isFinite(value) && value > 0) {
                total += value;
            }
        });
        document.getElementById('join-wip-defect-total').textContent = formatMeter(total);
        document.getElementById('join-wip-defect-good').textContent = formatMeter(Math.max(actual - total, 0));
        document.getElementById('join-wip-defect-warning').classList.toggle('hidden', actual <= 0 || total <= actual * 0.1);
    };
    const renderDefectFields = (entry) => {
        const existing = new Map();
        for (const defect of entry?.defects || []) {
            if (defect.defect_type_id) {
                existing.set(String(defect.defect_type_id), defect);
            }
        }
        const types = schedule?.defect_types || [];
        defectFields.innerHTML = types.map((type) => {
            const current = existing.get(String(type.id));
            return `<label class="flex min-w-0 flex-col gap-2 rounded-lg border border-gray-200 px-3 py-2 dark:border-gray-800"><span class="text-sm font-medium text-gray-700 dark:text-gray-300">${escapeHtml(type.name)}</span><input data-defect-meter data-defect-type-id="${type.id}" type="number" min="0.01" step="0.01" value="${escapeHtml(current?.meter ?? '')}" placeholder="meter" class="h-9 w-full rounded-lg border border-gray-300 bg-white px-2 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"></label>`;
        }).join('');

        for (const defect of (entry?.defects || []).filter((item) => !item.defect_type_id)) {
            appendOtherDefect(defect);
        }
        updateDefectPreview();
    };
    const appendOtherDefect = (defect = {}) => {
        const row = document.createElement('div');
        row.className = 'col-span-full grid grid-cols-[minmax(0,1fr)_8rem_auto] items-center gap-2 rounded-lg border border-gray-200 p-2 dark:border-gray-800';
        row.innerHTML = `<input data-defect-other-name type="text" maxlength="100" value="${escapeHtml(defect.defect_name_other || '')}" placeholder="Nama defect" required class="h-9 min-w-0 rounded-lg border border-gray-300 bg-white px-2 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"><input data-defect-meter type="number" min="0.01" step="0.01" value="${escapeHtml(defect.meter || '')}" placeholder="meter" required class="h-9 w-full rounded-lg border border-gray-300 bg-white px-2 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"><button type="button" data-remove-other-defect class="rounded-lg px-2 py-1 text-sm text-error-600 hover:bg-error-50 dark:text-error-400 dark:hover:bg-error-500/10">Hapus</button>`;
        defectFields.append(row);
    };
    const openActual = async (row) => {
        document.getElementById('join-wip-actual-row-id').value = row.entry_row_id;
        document.getElementById('join-wip-actual-subtitle').textContent = `${row.wip_code} · target ${formatMeter(row.meter)}`;
        actualForm.reset();
        document.getElementById('join-wip-actual-row-id').value = row.entry_row_id;
        rollSelect.innerHTML = '<option value="">Otomatis (FIFO)</option>';
        try {
            const result = await request(rowUrl(config.rollsUrl, row.entry_row_id));
            for (const roll of result.rolls) {
                const option = document.createElement('option');
                option.value = roll.id;
                option.textContent = roll.label;
                rollSelect.append(option);
            }
            showModal(actualModal);
            actualMeter.focus();
        } catch (error) {
            await alertUser('error', 'Tidak dapat memuat stok WIP', error.message);
        }
    };
    const openDefects = async (row) => {
        activeDefectRow = row;
        document.getElementById('join-wip-defect-subtitle').textContent = `${row.wip_code} · actual ${formatMeter(row.actual_meter)}`;
        try {
            const result = await request(rowUrl(config.historyUrl, row.entry_row_id));
            defectHistory = result.entries.filter((entry) => !entry.canceled_at).reverse();
            defectEntry.innerHTML = defectHistory.map((entry) => `<option value="${entry.id}">Untuk actual ke-${entry.number} (${formatMeter(entry.actual_meter)})</option>`).join('');
            const selected = defectHistory.find((entry) => entry.defects.length === 0) || defectHistory[0];
            document.getElementById('join-wip-defect-empty').classList.toggle('hidden', defectHistory.length !== 0);
            document.getElementById('join-wip-defect-save').disabled = defectHistory.length === 0;
            defectEntry.disabled = defectHistory.length === 0;
            document.getElementById('join-wip-add-other').disabled = defectHistory.length === 0;
            renderDefectFields(selected);
            if (selected) {
                defectEntry.value = selected.id;
            }
            showModal(defectModal);
        } catch (error) {
            await alertUser('error', 'Tidak dapat memuat riwayat actual', error.message);
        }
    };
    const openHistory = async (row) => {
        activeHistoryRow = row;
        document.getElementById('join-wip-history-subtitle').textContent = `${row.wip_code} · ${schedule.schedule.date} · ${schedule.schedule.shift}`;
        historyContent.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-400">Memuat riwayat...</p>';
        showModal(historyModal);
        try {
            const result = await request(rowUrl(config.historyUrl, row.entry_row_id));
            if (result.entries.length === 0) {
                historyContent.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-400">Belum ada actual yang dicatat.</p>';
                return;
            }
            const entries = [...result.entries].reverse();
            const headerCell = 'sticky top-0 z-20 bg-gray-50 px-3 py-3 text-left text-xs font-medium text-gray-500 dark:bg-gray-800 dark:text-gray-400';
            const detailEntries = entries.map((entry, index) => {
                const defects = entry.defects || [];
                const rolls = entry.rolls || [];
                const actual = Number(entry.actual_meter || 0);
                const defectTotal = Number(entry.defect_meter || 0);
                const usedMeters = rolls.reduce((total, roll) => total + Number(roll.meter || 0), 0);
                const shortage = Math.max(0, Number((actual - usedMeters).toFixed(2)));
                const detailId = `join-wip-history-detail-${entry.id}`;
                const defectBadge = defects.length > 0
                    ? `<span class="inline-flex whitespace-nowrap rounded-full bg-error-50 px-2.5 py-1 text-xs font-medium text-error-700 dark:bg-error-500/10 dark:text-error-400">${defects.length} NG · ${escapeHtml(formatMeter(defectTotal))}</span>`
                    : '<span class="inline-flex whitespace-nowrap rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-300">Tanpa NG</span>';
                const rollTitle = rolls.map((roll) => `${roll.label} · ${formatMeter(roll.meter)}`).join('\n');
                const rollSummary = rolls.length === 0
                    ? '<span class="text-gray-500 dark:text-gray-400">Otomatis (FIFO)</span>'
                    : rolls.length === 1
                        ? `<span class="block max-w-[10rem] truncate" title="${escapeHtml(rollTitle)}">${escapeHtml(rolls[0].label.match(/Roll\s+\d+/i)?.[0] || '1 roll')} · ${escapeHtml(formatMeter(rolls[0].meter))}</span>`
                        : `<span class="cursor-help underline decoration-dotted underline-offset-2" title="${escapeHtml(rollTitle)}">${rolls.length} roll</span>`;
                const defectList = defects.length > 0
                    ? `<ul class="space-y-2">${defects.map((defect) => {
                        const percentage = actual > 0 ? (Number(defect.meter || 0) / actual) * 100 : 0;
                        return `<li class="flex items-start justify-between gap-3 text-sm"><span class="min-w-0 break-words text-gray-700 dark:text-gray-300">${escapeHtml(defect.name)}</span><span class="whitespace-nowrap tabular-nums text-gray-600 dark:text-gray-400">${escapeHtml(formatMeter(defect.meter))} <span class="text-xs">(${escapeHtml(formatNumber(percentage, 1))}%)</span></span></li>`;
                    }).join('')}</ul>`
                    : `<div class="flex flex-wrap items-center justify-between gap-3"><p class="text-sm text-gray-500 dark:text-gray-400">Tidak ada NG pada actual ini</p>${permissions.defect && !entry.canceled_at ? window.joinIconActionButton('warning', 'warning', 'Input Defect', { 'data-history-input-defect': '' }) : ''}</div>`;
                const rollDetails = rolls.length > 0
                    ? `<ul class="space-y-2">${rolls.map((roll) => `<li class="min-w-0 text-sm"><span class="block truncate text-gray-700 dark:text-gray-300" title="${escapeHtml(roll.label)}">${escapeHtml(roll.label)} ${roll.automatic ? `<span title="Join #${escapeHtml(roll.auto_ref || '-')}" class="inline-flex rounded-full bg-warning-50 px-2 py-0.5 text-[10px] font-medium text-warning-700 dark:bg-warning-500/15 dark:text-warning-400">stok otomatis</span>` : ''}</span><span class="text-xs text-gray-500 dark:text-gray-400">Roll ${escapeHtml(roll.label.match(/Roll\s+(\d+)/i)?.[1] || '-')} · ${escapeHtml(formatMeter(roll.meter))}</span></li>`).join('')}</ul>`
                    : '<p class="text-sm text-gray-500 dark:text-gray-400">Tidak ada roll WIP tercatat.</p>';
                const snapshot = entry.product_snapshot || {};
                const snapshotFields = [
                    ['ID Barang', snapshot.id_barang],
                    ['WIP Code', snapshot.wip_code],
                    ['Fabric Code', snapshot.fabric_code],
                    ['Foam Code', snapshot.foam_code],
                ].filter(([, value]) => value !== null && value !== undefined && value !== '');
                const snapshotDetails = snapshotFields.length > 0
                    ? `<dl class="mb-4 grid grid-cols-2 gap-3 rounded-lg border border-gray-200 bg-gray-50/80 p-3 dark:border-gray-700 dark:bg-gray-800/50 sm:grid-cols-4">${snapshotFields.map(([label, value]) => `<div><dt class="text-xs text-gray-500 dark:text-gray-400">${label}</dt><dd class="mt-1 break-words text-sm font-medium text-gray-700 dark:text-gray-300">${escapeHtml(value)}</dd></div>`).join('')}</dl>`
                    : '';
                const cancelButton = permissions.delete && !entry.canceled_at
                    ? window.joinIconActionButton('trash', 'danger', 'Batalkan actual', { 'data-cancel-entry': entry.id })
                    : '';
                const canceledDetails = entry.canceled_at
                    ? `<p class="mt-3 text-xs text-gray-500 dark:text-gray-400">Dibatalkan ${escapeHtml(entry.canceled_at)}${entry.canceled_by ? ` oleh ${escapeHtml(entry.canceled_by)}` : ''}</p>`
                    : '';
                const background = index === 0 ? 'bg-brand-50/50 dark:bg-brand-500/[0.06]' : 'bg-white dark:bg-gray-900';
                const stickyBackground = index === 0 ? 'bg-brand-50/50 dark:bg-gray-900' : 'bg-white dark:bg-gray-900';

                return `<tr class="h-14 border-b border-gray-100 text-sm dark:border-gray-800 ${background}">
                    <td class="h-14 w-10 px-2 text-center align-middle">
                        <button type="button" data-history-toggle="${escapeHtml(entry.id)}" aria-label="Lihat rincian actual" title="Lihat rincian actual" aria-expanded="false" aria-controls="${detailId}" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-gray-500 transition hover:bg-gray-100 hover:text-gray-800 focus:outline-none focus:ring-2 focus:ring-brand-500 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white">
                            <svg data-history-chevron class="h-4 w-4 transition-transform duration-200" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        </button>
                    </td>
                    <td class="h-14 max-w-[9rem] whitespace-nowrap px-3 align-middle text-xs text-gray-600 dark:text-gray-400" title="${escapeHtml(entry.created_at)}">${escapeHtml(entry.created_at)}</td>
                    <td class="h-14 whitespace-nowrap px-3 text-right align-middle tabular-nums font-medium text-gray-800 dark:text-white/90">${escapeHtml(formatMeter(actual))}</td>
                    <td class="h-14 whitespace-nowrap px-3 text-right align-middle">${defectBadge}</td>
                    <td class="h-14 whitespace-nowrap px-3 text-right align-middle tabular-nums font-medium text-success-700 dark:text-success-400">${escapeHtml(formatMeter(entry.good_meter))}</td>
                    <td class="h-14 max-w-[12rem] whitespace-nowrap px-3 align-middle text-xs text-gray-700 dark:text-gray-300" title="${escapeHtml(rollTitle)}">${rollSummary}</td>
                    <td class="h-14 max-w-[8rem] overflow-hidden text-ellipsis whitespace-nowrap px-3 align-middle text-xs text-gray-600 dark:text-gray-400" title="${escapeHtml(entry.user)}">${escapeHtml(entry.user)}</td>
                    <td class="sticky right-0 z-10 h-14 whitespace-nowrap px-3 text-center align-middle ${stickyBackground}"><div class="join-table-actions">${cancelButton}</div></td>
                </tr>
                <tr id="${detailId}" data-history-detail-row class="hidden">
                    <td colspan="8" class="border-b border-gray-200 bg-gray-50/80 p-3 dark:border-gray-800 dark:bg-gray-800/40 sm:p-4">
                        ${snapshotDetails}
                        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                            <section class="min-w-0 rounded-lg border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900 sm:p-4">
                                <h3 class="mb-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">NG & hasil</h3>
                                ${defectList}
                                <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-gray-100 pt-3 dark:border-gray-800">
                                    <div><dt class="text-xs text-gray-500 dark:text-gray-400">Total NG</dt><dd class="mt-1 whitespace-nowrap tabular-nums text-sm font-medium text-error-600 dark:text-error-400">${escapeHtml(formatMeter(defectTotal))}</dd></div>
                                    <div><dt class="text-xs text-gray-500 dark:text-gray-400">Hasil OK</dt><dd class="mt-1 whitespace-nowrap tabular-nums text-sm font-medium text-success-700 dark:text-success-400">${escapeHtml(formatMeter(entry.good_meter))}</dd></div>
                                </dl>
                            </section>
                            <section class="min-w-0 rounded-lg border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900 sm:p-4">
                                <h3 class="mb-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Roll WIP yang dipakai</h3>
                                ${rollDetails}
                                <div class="mt-4 border-t border-gray-100 pt-3 dark:border-gray-800">
                                    <h4 class="text-xs font-medium text-gray-500 dark:text-gray-400">Catatan</h4>
                                    <p class="mt-1 break-words text-sm text-gray-700 dark:text-gray-300">${entry.note ? escapeHtml(entry.note) : '<span class="text-gray-400 dark:text-gray-500">Tidak ada catatan</span>'}</p>
                                </div>
                                ${shortage > 0 ? `<p class="mt-3 rounded-lg bg-warning-50 px-3 py-2 text-sm font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">Stok kurang ${escapeHtml(formatMeter(shortage))}</p>` : ''}
                                ${canceledDetails}
                            </section>
                        </div>
                    </td>
                </tr>`;
            }).join('');
            historyContent.innerHTML = `<div class="join-table-scroll max-h-[65dvh] overflow-y-auto rounded-xl border border-gray-200 dark:border-gray-800">
                <table class="join-compact-table join-compact-table--history w-full border-separate border-spacing-0 text-left">
                    <colgroup><col style="width: 5%"><col style="width: 14%"><col style="width: 10%"><col style="width: 14%"><col style="width: 10%"><col style="width: 20%"><col style="width: 15%"><col style="width: 12%"></colgroup>
                    <thead><tr>
                        <th class="${headerCell} rounded-tl-xl px-2 text-center" aria-label="Rincian"></th>
                        <th class="${headerCell}">Waktu</th>
                        <th class="${headerCell} text-right">Actual</th>
                        <th class="${headerCell} text-right">NG</th>
                        <th class="${headerCell} text-right">OK</th>
                        <th class="${headerCell}">Roll yang dipakai</th>
                        <th class="${headerCell}">User</th>
                        <th class="sticky right-0 top-0 z-30 whitespace-nowrap rounded-tr-xl bg-gray-50 px-3 py-3 text-center text-xs font-medium text-gray-500 dark:bg-gray-800 dark:text-gray-400">Aksi</th>
                    </tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">${detailEntries}</tbody>
                </table>
            </div>`;
        } catch (error) {
            historyContent.innerHTML = `<p class="text-sm text-error-600">${escapeHtml(error.message)}</p>`;
        }
    };

    scanForm.addEventListener('submit', (event) => {
        event.preventDefault();
        prepareNotificationAudio();
        loadSchedule(scanInput.value.trim());
    });
    document.getElementById('join-wip-change-schedule').addEventListener('click', () => {
        if (dataTable) {
            dataTable.clear().draw();
        }
        schedule = null;
        window.localStorage.removeItem(savedScheduleKey);
        content.classList.add('hidden');
        scanSection.classList.remove('hidden');
        scanInput.value = '';
        notice.classList.add('hidden');
        scanInput.focus();
    });
    const savedScheduleCode = window.localStorage.getItem(savedScheduleKey);
    if (savedScheduleCode) {
        loadSchedule(savedScheduleCode, { notify: false, restoring: true });
    }
    document.querySelectorAll('[data-close-join-wip-modal]').forEach((button) => {
        button.addEventListener('click', () => {
            closeModal(button.closest('[role="dialog"]'));
        });
    });
    modals.forEach((modal) => {
        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                closeModal(modal);
            }
        });
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            const activeModal = modals.find((modal) => !modal.classList.contains('hidden'));
            if (activeModal) {
                closeModal(activeModal);
            }
        }
    });
    tbody.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }
        const button = event.target.closest('[data-join-wip-action]');
        if (button) {
            const row = findRow(button.dataset.rowId);
            if (!row) {
                return;
            }
            if (button.dataset.joinWipAction === 'actual') {
                openActual(row);
            } else if (button.dataset.joinWipAction === 'defect') {
                openDefects(row);
            } else {
                openHistory(row);
            }
        }
    });
    historyContent.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }
        const toggleButton = event.target.closest('[data-history-toggle]');
        if (toggleButton) {
            const detailRow = document.getElementById(`join-wip-history-detail-${toggleButton.dataset.historyToggle}`);
            if (!detailRow) {
                return;
            }
            const expanded = toggleButton.getAttribute('aria-expanded') === 'true';
            toggleButton.setAttribute('aria-expanded', String(!expanded));
            detailRow.classList.toggle('hidden', expanded);
            toggleButton.querySelector('[data-history-chevron]')?.classList.toggle('rotate-180', !expanded);
            return;
        }
        if (event.target.closest('[data-history-input-defect]')) {
            if (activeHistoryRow) {
                openDefects(activeHistoryRow);
            }
            return;
        }
        const cancelButton = event.target.closest('[data-cancel-entry]');
        if (cancelButton) {
            cancelEntry(cancelButton.dataset.cancelEntry);
        }
    });
    actualForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const formData = new FormData(actualForm);
        const body = {
            sch_join_wip_id: formData.get('sch_join_wip_id'),
            actual_meter: formData.get('actual_meter'),
            warehouse_wip_id: formData.get('warehouse_wip_id') || null,
            lot_production: formData.get('lot_production') || null,
            note: formData.get('note') || null,
        };
        try {
            let result = await request(config.entryUrl, 'POST', body);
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
                if (!confirmation.isConfirmed) {
                    await showNotice('Input dibatalkan; stok tidak berubah.', 'warning');
                    return;
                }
                result = await request(config.entryUrl, 'POST', {
                    ...body,
                    auto_stock_confirmed: true,
                });
            }
            applyProgress(body.sch_join_wip_id, result.progress);
            closeModal(actualModal);
            await showNotice(result.message, 'success');
        } catch (error) {
            await showNotice(`Gagal menyimpan actual: ${error.message}`);
        }
    });
    defectFields.addEventListener('input', updateDefectPreview);
    defectEntry.addEventListener('change', () => {
        renderDefectFields(defectHistory.find((entry) => String(entry.id) === defectEntry.value));
    });
    document.getElementById('join-wip-add-other').addEventListener('click', () => {
        appendOtherDefect();
        updateDefectPreview();
    });
    defectFields.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }
        if (event.target.closest('[data-remove-other-defect]')) {
            event.target.closest('[data-remove-other-defect]').parentElement.remove();
            updateDefectPreview();
        }
    });
    defectForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const entry = defectHistory.find((item) => String(item.id) === defectEntry.value);
        if (!entry) {
            await alertUser('warning', 'Actual belum tersedia', 'Input actual terlebih dahulu.');
            return;
        }
        const defects = [];
        defectFields.querySelectorAll('[data-defect-meter]').forEach((input) => {
            const meter = input.value.trim();
            if (!meter) {
                return;
            }
            const typeId = input.dataset.defectTypeId;
            const nameInput = input.closest('div')?.querySelector('[data-defect-other-name]');
            defects.push({
                defect_type_id: typeId || null,
                defect_name_other: nameInput?.value.trim() || null,
                meter,
            });
        });
        const hasExistingDefects = entry.defects.length > 0;
        const url = rowUrl(hasExistingDefects ? config.defectUpdateUrl : config.defectStoreUrl, entry.id);
        try {
            const result = await request(url, hasExistingDefects ? 'PUT' : 'POST', { defects });
            applyProgress(activeDefectRow?.entry_row_id, result.progress);
            closeModal(defectModal);
            await showNotice(
                result.warning ? `${result.message} Perhatian: defect lebih dari 10% actual.` : result.message,
                result.warning ? 'warning' : 'success',
            );
        } catch (error) {
            await showNotice(`Gagal menyimpan defect: ${error.message}`);
        }
    });

    async function cancelEntry(entryId) {
        if (!window.Swal?.fire) {
            console.error('SweetAlert2 tidak tersedia untuk konfirmasi pembatalan actual.');
            return;
        }
        let confirmed = false;
        try {
            confirmed = (await window.Swal.fire({
                icon: 'warning',
                title: 'Batalkan pemakaian?',
                text: 'Stok yang terpakai akan dikembalikan ke Warehouse WIP.',
                showCancelButton: true,
                confirmButtonText: 'Ya, batalkan',
                cancelButtonText: 'Kembali',
                confirmButtonColor: '#d92d20',
                cancelButtonColor: '#667085',
                reverseButtons: true,
                focusCancel: true,
            })).isConfirmed;
        } catch (error) {
            console.error('Gagal menampilkan konfirmasi pembatalan actual.', error);
            return;
        }
        if (!confirmed) {
            return;
        }
        try {
            const result = await request(rowUrl(config.cancelUrl, entryId), 'DELETE', {});
            applyProgress(activeHistoryRow?.entry_row_id, result.progress);
            await showNotice(result.message, 'success');
            closeModal(historyModal);
        } catch (error) {
            await showNotice(`Pembatalan gagal: ${error.message}`);
        }
    }
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootJoinWip, { once: true });
} else {
    bootJoinWip();
}
