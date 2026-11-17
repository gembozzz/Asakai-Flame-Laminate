@extends('layouts.app')

@section('title', 'Warehouse Finish Good | Asakai Flame Laminate')

@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Warehouse Finish Good (FG)</h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Tracking roll hasil Join Fabric, satu scan menjadi satu roll Finish Good.</p>
    </div>
    <a href="{{ route('warehouse-finish-good.shipping') }}" class="inline-flex h-9 items-center gap-2 rounded-lg bg-brand-500 px-3 text-xs font-medium text-white hover:bg-brand-600">
        Pengiriman
    </a>
</div>

<div id="warehouse-finish-good-app" class="min-w-0 max-w-full"
    data-data-url="{{ route('warehouse-finish-good.data') }}"
    data-movements-url="{{ url('/warehouse-finish-good/__ID__/movements') }}"
    data-quality-url="{{ url('/warehouse-finish-good/__ID__/quality') }}"
    data-adjust-url="{{ url('/warehouse-finish-good/__ID__/adjust') }}"
    data-label-url="{{ url('/warehouse-finish-good/__ID__/label') }}"
    data-shipping-url="{{ route('warehouse-finish-good.shipping') }}"
    data-export-url="{{ route('warehouse-finish-good.export') }}"
    data-pdf-url="{{ route('warehouse-finish-good.pdf') }}"
    data-can-quality="{{ auth()->user()->can('finish-good.update-quality') ? '1' : '0' }}"
    data-can-ship="{{ auth()->user()->can('finish-good.ship') ? '1' : '0' }}"
    data-can-adjust="{{ auth()->user()->can('finish-good.adjust') ? '1' : '0' }}"
    data-can-label="{{ auth()->user()->can('finish-good.label') ? '1' : '0' }}">
    <input id="warehouse-finish-good-csrf" type="hidden" value="{{ csrf_token() }}">
    <div id="warehouse-finish-good-notice" class="mb-3 hidden rounded-lg border px-3 py-2 text-sm" role="status" aria-live="polite"></div>
    <form id="warehouse-finish-good-filters" class="mb-3 grid grid-cols-1 gap-2 rounded-xl border border-gray-200 bg-white p-3 sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-9 dark:border-gray-800 dark:bg-white/[0.03]">
        <label class="min-w-0 text-[11px] font-medium text-gray-600 dark:text-gray-400">Dari tanggal
            <input id="fg-filter-start" type="date" value="{{ request('start_date') }}" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-transparent px-2 text-xs text-gray-800 dark:border-gray-700 dark:text-white/90">
        </label>
        <label class="min-w-0 text-[11px] font-medium text-gray-600 dark:text-gray-400">Sampai tanggal
            <input id="fg-filter-end" type="date" value="{{ request('end_date') }}" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-transparent px-2 text-xs text-gray-800 dark:border-gray-700 dark:text-white/90">
        </label>
        <label class="min-w-0 text-[11px] font-medium text-gray-600 dark:text-gray-400">Customer
            <input id="fg-filter-customer" type="search" value="{{ request('customer') }}" maxlength="255" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-transparent px-2 text-xs text-gray-800 dark:border-gray-700 dark:text-white/90" placeholder="Customer">
        </label>
        <label class="min-w-0 text-[11px] font-medium text-gray-600 dark:text-gray-400">Kualitas
            <select id="fg-filter-quality" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-white px-2 text-xs text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                <option value="">Semua</option>
                <option value="ok" @selected(request('quality_status') === 'ok')>OK</option>
                <option value="hold" @selected(request('quality_status') === 'hold')>Hold</option>
                <option value="repair" @selected(request('quality_status') === 'repair')>Repair</option>
                <option value="ng" @selected(request('quality_status') === 'ng')>NG</option>
            </select>
        </label>
        <label class="min-w-0 text-[11px] font-medium text-gray-600 dark:text-gray-400">Status stok
            <select id="fg-filter-stock" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-white px-2 text-xs text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                <option value="">Semua</option>
                <option value="tersedia" @selected(request('stock_status') === 'tersedia')>Tersedia</option>
                <option value="sebagian" @selected(request('stock_status') === 'sebagian')>Sebagian</option>
                <option value="habis" @selected(request('stock_status') === 'habis')>Habis</option>
            </select>
        </label>
        <label class="min-w-0 text-[11px] font-medium text-gray-600 dark:text-gray-400">Tipe
            <select id="fg-filter-source" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-white px-2 text-xs text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                <option value="">Semua</option>
                <option value="regular" @selected(request('source_type') === 'regular')>Regular</option>
                <option value="trial" @selected(request('source_type') === 'trial')>Trial</option>
            </select>
        </label>
        <label class="min-w-0 text-[11px] font-medium text-gray-600 dark:text-gray-400 2xl:col-span-2">Cari FG Code / fabric / color / lot / no ID
            <input id="fg-filter-search" type="search" value="{{ request('search') }}" maxlength="255" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-transparent px-2 text-xs text-gray-800 dark:border-gray-700 dark:text-white/90" placeholder="Kata kunci">
            @if (request('fabric') || request('color'))
            <span id="fg-filter-hint" class="mt-0.5 block truncate text-[9px] font-normal text-brand-600">Fabric: {{ request('fabric', '-') }} · Color: {{ request('color', '-') }}</span>
            @endif
        </label>
        <input id="fg-filter-fabric" type="hidden" value="{{ request('fabric') }}">
        <input id="fg-filter-color" type="hidden" value="{{ request('color') }}">
        <div class="flex items-end gap-1">
            <button type="submit" class="inline-flex h-8 flex-1 items-center justify-center rounded-md bg-brand-500 px-2 text-xs font-medium text-white" title="Cari" aria-label="Cari">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8" stroke="currentColor" stroke-width="1.7"/><path d="m16 16 4 4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
            </button>
            <button id="fg-filter-reset" type="button" class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-gray-300 text-gray-600 dark:border-gray-700 dark:text-gray-300" title="Reset filter" aria-label="Reset filter">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7h16M7 7V5h10v2m-9 0 1 13h6l1-13M10 10v7m4-7v7" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
        </div>
    </form>

    <section class="warehouse-scrim-table-card min-w-0 max-w-full overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="flex flex-col gap-3 border-b border-gray-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:border-gray-800">
            <div>
                <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Daftar roll Finish Good</h3>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Qty awal dan sisa stok untuk setiap roll.</p>
            </div>
            <div class="flex shrink-0 items-center gap-2">
                <a id="fg-export" href="{{ route('warehouse-finish-good.export') }}" class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg bg-success-500 px-4 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">Print Excel</a>
                <a id="fg-pdf" href="{{ route('warehouse-finish-good.pdf') }}" class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 shadow-theme-xs transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">Print PDF</a>
            </div>
        </div>
        <div class="warehouse-scrim-table-scroll min-w-0">
            <table id="warehouse-finish-good-table" class="warehouse-scrim-data-table w-full whitespace-nowrap text-left" style="min-width: 1800px;" data-datatable-no-order data-datatable-filterable>
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th data-filterable data-filter-single-select class="sticky left-0 z-10 bg-white px-4 py-3 text-left whitespace-nowrap dark:bg-gray-900 sm:px-5">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">FG Code</p>
                        </th>
                        <th data-filterable data-filter-single-select class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Tgl</p>
                        </th>
                        <th data-filterable data-filter-single-select class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Shift</p>
                        </th>
                        <th data-filterable data-filter-single-select class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Customer</p>
                        </th>
                        <th data-filterable data-filter-single-select class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Fabric</p>
                        </th>
                        <th data-filterable data-filter-single-select class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Color</p>
                        </th>
                        <th data-filterable data-filter-single-select class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">FT</p>
                        </th>
                        <th data-filterable data-filter-single-select class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Size Foam</p>
                        </th>
                        <th data-filterable data-filter-single-select class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lot Fabric</p>
                        </th>
                        <th data-filterable data-filter-single-select class="px-4 py-3 text-right whitespace-nowrap sm:px-5">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Awal</p>
                        </th>
                        <th data-filterable data-filter-single-select class="px-4 py-3 text-right whitespace-nowrap sm:px-5">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Sisa</p>
                        </th>
                        <th data-filterable data-filter-single-select class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Status</p>
                        </th>
                        <th data-filterable data-filter-single-select class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Kualitas</p>
                        </th>
                        <th data-filterable data-filter-single-select class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lokasi</p>
                        </th>
                        <th class="sticky right-0 z-10 bg-white px-4 py-3 text-center whitespace-nowrap dark:bg-gray-900 sm:px-5">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p>
                        </th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </section>
</div>

<div id="fg-movements-modal" class="fixed inset-0 z-[99999] hidden items-center justify-center bg-gray-900/50 p-4" role="dialog" aria-modal="true" aria-labelledby="fg-movements-title">
    <div class="w-full max-w-4xl overflow-hidden rounded-xl bg-white shadow-xl dark:bg-gray-900">
        <div class="flex items-center justify-between border-b border-gray-200 px-4 py-3 dark:border-gray-800">
            <div><h3 id="fg-movements-title" class="text-base font-semibold text-gray-800 dark:text-white/90">Riwayat Finish Good</h3><p id="fg-movements-subtitle" class="text-xs text-gray-500"></p></div>
            <button type="button" data-fg-close-modal class="h-8 w-8 rounded-md text-gray-500" title="Tutup" aria-label="Tutup">×</button>
        </div>
        <div id="fg-movements-content" class="max-h-[70vh] overflow-auto p-4"></div>
    </div>
</div>

@vite(['resources/js/warehouse-finish-good.js'])
@endsection
