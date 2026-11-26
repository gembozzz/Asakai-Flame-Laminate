import assert from 'node:assert/strict';
import test from 'node:test';
import {
    barHeightPercent,
    barWidthPercent,
    DEFAULT_BAR_SIZE,
} from '../../resources/js/chartBarSize.js';

test('default bar size limits are centralized', () => {
    assert.equal(DEFAULT_BAR_SIZE.maxBarWidthPx, 56);
    assert.equal(DEFAULT_BAR_SIZE.maxBarHeightPx, 32);
    assert.equal(DEFAULT_BAR_SIZE.defaultPct, 60);
});

test('vertical bars respect the maximum for small and large category counts', () => {
    const plotWidth = 640;

    for (const categoryCount of [1, 2, 3, 6, 12, 31]) {
        const percent = barWidthPercent({ plotWidth, categoryCount });
        const actualWidth = percent / 100 * plotWidth / categoryCount;

        assert.ok(actualWidth <= DEFAULT_BAR_SIZE.maxBarWidthPx + 0.01);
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

    assert.ok(actualBarWidth <= DEFAULT_BAR_SIZE.maxBarWidthPx + 0.01);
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
