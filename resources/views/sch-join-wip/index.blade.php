@extends('layouts.app')

@section('title', 'Schedule Join WIP | Asakai Flame Laminate')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Schedule Join WIP</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Jadwal WIP untuk proses Join WIP, diturunkan dari Schedule
        Produksi.</p>
</div>

<div class="space-y-5">
    <form method="GET" action="{{ route('sch-join-wip.index') }}"
        class="grid gap-3 rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03] sm:grid-cols-2 lg:grid-cols-5">
        <div>
            <label for="start_date" class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-400">Dari
                tanggal</label>
            <input id="start_date" type="text" name="start_date" value="{{ $filters['start_date'] ?? '' }}"
                autocomplete="off" placeholder="YYYY-MM-DD" data-date-filter="start_date"
                class="h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </div>
        <div>
            <label for="end_date" class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-400">Sampai
                tanggal</label>
            <input id="end_date" type="text" name="end_date" value="{{ $filters['end_date'] ?? '' }}" autocomplete="off"
                placeholder="YYYY-MM-DD" data-date-filter="end_date"
                class="h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </div>
        <div class="lg:col-span-2">
            <label for="search" class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-400">Cari</label>
            <input id="search" type="search" name="search" value="{{ $filters['search'] ?? '' }}"
                placeholder="WIP Code, Foam Code, Scrim Code"
                class="h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </div>
        <div class="flex items-end gap-2">
            <button type="submit"
                class="h-10 rounded-lg bg-brand-500 px-4 text-sm font-medium text-white hover:bg-brand-600">Cari</button>
            <a href="{{ route('sch-join-wip.index') }}"
                class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-4 text-sm text-gray-700 dark:border-gray-700 dark:text-gray-300">Reset</a>
        </div>
    </form>

    @forelse ($headers->groupBy(fn ($header) => $header->schedule_date->toDateString()) as $date => $dateHeaders)
    <section
        class="overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
            <div>
                <h3 class="font-medium text-gray-800 dark:text-white/90">{{
                    \Illuminate\Support\Carbon::parse($date)->translatedFormat('l, d F Y') }}</h3>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $dateHeaders->sum(fn ($header) =>
                    $header->items->count()) }} baris Join WIP</p>
                @foreach ($dateHeaders as $header)
                <div class="mt-2 inline-flex items-center gap-2 pr-3">
                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ $header->shift }} · Revisi {{ $header->revisi }} · {{ \App\Support\ScheduleCode::toJoinWip($header->prod_id) }}</span>
                </div>
                @endforeach
            </div>
            @can('sch-join-wip.export')
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('sch-join-wip.export', array_merge(['start_date' => $date, 'end_date' => $date], request()->only('search'))) }}"
                    class="inline-flex items-center gap-2 rounded-lg bg-success-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-success-600">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path
                            d="M3 14.5A1.5 1.5 0 0 1 4.5 13h2a.5.5 0 0 1 0 1h-2a.5.5 0 0 0-.5.5v2a.5.5 0 0 0 .5.5h11a.5.5 0 0 0 .5-.5v-2a.5.5 0 0 0-.5-.5h-2a.5.5 0 0 1 0-1h2a1.5 1.5 0 0 1 1.5 1.5v2a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 3 16.5v-2Z" />
                        <path
                            d="M10 2.5a.5.5 0 0 1 .5.5v8.793l2.146-2.147a.5.5 0 0 1 .708.708l-3 3a.5.5 0 0 1-.708 0l-3-3a.5.5 0 1 1 .708-.708L9.5 11.793V3a.5.5 0 0 1 .5-.5Z" />
                    </svg>
                    Download Excel
                </a>
                <a href="{{ route('sch-join-wip.pdf', array_merge(['start_date' => $date, 'end_date' => $date], request()->only('search'))) }}"
                    target="_blank" rel="noopener"
                    class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-gray-50 px-4 py-2 text-sm font-medium text-gray-700 shadow-theme-xs transition hover:bg-gray-100 dark:border-gray-500 dark:bg-gray-700 dark:text-white dark:hover:bg-gray-600">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path
                            d="M5 2.5A1.5 1.5 0 0 0 3.5 4v12A1.5 1.5 0 0 0 5 17.5h10a1.5 1.5 0 0 0 1.5-1.5V7l-4.5-4.5H5Zm6.5 1.75L14.75 7.5H12a.5.5 0 0 1-.5-.5V4.25ZM5 4h5v3a1.5 1.5 0 0 0 1.5 1.5h3.5V16H5V4Z" />
                        <path
                            d="M6.5 11a.5.5 0 0 1 .5-.5h6a.5.5 0 0 1 0 1H7a.5.5 0 0 1-.5-.5Zm0 2.5A.5.5 0 0 1 7 13h6a.5.5 0 0 1 0 1H7a.5.5 0 0 1-.5-.5Z" />
                    </svg>
                    Print PDF
                </a>
            </div>
            @endcan
        </div>
        <div class="px-5 pb-5 sm:px-6 sm:pb-6">
            <div
                class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                <div class="custom-scrollbar data-table-scroll-wrapper">
                    <table class="w-full whitespace-nowrap" style="min-width: 1300px;" data-datatable
                        data-datatable-compact
                        data-datatable-wip-style
                        data-datatable-scroll>
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                            No.</th>
                        <th class="px-3 py-3 text-xs font-medium text-gray-500">WIP Code</th>
                        <th class="px-3 py-3 text-xs font-medium text-gray-500">Foam Code</th>
                        <th class="px-3 py-3 text-xs font-medium text-gray-500">Type Foam</th>
                        <th class="px-3 py-3 text-xs font-medium text-gray-500">Width</th>
                        <th class="px-3 py-3 text-xs font-medium text-gray-500">Thickness</th>
                        <th class="px-3 py-3 text-xs font-medium text-gray-500">Scrim</th>
                        <th class="px-3 py-3 text-xs font-medium text-gray-500">Scrim Code</th>
                        <th class="px-3 py-3 text-xs font-medium text-gray-500">Scrim Width</th>
                        <th class="px-3 py-3 text-xs font-medium text-gray-500">FT</th>
                        <th class="px-3 py-3 text-xs font-medium text-gray-500">Roll</th>
                        <th class="px-3 py-3 text-xs font-medium text-gray-500">Meter</th>
                        <th class="px-3 py-3 text-xs font-medium text-gray-500">Status / Aktual</th>
                        <th class="px-3 py-3 text-xs font-medium text-gray-500">Stok WIP</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($dateHeaders as $header)
                    @foreach ($header->items as $joinWip)
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <td class="px-5 py-3 sm:px-6 rtl:text-right">
                            {{ $joinWip->no_urut }}</td>
                        <td class="px-3 py-3 text-sm font-medium text-gray-800 dark:text-white/90"
                            title="{{ collect($joinWip->getAttribute('presentation_source_details') ?? [])->map(fn ($source) => ($source['id_barang'] ?? 'ID?').' · '.($source['meter'] ?? 0).' m / '.($source['roll'] ?? 0).' roll')->implode(' | ') }}">
                            {{ $joinWip->wip_code }}
                            @if ((int) $joinWip->getAttribute('presentation_source_count') > 1)
                            <span class="block text-xs font-normal text-gray-500 dark:text-gray-400">{{ $joinWip->getAttribute('presentation_source_count') }} baris produksi</span>
                            @endif
                            <span class="block text-xs font-normal text-gray-500 dark:text-gray-400">{{ $header->shift
                                }} · Revisi {{ $header->revisi }}</span>
                            @if ($joinWip->getAttribute('presentation_specification_conflict'))
                            <span class="block text-xs text-warning-600 dark:text-warning-400">Spesifikasi sumber berbeda</span>
                            @endif
                            @unless ($joinWip->hasCompleteSpecification())
                            <span class="block text-xs text-warning-600 dark:text-warning-400">Spesifikasi belum
                                lengkap</span>
                            @endunless
                        </td>
                        <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{ $joinWip->foam_code }}</td>
                        <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{ $joinWip->type_foam }}</td>
                        <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{ $joinWip->width }}</td>
                        <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{ $joinWip->thickness }}</td>
                        <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{ $joinWip->scrim }}</td>
                        <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{ $joinWip->scrim_code }}</td>
                        <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{ $joinWip->scrim_width }}</td>
                        <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{ $joinWip->wip_ft }}</td>
                        <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">
                            {{ $joinWip->roll }}
                        </td>
                        <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{ $joinWip->meter }}</td>
                        <td class="px-3 py-3 text-sm">
                            @if ($joinWip->scheduleStatus() === 'Belum jalan')
                            <span
                                class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-300">Belum
                                jalan</span>
                            @elseif ($joinWip->scheduleStatus() === 'Selesai')
                            <span
                                class="rounded-full bg-success-50 px-2.5 py-1 text-xs font-medium text-success-700 dark:bg-success-500/10 dark:text-success-400">Selesai</span>
                            @else
                            <span
                                class="rounded-full bg-warning-50 px-2.5 py-1 text-xs font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">{{
                                $joinWip->scheduleStatus() }}</span>
                            @endif
                        </td>
                        <td class="px-3 py-3 text-sm" title="{{ $stockIndicators[$joinWip->id]['tooltip'] ?? '' }}">
                            @if (($stockIndicators[$joinWip->id]['state'] ?? '') === 'empty')
                            <span
                                class="rounded-full bg-gray-100 px-2.5 py-1 text-xs text-gray-600 dark:bg-gray-800 dark:text-gray-300">WIP
                                belum diisi</span>
                            @elseif (($stockIndicators[$joinWip->id]['state'] ?? '') === 'complete')
                            <span class="text-gray-500">-</span>
                            @elseif (in_array($stockIndicators[$joinWip->id]['state'] ?? '', ['shortage', 'empty'],
                            true))
                            <span
                                class="rounded-full bg-error-50 px-2.5 py-1 text-xs font-medium text-error-700 dark:bg-error-500/10 dark:text-error-400">{{
                                $stockIndicators[$joinWip->id]['status'] ?? 'Belum ada stok' }}</span>
                            @else
                            <span
                                class="rounded-full bg-success-50 px-2.5 py-1 text-xs font-medium text-success-700 dark:bg-success-500/10 dark:text-success-400">{{
                                $stockIndicators[$joinWip->id]['status'] ?? 'Cukup' }}</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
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
        Belum ada Schedule Join WIP untuk filter ini.</div>
    @endforelse
    {{ $headers->links() }}
</div>
@endsection