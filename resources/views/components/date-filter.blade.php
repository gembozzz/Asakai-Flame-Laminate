@props(['action'])

<form method="GET" action="{{ $action }}" class="mb-5 flex flex-col gap-4 sm:flex-row sm:items-end">
    @foreach (['start_date' => 'Dari Tanggal', 'end_date' => 'Sampai Tanggal'] as $name => $label)
    <div class="w-full sm:w-52">
        <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">{{ $label }}</label>
        <input name="{{ $name }}" type="text" autocomplete="off" placeholder="YYYY-MM-DD" value="{{ request($name) }}"
            data-date-filter="{{ $name }}"
            class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
    </div>
    @endforeach

    <div class="flex items-center gap-3">
        <button type="submit"
            class="inline-flex h-11 items-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white hover:bg-brand-600">Cari</button>
        @if (request()->filled('start_date') || request()->filled('end_date'))
        <a href="{{ $action }}"
            class="inline-flex h-11 items-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">Reset</a>
        @endif
    </div>
</form>