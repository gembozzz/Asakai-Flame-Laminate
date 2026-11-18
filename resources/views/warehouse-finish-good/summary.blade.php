@extends('layouts.app')

@section('title', 'Warehouse Finish Good Summary | Asakai Flame Laminate')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Warehouse Finish Good Summary</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Ringkasan stok, movement, umur, dan kualitas Finish Good.</p>
</div>

<div id="fg-summary-app" class="min-w-0 max-w-full overflow-x-clip"
    data-data-url="{{ route('warehouse-finish-good.summary.data') }}"
    data-export-url="{{ route('warehouse-finish-good.summary.export') }}"
    data-pdf-url="{{ route('warehouse-finish-good.summary.pdf') }}"
    data-fg-url="{{ route('warehouse-finish-good.index') }}">
    <div id="fg-summary-notice" class="mb-5 hidden rounded-lg border px-4 py-3 text-sm" role="status" aria-live="polite"></div>
    <x-filter-bar :action="url()->current()" class="mb-4" id="fg-summary-filters">
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Dari tanggal
            <input id="fg-summary-start" type="date" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Sampai tanggal
            <input id="fg-summary-end" type="date" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Customer
            <input id="fg-summary-customer" type="search" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </label>
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Kualitas
            <select id="fg-summary-quality" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                <option value="">Semua</option><option value="ok">OK</option><option value="hold">Hold</option><option value="repair">Repair</option><option value="ng">NG</option>
            </select>
        </label>
        <label class="min-w-0 text-xs font-medium text-gray-600 dark:text-gray-400">Tipe
            <select id="fg-summary-source" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                <option value="">Semua</option><option value="regular">Regular</option><option value="trial">Trial</option>
            </select>
        </label>
        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 flex-1 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">Cari</button>
            <button id="fg-summary-reset" type="button" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-gray-300 text-gray-700 transition hover:bg-gray-50 focus-visible:outline-none focus-visible:ring-3 focus-visible:ring-brand-500/20 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800" title="Reset" aria-label="Reset">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M16.5 6.5V3.75m0 2.75h-2.75M16.3 6.5A6.5 6.5 0 1 0 17 10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
        </div>
    </x-filter-bar>

    <section class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <article class="rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]"><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Stok tersedia · kualitas OK</p><p id="fg-card-available" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0 roll · 0 m</p></article>
        <article class="rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]"><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Hold / Repair / NG</p><p id="fg-card-problem" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0 roll · 0 m</p></article>
        <article class="rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]"><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Masuk periode</p><p id="fg-card-incoming" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0 roll · 0 m</p></article>
        <article class="rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]"><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Keluar periode</p><p id="fg-card-outgoing" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0 roll · 0 m</p></article>
        <article class="rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]"><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Masuk hari ini</p><p id="fg-card-today-incoming" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0 roll · 0 m</p></article>
        <article class="rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]"><p class="text-xs font-medium text-gray-500 dark:text-gray-400">Keluar hari ini</p><p id="fg-card-today-outgoing" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">0 roll · 0 m</p></article>
    </section>

    <section class="mb-4 grid grid-cols-1 gap-3 xl:grid-cols-2">
        <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <h3 class="mb-3 text-base font-semibold text-gray-800 dark:text-white/90">Tren Masuk vs Keluar per Hari</h3>
            <div id="fg-chart-trend" class="min-h-[270px]"></div>
        </div>
        <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <h3 class="mb-3 text-base font-semibold text-gray-800 dark:text-white/90">Stok per Customer</h3>
            <div id="fg-chart-customer" class="min-h-[270px]"></div>
        </div>
    </section>

    <section class="mb-4 flex flex-col gap-3 rounded-2xl border border-gray-200 bg-white px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:border-gray-800 dark:bg-white/[0.03]">
        <div>
            <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Rincian Summary Finish Good</h3>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Data berdasarkan customer, fabric, umur stok, dan kualitas.</p>
        </div>
        <div class="flex shrink-0 items-center gap-2">
            <a id="fg-summary-export" href="{{ route('warehouse-finish-good.summary.export') }}" class="inline-flex h-10 items-center justify-center rounded-lg bg-success-500 px-4 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">Print Excel</a>
            <a id="fg-summary-pdf" href="{{ route('warehouse-finish-good.summary.pdf') }}" class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 shadow-theme-xs transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">Print PDF</a>
        </div>
    </section>

    <section class="grid grid-cols-1 gap-3 xl:grid-cols-2">
        <article class="overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <h3 class="border-b border-gray-100 px-4 py-3 text-base font-semibold text-gray-800 dark:border-gray-800 dark:text-white/90">Per Customer</h3>
            <div class="max-h-64 overflow-auto"><table class="w-full text-left text-sm"><thead class="sticky top-0 bg-gray-50 dark:bg-gray-900"><tr><th class="p-3">Customer</th><th class="p-3 text-right">Roll</th><th class="p-3 text-right">Meter</th></tr></thead><tbody id="fg-summary-customer-rows"></tbody></table></div>
        </article>
        <article class="overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <h3 class="border-b border-gray-100 px-4 py-3 text-base font-semibold text-gray-800 dark:border-gray-800 dark:text-white/90">Per Fabric + Color</h3>
            <div class="max-h-64 overflow-auto"><table class="w-full text-left text-sm"><thead class="sticky top-0 bg-gray-50 dark:bg-gray-900"><tr><th class="p-3">Fabric</th><th class="p-3">Color</th><th class="p-3 text-right">Roll</th><th class="p-3 text-right">Meter</th></tr></thead><tbody id="fg-summary-fabric-rows"></tbody></table></div>
        </article>
        <article class="overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <h3 class="border-b border-gray-100 px-4 py-3 text-base font-semibold text-gray-800 dark:border-gray-800 dark:text-white/90">Per Umur Stok</h3>
            <div class="max-h-64 overflow-auto"><table class="w-full text-left text-sm"><thead class="sticky top-0 bg-gray-50 dark:bg-gray-900"><tr><th class="p-3">Umur</th><th class="p-3 text-right">Roll</th><th class="p-3 text-right">Meter</th></tr></thead><tbody id="fg-summary-age-rows"></tbody></table></div>
        </article>
        <article class="overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <h3 class="border-b border-gray-100 px-4 py-3 text-base font-semibold text-gray-800 dark:border-gray-800 dark:text-white/90">Per Kualitas</h3>
            <div class="max-h-64 overflow-auto"><table class="w-full text-left text-sm"><thead class="sticky top-0 bg-gray-50 dark:bg-gray-900"><tr><th class="p-3">Kualitas</th><th class="p-3 text-right">Roll</th><th class="p-3 text-right">Meter</th></tr></thead><tbody id="fg-summary-quality-rows"></tbody></table></div>
        </article>
    </section>
</div>

<script defer src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
@vite(['resources/js/warehouse-finish-good-summary.js'])
@endsection
