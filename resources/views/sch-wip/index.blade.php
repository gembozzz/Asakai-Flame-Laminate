@extends('layouts.app')

@section('title', 'Schedule WIP | Asakai Flame Laminate')

@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Wip Schedule</h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Jadwal WIP per tanggal dan shift. Perubahan disimpan
            sebagai revisi baru.</p>
    </div>
    @can('sch-wip.create')
    <a href="{{ route('sch-wip.create') }}"
        class="inline-flex items-center gap-2 rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-600">
        <span aria-hidden="true">+</span> Buat Jadwal
    </a>
    @endcan
</div>

<div class="space-y-5">
    <x-filter-bar :action="route('sch-wip.index')">
        <div class="filter-bar__field filter-bar__field--date">
            <label for="start_date" class="mb-1 block text-xs leading-3 font-medium text-gray-600 dark:text-gray-400">Dari tanggal</label>
            <input id="start_date" type="text" name="start_date" value="{{ request('start_date') }}" autocomplete="off"
                placeholder="YYYY-MM-DD" data-date-filter="start_date"
                class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
        </div>
        <div class="filter-bar__field filter-bar__field--date">
            <label for="end_date" class="mb-1 block text-xs leading-3 font-medium text-gray-600 dark:text-gray-400">Sampai tanggal</label>
            <input id="end_date" type="text" name="end_date" value="{{ request('end_date') }}" autocomplete="off"
                placeholder="YYYY-MM-DD" data-date-filter="end_date"
                class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
        </div>
        <div class="filter-bar__field filter-bar__field--fixed">
            <label for="trial-filter" class="mb-1 block text-xs leading-3 font-medium text-gray-600 dark:text-gray-400">Tipe WIP</label>
            <select id="trial-filter" name="contains_trial"
                class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                <option value="">Semua Jadwal</option>
                <option value="1" @selected(request('contains_trial')==='1' )>Mengandung TRIAL</option>
            </select>
        </div>
        <div class="filter-bar__field filter-bar__field--fixed">
            <label for="schedule-status-filter" class="mb-1 block text-xs leading-3 font-medium text-gray-600 dark:text-gray-400">Status jadwal</label>
            <select id="schedule-status-filter" name="show_archived"
                class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                <option value="0" @selected(! request()->boolean('show_archived'))>Jadwal aktif</option>
                <option value="1" @selected(request()->boolean('show_archived'))>Arsip</option>
            </select>
        </div>
        <div class="filter-bar__actions">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">Cari</button>
            <a href="{{ route('sch-wip.index') }}" aria-label="Reset" title="Reset"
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
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6 sm:py-5">
            <div>
                <h3 class="text-base font-medium capitalize text-gray-800 dark:text-white/90">
                    {{ $header->schedule_date->translatedFormat('l, d F Y') }}
                </h3>
                <p class="mt-1 text-theme-sm text-gray-500 dark:text-gray-400">
                    {{ $header->wip_id }}
                    @if ($header->archived_at)
                    <span class="mx-1">·</span>
                    <span class="font-medium text-warning-600 dark:text-warning-400">Diarsipkan</span>
                    @endif
                    <span class="mx-1">·</span>
                    Revisi {{ $header->revisi }}
                    <span class="mx-1">·</span>
                    {{ $header->shift ?: 'Tanpa shift (jadwal lama)' }}
                    <span class="mx-1">·</span>
                    {{ $header->items_count }} WIP
                    @if ($header->trial_items_count > 0)
                    ({{ $header->trial_items_count }} TRIAL)
                    @endif
                    <span class="mx-1">·</span> Total roll: {{ $header->items_sum_roll ?? 0 }}
                    <span class="mx-1">·</span> Total meter: {{ rtrim(rtrim(number_format((float)
                    ($header->items_sum_meter ?? 0), 3, '.', ''), '0'), '.') ?: '0' }}
                    @if ($header->stock_shortage_count > 0)
                    <span class="mx-1">·</span>
                    <span class="font-medium text-error-600 dark:text-error-400">
                        Stok foam kurang: {{ $header->stock_shortage_count }} baris
                    </span>
                    @endif
                    @if ($header->scrim_stock_shortage_count > 0)
                    <span class="mx-1">·</span>
                    <span class="font-medium text-warning-600 dark:text-warning-400">
                        Stok scrim kurang: {{ $header->scrim_stock_shortage_count }} baris
                    </span>
                    @endif
                </p>
            </div>
            <div class="flex items-center gap-2">
                @can('sch-wip.export')
                <a href="{{ route('sch-wip.export', array_merge(['header' => $header->wip_id], request()->query())) }}"
                    class="inline-flex items-center gap-2 rounded-lg bg-success-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path
                            d="M3 14.5A1.5 1.5 0 0 1 4.5 13h2a.5.5 0 0 1 0 1h-2a.5.5 0 0 0-.5.5v2a.5.5 0 0 0 .5.5h11a.5.5 0 0 0 .5-.5v-2a.5.5 0 0 0-.5-.5h-2a.5.5 0 0 1 0-1h2a1.5 1.5 0 0 1 1.5 1.5v2a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 3 16.5v-2Z" />
                        <path
                            d="M10 2.5a.5.5 0 0 1 .5.5v8.793l2.146-2.147a.5.5 0 0 1 .708.708l-3 3a.5.5 0 0 1-.708 0l-3-3a.5.5 0 1 1 .708-.708L9.5 11.793V3a.5.5 0 0 1 .5-.5Z" />
                    </svg>
                    Print Excel
                </a>
                <a href="{{ route('sch-wip.pdf', array_merge(['header' => $header->wip_id], request()->query())) }}" target="_blank" rel="noopener"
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
                @if (! $header->archived_at)
                @can('sch-wip.edit')
                <a href="{{ route('sch-wip.schedule.edit', $header) }}"
                    class="inline-flex items-center gap-2 rounded-lg bg-warning-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-warning-600">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path
                            d="M19.3 3.8a2.25 2.25 0 0 0-3.18 0L5.83 14.07a2 2 0 0 0-.56.94l-1.22 4a.75.75 0 0 0 .92.92l4-1.22a2 2 0 0 0 .94-.56L20.2 7.88a2.25 2.25 0 0 0 0-3.18l-.9-.9Z"
                            stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    Buat Revisi
                </a>
                @endcan
                @endif
                @can('sch-wip.delete')
                @if ($header->archived_at)
                <form method="POST" action="{{ route('sch-wip.schedule.restore', $header) }}">
                    @csrf
                    <button type="submit"
                        class="inline-flex items-center gap-2 rounded-lg bg-success-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">
                        Pulihkan
                    </button>
                </form>
                @if ($header->can_permanently_delete)
                <form method="POST" action="{{ route('sch-wip.schedule.permanent-delete', $header) }}"
                    data-confirm-icon="warning" data-confirm-title="Hapus jadwal WIP permanen?"
                    data-confirm-text="Semua revisi dan data jadwal WIP ini akan dihapus permanen. Tindakan ini tidak dapat dibatalkan."
                    data-confirm-button-text="Ya, hapus permanen" data-confirm-color="#dc2626">
                    @csrf
                    @method('DELETE')
                    <button type="submit" aria-label="Hapus permanen jadwal WIP {{ $header->wip_id }}"
                        class="inline-flex items-center gap-2 rounded-lg bg-error-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-error-600">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m4 4v6m6-6v6" />
                        </svg>
                        Hapus Permanen
                    </button>
                </form>
                @else
                <span class="text-xs text-gray-500 dark:text-gray-400">Masih ada stok WIP aktif di warehouse, tidak
                    dapat dihapus</span>
                @endif
                @else
                <form method="POST" action="{{ route('sch-wip.schedule.archive', $header) }}"
                    data-confirm-icon="question" data-confirm-title="Arsipkan jadwal ini?"
                    data-confirm-text="Jadwal akan disembunyikan dari daftar aktif, tetapi seluruh riwayat dan data Warehouse WIP tetap tersimpan."
                    data-confirm-button-text="Ya, arsipkan" data-confirm-color="#465fff">
                    @csrf
                    @method('DELETE')
                    <button type="submit" aria-label="Arsipkan jadwal {{ $header->wip_id }}"
                        class="inline-flex items-center gap-2 rounded-lg bg-error-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-error-600">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M4 7h16M10 11v6m4-6v6M5 7l1 13h12l1-13M9 7V4h6v3" stroke="currentColor"
                                stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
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
                class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                <div class="custom-scrollbar data-table-scroll-wrapper">
                    <table class="w-full whitespace-nowrap" style="min-width: 1450px;" data-datatable
                        data-datatable-compact data-datatable-scroll>
                        <thead>
                            <tr class="border-b border-gray-100 dark:border-gray-800">
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Tipe</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">WIP Code</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Foam Code</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Foam Alt</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Type Foam</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty Foam</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Width</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Thickness</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim Width
                                    </p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim Code</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">FT</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll Alt</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Meter</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aktual (m)</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Stok Foam (m)
                                    </p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Stok Scrim (m)
                                    </p>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($header->items as $item)
                            <tr class="border-b border-gray-100 dark:border-gray-800">
                                @php
                                $actualMeter = (float) ($item->actual_meter ?? 0);
                                $targetMeter = (float) ($item->meter ?? 0);
                                $actualMeterDisplay = \App\Support\ScheduleNumberFormatter::format($actualMeter);
                                $targetMeterDisplay = rtrim(rtrim(number_format($targetMeter, 2, ',', '.'), '0'), ',');
                                $hasFoamCode = trim((string) $item->foam_code) !== ''
                                || trim((string) $item->foam_alt) !== '';
                                $foamIsShort = $stockIndicators[$item->id]['is_short'] ?? false;
                                $foamStockDisplay = $hasFoamCode
                                ? ($stockIndicators[$item->id]['display'] ?? null)
                                : null;
                                $foamStockOrder = $hasFoamCode
                                ? ($stockIndicators[$item->id]['display_order'] ?? null)
                                : null;
                                $scrimStock = $stockIndicators[$item->id]['scrim_stock'] ?? [];
                                $scrimIsShort = ($scrimStock['shortage'] ?? 0) > 0;
                                $scrimStockDisplay = $scrimStock['display'] ?? null;
                                $scrimStockOrder = $scrimStock['display_order'] ?? null;
                                @endphp
                                <td class="px-5 py-3 sm:px-6 rtl:text-right">
                                    <p class="text-theme-sm text-gray-500 dark:text-gray-400">{{ $loop->iteration }}</p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    @if ($item->isTrial())
                                    <span
                                        class="inline-flex rounded-full bg-warning-50 px-2.5 py-1 text-xs font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">TRIAL</span>
                                    @else
                                    <span
                                        class="inline-flex rounded-full bg-brand-50 px-2.5 py-1 text-xs font-medium text-brand-700 dark:bg-brand-500/10 dark:text-brand-400">REGULAR</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm font-medium text-gray-800 dark:text-white/90">
                                        {{ $item->wip_code ?? '-' }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->foam_code ?? '-'
                                        }}</p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->foam_alt ?? '-'
                                        }}</p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->type_foam ?? '-'
                                        }}</p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->qty_foam ?? '-'
                                        }}</p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->width ?? '-' }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->thickness ?? '-'
                                        }}</p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->scrim ?? '-' }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->scrim_width ??
                                        '-' }}</p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->scrim_code ??
                                        '-' }}</p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->wip_ft ?? '-' }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->roll ?? '-' }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->roll_alt ?? 0 }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->meter !== null ?
                                        $item->meter_display : '-' }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6" data-order="{{ $actualMeter }}"
                                    data-search="{{ $actualMeterDisplay }}">
                                    <span
                                        title="Aktual {{ $actualMeterDisplay }} dari target {{ $targetMeterDisplay }} m"
                                        class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium {{ $actualMeter > 0 ? ($actualMeter >= $targetMeter && $targetMeter > 0 ? 'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400' : 'bg-warning-50 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400') : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' }}">
                                        {{ $actualMeterDisplay }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 sm:px-6"
                                    data-order="{{ $foamStockOrder === null ? '' : $foamStockOrder }}"
                                    data-search="{{ $foamStockDisplay ?? '-' }}">
                                    <span title="{{ $stockIndicators[$item->id]['title'] ?? '' }}"
                                        class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium {{ $foamIsShort ? 'bg-error-50 text-error-700 dark:bg-error-500/10 dark:text-error-400' : ($foamStockDisplay === null ? 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' : 'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400') }}">
                                        {{ $foamStockDisplay ?? '-' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 sm:px-6"
                                    data-order="{{ $scrimStockOrder === null ? '' : $scrimStockOrder }}"
                                    data-search="{{ $scrimStockDisplay ?? '-' }}">
                                    <span title="{{ $scrimStock['title'] ?? '' }}"
                                        class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium {{ $scrimIsShort ? 'bg-error-50 text-error-700 dark:bg-error-500/10 dark:text-error-400' : ($scrimStockDisplay === null ? 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' : 'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400') }}">
                                        {{ $scrimStockDisplay ?? '-' }}
                                    </span>
                                </td>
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
        {{ request()->boolean('show_archived') ? 'Belum ada jadwal di arsip.' : 'Belum ada jadwal.' }}</div>
    @endforelse

    <div>{{ $headers->links() }}</div>
</div>
@endsection

@section('script')
<script>
    document.addEventListener('DOMContentLoaded', async () => {
        const error = @json(session('error'));
        const stockWarning = @json(session('stockWarning'));

        if (error) {
            await window.Swal.fire({
                icon: 'error',
                title: 'Gagal',
                text: error,
                confirmButtonText: 'Mengerti',
            });
        }

        if (!stockWarning) return;
        const content = document.createElement('div');
        content.className = 'mt-3 space-y-3 text-left';
        [
            { title: 'Foam', items: stockWarning.foam || [], code: 'foam_code' },
            { title: 'Scrim', items: stockWarning.scrim || [], code: 'scrim_code' },
        ].forEach((section) => {
            if (!section.items.length) return;
            const heading = document.createElement('h3');
            heading.className = 'font-semibold';
            heading.textContent = section.title;
            content.appendChild(heading);

            const list = document.createElement('ul');
            list.className = 'space-y-1';
            section.items.forEach((item) => {
                const entry = document.createElement('li');
                const code = item[section.code] || '-';
                const wipCode = item.wip_code || '-';
                entry.textContent = `${code} (${wipCode}) — ${item.label || '-'}`;
                list.appendChild(entry);
            });
            content.appendChild(list);
        });
        await window.Swal.fire({
            icon: 'warning',
            title: 'Jadwal tersimpan. Perubahan ini menyebabkan kekurangan stok',
            html: content,
            confirmButtonText: 'Mengerti',
        });
    });
</script>
@endsection
