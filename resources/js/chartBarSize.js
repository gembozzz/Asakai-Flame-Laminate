export const DASHBOARD_BAR_MAX_PX = 56;

export const DEFAULT_BAR_SIZE = Object.freeze({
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
    const percent = clampPercent(Math.min(fallback, maxPercent), minimum);
    const roundedPercent = roundPercent(percent);
    return roundedPercent > maxPercent ? maxPercent : roundedPercent;
};

export const barWidthPercent = ({
    plotWidth,
    categoryCount,
    seriesCount = 1,
    maxPx = DASHBOARD_BAR_MAX_PX,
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

export const barWidthOption = ({
    plotWidth,
    categoryCount,
    seriesCount = 1,
    maxPx = DASHBOARD_BAR_MAX_PX,
    defaultPct = DEFAULT_BAR_SIZE.defaultPct,
    minPct = DEFAULT_BAR_SIZE.minPct,
}) => {
    const categories = Math.max(1, Math.floor(Number(categoryCount) || 0));
    const series = Math.max(1, Number(seriesCount) || 0);

    if (
        Number.isFinite(plotWidth) &&
        plotWidth > 0 &&
        plotWidth / categories >= maxPx * series
    ) {
        return `${maxPx}px`;
    }

    return `${barWidthPercent({
        plotWidth,
        categoryCount: categories,
        seriesCount: series,
        maxPx,
        defaultPct,
        minPct,
    })}%`;
};

export const barBorderRadius = ({
    plotWidth,
    categoryCount,
    seriesCount = 1,
    columnWidth,
    maxRadiusPx = 8,
}) => {
    const categories = Math.max(1, Math.floor(Number(categoryCount) || 0));
    const series = Math.max(1, Number(seriesCount) || 0);
    const maximum = Math.max(0, Number(maxRadiusPx) || 0);

    if (!Number.isFinite(plotWidth) || plotWidth <= 0) return maximum;

    const widthOption = String(columnWidth ?? '');
    const barWidth = widthOption.endsWith('px')
        ? Number.parseFloat(widthOption)
        : (plotWidth / categories) * Number.parseFloat(widthOption) / 100 / series;
    if (!Number.isFinite(barWidth) || barWidth <= 0) return maximum;

    return Math.round(Math.min(maximum, barWidth * 0.5) * 100) / 100;
};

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
            : DASHBOARD_BAR_MAX_PX,
        maxBorderRadiusPx,
        defaultPct = DEFAULT_BAR_SIZE.defaultPct,
        minPct = DEFAULT_BAR_SIZE.minPct,
        initialWidth,
        initialBorderRadius,
    },
) => {
    let previousWidth = typeof initialWidth === 'string' ? initialWidth : null;
    let previousBorderRadius = Number.isFinite(initialBorderRadius)
        ? initialBorderRadius
        : null;
    let resizeTimer;
    let disposed = false;

    const update = () => {
        if (disposed) return;

        const plotSize = orientation === 'horizontal'
            ? chart?.w?.layout?.gridHeight
            : chart?.w?.layout?.gridWidth;
        if (!Number.isFinite(plotSize) || plotSize <= 0) return;

        const barOption = orientation === 'horizontal'
            ? {
                barHeight: `${barHeightPercent({
                    plotHeight: plotSize,
                    categoryCount,
                    seriesCount,
                    maxPx,
                    defaultPct,
                    minPct,
                })}%`,
            }
            : {
                columnWidth: barWidthOption({
                    plotWidth: plotSize,
                    categoryCount,
                    seriesCount,
                    maxPx,
                    defaultPct,
                    minPct,
                }),
            };
        if (orientation === 'vertical' && Number.isFinite(maxBorderRadiusPx)) {
            barOption.borderRadius = barBorderRadius({
                plotWidth: plotSize,
                categoryCount,
                seriesCount,
                columnWidth: barOption.columnWidth,
                maxRadiusPx: maxBorderRadiusPx,
            });
        }
        const nextWidth = orientation === 'horizontal'
            ? barOption.barHeight
            : barOption.columnWidth;
        const nextBorderRadius = Number.isFinite(barOption.borderRadius)
            ? barOption.borderRadius
            : undefined;
        const nextPercent = nextWidth.endsWith('%') ? Number.parseFloat(nextWidth) : null;
        const previousPercent = previousWidth?.endsWith('%')
            ? Number.parseFloat(previousWidth)
            : null;
        const widthUnchanged = (
            previousWidth === nextWidth ||
            (previousPercent !== null && nextPercent !== null &&
                Math.abs(nextPercent - previousPercent) <= 0.5)
        );
        const radiusUnchanged = (
            nextBorderRadius === undefined ||
            (previousBorderRadius !== null &&
                Math.abs(nextBorderRadius - previousBorderRadius) <= 0.5)
        );
        if (
            widthUnchanged &&
            radiusUnchanged
        ) return;

        const previous = previousWidth;
        const previousRadius = previousBorderRadius;
        previousWidth = nextWidth;
        previousBorderRadius = nextBorderRadius ?? previousBorderRadius;
        const result = chart.updateOptions(
            { plotOptions: { bar: barOption } },
            false,
            false,
            false,
        );
        if (result && typeof result.catch === 'function') {
            result.catch(error => {
                console.error('Gagal menyesuaikan ukuran bar chart', error);
                if (previousWidth === nextWidth) {
                    previousWidth = previous;
                    previousBorderRadius = previousRadius;
                }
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
