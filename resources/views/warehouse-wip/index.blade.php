@extends('layouts.app')

@section('title', 'Warehouse WIP')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Warehouse WIP</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pantau stok roll WIP hasil Join Foam.</p>
</div>

<div id="warehouse-wip-app" class="min-w-0 max-w-full overflow-x-clip"
    data-data-url="{{ route('warehouse-wip.data') }}"
    data-location-url="{{ url('/warehouse-wip') }}"
    data-adjust-url="{{ url('/warehouse-wip') }}"
    data-complete-url="{{ url('/warehouse-wip') }}"
    data-movements-url="{{ route('warehouse-wip.movements', ['id' => '__ID__']) }}"
    data-materials-url="{{ route('warehouse-wip.materials', ['id' => '__ID__']) }}"
    data-export-url="{{ route('warehouse-wip.export') }}"
    data-pdf-url="{{ route('warehouse-wip.pdf') }}"
    data-can-update="{{ auth()->user()->can('warehouse-wip.update') ? '1' : '0' }}">
    <input id="warehouse-wip-csrf" type="hidden" value="{{ csrf_token() }}">
    <div id="warehouse-wip-notice" class="mb-5 hidden rounded-lg border px-4 py-3 text-sm" role="status" aria-live="polite"></div>

    <x-warehouse-filter-card :action="route('warehouse-wip.index')">
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Dari tanggal
            <input type="date" name="start_date" value="{{ request('start_date') }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Sampai tanggal
            <input type="date" name="end_date" value="{{ request('end_date') }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
        <x-stock-filter-segment :legacy-status="true" :selected-value="request('source') === 'auto_scan' && !request()->has('stock') ? 'all' : null" />
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Sumber
            <select name="source" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
                <option value="">Semua</option><option value="manual" @selected(request('source') === 'manual')>Manual</option><option value="auto_scan" @selected(request('source') === 'auto_scan')>Auto</option>
            </select>
        </label>
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">WIP Code
            <input type="search" name="wip_code" value="{{ request('wip_code') }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Lot Production
            <input type="search" name="lot_production" value="{{ request('lot_production') }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
        <x-filter-segment label="Dibatalkan" name="show_cancelled" default-value="0" :selected-value="request()->boolean('show_cancelled') ? '1' : '0'" first-value="0" first-label="Sembunyikan" second-value="1" second-label="Tampilkan" />
    </x-warehouse-filter-card>

    <section class="warehouse-wip-kpi-grid mb-4">
        <div class="warehouse-wip-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Roll Tersedia</p><p id="warehouse-wip-available-rolls" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p></div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-success-50 text-success-600 dark:bg-success-500/10 dark:text-success-400" aria-hidden="true"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="m4.5 7.75 7.5 4.5 7.5-4.5M12 12.5V21" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg></div>
        </div>
        <div class="warehouse-wip-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Meter Tersedia</p><p id="warehouse-wip-available-qty" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p></div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400" aria-hidden="true"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M5 19V9m7 10V5m7 14v-7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></div>
        </div>
        <div class="warehouse-wip-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Roll Habis</p><p id="warehouse-wip-exhausted-rolls" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p></div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300" aria-hidden="true"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M5 12h14" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.7"/></svg></div>
        </div>
    </section>
    <p class="mb-4 inline-flex rounded-lg border border-warning-200 bg-warning-50 px-3 py-2 text-xs font-medium text-warning-700 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-400">Auto dari scan: <span id="warehouse-wip-auto-lots" class="ml-1">0</span> lot</p>

    <section class="warehouse-wip-table-card min-w-0 max-w-full overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="flex flex-col gap-3 border-b border-gray-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:border-gray-800">
            <div><h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Daftar Warehouse WIP</h3><p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Roll WIP yang terbentuk dari hasil Join Foam.</p></div>
            @can('warehouse-wip.export')
            <div class="flex shrink-0 items-center gap-2">
                <a id="warehouse-wip-export" href="{{ route('warehouse-wip.export') }}" class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg bg-success-500 px-4 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">Print Excel</a>
                <a id="warehouse-wip-pdf" href="{{ route('warehouse-wip.pdf') }}" class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 shadow-theme-xs transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">Print PDF</a>
            </div>
            @endcan
        </div>
        <div class="custom-scrollbar warehouse-wip-table-scroll mx-5 mb-5 mt-4 min-w-0 overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03] sm:mx-6">
            <table id="warehouse-wip-table" class="warehouse-wip-data-table w-full whitespace-nowrap text-left" style="min-width: 1120px;" data-datatable-filterable data-datatable-no-order>
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">WIP Code</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty Sisa</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lot Production</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Jadwal</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lokasi</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Status</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Tanggal Produksi</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Sumber</p></th>
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </section>
</div>

<div id="warehouse-wip-movements-modal" class="warehouse-wip-modal fixed inset-0 z-[99999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="warehouse-wip-movements-title">
    <div class="relative my-auto flex max-h-[calc(100vh-2rem)] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900">
        <div class="flex shrink-0 items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
            <div class="min-w-0"><h3 id="warehouse-wip-movements-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Riwayat Warehouse WIP</h3><p id="warehouse-wip-movements-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p></div>
            <button type="button" data-close-warehouse-wip-modal class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white" aria-label="Tutup modal"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>
        </div>
        <div id="warehouse-wip-movements-content" class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-6" aria-live="polite"><p class="text-sm text-gray-500 dark:text-gray-400">Memuat riwayat stok...</p></div>
    </div>
</div>

<div id="warehouse-wip-materials-modal" class="warehouse-wip-modal fixed inset-0 z-[99999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-2 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="warehouse-wip-materials-title">
    <div class="relative my-auto flex max-h-[calc(100dvh-1rem)] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900 sm:max-h-[calc(100vh-3rem)]">
        <div class="flex shrink-0 items-center justify-between border-b border-gray-100 px-4 py-4 dark:border-gray-800 sm:px-6">
            <div class="min-w-0"><h3 id="warehouse-wip-materials-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Material Roll WIP</h3><p id="warehouse-wip-materials-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p></div>
            <button type="button" data-close-warehouse-wip-materials class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white" aria-label="Tutup modal"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>
        </div>
        <div id="warehouse-wip-materials-content" class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-6" aria-live="polite"><p class="text-sm text-gray-500 dark:text-gray-400">Memuat material...</p></div>
    </div>
</div>

@vite(['resources/js/warehouse-wip.js'])
@endsection
