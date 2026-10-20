@extends('layouts.app')

@section('title', 'Warehouse Scrim | Asakai Flame Laminate')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Warehouse Scrim</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pantau stok scrim berdasarkan qty yang tersedia.</p>
</div>

<div id="warehouse-scrim-app"
    data-data-url="{{ route('warehouse-scrim.data') }}"
    data-location-url="{{ url('/warehouse-scrim') }}"
    data-export-url="{{ route('warehouse-scrim.export') }}"
    data-can-update="{{ auth()->user()->can('warehouse-scrim.update') ? '1' : '0' }}">
    <input id="warehouse-scrim-csrf" type="hidden" value="{{ csrf_token() }}">

    <div id="warehouse-scrim-notice" class="mb-5 hidden rounded-lg border px-4 py-3 text-sm" role="status" aria-live="polite"></div>

    <section class="warehouse-scrim-kpi-grid mb-4">
        <div class="warehouse-scrim-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Roll / Data Tersedia</p>
                <p id="warehouse-scrim-available-count" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-success-50 text-success-600 dark:bg-success-500/10 dark:text-success-400" aria-hidden="true">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="m4.5 7.75 7.5 4.5 7.5-4.5M12 12.5V21" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
            </div>
        </div>
        <div class="warehouse-scrim-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Qty Tersedia</p>
                <p id="warehouse-scrim-available-qty" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400" aria-hidden="true">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M5 19V9m7 10V5m7 14v-7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            </div>
        </div>
        <div class="warehouse-scrim-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Habis</p>
                <p id="warehouse-scrim-exhausted-count" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300" aria-hidden="true">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M5 12h14" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.7"/></svg>
            </div>
        </div>
    </section>

    <section class="mb-4 overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <form id="warehouse-scrim-filter" class="warehouse-scrim-filter-form">
            <div class="warehouse-scrim-filter-header">
                <div>
                    <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Filter Warehouse Scrim</h3>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Saring berdasarkan tanggal masuk, status, kode, atau lot.</p>
                </div>
                <div class="warehouse-scrim-filter-actions">
                    <button type="submit" class="inline-flex h-10 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">Cari</button>
                    <button id="warehouse-scrim-reset" type="button" class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">Reset</button>
                </div>
            </div>
            <div class="warehouse-scrim-filter-fields p-4 sm:p-6">
                <div>
                    <label for="warehouse-scrim-start-date" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Dari Tanggal</label>
                    <input id="warehouse-scrim-start-date" name="start_date" type="text" value="{{ request('start_date') }}" autocomplete="off" placeholder="YYYY-MM-DD" data-date-filter="start_date" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                </div>
                <div>
                    <label for="warehouse-scrim-end-date" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Sampai Tanggal</label>
                    <input id="warehouse-scrim-end-date" name="end_date" type="text" value="{{ request('end_date') }}" autocomplete="off" placeholder="YYYY-MM-DD" data-date-filter="end_date" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                </div>
                <div>
                    <label for="warehouse-scrim-status" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Status</label>
                    <select id="warehouse-scrim-status" name="status" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                        <option value="">Semua</option>
                        <option value="in_stock" @selected(request('status') === 'in_stock')>Tersedia</option>
                        <option value="issued" @selected(request('status') === 'issued')>Habis</option>
                    </select>
                </div>
                <div>
                    <label for="warehouse-scrim-code" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Scrim Code</label>
                    <input id="warehouse-scrim-code" name="scrim_code" type="text" value="{{ request('scrim_code') }}" maxlength="255" placeholder="Scrim Code" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                </div>
                <div>
                    <label for="warehouse-scrim-lot-production" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Lot Production</label>
                    <input id="warehouse-scrim-lot-production" name="lot_production" type="text" value="{{ request('lot_production') }}" maxlength="255" placeholder="Lot Production" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                </div>
            </div>
        </form>
    </section>

    <section class="warehouse-scrim-table-card min-w-0 max-w-full overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="flex flex-col gap-3 border-b border-gray-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:border-gray-800">
            <div>
                <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Daftar Stok Scrim</h3>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Qty awal dan sisa stok untuk setiap penerimaan.</p>
            </div>
            @can('warehouse-scrim.export')
            <div class="flex shrink-0 items-center gap-2">
                <a id="warehouse-scrim-export" href="{{ route('warehouse-scrim.export') }}" class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg bg-success-500 px-4 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">Print Excel</a>
                <x-report-pdf-button id="warehouse-scrim-pdf" :url="route('warehouse-scrim.pdf')" />
            </div>
            @endcan
        </div>
        <div class="warehouse-scrim-table-scroll min-w-0">
            <table id="warehouse-scrim-table" class="warehouse-scrim-data-table w-full whitespace-nowrap text-left" style="min-width: 1250px;">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p></th>
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim Code</p></th>
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim Type</p></th>
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim Width</p></th>
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lot Production</p></th>
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty</p></th>
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty Sisa</p></th>
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lokasi</p></th>
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Status</p></th>
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Tanggal Masuk</p></th>
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </section>
</div>

@vite(['resources/js/warehouse-scrim.js'])
@endsection
