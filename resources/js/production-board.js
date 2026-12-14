import ApexCharts from 'apexcharts';
import { animate } from 'motion';

document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('pr-canvas');
    if (!root) return;

    const config = JSON.parse(document.getElementById('pr-board-config').textContent);
    const dateParams = new URLSearchParams(window.location.search);
    const todayDate = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date()).replace(/\//g, '-');
    const isDateValue = value => {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(value || '')) return false;
        const [year, month, day] = value.split('-').map(Number);
        const date = new Date(Date.UTC(year, month - 1, day));
        return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day;
    };
    const requestedDate = dateParams.get('date');
    const selectedDate = isDateValue(requestedDate) && requestedDate <= todayDate ? requestedDate : todayDate;
    const duration = Math.max(1000, Number(config.interval || 20000));
    const pollInterval = Math.max(2000, Number(config.pollInterval || 15000));
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const slidesTrack = document.getElementById('pr-slides-track');
    const datePickers = [...document.querySelectorAll('.pr-date-picker-input')];
    const selectedDateLabels = [...document.querySelectorAll('.pr-selected-date')];
    const shiftLabels = [...document.querySelectorAll('.pr-shift-label')];
    const pageTitles = [...document.querySelectorAll('.pr-page-title')];
    const liveStates = [...document.querySelectorAll('.pr-live-state')];
    const liveLabels = [...document.querySelectorAll('.pr-live-label')];
    const errorBanner = document.getElementById('pr-data-error');
    const toastContainer = document.getElementById('pr-live-toasts');
    const autoButton = document.getElementById('pr-auto-toggle');
    const autoIcon = document.getElementById('pr-auto-icon');
    const previousSlideButton = document.getElementById('pr-slide-prev');
    const nextSlideButton = document.getElementById('pr-slide-next');
    const scheduleList = document.querySelector('.pr-schedule-list');
    const rowsContainer = document.getElementById('pr-table-rows');
    const backToRunning = document.querySelector('.pr-back-to-running');
    const filterButtons = [...document.querySelectorAll('[data-pr-filter]')];
    const tabs = [...document.querySelectorAll('[data-pr-slide]')];
    const slides = [...document.querySelectorAll('.pr-slide')];
    let activeSlide = 0;
    let activeFilter = 'all';
    let currentData = null;
    let hourlyChart = null;
    let cumulativeChart = null;
    let playing = true;
    let freeScroll = false;
    let slideElapsed = 0;
    let lastFrame = performance.now();
    let idleTimer = null;
    let requestController = null;
    let expandedItemKey = null;
    let dataOnline = true;
    let realtimeConnected = false;
    let channelSubscribed = false;
    let realtimeConnection = null;
    let realtimeChannel = null;
    let realtimeConnectionHandlers = [];
    let realtimeRefreshTimer = null;
    let pendingUpdateSource = null;
    let toastSequence = 0;
    const toastEntries = new Map();
    let pollingTimer = null;
    const realtimeChannelName = `production-realtime.${selectedDate}`;

    const number = value => new Intl.NumberFormat('id-ID', {
        maximumFractionDigits: 2,
    }).format(Number(value || 0));
    const signedNumber = value => {
        const numeric = Number(value || 0);
        return (numeric > 0 ? '+' : numeric < 0 ? '−' : '') + number(Math.abs(numeric));
    };
    const pct = value => `${new Intl.NumberFormat('id-ID', {
        maximumFractionDigits: 1,
    }).format(Number(value || 0))}%`;
    const isDark = () => document.body.classList.contains('dark') ||
        document.documentElement.classList.contains('dark');
    const isTabletLandscape = () => document.documentElement.dataset.tabletLandscape === 'true';
    const chartThemeOptions = () => {
        const dark = isDark();
        const textColor = dark ? '#98a2b3' : '#667085';
        const gridColor = dark ? '#344054' : '#f2f4f7';
        const labelStyle = {
            colors: textColor,
            ...(isTabletLandscape() ? { fontSize: '14px' } : {}),
        };
        return {
            theme: { mode: dark ? 'dark' : 'light' },
            chart: {
                foreColor: textColor,
                background: 'transparent',
                redrawOnWindowResize: true,
                redrawOnParentResize: true,
            },
            grid: { borderColor: gridColor },
            xaxis: {
                axisBorder: { color: dark ? '#475467' : '#e4e7ec' },
                labels: { style: labelStyle },
            },
            yaxis: { labels: { style: labelStyle } },
            tooltip: { style: { fontSize: isTabletLandscape() ? '14px' : '12px' } },
        };
    };
    const text = (selector, value) => {
        const element = root.querySelector(selector);
        if (element) element.textContent = value == null || value === '' ? '—' : String(value);
    };
    const meter = (selector, value, suffix = ' m') => {
        const element = root.querySelector(selector);
        if (!element) return;
        element.replaceChildren(document.createTextNode(String(value)));
        element.append(make('small', '', suffix));
    };
    const runningMeter = (selector, actual, target) => {
        const element = root.querySelector(selector);
        if (!element) return;
        element.replaceChildren(document.createTextNode(String(actual)));
        element.append(make('span', '', ` / ${target} m`));
    };
    const make = (tag, className, value) => {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (value !== undefined) element.textContent = String(value ?? '');
        return element;
    };
    const itemKey = item => [item.no, item.id, item.start, item.fabric].join('|');
    const isProduct = item => item && !item.is_break && item.is_production !== false;
    const clampPercent = value => Math.max(0, Math.min(100, Number(value || 0)));
    const dateLabel = value => new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        weekday: 'long',
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    }).format(new Date(`${value}T12:00:00+07:00`));
    const compactDateLabel = value => new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(new Date(`${value}T12:00:00+07:00`));

    datePickers.forEach(datePicker => {
        datePicker.value = selectedDate;
        datePicker.max = todayDate;
    });
    selectedDateLabels.forEach(label => {
        label.textContent = compactDateLabel(selectedDate);
    });

    function setError(message) {
        errorBanner.hidden = !message;
        errorBanner.textContent = message || '';
    }

    function setConnectionStatus() {
        const isLive = dataOnline && realtimeConnected && channelSubscribed;
        const isOffline = !dataOnline;
        liveStates.forEach(liveState => {
            liveState.classList.toggle('is-polling', !isLive && !isOffline);
            liveState.classList.toggle('is-offline', isOffline);
        });
        liveLabels.forEach(liveLabel => {
            liveLabel.textContent = isLive ? 'LIVE' : isOffline ? 'OFFLINE' : 'POLLING';
        });
    }

    function chartHeight(selector, fallback) {
        const card = root.querySelector(selector)?.closest('.pr-chart-card');
        return card ? Math.max(120, Math.floor(card.clientHeight - 80)) : fallback;
    }

    function resizeCharts() {
        if (!hourlyChart || !cumulativeChart) return;
        hourlyChart.updateOptions({ chart: { height: chartHeight('#pr-hourly-chart', 224) } }, false, false);
        cumulativeChart.updateOptions({ chart: { height: chartHeight('#pr-cumulative-chart', 230) } }, false, false);
    }

    function updateChartTheme() {
        const options = chartThemeOptions();
        [hourlyChart, cumulativeChart].forEach(chart => {
            chart?.updateOptions(options, false, false).catch(error => {
                console.error('Gagal memperbarui tema grafik Production Realtime.', error);
            });
        });
    }

    function dismissToast(id, immediate = false) {
        const entry = toastEntries.get(id);
        if (!entry || entry.dismissing) return;
        entry.dismissing = true;
        window.clearTimeout(entry.timeout);
        entry.progressAnimation?.cancel();
        entry.enterAnimation?.cancel();

        if (immediate || reducedMotion) {
            entry.element.remove();
            toastEntries.delete(id);
            return;
        }

        const animation = animate(entry.element, {
            opacity: [1, 0],
            x: [0, 56],
        }, {
            type: 'spring',
            stiffness: 320,
            damping: 28,
        });
        animation.finished.then(() => {
            if (toastEntries.get(id) !== entry) return;
            entry.element.remove();
            toastEntries.delete(id);
        });
    }

    function showToast({ type, title, message }) {
        while (toastContainer.children.length >= 3) {
            const oldestId = Number(toastContainer.firstElementChild.dataset.toastId);
            dismissToast(oldestId, true);
        }

        const id = ++toastSequence;
        const card = make('article', `pr-toast pr-toast-${type}`);
        card.dataset.toastId = String(id);
        card.setAttribute('role', type === 'error' ? 'alert' : 'status');
        const content = make('div', 'pr-toast-content');
        const marks = { success: '✓', warning: '!', error: '×' };
        content.append(make('span', 'pr-toast-icon', marks[type] || '•'));

        const copy = make('div', 'pr-toast-copy');
        copy.append(make('b', '', title), make('span', '', message));
        content.append(copy);

        const close = make('button', 'pr-toast-close', '×');
        close.type = 'button';
        close.setAttribute('aria-label', 'Tutup notifikasi');
        close.addEventListener('click', () => dismissToast(id));
        content.append(close);

        const timerTrack = make('div', 'pr-toast-timer-track');
        const timer = make('span', 'pr-toast-timer');
        timerTrack.append(timer);
        card.append(content, timerTrack);

        const entry = {
            element: card,
            timeout: null,
            enterAnimation: null,
            progressAnimation: null,
            dismissing: false,
        };
        toastEntries.set(id, entry);
        toastContainer.append(card);

        if (!reducedMotion) {
            entry.enterAnimation = animate(card, {
                opacity: [0, 1],
                x: [380, 0],
                scale: [0.94, 1],
            }, {
                type: 'spring',
                stiffness: 300,
                damping: 24,
            });
            entry.progressAnimation = animate(timer, {
                scaleX: [1, 0],
            }, {
                duration: 5,
                ease: 'linear',
            });
        }

        entry.timeout = window.setTimeout(() => dismissToast(id), 5000);
    }

    function setSlide(index) {
        activeSlide = (index + slides.length) % slides.length;
        slideElapsed = 0;
        slidesTrack.style.transform = `translateX(-${activeSlide * 50}%)`;
        const scheduleDate = currentData?.date || selectedDate;
        const scheduleTitle = scheduleDate === todayDate
            ? 'Jadwal Hari Ini'
            : `Jadwal ${compactDateLabel(scheduleDate)}`;
        pageTitles.forEach(pageTitle => {
            pageTitle.textContent = activeSlide === 0 ? 'Monitoring Produksi' : scheduleTitle;
        });
        tabs.forEach((tab, tabIndex) => {
            tab.classList.toggle('is-active', tabIndex === activeSlide);
            tab.setAttribute('aria-selected', String(tabIndex === activeSlide));
            tab.querySelector('.pr-tab-fill').style.width = '0';
        });
        slides.forEach((slide, slideIndex) => {
            slide.setAttribute('aria-hidden', String(slideIndex !== activeSlide));
        });
        if (activeSlide === 1) window.setTimeout(anchorRunningItem, reducedMotion ? 0 : 750);
    }

    function setPlaying(next) {
        playing = next;
        autoButton.setAttribute('aria-pressed', String(playing));
        autoButton.setAttribute('aria-label', playing ? 'Jeda slide otomatis' : 'Putar slide otomatis');
        autoButton.title = playing ? 'Jeda slide otomatis' : 'Putar slide otomatis';
        autoIcon.textContent = playing ? 'Ⅱ' : '▶';
        slideElapsed = 0;
        tabs.forEach(tab => {
            tab.querySelector('.pr-tab-fill').style.width = '0';
        });
    }

    function scrollToRunning() {
        if (!currentData || freeScroll) return;
        const running = currentData.items.find(item => isProduct(item) && item.status === 'Berjalan');
        const row = running
            ? [...rowsContainer.querySelectorAll('[data-run]')]
                .find(candidate => candidate.dataset.run === itemKey(running))
            : null;
        const rowTop = rowsContainer.offsetTop + (row?.offsetTop || 0);
        scheduleList.scrollTo({
            top: row ? Math.max(0, rowTop - scheduleList.clientHeight * 0.35) : 0,
            behavior: reducedMotion ? 'auto' : 'smooth',
        });
    }

    function anchorRunningItem() {
        window.requestAnimationFrame(scrollToRunning);
    }

    function holdScroll() {
        freeScroll = true;
        setPlaying(false);
        backToRunning.hidden = false;
        window.clearTimeout(idleTimer);
        idleTimer = window.setTimeout(() => {
            freeScroll = false;
            backToRunning.hidden = true;
            anchorRunningItem();
        }, 12000);
    }

    function statusClass(status) {
        return {
            Selesai: 'pr-chip-done',
            Berjalan: 'pr-chip-running',
            Terlewat: 'pr-chip-missed',
            Terlambat: 'pr-chip-late',
        }[status] || 'pr-chip-waiting';
    }

    function progressColor(status) {
        return {
            Selesai: '#12b76a',
            Berjalan: '#465fff',
            Terlewat: '#f04438',
            Terlambat: '#f79009',
        }[status] || '#98a2b3';
    }

    function updateFilters(items) {
        const products = items.filter(isProduct);
        const counts = Object.fromEntries(['Selesai', 'Berjalan', 'Terlewat', 'Menunggu'].map(status => [
            status,
            products.filter(item => status === 'Menunggu'
                ? ['Menunggu', 'Terlambat'].includes(item.status)
                : item.status === status).length,
        ]));
        filterButtons.forEach(button => {
            const filter = button.dataset.prFilter;
            const count = filter === 'all' ? products.length : counts[filter] || 0;
            const label = filter === 'all' ? 'Semua' : filter;
            button.textContent = `${label} ${count}`;
            button.classList.toggle('is-selected', activeFilter === filter);
            button.setAttribute('aria-pressed', String(activeFilter === filter));
        });
    }

    function renderRows(items) {
        const visibleItems = items.filter(item => {
            if (item.is_break) return activeFilter === 'all';
            if (activeFilter === 'all') return true;
            if (activeFilter === 'Menunggu') return ['Menunggu', 'Terlambat'].includes(item.status);
            return item.status === activeFilter;
        });
        rowsContainer.replaceChildren();

        if (!visibleItems.length) {
            rowsContainer.append(make('p', 'pr-empty-state', 'Tidak ada item untuk filter ini.'));
            return;
        }

        visibleItems.forEach(item => {
            if (item.is_break) {
                const breakRow = make('div', 'pr-table-grid pr-break-row');
                breakRow.append(
                    make('span', 'pr-break-time', `${item.start || ''}–${item.finish || ''}`),
                    make('b', 'pr-break-label', item.remark || 'BREAK'),
                );
                rowsContainer.append(breakRow);
                return;
            }

            const key = itemKey(item);
            const progressValue = clampPercent(Number(item.progress || 0) * 100);
            const row = make('button', `pr-table-grid pr-item-row ${item.status === 'Selesai' ? 'is-done' : ''} ${item.status === 'Berjalan' ? 'is-current' : ''}`);
            row.type = 'button';
            row.dataset.run = key;
            row.dataset.status = item.status || 'Menunggu';
            row.setAttribute('aria-expanded', String(expandedItemKey === key));

            [
                item.no,
                item.start && item.finish ? `${item.start}–${item.finish}` : '—',
                item.id,
                item.customer,
                item.fabric,
                item.color,
                item.ft,
                number(item.meter),
                number(item.roll),
                number(item.actual),
            ].forEach((value, index) => {
                const cell = make(index === 2 ? 'b' : 'span', '', value || '—');
                row.append(cell);
            });

            const progressCell = make('span', 'pr-row-progress');
            const meter = make('i');
            const fill = make('em');
            fill.style.width = `${progressValue}%`;
            fill.style.background = progressColor(item.status);
            meter.append(fill);
            progressCell.append(meter, make('span', '', pct(progressValue)));
            row.append(progressCell);

            const statusCell = make('span');
            const chip = make('b', `pr-status-chip ${statusClass(item.status)}`, item.status || 'Menunggu');
            statusCell.append(chip);
            row.append(statusCell);
            rowsContainer.append(row);

            if (expandedItemKey === key) {
                const details = make('div', 'pr-row-detail');
                [
                    ['Foam', item.foam],
                    ['Size foam', item.size_foam],
                    ['Tricot', item.tricot],
                    ['No. setting', item.setting],
                ].forEach(([label, value]) => {
                    const detail = make('span');
                    detail.append(document.createTextNode(`${label}: `), make('b', '', value || '—'));
                    details.append(detail);
                });
                rowsContainer.append(details);
            }
        });
    }

    function updateSummary(data) {
        const kpi = data.kpi || {};
        const schedule = Number(kpi.schedule || 0);
        const actual = Number(kpi.actual || 0);
        const balance = actual - schedule;
        const achievement = Number(kpi.achievement || 0);
        const rows = data.items || [];
        const productRows = rows.filter(isProduct);
        const running = data.running_item || productRows.find(item => item.status === 'Berjalan') || null;
        const next = running
            ? rows.slice(rows.findIndex(item => itemKey(item) === itemKey(running)) + 1)
                .find(item => isProduct(item) && item.status !== 'Selesai')
            : productRows.find(item => item.status === 'Menunggu');

        meter('#pr-kpi-schedule', number(schedule));
        meter('#pr-kpi-actual', number(actual));
        meter('#pr-kpi-balance', signedNumber(balance));
        root.querySelector('#pr-kpi-balance').classList.toggle('pr-negative', balance < 0);
        text('#pr-kpi-achievement', pct(achievement));
        const achievementColor = achievement < 50
            ? 'red'
            : achievement < 80
                ? 'orange'
                : achievement < 90
                    ? 'green'
                    : 'blue';
        const achievementCard = root.querySelector('#pr-achievement-kpi');
        ['red', 'orange', 'green', 'blue'].forEach(color => {
            achievementCard.classList.toggle(`is-achievement-${color}`, color === achievementColor);
        });
        root.querySelector('#pr-kpi-achievement-bar').style.width = `${clampPercent(achievement)}%`;
        text('#pr-kpi-schedule-foot', `${number(data.totals?.roll || 0)} roll · target s.d. ${data.schedule_now_time || '—'}: ${number(kpi.plan_to_now || 0)} m`);
        text('#pr-kpi-actual-foot', `${number(kpi.scan_count || 0)} scan tersimpan`);
        text('#pr-kpi-balance-foot', `Aktual − target s.d. sekarang: ${signedNumber(kpi.delta_to_plan || 0)} m`);
        const reportDate = data.date || selectedDate;
        const isCurrentDate = reportDate === todayDate;
        text(
            '#pr-total-period-label',
            isCurrentDate ? 'TOTAL HARI INI' : `TOTAL ${compactDateLabel(reportDate).toLocaleUpperCase('id-ID')}`,
        );
        datePickers.forEach(datePicker => {
            datePicker.value = reportDate;
        });
        selectedDateLabels.forEach(label => {
            label.textContent = compactDateLabel(reportDate);
        });
        shiftLabels.forEach(label => {
            label.textContent = data.shift || 'Shift tidak tersedia';
        });
        text('#pr-total-actual', number(actual));
        text('#pr-total-target', number(schedule));
        text('#pr-total-rolls', `${number(data.totals?.roll || 0)} roll terjadwal`);
        root.querySelector('#pr-total-progress').style.width = `${clampPercent(achievement)}%`;

        if (running) {
            const runningProgress = clampPercent(Number(running.progress || 0) * 100);
            text('#pr-running-status', running.status || 'Berjalan');
            text('#pr-running-meta', `ID ${running.id || '—'} · Blok ${running.no || '—'} · mulai ${running.start || '—'}`);
            text('#pr-running-fabric', running.fabric || 'Item berjalan');
            runningMeter('#pr-running-actual', number(running.actual), number(running.meter));
            text('#pr-running-rolls', `${number(running.roll)} roll terjadwal`);
            root.querySelector('#pr-running-progress').style.width = `${runningProgress}%`;
            text('#pr-running-note', `${number(Math.max(0, Number(running.meter || 0) - Number(running.actual || 0)))} m tersisa · estimasi selesai tidak tersedia`);
            text('#pr-schedule-running-label', `SEDANG BERJALAN · No ${running.no || '—'} · ID ${running.id || '—'}`);
            text('#pr-schedule-running-time', `${running.start || '—'}–${running.finish || '—'}`);
            text('#pr-schedule-running-fabric', running.fabric || 'Item berjalan');
            text('#pr-schedule-running-detail', `${running.customer || '—'} · ${running.color || '—'} · FT ${running.ft || '—'}`);
            meter('#pr-schedule-running-actual', number(running.actual), `/ ${number(running.meter)} m`);
            text('#pr-schedule-running-rolls', `${number(running.roll)} roll terjadwal`);
            root.querySelector('#pr-schedule-running-progress').style.width = `${runningProgress}%`;
        } else {
            text('#pr-running-status', 'Tidak berjalan');
            text('#pr-running-meta', 'Tidak ada item dengan status berjalan');
            text('#pr-running-fabric', 'Tidak ada produksi berjalan');
            runningMeter('#pr-running-actual', '0', number(0));
            text('#pr-running-rolls', '0 roll');
            root.querySelector('#pr-running-progress').style.width = '0%';
            text('#pr-running-note', data.line_activity?.label || 'Tidak ada produksi berjalan');
            text('#pr-schedule-running-label', 'TIDAK ADA ITEM BERJALAN');
            text('#pr-schedule-running-time', '—');
            text('#pr-schedule-running-fabric', 'Tidak ada produksi berjalan');
            text('#pr-schedule-running-detail', data.line_activity?.label || '—');
            meter('#pr-schedule-running-actual', '0', '/ 0 m');
            text('#pr-schedule-running-rolls', '0 roll');
            root.querySelector('#pr-schedule-running-progress').style.width = '0%';
        }

        if (next) {
            text('#pr-next-item', `${next.fabric || 'Item'} · ${next.start || '—'} · ID ${next.id || '—'}`);
            text('#pr-schedule-next-time', `BERIKUTNYA · ${next.start || '—'}–${next.finish || '—'}`);
            text('#pr-schedule-next-fabric', next.fabric || 'Item berikutnya');
            text('#pr-schedule-next-detail', `${next.customer || '—'} · ${next.color || '—'}`);
            text('#pr-schedule-next-meta', `ID ${next.id || '—'} · ${number(next.meter)} m · ${number(next.roll)} roll`);
        } else {
            text('#pr-next-item', 'Tidak ada item berikutnya');
            text('#pr-schedule-next-time', 'BERIKUTNYA');
            text('#pr-schedule-next-fabric', 'Tidak ada item berikutnya');
            text('#pr-schedule-next-detail', '—');
            text('#pr-schedule-next-meta', '—');
        }

        const completed = productRows.filter(item => item.status === 'Selesai').slice(-4).reverse();
        const completedBody = root.querySelector('#pr-completed-items');
        completedBody.replaceChildren();
        completed.forEach(item => {
            const row = make('tr');
            const itemCell = make('td');
            itemCell.append(make('b', '', item.fabric || '—'), make('small', '', `ID ${item.id || '—'} · Blok ${item.no || '—'}`));
            const statusCell = make('td');
            statusCell.append(make('span', 'pr-status-chip pr-chip-done', 'Selesai'));
            row.append(itemCell, make('td', '', '—'), make('td', '', `${number(item.actual)} m · ${number(item.roll)} roll`), statusCell);
            completedBody.append(row);
        });
        if (completed.length === 0) {
            const row = make('tr');
            const cell = make('td', 'pr-empty-cell', 'Belum ada item selesai diproses');
            cell.colSpan = 4;
            row.append(cell);
            completedBody.append(row);
        }

        if (!freeScroll) anchorRunningItem();
        updateFilters(rows);
        renderRows(rows);
    }

    function updateDowntime(downtime) {
        const incidents = downtime?.items || [];
        const totalMinutes = Number(downtime?.total_duration_minutes || 0);
        const hasLoss = incidents.some(item => item.loss_meter != null);
        text('#pr-downtime-date', `Data laporan tanggal ${dateLabel(downtime?.tanggal || selectedDate)}`);
        text('#pr-downtime-total', `${number(totalMinutes)} menit · ${number(downtime?.incident_count || 0)} kejadian`);
        text('#pr-downtime-loss', hasLoss ? 'Tersedia' : '—');

        const factors = Object.entries(downtime?.factor_totals || {});
        const maxDuration = Math.max(1, ...factors.map(([, value]) => Number(value || 0)));
        const colors = ['#d92d20', '#f04438', '#f79009', '#fdb022', '#fec84b'];
        const bars = root.querySelector('#pr-downtime-factors');
        bars.replaceChildren();
        factors.filter(([, value]) => Number(value) > 0).forEach(([factor, minutes], index) => {
            const item = make('div');
            const label = make('span', '', factor);
            const total = make('b', '', `${number(minutes)} mnt`);
            const track = make('i');
            const fill = make('em');
            fill.style.width = `${clampPercent(Number(minutes) / maxDuration * 100)}%`;
            fill.style.background = colors[index % colors.length];
            track.append(fill);
            item.append(label, total, track);
            bars.append(item);
        });
        if (bars.childElementCount === 0) bars.append(make('p', 'pr-empty-state', 'Tidak ada downtime pada tanggal ini.'));

        const body = root.querySelector('#pr-downtime-items');
        body.replaceChildren();
        incidents.forEach(item => {
            const row = make('tr');
            row.append(
                make('td', '', item.start || '—'),
                make('td', '', item.problem || item.machine || '—'),
                make('td', '', item.duration == null ? '—' : `${number(item.duration)} mnt`),
                make('td', '', item.loss_meter == null ? '—' : `${number(item.loss_meter)} m`),
            );
            body.append(row);
        });
        if (incidents.length === 0) {
            const row = make('tr');
            const cell = make('td', 'pr-empty-cell', 'Belum ada laporan downtime');
            cell.colSpan = 4;
            row.append(cell);
            body.append(row);
        }
        text('#pr-downtime-empty', hasLoss
            ? 'Loss menggunakan nilai yang tercatat pada laporan downtime; tidak ada estimasi tambahan.'
            : 'Loss belum tercatat pada laporan downtime.');
    }

    function chartOptions(height) {
        const theme = chartThemeOptions();
        return {
            chart: {
                ...theme.chart,
                type: 'bar',
                height,
                toolbar: { show: false },
                animations: { enabled: !reducedMotion, speed: 500 },
                fontFamily: 'Outfit, system-ui, sans-serif',
                parentHeightOffset: 0,
            },
            theme: theme.theme,
            xaxis: theme.xaxis,
            yaxis: theme.yaxis,
            dataLabels: { enabled: false },
            grid: { ...theme.grid, strokeDashArray: 0, padding: { left: 0, right: 4 } },
            legend: { show: false },
            noData: { text: 'Tidak ada data produksi' },
            tooltip: { y: { formatter: value => `${number(value)} m` } },
        };
    }

    function updateCharts(hours) {
        const categories = hours.map(hour => {
            const bucketStart = Number(String(hour.hour || '').slice(0, 2));
            const startLabel = String(bucketStart).padStart(2, '0');
            const endLabel = String((bucketStart + 1) % 24).padStart(2, '0');
            return `${startLabel}–${endLabel}`;
        });
        const schedule = hours.map(hour => Number(hour.plan || 0));
        const actual = hours.map(hour => hour.actual == null ? null : Number(hour.actual));
        const current = hours.find(hour => hour.is_current);
        text('#pr-hourly-note', current ? `Jam ${String(current.hour).slice(0, 2)} sedang berjalan` : '');

        const barSeries = [
            { name: 'Schedule', data: schedule },
            { name: 'Actual', data: actual },
        ];
        if (!hourlyChart) {
            const options = chartOptions(chartHeight('#pr-hourly-chart', 224));
            hourlyChart = new ApexCharts(document.querySelector('#pr-hourly-chart'), {
                ...options,
                chart: { ...options.chart, type: 'bar' },
                series: barSeries,
                colors: ['#3641f5', '#039855'],
                plotOptions: { bar: { columnWidth: '46%', borderRadius: 4, borderRadiusApplication: 'end' } },
                xaxis: { ...options.xaxis, categories, axisTicks: { show: false } },
                yaxis: { ...options.yaxis, show: false, min: 0, forceNiceScale: true },
            });
            hourlyChart.render();
        } else {
            hourlyChart.updateOptions({ xaxis: { categories } }, false, false);
            hourlyChart.updateSeries(barSeries, true);
        }

        const cumulativeSchedule = hours.map(hour => Number(hour.cum_plan || 0));
        const cumulativeActual = hours.map(hour => hour.cum_actual == null ? null : Number(hour.cum_actual));
        const planTotal = Number(cumulativeSchedule[cumulativeSchedule.length - 1] || 0);
        const areaSeries = [
            { name: 'Schedule', data: cumulativeSchedule },
            { name: 'Achievement', data: cumulativeActual },
        ];
        if (!cumulativeChart) {
            const options = chartOptions(chartHeight('#pr-cumulative-chart', 230));
            cumulativeChart = new ApexCharts(document.querySelector('#pr-cumulative-chart'), {
                ...options,
                chart: { ...options.chart, type: 'area' },
                series: areaSeries,
                colors: ['#7592ff', '#039855'],
                stroke: { curve: 'straight', width: [2, 3], dashArray: [6, 0] },
                fill: { type: 'solid', opacity: [0, 0.18] },
                markers: { size: 0 },
                xaxis: { ...options.xaxis, categories, axisBorder: { show: false }, axisTicks: { show: false } },
                yaxis: {
                    ...options.yaxis,
                    min: 0,
                    max: Math.max(1, planTotal),
                    tickAmount: 4,
                    labels: { ...options.yaxis.labels, formatter: value => number(value) },
                },
            });
            cumulativeChart.render();
        } else {
            cumulativeChart.updateOptions({
                xaxis: { categories },
                yaxis: { min: 0, max: Math.max(1, planTotal) },
            }, false, false);
            cumulativeChart.updateSeries(areaSeries, true);
        }
    }

    async function refresh() {
        requestController?.abort();
        requestController = new AbortController();
        try {
            const url = new URL(config.dataUrl, window.location.origin);
            url.searchParams.set('date', selectedDate);
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                signal: requestController.signal,
            });
            if (!response.ok) throw new Error(`Gagal memuat data produksi (HTTP ${response.status}).`);
            const data = await response.json();
            if (!Array.isArray(data.items) || !Array.isArray(data.hourly)) {
                throw new Error('Format data produksi tidak sesuai.');
            }
            currentData = data;
            updateSummary(data);
            updateDowntime(data.downtime);
            updateCharts(data.hourly);
            setError('');
            dataOnline = true;
            setConnectionStatus();
            return true;
        } catch (error) {
            if (error.name === 'AbortError') return false;
            setError(error.message || 'Data produksi gagal dimuat.');
            dataOnline = false;
            setConnectionStatus();
            return false;
        }
    }

    function queueRealtimeRefresh(update) {
        if (!update || update.date !== selectedDate) return;
        pendingUpdateSource = update.source || 'update';
        if (document.hidden) {
            window.clearTimeout(realtimeRefreshTimer);
            realtimeRefreshTimer = null;
            return;
        }

        window.clearTimeout(realtimeRefreshTimer);
        realtimeRefreshTimer = window.setTimeout(async () => {
            const source = pendingUpdateSource;
            pendingUpdateSource = null;
            realtimeRefreshTimer = null;
            if (!await refresh()) return;

            const messages = {
                scan: { type: 'success', title: 'Scan tersimpan', message: 'Data produksi telah diperbarui.' },
                downtime: { type: 'error', title: 'Downtime tercatat', message: 'Data downtime telah diperbarui.' },
                schedule: { type: 'success', title: 'Jadwal diperbarui', message: 'Data produksi telah diperbarui.' },
            };
            showToast(messages[source] || {
                type: 'success',
                title: 'Data diperbarui',
                message: 'Data produksi telah diperbarui.',
            });
        }, 180);
    }

    async function connectRealtime() {
        if (!config.realtimeEnabled) {
            setConnectionStatus();
            return;
        }

        try {
            if (!window.Echo) await import('./echo.js');
            if (!window.Echo) throw new Error('Laravel Echo tidak tersedia.');

            realtimeConnection = window.Echo.connector?.pusher?.connection;
            if (!realtimeConnection) throw new Error('Koneksi Reverb tidak tersedia.');

            const handlers = {
                connected: () => {
                    realtimeConnected = true;
                    setConnectionStatus();
                },
                disconnected: () => {
                    realtimeConnected = false;
                    channelSubscribed = false;
                    setConnectionStatus();
                },
                unavailable: () => {
                    realtimeConnected = false;
                    channelSubscribed = false;
                    setConnectionStatus();
                },
                failed: () => {
                    realtimeConnected = false;
                    channelSubscribed = false;
                    setConnectionStatus();
                },
            };
            realtimeConnectionHandlers = Object.entries(handlers);
            realtimeConnectionHandlers.forEach(([event, handler]) => realtimeConnection.bind(event, handler));
            realtimeConnected = realtimeConnection.state === 'connected';

            realtimeChannel = window.Echo.private(realtimeChannelName);
            realtimeChannel.subscribed(() => {
                channelSubscribed = true;
                setConnectionStatus();
            });
            realtimeChannel.error(error => {
                console.error('Gagal berlangganan channel Production Realtime.', error);
                realtimeConnected = false;
                channelSubscribed = false;
                setConnectionStatus();
            });
            realtimeChannel.listen('.production.realtime.updated', queueRealtimeRefresh);
            setConnectionStatus();
        } catch (error) {
            console.error('Koneksi Production Realtime gagal; polling tetap aktif.', error);
            realtimeConnected = false;
            channelSubscribed = false;
            setConnectionStatus();
        }
    }

    function tick(now) {
        const elapsed = Math.min(250, now - lastFrame);
        lastFrame = now;
        if (playing && !freeScroll) {
            slideElapsed += elapsed;
            const slideProgress = Math.min(1, slideElapsed / duration);
            tabs.forEach((tab, index) => {
                tab.querySelector('.pr-tab-fill').style.width = `${index === activeSlide ? slideProgress * 100 : 0}%`;
            });
            if (slideElapsed >= duration) setSlide(activeSlide === 0 ? 1 : 0);
        }
        window.requestAnimationFrame(tick);
    }

    tabs.forEach((tab, index) => tab.addEventListener('click', () => setSlide(index)));
    datePickers.forEach(datePicker => datePicker.addEventListener('change', () => {
        const nextDate = datePicker.value;
        if (!isDateValue(nextDate) || nextDate > todayDate) {
            datePicker.value = selectedDate;
            return;
        }

        const nextUrl = new URL(window.location.href);
        nextUrl.searchParams.set('date', nextDate);
        window.location.assign(nextUrl.toString());
    }));
    autoButton.addEventListener('click', () => setPlaying(!playing));
    previousSlideButton.addEventListener('click', () => setSlide(activeSlide - 1));
    nextSlideButton.addEventListener('click', () => setSlide(activeSlide + 1));
    filterButtons.forEach(button => button.addEventListener('click', () => {
        activeFilter = button.dataset.prFilter;
        expandedItemKey = null;
        updateFilters(currentData?.items || []);
        renderRows(currentData?.items || []);
        if (!freeScroll) anchorRunningItem();
    }));
    rowsContainer.addEventListener('wheel', holdScroll, { passive: true });
    rowsContainer.addEventListener('touchstart', holdScroll, { passive: true });
    rowsContainer.addEventListener('pointerdown', holdScroll, { passive: true });
    rowsContainer.addEventListener('click', event => {
        const row = event.target.closest('[data-run]');
        if (!row) return;
        const key = row.dataset.run;
        expandedItemKey = expandedItemKey === key ? null : key;
        setPlaying(false);
        renderRows(currentData?.items || []);
    });
    backToRunning.addEventListener('click', () => {
        window.clearTimeout(idleTimer);
        freeScroll = false;
        backToRunning.hidden = true;
        anchorRunningItem();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) return;
        if (pendingUpdateSource) {
            queueRealtimeRefresh({ date: selectedDate, source: pendingUpdateSource });
            return;
        }
        refresh();
    });

    const scheduleChartResize = () => window.requestAnimationFrame(resizeCharts);
    window.addEventListener('resize', scheduleChartResize);
    window.addEventListener('orientationchange', scheduleChartResize);
    const themeObserver = new MutationObserver(updateChartTheme);
    [document.body, document.documentElement].forEach(element => themeObserver.observe(element, {
        attributes: true,
        attributeFilter: ['class'],
    }));
    window.addEventListener('beforeunload', () => {
        requestController?.abort();
        window.clearTimeout(idleTimer);
        window.clearTimeout(realtimeRefreshTimer);
        window.clearInterval(pollingTimer);
        toastEntries.forEach(entry => {
            window.clearTimeout(entry.timeout);
            entry.enterAnimation?.cancel();
            entry.progressAnimation?.cancel();
        });
        toastEntries.clear();
        themeObserver.disconnect();
        if (realtimeChannel && window.Echo) window.Echo.leave(realtimeChannelName);
        realtimeConnectionHandlers.forEach(([event, handler]) => realtimeConnection?.unbind(event, handler));
        hourlyChart?.destroy();
        cumulativeChart?.destroy();
    }, { once: true });

    setConnectionStatus();
    pollingTimer = window.setInterval(refresh, pollInterval);
    window.requestAnimationFrame(tick);
    refresh();
    connectRealtime();
});
