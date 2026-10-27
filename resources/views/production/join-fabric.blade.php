@extends('layouts.app')

@section('title', 'Join Fabric | Asakai Flame Laminate')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Join Fabric</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Scan schedule lalu scan barcode kain untuk mencatat pemakaian kain.</p>
</div>

<input id="join-fabric-csrf" type="hidden" value="{{ csrf_token() }}">
<div id="join-fabric-config"
    data-scan-url="{{ route('join-fabric.scan') }}"
    data-delete-url-template="{{ route('join-fabric.scans.destroy', ['scan' => '__SCAN_ID__']) }}"
    data-can-delete="{{ auth()->user()->can('join-fabric.scan-delete') ? '1' : '0' }}"></div>
<div id="join-fabric-notice" class="mb-5 hidden rounded-lg border px-4 py-3 text-sm" role="status" aria-live="polite"></div>

<section id="schedule-scan-section"
    class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] sm:p-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
        <div class="w-full sm:max-w-xl">
            <label for="schedule-code" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Scan QR Schedule</label>
            <input id="schedule-code" name="schedule_code" type="text" autofocus autocomplete="off"
                placeholder="Scan atau masukkan kode schedule, contoh prod-261023-shift-1-bd0f53-r2"
                class="h-12 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-base text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
                data-resolve-url="{{ route('join-fabric.resolve') }}" required>
        </div>
        <button id="schedule-submit" type="button"
            class="inline-flex h-12 items-center justify-center rounded-lg bg-brand-500 px-5 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-wait disabled:opacity-60">
            Buka Schedule
        </button>
    </div>
</section>

<section id="schedule-content"
    class="mt-6 hidden overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
    <div class="flex flex-wrap items-start justify-between gap-3 px-5 py-4 sm:px-6 sm:py-5">
        <div>
            <h3 id="schedule-heading" class="text-lg font-semibold capitalize text-gray-800 dark:text-white/90"></h3>
            <p id="schedule-summary" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p>
        </div>
        <button id="change-schedule" type="button"
            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
            Ganti Schedule
        </button>
    </div>

    <div id="schedule-empty"
        class="mx-5 mb-5 hidden rounded-xl border border-dashed border-gray-300 bg-white p-6 text-center text-sm text-gray-500 dark:border-gray-700 dark:bg-white/[0.03] dark:text-gray-400 sm:mx-6">
        Schedule ini belum memiliki roll produk untuk dipindai.
    </div>

    <div id="schedule-table-container" class="hidden min-w-0 px-5 pb-5 sm:px-6 sm:pb-6">
        <div id="join-fabric-table-error"
            class="mb-4 hidden rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-300"
            role="alert"></div>
        <div id="join-fabric-scan-toolbar" class="mb-4 w-full max-w-[26rem]">
            @can('join-fabric.scan')
            <div class="flex items-end gap-2">
                <div class="min-w-0 flex-1">
                    <label for="fabric-barcode" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Scan Barcode Kain</label>
                    <input id="fabric-barcode" name="barcode" type="text" autocomplete="off" disabled
                        placeholder="Scan barcode kain di sini…"
                        class="h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:disabled:bg-gray-800">
                </div>
                <button id="fabric-scan-submit" type="button" disabled
                    class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50">
                    Scan
                </button>
            </div>
            @endcan
        </div>
        <div class="custom-scrollbar data-table-scroll-wrapper min-w-0 overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <table id="join-fabric-table" class="w-full whitespace-nowrap" style="min-width: 1400px;" data-datatable
                data-datatable-scroll data-datatable-page-length="50">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th class="sticky left-0 z-20 bg-white px-5 py-3 text-left dark:bg-gray-900 sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Jam</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">ID</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Customer</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Fabric</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Color</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">FT</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Foam</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Size Foam</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lot No</p></th>
                        <th class="px-5 py-3 text-right sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty</p></th>
                        <th class="sticky right-0 z-20 min-w-[8rem] bg-white px-5 py-3 text-right dark:bg-gray-900 sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p>
                        </th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</section>
@endsection
