@extends('layouts.app')

@section('title', 'Join WIP | Asakai Flame Laminate')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Join WIP</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Scan QR Join WIP untuk mencatat pemakaian aktual dan
        defect.</p>
</div>
<div id="join-wip-notice" class="mb-5 hidden rounded-lg border px-4 py-3 text-sm" role="status" aria-live="polite">
</div>

<section id="join-wip-scan-section"
    class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] sm:p-6">
    <form id="join-wip-scan-form" class="flex flex-col gap-3 sm:flex-row sm:items-end">
        <div class="w-full sm:max-w-xl">
            <label for="join-wip-schedule-code"
                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Scan QR Join WIP</label>
            <input id="join-wip-schedule-code" name="schedule_code" type="text" autofocus autocomplete="off"
                placeholder="Scan QR PJWS1-261124-R0"
                class="h-12 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-base text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
                required>
        </div>
        <button id="join-wip-schedule-submit" type="submit"
            class="inline-flex h-12 items-center justify-center rounded-lg bg-brand-500 px-5 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-wait disabled:opacity-60">
            Buka Schedule
        </button>
    </form>
</section>

<section id="join-wip-schedule-content"
    class="mt-6 hidden overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
    <div class="flex flex-wrap items-start justify-between gap-4 px-5 py-4 sm:px-6 sm:py-5">
        <div>
            <h3 id="join-wip-schedule-heading" class="text-lg font-semibold text-gray-800 dark:text-white/90"></h3>
            <p id="join-wip-schedule-code-label" class="mt-1 text-xs text-gray-500 dark:text-gray-400"></p>
        </div>
        <button id="join-wip-change-schedule" type="button"
            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
            Ganti Schedule
        </button>
    </div>

    <div class="join-wip-summary-grid grid grid-cols-2 gap-3 px-5 pb-5 md:grid-cols-4 sm:px-6">
        <div class="min-w-0 rounded-xl border border-brand-500/60 bg-brand-500/10 p-3">
            <p class="truncate text-xs font-medium text-brand-700 dark:text-brand-300">Schedule Produksi</p>
            <p id="join-wip-summary-target" class="mt-1 truncate text-xl font-bold leading-tight tabular-nums text-gray-800 dark:text-white/90 sm:text-2xl">0 m</p>
            <p class="mt-1 hidden text-xs text-gray-500 dark:text-gray-400 xl:block">Total sesuai schedule</p>
        </div>
        <div class="min-w-0 rounded-xl border border-success-500/60 bg-success-500/10 p-3">
            <p class="truncate text-xs font-medium text-success-700 dark:text-success-300">Pemakaian Aktual WIP</p>
            <p id="join-wip-summary-actual" class="mt-1 truncate text-xl font-bold leading-tight tabular-nums text-gray-800 dark:text-white/90 sm:text-2xl">0 m</p>
            <p class="mt-1 hidden text-xs text-gray-500 dark:text-gray-400 xl:block">Total pemakaian aktual</p>
        </div>
        <div class="min-w-0 rounded-xl border border-error-500/60 bg-error-500/10 p-3">
            <p class="truncate text-xs font-medium text-error-700 dark:text-error-400">Total NG</p>
            <p id="join-wip-summary-defect" class="mt-1 truncate text-xl font-bold leading-tight tabular-nums text-gray-800 dark:text-white/90 sm:text-2xl">0 m</p>
            <p class="mt-1 hidden text-xs text-gray-500 dark:text-gray-400 xl:block">Total defect</p>
        </div>
        <div class="min-w-0 rounded-xl border border-success-500/60 bg-success-500/10 p-3">
            <p class="truncate text-xs font-medium text-success-700 dark:text-success-300">Hasil OK</p>
            <p id="join-wip-summary-good" class="mt-1 truncate text-xl font-bold leading-tight tabular-nums text-gray-800 dark:text-white/90 sm:text-2xl">0 m</p>
            <p class="mt-1 hidden text-xs text-gray-500 dark:text-gray-400 xl:block">Aktual dikurangi NG</p>
        </div>
    </div>

    <div id="join-wip-empty" class="hidden px-6 pb-6 text-center text-sm text-gray-500 dark:text-gray-400">
        Schedule ini belum memiliki baris Join WIP.
    </div>

    <div id="join-wip-table-container" class="hidden min-w-0 px-5 pb-5 sm:px-6 sm:pb-6">
        <div
            class="join-table-scroll min-w-0 rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
            <table id="join-wip-table" class="join-compact-table join-compact-table--main join-compact-table--wip w-full whitespace-nowrap"
                data-datatable-filterable>
                <colgroup>
                    <col style="width: 3%"><col style="width: 9%"><col style="width: 8%"><col style="width: 6%">
                    <col style="width: 4%"><col style="width: 5%"><col style="width: 5%"><col style="width: 5%">
                    <col style="width: 5%"><col style="width: 3%"><col style="width: 4%"><col style="width: 6%">
                    <col style="width: 5%"><col style="width: 4%"><col style="width: 4%"><col style="width: 4%">
                    <col style="width: 8%"><col style="width: 12%">
                </colgroup>
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th
                            class="sticky left-0 z-20 bg-white px-4 py-3 text-left text-xs font-medium text-gray-500 dark:bg-gray-900 dark:text-gray-400">
                            No.</th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">WIP Code
                        </th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Foam Code
                        </th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Type Foam
                        </th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Width</th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Thickness
                        </th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Scrim</th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Scrim Code
                        </th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Scrim Width
                        </th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">FT</th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Roll</th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Schedule
                        </th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Actual</th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">NG</th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">OK</th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Status</th>
                        <th data-filterable class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Stok WIP
                        </th>
                        <th
                            class="sticky right-0 z-20 whitespace-nowrap bg-white px-4 py-3 text-center text-xs font-medium text-gray-500 dark:bg-gray-900 dark:text-gray-400">
                            Aksi</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</section>

<div id="join-wip-actual-modal"
    class="join-wip-detail-modal fixed inset-0 z-[999999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6"
    role="dialog" aria-modal="true" aria-labelledby="join-wip-actual-title">
    <div
        class="relative my-auto flex w-full max-w-xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900">
        <header
            class="flex shrink-0 items-start justify-between gap-4 border-b border-gray-200 px-5 py-4 dark:border-gray-800 sm:px-6">
            <div>
                <h2 id="join-wip-actual-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Input
                    Actual</h2>
                <p id="join-wip-actual-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p>
            </div>
            <button type="button" data-close-join-wip-modal
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white"
                aria-label="Tutup">✕</button>
        </header>
        <form id="join-wip-actual-form" class="min-h-0 space-y-4 overflow-y-auto p-5 sm:p-6">
            <input id="join-wip-actual-row-id" type="hidden" name="sch_join_wip_id">
            <div>
                <label for="join-wip-actual-meter"
                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Actual pemakaian
                    (meter)</label>
                <input id="join-wip-actual-meter" name="actual_meter" type="number" min="0.01" step="0.01" required
                    class="h-11 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
            </div>
            <div>
                <label for="join-wip-roll-select"
                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Roll WIP yang
                    dipakai</label>
                <select id="join-wip-roll-select" name="warehouse_wip_id"
                    class="h-11 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
                    <option value="">Otomatis (FIFO)</option>
                </select>
            </div>
            <div>
                <label for="join-wip-actual-lot"
                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Lot WIP untuk stok otomatis</label>
                <input id="join-wip-actual-lot" name="lot_production" type="text" maxlength="255"
                    placeholder="Wajib jika stok kurang atau belum tersedia"
                    class="h-11 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
            </div>
            <div>
                <label for="join-wip-actual-note"
                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Catatan</label>
                <textarea id="join-wip-actual-note" name="note" rows="2"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"></textarea>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" data-close-join-wip-modal
                    class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 dark:border-gray-700 dark:text-gray-300">Batal</button>
                <button type="submit"
                    class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">Simpan
                    Actual</button>
            </div>
        </form>
    </div>
</div>

<div id="join-wip-defect-modal"
    class="join-wip-detail-modal fixed inset-0 z-[999999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6"
    role="dialog" aria-modal="true" aria-labelledby="join-wip-defect-title">
    <div
        class="join-wip-defect-dialog relative my-auto flex w-full max-h-[calc(100dvh-2rem)] flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900">
        <header
            class="flex shrink-0 items-start justify-between gap-4 border-b border-gray-200 px-5 py-4 dark:border-gray-800 sm:px-6">
            <div>
                <h2 id="join-wip-defect-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Input
                    Defect</h2>
                <p id="join-wip-defect-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p>
            </div>
            <button type="button" data-close-join-wip-modal
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white"
                aria-label="Tutup">✕</button>
        </header>
        <form id="join-wip-defect-form" class="flex min-h-0 flex-1 flex-col">
            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5 sm:p-6">
                <div>
                    <label for="join-wip-defect-entry"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Untuk actual</label>
                    <select id="join-wip-defect-entry"
                        class="h-11 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"></select>
                    <p id="join-wip-defect-empty" class="mt-2 hidden text-sm text-warning-600 dark:text-warning-400">
                        Input actual terlebih dahulu.</p>
                </div>
                <div id="join-wip-defect-fields"
                    class="join-wip-defect-fields grid min-h-0 grid-cols-1 gap-3 pr-1 sm:grid-cols-2 xl:grid-cols-4">
                </div>
                <button id="join-wip-add-other" type="button"
                    class="rounded-lg border border-brand-200 px-3 py-2 text-sm font-medium text-brand-600 hover:bg-brand-50 dark:border-brand-500/30 dark:text-brand-400 dark:hover:bg-brand-500/10">+
                    Tambah jenis lain</button>
                <div class="rounded-lg bg-gray-50 p-3 text-sm dark:bg-gray-800">
                    <p>Total defect: <strong id="join-wip-defect-total">0 m</strong></p>
                    <p>Hasil bagus: <strong id="join-wip-defect-good">0 m</strong></p>
                    <p id="join-wip-defect-warning" class="mt-1 hidden text-warning-600 dark:text-warning-400">
                        Perhatian: defect melebihi 10% actual.</p>
                </div>
            </div>
            <footer
                class="flex shrink-0 justify-end gap-2 border-t border-gray-200 px-5 py-4 dark:border-gray-800 sm:px-6">
                <button type="button" data-close-join-wip-modal
                    class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 dark:border-gray-700 dark:text-gray-300">Batal</button>
                <button id="join-wip-defect-save" type="submit"
                    class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">Simpan
                    Defect</button>
            </footer>
        </form>
    </div>
</div>

<div id="join-wip-history-modal"
    class="join-wip-detail-modal fixed inset-0 z-[999999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6"
    role="dialog" aria-modal="true" aria-labelledby="join-wip-history-title">
    <div
        class="relative my-auto flex max-h-[calc(100dvh-2rem)] w-full max-w-6xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900">
        <header
            class="flex shrink-0 items-start justify-between gap-4 border-b border-gray-200 px-5 py-4 dark:border-gray-800 sm:px-6">
            <div>
                <h2 id="join-wip-history-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Riwayat
                    Join WIP</h2>
                <p id="join-wip-history-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p>
            </div>
            <button type="button" data-close-join-wip-modal
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white"
                aria-label="Tutup">✕</button>
        </header>
        <div id="join-wip-history-content" class="min-h-0 flex-1 overflow-auto p-3 sm:p-5"></div>
    </div>
</div>

<script>
    window.joinWipPageConfig = {
        userId: @js(auth()->id()),
        scheduleUrl: @js(route('join-wip.schedule')),
        entryUrl: @js(route('join-wip.entry.store')),
        rollsUrl: @js(route('join-wip.rolls', ['schJoinWip' => '__ID__'])),
        historyUrl: @js(route('join-wip.history', ['schJoinWip' => '__ID__'])),
        defectStoreUrl: @js(route('join-wip.defect.store', ['entry' => '__ID__'])),
        defectUpdateUrl: @js(route('join-wip.defect.update', ['entry' => '__ID__'])),
        cancelUrl: @js(route('join-wip.entry.destroy', ['entry' => '__ID__'])),
        csrfToken: @js(csrf_token())
    };
</script>
@include('components.join-icon-action-button')
@vite(['resources/js/join-wip.js'])
@endsection