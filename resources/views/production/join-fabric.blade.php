@extends('layouts.app')

@section('title', 'Join Fabric | Asakai Flame Laminate')

@section('content')
<div class="join-fabric-page-heading mb-6">
    <div class="join-fabric-page-intro">
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Join Fabric</h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Scan schedule lalu scan barcode kain untuk mencatat pemakaian kain.</p>
    </div>
    <div class="join-fabric-page-summary">
        <div id="join-fabric-pic-summary" class="join-fabric-achievement-card join-fabric-achievement-card--pic join-fabric-pic-summary hidden" aria-live="polite">
            <p class="join-fabric-achievement-label">PIC / Operator</p>
            <div class="join-fabric-pic-scroll">
                <table class="join-fabric-pic-table">
                    <thead>
                        <tr><th scope="col">PIC</th><th scope="col">Scan</th></tr>
                    </thead>
                    <tbody id="join-fabric-pic-rows">
                        <tr><td colspan="2">Belum ada scan</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div id="join-fabric-achievement-cards" class="join-fabric-achievement-cards hidden" aria-live="polite">
            <article class="join-fabric-achievement-card join-fabric-achievement-card--schedule">
                <p class="join-fabric-achievement-label">Schedule</p>
                <p id="join-fabric-achievement-schedule" class="join-fabric-achievement-value">-</p>
                <p class="join-fabric-achievement-sub">Target produksi</p>
            </article>
            <article class="join-fabric-achievement-card join-fabric-achievement-card--actual">
                <p class="join-fabric-achievement-label">Aktual</p>
                <p id="join-fabric-achievement-actual" class="join-fabric-achievement-value">-</p>
                <p class="join-fabric-achievement-sub">Pemakaian kain</p>
            </article>
            <article class="join-fabric-achievement-card join-fabric-achievement-card--achievement">
                <p class="join-fabric-achievement-label">Achievement</p>
                <p id="join-fabric-achievement-value" class="join-fabric-achievement-value">-</p>
                <div class="join-fabric-achievement-progress" role="progressbar"
                    aria-label="Achievement Join Fabric" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                    <span id="join-fabric-achievement-bar"></span>
                </div>
            </article>
        </div>
    </div>
</div>

<input id="join-fabric-csrf" type="hidden" value="{{ csrf_token() }}">
<div id="join-fabric-config"
    data-scan-url="{{ route('join-fabric.scan') }}"
    data-scan-check-url="{{ route('join-fabric.scan.check') }}"
    data-repair-store-url="{{ route('join-fabric.scan.repair') }}"
    data-delete-url-template="{{ route('join-fabric.scans.destroy', ['scan' => '__SCAN_ID__']) }}"
    data-manual-store-url="{{ route('join-fabric.manual.store') }}"
    data-manual-update-url-template="{{ route('join-fabric.manual.update', ['scan' => '__SCAN_ID__']) }}"
    data-manual-delete-url-template="{{ route('join-fabric.manual.destroy', ['scan' => '__SCAN_ID__']) }}"
    data-resolve-url="{{ route('join-fabric.resolve') }}"
    data-position-url-template="{{ route('join-fabric.urgent.position', ['productUid' => '__PRODUCT_UID__']) }}"
    data-user-id="{{ auth()->id() }}"
    data-can-delete="{{ auth()->user()->can('join-fabric.scan-delete') ? '1' : '0' }}"
    data-can-manual="{{ auth()->user()->can('join-fabric.scan') ? '1' : '0' }}"
    data-can-urgent="{{ auth()->user()->can('join-fabric.urgent') ? '1' : '0' }}"></div>
<section id="schedule-scan-section"
    class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] sm:p-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
        <div class="w-full sm:max-w-xl">
            <label for="schedule-code" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Scan QR Schedule</label>
            <input id="schedule-code" name="schedule_code" type="text" autofocus autocomplete="off"
                placeholder="Scan atau masukkan kode schedule, contoh PS1-261124-R0"
                class="h-12 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-base text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
                data-resolve-url="{{ route('join-fabric.resolve') }}" required>
        </div>
        <button id="schedule-submit" type="button"
            class="inline-flex h-12 items-center justify-center rounded-lg bg-brand-500 px-5 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-wait disabled:opacity-60">
            Buka Schedule
        </button>
    </div>
</section>

<section id="schedule-content"
    class="mt-6 hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
    <div class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 sm:px-6">
        <div>
            <h3 id="schedule-heading" class="text-lg font-semibold capitalize text-gray-800 dark:text-white/90"></h3>
        </div>
        <div class="flex items-center gap-2">
            <button id="schedule-history" type="button" data-revision-history="[]"
                class="hidden rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                Lihat riwayat
            </button>
            <button id="change-schedule" type="button"
                class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                Ganti Schedule
            </button>
        </div>
    </div>

    <div id="schedule-empty"
        class="mx-5 mb-5 hidden rounded-xl border border-dashed border-gray-300 bg-white p-6 text-center text-sm text-gray-500 dark:border-gray-700 dark:bg-white/[0.03] dark:text-gray-400 sm:mx-6">
        Schedule ini belum memiliki roll produk untuk dipindai.
    </div>

    <div id="schedule-table-container" class="hidden min-w-0 px-5 pb-5 sm:px-6 sm:pb-6">
        <div id="join-fabric-sticky-controls" class="join-fabric-sticky-controls">
            <div id="join-fabric-scan-toolbar" class="mb-4 w-full max-w-[26rem]">
                @can('join-fabric.scan')
                <div class="flex items-end gap-2">
                    <div class="min-w-0 flex-1">
                        <label for="fabric-barcode" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Scan Barcode Kain</label>
                        <input id="fabric-barcode" name="barcode" type="text" autocomplete="off" disabled
                            placeholder="Scan barcode kain di sini…"
                            class="h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:disabled:bg-gray-800">
                    </div>
                    <button id="fabric-scan-submit" type="button" disabled
                        class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50">
                        Scan
                    </button>
                </div>
                @endcan
            </div>
            <div class="mb-3 flex w-full flex-wrap items-end gap-3">
                <div class="inline-flex max-w-full shrink-0 items-center gap-2">
                    <span id="join-fabric-status-label"
                        class="whitespace-nowrap text-xs font-medium text-gray-700 dark:text-gray-300">Status</span>
                    <div class="flex h-9 w-56 max-w-full items-center rounded-lg border border-gray-200 bg-gray-50 p-0.5 dark:border-gray-700 dark:bg-gray-800"
                        role="radiogroup" aria-labelledby="join-fabric-status-label" data-status-segment>
                        <button type="button" data-status-option="all" role="radio" aria-checked="true" tabindex="0"
                            class="inline-flex h-8 flex-1 items-center justify-center rounded-md px-2 text-xs font-medium text-gray-500 transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:text-gray-400 dark:hover:bg-white/5">
                            Semua
                        </button>
                        <button type="button" data-status-option="normal" role="radio" aria-checked="false" tabindex="-1"
                            class="inline-flex h-8 flex-1 items-center justify-center rounded-md px-2 text-xs font-medium text-gray-500 transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:text-gray-400 dark:hover:bg-white/5">
                            Normal
                        </button>
                        <button type="button" data-status-option="repair" role="radio" aria-checked="false" tabindex="-1"
                            class="inline-flex h-8 flex-1 items-center justify-center rounded-md px-2 text-xs font-medium text-gray-500 transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:text-gray-400 dark:hover:bg-white/5">
                            Repair
                        </button>
                    </div>
                    <select id="join-fabric-status-filter" class="sr-only" tabindex="-1" aria-hidden="true">
                        <option value="all">Semua</option>
                        <option value="normal">Normal</option>
                        <option value="repair">Repair</option>
                    </select>
                </div>
                <div class="inline-flex max-w-full shrink-0 items-center gap-2">
                    <span id="join-fabric-empty-slots-label"
                        class="whitespace-nowrap text-xs font-medium text-gray-700 dark:text-gray-300">Slot kosong</span>
                    <div class="flex h-9 w-56 max-w-full items-center rounded-lg border border-gray-200 bg-gray-50 p-0.5 dark:border-gray-700 dark:bg-gray-800"
                        role="radiogroup" aria-labelledby="join-fabric-empty-slots-label"
                        data-empty-slots-segment>
                        <button type="button" data-empty-slots-option="0" role="radio" aria-checked="true" tabindex="0"
                            class="inline-flex h-8 flex-1 items-center justify-center rounded-md px-2 text-xs font-medium text-gray-500 transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:text-gray-400 dark:hover:bg-white/5">
                            Sembunyikan
                        </button>
                        <button type="button" data-empty-slots-option="1" role="radio" aria-checked="false" tabindex="-1"
                            class="inline-flex h-8 flex-1 items-center justify-center rounded-md px-2 text-xs font-medium text-gray-500 transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:text-gray-400 dark:hover:bg-white/5">
                            Tampilkan
                        </button>
                    </div>
                    <input id="join-fabric-show-empty-slots" type="checkbox" class="sr-only" tabindex="-1" aria-hidden="true">
                </div>
                <div class="ml-auto flex min-w-0 flex-1 justify-end">
                    <p id="join-fabric-table-progress" class="whitespace-nowrap pb-2 text-right text-xs text-gray-500 dark:text-gray-400">
                        Terscan 0 dari 0 slot · Sisa 0
                    </p>
                </div>
            </div>
        </div>
        <div class="join-table-scroll min-w-0 rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <table id="join-fabric-table" class="join-compact-table join-compact-table--main join-compact-table--fabric-main w-full whitespace-nowrap" data-datatable>
                <colgroup>
                    <col style="width: 4%"><col style="width: 4.5%"><col style="width: 4.5%"><col style="width: 12%">
                    <col style="width: 8%"><col style="width: 6%"><col style="width: 3%"><col style="width: 6%">
                    <col style="width: 12.5%"><col style="width: 11.5%"><col style="width: 6%"><col style="width: 5%">
                    <col style="width: 9%"><col style="width: 8%">
                </colgroup>
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th class="sticky left-0 z-20 min-w-[4.5rem] whitespace-nowrap bg-white px-3 py-3 text-left dark:bg-gray-900 sm:px-4">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Jam</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">ID</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Customer</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Fabric</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Color</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">FT</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Foam</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Size Foam</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lot No</p></th>
                        <th class="min-w-[5.5rem] whitespace-nowrap px-3 py-3 text-center sm:px-4"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty</p></th>
                        <th class="px-5 py-3 text-left sm:px-6"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Remark</p></th>
                        <th class="sticky right-0 z-20 whitespace-nowrap bg-white px-5 py-3 text-center dark:bg-gray-900 sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p>
                        </th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</section>

<div id="urgent-product-modal" style="z-index: 1000003; background-color: rgba(17, 24, 39, 0.68)"
    class="fixed inset-0 hidden items-center justify-center overflow-y-auto p-2 sm:p-4"
    role="dialog" aria-modal="true" aria-labelledby="urgent-product-title">
    <div style="max-width: 42rem"
        class="my-auto flex max-h-[calc(100dvh-1rem)] w-full flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-700 dark:bg-gray-900 sm:max-h-[calc(100dvh-2rem)]">
        <div class="flex shrink-0 items-center justify-between border-b border-gray-200 px-4 py-3 dark:border-gray-700 sm:px-5">
            <div>
                <h2 id="urgent-product-title" class="text-base font-semibold text-gray-800 dark:text-white/90">Tambah Barang Urgent</h2>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">Informasi barang dari Item Master</p>
            </div>
            <button type="button" data-close-urgent-modal aria-label="Tutup modal"
                class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-gray-500 transition hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white">
                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M4.22 4.22a.75.75 0 0 1 1.06 0L10 8.94l4.72-4.72a.75.75 0 1 1 1.06 1.06L11.06 10l4.72 4.72a.75.75 0 0 1-1.06 1.06L10 11.06l-4.72 4.72a.75.75 0 1 1-1.06-1.06L8.94 10 4.22 5.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                </svg>
            </button>
        </div>
        <form id="urgent-product-form" class="flex min-h-0 flex-1 flex-col">
            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-3 sm:p-5">
                <section>
                    <h3 class="mb-2 text-sm font-semibold text-gray-800 dark:text-white/90">Informasi barang</h3>
                    <dl class="grid grid-cols-1 gap-x-5 gap-y-2 rounded-xl border border-gray-200 bg-gray-50 p-3 sm:grid-cols-2 dark:border-gray-700 dark:bg-gray-800/50">
                        <div><dt class="text-[11px] text-gray-500 dark:text-gray-400">ID Barang</dt><dd id="urgent-info-id" class="break-words text-xs font-medium text-gray-800 dark:text-white/90"></dd></div>
                        <div><dt class="text-[11px] text-gray-500 dark:text-gray-400">Customer</dt><dd id="urgent-info-customer" class="break-words text-xs font-medium text-gray-800 dark:text-white/90"></dd></div>
                        <div><dt class="text-[11px] text-gray-500 dark:text-gray-400">Model</dt><dd id="urgent-info-model" class="break-words text-xs font-medium text-gray-800 dark:text-white/90"></dd></div>
                        <div><dt class="text-[11px] text-gray-500 dark:text-gray-400">Fabric Code</dt><dd id="urgent-info-fabric-code" class="break-words text-xs font-medium text-gray-800 dark:text-white/90"></dd></div>
                        <div><dt class="text-[11px] text-gray-500 dark:text-gray-400">Fabric</dt><dd id="urgent-info-fabric" class="break-words text-xs font-medium text-gray-800 dark:text-white/90"></dd></div>
                        <div><dt class="text-[11px] text-gray-500 dark:text-gray-400">Color</dt><dd id="urgent-info-color" class="break-words text-xs font-medium text-gray-800 dark:text-white/90"></dd></div>
                        <div><dt class="text-[11px] text-gray-500 dark:text-gray-400">FT</dt><dd id="urgent-info-ft" class="break-words text-xs font-medium text-gray-800 dark:text-white/90"></dd></div>
                        <div><dt class="text-[11px] text-gray-500 dark:text-gray-400">Foam</dt><dd id="urgent-info-foam" class="break-words text-xs font-medium text-gray-800 dark:text-white/90"></dd></div>
                        <div><dt class="text-[11px] text-gray-500 dark:text-gray-400">WIP Code</dt><dd id="urgent-info-wip-code" class="break-words text-xs font-medium text-gray-800 dark:text-white/90"></dd></div>
                        <div><dt class="text-[11px] text-gray-500 dark:text-gray-400">Qty/Roll</dt><dd id="urgent-info-qty-roll" class="break-words text-xs font-medium text-gray-800 dark:text-white/90"></dd></div>
                        <div><dt class="text-[11px] text-gray-500 dark:text-gray-400">Speed</dt><dd id="urgent-info-speed" class="break-words text-xs font-medium text-gray-800 dark:text-white/90"></dd></div>
                    </dl>
                </section>
                <section class="space-y-3">
                    <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">Input</h3>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="urgent-rolls" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Jumlah roll</label>
                            <input id="urgent-rolls" type="number" min="1" max="50" step="1" required
                                class="h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 outline-none focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            <p id="urgent-rolls-error" class="mt-1 hidden text-xs text-error-600 dark:text-error-400"></p>
                        </div>
                        <div>
                            <label for="urgent-anchor" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Sisipkan setelah No.</label>
                            <select id="urgent-anchor" required
                                class="h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 outline-none focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"></select>
                            <p id="urgent-anchor-error" class="mt-1 hidden text-xs text-error-600 dark:text-error-400"></p>
                        </div>
                        <div>
                            <label for="urgent-preparation" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Preparation (menit)</label>
                            <input id="urgent-preparation" type="number" min="0" max="1440" step="1" value="0"
                                class="h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 outline-none focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            <p id="urgent-preparation-error" class="mt-1 hidden text-xs text-error-600 dark:text-error-400"></p>
                        </div>
                        <div class="sm:col-span-2">
                            <label for="urgent-note" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Catatan</label>
                            <textarea id="urgent-note" rows="2" maxlength="1000"
                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 outline-none focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"></textarea>
                            <p id="urgent-note-error" class="mt-1 hidden text-xs text-error-600 dark:text-error-400"></p>
                        </div>
                    </div>
                    <div class="rounded-xl border border-brand-200 bg-brand-50 p-3 text-sm dark:border-brand-500/30 dark:bg-brand-500/10">
                        <p id="urgent-meter-preview" class="font-semibold text-brand-700 dark:text-brand-300"></p>
                        <p id="urgent-time-preview" class="mt-1 text-gray-600 dark:text-gray-300"></p>
                        <p id="urgent-overtime-warning" class="mt-2 hidden text-xs font-medium text-warning-700 dark:text-warning-300"></p>
                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Jam perkiraan; sistem menghitung ulang jadwal saat disimpan.</p>
                    </div>
                </section>
            </div>
            <div class="flex shrink-0 flex-col-reverse gap-2 border-t border-gray-200 p-3 dark:border-gray-700 sm:flex-row sm:justify-end sm:px-5">
                <button type="button" data-close-urgent-modal
                    class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Batal</button>
                <button id="urgent-save-button" type="submit"
                    class="inline-flex h-10 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white hover:bg-brand-600 disabled:cursor-wait disabled:opacity-60">Simpan &amp; Lanjutkan Scan</button>
            </div>
        </form>
    </div>
</div>
<div id="trial-manual-modal" style="z-index: 1000004; background-color: rgba(17, 24, 39, 0.68)"
    class="fixed inset-0 hidden items-center justify-center overflow-y-auto p-2 sm:p-4"
    role="dialog" aria-modal="true" aria-labelledby="trial-manual-title">
    <div style="max-width: 42rem"
        class="my-auto flex max-h-[calc(100dvh-1rem)] w-full flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-700 dark:bg-gray-900 sm:max-h-[calc(100dvh-2rem)]">
        <div class="flex shrink-0 items-center justify-between border-b border-gray-200 px-4 py-3 dark:border-gray-700 sm:px-5">
            <div>
                <h2 id="trial-manual-title" class="text-base font-semibold text-gray-800 dark:text-white/90">Input Manual Trial</h2>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">Pemakaian kain Trial tidak mengurangi stok Warehouse Fabric.</p>
            </div>
            <button type="button" data-close-manual-modal aria-label="Tutup modal"
                class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-gray-500 transition hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white">
                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M4.22 4.22a.75.75 0 0 1 1.06 0L10 8.94l4.72-4.72a.75.75 0 1 1 1.06 1.06L11.06 10l4.72-4.72a.75.75 0 0 1-1.06 1.06L10 11.06l-4.72 4.72a.75.75 0 0 1-1.06-1.06L8.94 10 4.22 5.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                </svg>
            </button>
        </div>
        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-3 sm:p-5">
            <dl class="grid grid-cols-2 gap-x-4 gap-y-2 rounded-xl border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/50">
                <div><dt class="text-[11px] text-gray-500 dark:text-gray-400">Customer</dt><dd id="manual-info-customer" class="break-words text-xs font-medium text-gray-800 dark:text-white/90"></dd></div>
                <div><dt class="text-[11px] text-gray-500 dark:text-gray-400">Fabric</dt><dd id="manual-info-fabric" class="break-words text-xs font-medium text-gray-800 dark:text-white/90"></dd></div>
                <div><dt class="text-[11px] text-gray-500 dark:text-gray-400">Color</dt><dd id="manual-info-color" class="break-words text-xs font-medium text-gray-800 dark:text-white/90"></dd></div>
                <div><dt class="text-[11px] text-gray-500 dark:text-gray-400">Jadwal meter / roll</dt><dd id="manual-info-schedule" class="text-xs font-medium text-gray-800 dark:text-white/90"></dd></div>
            </dl>
            <section>
                <h3 class="mb-2 text-sm font-semibold text-gray-800 dark:text-white/90">Input yang sudah ada</h3>
                <div id="manual-entry-list" class="space-y-2"></div>
            </section>
            <form id="trial-manual-form" class="space-y-3 rounded-xl border border-gray-200 p-3 dark:border-gray-700 sm:p-4">
                <h3 id="trial-manual-form-title" class="text-sm font-semibold text-gray-800 dark:text-white/90">Tambah input</h3>
                <div>
                    <label for="manual-lot-fabric" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Lot No kain</label>
                    <input id="manual-lot-fabric" type="text" maxlength="100" required
                        class="h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 outline-none focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                </div>
                <div>
                    <label for="manual-qty-fabric" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Qty pemakaian (meter)</label>
                    <input id="manual-qty-fabric" type="number" min="0.01" max="99999999.99" step="0.01" required
                        class="h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 outline-none focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                </div>
                <div>
                    <label for="manual-notes" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Catatan (opsional)</label>
                    <textarea id="manual-notes" rows="2" maxlength="1000"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 outline-none focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"></textarea>
                </div>
                <p id="manual-form-error" class="hidden text-xs text-error-600 dark:text-error-400"></p>
            </form>
        </div>
        <div class="flex shrink-0 flex-col-reverse gap-2 border-t border-gray-200 p-3 dark:border-gray-700 sm:flex-row sm:justify-end sm:px-5">
            <button type="button" data-close-manual-modal
                class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Batal</button>
            <button id="trial-manual-save" type="submit" form="trial-manual-form"
                class="inline-flex h-10 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white hover:bg-brand-600 disabled:cursor-wait disabled:opacity-60">Simpan</button>
        </div>
    </div>
</div>
@include('components.join-icon-action-button')
<script id="join-fabric-schedule-configuration" type="application/json">@json(config('sch_prod'))</script>
@endsection
