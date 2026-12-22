import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import {
    calculateSchProdSchedule,
    getSchProdCalculatedFields,
    getSchProdConfigurationForDate,
    getSchProdTimeMinute,
    getInitialSchProdPauses,
    resolveSchProdStartAnchor,
    getSchProdStandaloneSegments,
    getSchProdUrgentAnchorForPosition,
    groupSchProdRowsByLineage,
    hasSchProdPauseGap,
    getVisibleSchProdPauses,
    moveSchProdRow,
    orderSchProdEvents,
    reanchorSchProdTrial,
} from '../../resources/js/sch-prod-schedule.js';
import { serializeSchProdItems } from '../../resources/js/sch-prod-form-payload.js';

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

test('production schedule row removal fails closed when SweetAlert is unavailable', async () => {
    const form = readFileSync('resources/views/sch-prod/form.blade.php', 'utf8');
    const confirmationFunction = form.match(/async function confirmRowRemoval\(\) \{[\s\S]*?\n    \}/)?.[0];
    assert.ok(confirmationFunction, 'Production form should define row-removal confirmation');

    let nativeConfirmationRequested = false;
    const confirmRowRemoval = new Function(
        'window',
        `${confirmationFunction}; return confirmRowRemoval;`,
    )({
        confirm: () => {
            nativeConfirmationRequested = true;
            return true;
        },
    });

    assert.equal(await confirmRowRemoval(), false);
    assert.equal(nativeConfirmationRequested, false);
});

test('production schedule movement buttons are not treated as production type controls', () => {
    const form = readFileSync('resources/views/sch-prod/form.blade.php', 'utf8');

    assert.match(form, /const typeButton = event\.target\.closest\('button\[data-production-type\]'\);/);
    assert.match(form, /const moveButton = event\.target\.closest\('\.move-sch-prod-item-up, \.move-sch-prod-item-down'\);/);
});

test('schedule form takes its mode from global settings and recalculates shift changes', () => {
    const form = readFileSync('resources/views/sch-prod/form.blade.php', 'utf8');

    assert.match(
        form,
        /shiftInput\.addEventListener\('change', \(\) => \{\s*updateShiftSegment\(\);[\s\S]*?recalculateSchedule\(\);/,
    );
    assert.match(form, /data-overtime-start/);
    assert.match(form, /data-overtime-end/);
    assert.match(form, /id="schedule_mode" name="schedule_mode" type="hidden"/);
    assert.doesNotMatch(form, /old\('schedule_mode'/);
    assert.doesNotMatch(form, /data-mode-option=/);
    assert.match(form, /shift2Button\?\.classList\.toggle\('hidden', isOneShift\)/);
    assert.match(form, /function applyScheduleMode\(mode\)/);
    assert.match(form, /schedule-mode-setting:changed/);
});

test('schedule mode is resolved per schedule instead of from global configuration', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const oneShift = getSchProdConfigurationForDate(
        configuration,
        '2026-12-10',
        'Shift 1',
        null,
        null,
        'one-shift',
    );
    const twoShift = getSchProdConfigurationForDate(
        configuration,
        '2026-12-10',
        'Shift 2',
        null,
        null,
        'two-shift',
    );

    assert.equal(oneShift.mode, 'one-shift');
    assert.equal(twoShift.mode, 'two-shift');
    assert.equal(twoShift.start_time, '20:00');
});

test('production form hides background-only columns while retaining their row fields', () => {
    const form = readFileSync('resources/views/sch-prod/form.blade.php', 'utf8');
    const hiddenFields = ['model', 'fabric_code', 'wip_code', 'foam_code', 'foam_alt', 'scrim_code'];

    hiddenFields.forEach((field) => {
        assert.match(
            form,
            new RegExp(`<td class="hidden[^"]*">\\s*<input data-field="${field}"`),
            `${field} should remain in the form as a hidden row field`,
        );
    });
    assert.match(form, /input\.name = `items\[\$\{index\}\]\[\$\{field\}\]`/);
});

test('regular production rows keep Item Master lookup fields read-only', () => {
    const form = readFileSync('resources/views/sch-prod/form.blade.php', 'utf8');
    const itemMasterFields = form.match(/const itemMasterFields = \[([^\]]+)\];/)?.[1]
        .match(/'([^']+)'/g)
        .map((field) => field.slice(1, -1));

    assert.deepEqual(itemMasterFields, [
        'no_setting', 'customer', 'model', 'fabric_code', 'fabric', 'color', 'ft', 'foam',
        'size_foam', 'tricot', 'wip_code', 'foam_code', 'foam_alt', 'scrim_code', 'qty_roll', 'speed',
    ]);
    assert.match(
        form,
        /itemMasterFields\.forEach\(\(field\) => \{\s*row\.querySelector\(`\[data-field="\$\{field\}"\]`\)\.readOnly =\s*!isTrial \|\| field === 'qty_roll' \|\| field === 'speed';/,
        'regular rows should lock Item Master fields while retaining Trial behavior',
    );
});

test('incomplete schedule calculations do not overwrite preparation or process inputs', () => {
    assert.equal(getSchProdCalculatedFields({ segments: [] }), null);
});

test('only generated split rows with a matching source UID are grouped for recalculation', () => {
    const root = { product_uid: 'root', source_product_uid: '', id_barang: '529' };
    const generatedChild = { product_uid: 'child', source_product_uid: 'root', id_barang: '529' };
    const independentSameItem = { product_uid: 'independent', source_product_uid: '', id_barang: '529' };

    assert.deepEqual(groupSchProdRowsByLineage([root, generatedChild, independentSameItem]), [
        { source_product_uid: 'root', rows: [root, generatedChild] },
    ]);
});

test('moving an urgent row anchors it after the preceding regular product', () => {
    const rows = [
        { isUrgent: false, productionType: 'regular', productUid: 'regular-1', roll: 4 },
        { isUrgent: true, productionType: 'regular', productUid: 'urgent-1', roll: 1 },
        { isUrgent: false, productionType: 'regular', productUid: 'regular-2', roll: 2 },
        { isUrgent: true, productionType: 'regular', productUid: 'urgent-2', roll: 1 },
        { isUrgent: false, productionType: 'trial', productUid: 'trial-1', roll: 1 },
    ];

    assert.deepEqual(getSchProdUrgentAnchorForPosition(rows, 1), {
        product_uid: 'regular-1',
        slot_no: 4,
    });
    assert.deepEqual(getSchProdUrgentAnchorForPosition(rows, 3), {
        product_uid: 'regular-2',
        slot_no: 2,
    });
    assert.deepEqual(getSchProdUrgentAnchorForPosition(rows, 0), {
        product_uid: '',
        slot_no: 0,
    });
});

test('calculated process field retains total process duration across schedule segments', () => {
    assert.deepEqual(getSchProdCalculatedFields({
        process_minutes: 30,
        segments: [
            { preparation_minutes: 5, process_minutes: 10 },
            { preparation_minutes: 0, process_minutes: 20 },
        ],
    }), {
        preparation: 5,
        process: 30,
    });
});

test('production type controls use a separate accessible column and split rows stand alone', () => {
    const form = readFileSync('resources/views/sch-prod/form.blade.php', 'utf8');

    assert.match(form, /<th class="w-\[136px\] min-w-\[136px\][^"]*">\s*Prod Tipe<\/th>/);
    assert.match(form, /sticky left-0 z-30 w-\[152px\] min-w-\[152px\]/);
    assert.match(form, /data-production-type="regular" role="radio" aria-checked="true"[\s\S]*?>\s*Reguler\s*<\/button>/);
    assert.match(form, /data-production-type="trial" role="radio" aria-checked="false"[\s\S]*?>\s*Trial\s*<\/button>/);
    assert.match(form, /role="radiogroup" aria-label="Tipe produksi"/);
    assert.match(form, /event\.key === 'ArrowRight'[\s\S]*?changeProductionType/);
    assert.match(form, /aria-disabled="false" title="Pindahkan item ke atas"/);
    assert.match(form, /class="add-sch-prod-row-below[^"]*"[\s\S]*?aria-label="Tambah baris di bawah"/);
    assert.match(form, /id="sch-prod-readonly-row-template"/);
    assert.match(form, /<td colspan="19"/);
    assert.match(form, /function createStandaloneSegmentRow/);
    assert.match(form, /row\.dataset\.standaloneSplit = 'true'/);
    assert.match(form, /continuation_index: 0/);
    assert.match(form, /Dampak perubahan prioritas stok WIP/);
    assert.doesNotMatch(form, /data-production-type-badge/);
    assert.match(form, /remove-sch-prod-row[^"]*h-9 w-9/);
    assert.match(form, /sch-prod-move-announcement/);
});

test('production item master picker uses shared server-side column filters', () => {
    const form = readFileSync('resources/views/sch-prod/form.blade.php', 'utf8');
    const dataTables = readFileSync('resources/js/data-tables.js', 'utf8');
    const filters = readFileSync('resources/js/datatable-column-filter.js', 'utf8');

    assert.match(form, /id="item-master-picker-table"[^>]*data-datatable-ajax=/);
    assert.match(form, /data-datatable-filter-options="{{ route\('sch-prod\.item-masters\.filter-options'\) }}"/);
    assert.doesNotMatch(form, /data-datatable-single-select/);
    assert.match(form, /data-datatable-column="customer" data-filterable/);
    assert.match(form, /data-datatable-column="wip_code" data-filterable/);
    assert.match(dataTables, /configureColumnFilters\(table, options\)/);
    assert.match(dataTables, /initializeColumnFilters\(table, itemMasterPickerInstance\)/);
    assert.match(filters, /request\.filters = Object\.fromEntries\(state\.filters\)/);
    assert.match(filters, /input\.type = singleSelect \? 'radio' : 'checkbox'/);
    assert.match(filters, /state\.draftValues = \[input\.value\]/);
    assert.match(filters, /selectAllButton\.hidden = singleSelect/);
    assert.match(filters, /makeButton\('Pilih semua', 'datatable-filter-select-all'\)/);
    assert.match(filters, /state\.table\.closest\('\[role="dialog"\]'\) \|\| document\.body/);
    assert.match(filters, /clone\.querySelectorAll\('\.datatable-column-filter-button, \.dt-column-order'\)/);
});

test('Finish Good table enables single-select filters on data columns only', () => {
    const view = readFileSync('resources/views/warehouse-finish-good/index.blade.php', 'utf8');
    const table = view.match(/<table id="warehouse-finish-good-table"[\s\S]*?<\/table>/)?.[0];
    assert.ok(table);
    assert.match(table, /data-datatable-filterable/);

    const headers = [...table.matchAll(/<th\b([^>]*)>/g)].map(([, attributes]) => attributes);
    assert.equal(headers.length, 15);
    assert.equal(headers.filter((attributes) => attributes.includes('data-filter-single-select')).length, 14);
    assert.doesNotMatch(headers[headers.length - 1], /data-filterable/);
});

test('schedule recalculation preserves moved product order around pauses', () => {
    const first = { start: '07:30', id: 'first' };
    const movedTrial = { start: '07:20', id: 'trial' };
    const last = { start: '08:00', id: 'last' };
    const pause = { start: '07:45', end: '07:58', id: 'pause' };

    assert.deepEqual(
        orderSchProdEvents([first, movedTrial, last], [pause]).map(({ id }) => id),
        ['first', 'trial', 'pause', 'last'],
    );
});

test('regular rows without a source UID ignore stale saved start time', () => {
    const configuration = {
        start_time: '07:30',
        pauses: [
            { start: '07:00', end: '07:15', label: 'Asakai', always: true },
            { start: '07:15', end: '07:30', label: 'JSU', always: true },
        ],
    };
    const [result] = calculateSchProdSchedule([{
        production_type: 'regular',
        no_setting: 'SET-1',
        meter: '100',
        speed: '100',
        qty_roll: '1',
        process_minutes: '',
        preparation_menit: '0',
        continuation_index: 1,
        source_product_uid: '',
        start_time: '07:00',
    }], configuration).products;

    assert.equal(result.start_time, '07:30');
});

test('initial saved schedule places preceding pauses before the first saved item', () => {
    const configuration = {
        start_time: '07:30',
        pauses: [
            { start: '07:00', end: '07:15', label: 'Asakai', always: true },
            { start: '07:15', end: '07:30', label: 'JSU', always: true },
            { start: '10:30', end: '10:40', label: 'Break' },
            { start: '10:40', end: '10:45', label: 'JSU', show_with_previous: true },
        ],
    };

    assert.deepEqual(
        getInitialSchProdPauses(configuration, '07:30').map((pause) => pause.label),
        ['Asakai', 'JSU'],
    );
    assert.deepEqual(
        getInitialSchProdPauses(configuration, '10:45').map((pause) => pause.label),
        ['Asakai', 'JSU', 'Break', 'JSU'],
    );
});

test('blank schedule rows resolve start anchors from the previous finish', () => {
    const form = readFileSync('resources/views/sch-prod/form.blade.php', 'utf8');

    assert.equal(resolveSchProdStartAnchor('07:31', '07:30'), '07:31');
    assert.equal(resolveSchProdStartAnchor('', '07:30'), '07:30');
    assert.equal(resolveSchProdStartAnchor('10:30', '07:30', [
        { start: '10:30', end: '10:40' },
        { start: '10:40', end: '10:45' },
    ]), '10:45');
    assert.match(
        form,
        /if \(!result\) \{\s*startInput\.value = window\.resolveSchProdStartAnchor\([\s\S]*?anchorStart/,
    );
    assert.match(
        form,
        /result\?\.start_time\s*\|\|\s*row\.dataset\.pendingStartAnchor\s*\|\|\s*window\.resolveSchProdStartAnchor/,
    );
    assert.match(
        form,
        /resultsByRow\.get\(row\)\?\.time_status === 'incomplete'/,
    );
    assert.match(
        form,
        /const resultsByRow = new Map[\s\S]*?const pendingRow = productRows\.find/,
    );
    assert.match(
        form,
        /const pendingAnchor = pendingRow[\s\S]*?window\.resolveSchProdStartAnchor\([\s\S]*?schedule\.finish_time/,
    );
    assert.match(
        form,
        /activeScheduleConfiguration\.overtime_end/,
    );
    assert.match(
        form,
        /pendingRow\.dataset\.pendingStartAnchor = pendingAnchor/,
    );
});

test('continuation rows with a source UID preserve their saved start time', () => {
    const configuration = {
        start_time: '07:30',
        pauses: [],
    };
    const [result] = calculateSchProdSchedule([{
        production_type: 'regular',
        meter: '100',
        speed: '100',
        no_setting: 'SET-1',
        qty_roll: '1',
        process_minutes: '15',
        preparation_menit: '0',
        continuation_index: 1,
        source_product_uid: 'source-1',
        start_time: '07:00',
        finish_time: '07:15',
    }], configuration).products;

    assert.equal(result.start_time, '07:00');
});

test('Trial row can move down across generated pause rows', () => {
    const first = { id: 'first', parentNode: null };
    const pause = { id: 'pause', parentNode: null };
    const trial = { id: 'trial', parentNode: null };
    const last = { id: 'last', parentNode: null };
    const parent = {
        children: [first, pause, trial, last],
        insertBefore(node, reference) {
            const currentIndex = this.children.indexOf(node);
            if (currentIndex !== -1) this.children.splice(currentIndex, 1);
            const referenceIndex = this.children.indexOf(reference);
            this.children.splice(referenceIndex, 0, node);
            node.parentNode = this;
        },
    };
    parent.children.forEach((node) => { node.parentNode = parent; });

    assert.equal(moveSchProdRow([first, trial, last], trial, 'down'), true);
    assert.deepEqual(parent.children.map(({ id }) => id), ['first', 'pause', 'last', 'trial']);
    assert.equal(moveSchProdRow([first, last, trial], trial, 'up'), true);
    assert.deepEqual(parent.children.map(({ id }) => id), ['first', 'pause', 'trial', 'last']);
});

test('moving a Trial clears its manual start while preserving preparation and process', () => {
    const fields = {
        '[data-field="start_time"]': { value: '07:58' },
        '[data-field="finish_time"]': { value: '08:13' },
        '[data-field="duration_minutes"]': { value: '' },
        '[data-field="preparation_menit"]': { value: '5' },
        '[data-field="process_minutes"]': { value: '10' },
    };
    const row = {
        dataset: {
            productionType: 'trial',
            trialStartManual: 'true',
        },
        querySelector: (selector) => fields[selector],
    };

    assert.equal(reanchorSchProdTrial(row), true);
    assert.equal(fields['[data-field="start_time"]'].value, '');
    assert.equal(fields['[data-field="finish_time"]'].value, '');
    assert.equal(fields['[data-field="preparation_menit"]'].value, '5');
    assert.equal(fields['[data-field="process_minutes"]'].value, '10');
    assert.equal(row.dataset.trialStartManual, 'false');
});

test('Regular time does not rewind after an overlapping manual Trial', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    configuration.pauses = [];

    const schedule = calculateSchProdSchedule([
        { production_type: 'regular', meter: 30, speed: 1, preparation_menit: 0 },
        { production_type: 'trial', start_time: '07:40', process_minutes: 10, preparation_menit: 0 },
        { production_type: 'regular', meter: 1, speed: 1, preparation_menit: 0 },
    ], configuration);

    assert.equal(schedule.products[0].finish_time, '08:00');
    assert.equal(schedule.products[1].time_status, 'overlap');
    assert.equal(schedule.products[2].start_time, '08:00');
});

test('schedule form exposes each calculator used during recalculation', () => {
    const formModule = readFileSync('resources/js/sch-prod-form.js', 'utf8');
    const formView = readFileSync('resources/views/sch-prod/form.blade.php', 'utf8');

    assert.match(formModule, /window\.getVisibleSchProdPauses = getVisibleSchProdPauses;/);
    assert.match(formModule, /window\.getSchProdCalculatedFields = getSchProdCalculatedFields;/);
    assert.match(formModule, /window\.moveSchProdRow = moveSchProdRow;/);
    assert.match(formModule, /window\.orderSchProdEvents = orderSchProdEvents;/);
    assert.match(formModule, /window\.reanchorSchProdTrial = reanchorSchProdTrial;/);
    assert.match(formView, /process\.readOnly = !isManualTime;/);
    assert.match(formView, /const calculatedFields = window\.getSchProdCalculatedFields\(result\);/);
    assert.match(formView, /if \(!isSplit && row\.dataset\.manualTime !== 'true' && calculatedFields\)/);
    assert.match(
        formView,
        /event\.target\.matches\('\[data-field="no_setting"\]'\)[\s\S]*?configureProductionType\(row, row\.dataset\.productionType\)/,
        'Clearing No. Sett should immediately make the process duration editable',
    );
});

test('schedule preview matches the shared PHP fixture', () => {
    const fixture = JSON.parse(readFileSync('tests/fixtures/sch-prod-schedule.json', 'utf8'));
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));

    assert.deepEqual(calculateSchProdSchedule(fixture.items, configuration), fixture.expected);
});

test('Trial uses preparation and process totals and anchors the next Regular row', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    configuration.pauses = [];

    const schedule = calculateSchProdSchedule([
        { production_type: 'regular', meter: 10, speed: 10, preparation_menit: 0 },
        { production_type: 'trial', start_time: '08:36', preparation_menit: 6, process_minutes: 15 },
        { production_type: 'regular', meter: 10, speed: 10, preparation_menit: 0 },
    ], configuration);

    assert.equal(schedule.products[1].start_time, '08:36');
    assert.equal(schedule.products[1].finish_time, '08:57');
    assert.equal(schedule.products[1].duration_minutes, 21);
    assert.equal(schedule.products[1].preparation_minutes, 6);
    assert.equal(schedule.products[1].process_minutes, 15);
    assert.equal(schedule.products[2].start_time, '08:57');
});

test('Trial without a manual start follows the prior row and manual totals determine finish', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    configuration.pauses = [];

    const schedule = calculateSchProdSchedule([
        { production_type: 'regular', meter: 10, speed: 10, preparation_menit: 0 },
        { production_type: 'trial', preparation_menit: 0, process_minutes: 21 },
    ], configuration);

    assert.equal(schedule.products[1].start_time, '07:31');
    assert.equal(schedule.products[1].finish_time, '07:52');
});

test('Trial is not shortened by a pause and the next Regular row skips the pause', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));

    const schedule = calculateSchProdSchedule([
        { production_type: 'trial', start_time: '10:08', preparation_menit: 1, process_minutes: 3 },
        { production_type: 'regular', meter: 1, speed: 1, preparation_menit: 0 },
    ], configuration);

    assert.equal(schedule.products[0].finish_time, '10:12');
    assert.equal(schedule.products[0].duration_minutes, 4);
    assert.equal(schedule.products[1].start_time, '10:12');
});

test('Regular without a setting number uses manual preparation and process totals', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    configuration.pauses = [];

    const [product] = calculateSchProdSchedule([{
        production_type: 'regular',
        no_setting: '',
        preparation_menit: 7,
        process_minutes: 18,
    }], configuration).products;

    assert.equal(product.preparation_minutes, 7);
    assert.equal(product.process_minutes, 18);
    assert.equal(product.duration_minutes, 25);
    assert.equal(product.finish_time, '07:55');
});

test('Regular with incomplete quantity and speed uses manual preparation and process totals', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    configuration.pauses = [];

    const [product] = calculateSchProdSchedule([{
        production_type: 'regular',
        no_setting: 'SET-001',
        qty_roll: '',
        meter: '',
        speed: '',
        preparation_menit: 7,
        process_minutes: 18,
    }], configuration).products;

    assert.equal(product.preparation_minutes, 7);
    assert.equal(product.process_minutes, 18);
    assert.equal(product.duration_minutes, 25);
    assert.equal(product.finish_time, '07:55');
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
        ['Asakai', 'JSU'],
    );

    const shortenedSchedule = calculateSchProdSchedule([
        { roll: 60, speed: 60, meter: 60, qty_roll: 1 },
    ], configuration);
    assert.deepEqual(
        getVisibleSchProdPauses(shortenedSchedule, configuration).map(({ label }) => label),
        ['Asakai', 'JSU'],
    );

    const schedulePastBreak = calculateSchProdSchedule([
        { roll: 195, speed: 1, meter: 195, qty_roll: 1 },
    ], configuration);
    assert.deepEqual(
        getVisibleSchProdPauses(schedulePastBreak, configuration).map(({ label }) => label),
        ['Asakai', 'JSU', 'Break', 'JSU'],
    );

    assert.equal(schedulePastBreak.products[0].finish_time, '11:00');

    const scheduleAtBreak = calculateSchProdSchedule([
        { roll: 180, speed: 1, meter: 180, qty_roll: 1 },
    ], configuration);
    assert.equal(scheduleAtBreak.products[0].finish_time, '10:30');
    assert.deepEqual(
        getVisibleSchProdPauses(scheduleAtBreak, configuration).map(({ label }) => label),
        ['Asakai', 'JSU', 'Break', 'JSU'],
    );

    const scheduleBeforeIshoma = calculateSchProdSchedule([
        { roll: 254, speed: 1, meter: 254, qty_roll: 1 },
    ], configuration);
    assert.equal(scheduleBeforeIshoma.products[0].finish_time, '11:59');
    assert.deepEqual(
        getVisibleSchProdPauses(scheduleBeforeIshoma, configuration).map(({ label }) => label),
        ['Asakai', 'JSU', 'Break', 'JSU', 'Ishoma', 'JSU'],
    );
});

test('Friday schedule uses the longer Ishoma and adjusted JSU time', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const fridayConfiguration = getSchProdConfigurationForDate(configuration, '2026-11-13');
    const thursdayConfiguration = getSchProdConfigurationForDate(configuration, '2026-11-12');
    const fridayIshoma = fridayConfiguration.pauses.find(({ label }) => label === 'Ishoma');
    const fridayJsu = fridayConfiguration.pauses.find(
        ({ label, start }) => label === 'JSU' && start === '13:30',
    );
    const thursdayIshoma = thursdayConfiguration.pauses.find(({ label }) => label === 'Ishoma');

    assert.deepEqual([fridayIshoma.start, fridayIshoma.end], ['12:00', '13:30']);
    assert.deepEqual([fridayJsu.start, fridayJsu.end], ['13:30', '13:45']);
    assert.deepEqual([thursdayIshoma.start, thursdayIshoma.end], ['12:00', '13:00']);
    assert.equal(calculateSchProdSchedule([
        { roll: 260, speed: 1, meter: 260, qty_roll: 1 },
    ], fridayConfiguration).products[0].finish_time, '13:50');
});

test('Shift 1 configuration caps production at 20:00 and marks overtime', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const shift1 = getSchProdConfigurationForDate(configuration, '2026-12-10', 'Shift 1');
    const schedule = calculateSchProdSchedule([
        { roll: 1000, speed: 1, meter: 1000, qty_roll: 1000 },
    ], shift1);

    assert.equal(shift1.regular_end, '16:00');
    assert.equal(shift1.overtime_end, '20:00');
    assert.equal(schedule.finish_time, null);
    assert.equal(schedule.overtime, true);
});

test('Shift 2 configuration uses overtime window from 19:00 to 07:00', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const shift2 = getSchProdConfigurationForDate(configuration, '2026-12-10', 'Shift 2');
    const normalSchedule = calculateSchProdSchedule([
        { roll: 300, speed: 1, meter: 300, qty_roll: 300 },
    ], shift2);
    const overtimeSchedule = calculateSchProdSchedule([
        { roll: 450, speed: 1, meter: 450, qty_roll: 450 },
    ], shift2);
    const maxSchedule = calculateSchProdSchedule([
        { roll: 600, speed: 1, meter: 600, qty_roll: 600 },
    ], shift2);

    assert.equal(shift2.regular_end, '05:00');
    assert.equal(shift2.overtime_start, '19:00');
    assert.equal(shift2.overtime_end, '07:00');
    assert.equal(normalSchedule.products[0].start_time, '20:15');
    assert.equal(normalSchedule.finish_time, '03:35');
    assert.equal(normalSchedule.overtime, false);
    assert.equal(overtimeSchedule.products[0].start_time, '19:00');
    assert.equal(overtimeSchedule.finish_time, '05:05');
    assert.equal(overtimeSchedule.overtime, true);
    assert.equal(maxSchedule.finish_time, null);
    assert.equal(maxSchedule.overtime, true);
    assert.equal(getSchProdTimeMinute('00:30', shift2.pauses), 1470);
    assert.equal(getSchProdTimeMinute('20:00', shift2.pauses), 1200);
});

test('Shift 2 manual overtime window overrides the configured defaults', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const shift2 = getSchProdConfigurationForDate(
        configuration,
        '2026-12-10',
        'Shift 2',
        '20:00',
        '06:00',
    );

    assert.equal(shift2.overtime_start, '20:00');
    assert.equal(shift2.overtime_end, '06:00');
    assert.equal(getSchProdTimeMinute('19:00', shift2.pauses), 1140);
    assert.equal(getSchProdTimeMinute('06:00', shift2.pauses, shift2.overtime_end), 1800);
});

test('Shift 1 ignores Shift 2 overtime window overrides', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const shift1 = getSchProdConfigurationForDate(
        configuration,
        '2026-12-10',
        'Shift 1',
        '20:00',
        '06:00',
    );

    assert.equal(shift1.overtime_start, undefined);
    assert.equal(shift1.overtime_end, '20:00');
});

test('one-shift mode uses Shift 1 configuration with midnight overtime limit', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    configuration.mode = 'one-shift';
    const oneShift = getSchProdConfigurationForDate(
        configuration,
        '2026-12-10',
        'Shift 1',
    );
    const schedule = calculateSchProdSchedule([
        {
            roll: 500,
            speed: 1,
            meter: 500,
            qty_roll: 500,
            continuation_index: 1,
            source_product_uid: '00000000-0000-0000-0000-000000000001',
            start_time: '16:25',
            finish_time: '17:50',
        },
    ], oneShift);

    assert.equal(oneShift.mode, 'one-shift');
    assert.equal(oneShift.overtime_end, '24:00');
    assert.equal(schedule.products[0].start_time, '07:30');
    assert.equal(schedule.products[0].finish_time, '17:50');
    assert.equal(schedule.finish_time, '17:50');
    assert.equal(schedule.overtime, true);
});

test('one-shift overtime always starts at the regular shift end', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const oneShift = getSchProdConfigurationForDate(
        configuration,
        '2026-12-10',
        'Shift 1',
        '19:00',
        '20:00',
        'one-shift',
    );
    const twoShiftShiftOne = getSchProdConfigurationForDate(
        configuration,
        '2026-12-10',
        'Shift 1',
        null,
        null,
        'two-shift',
    );

    assert.equal(oneShift.overtime_start, '16:00');
    assert.equal(oneShift.overtime_end, '24:00');
    assert.deepEqual(oneShift.pauses, twoShiftShiftOne.pauses);
});

test('Shift 2 overtime rows stay before the 20:00 pause', () => {
    const productBeforePause = { start: '19:00', startMinute: 1140, id: 'before' };
    const pause = {
        start: '20:00',
        end: '20:15',
        startMinute: 1200,
        endMinute: 1215,
        id: 'pause',
    };
    const productAfterPause = { start: '20:15', startMinute: 1215, id: 'after' };

    assert.deepEqual(
        orderSchProdEvents([productBeforePause, productAfterPause], [pause]).map(({ id }) => id),
        ['before', 'pause', 'after'],
    );
});

test('Shift 1 pauses after regular end only show when production crosses them', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const shift1 = getSchProdConfigurationForDate(configuration, '2026-12-10', 'Shift 1');
    const scheduleAtEnd = calculateSchProdSchedule([
        { roll: 415, speed: 1, meter: 415, qty_roll: 415 },
    ], shift1);

    assert.equal(scheduleAtEnd.finish_time, '16:00');
    assert.equal(
        getVisibleSchProdPauses(scheduleAtEnd, shift1)
            .some(({ start }) => start === '16:00'),
        false,
    );
    assert.equal(
        getVisibleSchProdPauses(scheduleAtEnd, shift1)
            .some(({ start }) => start === '16:10'),
        false,
    );
    assert.equal(
        getVisibleSchProdPauses(scheduleAtEnd, shift1, 985)
            .some(({ start }) => start === '16:00'),
        true,
    );
    assert.equal(
        getVisibleSchProdPauses(scheduleAtEnd, shift1, 985)
            .some(({ start }) => start === '16:10'),
        true,
    );
    assert.equal(
        getVisibleSchProdPauses(scheduleAtEnd, shift1, 985)
            .some(({ start }) => start === '18:00'),
        false,
    );
    assert.equal(
        resolveSchProdStartAnchor('16:00', '07:30', getVisibleSchProdPauses(
            scheduleAtEnd,
            shift1,
            985,
        )),
        '16:25',
    );
});

test('pending anchors apply to Break, Ishoma, and JSU pauses', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const scheduleAtBreak = calculateSchProdSchedule([
        { roll: 180, speed: 1, meter: 180, qty_roll: 1 },
    ], configuration);

    assert.equal(
        getVisibleSchProdPauses(scheduleAtBreak, configuration, 645)
            .some(({ start }) => start === '10:30'),
        true,
    );
    assert.equal(
        getVisibleSchProdPauses(scheduleAtBreak, configuration, 645)
            .some(({ start }) => start === '10:40'),
        true,
    );
    assert.equal(
        getVisibleSchProdPauses(scheduleAtBreak, configuration, 800)
            .some(({ start }) => start === '12:00'),
        true,
    );
    assert.equal(
        getVisibleSchProdPauses(scheduleAtBreak, configuration, 800)
            .some(({ start }) => start === '13:00'),
        true,
    );
    assert.equal(
        getVisibleSchProdPauses(scheduleAtBreak, configuration, 800)
            .some(({ start }) => start === '16:00'),
        false,
    );
});

test('Shift 2 pending anchors handle the full overnight range', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const shift2 = getSchProdConfigurationForDate(
        configuration,
        '2026-12-10',
        'Shift 2',
        '20:00',
        '06:00',
    );
    const pendingAnchor = resolveSchProdStartAnchor(
        '05:15',
        shift2.start_time,
        shift2.pauses,
        shift2.overtime_end,
    );

    assert.equal(pendingAnchor, '05:15');
    assert.equal(
        getSchProdTimeMinute('06:00', shift2.pauses, shift2.overtime_end),
        1800,
    );
    assert.equal(
        getVisibleSchProdPauses(
            { finish_minute: 1755, products: [] },
            shift2,
            getSchProdTimeMinute(pendingAnchor, shift2.pauses, shift2.overtime_end),
        ).some(({ start }) => start === '03:10'),
        true,
    );
    assert.equal(
        getVisibleSchProdPauses(
            { finish_minute: 1800, products: [] },
            shift2,
            getSchProdTimeMinute('06:00', shift2.pauses, shift2.overtime_end),
        ).some(({ start }) => start === '03:10'),
        true,
    );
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
        [['08:55', '10:30'], ['10:45', '10:53']],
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
    assert.deepEqual(rounded.segments.map(({ roll, meter }) => [roll, meter]), [[7, 70]]);
    assert.ok(rounded.segments.every((segment) => segment.roll > 0 && segment.meter > 0));

    const quantityBasedAllocation = calculateSchProdSchedule([
        { roll: 20, speed: 780 / 197, meter: 780, qty_roll: 39 },
    ], configuration).products[0];
    assert.deepEqual(
        quantityBasedAllocation.segments.map(({ roll, meter }) => [roll, meter]),
        [[18, 713], [2, 67]],
    );
});

test('only segments separated by a pause gap become standalone rows', () => {
    assert.equal(hasSchProdPauseGap([
        { start_time: '13:30', finish_time: '13:34', meter: 4, roll: 1, process_minutes: 4 },
        { start_time: '13:34', finish_time: '13:35', meter: 1, roll: 1, process_minutes: 1 },
        { start_time: '13:35', finish_time: '13:36', meter: 1, roll: 1, process_minutes: 1 },
    ]), false);
    assert.equal(hasSchProdPauseGap([
        { start_time: '10:25', finish_time: '10:40', meter: 10, roll: 1, process_minutes: 15 },
        { start_time: '10:55', finish_time: '11:00', meter: 5, roll: 1, process_minutes: 5 },
    ]), true);

    const preparationOnly = getSchProdStandaloneSegments([
        {
            start_time: '10:25',
            finish_time: '10:40',
            meter: 0,
            roll: 0,
            preparation_minutes: 15,
            process_minutes: 0,
        },
        {
            start_time: '10:40',
            finish_time: '10:42',
            meter: 0,
            roll: 1,
            preparation_minutes: 0,
            process_minutes: 2,
        },
        {
            start_time: '10:55',
            finish_time: '11:00',
            meter: 5,
            roll: 1,
            preparation_minutes: 0,
            process_minutes: 5,
        },
    ]);
    assert.equal(preparationOnly.length, 1);
    assert.equal(preparationOnly[0].preparation_minutes, 15);
    assert.equal(preparationOnly[0].start_time, '10:25');
    assert.equal(preparationOnly[0].process_minutes, 7);
});

test('schedule uses short gaps when the next product fits before a pause', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));

    [[1, 1], [2, 2], [3, 3]].forEach(([minutesBeforePause, nextDuration]) => {
        const schedule = calculateSchProdSchedule([
            { roll: 180 - minutesBeforePause, speed: 1, meter: 180 - minutesBeforePause, qty_roll: 1 },
            { roll: nextDuration, speed: 1, meter: nextDuration, qty_roll: 1 },
        ], configuration);

        const expectedStart = `10:${String(30 - minutesBeforePause).padStart(2, '0')}`;
        assert.equal(schedule.products[0].finish_time, expectedStart);
        assert.equal(schedule.products[1].start_time, expectedStart);
        assert.equal(schedule.products[1].finish_time, '10:30');
        assert.deepEqual(
            schedule.products[1].segments.map(({ start_time, finish_time }) => [start_time, finish_time]),
            [[expectedStart, '10:30']],
        );
    });

    const insufficientGap = calculateSchProdSchedule([
        { roll: 179, speed: 1, meter: 179, qty_roll: 1 },
        { roll: 2, speed: 1, meter: 2, qty_roll: 1 },
    ], configuration);
    assert.equal(insufficientGap.products[1].start_time, '10:45');
    assert.equal(insufficientGap.products[1].finish_time, '10:47');
});

test('Regular with a setting accepts manual preparation with calculated processing', () => {
    const configuration = JSON.parse(execFileSync('php', [
        '-r',
        "echo json_encode(require 'config/sch_prod.php');",
    ], { encoding: 'utf8' }));
    const [product] = calculateSchProdSchedule([
        {
            production_type: 'regular',
            no_setting: 'SET-001',
            roll: 20,
            speed: 35,
            meter: 500,
            preparation_menit: 12,
        },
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
            ['10:45', '10:50', 5, 0, 5],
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
            ['process', '07:30', '10:30', 0, 0],
            ['process', '10:45', '11:15', 30, 30],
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

test('form item payload preserves row order and nested preparation values', () => {
    const items = serializeSchProdItems([
        ['items[2][id_barang]', '102'],
        ['items[2][preparation_segments][0]', '5'],
        ['items[0][id_barang]', '101'],
        ['items[0][process_minutes]', '12'],
    ]);

    assert.deepEqual(items, [
        { id_barang: '102', preparation_segments: { 0: '5' } },
        { id_barang: '101', process_minutes: '12' },
    ]);
});
