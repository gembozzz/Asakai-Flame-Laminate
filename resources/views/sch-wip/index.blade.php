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
    <section class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] sm:p-6">
        <x-date-filter :action="route('sch-wip.index', request()->only('contains_trial', 'show_archived'))" />
    </section>

    <form method="GET" action="{{ route('sch-wip.index') }}" class="flex flex-wrap items-center gap-3">
        @if (request('start_date'))
        <input type="hidden" name="start_date" value="{{ request('start_date') }}">
        @endif
        @if (request('end_date'))
        <input type="hidden" name="end_date" value="{{ request('end_date') }}">
        @endif
        <div class="flex items-center gap-3">
            <label for="trial-filter" class="text-sm font-medium text-gray-700 dark:text-gray-300">Tipe WIP</label>
            <select id="trial-filter" name="contains_trial" onchange="this.form.submit()" style="width: 12rem"
                class="h-10 rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                <option value="">Semua Jadwal</option>
                <option value="1" @selected(request('contains_trial')==='1' )>Mengandung TRIAL</option>
            </select>
        </div>
        <div class="flex items-center gap-3">
            <label for="schedule-status-filter" class="text-sm font-medium text-gray-700 dark:text-gray-300">Status
                Jadwal</label>
            <select id="schedule-status-filter" name="show_archived" onchange="this.form.submit()" style="width: 12rem"
                class="h-10 rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                <option value="0" @selected(!request()->boolean('show_archived'))>Jadwal aktif</option>
                <option value="1" @selected(request()->boolean('show_archived'))>Arsip</option>
            </select>
        </div>
    </form>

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
                <a href="{{ route('sch-wip.export', $header) }}"
                    class="inline-flex items-center gap-2 rounded-lg bg-success-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path
                            d="M3 14.5A1.5 1.5 0 0 1 4.5 13h2a.5.5 0 0 1 0 1h-2a.5.5 0 0 0-.5.5v2a.5.5 0 0 0 .5.5h11a.5.5 0 0 0 .5-.5v-2a.5.5 0 0 0-.5-.5h-2a.5.5 0 0 1 0-1h2a1.5 1.5 0 0 1 1.5 1.5v2a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 3 16.5v-2Z" />
                        <path
                            d="M10 2.5a.5.5 0 0 1 .5.5v8.793l2.146-2.147a.5.5 0 0 1 .708.708l-3 3a.5.5 0 0 1-.708 0l-3-3a.5.5 0 1 1 .708-.708L9.5 11.793V3a.5.5 0 0 1 .5-.5Z" />
                    </svg>
                    Print Excel
                </a>
                <a href="{{ route('sch-wip.pdf', $header) }}" target="_blank" rel="noopener"
                    class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-gray-50 px-4 py-2 text-sm font-medium text-gray-700 shadow-theme-xs transition hover:bg-gray-100 dark:border-gray-500 dark:bg-gray-700 dark:text-white dark:hover:bg-gray-600">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path
                            d="M5 2.5A1.5 1.5 0 0 0 3.5 4v12A1.5 1.5 0 0 0 5 17.5h10a1.5 1.5 0 0 0 1.5-1.5V7l-4.5-4.5H5Zm6.5 1.75L14.75 7.5H12a.5.5 0 0 1-.5-.5V4.25ZM5 4h5v3a1.5 1.5 0 0 0 1.5 1.5h3.5V16H5V4Z" />
                        <path
                            d="M6.5 11a.5.5 0 0 1 .5-.5h6a.5.5 0 0 1 0 1H7a.5.5 0 0 1-.5-.5Zm0 2.5A.5.5 0 0 1 7 13h6a.5.5 0 0 1 0 1H7a.5.5 0 0 1-.5-.5Z" />
                    </svg>
                    Print PDF
                </a>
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
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Status /
                                        Aktual</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Stok Foam</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Stok Scrim</p>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($header->items as $item)
                            <tr class="border-b border-gray-100 dark:border-gray-800">
                                @php
                                $actualMeter = (float) ($item->actual_meter ?? 0);
                                $targetMeter = (float) ($item->meter ?? 0);
                                $actualMeterDisplay = rtrim(rtrim(number_format($actualMeter, 2, ',', '.'), '0'), ',');
                                $targetMeterDisplay = rtrim(rtrim(number_format($targetMeter, 2, ',', '.'), '0'), ',');
                                $hasActual = $item->isTrial()
                                ? $actualMeter > 0
                                : (int) ($item->actual_roll ?? 0) > 0;
                                $targetReached = $item->isTrial()
                                ? ($targetMeter > 0 && $actualMeter >= $targetMeter)
                                : ((int) ($item->roll ?? 0) > 0 && (int) ($item->actual_roll ?? 0) >= (int)
                                $item->roll);
                                $statusTooltip = match ($item->status) {
                                'Selesai' => 'Selesai',
                                'Sedang jalan' => 'Berjalan',
                                default => 'Belum mulai',
                                };
                                $actualRoll = (int) ($item->actual_roll ?? 0);
                                $actualRollAlt = (int) ($item->actual_roll_alt ?? 0);
                                $targetRoll = (int) ($item->roll ?? 0);
                                $targetRollAlt = (int) ($item->roll_alt ?? 0);
                                $statusTooltip .= ' · Utama '.max($actualRoll - $actualRollAlt, 0).'/'.max($targetRoll -
                                $targetRollAlt, 0)
                                .' roll, Alt '.$actualRollAlt.'/'.$targetRollAlt.' roll';
                                $statusBadgeText = $hasActual ? $actualMeterDisplay.' m' : 'Belum jalan';
                                $statusBadgeClass = ! $hasActual
                                ? 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300'
                                : ($targetReached
                                ? 'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400'
                                : 'bg-warning-50 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400');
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
                                    data-search="{{ $statusTooltip }} {{ $statusBadgeText }}">
                                    <span
                                        title="{{ $statusTooltip }} · Aktual {{ $actualMeterDisplay }} dari target {{ $targetMeterDisplay }} m"
                                        class="inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium {{ $statusBadgeClass }}">
                                        {{ $statusBadgeText }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    @if (($stockIndicators[$item->id]['state'] ?? 'finished') === 'finished')
                                    <span class="text-theme-sm text-gray-500 dark:text-gray-400">-</span>
                                    @elseif (($stockIndicators[$item->id]['state'] ?? '') === 'sufficient')
                                    <span title="{{ $stockIndicators[$item->id]['title'] }}"
                                        class="inline-flex whitespace-nowrap rounded-full bg-success-50 px-2.5 py-1 text-xs font-medium text-success-700 dark:bg-success-500/10 dark:text-success-400">
                                        {{ $stockIndicators[$item->id]['label'] }}
                                    </span>
                                    @elseif (($stockIndicators[$item->id]['state'] ?? '') === 'sufficient_alt')
                                    <span title="{{ $stockIndicators[$item->id]['title'] }}"
                                        class="inline-flex whitespace-nowrap rounded-full bg-warning-50 px-2.5 py-1 text-xs font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">
                                        {{ $stockIndicators[$item->id]['label'] }}
                                    </span>
                                    @elseif (($stockIndicators[$item->id]['state'] ?? '') === 'shortage')
                                    <span title="{{ $stockIndicators[$item->id]['title'] }}"
                                        class="inline-flex whitespace-nowrap rounded-full bg-error-50 px-2.5 py-1 text-xs font-medium text-error-700 dark:bg-error-500/10 dark:text-error-400">
                                        {{ $stockIndicators[$item->id]['label'] }}
                                    </span>
                                    @elseif (($stockIndicators[$item->id]['state'] ?? '') === 'no_stock')
                                    <span title="{{ $stockIndicators[$item->id]['title'] }}"
                                        class="inline-flex whitespace-nowrap rounded-full bg-error-50 px-2.5 py-1 text-xs font-medium text-error-700 dark:bg-error-500/10 dark:text-error-400">
                                        {{ $stockIndicators[$item->id]['label'] }}
                                    </span>
                                    @else
                                    <span title="{{ $stockIndicators[$item->id]['title'] ?? '' }}"
                                        class="inline-flex whitespace-nowrap rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                                        {{ $stockIndicators[$item->id]['label'] ?? 'Roll belum diisi' }}
                                    </span>
                                    @endif
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    @php($scrimStock = $stockIndicators[$item->id]['scrim_stock'] ?? [])
                                    @if (($scrimStock['state'] ?? '') === 'finished')
                                    <span class="text-theme-sm text-gray-500 dark:text-gray-400">-</span>
                                    @elseif (($scrimStock['state'] ?? '') === 'sufficient')
                                    <span title="{{ $scrimStock['title'] ?? '' }}"
                                        class="inline-flex whitespace-nowrap rounded-full bg-success-50 px-2.5 py-1 text-xs font-medium text-success-700 dark:bg-success-500/10 dark:text-success-400">{{
                                        $scrimStock['label'] }}</span>
                                    @elseif (in_array(($scrimStock['state'] ?? ''), ['shortage', 'no_stock'], true))
                                    <span title="{{ $scrimStock['title'] ?? '' }}"
                                        class="inline-flex whitespace-nowrap rounded-full bg-error-50 px-2.5 py-1 text-xs font-medium text-error-700 dark:bg-error-500/10 dark:text-error-400">{{
                                        $scrimStock['label'] }}</span>
                                    @elseif (($scrimStock['state'] ?? '') === 'missing')
                                    <span
                                        class="inline-flex whitespace-nowrap rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{
                                        $scrimStock['label'] }}</span>
                                    @else
                                    <span class="text-theme-sm text-gray-500 dark:text-gray-400">-</span>
                                    @endif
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
        const list = document.createElement('ul');
        list.className = 'mt-3 space-y-1 text-left';
        stockWarning.items.forEach((item) => {
            const entry = document.createElement('li');
            entry.textContent = `${item.foam_code} (${item.wip_code || 'WIP'}) — ${item.label}`;
            list.appendChild(entry);
        });
        await window.Swal.fire({
            icon: 'warning',
            title: 'Jadwal tersimpan, stok foam kurang',
            html: list,
            confirmButtonText: 'Mengerti',
        });
    });
</script>
@endsection