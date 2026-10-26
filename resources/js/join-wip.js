import DataTable from 'datatables.net';
import '../css/data-tables.css';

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
    let defectHistory = [];
    let notificationAudioContext = null;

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
    const flashScanInput = (kind) => {
        scanInput.classList.remove('join-wip-scan-success', 'join-wip-scan-error');
        void scanInput.offsetWidth;
        scanInput.classList.add(kind === 'success' ? 'join-wip-scan-success' : 'join-wip-scan-error');
        window.setTimeout(() => scanInput.classList.remove('join-wip-scan-success', 'join-wip-scan-error'), 1500);
    };
    const playNotificationSound = (kind) => {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) {
            return;
        }
        try {
            notificationAudioContext ??= new AudioContextClass();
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
            buttons.push(`<button type="button" data-join-wip-action="actual" data-row-id="${row.entry_row_id}" class="rounded-lg border border-brand-200 px-2.5 py-1.5 text-xs font-medium text-brand-600 hover:bg-brand-50 dark:border-brand-500/30 dark:text-brand-400 dark:hover:bg-brand-500/10">Input Actual</button>`);
        }
        if (permissions.defect) {
            buttons.push(`<button type="button" data-join-wip-action="defect" data-row-id="${row.entry_row_id}" class="rounded-lg border border-warning-200 px-2.5 py-1.5 text-xs font-medium text-warning-700 hover:bg-warning-50 dark:border-warning-500/30 dark:text-warning-400 dark:hover:bg-warning-500/10">Input Defect</button>`);
        }
        buttons.push(`<button type="button" data-join-wip-action="history" data-row-id="${row.entry_row_id}" class="rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Riwayat</button>`);

        return `<div class="sticky right-0 z-10 flex min-w-[16rem] gap-1 bg-white px-3 py-2 dark:bg-gray-900">${buttons.join('')}</div>`;
    };
    const rowStatus = (row) => {
        if (Number(row.meter) > 0 && Number(row.actual_meter) >= Number(row.meter)) {
            return '<span class="rounded-full bg-success-50 px-2.5 py-1 text-xs font-medium text-success-700 dark:bg-success-500/10 dark:text-success-400">Selesai</span>';
        }
        if (Number(row.actual_meter) > 0) {
            return `<span class="rounded-full bg-warning-50 px-2.5 py-1 text-xs font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">Berjalan · ${escapeHtml(formatMeter(row.actual_meter))}</span>`;
        }

        return '<span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-300">Belum jalan</span>';
    };
    const rowData = (row, index) => ({
        number: index + 1,
        wip_code: `<span class="font-medium text-gray-800 dark:text-white/90">${escapeHtml(row.wip_code)}</span>${Number(row.source_count) > 1 ? `<span class="block text-xs text-gray-500 dark:text-gray-400">${row.source_count} baris produksi</span>` : ''}${row.specification_conflict ? '<span class="block text-xs text-warning-600 dark:text-warning-400">Spesifikasi sumber berbeda</span>' : ''}`,
        foam_code: escapeHtml(row.foam_code),
        type_foam: escapeHtml(row.type_foam),
        width: escapeHtml(row.width),
        thickness: escapeHtml(row.thickness),
        scrim: escapeHtml(row.scrim),
        scrim_code: escapeHtml(row.scrim_code),
        scrim_width: escapeHtml(row.scrim_width),
        wip_ft: escapeHtml(row.wip_ft),
        roll: escapeHtml(row.roll),
        meter: escapeHtml(formatMeter(row.meter)),
        actual: escapeHtml(formatMeter(row.actual_meter)),
        defect: escapeHtml(formatMeter(row.defect_meter)),
        good: escapeHtml(formatMeter(row.good_meter)),
        status: rowStatus(row),
        stock: escapeHtml(row.stock?.status || 'Belum ada stok'),
        actions: actionButtons(row),
    });
    const initializeTable = (items) => {
        const rows = items.map(rowData);
        if (dataTable) {
            dataTable.clear().rows.add(rows).draw();
            return;
        }

        dataTable = new DataTable(table, {
            data: rows,
            columns: [
                { data: 'number' },
                { data: 'wip_code' },
                { data: 'foam_code' },
                { data: 'type_foam' },
                { data: 'width' },
                { data: 'thickness' },
                { data: 'scrim' },
                { data: 'scrim_code' },
                { data: 'scrim_width' },
                { data: 'wip_ft' },
                { data: 'roll' },
                { data: 'meter' },
                { data: 'actual' },
                { data: 'defect' },
                { data: 'good' },
                { data: 'status' },
                { data: 'stock' },
                { data: 'actions' },
            ],
            autoWidth: false,
            order: [],
            pageLength: 10,
            scrollX: true,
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
                        cell.classList.add('sticky', 'right-0', 'z-10', 'bg-white', 'dark:bg-gray-900');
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
        });
    };
    const loadSchedule = async (code, notify = true) => {
        submitButton.disabled = true;
        try {
            const result = await request(config.scheduleUrl, 'POST', { schedule_code: code });
            schedule = result;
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
        } finally {
            submitButton.disabled = false;
            scanInput.focus();
        }
    };
    const reloadSchedule = () => schedule && loadSchedule(schedule.schedule.code, false);
    const findRow = (id) => schedule?.items.find((row) => String(row.entry_row_id) === String(id));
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
            return `<label class="grid grid-cols-[minmax(0,1fr)_8rem] items-center gap-3 rounded-lg border border-gray-200 px-3 py-2 dark:border-gray-800"><span class="text-sm text-gray-700 dark:text-gray-300">${escapeHtml(type.name)}</span><input data-defect-meter data-defect-type-id="${type.id}" type="number" min="0.01" step="0.01" value="${escapeHtml(current?.meter ?? '')}" placeholder="meter" class="h-9 w-full rounded-lg border border-gray-300 bg-white px-2 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"></label>`;
        }).join('');

        for (const defect of (entry?.defects || []).filter((item) => !item.defect_type_id)) {
            appendOtherDefect(defect);
        }
        updateDefectPreview();
    };
    const appendOtherDefect = (defect = {}) => {
        const row = document.createElement('div');
        row.className = 'grid grid-cols-[minmax(0,1fr)_8rem_auto] items-center gap-2 rounded-lg border border-gray-200 p-2 dark:border-gray-800';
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
        document.getElementById('join-wip-history-subtitle').textContent = `${row.wip_code} · ${schedule.schedule.date} · ${schedule.schedule.shift}`;
        historyContent.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-400">Memuat riwayat...</p>';
        showModal(historyModal);
        try {
            const result = await request(rowUrl(config.historyUrl, row.entry_row_id));
            if (result.entries.length === 0) {
                historyContent.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-400">Belum ada actual yang dicatat.</p>';
                return;
            }
            historyContent.innerHTML = `<div class="overflow-x-auto"><table class="w-full min-w-[850px] text-left text-sm"><thead><tr class="border-b border-gray-200 text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400"><th class="px-3 py-2">Waktu</th><th class="px-3 py-2">Actual</th><th class="px-3 py-2">Defect</th><th class="px-3 py-2">Bagus</th><th class="px-3 py-2">Roll yang dipakai</th><th class="px-3 py-2">User</th><th class="px-3 py-2">Rincian / Aksi</th></tr></thead><tbody>${[...result.entries].reverse().map((entry) => {
                const rolls = entry.rolls.map((roll) => `${escapeHtml(roll.label)} · ${escapeHtml(formatMeter(roll.meter))}`).join('<br>') || '-';
                const defectDetails = entry.defects.map((defect) => `${escapeHtml(defect.name)}: ${escapeHtml(formatMeter(defect.meter))}`).join('<br>') || 'Belum ada defect';
                const canceled = entry.canceled_at ? `<span class="text-gray-500">Dibatalkan ${escapeHtml(entry.canceled_at)}${entry.canceled_by ? ` oleh ${escapeHtml(entry.canceled_by)}` : ''}</span>` : permissions.delete ? `<button type="button" data-cancel-entry="${entry.id}" class="rounded-lg border border-error-200 px-3 py-1.5 text-xs font-medium text-error-600 hover:bg-error-50 dark:border-error-500/30 dark:text-error-400 dark:hover:bg-error-500/10">Batalkan</button>` : '<span class="text-gray-400">-</span>';
                return `<tr class="border-b border-gray-100 align-top dark:border-gray-800"><td class="px-3 py-3">${escapeHtml(entry.created_at)}</td><td class="px-3 py-3">${escapeHtml(formatMeter(entry.actual_meter))}</td><td class="px-3 py-3">${escapeHtml(formatMeter(entry.defect_meter))}</td><td class="px-3 py-3">${escapeHtml(formatMeter(entry.good_meter))}</td><td class="px-3 py-3">${rolls}</td><td class="px-3 py-3">${escapeHtml(entry.user)}</td><td class="px-3 py-3"><details><summary class="cursor-pointer text-brand-600 dark:text-brand-400">Rincian</summary><div class="mt-2">${defectDetails}</div><div class="mt-3">${canceled}</div></details></td></tr>`;
            }).join('')}</tbody></table></div>`;
        } catch (error) {
            historyContent.innerHTML = `<p class="text-sm text-error-600">${escapeHtml(error.message)}</p>`;
        }
    };

    scanForm.addEventListener('submit', (event) => {
        event.preventDefault();
        loadSchedule(scanInput.value.trim());
    });
    document.getElementById('join-wip-change-schedule').addEventListener('click', () => {
        if (dataTable) {
            dataTable.clear().draw();
        }
        schedule = null;
        content.classList.add('hidden');
        scanSection.classList.remove('hidden');
        scanInput.value = '';
        notice.classList.add('hidden');
        scanInput.focus();
    });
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
            note: formData.get('note') || null,
        };
        try {
            const result = await request(config.entryUrl, 'POST', body);
            closeModal(actualModal);
            await showNotice(result.message, 'success');
            await reloadSchedule();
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
            closeModal(defectModal);
            await showNotice(
                result.warning ? `${result.message} Perhatian: defect lebih dari 10% actual.` : result.message,
                result.warning ? 'warning' : 'success',
            );
            await reloadSchedule();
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
            await showNotice(result.message, 'success');
            closeModal(historyModal);
            await reloadSchedule();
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
