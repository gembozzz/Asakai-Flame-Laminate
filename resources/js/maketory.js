const formatNumber = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
const formatAchievement = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
});
const formatDate = new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
});
const formatTime = new Intl.DateTimeFormat('id-ID', {
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
});
const numberAnimations = new WeakMap();

function showToast(message, type) {
    if (!window.Swal?.fire) {
        console.error('SweetAlert2 tidak tersedia untuk notifikasi Maketory.', { message, type });
        return;
    }

    window.Swal.fire({
        toast: true,
        position: 'top-end',
        icon: type,
        title: message,
        showConfirmButton: false,
        timer: 1500,
        timerProgressBar: true,
    });
}

function formatProductionDate(value) {
    if (!value) {
        return '';
    }

    return formatDate.format(new Date(`${value}T00:00:00`));
}

function setCount(element, value, animate = false) {
    const previous = Number(element.dataset.value || 0);
    const currentAnimation = numberAnimations.get(element);
    if (currentAnimation) {
        cancelAnimationFrame(currentAnimation);
        numberAnimations.delete(element);
    }

    element.dataset.value = String(value);
    const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    if (!animate || value <= previous || reduceMotion) {
        element.textContent = formatNumber.format(value);
        return;
    }

    const start = performance.now();
    const duration = 400;
    const tick = (now) => {
        const progress = Math.min((now - start) / duration, 1);
        const easedProgress = 1 - ((1 - progress) ** 3);
        element.textContent = formatNumber.format(previous + ((value - previous) * easedProgress));
        if (progress < 1) {
            numberAnimations.set(element, requestAnimationFrame(tick));
        } else {
            element.textContent = formatNumber.format(value);
            numberAnimations.delete(element);
        }
    };

    numberAnimations.set(element, requestAnimationFrame(tick));
}

function updateStats(stats, animateActual = false) {
    const schedule = document.querySelector('#maketory-schedule');
    const actual = document.querySelector('#maketory-actual');
    const achievement = document.querySelector('#maketory-achievement');
    const recordsCard = document.querySelector('#maketory-records-card');
    const recordsDate = document.querySelector('#maketory-records-date');
    const remaining = document.querySelector('#maketory-remaining');
    const progressTrack = document.querySelector('[role="progressbar"][aria-label="Achievement produksi"]');
    const progressFill = document.querySelector('#maketory-progress-fill');
    const noSchedule = document.querySelector('#maketory-no-schedule');
    if (!schedule || !actual || !achievement || !recordsCard || !remaining || !progressTrack || !progressFill
        || !noSchedule) {
        return;
    }

    const sameDate = recordsCard.dataset.productionDate === stats.production_date;
    const currentActual = Number(actual.dataset.value || 0);
    const nextActual = Number(stats.actual);
    if (sameDate && nextActual < currentActual) {
        return;
    }

    const nextSchedule = Number(stats.schedule);
    setCount(schedule, nextSchedule);
    setCount(actual, nextActual, animateActual && sameDate);
    const achievementValue = typeof stats.achievement === 'number' && Number.isFinite(stats.achievement)
        ? stats.achievement
        : null;

    achievement.className = 'mt-2 text-4xl font-bold tabular-nums sm:text-5xl';
    progressFill.className = 'h-full rounded-full transition-[width] duration-500';
    if (achievementValue === null) {
        achievement.dataset.value = '';
        achievement.textContent = '-';
        achievement.classList.add('text-gray-600', 'dark:text-gray-300');
        progressFill.classList.add('bg-gray-400', 'dark:bg-gray-500');
        progressFill.style.width = '0%';
        progressTrack.setAttribute('aria-valuenow', '0');
        noSchedule.classList.remove('hidden');
    } else {
        const colorClasses = achievementValue < 80
            ? ['text-error-600', 'dark:text-error-400', 'bg-error-500']
            : achievementValue < 100
                ? ['text-warning-700', 'dark:text-warning-400', 'bg-warning-500']
                : ['text-success-600', 'dark:text-success-400', 'bg-success-500'];
        const percentage = `${formatAchievement.format(achievementValue)}%`;
        const progress = Math.min(100, Math.max(0, achievementValue));

        achievement.dataset.value = String(achievementValue);
        achievement.textContent = percentage;
        achievement.classList.add(colorClasses[0], colorClasses[1]);
        progressFill.classList.add(colorClasses[2]);
        progressFill.style.width = `${progress}%`;
        progressTrack.setAttribute('aria-valuenow', String(progress));
        noSchedule.classList.add('hidden');
    }

    const remainingQty = Math.max(0, nextSchedule - nextActual);
    remaining.dataset.value = String(remainingQty);
    remaining.textContent = `${formatNumber.format(remainingQty)} M`;
    recordsCard.dataset.productionDate = stats.production_date;
    if (recordsDate) {
        recordsDate.textContent = formatProductionDate(stats.production_date);
    }
}

function scanErrorMessage(payload) {
    return Object.values(payload?.errors ?? {}).flat().find(Boolean)
        || payload?.message
        || 'Scan gagal diproses.';
}

document.addEventListener('DOMContentLoaded', () => {
    const app = document.querySelector('#maketory-app');
    const form = document.querySelector('#maketory-scan-form');
    const input = document.querySelector('#maketory-barcode');
    const scanDate = document.querySelector('#maketory-scan-date');
    if (!app || !form || !input || !scanDate) {
        return;
    }

    const datePicker = typeof window.flatpickr === 'function'
        ? window.flatpickr(scanDate, {
            allowInput: false,
            altInput: true,
            altInputClass: '',
            altFormat: 'd M Y',
            dateFormat: 'Y-m-d',
            defaultDate: scanDate.dataset.dateValue,
            disableMobile: true,
            maxDate: scanDate.dataset.maxDate,
            onReady: (_, __, picker) => {
                if (!picker.altInput) {
                    return;
                }

                picker.altInput.id = 'maketory-date-formatted';
                picker.altInput.setAttribute('aria-label', 'Tanggal Schedule');
                const label = document.querySelector('label[for="maketory-scan-date"]');
                if (label) {
                    label.htmlFor = picker.altInput.id;
                }
            },
        })
        : null;
    const maxProductionDate = scanDate.dataset.maxDate || scanDate.value;
    const errorMessage = document.querySelector('#maketory-scan-error');
    const lastScanDisplay = document.querySelector('#maketory-last-scan');
    const dateDisplay = datePicker?.altInput || document.querySelector('#maketory-date-formatted');
    const notTodayBadge = document.querySelector('#maketory-not-today');
    const todayButton = document.querySelector('#maketory-today-button');
    const scannerArea = document.querySelector('#maketory-scanner-area');
    const scanStatus = document.querySelector('#maketory-scan-status');
    const scanStatusDot = document.querySelector('#maketory-scan-status-dot');
    const scanStatusText = document.querySelector('#maketory-scan-status-text');
    const schedule = document.querySelector('#maketory-schedule');
    const actual = document.querySelector('#maketory-actual');
    const achievement = document.querySelector('#maketory-achievement');
    const recordsCard = document.querySelector('#maketory-records-card');

    if (schedule && actual && achievement && recordsCard) {
        updateStats({
            schedule: Number(schedule.dataset.value || 0),
            actual: Number(actual.dataset.value || 0),
            achievement: achievement.dataset.value === '' ? '-' : Number(achievement.dataset.value),
            production_date: recordsCard.dataset.productionDate,
            unit: 'M',
        });
    }

    const updateScannerStatus = () => {
        const focused = document.activeElement === input;
        if (scanStatusText) {
            scanStatusText.textContent = focused ? 'Siap scan' : 'Klik untuk scan';
        }
        if (scanStatusDot) {
            scanStatusDot.className = `h-2 w-2 rounded-full ${focused ? 'bg-success-500' : 'bg-gray-400'}`;
        }
        if (scanStatus) {
            scanStatus.classList.toggle('bg-success-50', focused);
            scanStatus.classList.toggle('text-success-700', focused);
            scanStatus.classList.toggle('dark:bg-success-500/10', focused);
            scanStatus.classList.toggle('dark:text-success-400', focused);
            scanStatus.classList.toggle('bg-gray-50', !focused);
            scanStatus.classList.toggle('text-gray-500', !focused);
            scanStatus.classList.toggle('dark:bg-gray-800', !focused);
            scanStatus.classList.toggle('dark:text-gray-400', !focused);
        }
    };

    const updateSelectedDate = () => {
        const selectedDate = scanDate.value;
        if (dateDisplay) {
            dateDisplay.value = formatProductionDate(selectedDate);
        }
        if (notTodayBadge) {
            notTodayBadge.classList.toggle('hidden', !selectedDate || selectedDate === maxProductionDate);
        }
    };

    const recentScans = new Map();
    const renderLastScan = (scanDateValue) => {
        if (!lastScanDisplay) {
            return;
        }

        const lastScan = recentScans.get(scanDateValue);
        if (!lastScan) {
            lastScanDisplay.innerHTML = '<span class="text-gray-400 dark:text-gray-500">Belum ada scan</span>';
            return;
        }

        lastScanDisplay.textContent = `${lastScan.fabric_id} · ${lastScan.lot} · ${formatNumber.format(lastScan.qty)} ${lastScan.unit || 'M'} · ${formatTime.format(lastScan.scannedAt)}`;
    };

    let flashTimeout;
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

    const showScanError = (message) => {
        if (errorMessage) {
            errorMessage.textContent = message;
        }
        flashInput('error');
    };

    const clearScanError = () => {
        if (errorMessage) {
            errorMessage.textContent = '';
        }
    };

    const submitScan = async () => {
        const barcode = input.value.replace(/[\r\n]+/g, '').trim();
        const selectedDate = scanDate.value;
        input.value = '';
        if (!barcode || !selectedDate) {
            input.focus();
            return;
        }

        clearScanError();
        try {
            const response = await fetch(app.dataset.scanUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('input[name="_token"]')?.value || '',
                },
                body: JSON.stringify({ barcode, scan_date: selectedDate }),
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

            if (scanDate.value === payload.production_date) {
                updateStats(payload, true);
            }
            const lastScan = payload.last_scan;
            recentScans.set(payload.production_date, { ...lastScan, scannedAt: new Date() });
            renderLastScan(scanDate.value);
            flashInput('success');
            showToast(
                `ID ${lastScan.fabric_id} · lot ${lastScan.lot} · ${formatNumber.format(lastScan.qty)} ${lastScan.unit || 'M'} diterima`,
                'success',
            );
        } catch (error) {
            const message = error.message || 'Scan gagal diproses.';
            showScanError(message);
            showToast(message, 'error');
        } finally {
            input.focus();
        }
    };

    const loadStats = async () => {
        const selectedDate = scanDate.value;
        if (!selectedDate) {
            showToast('Pilih tanggal schedule terlebih dahulu.', 'error');
            input.focus();
            return;
        }

        const url = new URL(app.dataset.statsUrl, window.location.origin);
        url.searchParams.set('scan_date', selectedDate);
        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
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
            if (scanDate.value === payload.production_date) {
                updateStats(payload);
            }
        } catch (error) {
            showToast(error.message || 'Schedule tidak dapat dimuat.', 'error');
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
        renderLastScan(scanDate.value);
        input.focus();
        void loadStats();
    });
    todayButton?.addEventListener('click', () => {
        if (datePicker) {
            datePicker.setDate(maxProductionDate, false);
        } else {
            scanDate.value = maxProductionDate;
        }
        updateSelectedDate();
        renderLastScan(scanDate.value);
        input.focus();
        void loadStats();
    });
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            void submitScan();
        }
    });
    input.addEventListener('focus', updateScannerStatus);
    input.addEventListener('blur', updateScannerStatus);
    scannerArea?.addEventListener('click', (event) => {
        if (event.target.closest('#maketory-date-picker-wrapper, #maketory-today-button')) {
            return;
        }

        input.focus();
    });

    updateSelectedDate();
    renderLastScan(scanDate.value);
    updateScannerStatus();
    input.focus();
});
