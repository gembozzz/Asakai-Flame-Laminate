@extends('layouts.app')

@section('title', (isset($header) ? 'Buat Revisi Jadwal WIP' : 'Buat Jadwal WIP').' | Asakai Flame Laminate')

@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div class="sm:col-span-3">
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">
            {{ isset($header) ? 'Buat Revisi Jadwal WIP' : 'Buat Jadwal WIP' }}
        </h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ isset($header) ? 'Revisi disimpan sebagai riwayat baru tanpa mengubah revisi sebelumnya.' : 'Pilih
            tanggal dan shift, lalu
            tambahkan beberapa WIP sekaligus.' }}
        </p>
        @if (isset($header))
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
            Sumber revisi: {{ $header->wip_id }} (Revisi {{ $header->revisi }}). Revisi berikutnya dibuat otomatis saat
            disimpan.
        </p>
        @if ($hasScheduleActivity ?? false)
        <p class="mt-1 text-xs text-warning-700 dark:text-warning-400">
            Jadwal memiliki aktivitas Join Foam atau stok WIP. Tanggal, shift, serta data utama baris aktif dikunci.
        </p>
        @endif
        @endif
    </div>
    <a href="{{ route('sch-wip.index') }}"
        class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
        Kembali ke Jadwal
    </a>
</div>

<div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
    <form method="POST"
        action="{{ isset($header) ? route('sch-wip.schedule.update', $header) : route('sch-wip.store') }}"
        id="schedule-form">
        @csrf
        @if (isset($header))
        @method('PUT')
        @endif
        <div class="space-y-5 p-5 sm:p-6">
            @if ($errors->any())
            <div class="rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400"
                role="alert">
                <p class="font-medium">Periksa kembali data Schedule WIP.</p>
                @foreach ($errors->all() as $message)
                <p class="mt-1">{{ $message }}</p>
                @endforeach
            </div>
            @endif

            <section
                class="rounded-xl border border-gray-200 bg-gray-50/70 p-4 dark:border-gray-800 dark:bg-gray-900/40">
                <h3 class="mb-4 text-sm font-semibold text-gray-800 dark:text-white/90">Informasi schedule</h3>
                <div class="flex flex-wrap items-end gap-4">
                    <div class="min-w-0 flex-1 basis-full sm:basis-64">
                        <label for="schedule_date"
                            class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Tanggal</label>
                        <input id="schedule_date" name="schedule_date" type="date"
                            value="{{ old('schedule_date', isset($header) ? $header->schedule_date->toDateString() : now()->toDateString()) }}"
                            required @disabled($hasScheduleActivity ?? false)
                            class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                        @if ($hasScheduleActivity ?? false)
                        <input type="hidden" name="schedule_date"
                            value="{{ old('schedule_date', $header->schedule_date->toDateString()) }}">
                        @endif
                        @error('schedule_date')
                        <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="min-w-0 flex-1 basis-full sm:basis-64">
                        <label for="shift"
                            class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Shift</label>
                        @php($selectedShift = old('shift', isset($header) ? ($header->shift ?? '') : ''))
                        <select id="shift" name="shift" required @disabled($hasScheduleActivity ?? false)
                            class="h-11 w-full rounded-lg border border-gray-300 bg-white px-4 text-sm text-gray-800 shadow-theme-xs outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            @if ($selectedShift && !in_array($selectedShift, \App\Support\ScheduleShift::OPTIONS, true))
                            <option value="" selected disabled>Shift lama: {{ $selectedShift }} — pilih Shift 1 atau
                                Shift 2</option>
                            @else
                            @if (isset($header) && $selectedShift === '')
                            <option value="" selected disabled>Tanpa shift (jadwal lama) — pilih Shift 1 atau Shift 2
                            </option>
                            @else
                            <option value="" disabled @selected($selectedShift==='' )>Pilih shift</option>
                            @endif
                            @endif
                            @foreach (\App\Support\ScheduleShift::OPTIONS as $shiftOption)
                            <option value="{{ $shiftOption }}" @selected($selectedShift===$shiftOption)>{{ $shiftOption
                                }}</option>
                            @endforeach
                        </select>
                        @if ($hasScheduleActivity ?? false)
                        <input type="hidden" name="shift" value="{{ old('shift', $header->shift) }}">
                        @endif
                        @error('shift')
                        <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                        @enderror
                    </div>
                    <button type="button" id="add-row"
                        class="ml-auto inline-flex items-center gap-2 rounded-lg border border-brand-500 px-4 py-2 text-sm font-medium text-brand-500 transition hover:bg-brand-50 dark:hover:bg-brand-500/10">
                        <span aria-hidden="true">+</span> Tambah Baris
                    </button>
                </div>
            </section>

            <div
                class="custom-scrollbar overflow-x-auto rounded-xl border border-gray-200 bg-gray-50/70 dark:border-gray-800 dark:bg-gray-900/40">
                <table class="schedule-wip-table w-full min-w-[2350px] text-left">
                    <thead class="bg-gray-50 dark:bg-gray-800/50">
                        <tr class="border-b border-gray-100 dark:border-gray-800">
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Tipe</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">WIP Code</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Foam Code</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Foam Alt</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Type Foam</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Qty Foam (m)</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Width (mm)</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Thickness (mm)</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Scrim Code</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Scrim</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Scrim Width</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">FT</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Roll</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Meter</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Keterangan</th>
                            <th
                                class="sticky right-0 z-10 bg-gray-50 px-3 py-3 text-xs font-medium text-gray-500 dark:bg-gray-800/50">
                                Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="rows" class="divide-y divide-gray-100 dark:divide-gray-800"></tbody>
                </table>
            </div>

            <div class="flex justify-end">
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
        <td class="px-2 py-2 align-top">
            <select style="width: 7rem"
                class="in-type h-9 rounded-lg border border-gray-300 bg-white px-2 text-xs text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                <option value="REGULAR">REGULAR</option>
                <option value="TRIAL">TRIAL</option>
            </select>
            <input type="hidden" class="locked-type">
        </td>
        <td class="px-2 py-2 align-top">
            <input type="hidden" class="in-id">
            <input type="hidden" class="locked-wip-code">
            <div class="flex items-center gap-1">
                <input type="text"
                    class="in-wip h-9 w-16 shrink-0 rounded border border-gray-300 bg-transparent px-2 text-xs text-gray-800 dark:border-gray-700 dark:text-white/90"
                    placeholder="WIP" autocomplete="off">
                <button type="button"
                    class="btn-wip-picker inline-flex h-9 w-9 shrink-0 items-center justify-center rounded border border-gray-300 bg-white text-gray-600 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800"
                    aria-label="Pilih WIP Code dari daftar">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="10.8" cy="10.8" r="6.3" stroke="currentColor" stroke-width="1.8" />
                        <path d="m15.5 15.5 4.2 4.2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                </button>
            </div>
        </td>
        <td class="px-2 py-2"><input type="text"
                class="f-foam_code h-9 w-36 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Foam Code" readonly>
            <input type="hidden" class="locked-foam-code">
        </td>
        <td class="px-2 py-2 align-top">
            <label class="label-foam-alt sr-only" for="schedule-wip-foam-alt-template">Foam Alt</label>
            <input id="schedule-wip-foam-alt-template" type="text" maxlength="255"
                class=" f-foam_alt h-9 w-32 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Foam Alt" readonly>
            <input type="hidden" class="locked-foam-alt">
            <input type="hidden" class="f-qty_foam_alt">
            <input type="hidden" class="locked-qty-foam-alt">
            <p class="foam-alt-error mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2"><input type="text"
                class="f-type_foam h-9 w-24 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Type" readonly>
            <input type="hidden" class="locked-type-foam">
        </td>
        <td class="px-2 py-2"><input type="text"
                class="f-qty_foam h-9 w-16 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Qty" readonly>
            <input type="hidden" class="locked-qty-foam">
        </td>
        <td class="px-2 py-2"><input type="text"
                class="f-width h-9 w-16 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Width" readonly></td>
        <td class="px-2 py-2"><input type="text"
                class="f-thickness h-9 w-16 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Thickness" readonly></td>
        <td class="px-2 py-2 align-top">
            <label class="sr-only">Scrim Code</label>
            <input type="text" maxlength="255" list="schedule-wip-scrim-code-options"
                class="f-scrim_code h-9 w-36 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Scrim Code" autocomplete="off" readonly>
            <input type="hidden" class="locked-scrim-code">
            <p class="scrim-code-error mt-1.5 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2"><input type="text"
                class="f-scrim h-9 w-24 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Scrim" readonly></td>
        <td class="px-2 py-2"><input type="text"
                class="f-scrim_width h-9 w-16 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="S Width" readonly></td>
        <td class="px-2 py-2"><input type="text"
                class="f-wip_ft h-9 w-16 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="WIP FT" readonly></td>
        <td class="px-2 py-2">
            <label class="label-roll sr-only" for="schedule-wip-roll-template">Roll</label>
            <input id="schedule-wip-roll-template" type="number" min="0" step="1"
                class="in-roll h-9 w-16 rounded border border-gray-300 bg-transparent px-2 text-xs text-gray-800 dark:border-gray-700 dark:text-white/90"
                placeholder="Roll">
            <input type="hidden" class="in-roll_alt">
        </td>
        <td class="px-2 py-2 align-top">
            <label class="label-meter sr-only" for="schedule-wip-meter-template">Meter</label>
            <input id="schedule-wip-meter-template" type="number" min="0" step="any"
                class="in-meter h-9 w-16 rounded border border-gray-300 bg-transparent px-2 text-xs text-gray-800 dark:border-gray-700 dark:text-white/90"
                placeholder="Meter">
            <p class="meter-error hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2"><input type="text"
                class="in-keterangan h-9 w-48 rounded border border-gray-300 bg-transparent px-2 text-xs text-gray-800 dark:border-gray-700 dark:text-white/90"
                placeholder="Keterangan">
            <input type="hidden" class="in-actual">
        </td>
        <td class="sticky right-0 bg-white px-2 py-2 align-top dark:bg-gray-900">
            <button type="button"
                class="btn-remove inline-flex items-center gap-2 rounded-lg border border-error-300 px-3 py-2 text-xs text-error-600 transition hover:bg-error-50 dark:border-error-500/40 dark:text-error-400 dark:hover:bg-error-500/10">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path
                        d="M14.7223 12.7585C14.7426 12.3448 14.4237 11.9929 14.01 11.9726C13.5963 11.9522 13.2444 12.2711 13.2241 12.6848L12.9999 17.2415C12.9796 17.6552 13.2985 18.0071 13.7122 18.0274C14.1259 18.0478 14.4778 17.7289 14.4981 17.3152L14.7223 12.7585Z"
                        fill="currentColor" />
                    <path
                        d="M9.98802 11.9726C9.5743 11.9929 9.25542 12.3448 9.27577 12.7585L9.49993 17.3152C9.52028 17.7289 9.87216 18.0478 10.2859 18.0274C10.6996 18.0071 11.0185 17.6552 10.9981 17.2415L10.774 12.6848C10.7536 12.2711 10.4017 11.9522 9.98802 11.9726Z"
                        fill="currentColor" />
                    <path fill-rule="evenodd" clip-rule="evenodd"
                        d="M10.249 2C9.00638 2 7.99902 3.00736 7.99902 4.25V5H5.5C4.25736 5 3.25 6.00736 3.25 7.25C3.25 8.28958 3.95503 9.16449 4.91303 9.42267L5.54076 19.8848C5.61205 21.0729 6.59642 22 7.78672 22H16.2113C17.4016 22 18.386 21.0729 18.4573 19.8848L19.085 9.42267C20.043 9.16449 20.748 8.28958 20.748 7.25C20.748 6.00736 19.7407 5 18.498 5H15.999V4.25C15.999 3.00736 14.9917 2 13.749 2H10.249ZM14.499 5V4.25C14.499 3.83579 14.1632 3.5 13.749 3.5H10.249C9.83481 3.5 9.49902 3.83579 9.49902 4.25V5H14.499ZM5.5 6.5C5.08579 6.5 4.75 6.83579 4.75 7.25C4.75 7.66421 5.08579 8 5.5 8H18.498C18.9123 8 19.248 7.66421 19.248 7.25C19.248 6.83579 18.9123 6.5 18.498 6.5H5.5ZM6.42037 9.5H17.5777L16.96 19.7949C16.9362 20.191 16.6081 20.5 16.2113 20.5H7.78672C7.38995 20.5 7.06183 20.191 7.03807 19.7949L6.42037 9.5Z"
                        fill="currentColor" />
                </svg>
            </button>
        </td>
    </tr>
</template>
<datalist id="schedule-wip-scrim-code-options"></datalist>

<x-schedule-picker-modal modal-id="wip-picker-modal" title-id="wip-picker-title" title="Daftar WIP"
    subtitle="Pilih WIP Code untuk baris jadwal ini." error-id="wip-picker-error" error-message=""
    close-button-class="btn-close-wip-picker" panel-class="max-w-5xl"
    panel-style="max-width: min(64rem, calc(100vw - 2rem));">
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
</x-schedule-picker-modal>

<script>
    (() => {
    const rows = document.getElementById('rows');
    const template = document.getElementById('row-template');
    const pickerModal = document.getElementById('wip-picker-modal');
    const pickerTable = document.getElementById('wip-picker-table');
    document.body.appendChild(pickerModal);
    const oldItems = @json(old('items', $rowItems ?? []));
    const activityById = @json($activityById ?? []);
    const validationErrors = @json($errors->getMessages());
    const itemMasterUrl = @json(route('item-masters.show', ['wipCode' => '__WIP_CODE__']));
    const scrimSearchUrl = @json(route('sch-wip.scrim-search'));
    const scrimCodeOptions = document.getElementById('schedule-wip-scrim-code-options');
    let scrimSearchTimer = null;
    let scrimSearchVersion = 0;
    let activeWipInput = null;
    let nextIndex = 0;

    function clearRow(tr) {
        tr.querySelectorAll('[class*="f-"]').forEach((field) => {
            field.value = '';
        });
    }

    function resetRow(tr) {
        clearRow(tr);
        tr.querySelector('.in-wip').value = '';
        tr.querySelector('.in-roll').value = '';
        tr.querySelector('.in-roll_alt').value = '0';
        tr.querySelector('.in-meter').value = '';
        tr.querySelector('.in-actual').value = '';
        tr.querySelector('.in-keterangan').value = '';
    }

    function updateRegularMeter(tr) {
        const rollInput = tr.querySelector('.in-roll');
        const meterInput = tr.querySelector('.in-meter');
        const isTrial = tr.querySelector('.in-type').value === 'TRIAL';

        meterInput.readOnly = !isTrial;
        meterInput.classList.toggle('bg-gray-50', !isTrial);
        meterInput.classList.toggle('dark:bg-gray-800', !isTrial);
        meterInput.classList.toggle('bg-transparent', isTrial);
        if (isTrial) {
            return;
        }

        const quantityValue = tr.querySelector('.f-qty_foam').value.trim();
        const quantity = Number(quantityValue);
        const rolls = Number(rollInput.value);
        meterInput.value = quantityValue !== '' && rollInput.value !== ''
            && Number.isFinite(quantity) && Number.isFinite(rolls)
            ? String(quantity * rolls)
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
        tr.querySelector('.in-meter').value = '';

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
            updateRegularMeter(tr);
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
        const hasActivity = values.has_activity ?? (hasScans || Boolean(values.has_trial_usages));
        [
            ['.f-foam_alt', '.label-foam-alt', 'foam-alt'],
            ['.in-roll', '.label-roll', 'roll'],
            ['.in-meter', '.label-meter', 'meter'],
        ].forEach(([inputSelector, labelSelector, field]) => {
            const id = `schedule-wip-${field}-${index}`;
            tr.querySelector(inputSelector).id = id;
            tr.querySelector(labelSelector).htmlFor = id;
        });

        tr.querySelector('.in-id').name = `items[${index}][id]`;
        tr.querySelector('.in-type').value = rowType;
        tr.querySelector('.in-type').name = `items[${index}][wip_type]`;
        tr.querySelector('.locked-type').name = `items[${index}][wip_type]`;
        tr.querySelector('.in-wip').name = `items[${index}][wip_code]`;
        tr.querySelector('.f-foam_code').name = `items[${index}][foam_code]`;
        tr.querySelector('.locked-foam-code').name = `items[${index}][foam_code]`;
        tr.querySelector('.f-foam_alt').name = `items[${index}][foam_alt]`;
        tr.querySelector('.locked-foam-alt').name = `items[${index}][foam_alt]`;
        tr.querySelector('.f-qty_foam_alt').name = `items[${index}][qty_foam_alt]`;
        tr.querySelector('.locked-qty-foam-alt').name = `items[${index}][qty_foam_alt]`;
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
        tr.querySelector('.in-roll_alt').name = `items[${index}][roll_alt]`;
        tr.querySelector('.in-meter').name = `items[${index}][meter]`;
        tr.querySelector('.in-actual').name = `items[${index}][actual]`;
        tr.querySelector('.in-keterangan').name = `items[${index}][keterangan]`;
        tr.querySelector('.in-id').value = values.id ?? '';
        tr.querySelector('.in-wip').value = values.wip_code ?? '';
        tr.querySelector('.in-roll').value = values.roll ?? '';
        tr.querySelector('.in-roll_alt').value = values.roll_alt ?? 0;
        tr.querySelector('.in-meter').value = values.meter == null ? '' : String(Number(values.meter));
        tr.querySelector('.in-actual').value = values.actual ?? '';
        tr.querySelector('.in-keterangan').value = values.keterangan ?? '';
        tr.querySelector('.f-foam_code').value = values.foam_code ?? '';
        tr.querySelector('.f-foam_alt').value = values.foam_alt ?? '';
        tr.querySelector('.f-qty_foam_alt').value = values.qty_foam_alt ?? '';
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
        updateRegularMeter(addedRow);
        if (hasActivity) {
            const wipInput = addedRow.querySelector('.in-wip');
            wipInput.disabled = true;
            addedRow.querySelector('.locked-wip-code').name = `items[${index}][wip_code]`;
            addedRow.querySelector('.locked-wip-code').value = wipInput.value;
            addedRow.querySelector('.locked-wip-code').disabled = false;
            addedRow.querySelector('.btn-wip-picker').disabled = true;
            addedRow.querySelector('.btn-wip-picker').title = 'WIP Code tidak dapat diubah karena baris ini memiliki aktivitas.';
            addedRow.querySelector('.btn-remove').disabled = true;
            addedRow.querySelector('.btn-remove').title = 'Baris dengan aktivitas tidak dapat dihapus.';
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
            const qtyFoamAltInput = addedRow.querySelector('.f-qty_foam_alt');
            qtyFoamAltInput.disabled = true;
            addedRow.querySelector('.locked-qty-foam-alt').value = qtyFoamAltInput.value;
            addedRow.querySelector('.locked-qty-foam-alt').disabled = false;
            const scrimCodeInput = addedRow.querySelector('.f-scrim_code');
            scrimCodeInput.disabled = true;
            addedRow.querySelector('.locked-scrim-code').value = scrimCodeInput.value;
            addedRow.querySelector('.locked-scrim-code').disabled = false;
        } else {
            addedRow.querySelector('.locked-wip-code').disabled = true;
            addedRow.querySelector('.locked-type').disabled = true;
            addedRow.querySelector('.locked-foam-code').disabled = true;
            addedRow.querySelector('.locked-foam-alt').disabled = true;
            addedRow.querySelector('.locked-qty-foam').disabled = true;
            addedRow.querySelector('.locked-qty-foam-alt').disabled = true;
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
        const qtyFoamAlt = tr.querySelector('.f-qty_foam_alt');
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
            tr.querySelector('.locked-qty-foam-alt').value = qtyFoamAlt.value;
            tr.querySelector('.locked-scrim-code').value = scrimCode.value;
        }
        scrimCode.disabled = tr.dataset.hasActivity === 'true';
        foamAlt.disabled = tr.dataset.hasActivity === 'true';
        qtyFoamAlt.disabled = tr.dataset.hasActivity === 'true';
        roll.required = false;
        roll.min = '0';
        meter.required = isTrial;
        updateRegularMeter(tr);
    }

    function rowHasValues(tr) {
        const wip = tr.querySelector('.in-wip').value.trim();
        if (wip && wip !== 'TRIAL') {
            return true;
        }

        return Array.from(tr.querySelectorAll('input:not(.in-id):not(.in-wip):not(.in-roll_alt):not(.in-actual):not(.locked-type):not(.locked-foam-code):not(.locked-foam-alt)'))
            .some((field) => field.value.trim() !== '');
    }

    document.getElementById('add-row').addEventListener('click', () => {
        const addedRow = addRow();
        addedRow.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        addedRow.querySelector('.in-wip').focus();
    });
    rows.addEventListener('change', async (event) => {
        if (event.target.matches('.in-type')) {
            const tr = event.target.closest('tr');
            const typeInput = event.target;
            const previousType = tr.dataset.wipType;
            if (rowHasValues(tr)) {
                if (!window.Swal) {
                    typeInput.value = previousType;
                    console.error('SweetAlert2 tidak tersedia untuk konfirmasi perubahan tipe WIP.');
                    return;
                }
                if (tr.dataset.typeChangePending === 'true') return;

                tr.dataset.typeChangePending = 'true';
                typeInput.disabled = true;
                try {
                    const result = await window.Swal.fire({
                        icon: 'warning',
                        title: 'Ganti tipe WIP?',
                        text: 'Mengganti tipe akan mengosongkan baris ini. Lanjutkan?',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, ganti tipe',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#d92d20',
                        cancelButtonColor: '#667085',
                        reverseButtons: true,
                        focusCancel: true,
                        width: 'min(28rem, calc(100vw - 2rem))',
                        customClass: { popup: 'delete-confirm-popup' },
                    });
                    if (!result.isConfirmed) {
                        typeInput.value = previousType;
                        return;
                    }
                } catch (error) {
                    typeInput.value = previousType;
                    console.error('Gagal menampilkan konfirmasi perubahan tipe WIP.', error);
                    return;
                } finally {
                    delete tr.dataset.typeChangePending;
                    typeInput.disabled = false;
                }
            }
            resetRow(tr);
            tr.dataset.wipType = typeInput.value;
            applyRowType(tr);
            if (typeInput.value === 'TRIAL') {
                tr.querySelector('.in-wip').value = 'TRIAL';
            }
            return;
        }
        if (event.target.matches('.in-wip')) {
            fillRow(event.target.closest('tr'));
        }
    });
    rows.addEventListener('input', (event) => {
        if (event.target.matches('.in-roll, .f-qty_foam')) {
            updateRegularMeter(event.target.closest('tr'));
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
        oldItems.forEach((item) => addRow({ ...item, ...(activityById[item.id] || {}) }));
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