@extends('layouts.app')

@section('title', 'Pengiriman Finish Good | Asakai Flame Laminate')

@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Pengiriman Finish Good</h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Scan FG Code, masukkan DO, customer, tanggal, dan qty setiap roll.</p>
    </div>
    <a href="{{ route('warehouse-finish-good.index') }}" class="rounded-md border border-gray-300 px-3 py-2 text-xs font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Kembali ke FG</a>
</div>

<div id="warehouse-finish-good-shipping-app" class="min-w-0 max-w-full"
    data-lookup-url="{{ route('warehouse-finish-good.shipping.lookup') }}"
    data-store-url="{{ route('warehouse-finish-good.shipping.store') }}"
    data-history-url="{{ route('warehouse-finish-good.shipping.data') }}"
    data-export-url="{{ route('warehouse-finish-good.shipping.export') }}"
    data-pdf-url="{{ route('warehouse-finish-good.shipping.pdf') }}"
    data-can-ship="{{ auth()->user()->can('finish-good.ship') ? '1' : '0' }}">
    <input id="fg-shipping-csrf" type="hidden" value="{{ csrf_token() }}">
    <div id="fg-shipping-notice" class="mb-3 hidden rounded-lg border px-3 py-2 text-sm" role="status" aria-live="polite"></div>
    <section class="mb-4 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
        <form id="fg-shipping-form">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <label class="text-xs font-medium text-gray-600 dark:text-gray-400">Customer wajib
                    <input id="fg-shipping-customer" type="text" maxlength="255" required class="mt-1 h-9 w-full rounded-md border border-gray-300 bg-transparent px-2 text-sm dark:border-gray-700 dark:text-white/90">
                </label>
                <label class="text-xs font-medium text-gray-600 dark:text-gray-400">Nomor DO / surat jalan wajib
                    <input id="fg-shipping-reference" type="text" maxlength="255" required class="mt-1 h-9 w-full rounded-md border border-gray-300 bg-transparent px-2 text-sm dark:border-gray-700 dark:text-white/90">
                </label>
                <label class="text-xs font-medium text-gray-600 dark:text-gray-400">Tanggal pengiriman
                    <input id="fg-shipping-date" type="date" value="{{ now('Asia/Jakarta')->format('Y-m-d') }}" required class="mt-1 h-9 w-full rounded-md border border-gray-300 bg-transparent px-2 text-sm dark:border-gray-700 dark:text-white/90">
                </label>
                <label class="text-xs font-medium text-gray-600 dark:text-gray-400">Scan FG Code
                    <input id="fg-shipping-scan" type="text" autocomplete="off" @cannot('finish-good.ship') disabled @endcannot class="mt-1 h-9 w-full rounded-md border border-gray-300 bg-transparent px-2 text-sm uppercase dark:border-gray-700 dark:text-white/90" placeholder="Scan lalu tekan Enter">
                </label>
            </div>
            <div class="mt-3 overflow-hidden rounded-lg border border-gray-200 dark:border-gray-800">
                <table class="w-full table-fixed text-left text-xs">
                    <thead class="bg-gray-50 text-gray-500 dark:bg-gray-900/50 dark:text-gray-400">
                        <tr>
                            <th class="w-[18%] px-2 py-2">FG Code</th>
                            <th class="w-[18%] px-2 py-2">Fabric / Color</th>
                            <th class="w-[18%] px-2 py-2">Lot Fabric</th>
                            <th class="w-[17%] px-2 py-2">Sisa</th>
                            <th class="w-[20%] px-2 py-2">Qty Keluar</th>
                            <th class="w-[9%] px-2 py-2">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="fg-shipping-rolls"><tr><td colspan="6" class="px-3 py-5 text-center text-gray-500">Belum ada roll yang discan.</td></tr></tbody>
                </table>
            </div>
            <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                <p id="fg-shipping-total" class="text-sm font-medium text-gray-700 dark:text-gray-300">0 roll · 0 m</p>
                @can('finish-good.ship')
                <button type="submit" class="rounded-md bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">Simpan Pengiriman</button>
                @endcan
            </div>
        </form>
        <div id="fg-shipping-success" class="mt-3 hidden rounded-lg border border-success-200 bg-success-50 p-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400">
            <span id="fg-shipping-success-text"></span>
            <a id="fg-shipping-print-list" target="_blank" rel="noopener" class="ml-2 font-semibold underline">Cetak daftar kirim PDF</a>
        </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-3 py-2 dark:border-gray-800">
            <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">Riwayat Pengiriman</h3>
            <div class="flex gap-2">
                <a id="fg-shipping-export" href="{{ route('warehouse-finish-good.shipping.export') }}" class="rounded-md bg-success-500 px-3 py-1.5 text-xs font-medium text-white">Excel</a>
                <a id="fg-shipping-pdf" href="{{ route('warehouse-finish-good.shipping.pdf') }}" class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">PDF</a>
            </div>
        </div>
        <form id="fg-shipping-history-filters" class="grid grid-cols-1 gap-2 border-b border-gray-100 p-3 sm:grid-cols-2 lg:grid-cols-5 dark:border-gray-800">
            <label class="text-[11px] font-medium text-gray-600 dark:text-gray-400">Dari tanggal<input id="fg-history-start" type="date" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-transparent px-2 text-xs dark:border-gray-700 dark:text-white/90"></label>
            <label class="text-[11px] font-medium text-gray-600 dark:text-gray-400">Sampai tanggal<input id="fg-history-end" type="date" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-transparent px-2 text-xs dark:border-gray-700 dark:text-white/90"></label>
            <label class="text-[11px] font-medium text-gray-600 dark:text-gray-400">Customer<input id="fg-history-customer" type="search" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-transparent px-2 text-xs dark:border-gray-700 dark:text-white/90"></label>
            <label class="text-[11px] font-medium text-gray-600 dark:text-gray-400">Nomor DO<input id="fg-history-reference" type="search" class="mt-1 h-8 w-full rounded-md border border-gray-300 bg-transparent px-2 text-xs dark:border-gray-700 dark:text-white/90"></label>
            <div class="flex items-end gap-1"><button type="submit" class="h-8 flex-1 rounded-md bg-brand-500 px-3 text-xs font-medium text-white" title="Cari" aria-label="Cari">Cari</button><button id="fg-history-reset" type="button" class="h-8 rounded-md border border-gray-300 px-3 text-xs dark:border-gray-700" title="Reset" aria-label="Reset">Reset</button></div>
        </form>
        <div class="overflow-hidden">
            <table id="fg-shipping-history-table" class="w-full table-fixed text-left text-[11px]">
                <thead class="bg-gray-50 text-[10px] text-gray-500 dark:bg-gray-900/50 dark:text-gray-400"><tr>
                    <th class="w-[13%] px-2 py-2">Tanggal</th><th class="w-[15%] px-2 py-2">DO</th><th class="w-[16%] px-2 py-2">Customer</th><th class="w-[14%] px-2 py-2">FG Code</th><th class="w-[15%] px-2 py-2">Fabric</th><th class="w-[10%] px-2 py-2">Color</th><th class="w-[12%] px-2 py-2">Lot</th><th class="w-[5%] px-2 py-2 text-right">Qty</th>
                </tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </section>
</div>

@vite(['resources/js/warehouse-finish-good-shipping.js'])
@endsection
