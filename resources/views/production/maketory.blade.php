@extends('layouts.app')

@section('title', 'Maketory | Asakai Flame Laminate')

@push('styles')
@vite('resources/css/app.css')
<style>
    #maketory-app .maketory-kpi-card {
        position: relative;
        overflow: hidden;
        isolation: isolate;
        border-width: 1px 1px 1px 6px;
        border-radius: 20px;
        transition: box-shadow 180ms ease, border-color 180ms ease;
    }

    #maketory-app .maketory-kpi-card::after {
        position: absolute;
        z-index: 0;
        inset: -40% auto -40% -55%;
        width: 38%;
        content: "";
        background: linear-gradient(105deg, transparent 5%, rgba(255, 255, 255, .08) 30%, rgba(255, 255, 255, .72) 50%, rgba(255, 255, 255, .08) 70%, transparent 95%);
        transform: skewX(-18deg);
        animation: maketory-kpi-shimmer 5.5s ease-in-out infinite;
        pointer-events: none;
    }

    #maketory-app .maketory-kpi-card>* {
        position: relative;
        z-index: 1;
    }

    #maketory-app .maketory-kpi-icon-badge {
        display: flex;
        width: 3.25rem;
        height: 3.25rem;
        flex: 0 0 auto;
        align-items: center;
        justify-content: center;
        border: 1px solid transparent;
        border-radius: 9999px;
    }

    #maketory-app .maketory-kpi-icon {
        font-size: 1.75rem;
        line-height: 1;
    }

    #maketory-app .maketory-kpi-icon-badge--schedule {
        border-color: #b2c4ff;
        background: linear-gradient(135deg, #dce5ff, #f0f4ff);
        color: #304ffe;
    }

    #maketory-app .maketory-kpi-icon-badge--actual {
        border-color: #a6f4c5;
        background: linear-gradient(135deg, #d1fadf, #ecfdf3);
        color: #039855;
    }

    #maketory-app .maketory-kpi-icon-badge--achievement {
        border-color: #e5e7eb;
        background: linear-gradient(135deg, #f3f4f6, #f9fafb);
        color: #667085;
    }

    #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-error-600) .maketory-kpi-icon-badge--achievement {
        border-color: #f7b8b4;
        background: linear-gradient(135deg, #ffe0dd, #fff1ef);
        color: #d92d20;
    }

    #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-warning-700) .maketory-kpi-icon-badge--achievement {
        border-color: #fedf89;
        background: linear-gradient(135deg, #fef0c7, #fffaeb);
        color: #dc6803;
    }

    #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-success-600) .maketory-kpi-icon-badge--achievement {
        border-color: #a6f4c5;
        background: linear-gradient(135deg, #d1fadf, #ecfdf3);
        color: #039855;
    }

    #maketory-app .maketory-section-icon {
        display: flex;
        width: 2.5rem;
        height: 2.5rem;
        flex: 0 0 auto;
        align-items: center;
        justify-content: center;
        border: 1px solid #dbeafe;
        border-radius: .75rem;
        background: linear-gradient(135deg, #eff6ff, #dbeafe);
        color: #465fff;
    }

    #maketory-app .maketory-section-icon .lni {
        font-size: 1.375rem;
        line-height: 1;
    }

    #maketory-app .maketory-field-icon {
        position: absolute;
        top: 0;
        bottom: 0;
        left: 1rem;
        width: 1.25rem;
        height: 1.25rem;
        margin-block: auto;
        pointer-events: none;
        font-size: 1.25rem;
        line-height: 1;
    }

    #maketory-app .maketory-control {
        box-sizing: border-box;
        height: 3rem;
        min-height: 3rem;
    }

    #maketory-app .maketory-button-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.125rem;
        line-height: 1;
    }

    .dark #maketory-app .maketory-kpi-icon-badge--schedule {
        border-color: #465fff;
        background: linear-gradient(135deg, #252f68, #19234a);
        color: #aab8ff;
    }

    .dark #maketory-app .maketory-kpi-icon-badge--actual {
        border-color: #039855;
        background: linear-gradient(135deg, #174d38, #12352a);
        color: #a6f4c5;
    }

    .dark #maketory-app .maketory-kpi-icon-badge--achievement {
        border-color: #667085;
        background: linear-gradient(135deg, #344054, #1d2939);
        color: #d0d5dd;
    }

    .dark #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-error-600) .maketory-kpi-icon-badge--achievement {
        border-color: #f04438;
        background: linear-gradient(135deg, #632b2b, #401f25);
        color: #ffd1cc;
    }

    .dark #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-warning-700) .maketory-kpi-icon-badge--achievement {
        border-color: #dc6803;
        background: linear-gradient(135deg, #593515, #3d2b1b);
        color: #fedf89;
    }

    .dark #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-success-600) .maketory-kpi-icon-badge--achievement {
        border-color: #039855;
        background: linear-gradient(135deg, #174d38, #12352a);
        color: #a6f4c5;
    }

    .dark #maketory-app .maketory-section-icon {
        border-color: #344054;
        background: linear-gradient(135deg, #1d2939, #101828);
        color: #aab8ff;
    }

    .dark #maketory-app .maketory-kpi-card::after {
        opacity: .18;
        background: linear-gradient(105deg, transparent 5%, rgba(255, 255, 255, .02) 30%, rgba(255, 255, 255, .28) 50%, rgba(255, 255, 255, .02) 70%, transparent 95%);
    }

    .dark .flatpickr-calendar.maketory-datepicker {
        border-color: #344054;
        background: #1d2939;
        box-shadow: 0 10px 24px rgba(0, 0, 0, .35);
        color: #d0d5dd;
    }

    .dark .flatpickr-calendar.maketory-datepicker.arrowTop::before {
        border-bottom-color: #344054;
    }

    .dark .flatpickr-calendar.maketory-datepicker.arrowTop::after {
        border-bottom-color: #1d2939;
    }

    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-months,
    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-month,
    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-weekdays,
    .dark .flatpickr-calendar.maketory-datepicker span.flatpickr-weekday {
        background: #1d2939;
        color: #d0d5dd;
        fill: #d0d5dd;
    }

    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-current-month input.cur-year,
    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-current-month .flatpickr-monthDropdown-months {
        background: transparent;
        color: #f2f4f7;
    }

    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-day {
        border-color: transparent;
        color: #d0d5dd;
    }

    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-day:hover,
    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-day:focus {
        border-color: #344054;
        background: #344054;
    }

    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-day.today {
        border-color: #465fff;
    }

    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-day.selected,
    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-day.startRange,
    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-day.endRange {
        border-color: #465fff;
        background: #465fff;
        color: #fff;
    }

    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-day.prevMonthDay,
    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-day.nextMonthDay,
    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-day.flatpickr-disabled {
        color: #667085;
    }

    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-time,
    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-time input,
    .dark .flatpickr-calendar.maketory-datepicker .flatpickr-time .flatpickr-am-pm {
        border-color: #344054;
        background: #1d2939;
        color: #d0d5dd;
    }

    #maketory-app .maketory-kpi-card:hover {
        z-index: 2;
        box-shadow: 0 8px 20px rgba(16, 24, 40, .12);
    }

    #maketory-app .maketory-kpi-card--schedule {
        border-color: #b2c4ff;
        border-left-color: #304ffe;
        background: linear-gradient(110deg, #dce5ff 0%, #f0f4ff 55%, #fff 100%);
    }

    #maketory-app .maketory-kpi-card--schedule .maketory-kpi-label,
    #maketory-app .maketory-kpi-card--schedule .maketory-kpi-value {
        color: #2536a8;
    }

    #maketory-app .maketory-kpi-card--actual {
        border-color: #a6f4c5;
        border-left-color: #039855;
        background: linear-gradient(110deg, #d1fadf 0%, #ecfdf3 55%, #fff 100%);
    }

    #maketory-app .maketory-kpi-card--actual .maketory-kpi-label,
    #maketory-app .maketory-kpi-card--actual .maketory-kpi-value {
        color: #05603a;
    }

    #maketory-app .maketory-kpi-card--achievement {
        border-color: #e5e7eb;
        border-left-color: #6b7280;
        background: linear-gradient(110deg, #f3f4f6 0%, #f9fafb 55%, #fff 100%);
    }

    #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-error-600) {
        border-color: #f7b8b4;
        border-left-color: #d92d20;
        background: linear-gradient(110deg, #ffe0dd 0%, #fff1ef 55%, #fff 100%);
    }

    #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-warning-700) {
        border-color: #fedf89;
        border-left-color: #dc6803;
        background: linear-gradient(110deg, #fef0c7 0%, #fffaeb 55%, #fff 100%);
    }

    #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-success-600) {
        border-color: #a6f4c5;
        border-left-color: #039855;
        background: linear-gradient(110deg, #d1fadf 0%, #ecfdf3 55%, #fff 100%);
    }

    #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-error-600) .maketory-kpi-label {
        color: #912018;
    }

    #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-warning-700) .maketory-kpi-label {
        color: #93370d;
    }

    #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-success-600) .maketory-kpi-label {
        color: #05603a;
    }

    .dark #maketory-app .maketory-kpi-card--schedule {
        border-color: #465fff;
        background: linear-gradient(110deg, #252f68 0%, #19234a 58%, #101828 100%);
    }

    .dark #maketory-app .maketory-kpi-card--schedule .maketory-kpi-label,
    .dark #maketory-app .maketory-kpi-card--schedule .maketory-kpi-value {
        color: #d4ddff;
    }

    .dark #maketory-app .maketory-kpi-card--actual {
        border-color: #039855;
        background: linear-gradient(110deg, #174d38 0%, #12352a 58%, #101828 100%);
    }

    .dark #maketory-app .maketory-kpi-card--actual .maketory-kpi-label,
    .dark #maketory-app .maketory-kpi-card--actual .maketory-kpi-value {
        color: #a6f4c5;
    }

    .dark #maketory-app .maketory-kpi-card--achievement {
        border-color: #667085;
        background: linear-gradient(110deg, #344054 0%, #1d2939 58%, #101828 100%);
    }

    .dark #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-error-600) {
        border-color: #f04438;
        background: linear-gradient(110deg, #632b2b 0%, #401f25 58%, #101828 100%);
    }

    .dark #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-warning-700) {
        border-color: #dc6803;
        background: linear-gradient(110deg, #593515 0%, #3d2b1b 58%, #101828 100%);
    }

    .dark #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-success-600) {
        border-color: #039855;
        background: linear-gradient(110deg, #174d38 0%, #12352a 58%, #101828 100%);
    }

    .dark #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-error-600) .maketory-kpi-label {
        color: #ffd1cc;
    }

    .dark #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-warning-700) .maketory-kpi-label {
        color: #fedf89;
    }

    .dark #maketory-app .maketory-kpi-card--achievement:has(#maketory-achievement.text-success-600) .maketory-kpi-label {
        color: #a6f4c5;
    }

    @keyframes maketory-kpi-shimmer {

        0%,
        18% {
            left: -55%;
            opacity: 0;
        }

        25% {
            opacity: .9;
        }

        48%,
        100% {
            left: 125%;
            opacity: 0;
        }
    }

    @media (prefers-reduced-motion: reduce) {

        #maketory-app .maketory-kpi-card,
        #maketory-app .maketory-kpi-card:hover {
            transform: none;
            transition: none;
        }

        #maketory-app .maketory-kpi-card::after {
            animation: none;
        }
    }

    #maketory-records-card .dt-container {
        display: flex;
        width: 100%;
        height: 100%;
        min-height: 0;
        flex-direction: column;
    }

    #maketory-records-card .dt-layout-row:not(.dt-layout-table) {
        flex: 0 0 auto;
    }

    #maketory-records-card .dt-layout-row.dt-layout-table {
        display: flex;
        min-height: 0;
        flex: 1 1 auto;
        overflow: hidden;
    }

    #maketory-records-card .dt-layout-row.dt-layout-table>.dt-layout-cell {
        width: 100%;
        height: 100%;
        min-height: 0;
    }

    #maketory-records-card .dt-scroll {
        display: flex;
        min-height: 0;
        flex: 1 1 auto;
        flex-direction: column;
    }

    #maketory-records-card .dt-scroll-body {
        min-height: 0;
        flex: 1 1 auto;
        overflow-y: auto !important;
        overscroll-behavior-y: contain;
    }

    #maketory-records-card .dt-scroll-head table.dataTable,
    #maketory-records-card .dt-scroll-body table.dataTable {
        width: 100% !important;
        table-layout: fixed;
    }

    #maketory-records-card tr.maketory-scan-highlight>td {
        background: #ecfdf3 !important;
        transition: background-color 1.4s ease;
    }

    .dark #maketory-records-card tr.maketory-scan-highlight>td {
        background: rgb(2 122 72 / 22%) !important;
    }

    #maketory-records-card .dt-empty .lni {
        display: block;
        margin: 0 auto .5rem;
        color: #465fff;
        font-size: 1.75rem !important;
    }

    .dark #maketory-records-card .dt-empty .lni {
        color: #aab8ff;
    }

    #maketory-records-card .maketory-record-id-filter {
        display: inline-flex;
        min-width: 0;
        align-items: center;
        gap: .5rem;
        color: #667085;
        font-size: .75rem;
        font-weight: 500;
        white-space: nowrap;
    }

    #maketory-records-card .maketory-record-id-filter select {
        width: 8rem;
        min-width: 0;
        min-height: 2.5rem;
        border: 1px solid #d0d5dd;
        border-radius: .5rem;
        background: #fff;
        padding: .5rem .75rem;
        color: #344054;
    }

    #maketory-records-card .maketory-record-id-filter select:focus {
        border-color: #465fff;
        outline: none;
        box-shadow: 0 0 0 3px rgb(70 95 255 / 12%);
    }

    .dark #maketory-records-card .maketory-record-id-filter {
        color: #98a2b3;
    }

    .dark #maketory-records-card .maketory-record-id-filter select {
        border-color: #344054;
        background: #101828;
        color: #f2f4f7;
    }

    @media (min-width: 1024px) {
        body:has(#maketory-page-shell) .content-area {
            min-height: 0;
            overflow: hidden;
        }

        body:has(#maketory-page-shell) .content-area>main {
            display: flex;
            min-height: 0;
            flex: 1 1 0%;
            overflow: hidden;
        }

        body:has(#maketory-page-shell) .content-area>main>div:has(#maketory-page-shell) {
            display: flex;
            min-height: 0;
            flex: 1 1 0%;
            flex-direction: column;
            overflow: hidden;
        }

        #maketory-page-shell {
            width: 100%;
            min-height: 0;
            flex: 1 1 auto;
            gap: 1rem;
            overflow: hidden;
        }

        #maketory-app {
            min-height: 0;
            flex: 1 1 auto;
            gap: 1rem;
            overflow: hidden;
        }

        #maketory-content-grid {
            min-height: 0;
            flex: 1 1 0%;
            gap: 1rem;
            grid-template-columns: minmax(0, 1fr) minmax(0, 2fr);
        }

        #maketory-scanner-area,
        #maketory-records-card,
        #maketory-records-table-area,
        #maketory-records-scroll {
            min-height: 0;
        }

        #maketory-scanner-area {
            overflow: hidden;
        }

        #maketory-records-table-area,
        #maketory-records-scroll {
            display: flex;
            flex: 1 1 auto;
            flex-direction: column;
            overflow: hidden;
        }
    }

    @media (max-width: 1023px) {
        #maketory-records-table-area {
            max-height: 24rem;
            overflow: hidden;
        }

        #maketory-records-scroll {
            height: 24rem;
            max-height: 24rem;
            flex: 0 0 24rem;
            overflow: hidden;
        }

        #maketory-records-card .dt-container {
            height: 100%;
        }
    }
</style>
@endpush

@section('content')
<div id="maketory-page-shell" class="mx-auto flex min-w-0 max-w-screen-2xl flex-col gap-6">
    <header class="shrink-0">
        <nav aria-label="Breadcrumb" class="mb-2">
            <ol class="flex items-center gap-1.5 text-xs font-medium text-gray-500 dark:text-gray-400">
                <li>Production</li>
                <li aria-hidden="true">/</li>
                <li aria-current="page" class="text-gray-700 dark:text-gray-300">Maketory</li>
            </ol>
        </nav>
        <h1 class="text-2xl font-bold tracking-tight text-gray-900 dark:text-white/90">Maketory Finish Good</h1>
    </header>

    <div id="maketory-app" class="flex min-w-0 flex-col gap-6" data-scan-url="{{ route('maketory.scan') }}"
        data-records-url="{{ route('maketory.records') }}">
        <section id="maketory-statistics" aria-label="Statistik produksi"
            class="grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-3">
            <article
                class="maketory-kpi-card maketory-kpi-card--schedule relative flex min-w-0 flex-col justify-between overflow-hidden rounded-2xl border border-gray-200 bg-white p-5 shadow-theme-sm dark:border-gray-800 dark:bg-white/[0.03] sm:p-6">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p
                            class="maketory-kpi-label text-sm font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            Schedule</p>
                        <p class="mt-4 flex min-w-0 items-baseline gap-1.5">
                            <span id="maketory-schedule" data-value="{{ $stats['schedule'] }}"
                                class="maketory-kpi-value break-all text-5xl font-bold tabular-nums tracking-tight text-gray-900 dark:text-white/90 sm:text-6xl xl:text-7xl 2xl:text-8xl">{{
                                rtrim(rtrim(number_format($stats['schedule'], 2, ',', '.'), '0'), ',') }}</span>
                            <span
                                class="shrink-0 text-base font-semibold text-gray-500 dark:text-gray-400 sm:text-lg">M</span>
                        </p>
                        <p id="maketory-schedule-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Total rencana produksi · {{
                            \Illuminate\Support\Carbon::parse($stats['production_date'])->locale('id')->translatedFormat('d
                            M Y') }}
                        </p>
                    </div>
                    <span class="maketory-kpi-icon-badge maketory-kpi-icon-badge--schedule" aria-hidden="true">
                        <i class="lni lni-calendar-days maketory-kpi-icon"></i>
                    </span>
                </div>
            </article>

            <article
                class="maketory-kpi-card maketory-kpi-card--actual relative flex min-w-0 flex-col justify-between overflow-hidden rounded-2xl border border-gray-200 bg-white p-5 shadow-theme-sm dark:border-gray-800 dark:bg-white/[0.03] sm:p-6">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p
                            class="maketory-kpi-label text-sm font-semibold uppercase tracking-wider text-brand-700 dark:text-brand-400">
                            Actual</p>
                        <p class="mt-4 flex min-w-0 items-baseline gap-1.5">
                            <span id="maketory-actual" data-value="{{ $stats['actual'] }}"
                                class="maketory-kpi-value break-all text-5xl font-bold tabular-nums tracking-tight text-brand-600 dark:text-brand-400 sm:text-6xl xl:text-7xl 2xl:text-8xl">{{
                                rtrim(rtrim(number_format($stats['actual'], 2, ',', '.'), '0'), ',') }}</span>
                            <span
                                class="shrink-0 text-base font-semibold text-gray-500 dark:text-gray-400 sm:text-lg">M</span>
                        </p>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Total panjang hasil scan finish good
                        </p>
                        <p id="maketory-actual-count" class="text-sm font-medium text-gray-500 dark:text-gray-400">
                            {{ number_format($stats['scan_count'], 0, ',', '.') }} scan tanggal ini
                        </p>
                    </div>
                    <span class="maketory-kpi-icon-badge maketory-kpi-icon-badge--actual" aria-hidden="true">
                        <i class="lni lni-bar-chart-4 maketory-kpi-icon"></i>
                    </span>
                </div>
            </article>

            <article
                class="maketory-kpi-card maketory-kpi-card--achievement relative flex min-w-0 flex-col justify-between overflow-hidden rounded-2xl border border-gray-200 bg-white p-5 shadow-theme-sm dark:border-gray-800 dark:bg-white/[0.03] sm:p-6">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p
                            class="maketory-kpi-label text-sm font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            Achievement</p>
                        <p id="maketory-achievement"
                            data-value="{{ is_numeric($stats['achievement']) ? $stats['achievement'] : '' }}"
                            class="maketory-kpi-value mt-4 break-all text-5xl font-bold tabular-nums tracking-tight sm:text-6xl xl:text-7xl 2xl:text-8xl {{ ! is_numeric($stats['achievement']) ? 'text-gray-700 dark:text-gray-200' : ($stats['achievement'] < 80 ? 'text-error-600 dark:text-error-400' : ($stats['achievement'] < 100 ? 'text-warning-700 dark:text-warning-400' : 'text-success-600 dark:text-success-400')) }}">
                            {{ is_numeric($stats['achievement']) ? number_format($stats['achievement'], 1, ',', '.') .
                            '%' : '-' }}</p>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Actual / Schedule</p>
                        <p id="maketory-remaining" class="text-sm font-medium text-gray-600 dark:text-gray-300">
                            @if ($stats['schedule'] <= 0) Belum ada schedule @elseif ($stats['actual']>=
                                $stats['schedule'])
                                Target tercapai
                                @else
                                Sisa {{ number_format(max($stats['schedule'] - $stats['actual'], 0), 2, ',', '.') }} M
                                @endif
                        </p>
                    </div>
                    <span class="maketory-kpi-icon-badge maketory-kpi-icon-badge--achievement" aria-hidden="true">
                        <i class="lni lni-gauge-1 maketory-kpi-icon"></i>
                    </span>
                </div>
                <div id="maketory-progress-track"
                    class="mt-5 h-2 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800" role="progressbar"
                    aria-label="Achievement produksi" aria-valuemin="0" aria-valuemax="100"
                    aria-valuenow="{{ min(100, max(0, is_numeric($stats['achievement']) ? $stats['achievement'] : 0)) }}">
                    <div id="maketory-progress-fill"
                        class="h-full rounded-full transition-[width] duration-500 {{ ! is_numeric($stats['achievement']) ? 'bg-gray-400 dark:bg-gray-500' : ($stats['achievement'] < 80 ? 'bg-error-500' : ($stats['achievement'] < 100 ? 'bg-warning-500' : 'bg-success-500')) }}"
                        style="width: {{ min(100, max(0, is_numeric($stats['achievement']) ? $stats['achievement'] : 0)) }}%">
                    </div>
                </div>
            </article>
        </section>

        <div id="maketory-content-grid"
            class="grid min-w-0 grid-cols-1 items-stretch gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
            <section id="maketory-scanner-area"
                class="flex h-full min-w-0 flex-col rounded-2xl border border-gray-200 bg-white p-4 shadow-theme-sm dark:border-gray-800 dark:bg-white/[0.03] sm:p-5">
                <div class="flex shrink-0 items-start gap-3">
                    <span class="maketory-section-icon" aria-hidden="true">
                        <i class="lni lni-camera-1"></i>
                    </span>
                    <div class="min-w-0">
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white/90">Scan Finish Good</h2>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Scan label QR finish good setelah
                            proses selesai</p>
                    </div>
                </div>

                <div class="mt-4 shrink-0 space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <label for="maketory-scan-date"
                            class="text-xs font-semibold uppercase tracking-wide text-gray-600 dark:text-gray-300">
                            Tanggal Schedule
                        </label>
                        <span id="maketory-not-today"
                            class="hidden rounded-full border border-warning-200 bg-warning-50 px-2.5 py-1 text-xs font-medium text-warning-700 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-400">
                            Bukan hari ini
                        </span>
                    </div>
                    <div class="flex min-w-0 gap-2">
                        <div id="maketory-date-picker-wrapper" class="relative min-w-0 flex-1">
                            <i class="lni lni-calendar-days maketory-field-icon text-gray-500 dark:text-gray-400"
                                aria-hidden="true"></i>
                            <input id="maketory-scan-date" type="text"
                                value="{{ \Illuminate\Support\Carbon::parse($stats['production_date'])->locale('id')->translatedFormat('d M Y') }}"
                                data-date-value="{{ $stats['production_date'] }}"
                                data-max-date="{{ $maxProductionDate }}"
                                class="maketory-control h-12 w-full rounded-lg border border-gray-300 bg-white pl-12 pr-3 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-2 focus:ring-inset focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
                                aria-label="Tanggal schedule produksi" autocomplete="off">
                        </div>
                        <button id="maketory-today-button" type="button"
                            class="maketory-control inline-flex h-12 min-w-[84px] shrink-0 items-center justify-center rounded-lg border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 shadow-theme-xs transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                            Hari ini
                        </button>
                    </div>
                </div>

                <form id="maketory-scan-form" class="mt-4 flex min-h-0 flex-1 flex-col"
                    aria-label="Scan QR Finish Good">
                    <input type="hidden" name="_token" value="{{ csrf_token() }}">
                    <label for="maketory-barcode"
                        class="mb-2 shrink-0 text-xs font-semibold uppercase tracking-wide text-gray-600 dark:text-gray-300">
                        Scan QR Finish Good
                    </label>
                    <div class="flex min-w-0 shrink-0 gap-2">
                        <div class="relative min-w-0 flex-1">
                            <i class="lni lni-camera-1 maketory-field-icon text-brand-600 dark:text-brand-400"
                                aria-hidden="true"></i>
                            <input id="maketory-barcode" name="barcode" type="text" autofocus autocomplete="off"
                                spellcheck="false"
                                class="maketory-control h-12 w-full min-w-0 rounded-lg border border-gray-300 bg-transparent py-3 pl-12 pr-3 text-xs font-semibold text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-2 focus:ring-inset focus:ring-brand-500/20 dark:border-gray-700 dark:text-white/90 dark:placeholder:text-gray-500"
                                placeholder="Arahkan scanner ke label QR" aria-describedby="maketory-scan-error">
                        </div>
                        <button type="submit"
                            class="maketory-control inline-flex h-12 shrink-0 items-center justify-center gap-2 rounded-lg px-3 text-sm font-semibold text-white shadow-theme-xs transition hover:bg-brand-600 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-brand-500/20"
                            style="background-color: var(--color-brand-500);">
                            <i class="lni lni-camera-1 maketory-button-icon" aria-hidden="true"></i>
                            Scan
                        </button>
                    </div>
                    <p id="maketory-scan-error"
                        class="mt-3 min-h-5 text-sm font-medium text-error-600 dark:text-error-400" role="status"
                        aria-live="polite"></p>
                    <div
                        class="mt-3 border-t border-gray-100 pt-3 text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        <p>Format QR: <code class="font-mono">id|lot|qty</code> · contoh <code
                                class="font-mono">2|087-42|40</code></p>
                        <p class="mt-1">Scanner USB otomatis diproses setelah Enter.</p>
                        <p class="mt-1">Tidak mengubah stok warehouse.</p>
                    </div>
                </form>
            </section>

            <section id="maketory-records-card" data-production-date="{{ $stats['production_date'] }}"
                class="flex h-full min-w-0 flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-theme-sm dark:border-gray-800 dark:bg-white/[0.03]">
                <div
                    class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-4 py-3 dark:border-gray-800 sm:px-5">
                    <div class="flex min-w-0 items-start gap-2.5">
                        <span class="maketory-section-icon" aria-hidden="true">
                            <i class="lni lni-file-multiple"></i>
                        </span>
                        <div class="min-w-0">
                            <h2 class="text-base font-semibold text-gray-900 dark:text-white/90">Scan Record</h2>
                            <p id="maketory-record-subtitle" class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                Daftar scan finish good tanggal {{
                                \Illuminate\Support\Carbon::parse($stats['production_date'])->locale('id')->translatedFormat('d
                                M Y') }}
                            </p>
                        </div>
                    </div>
                    <span id="maketory-record-count"
                        class="inline-flex min-h-8 items-center rounded-full bg-brand-50 px-3 text-xs font-semibold text-brand-700 dark:bg-brand-500/10 dark:text-brand-400">
                        {{ number_format($stats['scan_count'], 0, ',', '.') }} scan
                    </span>
                </div>
                <div class="hidden">
                    <label id="maketory-id-filter-label" for="maketory-id-filter" class="maketory-record-id-filter">
                        ID Barang
                        <select id="maketory-id-filter" aria-label="Filter ID Barang">
                            <option value="">Semua</option>
                        </select>
                    </label>
                </div>
                <div id="maketory-records-table-area" class="flex min-h-0 flex-1 flex-col overflow-hidden">
                    <div id="maketory-records-scroll" class="min-h-0 flex-1 overflow-hidden">
                        <table id="maketory-record-table" class="w-full min-w-0 table-fixed text-left display"
                            data-datatable-compact>
                            <thead class="bg-gray-50 dark:bg-gray-800/50">
                                <tr>
                                    <th scope="col"
                                        class="w-16 px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">
                                        NO</th>
                                    <th scope="col"
                                        class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">
                                        QR</th>
                                    <th scope="col"
                                        class="w-24 px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">
                                        JAM</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@vite('resources/js/maketory.js')
@endpush