import assert from 'node:assert/strict';
import test from 'node:test';
import {
    barBorderRadius,
    barHeightPercent,
    barWidthOption,
    barWidthPercent,
    DASHBOARD_BAR_MAX_PX,
    DEFAULT_BAR_SIZE,
    observeApexBarSize,
} from '../../resources/js/chartBarSize.js';

test('default bar size limits are centralized', () => {
    assert.equal(DASHBOARD_BAR_MAX_PX, 56);
    assert.equal(DEFAULT_BAR_SIZE.maxBarHeightPx, 32);
    assert.equal(DEFAULT_BAR_SIZE.defaultPct, 60);
});

test('vertical bars respect the maximum for small and large category counts', () => {
    const plotWidth = 640;

    for (const categoryCount of [1, 2, 3, 6, 12, 31]) {
        const percent = barWidthPercent({ plotWidth, categoryCount });
        const actualWidth = percent / 100 * plotWidth / categoryCount;

        assert.ok(actualWidth <= DASHBOARD_BAR_MAX_PX + 0.01);
    }

    assert.equal(barWidthPercent({ plotWidth, categoryCount: 12 }), 60);
    assert.equal(barWidthPercent({ plotWidth, categoryCount: 31 }), 60);
    assert.equal(barWidthPercent({ plotWidth, categoryCount: 12, defaultPct: 55 }), 55);
});

test('grouped bars apply the pixel maximum per series', () => {
    const plotWidth = 640;
    const categoryCount = 3;
    const seriesCount = 2;
    const percent = barWidthPercent({ plotWidth, categoryCount, seriesCount });
    const actualBarWidth = percent / 100 * plotWidth / categoryCount / seriesCount;

    assert.ok(actualBarWidth <= DASHBOARD_BAR_MAX_PX + 0.01);
});

test('requested category counts keep single and grouped bars within the shared maximum', () => {
    const categoryCounts = [1, 2, 3, 6, 12, 31];

    for (const seriesCount of [1, 2, 3]) {
        for (const categoryCount of categoryCounts) {
            const plotWidth = 840;
            const percent = barWidthPercent({ plotWidth, categoryCount, seriesCount });
            const actualBarWidth = percent / 100 * plotWidth / categoryCount / seriesCount;

            assert.ok(
                actualBarWidth <= DASHBOARD_BAR_MAX_PX + 0.01,
                `${categoryCount} categories and ${seriesCount} series exceeded the bar-width limit`,
            );
        }
    }

    for (const [categoryCount, seriesCount] of [[1, 1], [2, 2], [3, 3]]) {
        const plotWidth = (DASHBOARD_BAR_MAX_PX * seriesCount / 60) * 100 * categoryCount;
        const percent = barWidthPercent({ plotWidth, categoryCount, seriesCount });
        const actualBarWidth = percent / 100 * plotWidth / categoryCount / seriesCount;

        assert.ok(Math.abs(actualBarWidth - DASHBOARD_BAR_MAX_PX) < 0.001);
    }
});

test('grouped bars use a fixed per-bar width when their category slot can fit the group', () => {
    assert.equal(barWidthOption({
        plotWidth: 1120,
        categoryCount: 1,
        seriesCount: 2,
    }), '56px');
    assert.equal(barWidthOption({
        plotWidth: 1120,
        categoryCount: 7,
        seriesCount: 2,
    }), '56px');
    assert.equal(barWidthOption({
        plotWidth: 1120,
        categoryCount: 12,
        seriesCount: 2,
        defaultPct: 58,
    }), '58%');
});

test('bar corner radius shrinks with narrow per-series bar width', () => {
    assert.equal(barBorderRadius({
        plotWidth: 1120,
        categoryCount: 1,
        seriesCount: 3,
        columnWidth: '56px',
    }), 8);
    assert.equal(barBorderRadius({
        plotWidth: 870,
        categoryCount: 21,
        seriesCount: 3,
        columnWidth: '60%',
    }), 2.07);
});

test('pixel and percentage sizing keep grouped bars within each category slot', () => {
    for (const categoryCount of [1, 2, 3, 6, 12, 31]) {
        for (const seriesCount of [1, 2, 3]) {
            const plotWidth = 840;
            const slotWidth = plotWidth / categoryCount;
            const widthOption = barWidthOption({
                plotWidth,
                categoryCount,
                seriesCount,
            });
            const barWidth = widthOption.endsWith('px')
                ? Number.parseFloat(widthOption)
                : Number.parseFloat(widthOption) / 100 * slotWidth / seriesCount;

            assert.ok(barWidth <= DASHBOARD_BAR_MAX_PX + 0.01);
            assert.ok(barWidth * seriesCount <= slotWidth + 0.01);
        }
    }
});

test('horizontal bars use the default height limit and support per-chart overrides', () => {
    const plotHeight = 400;
    const percent = barHeightPercent({ plotHeight, categoryCount: 2 });
    const actualHeight = percent / 100 * plotHeight / 2;
    const overridden = barHeightPercent({
        plotHeight,
        categoryCount: 2,
        maxPx: 24,
    });

    assert.ok(actualHeight <= DEFAULT_BAR_SIZE.maxBarHeightPx + 0.01);
    assert.ok(overridden / 100 * plotHeight / 2 <= 24.01);
});

test('zero-sized hidden plots use the default percentage until measurable', () => {
    assert.equal(barWidthPercent({ plotWidth: 0, categoryCount: 2 }), 60);
});

test('rendered chart sizing uses ApexCharts measured grid width', () => {
    const previousWindow = globalThis.window;
    const updates = [];
    globalThis.window = {
        addEventListener() {},
        removeEventListener() {},
    };

    try {
        const chart = {
            w: { layout: { gridWidth: 280 } },
            updateOptions: options => updates.push(options),
        };
        const observer = observeApexBarSize(chart, {}, {
            categoryCount: 2,
            seriesCount: 2,
            initialWidth: '60%',
        });

        observer.update();
        observer.disconnect();

        assert.deepEqual(updates, [
            { plotOptions: { bar: { columnWidth: '56px' } } },
        ]);
    } finally {
        if (previousWindow === undefined) {
            delete globalThis.window;
        } else {
            globalThis.window = previousWindow;
        }
    }
});

test('rendered chart sizing also reduces radius for dense grouped bars', () => {
    const previousWindow = globalThis.window;
    const updates = [];
    globalThis.window = {
        addEventListener() {},
        removeEventListener() {},
    };

    try {
        const chart = {
            w: { layout: { gridWidth: 870 } },
            updateOptions: options => updates.push(options),
        };
        const observer = observeApexBarSize(chart, {}, {
            categoryCount: 21,
            seriesCount: 3,
            maxBorderRadiusPx: 8,
            initialWidth: '60%',
            initialBorderRadius: 8,
        });

        observer.update();
        observer.disconnect();

        assert.deepEqual(updates, [
            { plotOptions: { bar: { columnWidth: '60%', borderRadius: 2.07 } } },
        ]);
    } finally {
        if (previousWindow === undefined) {
            delete globalThis.window;
        } else {
            globalThis.window = previousWindow;
        }
    }
});

test('rendered sizing skips small radius corrections that can interrupt bar entrance', () => {
    const previousWindow = globalThis.window;
    const updates = [];
    globalThis.window = {
        addEventListener() {},
        removeEventListener() {},
    };

    try {
        const chart = {
            w: { layout: { gridWidth: 1000 } },
            updateOptions: options => updates.push(options),
        };
        const observer = observeApexBarSize(chart, {}, {
            categoryCount: 20,
            seriesCount: 2,
            maxBorderRadiusPx: 8,
            initialWidth: '60%',
            initialBorderRadius: 3.5,
        });

        observer.update();
        observer.disconnect();

        assert.deepEqual(updates, []);
    } finally {
        if (previousWindow === undefined) {
            delete globalThis.window;
        } else {
            globalThis.window = previousWindow;
        }
    }
});
