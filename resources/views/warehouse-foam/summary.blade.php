@extends('layouts.app')

@section('title', 'Warehouse Foam Summary')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Warehouse Foam Summary</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Ringkasan stok foam berdasarkan jenis, ukuran, dan lot.</p>
</div>

<div id="warehouse-foam-summary-app" class="min-w-0 max-w-full overflow-x-clip"
    data-data-url="{{ route('warehouse-foam.summary.data') }}"
    data-detail-url="{{ route('warehouse-foam.summary.detail') }}"
    data-correction-options-url="{{ route('warehouse-foam.summary.correction-options') }}"
    data-correct-url="{{ route('warehouse-foam.summary.correct') }}"
    data-threshold-url="{{ route('warehouse-foam.summary.threshold') }}"
    data-warehouse-url="{{ route('warehouse-foam.index') }}">

    <div id="warehouse-foam-summary-notice"
        class="mb-5 hidden rounded-lg border px-4 py-3 text-sm"
        role="status"
        aria-live="polite"></div>

    <x-warehouse-filter-card :action="route('warehouse-foam.summary.index')">
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Dari tanggal
            <input type="date" name="start_date" value="{{ request('start_date') }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Sampai tanggal
            <input type="date" name="end_date" value="{{ request('end_date') }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Type Foam
            <input type="search" name="type_foam" value="{{ request('type_foam') }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
        <x-stock-filter-segment />
    </x-warehouse-filter-card>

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
    <p class="mb-4 inline-flex rounded-lg border border-warning-200 bg-warning-50 px-3 py-2 text-xs font-medium text-warning-700 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-400">Auto dari scan: <span id="warehouse-foam-summary-auto-lots" class="ml-1">0</span> lot</p>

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
        <div class="custom-scrollbar warehouse-foam-table-scroll mx-5 mb-5 mt-4 min-w-0 overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03] sm:mx-6">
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

<div id="warehouse-foam-summary-action-modal"
        class="fixed inset-0 z-[99999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6"
        role="dialog" aria-modal="true" aria-labelledby="warehouse-foam-summary-action-title">
        <div class="relative my-auto w-full max-w-2xl overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                <div>
                    <h3 id="warehouse-foam-summary-action-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Kelola Stok Foam</h3>
                    <p id="warehouse-foam-summary-action-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p>
                </div>
                <button type="button" data-close-warehouse-foam-summary-action class="flex h-9 w-9 items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800" aria-label="Tutup modal">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </div>
            <div class="p-5 sm:p-6">
                <div class="mb-5 grid grid-cols-2 gap-2 rounded-xl bg-gray-100 p-1 dark:bg-gray-800">
                    <button type="button" data-summary-tab="correction" class="rounded-lg bg-white px-3 py-2 text-sm font-medium text-brand-600 shadow-sm dark:bg-gray-900 dark:text-brand-400">Koreksi Stok</button>
                    <button type="button" data-summary-tab="threshold" class="rounded-lg px-3 py-2 text-sm font-medium text-gray-600 dark:text-gray-300">Ambang Stok</button>
                </div>

                <form id="warehouse-foam-summary-correction-form" class="space-y-4">
                    <div class="grid grid-cols-2 gap-3">
                        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Tindakan
                            <select id="warehouse-foam-summary-action" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                                <option value="add">Tambah stok / roll baru</option>
                                <option value="remove">Kurangi roll yang ada</option>
                            </select>
                        </label>
                        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Jumlah (meter)
                            <input id="warehouse-foam-summary-quantity" type="number" min="0.01" step="0.01" required class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                        </label>
                    </div>
                    <div id="warehouse-foam-summary-remove-fields" class="hidden">
                        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Roll / lot
                            <select id="warehouse-foam-summary-roll" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"></select>
                        </label>
                        <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">Jumlah dapat berupa sebagian atau sama dengan sisa roll.</p>
                    </div>
                    <div id="warehouse-foam-summary-add-fields" class="grid gap-3 sm:grid-cols-2">
                        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Lot Foaming
                            <input id="warehouse-foam-summary-lot" type="text" maxlength="255" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                        </label>
                        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Lot Looper
                            <input id="warehouse-foam-summary-lot-looper" type="text" maxlength="255" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                        </label>
                        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Lokasi
                            <input id="warehouse-foam-summary-location" type="text" maxlength="50" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                        </label>
                        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Tanggal diterima
                            <input id="warehouse-foam-summary-received-at" type="date" value="{{ date('Y-m-d') }}" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                        </label>
                    </div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Alasan koreksi
                        <textarea id="warehouse-foam-summary-reason" minlength="3" maxlength="2000" required rows="3" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90" placeholder="Contoh: hasil stock taking fisik"></textarea>
                    </label>
                    <div class="flex justify-end gap-3">
                        <button type="button" data-close-warehouse-foam-summary-action class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Batal</button>
                        <button type="submit" class="rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-medium text-white hover:bg-brand-600">Simpan Koreksi</button>
                    </div>
                </form>

                <form id="warehouse-foam-summary-threshold-form" class="hidden space-y-4">
                    <div class="grid grid-cols-2 gap-3">
                        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Stok minimum (meter)
                            <input id="warehouse-foam-summary-minimum" type="number" min="0" step="0.01" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                        </label>
                        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Stok maksimum (meter)
                            <input id="warehouse-foam-summary-maximum" type="number" min="0" step="0.01" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                        </label>
                    </div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Di bawah minimum: <strong>Stok kurang</strong>. Di atas maksimum: <strong>Stok berlebih</strong>. Di antara keduanya: <strong>Cukup</strong>.</p>
                    <div class="flex justify-end gap-3">
                        <button type="button" data-close-warehouse-foam-summary-action class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Batal</button>
                        <button type="submit" class="rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-medium text-white hover:bg-brand-600">Simpan Ambang</button>
                    </div>
                </form>
            </div>
        </div>
</div>

@vite(['resources/js/warehouse-foam-summary.js'])
@endsection
