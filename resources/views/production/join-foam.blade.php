@extends('layouts.app')

@section('title', 'Join Foam')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Join Foam</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pantau dan kelola progres Join Foam sesuai akses Anda.</p>
</div>

<input id="join-foam-csrf" type="hidden" value="{{ csrf_token() }}">
@include('components.join-icon-action-button')

<div id="join-foam-notice" class="mb-5 hidden rounded-lg border px-4 py-3 text-sm" role="status" aria-live="polite">
</div>

@can('join-foam.scan')
<section id="schedule-scan-section"
    class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3 sm:p-6">
    <form id="schedule-scan-form" class="flex flex-col gap-3 sm:flex-row sm:items-end">
        <div class="w-full sm:max-w-xl">
            <label for="schedule-code" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Scan QR
                Schedule</label>
            <input id="schedule-code" name="schedule_code" type="text" autofocus autocomplete="off"
                placeholder="Scan atau masukkan kode schedule, contoh PWS1-261124-R0"
                class="h-12 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-base text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
                required>
        </div>
        <button id="schedule-submit" type="submit"
            class="inline-flex h-12 items-center justify-center rounded-lg bg-brand-500 px-5 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-wait disabled:opacity-60">
            Buka Schedule
        </button>
    </form>
</section>

@endcan

@can('join-foam.track')
<section id="join-foam-tracking" class="mt-6 rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] sm:p-6">
    <div class="mb-5">
        <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">Tracking Schedule</h3>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pantau progres schedule secara read-only. Tidak ada input produksi pada mode tracking.</p>
    </div>
    <div class="w-full max-w-xl">
        <label id="join-foam-tracking-schedule-label" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Jadwal</label>
        <div class="flex items-center gap-2">
            <div class="relative min-w-0 flex-1">
                <button id="join-foam-tracking-schedule" type="button" role="combobox" aria-haspopup="listbox" aria-expanded="false" aria-controls="join-foam-tracking-options" aria-labelledby="join-foam-tracking-schedule-label"
                    class="flex h-12 w-full items-center justify-between gap-3 rounded-lg border border-gray-300 bg-white px-4 text-left text-sm text-gray-800 shadow-theme-xs outline-none transition hover:border-brand-500 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <span id="join-foam-tracking-selected-label" class="truncate text-gray-500 dark:text-gray-400">Pilih jadwal</span>
                    <svg id="join-foam-tracking-loading" class="hidden h-4 w-4 shrink-0 animate-spin text-brand-500" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg>
                    <svg class="h-4 w-4 shrink-0 text-gray-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 7.47a.75.75 0 011.06 0L10 11.19l3.72-3.72a.75.75 0 111.06 1.06l-4.25 4.25a.75.75 0 01-1.06 0L5.22 8.53a.75.75 0 010-1.06z" clip-rule="evenodd"></path></svg>
                </button>
                <div id="join-foam-tracking-dropdown" class="absolute left-0 right-0 top-full z-40 mt-2 hidden overflow-hidden rounded-xl border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-900">
                    <div class="border-b border-gray-200 p-2 dark:border-gray-800">
                        <label class="sr-only" for="join-foam-tracking-search">Cari jadwal berdasarkan kode, tanggal, atau shift</label>
                        <input id="join-foam-tracking-search" type="search" autocomplete="off" placeholder="Ketik kode, tanggal, atau shift..."
                            class="h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 outline-none placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-950 dark:text-white/90">
                    </div>
                    <div id="join-foam-tracking-options" role="listbox" aria-labelledby="join-foam-tracking-schedule-label" class="custom-scrollbar max-h-72 overflow-y-auto p-1">
                        <p id="join-foam-tracking-empty" class="px-3 py-5 text-center text-sm text-gray-500 dark:text-gray-400">Memuat jadwal...</p>
                    </div>
                </div>
            </div>
            <button id="join-foam-tracking-clear" type="button" class="hidden h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-gray-300 text-gray-500 transition hover:bg-gray-100 hover:text-gray-800 dark:border-gray-700 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white" aria-label="Hapus pilihan jadwal" title="Hapus pilihan jadwal">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z"></path></svg>
            </button>
        </div>
        <p id="join-foam-tracking-load-error" class="mt-2 hidden text-sm text-error-600 dark:text-error-400" role="alert"></p>
    </div>

    <section id="join-foam-tracking-result" class="mt-6 hidden border-t border-gray-200 pt-5 dark:border-gray-800">
        <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h4 id="join-foam-tracking-title" class="text-lg font-semibold text-gray-800 dark:text-white/90"></h4>
                <p id="join-foam-tracking-code" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p>
                <span class="mt-2 inline-flex rounded-full bg-warning-50 px-2.5 py-1 text-xs font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">Mode tracking (hanya lihat)</span>
            </div>
            <div class="flex flex-wrap gap-2">
                <button id="join-foam-tracking-refresh" type="button" class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 px-3 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Refresh</button>
                <a id="join-foam-tracking-excel" href="#" class="inline-flex h-10 items-center justify-center rounded-lg border border-success-300 px-3 text-sm font-medium text-success-700 hover:bg-success-50 dark:border-success-500/30 dark:text-success-400 dark:hover:bg-success-500/10">Print Excel</a>
                <a id="join-foam-tracking-pdf" href="#" target="_blank" rel="noopener" class="inline-flex h-10 items-center justify-center rounded-lg border border-error-300 px-3 text-sm font-medium text-error-700 hover:bg-error-50 dark:border-error-500/30 dark:text-error-400 dark:hover:bg-error-500/10">Print PDF</a>
                <button id="join-foam-tracking-change" type="button" class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 px-3 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Ganti Jadwal</button>
            </div>
        </div>
        <div id="join-foam-tracking-newer-revision" class="mb-4 hidden items-center justify-between gap-3 rounded-lg border border-warning-200 bg-warning-50 px-4 py-3 text-sm dark:border-warning-500/30 dark:bg-warning-500/10">
            <p class="font-medium text-warning-800 dark:text-warning-300">Ada revisi lebih baru</p>
            <button id="join-foam-tracking-open-newer" type="button" class="shrink-0 rounded-lg bg-warning-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-warning-700">Buka revisi terbaru</button>
        </div>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
            <div class="rounded-xl border border-brand-200 bg-brand-50 p-3 dark:border-brand-500/30 dark:bg-brand-500/10"><p class="text-xs font-medium text-brand-700 dark:text-brand-300">Target Roll</p><p id="join-foam-track-target-roll" class="mt-1 text-xl font-bold tabular-nums text-gray-800 dark:text-white/90">0</p></div>
            <div class="rounded-xl border border-success-200 bg-success-50 p-3 dark:border-success-500/30 dark:bg-success-500/10"><p class="text-xs font-medium text-success-700 dark:text-success-300">Roll Terscan</p><p id="join-foam-track-actual-roll" class="mt-1 text-xl font-bold tabular-nums text-gray-800 dark:text-white/90">0</p></div>
            <div class="rounded-xl border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/50"><div class="flex items-center justify-between gap-2"><p class="text-xs font-medium text-gray-600 dark:text-gray-400">Progres</p><p id="join-foam-track-progress-label" class="text-sm font-bold tabular-nums text-gray-800 dark:text-white/90">0%</p></div><div class="mt-2 h-1.5 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700"><div id="join-foam-track-progress-bar" class="h-full rounded-full bg-brand-500 transition-all" style="width:0%"></div></div></div>
            <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900"><p class="text-xs font-medium text-gray-600 dark:text-gray-400">Total Meter</p><p id="join-foam-track-meter" class="mt-1 text-sm font-bold tabular-nums text-gray-800 dark:text-white/90">0 / 0 m</p></div>
            <div class="rounded-xl border border-warning-200 bg-warning-50 p-3 dark:border-warning-500/30 dark:bg-warning-500/10"><p class="text-xs font-medium text-warning-700 dark:text-warning-300">WIP Selesai / Berjalan / Belum</p><p id="join-foam-track-wip-status" class="mt-1 text-sm font-bold tabular-nums text-gray-800 dark:text-white/90">0 / 0 / 0</p></div>
            <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900"><p class="text-xs font-medium text-gray-600 dark:text-gray-400">Roll WIP Terbentuk</p><p id="join-foam-track-wip-rolls" class="mt-1 text-xl font-bold tabular-nums text-gray-800 dark:text-white/90">0</p></div>
        </div>
        <div class="mt-5 min-w-0 overflow-hidden rounded-xl border border-gray-200 dark:border-gray-800">
            <div class="join-table-scroll w-full">
                <table id="join-foam-tracking-table" class="join-compact-table join-compact-table--tracking w-full whitespace-nowrap text-left">
                    <colgroup>
                        <col style="width: 3%"><col style="width: 4%"><col style="width: 7%"><col style="width: 10%">
                        <col style="width: 6%"><col style="width: 6%"><col style="width: 5%"><col style="width: 5%">
                        <col style="width: 3%"><col style="width: 4%"><col style="width: 6%"><col style="width: 5%">
                        <col style="width: 3%"><col style="width: 4%"><col style="width: 4%"><col style="width: 5%">
                        <col style="width: 8%"><col style="width: 6%"><col style="width: 6%">
                    </colgroup>
                    <thead class="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="sticky left-0 z-20 bg-gray-50 px-3 py-3 text-xs font-medium text-gray-500 dark:bg-gray-800 dark:text-gray-400">No.</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Tipe</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">WIP Code</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Foam Code</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Foam Alt</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Type Foam</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Qty Foam</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Qty Foam Alt</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Width</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Thickness</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Scrim</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Scrim Width</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">FT</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Roll</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Roll Alt</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Meter</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Status / Aktual</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Roll WIP</th>
                            <th class="sticky right-0 z-20 whitespace-nowrap bg-gray-50 px-3 py-3 text-center text-xs font-medium text-gray-500 dark:bg-gray-800 dark:text-gray-400">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="join-foam-tracking-rows" class="divide-y divide-gray-100 dark:divide-gray-800"></tbody>
                </table>
            </div>
        </div>
        <section class="mt-5 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <h5 class="text-sm font-semibold text-gray-800 dark:text-white/90">Pelaporan</h5>
            <div id="join-foam-tracking-report" class="mt-2 grid gap-2 text-sm text-gray-600 dark:text-gray-300 sm:grid-cols-2"></div>
        </section>
    </section>
</section>
<div id="join-foam-tracking-history" class="join-foam-detail-modal fixed inset-0 z-[999999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="join-foam-tracking-history-title">
    <div class="flex max-h-[calc(100dvh-2rem)] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900">
        <header class="flex items-start justify-between gap-4 border-b border-gray-200 px-5 py-4 dark:border-gray-800">
            <div><h2 id="join-foam-tracking-history-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Riwayat Schedule</h2><p id="join-foam-tracking-history-subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400"></p></div>
            <button id="join-foam-tracking-history-close" type="button" class="flex h-9 w-9 items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800" aria-label="Tutup riwayat">✕</button>
        </header>
        <div id="join-foam-tracking-history-content" class="min-h-0 overflow-auto p-4 sm:p-5"></div>
    </div>
</div>
<script>
    (() => {
        const config = {
            schedules: @js(route('join-foam.track.schedules')),
            show: @js(route('join-foam.track.show', ['schedule' => '__SCHEDULE__'])),
            excel: @js(route('join-foam.track.export', ['schedule' => '__SCHEDULE__'])),
            pdf: @js(route('join-foam.track.pdf', ['schedule' => '__SCHEDULE__'])),
        };
        const scheduleSelect = document.getElementById('join-foam-tracking-schedule');
        const selectedLabel = document.getElementById('join-foam-tracking-selected-label');
        const dropdown = document.getElementById('join-foam-tracking-dropdown');
        const searchInput = document.getElementById('join-foam-tracking-search');
        const optionsList = document.getElementById('join-foam-tracking-options');
        const emptyOptions = document.getElementById('join-foam-tracking-empty');
        const clearButton = document.getElementById('join-foam-tracking-clear');
        const loadingIcon = document.getElementById('join-foam-tracking-loading');
        const resultSection = document.getElementById('join-foam-tracking-result');
        const loadError = document.getElementById('join-foam-tracking-load-error');
        const tbody = document.getElementById('join-foam-tracking-rows');
        const historyModal = document.getElementById('join-foam-tracking-history');
        document.body.append(historyModal);
        const historyContent = document.getElementById('join-foam-tracking-history-content');
        const historySubtitle = document.getElementById('join-foam-tracking-history-subtitle');
        const notice = document.getElementById('join-foam-notice');
        const newerRevisionBanner = document.getElementById('join-foam-tracking-newer-revision');
        const openNewerButton = document.getElementById('join-foam-tracking-open-newer');
        let currentScheduleCode = '';
        let currentSchedule = null;
        let newerSchedule = null;
        let scheduleOptions = [];
        let trackingItems = new Map();
        let loadSequence = 0;

        const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
        })[character]);
        const formatNumber = (value, digits = 2) => Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: digits });
        const formatMeter = (value) => `${formatNumber(value)} m`;
        const notify = (message, type = 'error') => {
            if (window.Swal?.fire) {
                window.Swal.fire({ toast: true, position: 'top-end', icon: type, title: message, showConfirmButton: false, timer: 4500 });
                return;
            }
            notice.textContent = message;
            notice.classList.remove('hidden');
        };
        const requestJson = async (url) => {
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                throw new Error(result.message || 'Permintaan tracking gagal diproses.');
            }
            return result;
        };
        const scheduleLabel = (schedule) => `${schedule.schedule_title} · ${schedule.shift || 'Tanpa shift'} · Revisi ${schedule.revisi}`;
        const sameScheduleGroup = (left, right) => left
            && right
            && left.schedule_date === right.schedule_date
            && String(left.shift || '').trim().toLowerCase() === String(right.shift || '').trim().toLowerCase();
        const setLoading = (loading) => {
            loadingIcon.classList.toggle('hidden', !loading);
            scheduleSelect.disabled = loading;
            scheduleSelect.setAttribute('aria-busy', loading ? 'true' : 'false');
        };
        const closeDropdown = () => {
            dropdown.classList.add('hidden');
            scheduleSelect.setAttribute('aria-expanded', 'false');
        };
        const openDropdown = () => {
            dropdown.classList.remove('hidden');
            scheduleSelect.setAttribute('aria-expanded', 'true');
            searchInput.value = '';
            renderScheduleOptions();
            searchInput.focus();
        };
        const renderScheduleOptions = () => {
            const query = searchInput.value.trim().toLocaleLowerCase();
            const matches = scheduleOptions.filter((schedule) => [
                schedule.wip_id,
                schedule.schedule_date,
                schedule.schedule_title,
                schedule.shift,
                `revisi ${schedule.revisi}`,
            ].join(' ').toLocaleLowerCase().includes(query));
            optionsList.querySelectorAll('[data-tracking-schedule-option]').forEach((option) => option.remove());
            emptyOptions.textContent = matches.length ? '' : 'Tidak ada jadwal';
            emptyOptions.classList.toggle('hidden', matches.length > 0);
            matches.forEach((schedule) => {
                const option = document.createElement('button');
                option.type = 'button';
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', schedule.wip_id === currentScheduleCode ? 'true' : 'false');
                option.dataset.trackingScheduleOption = schedule.wip_id;
                option.className = 'block w-full rounded-lg px-3 py-2.5 text-left transition hover:bg-gray-100 focus:bg-gray-100 focus:outline-none dark:hover:bg-gray-800 dark:focus:bg-gray-800';
                option.innerHTML = `<span class="block truncate text-sm font-medium text-gray-800 dark:text-white/90">${escapeHtml(scheduleLabel(schedule))}</span><span class="mt-0.5 block truncate text-xs text-gray-500 dark:text-gray-400">${escapeHtml(schedule.wip_id)} · ${formatNumber(schedule.wip_count, 0)} WIP</span>`;
                optionsList.append(option);
            });
        };
        const loadScheduleOptions = async () => {
            loadError.classList.add('hidden');
            try {
                const result = await requestJson(config.schedules);
                scheduleOptions = result.schedules;
                renderScheduleOptions();
                return true;
            } catch (error) {
                emptyOptions.textContent = 'Gagal memuat jadwal.';
                emptyOptions.classList.remove('hidden');
                loadError.textContent = error.message;
                loadError.classList.remove('hidden');
                return false;
            }
        };
        const renderRow = (item, index) => {
            const isTrial = item.wip_type === 'TRIAL';
            const completed = item.status === 'Selesai';
            const statusClass = completed
                ? 'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400'
                : item.status === 'Berjalan'
                    ? 'bg-warning-50 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400'
                    : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300';
            const typeClass = isTrial
                ? 'bg-warning-50 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400'
                : 'bg-brand-50 text-brand-700 dark:bg-brand-500/10 dark:text-brand-400';
            const mainRoll = isTrial ? '-' : `${formatNumber(item.actual_roll_utama, 0)} / ${formatNumber(item.roll_utama, 0)}`;
            const altRoll = isTrial || Number(item.roll_alt) === 0 ? '-' : `${formatNumber(item.actual_roll_alt, 0)} / ${formatNumber(item.roll_alt, 0)}`;
            const textCell = (value) => {
                const text = String(value ?? '');
                return `<span class="join-cell-truncate" title="${escapeHtml(text)}">${escapeHtml(text || '-')}</span>`;
            };
            return `<tr class="${completed ? 'join-foam-row-complete' : ''} border-b border-gray-100 dark:border-gray-800">
                <td class="sticky left-0 z-10 bg-white px-3 py-3 text-sm text-gray-700 dark:bg-gray-900 dark:text-gray-300">${index + 1}</td>
                <td class="px-3 py-3 text-sm"><span class="rounded-full px-2 py-1 text-xs font-medium ${typeClass}">${escapeHtml(item.wip_type)}</span></td>
                <td class="px-3 py-3 text-sm font-medium text-gray-800 dark:text-white/90">${textCell(item.wip_code)}</td>
                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">${textCell(item.foam_code)}</td>
                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">${textCell(item.foam_alt)}</td>
                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">${textCell(item.type_foam)}</td>
                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">${textCell(item.qty_foam)}</td>
                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">${textCell(item.qty_foam_alt)}</td>
                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">${textCell(item.width)}</td>
                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">${textCell(item.thickness)}</td>
                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">${textCell(item.scrim)}</td>
                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">${textCell(item.scrim_width)}</td>
                <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">${textCell(item.ft)}</td>
                <td class="px-3 py-3 text-sm tabular-nums text-gray-700 dark:text-gray-300">${textCell(mainRoll)}</td>
                <td class="px-3 py-3 text-sm tabular-nums text-gray-700 dark:text-gray-300">${textCell(altRoll)}</td>
                <td class="px-3 py-3 text-sm tabular-nums text-gray-700 dark:text-gray-300">${textCell(`${formatMeter(item.actual_meter)} / ${formatMeter(item.target_meter)}`)}</td>
                <td class="px-3 py-3 text-sm"><span class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium ${statusClass}">${escapeHtml(item.status)} · ${formatMeter(item.actual_meter)}</span></td>
                <td class="px-3 py-3 text-sm tabular-nums text-gray-700 dark:text-gray-300">${textCell(`${formatNumber(item.wip_rolls_formed, 0)}${Number(item.wip_pending_scans) ? ` · ${formatNumber(item.wip_pending_scans, 0)} menunggu` : ''}`)}</td>
                <td class="sticky right-0 z-10 whitespace-nowrap bg-white px-3 py-3 text-center dark:bg-gray-900"><div class="join-table-actions">${window.joinIconActionButton('history', 'neutral', 'Riwayat', { 'data-tracking-history': item.id })}</div></td>
            </tr>`;
        };
        const renderSummary = (data) => {
            const { summary, reporting, schedule } = data;
            document.getElementById('join-foam-tracking-title').textContent = `${schedule.schedule_title} · ${schedule.shift || 'Tanpa shift'}`;
            document.getElementById('join-foam-tracking-code').textContent = schedule.wip_id;
            document.getElementById('join-foam-track-target-roll').textContent = formatNumber(summary.target_roll, 0);
            document.getElementById('join-foam-track-actual-roll').textContent = formatNumber(summary.actual_roll, 0);
            document.getElementById('join-foam-track-progress-label').textContent = `${summary.progress_percent}%`;
            document.getElementById('join-foam-track-progress-bar').style.width = `${summary.progress_percent}%`;
            document.getElementById('join-foam-track-meter').textContent = `${formatMeter(summary.actual_meter)} / ${formatMeter(summary.target_meter)}`;
            document.getElementById('join-foam-track-wip-status').textContent = `${reporting.completed_count} / ${reporting.running_count} / ${reporting.not_started_count}`;
            document.getElementById('join-foam-track-wip-rolls').textContent = formatNumber(summary.wip_rolls, 0);
            document.getElementById('join-foam-tracking-excel').href = config.excel.replace('__SCHEDULE__', encodeURIComponent(schedule.wip_id));
            document.getElementById('join-foam-tracking-pdf').href = config.pdf.replace('__SCHEDULE__', encodeURIComponent(schedule.wip_id));
            const warnings = [];
            warnings.push(reporting.scrim_shortage_count
                ? `<p class="text-error-600 dark:text-error-400">Scrim kurang pada ${reporting.scrim_shortage_count} baris: ${reporting.scrim_shortage_items.map(escapeHtml).join(', ')}.</p>`
                : '<p class="text-success-700 dark:text-success-400">Tidak ada baris dengan kekurangan scrim.</p>');
            warnings.push(`<p>${formatNumber(reporting.alt_scan_count, 0)} scan menggunakan Foam Alt.</p>`);
            warnings.push(`<p>${formatNumber(reporting.not_started_count, 0)} baris belum mulai.</p>`);
            warnings.push(`<p>Scan pertama: ${escapeHtml(reporting.first_activity_at || '-')} · terakhir: ${escapeHtml(reporting.last_activity_at || '-')}</p>`);
            document.getElementById('join-foam-tracking-report').innerHTML = warnings.join('');
        };
        const loadTracking = async (scheduleCode, silent = false, scheduleMeta = currentSchedule) => {
            if (!scheduleCode) {
                notify('Pilih jadwal yang akan ditampilkan.');
                return;
            }
            const sequence = ++loadSequence;
            loadError.classList.add('hidden');
            setLoading(true);
            try {
                const data = await requestJson(config.show.replace('__SCHEDULE__', encodeURIComponent(scheduleCode)));
                if (sequence !== loadSequence) return;
                currentScheduleCode = data.schedule.wip_id;
                currentSchedule = { ...(scheduleMeta || {}), ...data.schedule };
                selectedLabel.textContent = scheduleLabel(currentSchedule);
                selectedLabel.classList.remove('text-gray-500', 'dark:text-gray-400');
                clearButton.classList.remove('hidden');
                clearButton.classList.add('flex');
                trackingItems = new Map(data.items.map((item) => [Number(item.id), item]));
                renderSummary(data);
                tbody.innerHTML = data.items.map(renderRow).join('');
                resultSection.classList.remove('hidden');
                if (!silent) resultSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } catch (error) {
                if (sequence !== loadSequence) return;
                loadError.textContent = error.message;
                loadError.classList.remove('hidden');
            } finally {
                if (sequence === loadSequence) setLoading(false);
            }
        };
        const chooseSchedule = (schedule) => {
            if (!schedule) return;
            currentScheduleCode = schedule.wip_id;
            currentSchedule = schedule;
            newerSchedule = null;
            resultSection.classList.add('hidden');
            newerRevisionBanner.classList.add('hidden');
            newerRevisionBanner.classList.remove('flex');
            selectedLabel.textContent = scheduleLabel(schedule);
            selectedLabel.classList.remove('text-gray-500', 'dark:text-gray-400');
            clearButton.classList.remove('hidden');
            clearButton.classList.add('flex');
            closeDropdown();
            loadTracking(schedule.wip_id, false, schedule);
        };
        const clearSelection = () => {
            loadSequence++;
            currentScheduleCode = '';
            currentSchedule = null;
            newerSchedule = null;
            selectedLabel.textContent = 'Pilih jadwal';
            selectedLabel.classList.add('text-gray-500', 'dark:text-gray-400');
            clearButton.classList.add('hidden');
            clearButton.classList.remove('flex');
            newerRevisionBanner.classList.add('hidden');
            newerRevisionBanner.classList.remove('flex');
            resultSection.classList.add('hidden');
            loadError.classList.add('hidden');
            setLoading(false);
            closeDropdown();
            scheduleSelect.focus();
        };
        const refreshTracking = async () => {
            if (!currentScheduleCode || !currentSchedule) return;
            if (!await loadScheduleOptions()) return;
            const latest = scheduleOptions.find((schedule) => sameScheduleGroup(schedule, currentSchedule));
            newerSchedule = latest && Number(latest.revisi) > Number(currentSchedule.revisi) ? latest : null;
            newerRevisionBanner.classList.toggle('hidden', !newerSchedule);
            newerRevisionBanner.classList.toggle('flex', Boolean(newerSchedule));
            await loadTracking(currentScheduleCode, true, currentSchedule);
        };
        const closeHistory = () => {
            historyModal.classList.add('hidden');
            historyModal.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        };
        const openHistory = (item) => {
            historySubtitle.textContent = `${item.wip_code || '-'} · ${item.foam_code || '-'}`;
            const scans = item.scans.map((scan) => `<tr>
                <td class="px-3 py-2">${escapeHtml(scan.scanned_at || '-')}</td><td class="px-3 py-2">${escapeHtml(scan.lot_looper || '-')}</td>
                <td class="px-3 py-2">${escapeHtml(scan.foam_code_scan || '-')} ${scan.is_alt ? '<span class="rounded-full bg-warning-50 px-2 py-0.5 text-xs text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">Alt</span>' : ''}</td>
                <td class="px-3 py-2">${escapeHtml(scan.lot_foaming || '-')}</td><td class="px-3 py-2">${formatMeter(scan.aktual)} ${scan.warehouse_auto_stock ? '<span class="rounded-full bg-warning-50 px-2 py-0.5 text-[10px] font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">stok otomatis</span>' : ''}</td>
                <td class="px-3 py-2">${escapeHtml(scan.scrim_code_used || '-')} ${Number(scan.scrim_shortage) > 0 ? `· Kurang ${formatMeter(scan.scrim_shortage)}` : ''}</td>
                <td class="px-3 py-2">${scan.warehouse_wip ? `Roll ${escapeHtml(scan.warehouse_wip.roll_no)} · ${escapeHtml(scan.warehouse_wip.lot_production)}` : 'Menunggu'}</td></tr>`).join('');
            const trials = item.trial_usages.map((usage) => `<tr><td class="px-3 py-2">${escapeHtml(usage.created_at || '-')}</td><td class="px-3 py-2">${formatMeter(usage.meter)}</td><td class="px-3 py-2">${escapeHtml(usage.lot_looper || '-')}</td><td class="px-3 py-2">${escapeHtml(usage.user || '-')}</td><td class="px-3 py-2">${escapeHtml(usage.scrim_code_used || '-')} ${Number(usage.scrim_shortage) > 0 ? `· Kurang ${formatMeter(usage.scrim_shortage)}` : ''}</td></tr>`).join('');
            historyContent.innerHTML = `<div class="space-y-5">
                <section><h3 class="mb-2 text-sm font-semibold text-gray-800 dark:text-white/90">Riwayat Scan</h3><div class="join-table-scroll rounded-lg border border-gray-200 dark:border-gray-800"><table class="join-compact-table join-compact-table--history w-full text-left"><thead class="bg-gray-50 dark:bg-gray-800"><tr><th>Waktu</th><th>Lot Looper</th><th>Foam</th><th>Lot Foaming</th><th>Aktual</th><th>Scrim</th><th>Roll WIP</th></tr></thead><tbody class="divide-y divide-gray-100 dark:divide-gray-800">${scans || '<tr><td colspan="7" class="px-3 py-5 text-center text-gray-500">Belum ada scan.</td></tr>'}</tbody></table></div></section>
                <section><h3 class="mb-2 text-sm font-semibold text-gray-800 dark:text-white/90">Riwayat Trial</h3><div class="join-table-scroll rounded-lg border border-gray-200 dark:border-gray-800"><table class="join-compact-table join-compact-table--history w-full text-left"><thead class="bg-gray-50 dark:bg-gray-800"><tr><th>Waktu</th><th>Meter</th><th>Roll Looper</th><th>User</th><th>Scrim</th></tr></thead><tbody class="divide-y divide-gray-100 dark:divide-gray-800">${trials || '<tr><td colspan="5" class="px-3 py-5 text-center text-gray-500">Belum ada input trial.</td></tr>'}</tbody></table></div></section>
            </div>`;
            historyModal.classList.remove('hidden');
            historyModal.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        };

        scheduleSelect.addEventListener('click', () => {
            if (dropdown.classList.contains('hidden')) {
                openDropdown();
            } else {
                closeDropdown();
            }
        });
        optionsList.addEventListener('click', (event) => {
            if (!(event.target instanceof Element)) return;
            const option = event.target.closest('[data-tracking-schedule-option]');
            if (!option) return;
            chooseSchedule(scheduleOptions.find((schedule) => schedule.wip_id === option.dataset.trackingScheduleOption));
        });
        searchInput.addEventListener('input', renderScheduleOptions);
        clearButton.addEventListener('click', clearSelection);
        document.getElementById('join-foam-tracking-refresh').addEventListener('click', refreshTracking);
        document.getElementById('join-foam-tracking-change').addEventListener('click', () => {
            scheduleSelect.focus();
        });
        openNewerButton.addEventListener('click', () => {
            if (newerSchedule) chooseSchedule(newerSchedule);
        });
        document.addEventListener('click', (event) => {
            if (!(event.target instanceof Node)) return;
            if (!dropdown.contains(event.target) && !scheduleSelect.contains(event.target)) closeDropdown();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !dropdown.classList.contains('hidden')) {
                closeDropdown();
                scheduleSelect.focus();
            }
        });
        tbody.addEventListener('click', (event) => {
            if (!(event.target instanceof Element)) return;
            const button = event.target.closest('[data-tracking-history]');
            const item = button && trackingItems.get(Number(button.dataset.trackingHistory));
            if (item) openHistory(item);
        });
        document.getElementById('join-foam-tracking-history-close').addEventListener('click', closeHistory);
        historyModal.addEventListener('click', (event) => {
            if (event.target === historyModal) closeHistory();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !historyModal.classList.contains('hidden')) closeHistory();
        });
        loadScheduleOptions();
    })();
</script>
@endcan

@can('join-foam.scan')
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
        <div class="mb-3 flex justify-end">
            <div id="join-foam-scan-toolbar" class="w-full max-w-[26rem]">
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
        </div>
        <div
            class="join-table-scroll min-w-0 rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <table id="join-foam-table" class="join-compact-table join-compact-table--main join-compact-table--foam w-full whitespace-nowrap" data-datatable
                data-datatable-no-search data-datatable-no-pagination data-datatable-hide-order-indicators data-datatable-page-length="10">
                <colgroup>
                    <col style="width: 3%"><col style="width: 4%"><col style="width: 10%"><col style="width: 7%">
                    <col style="width: 11%"><col style="width: 6%"><col style="width: 7%"><col style="width: 4%">
                    <col style="width: 4%"><col style="width: 6%"><col style="width: 5%"><col style="width: 3%">
                    <col style="width: 5%"><col style="width: 4%"><col style="width: 6%"><col style="width: 5%">
                    <col style="width: 10%">
                </colgroup>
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
                            class="sticky right-0 z-20 whitespace-nowrap bg-white px-5 py-3 text-center dark:bg-gray-900 sm:px-6">
                            <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p>
                        </th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</section>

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
                <div class="join-table-scroll rounded-xl border border-gray-200 dark:border-gray-800">
                    <table class="join-compact-table join-compact-table--history w-full text-left">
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
                                <th class="whitespace-nowrap px-4 py-3 text-center text-xs font-medium text-gray-500 dark:text-gray-400">Aksi</th>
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
                <div class="join-table-scroll rounded-xl border border-gray-200 dark:border-gray-800">
                    <table class="join-compact-table join-compact-table--history w-full text-left">
                        <thead class="bg-gray-50 dark:bg-gray-800/50">
                            <tr>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Waktu</th>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Meter</th>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Roll Looper
                                </th>
                                <th class="px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">User</th>
                                <th class="whitespace-nowrap px-4 py-3 text-center text-xs font-medium text-gray-500 dark:text-gray-400">Aksi</th>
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
        const savedScheduleKey = `join-foam-schedule:${@json(auth()->id())}`;
        let schedule = null;
        let summary = null;
        let itemsById = new Map();
        let rowIndexesById = new Map();
        let dataTable = null;
        let columnAdjustTimer = null;
        let historyItemId = null;
        let trialItemId = null;
        let focusAfterScanTimer = null;
        let scanAudioContext = null;

        const tableColumnWidths = ['3%', '4%', '10%', '7%', '11%', '6%', '7%', '4%', '4%', '6%', '5%', '3%', '5%', '4%', '6%', '5%', '10%'];

        table.addEventListener('datatable:configuring', (event) => {
            event.detail.options.columnDefs = [
                ...tableColumnWidths.map((width, targets) => ({ targets, width })),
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
            if (schedule && itemsById.size > 0) {
                populateScheduleTable();
            }
        }, { once: true });

        window.addEventListener('resize', () => {
            window.clearTimeout(columnAdjustTimer);
            columnAdjustTimer = window.setTimeout(() => {
                if (dataTable?.table().node().isConnected) {
                    dataTable.columns.adjust();
                }
            }, 100);
        });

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

        function showRequestError(error) {
            showNotice(error.message, error.code === 'schedule_refreshed' ? 'warning' : 'error');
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
                const error = new Error(data.message || 'Permintaan gagal diproses.');
                error.code = data.code || null;

                if (data.code === 'schedule_stale' && schedule?.wip_id) {
                    closeHistory();
                    closeTrialModal();
                    if (await loadSchedule(schedule.wip_id, true)) {
                        error.code = 'schedule_refreshed';
                        error.message = 'Jadwal berubah; revisi terbaru sudah dimuat. Periksa data terbaru, lalu ulangi tindakan. QR Schedule tidak perlu dipindai ulang.';
                    }
                }

                throw error;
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
                showRequestError(error);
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
                showRequestError(error);
            }
        });

        function renderRow(item) {
            const textCell = (value) => {
                const text = String(value ?? '');
                return `<span class="join-cell-truncate" title="${escapeHtml(text)}">${escapeHtml(text || '-')}</span>`;
            };
            return [
                '',
                item.wip_type === 'TRIAL'
                    ? '<span class="inline-flex rounded-full bg-warning-50 px-2.5 py-1 text-xs font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">TRIAL</span>'
                    : '<span class="inline-flex rounded-full bg-brand-50 px-2.5 py-1 text-xs font-medium text-brand-700 dark:bg-brand-500/10 dark:text-brand-400">REGULAR</span>',
                `<span class="join-cell-truncate font-medium text-gray-800 dark:text-white/90" title="${escapeHtml(item.wip_code)}">${escapeHtml(item.wip_code || '-')}</span>`,
                textCell(item.type_foam),
                textCell(item.foam_code),
                textCell(item.foam_alt),
                textCell(item.qty_foam),
                textCell(item.width),
                textCell(item.thickness),
                textCell(item.scrim),
                textCell(item.scrim_width),
                textCell(item.ft),
                textCell(item.wip_type === 'TRIAL' && !item.target_roll ? '-' : `${formatNumber(item.actual_roll)} / ${formatNumber(item.target_roll)}`),
                textCell(item.wip_type === 'TRIAL' || Number(item.roll_alt || 0) === 0 ? '-' : `${formatNumber(item.actual_roll_alt)} / ${formatNumber(item.roll_alt)}`),
                textCell(formatNumber(item.target_meter)),
                {
                    ...statusBadge(item),
                    type: Number(item.actual_meter || 0),
                },
                `<div class="join-table-actions">${window.joinIconActionButton('history', 'neutral', 'Riwayat', { 'data-history-item-id': item.id })}${canInputTrial && item.wip_type === 'TRIAL' ? window.joinIconActionButton('pencil', 'primary', 'Input Trial', { 'data-trial-item-id': item.id }) : ''}</div>`
            ];
        }

        function populateScheduleTable(items = [...itemsById.values()]) {
            if (!dataTable) return;
            dataTable.clear();
            rowIndexesById.clear();
            items.forEach((item) => {
                const row = dataTable.row.add(renderRow(item));
                rowIndexesById.set(Number(item.id), row.index());
            });
            dataTable.draw(false);
            dataTable.columns.adjust();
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
                    <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">${formatNumber(scan.aktual)} ${scan.warehouse_auto_stock ? `<span title="Join #${escapeHtml(scan.warehouse_auto_ref || '-')}" class="ml-1 inline-flex rounded-full bg-warning-50 px-2 py-0.5 text-[10px] font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">stok otomatis</span>` : ''}</td>
                    <td class="px-4 py-3 text-sm text-gray-800 dark:text-white/90">
                        ${escapeHtml(scan.scrim_code_used || '-')}
                        ${Number(scan.scrim_shortage) > 0 ? `<span class="ml-1 inline-flex rounded-full bg-error-50 px-2 py-0.5 text-[10px] font-medium text-error-700 dark:bg-error-500/10 dark:text-error-400">Kurang ${formatNumber(scan.scrim_shortage)} m</span>` : ''}
                        ${scan.scrim_movements?.length > 1 ? '<span class="mt-1 block text-xs text-warning-600 dark:text-warning-400">Sambung ke roll berikutnya</span>' : ''}
                    </td>
                    <td class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">${escapeHtml(scan.scanned_at || '-')}</td>
                    <td class="whitespace-nowrap px-4 py-3 text-center text-sm">
                        <div class="join-table-actions">${canDeleteScans
                            ? window.joinIconActionButton('trash', 'danger', 'Hapus scan', { 'data-delete-scan-id': scan.id })
                            : '<span class="text-gray-400">-</span>'}</div>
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
                    <td class="whitespace-nowrap px-4 py-3 text-center text-sm"><div class="join-table-actions">${canInputTrial ? window.joinIconActionButton('trash', 'danger', 'Batalkan input trial', { 'data-delete-trial-usage-id': usage.id }) : '<span class="text-gray-400">-</span>'}</div></td>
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

        async function loadSchedule(scheduleCode, restoring = false) {
            if (!scheduleCode) {
                scheduleInput.focus();
                return false;
            }

            prepareScanAudio();
            scheduleSubmit.disabled = true;
            scheduleSubmit.textContent = 'Memuat...';
            try {
                const data = await sendJson(scheduleEndpoint, 'POST', { schedule_code: scheduleCode });
                schedule = data.schedule;
                scheduleInput.value = data.schedule.wip_id;
                window.localStorage.setItem(savedScheduleKey, data.schedule.wip_id);
                summary = data.summary;
                itemsById = new Map(data.items.map((item) => [Number(item.id), item]));
                scheduleHeading.textContent = data.schedule.schedule_title || data.schedule.wip_id;
                updateSummary();
                scheduleSection.classList.add('hidden');
                scheduleContent.classList.remove('hidden');
                scheduleEmpty.classList.toggle('hidden', data.items.length > 0);
                tableContainer.classList.toggle('hidden', data.items.length === 0);

                populateScheduleTable(data.items);

                scanInput.disabled = data.items.length === 0;
                scanSubmit.disabled = data.items.length === 0;
                scanInput.value = '';
                if (data.items.length > 0) {
                    window.setTimeout(() => scanInput.focus(), 50);
                }
                if (!restoring) {
                    showNotice(data.message || `Schedule ${data.schedule.wip_id} berhasil dimuat.`, 'success');
                }
                return true;
            } catch (error) {
                showRequestError(error);
                scheduleInput.select();
                scheduleInput.focus();
                if (restoring) {
                    console.error('Gagal memulihkan schedule Join Foam tersimpan.', error);
                }
                return false;
            } finally {
                scheduleSubmit.disabled = false;
                scheduleSubmit.textContent = 'Buka Schedule';
            }
        }

        scheduleForm.addEventListener('submit', (event) => {
            event.preventDefault();
            prepareScanAudio();
            loadSchedule(scheduleInput.value.trim());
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
            let keepBarcode = false;
            try {
                const payload = {
                    schedule_code: schedule.wip_id,
                    barcode
                };
                let data = await sendJson(scanEndpoint, 'POST', payload);
                if (data.confirmation_required === 'auto_stock_adjustment') {
                    if (!window.Swal?.fire) {
                        throw new Error('SweetAlert2 tidak tersedia untuk konfirmasi penambahan stok otomatis.');
                    }
                    const confirmation = await window.Swal.fire({
                        icon: 'warning',
                        title: 'Stok warehouse kurang',
                        text: data.message,
                        showCancelButton: true,
                        confirmButtonText: 'Lanjutkan',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#f79009',
                        reverseButtons: true,
                    });
                    if (!confirmation.isConfirmed) {
                        showNotice('Scan dibatalkan; stok tidak berubah.', 'warning');
                        return;
                    }
                    data = await sendJson(scanEndpoint, 'POST', {
                        ...payload,
                        auto_stock_confirmed: true,
                    });
                }
                updateTableRow(data.item, true);
                summary = data.summary;
                updateSummary();
                if (historyItemId === Number(data.item.id)) {
                    renderHistory(data.item);
                }
                showNotice(data.message, 'success');
                flashInput('success');
            } catch (error) {
                if (error.code === 'schedule_refreshed') {
                    scanInput.value = barcode;
                    keepBarcode = itemsById.size > 0;
                    showNotice(
                        keepBarcode
                            ? 'Revisi terbaru dimuat. Barcode foam tetap tersedia; tekan Scan kembali. QR Schedule tidak perlu dipindai lagi.'
                            : 'Revisi terbaru dimuat, tetapi belum ada baris WIP untuk diproses.',
                        'warning',
                    );
                } else {
                    showRequestError(error);
                    flashInput('error');
                }
            } finally {
                if (!keepBarcode) {
                    scanInput.value = '';
                }
                scanInput.disabled = itemsById.size === 0;
                scanSubmit.disabled = itemsById.size === 0;
                focusAfterScanTimer = window.setTimeout(() => {
                    scanInput.focus();
                    if (keepBarcode) {
                        scanInput.select();
                    }
                }, 0);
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
                showRequestError(error);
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
            window.localStorage.removeItem(savedScheduleKey);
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

        const savedScheduleCode = window.localStorage.getItem(savedScheduleKey);
        if (savedScheduleCode) {
            loadSchedule(savedScheduleCode, true);
        }
    })();
</script>
@endcan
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