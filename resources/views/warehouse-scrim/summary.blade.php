@extends('layouts.app')

@section('title', 'Warehouse Scrim Summary')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Warehouse Scrim Summary</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Ringkasan stok scrim berdasarkan kode, tipe, lebar, dan roll fisik.</p>
</div>

<div id="warehouse-scrim-summary-app" class="min-w-0 max-w-full overflow-x-clip"
    data-data-url="{{ route('warehouse-scrim.summary.data') }}"
    data-detail-url="{{ route('warehouse-scrim.summary.detail') }}"
    data-correction-options-url="{{ route('warehouse-scrim.summary.correction-options') }}"
    data-correct-url="{{ route('warehouse-scrim.summary.correct') }}"
    data-threshold-url="{{ route('warehouse-scrim.summary.threshold') }}"
    data-warehouse-url="{{ route('warehouse-scrim.index') }}">
    <input id="warehouse-scrim-summary-csrf" type="hidden" value="{{ csrf_token() }}">
    <div id="warehouse-scrim-summary-notice" class="mb-5 hidden rounded-lg border px-4 py-3 text-sm" role="status" aria-live="polite"></div>

    <x-warehouse-filter-card :action="route('warehouse-scrim.summary.index')">
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Dari tanggal
            <input type="date" name="start_date" value="{{ request('start_date') }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Sampai tanggal
            <input type="date" name="end_date" value="{{ request('end_date') }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Scrim Type
            <input type="search" name="scrim_type" value="{{ request('scrim_type') }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
    </x-warehouse-filter-card>

    <section class="warehouse-scrim-kpi-grid warehouse-scrim-summary-kpi-grid mb-4">
        <div class="warehouse-scrim-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Jenis Scrim</p><p id="warehouse-scrim-summary-types" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p></div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400" aria-hidden="true"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M4 19V5m0 14h16M8 15l3-4 3 2 5-6" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
        </div>
        <div class="warehouse-scrim-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Roll Tersedia</p><p id="warehouse-scrim-summary-available" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p></div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-success-50 text-success-600 dark:bg-success-500/10 dark:text-success-400" aria-hidden="true"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="m4.5 7.75 7.5 4.5 7.5-4.5M12 12.5V21" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg></div>
        </div>
        <div class="warehouse-scrim-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Meter Tersedia</p><p id="warehouse-scrim-summary-qty" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p></div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-warning-50 text-warning-600 dark:bg-warning-500/10 dark:text-warning-400" aria-hidden="true"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M5 19V9m7 10V5m7 14v-7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></div>
        </div>
        <div class="warehouse-scrim-kpi-card rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Roll Habis</p><p id="warehouse-scrim-summary-exhausted" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0</p></div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300" aria-hidden="true"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M5 12h14" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.7"/></svg></div>
        </div>
    </section>

    <section class="warehouse-scrim-table-card min-w-0 max-w-full overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="flex flex-col gap-3 border-b border-gray-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:border-gray-800">
            <div><h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Ringkasan Stok Scrim</h3><p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Data dikelompokkan berdasarkan scrim code, tipe, dan lebar.</p></div>
            @can('warehouse-scrim-summary.export')
            <div class="flex shrink-0 items-center gap-2">
                <a id="warehouse-scrim-summary-export" href="{{ route('warehouse-scrim.summary.export') }}" class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg bg-success-500 px-4 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">Print Excel</a>
                <x-report-pdf-button id="warehouse-scrim-summary-pdf" :url="route('warehouse-scrim.summary.pdf')" />
            </div>
            @endcan
        </div>
        <div class="custom-scrollbar warehouse-scrim-table-scroll mx-5 mb-5 mt-4 min-w-0 overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03] sm:mx-6">
            <table id="warehouse-scrim-summary-table" class="warehouse-scrim-data-table w-full whitespace-nowrap text-left" style="min-width: 1300px;" data-datatable-filterable data-datatable-no-order>
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim Code</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim Type</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim Width</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Jumlah Roll</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll Tersedia</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Total Meter Tersedia</p></th>
                        <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll Habis</p></th>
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

<div id="warehouse-scrim-summary-detail-modal" class="warehouse-scrim-detail-modal fixed inset-0 z-[99999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="warehouse-scrim-summary-detail-title">
    <div class="relative my-auto flex w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900">
        <div class="flex shrink-0 items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
            <div class="min-w-0"><h3 id="warehouse-scrim-summary-detail-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Detail Roll Scrim</h3><p id="warehouse-scrim-summary-detail-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p></div>
            <button type="button" data-close-warehouse-scrim-summary-modal class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white" aria-label="Tutup modal">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
            </button>
        </div>
        <div id="warehouse-scrim-summary-detail-content" class="max-h-[70vh] overflow-y-auto p-4 sm:p-6" aria-live="polite"><p class="text-sm text-gray-500 dark:text-gray-400">Memuat rincian roll...</p></div>
    </div>
</div>

<div id="warehouse-scrim-summary-action-modal" class="fixed inset-0 z-[99999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="warehouse-scrim-summary-action-title">
    <div class="relative my-auto w-full max-w-2xl overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900">
        <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
            <div><h3 id="warehouse-scrim-summary-action-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Kelola Stok Scrim</h3><p id="warehouse-scrim-summary-action-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p></div>
            <button type="button" data-close-warehouse-scrim-summary-action class="flex h-9 w-9 items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800" aria-label="Tutup modal"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>
        </div>
        <div class="p-5 sm:p-6">
            <div class="mb-5 grid grid-cols-2 gap-2 rounded-xl bg-gray-100 p-1 dark:bg-gray-800">
                <button type="button" data-scrim-summary-tab="correction" class="rounded-lg bg-white px-3 py-2 text-sm font-medium text-brand-600 shadow-sm dark:bg-gray-900 dark:text-brand-400">Koreksi Stok</button>
                <button type="button" data-scrim-summary-tab="threshold" class="rounded-lg px-3 py-2 text-sm font-medium text-gray-600 dark:text-gray-300">Ambang Stok</button>
            </div>
            <form id="warehouse-scrim-summary-correction-form" class="space-y-4">
                <div class="grid grid-cols-2 gap-3">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Tindakan
                        <select id="warehouse-scrim-summary-action" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"><option value="add">Tambah stok / roll baru</option><option value="remove">Kurangi roll yang ada</option></select>
                    </label>
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Jumlah (meter)
                        <input id="warehouse-scrim-summary-quantity" type="number" min="0.01" step="0.01" required class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    </label>
                </div>
                <div id="warehouse-scrim-summary-remove-fields" class="hidden">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Roll / lot
                        <select id="warehouse-scrim-summary-roll" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"></select>
                    </label>
                    <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">Jumlah dapat berupa sebagian atau sama dengan sisa roll.</p>
                </div>
                <div id="warehouse-scrim-summary-add-fields" class="grid gap-3 sm:grid-cols-2">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Lot Production
                        <input id="warehouse-scrim-summary-lot" type="text" maxlength="255" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    </label>
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">No. Roll
                        <input id="warehouse-scrim-summary-roll-no" type="text" maxlength="50" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    </label>
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Lokasi
                        <input id="warehouse-scrim-summary-location" type="text" maxlength="50" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    </label>
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Tanggal diterima
                        <input id="warehouse-scrim-summary-received-at" type="date" value="{{ date('Y-m-d') }}" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    </label>
                </div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Alasan koreksi
                    <textarea id="warehouse-scrim-summary-reason" minlength="3" maxlength="2000" required rows="3" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90" placeholder="Contoh: hasil stock taking fisik"></textarea>
                </label>
                <div class="flex justify-end gap-3">
                    <button type="button" data-close-warehouse-scrim-summary-action class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Batal</button>
                    <button type="submit" class="rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-medium text-white hover:bg-brand-600">Simpan Koreksi</button>
                </div>
            </form>
            <form id="warehouse-scrim-summary-threshold-form" class="hidden space-y-4">
                <div class="grid grid-cols-2 gap-3">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Stok minimum (meter)
                        <input id="warehouse-scrim-summary-minimum" type="number" min="0" step="0.01" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    </label>
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Stok maksimum (meter)
                        <input id="warehouse-scrim-summary-maximum" type="number" min="0" step="0.01" class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    </label>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400">Di bawah minimum: <strong>Stok kurang</strong>. Di atas maksimum: <strong>Stok berlebih</strong>. Di antara keduanya: <strong>Cukup</strong>.</p>
                <div class="flex justify-end gap-3">
                    <button type="button" data-close-warehouse-scrim-summary-action class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Batal</button>
                    <button type="submit" class="rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-medium text-white hover:bg-brand-600">Simpan Ambang</button>
                </div>
            </form>
        </div>
    </div>
</div>

@vite(['resources/js/warehouse-scrim-summary.js'])
@endsection
