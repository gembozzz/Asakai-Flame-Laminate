import assert from 'node:assert/strict';
import test from 'node:test';
import { sourceDefectTotals } from '../../resources/js/flowChartData.js';

test('source-specific defect totals omit categories belonging only to the other source', () => {
    const data = {
        types: ['No bonding', 'Orange skin', 'Dimensi'],
        internal: [[3, 0], [0, 0], [2, 0]],
        outflow: [[0, 0], [5, 1], [0, 0]],
    };

    assert.deepEqual(sourceDefectTotals(data, 'internal'), [
        { index: 0, type: 'No bonding', total: 3 },
        { index: 2, type: 'Dimensi', total: 2 },
    ]);
    assert.deepEqual(sourceDefectTotals(data, 'outflow'), [
        { index: 1, type: 'Orange skin', total: 6 },
    ]);
});

test('source-specific defect totals reject malformed source data', () => {
    assert.throws(
        () => sourceDefectTotals({ types: ['No bonding'], internal: [null] }, 'internal'),
        /Format data qty defect per sumber tidak valid/,
    );
});
