import DataTable from 'datatables.net';
import '../css/data-tables.css';
import '../css/join-wip-modal.css';
import { configureColumnFilters, initializeColumnFilters } from './datatable-column-filter';

const TABLE_COLUMN_WIDTHS = ['3%', '6.5%', '6.5%', '8%', '6%', '4%', '5%', '5%', '6%', '6%', '3%', '6%', '4%', '4%', '4%', '5%', '7.5%'];

const bootJoinWip = () => {
    const config = window.joinWipPageConfig;
    const scanForm = document.getElementById('join-wip-scan-form');
    if (!config || !scanForm) {
        return;
    }
    if (!document.getElementById('join-wip-actual-modal')) {
        const modalObserver = new MutationObserver(() => {
            if (document.getElementById('join-wip-actual-modal')) {
                modalObserver.disconnect();
                bootJoinWip();
            }
        });
        modalObserver.observe(document.body, { childList: true, subtree: true });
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
    const historyModal = document.getElementById('join-wip-history-modal');
    const historyContent = document.getElementById('join-wip-history-content');
    const modals = [actualModal, historyModal];
    document.body.append(...modals);
    let schedule = null;
    let permissions = {};
    let dataTable = null;
    let columnAdjustTimer = null;
    let defectHistory = [];
    let activeHistoryRow = null;
    let activeDefectRow = null;
    let notificationAudioContext = null;
    let productionState = null;
    const modalCloseTimers = new WeakMap();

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
        const closeTimer = modalCloseTimers.get(modal);
        if (closeTimer) {
            window.clearTimeout(closeTimer);
            modalCloseTimers.delete(modal);
        }
        document.body.append(modal);
        modal.classList.remove('jw-leave', 'jw-leave-end');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        modal.setAttribute('aria-hidden', 'false');
        if (modal.classList.contains('jw-overlay')) {
            modal.classList.remove('jw-anim-overlay');
            void modal.offsetWidth;
            modal.classList.add('jw-anim-overlay');
            window.dispatchEvent(new CustomEvent('join-wip-modal-open', { detail: 'actual' }));
        }
        document.body.classList.add('overflow-hidden');
    };
    const closeModal = (modal) => {
        const finishClose = () => {
            modal.classList.add('hidden');
            modal.classList.remove('flex', 'jw-leave', 'jw-leave-end');
            modal.setAttribute('aria-hidden', 'true');
            modalCloseTimers.delete(modal);
            if (modals.every((item) => item.classList.contains('hidden'))) {
                document.body.classList.remove('overflow-hidden');
            }
        };
        if (!modal.classList.contains('jw-overlay')) {
            finishClose();
            return;
        }
        const closeTimer = modalCloseTimers.get(modal);
        if (closeTimer) window.clearTimeout(closeTimer);
        modal.classList.remove('jw-anim-overlay');
        window.dispatchEvent(new CustomEvent('join-wip-modal-close', { detail: 'actual' }));
        modalCloseTimers.set(modal, window.setTimeout(finishClose, 220));
    };
    const rowUrl = (template, id) => template.replace('__ID__', encodeURIComponent(id));
    const updateSummary = (summary) => {
        document.getElementById('join-wip-summary-target').textContent = formatMeter(summary.target_meter);
        document.getElementById('join-wip-summary-actual').textContent = formatMeter(summary.actual_meter);
        document.getElementById('join-wip-summary-defect').textContent = formatMeter(summary.defect_meter);
        document.getElementById('join-wip-summary-good').textContent = formatMeter(summary.good_meter);
        document.getElementById('join-wip-summary-dofu').textContent = formatMeter(summary.dofu_meter);
    };
    const actionButtons = (row) => {
        const buttons = [];
        if (permissions.entry) {
            buttons.push(window.joinIconActionButton('clipboard-check', 'primary', 'Input produksi', {
                'data-join-wip-action': 'actual',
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
    const actualEntryGroups = (entries, planCode) => {
        const normalizedPlanCode = String(planCode || '').trim().toUpperCase();
        const groupedEntries = new Map();
        (entries || []).forEach((entry) => {
            const code = String(entry.wip_code || '-').trim() || '-';
            const key = code.toUpperCase();
            const group = groupedEntries.get(key) || {
                code,
                specifications: [],
                actual_meter: 0,
                dofu_meter: 0,
                defect_meter: 0,
                good_meter: 0,
            };
            group.specifications.push(...(entry.actual_specifications || []));
            group.actual_meter += Number(entry.actual_meter || 0);
            group.dofu_meter += Number(entry.dofu_meter || 0);
            group.defect_meter += Number(entry.defect_meter || 0);
            group.good_meter += Number(entry.good_meter || 0);
            groupedEntries.set(key, group);
        });

        return [...groupedEntries.values()]
            .map((group) => ({ ...group, isPlan: group.code.toUpperCase() === normalizedPlanCode }))
            .sort((left, right) => Number(right.isPlan) - Number(left.isPlan));
    };
    const rowWipGroups = (row) => {
        const planCode = row.wip_plan_code || row.wip_code;
        const groups = actualEntryGroups(row.actual_entries, planCode);
        if (groups.length === 0) {
            return [{
                code: planCode,
                specifications: [],
                actual_meter: Number(row.actual_meter || 0),
                dofu_meter: Number(row.dofu_meter || 0),
                defect_meter: Number(row.defect_meter || 0),
                good_meter: Number(row.good_meter || 0),
                schedule_meter: Number(row.meter || 0),
                isPlan: true,
            }];
        }

        let remainingSchedule = Math.max(Number(row.meter || 0), 0);
        groups.filter((group) => !group.isPlan).forEach((group) => {
            group.schedule_meter = Math.min(Math.max(group.actual_meter, 0), remainingSchedule);
            remainingSchedule = Math.max(remainingSchedule - group.schedule_meter, 0);
        });

        const planGroup = groups.find((group) => group.isPlan);
        if (planGroup) {
            planGroup.schedule_meter = remainingSchedule;
        } else if (remainingSchedule > 0) {
            groups.unshift({
                code: planCode,
                specifications: [],
                actual_meter: 0,
                dofu_meter: 0,
                defect_meter: 0,
                good_meter: 0,
                schedule_meter: remainingSchedule,
                isPlan: true,
            });
        }

        return groups;
    };
    const specificationCell = (value, groups, field) => {
        if (groups.length === 0) return textCell(value);

        const planValue = String(value ?? '').trim() || '-';
        return `<div class="flex flex-col gap-1">${groups.map((group) => {
            const specification = group.specifications.find((item) => String(item[field] ?? '').trim() !== '');
            const text = specification
                ? String(specification[field])
                : group.isPlan
                    ? planValue
                    : '-';
            const classes = group.isPlan
                ? 'join-cell-truncate'
                : 'join-cell-truncate pt-1 text-warning-700 dark:text-warning-400';
            return `<span class="${classes}" title="${escapeHtml(group.code)}: ${escapeHtml(text)}">${escapeHtml(text)}</span>`;
        }).join('')}</div>`;
    };
    const actualEntriesCell = (groups, hasEntries) => {
        if (!hasEntries) return textCell('-');

        return `<div class="flex flex-col gap-1 whitespace-normal">${groups.map((group) => `
            <span class="font-medium text-gray-800 dark:text-white/90">${escapeHtml(group.code)}</span>
        `).join('')}</div>`;
    };
    const metricCell = (groups, field, badgeKind = null) => `
        <div class="flex flex-col gap-1">${groups.map((group) => badgeKind
            ? meterBadge(group[field], badgeKind)
            : `<span class="join-cell-truncate">${escapeHtml(formatMeter(group[field]))}</span>`
        ).join('')}</div>`;
    const meterBadge = (value, kind) => {
        const classes = kind === 'success'
            ? 'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400'
            : 'bg-error-50 text-error-700 dark:bg-error-500/10 dark:text-error-400';
        return `<span class="inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium tabular-nums ${classes}">${escapeHtml(formatMeter(value))}</span>`;
    };
    const rowData = (row, index) => {
        const groups = rowWipGroups(row);
        const entries = row.actual_entries || [];
        return {
            number: index + 1,
            wip_plan: `<span class="join-cell-truncate font-medium text-gray-800 dark:text-white/90" title="${escapeHtml(row.wip_plan_code || row.wip_code)}">${escapeHtml(row.wip_plan_code || row.wip_code || '-')}</span>${row.specification_conflict ? '<span class="block text-[10px] text-warning-600 dark:text-warning-400">Spesifikasi sumber berbeda</span>' : ''}`,
            wip_actual: actualEntriesCell(groups, entries.length > 0),
            foam_code: specificationCell(row.foam_code, groups, 'foam_code'),
            type_foam: specificationCell(row.type_foam, groups, 'type_foam'),
            width: specificationCell(row.width, groups, 'width'),
            thickness: specificationCell(row.thickness, groups, 'thickness'),
            scrim: specificationCell(row.scrim, groups, 'scrim'),
            scrim_code: specificationCell(row.scrim_code, groups, 'scrim_code'),
            scrim_width: specificationCell(row.scrim_width, groups, 'scrim_width'),
            wip_ft: specificationCell(row.wip_ft, groups, 'wip_ft'),
            meter: metricCell(groups, 'schedule_meter'),
            actual: metricCell(groups, 'actual_meter'),
            dofu: metricCell(groups, 'dofu_meter'),
            defect: metricCell(groups, 'defect_meter', 'error'),
            good: metricCell(groups, 'good_meter', 'success'),
            actions: actionButtons(row),
        };
    };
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
                { data: 'wip_plan', width: TABLE_COLUMN_WIDTHS[1] },
                { data: 'wip_actual', width: TABLE_COLUMN_WIDTHS[2] },
                { data: 'foam_code', width: TABLE_COLUMN_WIDTHS[3] },
                { data: 'type_foam', width: TABLE_COLUMN_WIDTHS[4] },
                { data: 'width', width: TABLE_COLUMN_WIDTHS[5] },
                { data: 'thickness', width: TABLE_COLUMN_WIDTHS[6] },
                { data: 'scrim', width: TABLE_COLUMN_WIDTHS[7] },
                { data: 'scrim_code', width: TABLE_COLUMN_WIDTHS[8] },
                { data: 'scrim_width', width: TABLE_COLUMN_WIDTHS[9] },
                { data: 'wip_ft', width: TABLE_COLUMN_WIDTHS[10] },
                { data: 'meter', width: TABLE_COLUMN_WIDTHS[11] },
                { data: 'dofu', width: TABLE_COLUMN_WIDTHS[12] },
                { data: 'defect', width: TABLE_COLUMN_WIDTHS[13] },
                { data: 'good', width: TABLE_COLUMN_WIDTHS[14] },
                { data: 'actual', width: TABLE_COLUMN_WIDTHS[15] },
                { data: 'actions', width: TABLE_COLUMN_WIDTHS[16] },
            ],
            autoWidth: false,
            order: [],
            paging: false,
            lengthChange: false,
            scrollX: false,
            columnDefs: [
                { targets: [0, 16], orderable: false, searchable: false },
                {
                    targets: 0,
                    createdCell(cell) {
                        cell.classList.add('sticky', 'left-0', 'z-10', 'bg-white', 'dark:bg-gray-900');
                    },
                },
                {
                    targets: 16,
                    createdCell(cell) {
                        cell.classList.add('sticky', 'right-0', 'z-10', 'whitespace-nowrap', 'text-center', 'bg-white', 'dark:bg-gray-900');
                    },
                },
            ],
            language: {
                emptyTable: 'Schedule ini belum memiliki baris Join WIP.',
                info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ data',
                infoEmpty: 'Menampilkan 0 sampai 0 dari 0 data',
                search: 'Cari:',
                zeroRecords: 'Data yang dicari tidak ditemukan.',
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
        for (const key of ['actual_meter', 'defect_meter', 'dofu_meter', 'good_meter']) {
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
    const productionDefectNames = () => [
        'Curl', 'Deform', 'Dirty', 'Miss process', 'No bonding', 'Orange skin',
        'Foam bantat', 'Wrinkle/fishbone', 'Pin hole', 'Galer', 'Not center', 'Dimensi',
        ...(productionState?.extraDefects || []),
    ];
    const productionTotals = () => {
        const rolls = productionState?.rolls || [];
        return rolls.reduce((total, roll) => {
            const ng = Object.values(roll.defects || {}).reduce((sum, meter) => sum + Number(meter || 0), 0);
            total.ok += Number(roll.ok || 0);
            total.ng += ng;
            total.dofu += Number(roll.dofu || 0);
            total.usage += Number(roll.ok || 0) + ng + Number(roll.dofu || 0);
            return total;
        }, { ok: 0, ng: 0, dofu: 0, usage: 0 });
    };
    const stateRollCount = () => productionState?.rolls?.length || 0;
    const renderProductionRollEditor = () => {
        const roll = productionState.rolls[productionState.selectedRoll];
        if (!roll) return '';
        const ng = Object.values(roll.defects || {}).reduce((sum, meter) => sum + Number(meter || 0), 0);
        return `<div class="jw-result-grid">
            <div class="jw-result-card border-success-200 bg-success-50"><label class="block text-xs font-semibold text-success-700">Hasil OK (meter) · Roll ${productionState.selectedRoll + 1}<input data-production-ok type="number" min="0" step="1" value="${roll.ok}" class="jw-input mt-1 text-lg text-success-700 outline-none dark:border-gray-700 dark:bg-gray-800"></label></div>
            <div class="jw-result-card border-error-200 bg-error-50"><p class="text-xs font-semibold text-error-700">NG (otomatis dari rincian defect)</p><p class="mt-1 text-2xl font-bold text-error-700">${ng} m</p></div>
            </div><section class="jw-defect-section mt-3">
            <div class="mb-3"><h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">Rincian defect</h3><p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Masukkan jumlah meter untuk setiap jenis defect. Total NG dihitung otomatis.</p></div><div class="jw-defects">
            ${productionDefectNames().map((name) => {
                const meter = Number(roll.defects[name] || 0);
                const safeName = escapeHtml(name);
                return `<div class="jw-defect ${meter > 0 ? 'is-filled border-error-300 bg-error-50' : 'border-gray-200 dark:border-gray-700'}"><p class="jw-defect-name">${safeName}</p><div class="jw-defect-controls"><button type="button" data-defect-minus="${safeName}" aria-label="Kurangi ${safeName}" class="jw-square text-xl">−</button><input data-defect-meter="${safeName}" aria-label="Meter defect ${safeName}" type="number" min="0" step="1" value="${meter}" class="jw-defect-meter-input"><button type="button" data-defect-plus="${safeName}" aria-label="Tambah ${safeName}" class="jw-square text-xl">+</button></div></div>`;
            }).join('')}</div></section><div class="mt-4 flex flex-col gap-2 sm:flex-row">
            <div class="flex min-w-0 flex-1 gap-2"><input id="join-wip-other-defect" type="text" maxlength="100" placeholder="Nama defect lain" class="h-11 min-w-0 flex-1 rounded-lg border border-gray-300 bg-white px-3 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"><button type="button" id="join-wip-add-other-defect" class="h-11 shrink-0 rounded-lg border border-brand-200 px-4 font-semibold text-brand-600 hover:bg-brand-50 dark:border-brand-500/30 dark:text-brand-400 dark:hover:bg-brand-500/10">+ Tambah</button></div>${stateRollCount() > 1 ? `<button type="button" id="join-wip-remove-roll" class="h-11 shrink-0 rounded-lg border border-error-200 px-4 font-semibold text-error-600 hover:bg-error-50 sm:ml-auto dark:border-error-500/30 dark:text-error-400 dark:hover:bg-error-500/10">Hapus roll ini</button>` : ''}</div>`;
    };
    const validateProductionStep = (step) => {
        const state = productionState;
        if (!state) return '';
        if (step === 0) {
            if (!state.selectedCandidate) return 'Pilih WIP yang digunakan.';
            if (state.wipType === 'substitute' && !state.substituteCode?.trim()) return 'Isi kode WIP pengganti.';
            if (!state.lot.trim() && state.selectedCandidate.requires_auto_stock) return 'Lot WIP wajib diisi.';
        }
        if (step === 1) {
            const emptyIndex = state.rolls.findIndex((roll) => {
                const ng = Object.values(roll.defects || {}).reduce((sum, meter) => sum + Number(meter || 0), 0);
                return Number(roll.ok || 0) + ng === 0;
            });
            if (emptyIndex >= 0) return `Isi OK atau NG pada Roll ${emptyIndex + 1}.`;
        }
        return '';
    };
    const renderProductionModal = () => {
        const state = productionState;
        if (!state) return;
        const labels = ['Tipe WIP', 'OK & NG', 'Dofu', 'Periksa & simpan'];
        const totals = productionTotals();
        const target = Number(state.row.meter || 0);
        const currentOk = Number(state.row.good_meter || 0);
        const remaining = Math.max(0, target - currentOk);
        document.getElementById('join-wip-plan-code').textContent = state.row.wip_plan_code || state.row.wip_code;
        document.getElementById('join-wip-actual-subtitle').textContent =
            `Target ${formatMeter(target)} OK · tercapai ${formatMeter(currentOk)} · sisa ${formatMeter(remaining)}`;
        document.getElementById('join-wip-stepper').innerHTML = labels.map((label, index) => `
            <div class="jw-step">
                <button type="button" data-production-step="${index}" class="jw-step-btn ${index <= state.step ? 'text-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-400'}" aria-current="${index === state.step ? 'step' : 'false'}">
                    <span class="jw-dot ${index < state.step ? 'is-done' : index === state.step ? 'is-active' : ''}">${index < state.step ? '✓' : index + 1}</span>
                    <span class="jw-label">${label}</span>
                </button>${index < labels.length - 1 ? `<span class="jw-line"><span class="${index < state.step ? 'is-done' : ''}"></span></span>` : ''}
            </div>`).join('');

        let body = '';
        if (state.step === 0) {
            body = `<div class="jw-stack">
                <div class="jw-wip-grid">
                    ${state.candidates.map((candidate, index) => {
                        const selected = state.selectedCandidate?.wip_code === candidate.wip_code;
                        const detail = candidate.requires_auto_stock
                            ? 'Belum ada stok · stok otomatis saat disimpan'
                            : `Lot ${candidate.lot_production} · Roll ${candidate.roll_no} · sisa ${formatMeter(candidate.qty_remaining)} m`;
                        return `<label class="jw-card jw-wip-card cursor-pointer transition ${selected ? 'is-active border-brand-500 bg-brand-50/60 dark:bg-brand-500/10' : 'border-gray-200 dark:border-gray-700'}">
                        <span class="jw-wip-card-heading"><input type="radio" name="production-wip" value="${index}" ${selected ? 'checked' : ''} class="h-4 w-4 accent-brand-500"><b class="min-w-0 flex-1 truncate text-sm">${escapeHtml(candidate.wip_code)}</b>
                        ${candidate.reason === 'plan' ? '<span class="jw-wip-badge bg-brand-500 text-white">Plan</span>' : `<span class="jw-wip-badge bg-warning-50 text-warning-700">${escapeHtml(candidate.reason_label)}</span>`}</span>
                        <span class="jw-wip-detail">${escapeHtml(detail)}</span>
                    </label>`;
                    }).join('')}
                    <label class="jw-card jw-wip-card cursor-pointer transition ${state.wipType === 'substitute' ? 'is-active border-brand-500 bg-brand-50/60 dark:bg-brand-500/10' : 'border-gray-200 dark:border-gray-700'}">
                        <span class="jw-wip-card-heading"><input type="radio" name="production-wip" value="substitute" ${state.wipType === 'substitute' ? 'checked' : ''} class="h-4 w-4 accent-brand-500"><b class="min-w-0 flex-1 text-sm">WIP pengganti</b></span>
                        <span class="jw-wip-detail">Pakai jika WIP berbeda dari plan</span>
                </label>
                </div>
                ${state.wipType === 'substitute' ? `<div class="jw-lot-field"><label for="join-wip-substitute-code" class="text-sm font-semibold">Kode WIP pengganti</label><input id="join-wip-substitute-code" type="text" value="${escapeHtml(state.substituteCode || '')}" placeholder="Ketik kode WIP" class="jw-input mt-2 outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-800"></div>` : ''}
                <div class="jw-lot-field"><label for="join-wip-production-lot" class="text-sm font-semibold">Tanggal lot WIP</label><input id="join-wip-production-lot" type="date" value="${escapeHtml(state.lot)}" class="jw-input jw-date-input mt-2 outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-800"><p class="mt-1 text-xs text-gray-500">Wajib jika stok WIP belum tersedia atau kurang.</p></div>
            </div>`;
        } else if (state.step === 1) {
            body = `<div class="jw-stack">
                <div class="jw-rolls">${state.rolls.map((roll, index) => {
                    const ng = Object.values(roll.defects || {}).reduce((sum, meter) => sum + Number(meter || 0), 0);
                    return `<button type="button" data-production-roll="${index}" class="jw-card jw-roll ${state.selectedRoll === index ? 'is-active border-brand-500 bg-brand-50/60' : 'border-gray-200 dark:border-gray-700'}"><b>Roll ${index + 1}</b><div class="mt-1 text-sm"><span class="font-semibold text-success-700">OK ${roll.ok}</span> · <span class="font-semibold text-error-600">NG ${ng}</span></div></button>`;
                }).join('')}<button type="button" id="join-wip-add-roll" class="inline-flex h-11 shrink-0 items-center justify-center rounded-lg border border-brand-200 px-4 text-sm font-semibold text-brand-600 transition hover:bg-brand-50 dark:border-brand-500/30 dark:text-brand-400 dark:hover:bg-brand-500/10">+ Tambah roll</button></div>
                ${renderProductionRollEditor()}
            </div>`;
        } else if (state.step === 2) {
            body = `<div class="jw-stack"><div class="rounded-2xl border border-warning-200 bg-warning-50 p-4 text-sm text-warning-800">Dofu adalah WIP yang dipakai di awal proses untuk menyambung agar proses tidak berhenti. Isi 0 jika tidak ada.</div>
                ${state.rolls.map((roll, index) => {
                    const ng = Object.values(roll.defects || {}).reduce((sum, meter) => sum + Number(meter || 0), 0);
                    const usage = Number(roll.ok || 0) + ng + Number(roll.dofu || 0);
                    const percent = (value) => usage > 0 ? `${(value / usage) * 100}%` : '0%';
                    return `<div class="jw-card rounded-2xl p-4 dark:border-gray-700"><div class="flex flex-wrap items-center gap-2"><b class="w-20">Roll ${index + 1}</b><button type="button" data-dofu-minus="${index}" class="jw-square">−</button><input data-dofu-input="${index}" type="number" min="0" step="1" value="${roll.dofu}" class="jw-input w-32 border-warning-300 text-center text-2xl font-semibold"><button type="button" data-dofu-plus="${index}" class="jw-square">+</button><button type="button" data-dofu-quick="${index}:1" class="h-11 rounded-full border px-4">1 m</button><button type="button" data-dofu-quick="${index}:2" class="h-11 rounded-full border px-4">2 m</button><button type="button" data-dofu-quick="${index}:3" class="h-11 rounded-full border px-4">3 m</button><span class="ml-auto">Pemakaian <b>${usage} m</b></span></div><div class="jw-bar mt-3" role="img" aria-label="Komposisi OK, NG, dan Dofu"><span style="width:${percent(Number(roll.ok || 0))};background:#12b76a"></span><span style="width:${percent(ng)};background:#f04438"></span><span style="width:${percent(Number(roll.dofu || 0))};background:#fdb022"></span></div><p class="mt-2 text-sm text-gray-500">OK ${roll.ok} m · NG ${ng} m · Dofu ${roll.dofu} m</p></div>`;
                }).join('')}</div>`;
        } else if (state.step === 3) {
            const warn = totals.usage > target ? 'Pemakaian melebihi target schedule. Periksa lagi.' : totals.ok > remaining ? `OK pada input ini melebihi sisa target sebesar ${totals.ok - remaining} m.` : '';
            body = `<div class="jw-stack"><div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                ${[
                    ['Pemakaian', totals.usage, 'gray'],
                    ['OK', totals.ok, 'success'],
                    ['NG', totals.ng, 'error'],
                    ['Dofu', totals.dofu, 'warning'],
                ].map(([label, value, color]) => `<div class="rounded-2xl border p-4 ${color === 'success' ? 'border-success-200 bg-success-50' : color === 'error' ? 'border-error-200 bg-error-50' : color === 'warning' ? 'border-warning-200 bg-warning-50' : 'border-gray-200'}"><p class="text-xs">${label}</p><p class="mt-1 text-2xl font-bold">${value} m</p></div>`).join('')}
                </div><p class="text-sm text-gray-600">WIP <b>${escapeHtml(state.wipType === 'substitute' ? state.substituteCode : state.selectedCandidate?.wip_code)}</b> · Lot <b>${escapeHtml(state.lot || '-')}</b></p>
                ${warn ? `<div class="rounded-xl bg-warning-50 p-3 text-sm text-warning-700">${warn}</div>` : ''}
                <div><label class="text-sm font-semibold">Catatan (opsional)</label><textarea id="join-wip-production-note" rows="2" class="mt-2 w-full rounded-lg border border-gray-300 p-3 dark:border-gray-700 dark:bg-gray-800">${escapeHtml(state.note)}</textarea></div>`;
        }
        const stepBody = document.getElementById('join-wip-step-body');
        stepBody.innerHTML = `<div class="jw-step-content ${state.animateStep ? `jw-anim-${state.direction}` : ''}">${body}</div>`;
        state.animateStep = false;
        document.getElementById('join-wip-footer-totals').innerHTML =
            `Pemakaian <b>${totals.usage} m</b> · OK <b class="text-success-700">${totals.ok} m</b> · NG <b class="text-error-600">${totals.ng} m</b> · Dofu <b class="text-warning-700">${totals.dofu} m</b>`;
        const errorMessage = document.getElementById('join-wip-footer-error');
        errorMessage.textContent = state.error;
        errorMessage.classList.remove('jw-shake');
        if (state.error) {
            void errorMessage.offsetWidth;
            errorMessage.classList.add('jw-shake');
        }
        document.getElementById('join-wip-modal-back').textContent = state.step === 0 ? 'Batal' : 'Kembali';
        document.getElementById('join-wip-modal-next').textContent = state.step === 3 ? 'Simpan semua' : 'Lanjut';
    };
    const showSuccessAnimation = async (message) => {
        actualModal.innerHTML = `<div class="jw-modal jw-anim-modal" role="dialog" aria-modal="true" aria-labelledby="join-wip-success-title">
            <div class="flex flex-1 flex-col items-center justify-center gap-5 p-8 text-center">
                <div class="jw-success-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" class="h-14 w-14" xmlns="http://www.w3.org/2000/svg"><path d="M20 6 9 17l-5-5" stroke="#039855" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"></path></svg></div>
                <h2 id="join-wip-success-title" class="text-2xl font-semibold">Berhasil disimpan</h2>
                <p class="max-w-xl text-gray-500 dark:text-gray-400">${escapeHtml(message)}</p>
            </div>
        </div>`;
        await new Promise((resolve) => window.setTimeout(resolve, 700));
    };
    const submitProduction = async () => {
        const state = productionState;
        if (!state) return;
        if (state.late) {
            const changed = state.rolls.filter((roll) =>
                Object.values(roll.defects || {}).some((meter) => Number(meter) > 0),
            );
            if (!changed.length) {
                state.error = 'Belum ada defect susulan yang diisi.';
                renderLateModal();
                return;
            }
            const payload = {
                rolls: changed.map((roll) => ({
                    entry_roll_id: roll.entry_roll_id,
                    defects: Object.entries(roll.defects)
                        .filter(([, meter]) => Number(meter) > 0)
                        .map(([type, meter]) => ({ type, meter: Number(meter) })),
                })),
            };
            try {
                const result = await request(rowUrl(config.lateDefectUrl, changed[0].entry_id), 'POST', payload);
                applyProgress(state.row.entry_row_id, result.progress);
                await showSuccessAnimation(result.message);
                closeModal(actualModal);
                await showNotice(result.message, 'success');
            } catch (error) {
                state.error = error.message;
                renderLateModal();
            }
            return;
        }
        const selected = state.wipType === 'substitute' ? null : state.selectedCandidate;
        const body = {
            sch_join_wip_id: state.row.entry_row_id,
            wip_type: state.wipType,
            warehouse_wip_id: selected?.id ?? null,
            wip_actual_code: state.wipType === 'substitute' ? state.substituteCode : selected?.wip_code,
            lot_production: state.lot || null,
            note: state.note || null,
            rolls: state.rolls.map((roll) => ({
                ok: Number(roll.ok || 0),
                dofu: Number(roll.dofu || 0),
                defects: Object.entries(roll.defects || {})
                    .filter(([, meter]) => Number(meter) > 0)
                    .map(([type, meter]) => ({ type, meter: Number(meter) })),
            })),
        };
        try {
            let result = await request(config.entryUrl, 'POST', body);
            if (result.confirmation_required === 'auto_stock_adjustment') {
                if (!window.Swal?.fire) throw new Error('Konfirmasi stok tidak tersedia.');
                const confirmation = await window.Swal.fire({
                    icon: 'warning',
                    title: 'Stok warehouse kurang',
                    text: result.message,
                    showCancelButton: true,
                    confirmButtonText: 'Lanjutkan',
                    cancelButtonText: 'Batal',
                });
                if (!confirmation.isConfirmed) return;
                result = await request(config.entryUrl, 'POST', { ...body, auto_stock_confirmed: true });
            }
            applyProgress(body.sch_join_wip_id, result.progress);
            await showSuccessAnimation(result.message);
            closeModal(actualModal);
            await showNotice(result.message, 'success');
        } catch (error) {
            state.error = error.message;
            renderProductionModal();
        }
    };
    actualModal.addEventListener('click', (event) => {
        if (!(event.target instanceof Element) || !productionState) return;
        if (productionState.late) {
            if (event.target.closest('[data-close-production-modal]') || (event.target.closest('#join-wip-late-back') && productionState.step === 0)) {
                closeModal(actualModal);
                return;
            }
            const lateStep = event.target.closest('[data-late-step]');
            if (lateStep) {
                const target = Number(lateStep.dataset.lateStep);
                if (target > productionState.step) {
                    const changed = productionState.rolls.filter((roll) =>
                        Object.values(roll.defects || {}).some((meter) => Number(meter) > 0),
                    );
                    if (!changed.length) {
                        productionState.error = 'Belum ada defect susulan yang diisi.';
                        renderLateModal();
                        return;
                    }
                }
                productionState.direction = target >= productionState.step ? 'next' : 'prev';
                productionState.animateStep = target !== productionState.step;
                productionState.step = target;
                productionState.error = '';
                renderLateModal();
                return;
            }
            const lateRoll = event.target.closest('[data-late-roll]');
            if (lateRoll) {
                productionState.selectedRollId = Number(lateRoll.dataset.lateRoll);
                renderLateModal();
                return;
            }
            const lateMinus = event.target.closest('[data-late-minus]');
            const latePlus = event.target.closest('[data-late-plus]');
            if (lateMinus || latePlus) {
                const name = (lateMinus || latePlus).dataset.lateMinus || latePlus.dataset.latePlus;
                const roll = productionState.rolls.find((item) => item.entry_roll_id === productionState.selectedRollId);
                roll.defects[name] = Math.max(0, Number(roll.defects[name] || 0) + (latePlus ? 1 : -1));
                renderLateModal();
                return;
            }
            if (event.target.closest('#join-wip-late-add-other')) {
                const input = actualModal.querySelector('#join-wip-late-other');
                const name = input?.value.trim();
                if (!name) {
                    productionState.error = 'Nama jenis defect wajib diisi.';
                    renderLateModal();
                    return;
                }
                const names = ['Curl', 'Deform', 'Dirty', 'Miss process', 'No bonding', 'Orange skin', 'Foam bantat', 'Wrinkle/fishbone', 'Pin hole', 'Galer', 'Not center', 'Dimensi', ...(productionState.extraDefects || [])];
                if (names.some((item) => item.toLowerCase() === name.toLowerCase())) {
                    productionState.error = 'Jenis defect tidak boleh duplikat.';
                    renderLateModal();
                    return;
                }
                productionState.extraDefects.push(name);
                productionState.error = '';
                renderLateModal();
                return;
            }
            if (event.target.closest('#join-wip-late-back') && productionState.step > 0) {
                productionState.direction = 'prev';
                productionState.animateStep = true;
                productionState.step--;
                productionState.error = '';
                renderLateModal();
                return;
            }
            if (event.target.closest('#join-wip-late-next')) {
                if (productionState.step === 1) {
                    submitProduction();
                    return;
                }
                const changed = productionState.rolls.filter((roll) =>
                    Object.values(roll.defects || {}).some((meter) => Number(meter) > 0),
                );
                if (!changed.length) {
                    productionState.error = 'Belum ada defect susulan yang diisi.';
                } else {
                    const excessive = changed.find((roll) => {
                        const ng = Object.values(roll.defects).reduce((sum, meter) => sum + Number(meter), 0);
                        return ng > roll.ok;
                    });
                    if (excessive) {
                        productionState.error = `NG tambahan pada ${excessive.name} melebihi OK yang tersisa.`;
                    } else {
                        productionState.direction = 'next';
                        productionState.animateStep = true;
                        productionState.step = 1;
                        productionState.error = '';
                    }
                }
                renderLateModal();
            }
            return;
        }
        if (event.target.closest('[data-close-production-modal]') || event.target.closest('#join-wip-modal-back') && productionState.step === 0) {
            closeModal(actualModal);
            return;
        }
        const stepButton = event.target.closest('[data-production-step]');
        if (stepButton) {
            const target = Number(stepButton.dataset.productionStep);
            const previousStep = productionState.step;
            if (target > productionState.step) {
                for (let step = 0; step < target; step++) {
                    const error = validateProductionStep(step);
                    if (error) {
                        productionState.direction = 'prev';
                        productionState.animateStep = productionState.step !== step;
                        productionState.step = step;
                        productionState.error = error;
                        renderProductionModal();
                        return;
                    }
                }
            }
            productionState.direction = target >= previousStep ? 'next' : 'prev';
            productionState.animateStep = target !== previousStep;
            productionState.step = target;
            productionState.error = '';
            renderProductionModal();
            return;
        }
        const candidateInput = event.target.closest('input[name="production-wip"]');
        if (candidateInput) {
            if (candidateInput.value === 'substitute') {
                productionState.wipType = 'substitute';
                productionState.selectedCandidate = null;
            } else {
                productionState.wipType = 'plan';
                productionState.selectedCandidate = productionState.candidates[Number(candidateInput.value)];
            }
            productionState.error = '';
            renderProductionModal();
            return;
        }
        const rollButton = event.target.closest('[data-production-roll]');
        if (rollButton) {
            productionState.selectedRoll = Number(rollButton.dataset.productionRoll);
            renderProductionModal();
            return;
        }
        if (event.target.closest('#join-wip-add-roll')) {
            productionState.rolls.push({ ok: 0, dofu: 0, defects: {} });
            productionState.selectedRoll = productionState.rolls.length - 1;
            renderProductionModal();
            return;
        }
        if (event.target.closest('#join-wip-remove-roll') && productionState.rolls.length > 1) {
            productionState.rolls.splice(productionState.selectedRoll, 1);
            productionState.selectedRoll = Math.max(0, productionState.selectedRoll - 1);
            renderProductionModal();
            return;
        }
        if (event.target.closest('#join-wip-add-other-defect')) {
            const input = actualModal.querySelector('#join-wip-other-defect');
            const name = input?.value.trim();
            if (!name) {
                productionState.error = 'Nama jenis defect wajib diisi.';
                renderProductionModal();
                return;
            }
            if (productionDefectNames().some((item) => item.toLowerCase() === name.toLowerCase())) {
                productionState.error = 'Jenis defect tidak boleh duplikat.';
                renderProductionModal();
                return;
            }
            productionState.extraDefects.push(name);
            productionState.error = '';
            renderProductionModal();
            return;
        }
        const minus = event.target.closest('[data-defect-minus]');
        const plus = event.target.closest('[data-defect-plus]');
        if (minus || plus) {
            const name = (minus || plus).dataset.defectMinus || (plus).dataset.defectPlus;
            const roll = productionState.rolls[productionState.selectedRoll];
            roll.defects[name] = Math.max(0, Number(roll.defects[name] || 0) + (plus ? 1 : -1));
            renderProductionModal();
            return;
        }
        const dofuMinus = event.target.closest('[data-dofu-minus]');
        const dofuPlus = event.target.closest('[data-dofu-plus]');
        if (dofuMinus || dofuPlus) {
            const index = Number((dofuMinus || dofuPlus).dataset.dofuMinus ?? (dofuPlus).dataset.dofuPlus);
            const roll = productionState.rolls[index];
            roll.dofu = Math.max(0, Number(roll.dofu || 0) + (dofuPlus ? 1 : -1));
            renderProductionModal();
            return;
        }
        const quick = event.target.closest('[data-dofu-quick]');
        if (quick) {
            const [index, meter] = quick.dataset.dofuQuick.split(':').map(Number);
            productionState.rolls[index].dofu = meter;
            renderProductionModal();
            return;
        }
        if (event.target.closest('#join-wip-modal-back') && productionState.step > 0) {
            productionState.direction = 'prev';
            productionState.animateStep = true;
            productionState.step--;
            productionState.error = '';
            renderProductionModal();
            return;
        }
        if (event.target.closest('#join-wip-modal-next')) {
            if (productionState.step === 3) {
                submitProduction();
                return;
            }
            const error = validateProductionStep(productionState.step);
            if (error) {
                productionState.error = error;
                renderProductionModal();
                return;
            }
            productionState.direction = 'next';
            productionState.animateStep = true;
            productionState.step++;
            productionState.error = '';
            renderProductionModal();
        }
    });
    actualModal.addEventListener('change', (event) => {
        if (!(event.target instanceof Element) || !productionState) return;
        if (event.target.matches('[data-late-meter]')) {
            const name = event.target.dataset.lateMeter;
            const roll = productionState.rolls.find((item) => item.entry_roll_id === productionState.selectedRollId);
            if (roll) roll.defects[name] = Math.max(0, Math.floor(Number(event.target.value) || 0));
        }
        if (event.target.id === 'join-wip-production-lot') productionState.lot = event.target.value;
        if (event.target.id === 'join-wip-substitute-code') productionState.substituteCode = event.target.value;
        if (event.target.id === 'join-wip-production-note') productionState.note = event.target.value;
        if (event.target.matches('[data-production-ok]')) productionState.rolls[productionState.selectedRoll].ok = Math.max(0, Math.floor(Number(event.target.value) || 0));
        if (event.target.matches('[data-dofu-input]')) {
            const index = Number(event.target.dataset.dofuInput);
            productionState.rolls[index].dofu = Math.max(0, Math.floor(Number(event.target.value) || 0));
        }
        if (event.target.matches('[data-defect-meter]')) {
            const name = event.target.dataset.defectMeter;
            productionState.rolls[productionState.selectedRoll].defects[name] = Math.max(0, Math.floor(Number(event.target.value) || 0));
        }
    });
    actualModal.addEventListener('input', (event) => {
        if (!(event.target instanceof Element) || !productionState) return;
        if (event.target.id === 'join-wip-production-lot') productionState.lot = event.target.value;
        if (event.target.id === 'join-wip-substitute-code') productionState.substituteCode = event.target.value;
        if (event.target.id === 'join-wip-production-note') productionState.note = event.target.value;
    });
    const renderLateModal = () => {
        const state = productionState;
        if (!state?.late) return;
        const names = [
            'Curl', 'Deform', 'Dirty', 'Miss process', 'No bonding', 'Orange skin',
            'Foam bantat', 'Wrinkle/fishbone', 'Pin hole', 'Galer', 'Not center', 'Dimensi',
            ...(state.extraDefects || []),
        ];
        const selected = state.rolls.find((roll) => roll.entry_roll_id === state.selectedRollId) || state.rolls[0];
        const changed = state.rolls.filter((roll) =>
            Object.values(roll.defects || {}).some((meter) => Number(meter) > 0),
        );
        const addedNg = changed.reduce((total, roll) =>
            total + Object.values(roll.defects || {}).reduce((sum, meter) => sum + Number(meter || 0), 0),
        0);
        document.getElementById('join-wip-late-stepper').innerHTML = `
            <div class="jw-step">
                <button type="button" data-late-step="0" class="jw-step-btn" aria-current="${state.step === 0 ? 'step' : 'false'}"><span class="jw-dot ${state.step === 0 ? 'is-active' : 'is-done'}">${state.step === 0 ? '1' : '✓'}</span><span class="jw-label">Defect susulan</span></button>
                <span class="jw-line"><span class="${state.step === 1 ? 'is-done' : ''}"></span></span>
            </div>
            <div class="jw-step">
                <button type="button" data-late-step="1" class="jw-step-btn" aria-current="${state.step === 1 ? 'step' : 'false'}"><span class="jw-dot ${state.step === 1 ? 'is-active' : ''}">2</span><span class="jw-label">Periksa & simpan</span></button>
            </div>`;
        let body = '';
        if (state.step === 0) {
            body = `<div class="jw-stack">
                <div class="jw-rolls">${state.rolls.map((roll) => {
                    const add = Object.values(roll.defects || {}).reduce((sum, meter) => sum + Number(meter || 0), 0);
                    return `<button type="button" data-late-roll="${roll.entry_roll_id}" class="jw-card jw-roll ${roll.entry_roll_id === state.selectedRollId ? 'is-active border-brand-500 bg-brand-50/60' : 'border-gray-200 dark:border-gray-700'}"><b>${escapeHtml(roll.name)}</b><div class="mt-1 text-sm text-success-700">OK tersisa ${Math.max(0, roll.ok - add)} m</div><div class="text-sm text-error-600">Tambah NG ${add} m</div></button>`;
                }).join('')}</div>
                ${selected ? `<div class="jw-defects">${names.map((name) => {
                    const meter = Number(selected.defects[name] || 0);
                    return `<div class="jw-defect ${meter > 0 ? 'is-filled border-error-300 bg-error-50' : 'border-gray-200 dark:border-gray-700'}"><p class="mb-2 text-sm font-semibold">${escapeHtml(name)}</p><div class="flex items-center gap-1"><button type="button" data-late-minus="${escapeHtml(name)}" class="jw-square">−</button><input data-late-meter="${escapeHtml(name)}" type="number" min="0" step="1" value="${meter}" class="h-11 min-w-0 flex-1 rounded-lg border text-center"><button type="button" data-late-plus="${escapeHtml(name)}" class="jw-square">+</button></div></div>`;
                }).join('')}</div>` : ''}
                <div class="flex flex-wrap items-center gap-2"><input id="join-wip-late-other" type="text" maxlength="100" placeholder="Nama defect lain" class="h-11 rounded-lg border border-gray-300 px-3"><button type="button" id="join-wip-late-add-other" class="h-11 rounded-lg border border-brand-200 px-4 font-semibold text-brand-600">+ Tambah</button></div>
            </div>`;
        } else {
            body = `<div class="jw-stack"><div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                <div class="rounded-2xl border border-gray-200 p-4"><p class="text-xs">Pemakaian roll</p><p class="mt-1 text-2xl font-bold">${changed.reduce((sum, roll) => sum + roll.ok + roll.dofu + Object.values(roll.defects).reduce((ng, meter) => ng + Number(meter), 0), 0)} m</p></div>
                <div class="rounded-2xl border border-success-200 bg-success-50 p-4"><p class="text-xs text-success-700">OK</p><p class="mt-1 text-2xl font-bold text-success-700">${changed.reduce((sum, roll) => sum + Math.max(0, roll.ok - Object.values(roll.defects).reduce((ng, meter) => ng + Number(meter), 0)), 0)} m</p></div>
                <div class="rounded-2xl border border-error-200 bg-error-50 p-4"><p class="text-xs text-error-700">NG tambahan</p><p class="mt-1 text-2xl font-bold text-error-700">${addedNg} m</p></div>
                <div class="rounded-2xl border border-warning-200 bg-warning-50 p-4"><p class="text-xs text-warning-700">Dofu</p><p class="mt-1 text-2xl font-bold text-warning-700">${changed.reduce((sum, roll) => sum + roll.dofu, 0)} m</p></div>
            </div><div class="rounded-2xl border border-gray-200 p-4">${changed.map((roll) => {
                const ng = Object.entries(roll.defects).filter(([, meter]) => Number(meter) > 0).map(([name, meter]) => `${escapeHtml(name)} ${meter} m`).join(', ');
                return `<div class="flex justify-between border-b py-2 last:border-0"><b>${escapeHtml(roll.name)}</b><span>${ng}</span></div>`;
            }).join('')}</div></div>`;
        }
        const lateBody = document.getElementById('join-wip-late-body');
        lateBody.innerHTML = `<div class="jw-step-content ${state.animateStep ? `jw-anim-${state.direction}` : ''}">${body}</div>`;
        state.animateStep = false;
        document.getElementById('join-wip-late-totals').innerHTML = `NG susulan <b class="text-error-600">${addedNg} m</b>`;
        const lateError = document.getElementById('join-wip-late-error');
        lateError.textContent = state.error;
        lateError.classList.remove('jw-shake');
        if (state.error) {
            void lateError.offsetWidth;
            lateError.classList.add('jw-shake');
        }
        document.getElementById('join-wip-late-back').textContent = state.step === 0 ? 'Batal' : 'Kembali';
        document.getElementById('join-wip-late-next').textContent = state.step === 1 ? 'Simpan semua' : 'Lanjut';
    };

    const openActual = async (row) => {
        try {
            const result = await request(rowUrl(config.rollsUrl, row.entry_row_id));
            const planRoll = result.rolls.find((item) => item.reason === 'plan') || result.rolls[0];
            actualModal.innerHTML = `<div class="jw-modal jw-anim-modal" role="dialog" aria-modal="true" aria-labelledby="join-wip-actual-title">
                <header class="jw-head"><div><h2 id="join-wip-actual-title" class="text-xl font-semibold text-gray-800 dark:text-white/90">Input Produksi · <span id="join-wip-plan-code"></span></h2><p id="join-wip-actual-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p></div><button type="button" data-close-production-modal class="jw-close" aria-label="Tutup">×</button></header>
                <div id="join-wip-stepper" class="jw-steps"></div>
                <form id="join-wip-actual-form" class="flex min-h-0 flex-1 flex-col"><input id="join-wip-actual-row-id" type="hidden" value="${row.entry_row_id}">
                    <div id="join-wip-step-body" class="jw-body"></div>
                    <footer class="jw-foot"><div id="join-wip-footer-totals" class="mr-auto text-sm text-gray-600"></div><div id="join-wip-footer-error" class="jw-error basis-full text-right text-sm sm:basis-auto" role="alert"></div><div class="jw-footer-actions"><button id="join-wip-modal-back" type="button" class="jw-btn">Batal</button><button id="join-wip-modal-next" type="button" class="jw-btn jw-btn-primary">Lanjut</button></div></footer>
                </form></div>`;
            productionState = {
                row,
                late: false,
                step: 0,
                direction: 'next',
                animateStep: false,
                candidates: result.rolls,
                wipType: 'plan',
                selectedCandidate: planRoll || null,
                lot: '',
                note: '',
                rolls: [{ ok: 0, dofu: 0, defects: {} }],
                selectedRoll: 0,
                extraDefects: [],
                error: '',
            };
            renderProductionModal();
            showModal(actualModal);
        } catch (error) {
            await alertUser('error', 'Tidak dapat memuat stok WIP', error.message);
        }
    };
    const openDefects = async (row) => {
        activeDefectRow = row;
        try {
            const result = await request(rowUrl(config.historyUrl, row.entry_row_id));
            const entries = result.entries.filter((entry) => !entry.canceled_at && entry.entry_rolls?.length);
            if (!entries.length) {
                await alertUser('warning', 'Actual belum tersedia', 'Input produksi terlebih dahulu.');
                return;
            }
            actualModal.innerHTML = `<div class="jw-modal jw-anim-modal" role="dialog" aria-modal="true" aria-labelledby="join-wip-late-title">
                <header class="jw-head"><div><h2 id="join-wip-late-title" class="text-xl font-semibold text-gray-800 dark:text-white/90">Defect susulan · ${escapeHtml(row.wip_plan_code || row.wip_code)}</h2><p class="mt-1 text-sm text-gray-500 dark:text-gray-400">OK tersimpan dikurangi NG susulan.</p></div><button type="button" data-close-production-modal class="jw-close" aria-label="Tutup">×</button></header>
                <div id="join-wip-late-stepper" class="jw-steps"></div>
                <div id="join-wip-late-body" class="jw-body"></div>
                <footer class="jw-foot"><div id="join-wip-late-totals" class="mr-auto text-sm text-gray-600"></div><div id="join-wip-late-error" class="jw-error basis-full text-right text-sm sm:basis-auto" role="alert"></div><button id="join-wip-late-back" type="button" class="jw-btn">Batal</button><button id="join-wip-late-next" type="button" class="jw-btn jw-btn-primary">Lanjut</button></footer>
            </div>`;
            productionState = {
                row,
                late: true,
                step: 0,
                direction: 'next',
                animateStep: false,
                entries,
                selectedEntryId: entries[0].id,
                selectedRollId: entries[0].entry_rolls[0].id,
                rolls: entries.map((entry) => entry.entry_rolls.map((roll) => ({
                    entry_id: entry.id,
                    entry_roll_id: roll.id,
                    name: `Roll ${roll.roll_no}`,
                    ok: Number(roll.ok_meter),
                    dofu: Number(roll.dofu_meter),
                    defects: {},
                }))).flat(),
                extraDefects: [],
                error: '',
            };
            renderLateModal();
            showModal(actualModal);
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
                const reasonBadge = entry.is_substitute
                    ? `<span class="ml-2 inline-flex whitespace-nowrap rounded-full bg-warning-50 px-2.5 py-1 text-xs font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">Pengganti · ${escapeHtml(entry.reason_label || 'WIP pengganti')}</span>`
                    : '';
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
                    ['WIP Plan', snapshot.wip_code || entry.plan_wip_code],
                    ['WIP Actual', entry.wip_code],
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
                    <td class="h-14 whitespace-nowrap px-3 text-right align-middle tabular-nums font-medium text-gray-800 dark:text-white/90">${escapeHtml(formatMeter(actual))}${reasonBadge}</td>
                    <td class="h-14 whitespace-nowrap px-3 text-right align-middle">${defectBadge}</td>
                    <td class="h-14 whitespace-nowrap px-3 text-right align-middle tabular-nums font-medium text-success-700 dark:text-success-400">${escapeHtml(formatMeter(entry.good_meter))}</td>
                    <td class="h-14 whitespace-nowrap px-3 text-right align-middle tabular-nums font-medium text-warning-700 dark:text-warning-400">${escapeHtml(formatMeter(entry.dofu_meter))}</td>
                    <td class="h-14 max-w-[12rem] whitespace-nowrap px-3 align-middle text-xs text-gray-700 dark:text-gray-300" title="${escapeHtml(rollTitle)}">${rollSummary}</td>
                    <td class="h-14 max-w-[8rem] overflow-hidden text-ellipsis whitespace-nowrap px-3 align-middle text-xs text-gray-600 dark:text-gray-400" title="${escapeHtml(entry.user)}">${escapeHtml(entry.user)}</td>
                    <td class="sticky right-0 z-10 h-14 whitespace-nowrap px-3 text-center align-middle ${stickyBackground}"><div class="join-table-actions">${cancelButton}</div></td>
                </tr>
                <tr id="${detailId}" data-history-detail-row class="hidden">
                    <td colspan="9" class="border-b border-gray-200 bg-gray-50/80 p-3 dark:border-gray-800 dark:bg-gray-800/40 sm:p-4">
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
                    <colgroup><col style="width: 5%"><col style="width: 13%"><col style="width: 10%"><col style="width: 13%"><col style="width: 10%"><col style="width: 9%"><col style="width: 18%"><col style="width: 12%"><col style="width: 10%"></colgroup>
                    <thead><tr>
                        <th class="${headerCell} rounded-tl-xl px-2 text-center" aria-label="Rincian"></th>
                        <th class="${headerCell}">Waktu</th>
                        <th class="${headerCell} text-right">Pemakaian</th>
                        <th class="${headerCell} text-right">NG</th>
                        <th class="${headerCell} text-right">OK</th>
                        <th class="${headerCell} text-right">Dofu</th>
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
    const queryScheduleCode = new URLSearchParams(window.location.search).get('schedule_code')?.trim();
    const savedScheduleCode = window.localStorage.getItem(savedScheduleKey);
    if (queryScheduleCode) {
        scanInput.value = queryScheduleCode;
        loadSchedule(queryScheduleCode);
    } else if (savedScheduleCode) {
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
