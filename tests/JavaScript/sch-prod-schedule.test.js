import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { calculateSchProdSchedule, getVisibleSchProdPauses } from '../../resources/js/sch-prod-schedule.js';

test('WIP schedule revision hydration keeps the saved meter until schedule values change', () => {
    const form = readFileSync('resources/views/sch-wip/form.blade.php', 'utf8');
    const meterUpdater = form.match(/function updateRegularMeter\(tr, preserveMeter = false\) \{[\s\S]*?\n    \}/)?.[0];
    assert.ok(meterUpdater, 'WIP form should define a meter updater with a hydration-preservation option');
    assert.match(form, /Object\.prototype\.hasOwnProperty\.call\(values, 'meter'\)/);
    assert.match(form, /applyRowType\(addedRow, hasSavedMeter\)/);
    assert.match(
        form,
        /else if \(!values\.id && values\.wip_code[\s\S]*?fillRow\(addedRow\)/,
        'Existing revision rows must not be reloaded from Item Master during form hydration',
    );

    const updateRegularMeter = new Function(`return (${meterUpdater})`)();
    const fields = {
        '.in-roll': { value: '10' },
        '.in-meter': { value: '400', classList: { toggle() {} } },
        '.in-type': { value: 'REGULAR' },
        '.f-qty_foam': { value: '240', classList: { toggle() {} } },
    };
    const row = { querySelector: (selector) => fields[selector] };

    updateRegularMeter(row, true);
    assert.equal(fields['.in-meter'].value, '400');

    updateRegularMeter(row);
    assert.equal(fields['.in-meter'].value, '2400');
});

test('production schedule row removal falls back to native confirmation when SweetAlert is unavailable', async () => {
    const form = readFileSync('resources/views/sch-prod/form.blade.php', 'utf8');
    const confirmationFunction = form.match(/async function confirmRowRemoval\(\) \{[\s\S]*?\n    \}/)?.[0];
    assert.ok(confirmationFunction, 'Production form should define row-removal confirmation');

    const messages = [];
    const confirmRowRemoval = new Function(
        'window',
        `${confirmationFunction}; return confirmRowRemoval;`,
    )({
        confirm: (message) => {
            messages.push(message);
            return true;
        },
    });

    assert.equal(await confirmRowRemoval(), true);
    assert.deepEqual(messages, ['Hapus baris schedule ini? Data pada baris akan dihapus.']);
});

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
        { roll: 150, speed: 1, meter: 150, qty_roll: 1 },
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
        { roll: 180, speed: 1, meter: 180, qty_roll: 1 },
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
        { roll: 85, speed: 1, meter: 85, qty_roll: 1 },
        { roll: 188, speed: 1200 / 103, meter: 1200, qty_roll: 1200 / 188 },
    ], configuration).products[1];

    assert.equal(crossingBreak.segments.length, 2);
    assert.deepEqual(
        crossingBreak.segments.map(({ start_time, finish_time }) => [start_time, finish_time]),
        [['08:55', '10:00'], ['10:25', '11:03']],
    );
    assert.equal(crossingBreak.segments.reduce((sum, segment) => sum + segment.roll, 0), 188);
    assert.ok(Math.abs(crossingBreak.segments.reduce((sum, segment) => sum + segment.meter, 0) - 1200) < 0.001);

    const crossingTwoPauseBlocks = calculateSchProdSchedule([
        { roll: 300, speed: 1, meter: 300, qty_roll: 1 },
    ], configuration).products[0];
    assert.equal(crossingTwoPauseBlocks.segments.length, 3);
    assert.equal(crossingTwoPauseBlocks.segments.reduce((sum, segment) => sum + segment.roll, 0), 300);
    assert.equal(crossingTwoPauseBlocks.segments.reduce((sum, segment) => sum + segment.meter, 0), 300);

    const noPause = calculateSchProdSchedule([
        { roll: 30, speed: 1, meter: 30, qty_roll: 1 },
    ], configuration).products[0];
    assert.equal(noPause.segments.length, 1);

    const roundedSchedule = calculateSchProdSchedule([
        { roll: 85, speed: 1, meter: 85, qty_roll: 1 },
        { roll: 7, speed: 0.875, meter: 70, qty_roll: 10 },
    ], configuration);
    const rounded = roundedSchedule.products[1];
    assert.deepEqual(rounded.segments.map(({ roll, meter }) => [roll, meter]), [[6, 57], [1, 13]]);
    assert.ok(rounded.segments.every((segment) => segment.roll > 0 && segment.meter > 0));

    const quantityBasedAllocation = calculateSchProdSchedule([
        { roll: 20, speed: 780 / 167, meter: 780, qty_roll: 39 },
    ], configuration).products[0];
    assert.deepEqual(
        quantityBasedAllocation.segments.map(({ roll, meter }) => [roll, meter]),
        [[18, 701], [2, 79]],
    );
});

test('schedule rounds away one-to-three minute work gaps before a pause', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));

    [1, 2, 3].forEach((minutesBeforePause) => {
        const schedule = calculateSchProdSchedule([
            { roll: 150 - minutesBeforePause, speed: 1, meter: 150 - minutesBeforePause, qty_roll: 1 },
            { roll: 1, speed: 1, meter: 1, qty_roll: 1 },
        ], configuration);

        assert.equal(schedule.products[1].start_time, '10:25');
        assert.deepEqual(
            schedule.products[1].segments.map(({ start_time, finish_time }) => [start_time, finish_time]),
            [['10:25', '10:26']],
        );
    });

    const fourMinutesBeforePause = calculateSchProdSchedule([
        { roll: 146, speed: 1, meter: 146, qty_roll: 1 },
        { roll: 1, speed: 1, meter: 1, qty_roll: 1 },
    ], configuration);
    assert.equal(fourMinutesBeforePause.products[1].start_time, '09:56');
    assert.equal(fourMinutesBeforePause.products[1].finish_time, '09:57');
});

test('preparation and processing share one product segment when no pause splits them', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const [product] = calculateSchProdSchedule([
        { roll: 20, speed: 35, meter: 500, preparation_menit: 12 },
    ], configuration).products;

    assert.equal(product.process_minutes, 15);
    assert.equal(product.preparation_minutes, 12);
    assert.equal(product.duration_minutes, 27);
    assert.equal(product.finish_time, '07:57');
    assert.deepEqual(
        product.segments.map(({ segment_type, start_time, finish_time, meter, roll }) => [
            segment_type, start_time, finish_time, meter, roll,
        ]),
        [['process', '07:30', '07:57', 500, 20]],
    );

    const emptyPreparation = calculateSchProdSchedule([
        { roll: 20, speed: 35, meter: 500, preparation_menit: '' },
    ], configuration).products[0];
    assert.equal(emptyPreparation.preparation_minutes, 0);
    assert.equal(emptyPreparation.duration_minutes, 15);
});

test('schedule rounds fractional meter values to whole meters', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const schedule = calculateSchProdSchedule([
        { roll: 1, speed: 1, meter: 70.4, qty_roll: 1 },
        { roll: 1, speed: 1, meter: 70.5, qty_roll: 1 },
    ], configuration);

    assert.equal(schedule.products[0].segments[0].meter, 70);
    assert.equal(schedule.products[1].segments[0].meter, 71);
    assert.ok(schedule.products.every((product) => Number.isInteger(product.segments[0].meter)));
});

test('preparation entered on a continuation is scheduled and reported on that segment', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const schedule = calculateSchProdSchedule([
        { roll: 85, speed: 1, meter: 85, qty_roll: 1, preparation_segments: [0] },
        { roll: 10, speed: 10, meter: 100, qty_roll: 10, preparation_menit: 5, preparation_segments: [0, 5] },
    ], configuration);
    const product = schedule.products[1];

    assert.deepEqual(
        product.segments.map(({ start_time, finish_time, preparation_minutes, process_minutes, duration_minutes }) => [
            start_time, finish_time, preparation_minutes, process_minutes, duration_minutes,
        ]),
        [
            ['08:55', '09:05', 0, 10, 10],
            ['10:25', '10:30', 5, 0, 5],
        ],
    );
    assert.equal(product.duration_minutes, 15);
});

test('preparation crossing a configured pause splits only at the pause', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const [product] = calculateSchProdSchedule([
        { roll: 30, speed: 1, meter: 30, preparation_menit: 180 },
    ], configuration).products;

    assert.deepEqual(
        product.segments.map(({ segment_type, start_time, finish_time, meter, roll }) => [
            segment_type, start_time, finish_time, meter, roll,
        ]),
        [
            ['process', '07:30', '10:00', 0, 0],
            ['process', '10:25', '11:25', 30, 30],
        ],
    );
    assert.equal(product.segments.reduce((sum, segment) => sum + segment.meter, 0), 30);
    assert.equal(product.segments.reduce((sum, segment) => sum + segment.roll, 0), 30);
});

test('safe ceiling handles exact division and incomplete meter or speed blocks later products', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const exact = calculateSchProdSchedule([
        { roll: 20, speed: 35, meter: 700 },
    ], configuration).products[0];
    assert.equal(exact.process_minutes, 20);
    assert.equal(exact.finish_time, '07:50');

    const incomplete = calculateSchProdSchedule([
        { roll: 20, speed: 35, meter: '' },
        { roll: 1, speed: 1, meter: 1 },
    ], configuration).products;
    assert.equal(incomplete[0].time_status, 'incomplete');
    assert.equal(incomplete[1].time_status, 'blocked');
});
