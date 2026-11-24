import ApexCharts from 'apexcharts';
import DashboardFx from './dashboard-fx';

document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('productionRealtime');
    if (!root) return;

    const params = new URLSearchParams(window.location.search);
    const config = JSON.parse(document.getElementById('production-realtime-config').textContent);
    const dashboardFx = new DashboardFx(root, {
        confetti: Boolean(config.fx?.confetti),
        skeleton: Boolean(config.fx?.skeleton),
        soundDefault: Boolean(config.fx?.sound_default),
        soundVolume: Number(config.fx?.sound_volume ?? 0.25),
    });
    const interval = Math.max(5, Number(params.get('interval') || Math.round((config.interval || 20000) / 1000)));
    const intervalMs = interval * 1000;
    const chartIntervalMs = Math.max(2000, Math.min(8000, intervalMs / 2));
    const timezone = 'Asia/Jakarta';
    let selectedDate = params.get('date') || toDateKey(new Date());
    let manualDate = Boolean(params.get('date'));
    let activeSlide = 0;
    let activeChart = 0;
    let playing = true;
    let tv = params.get('tv') === '1';
    let hourlyChart = null;
    let hourlyAreaChart = null;
    let currentData = null;
    let liveData = null;
    let currentDowntime = null;
    let liveDowntime = null;
    let refreshTimer = null;
    let pendingScanEvent = false;
    let pollTimer = null;
    let downtimePollTimer = null;
    let datePollTimer = null;
    let relativeTimer = null;
    let minuteTimer = null;
    let downtimeTicker = null;
    let demoAutoTimer = null;
    let demoBatchTimer = null;
    let pendingDemoBatchPreviousData = null;
    let dataWatchdogTimer = null;
    let demoScanSequence = 0;
    let demoWarningMinutes = null;
    let demoActive = params.get('demo') === '1' && Boolean(config.demoEnabled);
    let demoPanelVisible = params.get('demo_panel') === '1';
    let demoPanelDismissed = false;
    let demoAutoEnabled = false;
    let demoBaseData = null;
    let demoData = null;
    let demoBaseDowntime = null;
    let demoDowntime = null;
    let demoDowntimeInitialized = false;
    let activeDowntimeStartedAt = null;
    let alertHideTimer = null;
    let selectedChartMinute = '';
    let lastBalanceDirection = null;
    let suppressNextScan = false;
    let scanWarningActive = false;
    let runningItemKey = null;
    let runningRowElement = null;
    let alertEvaluationInitialized = false;
    let scanPulseHour = null;
    let scanPulsePending = false;
    let downtimeController = null;
    let dataController = null;
    let downtimeHasLoaded = false;
    let slideFrame = null;
    let slideElapsed = 0;
    let chartElapsed = 0;
    let lastFrame = performance.now();
    let lastReceivedAt = Date.now();
    let cursorTimer = null;
    const celebratedTargets = new Set();
    const celebratedHours = new Set();
    const hourCelebrationPops = new Set();
    const slideTabs = [...document.querySelectorAll('.production-slide-tab')];
    const chartTabs = [...document.querySelectorAll('.production-chart-tab')];
    const pauseButton = document.getElementById('productionPause');
    const controlNotice = document.getElementById('productionControlNotice');
    let controlNoticeTimer = null;

    function showControlNotice(message) {
        controlNotice.textContent = message;
        controlNotice.hidden = false;
        clearTimeout(controlNoticeTimer);
        controlNoticeTimer = window.setTimeout(() => {
            controlNotice.hidden = true;
        }, 3200);
    }
    root.addEventListener('dashboardcontrolnotice', event => {
        showControlNotice(event.detail.message);
    });

    function toDateKey(date) {
        return new Intl.DateTimeFormat('en-CA', {
            timeZone: timezone,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).format(date).replace(/\//g, '-');
    }

    function formatNumber(value) {
        return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(Number(value || 0));
    }

    function createDemoFallback(data) {
        const demo = cloneData(data);
        const schedule = 500;
        const currentHour = Number(currentHourLabel().slice(0, 2));
        let cumulativePlan = 0;
        let cumulativeActual = 0;
        demo.hourly = Array.from({ length: 8 }, (_, index) => {
            const hour = 7 + index;
            const plan = schedule / 8;
            const actual = hour <= currentHour ? 0 : null;
            cumulativePlan += plan;
            cumulativeActual += actual || 0;
            return {
                hour: String(hour).padStart(2, '0') + ':00',
                plan,
                actual,
                cum_plan: cumulativePlan,
                cum_actual: cumulativeActual,
                status: actual === null ? 'gray' : 'red',
                is_current: hour === currentHour,
            };
        });
        demo.kpi = { ...demo.kpi, schedule, actual: 0, achievement: 0, remaining: schedule };
        demo.items = [{
            no: '1',
            start: '07:00',
            finish: '15:00',
            id: 'DEMO-705',
            customer: 'CUSTOMER DEMO',
            fabric: 'FLAME LAMINATE',
            color: 'BLACK',
            ft: '2',
            meter: schedule,
            roll: 1,
            actual: 0,
            progress: 0,
            status: 'Berjalan',
            remark: '',
            is_trial: false,
            is_break: false,
        }];
        demo.item_counts = { Selesai: 0, Berjalan: 1, Terlewat: 0, Terlambat: 0, Menunggu: 0, Ditunda: 0 };
        demo.missed_meters = 0;
        demo.scan_is_stale = false;
        demo.running_item = demo.items[0];
        demo.schedule_position = {
            no: '1',
            id: 'DEMO-705',
            fabric: 'FLAME LAMINATE',
            start: '07:00',
            finish: '15:00',
            is_running: true,
        };
        demo.line_status = { state: 'on-time', label: 'Sesuai jadwal' };
        demo.line_activity = { type: 'running', label: 'Sedang berjalan' };
        demo.recent_scans = [];
        demo.last_scan_minutes_ago = null;
        demo.by_customer = [{ customer: 'CUSTOMER DEMO', meter: 0 }];
        demo.shift = 'Demo';
        return demo;
    }

    function scanKey(data) {
        const scan = data?.recent_scans?.[0];
        if (!scan) return null;
        return String(scan.scan_id || [data.date, scan.time, scan.id, scan.lot, scan.qty].join('|'));
    }

    function setConnection(state) {
        const el = document.getElementById('productionConnection');
        const previousState = el.dataset.state;
        el.className = 'production-pill';
        if (state === 'polling') {
            el.classList.add('production-polling');
            el.textContent = 'Polling';
        } else if (state === 'offline') {
            el.classList.add('production-offline');
            el.textContent = 'Terputus';
        } else {
            el.classList.add('production-live');
            el.textContent = 'Realtime';
        }
        el.dataset.state = state;
        if (state === 'offline' && previousState !== 'offline') {
            dashboardFx.addEffect(el, 'fx-offline-change', 300);
        }
    }

    function updateUrl() {
        const url = new URL(window.location.href);
        url.searchParams.set('date', selectedDate);
        url.searchParams.set('interval', String(interval));
        if (tv) url.searchParams.set('tv', '1');
        else url.searchParams.delete('tv');
        window.history.replaceState({}, '', url);
    }

    async function loadData({ scanEvent = false } = {}) {
        dataController?.abort();
        const controller = new AbortController();
        const requestedDate = selectedDate;
        dataController = controller;
        try {
            const url = new URL('/dashboard/production/data', window.location.origin);
            url.searchParams.set('date', requestedDate);
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const data = await response.json();
            if (controller.signal.aborted || requestedDate !== selectedDate) return;
            liveData = data;
            lastReceivedAt = Date.now();
            if (demoActive) {
                if (!demoBaseData) {
                    const baseData = cloneData(data);
                    demoBaseData = Number(baseData.kpi.schedule) > 0
                        ? baseData
                        : createDemoFallback(baseData);
                    demoData = cloneData(demoBaseData);
                    currentData = demoData;
                    initializeDemo();
                    renderData(demoData, { initial: true, source: 'demo' });
                }
                document.getElementById('productionDataBanner').hidden = true;
                dashboardFx.finishSkeleton();
                return;
            }

            const previousData = currentData;
            const changedScan = Boolean(
                previousData
                && previousData.date === data.date
                && scanKey(previousData) !== scanKey(data)
            );
            currentData = data;
            renderData(data, {
                previousData,
                initial: !previousData,
                isNewScan: changedScan && !suppressNextScan,
                source: scanEvent ? 'scan' : 'live',
            });
            suppressNextScan = false;
            document.getElementById('productionDataBanner').hidden = true;
            dashboardFx.finishSkeleton();
        } catch (error) {
            if (error.name === 'AbortError') return;
            console.error('Gagal memuat Production Realtime', error);
            document.getElementById('productionDataBanner').hidden = false;
            setConnection('offline');
            dashboardFx.finishSkeleton();
        } finally {
            if (dataController === controller) dataController = null;
        }
    }

    async function loadDowntime() {
        downtimeController?.abort();
        const controller = new AbortController();
        const requestedDate = selectedDate;
        downtimeController = controller;

        try {
            const url = new URL(config.downtimeUrl, window.location.origin);
            url.searchParams.set('tanggal', requestedDate);
            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const data = await response.json();
            if (controller.signal.aborted || requestedDate !== selectedDate) return;
            liveDowntime = data;
            if (demoActive) {
                if (!demoBaseDowntime) {
                    demoBaseDowntime = JSON.parse(JSON.stringify(data));
                    demoDowntime = JSON.parse(JSON.stringify(data));
                }
                if (!demoDowntimeInitialized) {
                    renderDowntime(demoDowntime, { initial: true });
                    demoDowntimeInitialized = true;
                }
                downtimeHasLoaded = true;
                return;
            }
                renderDowntime(data, { initial: !downtimeHasLoaded });
            downtimeHasLoaded = true;
            document.getElementById('productionDowntimeError').hidden = true;
        } catch (error) {
            if (error.name === 'AbortError') return;
            console.error('Gagal memuat downtime Production Realtime', error);
            const errorElement = document.getElementById('productionDowntimeError');
            errorElement.textContent = 'Gagal memuat data downtime.';
            errorElement.hidden = false;
            if (!downtimeHasLoaded) {
                document.querySelector('[data-downtime-loading]').hidden = true;
            }
        }
    }

    function scheduleRefresh() {
        pendingScanEvent = true;
        clearTimeout(refreshTimer);
        if (document.hidden) return;
        refreshTimer = setTimeout(() => {
            const scanEvent = pendingScanEvent;
            pendingScanEvent = false;
            loadData({ scanEvent });
        }, dashboardFx.config.thresholds.scanBatchMs);
    }

    function isDark() {
        return document.body.classList.contains('dark') || document.documentElement.classList.contains('dark');
    }

    function chartAnimations() {
        return {
            enabled: dashboardFx.mode === 'full' && !document.hidden,
            easing: 'easeinout',
            speed: dashboardFx.config.durations.countUp,
            animateGradually: { enabled: false },
            dynamicAnimation: { speed: dashboardFx.config.durations.countUp },
        };
    }

    function currentHourLabel() {
        const parts = new Intl.DateTimeFormat('en-GB', {
            timeZone: timezone,
            hour: '2-digit',
            hourCycle: 'h23',
        }).formatToParts(new Date());
        const hour = parts.find(part => part.type === 'hour')?.value || '00';
        return hour + ':00';
    }

    function currentMinuteOfDay() {
        const parts = new Intl.DateTimeFormat('en-GB', {
            timeZone: timezone,
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        }).formatToParts(new Date());
        const hour = Number(parts.find(part => part.type === 'hour')?.value || 0);
        const minute = Number(parts.find(part => part.type === 'minute')?.value || 0);
        return hour * 60 + minute;
    }

    function timestampMinuteOfDay(value) {
        if (!value) return null;
        const source = String(value);
        const date = new Date(source.includes('T') ? source : source.replace(' ', 'T') + '+07:00');
        if (Number.isNaN(date.getTime())) return null;
        const parts = new Intl.DateTimeFormat('en-GB', {
            timeZone: timezone,
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        }).formatToParts(date);
        const hour = Number(parts.find(part => part.type === 'hour')?.value);
        const minute = Number(parts.find(part => part.type === 'minute')?.value);
        return Number.isFinite(hour) && Number.isFinite(minute) ? hour * 60 + minute : null;
    }

    function currentTimeLabel() {
        return new Intl.DateTimeFormat('id-ID', {
            timeZone: timezone,
            hour: '2-digit',
            minute: '2-digit',
        }).format(new Date());
    }

    function currentHourAnnotation(data) {
        if (data.date !== toDateKey(new Date())) return [];
        const hour = currentHourLabel();
        const index = data.hourly.findIndex(row => row.hour === hour);
        if (index < 0) return [];
        const nextHour = data.hourly[index + 1]?.hour;

        return [{
            x: hour,
            ...(nextHour ? { x2: nextHour } : {}),
            borderColor: '#465fff',
            borderDash: 4,
            fillColor: '#465fff',
            opacity: 0.06,
            label: {
                text: 'Sekarang ' + currentTimeLabel(),
                position: 'top',
                orientation: 'horizontal',
                offsetY: 0,
                style: {
                    background: '#465fff',
                    color: '#fff',
                    fontWeight: 700,
                    cssClass: 'production-current-hour-label',
                },
            },
        }];
    }

    function celebratedHourAnnotations(data) {
        return [...celebratedHours]
            .filter(key => key.startsWith(data.date + '|'))
            .map(key => {
                const hour = key.slice(data.date.length + 1);
                const row = data.hourly.find(item => item.hour === hour);
                return row ? {
                    x: row.hour,
                    y: row.actual ?? row.plan,
                    seriesIndex: 1,
                    marker: {
                        size: 4,
                        fillColor: '#12b76a',
                        strokeColor: '#fff',
                        radius: 2,
                        cssClass: hourCelebrationPops.has(key) ? 'fx-hour-check-pop' : '',
                    },
                    label: {
                        text: '✓',
                        borderColor: '#abefc6',
                        offsetY: -24,
                        style: { background: '#ecfdf3', color: '#027a48', fontSize: '10px' },
                    },
                } : null;
            })
            .filter(Boolean);
    }

    function scanPulseAnnotations(data) {
        if (!scanPulseHour) return [];
        const row = data.hourly.find(item => item.hour === scanPulseHour);
        if (!row || row.actual === null) return [];
        return [{
            x: row.hour,
            y: row.actual,
            seriesIndex: 1,
            marker: { size: 8, fillColor: 'transparent', strokeColor: '#12b76a', strokeWidth: 2 },
            label: { text: '' },
        }];
    }

    function renderMetric(element, from, to, formatter, animate, delay = 0) {
        const update = () => {
            if (animate && from !== to) dashboardFx.countUp(element, from, to, formatter);
            else element.textContent = formatter(to);
        };
        if (animate && delay > 0) dashboardFx.schedule(update, delay);
        else update();
    }

    function renderKpi(data, context = {}) {
        const schedule = Number(data.kpi.schedule) || 0;
        const actual = Number(data.kpi.actual) || 0;
        const hasSchedule = schedule > 0;
        const balance = actual - schedule;
        const previous = context.previousData;
        const previousSchedule = Number(previous?.kpi?.schedule) || 0;
        const previousActual = Number(previous?.kpi?.actual) || 0;
        const previousBalance = previousActual - previousSchedule;
        const achievementValue = data.kpi.achievement === null ? 0 : Number(data.kpi.achievement) || 0;
        const previousAchievement = Number(previous?.kpi?.achievement) || 0;
        const animate = Boolean(
            previous
            && previous.date === data.date
            && dashboardFx.canCountUp()
            && (context.isNewScan || context.eventType || actual !== previousActual),
        );
        const countDelay = context.isNewScan ? 200 : 0;
        const actualElement = document.getElementById('productionActual');
        const balanceEl = document.getElementById('productionDelta');
        const balanceCard = document.getElementById('productionDeltaCard');
        const achievementCard = document.getElementById('productionAchievementCard');
        const achievement = document.getElementById('productionAchievement');

        renderMetric(
            document.getElementById('productionSchedule'),
            previousSchedule,
            schedule,
            value => hasSchedule ? formatNumber(value) + ' M' : '-',
            animate && schedule !== previousSchedule,
            countDelay,
        );
        renderMetric(
            actualElement,
            previousActual,
            actual,
            value => hasSchedule ? formatNumber(value) + ' M' : '-',
            animate && actual !== previousActual,
            countDelay,
        );
        renderMetric(
            achievement,
            previousAchievement,
            achievementValue,
            value => hasSchedule && data.kpi.achievement !== null ? formatNumber(value) + '%' : '-',
            animate && achievementValue !== previousAchievement,
            countDelay,
        );
        document.getElementById('productionAchievementBar').style.transform =
            'scaleX(' + (hasSchedule ? Math.min(100, achievementValue) / 100 : 0) + ')';
        document.getElementById('productionShift').textContent = data.shift;
        achievementCard.classList.remove('quality-live-green', 'quality-live-red', 'quality-live-amber');
        achievementCard.classList.add(!hasSchedule
            ? 'quality-live-amber'
            : achievementValue >= dashboardFx.config.thresholds.achievementGreen
                ? 'quality-live-green'
                : achievementValue >= dashboardFx.config.thresholds.achievementAmber
                    ? 'quality-live-amber'
                    : 'quality-live-red');

        balanceEl.className = 'kpi-num';
        balanceCard.classList.remove('quality-live-green', 'quality-live-red', 'quality-live-amber');
        if (!hasSchedule) {
            balanceEl.textContent = '-';
            document.getElementById('productionAchievementBar').style.transform = 'scaleX(0)';
            balanceCard.classList.add('quality-live-amber');
            return;
        }

        renderMetric(
            balanceEl,
            previousBalance,
            balance,
            value => formatNumber(value) + ' M',
            animate && balance !== previousBalance,
            countDelay,
        );
        if (balance < 0) balanceEl.classList.add('neg');
        if (balance > 0) balanceEl.classList.add('pos');
        balanceCard.classList.add(balance < 0 ? 'quality-live-red' : 'quality-live-green');
        const direction = Math.sign(balance);
        if (animate && direction !== 0 && lastBalanceDirection !== null && direction !== lastBalanceDirection) {
            dashboardFx.showDirection(balanceCard, direction);
        }
        if (direction !== 0) lastBalanceDirection = direction;
        if (context.isNewScan && actual > previousActual) {
            dashboardFx.schedule(() => {
                dashboardFx.showDeltaChip(actualElement.parentElement, '+' + formatNumber(actual - previousActual) + ' M');
                dashboardFx.flashValue(actualElement, 'up');
            }, 200);
        }
        if (animate && achievementValue > previousAchievement) {
            dashboardFx.flashValue(achievementCard, 'up');
        }
    }

    function hourlyChartOptions(data) {
        const categories = data.hourly.map(row => row.hour);
        const plans = data.hourly.map(row => row.plan);
        const actual = data.hourly.map(row => row.actual);

        return {
            chart: {
                type: 'bar',
                height: '100%',
                fontFamily: 'Outfit, sans-serif',
                toolbar: { show: false },
                background: 'transparent',
                animations: chartAnimations(),
            },
            theme: { mode: isDark() ? 'dark' : 'light' },
            series: [
                { name: 'Schedule', data: plans },
                { name: 'Aktual', data: actual },
            ],
            colors: ['#465fff', '#12b76a'],
            plotOptions: {
                bar: {
                    borderRadius: 5,
                    borderRadiusApplication: 'end',
                    dataLabels: { position: 'top' },
                },
            },
            dataLabels: {
                enabled: true,
                offsetY: -18,
                style: {
                    colors: [isDark() ? '#f2f4f7' : '#344054'],
                    fontSize: '11px',
                    fontWeight: 600,
                },
                background: { enabled: false },
                formatter: value => Number(value) > 0 ? formatNumber(value) : '',
            },
            grid: {
                borderColor: isDark() ? '#1f2a37' : '#eaecf0',
                padding: { left: 0, right: 0, top: 18 },
            },
            xaxis: {
                categories,
                labels: { style: { colors: isDark() ? '#98a2b3' : '#667085', fontSize: '14px' } },
            },
            yaxis: {
                title: { text: 'Meter', style: { color: isDark() ? '#98a2b3' : '#667085' } },
                labels: { formatter: value => formatNumber(value) },
            },
            legend: {
                position: 'top',
                horizontalAlign: 'right',
                floating: true,
                offsetY: -24,
                labels: { colors: isDark() ? '#98a2b3' : '#667085' },
            },
            tooltip: {
                shared: true,
                intersect: false,
                y: { formatter: value => formatNumber(value) + ' M' },
            },
            annotations: {
                xaxis: currentHourAnnotation(data),
                points: [...celebratedHourAnnotations(data), ...scanPulseAnnotations(data)],
            },
        };
    }

    function hourlyAreaChartOptions(data) {
        return {
            chart: {
                type: 'area',
                height: '100%',
                fontFamily: 'Outfit, sans-serif',
                toolbar: { show: false },
                background: 'transparent',
                animations: chartAnimations(),
            },
            theme: { mode: isDark() ? 'dark' : 'light' },
            series: [
                { name: 'Schedule per Jam', data: data.hourly.map(row => row.plan) },
                { name: 'Aktual per Jam', data: data.hourly.map(row => row.actual) },
            ],
            colors: ['#465fff', '#12b76a'],
            dataLabels: { enabled: false },
            stroke: { width: [2, 2.5], curve: 'smooth' },
            fill: { type: 'solid', opacity: 0.24 },
            markers: { size: 0, hover: { size: 4 } },
            grid: { borderColor: isDark() ? '#1f2a37' : '#eaecf0' },
            xaxis: {
                categories: data.hourly.map(row => row.hour),
                labels: { style: { colors: isDark() ? '#98a2b3' : '#667085', fontSize: '14px' } },
            },
            yaxis: {
                title: { text: 'Meter per Jam', style: { color: isDark() ? '#98a2b3' : '#667085' } },
                labels: { formatter: value => formatNumber(value) },
            },
            annotations: { xaxis: currentHourAnnotation(data) },
            legend: {
                position: 'top',
                horizontalAlign: 'right',
                floating: true,
                offsetY: -24,
                labels: { colors: isDark() ? '#98a2b3' : '#667085' },
            },
            tooltip: { shared: true, intersect: false, y: { formatter: value => formatNumber(value) + ' M' } },
        };
    }

    function renderCharts(data, context = {}) {
        if (!data.hourly.length) {
            document.getElementById('productionChartError').hidden = false;
            document.getElementById('productionChartError').textContent = 'Belum ada jam produksi untuk schedule ini.';
            return;
        }
        document.getElementById('productionChartError').hidden = true;
        if (!hourlyChart) {
            hourlyChart = new ApexCharts(document.getElementById('productionHourlyChart'), hourlyChartOptions(data));
            hourlyChart.render().catch(error => {
                console.error(error);
                document.getElementById('productionChartError').hidden = false;
                document.getElementById('productionChartError').textContent = 'Grafik per jam gagal dimuat.';
            });
        } else {
            const options = hourlyChartOptions(data);
            const previousSeries = context.previousData?.hourly?.map(row => [row.plan, row.actual]) || [];
            const nextSeries = data.hourly.map(row => [row.plan, row.actual]);
            if (JSON.stringify(previousSeries) !== JSON.stringify(nextSeries)) {
                hourlyChart.updateSeries(options.series, dashboardFx.mode === 'full' && !document.hidden)
                    .catch(error => console.error('Gagal memperbarui grafik per jam', error));
            }
            hourlyChart.updateOptions({ annotations: options.annotations }, false, false, false)
                .catch(error => console.error('Gagal memperbarui penanda grafik per jam', error));
        }
        if (!hourlyAreaChart) {
            hourlyAreaChart = new ApexCharts(
                document.getElementById('productionHourlyAreaChart'),
                hourlyAreaChartOptions(data),
            );
            hourlyAreaChart.render().catch(error => {
                console.error(error);
                document.getElementById('productionChartError').hidden = false;
                document.getElementById('productionChartError').textContent = 'Grafik area per jam gagal dimuat.';
            });
        } else {
            const options = hourlyAreaChartOptions(data);
            const previousSeries = context.previousData?.hourly?.map(row => [row.plan, row.actual]) || [];
            const nextSeries = data.hourly.map(row => [row.plan, row.actual]);
            if (JSON.stringify(previousSeries) !== JSON.stringify(nextSeries)) {
                hourlyAreaChart.updateSeries(options.series, dashboardFx.mode === 'full' && !document.hidden)
                    .catch(error => console.error('Gagal memperbarui grafik area per jam', error));
            }
            hourlyAreaChart.updateOptions({ annotations: options.annotations }, false, false, false)
                .catch(error => console.error('Gagal memperbarui penanda grafik area per jam', error));
        }
    }

    function updateCurrentAnnotations() {
        if (!currentData) return;
        const annotations = {
            xaxis: currentHourAnnotation(currentData),
            points: [...celebratedHourAnnotations(currentData), ...scanPulseAnnotations(currentData)],
        };
        const hourlyAreaAnnotations = { xaxis: annotations.xaxis };
        const hourlyUpdate = hourlyChart?.updateOptions({ annotations }, false, false, false);
        if (scanPulsePending && hourlyUpdate) {
            scanPulsePending = false;
            hourlyUpdate.then(() => {
                if (!scanPulseHour || !dashboardFx.isFull()) return;
                const markers = document.querySelectorAll('#productionHourlyChart .apexcharts-point-annotations circle');
                const marker = markers[markers.length - 1];
                if (marker) dashboardFx.addEffect(marker, 'fx-apex-ping', dashboardFx.config.durations.ping);
            }).catch(error => console.error('Gagal memperbarui penanda grafik per jam', error));
        } else {
            hourlyUpdate?.catch(error => console.error('Gagal memperbarui penanda grafik per jam', error));
        }
        hourlyAreaChart?.updateOptions({ annotations: hourlyAreaAnnotations }, false, false, false)
            .catch(error => console.error('Gagal memperbarui penanda grafik area per jam', error));
    }

    function renderActiveChart() {
        if (!currentData?.hourly.length) return;

        const chartElement = document.getElementById(
            activeChart === 0 ? 'productionHourlyChart' : 'productionHourlyAreaChart',
        );
        const previousChart = activeChart === 0 ? hourlyChart : hourlyAreaChart;
        const options = activeChart === 0
            ? hourlyChartOptions(currentData)
            : hourlyAreaChartOptions(currentData);
        const chart = new ApexCharts(chartElement, options);

        previousChart?.destroy();
        if (activeChart === 0) hourlyChart = chart;
        else hourlyAreaChart = chart;

        chart.render().catch(error => {
            console.error('Gagal menganimasikan grafik Production Realtime', error);
            document.getElementById('productionChartError').hidden = false;
            document.getElementById('productionChartError').textContent =
                activeChart === 0 ? 'Grafik per jam gagal dimuat.' : 'Grafik area per jam gagal dimuat.';
        });
    }

    root.addEventListener('dashboardfxchange', () => {
        if (dashboardFx.mode !== 'full') {
            scanPulseHour = null;
            scanPulsePending = false;
            hourCelebrationPops.clear();
        }
        if (dashboardFx.mode === 'off' && currentData) renderKpi(currentData);
        updateAlertStatus();
        const animations = chartAnimations();
        hourlyChart?.updateOptions({ chart: { animations } }, false, false, false)
            .catch(error => console.error('Gagal mengubah animasi grafik per jam', error));
        hourlyAreaChart?.updateOptions({ chart: { animations } }, false, false, false)
            .catch(error => console.error('Gagal mengubah animasi grafik area per jam', error));
        updateCurrentAnnotations();
    });

    function relativeScanLabel(epoch) {
        const minutes = Math.max(0, Math.floor((Date.now() - epoch) / 60000));
        if (minutes < 1) return 'baru saja';
        if (minutes < 60) return minutes + ' mnt lalu';
        const hours = Math.floor(minutes / 60);
        if (hours < 24) return hours + ' jam lalu';
        return Math.floor(hours / 24) + ' hari lalu';
    }

    function updateRelativeScanLabels() {
        document.querySelectorAll('.production-recent-relative').forEach(label => {
            label.textContent = relativeScanLabel(Number(label.dataset.epoch));
        });
    }

    function renderRecent(data, context = {}) {
        const el = document.getElementById('productionRecentScans');
        const count = document.getElementById('productionRecentCount');
        el.replaceChildren();
        count.textContent = data.recent_scans.length + ' scan terbaru';
        if (!data.recent_scans.length) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 5;
            cell.className = 'production-recent-empty';
            cell.textContent = 'Belum ada data produksi FG';
            row.appendChild(cell);
            el.appendChild(row);

            return;
        }

        data.recent_scans.forEach((scan, index) => {
            const row = document.createElement('tr');
            row.className = index === 0 && context.isNewScan ? 'is-new' : '';

            const timeCell = document.createElement('td');
            timeCell.className = 'production-recent-time';
            timeCell.textContent = scan.time || '-';
            const relative = document.createElement('small');
            relative.className = 'production-recent-relative';
            const epoch = new Date(data.date + 'T' + (scan.time || '00:00:00') + '+07:00').getTime();
            relative.dataset.epoch = String(epoch);
            relative.textContent = relativeScanLabel(epoch);
            timeCell.appendChild(relative);
            row.appendChild(timeCell);

            const itemCell = document.createElement('td');
            itemCell.className = 'production-recent-item';
            const itemId = document.createElement('strong');
            itemId.textContent = scan.id || '-';
            const lot = document.createElement('small');
            lot.textContent = scan.lot ? 'Lot ' + scan.lot : 'Lot -';
            itemCell.append(itemId, lot);
            row.appendChild(itemCell);

            const customer = document.createElement('td');
            customer.className = 'production-recent-truncate';
            customer.textContent = scan.customer || 'Tidak diketahui';
            customer.title = customer.textContent;
            row.appendChild(customer);

            const productInfo = [scan.fabric, scan.color, scan.ft ? 'FT ' + scan.ft : '']
                .filter(Boolean)
                .join(' · ');
            const productCell = document.createElement('td');
            productCell.className = 'production-recent-truncate production-recent-product';
            productCell.textContent = productInfo || '-';
            productCell.title = productCell.textContent;
            row.appendChild(productCell);

            const actualCell = document.createElement('td');
            actualCell.className = 'production-recent-actual';
            const actual = document.createElement('strong');
            actual.textContent = formatNumber(scan.qty) + ' M';
            actualCell.appendChild(actual);
            row.appendChild(actualCell);

            el.appendChild(row);
        });
    }

    function renderDowntime(data, context = {}) {
        if (!Array.isArray(data.items) || !data.factor_totals || typeof data.factor_totals !== 'object') {
            throw new Error('Format data downtime tidak valid.');
        }
        const previousDowntime = currentDowntime;
        const runningDowntime = data.items.find(item => !item.end && item.duration === null) || null;
        currentDowntime = runningDowntime;
        if (runningDowntime) {
            const date = runningDowntime.tanggal || data.tanggal || toDateKey(new Date());
            activeDowntimeStartedAt = new Date(date + 'T' + (runningDowntime.start || '00:00') + ':00+07:00').getTime();
        } else {
            activeDowntimeStartedAt = null;
        }
        if (!context.initial && !previousDowntime && runningDowntime && !demoActive) {
            dashboardFx.playSound('downtime');
        }

        const dateElement = document.getElementById('productionDowntimeDate');
        dateElement.textContent = data.tanggal
            ? new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeZone: timezone })
                .format(new Date(data.tanggal + 'T00:00:00'))
            : 'Tanggal tidak tersedia';
        document.getElementById('productionDowntimeTotal').textContent =
            formatNumber(data.total_duration_minutes) + ' mnt';
        document.getElementById('productionDowntimeCount').textContent =
            formatNumber(data.incident_count) + ' kejadian';

        const factors = document.getElementById('productionDowntimeFactors');
        factors.replaceChildren();
        Object.entries(data.factor_totals)
            .filter(([, minutes]) => Number(minutes) > 0)
            .forEach(([factor, minutes]) => {
                const badge = document.createElement('span');
                badge.className = 'production-downtime-factor';
                badge.dataset.factor = factor;
                badge.textContent = factor + ': ' + formatNumber(minutes) + ' mnt';
                factors.appendChild(badge);
            });

        const list = document.getElementById('productionDowntimeList');
        list.replaceChildren();
        if (!data.items.length) {
            const empty = document.createElement('p');
            empty.className = 'production-downtime-state';
            empty.textContent = 'Belum ada downtime pada tanggal ini';
            list.appendChild(empty);
            updateAlertStatus();
            return;
        }

        data.items.forEach(item => {
            const machine = String(item.machine || '-');
            const factor = String(item.faktor_4m1e || '');
            const timeLabel = (item.start || '--:--') + '-' + (item.end || '--:--');
            const status = item.duration === null
                ? (item.end ? 'durasi belum tersedia' : 'downtime masih berlangsung')
                : 'berhenti selama ' + formatNumber(item.duration) + ' menit';
            const dateLabel = item.tanggal
                ? new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeZone: timezone })
                    .format(new Date(item.tanggal + 'T00:00:00'))
                : '-';
            const article = document.createElement('article');
            article.className = 'production-downtime-item';
            article.dataset.running = String(item === runningDowntime);
            article.setAttribute('role', 'listitem');
            article.innerHTML =
                '<span class="production-downtime-avatar-wrap">' +
                    '<span class="production-downtime-avatar" aria-hidden="true">' +
                        escapeHtml(machine.trim().slice(0, 2).toUpperCase() || '?') +
                    '</span>' +
                    '<span class="production-downtime-dot" data-factor="' + escapeHtml(factor) + '" aria-hidden="true"></span>' +
                '</span>' +
                '<div class="production-downtime-item-content">' +
                    '<p class="production-downtime-item-heading">' +
                        '<strong>' + escapeHtml(machine) + '</strong>' +
                        '<span data-downtime-status>' + escapeHtml(status) + '</span>' +
                        (factor
                            ? '<span class="production-downtime-factor-badge" data-factor="' +
                                escapeHtml(factor) + '">' + escapeHtml(factor) + '</span>'
                            : '') +
                    '</p>' +
                    '<p class="production-downtime-item-time">' +
                        escapeHtml(dateLabel) + ' · ' + escapeHtml(timeLabel) +
                    '</p>' +
                    '<p class="production-downtime-item-problem">Problem: ' +
                        escapeHtml(item.problem || '-') + '</p>' +
                '</div>';
            list.appendChild(article);
        });
        updateDowntimeDuration();
        updateAlertStatus();
    }

    function updateDowntimeDuration() {
        if (!currentDowntime || activeDowntimeStartedAt === null) return;
        const totalSeconds = Math.max(0, Math.floor((Date.now() - activeDowntimeStartedAt) / 1000));
        const minutes = Math.floor(totalSeconds / 60);
        const seconds = String(totalSeconds % 60).padStart(2, '0');
        const status = document.querySelector('[data-running="true"] [data-downtime-status]');
        if (status) status.textContent =
            'downtime berlangsung ' + formatNumber(minutes) + ' menit ' + seconds + ' detik';
    }

    function hideAlertChip() {
        const chip = document.getElementById('productionAlertChip');
        dashboardFx.clearSecondaryLoop(chip);
        if (chip.hidden) return;
        clearTimeout(alertHideTimer);
        if (dashboardFx.mode === 'off' || document.hidden) {
            chip.hidden = true;
            chip.classList.remove('fx-alert-exit', 'fx-warning-loop', 'fx-downtime-loop');
            return;
        }
        chip.classList.add('fx-alert-exit');
        alertHideTimer = setTimeout(() => {
            chip.hidden = true;
            chip.classList.remove('fx-alert-exit');
        }, 300);
    }

    function updateAlertStatus() {
        const chip = document.getElementById('productionAlertChip');
        const isCurrentDate = currentData?.date === toDateKey(new Date());
        const staleMinutes = demoWarningMinutes !== null
            ? demoWarningMinutes
            : currentData?.last_scan_minutes_ago;
        let nextState = '';

        if (currentDowntime) {
            const totalSeconds = activeDowntimeStartedAt === null
                ? 0
                : Math.max(0, Math.floor((Date.now() - activeDowntimeStartedAt) / 1000));
            const minutes = Math.floor(totalSeconds / 60);
            const seconds = String(totalSeconds % 60).padStart(2, '0');
            chip.textContent = 'Sedang downtime · ' + formatNumber(minutes) + ':' + seconds;
            nextState = 'downtime';
        } else if (isCurrentDate && (staleMinutes === null || Number(staleMinutes) >= dashboardFx.config.thresholds.staleScanMinutes)) {
            chip.textContent = staleMinutes === null
                ? 'Belum ada scan hari ini'
                : 'Belum ada scan ' + formatNumber(staleMinutes) + ' menit';
            nextState = 'warning';
        }

        if (!nextState) {
            scanWarningActive = false;
            hideAlertChip();
            if (runningRowElement) dashboardFx.setSecondaryLoop(runningRowElement, 'fx-running-loop');
            return;
        }

        clearTimeout(alertHideTimer);
        chip.hidden = false;
        chip.classList.remove('fx-alert-exit', 'fx-warning-loop', 'fx-downtime-loop');
        if (nextState === 'warning') {
            if (!scanWarningActive && alertEvaluationInitialized && !demoActive) dashboardFx.playSound('warning');
            scanWarningActive = true;
            dashboardFx.setSecondaryLoop(chip, 'fx-warning-loop');
        } else {
            scanWarningActive = false;
            dashboardFx.setSecondaryLoop(chip, 'fx-downtime-loop');
        }
        alertEvaluationInitialized = true;
    }

    function scheduleItemKey(item) {
        return [item.no, item.id, item.start, item.finish].join('|');
    }

    function scrollToScheduleAnchor() {
        const scroller = document.getElementById('productionTableScroller');
        if (!scroller || !runningRowElement) return;

        const scrollerRect = scroller.getBoundingClientRect();
        const rowRect = runningRowElement.getBoundingClientRect();
        const centeredTop = scroller.scrollTop + rowRect.top - scrollerRect.top
            - (scroller.clientHeight - rowRect.height) / 2;
        const maxTop = Math.max(0, scroller.scrollHeight - scroller.clientHeight);
        scroller.scrollTo({
            top: Math.min(maxTop, Math.max(0, centeredTop)),
            behavior: 'smooth',
        });
    }

    function renderTable(data, context = {}) {
        const body = document.getElementById('productionItemBody');
        const previousItems = new Map(
            (context.previousData?.items || []).map(item => [scheduleItemKey(item), item]),
        );
        const previousRunningKey = runningItemKey;
        let nextRunningKey = null;
        let nextRunningRow = null;
        body.replaceChildren();
        data.items.forEach(item => {
            const key = scheduleItemKey(item);
            const previousItem = previousItems.get(key);
            const tr = document.createElement('tr');
            tr.dataset.itemKey = key;
            if (item.is_running) {
                tr.classList.add('is-running');
                tr.classList.add('is-sequence-active');
                nextRunningKey = key;
                nextRunningRow = tr;
            } else if (item.status === 'Selesai') {
                tr.classList.add('is-sequence-complete');
            } else if (item.status === 'Terlewat') {
                tr.classList.add('is-missed');
            } else if (item.status === 'Terlambat') {
                tr.classList.add('is-late');
            } else if (item.status === 'Menunggu' && !item.is_break) {
                tr.classList.add('is-waiting');
            }
            if (item.is_schedule_now && !item.is_running) tr.classList.add('is-schedule-position');
            if (item.is_break) tr.classList.add('is-break');

            const displayStatus = item.status;
            const statusClass = 'production-status-' + displayStatus.toLowerCase().replaceAll(' ', '-');
            const progress = Math.round((item.progress || 0) * 100);
            const progressChanged = previousItem
                && Number(previousItem.progress) !== Number(item.progress)
                && dashboardFx.isFull();
            const progressStart = progressChanged ? 0 : progress / 100;
            const displayStatusText = displayStatus === 'Selesai' ? '✓ ' + displayStatus : displayStatus;
            const scheduleNote = item.is_schedule_now
                ? (item.is_running
                    ? item.schedule_note
                    : 'Jadwal sekarang ' + (data.schedule_now_time || '') + ' · ' + item.schedule_note)
                : '';
            const timeDetails = [
                scheduleNote
                    ? '<small class="production-table-time-note' + (item.is_running ? '' : ' is-schedule-mismatch')
                        + '">' + escapeHtml(scheduleNote) + '</small>'
                    : '',
                item.is_running && item.late_by
                    ? '<small class="production-table-time-note production-late-note">Lewat jadwal '
                        + escapeHtml(item.late_by) + '</small>'
                    : '',
                item.status === 'Terlewat'
                    ? '<small class="production-table-time-note production-missed-note">kurang '
                        + escapeHtml(formatNumber(Math.max(0, (Number(item.meter) || 0) - (Number(item.actual) || 0))))
                        + ' M</small>'
                    : '',
            ].filter(Boolean).join('');
            const estimateTag = item.is_estimated
                ? '<small class="production-estimate-tag" title="Belum ada scan hari ini">perkiraan</small>'
                : '';
            const cells = [
                item.no,
                '<span>' + escapeHtml(item.start + '–' + item.finish) + '</span>' + timeDetails,
                item.is_trial ? '<span class="production-status production-status-trial">TRIAL</span>' : escapeHtml(item.id),
                escapeHtml(item.customer),
                escapeHtml(item.fabric),
                escapeHtml(item.color),
                escapeHtml(item.ft),
                formatNumber(item.meter),
                formatNumber(item.actual),
                '<div class="production-progress-cell"><span><i style="transform:scaleX(' + progressStart + ')"></i></span><span>' + progress + '%</span></div>',
                '<span class="production-status ' + statusClass + '">' + escapeHtml(displayStatusText) + '</span>'
                    + estimateTag,
            ];
            cells.forEach((html, index) => {
                const td = document.createElement('td');
                const content = document.createElement('span');
                content.className = 'production-table-cell-content';
                content.innerHTML = typeof html === 'string' ? html : escapeHtml(html);
                td.appendChild(content);
                tr.appendChild(td);
            });
            if (item.is_break) {
                tr.innerHTML =
                    '<td></td><td>' + escapeHtml(item.start + '–' + item.finish) +
                    '</td><td colspan="9">' + escapeHtml(item.remark || 'BREAK') + '</td>';
            }
            if (previousItem && previousItem.status !== item.status) {
                if (item.status === 'Selesai') {
                    dashboardFx.addEffect(tr, 'fx-complete', 1000);
                    dashboardFx.addEffect(tr.querySelector('.production-status'), 'fx-badge-pop', 300);
                    if (context.eventType !== 'target') dashboardFx.playSound('complete');
                } else if (item.status === 'Terlambat') {
                    dashboardFx.addEffect(tr.querySelector('.production-status'), 'fx-late-badge', 300);
                }
            }
            body.appendChild(tr);
            if (progressChanged) {
                requestAnimationFrame(() => {
                    if (!document.hidden) {
                        const bar = tr.querySelector('.production-progress-cell i');
                        if (bar) bar.style.transform = 'scaleX(' + (progress / 100) + ')';
                    }
                });
            }
        });

        const anchorChanged = previousRunningKey !== nextRunningKey;
        runningItemKey = nextRunningKey;
        runningRowElement = nextRunningRow;
        if (activeSlide === 1 && anchorChanged) requestAnimationFrame(scrollToScheduleAnchor);

        const counts = data.item_counts;
        const countChips = [
            '<span>Selesai ' + counts.Selesai + '</span>',
            '<span>Berjalan ' + counts.Berjalan + '</span>',
            '<span class="production-missed-count">Terlewat ' + counts.Terlewat + ' · '
                + formatNumber(data.missed_meters || 0) + ' M</span>',
            '<span>Terlambat ' + counts.Terlambat + '</span>',
            '<span>Menunggu ' + counts.Menunggu + '</span>',
        ];
        if (counts.Ditunda > 0) countChips.push('<span>Ditunda ' + counts.Ditunda + '</span>');
        document.getElementById('productionItemCounts').innerHTML =
            countChips.join('');
    }

    function renderProductionPosition(data) {
        const status = data.line_status || { state: 'empty', label: 'Posisi produksi tidak tersedia' };
        const lineStatusElements = [
            document.getElementById('productionLineStatus'),
            document.getElementById('productionLineStatusCard'),
        ];
        lineStatusElements.forEach(element => {
            element.textContent = status.label;
            element.dataset.state = status.state;
        });

        const runningItem = data.running_item || data.items.find(item => item.is_running) || null;
        const runningStatus = document.getElementById('productionRunningStatus');
        const runningLabel = document.getElementById('productionRunningItem');
        const progressTrack = document.querySelector('.production-running-progress');
        const progressFill = document.getElementById('productionRunningProgress');
        const lateTag = document.getElementById('productionRunningLate');
        const estimateTag = document.getElementById('productionRunningEstimate');
        const staleScanTag = document.getElementById('productionLastScanStale');
        const missedSummary = document.getElementById('productionMissedSummary');
        const scheduledItem = document.getElementById('productionScheduledItem');

        if (runningItem) {
            const itemLabel = runningItem.fabric || runningItem.id || '-';
            const progress = Math.max(0, Math.min(100, Math.round((Number(runningItem.progress) || 0) * 100)));
            runningStatus.textContent = 'Berjalan';
            runningStatus.className = 'production-status production-status-berjalan';
            runningLabel.textContent = 'No ' + runningItem.no + ' · ' + itemLabel
                + ' · ' + runningItem.start + '-' + runningItem.finish;
            lateTag.hidden = !runningItem.late_by;
            lateTag.textContent = runningItem.late_by ? 'Lewat jadwal ' + runningItem.late_by : '';
            estimateTag.hidden = !runningItem.is_estimated;
            progressTrack.setAttribute('aria-valuenow', String(progress));
            progressFill.style.transform = 'scaleX(' + (progress / 100) + ')';
        } else {
            const activity = data.line_activity || { type: 'waiting', label: 'Menunggu item berikutnya' };
            runningStatus.textContent = activity.type === 'break' ? 'Non-produksi' : 'Tidak ada item berjalan';
            runningStatus.className = 'production-status production-status-menunggu';
            runningLabel.textContent = activity.label;
            progressTrack.setAttribute('aria-valuenow', '0');
            progressFill.style.transform = 'scaleX(0)';
            lateTag.hidden = true;
            lateTag.textContent = '';
            estimateTag.hidden = true;
        }

        const counts = data.item_counts || {};
        const missedCount = Number(counts.Terlewat) || 0;
        missedSummary.hidden = missedCount === 0;
        missedSummary.textContent = missedCount > 0
            ? missedCount + ' item terlewat (' + formatNumber(data.missed_meters || 0) + ' M)'
            : '';
        const staleMinutes = Number(data.last_scan_minutes_ago);
        staleScanTag.hidden = !data.scan_is_stale || !Number.isFinite(staleMinutes);
        staleScanTag.textContent = staleScanTag.hidden
            ? ''
            : 'Scan terakhir ' + formatNumber(staleMinutes) + ' mnt lalu';

        const position = data.schedule_position;
        if (position && !position.is_running) {
            scheduledItem.hidden = false;
            scheduledItem.textContent = 'Jadwal sekarang: No ' + position.no + ' · '
                + (position.fabric || position.id || '-') + ' · ' + position.start + '-' + position.finish;
        } else {
            scheduledItem.hidden = true;
            scheduledItem.textContent = '';
        }
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, char => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
        })[char]);
    }

    function loadCelebrationState(key, set) {
        try {
            const saved = JSON.parse(window.sessionStorage.getItem(key) || '[]');
            if (Array.isArray(saved)) saved.forEach(value => set.add(value));
        } catch {
            return;
        }
    }

    function markCelebrated(storageKey, set, value) {
        if (set.has(value)) return false;
        set.add(value);
        try {
            window.sessionStorage.setItem(storageKey, JSON.stringify([...set]));
        } catch {
            return true;
        }
        return true;
    }

    loadCelebrationState('dashboard-production-celebrated-targets', celebratedTargets);
    loadCelebrationState('dashboard-production-celebrated-hours', celebratedHours);

    function handleCelebrations(data, context) {
        const previous = context.previousData;
        if (!previous || previous.date !== data.date) return;
        const isToday = data.date === toDateKey(new Date());
        const previousAchievement = Number(previous.kpi.achievement) || 0;
        const achievement = Number(data.kpi.achievement) || 0;
        if (isToday && previousAchievement < 100 && achievement >= 100
            && markCelebrated('dashboard-production-celebrated-targets', celebratedTargets, data.date)) {
            dashboardFx.celebrate();
            dashboardFx.addEffect(
                document.getElementById('productionAchievementCard'),
                'fx-target-card',
                1000,
            );
            dashboardFx.playSound('target');
        }

        if (!isToday) return;
        const currentMinutes = currentMinuteOfDay();
        const previousMinutes = timestampMinuteOfDay(previous.server_time);
        data.hourly.forEach(nextHour => {
            if (!nextHour || !Number.isFinite(nextHour.actual) || nextHour.plan <= 0) return;
            const [hour, minute] = nextHour.hour.split(':').map(Number);
            const hourEnd = hour * 60 + minute + 60;
            const hourFinished = currentMinutes >= hourEnd;
            const key = data.date + '|' + nextHour.hour;
            const oldHour = previous.hourly.find(item => item.hour === nextHour.hour);
            const oldActual = oldHour?.actual;
            const newlyReached = Number.isFinite(oldActual) && oldActual < nextHour.plan
                && nextHour.actual >= nextHour.plan && hourFinished;
            const hourJustFinished = previousMinutes !== null && previousMinutes < hourEnd
                && currentMinutes >= hourEnd && nextHour.actual >= nextHour.plan;
            if ((newlyReached || hourJustFinished) && !celebratedHours.has(key)) {
                const marked = markCelebrated(
                    'dashboard-production-celebrated-hours',
                    celebratedHours,
                    key,
                );
                if (marked && dashboardFx.isFull()) {
                    hourCelebrationPops.add(key);
                    dashboardFx.schedule(() => {
                        hourCelebrationPops.delete(key);
                        updateCurrentAnnotations();
                    }, dashboardFx.config.durations.badgePop);
                }
            }
        });
    }

    function renderData(data, context = {}) {
        if (context.isNewScan && dashboardFx.isFull()) dashboardFx.resetFrameSamples();
        if (context.isNewScan && dashboardFx.isFull()) {
            scanPulseHour = currentHourLabel();
            scanPulsePending = true;
            dashboardFx.schedule(() => {
                scanPulseHour = null;
                scanPulsePending = false;
                updateCurrentAnnotations();
            }, dashboardFx.config.durations.ping);
        }
        renderKpi(data, context);
        renderCharts(data, context);
        renderRecent(data, context);
        renderTable(data, context);
        renderProductionPosition(data);

        document.getElementById('productionScheduleDate').textContent =
            'Tanggal ' + new Intl.DateTimeFormat('id-ID', { dateStyle: 'full', timeZone: timezone }).format(new Date(data.date + 'T00:00:00'));
        const updated = document.getElementById('productionUpdated');
        updated.textContent = 'Diperbarui ' + new Intl.DateTimeFormat('id-ID', {
            timeZone: timezone,
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
        }).format(new Date());
        if (context.isNewScan) {
            dashboardFx.pingConnection();
            dashboardFx.schedule(() => {
                dashboardFx.highlightLatestRow(document.querySelector('#productionRecentScans tr'));
            }, 100);
            dashboardFx.addEffect(updated, 'fx-updated-flash', 600);
            dashboardFx.playSound('scan');
            if (dashboardFx.isFull()) {
                dashboardFx.schedule(() => {
                    const averageFrameMs = dashboardFx.getAverageFrameMs();
                    if (averageFrameMs !== null) {
                        root.dataset.fxAverageFrameMs = averageFrameMs.toFixed(2);
                    }
                }, 2200);
            }
        }
        handleCelebrations(data, context);
        updateCurrentAnnotations();
        updateAlertStatus();
    }

    function cloneData(data) {
        return JSON.parse(JSON.stringify(data));
    }

    function demoTime() {
        return new Intl.DateTimeFormat('en-GB', {
            timeZone: timezone,
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hourCycle: 'h23',
        }).format(new Date());
    }

    function countDemoItems(data) {
        const counts = { Selesai: 0, Berjalan: 0, Terlewat: 0, Terlambat: 0, Menunggu: 0, Ditunda: 0 };
        let missedMeters = 0;
        data.items.forEach(item => {
            if (item.is_production !== false && !item.is_break
                && item.status !== 'Di luar schedule'
                && Object.prototype.hasOwnProperty.call(counts, item.status)) {
                counts[item.status] += 1;
                if (item.status === 'Terlewat') {
                    missedMeters += Math.max(0, (Number(item.meter) || 0) - (Number(item.actual) || 0));
                }
            }
            item.is_running = item.status === 'Berjalan';
        });
        data.item_counts = counts;
        data.missed_meters = Math.round(missedMeters * 100) / 100;
        data.running_item = data.items.find(item => item.is_running) || null;
        if (data.running_item) {
            data.line_activity = { type: 'running', label: 'Sedang berjalan' };
        }
    }

    function addDemoActual(data, amount) {
        const label = currentHourLabel();
        let index = data.hourly.findIndex(row => row.hour === label);
        if (index < 0) index = Math.max(0, data.hourly.length - 1);
        let cumulative = index > 0 ? Number(data.hourly[index - 1].cum_actual) || 0 : 0;
        data.hourly.slice(index).forEach((row, offset) => {
            const rowIndex = index + offset;
            if (rowIndex === index) row.actual = (Number(row.actual) || 0) + amount;
            if (row.actual !== null) cumulative += Number(row.actual) || 0;
            row.cum_actual = cumulative;
        });
    }

    function refreshDemoKpis(data) {
        const schedule = Number(data.kpi.schedule) || 0;
        const actual = Number(data.kpi.actual) || 0;
        data.kpi.achievement = schedule > 0 ? Math.round(actual / schedule * 1000) / 10 : null;
        data.kpi.remaining = Math.max(0, Math.round((schedule - actual) * 100) / 100);
        countDemoItems(data);
    }

    function promoteDemoRunningItem(data) {
        if (data.items.some(item => item.status === 'Berjalan')) return;
        const nextItem = data.items.find(item => item.status === 'Menunggu' && !item.is_break);
        if (nextItem) nextItem.status = 'Berjalan';
    }

    function applyDemoData(next, eventType, isNewScan = false) {
        const previousData = currentData;
        demoData = next;
        currentData = next;
        renderData(next, { previousData, isNewScan, eventType, source: 'demo' });
    }

    function simulateDemoScan() {
        if (!demoActive || !demoData) return;
        const next = cloneData(demoData);
        const item = next.items.find(candidate => candidate.status === 'Berjalan')
            || next.items.find(candidate => candidate.status === 'Menunggu');
        const qty = 40 + Math.floor(Math.random() * 61);
        const scanTime = demoTime();
        const scanId = ++demoScanSequence;
        const scan = {
            scan_id: 'demo-' + scanId,
            time: scanTime,
            id: item?.id || 'DEMO-705',
            lot: 'DEMO-' + String(scanId).padStart(3, '0'),
            qty,
            customer: item?.customer || 'CUSTOMER DEMO',
            fabric: item?.fabric || 'FABRIC DEMO',
            color: item?.color || 'BLACK',
            ft: item?.ft || '2',
        };
        next.recent_scans = [scan];
        next.kpi.actual = (Number(next.kpi.actual) || 0) + qty;
        next.last_scan_minutes_ago = 0;
        next.server_time = new Date().toISOString();
        if (item) {
            item.actual = Math.min(Number(item.meter) || qty, (Number(item.actual) || 0) + qty);
            item.progress = Number(item.meter) > 0 ? Math.min(1, item.actual / Number(item.meter)) : 0;
            if (item.progress >= 1) item.status = 'Selesai';
        }
        promoteDemoRunningItem(next);
        addDemoActual(next, qty);
        refreshDemoKpis(next);
        demoWarningMinutes = null;
        if (!pendingDemoBatchPreviousData) pendingDemoBatchPreviousData = currentData;
        demoData = next;
        clearTimeout(demoBatchTimer);
        demoBatchTimer = setTimeout(flushDemoScanBatch, dashboardFx.config.thresholds.scanBatchMs);
    }

    function flushDemoScanBatch() {
        clearTimeout(demoBatchTimer);
        demoBatchTimer = null;
        if (!demoActive || !demoData || !pendingDemoBatchPreviousData) return;
        pendingDemoBatchPreviousData = null;
        applyDemoData(demoData, 'scan', true);
    }

    function cancelDemoScanBatch() {
        clearTimeout(demoBatchTimer);
        demoBatchTimer = null;
        pendingDemoBatchPreviousData = null;
    }

    function simulateDemoComplete() {
        if (!demoActive || !demoData) return;
        const next = cloneData(demoData);
        const item = next.items.find(candidate => candidate.status === 'Berjalan')
            || next.items.find(candidate => candidate.status === 'Menunggu');
        if (!item) return;
        const target = Number(item.meter) || 0;
        const increment = Math.max(0, target - (Number(item.actual) || 0));
        item.actual = target;
        item.progress = 1;
        item.status = 'Selesai';
        promoteDemoRunningItem(next);
        next.kpi.actual = (Number(next.kpi.actual) || 0) + increment;
        if (increment > 0) addDemoActual(next, increment);
        refreshDemoKpis(next);
        applyDemoData(next, 'complete');
    }

    function updateDemoDowntime(starting) {
        if (!demoActive || !demoBaseDowntime) return;
        const next = cloneData(demoDowntime || demoBaseDowntime);
        const now = demoTime();
        if (starting) {
            const ongoing = next.items.find(item => !item.end && item.duration === null);
            if (ongoing) return;
            next.items.unshift({
                id: 'demo-downtime',
                machine: 'DEMO LINE',
                faktor_4m1e: 'Machine',
                start: now.slice(0, 5),
                end: null,
                duration: null,
                tanggal: selectedDate,
                problem: 'Simulasi downtime',
            });
            next.incident_count = (Number(next.incident_count) || 0) + 1;
            next.factor_totals = { ...(next.factor_totals || {}), Machine: Number(next.factor_totals?.Machine || 0) };
            demoDowntime = next;
            renderDowntime(next);
            activeDowntimeStartedAt = Date.now();
            dashboardFx.playSound('downtime');
            return;
        }

        const ongoing = next.items.find(item => !item.end && item.duration === null);
        if (!ongoing) return;
        ongoing.end = now.slice(0, 5);
        ongoing.duration = Math.max(1, Math.floor((Date.now() - activeDowntimeStartedAt) / 60000));
        next.total_duration_minutes = (Number(next.total_duration_minutes) || 0) + ongoing.duration;
        next.factor_totals = {
            ...(next.factor_totals || {}),
            [ongoing.faktor_4m1e]: (Number(next.factor_totals?.[ongoing.faktor_4m1e]) || 0) + ongoing.duration,
        };
        demoDowntime = next;
        renderDowntime(next);
    }

    function simulateDemoAction(action) {
        if (action !== 'scan' && action !== 'reset') flushDemoScanBatch();
        if (action === 'scan') simulateDemoScan();
        if (action === 'complete') simulateDemoComplete();
        if (action === 'warning') {
            demoWarningMinutes = dashboardFx.config.thresholds.staleScanMinutes;
            updateAlertStatus();
            dashboardFx.playSound('warning');
        }
        if (action === 'downtime-start') updateDemoDowntime(true);
        if (action === 'downtime-end') updateDemoDowntime(false);
        if (action === 'target' && demoData) {
            const next = cloneData(demoData);
            const schedule = Number(next.kpi.schedule) || 0;
            const difference = Math.max(0, schedule - (Number(next.kpi.actual) || 0));
            next.kpi.actual = (Number(next.kpi.actual) || 0) + difference;
            next.items.forEach(item => {
                if (item.is_break || item.status === 'Di luar schedule') return;
                item.actual = Number(item.meter) || 0;
                item.progress = item.meter > 0 ? 1 : 0;
                if (item.meter > 0) item.status = 'Selesai';
            });
            if (difference > 0) addDemoActual(next, difference);
            refreshDemoKpis(next);
            applyDemoData(next, 'target');
        }
        if (action === 'reset' && demoBaseData) {
            cancelDemoScanBatch();
            demoWarningMinutes = null;
            demoData = cloneData(demoBaseData);
            currentData = demoData;
            demoDowntime = demoBaseDowntime ? cloneData(demoBaseDowntime) : null;
            currentDowntime = null;
            activeDowntimeStartedAt = null;
            renderData(demoData, { initial: true, source: 'demo-reset' });
            if (demoDowntime) renderDowntime(demoDowntime, { initial: true });
        }
    }

    function scheduleDemoScan() {
        clearTimeout(demoAutoTimer);
        if (!demoActive || !demoAutoEnabled || document.hidden) return;
        const { demoScanMin, demoScanMax } = dashboardFx.config.thresholds;
        const delay = demoScanMin + Math.random() * (demoScanMax - demoScanMin);
        demoAutoTimer = setTimeout(() => {
            simulateDemoScan();
            scheduleDemoScan();
        }, delay);
    }

    function initializeDemo() {
        if (!demoActive) return;
        document.getElementById('productionDemoBadge').hidden = false;
        document.getElementById('productionDemoBanner').hidden = false;
        const toggle = document.getElementById('productionDemoPanelToggle');
        const panel = document.getElementById('productionDemoPanel');
        panel.hidden = (tv && !demoPanelVisible) || demoPanelDismissed;
        toggle.hidden = !panel.hidden || (tv && !demoPanelVisible);
        demoData = currentData;
        demoAutoEnabled = false;
    }

    document.getElementById('productionDemoPanelToggle').addEventListener('click', () => {
        const panel = document.getElementById('productionDemoPanel');
        panel.hidden = false;
        demoPanelDismissed = false;
        document.getElementById('productionDemoPanelToggle').hidden = true;
    });
    document.getElementById('productionDemoHide').addEventListener('click', () => {
        document.getElementById('productionDemoPanel').hidden = true;
        demoPanelDismissed = true;
        document.getElementById('productionDemoPanelToggle').hidden = !demoActive || (tv && !demoPanelVisible);
    });
    document.getElementById('productionDemoExit').addEventListener('click', () => {
        cancelDemoScanBatch();
        const url = new URL(window.location.href);
        url.searchParams.delete('demo');
        url.searchParams.delete('demo_panel');
        window.history.replaceState({}, '', url);
        demoActive = false;
        demoAutoEnabled = false;
        clearTimeout(demoAutoTimer);
        document.getElementById('productionDemoBadge').hidden = true;
        document.getElementById('productionDemoBanner').hidden = true;
        document.getElementById('productionDemoPanel').hidden = true;
        document.getElementById('productionDemoPanelToggle').hidden = true;
        demoPanelDismissed = false;
        demoWarningMinutes = null;
        currentData = null;
        currentDowntime = null;
        suppressNextScan = true;
        loadData();
        loadDowntime();
    });
    document.getElementById('productionDemoAuto').addEventListener('change', event => {
        demoAutoEnabled = event.target.checked;
        scheduleDemoScan();
    });
    document.querySelectorAll('[data-demo-action]').forEach(button => {
        button.addEventListener('click', () => simulateDemoAction(button.dataset.demoAction));
    });

    function goToSlide(index) {
        const previousSlide = activeSlide;
        activeSlide = ((index % 2) + 2) % 2;
        const slides = [...document.querySelectorAll('.production-slide')];
        if (previousSlide !== activeSlide && dashboardFx.isFull()) {
            const outgoing = slides[previousSlide];
            outgoing.classList.remove('fx-slide-exit');
            void outgoing.offsetWidth;
            outgoing.classList.add('fx-slide-exit');
            dashboardFx.schedule(() => outgoing.classList.remove('fx-slide-exit'), dashboardFx.config.durations.slide);
        }
        document.getElementById('productionSlideTrack').style.transform =
            'translateX(-' + (activeSlide * 50) + '%)';
        slides.forEach((slide, index) => {
            const isActive = index === activeSlide;
            slide.classList.toggle('production-slide-active', isActive);
            slide.setAttribute('aria-hidden', String(!isActive));
            if (isActive && dashboardFx.isFull()) {
                [...slide.querySelectorAll('.dash-card')].forEach((card, cardIndex) => {
                    card.style.setProperty(
                        '--fx-stagger-delay',
                        (cardIndex * dashboardFx.config.durations.stagger) + 'ms',
                    );
                    card.classList.remove('fx-slide-enter');
                    void card.offsetWidth;
                    card.classList.add('fx-slide-enter');
                    dashboardFx.schedule(() => {
                        card.classList.remove('fx-slide-enter');
                        card.style.removeProperty('--fx-stagger-delay');
                    }, dashboardFx.config.durations.slide + cardIndex * dashboardFx.config.durations.stagger);
                });
            }
        });
        slideTabs.forEach((button, index) => {
            const isActive = index === activeSlide;
            button.classList.toggle('on', isActive);
            button.style.setProperty('--p', '0');
            button.setAttribute('aria-pressed', String(isActive));
        });
        slideElapsed = 0;
        if (activeSlide === 1) requestAnimationFrame(scrollToScheduleAnchor);
        if (activeSlide === 0) setActiveChart(0);
    }

    function setActiveChart(index) {
        activeChart = index % 2;
        document.querySelectorAll('[data-chart-panel]').forEach((panel, panelIndex) => {
            const isActive = panelIndex === activeChart;
            panel.classList.toggle('is-active', isActive);
            panel.setAttribute('aria-hidden', String(!isActive));
        });
        chartTabs.forEach((button, buttonIndex) => {
            const isActive = buttonIndex === activeChart;
            button.classList.toggle('is-active', isActive);
            button.setAttribute('aria-pressed', String(isActive));
        });
        chartElapsed = 0;
        renderActiveChart();
    }

    document.getElementById('productionPrev').addEventListener('click', () => goToSlide(activeSlide - 1));
    document.getElementById('productionNext').addEventListener('click', () => goToSlide(activeSlide + 1));
    slideTabs.forEach((tab) => tab.addEventListener('click', () => goToSlide(Number(tab.dataset.slide))));
    chartTabs.forEach((tab) => tab.addEventListener('click', () => setActiveChart(Number(tab.dataset.chart))));
    pauseButton.addEventListener('click', () => {
        playing = !playing;
        pauseButton.querySelector('.production-pause-icon').toggleAttribute('hidden', !playing);
        pauseButton.querySelector('.production-play-icon').toggleAttribute('hidden', playing);
        pauseButton.title = playing
            ? 'Jeda perpindahan slide otomatis (spasi)'
            : 'Lanjutkan perpindahan slide otomatis (spasi)';
        pauseButton.setAttribute('aria-label', playing ? 'Jeda otomatis' : 'Lanjutkan otomatis');
        pauseButton.setAttribute('aria-pressed', String(!playing));
    });
    document.addEventListener('keydown', event => {
        const target = event.target;
        const tag = target instanceof HTMLElement ? target.tagName.toLowerCase() : '';
        if (tag === 'input' || tag === 'textarea' || tag === 'select' || target?.isContentEditable) return;
        if (event.key === 'ArrowLeft') {
            event.preventDefault();
            goToSlide(activeSlide - 1);
        }
        if (event.key === 'ArrowRight') {
            event.preventDefault();
            goToSlide(activeSlide + 1);
        }
        if (event.code === 'Space' && tag !== 'button') {
            event.preventDefault();
            pauseButton.click();
        }
        if (event.key === 'Escape' && tv) exitTv();
    });

    function enterTv(requestFullscreen = true) {
        if (document.body.classList.contains('production-tv-mode')) return;
        tv = true;
        document.body.classList.add('production-tv-mode');
        if (demoActive && !demoPanelVisible) {
            document.getElementById('productionDemoPanel').hidden = true;
            document.getElementById('productionDemoPanelToggle').hidden = true;
        }
        updateTvButton();
        updateUrl();
        showControlNotice('Mode TV aktif. Menu disembunyikan; klik ikon monitor atau tekan Esc untuk kembali.');
        if (requestFullscreen && document.documentElement.requestFullscreen) {
            document.documentElement.requestFullscreen().catch(error => {
                console.error('Gagal mengaktifkan layar penuh untuk Mode TV', error);
                showControlNotice('Mode TV aktif, tetapi layar penuh ditolak browser. Gunakan F11 untuk layar penuh.');
            });
        } else if (requestFullscreen) {
            showControlNotice('Mode TV aktif. Browser tidak mendukung layar penuh; gunakan F11 jika diperlukan.');
        }
    }
    function exitTv(exitFullscreen = true) {
        if (!tv) return;
        tv = false;
        document.body.classList.remove('production-tv-mode');
        if (demoActive) {
            const hidden = demoPanelDismissed;
            document.getElementById('productionDemoPanel').hidden = hidden;
            document.getElementById('productionDemoPanelToggle').hidden = !hidden;
        }
        updateTvButton();
        updateUrl();
        showControlNotice('Mode TV dimatikan.');
        if (exitFullscreen && document.fullscreenElement && document.exitFullscreen) {
            document.exitFullscreen().catch(error => {
                console.error('Gagal keluar dari layar penuh', error);
            });
        }
    }
    function updateTvButton() {
        const button = document.getElementById('productionTv');
        const label = tv
            ? 'Keluar dari Mode TV'
            : 'Aktifkan Mode TV untuk tampilan layar penuh';
        button.setAttribute('aria-expanded', String(tv));
        button.setAttribute('aria-pressed', String(tv));
        button.setAttribute('aria-label', label);
        button.title = label;
    }
    document.getElementById('productionTv').addEventListener('click', () => {
        if (tv) exitTv();
        else enterTv();
    });
    document.addEventListener('fullscreenchange', () => {
        if (tv && !document.fullscreenElement) exitTv(false);
    });
    document.addEventListener('mousemove', () => {
        if (!tv) return;
        document.body.style.cursor = 'default';
        clearTimeout(cursorTimer);
        cursorTimer = setTimeout(() => document.body.style.cursor = 'none', 5000);
    });

    function animateSlides(now) {
        slideFrame = null;
        if (document.hidden) return;
        const elapsed = now - lastFrame;
        if (playing) {
            slideElapsed += elapsed;
            const progress = Math.min(100, slideElapsed / intervalMs * 100);
            slideTabs[activeSlide].style.setProperty('--p', String(progress / 100));
            if (slideElapsed >= intervalMs) goToSlide(activeSlide + 1);
            if (activeSlide === 0) {
                chartElapsed += elapsed;
                if (chartElapsed >= chartIntervalMs) setActiveChart(activeChart + 1);
            }
        }
        lastFrame = now;
        slideFrame = requestAnimationFrame(animateSlides);
    }

    function stopPeriodicLoops() {
        clearInterval(pollTimer);
        clearInterval(downtimePollTimer);
        clearInterval(datePollTimer);
        clearInterval(relativeTimer);
        clearInterval(minuteTimer);
        clearInterval(downtimeTicker);
        clearInterval(dataWatchdogTimer);
        clearTimeout(refreshTimer);
        clearTimeout(demoAutoTimer);
        clearTimeout(alertHideTimer);
        if (pendingDemoBatchPreviousData) flushDemoScanBatch();
        dataController?.abort();
        pollTimer = null;
        downtimePollTimer = null;
        datePollTimer = null;
        relativeTimer = null;
        minuteTimer = null;
        downtimeTicker = null;
        dataWatchdogTimer = null;
        refreshTimer = null;
        demoAutoTimer = null;
        alertHideTimer = null;
        if (slideFrame !== null) cancelAnimationFrame(slideFrame);
        slideFrame = null;
        dashboardFx.clearSecondaryLoop();
        document.querySelectorAll('.fx-slide-enter, .fx-slide-exit').forEach(element => {
            element.classList.remove('fx-slide-enter', 'fx-slide-exit');
            element.style.removeProperty('--fx-stagger-delay');
        });
    }

    function startPeriodicLoops() {
        if (document.hidden) return;
        lastFrame = performance.now();
        if (slideFrame === null) slideFrame = requestAnimationFrame(animateSlides);
        if (pollTimer === null) pollTimer = setInterval(loadData, config.pollInterval || 15000);
        if (downtimePollTimer === null) downtimePollTimer = setInterval(loadDowntime, config.pollInterval || 15000);
        if (relativeTimer === null) relativeTimer = setInterval(updateRelativeScanLabels, 30000);
        if (minuteTimer === null) {
            minuteTimer = setInterval(() => {
                updateCurrentAnnotations();
                updateAlertStatus();
            }, 60000);
        }
        if (downtimeTicker === null) {
            downtimeTicker = setInterval(() => {
                updateDowntimeDuration();
                if (currentDowntime) updateAlertStatus();
            }, 1000);
        }
        if (dataWatchdogTimer === null) {
            dataWatchdogTimer = setInterval(() => {
                if (Date.now() - lastReceivedAt > 120000) {
                    document.getElementById('productionDataBanner').hidden = false;
                }
            }, 1000);
        }
        if (datePollTimer === null) {
            datePollTimer = setInterval(() => {
                if (!manualDate && !demoActive) {
                    const today = toDateKey(new Date());
                    if (today !== selectedDate) {
                        selectedDate = today;
                        suppressNextScan = true;
                        currentData = null;
                        loadData();
                        loadDowntime();
                    }
                }
            }, 30000);
        }
        if (pendingScanEvent) {
            pendingScanEvent = false;
            suppressNextScan = true;
        }
        if (demoAutoEnabled) scheduleDemoScan();
    }

    root.addEventListener('dashboardfxvisibility', event => {
        if (event.detail.hidden) {
            scanPulseHour = null;
            scanPulsePending = false;
            hourCelebrationPops.clear();
            stopPeriodicLoops();
            if (currentData) renderKpi(currentData);
            const animations = { enabled: false };
            hourlyChart?.updateOptions({ chart: { animations } }, false, false, false)
                .catch(error => console.error('Gagal menghentikan animasi grafik per jam', error));
            hourlyAreaChart?.updateOptions({ chart: { animations } }, false, false, false)
                .catch(error => console.error('Gagal menghentikan animasi grafik area per jam', error));
            updateCurrentAnnotations();
            return;
        }
        startPeriodicLoops();
        if (activeSlide === 1) requestAnimationFrame(scrollToScheduleAnchor);
        if (demoActive) {
            updateAlertStatus();
            return;
        }
        suppressNextScan = true;
        loadData();
        loadDowntime();
    });

    root.addEventListener('dashboardfxchange', () => {
        const track = document.getElementById('productionSlideTrack');
        const allowTransitions = dashboardFx.mode === 'full';
        track.style.transition = allowTransitions ? '' : 'none';
        if (!allowTransitions) {
            document.querySelectorAll('.fx-slide-enter, .fx-slide-exit').forEach(element => {
                element.classList.remove('fx-slide-enter', 'fx-slide-exit');
                element.style.removeProperty('--fx-stagger-delay');
            });
        }
    });

    if (window.Echo) {
        try {
            window.Echo.private('maketory').listen('.maketory.scanned', scheduleRefresh);
            window.Echo.private('dashboard').listen('.dashboard.updated', event => {
                if (event.chart === 'downtime' && !document.hidden && !demoActive) loadDowntime();
            });
            const connection = window.Echo.connector?.pusher?.connection;
            if (connection) {
                connection.bind('connected', () => setConnection('realtime'));
                connection.bind('disconnected', () => setConnection('polling'));
                connection.bind('unavailable', () => setConnection('offline'));
            }
        } catch (error) {
            console.warn(error);
            setConnection('polling');
        }
    } else {
        setConnection('polling');
    }

    if (typeof window.flatpickr === 'function') {
        window.flatpickr(document.getElementById('productionDate'), {
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd M Y',
            defaultDate: selectedDate,
            onChange: dates => {
                if (!dates.length) return;
                manualDate = true;
                selectedDate = window.flatpickr.formatDate(dates[0], 'Y-m-d');
                updateUrl();
                currentData = null;
                currentDowntime = null;
                suppressNextScan = true;
                if (demoActive) {
                    cancelDemoScanBatch();
                    demoBaseData = null;
                    demoData = null;
                    demoBaseDowntime = null;
                    demoDowntime = null;
                    demoDowntimeInitialized = false;
                    demoWarningMinutes = null;
                    downtimeHasLoaded = false;
                }
                loadData();
                loadDowntime();
            },
        });
    }

    if (demoActive) initializeDemo();
    if (tv) enterTv(false);
    goToSlide(0);
    loadData();
    loadDowntime();
    updateUrl();
    startPeriodicLoops();

    window.addEventListener('beforeunload', () => {
        stopPeriodicLoops();
        dataController?.abort();
        downtimeController?.abort();
        hourlyChart?.destroy();
        hourlyAreaChart?.destroy();
    });
});
