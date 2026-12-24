import {
    barBorderRadius,
    barWidthOption,
    DASHBOARD_BAR_MAX_PX,
    DEFAULT_BAR_SIZE,
    observeApexBarSize,
} from './chartBarSize.js';
import { sourceDefectTotals } from './flowChartData.js';

document.addEventListener('DOMContentLoaded', () => {
/* ================== DATA AWAL DARI CONTROLLER ================== */
        const dashboardConfig = JSON.parse(document.getElementById('dashboard-config').textContent);
        const { prod, flow, acc, accSummary, today, absentInit, moralityAbsentInit } = dashboardConfig;
        const filterForm = document.getElementById('filterForm');
        const qualityCalendarCache = new Map();
        const weekdayLabels = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
        const monthLabelFormatter = new Intl.DateTimeFormat('id-ID', {
            month: 'long',
            year: 'numeric',
            timeZone: 'UTC',
        });
        const dateAtUtc = (year, month, day) => new Date(Date.UTC(year, month - 1, day));
        const toMonthKey = date => {
            return date.getUTCFullYear() + '-' + String(date.getUTCMonth() + 1).padStart(2, '0');
        };
        const renderQualityCalendar = (calendar, month, data, loading = false, error = '') => {
            const [year, monthNumber] = month.split('-').map(Number);
            const monthDate = dateAtUtc(year, monthNumber, 1);
            const dayCount = dateAtUtc(year, monthNumber + 1, 0).getUTCDate();
            const leadingDays = (monthDate.getUTCDay() + 6) % 7;
            const daysElement = calendar.querySelector('[data-calendar-days]');
            const statusElement = calendar.querySelector('[data-calendar-status]');
            const defectDates = new Set(data?.defect_dates ?? []);
            const holidayDates = new Set(data?.holiday_dates ?? []);
            const statusDates = data?.status_dates ?? {};
            const isExternal = calendar.dataset.calendarType === 'external';

            calendar.querySelector('[data-calendar-month]').textContent = monthLabelFormatter.format(monthDate);
            daysElement.replaceChildren();

            for (let blank = 0; blank < leadingDays; blank += 1) {
                const emptyCell = document.createElement('span');
                emptyCell.setAttribute('aria-hidden', 'true');
                daysElement.appendChild(emptyCell);
            }

            for (let day = 1; day <= dayCount; day += 1) {
                const date = dateAtUtc(year, monthNumber, day);
                const dateKey = month + '-' + String(day).padStart(2, '0');
                const dayCell = document.createElement('span');
                dayCell.className = 'quality-calendar-day';
                dayCell.setAttribute('role', 'gridcell');
                dayCell.setAttribute('aria-label', dateKey);
                dayCell.textContent = String(day);

                if (dateKey === today) {
                    dayCell.classList.add('is-today');
                    dayCell.setAttribute('aria-current', 'date');
                }

                if (loading) {
                    dayCell.classList.add('is-loading');
                } else if (
                    isExternal &&
                    (holidayDates.has(dateKey) || date.getUTCDay() === 0)
                ) {
                    dayCell.setAttribute('title', 'Libur');
                } else if (isExternal) {
                    const status = statusDates[dateKey];

                    if (status === 'claim') {
                        dayCell.classList.add('is-defect');
                        dayCell.setAttribute('title', 'Claim');
                    } else if (status === 'complain') {
                        dayCell.classList.add('is-complain');
                        dayCell.setAttribute('title', 'Complain');
                    } else if (dateKey < today) {
                        dayCell.classList.add('is-clear');
                        dayCell.setAttribute('title', 'Normal');
                    }
                } else if (defectDates.has(dateKey)) {
                    dayCell.classList.add('is-defect');
                    dayCell.setAttribute('title', 'Ada defect');
                } else if (
                    dateKey < today &&
                    date.getUTCDay() !== 0 &&
                    !holidayDates.has(dateKey)
                ) {
                    dayCell.classList.add('is-clear');
                    dayCell.setAttribute('title', 'Tidak ada defect');
                }

                daysElement.appendChild(dayCell);
            }

            statusElement.textContent = loading
                ? 'Memuat data kalender...'
                : error
                    ? 'Data kalender gagal dimuat; tanggal ditampilkan tanpa warna.'
                    : '';
        };

        const loadQualityCalendar = async (calendar, month) => {
            const type = calendar.dataset.calendarType;
            const cacheKey = type + ':' + month;
            const cached = qualityCalendarCache.get(cacheKey);
            if (cached) {
                renderQualityCalendar(calendar, month, cached);
                return;
            }

            renderQualityCalendar(calendar, month, null, true);
            try {
                const url = new URL(calendar.dataset.calendarUrl, window.location.origin);
                url.searchParams.set('type', type);
                url.searchParams.set('month', month);
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                });
                if (!response.ok) {
                    throw new Error('Permintaan kalender gagal: ' + response.status);
                }

                const data = await response.json();
                if (
                    data.month !== month ||
                    !Array.isArray(data.defect_dates) ||
                    !Array.isArray(data.holiday_dates) ||
                    data.status_dates === null ||
                    typeof data.status_dates !== 'object' ||
                    Array.isArray(data.status_dates)
                ) {
                    throw new Error('Format data kalender tidak valid.');
                }

                qualityCalendarCache.set(cacheKey, data);
                if (calendar.dataset.calendarMonth === month) {
                    renderQualityCalendar(calendar, month, data);
                }
            } catch (error) {
                console.error('Gagal memuat kalender defect', error);
                if (calendar.dataset.calendarMonth === month) {
                    renderQualityCalendar(calendar, month, null, false, true);
                }
            }
        };

        document.querySelectorAll('[data-quality-calendar]').forEach(calendar => {
            calendar.dataset.calendarMonth = today.slice(0, 7);
            loadQualityCalendar(calendar, calendar.dataset.calendarMonth);

            calendar.querySelector('[data-calendar-previous]').addEventListener('click', () => {
                const [year, month] = calendar.dataset.calendarMonth.split('-').map(Number);
                const previous = dateAtUtc(year, month - 1, 1);
                calendar.dataset.calendarMonth = toMonthKey(previous);
                loadQualityCalendar(calendar, calendar.dataset.calendarMonth);
            });

            calendar.querySelector('[data-calendar-next]').addEventListener('click', () => {
                const [year, month] = calendar.dataset.calendarMonth.split('-').map(Number);
                const next = dateAtUtc(year, month + 1, 1);
                calendar.dataset.calendarMonth = toMonthKey(next);
                loadQualityCalendar(calendar, calendar.dataset.calendarMonth);
            });
        });

        const slideOrder = ['Ringkasan', 'Safety', 'Morality', 'Production', 'Quality Internal', 'Quality External'];
        const deckTrack = document.getElementById('deckTrack');
        slideOrder.forEach(title => {
            const slide = [...deckTrack.querySelectorAll('.slide')].find(item => item.dataset.title === title);
            if (slide) deckTrack.appendChild(slide);
        });
        const deckTabs = document.querySelector('.deck-tabs');
        slideOrder.forEach((title, index) => {
            const tab = [...deckTabs.querySelectorAll('.deck-tab')]
                .find(item => item.querySelector('.tab-text')?.textContent.trim() === title);
            if (tab) {
                tab.dataset.go = index;
                deckTabs.appendChild(tab);
            }
        });
        const slides = [...deckTrack.querySelectorAll('.slide')];
        const sumArr = a => a.reduce((s, v) => s + v, 0);

        /* ================== TEMA & OPSI DASAR APEXCHARTS ================== */
        const isDark = () => document.body.classList.contains('dark') ||
            document.documentElement.classList.contains('dark');
        const isFullscreen = () => Boolean(document.fullscreenElement || document.webkitFullscreenElement);
        const isTabletLandscape = () => document.documentElement.dataset.tabletLandscape === 'true';
        const isKioskFrame = () => window.parent !== window;
        const chartValueFontSize = () => isTabletLandscape() ? '14px' : isFullscreen() ? '18px' : '12px';
        const chartAxisFontSize = () => isTabletLandscape() || isFullscreen() ? '14px' : '10px';
        const dashboardLegendOptions = () => ({
            fontSize: isTabletLandscape() || isFullscreen() ? '14px' : '11px',
            markers: {
                size: 6,
                strokeWidth: 0,
                shape: 'square',
            },
        });
        const tabletChartTypography = options => {
            if (!isTabletLandscape()) return options;
            const fontSize = '14px';
            const styleAxis = axis => ({
                ...axis,
                labels: axis.labels ? {
                    ...axis.labels,
                    style: { ...axis.labels.style, fontSize },
                } : axis.labels,
                title: axis.title && typeof axis.title === 'object' ? {
                    ...axis.title,
                    style: { ...axis.title.style, fontSize },
                } : axis.title,
            });
            const styleTitle = title => title && typeof title === 'object' ? {
                ...title,
                style: { ...title.style, fontSize },
            } : title;

            return {
                ...options,
                chart: {
                    ...options.chart,
                    redrawOnWindowResize: true,
                    redrawOnParentResize: true,
                },
                xaxis: options.xaxis ? styleAxis(options.xaxis) : options.xaxis,
                yaxis: Array.isArray(options.yaxis)
                    ? options.yaxis.map(styleAxis)
                    : options.yaxis ? styleAxis(options.yaxis) : options.yaxis,
                legend: options.legend && typeof options.legend === 'object'
                    ? { ...options.legend, fontSize }
                    : options.legend,
                dataLabels: options.dataLabels ? {
                    ...options.dataLabels,
                    style: { ...options.dataLabels.style, fontSize },
                } : options.dataLabels,
                tooltip: options.tooltip && typeof options.tooltip === 'object'
                    ? { ...options.tooltip, style: { ...options.tooltip.style, fontSize } }
                    : options.tooltip,
                noData: options.noData ? {
                    ...options.noData,
                    style: { ...options.noData.style, fontSize },
                } : options.noData,
                title: styleTitle(options.title),
                subtitle: styleTitle(options.subtitle),
            };
        };
        const productionChartColors = () => ['#465fff', '#12b76a', '#f79009'];
        const productionChartScale = () => {
            if (!isKioskFrame()) return 1;
            return Math.max(0.1, Math.min(1, window.parent.innerWidth / 1600));
        };
        const scaledBarRadius = radius => radius / productionChartScale();
        const dateDayLabel = value => String(value).match(/^\s*(\d{1,2})\b/)?.[1] ?? value;
        const isTwoDayRange = name => {
            const fields = filterForm.elements;
            const start = Date.parse(fields[name + '_start'].value + 'T00:00:00Z');
            const end = Date.parse(fields[name + '_end'].value + 'T00:00:00Z');
            return Number.isFinite(start) && Number.isFinite(end) && end - start === 86400000;
        };
        const prodDataLabelFontSize = () => {
            const daily = isSingleDayRange('prod');
            const twoDay = isTwoDayRange('prod');
            if (isTabletLandscape()) return '14px';
            if (isFullscreen()) return daily ? '28px' : twoDay ? '24px' : '12px';
            return daily ? '16px' : twoDay ? '14px' : '9px';
        };
        const textColor = () => (isDark() ? '#98a2b3' : '#667085');
        const gridColor = () => (isDark() ? '#1f2a37' : '#f2f4f7');
        const axisLabel = () => ({
            style: {
                colors: textColor(),
                fontSize: chartAxisFontSize(),
            },
        });
        const prodAxisLabel = chartEl => ({
            style: {
                colors: textColor(),
                fontSize: chartEl.closest('.slide')?.dataset.title === 'Ringkasan'
                    ? chartAxisFontSize()
                    : isTabletLandscape()
                    ? '14px'
                    : isTwoDayRange('prod')
                    ? (isFullscreen() ? '20px' : '12px')
                    : chartAxisFontSize(),
            },
            ...(chartEl.closest('.slide')?.dataset.title === 'Ringkasan'
                ? { formatter: dateDayLabel, hideOverlappingLabels: true }
                : {}),
        });
        const isSingleDayRange = name => {
            const fields = filterForm.elements;
            return fields[name + '_start'].value === fields[name + '_end'].value;
        };

        const base = () => ({
            chart: {
                fontFamily: 'Outfit, sans-serif',
                toolbar: { show: false },
                background: 'transparent',
                height: '100%',
                width: '100%',
                redrawOnWindowResize: true,
                redrawOnParentResize: true,
            },
            theme: { mode: isDark() ? 'dark' : 'light' },
            grid: {
                borderColor: gridColor(),
                yaxis: { lines: { show: true } },
                xaxis: { lines: { show: false } },
            },
            dataLabels: { enabled: false },
            legend: {
                position: 'top',
                horizontalAlign: 'right',
                fontSize: '18px',
                labels: { colors: textColor() },
            },
        });

        // Chart hanya hidup pada slide yang sedang terlihat.
        let activeSlide = 0;
        const registry = [];
        const slideOf = el => slides.indexOf(el.closest('.slide'));

        const barSizingFor = options => {
            const series = options.series || [];
            const barSeries = series.filter(item =>
                item.type === 'column' ||
                item.type === 'bar' ||
                (!item.type && options.chart?.type === 'bar'),
            );

            return {
                categoryCount: options.xaxis?.categories?.length
                    || barSeries[0]?.data?.length
                    || 1,
                seriesCount: options.chart?.stacked ? 1 : Math.max(1, barSeries.length),
                maxPx: DASHBOARD_BAR_MAX_PX,
                maxBorderRadiusPx: Number.isFinite(options.plotOptions?.bar?.borderRadius)
                    ? options.plotOptions.bar.borderRadius
                    : undefined,
                defaultPct: Number.parseFloat(options.plotOptions?.bar?.columnWidth)
                    || DEFAULT_BAR_SIZE.defaultPct,
            };
        };
        const estimatePlotWidth = element => Math.max(0, element.clientWidth - 80);
        const initializeBarSizing = (element, options) => {
            const sizing = barSizingFor(options);
            const plotWidth = estimatePlotWidth(element);
            const initialWidth = barWidthOption({ plotWidth, ...sizing });
            options.plotOptions.bar.columnWidth = initialWidth;
            const initialBorderRadius = Number.isFinite(sizing.maxBorderRadiusPx)
                ? barBorderRadius({
                    plotWidth,
                    ...sizing,
                    columnWidth: initialWidth,
                    maxRadiusPx: sizing.maxBorderRadiusPx,
                })
                : undefined;
            if (initialBorderRadius !== undefined) {
                options.plotOptions.bar.borderRadius = initialBorderRadius;
            }

            return { ...sizing, initialWidth, initialBorderRadius };
        };
        const addChart = (el, buildOptions) => {
            let chart;
            let chartRenderPromise;
            let barSizeObserver;
            const item = {
                slide: slideOf(el),
                render() {
                    if (item.slide !== activeSlide) return;
                    if (el.dataset.productionChart && el._productionChartReady !== true) return;
                    barSizeObserver?.disconnect();
                    barSizeObserver = undefined;
                    chart?.destroy();
                    const options = buildOptions();
                    const shouldSizeBars = el.hasAttribute('data-size-bars')
                        && options.plotOptions?.bar;
                    let sizing;
                    if (shouldSizeBars) {
                        sizing = initializeBarSizing(el, options);
                        const chartEvents = options.chart.events || {};
                        options.chart.events = {
                            ...chartEvents,
                            mounted: (...args) => {
                                chartEvents.mounted?.(...args);
                                barSizeObserver?.update();
                            },
                        };
                    }
                    const currentChart = new ApexCharts(el, tabletChartTypography(options));
                    chart = currentChart;
                    if (shouldSizeBars) {
                        barSizeObserver = observeApexBarSize(currentChart, el, sizing);
                    }
                    chartRenderPromise = currentChart.render().catch(error => {
                        if (chart === currentChart) {
                            console.error('Gagal merender chart dashboard', error);
                        }
                    });
                },
                async update(options, series, animate = true, signal) {
                    if (!chart || signal?.aborted) return false;
                    const currentChart = chart;
                    const currentRenderPromise = chartRenderPromise;
                    try {
                        await currentRenderPromise;
                        if (chart !== currentChart || signal?.aborted) return false;
                        await currentChart.updateOptions(options, false, animate);
                        if (chart !== currentChart || signal?.aborted) return false;
                        await currentChart.updateSeries(series, animate);
                        return chart === currentChart && !signal?.aborted;
                    } catch (error) {
                        if (chart === currentChart && !signal?.aborted) {
                            console.error('Gagal memperbarui chart dashboard', error);
                        }
                        return false;
                    }
                },
                destroy() {
                    barSizeObserver?.disconnect();
                    barSizeObserver = undefined;
                    chart?.destroy();
                    chart = undefined;
                    chartRenderPromise = undefined;
                },
            };
            registry.push(item);
            return item;
        };

        ['fullscreenchange', 'webkitfullscreenchange'].forEach(eventName => {
            document.addEventListener(eventName, () => {
                requestAnimationFrame(() => {
                    registry.filter(chart => chart.slide === activeSlide).forEach(chart => chart.render());
                });
            });
        });

        /* ================== KPI (angka) ================== */
        const fmtNum = (n, dec = 0) => Number(n).toLocaleString('id-ID', {
            minimumFractionDigits: dec,
            maximumFractionDigits: dec,
        });
        const fmtQty = n => {
            const [integer, fraction] = Number(n).toString().split('.');
            const groupedInteger = integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            return fraction ? groupedInteger + ',' + fraction : groupedInteger;
        };
        const fmtParetoQty = n => Number(n).toLocaleString('id-ID', {
            maximumFractionDigits: 2,
        });

        // Isi nilai akhir langsung; animasi hitung naik dimainkan saat slide dibuka
        const setKpi = (id, value, opts = {}) => {
            const el = document.getElementById(id);
            if (!el) return;
            el.dataset.to = value;
            el.dataset.dec = opts.dec || 0;
            el.dataset.suf = opts.suf || '';
            el.dataset.exact = opts.exact ? '1' : '0';
            el.textContent = (opts.exact ? fmtQty(value) : fmtNum(value, opts.dec || 0)) + (opts.suf || '');
        };

        const countUp = el => {
            if (el.dataset.to === undefined) return;
            const to = Number(el.dataset.to) || 0;
            const dec = Number(el.dataset.dec) || 0;
            const suf = el.dataset.suf || '';
            const format = el.dataset.compactQty === '1'
                ? fmtParetoQty
                : (el.dataset.exact === '1' ? fmtQty : value => fmtNum(value, dec));
            const t0 = performance.now();
            const D = 900;
            cancelAnimationFrame(el._raf);
            const step = now => {
                const p = Math.min(1, (now - t0) / D);
                const e = 1 - Math.pow(1 - p, 3);
                el.textContent = format(to * e) + suf;
                if (p < 1) el._raf = requestAnimationFrame(step);
            };
            el._raf = requestAnimationFrame(step);
        };

        /* ================== CHART PRODUCTION (slide 1 & 4) ================== */
        let prodData = prod;
        let prodLabelMaskId = 0;
        let prodMaskWarningLogged = false;
        const prodSeriesNames = ['Schedule', 'Aktual', 'Balance'];
        const svgNamespace = 'http://www.w3.org/2000/svg';
        const makeSvgElement = (name, attributes = {}) => {
            const element = document.createElementNS(svgNamespace, name);
            Object.entries(attributes).forEach(([key, value]) => element.setAttribute(key, value));
            return element;
        };
        const clearProdSeriesLabels = svg => {
            svg.querySelectorAll('[data-prod-series-mask]').forEach(mask => mask.remove());
            svg.querySelectorAll('[data-prod-series-label]').forEach(label => label.remove());
            svg.querySelectorAll('[data-prod-value-label]').forEach(label => label.remove());
            svg.querySelectorAll('.apexcharts-bar-area[data-prod-label-mask]')
                .forEach(bar => bar.removeAttribute('mask'));
        };
        const renderProdSeriesLabels = (chartEl, categoryCount) => {
            const svg = chartEl.querySelector('.apexcharts-canvas > svg');
            if (!svg) return;

            clearProdSeriesLabels(svg);
            const seriesDataList = chartEl._prodSeriesData || [
                prodData.schedule,
                prodData.actual,
                prodData.variance,
            ];
            const slideTitle = chartEl.closest('.slide')?.dataset.title;
            const emphasizeValueLabels = ['achievement', 'today'].includes(chartEl.dataset.productionChart);
            const valueFontSize = Number.parseFloat(emphasizeValueLabels
                ? '20px'
                : slideTitle === 'Ringkasan'
                    ? chartValueFontSize()
                    : prodDataLabelFontSize());
            const labelLimit = slideTitle === 'Production' ? 10 : 5;
            if (categoryCount > labelLimit) return;

            const isDaily = categoryCount === 1;
            const fontFamily = getComputedStyle(chartEl).fontFamily || 'Outfit, sans-serif';
            const background = getComputedStyle(chartEl.closest('.dash-card') || chartEl).backgroundColor;
            const canMask = typeof window.SVGMaskElement !== 'undefined';
            let defs = svg.querySelector('defs');
            if (canMask && !defs) {
                defs = makeSvgElement('defs');
                svg.insertBefore(defs, svg.firstChild);
            }
            const measureCanvas = document.createElement('canvas');
            const measureContext = measureCanvas.getContext('2d');
            if (!measureContext) return;

            const seriesBarsCache = new Map();
            const barLayouts = [...svg.querySelectorAll('.apexcharts-bar-area')].map(bar => {
                const series = bar.closest('.apexcharts-series');
                const seriesNameAttribute = series?.getAttribute('seriesName');
                const rawSeriesIndex = series?.getAttribute('rel');
                const seriesIndex = rawSeriesIndex
                    ? Number(rawSeriesIndex) - 1
                    : prodSeriesNames.indexOf(seriesNameAttribute);
                const seriesName = seriesNameAttribute || prodSeriesNames[seriesIndex];
                if (!prodSeriesNames.includes(seriesName)) return null;

                const bounds = bar.getBBox();
                if (!Number.isFinite(bounds.width) || !Number.isFinite(bounds.height) ||
                    bounds.width <= 0 || bounds.height < 0) return null;

                let seriesBars = seriesBarsCache.get(series);
                if (!seriesBars) {
                    seriesBars = [...series.querySelectorAll('.apexcharts-bar-area')];
                    seriesBarsCache.set(series, seriesBars);
                }
                const pointIndex = seriesBars.indexOf(bar);
                const value = Number(seriesDataList[seriesIndex]?.[pointIndex]);
                if (!Number.isFinite(value)) return null;

                return { bar, bounds, seriesName, value };
            }).filter(Boolean);
            const maxFontSize = isDaily
                ? 20
                : isTwoDayRange('prod')
                    ? (isFullscreen() ? 24 : 16)
                    : (isFullscreen() ? 20 : 14);
            const minFontSize = 7;
            const labelFitsAtSize = ({ bounds, seriesName }, fontSize) => {
                measureContext.font = `600 ${fontSize}px ${fontFamily}`;
                const metrics = measureContext.measureText(seriesName);
                const textHeight = (metrics.actualBoundingBoxAscent || fontSize * 0.8) +
                    (metrics.actualBoundingBoxDescent || fontSize * 0.2);
                return isDaily
                    ? metrics.width + 8 <= bounds.width && textHeight + 4 <= bounds.height
                    : textHeight + 4 <= bounds.width && metrics.width + 8 <= bounds.height;
            };
            const labelLayouts = barLayouts.filter(({ bounds }) => bounds.height >= 40)
                .filter(layout => labelFitsAtSize(layout, minFontSize));
            let commonFontSize = maxFontSize;
            for (; commonFontSize >= minFontSize; commonFontSize -= 0.5) {
                const allLabelsFit = labelLayouts.every(layout => labelFitsAtSize(layout, commonFontSize));
                if (allLabelsFit) break;
            }

            barLayouts.forEach(({ bar, bounds, seriesName, value }) => {
                const valueLabel = makeSvgElement('text', {
                    x: bounds.x + bounds.width / 2,
                    y: value < 0
                        ? bounds.y + bounds.height + valueFontSize + 3
                        : bounds.y - 3,
                    'text-anchor': 'middle',
                    'font-family': fontFamily,
                    'font-size': `${valueFontSize}px`,
                    'font-weight': '600',
                    fill: textColor(),
                    'pointer-events': 'none',
                    'data-prod-value-label': '',
                });
                valueLabel.textContent = value.toLocaleString('id-ID', { maximumFractionDigits: 1 });
                bar.parentNode.appendChild(valueLabel);

                if (bounds.height < 40 || !labelFitsAtSize({ bounds, seriesName }, commonFontSize)) return;

                if (commonFontSize < minFontSize) return;

                const centerX = bounds.x + bounds.width / 2;
                const centerY = bounds.y + bounds.height / 2;
                const textAttributes = {
                    'text-anchor': 'middle',
                    'dominant-baseline': 'central',
                    'font-family': fontFamily,
                    'font-size': `${commonFontSize}px`,
                    'font-weight': '600',
                    'pointer-events': 'none',
                };

                if (canMask) {
                    try {
                        const maskId = `prod-series-mask-${++prodLabelMaskId}`;
                        const mask = makeSvgElement('mask', {
                            id: maskId,
                            'data-prod-series-mask': '',
                            maskUnits: 'userSpaceOnUse',
                            maskContentUnits: 'userSpaceOnUse',
                            x: -10000,
                            y: -10000,
                            width: 20000,
                            height: 20000,
                        });
                        mask.appendChild(makeSvgElement('rect', {
                            x: -10000,
                            y: -10000,
                            width: 20000,
                            height: 20000,
                            fill: 'white',
                        }));
                        const text = makeSvgElement('text', {
                            ...textAttributes,
                            x: centerX,
                            y: centerY,
                            fill: 'black',
                        });
                        text.textContent = seriesName;
                        if (!isDaily) {
                            text.setAttribute('transform', `rotate(-90 ${centerX} ${centerY})`);
                        }
                        mask.appendChild(text);
                        defs.appendChild(mask);
                        bar.setAttribute('mask', `url(#${maskId})`);
                        bar.setAttribute('data-prod-label-mask', maskId);
                        return;
                    } catch (error) {
                        bar.removeAttribute('mask');
                        bar.removeAttribute('data-prod-label-mask');
                        if (!prodMaskWarningLogged) {
                            console.warn('Mask label produksi tidak tersedia; memakai label warna latar.', error);
                            prodMaskWarningLogged = true;
                        }
                    }
                }

                const label = makeSvgElement('text', {
                    ...textAttributes,
                    x: centerX,
                    y: centerY,
                    fill: background,
                    'data-prod-series-label': '',
                });
                label.textContent = seriesName;
                if (!isDaily) {
                    label.setAttribute('transform', `rotate(-90 ${centerX} ${centerY})`);
                }
                bar.parentNode.appendChild(label);
            });
        };
        const prodSeriesKey = chartContext => JSON.stringify([
            chartContext.w.config.xaxis.categories,
            chartContext.w.config.series.map(series => series.data),
        ]);
        const prepareProdSeriesLabels = (chartContext, categoryCount) => {
            const chartEl = chartContext.el;
            const svg = chartEl.querySelector('.apexcharts-canvas > svg');
            if (svg) clearProdSeriesLabels(svg);

            chartEl._prodSeriesData = chartContext.w.config.series.map(series => series.data);
            chartEl._prodLabelSeriesKey = prodSeriesKey(chartContext);
            clearTimeout(chartEl._prodLabelTimer);
            cancelAnimationFrame(chartEl._prodLabelRaf);
            chartEl._prodLabelAnimationEnded = false;
            const animations = chartContext.w.config.chart.animations;
            const speed = Number(animations?.speed ?? 800);
            const fallbackDelay = animations?.enabled === false
                ? 50
                : (Number.isFinite(speed) ? Math.max(0, speed) + 100 : 900);
            chartEl._prodLabelTimer = setTimeout(() => {
                if (chartEl._prodLabelAnimationEnded) return;

                chartEl._prodLabelAnimationEnded = true;
                chartEl._prodLabelTimer = undefined;
                chartEl._prodLabelRaf = requestAnimationFrame(() => {
                    chartEl._prodLabelRaf = undefined;
                    renderProdSeriesLabels(chartEl, categoryCount);
                });
            }, fallbackDelay);
        };
        const scheduleProdSeriesLabels = (chartContext, categoryCount) => {
            const chartEl = chartContext.el;

            chartEl._prodLabelAnimationEnded = true;
            clearTimeout(chartEl._prodLabelTimer);
            chartEl._prodLabelTimer = undefined;
            cancelAnimationFrame(chartEl._prodLabelRaf);
            chartEl._prodLabelRaf = requestAnimationFrame(() => {
                chartEl._prodLabelRaf = undefined;
                renderProdSeriesLabels(chartEl, categoryCount);
            });
        };
        const productionSeriesLabelEvents = () => ({
            mounted: chartContext => prepareProdSeriesLabels(
                chartContext,
                chartContext.w.config.xaxis.categories.length,
            ),
            updated: chartContext => {
                const categoryCount = chartContext.w.config.xaxis.categories.length;
                if (chartContext.el._prodLabelSeriesKey !== prodSeriesKey(chartContext)) {
                    prepareProdSeriesLabels(chartContext, categoryCount);
                    return;
                }

                scheduleProdSeriesLabels(chartContext, categoryCount);
            },
            animationEnd: chartContext => scheduleProdSeriesLabels(
                chartContext,
                chartContext.w.config.xaxis.categories.length,
            ),
        });
        const productionAxisMinimum = minimum => minimum < 0 ? minimum * 1.50 : minimum;
        const prodOptions = chartEl => ({
            ...base(),
            chart: {
                ...base().chart,
                type: 'bar',
                redrawOnParentResize: true,
                animations: {
                    speed: 800,
                    animateGradually: { enabled: false },
                    dynamicAnimation: { speed: 350 },
                },
                events: {
                    mounted: chartContext => prepareProdSeriesLabels(
                        chartContext,
                        chartContext.w.config.xaxis.categories.length,
                    ),
                    updated: chartContext => {
                        const chartEl = chartContext.el;
                        const currentSeriesKey = prodSeriesKey(chartContext);
                        if (chartEl._prodLabelSeriesKey !== currentSeriesKey) {
                            prepareProdSeriesLabels(
                                chartContext,
                                chartContext.w.config.xaxis.categories.length,
                            );
                            return;
                        }

                        chartEl._prodLabelAnimationEnded = true;
                        clearTimeout(chartEl._prodLabelTimer);
                        chartEl._prodLabelTimer = undefined;
                        cancelAnimationFrame(chartEl._prodLabelRaf);
                        chartEl._prodLabelRaf = requestAnimationFrame(() => {
                            chartEl._prodLabelRaf = undefined;
                            renderProdSeriesLabels(
                                chartEl,
                                chartContext.w.config.xaxis.categories.length,
                            );
                        });
                    },
                    animationEnd: chartContext => scheduleProdSeriesLabels(
                        chartContext,
                        chartContext.w.config.xaxis.categories.length,
                    ),
                },
            },
            series: [
                { name: 'Schedule', data: prodData.schedule },
                { name: 'Aktual', data: prodData.actual },
                { name: 'Balance', data: prodData.variance },
            ],
            colors: productionChartColors(),
            legend: { ...base().legend, ...dashboardLegendOptions() },
            plotOptions: {
                bar: {
                    columnWidth: isKioskFrame() ? '100%' : '60%',
                    borderRadius: scaledBarRadius(
                        isKioskFrame() ? 16 : isTabletLandscape() ? 8 : 4,
                    ),
                    borderRadiusApplication: 'end',
                    dataLabels: { position: 'top' },
                },
            },
            dataLabels: {
                enabled: false,
            },
            grid: { ...base().grid, padding: { top: 18, bottom: 18 } },
            stroke: { show: true, width: 2, colors: ['transparent'] },
            xaxis: {
                categories: prodData.labels,
                axisBorder: { show: false },
                axisTicks: { show: false },
                labels: prodAxisLabel(chartEl),
            },
            yaxis: {
                min: productionAxisMinimum,
                labels: prodAxisLabel(chartEl),
            },
            tooltip: { y: { formatter: v => v + ' m' } },
        });
        const prodCharts = [...document.querySelectorAll('[data-chart="prod"]')]
            .map(el => addChart(el, () => prodOptions(el)));

        const clearScheduledProdSeriesLabels = chartEl => {
            chartEl._prodLabelAnimationEnded = false;
            clearTimeout(chartEl._prodLabelTimer);
            chartEl._prodLabelTimer = undefined;
            cancelAnimationFrame(chartEl._prodLabelRaf);
            chartEl._prodLabelRaf = undefined;
            const svg = chartEl.querySelector('.apexcharts-canvas > svg');
            if (svg) clearProdSeriesLabels(svg);
        };
        ['fullscreenchange', 'webkitfullscreenchange'].forEach(eventName => {
            document.addEventListener(eventName, () => {
                document.querySelectorAll('[data-chart="prod"]').forEach(chartEl => {
                    clearScheduledProdSeriesLabels(chartEl);
                });
            });
        });

        const productionSlideIndex = slides.findIndex(slide => slide.dataset.title === 'Production');
        const productionChartElements = {
            achievement: document.querySelector('[data-production-chart="achievement"]'),
            today: document.querySelector('[data-production-chart="today"]'),
            monthly: document.querySelector('[data-production-chart="monthly"]'),
        };
        const productionChartData = {
            achievement: {
                schedule: Number(dashboardConfig.productionAchievementInitial?.schedule) || 0,
                actual: Number(dashboardConfig.productionAchievementInitial?.actual) || 0,
                balance: Number(dashboardConfig.productionAchievementInitial?.balance) || 0,
            },
            today: { items: dashboardConfig.productionTodayInitial?.items || [] },
            monthly: dashboardConfig.productionMonthlyInitial || {
                labels: [],
                schedule: [],
                actual: [],
                achievement: [],
            },
        };
        const productionChartText = value => fmtNum(Number(value) || 0) + ' m';
        const productionCharts = {
            achievement: addChart(productionChartElements.achievement, () => {
                const data = productionChartData.achievement;
                return {
                    ...base(),
                    chart: {
                        ...base().chart,
                        type: 'bar',
                        redrawOnParentResize: true,
                        events: productionSeriesLabelEvents(),
                    },
                    series: [
                        { name: 'Schedule', data: [data.schedule] },
                        { name: 'Aktual', data: [data.actual] },
                        { name: 'Balance', data: [data.balance] },
                    ],
                    colors: productionChartColors(),
                    stroke: {
                        show: true,
                        width: 3,
                        colors: [getComputedStyle(productionChartElements.achievement.closest('.dash-card')).backgroundColor],
                    },
                    plotOptions: {
                        bar: {
                            horizontal: false,
                            columnWidth: isKioskFrame() ? '80%' : '68%',
                            borderRadius: scaledBarRadius(12),
                            borderRadiusApplication: 'end',
                            distributed: false,
                            dataLabels: { position: 'top' },
                        },
                    },
                    dataLabels: {
                        enabled: false,
                    },
                    xaxis: {
                        categories: [''],
                        labels: { show: false },
                        axisBorder: { show: false },
                        axisTicks: { show: false },
                    },
                    yaxis: {
                        min: productionAxisMinimum,
                        labels: {
                            style: { colors: textColor(), fontSize: isFullscreen() ? '14px' : '11px' },
                            formatter: value => fmtNum(value),
                        },
                    },
                    legend: { ...base().legend, ...dashboardLegendOptions() },
                    tooltip: { y: { formatter: productionChartText } },
                    grid: { ...base().grid, padding: { left: 8, right: 12, top: 18, bottom: 4 } },
                };
            }),
            today: addChart(productionChartElements.today, () => {
                const data = productionChartData.today;
                return {
                    ...base(),
                    chart: {
                        ...base().chart,
                        type: 'bar',
                        redrawOnParentResize: true,
                        events: productionSeriesLabelEvents(),
                    },
                    series: [
                        { name: 'Schedule', data: data.items.map(item => item.schedule) },
                        { name: 'Aktual', data: data.items.map(item => item.actual) },
                        { name: 'Balance', data: data.items.map(item => item.balance) },
                    ],
                    colors: productionChartColors(),
                    stroke: {
                        show: true,
                        width: 3,
                        colors: [getComputedStyle(productionChartElements.today.closest('.dash-card')).backgroundColor],
                    },
                    plotOptions: {
                        bar: {
                            horizontal: false,
                            columnWidth: isKioskFrame() ? '80%' : '68%',
                            borderRadius: scaledBarRadius(12),
                            borderRadiusApplication: 'end',
                            dataLabels: { position: 'top' },
                        },
                    },
                    dataLabels: {
                        enabled: false,
                    },
                    xaxis: {
                        categories: data.items.map(item => item.label),
                        labels: {
                            rotate: -25,
                            rotateAlways: false,
                            hideOverlappingLabels: true,
                            trim: true,
                            maxHeight: 52,
                            style: { colors: textColor(), fontSize: isFullscreen() ? '13px' : '10px' },
                        },
                        axisBorder: { show: false },
                        axisTicks: { show: false },
                    },
                    yaxis: {
                        min: productionAxisMinimum,
                        labels: {
                            style: { colors: textColor(), fontSize: isFullscreen() ? '13px' : '10px' },
                            formatter: value => fmtNum(value),
                        },
                    },
                    legend: { ...base().legend, ...dashboardLegendOptions() },
                    tooltip: { y: { formatter: productionChartText } },
                    grid: { ...base().grid, padding: { left: 8, right: 12, top: 18, bottom: 0 } },
                };
            }),
            monthly: addChart(productionChartElements.monthly, () => {
                const data = productionChartData.monthly;
                return {
                    ...base(),
                    chart: {
                        ...base().chart,
                        type: 'line',
                        redrawOnParentResize: true,
                        animations: {
                            enabled: true,
                            speed: 900,
                            animateGradually: { enabled: false },
                            dynamicAnimation: { speed: 450 },
                        },
                    },
                    series: [
                        { name: 'Schedule', type: 'column', data: data.schedule },
                        { name: 'Aktual', type: 'column', data: data.actual },
                    ],
                    colors: productionChartColors().slice(0, 2),
                    plotOptions: {
                        bar: {
                            columnWidth: isTabletLandscape() || isKioskFrame() ? '80%' : '58%',
                            borderRadius: scaledBarRadius(8),
                            borderRadiusApplication: 'end',
                        },
                    },
                    stroke: { width: [0, 0] },
                    dataLabels: { enabled: false },
                    xaxis: {
                        categories: data.labels.map(label => label.slice(-2)),
                        labels: { style: { colors: textColor(), fontSize: isFullscreen() ? '13px' : '10px' } },
                        axisBorder: { show: false },
                        axisTicks: { show: false },
                    },
                    yaxis: {
                        labels: { style: { colors: textColor(), fontSize: isFullscreen() ? '13px' : '10px' }, formatter: value => fmtNum(value) },
                        title: { text: 'Meter', style: { color: textColor() } },
                    },
                    legend: { ...base().legend, ...dashboardLegendOptions() },
                    tooltip: {
                        shared: true,
                        y: { formatter: productionChartText },
                    },
                    grid: { ...base().grid, padding: { left: 8, right: 16, top: 0, bottom: 0 } },
                };
            }),
        };
        let productionChartResizeTimer;
        let renderedProductionChartScale = productionChartScale();
        const resizeProductionCharts = () => {
            clearTimeout(productionChartResizeTimer);
            productionChartResizeTimer = window.setTimeout(() => {
                const scale = productionChartScale();
                if (Math.abs(scale - renderedProductionChartScale) < 0.001) return;
                renderedProductionChartScale = scale;
                if (activeSlide === productionSlideIndex) {
                    Object.values(productionCharts).forEach(chart => chart.render());
                }
            }, 120);
        };
        window.addEventListener('resize', resizeProductionCharts);
        if (window.parent !== window) {
            window.parent.addEventListener('resize', resizeProductionCharts);
        }
        let productionEntranceRenderQueue = null;
        const renderProductionChart = name => {
            if (productionEntranceRenderQueue) {
                productionEntranceRenderQueue.add(name);
                return;
            }

            productionCharts[name].render();
        };

        const productionAchievementDate = document.querySelector('[data-production-achievement-date]');
        const productionAchievementDateInput = document.querySelector('[data-production-achievement-date-picker]');
        const productionLastWorkdayBadge = document.querySelector('[data-production-last-workday]');
        const productionAchievementPercent = document.querySelector('[data-production-achievement-percent]');
        const productionAchievementEmpty = document.querySelector('[data-production-achievement-empty]');
        const productionTodayDate = document.querySelector('[data-production-today-date]');
        const productionTodayDateInput = document.querySelector('[data-production-today-date-picker]');
        const productionTodayEmpty = document.querySelector('[data-production-today-empty]');
        const productionMonthlyEmpty = document.querySelector('[data-production-monthly-empty]');
        const productionDowntimeCard = document.querySelector('[data-production-downtime-card]');
        const productionDowntimeDate = document.querySelector('[data-production-downtime-date]');
        const productionDowntimeDateInput = document.querySelector('[data-production-downtime-date-picker]');
        const productionDowntimeFallback = document.querySelector('[data-production-downtime-fallback]');
        const productionDowntimeTotal = document.querySelector('[data-production-downtime-total]');
        const productionDowntimeCount = document.querySelector('[data-production-downtime-count]');
        const productionDowntimeFactors = document.querySelector('[data-production-downtime-factors]');
        const productionDowntimeList = document.querySelector('[data-production-downtime-list]');
        const productionDowntimeLoading = document.querySelector('[data-production-downtime-loading]');
        const productionDowntimeEmpty = document.querySelector('[data-production-downtime-empty]');
        const productionMonthlySub = document.querySelector('[data-production-monthly-sub]');
        const productionRangeInput = document.querySelector('[data-production-range]');
        const productionMonthFormatter = new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
            timeZone: 'UTC',
        });
        const productionMonthLabelFormatter = new Intl.DateTimeFormat('id-ID', {
            month: 'long',
            year: 'numeric',
            timeZone: 'UTC',
        });
        const productionDateRangeFormatter = new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            timeZone: 'UTC',
        });
        const productionMonthBounds = month => {
            const [year, monthNumber] = month.split('-').map(Number);
            return [
                dateAtUtc(year, monthNumber, 1),
                dateAtUtc(year, monthNumber + 1, 0),
            ];
        };
        let productionMonth = today.slice(0, 7);
        let productionRange = null;
        let productionRangePicker;
        let productionAchievementDatePicker;
        let productionTodayDatePicker;
        let productionDowntimeDatePicker;
        let productionAchievementSelectedDate = null;
        let productionTodaySelectedDate = null;
        let productionDowntimeSelectedDate = null;
        let productionTodayPayloadKey;
        let productionDowntimePayloadKey;
        let productionDowntimeHasLoaded = false;
        let productionInitialLoadHandled = false;
        let productionMonthlyInitialStale = false;
        let productionDefaultDate = today;
        const productionChartCacheKeys = {};
        let productionMonthlyController;
        let productionAchievementController;
        let productionTodayController;
        let productionDowntimeController;
        let productionDowntimeScrollTimer;
        const productionPrefetches = new Map();

        const jakartaToday = () => {
            const parts = new Intl.DateTimeFormat('en-CA', {
                timeZone: 'Asia/Jakarta',
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
            }).formatToParts(new Date());
            const dateParts = Object.fromEntries(parts.map(({ type, value }) => [type, value]));
            return `${dateParts.year}-${dateParts.month}-${dateParts.day}`;
        };

        const stopProductionDowntimeAutoScroll = () => {
            clearInterval(productionDowntimeScrollTimer);
            productionDowntimeScrollTimer = undefined;
        };

        const productionDowntimeScrollBlocked = () =>
            activeSlide !== productionSlideIndex ||
            !modal.hidden ||
            !trendModal.hidden ||
            !safetyAccidentModal.hidden ||
            Boolean(document.querySelector('.flatpickr-calendar.open')) ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        const setProductionDowntimeState = (state, message) => {
            productionDowntimeList.replaceChildren(productionDowntimeLoading, productionDowntimeEmpty);
            productionDowntimeLoading.hidden = state !== 'loading' && state !== 'error';
            productionDowntimeEmpty.hidden = state !== 'empty';
            if (message) productionDowntimeLoading.textContent = message;
        };

        const startProductionDowntimeAutoScroll = () => {
            stopProductionDowntimeAutoScroll();
            if (productionDowntimeScrollBlocked() ||
                productionDowntimeCard.matches(':hover') ||
                productionDowntimeList.scrollHeight <= productionDowntimeList.clientHeight) {
                return;
            }

            let direction = 1;
            productionDowntimeScrollTimer = setInterval(() => {
                if (productionDowntimeScrollBlocked() || productionDowntimeCard.matches(':hover')) {
                    stopProductionDowntimeAutoScroll();
                    return;
                }
                const maxScroll = productionDowntimeList.scrollHeight - productionDowntimeList.clientHeight;
                if (maxScroll <= 0) {
                    stopProductionDowntimeAutoScroll();
                    return;
                }
                productionDowntimeList.scrollTop += direction * 0.45;
                if (productionDowntimeList.scrollTop >= maxScroll) direction = -1;
                if (productionDowntimeList.scrollTop <= 0) direction = 1;
            }, 40);
        };

        productionDowntimeCard.addEventListener('mouseenter', () => {
            stopProductionDowntimeAutoScroll();
        });
        productionDowntimeCard.addEventListener('mouseleave', startProductionDowntimeAutoScroll);

        const escapeDowntimeHtml = value => String(value ?? '').replace(/[&<>"']/g, character => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
        })[character]);

        const loadProductionDowntime = async (
            date,
            signal,
            { realtime = false, forceRender = false } = {},
        ) => {
            const data = await fetchProductionJson(
                dashboardConfig.productionDowntimeUrl,
                date ? { tanggal: date } : {},
                signal,
            );
            if (signal?.aborted || activeSlide !== productionSlideIndex) return;
            const payloadKey = JSON.stringify(data);
            if (payloadKey === productionDowntimePayloadKey && !forceRender) return;

            const scrollTop = productionDowntimeList.scrollTop;
            const wasLoaded = productionDowntimeHasLoaded;
            const items = Array.isArray(data.items) ? data.items : [];
            productionDowntimeDate.textContent = data.tanggal
                ? productionMonthFormatter.format(dateAtUtc(...data.tanggal.split('-').map(Number)))
                : 'Tanggal tidak tersedia';
            if (data.tanggal) productionDowntimeDatePicker.setDate(data.tanggal, false);
            productionDowntimeFallback.hidden = data.is_fallback !== true || date !== null;
            productionDowntimeTotal.textContent =
                fmtNum(Number(data.total_duration_minutes) || 0) + ' mnt';
            productionDowntimeCount.textContent =
                (Number(data.incident_count) || 0) + ' kejadian';

            const factors = Object.entries(data.factor_totals || {})
                .filter(([, minutes]) => Number(minutes) > 0);
            productionDowntimeFactors.innerHTML = factors.map(([factor, minutes]) =>
                `<span class="production-downtime-factor" data-factor="${escapeDowntimeHtml(factor)}">` +
                `${escapeDowntimeHtml(factor)}: ${escapeDowntimeHtml(fmtNum(Number(minutes)))} mnt</span>`
            ).join('');

            productionDowntimeEmpty.textContent = 'Belum ada downtime pada tanggal ini';
            setProductionDowntimeState(items.length ? 'ready' : 'empty');
            const itemMarkup = items.map(item => {
                const machine = String(item.machine || '-');
                const factor = item.faktor_4m1e || '';
                const dateLabel = item.tanggal
                    ? productionDateRangeFormatter.format(dateAtUtc(...item.tanggal.split('-').map(Number)))
                    : '-';
                const timeLabel = (item.start || '--:--') + '-' + (item.end || '--:--');
                const status = item.duration === null
                    ? (item.end ? 'durasi belum tersedia' : 'downtime masih berlangsung')
                    : `berhenti selama ${escapeDowntimeHtml(fmtNum(Number(item.duration) || 0))} menit`;
                const factorBadge = factor
                    ? `<span class="production-downtime-factor-badge" data-factor="${escapeDowntimeHtml(factor)}">` +
                        `${escapeDowntimeHtml(factor)}</span>`
                    : '';
                return (
                    `<article class="production-downtime-item" role="listitem">` +
                        `<span class="production-downtime-avatar-wrap">` +
                            `<span class="production-downtime-avatar" aria-hidden="true">` +
                                `${escapeDowntimeHtml(machine.trim().slice(0, 2).toUpperCase() || '?')}` +
                            `</span>` +
                            `<span class="production-downtime-dot" data-factor="${escapeDowntimeHtml(factor)}" aria-hidden="true"></span>` +
                        `</span>` +
                        `<div class="production-downtime-item-content">` +
                            `<p class="production-downtime-item-heading">` +
                                `<strong>${escapeDowntimeHtml(machine)}</strong>` +
                                `<span>${status}</span>${factorBadge}` +
                            `</p>` +
                            `<p class="production-downtime-item-time">` +
                                `${escapeDowntimeHtml(dateLabel)} • ${escapeDowntimeHtml(timeLabel)}` +
                            `</p>` +
                            `<p class="production-downtime-item-problem">Problem: ` +
                                `${escapeDowntimeHtml(item.problem || '-')}</p>` +
                        `</div>` +
                    `</article>`
                );
            });
            if (itemMarkup.length) {
                productionDowntimeList.insertAdjacentHTML('beforeend', itemMarkup.join(''));
            }
            if (realtime) {
                productionDowntimeList.scrollTop = scrollTop;
            }
            if (!realtime || !wasLoaded) {
                startProductionDowntimeAutoScroll();
            }
            productionDowntimePayloadKey = payloadKey;
            productionDowntimeHasLoaded = true;
        };

        const fetchProductionJson = async (url, params = {}, signal) => {
            const requestUrl = new URL(url, window.location.origin);
            Object.entries(params).forEach(([key, value]) => requestUrl.searchParams.set(key, value));
            const requestKey = requestUrl.href;
            const prefetchedRequest = productionPrefetches.get(requestKey);
            if (prefetchedRequest) {
                productionPrefetches.delete(requestKey);
                return prefetchedRequest;
            }
            const response = await fetch(requestUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal,
            });
            if (!response.ok) {
                throw new Error(`Permintaan data production gagal: ${response.status}`);
            }
            return response.json();
        };

        const prefetchProductionData = () => {
            const requests = [
                ...(productionInitialLoadHandled
                    ? [
                        [dashboardConfig.productionAchievementUrl, productionAchievementSelectedDate
                            ? { tanggal: productionAchievementSelectedDate }
                            : {}],
                        [dashboardConfig.productionTodayUrl, productionTodaySelectedDate
                            ? { tanggal: productionTodaySelectedDate }
                            : {}],
                    ]
                    : []),
                [dashboardConfig.productionDowntimeUrl, productionDowntimeSelectedDate
                    ? { tanggal: productionDowntimeSelectedDate }
                    : {}],
            ];

            requests.forEach(([url, params]) => {
                const requestUrl = new URL(url, window.location.origin);
                Object.entries(params).forEach(([key, value]) => requestUrl.searchParams.set(key, value));
                const requestKey = requestUrl.href;
                if (productionPrefetches.has(requestKey)) return;

                const request = fetchProductionJson(url, params);
                productionPrefetches.set(requestKey, request);
                request.catch(error => {
                    if (productionPrefetches.get(requestKey) === request) {
                        productionPrefetches.delete(requestKey);
                    }
                    console.error('Gagal memuat awal data production', error);
                });
            });
        };

        const updateProductionKpis = totals => {
            const schedule = Number(totals.schedule) || 0;
            const actual = Number(totals.actual) || 0;
            const balance = Number(totals.balance) || actual - schedule;
            const achievement = Number(totals.achievement) || (schedule > 0 ? actual / schedule * 100 : 0);
            setKpi('kProdSchedule', schedule, { suf: ' m' });
            setKpi('kProdActual', actual, { suf: ' m' });
            setKpi('kProdBalance', balance, { suf: ' m' });
            setKpi('kProdPct', achievement, { dec: 1, suf: '%' });
            const balanceElement = document.getElementById('kProdBalance');
            balanceElement.classList.toggle('neg', balance < 0);
            balanceElement.classList.toggle('pos', balance > 0);
            const achievementElement = document.getElementById('kProdPct');
            achievementElement.classList.toggle('pos', achievement >= 100);
            const statusClasses = [
                'quality-live-green',
                'quality-live-amber',
                'quality-live-red',
                'quality-live-purple',
            ];
            const setCardStatus = (element, status) => {
                const card = element.closest('.quality-source-card');
                card.classList.remove(...statusClasses);
                card.classList.add('quality-live-' + status);
            };
            setCardStatus(balanceElement, balance >= 0 ? 'green' : 'red');
            setCardStatus(achievementElement, achievement >= 100 ? 'green' : 'amber');
        };

        const productionSeriesKey = (name, data) => name === 'achievement'
            ? JSON.stringify([Number(data.schedule) || 0, Number(data.actual) || 0, Number(data.balance) || 0])
            : JSON.stringify((data.items || []).map(item => [
                item.label,
                Number(item.schedule) || 0,
                Number(item.actual) || 0,
                Number(item.balance) || 0,
            ]));

        const applyProductionAchievementData = (data, date = null) => {
            productionChartCacheKeys.achievement = date || 'latest';
            productionChartElements.achievement._productionSeriesKey = productionSeriesKey('achievement', data);
            const hasData = data.has_data === true && Number(data.schedule) > 0;
            productionChartElements.achievement._productionChartReady = hasData;
            productionAchievementEmpty.textContent = 'Belum ada data pencapaian sebelumnya';
            productionAchievementEmpty.hidden = hasData;
            productionChartElements.achievement.hidden = !hasData;
            productionLastWorkdayBadge.hidden = !hasData || date !== null || data.is_yesterday === true;
            if (data.tanggal) productionAchievementDatePicker.setDate(data.tanggal, false);
            if (!hasData) {
                productionAchievementDate.textContent = data.tanggal
                    ? productionMonthFormatter.format(dateAtUtc(...data.tanggal.split('-').map(Number)))
                    : 'Tidak ada tanggal pencapaian';
                productionAchievementPercent.textContent = '0%';
                productionChartData.achievement = { schedule: 0, actual: 0, balance: 0 };
                return false;
            }

            const [year, month, day] = data.tanggal.split('-').map(Number);
            productionAchievementDate.textContent = productionMonthFormatter.format(dateAtUtc(year, month, day));
            productionAchievementPercent.textContent = fmtNum(data.achievement, 1) + '%';
            productionChartData.achievement = {
                schedule: Number(data.schedule),
                actual: Number(data.actual),
                balance: Number(data.balance),
            };
            return true;
        };

        const loadProductionAchievement = async (date, signal) => {
            const data = await fetchProductionJson(
                dashboardConfig.productionAchievementUrl,
                date ? { tanggal: date } : {},
                signal,
            );
            if (signal?.aborted || activeSlide !== productionSlideIndex) return;
            const previousSeriesKey = productionChartElements.achievement._productionSeriesKey;
            if (!applyProductionAchievementData(data, date) ||
                previousSeriesKey === productionChartElements.achievement._productionSeriesKey) return;

            const series = [
                { name: 'Schedule', data: [Number(data.schedule)] },
                { name: 'Aktual', data: [Number(data.actual)] },
                { name: 'Balance', data: [Number(data.balance)] },
            ];
            const updated = await productionCharts.achievement.update({
                chart: { animations: { enabled: false } },
            }, series, false, signal);
            if (!updated && !signal?.aborted && activeSlide === productionSlideIndex) {
                renderProductionChart('achievement');
            }
        };

        const applyProductionTodayData = (data, date = productionTodaySelectedDate) => {
            productionChartCacheKeys.today = date || productionDefaultDate;
            productionChartElements.today._productionSeriesKey = productionSeriesKey('today', data);
            const payloadKey = JSON.stringify(data);
            const hasData = data.has_data === true && data.items.length > 0;
            productionChartElements.today._productionChartReady = hasData;
            productionTodayEmpty.textContent = 'Belum ada schedule pada tanggal ini';
            productionTodayEmpty.hidden = hasData;
            productionChartElements.today.hidden = !hasData;
            productionTodayDate.textContent = data.tanggal
                ? productionMonthFormatter.format(dateAtUtc(...data.tanggal.split('-').map(Number)))
                : 'Tanggal tidak tersedia';
            if (data.tanggal) productionTodayDatePicker.setDate(data.tanggal, false);
            productionChartData.today = { items: data.items };
            productionTodayPayloadKey = payloadKey;
            return hasData;
        };

        const loadProductionToday = async (date, signal, { realtime = false } = {}) => {
            const data = await fetchProductionJson(
                dashboardConfig.productionTodayUrl,
                date ? { tanggal: date } : {},
                signal,
            );
            if (signal?.aborted || activeSlide !== productionSlideIndex) return;
            const payloadKey = JSON.stringify(data);
            if (realtime && payloadKey === productionTodayPayloadKey) return;

            const previousSeriesKey = productionChartElements.today._productionSeriesKey;
            if (!applyProductionTodayData(data, date) ||
                previousSeriesKey === productionChartElements.today._productionSeriesKey) return;

            const series = [
                { name: 'Schedule', data: data.items.map(item => item.schedule) },
                { name: 'Aktual', data: data.items.map(item => item.actual) },
                { name: 'Balance', data: data.items.map(item => item.balance) },
            ];
            const updated = await productionCharts.today.update({
                chart: { animations: { enabled: false } },
                xaxis: { categories: data.items.map(item => item.label) },
            }, series, false, signal);
            if (!updated && !signal?.aborted && activeSlide === productionSlideIndex) {
                renderProductionChart('today');
            }
        };

        const applyProductionMonthlyData = (data, start, end) => {
            if (!Array.isArray(data.labels) || !Array.isArray(data.schedule) ||
                !Array.isArray(data.actual) || !Array.isArray(data.achievement) ||
                data.labels.length !== data.schedule.length ||
                data.labels.length !== data.actual.length ||
                data.labels.length !== data.achievement.length) {
                throw new Error('Format data monthly production tidak valid.');
            }

            productionChartCacheKeys.monthly = `${start}|${end}`;
            productionChartData.monthly = data;
            const hasData = Number(data.totals?.schedule) > 0 || Number(data.totals?.actual) > 0;
            productionChartElements.monthly._productionChartReady = hasData;
            productionChartElements.monthly.hidden = !hasData;
            productionMonthlyEmpty.hidden = hasData;
            const startDate = dateAtUtc(...start.split('-').map(Number));
            const endDate = dateAtUtc(...end.split('-').map(Number));
            productionMonthlySub.textContent = start.slice(0, 7) === end.slice(0, 7) &&
                startDate.getUTCDate() === 1 &&
                endDate.getUTCDate() === productionMonthBounds(start.slice(0, 7))[1].getUTCDate()
                ? productionMonthLabelFormatter.format(startDate)
                : productionDateRangeFormatter.format(startDate) + ' - ' + productionDateRangeFormatter.format(endDate);
            updateProductionKpis(data.totals);
            return hasData;
        };

        const loadProductionMonthly = async (start, end, signal) => {
            const data = await fetchProductionJson(
                dashboardConfig.productionMonthlyUrl,
                { start, end },
                signal,
            );
            if (signal?.aborted || activeSlide !== productionSlideIndex) return;
            if (applyProductionMonthlyData(data, start, end)) renderProductionChart('monthly');
            if (dashboardConfig.productionMonthlyInitial?.start === start &&
                dashboardConfig.productionMonthlyInitial?.end === end) {
                productionMonthlyInitialStale = false;
            }
        };

        const showProductionLoadError = (selector, message) => {
            const element = document.querySelector(selector);
            element.textContent = message;
            element.hidden = false;
        };

        const refreshProductionAchievement = date => {
            productionAchievementController?.abort();
            productionAchievementController = new AbortController();
            return loadProductionAchievement(date, productionAchievementController.signal).catch(error => {
                if (error.name !== 'AbortError') {
                    console.error('Gagal memuat pencapaian production', error);
                    showProductionLoadError('[data-production-achievement-empty]', 'Gagal memuat data pencapaian.');
                }
            });
        };

        const refreshProductionToday = ({ realtime = false } = {}) => {
            if (activeSlide !== productionSlideIndex) return;
            productionTodayController?.abort();
            productionTodayController = new AbortController();
            return loadProductionToday(productionTodaySelectedDate, productionTodayController.signal, { realtime }).catch(error => {
                if (error.name !== 'AbortError') {
                    console.error('Gagal memuat schedule production', error);
                    showProductionLoadError('[data-production-today-empty]', 'Gagal memuat schedule production.');
                }
            });
        };

        const refreshProductionDowntime = (date, { realtime = false, showLoading = false } = {}) => {
            if (activeSlide !== productionSlideIndex) return;
            productionDowntimeController?.abort();
            productionDowntimeController = new AbortController();
            if (showLoading) {
                stopProductionDowntimeAutoScroll();
                productionDowntimeList.scrollTop = 0;
                setProductionDowntimeState('loading', 'Memuat data downtime...');
            }
            loadProductionDowntime(date, productionDowntimeController.signal, {
                realtime,
                forceRender: showLoading,
            }).catch(error => {
                if (error.name !== 'AbortError') {
                    console.error('Gagal memuat downtime production', error);
                    if (!realtime) setProductionDowntimeState('error', 'Gagal memuat data downtime.');
                }
            });
        };

        const refreshProductionMonthly = (start, end) => {
            if (activeSlide !== productionSlideIndex) return;
            productionMonthlyController?.abort();
            productionMonthlyController = new AbortController();
            return loadProductionMonthly(start, end, productionMonthlyController.signal).catch(error => {
                if (error.name !== 'AbortError') {
                    console.error('Gagal memuat monthly production', error);
                    productionMonthlySub.textContent = 'Gagal memuat data monthly production.';
                }
            });
        };

        const finishProductionEntranceRender = (queue, loads) => {
            Promise.all(loads).then(() => {
                if (productionEntranceRenderQueue !== queue ||
                    activeSlide !== productionSlideIndex) return;
                productionEntranceRenderQueue = null;
                queue.forEach(name => productionCharts[name].render());
            });
        };

        const renderCachedProductionCharts = (start, end) => {
            const cacheKeys = {
                achievement: productionAchievementSelectedDate || 'latest',
                today: productionTodaySelectedDate || productionDefaultDate,
                monthly: `${start}|${end}`,
            };
            Object.entries(cacheKeys).forEach(([name, cacheKey]) => {
                const chartElement = productionChartElements[name];
                if (productionChartCacheKeys[name] !== cacheKey ||
                    chartElement._productionChartReady !== true) return;

                productionEntranceRenderQueue?.delete(name);
                productionCharts[name].render();
            });
        };

        const activateProduction = ({ forceRefresh = false } = {}) => {
            const currentDate = jakartaToday();
            if (currentDate !== productionDefaultDate) {
                productionDefaultDate = currentDate;
                if (productionTodaySelectedDate === null) {
                    productionTodayDatePicker.setDate(currentDate, false);
                }
            }
            const hasVisitedProduction = productionInitialLoadHandled;
            productionMonthlyController?.abort();
            productionMonthlyController = new AbortController();
            productionEntranceRenderQueue = new Set();
            const entranceRenderQueue = productionEntranceRenderQueue;
            const useInitialCharts = !productionInitialLoadHandled &&
                !forceRefresh &&
                dashboardConfig.today === currentDate &&
                dashboardConfig.productionAchievementInitial &&
                dashboardConfig.productionTodayInitial;
            productionInitialLoadHandled = true;
            let achievementLoad;
            let todayLoad;
            if (useInitialCharts) {
                if (applyProductionAchievementData(dashboardConfig.productionAchievementInitial)) {
                    renderProductionChart('achievement');
                }
                if (applyProductionTodayData(dashboardConfig.productionTodayInitial)) {
                    renderProductionChart('today');
                }
                achievementLoad = Promise.resolve();
                todayLoad = Promise.resolve();
            } else {
                achievementLoad = refreshProductionAchievement(productionAchievementSelectedDate);
                todayLoad = refreshProductionToday();
            }
            refreshProductionDowntime(productionDowntimeSelectedDate, {
                showLoading: !productionDowntimeHasLoaded,
            });
            const [monthStart, monthEnd] = productionRange || productionMonthBounds(productionMonth);
            if (productionRangePicker) {
                productionRangePicker.setDate([monthStart, monthEnd], false);
            }
            const start = flatpickr.formatDate(monthStart, 'Y-m-d');
            const end = flatpickr.formatDate(monthEnd, 'Y-m-d');
            const initialData = dashboardConfig.productionMonthlyInitial;
            let monthlyLoad = Promise.resolve();
            if (initialData?.start === start && initialData?.end === end &&
                !productionMonthlyInitialStale) {
                if (applyProductionMonthlyData(initialData, start, end)) {
                    renderProductionChart('monthly');
                }
            } else {
                monthlyLoad = refreshProductionMonthly(start, end);
            }
            if (hasVisitedProduction) renderCachedProductionCharts(start, end);
            finishProductionEntranceRender(entranceRenderQueue, [
                achievementLoad,
                todayLoad,
                monthlyLoad,
            ]);
        };

        const deactivateProduction = () => {
            stopProductionDowntimeAutoScroll();
            productionEntranceRenderQueue = null;
            productionAchievementController?.abort();
            productionAchievementController = undefined;
            productionTodayController?.abort();
            productionTodayController = undefined;
            productionDowntimeController?.abort();
            productionDowntimeController = undefined;
            productionMonthlyController?.abort();
            productionMonthlyController = undefined;
        };

        const configureDatePickerAccessibility = (input, picker) => {
            const inputId = input.id;
            if (!inputId) return;

            const label = input.getAttribute('aria-label') ||
                `Rentang tanggal ${input.closest('.dash-card')?.querySelector('.dash-title')?.textContent?.trim() || 'dashboard'}`;
            input.setAttribute('aria-label', label);

            if (picker.altInput) {
                picker.altInput.id = `${inputId}-display`;
                picker.altInput.setAttribute('aria-label', label);
            }

            const month = picker.calendarContainer.querySelector('.flatpickr-monthDropdown-months');
            const year = picker.calendarContainer.querySelector('.numInput.cur-year');
            if (month) {
                month.id = `${inputId}-calendar-month`;
                month.setAttribute('aria-label', `Bulan kalender ${label}`);
            }
            if (year) {
                year.id = `${inputId}-calendar-year`;
                year.setAttribute('aria-label', `Tahun kalender ${label}`);
            }
        };

        const createViewportCalendarPosition = () => {
            let calendarFrame;
            let picker;
            const positionCalendar = () => {
                cancelAnimationFrame(calendarFrame);
                calendarFrame = requestAnimationFrame(() => {
                    if (!picker?.isOpen) return;

                    const anchor = picker.altInput || picker.input;
                    const bounds = anchor.getBoundingClientRect();
                    const calendar = picker.calendarContainer;
                    const gap = 6;
                    const padding = 8;
                    const openAbove = window.innerHeight - bounds.bottom < calendar.offsetHeight + gap &&
                        bounds.top >= calendar.offsetHeight + gap;
                    const top = openAbove
                        ? bounds.top - calendar.offsetHeight - gap
                        : bounds.bottom + gap;
                    const left = bounds.right - calendar.offsetWidth;

                    calendar.style.position = 'fixed';
                    calendar.style.top = Math.max(padding, Math.min(top, window.innerHeight - calendar.offsetHeight - padding)) + 'px';
                    calendar.style.left = Math.max(padding, Math.min(left, window.innerWidth - calendar.offsetWidth - padding)) + 'px';
                    calendar.style.right = 'auto';
                    calendar.style.bottom = 'auto';
                });
            };
            const onOpen = (_, __, instance) => {
                picker = instance;
                picker.calendarContainer.style.position = 'fixed';
                positionCalendar();
                window.addEventListener('resize', positionCalendar);
                window.addEventListener('scroll', positionCalendar, true);
            };
            const onClose = (_, __, instance) => {
                cancelAnimationFrame(calendarFrame);
                window.removeEventListener('resize', positionCalendar);
                window.removeEventListener('scroll', positionCalendar, true);
                instance.calendarContainer.style.position = '';
                instance.calendarContainer.style.top = '';
                instance.calendarContainer.style.left = '';
                instance.calendarContainer.style.right = '';
                instance.calendarContainer.style.bottom = '';
                picker = undefined;
            };

            return { onOpen, onClose };
        };

        const productionSingleDateOptions = {
            mode: 'single',
            dateFormat: 'Y-m-d',
            allowInput: false,
            disableMobile: true,
            altInput: true,
            altFormat: 'M j, Y',
            altInputClass: 'range-input',
            onReady: (_, __, picker) => configureDatePickerAccessibility(picker.input, picker),
        };
        const previousProductionDate = dateAtUtc(...today.split('-').map(Number));
        previousProductionDate.setUTCDate(previousProductionDate.getUTCDate() - 1);
        const productionAchievementCalendarPosition = createViewportCalendarPosition();
        productionAchievementDatePicker = flatpickr(productionAchievementDateInput, {
            ...productionSingleDateOptions,
            defaultDate: previousProductionDate.toISOString().slice(0, 10),
            onOpen: [stopProductionDowntimeAutoScroll, productionAchievementCalendarPosition.onOpen],
            onClose: [productionAchievementCalendarPosition.onClose, startProductionDowntimeAutoScroll],
            onChange: dates => {
                if (!dates.length) return;
                productionAchievementSelectedDate = flatpickr.formatDate(dates[0], 'Y-m-d');
                if (activeSlide === productionSlideIndex) {
                    refreshProductionAchievement(productionAchievementSelectedDate);
                }
            },
        });
        const productionTodayCalendarPosition = createViewportCalendarPosition();
        productionTodayDatePicker = flatpickr(productionTodayDateInput, {
            ...productionSingleDateOptions,
            defaultDate: today,
            onOpen: [stopProductionDowntimeAutoScroll, productionTodayCalendarPosition.onOpen],
            onClose: [productionTodayCalendarPosition.onClose, startProductionDowntimeAutoScroll],
            onChange: dates => {
                if (!dates.length) return;
                productionTodaySelectedDate = flatpickr.formatDate(dates[0], 'Y-m-d');
                if (activeSlide === productionSlideIndex) refreshProductionToday();
            },
        });
        const productionDowntimeCalendarPosition = createViewportCalendarPosition();
        productionDowntimeDatePicker = flatpickr(productionDowntimeDateInput, {
            ...productionSingleDateOptions,
            onOpen: [stopProductionDowntimeAutoScroll, productionDowntimeCalendarPosition.onOpen],
            onClose: [productionDowntimeCalendarPosition.onClose, startProductionDowntimeAutoScroll],
            onChange: dates => {
                if (!dates.length) return;
                productionDowntimeSelectedDate = flatpickr.formatDate(dates[0], 'Y-m-d');
                if (activeSlide === productionSlideIndex) {
                    refreshProductionDowntime(productionDowntimeSelectedDate, {
                        showLoading: true,
                    });
                }
            },
        });

        const productionRangeCalendarPosition = createViewportCalendarPosition();
        productionRangePicker = flatpickr(productionRangeInput, {
            mode: 'range',
            dateFormat: 'Y-m-d',
            allowInput: false,
            disableMobile: true,
            altInput: true,
            altFormat: 'M j, Y',
            altInputClass: 'range-input',
            onReady: (_, __, picker) => configureDatePickerAccessibility(picker.input, picker),
            defaultDate: productionMonthBounds(productionMonth),
            locale: { rangeSeparator: ' - ' },
            onOpen: [stopProductionDowntimeAutoScroll, productionRangeCalendarPosition.onOpen],
            onClose: [productionRangeCalendarPosition.onClose, startProductionDowntimeAutoScroll],
            onChange: dates => {
                if (dates.length !== 2) return;
                productionMonth = toMonthKey(dates[0]);
                productionRange = [new Date(dates[0]), new Date(dates[1])];
                if (activeSlide === productionSlideIndex) {
                    refreshProductionMonthly(
                        flatpickr.formatDate(dates[0], 'Y-m-d'),
                        flatpickr.formatDate(dates[1], 'Y-m-d'),
                    );
                }
            },
        });
        productionRangeInput.closest('.range-box').addEventListener('click', () => productionRangePicker.open());
        document.querySelector('[data-production-month-previous]').addEventListener('click', () => {
            const [year, month] = productionMonth.split('-').map(Number);
            productionMonth = toMonthKey(dateAtUtc(year, month - 1, 1));
            const [start, end] = productionMonthBounds(productionMonth);
            productionRange = [start, end];
            productionRangePicker.setDate([start, end], true);
        });
        document.querySelector('[data-production-month-next]').addEventListener('click', () => {
            const [year, month] = productionMonth.split('-').map(Number);
            productionMonth = toMonthKey(dateAtUtc(year, month + 1, 1));
            const [start, end] = productionMonthBounds(productionMonth);
            productionRange = [start, end];
            productionRangePicker.setDate([start, end], true);
        });

        /* ================== CHART WORK ACCIDENT (slide 1 & 2) ================== */
        let accData = acc;
        let accSummaryData = accSummary;
        const accOptions = (chartData, compactLabels = false, pulseToday = false) => {
            const accidentColors = ['#f04438', '#98a2b3'];
            const todayIndex = chartData.periods?.findIndex(period =>
                period.start <= today && period.end >= today
            ) ?? -1;
            const markTodayPoint = chartContext => {
                if (!pulseToday || todayIndex < 0) return;
                chartContext.el
                    .querySelector(`.apexcharts-marker[index="0"][rel="${todayIndex}"]`)
                    ?.classList.add('work-accident-current-marker');
            };
            const pastData = chartData.data.map((value, index) =>
                chartData.periods[index].start <= today ? value : null
            );
            const futureData = chartData.data.map((value, index) =>
                chartData.periods[index].start >= today ? value : null
            );
            const maxValue = chartData.data.reduce((max, value) => Math.max(max, value), 2);
            const futureMarkers = todayIndex >= 0
                ? [
                    {
                        seriesIndex: 0,
                        dataPointIndex: todayIndex,
                        size: 8,
                        fillColor: accidentColors[0],
                        strokeColor: accidentColors[0],
                    },
                    { seriesIndex: 1, dataPointIndex: todayIndex, size: 0 },
                ]
                : [];

            return {
                ...base(),
                chart: {
                    ...base().chart,
                    type: 'line',
                    events: {
                        ...(pulseToday
                            ? { mounted: markTodayPoint, updated: markTodayPoint }
                            : {}),
                        dataPointSelection: (_event, _chart, config) => {
                            const period = chartData.periods?.[config.dataPointIndex];
                            if (period) loadSafetyAccidents(period);
                        },
                    },
                },
                series: [
                    { name: 'Work Accident', data: pastData },
                    { name: 'Work Accident', data: futureData },
                ],
                colors: accidentColors,
                legend: { show: false },
                stroke: { show: true, width: 3, curve: ['straight', 'smooth'], colors: accidentColors },
                markers: {
                    size: 4,
                    colors: accidentColors,
                    strokeColors: accidentColors,
                    strokeWidth: 0,
                    discrete: futureMarkers,
                    hover: { size: 6 },
                },
                tooltip: {
                    intersect: true,
                    shared: false,
                    custom: ({ dataPointIndex }) => {
                        const value = chartData.data[dataPointIndex] ?? 0;
                        const label = chartData.labels[dataPointIndex] ?? '';
                        return `<div class="apexcharts-tooltip-title">${label}</div><div class="apexcharts-tooltip-series-group apexcharts-active"><span class="apexcharts-tooltip-text-y-label">Work Accident: </span><span class="apexcharts-tooltip-text-y-value">${value}</span></div>`;
                    },
                },
                xaxis: {
                    categories: chartData.labels,
                    axisBorder: { show: false },
                    axisTicks: { show: false },
                    labels: {
                        ...axisLabel(),
                        hideOverlappingLabels: true,
                        formatter: value => {
                            const index = chartData.labels.indexOf(value);
                            if (compactLabels && chartData.labels.length > 14 && index >= 0 && index % 2) {
                                return '';
                            }

                            return dateDayLabel(value);
                        },
                    },
                },
                yaxis: {
                    min: -0.15,
                    max: maxValue + 0.15,
                    tickAmount: maxValue,
                    labels: {
                        formatter: v => Math.round(v),
                        style: { colors: textColor() },
                    },
                },
            };
        };
        const accCharts = [...document.querySelectorAll('[data-chart="acc"]')]
            .map(el => addChart(el, () => accOptions(accData, false, true)));
        const accSummaryCharts = [...document.querySelectorAll('[data-chart="acc_summary"]')]
            .map(el => addChart(el, () => accOptions(accSummaryData, true, true)));

        /* ================== CHART EXTERNAL & INTERNAL (slide 1 & 5 & 6) ================== */
        const internalFlowColor = '#eab308';
        const flowPalette = ['#2a78d6', '#eb6834', '#1baf7a', '#eda100', '#e87ba4', '#008300', '#6250d6'];
        const flowPaletteFull = [...flowPalette, '#0ea5c9', '#a0522d', '#667085'];

        const flowInstances = [];

        const createFlow = root => {
            const el = root.querySelector('[data-flow-chart]');
            const fixedSource = root.dataset.flowSource || null;
            const rangeName = root.dataset.flowRange || 'flow';
            const isSummaryFlow = root.closest('.slide')?.dataset.title === 'Ringkasan';
            const state = {
                data: dashboardConfig[rangeName],
                perMonth: dashboardConfig[rangeName + 'PerMonth'],
                view: 'total', // 'total' | 'daily'
                src: fixedSource || 'internal', // khusus 'daily': 'internal' | 'outflow'
                visibleSources: new Set(['internal', 'outflow']),
            };

            // Klik batang/segmen -> galeri foto ikut disaring
            const events = {
                dataPointSelection: (e, ctx, cfg) => {
                    const w = cfg.w.config;
                    let type;
                    let src = null;
                    if (state.view === 'total') {
                        type = w.xaxis.categories[cfg.dataPointIndex];
                        src = fixedSource || ['internal', 'outflow'][cfg.seriesIndex] || null;
                    } else if (state.data.labels.length === 1) {
                        type = w.xaxis.categories[cfg.dataPointIndex];
                        src = state.src;
                    } else {
                        type = w.series[cfg.seriesIndex]?.name;
                        src = state.src;
                    }
                    if (!type || type === 'Lainnya') return;
                    applyPhotoFilter(type, src);
                },
            };

            const options = () => {
                const { data, view, src } = state;
                const noData = { text: 'Tidak ada data', style: { color: textColor() } };

                // Tampilan 1: bar vertikal, dengan label defect mendatar
                if (view === 'total') {
                    const sourceDefects = fixedSource
                        ? sourceDefectTotals(data, fixedSource)
                        : null;
                    const sources = fixedSource
                        ? [{
                            name: fixedSource === 'internal' ? 'Internal Reject' : 'External',
                            data: sourceDefects.map(defect => defect.total),
                        }]
                        : [
                            {
                                name: 'Internal Reject',
                                data: state.visibleSources.has('internal')
                                    ? data.internal.map(sumArr)
                                    : data.internal.map(() => null),
                            },
                            {
                                name: 'External',
                                data: state.visibleSources.has('outflow')
                                    ? data.outflow.map(sumArr)
                                    : data.outflow.map(() => null),
                            },
                        ];
                    return {
                        ...base(),
                        chart: { ...base().chart, type: 'bar', events },
                        series: sources,
                        colors: fixedSource
                            ? [fixedSource === 'internal' ? internalFlowColor : '#f04438']
                            : [internalFlowColor, '#f04438'],
                        plotOptions: {
                            bar: {
                                horizontal: false,
                                columnWidth: isSummaryFlow && isKioskFrame() ? '80%' : '60%',
                                borderRadius: isSummaryFlow && isKioskFrame()
                                    ? scaledBarRadius(8)
                                    : 8,
                                borderRadiusApplication: 'end',
                                dataLabels: { position: 'top' },
                            },
                        },
                        dataLabels: {
                            enabled: true,
                            offsetY: -35,
                            style: {
                                fontSize: isSummaryFlow
                                    ? (isFullscreen() ? '16px' : '10px')
                                    : chartValueFontSize(),
                                fontWeight: 600,
                                colors: [textColor()],
                            },
                            background: { enabled: false },
                            formatter: fmtParetoQty,
                        },
                        grid: { ...base().grid, padding: { top: 24 } },
                        stroke: { show: true, width: 2, colors: ['transparent'] },
                        legend: { show: false }, // diganti legend kustom di baris tombol
                        xaxis: {
                            categories: sourceDefects
                                ? sourceDefects.map(defect => defect.type)
                                : data.types,
                            axisBorder: { show: false },
                            axisTicks: { show: false },
                            labels: {
                                style: { colors: textColor(), fontSize: chartAxisFontSize() },
                                rotate: isSummaryFlow ? -35 : 0,
                                trim: false,
                                maxHeight: isSummaryFlow ? 90 : 80,
                                hideOverlappingLabels: false,
                                formatter: value => {
                                    const label = String(value);
                                    if (!isSummaryFlow || label.length <= 10) return label;

                                    return label.slice(0, 7).trimEnd() + '...';
                                },
                            },
                        },
                        yaxis: {
                            min: 0,
                            forceNiceScale: true,
                            labels: { ...axisLabel(), formatter: fmtParetoQty },
                        },
                        tooltip: {
                            shared: true,
                            intersect: false,
                            x: {
                                formatter: (v, o) => sourceDefects
                                    ? sourceDefects[o?.dataPointIndex]?.type ?? v
                                    : data.types[o?.dataPointIndex] ?? v,
                            },
                            y: { formatter: fmtParetoQty },
                        },
                        noData,
                    };
                }

                // Tampilan 2 untuk rentang 1 hari: batang per defect type, satu warna sesuai sumber
                if (data.labels.length === 1) {
                    const day = src === 'internal' ? data.internal : data.outflow;
                    const items = data.types
                        .map((name, i) => ({ name, i, v: day[i][0] }))
                        .filter(x => x.v > 0)
                        .sort((a, b) => b.v - a.v);
                    return {
                        ...base(),
                        chart: { ...base().chart, type: 'bar', events },
                        series: [{ name: src === 'internal' ? 'Internal Reject' : 'External', data: items.map(x => x.v) }],
                        colors: [src === 'internal' ? internalFlowColor : '#f04438'],
                        legend: { show: false },
                        plotOptions: {
                            bar: {
                                columnWidth: '55%',
                                borderRadius: 8,
                                borderRadiusApplication: 'end',
                                dataLabels: { position: 'top' },
                            },
                        },
                        dataLabels: {
                            enabled: true,
                            offsetY: -30,
                            style: { fontSize: chartValueFontSize(), fontWeight: 600, colors: [textColor()] },
                            background: { enabled: false },
                            formatter: fmtParetoQty,
                        },
                        grid: { ...base().grid, padding: { top: 24 } },
                        xaxis: {
                            categories: items.map(x => x.name),
                            axisBorder: { show: false },
                            axisTicks: { show: false },
                            labels: { ...axisLabel(), rotate: -35, trim: false, hideOverlappingLabels: false },
                        },
                        yaxis: {
                            min: 0,
                            forceNiceScale: true,
                            labels: { ...axisLabel(), formatter: fmtParetoQty },
                        },
                        tooltip: { y: { formatter: fmtParetoQty } },
                        noData,
                    };
                }

                // Tampilan 2: kolom bertumpuk per hari/bulan, hanya defect type milik sumber terpilih
                const rows = src === 'internal' ? data.internal : data.outflow;
                const items = data.types
                    .map((name, i) => ({ name, r: rows[i], total: sumArr(rows[i]) }))
                    .filter(x => x.total > 0)
                    .sort((a, b) => b.total - a.total);
                const colorFor = name => {
                    const i = data.types.indexOf(name);
                    return flowPaletteFull[i] ?? `hsl(${(i * 47) % 360} 55% 50%)`;
                };
                return {
                    ...base(),
                    chart: { ...base().chart, type: 'bar', stacked: true, events },
                    series: items.map(x => ({ name: x.name, data: x.r })),
                    colors: items.map(x => colorFor(x.name)),
                    plotOptions: {
                        bar: {
                            columnWidth: '60%',
                            borderRadius: 8,
                            borderRadiusApplication: 'end',
                            borderRadiusWhenStacked: 'last',
                            dataLabels: {
                                total: {
                                    enabled: true,
                                    offsetY: -8,
                                    style: { fontSize: chartValueFontSize(), fontWeight: 600, color: textColor() },
                                    formatter: fmtParetoQty,
                                },
                            },
                        },
                    },
                    grid: { ...base().grid, padding: { top: 24 } },
                    stroke: { show: true, width: 1, colors: ['transparent'] },
                    xaxis: {
                        categories: data.labels,
                        axisBorder: { show: false },
                        axisTicks: { show: false },
                        labels: axisLabel(),
                    },
                    yaxis: {
                        min: 0,
                        forceNiceScale: true,
                        labels: { ...axisLabel(), formatter: fmtParetoQty },
                    },
                    tooltip: { shared: true, intersect: false, y: { formatter: fmtParetoQty } },
                    noData,
                };
            };

            // Sinkronkan tombol + subjudul dengan state
            const syncBar = () => {
                const { view, src, perMonth } = state;
                root.querySelectorAll('[data-flow-view] button').forEach(b => b.classList.toggle('on', b.dataset.view === view));
                root.querySelectorAll('[data-flow-src] button').forEach(button => {
                    const isActive = button.dataset.src === src;
                    button.classList.toggle('on', isActive);
                    button.setAttribute('aria-pressed', String(isActive));
                });
                root.querySelectorAll('[data-flow-series]').forEach(button => {
                    const isVisible = state.visibleSources.has(button.dataset.flowSeries);
                    button.classList.toggle('off', !isVisible);
                    button.setAttribute('aria-pressed', String(isVisible));
                });
                root.querySelector('[data-flow-src]').style.display =
                    !fixedSource && view === 'daily' ? 'flex' : 'none';
                const legend = root.querySelector('[data-flow-legend]');
                if (legend) legend.style.display = !fixedSource && view === 'total' ? 'flex' : 'none';
                const oneDay = state.data.labels.length === 1;
                const srcName = src === 'internal' ? 'Internal reject' : 'External';
                root.querySelector('[data-flow-view] [data-view="daily"]').textContent =
                    oneDay ? 'Rincian per defect' : 'Tren ' + (perMonth ? 'bulanan' : 'harian');
                root.querySelector('[data-flow-sub]').textContent = view === 'total' ?
                    'Total qty per defect type' :
                    (oneDay ? 'Qty ' + state.data.labels[0] : 'Qty per ' + (perMonth ? 'bulan' : 'hari')) + ' · ' + srcName;
            };

            let chart;
            let barSizeObserver;
            const slide = slideOf(root);
            const render = () => {
                syncBar();
                if (slide !== activeSlide) return;
                barSizeObserver?.disconnect();
                barSizeObserver = undefined;
                chart?.destroy();
                chart = undefined;
                const chartOptions = options();
                if (el.hasAttribute('data-size-bars')
                    && chartOptions.plotOptions?.bar
                    && chartOptions.xaxis?.categories) {
                    const sizing = initializeBarSizing(el, chartOptions);
                    const chartEvents = chartOptions.chart.events || {};
                    chartOptions.chart.events = {
                        ...chartEvents,
                        mounted: (...args) => {
                            chartEvents.mounted?.(...args);
                            barSizeObserver?.update();
                        },
                    };
                    chart = new ApexCharts(el, tabletChartTypography(chartOptions));
                    barSizeObserver = observeApexBarSize(chart, el, sizing);
                } else {
                    chart = new ApexCharts(el, tabletChartTypography(chartOptions));
                }
                chart.render();
            };

            root.querySelectorAll('[data-flow-view] button').forEach(b => b.addEventListener('click', () => {
                state.view = b.dataset.view;
                photoState.src = state.view === 'daily' ? state.src : 'all';
                photoState.type = '';
                refreshGalleries();
                render();
            }));
            root.querySelectorAll('[data-flow-src] button').forEach(b => b.addEventListener('click', () => {
                state.src = b.dataset.src;
                photoState.src = state.src;
                photoState.type = '';
                refreshGalleries();
                render();
            }));
            root.querySelectorAll('[data-flow-series]').forEach(button => button.addEventListener('click', () => {
                const source = button.dataset.flowSeries;
                if (state.visibleSources.has(source)) {
                    state.visibleSources.delete(source);
                } else {
                    state.visibleSources.add(source);
                }
                render();
            }));

            registry.push({
                slide,
                render,
                destroy() {
                    barSizeObserver?.disconnect();
                    barSizeObserver = undefined;
                    chart?.destroy();
                    chart = undefined;
                },
            });
            syncBar();

            const instance = {
                setData(d) {
                    state.data = d;
                    state.perMonth = d.perMonth;
                    render();
                },
            };
            flowInstances.push({ rangeName, instance });
            return instance;
        };
        document.querySelectorAll('[data-flow]').forEach(createFlow);

        const createQualityPareto = root => {
            const source = root.dataset.qualityPareto;
            const chartElement = root.querySelector('[data-quality-pareto-chart]');
            const emptyMessage = root.querySelector('[data-quality-pareto-empty]');
            const monthInput = root.querySelector('[data-quality-pareto-month]');
            const color = source === 'internal' ? internalFlowColor : '#f04438';
            const slide = slideOf(root);
            let month = today.slice(0, 7);
            const initialPareto = dashboardConfig.qualityParetoInitial;
            let loadedMonth = initialPareto?.month === month ? month : null;
            let data = loadedMonth ? initialPareto[source] : null;
            let chart;
            let barSizeObserver;
            let requestController;

            const showMessage = message => {
                chartElement.style.visibility = 'hidden';
                emptyMessage.textContent = message;
                emptyMessage.hidden = false;
            };

            const renderChart = () => {
                if (!data?.labels?.length) {
                    barSizeObserver?.disconnect();
                    barSizeObserver = undefined;
                    chart?.destroy();
                    chart = undefined;
                    showMessage('Belum ada data pada bulan ini');
                    return;
                }

                emptyMessage.hidden = true;
                chartElement.style.visibility = '';
                barSizeObserver?.disconnect();
                barSizeObserver = undefined;
                chart?.destroy();
                chart = undefined;

                const escapeTooltipText = value => String(value ?? '').replace(/[&<>"']/g, character => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;',
                })[character]);
                const options = {
                    ...base(),
                    chart: {
                        ...base().chart,
                        type: 'line',
                        redrawOnParentResize: true,
                        redrawOnWindowResize: true,
                        events: {
                            dataPointSelection: (_event, _chart, config) => {
                                if (config.seriesIndex !== 0 || config.dataPointIndex < 0) return;
                                const defect = data.labels[config.dataPointIndex];
                                if (defect) {
                                    openTrend({
                                        source,
                                        type: defect,
                                        month,
                                    });
                                }
                            },
                        },
                    },
                    series: [
                        { name: 'Qty', type: 'column', data: data.values },
                        { name: 'Kumulatif', type: 'line', data: data.cumulative },
                    ],
                    colors: [color, color],
                    legend: { ...base().legend, ...dashboardLegendOptions() },
                    plotOptions: {
                        bar: {
                            columnWidth: '55%',
                            borderRadius: 8,
                            borderRadiusApplication: 'end',
                            dataLabels: { position: 'top' },
                        },
                    },
                    dataLabels: {
                        enabled: true,
                        offsetY: -16,
                        style: {
                            fontSize: chartValueFontSize(),
                            fontWeight: 600,
                            colors: [textColor()],
                        },
                        background: { enabled: false },
                        formatter: (value, { seriesIndex }) => seriesIndex === 0 ? fmtParetoQty(value) : '',
                    },
                    grid: { ...base().grid, padding: { top: 24 } },
                    stroke: { width: [0, 3], curve: 'straight' },
                    markers: { size: [0, 4], strokeWidth: 0, hover: { size: 6 } },
                    xaxis: {
                        categories: data.labels,
                        axisBorder: { show: false },
                        axisTicks: { show: false },
                        labels: {
                            ...axisLabel(),
                            rotate: 0,
                            rotateAlways: false,
                            trim: false,
                            hideOverlappingLabels: true,
                            formatter: value => {
                                const label = String(value);
                                if (label.length <= 10) return label;

                                return label.slice(0, 7).trimEnd() + '...';
                            },
                        },
                    },
                    yaxis: [
                        {
                            min: 0,
                            forceNiceScale: true,
                            title: { text: 'Qty', style: { color: textColor() } },
                            labels: { ...axisLabel(), formatter: fmtParetoQty },
                        },
                        {
                            min: 0,
                            max: 100,
                            tickAmount: 5,
                            opposite: true,
                            title: { text: '% Kumulatif', style: { color: textColor() } },
                            labels: { ...axisLabel(), formatter: value => `${Number(value).toFixed(0)}%` },
                        },
                    ],
                    tooltip: {
                        shared: false,
                        intersect: true,
                        custom: ({ dataPointIndex }) => {
                            const label = escapeTooltipText(data.labels[dataPointIndex]);
                            const quantity = fmtParetoQty(data.values[dataPointIndex]);
                            const percentage = Number(data.cumulative[dataPointIndex]).toFixed(1);

                            return `<div class="quality-pareto-tooltip"><strong>${label}</strong><span>Qty: ${quantity}</span><span>Kumulatif: ${percentage}%</span></div>`;
                        },
                    },
                    noData: { text: 'Belum ada data pada bulan ini', style: { color: textColor() } },
                };

                const shouldSizeBars = chartElement.hasAttribute('data-size-bars');
                let sizing;
                if (shouldSizeBars) {
                    sizing = initializeBarSizing(chartElement, options);
                    options.chart.events = {
                        ...options.chart.events,
                        mounted: () => barSizeObserver?.update(),
                    };
                }
                chart = new ApexCharts(chartElement, tabletChartTypography(options));
                if (shouldSizeBars) {
                    barSizeObserver = observeApexBarSize(chart, chartElement, sizing);
                }
                chart.render().catch(error => {
                    console.error('Gagal merender Pareto quality', error);
                    barSizeObserver?.disconnect();
                    barSizeObserver = undefined;
                    showMessage('Gagal menampilkan Pareto defect.');
                });
            };

            const loadData = async () => {
                if (activeSlide !== slide) return;
                if (loadedMonth === month && data) {
                    renderChart();
                    return;
                }

                requestController?.abort();
                requestController = new AbortController();
                const currentController = requestController;
                const requestedMonth = month;
                showMessage('Memuat Pareto defect...');

                try {
                    const url = new URL(dashboardConfig.qualityParetoUrl, window.location.origin);
                    url.searchParams.set('source', source);
                    url.searchParams.set('month', requestedMonth);
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json' },
                        signal: currentController.signal,
                    });
                    const result = await response.json();
                    if (!response.ok) {
                        throw new Error(result.message || 'Gagal memuat Pareto defect.');
                    }
                    if (currentController.signal.aborted || activeSlide !== slide || month !== requestedMonth) return;
                    if (
                        !Array.isArray(result.labels) ||
                        !Array.isArray(result.values) ||
                        !Array.isArray(result.cumulative)
                    ) {
                        throw new Error('Format data Pareto defect tidak valid.');
                    }

                    data = result;
                    loadedMonth = requestedMonth;
                    renderChart();
                } catch (error) {
                    if (error.name === 'AbortError') return;
                    console.error('Gagal memuat Pareto quality', error);
                    showMessage(error.message || 'Gagal memuat Pareto defect.');
                }
            };

            const setMonth = nextMonth => {
                month = nextMonth;
                const [year, monthNumber] = month.split('-').map(Number);
                monthPicker.setDate(dateAtUtc(year, monthNumber, 1), false);
                if (activeSlide === slide) void loadData();
            };

            const monthPicker = flatpickr(monthInput, {
                ...createViewportCalendarPosition(),
                mode: 'single',
                dateFormat: 'Y-m-d',
                allowInput: false,
                disableMobile: true,
                altInput: true,
                altFormat: 'F Y',
                altInputClass: 'range-input',
                defaultDate: dateAtUtc(...today.split('-').map(Number).slice(0, 2), 1),
                onReady: (_, __, picker) => configureDatePickerAccessibility(monthInput, picker),
                onChange: dates => {
                    if (!dates.length) return;
                    month = toMonthKey(dates[0]);
                    if (activeSlide === slide) void loadData();
                },
            });
            monthInput.closest('.range-box').addEventListener('click', () => monthPicker.open());
            root.querySelector('[data-quality-pareto-previous]').addEventListener('click', () => {
                const [year, monthNumber] = month.split('-').map(Number);
                setMonth(toMonthKey(dateAtUtc(year, monthNumber - 1, 1)));
            });
            root.querySelector('[data-quality-pareto-next]').addEventListener('click', () => {
                const [year, monthNumber] = month.split('-').map(Number);
                setMonth(toMonthKey(dateAtUtc(year, monthNumber + 1, 1)));
            });

            registry.push({
                slide,
                render() {
                    if (slide === activeSlide) void loadData();
                },
                destroy() {
                    requestController?.abort();
                    requestController = undefined;
                    barSizeObserver?.disconnect();
                    barSizeObserver = undefined;
                    chart?.destroy();
                    chart = undefined;
                },
            });
        };
        document.querySelectorAll('[data-quality-pareto]').forEach(createQualityPareto);

        const updateQualityKpis = d => {
            const internalTotal = sumArr(d.internal.map(sumArr));
            const outflowTotal = sumArr(d.outflow.map(sumArr));
            const setQualityTotal = (id, value) => {
                const element = document.getElementById(id);
                element.dataset.to = value;
                element.dataset.suf = ' m';
                element.dataset.exact = '0';
                element.dataset.dec = '0';
                element.dataset.compactQty = '1';
                element.textContent = fmtParetoQty(value) + ' m';
            };
            setQualityTotal('kQualInternal', internalTotal);
            setQualityTotal('kQualOutflow', outflowTotal);
            const topBySource = { internal: { name: '-', qty: 0 }, outflow: { name: '-', qty: 0 } };
            d.types.forEach((name, i) => {
                const internalQty = sumArr(d.internal[i]);
                const outflowQty = sumArr(d.outflow[i]);
                if (internalQty > topBySource.internal.qty) {
                    topBySource.internal = { name, qty: internalQty };
                }
                if (outflowQty > topBySource.outflow.qty) {
                    topBySource.outflow = { name, qty: outflowQty };
                }
            });
            [
                ['internal', 'kQualInternalTop', 'kQualInternalTopSub'],
                ['outflow', 'kQualExternalTop', 'kQualExternalTopSub'],
            ].forEach(([source, nameId, subId]) => {
                const { name, qty } = topBySource[source];
                const nameEl = document.getElementById(nameId);
                delete nameEl.dataset.to;
                nameEl.textContent = name;
                document.getElementById(subId).textContent = qty
                    ? fmtParetoQty(qty) + ' m pada rentang terpilih'
                    : 'Tidak ada data';
            });
        };
        updateQualityKpis(dashboardConfig.quality);

        /* ================== DAFTAR KARYAWAN TIDAK HADIR (slide 1 & 5) ================== */
        const renderAbsent = (d, scope) => {
            const createAvatar = r => {
                const avatar = document.createElement('span');
                avatar.className = 'employee-avatar';
                avatar.setAttribute('aria-hidden', 'true');
                avatar.textContent = (r.employee_name || '?')
                    .trim()
                    .split(/\s+/)
                    .slice(0, 2)
                    .map(name => name.charAt(0))
                    .join('')
                    .toUpperCase();
                if (r.photo_url) {
                    const photo = document.createElement('img');
                    photo.src = r.photo_url;
                    photo.alt = '';
                    photo.loading = 'lazy';
                    photo.onerror = () => photo.remove();
                    avatar.appendChild(photo);
                }
                return avatar;
            };

            document.querySelectorAll('[data-absent-body="' + scope + '"]').forEach(body => {
                const isMorality = body.dataset.absentBody === 'morality';
                const department = body.dataset.department;
                const rows = department ? d.rows.filter(row => row.departement === department) : d.rows;
                body.replaceChildren();

                if (!rows.length) {
                    if (isMorality) {
                        const emptyMessage = document.createElement('p');
                        emptyMessage.className = 'morality-empty';
                        emptyMessage.textContent = 'Tidak ada karyawan tidak hadir';
                        body.appendChild(emptyMessage);
                        return;
                    }

                    const tr = body.insertRow();
                    const td = tr.insertCell();
                    td.colSpan = 5;
                    td.style.cssText = 'text-align:center;padding:1.5rem';
                    td.textContent = 'Semua karyawan hadir';
                    return;
                }

                rows.forEach((r, i) => {
                    if (isMorality) {
                        const item = document.createElement('article');
                        item.className = 'morality-item';
                        item.setAttribute('role', 'listitem');

                        const avatarWrap = document.createElement('span');
                        avatarWrap.className = 'morality-avatar-wrap';
                        avatarWrap.appendChild(createAvatar(r));

                        const statusDot = document.createElement('span');
                        statusDot.className = 'morality-status-dot ' + (r.cls || 'b-alpha');
                        statusDot.setAttribute('aria-hidden', 'true');
                        avatarWrap.appendChild(statusDot);

                        const content = document.createElement('div');
                        content.className = 'morality-item-content';

                        const heading = document.createElement('p');
                        heading.className = 'morality-item-heading';
                        const name = document.createElement('strong');
                        name.textContent = r.employee_name || '';
                        const description = document.createElement('span');
                        description.textContent = ' tercatat tidak hadir dengan status ';
                        const badge = document.createElement('span');
                        badge.className = 'badge ' + (r.cls || 'b-alpha');
                        badge.textContent = r.label || 'Tidak diketahui';
                        heading.append(name, description, badge);

                        const meta = document.createElement('p');
                        meta.className = 'morality-item-meta';
                        const date = document.createElement('span');
                        date.textContent = r.date || '';
                        const separator = document.createElement('span');
                        separator.setAttribute('aria-hidden', 'true');
                        separator.textContent = '•';
                        const notes = document.createElement('span');
                        notes.textContent = 'Catatan: ' + (r.notes || '-');
                        meta.append(date, separator, notes);

                        content.append(heading, meta);
                        item.append(avatarWrap, content);
                        body.appendChild(item);
                        return;
                    }

                    const tr = body.insertRow();
                    [i + 1, r.date].forEach(v => {
                        tr.insertCell().textContent = v ?? '';
                    });

                    const nameCell = tr.insertCell();
                    const nameContent = document.createElement('div');
                    nameContent.className = 'flex items-center gap-3';
                    const firstName = (r.employee_name || '').trim().split(/\s+/)[0] || '';
                    nameContent.append(createAvatar(r), document.createTextNode(firstName));
                    nameCell.appendChild(nameContent);
                    tr.insertCell().textContent = r.departement ?? '';

                    const badge = document.createElement('span');
                    badge.className = 'badge ' + r.cls;
                    badge.textContent = r.label;
                    tr.insertCell().appendChild(badge);
                });
            });

            document.querySelectorAll('[data-absent-sub="' + scope + '"]').forEach(p => {
                p.textContent = d.label + ' · ' + d.count + ' orang';
            });

            if (scope === 'morality') {
                document.querySelectorAll('[data-absent-count]').forEach(p => {
                    const department = p.dataset.absentCount;
                    const count = d.rows.filter(row => row.departement === department).length;
                    p.textContent = count + ' orang';
                });

                const countBy = label => d.rows.filter(r => r.label === label).length;
                setKpi('kMorTotal', d.rows.length);
                setKpi('kMorSakit', countBy('Sakit'));
                setKpi('kMorCuti', countBy('Cuti'));
                setKpi('kMorDispen', countBy('Dispen'));
            }
        };
        renderAbsent(absentInit, 'summary');
        renderAbsent(moralityAbsentInit, 'morality');

        /* ================== SAFETY: KPI DARI SERVER ================== */
        const safetyUrl = dashboardConfig.safetyUrl;
        let safetyCtrl;
        const renderSafetyPpeImage = (container, items, alt) => {
            container.replaceChildren();
            const item = items.find(ppe => ppe.photo_url);
            if (!item) return;

            const photo = document.createElement('img');
            photo.className = 'safety-ppe-image';
            photo.src = item.photo_url;
            photo.alt = alt;
            photo.loading = 'lazy';
            photo.onerror = () => photo.remove();
            container.append(photo);
        };

        let safetyRequested = false;
        const loadSafety = async () => {
            safetyRequested = true;
            const f = filterForm.elements;
            safetyCtrl?.abort();
            const ctrl = safetyCtrl = new AbortController();
            try {
                const res = await fetch(safetyUrl + '?' + new URLSearchParams({
                    acc_start: f['acc_start'].value,
                    acc_end: f['acc_end'].value,
                }), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: ctrl.signal,
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const d = await res.json();

                renderSafetyPpeImage(
                    document.getElementById('safetyWorkPpeImage'),
                    d.ppe_work,
                    'APD Kerja',
                );
                renderSafetyPpeImage(
                    document.getElementById('safetyTrafficPpeImage'),
                    d.ppe_traffic,
                    'APD Lalu Lintas',
                );
                setKpi('kSafTotal', d.total);
                setKpi('kSafWork', d.work);
                setKpi('kSafTraffic', d.traffic);

                const daysEl = document.getElementById('kSafDays');
                if (d.days_since === null) {
                    delete daysEl.dataset.to;
                    daysEl.textContent = '-';
                    document.getElementById('kSafDaysSub').textContent = 'Belum ada kecelakaan kerja tercatat';
                } else {
                    setKpi('kSafDays', d.days_since);
                    document.getElementById('kSafDaysSub').textContent = 'Terakhir: ' + d.last_date;
                }
                daysEl.classList.toggle('pos', d.days_since !== null && d.days_since > 0);
                daysEl.classList.toggle('neg', d.days_since === 0);
            } catch (err) {
                if (err.name === 'AbortError') return;
                console.error('Gagal memuat data safety', err);
            }
        };

        const safetyAccidentsUrl = dashboardConfig.safetyAccidentsUrl;
        const safetyAccidentModal = document.getElementById('safetyAccidentModal');
        const trendModal = document.getElementById('trendModal');
        const safetyAccidentPeriod = document.getElementById('safetyAccidentPeriod');
        const safetyAccidentLoading = document.getElementById('safetyAccidentLoading');
        const safetyAccidentError = document.getElementById('safetyAccidentError');
        const safetyAccidentEmpty = document.getElementById('safetyAccidentEmpty');
        const safetyAccidentDetails = document.getElementById('safetyAccidentDetails');
        let safetyAccidentCtrl;

        const renderSafetyAccidents = items => {
            safetyAccidentDetails.replaceChildren();

            items.forEach(item => {
                const detail = document.createElement('article');
                detail.className = 'acc-modal-detail';

                const person = document.createElement('div');
                person.className = 'acc-modal-person';
                const avatar = document.createElement('div');
                avatar.className = 'acc-modal-avatar';
                avatar.textContent = (item.employee || '?')
                    .trim()
                    .split(/\s+/)
                    .slice(0, 2)
                    .map(name => name.charAt(0))
                    .join('')
                    .toUpperCase();
                if (item.photo_url) {
                    const photo = document.createElement('img');
                    photo.src = item.photo_url;
                    photo.alt = '';
                    photo.loading = 'lazy';
                    photo.onerror = () => photo.remove();
                    avatar.appendChild(photo);
                }

                const identity = document.createElement('div');
                const title = document.createElement('h4');
                title.textContent = item.employee || 'Nama karyawan tidak tersedia';
                const meta = document.createElement('p');
                meta.className = 'acc-modal-meta';
                meta.textContent = [item.nik, item.departement, item.type, item.date].filter(Boolean).join(' · ');
                identity.append(title, meta);
                person.append(avatar, identity);

                const fields = document.createElement('div');
                fields.className = 'acc-modal-fields';

                [
                    ['Lokasi', item.location],
                    ['Jenis cedera', item.injury],
                    ['Penanganan', item.treatment],
                    ['Status', item.status],
                    ['Kronologi', item.chronology],
                ].forEach(([label, value]) => {
                    const field = document.createElement('div');
                    const fieldLabel = document.createElement('span');
                    fieldLabel.className = 'acc-modal-field-label';
                    fieldLabel.textContent = label;
                    const fieldValue = document.createElement('span');
                    fieldValue.className = 'acc-modal-field-value';
                    fieldValue.textContent = value || '-';
                    field.append(fieldLabel, fieldValue);
                    fields.appendChild(field);
                });

                detail.append(person, fields);
                safetyAccidentDetails.appendChild(detail);
            });
        };

        const loadSafetyAccidents = async period => {
            safetyAccidentCtrl?.abort();
            const ctrl = safetyAccidentCtrl = new AbortController();
            safetyAccidentModal.hidden = false;
            safetyAccidentPeriod.textContent = '';
            safetyAccidentLoading.hidden = false;
            safetyAccidentError.hidden = true;
            safetyAccidentEmpty.hidden = true;
            safetyAccidentDetails.replaceChildren();

            try {
                const response = await fetch(safetyAccidentsUrl + '?' + new URLSearchParams(period), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: ctrl.signal,
                });
                if (!response.ok) throw new Error('HTTP ' + response.status);
                const data = await response.json();
                if (ctrl.signal.aborted) return;

                safetyAccidentPeriod.textContent = data.period;
                safetyAccidentLoading.hidden = true;
                safetyAccidentEmpty.hidden = data.items.length > 0;
                renderSafetyAccidents(data.items);
            } catch (error) {
                if (error.name === 'AbortError') return;
                console.error('Gagal memuat detail kecelakaan', error);
                safetyAccidentLoading.hidden = true;
                safetyAccidentError.hidden = false;
            }
        };

        const closeSafetyAccidentModal = () => {
            safetyAccidentCtrl?.abort();
            safetyAccidentModal.hidden = true;
        };

        document.getElementById('safetyAccidentClose').addEventListener('click', closeSafetyAccidentModal);
        safetyAccidentModal.addEventListener('click', event => {
            if (event.target === safetyAccidentModal) closeSafetyAccidentModal();
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !safetyAccidentModal.hidden) closeSafetyAccidentModal();
        });

        // Muat lebih awal saat slide pertama tampil agar data siap saat slide Safety dibuka.
        loadSafety();

        /* ================== FILTER TANGGAL (flatpickr range) ================== */
        // Satu rentang bisa punya beberapa picker (di slide berbeda); semuanya disinkronkan
        const pickers = {};
        document.querySelectorAll('[data-range]').forEach((input, index) => {
            const prefix = input.dataset.range;
            const dashboardCard = input.closest('.dash-card');
            const cardTitle = dashboardCard?.querySelector('.dash-title')?.textContent?.trim();
            const fieldLabel = `Rentang tanggal ${cardTitle || prefix}`;
            const inputId = `dashboard-date-${prefix}-${index + 1}`;
            input.id = inputId;
            input.setAttribute('aria-label', fieldLabel);
            const calendarPosition = createViewportCalendarPosition();
            const fp = flatpickr(input, {
                mode: 'range',
                dateFormat: 'Y-m-d',
                allowInput: false,
                disableMobile: true,
                altInput: true,
                altFormat: 'M j, Y',
                altInputClass: 'range-input',
                onReady: (_, __, picker) => configureDatePickerAccessibility(input, picker),
                defaultDate: [filterForm.elements[prefix + '_start'].value, filterForm.elements[prefix + '_end'].value],
                locale: { rangeSeparator: ' - ' },
                position: 'auto right',
                onOpen: calendarPosition.onOpen,
                onClose: calendarPosition.onClose,
                onChange: dates => {
                    if (dates.length !== 2) return;
                    (pickers[prefix] || []).forEach(p => { if (p !== fp) p.setDate(dates, false); });
                    loadRange(
                        prefix,
                        flatpickr.formatDate(dates[0], 'Y-m-d'),
                        flatpickr.formatDate(dates[1], 'Y-m-d'),
                        true
                    );
                },
            });
            (pickers[prefix] = pickers[prefix] || []).push(fp);
            input.closest('.range-box').addEventListener('click', () => fp.open());
        });

        /* ================== FOTO DEFECT (slide 5 & 6) ================== */
        const photosUrl = dashboardConfig.photosUrl;
        const PHOTO_PAGE = 12; // jumlah foto per muatan; sisanya dimuat saat di-scroll
        const photoState = { src: 'all', type: '' };
        const galleries = [];
        const srcLabel = s => (s === 'internal' ? 'Internal' : 'External');

        const createGallery = root => {
            const fixedSource = root.dataset.gallerySource || null;
            const grid = root.querySelector('[data-photo-grid]');
            const scroll = root.querySelector('[data-photo-scroll]');
            const sub = root.querySelector('[data-photo-sub]');
            const info = root.querySelector('[data-photo-info]');
            const chip = root.querySelector('[data-photo-chip]');
            let items = [];
            let total = 0;
            let loading = false;
            let ctrl;

            const syncBar = () => {
                root.querySelectorAll('[data-photo-src] button').forEach(b =>
                    b.classList.toggle('on', b.dataset.src === (fixedSource || photoState.src))
                );
                chip.style.display = photoState.type ? 'inline-flex' : 'none';
                chip.textContent = photoState.type ? photoState.type + '  ✕' : '';
            };

            const render = (d, append) => {
                if (!append) {
                    items = [];
                    grid.replaceChildren();
                    scroll.scrollTop = 0;
                }
                items = items.concat(d.items);
                total = d.total;

                sub.textContent = d.top ?
                    'Defect terbanyak: ' + d.top.defect_type + ' (' + fmtQty(d.top.qty) + ' m)' :
                    'Tidak ada data defect pada rentang ini';
                info.textContent = d.total ? items.length + ' dari ' + d.total + ' data defect' : '';

                if (!items.length) {
                    const p = document.createElement('p');
                    p.className = 'photo-empty';
                    p.textContent = 'Belum ada foto defect pada rentang ini';
                    grid.appendChild(p);
                    return;
                }

                d.items.forEach(it => {
                    const tile = document.createElement('button');
                    tile.type = 'button';
                    tile.className = 'photo-tile';
                    tile.addEventListener('click', () => openPhoto(it));

                    const img = document.createElement('img');
                    img.loading = 'lazy';
                    img.alt = it.defect_type;
                    img.src = it.photo_url || '';
                    img.onerror = () => { img.remove(); tile.classList.add('nophoto'); };
                    tile.appendChild(img);

                    if (it.photos && it.photos.length > 1) {
                        const photoCount = document.createElement('span');
                        photoCount.className = 'photo-count';
                        photoCount.textContent = it.photos.length + ' foto';
                        tile.appendChild(photoCount);
                    }

                    const badge = document.createElement('span');
                    badge.className = 'badge ' + (it.source === 'internal' ? 'b-int' : 'b-out');
                    badge.textContent = srcLabel(it.source);
                    tile.appendChild(badge);

                    const cap = document.createElement('div');
                    cap.className = 'photo-cap';
                    const name = document.createElement('b');
                    name.textContent = it.defect_type;
                    cap.appendChild(name);
                    cap.appendChild(document.createTextNode(fmtQty(it.defect_qty) + ' m · ' + it.finding_date));
                    tile.appendChild(cap);

                    grid.appendChild(tile);
                });
            };

            // reset = true: muat ulang dari awal; false: halaman berikutnya (saat scroll)
            const load = async (reset = true) => {
                if (!reset && (loading || items.length >= total)) return;

                const f = filterForm.elements;
                if (reset) {
                    ctrl?.abort();
                    grid.style.opacity = .5;
                }
                const mine = ctrl = new AbortController();
                loading = true;

                try {
                    const res = await fetch(photosUrl + '?' + new URLSearchParams({
                        quality_start: f['quality_start'].value,
                        quality_end: f['quality_end'].value,
                        source: fixedSource || photoState.src,
                        type: photoState.type,
                        offset: reset ? 0 : items.length,
                        limit: PHOTO_PAGE,
                    }), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        signal: mine.signal,
                    });
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    render(await res.json(), !reset);
                    grid.style.opacity = 1;
                    setTimeout(maybeMore, 0); // kalau area belum penuh, lanjut muat
                } catch (err) {
                    if (err.name === 'AbortError') return;
                    console.error('Gagal memuat foto defect', err);
                    grid.style.opacity = 1;
                } finally {
                    if (mine === ctrl) loading = false;
                }
            };

            const maybeMore = () => {
                if (loading || items.length >= total) return;
                if (scroll.scrollTop + scroll.clientHeight >= scroll.scrollHeight - 120) load(false);
            };
            scroll.addEventListener('scroll', maybeMore, { passive: true });

            root.querySelectorAll('[data-photo-src] button:not(:disabled)').forEach(b => b.addEventListener('click', () => {
                photoState.src = b.dataset.src;
                refreshGalleries();
            }));
            chip.addEventListener('click', () => {
                photoState.type = '';
                refreshGalleries();
            });

            let activated = false;
            const g = {
                slide: slideOf(root),
                syncBar,
                activate() {
                    activated = true;
                    load(true);
                },
                reload: () => {
                    if (activated && slideOf(root) === activeSlide) load(true);
                },
            };
            galleries.push(g);
            return g;
        };

        const refreshGalleries = () => galleries.forEach(g => { g.syncBar(); g.reload(); });

        // Dipanggil saat batang chart diklik (toggle: klik lagi = hapus filter)
        const applyPhotoFilter = (type, src) => {
            const same = photoState.type === type && (!src || photoState.src === src);
            photoState.type = same ? '' : type;
            if (src && !same) photoState.src = src;
            refreshGalleries();
        };

        document.querySelectorAll('[data-gallery]').forEach(createGallery);

        /* ================== MODAL FOTO ================== */
        const modal = document.getElementById('photoModal');
        const productionDowntimeModalObserver = new MutationObserver(() => {
            if (productionDowntimeScrollBlocked()) {
                stopProductionDowntimeAutoScroll();
            } else {
                startProductionDowntimeAutoScroll();
            }
        });
        [modal, safetyAccidentModal, trendModal].forEach(element => productionDowntimeModalObserver.observe(element, {
            attributes: true,
            attributeFilter: ['hidden', 'class', 'aria-hidden'],
        }));
        const reducedMotionPreference = window.matchMedia('(prefers-reduced-motion: reduce)');
        reducedMotionPreference.addEventListener('change', () => {
            if (reducedMotionPreference.matches) {
                stopProductionDowntimeAutoScroll();
            } else {
                startProductionDowntimeAutoScroll();
            }
        });
        const photoImage = document.getElementById('pmImg');
        const photoNav = document.getElementById('pmPhotoNav');
        const photoPrev = document.getElementById('pmPhotoPrev');
        const photoNext = document.getElementById('pmPhotoNext');
        const photoCount = document.getElementById('pmPhotoCount');
        const zoomOut = document.getElementById('pmZoomOut');
        const zoomReset = document.getElementById('pmZoomReset');
        const zoomIn = document.getElementById('pmZoomIn');
        let photoZoom = 1;
        let activePhotoSet = [];
        let activePhotoIndex = 0;
        const setPhotoZoom = value => {
            photoZoom = Math.min(3, Math.max(1, value));
            photoImage.style.transform = 'scale(' + photoZoom + ')';
            zoomReset.textContent = Math.round(photoZoom * 100) + '%';
            zoomOut.disabled = photoZoom <= 1;
            zoomIn.disabled = photoZoom >= 3;
        };
        zoomOut.addEventListener('click', () => setPhotoZoom(photoZoom - .25));
        zoomIn.addEventListener('click', () => setPhotoZoom(photoZoom + .25));
        zoomReset.addEventListener('click', () => setPhotoZoom(1));
        document.querySelector('.pm-photo').addEventListener('wheel', e => {
            if (modal.hidden) return;
            e.preventDefault();
            setPhotoZoom(photoZoom + (e.deltaY < 0 ? .25 : -.25));
        }, { passive: false });

        const showPhotoSlide = index => {
            if (!activePhotoSet.length) return;
            activePhotoIndex = index;
            photoImage.src = activePhotoSet[activePhotoIndex];
            photoCount.textContent = (activePhotoIndex + 1) + ' / ' + activePhotoSet.length;
            photoPrev.disabled = activePhotoIndex === 0;
            photoNext.disabled = activePhotoIndex === activePhotoSet.length - 1;
            setPhotoZoom(1);
        };
        photoPrev.addEventListener('click', () => showPhotoSlide(activePhotoIndex - 1));
        photoNext.addEventListener('click', () => showPhotoSlide(activePhotoIndex + 1));

        const addSection = (box, title, rows) => {
            const list = rows.filter(([, v]) => v !== null && v !== undefined && v !== '');
            if (!list.length) return;

            const sec = document.createElement('div');
            sec.className = 'pm-sec';
            const h = document.createElement('h5');
            h.textContent = title;
            sec.appendChild(h);

            list.forEach(([k, v]) => {
                const row = document.createElement('div');
                row.className = 'pm-row';
                const a = document.createElement('span');
                a.textContent = k;
                const b = document.createElement('span');
                b.textContent = v;
                if (k === 'Notes') b.classList.add('pm-preserve-lines');
                row.append(a, b);
                sec.appendChild(row);
            });
            box.appendChild(sec);
        };

        const openPhoto = it => {
            activePhotoSet = it.photos && it.photos.length ? it.photos : [it.photo_url].filter(Boolean);
            activePhotoIndex = 0;
            photoNav.hidden = activePhotoSet.length < 2;
            showPhotoSlide(0);
            const badge = document.getElementById('pmBadge');
            const isTrial = it.production_type === 'trial';
            badge.className = 'badge ' + (isTrial ? 'b-trial' : (it.source === 'internal' ? 'b-int' : 'b-out'));
            badge.textContent = srcLabel(it.source) + (it.source === 'internal' ? ' reject' : '') + (isTrial ? ' · Trial' : '');
            document.getElementById('pmType').textContent = it.defect_type;

            const box = document.getElementById('pmDetails');
            box.replaceChildren();

            if (it.item) {
                addSection(box, isTrial ? 'Spesifikasi Trial' : 'Item Master', [
                    ['Id Barang', it.item.id_barang],
                    ['Customer', it.item.customer],
                    ['Model', it.item.model],
                    ...(it.item.fabric_code ? [['Fabric Code', it.item.fabric_code]] : []),
                    ['Fabric', it.item.fabric],
                    ['Color', it.item.color],
                    ['Foam', it.item.foam],
                    ['FT', it.item.ft],
                    ['Backing', it.item.backing],
                    ['WIP Code', it.item.wip_code],
                ]);
            }

            if (it.employee) {
                addSection(box, 'Karyawan', [
                    ['Nama', it.employee.name],
                    ['NIP', it.employee.nik],
                    ['Departemen', it.employee.dept],
                ]);
            }

            addSection(box, it.source === 'internal' ? 'Data Internal Reject' : 'Data External', [
                ['Tanggal', it.finding_date],
                ['Defect Type', it.defect_type],
                ['Defect Qty', fmtQty(it.defect_qty) + ' m'],
                ['Status', it.status],
                ['Location', it.location],
                ['Notes', it.notes || '-'],
            ]);

            modal.hidden = false;
        };
        const closePhoto = () => {
            modal.hidden = true;
            photoImage.src = '';
            activePhotoSet = [];
            photoNav.hidden = true;
            setPhotoZoom(1);
        };

        /* ================== TREN DEFECT ================== */
        const trendUrl = dashboardConfig.qualityTrendUrl;
        const trendTypesUrl = dashboardConfig.qualityTrendTypesUrl;
        const trendTitle = document.getElementById('trendTitle');
        const trendSourceBadge = document.getElementById('trendSourceBadge');
        const trendPeriodSubtitle = document.getElementById('trendPeriodSubtitle');
        const trendPeriodSelects = {
            monthYear: document.getElementById('trendMonthYearControls'),
            monthlyYear: document.getElementById('trendMonthlyYearControls'),
            yearRange: document.getElementById('trendYearRangeControls'),
        };
        const trendMonthSelect = document.getElementById('trendMonth');
        const trendYearSelect = document.getElementById('trendYear');
        const trendMonthlyYearSelect = document.getElementById('trendMonthlyYear');
        const trendYearFromSelect = document.getElementById('trendYearFrom');
        const trendYearToSelect = document.getElementById('trendYearTo');
        const trendCompareNote = document.getElementById('trendCompareNote');
        const trendChipList = document.getElementById('trendTypeChips');
        const trendTypeMenu = document.getElementById('trendTypeMenu');
        const trendTypeOptions = document.getElementById('trendTypeOptions');
        const trendTypeSearch = document.getElementById('trendTypeSearch');
        const trendLoading = document.getElementById('trendLoading');
        const trendError = document.getElementById('trendError');
        const trendEmpty = document.getElementById('trendEmpty');
        const trendSummary = document.getElementById('trendSummary');
        const trendSummaryCard = document.getElementById('trendSummaryCard');
        const trendChartElement = document.getElementById('trendChart');
        const trendContributions = document.getElementById('trendContributions');
        const trendPhotos = document.getElementById('trendPhotos');
        const trendPhotosTitle = document.getElementById('trendPhotosTitle');
        const trendPhotosInfo = document.getElementById('trendPhotosInfo');
        const trendPhotoGrid = document.getElementById('trendPhotoGrid');
        const trendPhotosLoading = document.getElementById('trendPhotosLoading');
        const trendPhotosError = document.getElementById('trendPhotosError');
        const trendPhotosMore = document.getElementById('trendPhotosMore');
        const trendCompare = document.getElementById('trendCompare');
        const trendModeControl = document.getElementById('trendModeControl');
        const trendStackedButton = document.getElementById('trendStacked');
        const trendSeparatedButton = document.getElementById('trendSeparated');
        const TREND_PHOTO_PAGE = 12;
        let trendSource = 'internal';
        let trendTypes = [];
        let trendPeriod = 'daily';
        let trendMode = 'separated';
        let trendStart = '';
        let trendEnd = '';
        let trendFirstYear = null;
        let trendYearRangeInitialized = false;
        let trendData = null;
        let trendChart;
        let trendRequest;
        let trendTypesRequest;
        let trendPhotosRequest;
        let trendPhotoOffset = 0;
        let trendPhotoTotal = 0;
        let trendSelectedPoint = null;
        let trendSelectedTypes = [];
        let trendSelectedRange = null;
        let lastTrendPointEvent = null;

        const normalizeTrendType = value => String(value ?? '').trim().toLowerCase() || 'tidak diketahui';
        const trendTypeLabel = value => value ? value.charAt(0).toUpperCase() + value.slice(1) : '';
        const trendFmtQty = value => {
            const quantity = Number(value);
            return Number.isFinite(quantity)
                ? quantity.toLocaleString('id-ID', { maximumFractionDigits: 2 })
                : '-';
        };
        const trendUtcDateString = date => [
            date.getUTCFullYear(),
            String(date.getUTCMonth() + 1).padStart(2, '0'),
            String(date.getUTCDate()).padStart(2, '0'),
        ].join('-');
        const trendDateFromString = value => dateAtUtc(...value.split('-').map(Number));
        const trendFormatDate = (value, options = { day: 'numeric', month: 'short', year: 'numeric' }) => {
            const date = trendDateFromString(value);
            return new Intl.DateTimeFormat('id-ID', { ...options, timeZone: 'UTC' }).format(date);
        };
        const trendMonthNames = [
            'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        const trendCurrentDate = trendDateFromString(dashboardConfig.today);
        const trendCurrentYear = trendCurrentDate.getUTCFullYear();
        const trendCurrentMonth = trendCurrentDate.getUTCMonth() + 1;
        const setTrendSelectOptions = (select, values, selected) => {
            select.replaceChildren(...values.map(({ value, label }) => {
                const option = document.createElement('option');
                option.value = String(value);
                option.textContent = label;
                return option;
            }));
            select.value = String(selected);
        };
        const setTrendYearOptions = (select, minYear, maxYear, selectedYear) => {
            const years = [];
            for (let year = minYear; year <= maxYear; year++) {
                years.push({ value: year, label: String(year) });
            }
            setTrendSelectOptions(select, years, selectedYear);
        };
        setTrendSelectOptions(trendMonthSelect, trendMonthNames.map((label, index) => ({
            value: index + 1,
            label,
        })), trendCurrentMonth);
        setTrendYearOptions(trendYearSelect, 1900, trendCurrentYear + 5, trendCurrentYear);
        setTrendYearOptions(trendMonthlyYearSelect, 1900, trendCurrentYear + 5, trendCurrentYear);
        const updateTrendDateRange = () => {
            let first;
            let last;
            if (trendPeriod === 'yearly') {
                const from = Number(trendYearFromSelect.value || trendCurrentYear);
                const to = Number(trendYearToSelect.value || trendCurrentYear);
                first = dateAtUtc(from, 1, 1);
                last = dateAtUtc(to, 12, 31);
            } else if (trendPeriod === 'monthly') {
                const year = Number(trendMonthlyYearSelect.value || trendCurrentYear);
                first = dateAtUtc(year, 1, 1);
                last = dateAtUtc(year, 12, 31);
            } else {
                const year = Number(trendYearSelect.value || trendCurrentYear);
                const month = Number(trendMonthSelect.value || trendCurrentMonth);
                first = dateAtUtc(year, month, 1);
                last = dateAtUtc(year, month + 1, 0);
            }
            trendStart = trendUtcDateString(first);
            trendEnd = trendUtcDateString(last);
        };
        const updateTrendPeriodControls = () => {
            trendPeriodSelects.monthYear.hidden = !['daily', 'weekly'].includes(trendPeriod);
            trendPeriodSelects.monthlyYear.hidden = trendPeriod !== 'monthly';
            trendPeriodSelects.yearRange.hidden = trendPeriod !== 'yearly';
            document.querySelectorAll('[data-trend-period]').forEach(button => {
                button.classList.toggle('on', button.dataset.trendPeriod === trendPeriod);
            });
            updateTrendDateRange();
        };
        const setTrendPeriod = period => {
            trendPeriod = period;
            if (period === 'yearly' && !trendYearRangeInitialized) {
                setTrendYearOptions(trendYearFromSelect, 1900, trendCurrentYear + 5, trendCurrentYear);
                setTrendYearOptions(trendYearToSelect, 1900, trendCurrentYear + 5, trendCurrentYear);
            }
            updateTrendPeriodControls();
            if (!trendModal.hidden) void loadTrend();
        };

        const trendSetState = state => {
            trendLoading.hidden = state !== 'loading';
            trendError.hidden = state !== 'error';
            trendEmpty.hidden = state !== 'empty';
            trendSummary.hidden = state !== 'ready';
            trendSummaryCard.hidden = state !== 'ready';
            trendChartElement.hidden = state !== 'ready';
            trendContributions.hidden = state !== 'ready' || trendTypes.length < 2;
        };
        const trendSetError = message => {
            trendError.textContent = message || 'Gagal memuat tren defect.';
            trendSetState('error');
        };
        const trendColors = () => trendTypes.map((_, index) =>
            trendTypes.length === 1
                ? (trendSource === 'internal' ? '#465fff' : '#f04438')
                : flowPaletteFull[index] ?? `hsl(${(index * 47) % 360} 55% 50%)`
        );
        const renderTrendChips = () => {
            trendChipList.replaceChildren();
            trendTitle.textContent = trendTypes.length === 1
                ? 'Tren ' + trendTypeLabel(trendTypes[0])
                : 'Tren ' + trendTypes.length + ' defect';
            trendTypes.forEach((type, index) => {
                const chip = document.createElement('span');
                chip.className = 'trend-chip';
                chip.style.setProperty('--trend-series-color', trendColors()[index]);
                const name = document.createElement('span');
                name.textContent = trendTypeLabel(type);
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'trend-chip-remove';
                remove.setAttribute('aria-label', 'Hapus ' + trendTypeLabel(type));
                remove.textContent = '×';
                remove.disabled = trendTypes.length === 1;
                remove.addEventListener('click', () => {
                    if (trendTypes.length === 1) return;
                    trendTypes = trendTypes.filter(item => item !== type);
                    renderTrendChips();
                    syncTrendControls();
                    void loadTrend();
                });
                chip.append(name, remove);
                trendChipList.appendChild(chip);
            });
        };
        const syncTrendControls = () => {
            const multi = trendTypes.length > 1;
            trendCompare.disabled = multi || trendData?.compare_available === false;
            if (multi) trendCompare.checked = false;
            trendModeControl.hidden = !multi;
            trendStackedButton.classList.toggle('on', trendMode === 'stacked');
            trendSeparatedButton.classList.toggle('on', trendMode === 'separated');
            trendContributions.hidden = !trendData || !multi;
        };
        const renderTrendOptions = options => {
            const query = trendTypeSearch.value.trim().toLowerCase();
            trendTypeOptions.replaceChildren();
            const available = options.filter(option =>
                !trendTypes.includes(option.type) &&
                (!query || option.type.includes(query))
            );
            if (!available.length) {
                const empty = document.createElement('p');
                empty.className = 'trend-type-empty';
                empty.textContent = trendTypes.length >= 6
                    ? 'Maksimal 6 defect telah dipilih.'
                    : 'Tidak ada defect yang cocok.';
                trendTypeOptions.appendChild(empty);
                return;
            }
            available.forEach(option => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'trend-type-option';
                button.disabled = trendTypes.length >= 6;
                const label = document.createElement('span');
                label.textContent = trendTypeLabel(option.type);
                const qty = document.createElement('small');
                qty.textContent = trendFmtQty(option.total) + ' m';
                button.append(label, qty);
                button.addEventListener('click', () => {
                    if (trendTypes.length >= 6) return;
                    trendTypes.push(option.type);
                    trendTypeMenu.hidden = true;
                    trendTypeSearch.value = '';
                    renderTrendChips();
                    syncTrendControls();
                    void loadTrend();
                });
                trendTypeOptions.appendChild(button);
            });
        };
        const loadTrendTypeOptions = async () => {
            trendTypesRequest?.abort();
            const controller = trendTypesRequest = new AbortController();
            const url = new URL(trendTypesUrl, window.location.origin);
            url.searchParams.set('source', trendSource);
            url.searchParams.set('start', trendStart);
            url.searchParams.set('end', trendEnd);
            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                const result = await response.json();
                if (!response.ok) throw new Error(result.message || 'Gagal memuat daftar defect.');
                if (controller.signal.aborted) return;
                renderTrendOptions(Array.isArray(result.types) ? result.types : []);
            } catch (error) {
                if (error.name === 'AbortError') return;
                console.error('Gagal memuat daftar defect tren', error);
                trendTypeOptions.textContent = error.message || 'Gagal memuat daftar defect.';
            }
        };
        const trendStatistics = data => {
            const summary = data.summary;
            const activeCount = summary.running_buckets;
            document.getElementById('trendPeriodSubtitle').textContent = data.subtitle;
            document.getElementById('trendTotal').textContent = fmtParetoQty(summary.total) + ' m';
            document.getElementById('trendAverage').textContent = fmtNum(summary.average || 0, 2) + ' m';
            document.getElementById('trendTotalNote').textContent = `${activeCount} ${data.unit} berjalan`;
            document.getElementById('trendAverageLabel').textContent = `Rata-rata per ${data.unit}`;
            document.getElementById('trendAverageNote').textContent = `dari ${activeCount} ${data.unit} berjalan`;
            document.getElementById('trendPeak').textContent = summary.peak.value === null
                ? '-'
                : trendFmtQty(summary.peak.value) + ' m';
            document.getElementById('trendPeakNote').textContent = summary.peak.tooltip === '-'
                ? 'Belum ada puncak'
                : summary.peak.tooltip;
            const change = summary.trend;
            const changeElement = document.getElementById('trendChange');
            changeElement.textContent = change.percent === null
                ? '-'
                : fmtNum(Math.abs(change.percent), 1) + '%';
            changeElement.classList.toggle('trend-up', change.direction === 'up');
            changeElement.classList.toggle('trend-down', change.direction === 'down');
            changeElement.classList.toggle('trend-stable', change.direction === 'stable');
            document.getElementById('trendTrendNote').textContent = 'vs paruh awal periode';
            document.querySelector('#trendTrendCard .trend-stat-label').title =
                'Persentase perubahan paruh akhir dibandingkan dengan paruh awal bucket yang sudah berjalan.';
            const statusElement = document.getElementById('trendStatus');
            statusElement.textContent = change.direction === 'down'
                ? 'Turun (membaik)'
                : change.direction === 'up'
                    ? 'Naik (memburuk)'
                    : change.direction === 'stable'
                        ? 'Stabil'
                        : '-';
            statusElement.className = 'trend-stat-status' + (change.direction ? ' trend-' + change.direction : '');

            trendContributions.replaceChildren();
            data.series.forEach((series, index) => {
                const row = document.createElement('div');
                row.className = 'trend-contribution-chip';
                const swatch = document.createElement('span');
                swatch.className = 'trend-swatch';
                swatch.style.backgroundColor = trendColors()[index];
                const name = document.createElement('span');
                name.className = 'trend-contribution-name';
                name.textContent = trendTypeLabel(series.type);
                const amount = document.createElement('span');
                const share = data.total_all ? (series.total / data.total_all) * 100 : 0;
                amount.textContent = trendFmtQty(series.total) + ' m · ' + fmtNum(share, 1) + '%';
                row.append(swatch, name, amount);
                trendContributions.appendChild(row);
            });
        };
        const renderTrendChart = () => {
            trendChart?.destroy();
            trendChart = undefined;
            if (!trendData || !trendData.labels?.length) return;

            const trendXAxisLabels = trendData.labels;
            const colors = trendColors();
            const multi = trendTypes.length > 1;
            const chartCategories = trendXAxisLabels;
            const chartSeries = trendData.series.map(series => ({
                name: trendTypeLabel(series.type),
                data: series.values,
            }));
            if (trendCompare.checked && trendData.compare_available && trendData.values_previous?.length) {
                chartSeries.push({
                    name: trendData.compare_label,
                    data: trendData.values_previous,
                });
                colors.push('#98a2b3');
            }
            const selectPoint = (event, options) => {
                if (options.seriesIndex < 0 || options.dataPointIndex < 0) return;
                if (trendCompare.checked && options.seriesIndex > 0) return;
                if (trendData.series[options.seriesIndex]?.values[options.dataPointIndex] == null) return;
                const eventTime = event?.timeStamp ?? Date.now();
                if (
                    lastTrendPointEvent &&
                    lastTrendPointEvent.time === eventTime &&
                    lastTrendPointEvent.bucket === options.dataPointIndex &&
                    lastTrendPointEvent.series === options.seriesIndex
                ) return;
                lastTrendPointEvent = {
                    time: eventTime,
                    bucket: options.dataPointIndex,
                    series: options.seriesIndex,
                };
                const types = trendMode === 'stacked'
                    ? trendTypes.slice()
                    : [trendData.series[options.seriesIndex]?.type].filter(Boolean);
                showTrendPhotos(options.dataPointIndex, types);
            };
            const isSingle = trendTypes.length === 1;
            const isDaily = trendData.period === 'daily';
            const stacked = multi && trendMode === 'stacked';
            const denseDailyMulti = isDaily && trendTypes.length > 2;
            const dailyMaxValue = isDaily
                ? Math.max(0, ...chartCategories.map((_, index) =>
                    stacked
                        ? chartSeries.reduce((sum, series) => sum + (Number(series.data[index]) || 0), 0)
                        : Math.max(0, ...chartSeries.map(series => Number(series.data[index]) || 0))
                ))
                : 0;
            const dailyYAxisStep = 10 ** Math.floor(Math.log10(dailyMaxValue || 1));
            const dailyYAxisMax = Math.max(
                Math.ceil((dailyMaxValue * 1.25) / dailyYAxisStep) * dailyYAxisStep,
                dailyYAxisStep,
            );
            const totalsByBucket = chartCategories.map((_, index) =>
                trendData.series.reduce((sum, series) => sum + Number(series.values[index] || 0), 0)
            );
            const peakIndex = totalsByBucket.length
                ? totalsByBucket.reduce((peak, value, index) => value > totalsByBucket[peak] ? index : peak, 0)
                : -1;
            const chartHeight = Math.max(80, Math.floor(trendChartElement.getBoundingClientRect().height));
            const opacityFrom = trendCompare.checked ? [0.7, 0] : isSingle ? 0.7 : 0.6;
            const opacityTo = trendCompare.checked ? [0.12, 0] : isSingle ? 0.12 : 0.08;
            const options = {
                ...base(),
                chart: {
                    ...base().chart,
                    type: isDaily ? 'bar' : 'area',
                    height: chartHeight,
                    width: '100%',
                    stacked,
                    toolbar: { show: false },
                    zoom: { enabled: false },
                    events: {
                        dataPointSelection: (event, _chart, config) => selectPoint(event, config),
                    },
                },
                series: chartSeries,
                colors,
                stroke: {
                    curve: isDaily ? 'straight' : 'smooth',
                    width: isDaily ? chartSeries.map(() => 0) : trendCompare.checked ? [3, 2] : chartSeries.map(() => 3),
                    dashArray: !isDaily && trendCompare.checked ? [0, 6] : chartSeries.map(() => 0),
                    connectNullData: false,
                },
                fill: isDaily
                    ? { type: 'solid', opacity: 1 }
                    : {
                        type: 'gradient',
                        gradient: {
                            shadeIntensity: 1,
                            opacityFrom,
                            opacityTo,
                            stops: [0, 90, 100],
                        },
                    },
                plotOptions: {
                    bar: {
                        horizontal: false,
                        columnWidth: isDaily && multi ? '78%' : '55%',
                        borderRadius: denseDailyMulti ? 0 : 8,
                        borderRadiusApplication: 'end',
                        borderRadiusWhenStacked: 'last',
                        dataLabels: { position: 'top' },
                    },
                },
                markers: {
                    size: isDaily ? 0 : 4,
                    strokeWidth: 0,
                    hover: { size: isDaily ? 0 : 6 },
                    discrete: peakIndex >= 0 && isSingle && !isDaily ? [{
                        seriesIndex: 0,
                        dataPointIndex: peakIndex,
                        size: 7,
                        fillColor: colors[0],
                        strokeColor: '#fff',
                        strokeWidth: 2,
                    }] : [],
                    onClick: (event, _chart, options) => selectPoint(event, options),
                },
                dataLabels: {
                    enabled: !(isDaily && multi) || denseDailyMulti,
                    enabledOnSeries: trendData.series.map((_, index) => index),
                    formatter: value => {
                        if (value == null || (trendData.period === 'daily' && Number(value) <= 0)) return '';
                        return trendFmtQty(value) + (isDaily ? '' : ' m');
                    },
                    offsetY: isDaily ? (denseDailyMulti ? -24 : -52) : -8,
                    style: {
                        fontSize: denseDailyMulti
                            ? '11px'
                            : window.innerWidth <= 700 ? '13px' : '16px',
                        fontWeight: 600,
                        colors: denseDailyMulti
                            ? colors.slice(0, trendData.series.length)
                            : isDaily
                            ? chartSeries.map(() => textColor())
                            : colors.slice(0, trendData.series.length),
                    },
                    background: { enabled: false },
                },
                legend: {
                    ...base().legend,
                    show: multi,
                    position: 'top',
                    horizontalAlign: 'left',
                    fontSize: '16px',
                },
                xaxis: {
                    categories: chartCategories,
                    axisBorder: { show: false },
                    axisTicks: { show: false },
                    labels: {
                        ...axisLabel(),
                        style: {
                            ...axisLabel().style,
                            fontSize: window.innerWidth <= 700 ? '12px' : '16px',
                        },
                        hideOverlappingLabels: false,
                        showDuplicates: true,
                    },
                },
                yaxis: {
                    min: 0,
                    ...(isDaily ? { max: dailyYAxisMax } : {}),
                    forceNiceScale: true,
                    title: {
                        text: 'Meter',
                        style: { color: textColor(), fontSize: '15px', fontWeight: 500 },
                    },
                    labels: {
                        ...axisLabel(),
                        style: { ...axisLabel().style, fontSize: '16px' },
                        formatter: fmtQty,
                    },
                },
                grid: {
                    ...base().grid,
                    borderColor: isDark() ? '#344054' : '#eaecf0',
                    xaxis: { lines: { show: false } },
                    yaxis: { lines: { show: true } },
                    padding: { left: 8, right: 12, top: isDaily ? 48 : 0 },
                },
                annotations: {
                    yaxis: [],
                    points: [],
                },
                tooltip: {
                    shared: multi,
                    intersect: false,
                    y: { formatter: value => trendFmtQty(value) + ' m' },
                    custom: ({ dataPointIndex }) => {
                        const escape = value => String(value ?? '').replace(/[&<>"']/g, character => ({
                            '&': '&amp;',
                            '<': '&lt;',
                            '>': '&gt;',
                            '"': '&quot;',
                            "'": '&#039;',
                        })[character]);
                        const rows = chartSeries.map((series, index) => {
                            const rawValue = series.data[dataPointIndex];
                            if (rawValue === null || rawValue === undefined) return '';
                            const value = Number(rawValue || 0);
                            return `<span><i style="background:${colors[index]}"></i>${escape(series.name)}: ${trendFmtQty(value)} m</span>`;
                        }).join('');
                        const total = trendData.series.reduce((sum, series) =>
                            sum + (series.values[dataPointIndex] === null ? 0 : Number(series.values[dataPointIndex] || 0)), 0);
                        if (!rows) return '';
                        const dateLabel = trendData.tooltips[dataPointIndex] || chartCategories[dataPointIndex];
                        return `<div class="trend-tooltip"><strong>${escape(dateLabel)}</strong>${rows}${multi ? `<b>Total: ${trendFmtQty(total)} m</b>` : ''}</div>`;
                    },
                },
                noData: { text: 'Tidak ada data defect pada rentang ini', style: { color: textColor() } },
            };
            trendChart = new ApexCharts(trendChartElement, tabletChartTypography(options));
            trendChart.render().catch(error => {
                console.error('Gagal merender grafik tren defect', error);
                trendSetError('Gagal menampilkan grafik tren defect.');
            });
        };
        const loadTrend = async () => {
            if (trendModal.hidden || !trendTypes.length || !trendStart || !trendEnd) return;
            trendRequest?.abort();
            trendPhotosRequest?.abort();
            trendPhotos.hidden = true;
            trendSelectedPoint = null;
            trendData = null;
            trendChart?.destroy();
            trendChart = undefined;
            const controller = trendRequest = new AbortController();
            const url = new URL(trendUrl, window.location.origin);
            url.searchParams.set('source', trendSource);
            trendTypes.forEach(type => url.searchParams.append('types[]', type));
            url.searchParams.set('period', trendPeriod);
            if (trendPeriod === 'daily' || trendPeriod === 'weekly') {
                url.searchParams.set('year', trendYearSelect.value);
                url.searchParams.set('month', trendMonthSelect.value);
            } else if (trendPeriod === 'monthly') {
                url.searchParams.set('year', trendMonthlyYearSelect.value);
            } else if (trendYearRangeInitialized) {
                url.searchParams.set('year_from', trendYearFromSelect.value);
                url.searchParams.set('year_to', trendYearToSelect.value);
            }
            url.searchParams.set('compare', trendCompare.checked ? '1' : '0');
            trendSetState('loading');

            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                const result = await response.json();
                if (!response.ok) throw new Error(result.message || 'Gagal memuat tren defect.');
                if (controller.signal.aborted) return;
                trendData = result;
                if (!Array.isArray(result.labels) || !Array.isArray(result.series) || !result.summary) {
                    throw new Error('Format data tren defect tidak valid.');
                }
                trendPeriodSubtitle.textContent = result.subtitle;
                if (trendPeriod === 'yearly') {
                    const responseFirstYear = Number(result.first_year);
                    if (Number.isInteger(responseFirstYear) && responseFirstYear >= 1900) {
                        trendFirstYear = responseFirstYear;
                        const maxYear = Math.max(trendCurrentYear + 5, Number(result.year_to));
                        setTrendYearOptions(trendYearFromSelect, trendFirstYear, maxYear, result.year_from);
                        setTrendYearOptions(trendYearToSelect, trendFirstYear, maxYear, result.year_to);
                    }
                    trendYearRangeInitialized = true;
                }
                updateTrendDateRange();
                trendCompare.disabled = !result.compare_available || trendTypes.length > 1;
                trendCompareNote.hidden = result.compare_available && trendTypes.length <= 1;
                trendCompareNote.textContent = !result.compare_available
                    ? 'Tidak ada data pada periode pembanding.'
                    : trendTypes.length > 1
                        ? 'Perbandingan hanya tersedia untuk satu defect.'
                        : '';
                if (!result.compare_available) trendCompare.checked = false;
                if (!result.has_data) {
                    trendSetState('empty');
                    return;
                }
                trendStatistics(result);
                syncTrendControls();
                trendSetState('ready');
                renderTrendChart();
            } catch (error) {
                if (error.name === 'AbortError') return;
                console.error('Gagal memuat tren defect', error);
                trendSetError(error.message);
            }
        };
        const renderTrendPhotoPage = (result, append) => {
            if (!append) {
                trendPhotoGrid.replaceChildren();
                trendPhotoOffset = 0;
            }
            result.items.forEach(item => {
                const tile = document.createElement('button');
                tile.type = 'button';
                tile.className = 'photo-tile';
                tile.addEventListener('click', () => openPhoto(item));
                const image = document.createElement('img');
                image.loading = 'lazy';
                image.alt = item.defect_type;
                image.src = item.photo_url || '';
                image.onerror = () => { image.remove(); tile.classList.add('nophoto'); };
                tile.appendChild(image);
                if (item.photos?.length > 1) {
                    const count = document.createElement('span');
                    count.className = 'photo-count';
                    count.textContent = item.photos.length + ' foto';
                    tile.appendChild(count);
                }
                const badge = document.createElement('span');
                badge.className = 'badge ' + (item.source === 'internal' ? 'b-int' : 'b-out');
                badge.textContent = srcLabel(item.source);
                tile.appendChild(badge);
                const caption = document.createElement('div');
                caption.className = 'photo-cap';
                const type = document.createElement('b');
                type.textContent = item.defect_type;
                caption.append(type, document.createTextNode(trendFmtQty(item.defect_qty) + ' m · ' + item.finding_date));
                tile.appendChild(caption);
                trendPhotoGrid.appendChild(tile);
            });
            trendPhotoOffset += result.items.length;
            trendPhotoTotal = result.total;
            const bucketQty = trendSelectedTypes.reduce((sum, type) => {
                const series = trendData.series.find(item => item.type === type);
                return sum + Number(series?.values[trendSelectedPoint] || 0);
            }, 0);
            trendPhotosInfo.textContent = `${trendPhotoOffset} dari ${trendPhotoTotal} data defect` +
                (bucketQty > 0 ? ` · Jumlah defect: ${trendFmtQty(bucketQty)} m` : '');
            trendPhotosMore.hidden = trendPhotoOffset >= trendPhotoTotal;
            if (!trendPhotoTotal) {
                const empty = document.createElement('p');
                empty.className = 'photo-empty';
                empty.textContent = 'Tidak ada foto defect pada periode ini';
                trendPhotoGrid.appendChild(empty);
            }
        };
        const loadTrendPhotos = async (append = false) => {
            if (!trendSelectedRange || !trendSelectedTypes.length) return;
            if (!append) {
                trendPhotosRequest?.abort();
                trendPhotoGrid.replaceChildren();
                trendPhotoOffset = 0;
            }
            const controller = trendPhotosRequest = new AbortController();
            trendPhotosLoading.hidden = false;
            trendPhotosError.hidden = true;
            trendPhotosMore.disabled = true;
            const params = new URLSearchParams({
                source: trendSource,
                start: trendSelectedRange[0],
                end: trendSelectedRange[1],
                offset: String(trendPhotoOffset),
                limit: String(TREND_PHOTO_PAGE),
            });
            trendSelectedTypes.forEach(type => params.append('types[]', type));
            try {
                const response = await fetch(photosUrl + '?' + params, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: controller.signal,
                });
                const result = await response.json();
                if (!response.ok) throw new Error(result.message || 'Gagal memuat foto defect.');
                if (controller.signal.aborted) return;
                renderTrendPhotoPage(result, append);
            } catch (error) {
                if (error.name === 'AbortError') return;
                console.error('Gagal memuat foto tren defect', error);
                trendPhotosError.textContent = error.message || 'Gagal memuat foto defect.';
                trendPhotosError.hidden = false;
            } finally {
                if (controller === trendPhotosRequest) {
                    trendPhotosLoading.hidden = true;
                    trendPhotosMore.disabled = false;
                }
            }
        };
        const setTrendChartMarker = (bucketIndex, types) => {
            if (!trendChart) return;
            const values = trendData.series
                .filter(series => types.includes(series.type))
                .map(series => Number(series.values[bucketIndex] || 0));
            const value = values[0] || 0;
            trendChart.updateOptions({
                annotations: {
                    points: [{
                        x: trendData.labels[bucketIndex],
                        y: value,
                        marker: { size: 8, fillColor: '#f79009', strokeColor: isDark() ? '#101828' : '#fff', strokeWidth: 3 },
                        label: {
                            text: 'Foto',
                            borderColor: '#f79009',
                            style: { background: '#f79009', color: '#fff', fontSize: '10px' },
                        },
                    }],
                },
            }).catch(error => console.error('Gagal menandai bucket tren defect', error));
        };
        const clearTrendChartMarker = () => {
            if (!trendChart) return;
            trendChart.updateOptions({ annotations: { points: [] } })
                .catch(error => console.error('Gagal menghapus penanda tren defect', error));
        };
        const showTrendPhotos = (bucketIndex, types) => {
            const range = trendData?.bucket_ranges?.[bucketIndex];
            if (!range) return;
            const key = bucketIndex + ':' + types.join('|');
            if (trendSelectedPoint !== null && trendSelectedPoint.key === key) {
                trendPhotos.hidden = true;
                trendSelectedPoint = null;
                trendSelectedRange = null;
                trendPhotosRequest?.abort();
                clearTrendChartMarker();
                return;
            }
            trendSelectedPoint = { key };
            trendSelectedRange = range;
            trendSelectedTypes = types;
            trendPhotosTitle.textContent = 'Foto Defect · ' + trendData.labels[bucketIndex];
            trendPhotos.hidden = false;
            trendPhotosLoading.hidden = true;
            trendPhotosError.hidden = true;
            trendPhotoGrid.replaceChildren();
            trendPhotosInfo.textContent = '';
            setTrendChartMarker(bucketIndex, types);
            void loadTrendPhotos();
            trendPhotos.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        };
        const openTrend = ({ source, type }) => {
            trendSource = source;
            trendPeriod = 'daily';
            trendMode = 'separated';
            trendMonthSelect.value = String(trendCurrentMonth);
            trendYearSelect.value = String(trendCurrentYear);
            trendMonthlyYearSelect.value = String(trendCurrentYear);
            trendFirstYear = null;
            trendYearRangeInitialized = false;
            setTrendYearOptions(trendYearFromSelect, 1900, trendCurrentYear + 5, trendCurrentYear);
            setTrendYearOptions(trendYearToSelect, 1900, trendCurrentYear + 5, trendCurrentYear);
            trendTypes = [normalizeTrendType(type)];
            trendData = null;
            trendTitle.textContent = 'Tren ' + trendTypeLabel(trendTypes[0]);
            trendSourceBadge.className = 'badge ' + (source === 'internal' ? 'b-int' : 'b-out');
            trendSourceBadge.textContent = srcLabel(source);
            trendTypeMenu.hidden = true;
            trendCompare.checked = false;
            trendCompare.disabled = false;
            trendCompareNote.hidden = true;
            renderTrendChips();
            syncTrendControls();
            updateTrendPeriodControls();
            trendModal.hidden = false;
            void loadTrend();
        };
        const closeTrend = () => {
            trendRequest?.abort();
            trendTypesRequest?.abort();
            trendPhotosRequest?.abort();
            trendChart?.destroy();
            trendChart = undefined;
            trendData = null;
            trendPhotos.hidden = true;
            trendTypeMenu.hidden = true;
            trendModal.hidden = true;
        };

        document.querySelectorAll('[data-trend-period]').forEach(button => {
            button.addEventListener('click', () => {
                setTrendPeriod(button.dataset.trendPeriod);
            });
        });
        const reloadTrendForSelection = () => {
            updateTrendDateRange();
            if (!trendTypeMenu.hidden) void loadTrendTypeOptions();
            if (!trendModal.hidden) void loadTrend();
        };
        [trendMonthSelect, trendYearSelect, trendMonthlyYearSelect].forEach(select => {
            select.addEventListener('change', reloadTrendForSelection);
        });
        trendYearFromSelect.addEventListener('change', () => {
            if (Number(trendYearFromSelect.value) > Number(trendYearToSelect.value)) {
                trendYearToSelect.value = trendYearFromSelect.value;
            }
            trendYearRangeInitialized = true;
            reloadTrendForSelection();
        });
        trendYearToSelect.addEventListener('change', () => {
            if (Number(trendYearToSelect.value) < Number(trendYearFromSelect.value)) {
                trendYearFromSelect.value = trendYearToSelect.value;
            }
            trendYearRangeInitialized = true;
            reloadTrendForSelection();
        });
        document.getElementById('trendAddType').addEventListener('click', () => {
            trendTypeMenu.hidden = !trendTypeMenu.hidden;
            if (!trendTypeMenu.hidden) {
                trendTypeSearch.value = '';
                void loadTrendTypeOptions();
                trendTypeSearch.focus();
            } else {
                trendTypesRequest?.abort();
            }
        });
        trendTypeSearch.addEventListener('input', () => {
            void loadTrendTypeOptions();
        });
        trendStackedButton.addEventListener('click', () => {
            if (trendTypes.length < 2) return;
            trendMode = 'stacked';
            syncTrendControls();
            renderTrendChart();
        });
        trendSeparatedButton.addEventListener('click', () => {
            if (trendTypes.length < 2) return;
            trendMode = 'separated';
            syncTrendControls();
            renderTrendChart();
        });
        trendCompare.addEventListener('change', () => void loadTrend());
        document.getElementById('trendPhotosClose').addEventListener('click', () => {
            trendPhotos.hidden = true;
            trendSelectedPoint = null;
            trendSelectedRange = null;
            trendPhotosRequest?.abort();
            clearTrendChartMarker();
        });
        trendPhotosMore.addEventListener('click', () => void loadTrendPhotos(true));
        document.getElementById('trendClose').addEventListener('click', closeTrend);
        let trendResizeTimer;
        window.addEventListener('resize', () => {
            clearTimeout(trendResizeTimer);
            trendResizeTimer = setTimeout(() => {
                if (!trendModal.hidden && trendData) renderTrendChart();
            }, 120);
        });
        trendModal.addEventListener('click', event => {
            if (event.target === trendModal) closeTrend();
        });
        document.addEventListener('keydown', event => {
            if (event.key !== 'Escape') return;
            if (!modal.hidden) {
                event.preventDefault();
                event.stopImmediatePropagation();
                closePhoto();
            } else if (!trendModal.hidden) {
                event.preventDefault();
                event.stopImmediatePropagation();
                closeTrend();
            }
        }, true);

        document.getElementById('pmClose').addEventListener('click', closePhoto);
        modal.addEventListener('click', e => { if (e.target === modal) closePhoto(); });
        document.addEventListener('keydown', e => {
            if (modal.hidden) return;
            if (e.key === 'ArrowLeft' && activePhotoIndex > 0) showPhotoSlide(activePhotoIndex - 1);
            if (e.key === 'ArrowRight' && activePhotoIndex < activePhotoSet.length - 1) showPhotoSlide(activePhotoIndex + 1);
        });

        /* ================== UPDATE DATA VIA AJAX (tanpa reload) ================== */
        const chartUrl = name => dashboardConfig.chartUrl.replace('__NAME__', name);

        // Daftar kartu yang di-"redupkan" saat data sedang dimuat
        const bodiesOf = (name, scope = null) => {
            if (name === 'flow' || name === 'quality') {
                return [...document.querySelectorAll('[data-flow]')]
                    .filter(root => (root.dataset.flowRange || 'flow') === name)
                    .map(root => root.querySelector('.dash-body'));
            }
            if (name === 'abs') {
                const selector = scope ? '[data-absent-body="' + scope + '"]' : '[data-absent-body]';
                return [...document.querySelectorAll(selector)].map(b => b.closest('.dash-body'));
            }
            return [...document.querySelectorAll('[data-chart="' + name + '"]')].map(c => c.closest('.dash-body'));
        };
        const dim = (name, v, scope = null) => bodiesOf(name, scope).forEach(b => { b.style.opacity = v; });

        const targets = {
            prod: d => {
                prodData = d;
                prodCharts.forEach(c => c.render());
            },
            flow: d => {
                flowInstances
                    .filter(({ rangeName }) => rangeName === 'flow')
                    .forEach(({ instance }) => instance.setData(d));
            },
            quality: d => {
                flowInstances
                    .filter(({ rangeName }) => rangeName === 'quality')
                    .forEach(({ instance }) => instance.setData(d));
                updateQualityKpis(d);
                galleries.forEach(g => g.reload());
            },
            acc: d => {
                accData = d;
                accCharts.forEach(c => c.render());
                const unit = d.perMonth ? 'bulan' : 'hari';
                document.querySelectorAll('[data-acc-sub]').forEach(p => {
                    p.textContent = 'Jumlah kecelakaan per ' + unit;
                });
                loadSafety();
            },
            acc_summary: d => {
                accSummaryData = d;
                accSummaryCharts.forEach(c => c.render());
                const unit = d.perMonth ? 'bulan' : 'hari';
                document.querySelectorAll('[data-acc-summary-sub]').forEach(p => {
                    p.textContent = 'Jumlah kecelakaan per ' + unit;
                });
            },
        };

        const controllers = {}; // batalkan request lama kalau tanggal diganti lagi sebelum selesai

        const saveRange = (name, start, end) => {
            filterForm.elements[name + '_start'].value = start;
            filterForm.elements[name + '_end'].value = end;
            const params = new URLSearchParams(new FormData(filterForm));
            const customRanges = new Set((new URLSearchParams(location.search).get('ranges') || '')
                .split(',')
                .filter(Boolean));
            customRanges.add(name);
            params.set('ranges', [...customRanges].join(','));
            history.replaceState(null, '', '?' + params);
        };

        const loadChart = async (name, start, end, remember = false) => {
            if (remember) saveRange(name, start, end);

            controllers[name]?.abort();
            const ctrl = controllers[name] = new AbortController();
            dim(name, .5);

            try {
                const res = await fetch(chartUrl(name) + '?' + new URLSearchParams({
                    [name + '_start']: start,
                    [name + '_end']: end,
                }), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: ctrl.signal,
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                targets[name](await res.json());
                dim(name, 1);
            } catch (err) {
                if (err.name === 'AbortError') return; // digantikan request yang lebih baru
                console.error('Gagal memuat chart ' + name, err);
                dim(name, 1);
            }
        };

        const absentUrl = dashboardConfig.absentUrl;
        const absentCtrls = {};
        const loadAbsent = async (start, end, remember = false, scope = 'summary') => {
            if (remember) saveRange(scope === 'morality' ? 'morality' : 'abs', start, end);

            absentCtrls[scope]?.abort();
            const ctrl = absentCtrls[scope] = new AbortController();
            dim('abs', .5, scope);

            try {
                const params = scope === 'morality'
                    ? new URLSearchParams({
                        scope: 'morality',
                        morality_start: start,
                        morality_end: end,
                    })
                    : new URLSearchParams({ abs_start: start, abs_end: end });
                const res = await fetch(absentUrl + '?' + params, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: ctrl.signal,
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                renderAbsent(await res.json(), scope);
                dim('abs', 1, scope);
            } catch (err) {
                if (err.name === 'AbortError') return;
                console.error('Gagal memuat tabel absensi', err);
                dim('abs', 1, scope);
            }
        };

        // Penghubung: semua filter rentang lewat satu pintu
        const loadRange = (name, start, end, remember = false) =>
            name === 'abs'
                ? loadAbsent(start, end, remember)
                : name === 'morality'
                    ? loadAbsent(start, end, remember, 'morality')
                    : loadChart(name, start, end, remember);

        const staleProductionParts = new Set();
        const staleDashboardParts = new Set();
        const eventSlides = {
            flow: ['Ringkasan'],
            quality: ['Quality Internal', 'Quality External'],
            acc: ['Safety'],
            morality: ['Morality'],
        };
        const refreshPart = name => {
            const f = filterForm.elements;
            if (name === 'prod') {
                productionMonthlyInitialStale = true;
                if (activeSlide === productionSlideIndex) {
                    staleProductionParts.delete('production');
                    refreshProductionAchievement(productionAchievementSelectedDate);
                    if (productionTodaySelectedDate === null ||
                        productionTodaySelectedDate === jakartaToday()) {
                        refreshProductionToday({ realtime: true });
                    }
                    const [monthStart, monthEnd] = productionRange || productionMonthBounds(productionMonth);
                    refreshProductionMonthly(
                        flatpickr.formatDate(monthStart, 'Y-m-d'),
                        flatpickr.formatDate(monthEnd, 'Y-m-d'),
                    );
                } else {
                    staleProductionParts.add('production');
                }

                if (prodCharts.some(chart => chart.slide === activeSlide)) {
                    staleProductionParts.delete('summary');
                    return loadRange(name, f[name + '_start'].value, f[name + '_end'].value);
                }
                staleProductionParts.add('summary');
                return;
            }
            if (name === 'downtime') {
                if (activeSlide === productionSlideIndex) {
                    staleProductionParts.delete('downtime');
                    return refreshProductionDowntime(productionDowntimeSelectedDate, { realtime: true });
                }
                staleProductionParts.add('downtime');
                return;
            }
            if (name === 'abs') {
                const title = slides[activeSlide].dataset.title;
                const refreshes = [];
                if (title === 'Ringkasan') {
                    staleDashboardParts.delete('abs:summary');
                    refreshes.push(loadAbsent(f['abs_start'].value, f['abs_end'].value));
                } else {
                    staleDashboardParts.add('abs:summary');
                }
                if (title === 'Morality') {
                    staleDashboardParts.delete('abs:morality');
                    refreshes.push(loadAbsent(
                        f['morality_start'].value,
                        f['morality_end'].value,
                        false,
                        'morality',
                    ));
                } else {
                    staleDashboardParts.add('abs:morality');
                }
                return Promise.all(refreshes);
            }
            if (name === 'morality') {
                if (slides[activeSlide].dataset.title !== 'Morality') {
                    staleDashboardParts.add(name);
                    return;
                }
                staleDashboardParts.delete(name);
                return loadAbsent(
                    f['morality_start'].value,
                    f['morality_end'].value,
                    false,
                    'morality',
                );
            }
            if (eventSlides[name] && !eventSlides[name].includes(slides[activeSlide].dataset.title)) {
                staleDashboardParts.add(name);
                return;
            }
            staleDashboardParts.delete(name);
            return loadRange(name, f[name + '_start'].value, f[name + '_end'].value);
        };
        const refreshStalePartsForActiveSlide = () => {
            const title = slides[activeSlide].dataset.title;
            if (title === 'Ringkasan' && staleProductionParts.delete('summary')) {
                const fields = filterForm.elements;
                loadRange('prod', fields['prod_start'].value, fields['prod_end'].value);
            }
            Object.entries(eventSlides).forEach(([name, titles]) => {
                if (titles.includes(title) && staleDashboardParts.has(name)) {
                    refreshPart(name);
                }
            });
            if (staleDashboardParts.has('abs:summary') && title === 'Ringkasan') {
                refreshPart('abs');
            } else if (staleDashboardParts.has('abs:morality') && title === 'Morality') {
                refreshPart('abs');
            }
        };

        /* ================== SLIDE: PINDAH, AUTO-PLAY, KONTROL ================== */
        const track = document.getElementById('deckTrack');
        const viewport = document.getElementById('deckViewport');
        const tabs = [...document.querySelectorAll('.deck-tab')];
        const playBtn = document.getElementById('deckPlay');

        const SLIDE_MS = 18000; // lama tiap slide tampil
        let cur = 0;
        let elapsed = 0;
        let playing = true;
        let lastT = performance.now();

        const goTo = i => {
            const previousSlide = activeSlide;
            cur = (i + slides.length) % slides.length;
            activeSlide = cur;
            track.style.transform = 'translateX(' + (-cur * 100) + '%)';
            slides.forEach((s, k) => s.classList.toggle('active', k === cur));
            tabs.forEach((t, k) => {
                t.classList.toggle('on', k === cur);
                t.style.setProperty('--p', 0);
            });
            elapsed = 0;

            if (previousSlide !== cur) {
                if (previousSlide === productionSlideIndex) {
                    deactivateProduction();
                }
                if (window.matchMedia('(max-width: 700px)').matches) {
                    const contentArea = document.querySelector('.dashboard-content-area');
                    if (contentArea) contentArea.scrollTop = 0;
                }
                registry.filter(c => c.slide === previousSlide).forEach(c => c.destroy());
            }
            registry.filter(c => c.slide === cur && c.slide !== productionSlideIndex)
                .forEach(c => c.render());
            galleries.filter(g => g.slide === cur).forEach(g => {
                g.syncBar();
                g.activate();
            });
            if (cur === productionSlideIndex && previousSlide !== cur) {
                const productionWasStale = staleProductionParts.delete('production');
                staleProductionParts.delete('downtime');
                activateProduction({ forceRefresh: productionWasStale });
            } else if (cur === productionSlideIndex - 1) {
                prefetchProductionData();
            } else if (
                slides[cur].dataset.title === 'Ringkasan' &&
                staleProductionParts.has('summary')
            ) {
                staleProductionParts.delete('summary');
                const fields = filterForm.elements;
                loadRange('prod', fields['prod_start'].value, fields['prod_end'].value);
            }
            refreshStalePartsForActiveSlide();
            if (cur === 1 && !safetyRequested) {
                loadSafety();
            }
            slides[cur].querySelectorAll('.kpi-num[data-to]').forEach(countUp);
        };

        let frame = null;
        const tick = now => {
            frame = null;
            if (document.hidden) return;
            const dt = now - lastT;
            lastT = now;
            syncPlayIcon();
            const blocked = !playing ||
                !modal.hidden ||
                !trendModal.hidden ||
                !safetyAccidentModal.hidden ||
                document.querySelector('.flatpickr-calendar.open');
            if (!blocked) {
                elapsed += dt;
                tabs[cur].style.setProperty('--p', Math.min(1, elapsed / SLIDE_MS));
                if (elapsed >= SLIDE_MS) goTo(cur + 1);
            }
            if (!document.hidden) frame = requestAnimationFrame(tick);
        };
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) return;
            lastT = performance.now();
            if (frame === null) frame = requestAnimationFrame(tick);
        });

        document.getElementById('deckPrev').addEventListener('click', () => goTo(cur - 1));
        document.getElementById('deckNext').addEventListener('click', () => goTo(cur + 1));
        tabs.forEach(t => t.addEventListener('click', () => goTo(Number(t.dataset.go))));

        // Ikon hanya mengikuti status autoplay yang dipilih melalui tombol.
        let iconPaused = null;
        const syncPlayIcon = () => {
            const paused = !playing;
            if (paused === iconPaused) return;
            iconPaused = paused;
            playBtn.innerHTML = paused ? '&#9654;' : '&#10074;&#10074;';
            playBtn.title = paused ? 'Putar otomatis (spasi)' : 'Jeda otomatis (spasi)';
        };

        const togglePlay = () => {
            playing = !playing;
            syncPlayIcon();
        };
        playBtn.addEventListener('click', togglePlay);

        // Keyboard: panah kiri/kanan, spasi
        document.addEventListener('keydown', e => {
            if (
                !modal.hidden ||
                !trendModal.hidden ||
                !safetyAccidentModal.hidden ||
                document.querySelector('.flatpickr-calendar.open')
            ) return;
            const tag = (e.target.tagName || '').toLowerCase();
            if (tag === 'input' || tag === 'textarea' || tag === 'select') return;
            if (e.key === 'ArrowRight') goTo(cur + 1);
            else if (e.key === 'ArrowLeft') goTo(cur - 1);
            else if (e.key === ' ') {
                if (tag === 'button') return; // tombol yang fokus menangani spasi sendiri
                e.preventDefault();
                togglePlay();
            }
        });

        // Swipe di layar sentuh
        let sx = 0;
        let sy = 0;
        viewport.addEventListener('touchstart', e => { sx = e.touches[0].clientX; sy = e.touches[0].clientY; }, { passive: true });
        viewport.addEventListener('touchend', e => {
            const dx = e.changedTouches[0].clientX - sx;
            const dy = e.changedTouches[0].clientY - sy;
            if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy)) goTo(cur + (dx < 0 ? 1 : -1));
        }, { passive: true });

        // Deep link: ?slide=3 membuka slide tertentu (mulai dari 1)
        const startSlide = Math.min(slides.length, Math.max(1, Number(new URLSearchParams(location.search).get('slide')) || 1)) - 1;

        /* ================== DARK MODE ================== */
        const themeObserver = new MutationObserver(() => {
            registry.filter(c => c.slide === activeSlide).forEach(c => c.render());
            if (!trendModal.hidden && trendData) renderTrendChart();
        });
        [document.body, document.documentElement].forEach(element => themeObserver.observe(element, {
            attributes: true,
            attributeFilter: ['class'],
        }));

        /* ================== REALTIME (Echo) ================== */
        const pending = new Set();
        let timer;
        const queueRefresh = name => {
            pending.add(name);
            clearTimeout(timer);
            timer = setTimeout(() => { pending.forEach(n => refreshPart(n)); pending.clear(); }, 700);
        };

        if (window.Echo) {
            window.Echo.private('dashboard').listen('.dashboard.updated', e => {
                if (e.chart === 'prod' || e.chart === 'downtime') productionPrefetches.clear();
                queueRefresh(e.chart);
            });

            let wasConnected = false;
            window.Echo.connector.pusher.connection.bind('state_change', ({ current }) => {
                if (current !== 'connected') return;
                if (wasConnected) {
                    const refreshesBySlide = {
                        Ringkasan: ['prod', 'flow', 'abs'],
                        Safety: ['acc'],
                        Morality: ['morality'],
                        Production: ['prod', 'downtime'],
                        'Quality Internal': ['quality'],
                        'Quality External': ['quality'],
                    };
                    (refreshesBySlide[slides[activeSlide].dataset.title] || []).forEach(queueRefresh);
                }
                wasConnected = true;
            });
        }

        /* ================== MULAI ================== */
        goTo(startSlide);
        frame = requestAnimationFrame(tick);
    });
