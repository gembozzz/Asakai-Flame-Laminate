const activeClasses = ['bg-brand-50', 'text-brand-600', 'dark:bg-brand-500/15', 'dark:text-brand-400'];
const inactiveClasses = ['text-gray-500', 'dark:text-gray-400'];

export function initializeStockFilterSegments(root) {
    root.querySelectorAll('[data-filter-segment]').forEach((group) => {
        const valueInput = group.querySelector('[data-segment-value]');
        const options = [...group.querySelectorAll('[data-segment-option][role="radio"]')];
        if (!valueInput || options.length === 0) return;

        const select = (option, focus = false) => {
            valueInput.value = option.dataset.segmentOption;
            options.forEach((candidate) => {
                const active = candidate === option;
                candidate.setAttribute('aria-checked', String(active));
                candidate.tabIndex = active ? 0 : -1;
                activeClasses.forEach((className) => candidate.classList.toggle(className, active));
                inactiveClasses.forEach((className) => candidate.classList.toggle(className, !active));
            });
            valueInput.dispatchEvent(new Event('change', { bubbles: true }));
            if (focus) option.focus();
        };

        group.addEventListener('click', (event) => {
            const option = event.target.closest('[data-segment-option][role="radio"]');
            if (option && group.contains(option)) select(option);
        });

        group.addEventListener('keydown', (event) => {
            const current = event.target.closest('[data-segment-option][role="radio"]');
            if (!current || !group.contains(current)) return;

            const currentIndex = options.indexOf(current);
            if (['ArrowLeft', 'ArrowUp', 'ArrowRight', 'ArrowDown'].includes(event.key)) {
                event.preventDefault();
                const direction = ['ArrowLeft', 'ArrowUp'].includes(event.key) ? -1 : 1;
                const nextIndex = (currentIndex + direction + options.length) % options.length;
                select(options[nextIndex], true);
            } else if (event.key === 'Enter' || event.key === ' ' || event.key === 'Spacebar') {
                event.preventDefault();
                select(current);
            }
        });
    });
}

export function setFilterSegmentValue(inputId, value) {
    const input = document.getElementById(inputId);
    const group = input?.closest('[data-filter-segment]');
    const option = [...(group?.querySelectorAll('[data-segment-option][role="radio"]') ?? [])]
        .find((candidate) => candidate.dataset.segmentOption === value);
    if (!option) return;

    option.click();
}
