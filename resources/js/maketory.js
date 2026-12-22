import DataTable from 'datatables.net';
import 'lineicons/dist/lineicons.css';
import '../css/data-tables.css';

const formatNumber = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
const formatPercent = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 });
const formatDate = new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
});
const numberAnimations = new WeakMap();

function formatProductionDate(date) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(date ?? ''));
    if (!match) {
        return String(date ?? '');
    }

    return formatDate.format(new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3])));
}

function showToast(message, type) {
    const normalizedType = ['success', 'error', 'warning', 'info'].includes(type) ? type : 'info';
    if (window.Swal?.fire) {
        window.Swal.fire({
            toast: true,
            position: 'top-end',
            icon: normalizedType,
            title: String(message ?? ''),
            showConfirmButton: false,
            timer: normalizedType === 'error' ? 5000 : 3500,
            timerProgressBar: true,
            width: 'min(28rem, calc(100vw - 2rem))',
        });
        return;
    }

    window.AppAlerts?.toast?.(message, normalizedType);
}

function scanErrorMessage(payload) {
    return Object.values(payload?.errors ?? {}).flat().find(Boolean)
        || payload?.message
        || 'Scan gagal diproses.';
}

function setCount(element, value, formatter = formatNumber, animate = false, suffix = '') {
    const previous = Number(element.dataset.value || 0);
    const currentAnimation = numberAnimations.get(element);
    if (currentAnimation) {
        cancelAnimationFrame(currentAnimation);
        numberAnimations.delete(element);
    }

    element.dataset.value = String(value);
    const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    if (!animate || value <= previous || reduceMotion) {
        element.textContent = `${formatter.format(value)}${suffix}`;
        return;
    }

    const start = performance.now();
    const duration = 400;
    const tick = (now) => {
        const progress = Math.min((now - start) / duration, 1);
        const easedProgress = 1 - ((1 - progress) ** 3);
        element.textContent = `${formatter.format(previous + ((value - previous) * easedProgress))}${suffix}`;
        if (progress < 1) {
            numberAnimations.set(element, requestAnimationFrame(tick));
        } else {
            element.textContent = `${formatter.format(value)}${suffix}`;
            numberAnimations.delete(element);
        }
    };

    numberAnimations.set(element, requestAnimationFrame(tick));
}

function updateStats(stats, animate = false) {
    const schedule = document.querySelector('#maketory-schedule');
    const actual = document.querySelector('#maketory-actual');
    const achievement = document.querySelector('#maketory-achievement');
    const recordsCard = document.querySelector('#maketory-records-card');
    const progressTrack = document.querySelector('#maketory-progress-track');
    const progressFill = document.querySelector('#maketory-progress-fill');
    const scheduleSubtitle = document.querySelector('#maketory-schedule-subtitle');
    const actualScanCount = document.querySelector('#maketory-actual-count');
    const remaining = document.querySelector('#maketory-remaining');
    const recordsSubtitle = document.querySelector('#maketory-record-subtitle');
    if (!schedule || !actual || !achievement || !recordsCard || !progressTrack || !progressFill) {
        return;
    }

    const sameDate = recordsCard.dataset.productionDate === stats.production_date;
    const actualValue = Number(stats.actual);
    if (sameDate && actualValue < Number(actual.dataset.value || 0)) {
        return;
    }

    const scheduleValue = Number(stats.schedule);
    setCount(schedule, scheduleValue, formatNumber, animate);
    setCount(actual, actualValue, formatNumber, animate);
    if (scheduleSubtitle) {
        scheduleSubtitle.textContent = `Total rencana produksi · ${formatProductionDate(stats.production_date)}`;
    }
    if (actualScanCount) {
        actualScanCount.textContent = `${formatNumber.format(Number(stats.scan_count || 0))} scan tanggal ini`;
    }
    if (remaining) {
        const remainingValue = Math.max(scheduleValue - actualValue, 0);
        remaining.textContent = scheduleValue <= 0
            ? 'Belum ada schedule'
            : remainingValue > 0
                ? `Sisa ${formatNumber.format(remainingValue)} M`
                : 'Target tercapai';
    }
    if (recordsSubtitle) {
        recordsSubtitle.textContent = `Daftar scan finish good tanggal ${formatProductionDate(stats.production_date)}`;
    }

    const achievementValue = typeof stats.achievement === 'number' && Number.isFinite(stats.achievement)
        ? stats.achievement
        : null;
    const achievementColor = achievementValue === null
        ? ['text-gray-700', 'dark:text-gray-200']
        : achievementValue < 80
            ? ['text-error-600', 'dark:text-error-400']
            : achievementValue < 100
                ? ['text-warning-700', 'dark:text-warning-400']
                : ['text-success-600', 'dark:text-success-400'];
    const progressColor = achievementValue === null
        ? ['bg-gray-400', 'dark:bg-gray-500']
        : achievementValue < 80
            ? ['bg-error-500']
            : achievementValue < 100
                ? ['bg-warning-500']
                : ['bg-success-500'];

    achievement.classList.remove(
        'text-gray-700', 'dark:text-gray-200', 'text-error-600', 'dark:text-error-400',
        'text-warning-700', 'dark:text-warning-400', 'text-success-600', 'dark:text-success-400',
    );
    achievement.classList.add(...achievementColor);
    if (achievementValue === null) {
        achievement.dataset.value = '';
        achievement.textContent = '-';
    } else {
        setCount(achievement, achievementValue, formatPercent, animate, '%');
    }

    progressFill.className = `h-full rounded-full transition-[width] duration-500 ${progressColor.join(' ')}`;
    const progress = achievementValue === null ? 0 : Math.min(100, Math.max(0, achievementValue));
    progressFill.style.width = `${progress}%`;
    progressTrack.setAttribute('aria-valuenow', String(progress));
    recordsCard.dataset.productionDate = stats.production_date;
}

document.addEventListener('DOMContentLoaded', () => {
    const app = document.querySelector('#maketory-app');
    const form = document.querySelector('#maketory-scan-form');
    const input = document.querySelector('#maketory-barcode');
    const scanDate = document.querySelector('#maketory-scan-date');
    const recordsCard = document.querySelector('#maketory-records-card');
    const recordsScroll = document.querySelector('#maketory-records-scroll');
    const recordTable = document.querySelector('#maketory-record-table');
    const recordCount = document.querySelector('#maketory-record-count');
    const idFilter = document.querySelector('#maketory-id-filter');
    const idFilterLabel = document.querySelector('#maketory-id-filter-label');
    if (!app || !form || !input || !scanDate || !recordsCard || !recordsScroll || !recordTable || !idFilter) {
        return;
    }

    const datePicker = typeof window.flatpickr === 'function'
        ? window.flatpickr(scanDate, {
            allowInput: false,
            altInput: true,
            altInputClass: 'maketory-control h-12 w-full rounded-lg border border-gray-300 bg-white pl-12 pr-3 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-2 focus:ring-inset focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90',
            altFormat: 'd M Y',
            dateFormat: 'Y-m-d',
            defaultDate: scanDate.dataset.dateValue,
            disableMobile: true,
            maxDate: scanDate.dataset.maxDate,
            onReady: (_, __, picker) => {
                picker.calendarContainer?.classList.add('maketory-datepicker');
                if (!picker.altInput) {
                    return;
                }

                picker.altInput.id = 'maketory-date-formatted';
                picker.altInput.setAttribute('aria-label', 'Tanggal schedule');
                const label = document.querySelector('label[for="maketory-scan-date"]');
                if (label) {
                    label.htmlFor = picker.altInput.id;
                }
            },
        })
        : null;
    const maxProductionDate = scanDate.dataset.maxDate || scanDate.value;
    const errorMessage = document.querySelector('#maketory-scan-error');
    const notTodayBadge = document.querySelector('#maketory-not-today');
    const todayButton = document.querySelector('#maketory-today-button');
    let recordsTable;
    let flashTimeout;
    let resizeFrame;

    const selectedDate = () => scanDate.value;

    const updateSelectedDate = () => {
        notTodayBadge?.classList.toggle(
            'hidden',
            !selectedDate() || selectedDate() === maxProductionDate,
        );
    };

    const initialScrollHeight = Math.max(120, (recordsScroll.clientHeight || 384) - 128);
    recordsTable = new DataTable(recordTable, {
        data: [],
        columns: [
            {
                data: 'sequence_number',
                type: 'num',
                render: (value, type) => type === 'display'
                    ? `<span class="font-medium tabular-nums text-gray-500 dark:text-gray-400">${Number(value)}</span>`
                    : Number(value),
            },
            {
                data: 'raw_code',
                render: (value, type) => type === 'display'
                    ? `<code class="break-all font-mono text-sm font-semibold text-gray-800 dark:text-gray-100">${escapeHtml(value)}</code>`
                    : String(value ?? ''),
            },
            {
                data: 'scanned_at',
                render: (value, type) => type === 'display'
                    ? `<time class="font-mono text-xs tabular-nums text-gray-400 dark:text-gray-500">${escapeHtml(value)}</time>`
                    : String(value ?? ''),
            },
        ],
        autoWidth: false,
        order: [[0, 'desc']],
        paging: false,
        searching: true,
        info: true,
        scrollY: `${initialScrollHeight}px`,
        scrollCollapse: true,
        layout: {
            topStart: null,
            topEnd: 'search',
            bottomStart: 'info',
            bottomEnd: null,
        },
        language: {
            emptyTable: '<div class="flex flex-col items-center gap-1 py-5 text-sm text-gray-500 dark:text-gray-400"><i class="lni lni-file-multiple" aria-hidden="true"></i><span>Belum ada scan pada tanggal ini</span></div>',
            info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ scan',
            infoEmpty: '0 scan',
            infoFiltered: '(dari _MAX_ scan)',
            search: 'Cari:',
            zeroRecords: 'Tidak ada scan yang sesuai.',
        },
        columnDefs: [
            { targets: 0, orderable: false, searchable: false },
            { targets: [1, 2], orderable: false },
        ],
        createdRow(row, record) {
            if (Number.isSafeInteger(Number(record.id))) {
                row.dataset.recordId = String(Number(record.id));
            }
            if (record.highlight) {
                row.classList.add('maketory-scan-highlight');
            }
        },
        initComplete() {
            const toolbarCell = this.api().table().container()
                .querySelector('.dt-layout-row:not(.dt-layout-table) .dt-layout-end');
            const search = toolbarCell?.querySelector('.dt-search');
            if (toolbarCell && idFilterLabel && search) {
                toolbarCell.insertBefore(idFilterLabel, search);
            }
            scheduleTableResize();
        },
    });

    function updateTableScrollHeight() {
        if (!recordsTable) {
            return;
        }

        const container = recordsTable.table().container();
        const hostHeight = recordsScroll.clientHeight;
        if (!hostHeight) {
            return;
        }

        const controlsHeight = [...container.querySelectorAll('.dt-layout-row:not(.dt-layout-table)')]
            .reduce((height, row) => height + row.getBoundingClientRect().height, 0);
        const headerHeight = container.querySelector('.dt-scroll-head')?.getBoundingClientRect().height || 0;
        const scrollHeight = `${Math.max(96, Math.floor(hostHeight - controlsHeight - headerHeight - 2))}px`;
        const scrollBody = container.querySelector('.dt-scroll-body');
        if (scrollBody && scrollBody.style.maxHeight !== scrollHeight) {
            scrollBody.style.maxHeight = scrollHeight;
        }
        recordsTable.columns.adjust();
    }

    function scheduleTableResize() {
        window.cancelAnimationFrame(resizeFrame);
        resizeFrame = window.requestAnimationFrame(updateTableScrollHeight);
    }

    const applyIdFilter = () => {
        const id = idFilter.value;
        recordsTable.column(1).search(id ? `^${escapeRegExp(id)}\\|` : '', true, false).draw();
        scheduleTableResize();
    };

    const updateIdFilterOptions = (records) => {
        const selectedId = idFilter.value;
        const ids = [...new Set(records
            .map((record) => String(record.raw_code ?? '').split('|', 1)[0].trim())
            .filter(Boolean))]
            .sort((left, right) => left.localeCompare(right, undefined, { numeric: true }));

        idFilter.replaceChildren(new Option('Semua', ''));
        ids.forEach((id) => idFilter.add(new Option(id, id)));
        idFilter.value = ids.includes(selectedId) ? selectedId : '';
        applyIdFilter();
    };

    const updateRecords = (records) => {
        if (!Array.isArray(records)) {
            throw new Error('Data scan Maketory tidak valid.');
        }

        recordsTable.clear();
        recordsTable.rows.add(records);
        recordsTable.draw(false);
        updateIdFilterOptions(records);
        scheduleTableResize();
    };

    const removeHighlight = (recordId) => {
        const row = recordTable.querySelector(`tbody tr[data-record-id="${Number(recordId)}"]`);
        row?.classList.remove('maketory-scan-highlight');
    };

    const addRecord = (record) => {
        recordsTable.row.add({ ...record, highlight: true }).draw(false);
        const allRows = recordsTable.rows({ order: 'applied', search: 'none' }).indexes().toArray();
        if (allRows.length > 100) {
            recordsTable.row(allRows[allRows.length - 1]).remove().draw(false);
        }
        updateIdFilterOptions(recordsTable.rows().data().toArray());
        const scrollBody = recordsTable.table().container().querySelector('.dt-scroll-body');
        if (!idFilter.value && scrollBody) {
            scrollBody.scrollTop = 0;
        }
        window.setTimeout(() => removeHighlight(record.id), 1400);
        scheduleTableResize();
    };

    const updateRecordCount = (count) => {
        if (recordCount) {
            recordCount.textContent = `${formatNumber.format(Number(count || 0))} scan`;
        }
    };

    const loadData = async () => {
        const date = selectedDate();
        if (!date) {
            return;
        }

        const url = new URL(app.dataset.recordsUrl, window.location.origin);
        url.searchParams.set('scan_date', date);
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            let payload;
            try {
                payload = await response.json();
            } catch {
                throw new Error(`Respons server tidak valid (${response.status}).`);
            }
            if (!response.ok) {
                throw new Error(scanErrorMessage(payload));
            }
            if (selectedDate() !== date) {
                return;
            }

            updateStats(payload, true);
            updateRecordCount(payload.scan_count);
            updateRecords(payload.records);
        } catch (error) {
            showToast(error.message || 'Data Maketory tidak dapat dimuat.', 'error');
        }
    };

    const flashInput = (type) => {
        window.clearTimeout(flashTimeout);
        input.classList.remove(
            '!border-success-500',
            '!border-error-500',
            '!ring-success-500/20',
            '!ring-error-500/20',
        );
        input.classList.add(
            type === 'success' ? '!border-success-500' : '!border-error-500',
            type === 'success' ? '!ring-success-500/20' : '!ring-error-500/20',
        );
        flashTimeout = window.setTimeout(() => {
            input.classList.remove(
                '!border-success-500',
                '!border-error-500',
                '!ring-success-500/20',
                '!ring-error-500/20',
            );
        }, 1000);
    };

    const submitScan = async () => {
        const barcode = input.value.replace(/[\r\n]+/g, '').trim();
        const date = selectedDate();
        input.value = '';
        if (!barcode || !date) {
            input.focus();
            return;
        }

        if (errorMessage) {
            errorMessage.textContent = '';
        }

        try {
            const response = await fetch(app.dataset.scanUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('input[name="_token"]')?.value || '',
                },
                body: JSON.stringify({ barcode, scan_date: date }),
            });
            let payload;
            try {
                payload = await response.json();
            } catch {
                throw new Error(`Respons server tidak valid (${response.status}).`);
            }
            if (!response.ok) {
                throw new Error(scanErrorMessage(payload));
            }

            if (selectedDate() === payload.production_date) {
                updateStats(payload, true);
                updateRecordCount(payload.scan_count);
                addRecord(payload.record);
            }
            flashInput('success');
            showToast(`QR ${payload.record.raw_code} berhasil disimpan.`, 'success');
        } catch (error) {
            const message = error.message || 'Scan gagal diproses.';
            if (errorMessage) {
                errorMessage.textContent = message;
            }
            flashInput('error');
            showToast(message, 'error');
        } finally {
            input.focus();
        }
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        void submitScan();
    });
    scanDate.addEventListener('change', () => {
        updateSelectedDate();
        input.focus();
        void loadData();
    });
    todayButton?.addEventListener('click', () => {
        if (datePicker) {
            datePicker.setDate(maxProductionDate, false);
        } else {
            scanDate.value = maxProductionDate;
        }
        updateSelectedDate();
        input.focus();
        void loadData();
    });
    idFilter.addEventListener('change', applyIdFilter);
    window.addEventListener('resize', scheduleTableResize);

    updateSelectedDate();
    void loadData();
    input.focus();
});

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;',
    })[character]);
}

function escapeRegExp(value) {
    return String(value).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}
