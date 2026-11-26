export const DEFAULT_BAR_SIZE = Object.freeze({
    maxBarWidthPx: 56,
    maxBarHeightPx: 32,
    defaultPct: 60,
    minPct: 6,
    resizeDebounceMs: 150,
});

const clampPercent = (value, minimum) => Math.min(100, Math.max(minimum, value));
const roundPercent = value => Math.round(value * 100) / 100;

const barSizePercent = ({
    plotSize,
    categoryCount,
    seriesCount = 1,
    maxPx,
    defaultPct = DEFAULT_BAR_SIZE.defaultPct,
    minPct = DEFAULT_BAR_SIZE.minPct,
}) => {
    const categories = Math.max(1, Math.floor(Number(categoryCount) || 0));
    const series = Math.max(1, Number(seriesCount) || 0);
    const minimum = clampPercent(Number(minPct), 0);
    const fallback = clampPercent(Number(defaultPct), minimum);

    if (!Number.isFinite(plotSize) || plotSize <= 0 || !Number.isFinite(maxPx) || maxPx <= 0) {
        return fallback;
    }

    const slotSize = plotSize / categories;
    const maxPercent = (maxPx * series / slotSize) * 100;
    if (maxPercent < minimum) return roundPercent(maxPercent);

    return roundPercent(Math.min(fallback, maxPercent));
};

export const barWidthPercent = ({
    plotWidth,
    categoryCount,
    seriesCount = 1,
    maxPx = DEFAULT_BAR_SIZE.maxBarWidthPx,
    defaultPct = DEFAULT_BAR_SIZE.defaultPct,
    minPct = DEFAULT_BAR_SIZE.minPct,
}) => barSizePercent({
    plotSize: plotWidth,
    categoryCount,
    seriesCount,
    maxPx,
    defaultPct,
    minPct,
});

export const barHeightPercent = ({
    plotHeight,
    categoryCount,
    seriesCount = 1,
    maxPx = DEFAULT_BAR_SIZE.maxBarHeightPx,
    defaultPct = DEFAULT_BAR_SIZE.defaultPct,
    minPct = DEFAULT_BAR_SIZE.minPct,
}) => barSizePercent({
    plotSize: plotHeight,
    categoryCount,
    seriesCount,
    maxPx,
    defaultPct,
    minPct,
});

export const observeApexBarSize = (
    chart,
    element,
    {
        orientation = 'vertical',
        categoryCount,
        seriesCount = 1,
        maxPx = orientation === 'horizontal'
            ? DEFAULT_BAR_SIZE.maxBarHeightPx
            : DEFAULT_BAR_SIZE.maxBarWidthPx,
        defaultPct = DEFAULT_BAR_SIZE.defaultPct,
        minPct = DEFAULT_BAR_SIZE.minPct,
        initialPercent,
    },
) => {
    let previousPercent = Number.isFinite(initialPercent) ? initialPercent : null;
    let resizeTimer;
    let disposed = false;

    const update = () => {
        if (disposed) return;

        const plotSize = orientation === 'horizontal'
            ? chart?.w?.globals?.gridHeight
            : chart?.w?.globals?.gridWidth;
        if (!Number.isFinite(plotSize) || plotSize <= 0) return;

        const percent = orientation === 'horizontal'
            ? barHeightPercent({ plotHeight: plotSize, categoryCount, seriesCount, maxPx, defaultPct, minPct })
            : barWidthPercent({ plotWidth: plotSize, categoryCount, seriesCount, maxPx, defaultPct, minPct });
        if (previousPercent !== null && Math.abs(percent - previousPercent) <= 0.5) return;

        const previous = previousPercent;
        previousPercent = percent;
        const barOption = orientation === 'horizontal'
            ? { barHeight: `${percent}%` }
            : { columnWidth: `${percent}%` };
        const result = chart.updateOptions(
            { plotOptions: { bar: barOption } },
            false,
            false,
            false,
        );
        if (result && typeof result.catch === 'function') {
            result.catch(error => {
                console.error('Gagal menyesuaikan ukuran bar chart', error);
                if (previousPercent === percent) previousPercent = previous;
            });
        }
    };

    const scheduleUpdate = () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(update, DEFAULT_BAR_SIZE.resizeDebounceMs);
    };
    const resizeObserver = typeof ResizeObserver === 'undefined'
        ? null
        : new ResizeObserver(scheduleUpdate);

    resizeObserver?.observe(element);
    window.addEventListener('resize', scheduleUpdate, { passive: true });

    return {
        update,
        disconnect() {
            disposed = true;
            clearTimeout(resizeTimer);
            resizeObserver?.disconnect();
            window.removeEventListener('resize', scheduleUpdate);
        },
    };
};
