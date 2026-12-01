import assert from 'node:assert/strict';
import test from 'node:test';
import { joinWipHistory } from '../../resources/js/join-wip-history.js';

globalThis.window = {
    crypto: {
        randomUUID: () => 'edit-request-id',
    },
};

test('history summaries and per-roll edit totals match the reference arithmetic', () => {
    const history = joinWipHistory();
    history.entries = [
        { id: 1, actual_meter: 1005, good_meter: 1000, dofu_meter: 5, defects: [], entry_rolls: [] },
        { id: 2, actual_meter: 60, good_meter: 54, dofu_meter: 0, defects: [{ name: 'Deform', meter: 6 }], entry_rolls: [] },
        { id: 3, actual_meter: 62, good_meter: 55, dofu_meter: 2, defects: [{ name: 'Curl', meter: 5 }], entry_rolls: [] },
    ];
    assert.deepEqual(history.totals(), { use: 1127, ok: 1109, ng: 11, dofu: 7 });

    history.defectTypes = [{ id: 4, name: 'deform' }];
    history.entries[0] = {
        ...history.entries[0],
        entry_rolls: [{ id: 10, roll_no: 1, ok_meter: 1000, dofu_meter: 5 }],
    };
    history.startEdit(history.entries[0]);
    const roll = history.draft.rolls[0];
    roll.ok = 995;
    roll.fields.deform = 8;
    roll.dofu = 6;

    assert.equal(history.draftUse(), 1009);
    assert.equal(history.useDifference(), 4);
    assert.deepEqual(history.defectPayload(roll), [{ defect_type_id: 4, defect_name_other: null, meter: 8 }]);
});

test('legacy defects without a roll remain visible and are assigned to the first edited roll', () => {
    const history = joinWipHistory();
    history.defectTypes = [{ id: 4, name: 'deform' }];
    const entry = {
        id: 8,
        actual_meter: 20,
        good_meter: 18,
        dofu_meter: 0,
        entry_rolls: [{ id: 18, roll_no: 1, ok_meter: 20, dofu_meter: 0 }],
        defects: [{ entry_roll_id: null, defect_type_id: 4, name: 'Deform', meter: 2 }],
    };

    history.startEdit(entry);

    assert.equal(history.draft.allocationWarning, true);
    assert.equal(history.draft.unassignedRollWarning, true);
    assert.equal(history.draft.rolls[0].fields.deform, 2);
    assert.equal(history.draftUse(), 20);
});
