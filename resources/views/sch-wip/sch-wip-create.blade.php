@extends('layouts.app')

@section('title', (isset($header) ? 'Edit Jadwal WIP' : 'Buat Jadwal WIP').' | Asakai Flame Laminate')

@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">
            {{ isset($header) ? 'Edit Jadwal WIP' : 'Buat Jadwal WIP' }}
        </h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ isset($header) ? 'Ubah tanggal dan baris WIP dalam jadwal ini.' : 'Pilih tanggal lalu tambahkan beberapa WIP sekaligus.' }}
        </p>
    </div>
    <a href="{{ route('sch-wip.index') }}"
        class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
        Kembali ke Jadwal
    </a>
</div>

<div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
    <form method="POST"
        action="{{ isset($header) ? route('sch-wip.schedule.update', $header) : route('sch-wip.store') }}"
        id="schedule-form">
        @csrf
        @if (isset($header))
        @method('PUT')
        @endif
        <div class="space-y-5 p-5 sm:p-6">
            @if (session('success'))
            <div class="rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400"
                role="status">
                {{ session('success') }}
            </div>
            @endif

            <div class="max-w-sm">
                <div>
                    <label for="schedule_date"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Tanggal Jadwal</label>
                    <input id="schedule_date" name="schedule_date" type="date"
                        value="{{ old('schedule_date', isset($header) ? $header->schedule_date->toDateString() : now()->toDateString()) }}" required
                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    @error('schedule_date')
                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            @error('items')
            <p class="text-sm text-error-500" role="alert">{{ $message }}</p>
            @enderror
            @foreach ($errors->getMessages() as $field => $messages)
            @if (str_starts_with($field, 'items.') && $field !== 'items')
            <p class="text-sm text-error-500" role="alert">{{ $messages[0] }}</p>
            @endif
            @endforeach

            <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-800">
                <table class="schedule-wip-table w-full min-w-[1900px] text-left">
                    <thead class="bg-gray-50 dark:bg-gray-800/50">
                        <tr class="border-b border-gray-100 dark:border-gray-800">
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Tipe</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">WIP Code</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Foam Code</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Foam Alt</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Type Foam</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Qty Foam (Roll)</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Width (mm)</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Thickness (mm)</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Scrim</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Scrim Code</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Scrim Width</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">FT</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Roll</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Meter</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Aktual</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Keterangan</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="rows" class="divide-y divide-gray-100 dark:divide-gray-800"></tbody>
                </table>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <button type="button" id="add-row"
                    class="inline-flex items-center gap-2 rounded-lg border border-brand-500 px-4 py-2 text-sm font-medium text-brand-500 transition hover:bg-brand-50 dark:hover:bg-brand-500/10">
                    <span aria-hidden="true">+</span> Tambah Baris
                </button>
                <button type="submit"
                    class="inline-flex items-center justify-center rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-600">
                    {{ isset($header) ? 'Perbarui Jadwal' : 'Simpan Jadwal' }}
                </button>
            </div>
        </div>
    </form>
</div>

<template id="row-template">
    <tr>
        <td class="px-3 py-3 align-top">
            <select class="in-type h-10 rounded-lg border border-gray-300 bg-white px-2 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                <option value="REGULAR">REGULAR</option>
                <option value="TRIAL">TRIAL</option>
            </select>
            <input type="hidden" class="locked-type">
        </td>
        <td class="px-3 py-3 align-top">
            <input type="hidden" class="in-id">
            <div class="flex items-center gap-1">
                <input type="text"
                    class="in-wip schedule-wip-input--wip h-10 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90"
                    placeholder="WIP Code" autocomplete="off">
                <button type="button"
                    class="btn-wip-picker inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-gray-300 bg-white text-gray-600 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800"
                    aria-label="Pilih WIP Code dari daftar">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="10.8" cy="10.8" r="6.8" stroke="currentColor" stroke-width="1.8" />
                        <path d="m16 16 4.2 4.2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                        <path d="M8 10.8h5.6M10.8 8v5.6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                    </svg>
                </button>
            </div>
        </td>
        <td class="px-3 py-3"><input type="text"
                class="f-foam_code schedule-wip-input--foam-code rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                readonly>
            <input type="hidden" class="locked-foam-code">
        </td>
        <td class="px-3 py-3 align-top">
            <label class="sr-only">Foam Alt</label>
            <input type="text" maxlength="255"
                class="f-foam_alt h-10 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90"
                placeholder="Foam Alt">
            <input type="hidden" class="locked-foam-alt">
            <p class="foam-alt-error mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-3 py-3"><input type="text"
                class="f-type_foam schedule-wip-input--type-foam rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                readonly></td>
        <td class="px-3 py-3"><input type="text"
                class="f-qty_foam schedule-wip-input--qty-foam rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                readonly>
            <input type="hidden" class="locked-qty-foam">
        </td>
        <td class="px-3 py-3"><input type="text"
                class="f-width schedule-wip-input--width rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                readonly></td>
        <td class="px-3 py-3"><input type="text"
                class="f-thickness schedule-wip-input--thickness rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                readonly></td>
        <td class="px-3 py-3"><input type="text"
                class="f-scrim schedule-wip-input--scrim rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                readonly></td>
        <td class="px-3 py-3 align-top">
            <label class="sr-only">Scrim Code</label>
            <input type="text" maxlength="255" list="schedule-wip-scrim-code-options"
                class="f-scrim_code schedule-wip-input--scrim-code h-10 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90"
                placeholder="Scrim Code" autocomplete="off">
            <input type="hidden" class="locked-scrim-code">
            <p class="scrim-code-error mt-1.5 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-3 py-3"><input type="text"
                class="f-scrim_width schedule-wip-input--scrim-width rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                readonly></td>
        <td class="px-3 py-3"><input type="text"
                class="f-wip_ft schedule-wip-input--wip-ft rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                readonly></td>
        <td class="px-3 py-3"><input type="number" min="0" step="1"
                class="in-roll schedule-wip-input--roll h-10 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90"
                placeholder="Roll"></td>
        <td class="px-3 py-3"><input type="number" min="0" step="any"
                class="in-meter schedule-wip-input--meter h-10 cursor-not-allowed rounded-lg border border-gray-300 bg-gray-100 px-3 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Otomatis dari Qty × Roll" readonly></td>
        <td class="px-3 py-3"><input type="number" min="0" step="any"
                class="in-actual schedule-wip-input--actual h-10 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90"
                placeholder="Aktual"></td>
        <td class="px-3 py-3"><input type="text"
                class="in-keterangan schedule-wip-input--keterangan h-10 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90"
                placeholder="Keterangan"></td>
        <td class="px-3 py-3 align-top">
            <button type="button"
                class="btn-remove bg-error-500 shadow-theme-xs hover:bg-error-600 inline-flex items-center gap-2 rounded-lg px-2.5 py-2 text-sm font-medium text-white transition">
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
            </button>
        </td>
    </tr>
</template>
<datalist id="schedule-wip-scrim-code-options"></datalist>

<div id="wip-picker-modal"
    class="wip-picker-overlay fixed inset-0 hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6"
    style="z-index: 1000000;"
    role="dialog" aria-modal="true" aria-labelledby="wip-picker-title">
    <div class="relative my-auto flex max-h-[calc(100dvh-2rem)] w-full flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900"
        style="max-width: min(100%, 64rem);">
        <div class="flex shrink-0 items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
            <div>
                <h2 id="wip-picker-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Daftar WIP</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pilih WIP Code untuk baris jadwal ini.</p>
            </div>
            <button type="button" class="btn-close-wip-picker flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white" aria-label="Tutup daftar WIP">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                </svg>
            </button>
        </div>
        <div class="min-h-0 flex-1 overflow-auto px-5 py-5 sm:px-6">
            <p id="wip-picker-error" class="mb-3 hidden text-sm text-error-500" role="alert"></p>
            <div class="wip-picker-table-wrap overflow-x-auto">
                <table id="wip-picker-table" class="display w-full text-left"
                    data-wip-list-url="{{ route('item-masters.wip-list') }}">
                    <thead>
                        <tr>
                            <th>WIP Code</th>
                            <th>Foam Code</th>
                            <th>Foam Alt</th>
                            <th>Foam</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    (() => {
    const rows = document.getElementById('rows');
    const template = document.getElementById('row-template');
    const pickerModal = document.getElementById('wip-picker-modal');
    const pickerTable = document.getElementById('wip-picker-table');
    document.body.appendChild(pickerModal);
    const sidebar = document.querySelector('.sidebar');
    const oldItems = @json(old('items', $rowItems ?? []));
    const validationErrors = @json($errors->getMessages());
    const itemMasterUrl = @json(route('item-masters.show', ['wipCode' => '__WIP_CODE__']));
    const scrimSearchUrl = @json(route('sch-wip.scrim-search'));
    const scrimCodeOptions = document.getElementById('schedule-wip-scrim-code-options');
    let scrimSearchTimer = null;
    let scrimSearchVersion = 0;
    let activeWipInput = null;
    let nextIndex = 0;

    function updatePickerPosition() {
        const desktopLayout = window.matchMedia('(min-width: 1280px)').matches;
        const fullscreen = Boolean(
            document.fullscreenElement
            || document.webkitFullscreenElement
            || document.documentElement.classList.contains('fs-mode')
        );
        const sidebarVisible = sidebar
            && getComputedStyle(sidebar).display !== 'none'
            && sidebar.getBoundingClientRect().right > 0;
        const leftOffset = desktopLayout && !fullscreen && sidebarVisible
            ? sidebar.getBoundingClientRect().right
            : 0;

        pickerModal.style.setProperty('--wip-picker-left-offset', `${leftOffset}px`);
    }

    window.addEventListener('resize', updatePickerPosition);
    document.addEventListener('fullscreenchange', updatePickerPosition);
    document.addEventListener('webkitfullscreenchange', updatePickerPosition);
    if (sidebar && 'ResizeObserver' in window) {
        new ResizeObserver(updatePickerPosition).observe(sidebar);
    }

    function clearRow(tr) {
        tr.querySelectorAll('[class*="f-"]').forEach((field) => {
            field.value = '';
        });
    }

    function resetRow(tr) {
        clearRow(tr);
        tr.querySelector('.in-wip').value = '';
        tr.querySelector('.in-roll').value = '';
        tr.querySelector('.in-meter').value = '';
        tr.querySelector('.in-actual').value = '';
        tr.querySelector('.in-keterangan').value = '';
    }

    function updatePlannedMeter(tr) {
        const qty = Number(tr.querySelector('.f-qty_foam').value);
        const roll = Number(tr.querySelector('.in-roll').value);
        const meter = tr.querySelector('.in-meter');

        meter.value = Number.isFinite(qty) && qty > 0 && Number.isFinite(roll)
            && tr.querySelector('.in-roll').value !== ''
            ? String(qty * roll)
            : '';
    }

    async function fillRow(tr) {
        if (tr.querySelector('.in-type').value === 'TRIAL') {
            return;
        }
        const input = tr.querySelector('.in-wip');
        const code = input.value.trim();
        input.setCustomValidity('');
        input.removeAttribute('title');
        clearRow(tr);

        if (!code) {
            return;
        }

        try {
            const lookupUrl = itemMasterUrl.replace('__WIP_CODE__', encodeURIComponent(code));
            const response = await fetch(lookupUrl, {
                headers: { Accept: 'application/json' },
            });

            if (tr.querySelector('.in-type').value !== 'REGULAR'
                || tr.querySelector('.in-wip').value.trim() !== code) {
                return;
            }

            if (!response.ok) {
                if (response.status === 404) {
                    input.setCustomValidity('WIP code tidak ditemukan.');
                    input.title = 'WIP code tidak ditemukan.';
                    return;
                }
                const error = await response.json().catch(() => ({}));
                throw new Error(error.message || 'Gagal mengambil detail item master.');
            }

            const data = await response.json();
            input.value = data.wip_code ?? code;

            ['foam_code', 'foam_alt', 'type_foam', 'qty_foam', 'width', 'thickness', 'scrim', 'scrim_code', 'scrim_width', 'wip_ft']
                .forEach((field) => {
                    tr.querySelector(`.f-${field}`).value = data[field] ?? '';
                });
            updatePlannedMeter(tr);
        } catch (error) {
            if (input.value.trim() === code) {
                const errorMessage = error.message || 'Gagal mengambil detail item master.';
                input.setCustomValidity(errorMessage);
                input.title = errorMessage;
            }
        }
    }

    function addRow(values = {}) {
        const index = nextIndex++;
        const fragment = template.content.cloneNode(true);
        const tr = fragment.querySelector('tr');
        const rowType = values.wip_type === 'TRIAL' ? 'TRIAL' : 'REGULAR';
        const hasScans = Boolean(values.has_scans);
        const hasActivity = hasScans || Boolean(values.has_trial_usages);

        tr.querySelector('.in-id').name = `items[${index}][id]`;
        tr.querySelector('.in-type').value = rowType;
        tr.querySelector('.in-type').name = `items[${index}][wip_type]`;
        tr.querySelector('.locked-type').name = `items[${index}][wip_type]`;
        tr.querySelector('.in-wip').name = `items[${index}][wip_code]`;
        tr.querySelector('.f-foam_code').name = `items[${index}][foam_code]`;
        tr.querySelector('.locked-foam-code').name = `items[${index}][foam_code]`;
        tr.querySelector('.f-foam_alt').name = `items[${index}][foam_alt]`;
        tr.querySelector('.locked-foam-alt').name = `items[${index}][foam_alt]`;
        tr.querySelector('.f-type_foam').name = `items[${index}][type_foam]`;
        tr.querySelector('.f-qty_foam').name = `items[${index}][qty_foam]`;
        tr.querySelector('.locked-qty-foam').name = `items[${index}][qty_foam]`;
        tr.querySelector('.f-width').name = `items[${index}][width]`;
        tr.querySelector('.f-thickness').name = `items[${index}][thickness]`;
        tr.querySelector('.f-scrim').name = `items[${index}][scrim]`;
        tr.querySelector('.f-scrim_code').name = `items[${index}][scrim_code]`;
        tr.querySelector('.locked-scrim-code').name = `items[${index}][scrim_code]`;
        tr.querySelector('.f-scrim_width').name = `items[${index}][scrim_width]`;
        tr.querySelector('.f-wip_ft').name = `items[${index}][wip_ft]`;
        tr.querySelector('.in-roll').name = `items[${index}][roll]`;
        tr.querySelector('.in-meter').name = `items[${index}][meter]`;
        tr.querySelector('.in-actual').name = `items[${index}][actual]`;
        tr.querySelector('.in-keterangan').name = `items[${index}][keterangan]`;
        tr.querySelector('.in-id').value = values.id ?? '';
        tr.querySelector('.in-wip').value = values.wip_code ?? '';
        tr.querySelector('.in-roll').value = values.roll ?? '';
        tr.querySelector('.in-meter').value = values.meter == null ? '' : String(Number(values.meter));
        tr.querySelector('.in-actual').value = values.actual ?? '';
        tr.querySelector('.in-keterangan').value = values.keterangan ?? '';
        tr.querySelector('.f-foam_code').value = values.foam_code ?? '';
        tr.querySelector('.f-foam_alt').value = values.foam_alt ?? '';
        tr.querySelector('.f-type_foam').value = values.type_foam ?? '';
        tr.querySelector('.f-qty_foam').value = values.qty_foam ?? '';
        tr.querySelector('.f-width').value = values.width ?? '';
        tr.querySelector('.f-thickness').value = values.thickness ?? '';
        tr.querySelector('.f-scrim').value = values.scrim ?? '';
        tr.querySelector('.f-scrim_code').value = values.scrim_code ?? '';
        tr.querySelector('.f-scrim_width').value = values.scrim_width ?? '';
        tr.querySelector('.f-wip_ft').value = values.wip_ft ?? '';
        tr.dataset.hasScans = hasScans ? 'true' : 'false';
        tr.dataset.hasActivity = hasActivity ? 'true' : 'false';
        tr.dataset.wipType = rowType;
        const foamAltError = (validationErrors[`items.${index}.foam_alt`] || [])[0];
        if (foamAltError) {
            const errorElement = tr.querySelector('.foam-alt-error');
            errorElement.textContent = foamAltError;
            errorElement.classList.remove('hidden');
        }
        const scrimCodeError = (validationErrors[`items.${index}.scrim_code`] || [])[0];
        if (scrimCodeError) {
            const errorElement = tr.querySelector('.scrim-code-error');
            errorElement.textContent = scrimCodeError;
            errorElement.classList.remove('hidden');
        }

        rows.appendChild(fragment);
        const addedRow = rows.lastElementChild;
        applyRowType(addedRow);
        if (hasActivity) {
            const typeInput = addedRow.querySelector('.in-type');
            typeInput.disabled = true;
            addedRow.querySelector('.locked-type').value = rowType;
            addedRow.querySelector('.locked-type').disabled = false;
            const foamInput = addedRow.querySelector('.f-foam_code');
            foamInput.disabled = true;
            addedRow.querySelector('.locked-foam-code').value = foamInput.value;
            addedRow.querySelector('.locked-foam-code').disabled = false;
            const foamAltInput = addedRow.querySelector('.f-foam_alt');
            foamAltInput.disabled = true;
            addedRow.querySelector('.locked-foam-alt').value = foamAltInput.value;
            addedRow.querySelector('.locked-foam-alt').disabled = false;
            const qtyInput = addedRow.querySelector('.f-qty_foam');
            qtyInput.disabled = true;
            addedRow.querySelector('.locked-qty-foam').value = qtyInput.value;
            addedRow.querySelector('.locked-qty-foam').disabled = false;
            const scrimCodeInput = addedRow.querySelector('.f-scrim_code');
            scrimCodeInput.disabled = true;
            addedRow.querySelector('.locked-scrim-code').value = scrimCodeInput.value;
            addedRow.querySelector('.locked-scrim-code').disabled = false;
        } else {
            addedRow.querySelector('.locked-type').disabled = true;
            addedRow.querySelector('.locked-foam-code').disabled = true;
            addedRow.querySelector('.locked-foam-alt').disabled = true;
            addedRow.querySelector('.locked-qty-foam').disabled = true;
            addedRow.querySelector('.locked-scrim-code').disabled = true;
        }
        if (rowType === 'TRIAL') {
            addedRow.querySelector('.in-wip').value = 'TRIAL';
        } else if (values.wip_code && !hasScans && !Object.prototype.hasOwnProperty.call(values, 'foam_alt')) {
            fillRow(addedRow);
        }

        return addedRow;
    }

    function applyRowType(tr) {
        const isTrial = tr.querySelector('.in-type').value === 'TRIAL';
        const wipInput = tr.querySelector('.in-wip');
        const pickerButton = tr.querySelector('.btn-wip-picker');
        const foamCode = tr.querySelector('.f-foam_code');
        const foamAlt = tr.querySelector('.f-foam_alt');
        const typeFoam = tr.querySelector('.f-type_foam');
        const qtyFoam = tr.querySelector('.f-qty_foam');
        const width = tr.querySelector('.f-width');
        const thickness = tr.querySelector('.f-thickness');
        const scrim = tr.querySelector('.f-scrim');
        const scrimCode = tr.querySelector('.f-scrim_code');
        const scrimWidth = tr.querySelector('.f-scrim_width');
        const ft = tr.querySelector('.f-wip_ft');
        const roll = tr.querySelector('.in-roll');
        const meter = tr.querySelector('.in-meter');

        wipInput.readOnly = isTrial;
        wipInput.required = !isTrial;
        pickerButton.classList.toggle('hidden', isTrial);
        if (isTrial) {
            wipInput.value = 'TRIAL';
        } else if (wipInput.value === 'TRIAL') {
            wipInput.value = '';
        }
        [foamCode, typeFoam, qtyFoam, width, thickness, scrim, scrimWidth, ft].forEach((field) => {
            field.readOnly = !isTrial;
            field.required = isTrial && (field === foamCode || field === typeFoam);
            field.disabled = tr.dataset.hasActivity === 'true' && (field === foamCode || field === qtyFoam);
            field.classList.toggle('bg-gray-50', !isTrial);
            field.classList.toggle('dark:bg-gray-800', !isTrial);
            field.classList.toggle('bg-transparent', isTrial);
        });
        if (tr.dataset.hasActivity === 'true') {
            tr.querySelector('.locked-foam-code').value = foamCode.value;
            tr.querySelector('.locked-foam-alt').value = foamAlt.value;
            tr.querySelector('.locked-qty-foam').value = qtyFoam.value;
            tr.querySelector('.locked-scrim-code').value = scrimCode.value;
        }
        scrimCode.disabled = tr.dataset.hasActivity === 'true';
        foamAlt.disabled = tr.dataset.hasActivity === 'true';
        roll.required = false;
        roll.min = '0';
        meter.required = isTrial;
        meter.readOnly = !isTrial;
        meter.classList.toggle('cursor-not-allowed', !isTrial);
        meter.classList.toggle('bg-gray-100', !isTrial);
        meter.classList.toggle('dark:bg-gray-800', !isTrial);
        meter.classList.toggle('bg-transparent', isTrial);
    }

    function rowHasValues(tr) {
        const wip = tr.querySelector('.in-wip').value.trim();
        if (wip && wip !== 'TRIAL') {
            return true;
        }

        return Array.from(tr.querySelectorAll('input:not(.in-id):not(.in-wip):not(.locked-type):not(.locked-foam-code):not(.locked-foam-alt)'))
            .some((field) => field.value.trim() !== '');
    }

    document.getElementById('add-row').addEventListener('click', () => {
        const addedRow = addRow();
        addedRow.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        addedRow.querySelector('.in-wip').focus();
    });
    rows.addEventListener('change', (event) => {
        if (event.target.matches('.in-type')) {
            const tr = event.target.closest('tr');
            const previousType = tr.dataset.wipType;
            if (rowHasValues(tr)
                && !window.confirm('Mengganti tipe akan mengosongkan baris ini. Lanjutkan?')) {
                event.target.value = previousType;
                return;
            }
            resetRow(tr);
            tr.dataset.wipType = event.target.value;
            applyRowType(tr);
            if (event.target.value === 'TRIAL') {
                tr.querySelector('.in-wip').value = 'TRIAL';
            }
            return;
        }
        if (event.target.matches('.in-wip')) {
            fillRow(event.target.closest('tr'));
        }
    });
    rows.addEventListener('input', (event) => {
        if (event.target.matches('.in-roll')
            && event.target.closest('tr').querySelector('.in-type').value === 'REGULAR') {
            updatePlannedMeter(event.target.closest('tr'));
        }
        if (event.target.matches('.f-scrim_code')) {
            window.clearTimeout(scrimSearchTimer);
            const searchVersion = ++scrimSearchVersion;
            const input = event.target;
            const errorElement = input.closest('td').querySelector('.scrim-code-error');
            input.setCustomValidity('');
            input.removeAttribute('title');
            errorElement.textContent = '';
            errorElement.classList.add('hidden');
            const query = event.target.value.trim();
            if (query.length === 0) {
                scrimCodeOptions.replaceChildren();
                return;
            }
            scrimSearchTimer = window.setTimeout(async () => {
                try {
                    const response = await fetch(`${scrimSearchUrl}?q=${encodeURIComponent(query)}`, {
                        headers: { Accept: 'application/json' },
                    });
                    if (searchVersion !== scrimSearchVersion) {
                        return;
                    }
                    if (!response.ok) {
                        throw new Error('Pencarian Scrim Code gagal dimuat.');
                    }
                    const codes = await response.json();
                    if (searchVersion !== scrimSearchVersion) {
                        return;
                    }
                    scrimCodeOptions.replaceChildren();
                    codes.forEach((code) => {
                        const option = document.createElement('option');
                        option.value = code;
                        scrimCodeOptions.appendChild(option);
                    });
                } catch (error) {
                    if (searchVersion !== scrimSearchVersion) {
                        return;
                    }
                    const message = error.message || 'Pencarian Scrim Code gagal dimuat.';
                    input.setCustomValidity(message);
                    input.title = message;
                    errorElement.textContent = message;
                    errorElement.classList.remove('hidden');
                    console.error(error);
                }
            }, 200);
        }
    });
    rows.addEventListener('click', (event) => {
        const pickerButton = event.target.closest('.btn-wip-picker');
        if (pickerButton) {
            activeWipInput = pickerButton.closest('tr').querySelector('.in-wip');
            updatePickerPosition();
            pickerModal.classList.remove('hidden');
            pickerModal.classList.add('flex');
            document.body.classList.add('overflow-hidden');
            window.dispatchEvent(new Event('sch-wip:picker-shown'));
            window.dispatchEvent(new Event('sch-wip:open-picker'));
            return;
        }

        if (event.target.closest('.btn-remove')) {
            event.target.closest('tr').remove();
        }
    });

    function closePicker() {
        pickerModal.classList.add('hidden');
        pickerModal.classList.remove('flex');
        document.body.classList.remove('overflow-hidden');
        activeWipInput?.focus();
    }

    pickerModal.addEventListener('click', (event) => {
        if (event.target === pickerModal || event.target.closest('.btn-close-wip-picker')) {
            closePicker();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !pickerModal.classList.contains('hidden')) {
            closePicker();
        }
    });
    window.addEventListener('sch-wip:select', (event) => {
        if (!activeWipInput) {
            return;
        }

        activeWipInput.value = event.detail.wip_code;
        activeWipInput.dispatchEvent(new Event('change', { bubbles: true }));
        closePicker();
    });

    if (Array.isArray(oldItems) && oldItems.length) {
        oldItems.forEach((item) => addRow(item));
    } else {
        addRow();
    }
    rows.querySelectorAll('tr').forEach(applyRowType);
})();
</script>
@endsection

@section('script')
@if (session()->has('stockWarning'))
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const warning = @json(session('stockWarning'));
        const list = document.createElement('ul');
        list.className = 'mt-3 space-y-1 text-left';

        warning.items.forEach((item) => {
            const entry = document.createElement('li');
            entry.textContent = `${item.foam_code} (${item.wip_code || 'WIP'}) — ${item.label}`;
            list.appendChild(entry);
        });

        window.Swal.fire({
            icon: 'warning',
            title: 'Jadwal tersimpan, stok foam kurang',
            html: list,
            confirmButtonText: 'Mengerti',
        });
    });
</script>
@endif
@endsection