@extends('layouts.app')

@section('title', 'Schedule Produksi')

@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Schedule Produksi</h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Jadwal produksi per tanggal dan shift. Perubahan
            disimpan sebagai revisi baru.</p>
    </div>
    @can('sch-prod.edit')
    <a href="{{ route('sch-prod.create') }}"
        class="inline-flex items-center gap-2 rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-600">
        + Buat Jadwal
    </a>
    @endcan
</div>

<div class="space-y-5">
    <x-filter-bar :action="route('sch-prod')">
        <div class="filter-bar__field filter-bar__field--date">
            <label for="start_date" class="mb-1 block text-xs leading-3 font-medium text-gray-600 dark:text-gray-400">Dari tanggal</label>
            <input id="start_date" type="text" name="start_date" value="{{ $filters['start_date'] ?? '' }}"
                autocomplete="off" placeholder="YYYY-MM-DD" data-date-filter="start_date"
                class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
        </div>
        <div class="filter-bar__field filter-bar__field--date">
            <label for="end_date" class="mb-1 block text-xs leading-3 font-medium text-gray-600 dark:text-gray-400">Sampai tanggal</label>
            <input id="end_date" type="text" name="end_date" value="{{ $filters['end_date'] ?? '' }}" autocomplete="off"
                placeholder="YYYY-MM-DD" data-date-filter="end_date"
                class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
        </div>
        <div class="filter-bar__field filter-bar__field--fixed">
            <label for="show_archived" class="mb-1 block text-xs leading-3 font-medium text-gray-600 dark:text-gray-400">Status jadwal</label>
            <select id="show_archived" name="show_archived"
                class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                <option value="0" @selected(! request()->boolean('show_archived'))>Jadwal aktif</option>
                <option value="1" @selected(request()->boolean('show_archived'))>Arsip</option>
            </select>
        </div>
        <div class="filter-bar__field filter-bar__field--search">
            <label for="search" class="mb-1 block text-xs leading-3 font-medium text-gray-600 dark:text-gray-400">Cari</label>
            <input id="search" type="search" name="search" value="{{ $filters['search'] ?? '' }}"
                placeholder="WIP Code, Foam Code, Customer, Model"
                class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
        </div>
        <div class="filter-bar__actions">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">Cari</button>
            <a href="{{ route('sch-prod') }}" aria-label="Reset" title="Reset"
                class="inline-flex h-9 items-center justify-center rounded-lg border border-gray-300 text-gray-700 transition hover:bg-gray-50 focus-visible:outline-none focus-visible:ring-3 focus-visible:ring-brand-500/20 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                    <path d="M16.5 6.5V3.75m0 2.75h-2.75M16.3 6.5A6.5 6.5 0 1 0 17 10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </a>
        </div>
    </x-filter-bar>

    @forelse ($headers as $header)
    <section
        class="overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
            <div class="sch-prod-header-info">
                <h3 class="font-medium text-gray-800 dark:text-white/90">{{ $header->schedule_date->translatedFormat('l,
                    d F Y') }} · {{ $header->shift }}</h3>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $header->prod_id }} · Revisi {{
                    $header->revisi }} · {{ $header->products->count() }} produk · Regular {{
                    number_format((float) $header->displayRows->where('row_type', 'product')->where('production_type', 'regular')->sum('meter'), 0, ',', '.') }} m / {{
                    (int) $header->displayRows->where('row_type', 'product')->where('production_type', 'regular')->sum('roll') }} roll · Trial {{
                    number_format((float) $header->displayRows->where('row_type', 'product')->where('production_type', 'trial')->sum('meter'), 0, ',', '.') }} m / {{
                    (int) $header->displayRows->where('row_type', 'product')->where('production_type', 'trial')->sum('roll') }} roll</p>
                @if ($header->archived_at)
                <span class="mt-2 inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                    Diarsipkan
                </span>
                @endif
                @if (count($header->revision_history))
                <button type="button"
                    data-revision-history="{{ json_encode($header->revision_history, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) }}"
                    data-snapshot-url-template="{{ route('sch-prod.revision.snapshot', ['prodId' => '__PROD_ID__']) }}"
                    data-excel-url-template="{{ route('sch-prod.schedule.export', ['prodId' => '__PROD_ID__']) }}"
                    data-pdf-url-template="{{ route('sch-prod.schedule.pdf', ['prodId' => '__PROD_ID__']) }}"
                    data-revision-title="Riwayat revisi · {{ $header->schedule_date->translatedFormat('d F Y') }} · {{ $header->shift }}"
                    class="mt-2 inline-flex items-center rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                    Lihat riwayat
                </button>
                @endif
            </div>
            <div class="sch-prod-actions flex flex-wrap items-center gap-2">
                @can('sch-prod.view')
                <a href="{{ route('sch-prod.schedule.export', $header->prod_id) }}"
                    class="inline-flex items-center gap-2 rounded-lg bg-success-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path
                            d="M3 14.5A1.5 1.5 0 0 1 4.5 13h2a.5.5 0 0 1 0 1h-2a.5.5 0 0 0-.5.5v2a.5.5 0 0 0 .5.5h11a.5.5 0 0 0 .5-.5v-2a.5.5 0 0 0-.5-.5h-2a.5.5 0 0 1 0-1h2a1.5 1.5 0 0 1 1.5 1.5v2a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 3 16.5v-2Z" />
                        <path
                            d="M10 2.5a.5.5 0 0 1 .5.5v8.793l2.146-2.147a.5.5 0 0 1 .708.708l-3 3a.5.5 0 0 1-.708 0l-3-3a.5.5 0 1 1 .708-.708L9.5 11.793V3a.5.5 0 0 1 .5-.5Z" />
                    </svg>
                    Download Excel
                </a>
                <a href="{{ route('sch-prod.schedule.pdf', $header->prod_id) }}" target="_blank" rel="noopener"
                    class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-gray-50 px-4 py-2 text-sm font-medium text-gray-700 shadow-theme-xs transition hover:bg-gray-100 dark:border-gray-500 dark:bg-gray-700 dark:text-white dark:hover:bg-gray-600">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path
                            d="M5 2.5A1.5 1.5 0 0 0 3.5 4v12A1.5 1.5 0 0 0 5 17.5h10a1.5 1.5 0 0 0 1.5-1.5V7l-4.5-4.5H5Zm6.5 1.75L14.75 7.5H12a.5.5 0 0 1-.5-.5V4.25ZM5 4h5v3a1.5 1.5 0 0 0 1.5 1.5h3.5V16H5V4Z" />
                        <path
                            d="M6.5 11a.5.5 0 0 1 .5-.5h6a.5.5 0 0 1 0 1H7a.5.5 0 0 1-.5-.5Zm0 2.5A.5.5 0 0 1 7 13h6a.5.5 0 0 1 0 1H7a.5.5 0 0 1-.5-.5Z" />
                    </svg>
                    Print PDF
                </a>
                @endcan
                @can('sch-prod.edit')
                @if (! $header->archived_at && $header->items->isNotEmpty())
                <a href="{{ route('sch-prod.edit', $header->items->first()->id) }}"
                    class="inline-flex items-center gap-2 rounded-lg bg-warning-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-warning-600">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path fill-rule="evenodd" clip-rule="evenodd"
                            d="M19.3028 3.7801C18.4241 2.90142 16.9995 2.90142 16.1208 3.7801L14.3498 5.5511C14.3442 5.55633 14.3387 5.56166 14.3333 5.5671C14.3279 5.57253 14.3225 5.57803 14.3173 5.58359L5.83373 14.0672C5.57259 14.3283 5.37974 14.6497 5.27221 15.003L4.05205 19.0121C3.9714 19.2771 4.04336 19.565 4.23922 19.7608C4.43508 19.9567 4.72294 20.0287 4.98792 19.948L8.99703 18.7279C9.35035 18.6203 9.67176 18.4275 9.93291 18.1663L20.22 7.87928C21.0986 7.0006 21.0986 5.57598 20.22 4.6973L19.3028 3.7801ZM14.8639 7.15833L6.89439 15.1278C6.80735 15.2149 6.74306 15.322 6.70722 15.4398L5.8965 18.1036L8.56029 17.2928C8.67806 17.257 8.7852 17.1927 8.87225 17.1057L16.8417 9.13619L14.8639 7.15833ZM17.9024 8.07553L19.1593 6.81862C19.4522 6.52572 19.4522 6.05085 19.1593 5.75796L18.2421 4.84076C17.9492 4.54787 17.4743 4.54787 17.1814 4.84076L15.9245 6.09767L17.9024 8.07553Z"
                            fill="#ffffff" />
                    </svg>
                    Buat Revisi
                </a>
                @endif
                @endcan
                @can('sch-prod.delete')
                @if ($header->archived_at)
                <form method="POST" action="{{ route('sch-prod.schedule.restore', $header->prod_id) }}">
                    @csrf
                    <button type="submit"
                        class="inline-flex items-center gap-2 rounded-lg bg-success-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">
                        Pulihkan Jadwal
                    </button>
                </form>
                @if ($header->can_permanently_delete)
                <form method="POST" action="{{ route('sch-prod.schedule.permanent-delete', $header->prod_id) }}"
                    data-confirm-icon="warning" data-confirm-title="Hapus schedule permanen?"
                    data-confirm-text="Semua revisi dan data schedule ini akan dihapus permanen. Tindakan ini tidak dapat dibatalkan."
                    data-confirm-button-text="Ya, hapus permanen" data-confirm-color="#dc2626">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                        class="inline-flex items-center gap-2 rounded-lg bg-error-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-error-600">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m4 4v6m6-6v6" />
                        </svg>
                        Hapus Permanen
                    </button>
                </form>
                @else
                <span class="text-xs text-gray-500 dark:text-gray-400">Memiliki riwayat operasional, tidak dapat dihapus</span>
                @endif
                @else
                <form method="POST" action="{{ route('sch-prod.schedule.archive', $header->prod_id) }}"
                    data-confirm-icon="question" data-confirm-title="Arsipkan schedule ini?"
                    data-confirm-text="Schedule akan dipindahkan ke Arsip. Riwayat dan aktivitas Join WIP serta Join Fabric tetap tersimpan."
                    data-confirm-button-text="Ya, arsipkan" data-confirm-color="#465fff">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                        class="inline-flex items-center gap-2 rounded-lg bg-error-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-error-600">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M3 4h18v4H3zM5 8v12h14V8M10 12h4" />
                        </svg>
                        Arsipkan Jadwal
                    </button>
                </form>
                @endif
                @endcan
            </div>
        </div>
        <div class="px-5 pb-5 sm:px-6 sm:pb-6">
            <div
                class="sch-prod-table-card overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                <p class="sch-prod-scroll-hint px-3 pt-3 text-xs text-gray-500 dark:text-gray-400">Geser untuk melihat kolom lain</p>
                <div class="custom-scrollbar data-table-scroll-wrapper sch-prod-native-scroll">
                    <table class="w-full sch-prod-list-table" data-datatable data-datatable-compact
                        data-datatable-wip-style
                        data-datatable-page-length="auto">
                        <thead>
                            <tr class="border-b border-gray-100 dark:border-gray-800">
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    No.</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Start</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Finish</th>
                                <th class="hidden px-3 py-3 text-xs font-medium text-gray-500">Tipe</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">No. ID</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">No. Sett</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Customer</th>
                                <th class="hidden px-3 py-3 text-xs font-medium text-gray-500">Fabric Code</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Fabric</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Color</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">FT</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Foam</th>
                                <th class="hidden px-3 py-3 text-xs font-medium text-gray-500">WIP Code</th>
                                <th class="hidden px-3 py-3 text-xs font-medium text-gray-500">Stok WIP (m)</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Size Foam</th>
                                <th class="hidden px-3 py-3 text-xs font-medium text-gray-500">Tricot</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Meter</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Roll</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Aktual</th>
                                <th class="hidden px-3 py-3 text-xs font-medium text-gray-500">Act R</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Remark</th>
                            </tr>
                        </thead>
                        <tbody>
                                        @foreach ($header->displayRows as $item)
                                        @php
                                        $startTime = $item->start_time ? substr((string) $item->start_time, 0, 5) : null;
                                        $finishTime = $item->finish_time ? substr((string) $item->finish_time, 0, 5) : null;
                                        $isBreak = $item->row_type === 'break';
                                        $startMinute = $startTime ? ((int) substr($startTime, 0, 2) * 60) + (int) substr($startTime, 3, 2) : null;
                                        $finishMinute = $finishTime ? ((int) substr($finishTime, 0, 2) * 60) + (int) substr($finishTime, 3, 2) : null;
                                        $pauseClass = $item->break_label === 'JSU' ? 'text-brand-600 dark:text-brand-400' : 'text-warning-600 dark:text-warning-400';
                                        @endphp
                                                    <tr class="border-b border-gray-100 dark:border-gray-800 {{ $item->production_type === 'trial' ? 'bg-warning-50/70 dark:bg-warning-500/5' : '' }}">
                                                        <td class="px-5 py-3 sm:px-6 rtl:text-right">{{ $item->getAttribute('display_no_urut') ?? $item->no_urut }}</td>
                                                        <td class="px-3 py-3 text-sm" data-order="{{ $startMinute ?? '' }}">
                                                @if ($startTime)
                                                <span class="whitespace-nowrap text-xs {{ $isBreak ? $pauseClass : 'text-gray-700 dark:text-gray-300' }}">{{ $startTime }}</span>
                                                @elseif (! $isBreak)
                                                <span class="text-warning-600 dark:text-warning-400">Jam belum dapat
                                                    dihitung</span>
                                                @endif
                                            </td>
                                                        <td class="px-3 py-3 text-sm" data-order="{{ $finishMinute ?? '' }}">
                                                @if ($finishTime)
                                                <span class="whitespace-nowrap text-xs {{ $isBreak ? $pauseClass : 'text-gray-700 dark:text-gray-300' }}">{{ $finishTime }}</span>
                                                @endif
                                            </td>
                                            @if (! $isBreak)
                                            <td class="hidden px-3 py-3 text-sm text-gray-700 dark:text-gray-300">
                                                @if ($item->production_type === 'trial')
                                                <span class="rounded-full bg-warning-100 px-2 py-1 text-[10px] font-semibold text-warning-800 dark:bg-warning-500/15 dark:text-warning-300">Trial</span>
                                                @else
                                                Regular
                                                @endif
                                            </td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->production_type === 'trial' ? 'TRIAL' : ($item->id_barang ?: '-') }}
                                                @if (filled($item->carryover_source_prod_id))
                                                <span title="Sisa dari {{ $item->carryover_source_prod_id }}"
                                                    class="ml-1 rounded-full bg-brand-50 px-2 py-0.5 text-[10px] font-semibold text-brand-700 dark:bg-brand-500/10 dark:text-brand-300">SISA</span>
                                                @endif
                                                @if ($item->is_urgent)
                                                <span title="Urgent oleh {{ $item->urgentCreator?->name ?? 'pengguna tidak diketahui' }} · {{ $item->urgent_created_at?->format('d/m/Y H:i') ?? 'waktu tidak diketahui' }}{{ $item->urgent_note ? ' · '.$item->urgent_note : '' }}"
                                                    class="ml-1 rounded-full bg-error-50 px-2 py-0.5 text-[10px] font-semibold text-error-700 dark:bg-error-500/10 dark:text-error-300">URGENT</span>
                                                @endif
                                            </td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->production_type === 'trial' ? ($item->no_setting ?: '-') : $item->no_setting }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->production_type === 'trial' ? ($item->customer ?: '-') : $item->customer }}</td>
                                            <td class="hidden px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->production_type === 'trial' ? ($item->fabric_code ?: '-') : $item->fabric_code }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->production_type === 'trial' ? ($item->fabric ?: '-') : $item->fabric }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->production_type === 'trial' ? ($item->color ?: '-') : $item->color }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{ $item->ft
                                                ?: ($item->production_type === 'trial' ? '-' : '') }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->production_type === 'trial' ? ($item->foam ?: '-') : $item->foam }}</td>
                                            <td class="hidden px-3 py-3 text-sm font-medium text-gray-800 dark:text-white/90">
                                                @if ($item->production_type === 'trial')
                                                Trial, tanpa stok
                                                @else
                                                {{ $item->wip_code ?: '—' }}
                                                @if (! $item->wip_code)
                                                <span class="block text-xs text-warning-600 dark:text-warning-400">WIP
                                                    Code belum
                                                    diisi</span>
                                                @endif
                                                @endif
                                            </td>
                                            @php
                                                $wipStockIndicator = $item->joinWip
                                                    ? ($stockIndicators[$item->joinWip->id] ?? [])
                                                    : [];
                                                $wipStockOrder = $item->getAttribute('display_continuation')
                                                    ? null
                                                    : ($wipStockIndicator['display_order'] ?? null);
                                                $wipStockDisplay = $item->getAttribute('display_continuation')
                                                    ? null
                                                    : ($wipStockIndicator['display'] ?? null);
                                                $wipStockIsShort = ($wipStockIndicator['shortage'] ?? 0) > 0;
                                                $actualMeterValue = (float) ($item->actual_meter ?? 0);
                                                $targetMeterValue = (float) ($item->meter ?? 0);
                                                $actualRollValue = (int) ($item->actual_roll ?? 0);
                                                $targetRollValue = (int) ($item->roll ?? 0);
                                                $actualComplete = $targetMeterValue > 0
                                                    && $actualMeterValue >= $targetMeterValue
                                                    && ($targetRollValue <= 0 || $actualRollValue >= $targetRollValue);
                                                $hasActual = $actualMeterValue > 0 || $actualRollValue > 0;
                                                $actualBadgeClass = $actualComplete
                                                    ? 'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400'
                                                    : ($hasActual
                                                        ? 'bg-warning-50 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400'
                                                        : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300');
                                            @endphp
                                            <td class="hidden px-3 py-3 text-sm"
                                                data-order="{{ $wipStockOrder === null ? '' : $wipStockOrder }}"
                                                data-search="{{ $wipStockDisplay ?? '-' }}"
                                                title="{{ $item->joinWip ? ($wipStockIndicator['tooltip'] ?? '') : '' }}">
                                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium {{ $wipStockIsShort ? 'bg-error-50 text-error-700 dark:bg-error-500/10 dark:text-error-400' : ($wipStockDisplay === null ? 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' : 'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400') }}">
                                                    {{ $wipStockDisplay ?? '-' }}
                                                </span>
                                            </td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->production_type === 'trial' ? ($item->size_foam ?: '-') : $item->size_foam }}</td>
                                            <td class="hidden px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->production_type === 'trial' ? ($item->tricot ?: '-') : $item->tricot }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->meter === null && $item->production_type === 'trial' ? '-' : number_format((float) $item->meter, 0, ',', '.') }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->roll === null && $item->production_type === 'trial' ? '-' : $item->roll }}</td>
                                            <td class="px-3 py-3 text-sm">
                                                @if ($item->actual_meter !== null)
                                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium {{ $actualBadgeClass }}">
                                                    {{ rtrim(rtrim(number_format((float) $item->actual_meter, 1, '.', ''), '0'), '.') }}
                                                </span>
                                                @endif
                                            </td>
                                            <td class="hidden px-3 py-3 text-sm">
                                                @if ($item->actual_roll !== null)
                                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium {{ $actualBadgeClass }}">
                                                    {{ $item->actual_roll }}
                                                </span>
                                                @elseif ($item->production_type === 'trial')
                                                -
                                                @endif
                                            </td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">
                                                @if ($item->production_type === 'trial')
                                                {{ $item->remark ?: '-' }}
                                                @else
                                                {{ $item->remark }}
                                                @if (filled($item->repair_remark))
                                                @if (filled($item->remark))
                                                <span> · </span>
                                                @endif
                                                <span title="{{ $item->repair_notes }}" class="text-xs font-medium text-warning-700 dark:text-warning-300">{{ $item->repair_remark }}</span>
                                                @endif
                                                @endif
                                            </td>
                                            @else
                                                <td class="hidden px-3 py-1 text-sm"></td>
                                            <td class="px-3 py-1 text-sm"></td>
                                            <td class="px-3 py-1 text-sm"></td>
                                                <td class="px-3 py-1 text-sm"></td>
                                                <td class="hidden px-3 py-1 text-sm"></td>
                                            <td class="px-3 py-1 text-sm"></td>
                                            <td class="px-3 py-1 text-sm"></td>
                                            <td class="px-3 py-1 text-sm"></td>
                                            <td class="px-3 py-1 text-sm"></td>
                                                    <td class="hidden px-3 py-1 text-sm"></td>
                                                <td class="hidden px-3 py-1 text-sm"></td>
                                            <td class="px-3 py-1 text-sm"></td>
                                                <td class="hidden px-3 py-1 text-sm"></td>
                                            <td class="px-3 py-1 text-sm"></td>
                                            <td class="px-3 py-1 text-sm"></td>
                                                    <td class="px-3 py-1 text-sm"></td>
                                                <td class="hidden px-3 py-1 text-sm"></td>
                                            <td class="px-3 py-1 text-xs font-medium {{ $pauseClass }}">{{ $item->break_label }}</td>
                                            @endif
                                        </tr>
                                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
    @empty
    <div
        class="rounded-2xl border border-gray-200 bg-white p-8 text-center text-sm text-gray-500 dark:border-gray-800 dark:bg-white/[0.03] dark:text-gray-400">
        Belum ada Schedule Produksi.</div>
    @endforelse
    {{ $headers->links() }}
</div>
@include('components.revision-history-modal')
@endsection

@section('script')
@if (session('error'))
<script>
    document.addEventListener('DOMContentLoaded', () => {
        window.Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: @json(session('error')),
            confirmButtonText: 'Mengerti',
        });
    });
</script>
@endif
@endsection