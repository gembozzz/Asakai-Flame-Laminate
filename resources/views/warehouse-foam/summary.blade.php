@extends('layouts.app')

@section('title', 'Warehouse Foam Summary | Asakai Flame Laminate')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Warehouse Foam Summary</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Ringkasan stok foam berdasarkan jenis, ukuran, dan lot.</p>
</div>

<div id="warehouse-foam-summary-app" class="min-w-0 max-w-full overflow-x-clip"
    data-data-url="{{ route('warehouse-foam.summary.data') }}"
    data-detail-url="{{ route('warehouse-foam.summary.detail') }}"
    data-warehouse-url="{{ route('warehouse-foam.index') }}"
    data-export-url="{{ route('warehouse-foam.summary.export') }}">
    <input id="warehouse-foam-summary-csrf" type="hidden" value="{{ csrf_token() }}">

    <div id="warehouse-foam-summary-notice"
        class="mb-5 hidden rounded-lg border px-4 py-3 text-sm"
        role="status"
        aria-live="polite"></div>

    <section class="warehouse-foam-kpi-grid mb-4">
        <div class="warehouse-foam-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Jenis Foam</p>
                <p id="warehouse-foam-summary-types" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 19V5m0 14h16M8 15l3-4 3 2 5-6" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </div>
        </div>
        <div class="warehouse-foam-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Roll In Stock</p>
                <p id="warehouse-foam-summary-rolls" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-success-50 text-success-600 dark:bg-success-500/10 dark:text-success-400">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="m4.5 7.75 7.5 4.5 7.5-4.5M12 12.5V21" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
            </div>
        </div>
        <div class="warehouse-foam-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Qty In Stock</p>
                <p id="warehouse-foam-summary-qty" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-warning-50 text-warning-600 dark:bg-warning-500/10 dark:text-warning-400">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 19V9m7 10V5m7 14v-7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            </div>
        </div>
    </section>

    <section class="mb-4 overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <form id="warehouse-foam-summary-filter" class="warehouse-foam-filter-form">
            <div class="warehouse-foam-filter-header">
                <div>
                    <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Filter Ringkasan</h3>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Saring ringkasan berdasarkan tanggal masuk dan tipe foam.</p>
                </div>
                <div class="warehouse-foam-filter-actions">
                    <button type="submit"
                        class="inline-flex h-10 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">
                        Cari
                    </button>
                    <button id="warehouse-foam-summary-reset"
                        type="button"
                        class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                        Reset
                    </button>
                </div>
            </div>
            <div class="warehouse-foam-filter-fields warehouse-foam-summary-filter-fields p-4 sm:p-6">
            <div>
                <label for="warehouse-foam-summary-start-date"
                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Dari Tanggal</label>
                <input id="warehouse-foam-summary-start-date"
                    name="start_date"
                    type="text"
                    autocomplete="off"
                    placeholder="YYYY-MM-DD"
                    data-date-filter="start_date"
                    class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
            </div>
            <div>
                <label for="warehouse-foam-summary-end-date"
                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Sampai Tanggal</label>
                <input id="warehouse-foam-summary-end-date"
                    name="end_date"
                    type="text"
                    autocomplete="off"
                    placeholder="YYYY-MM-DD"
                    data-date-filter="end_date"
                    class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
            </div>
            <div>
                <label for="warehouse-foam-summary-type"
                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Type Foam</label>
                <select id="warehouse-foam-summary-type"
                    name="type_foam"
                    class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">Semua Type Foam</option>
                </select>
            </div>
            <div class="warehouse-foam-checkbox-filter">
                <label for="warehouse-foam-summary-show-zero"
                    class="inline-flex h-11 items-center gap-2 whitespace-nowrap text-sm font-medium text-gray-700 dark:text-gray-300">
                    <input id="warehouse-foam-summary-show-zero"
                        name="show_zero"
                        type="checkbox"
                        value="1"
                        class="h-4 w-4 rounded border-gray-300 text-brand-500 focus:ring-brand-500 dark:border-gray-700 dark:bg-gray-900">
                    Tampilkan yang stok 0
                </label>
            </div>
            </div>
        </form>
    </section>

    <section class="warehouse-foam-table-card min-w-0 max-w-full overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="flex flex-col gap-3 border-b border-gray-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:border-gray-800">
            <div>
                <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Ringkasan Stok Foam</h3>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Stok foam dikelompokkan berdasarkan kode, tipe, dan ukuran.</p>
            </div>
            @can('warehouse-foam-summary.export')
            <div class="flex shrink-0 items-center gap-2">
                <a id="warehouse-foam-summary-export"
                    href="{{ route('warehouse-foam.summary.export') }}"
                    class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg bg-success-500 px-4 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">
                    Print Excel
                </a>
                <x-report-pdf-button id="warehouse-foam-summary-pdf" :url="route('warehouse-foam.summary.pdf')" />
            </div>
            @endcan
        </div>
        <div class="warehouse-foam-table-scroll min-w-0">
            <table id="warehouse-foam-summary-table" class="warehouse-foam-data-table w-full whitespace-nowrap text-left" style="min-width: 1450px;" data-datatable-filterable data-datatable-no-order>
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Foam Code</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Type Foam</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Size Foam</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Jumlah Lot</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll In Stock</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll Sisa</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty In Stock</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll Issued</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Masuk Terlama</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Masuk Terbaru</p></th>
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </section>

</div>

<div id="warehouse-foam-summary-detail-modal"
    class="warehouse-foam-detail-modal fixed inset-0 z-[99999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6"
    role="dialog"
    aria-modal="true"
    aria-labelledby="warehouse-foam-summary-detail-title">
    <div class="relative my-auto flex w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900">
        <div class="flex shrink-0 items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
            <div class="min-w-0">
                <h3 id="warehouse-foam-summary-detail-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Detail Lot Foam</h3>
                <p id="warehouse-foam-summary-detail-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p>
            </div>
            <button type="button"
                data-close-warehouse-foam-summary-modal
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white"
                aria-label="Tutup modal">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                </svg>
            </button>
        </div>
        <div id="warehouse-foam-summary-detail-content" class="p-4 sm:p-6" aria-live="polite">
            <p class="text-sm text-gray-500 dark:text-gray-400">Memuat rincian lot...</p>
        </div>
    </div>
</div>

@vite(['resources/js/warehouse-foam-summary.js'])
@endsection
