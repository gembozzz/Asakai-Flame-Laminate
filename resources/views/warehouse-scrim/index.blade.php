@extends('layouts.app')

@section('title', 'Warehouse Scrim | Asakai Flame Laminate')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Warehouse Scrim</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pantau stok scrim berdasarkan qty yang tersedia.</p>
</div>

<div id="warehouse-scrim-app"
    data-data-url="{{ route('warehouse-scrim.data') }}"
    data-movements-url="{{ route('warehouse-scrim.movements', ['id' => '__ID__']) }}"
    data-location-url="{{ url('/warehouse-scrim') }}"
    data-export-url="{{ route('warehouse-scrim.export') }}"
    data-can-update="{{ auth()->user()->can('warehouse-scrim.update') ? '1' : '0' }}">
    <input id="warehouse-scrim-csrf" type="hidden" value="{{ csrf_token() }}">

    <div id="warehouse-scrim-notice" class="mb-5 hidden rounded-lg border px-4 py-3 text-sm" role="status" aria-live="polite"></div>

    <section class="warehouse-scrim-kpi-grid mb-4">
        <div class="warehouse-scrim-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Roll Tersedia</p>
                <p id="warehouse-scrim-available-count" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-success-50 text-success-600 dark:bg-success-500/10 dark:text-success-400" aria-hidden="true">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="m4.5 7.75 7.5 4.5 7.5-4.5M12 12.5V21" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
            </div>
        </div>
        <div class="warehouse-scrim-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Meter Tersedia</p>
                <p id="warehouse-scrim-available-qty" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400" aria-hidden="true">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M5 19V9m7 10V5m7 14v-7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            </div>
        </div>
        <div class="warehouse-scrim-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Roll Habis</p>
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
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Saring berdasarkan tanggal masuk, status, kode, atau roll.</p>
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
                    <label for="warehouse-scrim-lot-production" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Roll Production</label>
                    <input id="warehouse-scrim-lot-production" name="lot_production" type="text" value="{{ request('lot_production') }}" maxlength="255" placeholder="Roll Production" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                </div>
                <div>
                    <label for="warehouse-scrim-roll-no" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">No. Roll</label>
                    <input id="warehouse-scrim-roll-no" name="roll_no" type="text" value="{{ request('roll_no') }}" maxlength="50" placeholder="No. Roll" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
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
            <table id="warehouse-scrim-table" class="warehouse-scrim-data-table w-full whitespace-nowrap text-left" style="min-width: 1350px;" data-datatable-filterable data-datatable-no-order>
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim Code</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim Type</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim Width</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll Production</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No. Roll</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty Sisa</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lokasi</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Status</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Tanggal Masuk</p></th>
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </section>
</div>

<div id="warehouse-scrim-movements-modal"
    class="warehouse-scrim-detail-modal fixed inset-0 z-[99999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6"
    role="dialog"
    aria-modal="true"
    aria-labelledby="warehouse-scrim-movements-title">
    <div class="relative my-auto flex max-h-[calc(100vh-2rem)] w-full max-w-6xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900">
        <div class="flex shrink-0 items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
            <div class="min-w-0">
                <h3 id="warehouse-scrim-movements-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Riwayat Roll</h3>
                <p id="warehouse-scrim-movements-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p>
            </div>
            <button id="close-warehouse-scrim-movements" type="button"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white"
                aria-label="Tutup modal">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                </svg>
            </button>
        </div>
        <div class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-6">
            <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-800">
                <table class="w-full min-w-[72rem] text-left">
                    <thead class="bg-gray-50 dark:bg-gray-800/50">
                        <tr>
                            <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Waktu</th>
                            <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Tipe</th>
                            <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Qty (m)</th>
                            <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Sebelum (m)</th>
                            <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Sesudah (m)</th>
                            <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Referensi</th>
                            <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">User</th>
                            <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Catatan</th>
                        </tr>
                    </thead>
                    <tbody id="warehouse-scrim-movements-rows" class="divide-y divide-gray-100 dark:divide-gray-800"></tbody>
                </table>
            </div>
            <p id="warehouse-scrim-movements-empty" class="hidden py-6 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada riwayat movement.</p>
        </div>
    </div>
</div>

@vite(['resources/js/warehouse-scrim.js'])
@endsection
