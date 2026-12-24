@extends('layouts.app')

@section('title', 'Warehouse Foam')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Warehouse Foam</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pantau stok roll foam di gudang.</p>
</div>

<div id="warehouse-foam-app" class="min-w-0 max-w-full overflow-x-clip"
    data-data-url="{{ route('warehouse-foam.data') }}"
    data-update-url="{{ url('/warehouse-foam') }}"
    data-adjust-url="{{ url('/warehouse-foam') }}"
    data-issue-url="{{ url('/warehouse-foam') }}"
    data-undo-issue-url="{{ url('/warehouse-foam') }}"
    data-movements-url="{{ url('/warehouse-foam') }}"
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

    <x-warehouse-filter-card :action="route('warehouse-foam.index')">
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Dari tanggal
            <input type="date" name="start_date" value="{{ request('start_date') }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Sampai tanggal
            <input type="date" name="end_date" value="{{ request('end_date') }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
        </label>
        <x-filter-segment label="Status" name="status" default-value="" first-value="in_stock" first-label="Tersedia" second-value="issued" second-label="Habis" third-value="" third-label="Semua" />
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Sumber
            <select name="source" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
                <option value="">Semua</option><option value="manual" @selected(request('source') === 'manual')>Manual</option><option value="auto_scan" @selected(request('source') === 'auto_scan')>Auto</option>
            </select>
        </label>
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Foam Code
            <input type="search" name="foam_code" value="{{ request('foam_code') }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Lot Foaming
            <input type="search" name="lot_foaming" value="{{ request('lot_foaming') }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
    </x-warehouse-filter-card>

    <section class="warehouse-foam-kpi-grid mb-4">
        <div class="warehouse-foam-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Roll In Stock</p>
                <p id="warehouse-foam-in-stock-rolls" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-success-50 text-success-600 dark:bg-success-500/10 dark:text-success-400">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="m4.5 7.75 7.5 4.5 7.5-4.5M12 12.5V21" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
            </div>
        </div>
        <div class="warehouse-foam-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Qty In Stock</p>
                <p id="warehouse-foam-in-stock-qty" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 19V9m7 10V5m7 14v-7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            </div>
        </div>
        <div class="warehouse-foam-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Roll Issued</p>
                <p id="warehouse-foam-issued-rolls" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 12h13m-5-5 5 5-5 5M5 5v14" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </div>
        </div>
    </section>
    <p class="mb-4 inline-flex rounded-lg border border-warning-200 bg-warning-50 px-3 py-2 text-xs font-medium text-warning-700 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-400">Auto dari scan: <span id="warehouse-foam-auto-lots" class="ml-1">0</span> lot</p>

    <section class="warehouse-foam-table-card min-w-0 max-w-full overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="flex flex-col gap-3 border-b border-gray-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:border-gray-800">
            <div>
                <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Daftar Stok Foam</h3>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Detail roll foam berdasarkan tanggal masuk.</p>
            </div>
            @can('warehouse-foam.export')
            <div class="flex shrink-0 items-center gap-2">
                <a id="warehouse-foam-export"
                    href="{{ route('warehouse-foam.export') }}"
                    class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg bg-success-500 px-4 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">
                    Print Excel
                </a>
                <x-report-pdf-button id="warehouse-foam-pdf" :url="route('warehouse-foam.pdf')" />
            </div>
            @endcan
        </div>
        <div class="custom-scrollbar warehouse-foam-table-scroll mx-5 mb-5 mt-4 min-w-0 overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03] sm:mx-6">
            <table id="warehouse-foam-table" class="warehouse-foam-data-table w-full whitespace-nowrap text-left" style="min-width: 1250px;" data-datatable-filterable data-datatable-no-order>
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Foam Code</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lot Looper</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Type Foam</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty Foam</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty Sisa</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Size Foam</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Width Foam</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lot Foaming</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lokasi</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Status</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Tanggal Masuk</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Sumber</p></th>
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </section>
</div>

<div id="warehouse-foam-movements-modal"
    class="warehouse-foam-detail-modal fixed inset-0 z-[99999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6"
    role="dialog"
    aria-modal="true"
    aria-labelledby="warehouse-foam-movements-title">
    <div class="relative my-auto flex max-h-[calc(100vh-2rem)] w-full max-w-6xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900">
        <div class="flex shrink-0 items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
            <div class="min-w-0">
                <h3 id="warehouse-foam-movements-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Riwayat Stok Foam</h3>
                <p id="warehouse-foam-movements-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p>
            </div>
            <button type="button"
                data-close-warehouse-foam-movements
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white"
                aria-label="Tutup modal">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                </svg>
            </button>
        </div>
        <div id="warehouse-foam-movements-content" class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-6" aria-live="polite">
            <p class="text-sm text-gray-500 dark:text-gray-400">Memuat riwayat stok...</p>
        </div>
    </div>
</div>

@vite(['resources/js/warehouse-foam.js'])
@endsection
