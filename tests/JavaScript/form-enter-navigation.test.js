import assert from 'node:assert/strict';
import test from 'node:test';
import { handleEnterToNextInput } from '../../resources/js/form-enter-navigation.js';

function createField({ tagName = 'INPUT', type = 'text', disabled = false, readOnly = false, visible = true } = {}) {
    return {
        tagName,
        type,
        disabled,
        readOnly,
        form: null,
        focused: false,
        matches: (selector) => selector === ':disabled' && disabled,
        getClientRects: () => visible ? [{}] : [],
        focus() {
            this.focused = true;
        },
    };
}

function createForm(fields, enabled = true) {
    return {
        hasAttribute: (name) => name === 'data-enter-to-next' && enabled,
        querySelectorAll: () => fields,
    };
}

function createEvent(target, overrides = {}) {
    return {
        key: 'Enter',
        target,
        defaultPrevented: false,
        preventDefault() {
            this.defaultPrevented = true;
        },
        ...overrides,
    };
}

test('Enter moves to the next visible, enabled field without submitting', () => {
    const first = createField();
    const hidden = createField({ visible: false });
    const next = createField({ tagName: 'SELECT' });
    const form = createForm([first, hidden, next]);
    first.form = form;

    const event = createEvent(first);
    handleEnterToNextInput(event);

    assert.equal(event.defaultPrevented, true);
    assert.equal(hidden.focused, false);
    assert.equal(next.focused, true);
});

test('Enter is still prevented on the last field but does not wrap around', () => {
    const first = createField();
    const form = createForm([first]);
    first.form = form;

    const event = createEvent(first);
    handleEnterToNextInput(event);

    assert.equal(event.defaultPrevented, true);
    assert.equal(first.focused, false);
});

test('Enter on a readonly text input still advances without focusing readonly fields', () => {
    const readOnly = createField({ readOnly: true });
    const next = createField();
    const form = createForm([readOnly, next]);
    readOnly.form = form;

    const event = createEvent(readOnly);
    handleEnterToNextInput(event);

    assert.equal(event.defaultPrevented, true);
    assert.equal(next.focused, true);
});

test('Enter behavior is unchanged outside marked forms and on non-text inputs', () => {
    const input = createField();
    input.form = createForm([input], false);
    const unmarkedEvent = createEvent(input);
    handleEnterToNextInput(unmarkedEvent);
    assert.equal(unmarkedEvent.defaultPrevented, false);

    const checkbox = createField({ type: 'checkbox' });
    checkbox.form = createForm([checkbox]);
    const checkboxEvent = createEvent(checkbox);
    handleEnterToNextInput(checkboxEvent);
    assert.equal(checkboxEvent.defaultPrevented, false);
});

test('existing Enter handlers and IME composition are preserved', () => {
    const input = createField();
    input.form = createForm([input]);

    const handledEvent = createEvent(input, { defaultPrevented: true });
    handleEnterToNextInput(handledEvent);
    assert.equal(handledEvent.defaultPrevented, true);

    const composingEvent = createEvent(input, { isComposing: true });
    handleEnterToNextInput(composingEvent);
    assert.equal(composingEvent.defaultPrevented, false);
});
