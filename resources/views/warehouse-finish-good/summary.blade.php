@extends('layouts.app')

@section('title', 'Summary Finish Good | Asakai Flame Laminate')

@section('content')
<div class="mb-4">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Summary Finish Good</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Ringkasan stok, movement, umur, dan kualitas Finish Good.</p>
</div>

<div id="fg-summary-app" class="min-w-0 max-w-full"
    data-data-url="{{ route('warehouse-finish-good.summary.data') }}"
    data-export-url="{{ route('warehouse-finish-good.summary.export') }}"
    data-pdf-url="{{ route('warehouse-finish-good.summary.pdf') }}"
    data-fg-url="{{ route('warehouse-finish-good.index') }}">
    <div id="fg-summary-notice" class="mb-3 hidden rounded-lg border px-3 py-2 text-sm" role="status" aria-live="polite"></div>
    <form id="fg-summary-filters" class="mb-3 grid grid-cols-1 items-end gap-2 rounded-xl border border-gray-200 bg-white p-3 sm:grid-cols-2 lg:grid-cols-7 dark:border-gray-800 dark:bg-white/[0.03]">
        <label class="text-[11px] font-medium text-gray-600 dark:text-gray-400">Dari tanggal<input id="fg-summary-start" type="date" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-transparent px-2 text-xs dark:border-gray-700 dark:text-white/90"></label>
        <label class="text-[11px] font-medium text-gray-600 dark:text-gray-400">Sampai tanggal<input id="fg-summary-end" type="date" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-transparent px-2 text-xs dark:border-gray-700 dark:text-white/90"></label>
        <label class="text-[11px] font-medium text-gray-600 dark:text-gray-400">Customer<input id="fg-summary-customer" type="search" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-transparent px-2 text-xs dark:border-gray-700 dark:text-white/90"></label>
        <label class="text-[11px] font-medium text-gray-600 dark:text-gray-400">Kualitas
            <select id="fg-summary-quality" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-white px-2 text-xs dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                <option value="">Semua</option><option value="ok">OK</option><option value="hold">Hold</option><option value="repair">Repair</option><option value="ng">NG</option>
            </select>
        </label>
        <label class="text-[11px] font-medium text-gray-600 dark:text-gray-400">Tipe
            <select id="fg-summary-source" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-white px-2 text-xs dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                <option value="">Semua</option><option value="regular">Regular</option><option value="trial">Trial</option>
            </select>
        </label>
        <div class="flex gap-1">
            <button type="submit" class="h-8 flex-1 rounded-md bg-brand-500 px-2 text-xs font-medium text-white" title="Cari" aria-label="Cari">Cari</button>
            <button id="fg-summary-reset" type="button" class="h-8 rounded-md border border-gray-300 px-2 text-xs dark:border-gray-700" title="Reset" aria-label="Reset">Reset</button>
        </div>
        <div class="flex gap-1">
            <a id="fg-summary-export" href="{{ route('warehouse-finish-good.summary.export') }}" class="flex-1 rounded-md bg-success-500 px-3 py-2 text-center text-xs font-medium text-white">Excel</a>
            <a id="fg-summary-pdf" href="{{ route('warehouse-finish-good.summary.pdf') }}" class="flex-1 rounded-md border border-gray-300 px-3 py-2 text-center text-xs font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">PDF</a>
        </div>
    </form>

    <section class="mb-4 grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
        <article class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-white/[0.03]"><p class="text-xs text-gray-500">Stok tersedia · kualitas OK</p><p id="fg-card-available" class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">0 roll · 0 m</p></article>
        <article class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-white/[0.03]"><p class="text-xs text-gray-500">Hold / Repair / NG</p><p id="fg-card-problem" class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">0 roll · 0 m</p></article>
        <article class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-white/[0.03]"><p class="text-xs text-gray-500">Masuk periode</p><p id="fg-card-incoming" class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">0 roll · 0 m</p></article>
        <article class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-white/[0.03]"><p class="text-xs text-gray-500">Keluar periode</p><p id="fg-card-outgoing" class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">0 roll · 0 m</p></article>
        <article class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-white/[0.03]"><p class="text-xs text-gray-500">Masuk hari ini</p><p id="fg-card-today-incoming" class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">0 roll · 0 m</p></article>
        <article class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-white/[0.03]"><p class="text-xs text-gray-500">Keluar hari ini</p><p id="fg-card-today-outgoing" class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">0 roll · 0 m</p></article>
    </section>

    <section class="mb-4 grid grid-cols-1 gap-3 xl:grid-cols-2">
        <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-white/[0.03]"><h3 class="mb-2 text-sm font-semibold text-gray-800 dark:text-white/90">Tren Masuk vs Keluar per Hari</h3><div id="fg-chart-trend" class="min-h-[270px]"></div></div>
        <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-white/[0.03]"><h3 class="mb-2 text-sm font-semibold text-gray-800 dark:text-white/90">Stok per Customer</h3><div id="fg-chart-customer" class="min-h-[270px]"></div></div>
    </section>

    <section class="grid grid-cols-1 gap-3 xl:grid-cols-2">
        <article class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <h3 class="border-b border-gray-100 px-3 py-2 text-sm font-semibold dark:border-gray-800">Per Customer</h3>
            <div class="max-h-64 overflow-auto"><table class="w-full text-left text-xs"><thead class="sticky top-0 bg-gray-50 dark:bg-gray-900"><tr><th class="p-2">Customer</th><th class="p-2 text-right">Roll</th><th class="p-2 text-right">Meter</th></tr></thead><tbody id="fg-summary-customer-rows"></tbody></table></div>
        </article>
        <article class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <h3 class="border-b border-gray-100 px-3 py-2 text-sm font-semibold dark:border-gray-800">Per Fabric + Color</h3>
            <div class="max-h-64 overflow-auto"><table class="w-full text-left text-xs"><thead class="sticky top-0 bg-gray-50 dark:bg-gray-900"><tr><th class="p-2">Fabric</th><th class="p-2">Color</th><th class="p-2 text-right">Roll</th><th class="p-2 text-right">Meter</th></tr></thead><tbody id="fg-summary-fabric-rows"></tbody></table></div>
        </article>
        <article class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <h3 class="border-b border-gray-100 px-3 py-2 text-sm font-semibold dark:border-gray-800">Per Umur Stok</h3>
            <div class="max-h-64 overflow-auto"><table class="w-full text-left text-xs"><thead class="sticky top-0 bg-gray-50 dark:bg-gray-900"><tr><th class="p-2">Umur</th><th class="p-2 text-right">Roll</th><th class="p-2 text-right">Meter</th></tr></thead><tbody id="fg-summary-age-rows"></tbody></table></div>
        </article>
        <article class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <h3 class="border-b border-gray-100 px-3 py-2 text-sm font-semibold dark:border-gray-800">Per Kualitas</h3>
            <div class="max-h-64 overflow-auto"><table class="w-full text-left text-xs"><thead class="sticky top-0 bg-gray-50 dark:bg-gray-900"><tr><th class="p-2">Kualitas</th><th class="p-2 text-right">Roll</th><th class="p-2 text-right">Meter</th></tr></thead><tbody id="fg-summary-quality-rows"></tbody></table></div>
        </article>
    </section>
</div>

<script defer src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
@vite(['resources/js/warehouse-finish-good-summary.js'])
@endsection
