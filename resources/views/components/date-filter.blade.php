@props(['action', 'exportUrl' => null])

<x-filter-bar :action="$action" class="mb-4">
    <div class="filter-bar__field filter-bar__field--date">
        <label for="date-filter-start-date" class="mb-1 block text-xs leading-3 font-medium text-gray-600 dark:text-gray-400">Dari tanggal</label>
        <input id="date-filter-start-date" name="start_date" type="text" autocomplete="off" placeholder="YYYY-MM-DD"
            value="{{ request('start_date') }}" data-date-filter="start_date"
            @if ($exportUrl) data-report-date-filter="start" @endif
            class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
    </div>

    <div class="filter-bar__field filter-bar__field--date">
        <label for="date-filter-end-date" class="mb-1 block text-xs leading-3 font-medium text-gray-600 dark:text-gray-400">Sampai tanggal</label>
        <input id="date-filter-end-date" name="end_date" type="text" autocomplete="off" placeholder="YYYY-MM-DD"
            value="{{ request('end_date') }}" data-date-filter="end_date"
            @if ($exportUrl) data-report-date-filter="end" @endif
            class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
    </div>

    <div class="filter-bar__actions">
        <button type="submit" class="inline-flex h-9 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">Cari</button>
        @if (request()->filled('start_date') || request()->filled('end_date'))
        <a href="{{ $action }}" aria-label="Reset" title="Reset"
            class="inline-flex h-9 items-center justify-center rounded-lg border border-gray-300 text-gray-700 transition hover:bg-gray-50 focus-visible:outline-none focus-visible:ring-3 focus-visible:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                <path d="M16.5 6.5V3.75m0 2.75h-2.75M16.3 6.5A6.5 6.5 0 1 0 17 10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </a>
        @endif
    </div>
</x-filter-bar>