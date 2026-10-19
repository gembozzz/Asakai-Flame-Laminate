@extends('layouts.app')

@section('title', 'Warehouse Foam | Asakai Flame Laminate')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Warehouse Foam</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pantau stok roll foam di gudang.</p>
</div>

<div id="warehouse-foam-app"
    data-data-url="{{ route('warehouse-foam.data') }}"
    data-update-url="{{ url('/warehouse-foam') }}"
    data-issue-url="{{ url('/warehouse-foam') }}"
    data-undo-issue-url="{{ url('/warehouse-foam') }}"
    data-export-url="{{ route('warehouse-foam.export') }}"
    data-can-update="{{ auth()->user()->can('warehouse-foam.update') ? '1' : '0' }}"
    data-can-issue="{{ auth()->user()->can('warehouse-foam.issue') ? '1' : '0' }}"
    data-can-undo-issue="{{ auth()->user()->can('warehouse-foam.undo-issue') ? '1' : '0' }}"
    data-can-export="{{ auth()->user()->can('warehouse-foam.export') ? '1' : '0' }}">
    <input id="warehouse-foam-csrf" type="hidden" value="{{ csrf_token() }}">

    <div id="warehouse-foam-notice"
        class="mb-5 hidden rounded-lg border px-4 py-3 text-sm"
        role="status"
        aria-live="polite"></div>

    <section class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]">
            <p class="text-sm text-gray-500 dark:text-gray-400">Total Roll In Stock</p>
            <p id="warehouse-foam-in-stock-rolls" class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p>
        </div>
        <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]">
            <p class="text-sm text-gray-500 dark:text-gray-400">Total Qty In Stock</p>
            <p id="warehouse-foam-in-stock-qty" class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p>
        </div>
        <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]">
            <p class="text-sm text-gray-500 dark:text-gray-400">Total Roll Issued</p>
            <p id="warehouse-foam-issued-rolls" class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p>
        </div>
    </section>

    <section class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] sm:p-6">
        <form id="warehouse-foam-filter" class="mb-6 flex flex-col gap-4 sm:flex-row sm:flex-wrap sm:items-end">
            <div class="w-full sm:w-52">
                <label for="warehouse-foam-start-date"
                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Dari Tanggal</label>
                <input id="warehouse-foam-start-date"
                    name="start_date"
                    type="text"
                    autocomplete="off"
                    placeholder="YYYY-MM-DD"
                    data-date-filter="start_date"
                    class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
            </div>
            <div class="w-full sm:w-52">
                <label for="warehouse-foam-end-date"
                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Sampai Tanggal</label>
                <input id="warehouse-foam-end-date"
                    name="end_date"
                    type="text"
                    autocomplete="off"
                    placeholder="YYYY-MM-DD"
                    data-date-filter="end_date"
                    class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
            </div>
            <div class="w-full sm:w-48">
                <label for="warehouse-foam-status"
                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Status</label>
                <select id="warehouse-foam-status"
                    name="status"
                    class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">Semua</option>
                    <option value="in_stock">In Stock</option>
                    <option value="issued">Issued</option>
                </select>
            </div>
            <div class="flex items-center gap-3">
                <button type="submit"
                    class="inline-flex h-11 items-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">
                    Cari
                </button>
                <button id="warehouse-foam-reset-filter"
                    type="button"
                    class="inline-flex h-11 items-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
                    Reset
                </button>
                @can('warehouse-foam.export')
                <a id="warehouse-foam-export"
                    href="{{ route('warehouse-foam.export') }}"
                    class="inline-flex h-11 items-center rounded-lg bg-success-500 px-4 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">
                    Print Excel
                </a>
                @endcan
            </div>
        </form>

        <div class="custom-scrollbar data-table-scroll-wrapper overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <table id="warehouse-foam-table" class="w-full whitespace-nowrap text-left" style="min-width: 1250px;">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Foam Code</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lot Looper</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Type Foam</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty Foam</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Size Foam</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lot Foaming</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lokasi</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Status</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Tanggal Masuk</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </section>
</div>

@vite(['resources/js/warehouse-foam.js'])
@endsection
