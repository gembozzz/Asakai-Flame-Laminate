import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { calculateSchProdSchedule, getVisibleSchProdPauses } from '../../resources/js/sch-prod-schedule.js';

test('schedule preview matches the shared PHP fixture', () => {
    const fixture = JSON.parse(readFileSync('tests/fixtures/sch-prod-schedule.json', 'utf8'));
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));

    assert.deepEqual(calculateSchProdSchedule(fixture.items, configuration), fixture.expected);
});

test('form preview shows only pauses reached by calculated production time', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));

    const emptySchedule = calculateSchProdSchedule([], configuration);
    assert.deepEqual(
        getVisibleSchProdPauses(emptySchedule, configuration).map(({ label }) => label),
        ['Asakai', 'JSU'],
    );

    const scheduleAtTen = calculateSchProdSchedule([
        { roll: 150, speed: 60, meter: 150, qty_roll: 1 },
    ], configuration);
    assert.deepEqual(
        getVisibleSchProdPauses(scheduleAtTen, configuration).map(({ label }) => label),
        ['Asakai', 'JSU', 'Break'],
    );

    const shortenedSchedule = calculateSchProdSchedule([
        { roll: 60, speed: 60, meter: 60, qty_roll: 1 },
    ], configuration);
    assert.deepEqual(
        getVisibleSchProdPauses(shortenedSchedule, configuration).map(({ label }) => label),
        ['Asakai', 'JSU'],
    );

    const schedulePastBreak = calculateSchProdSchedule([
        { roll: 180, speed: 60, meter: 180, qty_roll: 1 },
    ], configuration);
    assert.deepEqual(
        getVisibleSchProdPauses(schedulePastBreak, configuration).map(({ label }) => label),
        ['Asakai', 'JSU', 'Break', 'JSU'],
    );

    assert.equal(schedulePastBreak.products[0].finish_time, '10:55');
});

test('split product preview preserves totals across one and multiple pause blocks', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const crossingBreak = calculateSchProdSchedule([
        { roll: 188, speed: 60, meter: 1200, qty_roll: 1200 / 188 },
    ], configuration).products[0];

    assert.equal(crossingBreak.segments.length, 2);
    assert.deepEqual(
        crossingBreak.segments.map(({ start_time, finish_time }) => [start_time, finish_time]),
        [['07:30', '10:00'], ['10:25', '11:03']],
    );
    assert.equal(crossingBreak.segments.reduce((sum, segment) => sum + segment.roll, 0), 188);
    assert.ok(Math.abs(crossingBreak.segments.reduce((sum, segment) => sum + segment.meter, 0) - 1200) < 0.001);

    const crossingTwoPauseBlocks = calculateSchProdSchedule([
        { roll: 300, speed: 60, meter: 300, qty_roll: 1 },
    ], configuration).products[0];
    assert.equal(crossingTwoPauseBlocks.segments.length, 3);
    assert.equal(crossingTwoPauseBlocks.segments.reduce((sum, segment) => sum + segment.roll, 0), 300);
    assert.equal(crossingTwoPauseBlocks.segments.reduce((sum, segment) => sum + segment.meter, 0), 300);

    const noPause = calculateSchProdSchedule([
        { roll: 30, speed: 60, meter: 30, qty_roll: 1 },
    ], configuration).products[0];
    assert.equal(noPause.segments.length, 1);

    const rounded = calculateSchProdSchedule([
        { roll: 7, speed: 7 / 3, meter: 70, qty_roll: 10 },
    ], configuration).products[0];
    assert.deepEqual(rounded.segments.map(({ roll, meter }) => [roll, meter]), [[6, 60], [1, 10]]);
    assert.ok(rounded.segments.every((segment) => segment.roll > 0 && segment.meter > 0));

    const quantityBasedAllocation = calculateSchProdSchedule([
        { roll: 20, speed: 20 * 60 / 167, meter: 780, qty_roll: 39 },
    ], configuration).products[0];
    assert.deepEqual(
        quantityBasedAllocation.segments.map(({ roll, meter }) => [roll, meter]),
        [[18, 702], [2, 78]],
    );
});
