@extends('layouts.app')

@section('title', 'Warehouse Fabric Summary | Asakai Flame Laminate')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Warehouse Fabric Summary</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Ringkasan stok fabric berdasarkan fabric code, jenis fabric, dan color.</p>
</div>

<div id="warehouse-fabric-summary-app" class="min-w-0 max-w-full overflow-x-clip"
    data-data-url="{{ route('warehouse-fabric.summary.data') }}"
    data-detail-url="{{ route('warehouse-fabric.summary.detail') }}"
    data-warehouse-url="{{ route('warehouse-fabric.index') }}"
    data-export-url="{{ route('warehouse-fabric.summary.export') }}">
    <input id="warehouse-fabric-summary-csrf" type="hidden" value="{{ csrf_token() }}">
    <div id="warehouse-fabric-summary-notice" class="mb-5 hidden rounded-lg border px-4 py-3 text-sm" role="status" aria-live="polite"></div>

    <section class="warehouse-scrim-kpi-grid warehouse-fabric-summary-kpi-grid mb-4">
        <div class="warehouse-scrim-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Jenis Fabric</p><p id="warehouse-fabric-summary-types" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p></div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400" aria-hidden="true"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M4 19V5m0 14h16M8 15l3-4 3 2 5-6" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
        </div>
        <div class="warehouse-scrim-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Roll Tersedia</p><p id="warehouse-fabric-summary-available" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p></div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-success-50 text-success-600 dark:bg-success-500/10 dark:text-success-400" aria-hidden="true"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="m4.5 7.75 7.5 4.5 7.5-4.5M12 12.5V21" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg></div>
        </div>
        <div class="warehouse-scrim-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Meter Tersedia</p><p id="warehouse-fabric-summary-qty" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p></div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-warning-50 text-warning-600 dark:bg-warning-500/10 dark:text-warning-400" aria-hidden="true"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M5 19V9m7 10V5m7 14v-7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></div>
        </div>
    </section>

    <section class="mb-4 overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <form id="warehouse-fabric-summary-filter" class="warehouse-scrim-filter-form">
            <div class="warehouse-scrim-filter-header">
                <div><h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Filter Ringkasan</h3><p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Saring berdasarkan tanggal masuk, Fabric Code, atau Color.</p></div>
                <div class="warehouse-scrim-filter-actions">
                    <button type="submit" class="inline-flex h-10 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">Cari</button>
                    <button id="warehouse-fabric-summary-reset" type="button" class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">Reset</button>
                </div>
            </div>
            <div class="warehouse-scrim-filter-fields p-4 sm:p-6">
                <div><label for="warehouse-fabric-summary-start-date" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Dari Tanggal</label><input id="warehouse-fabric-summary-start-date" name="start_date" type="text" value="{{ request('start_date') }}" autocomplete="off" placeholder="YYYY-MM-DD" data-date-filter="start_date" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"></div>
                <div><label for="warehouse-fabric-summary-end-date" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Sampai Tanggal</label><input id="warehouse-fabric-summary-end-date" name="end_date" type="text" value="{{ request('end_date') }}" autocomplete="off" placeholder="YYYY-MM-DD" data-date-filter="end_date" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"></div>
                <div><label for="warehouse-fabric-summary-code" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Fabric Code</label><input id="warehouse-fabric-summary-code" name="fabric_code" type="text" value="{{ request('fabric_code') }}" maxlength="255" placeholder="Fabric Code" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"></div>
                <div><label for="warehouse-fabric-summary-color" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Color</label><input id="warehouse-fabric-summary-color" name="color" type="text" value="{{ request('color') }}" maxlength="255" placeholder="Color" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"></div>
                <div class="warehouse-foam-checkbox-filter"><label for="warehouse-fabric-summary-show-zero" class="text-sm font-medium text-gray-700 dark:text-gray-300"><input id="warehouse-fabric-summary-show-zero" name="show_zero" type="checkbox" value="1" @checked(request()->boolean('show_zero')) class="h-4 w-4 rounded border-gray-300 text-brand-500 focus:ring-brand-500 dark:border-gray-700 dark:bg-gray-900"> Tampilkan yang stok 0</label></div>
            </div>
        </form>
    </section>

    <section class="warehouse-scrim-table-card min-w-0 max-w-full overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="flex flex-col gap-3 border-b border-gray-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:border-gray-800">
            <div><h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Ringkasan Stok Fabric</h3><p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Data dikelompokkan berdasarkan fabric code, fabric, dan color.</p></div>
            @can('warehouse-fabric-summary.export')
            <div class="flex shrink-0 items-center gap-2">
                <a id="warehouse-fabric-summary-export" href="{{ route('warehouse-fabric.summary.export') }}" class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg bg-success-500 px-4 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">Print Excel</a>
                <x-report-pdf-button id="warehouse-fabric-summary-pdf" :url="route('warehouse-fabric.summary.pdf')" />
            </div>
            @endcan
        </div>
        <div class="warehouse-scrim-table-scroll min-w-0">
            <table id="warehouse-fabric-summary-table" class="warehouse-scrim-data-table w-full whitespace-nowrap text-left" style="min-width: 1400px;" data-datatable-filterable data-datatable-no-order>
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th class="sticky left-0 z-10 bg-white px-4 py-3 text-left whitespace-nowrap dark:bg-gray-900 sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Fabric Code</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Fabric</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Color</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Jumlah Lot</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll Tersedia</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Meter Tersedia</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll Habis</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Masuk Terlama</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Masuk Terbaru</p></th>
                        <th class="sticky right-0 z-10 bg-white px-4 py-3 text-left whitespace-nowrap dark:bg-gray-900 sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </section>
</div>

<div id="warehouse-fabric-summary-detail-modal" class="warehouse-scrim-detail-modal fixed inset-0 z-[99999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="warehouse-fabric-summary-detail-title">
    <div class="relative my-auto flex w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900">
        <div class="flex shrink-0 items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
            <div class="min-w-0"><h3 id="warehouse-fabric-summary-detail-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Detail Lot Fabric</h3><p id="warehouse-fabric-summary-detail-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p></div>
            <button type="button" data-close-warehouse-fabric-summary-modal class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white" aria-label="Tutup modal"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>
        </div>
        <div id="warehouse-fabric-summary-detail-content" class="max-h-[70vh] overflow-y-auto p-4 sm:p-6" aria-live="polite"><p class="text-sm text-gray-500 dark:text-gray-400">Memuat rincian lot...</p></div>
    </div>
</div>

@vite(['resources/js/warehouse-fabric-summary.js'])
@endsection
