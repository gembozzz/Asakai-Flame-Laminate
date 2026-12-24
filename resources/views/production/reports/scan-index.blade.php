@extends('layouts.app')

@section('content')
<div
    id="production-scan-report"
    class="space-y-6"
    data-process="{{ $process }}"
    data-data-url="{{ $dataUrl }}"
    data-options-url="{{ $optionsUrl }}"
>
    <div>
        <h1 class="text-2xl font-semibold text-gray-800 dark:text-white/90">@yield('report-title')</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Riwayat hasil scan produksi berdasarkan tanggal scan dan schedule.</p>
    </div>

    <section class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] sm:p-6">
        <form id="production-scan-report-filters" class="space-y-4">
            <div class="grid grid-cols-1 items-end gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300" for="report-start-date">
                    Dari Tanggal Scan
                    <input id="report-start-date" type="text" autocomplete="off" placeholder="Pilih tanggal"
                        data-date-filter="start_date" data-report-date-filter="start"
                        class="mt-1.5 h-11 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-none placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                </label>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300" for="report-end-date">
                    Sampai Tanggal Scan
                    <input id="report-end-date" type="text" autocomplete="off" placeholder="Pilih tanggal"
                        data-date-filter="end_date" data-report-date-filter="end"
                        class="mt-1.5 h-11 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-none placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                </label>
                <x-report-search-select
                    id="report-schedule-filter"
                    field="schedule_id"
                    label="Schedule ID"
                    all-label="Semua schedule"
                    :single-select="true"
                    :options-url="$optionsUrl"
                />
                @yield('report-toolbar-filters')
            </div>
            <div class="flex justify-end gap-2">
                <button id="report-apply-filters" type="submit"
                    class="inline-flex h-11 min-w-36 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">
                    Terapkan Filter
                </button>
                <button id="report-reset-filters" type="button"
                    class="inline-flex h-11 min-w-36 items-center justify-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                    Reset
                </button>
            </div>
        </form>
        <p id="report-filter-error" class="mt-3 hidden text-sm text-error-600 dark:text-error-400" role="alert"></p>
    </section>

    <section class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] sm:p-6">
        <div class="custom-scrollbar data-table-scroll-wrapper min-w-0 overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <table id="production-scan-report-table"
                class="w-full whitespace-nowrap text-left text-sm text-gray-700 dark:text-gray-300"
                data-datatable-filterable
                data-datatable-allow-order
                data-datatable-hide-order-indicators
                data-datatable-ajax="{{ $dataUrl }}"
                data-datatable-filter-options="{{ $optionsUrl }}"
                data-datatable-filter-param="column_filters"
                style="@yield('report-table-width')"
                aria-label="@yield('report-title')"
            >
                <colgroup>
                    @yield('report-column-widths')
                </colgroup>
                <thead>
                    <tr>
                        @yield('report-columns')
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </section>
</div>
@vite('resources/js/production-scan-report.js')
@endsection
