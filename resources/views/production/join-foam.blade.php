@extends('layouts.app')

@section('title', 'Join Foam | Asakai Flame Laminate')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Join Foam</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Scan schedule lalu scan barcode foam untuk mencatat hasil
        produksi.</p>
</div>

<input id="join-foam-csrf" type="hidden" value="{{ csrf_token() }}">

<div id="join-foam-notice" class="mb-5 hidden rounded-lg border px-4 py-3 text-sm" role="status" aria-live="polite">
</div>

<section id="schedule-scan-section"
    class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3 sm:p-6">
    <form id="schedule-scan-form" class="flex flex-col gap-3 sm:flex-row sm:items-end">
        <div class="w-full sm:max-w-xl">
            <label for="schedule-code" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Scan QR
                Schedule</label>
            <input id="schedule-code" name="schedule_code" type="text" autofocus autocomplete="off"
                placeholder="Scan atau masukkan kode schedule, contoh wip-261014"
                class="h-12 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-base text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
                required>
        </div>
        <button id="schedule-submit" type="submit"
            class="inline-flex h-12 items-center justify-center rounded-lg bg-brand-500 px-5 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-wait disabled:opacity-60">
            Buka Schedule
        </button>
    </form>
</section>

<section id="schedule-content"
    class="mt-6 hidden overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
    <div class="flex flex-wrap items-start justify-between gap-3 px-5 py-4 sm:px-6 sm:py-5">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h3 id="schedule-heading" class="text-lg font-semibold capitalize text-gray-800 dark:text-white/90">
                </h3>
            </div>
            <p id="schedule-summary" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p>
        </div>
        <button id="change-schedule" type="button"
            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
            Ganti Schedule
        </button>
    </div>

    <div id="schedule-empty"
        class="mx-5 mb-5 hidden rounded-xl border border-dashed border-gray-300 bg-white p-6 text-center text-sm text-gray-500 dark:border-gray-700 dark:bg-white/3 dark:text-gray-400 sm:mx-6">
        Schedule ini belum memiliki baris WIP.
    </div>

    <div id="schedule-table-container" class="hidden min-w-0 px-5 pb-5 sm:px-6 sm:pb-6">
        <div
            class="custom-scrollbar data-table-scroll-wrapper min-w-0 overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <table id="join-foam-table" class="w-full whitespace-nowrap" style="min-width: 1600px;" data-datatable
                data-datatable-scroll data-datatable-no-search data-datatable-top-end="#join-foam-scan-toolbar"
                data-datatable-page-length="10">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th class="sticky left-0 z-20 bg-white px-5 py-3 text-left dark:bg-gray-900 sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Tipe</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">WIP Code</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Type Foam</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Foam Code</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Foam Alternatif</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty Foam</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Width</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Thickness</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim Width</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">FT</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll Alt</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Meter</p>
                        </th>
                        <th class="px-5 py-3 text-left sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Status / Aktual</p>
                        </th>
                        <th
                            class="sticky right-0 z-20 min-w-[12rem] bg-white px-5 py-3 text-left dark:bg-gray-900 sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p>
                        </th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</section>

<div id="join-foam-scan-toolbar" class="w-full min-w-[18rem] sm:w-[26rem]">
    <form id="foam-scan-form" class="flex items-end gap-2">
        <div class="min-w-0 flex-1">
            <label for="foam-barcode" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Scan
                Barcode Foam</label>
            <input id="foam-barcode" name="barcode" type="text" autocomplete="off" disabled
                placeholder="Scan barcode foam di sini..."
                class="h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:disabled:bg-gray-800">
        </div>
        <button id="foam-scan-submit" type="submit" disabled
            class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg bg-brand-500 px-3 text-xs font-medium text-white transition hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50">
            Scan
        </button>
    </form>
</div>

<div id="join-foam-history-modal"
    class="join-foam-detail-modal fixed inset-0 z-[999999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6"
    role="dialog" aria-modal="true" aria-labelledby="join-foam-history-title">
    <div
        class="relative my-auto flex w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900">
        <header
            class="flex shrink-0 items-start justify-between gap-4 border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
            <div>
                <h2 id="join-foam-history-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Riwayat
                </h2>
                <p id="join-foam-history-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p>
            </div>
            <button id="close-join-foam-history" type="button" aria-label="Tutup riwayat scan"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                </svg>
            </button>
        </header>
        <div class="min-h-0 flex-1 overflow-y-auto p-5 sm:p-6">
            <div id="join-foam-scan-history-panel">
                <p id="join-foam-history-progress" class="mb-3 text-sm font-medium text-gray-700 dark:text-gray-300">
                </p>
                <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-800">
                    <table class="w-full min-w-[50rem] text-left">
                        <thead class="bg-gray-50 dark:bg-gray-800/50">
                            <tr>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Lot Looper
                                </th>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Foam</th>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Lot Foaming
                                </th>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Roll WIP</th>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Aktual (m)
                                </th>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Scrim</th>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Jam Scan</th>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="join-foam-history-rows" class="divide-y divide-gray-100 dark:divide-gray-800">
                        </tbody>
                    </table>
                </div>
                <p id="join-foam-history-empty"
                    class="hidden py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                    Belum ada scan untuk baris WIP ini.</p>
            </div>
            <div id="join-foam-trial-history-panel" class="hidden">
                <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-800">
                    <table class="w-full min-w-[36rem] text-left">
                        <thead class="bg-gray-50 dark:bg-gray-800/50">
                            <tr>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Waktu</th>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Meter</th>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Roll Looper
                                </th>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">User</th>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="join-foam-trial-history-rows" class="divide-y divide-gray-100 dark:divide-gray-800">
                        </tbody>
                    </table>
                </div>
                <p id="join-foam-trial-history-empty"
                    class="hidden py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                    Belum ada input trial untuk baris WIP ini.</p>
            </div>
        </div>
    </div>
</div>

<div id="join-foam-trial-modal"
    class="join-foam-detail-modal fixed inset-0 z-[999999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6"
    role="dialog" aria-modal="true" aria-labelledby="join-foam-trial-title">
    <div
        class="join-foam-trial-dialog relative my-auto flex w-full flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900">
        <header
            class="flex shrink-0 items-start justify-between gap-4 border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
            <div>
                <h2 id="join-foam-trial-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Isi Trial
                </h2>
                <p id="join-foam-trial-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p>
            </div>
            <button id="close-join-foam-trial" type="button" aria-label="Tutup input trial"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                </svg>
            </button>
        </header>
        <form id="join-foam-trial-form" class="space-y-4 p-5 sm:p-6">
            <div>
                <label for="join-foam-trial-meter"
                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                    Meter terpakai
                </label>
                <input id="join-foam-trial-meter" name="meter" type="number" min="0.01" step="0.01" required
                    class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
            </div>
            <div>
                <label for="join-foam-trial-roll"
                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                    Roll yang dipakai <span class="font-normal text-gray-500 dark:text-gray-400">(opsional)</span>
                </label>
                <select id="join-foam-trial-roll" name="warehouse_foam_id"
                    class="h-11 w-full rounded-lg border border-gray-300 bg-white px-4 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">Tidak dipilih, hanya catat Aktual</option>
                </select>
            </div>
            <div>
                <label for="join-foam-trial-scrim-roll"
                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                    Roll scrim yang dipakai <span class="font-normal text-gray-500 dark:text-gray-400">(opsional)</span>
                </label>
                <select id="join-foam-trial-scrim-roll" name="warehouse_scrim_id"
                    class="h-11 w-full rounded-lg border border-gray-300 bg-white px-4 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">Tidak dipilih, hanya catat Aktual</option>
                </select>
            </div>
            <div class="flex justify-end gap-3">
                <button type="button" id="cancel-join-foam-trial"
                    class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                    Batal
                </button>
                <button type="submit" id="save-join-foam-trial"
                    class="inline-flex h-10 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-wait disabled:opacity-60">
                    Simpan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    (() => {
        const csrfToken = document.getElementById('join-foam-csrf').value;
        const notice = document.getElementById('join-foam-notice');
        const scheduleSection = document.getElementById('schedule-scan-section');
        const scheduleForm = document.getElementById('schedule-scan-form');
        const scheduleInput = document.getElementById('schedule-code');
        const scheduleSubmit = document.getElementById('schedule-submit');
        const scheduleContent = document.getElementById('schedule-content');
        const scheduleHeading = document.getElementById('schedule-heading');
        const scheduleSummary = document.getElementById('schedule-summary');
        const scheduleEmpty = document.getElementById('schedule-empty');
        const tableContainer = document.getElementById('schedule-table-container');
        const table = document.getElementById('join-foam-table');
        const scanForm = document.getElementById('foam-scan-form');
        const scanInput = document.getElementById('foam-barcode');
        const scanSubmit = document.getElementById('foam-scan-submit');
        const historyModal = document.getElementById('join-foam-history-modal');
        const historyTitle = document.getElementById('join-foam-history-title');
        const historySubtitle = document.getElementById('join-foam-history-subtitle');
        const historyProgress = document.getElementById('join-foam-history-progress');
        const scanHistoryPanel = document.getElementById('join-foam-scan-history-panel');
        const historyRows = document.getElementById('join-foam-history-rows');
        const historyEmpty = document.getElementById('join-foam-history-empty');
        const trialHistoryPanel = document.getElementById('join-foam-trial-history-panel');
        const trialHistoryRows = document.getElementById('join-foam-trial-history-rows');
        const trialHistoryEmpty = document.getElementById('join-foam-trial-history-empty');
        const trialModal = document.getElementById('join-foam-trial-modal');
        const trialForm = document.getElementById('join-foam-trial-form');
        const trialMeter = document.getElementById('join-foam-trial-meter');
        const trialRoll = document.getElementById('join-foam-trial-roll');
        const trialScrimRoll = document.getElementById('join-foam-trial-scrim-roll');
        const trialSubtitle = document.getElementById('join-foam-trial-subtitle');
        document.body.append(historyModal, trialModal);
        const scheduleEndpoint = @json(route('join-foam.schedule'));
        const scanEndpoint = @json(route('join-foam.scan'));
        const deleteEndpoint = @json(url('/production/join-foam/scan'));
        const trialRollsEndpoint = @json(route('join-foam.trial-usage.rolls', ['id' => '__ID__']));
        const trialScrimsEndpoint = @json(route('join-foam.trial-usage.scrims', ['id' => '__ID__']));
        const trialStoreEndpoint = @json(route('join-foam.trial-usage.store', ['id' => '__ID__']));
        const trialDeleteEndpoint = @json(route('join-foam.trial-usage.destroy', ['usage' => '__ID__']));
        const canDeleteScans = @json(auth()->user()->can('join-foam.scan-delete'));
        const canInputTrial = @json(auth()->user()->can('join-foam.trial-input'));
        let schedule = null;
        let summary = null;
        let itemsById = new Map();
        let rowIndexesById = new Map();
        let dataTable = null;
        let historyItemId = null;
        let trialItemId = null;
        let focusAfterScanTimer = null;
        let scanAudioContext = null;

        table.addEventListener('datatable:configuring', (event) => {
            event.detail.options.columnDefs = [
                { targets: [0, 16], orderable: false, searchable: false },
                {
                    targets: 15,
                    render: {
                        _: 'display',
                        sort: 'sort',
                        type: 'sort',
                        filter: 'filter',
                    },
                    createdCell(cell, cellData) {
                        cell.dataset.order = String(cellData.sort);
                    },
                },
            ];
        });

        table.addEventListener('datatable:initialized', (event) => {
            dataTable = event.detail.dataTable;
            dataTable.on('draw', updateVisibleRows);
        }, { once: true });

        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, (character) => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            })[character]);
        }

        function closeTrialModal() {
            trialModal.classList.add('hidden');
            trialModal.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
            trialItemId = null;
        }

        async function openTrialModal(item) {
            trialItemId = Number(item.id);
            trialSubtitle.textContent = `${item.wip_code || '-'} · Foam Code ${item.foam_code || '-'}`;
            trialMeter.value = '';
            trialRoll.innerHTML = '<option value="">Tidak dipilih, hanya catat Aktual</option>';
            trialScrimRoll.innerHTML = '<option value="">Tidak dipilih, hanya catat Aktual</option>';
            try {
                const [foamResponse, scrimResponse] = await Promise.all([
                    fetch(trialRollsEndpoint.replace('__ID__', encodeURIComponent(item.id)), {
                        headers: { Accept: 'application/json' },
                    }),
                    fetch(trialScrimsEndpoint.replace('__ID__', encodeURIComponent(item.id)), {
                        headers: { Accept: 'application/json' },
                    }),
                ]);
                const [foamData, scrimData] = await Promise.all([foamResponse.json(), scrimResponse.json()]);
                if (!foamResponse.ok || !scrimResponse.ok) {
                    throw new Error(foamData.message || scrimData.message || 'Gagal memuat daftar roll.');
                }
                foamData.rolls.forEach((roll) => {
                    const option = document.createElement('option');
                    option.value = String(roll.id);
                    option.textContent = `${roll.lot_looper || '-'} · sisa ${formatNumber(roll.qty_remaining)} m · masuk ${roll.received_at || '-'}`;
                    trialRoll.appendChild(option);
                });
                scrimData.rolls.forEach((roll) => {
                    const option = document.createElement('option');
                    option.value = String(roll.id);
                    const rollNo = roll.roll_no ? ` · Roll ${roll.roll_no}` : '';
                    option.textContent = `${roll.lot_production || '-'}${rollNo} · sisa ${formatNumber(roll.qty_remaining)} m · masuk ${roll.received_at || '-'}`;
                    trialScrimRoll.appendChild(option);
                });
                trialModal.classList.remove('hidden');
                trialModal.classList.add('flex');
                document.body.classList.add('overflow-hidden');
                trialMeter.focus();
            } catch (error) {
                showNotice(error.message, 'error');
            }
        }

        function formatNumber(value) {
            return Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 3 });
        }

        function formatMeter(value) {
            return Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
        }

        function statusBadge(item) {
            const actualMeter = Number(item.actual_meter || 0);
            const targetMeter = Number(item.target_meter || 0);
            const hasActual = item.wip_type === 'TRIAL'
                ? actualMeter > 0
                : Number(item.actual_roll || 0) > 0;
            const targetReached = item.wip_type === 'TRIAL'
                ? targetMeter > 0 && actualMeter >= targetMeter
                : Number(item.target_roll || 0) > 0
                    && Number(item.actual_roll || 0) >= Number(item.target_roll || 0);
            const status = String(item.status || 'Belum mulai');
            const actualDisplay = formatMeter(actualMeter);
            const targetDisplay = formatMeter(targetMeter);
            const rollProgress = Number(item.roll_alt || 0) > 0
                ? ` · Utama ${Number(item.actual_roll_utama || 0)}/${Number(item.roll_utama || 0)} roll, Alt ${Number(item.actual_roll_alt || 0)}/${Number(item.roll_alt || 0)} roll`
                : '';
            const badgeText = hasActual ? `${actualDisplay} m` : 'Belum jalan';
            const badgeClass = !hasActual
                ? 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300'
                : (targetReached
                    ? 'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400'
                    : 'bg-warning-50 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400');
            const title = `${status} · Aktual ${actualDisplay} dari target ${targetDisplay} m${rollProgress} · WIP terbentuk: ${Number(item.wip_rolls_formed || 0)} roll, menunggu: ${Number(item.wip_pending_scans || 0)} scan`;

            return {
                display: `<span title="${escapeHtml(title)}" data-order="${actualMeter}" class="inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium ${badgeClass}">${escapeHtml(badgeText)}</span>`,
                sort: actualMeter,
                filter: `${status} ${badgeText}`,
            };
        }

        function showNotice(message, type) {
            const icon = type === 'success' ? 'success' : type === 'warning' ? 'warning' : 'error';
            playNotificationSound(type);

            if (window.Swal?.fire) {
                window.Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon,
                    title: message,
                    showConfirmButton: false,
                    timer: type === 'error' ? 5000 : 3500,
                    timerProgressBar: true,
                    width: 'min(28rem, calc(100vw - 2rem))',
                });
                return;
            }

            notice.textContent = message;
            notice.className = type === 'success'
                ? 'mb-5 rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400'
                : type === 'warning'
                    ? 'mb-5 rounded-lg border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-700 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-400'
                    : 'mb-5 rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400';
            notice.classList.remove('hidden');
        }

        function flashInput(type) {
            scanInput.classList.remove('join-foam-scan-success', 'join-foam-scan-error');
            void scanInput.offsetWidth;
            scanInput.classList.add(type === 'success' ? 'join-foam-scan-success' : 'join-foam-scan-error');
            window.setTimeout(() => scanInput.classList.remove('join-foam-scan-success', 'join-foam-scan-error'), 1500);
        }

        function prepareScanAudio() {
            const AudioContextClass = window.AudioContext || window.webkitAudioContext;
            if (!AudioContextClass) {
                return;
            }

            try {
                scanAudioContext ??= new AudioContextClass();
                if (scanAudioContext.state === 'suspended') {
                    scanAudioContext.resume().catch((error) => {
                        console.warn('Audio scan Join Foam tidak dapat diaktifkan.', error);
                    });
                }
            } catch (error) {
                scanAudioContext = null;
                console.warn('Audio scan Join Foam tidak tersedia.', error);
            }
        }

        function playNotificationSound(type) {
            prepareScanAudio();
            if (!scanAudioContext) {
                return;
            }

            const play = () => {
                if (scanAudioContext.state !== 'running') {
                    return;
                }

                const notes = type === 'success'
                    ? [{ frequency: 880, delay: 0 }, { frequency: 1175, delay: 0.14 }]
                    : [{ frequency: 220, delay: 0 }, { frequency: 165, delay: 0.18 }];
                const start = scanAudioContext.currentTime;

                notes.forEach(({ frequency, delay }) => {
                    const oscillator = scanAudioContext.createOscillator();
                    const gain = scanAudioContext.createGain();
                    const noteStart = start + delay;

                    oscillator.type = 'sine';
                    oscillator.frequency.setValueAtTime(frequency, noteStart);
                    gain.gain.setValueAtTime(0.0001, noteStart);
                    gain.gain.exponentialRampToValueAtTime(0.12, noteStart + 0.015);
                    gain.gain.exponentialRampToValueAtTime(0.0001, noteStart + 0.15);
                    oscillator.connect(gain);
                    gain.connect(scanAudioContext.destination);
                    oscillator.start(noteStart);
                    oscillator.stop(noteStart + 0.16);
                });
            };

            if (scanAudioContext.state === 'running') {
                play();
                return;
            }

            scanAudioContext.resume().then(play).catch((error) => {
                console.warn('Audio notifikasi Join Foam tidak dapat diputar.', error);
            });
        }

        async function sendJson(url, method, payload) {
            const response = await fetch(url, {
                method,
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: payload ? JSON.stringify(payload) : undefined
            });

            const contentType = response.headers.get('content-type') || '';
            if (!contentType.includes('application/json')) {
                throw new Error('Server tidak mengembalikan respons JSON. Periksa sesi login dan konfigurasi endpoint.');
            }
            const data = await response.json();
            if (!response.ok) {
                throw new Error(data.message || 'Permintaan gagal diproses.');
            }
            return data;
        }

        trialForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!trialItemId) {
                return;
            }
            const saveButton = document.getElementById('save-join-foam-trial');
            saveButton.disabled = true;
            try {
                const payload = {
                    meter: trialMeter.value,
                    warehouse_foam_id: trialRoll.value || null,
                    warehouse_scrim_id: trialScrimRoll.value || null,
                };
                const data = await sendJson(
                    trialStoreEndpoint.replace('__ID__', encodeURIComponent(trialItemId)),
                    'POST',
                    payload,
                );
                updateTableRow(data.item, true);
                summary = data.summary;
                updateSummary();
                if (historyItemId === Number(data.item.id)) {
                    renderHistory(data.item);
                }
                closeTrialModal();
                showNotice(data.message, 'success');
            } catch (error) {
                showNotice(error.message, 'error');
            } finally {
                saveButton.disabled = false;
            }
        });

        trialHistoryRows.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-delete-trial-usage-id]');
            if (!button) {
                return;
            }
            const confirmation = await window.Swal.fire({
                icon: 'warning',
                title: 'Batalkan input trial?',
                text: 'Stok foam dan scrim yang dipakai akan dikembalikan.',
                showCancelButton: true,
                confirmButtonText: 'Ya, batalkan',
                cancelButtonText: 'Kembali',
                confirmButtonColor: '#f04438',
            });
            if (!confirmation.isConfirmed) {
                return;
            }
            button.disabled = true;
            try {
                const data = await sendJson(
                    trialDeleteEndpoint.replace('__ID__', encodeURIComponent(button.dataset.deleteTrialUsageId)),
                    'DELETE',
                );
                updateTableRow(data.item, true);
                summary = data.summary;
                updateSummary();
                renderHistory(data.item);
                showNotice(data.message, 'success');
            } catch (error) {
                button.disabled = false;
                showNotice(error.message, 'error');
            }
        });

        function renderRow(item) {
            return [
                '',
                item.wip_type === 'TRIAL'
                    ? '<span class="inline-flex rounded-full bg-warning-50 px-2.5 py-1 text-xs font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">TRIAL</span>'
                    : '<span class="inline-flex rounded-full bg-brand-50 px-2.5 py-1 text-xs font-medium text-brand-700 dark:bg-brand-500/10 dark:text-brand-400">REGULAR</span>',
                `<span class="font-medium text-gray-800 dark:text-white/90">${escapeHtml(item.wip_code || '-')}</span>`,
                `<span class="text-gray-800 dark:text-white/90">${escapeHtml(item.type_foam || '-')}</span>`,
                `<span class="text-gray-800 dark:text-white/90">${escapeHtml(item.foam_code || '-')}</span>`,
                `<span class="text-gray-800 dark:text-white/90">${escapeHtml(item.foam_alt || '-')}</span>`,
                `<span class="text-gray-800 dark:text-white/90">${escapeHtml(item.qty_foam ?? '-')}</span>`,
                `<span class="text-gray-800 dark:text-white/90">${escapeHtml(item.width ?? '-')}</span>`,
                `<span class="text-gray-800 dark:text-white/90">${escapeHtml(item.thickness ?? '-')}</span>`,
                `<span class="text-gray-800 dark:text-white/90">${escapeHtml(item.scrim || '-')}</span>`,
                `<span class="text-gray-800 dark:text-white/90">${escapeHtml(item.scrim_width ?? '-')}</span>`,
                `<span class="text-gray-800 dark:text-white/90">${escapeHtml(item.ft ?? '-')}</span>`,
                `<span class="text-gray-800 dark:text-white/90">${item.wip_type === 'TRIAL' && !item.target_roll ? '-' : `${formatNumber(item.actual_roll)} / ${formatNumber(item.target_roll)}`}</span>`,
                `<span class="text-gray-800 dark:text-white/90">${item.wip_type === 'TRIAL' || Number(item.roll_alt || 0) === 0 ? '-' : `${formatNumber(item.actual_roll_alt)} / ${formatNumber(item.roll_alt)}`}</span>`,
                `<span class="text-gray-800 dark:text-white/90">${formatNumber(item.target_meter)}</span>`,
                {
                    ...statusBadge(item),
                    type: Number(item.actual_meter || 0),
                },
                `<div class="flex min-w-max items-center gap-2"><button type="button" data-history-item-id="${escapeHtml(item.id)}" class="inline-flex items-center rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Riwayat</button>${canInputTrial && item.wip_type === 'TRIAL' ? `<button type="button" data-trial-item-id="${escapeHtml(item.id)}" class="inline-flex items-center rounded-lg border border-brand-200 px-3 py-1.5 text-xs font-medium text-brand-600 transition hover:bg-brand-50 dark:border-brand-500/30 dark:text-brand-400 dark:hover:bg-brand-500/10">Isi Trial</button>` : ''}</div>`
            ];
        }

        function updateSummary() {
            if (!schedule || !summary) {
                return;
            }
            const altSummary = Number(summary.target_roll_alt || 0) > 0
                ? ` · Roll alt: ${formatNumber(summary.actual_roll_alt)} / ${formatNumber(summary.target_roll_alt)}`
                : '';
            scheduleSummary.textContent = `${schedule.wip_id} · ${summary.wip_count} WIP · Roll scan: ${formatNumber(summary.actual_roll)} / ${formatNumber(summary.target_roll)}${altSummary} · Roll WIP: ${formatNumber(summary.wip_rolls || 0)} · Total meter: ${formatNumber(summary.actual_meter)} / ${formatNumber(summary.target_meter)}`;
        }

        function updateVisibleRows() {
            if (!dataTable) {
                return;
            }
            const info = dataTable.page.info();
            dataTable.rows({ page: 'current' }).nodes().each((row, index) => {
                const numberCell = row.querySelector('td:first-child');
                if (numberCell) {
                    numberCell.textContent = String(info.start + index + 1);
                }
                const item = itemsById.get(Number(row.querySelector('[data-history-item-id]')?.dataset.historyItemId));
                row.classList.toggle('join-foam-row-complete', item?.status === 'Selesai');
            });
        }

        function updateTableRow(item, highlight = false) {
            itemsById.set(Number(item.id), item);
            const rowIndex = rowIndexesById.get(Number(item.id));
            if (rowIndex === undefined || !dataTable) {
                return;
            }

            dataTable.row(rowIndex).data(renderRow(item));
            const statusCell = dataTable.cell(rowIndex, 15).node();
            if (statusCell) {
                statusCell.dataset.order = String(Number(item.actual_meter || 0));
            }
            const orderedIndexes = dataTable.rows({ order: 'applied', search: 'applied' }).indexes().toArray();
            const displayPosition = orderedIndexes.indexOf(rowIndex);
            if (displayPosition >= 0) {
                dataTable.page(Math.floor(displayPosition / dataTable.page.len())).draw(false);
            } else {
                dataTable.draw(false);
            }

            if (highlight) {
                const row = dataTable.row(rowIndex).node();
                if (row) {
                    row.classList.remove('join-foam-row-highlight');
                    void row.offsetWidth;
                    row.classList.add('join-foam-row-highlight');
                    window.setTimeout(() => row.classList.remove('join-foam-row-highlight'), 1800);
                }
            }
        }

        function renderHistory(item) {
            const isTrial = item.wip_type === 'TRIAL';
            historyTitle.textContent = isTrial ? 'Riwayat Input Trial' : 'Riwayat Scan';
            scanHistoryPanel.classList.toggle('hidden', isTrial);
            historyProgress.textContent = `Utama ${formatNumber(item.actual_roll_utama)} / ${formatNumber(item.roll_utama)} roll · Alt ${formatNumber(item.actual_roll_alt)} / ${formatNumber(item.roll_alt)} roll`;
            historyRows.innerHTML = item.scans.map((scan) => `
                <tr>
                    <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(scan.lot_looper || '-')}</td>
                    <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">
                        ${escapeHtml(scan.foam_code_scan || '-')}
                        ${scan.is_alt ? '<span class="ml-2 inline-flex rounded-full bg-warning-50 px-2 py-0.5 text-[10px] font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">Alt</span>' : ''}
                    </td>
                    <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">
                        ${escapeHtml(scan.lot_foaming || '-')}
                        ${scan.is_alt ? '<span class="ml-2 inline-flex rounded-full bg-warning-50 px-2 py-0.5 text-[10px] font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">Alt</span>' : ''}
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-sm text-gray-800 dark:text-white/90">${scan.warehouse_wip ? `Roll #${escapeHtml(scan.warehouse_wip.roll_no)} · lot ${escapeHtml(scan.warehouse_wip.lot_production)}` : 'Menunggu'}</td>
                    <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${formatNumber(scan.aktual)}</td>
                    <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">
                        ${escapeHtml(scan.scrim_code_used || '-')}
                        ${Number(scan.scrim_shortage) > 0 ? `<span class="ml-1 inline-flex rounded-full bg-error-50 px-2 py-0.5 text-[10px] font-medium text-error-700 dark:bg-error-500/10 dark:text-error-400">Kurang ${formatNumber(scan.scrim_shortage)} m</span>` : ''}
                        ${scan.scrim_movements?.length > 1 ? '<span class="mt-1 block text-xs text-warning-600 dark:text-warning-400">Sambung ke roll berikutnya</span>' : ''}
                    </td>
                    <td class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">${escapeHtml(scan.scanned_at || '-')}</td>
                    <td class="px-4 py-3 text-sm">
                        ${canDeleteScans
                            ? `<button type="button" data-delete-scan-id="${escapeHtml(scan.id)}" class="inline-flex items-center rounded-lg border border-error-200 px-3 py-1.5 text-xs font-medium text-error-600 transition hover:bg-error-50 dark:border-error-500/30 dark:text-error-400 dark:hover:bg-error-500/10">Hapus</button>`
                            : '<span class="text-gray-400">-</span>'}
                    </td>
                </tr>
            `).join('');
            historyEmpty.classList.toggle('hidden', item.scans.length > 0);
            trialHistoryPanel.classList.toggle('hidden', !isTrial);
            trialHistoryRows.innerHTML = item.trial_usages.map((usage) => `
                <tr>
                    <td class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">${escapeHtml(usage.created_at || '-')}</td>
                    <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${formatNumber(usage.meter)} m</td>
                    <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${escapeHtml(usage.lot_looper || '-')}</td>
                    <td class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">${escapeHtml(usage.user || '-')}</td>
                    <td class="px-4 py-3 text-sm">${canInputTrial ? `<button type="button" data-delete-trial-usage-id="${escapeHtml(usage.id)}" class="inline-flex items-center rounded-lg border border-error-200 px-3 py-1.5 text-xs font-medium text-error-600 transition hover:bg-error-50 dark:border-error-500/30 dark:text-error-400 dark:hover:bg-error-500/10">Batalkan</button>` : '<span class="text-gray-400">-</span>'}</td>
                </tr>
            `).join('');
            trialHistoryEmpty.classList.toggle('hidden', item.trial_usages.length > 0);
        }

        function openHistory(item) {
            historyItemId = Number(item.id);
            historySubtitle.textContent = `${item.wip_code || '-'} · Utama ${item.foam_code || '-'}${item.foam_alt ? ` · Alt ${item.foam_alt}` : ''}`;
            renderHistory(item);
            historyModal.classList.remove('hidden');
            historyModal.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function closeHistory() {
            historyModal.classList.add('hidden');
            historyModal.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
            historyItemId = null;
        }

        scheduleForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const scheduleCode = scheduleInput.value.trim();
            if (!scheduleCode) {
                scheduleInput.focus();
                return;
            }

            prepareScanAudio();
            scheduleSubmit.disabled = true;
            scheduleSubmit.textContent = 'Memuat...';
            try {
                const data = await sendJson(scheduleEndpoint, 'POST', { schedule_code: scheduleCode });
                schedule = data.schedule;
                summary = data.summary;
                itemsById = new Map(data.items.map((item) => [Number(item.id), item]));
                rowIndexesById.clear();
                scheduleHeading.textContent = data.schedule.schedule_title || data.schedule.wip_id;
                updateSummary();
                scheduleSection.classList.add('hidden');
                scheduleContent.classList.remove('hidden');
                scheduleEmpty.classList.toggle('hidden', data.items.length > 0);
                tableContainer.classList.toggle('hidden', data.items.length === 0);

                if (dataTable) {
                    dataTable.clear();
                    data.items.forEach((item) => {
                        const row = dataTable.row.add(renderRow(item));
                        rowIndexesById.set(Number(item.id), row.index());
                    });
                    dataTable.draw(false);
                    dataTable.columns.adjust();
                }

                scanInput.disabled = data.items.length === 0;
                scanSubmit.disabled = data.items.length === 0;
                scanInput.value = '';
                if (data.items.length > 0) {
                    window.setTimeout(() => scanInput.focus(), 50);
                }
                showNotice(`Schedule ${data.schedule.wip_id} berhasil dimuat.`, 'success');
            } catch (error) {
                showNotice(error.message, 'error');
                scheduleInput.select();
                scheduleInput.focus();
            } finally {
                scheduleSubmit.disabled = false;
                scheduleSubmit.textContent = 'Buka Schedule';
            }
        });

        scanForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const barcode = scanInput.value.trim();
            if (!barcode || !schedule || scanInput.disabled) {
                return;
            }

            prepareScanAudio();
            window.clearTimeout(focusAfterScanTimer);
            scanInput.disabled = true;
            scanSubmit.disabled = true;
            try {
                const data = await sendJson(scanEndpoint, 'POST', {
                    schedule_code: schedule.wip_id,
                    barcode
                });
                updateTableRow(data.item, true);
                summary = data.summary;
                updateSummary();
                if (historyItemId === Number(data.item.id)) {
                    renderHistory(data.item);
                }
                showNotice(data.message, 'success');
                flashInput('success');
            } catch (error) {
                showNotice(error.message, 'error');
                flashInput('error');
            } finally {
                scanInput.value = '';
                scanInput.disabled = false;
                scanSubmit.disabled = false;
                focusAfterScanTimer = window.setTimeout(() => scanInput.focus(), 0);
            }
        });

        table.addEventListener('click', (event) => {
            const trialButton = event.target.closest('[data-trial-item-id]');
            if (trialButton) {
                const item = itemsById.get(Number(trialButton.dataset.trialItemId));
                if (item) {
                    openTrialModal(item);
                }
                return;
            }
            const button = event.target.closest('[data-history-item-id]');
            if (!button) {
                return;
            }
            const item = itemsById.get(Number(button.dataset.historyItemId));
            if (item) {
                openHistory(item);
            }
        });

        historyRows.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-delete-scan-id]');
            if (!button) {
                return;
            }
            const confirmation = await window.Swal.fire({
                icon: 'warning',
                title: 'Konfirmasi penghapusan',
                text: 'Hapus scan ini? Stok foam dan scrim dikembalikan, roll WIP yang terbentuk dari scan ini ikut dibatalkan.',
                showCancelButton: true,
                confirmButtonText: 'Ya, hapus',
                cancelButtonText: 'Kembali',
                confirmButtonColor: '#f04438',
            });
            if (!confirmation.isConfirmed) {
                return;
            }
            button.disabled = true;
            try {
                const data = await sendJson(`${deleteEndpoint}/${encodeURIComponent(button.dataset.deleteScanId)}`, 'DELETE');
                updateTableRow(data.item, true);
                summary = data.summary;
                updateSummary();
                renderHistory(data.item);
                showNotice(data.message, 'success');
                flashInput('success');
            } catch (error) {
                button.disabled = false;
                showNotice(error.message, 'error');
                flashInput('error');
            }
        });

        document.getElementById('close-join-foam-history').addEventListener('click', closeHistory);
        document.getElementById('close-join-foam-trial').addEventListener('click', closeTrialModal);
        document.getElementById('cancel-join-foam-trial').addEventListener('click', closeTrialModal);
        trialModal.addEventListener('click', (event) => {
            if (event.target === trialModal) {
                closeTrialModal();
            }
        });
        historyModal.addEventListener('click', (event) => {
            if (event.target === historyModal) {
                closeHistory();
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !trialModal.classList.contains('hidden')) {
                closeTrialModal();
            } else if (event.key === 'Escape' && !historyModal.classList.contains('hidden')) {
                closeHistory();
            }
        });

        document.getElementById('change-schedule').addEventListener('click', () => {
            schedule = null;
            summary = null;
            itemsById.clear();
            rowIndexesById.clear();
            closeHistory();
            if (dataTable) {
                dataTable.clear().draw(false);
            }
            scheduleContent.classList.add('hidden');
            scheduleSection.classList.remove('hidden');
            scheduleInput.value = '';
            scanInput.value = '';
            scanInput.disabled = true;
            scanSubmit.disabled = true;
            scheduleInput.focus();
            notice.classList.add('hidden');
        });
    })();
</script>
<style>
    .join-foam-detail-modal {
        z-index: 999999;
        box-sizing: border-box;
    }

    .join-foam-detail-modal>div {
        max-height: calc(100dvh - 2rem - env(safe-area-inset-top) - env(safe-area-inset-bottom));
    }

    #join-foam-trial-modal>.join-foam-trial-dialog {
        width: min(100%, 48rem);
        max-width: 48rem;
    }

    .join-foam-row-highlight td {
        animation: join-foam-row-flash 1.8s ease-out;
    }

    .join-foam-row-complete td {
        background-color: rgb(240 253 244 / 0.75);
    }

    .dark .join-foam-row-complete td {
        background-color: rgb(20 83 45 / 0.2);
    }

    .join-foam-scan-success {
        animation: join-foam-input-success 1.5s ease-out;
    }

    .join-foam-scan-error {
        animation: join-foam-input-error 1.5s ease-out;
    }

    @keyframes join-foam-row-flash {

        0%,
        65% {
            background-color: rgb(187 247 208 / 0.95);
        }

        100% {
            background-color: transparent;
        }
    }

    @keyframes join-foam-input-success {

        0%,
        65% {
            border-color: rgb(34 197 94);
            box-shadow: 0 0 0 3px rgb(34 197 94 / 0.2);
        }

        100% {
            border-color: rgb(209 213 219);
            box-shadow: none;
        }
    }

    @keyframes join-foam-input-error {

        0%,
        65% {
            border-color: rgb(239 68 68);
            box-shadow: 0 0 0 3px rgb(239 68 68 / 0.2);
        }

        100% {
            border-color: rgb(209 213 219);
            box-shadow: none;
        }
    }
</style>
@endsection