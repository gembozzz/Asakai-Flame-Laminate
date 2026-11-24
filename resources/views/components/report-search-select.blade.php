@props([
    'id',
    'field',
    'label',
    'allLabel',
    'singleSelect' => false,
    'optionsUrl',
])

<div class="relative min-w-0" data-report-search-select data-field="{{ $field }}"
    data-filter-title="{{ $label }}" data-single-select="{{ $singleSelect ? 'true' : 'false' }}"
    data-options-url="{{ $optionsUrl }}">
    <label id="{{ $id }}-label" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
        {{ $label }}
    </label>
    <button id="{{ $id }}" type="button" aria-haspopup="dialog" aria-expanded="false"
        aria-controls="{{ $id }}-panel" aria-labelledby="{{ $id }}-label"
        class="flex h-11 w-full items-center justify-between gap-3 rounded-lg border border-gray-300 bg-white px-3 text-left text-sm text-gray-800 shadow-theme-xs outline-none transition hover:border-brand-500 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
        data-report-select-trigger>
        <span class="truncate text-gray-500 dark:text-gray-400" data-report-select-label>{{ $allLabel }}</span>
        <svg class="h-4 w-4 shrink-0 text-gray-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M5.22 7.47a.75.75 0 011.06 0L10 11.19l3.72-3.72a.75.75 0 111.06 1.06l-4.25 4.25a.75.75 0 01-1.06 0L5.22 8.53a.75.75 0 010-1.06z" clip-rule="evenodd"></path>
        </svg>
    </button>
    <span class="sr-only" data-report-select-all-label>{{ $allLabel }}</span>
</div>
