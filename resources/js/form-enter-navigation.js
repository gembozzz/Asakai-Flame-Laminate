const nonTextInputTypes = new Set([
    'button',
    'checkbox',
    'color',
    'file',
    'hidden',
    'image',
    'radio',
    'range',
    'reset',
    'submit',
]);

function isNavigableField(field) {
    if (field.disabled || field.readOnly || field.matches(':disabled') || field.getClientRects().length === 0) {
        return false;
    }

    if (field.tagName === 'INPUT') {
        return !nonTextInputTypes.has((field.type || 'text').toLowerCase());
    }

    return field.tagName === 'SELECT' || field.tagName === 'TEXTAREA';
}

function isTextInput(field) {
    return field.tagName === 'INPUT' &&
        !nonTextInputTypes.has((field.type || 'text').toLowerCase());
}

export function handleEnterToNextInput(event) {
    if (
        event.key !== 'Enter' ||
        event.defaultPrevented ||
        event.isComposing ||
        event.shiftKey ||
        event.altKey ||
        event.ctrlKey ||
        event.metaKey
    ) {
        return;
    }

    const input = event.target;
    if (
        !input ||
        !isTextInput(input) ||
        input.disabled ||
        input.matches(':disabled') ||
        input.getClientRects().length === 0
    ) {
        return;
    }

    const form = input.form;
    if (!form?.hasAttribute('data-enter-to-next')) {
        return;
    }

    event.preventDefault();

    const fields = Array.from(form.querySelectorAll('input, select, textarea'));
    const nextField = fields
        .slice(fields.indexOf(input) + 1)
        .find(isNavigableField);

    nextField?.focus();
}

if (typeof document !== 'undefined') {
    document.addEventListener('keydown', handleEnterToNextInput);
}
