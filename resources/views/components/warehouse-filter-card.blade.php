@props(['action'])

<x-filter-bar :action="$action" class="warehouse-filter-card mb-4">
    {{ $slot }}
    <div class="filter-bar__actions">
        <button type="submit" class="inline-flex h-9 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">Cari</button>
        <a href="{{ $action }}" aria-label="Reset" title="Reset"
            class="inline-flex h-9 items-center justify-center rounded-lg border border-gray-300 text-gray-700 transition hover:bg-gray-50 focus-visible:outline-none focus-visible:ring-3 focus-visible:ring-brand-500/20 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                <path d="M16.5 6.5V3.75m0 2.75h-2.75M16.3 6.5A6.5 6.5 0 1 0 17 10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </a>
    </div>
</x-filter-bar>
