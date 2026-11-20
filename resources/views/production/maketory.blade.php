@extends('layouts.app')

@section('title', 'Maketory | Asakai Flame Laminate')

@section('content')
<div class="mx-auto min-w-0 max-w-7xl">
    <div class="flex flex-wrap items-center justify-between gap-3 pb-6">
        <h1 class="text-xl font-semibold text-gray-800 dark:text-white/90">Maketory</h1>
        <nav aria-label="Breadcrumb">
            <ol class="flex items-center gap-1.5">
                <li class="text-sm text-gray-500 dark:text-gray-400">Production</li>
                <li aria-hidden="true">
                    <svg class="stroke-current rtl:rotate-180" width="17" height="16" viewBox="0 0 17 16" fill="none">
                        <path d="M6.0765 12.667L10.2432 8.50033L6.0765 4.33366" stroke="" stroke-width="1.2"
                            stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </li>
                <li class="text-sm text-gray-800 dark:text-white/90" aria-current="page">Maketory</li>
            </ol>
        </nav>
    </div>

    <div id="maketory-app"
        class="grid min-w-0 grid-cols-1 items-stretch gap-6 lg:grid-cols-2"
        data-scan-url="{{ route('maketory.scan') }}"
        data-stats-url="{{ route('maketory.stats') }}">
        <section id="maketory-scanner-area"
            class="h-full min-w-0 space-y-5 rounded-2xl border border-gray-200 bg-white p-6 dark:border-gray-800 dark:bg-white/[0.03]">
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400"
                    aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none">
                        <path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 14h2v6h-2zM14 18h2v2h-2z"
                            stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" />
                    </svg>
                </span>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Scan Finish Good</h2>
            </div>

            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <label for="maketory-scan-date" class="text-sm font-medium text-gray-700 dark:text-gray-300">
                        Tanggal Schedule
                    </label>
                    <span id="maketory-not-today"
                        class="hidden rounded-full border border-warning-200 bg-warning-50 px-2.5 py-1 text-xs font-medium text-warning-700 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-400">
                        Bukan hari ini
                    </span>
                </div>
                <div class="flex min-w-0 gap-2">
                    <div id="maketory-date-picker-wrapper" class="relative min-w-0 flex-1">
                        <input id="maketory-scan-date" type="text"
                            value="{{ \Illuminate\Support\Carbon::parse($stats['production_date'])->locale('id')->translatedFormat('d M Y') }}"
                            data-date-value="{{ $stats['production_date'] }}" data-max-date="{{ $stats['production_date'] }}"
                            class="h-11 w-full rounded-lg border border-gray-300 bg-white pl-3 pr-10 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-4 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
                            aria-label="Tanggal Schedule" autocomplete="off">
                        <svg class="pointer-events-none absolute right-3 top-1/2 h-5 w-5 -translate-y-1/2 text-gray-500 dark:text-gray-400"
                            viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <rect x="3.5" y="5" width="17" height="16" rx="2.5" stroke="currentColor" stroke-width="1.5" />
                            <path d="M7.5 3.5v3M16.5 3.5v3M3.5 9.5h17" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                        </svg>
                    </div>
                    <button id="maketory-today-button" type="button"
                        class="inline-flex h-11 min-w-[92px] shrink-0 items-center justify-center rounded-lg border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 shadow-theme-xs transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                        Hari ini
                    </button>
                </div>
            </div>

            <div class="border-t border-gray-100 dark:border-gray-800" aria-hidden="true"></div>

            <form id="maketory-scan-form" class="space-y-2">
                <input type="hidden" name="_token" value="{{ csrf_token() }}">
                <label for="maketory-barcode" class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                    Scan QR Finish Good
                </label>
                <div class="relative min-w-0">
                    <svg class="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-brand-600 dark:text-brand-400"
                        viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 14h2v6h-2zM14 18h2v2h-2z"
                            stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" />
                    </svg>
                    <input id="maketory-barcode" name="barcode" type="text" autofocus autocomplete="off" spellcheck="false"
                        class="h-14 w-full min-w-0 rounded-xl border border-gray-300 bg-transparent py-3 pl-12 pr-36 text-sm font-semibold text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-4 focus:ring-brand-500/10 dark:border-gray-700 dark:text-white/90 dark:placeholder:text-gray-500"
                        placeholder="Arahkan scanner ke label QR" aria-describedby="maketory-scan-help maketory-scan-error">
                    <span id="maketory-scan-status"
                        class="pointer-events-none absolute right-3 top-1/2 inline-flex -translate-y-1/2 items-center gap-1.5 rounded-full bg-gray-50 px-2.5 py-1.5 text-xs font-medium text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                        <span id="maketory-scan-status-dot" class="h-2 w-2 rounded-full bg-gray-400"></span>
                        <span id="maketory-scan-status-text">Klik untuk scan</span>
                    </span>
                </div>
                <p id="maketory-scan-help" class="text-xs text-gray-500 dark:text-gray-400">
                    Arahkan scanner ke label QR, lalu otomatis tersimpan.
                </p>
            </form>

            <p id="maketory-scan-error" class="min-h-5 text-sm text-error-600 dark:text-error-400"
                role="status" aria-live="polite"></p>
            <div class="border-t border-gray-100 pt-4 dark:border-gray-800" aria-live="polite">
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Scan terakhir</p>
                <p id="maketory-last-scan" class="mt-1 break-words text-sm font-medium text-gray-800 dark:text-white/90">
                    <span class="text-gray-400 dark:text-gray-500">Belum ada scan</span>
                </p>
            </div>
        </section>

        <section id="maketory-records-card" data-production-date="{{ $stats['production_date'] }}"
            class="flex h-full min-w-0 flex-col rounded-2xl border border-gray-200 bg-white p-6 dark:border-gray-800 dark:bg-white/[0.03]">
            <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400"
                        aria-hidden="true">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none">
                            <path d="M4 19V5m0 14h16M8 15v-4m4 4V7m4 8v-6m4 6V4" stroke="currentColor"
                                stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </span>
                    <h2 class="truncate text-base font-semibold text-gray-800 dark:text-white/90">Production Records</h2>
                </div>
                <span id="maketory-records-date" class="text-sm font-medium tabular-nums text-gray-500 dark:text-gray-400">
                    {{ \Illuminate\Support\Carbon::parse($stats['production_date'])->locale('id')->translatedFormat('d M Y') }}
                </span>
            </div>

            <div id="maketory-metrics" class="flex min-h-0 flex-1 flex-col justify-center gap-6"
                aria-live="polite" aria-atomic="false">
                <div id="maketory-metric-tiles" class="grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="h-full min-w-0 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-800 dark:bg-gray-800">
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Schedule</p>
                        <div class="mt-2 flex min-w-0 items-baseline">
                            <span id="maketory-schedule"
                                class="break-all text-3xl font-bold tabular-nums text-gray-800 dark:text-white/90"
                                data-value="{{ $stats['schedule'] }}">{{ rtrim(rtrim(number_format($stats['schedule'], 2, ',', '.'), '0'), ',') }}</span>
                            <span class="ml-1 shrink-0 text-sm text-gray-500 dark:text-gray-400">M</span>
                        </div>
                    </div>
                    <div class="h-full min-w-0 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-800 dark:bg-gray-800">
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Actual</p>
                        <div class="mt-2 flex min-w-0 items-baseline">
                            <span id="maketory-actual"
                                class="break-all text-3xl font-bold tabular-nums text-brand-600 dark:text-brand-400"
                                data-value="{{ $stats['actual'] }}">{{ rtrim(rtrim(number_format($stats['actual'], 2, ',', '.'), '0'), ',') }}</span>
                            <span class="ml-1 shrink-0 text-sm text-gray-500 dark:text-gray-400">M</span>
                        </div>
                    </div>
                    <div id="maketory-achievement-tile" class="h-full min-w-0 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-800 dark:bg-gray-800">
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Achievement</p>
                        <p id="maketory-achievement"
                            class="mt-2 break-all text-3xl font-bold tabular-nums text-gray-800 dark:text-white/90"
                            data-value="{{ is_numeric($stats['achievement']) ? $stats['achievement'] : '' }}">{{ is_numeric($stats['achievement']) ? number_format($stats['achievement'], 1, ',', '.') . '%' : '-' }}</p>
                    </div>
                </div>

                <div class="mt-auto">
                    <div class="h-2.5 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-gray-800"
                        role="progressbar" aria-label="Achievement produksi" aria-valuemin="0" aria-valuemax="100"
                        aria-valuenow="{{ min(100, max(0, is_numeric($stats['achievement']) ? $stats['achievement'] : 0)) }}">
                        <div id="maketory-progress-fill" class="h-full rounded-full bg-gray-400 transition-[width] duration-500 dark:bg-gray-500"
                            style="width: {{ min(100, max(0, is_numeric($stats['achievement']) ? $stats['achievement'] : 0)) }}%"></div>
                    </div>
                    <p id="maketory-no-schedule" class="mt-2 hidden text-xs text-gray-500 dark:text-gray-400">
                        Belum ada schedule
                    </p>
                    <p class="mt-3 border-t border-gray-200 pt-3 text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        Sisa:
                        <span id="maketory-remaining" class="font-semibold tabular-nums text-gray-700 dark:text-gray-300"
                            data-value="{{ max(0, $stats['schedule'] - $stats['actual']) }}">{{ rtrim(rtrim(number_format(max(0, $stats['schedule'] - $stats['actual']), 2, ',', '.'), '0'), ',') }} M</span>
                    </p>
                </div>
            </div>
        </section>
    </div>
</div>
<style>
    @media (min-width: 640px) and (max-width: 1535px) {
        #maketory-achievement-tile {
            grid-column: 1 / -1;
        }
    }

    @media (min-width: 1536px) {
        #maketory-metric-tiles {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }
</style>
@endsection

@push('scripts')
    @vite('resources/js/maketory.js')
@endpush
