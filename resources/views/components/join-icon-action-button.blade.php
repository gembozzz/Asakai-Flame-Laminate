<style>
    .join-icon-action-button {
        width: 28px;
        height: 28px;
        flex: 0 0 28px;
    }

    .join-icon-action-button svg {
        width: 16px;
        height: 16px;
    }
</style>
<script>
    window.joinIconActionButton = (icon, variant, title, attributes = {}) => {
        const variants = {
            primary: 'border-brand-200 bg-brand-50 text-brand-600 hover:bg-brand-50 dark:border-brand-500/30 dark:bg-brand-500/10 dark:text-brand-400 dark:hover:bg-brand-500/10',
            warning: 'border-warning-200 bg-warning-50 text-warning-700 hover:bg-warning-50 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-400 dark:hover:bg-warning-500/10',
            danger: 'border-error-200 bg-error-50 text-error-600 hover:bg-error-50 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400 dark:hover:bg-error-500/10',
            neutral: 'border-gray-300 bg-gray-50 text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800/50 dark:text-gray-300 dark:hover:bg-gray-800',
        };
        const icons = {
            pencil: '<path d="M4 16.5V20h3.5L19 8.5 15.5 5 4 16.5Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/><path d="m13.5 7 3.5 3.5M4 20h16" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
            'clipboard-check': '<path d="M8 5H6v16h12V5h-2M9 3h6v4H9V3Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/><path d="m9 14 2 2 4-4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
            warning: '<path d="m10.3 3.9-8.1 14a1.4 1.4 0 0 0 1.2 2.1h17.2a1.4 1.4 0 0 0 1.2-2.1l-8.1-14a1.9 1.9 0 0 0-3.4 0Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M12 9v4m0 3h.01" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>',
            history: '<path d="M3 12a9 9 0 1 0 2.6-6.4L3 8m0-5v5h5m4-1v5l3 2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
            wrench: '<path d="M14.7 6.3a5 5 0 0 0-6.6 6.6l-4.9 4.9a2 2 0 0 0 2.8 2.8l4.9-4.9a5 5 0 0 0 6.6-6.6L14 12l-2-2 2.7-3.7Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
            trash: '<path d="M4 7h16m-10 4v6m4-6v6M5.5 7l.8 13h11.4l.8-13M9 7V4h6v3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
            cube: '<path d="m12 3 9 5-9 5-9-5 9-5ZM3 12l9 5 9-5M3 16l9 5 9-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
            move: '<path d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h18m-4.5-13L21 8m0 0-4.5 4.5M21 8H3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
        };
        if (!Object.prototype.hasOwnProperty.call(variants, variant) || !Object.prototype.hasOwnProperty.call(icons, icon)) {
            throw new Error(`Aksi ikon Join tidak dikenal: ${icon}/${variant}.`);
        }

        const escapeAttribute = (value) => String(value).replace(/[&<>"']/g, (character) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        })[character]);
        const extraClass = attributes.class || '';
        const extraAttributes = Object.entries(attributes)
            .filter(([name]) => name !== 'class')
            .map(([name, value]) => ` ${name}="${escapeAttribute(value)}"`)
            .join('');
        const escapedTitle = escapeAttribute(title);

        return `<button type="button" aria-label="${escapedTitle}" title="${escapedTitle}" class="join-icon-action-button inline-flex shrink-0 items-center justify-center rounded-lg border transition focus:outline-none focus:ring-2 focus:ring-brand-500/30 disabled:cursor-not-allowed disabled:opacity-50 ${variants[variant]} ${escapeAttribute(extraClass)}"${extraAttributes}><svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">${icons[icon]}</svg></button>`;
    };
</script>
