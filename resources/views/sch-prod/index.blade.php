@extends('layouts.app')

@section('title', 'Schedule Produksi | Asakai Flame Laminate')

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
    @if (session('success'))
    <div class="rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400"
        role="status">
        {{ session('success') }}
    </div>
    @endif

    <form method="GET" action="{{ route('sch-prod') }}"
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
                placeholder="WIP Code, Foam Code, Customer, Model"
                class="h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:text-white/90">
        </div>
        <div class="flex items-end gap-2">
            <button type="submit"
                class="h-10 rounded-lg bg-brand-500 px-4 text-sm font-medium text-white hover:bg-brand-600">Cari</button>
            <a href="{{ route('sch-prod') }}"
                class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-4 text-sm text-gray-700 dark:border-gray-700 dark:text-gray-300">Reset</a>
        </div>
    </form>

    @forelse ($headers as $header)
    <section
        class="overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
            <div>
                <h3 class="font-medium text-gray-800 dark:text-white/90">{{ $header->schedule_date->translatedFormat('l,
                    d F Y') }} · {{ $header->shift }}</h3>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $header->prod_id }} · Revisi {{
                    $header->revisi }} · {{ $header->items->count() }} produk · Total {{
                    number_format((float) $header->items->sum('meter'), 2, ',', '.') }} m · {{
                    (int) $header->items->sum('roll') }} roll</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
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
                @if ($header->items->isNotEmpty())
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
                <form method="POST" action="{{ route('sch-prod.schedule.destroy', $header->prod_id) }}"
                    data-confirm-title="Hapus seluruh schedule?"
                    data-confirm-text="Schedule {{ $header->prod_id }} akan dihapus. Baris yang sudah memiliki aktivitas Join WIP tidak dapat dihapus."
                    data-confirm-button-text="Ya, hapus schedule">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                        class="inline-flex items-center gap-2 rounded-lg bg-error-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs transition hover:bg-error-600">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path
                                d="M14.7223 12.7585C14.7426 12.3448 14.4237 11.9929 14.01 11.9726C13.5963 11.9522 13.2444 12.2711 13.2241 12.6848L12.9999 17.2415C12.9796 17.6552 13.2985 18.0071 13.7122 18.0274C14.1259 18.0478 14.4778 17.7289 14.4981 17.3152L14.7223 12.7585Z"
                                fill="#ffffff" />
                            <path
                                d="M9.98802 11.9726C9.5743 11.9929 9.25542 12.3448 9.27577 12.7585L9.49993 17.3152C9.52028 17.7289 9.87216 18.0478 10.2859 18.0274C10.6996 18.0071 11.0185 17.6552 10.9981 17.2415L10.774 12.6848C10.7536 12.2711 10.4017 11.9522 9.98802 11.9726Z"
                                fill="#ffffff" />
                            <path fill-rule="evenodd" clip-rule="evenodd"
                                d="M10.249 2C9.00638 2 7.99902 3.00736 7.99902 4.25V5H5.5C4.25736 5 3.25 6.00736 3.25 7.25C3.25 8.28958 3.95503 9.16449 4.91303 9.42267L5.54076 19.8848C5.61205 21.0729 6.59642 22 7.78672 22H16.2113C17.4016 22 18.386 21.0729 18.4573 19.8848L19.085 9.42267C20.043 9.16449 20.748 8.28958 20.748 7.25C20.748 6.00736 19.7407 5 18.498 5H15.999V4.25C15.999 3.00736 14.9917 2 13.749 2H10.249ZM14.499 5V4.25C14.499 3.83579 14.1632 3.5 13.749 3.5H10.249C9.83481 3.5 9.49902 3.83579 9.49902 4.25V5H14.499ZM5.5 6.5C5.08579 6.5 4.75 6.83579 4.75 7.25C4.75 7.66421 5.08579 8 5.5 8H18.498C18.9123 8 19.248 7.66421 19.248 7.25C19.248 6.83579 18.9123 6.5 18.498 6.5H5.5ZM6.42037 9.5H17.5777L16.96 19.7949C16.9362 20.191 16.6081 20.5 16.2113 20.5H7.78672C7.38995 20.5 7.06183 20.191 7.03807 19.7949L6.42037 9.5Z"
                                fill="#ffffff" />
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
                    <table class="w-full whitespace-nowrap" data-datatable data-datatable-compact
                        data-datatable-wip-style data-datatable-scroll data-datatable-page-length="auto">
                        <thead>
                            <tr class="border-b border-gray-100 dark:border-gray-800">
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    No.</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Jadwal waktu</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">No. Id</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">No. Set</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Customer</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Fabric Code</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Fabric</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Color</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">FT</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Foam</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">WIP Code</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Stok WIP</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Size Foam</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Tricot</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Meter</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Roll</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Act Mtr</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Act R</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Remark</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                            $schedulePauses = [
                            ['start' => 420, 'end' => 435, 'label' => 'Asakai', 'class' => 'text-warning-600
                            dark:text-warning-400'],
                            ['start' => 435, 'end' => 450, 'label' => 'JSU', 'class' => 'text-brand-600
                            dark:text-brand-400'],
                            ['start' => 600, 'end' => 610, 'label' => 'Break', 'class' => 'text-warning-600
                            dark:text-warning-400'],
                            ['start' => 610, 'end' => 625, 'label' => 'JSU', 'class' => 'text-brand-600
                            dark:text-brand-400'],
                            ['start' => 725, 'end' => 780, 'label' => 'Ishoma', 'class' => 'text-warning-600
                            dark:text-warning-400'],
                            ['start' => 780, 'end' => 800, 'label' => 'JSU', 'class' => 'text-brand-600
                            dark:text-brand-400'],
                            ['start' => 960, 'end' => 970, 'label' => 'Break', 'class' => 'text-warning-600
                            dark:text-warning-400'],
                            ['start' => 970, 'end' => 985, 'label' => 'JSU', 'class' => 'text-brand-600
                            dark:text-brand-400'],
                            ];
                            $displayRowNumber = 3;
                            @endphp
                            @foreach ([
                            ['start' => '07:00', 'end' => '07:15', 'label' => 'Asakai', 'class' => 'text-warning-600
                            dark:text-warning-400'],
                            ['start' => '07:15', 'end' => '07:30', 'label' => 'JSU', 'class' =>
                            'text-brand-600 dark:text-brand-400'],
                            ] as $openingPause)
                            <tr class="border-b border-gray-100 dark:border-gray-800">
                                <td class="px-5 py-3 sm:px-6 rtl:text-right">{{ $loop->iteration }}</td>
                                <td class="px-3 py-3 text-sm" data-order="{{ $openingPause['start'] }}">
                                    <span class="whitespace-nowrap text-xs {{ $openingPause['class'] }}">
                                        {{ $openingPause['start'] }} – {{ $openingPause['end'] }}
                                    </span>
                                </td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                <td class="px-3 py-3 text-sm {{ $openingPause['class'] }}">{{ $openingPause['label'] }}</td>
                            </tr>
                            @endforeach
                            @foreach ($header->items as $item)
                            @php
                            $startTime = $item->start_time ? substr((string) $item->start_time, 0, 5) : null;
                            $finishTime = $item->finish_time ? substr((string) $item->finish_time, 0, 5) : null;
                            $startMinute = $startTime ? ((int) substr($startTime, 0, 2) * 60) + (int) substr($startTime,
                            3, 2) : null;
                            $finishMinute = $finishTime ? ((int) substr($finishTime, 0, 2) * 60) + (int)
                            substr($finishTime, 3, 2) : null;
                            $timeSegments = [];
                            if ($startMinute !== null && $finishMinute !== null && $finishMinute >= $startMinute) {
                            $cursorMinute = $startMinute;
                            foreach ($schedulePauses as $schedulePause) {
                            if ($schedulePause['start'] >= $finishMinute || $schedulePause['end'] <= $startMinute) {
                                continue; } if ($cursorMinute < $schedulePause['start']) {
                                $productionEnd=min($schedulePause['start'], $finishMinute); $timeSegments[]=[ 'start'=>
                                $cursorMinute,
                                'end' => $productionEnd,
                                'label' => 'Produksi',
                                'class' => 'text-gray-700 dark:text-gray-300',
                                ];
                                }
                                $pauseStart = max($startMinute, $schedulePause['start']);
                                $pauseEnd = min($finishMinute, $schedulePause['end']);
                                if ($pauseStart < $pauseEnd) { $timeSegments[]=[ 'start'=> $pauseStart,
                                    'end' => $pauseEnd,
                                    'label' => $schedulePause['label'],
                                    'class' => $schedulePause['class'],
                                    ];
                                    $cursorMinute = $pauseEnd;
                                    }
                                    }
                                    if ($cursorMinute < $finishMinute) { $timeSegments[]=[ 'start'=> $cursorMinute,
                                        'end' => $finishMinute,
                                        'label' => 'Produksi',
                                        'class' => 'text-gray-700 dark:text-gray-300',
                                        ];
                                        }
                                        }
                                        if ($timeSegments === []) {
                                        $timeSegments[] = [
                                        'start' => null,
                                        'end' => null,
                                        'label' => null,
                                        'class' => 'text-gray-700 dark:text-gray-300',
                                        ];
                                        }
                                        @endphp
                                        @foreach ($timeSegments as $timeSegment)
                                        <tr class="border-b border-gray-100 dark:border-gray-800">
                                            <td class="px-5 py-3 sm:px-6 rtl:text-right">{{ $displayRowNumber++ }}</td>
                                            <td class="px-3 py-3 text-sm" data-order="{{ $timeSegment['start'] }}">
                                                @if ($timeSegment['start'] !== null)
                                                <span class="whitespace-nowrap text-xs {{ $timeSegment['class'] }}">
                                                    {{ sprintf('%02d:%02d', intdiv($timeSegment['start'], 60),
                                                    $timeSegment['start'] % 60) }}
                                                    – {{ sprintf('%02d:%02d', intdiv($timeSegment['end'], 60),
                                                    $timeSegment['end'] % 60) }}
                                                </span>
                                                @elseif ($item->time_status === 'needs_reschedule')
                                                <span class="font-medium text-error-600 dark:text-error-400">Perlu
                                                    penjadwalan ulang</span>
                                                @else
                                                <span class="text-warning-600 dark:text-warning-400">Jam belum dapat
                                                    dihitung</span>
                                                @endif
                                            </td>
                                            @if ($timeSegment['label'] === 'Produksi')
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->id_barang }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->no_setting }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->customer }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->fabric_code }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->fabric }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->color }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{ $item->ft
                                                }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->foam }}</td>
                                            <td class="px-3 py-3 text-sm font-medium text-gray-800 dark:text-white/90">
                                                {{ $item->wip_code ?: '—' }}
                                                @if (! $item->wip_code)
                                                <span class="block text-xs text-warning-600 dark:text-warning-400">WIP
                                                    Code belum
                                                    diisi</span>
                                                @endif
                                            </td>
                                            <td class="px-3 py-3 text-sm"
                                                title="{{ $item->joinWip ? ($stockIndicators[$item->joinWip->id]['tooltip'] ?? '') : '' }}">
                                                @if (! $item->wip_code)
                                                <span
                                                    class="rounded-full bg-gray-100 px-2.5 py-1 text-xs text-gray-600 dark:bg-gray-800 dark:text-gray-300">WIP
                                                    belum diisi</span>
                                                @elseif (($item->joinWip ?
                                                ($stockIndicators[$item->joinWip->id]['state'] ?? '') : '') ===
                                                'complete')
                                                <span class="text-gray-500">-</span>
                                                @elseif (in_array($item->joinWip ?
                                                ($stockIndicators[$item->joinWip->id]['state'] ?? '') :
                                                '', ['shortage', 'empty'], true))
                                                <span
                                                    class="rounded-full bg-error-50 px-2.5 py-1 text-xs font-medium text-error-700 dark:bg-error-500/10 dark:text-error-400">{{
                                                    $item->joinWip ? ($stockIndicators[$item->joinWip->id]['status'] ??
                                                    'Belum ada stok') :
                                                    'Belum ada stok' }}</span>
                                                @else
                                                <span
                                                    class="rounded-full bg-success-50 px-2.5 py-1 text-xs font-medium text-success-700 dark:bg-success-500/10 dark:text-success-400">{{
                                                    $item->joinWip ? ($stockIndicators[$item->joinWip->id]['status'] ??
                                                    'Cukup') : 'Cukup'
                                                    }}</span>
                                                @endif
                                            </td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->size_foam }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->tricot }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->meter }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->roll }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->actual_meter }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->actual_roll }}</td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">{{
                                                $item->remark }}</td>
                                            @else
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300"></td>
                                            <td class="px-3 py-3 text-sm {{ $timeSegment['class'] }}">{{ $timeSegment['label'] }}</td>
                                                @endif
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
        Belum ada Schedule Produksi.</div>
    @endforelse
    {{ $headers->links() }}
</div>
@endsection