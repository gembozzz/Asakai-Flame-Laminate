@extends('layouts.app')

@section('title', 'Schedule WIP | Asakai Flame Laminate')

@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Wip Schedule</h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Jadwal Wip dikelompokkan berdasarkan tanggal.</p>
    </div>
    @can('sch-wip.create')
    <a href="{{ route('sch-wip.create') }}"
        class="inline-flex items-center gap-2 rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-600">
        <span aria-hidden="true">+</span> Buat Jadwal
    </a>
    @endcan
</div>

<div class="space-y-5">
    @if (session('success'))
    <div class="rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400"
        role="status">
        {{ session('success') }}
    </div>
    @endif

    <section class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] sm:p-6">
        <x-date-filter :action="route('sch-wip.index', request()->only('contains_trial'))" />
    </section>

    <form method="GET" action="{{ route('sch-wip.index') }}" class="flex items-center gap-3">
        @if (request('start_date'))
        <input type="hidden" name="start_date" value="{{ request('start_date') }}">
        @endif
        @if (request('end_date'))
        <input type="hidden" name="end_date" value="{{ request('end_date') }}">
        @endif
        <label for="trial-filter" class="text-sm font-medium text-gray-700 dark:text-gray-300">Tipe WIP</label>
        <select id="trial-filter" name="contains_trial" onchange="this.form.submit()"
            class="h-10 rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
            <option value="">Semua Jadwal</option>
            <option value="1" @selected(request('contains_trial')==='1' )>Mengandung TRIAL</option>
        </select>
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
                    <span class="mx-1">·</span>
                    {{ $header->items_count }} WIP
                    @if ($header->trial_items_count > 0)
                    ({{ $header->trial_items_count }} TRIAL)
                    @endif
                    <span class="mx-1">·</span> Total roll: {{ $header->items_sum_roll ?? 0 }}
                    <span class="mx-1">·</span> Total meter: {{ rtrim(rtrim(number_format((float)
                    ($header->items_sum_meter ?? 0), 3, '.', ''), '0'), '.') ?: '0' }}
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
                @can('sch-wip.edit')
                <a href="{{ route('sch-wip.schedule.edit', $header) }}"
                    class="inline-flex items-center gap-2 rounded-lg bg-warning-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-warning-600">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path
                            d="M19.3 3.8a2.25 2.25 0 0 0-3.18 0L5.83 14.07a2 2 0 0 0-.56.94l-1.22 4a.75.75 0 0 0 .92.92l4-1.22a2 2 0 0 0 .94-.56L20.2 7.88a2.25 2.25 0 0 0 0-3.18l-.9-.9Z"
                            stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    Edit Jadwal
                </a>
                @endcan
                @can('sch-wip.delete')
                <form method="POST" action="{{ route('sch-wip.schedule.destroy', $header) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" aria-label="Hapus jadwal {{ $header->wip_id }}"
                        class="inline-flex items-center gap-2 rounded-lg bg-error-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-error-600">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M4 7h16M10 11v6m4-6v6M5 7l1 13h12l1-13M9 7V4h6v3" stroke="currentColor"
                                stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        Hapus Jadwal
                    </button>
                </form>
                @endcan
            </div>
        </div>
        <div class="px-5 pb-5 sm:px-6 sm:pb-6">
            <div
                class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                <div class="custom-scrollbar data-table-scroll-wrapper">
                    <table class="w-full whitespace-nowrap" style="min-width: 1400px;" data-datatable
                        data-datatable-scroll>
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
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">FT</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Meter</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aktual</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Keterangan</p>
                                </th>
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Status</p>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($header->items as $item)
                            <tr class="border-b border-gray-100 dark:border-gray-800">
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
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->wip_ft ?? '-' }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->roll ?? '-' }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->meter !== null ?
                                        $item->meter_display : '-' }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ ($item->actual_roll ??
                                        0) > 0 ? $item->actual_meter_display : ($item->actual !== null ?
                                        $item->actual_display : '-') }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">{{ $item->keterangan ??
                                        '-' }}</p>
                                </td>
                                <td class="px-5 py-3 sm:px-6">
                                    @if ($item->status === 'Selesai')
                                    <span
                                        class="inline-flex rounded-full bg-success-50 px-2.5 py-1 text-xs font-medium text-success-700 dark:bg-success-500/10 dark:text-success-400">Selesai</span>
                                    @elseif ($item->status === 'Sedang jalan')
                                    <span
                                        class="inline-flex rounded-full bg-warning-50 px-2.5 py-1 text-xs font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">Sedang
                                        jalan</span>
                                    @else
                                    <span
                                        class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300">Belum
                                        jalan</span>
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
        class="rounded-2xl border border-gray-200 bg-white px-5 py-10 text-center text-sm text-gray-500 dark:border-gray-800 dark:bg-white/[0.03] dark:text-gray-400">
        Belum ada jadwal.
    </div>
    @endforelse

    <div>{{ $headers->links() }}</div>
</div>
@endsection