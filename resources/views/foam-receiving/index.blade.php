@extends('layouts.app')

@section('title', 'Foam Receiving')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Foam Receiving</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Scan barcode foam yang datang untuk mencatat receiving.</p>
</div>

<div id="foam-receiving-app"
    data-data-url="{{ route('foam-receiving.data') }}"
    data-scan-url="{{ route('foam-receiving.scan') }}"
    data-next-number-url="{{ route('foam-receiving.next-number') }}"
    data-complete-batch-url="{{ route('foam-receiving.batch.complete', ['batchId' => '__BATCH_ID__']) }}"
    data-delete-url="{{ url('/foam-receiving') }}"
    data-export-url="{{ url('/foam-receiving/export') }}"
    data-can-scan="{{ auth()->user()->can('foam-receiving.scan') ? '1' : '0' }}"
    data-can-delete="{{ auth()->user()->can('foam-receiving.delete') ? '1' : '0' }}">
    <input id="foam-receiving-csrf" type="hidden" value="{{ csrf_token() }}">


    <section class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] sm:p-6">
        <label for="foam-receiving-number" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Receiving No</label>
        <input id="foam-receiving-number" type="text" readonly value="{{ $nextReceivingNo }}"
            class="mb-4 h-11 w-full rounded-lg border border-gray-300 bg-gray-100 px-4 text-sm font-medium text-gray-800 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-gray-500 dark:text-gray-400">Beberapa barcode yang discan dalam satu sesi akan menggunakan Receiving No yang sama.</p>
            <button id="foam-receiving-complete-batch" type="button" class="hidden h-9 items-center justify-center rounded-lg bg-success-500 px-4 text-sm font-medium text-white transition hover:bg-success-600 disabled:cursor-wait disabled:opacity-60">
                Selesaikan Receiving
            </button>
        </div>
        <label for="foam-receiving-barcode"
            class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Scan Barcode Foam</label>
        <input id="foam-receiving-barcode"
            name="barcode"
            type="text"
            autofocus
            autocomplete="off"
            placeholder="Scan barcode foam di sini.."
            @cannot('foam-receiving.scan') disabled @endcannot
            class="h-12 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-base text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
            required>
    </section>

    <section class="mt-6 rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] sm:p-6">
        <form id="foam-receiving-filter" class="flex flex-col gap-4 sm:flex-row sm:items-end">
        <div class="w-full sm:w-52">
            <label for="foam-receiving-start-date"
                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Dari Tanggal</label>
            <input id="foam-receiving-start-date"
                name="start_date"
                type="text"
                autocomplete="off"
                placeholder="YYYY-MM-DD"
                data-date-filter="start_date"
                data-report-date-filter="start"
                class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
        </div>
        <div class="w-full sm:w-52">
            <label for="foam-receiving-end-date"
                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Sampai Tanggal</label>
            <input id="foam-receiving-end-date"
                name="end_date"
                type="text"
                autocomplete="off"
                placeholder="YYYY-MM-DD"
                data-date-filter="end_date"
                data-report-date-filter="end"
                class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
        </div>
        <div class="flex items-center gap-3">
            <button type="submit"
                class="inline-flex h-10 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">
                Cari
            </button>
            <button id="foam-receiving-clear-filter"
                type="button"
                class="hidden h-10 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                Reset
            </button>
        </div>
        </form>
    </section>

    <div id="foam-receiving-cards" class="mt-6 space-y-5" aria-live="polite"></div>

    <div id="foam-receiving-empty"
        class="mt-6 hidden rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500 dark:border-gray-700 dark:bg-white/[0.03] dark:text-gray-400">
        Belum ada data receiving untuk rentang tanggal ini.
    </div>

    <div class="mt-5 flex justify-center">
        <button id="foam-receiving-load-more"
            type="button"
            class="hidden h-10 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 disabled:cursor-wait disabled:opacity-60 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
            Muat lebih banyak
        </button>
    </div>
</div>

<style>
    .foam-receiving-scan-success {
        animation: foam-receiving-input-success 1.5s ease-out;
    }

    .foam-receiving-scan-error {
        animation: foam-receiving-input-error 1.5s ease-out;
    }

    .foam-receiving-scan-warning {
        animation: foam-receiving-input-warning 1.5s ease-out;
    }

    .foam-receiving-row-new td {
        animation: foam-receiving-row-flash 1.8s ease-out;
    }

    @keyframes foam-receiving-row-flash {
        0%, 65% { background-color: rgb(187 247 208 / 0.95); }
        100% { background-color: transparent; }
    }

    @keyframes foam-receiving-input-success {
        0%, 65% { border-color: rgb(34 197 94); box-shadow: 0 0 0 3px rgb(34 197 94 / 0.2); }
        100% { border-color: rgb(209 213 219); box-shadow: none; }
    }

    @keyframes foam-receiving-input-error {
        0%, 65% { border-color: rgb(239 68 68); box-shadow: 0 0 0 3px rgb(239 68 68 / 0.2); }
        100% { border-color: rgb(209 213 219); box-shadow: none; }
    }

    @keyframes foam-receiving-input-warning {
        0%, 65% { border-color: rgb(245 158 11); box-shadow: 0 0 0 3px rgb(245 158 11 / 0.2); }
        100% { border-color: rgb(209 213 219); box-shadow: none; }
    }
</style>

@vite(['resources/js/foam-receiving.js'])
@endsection
