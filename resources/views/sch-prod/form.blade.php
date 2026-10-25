@extends('layouts.app')

@section('title', ($isRevision ? 'Revisi Schedule Produksi' : 'Buat Schedule Produksi').' | Asakai Flame Laminate')

@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">
            {{ $isRevision ? 'Buat Revisi Schedule Produksi' : 'Buat Schedule Produksi' }}
        </h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            @if ($isRevision)
            Revisi baru akan disimpan sebagai riwayat dan tidak menghapus revisi sebelumnya.
            @else
            Pilih Item Master untuk mengisi snapshot, lalu sesuaikan detail jadwal.
            @endif
        </p>
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
            Jam dihitung otomatis mulai 07:30. Durasi = Roll ÷ Speed (roll/jam) × 60, dengan jeda break, ishoma, dan
            JSU. Batas lembur 18:00.
        </p>
        @if ($isRevision)
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
            Sumber revisi: {{ $header->prod_id }} (Revisi {{ $header->revisi }})
        </p>
        @endif
    </div>
    <a href="{{ route('sch-prod') }}"
        class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
        Kembali ke Schedule
    </a>
</div>

<div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
    <form method="POST" action="{{ $isRevision ? route('sch-prod.update', $rowId) : route('sch-prod.store') }}"
        id="sch-prod-form">
        @csrf
        @if ($isRevision)
        @method('PUT')
        @endif
        <div class="space-y-5 p-5 sm:p-6">
            @if ($errors->any())
            <div class="rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400"
                role="alert">
                <p class="font-medium">Periksa kembali data Schedule Produksi.</p>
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
                            value="{{ old('schedule_date', $isRevision ? $header->schedule_date->toDateString() : now()->toDateString()) }}"
                            required
                            class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    </div>
                    <div class="min-w-0 flex-1 basis-full sm:basis-64">
                        <label for="shift"
                            class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Shift</label>
                        @php($selectedShift = old('shift', $isRevision ? $header->shift : ''))
                        <select id="shift" name="shift" required
                            class="h-11 w-full rounded-lg border border-gray-300 bg-white px-4 text-sm text-gray-800 shadow-theme-xs outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            @if ($selectedShift && !in_array($selectedShift, \App\Support\ScheduleShift::OPTIONS, true))
                            <option value="" selected disabled>Shift lama: {{ $selectedShift }} — pilih Shift 1 atau
                                Shift 2</option>
                            @else
                            <option value="" disabled @selected($selectedShift==='' )>Pilih shift</option>
                            @endif
                            @foreach (\App\Support\ScheduleShift::OPTIONS as $shiftOption)
                            <option value="{{ $shiftOption }}" @selected($selectedShift===$shiftOption)>{{ $shiftOption
                                }}</option>
                            @endforeach
                        </select>
                        @error('shift')
                        <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                        @enderror
                    </div>
                    @if ($isRevision)
                    <div class="min-w-0 flex-1 basis-full sm:basis-64">
                        <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Revisi
                            berikutnya</label>
                        <div
                            class="flex h-11 items-center rounded-lg border border-gray-200 bg-gray-50 px-4 text-sm text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                            Dibuat otomatis saat disimpan
                        </div>
                    </div>
                    @endif
                    <button id="add-sch-prod-row" type="button"
                        class="ml-auto inline-flex items-center gap-2 rounded-lg border border-brand-500 px-4 py-2 text-sm font-medium text-brand-500 transition hover:bg-brand-50 dark:hover:bg-brand-500/10">
                        <span aria-hidden="true">+</span> Tambah Baris
                    </button>
                </div>
            </section>

            <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-800">
                <table class="w-full min-w-[2600px] text-left">
                    <thead class="bg-gray-50 dark:bg-gray-800/50">
                        <tr class="border-b border-gray-100 dark:border-gray-800">
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Start</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Finish</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">No. ID</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">No. Set</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Customer</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Model</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Fabric Code</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Fabric</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Color</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">FT</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Foam</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Size Foam</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Tricot</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">WIP Code</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Foam Code</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Foam Alt</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Scrim Code</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Qty/Roll</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Speed</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Meter</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Roll</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Remark</th>
                            <th
                                class="sticky right-0 bg-gray-50 px-3 py-3 text-xs font-medium text-gray-500 dark:bg-gray-800/50">
                                Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="sch-prod-rows" class="divide-y divide-gray-100 dark:divide-gray-800" aria-live="polite">
                    </tbody>
                </table>
            </div>
            <p id="item-master-error" class="hidden text-sm text-error-500" role="alert"></p>
            <p id="sch-prod-time-warning"
                class="hidden rounded-lg border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-700 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-400"
                role="status"></p>
            <p class="text-xs text-gray-500 dark:text-gray-400">WIP Code boleh dikosongkan. Baris tanpa WIP Code tidak
                dibuat pada Schedule Join WIP.</p>
            <div class="flex justify-end">
                <button type="submit"
                    class="inline-flex items-center justify-center rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-600">
                    {{ $isRevision ? 'Simpan Revisi' : 'Simpan Schedule' }}
                </button>
            </div>
        </div>
    </form>
</div>

<template id="sch-prod-table-row-template">
    <tr class="sch-prod-row">
        <td class="px-2 py-2 align-top">
            <input data-field="start_time" type="time" readonly
                class="h-9 w-20 rounded border border-gray-300 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
            <p data-error-for="start_time" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="finish_time" type="time" readonly
                class="h-9 w-20 rounded border border-gray-300 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
            <span data-time-status class="block text-[10px] text-warning-600 dark:text-warning-400"></span>
            <p data-error-for="finish_time" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <div class="flex items-center gap-1">
                <input data-field="id_barang" type="text" readonly required
                    class="h-9 w-16 rounded border border-gray-300 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                    placeholder="Pilih ID">
                <button type="button"
                    class="btn-item-master-picker inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-gray-300 bg-white text-gray-600 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800"
                    aria-label="Pilih No. ID">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="10.8" cy="10.8" r="6.3" stroke="currentColor" stroke-width="1.8" />
                        <path d="m15.5 15.5 4.2 4.2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                </button>
            </div>
            <p data-error-for="id_barang" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="no_setting" type="text" readonly
                class="h-9 w-12 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Sett">
            <p data-error-for="no_setting" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="customer" readonly
                class="h-9 w-40 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Customer">
            <p data-error-for="customer" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="model" readonly
                class="h-9 w-28 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Model">
            <p data-error-for="model" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="fabric_code" maxlength="255" readonly
                class="h-9 w-28 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Fabric Code">
            <p data-error-for="fabric_code" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="fabric" readonly
                class="h-9 w-32 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Fabric">
            <p data-error-for="fabric" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="color" readonly
                class="h-9 w-28 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Color">
            <p data-error-for="color" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="ft" readonly
                class="h-9 w-8 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="FT">
            <p data-error-for="ft" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="foam" readonly
                class="h-9 w-20 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Foam">
            <p data-error-for="foam" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="size_foam" readonly
                class="h-9 w-12 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Size">
            <p data-error-for="size_foam" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="tricot" readonly
                class="h-9 w-16 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Tricot">
            <p data-error-for="tricot" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="wip_code" maxlength="255" readonly
                class="h-9 w-16 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="WIP Code">
            <p data-error-for="wip_code" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="foam_code" readonly
                class="h-9 w-32 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Foam Code">
            <p data-error-for="foam_code" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="foam_alt" readonly
                class="h-9 w-28 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Foam Alt">
            <p data-error-for="foam_alt" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="scrim_code" readonly
                class="h-9 w-20 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Scrim Code">
            <p data-error-for="scrim_code" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="qty_roll" type="text" min="0" step="0.01" readonly
                class="h-9 w-12 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Qty">
            <p data-error-for="qty_roll" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="speed" type="text" min="0" step="0.01" readonly
                class="h-9 w-12 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Spd">
            <p data-error-for="speed" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="meter" type="number" min="0" step="0.01"
                class="h-9 w-16 rounded border border-gray-300 bg-transparent px-2 text-xs dark:border-gray-700 dark:text-white/90"
                placeholder="Meter">
            <p data-error-for="meter" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="roll" type="text" min="0" step="1" readonly
                class="h-9 w-16 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="R">
            <p data-error-for="roll" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="remark" maxlength="5000"
                class="h-9 w-32 rounded border border-gray-300 bg-transparent px-2 text-xs dark:border-gray-700 dark:text-white/90">
            <p data-error-for="remark" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="sticky right-0 bg-white px-2 py-2 dark:bg-gray-900">
            <div class="flex min-w-20 flex-col items-center gap-2">
                <span data-locked-badge
                    class="hidden rounded-full bg-warning-50 px-2 py-1 text-xs font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">Terkunci</span>
                <button type="button"
                    class="remove-sch-prod-row bg-error-500 shadow-theme-xs hover:bg-error-600 inline-flex items-center gap-2 rounded-lg px-2.5 py-2 text-sm font-medium text-white transition">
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
            </div>
        </td>
    </tr>
</template>

<x-schedule-picker-modal modal-id="item-master-picker-modal" title-id="item-master-picker-title"
    title="Daftar Item Master" subtitle="Pilih No. ID untuk baris jadwal ini." error-id="item-master-picker-error"
    error-message="" close-button-class="btn-close-item-master-picker" panel-class="max-w-7xl">
    <div class="overflow-x-auto">
        <table id="item-master-picker-table" class="display w-full text-left"
            data-item-master-list-url="{{ route('sch-prod.item-masters') }}">
            <thead>
                <tr>
                    <th>No. ID</th>
                    <th>Customer</th>
                    <th>Model</th>
                    <th>Fabric Code</th>
                    <th>Fabric</th>
                    <th>Color</th>
                    <th>WIP Code</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</x-schedule-picker-modal>

<script>
    (() => {
    const rows = document.getElementById('sch-prod-rows');
    const template = document.getElementById('sch-prod-table-row-template');
    const itemMasterUrl = @json(route('sch-prod.item-master', ['idBarang' => '__ID__']));
    const initialItems = @json($isRevision ? $initialItems : old('items', $initialItems));
    const initialItemErrorIndexes = @json(array_keys(old('items', $initialItems)));
    const validationErrors = @json($errors->getMessages());
    const error = document.getElementById('item-master-error');
    const itemMasterPicker = document.getElementById('item-master-picker-modal');
    const timeWarning = document.getElementById('sch-prod-time-warning');
    const lockedFields = ['id_barang', 'no_setting', 'customer', 'model', 'fabric_code', 'fabric', 'color', 'ft', 'foam', 'size_foam', 'tricot', 'wip_code', 'foam_code', 'foam_alt', 'scrim_code', 'qty_roll', 'speed'];
    let nextIndex = 0;
    const breaks = [[600, 625], [725, 800], [960, 985]];

    function addRow(item = {}, errorIndex = nextIndex) {
        const row = template.content.firstElementChild.cloneNode(true);
        const index = nextIndex++;
        row.querySelector('[data-locked-badge]').classList.toggle('hidden', !item.wip_locked);
        row.querySelectorAll('[data-field]').forEach((input) => {
            const field = input.dataset.field;
            input.name = `items[${index}][${field}]`;
            input.value = item[field] ?? '';
            const fieldError = row.querySelector(`[data-error-for="${field}"]`);
            const messages = validationErrors[`items.${errorIndex}.${field}`] ?? [];
            if (fieldError && messages.length) {
                fieldError.textContent = messages[0];
                fieldError.classList.remove('hidden');
                input.setAttribute('aria-invalid', 'true');
            }
            if (item.wip_locked && lockedFields.includes(field)) {
                input.disabled = true;
                input.title = 'Tidak dapat diubah karena Schedule Join WIP sudah memiliki aktivitas.';
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = input.name;
                hidden.value = input.value;
                input.closest('td').appendChild(hidden);
            }
        });
        const pickerButton = row.querySelector('.btn-item-master-picker');
        if (item.wip_locked) {
            pickerButton.disabled = true;
            pickerButton.title = 'No. ID tidak dapat diubah karena Schedule Join WIP sudah memiliki aktivitas.';
            pickerButton.classList.add('cursor-not-allowed', 'opacity-50');
        }
        rows.appendChild(row);
        updateRowActions();
        return row;
    }

    function updateRowActions() {
        const cards = [...rows.querySelectorAll('.sch-prod-row')];
        cards.forEach((row) => {
            row.querySelector('.remove-sch-prod-row').disabled = cards.length <= 1;
        });
    }

    function recalculateRoll(row) {
        const meterValue = row.querySelector('[data-field="meter"]').value;
        const meter = Number(meterValue);
        const quantity = Number(row.querySelector('[data-field="qty_roll"]').value);
        const roll = row.querySelector('[data-field="roll"]');
        if (meterValue !== '' && meter > 0 && quantity > 0) {
            roll.value = Math.ceil(meter / quantity);
        } else {
            roll.value = '';
        }
    }

    function movePastBreak(minute) {
        const pause = breaks.find(([start, end]) => minute >= start && minute < end);
        return pause ? pause[1] : minute;
    }

    function formatTime(minute) {
        return `${String(Math.floor(minute / 60)).padStart(2, '0')}:${String(minute % 60).padStart(2, '0')}`;
    }

    function recalculateSchedule() {
        let cursor = 450;
        let blockedStatus = '';
        let rescheduleRows = 0;

        rows.querySelectorAll('.sch-prod-row').forEach((row) => {
            const startInput = row.querySelector('[data-field="start_time"]');
            const finishInput = row.querySelector('[data-field="finish_time"]');
            const status = row.querySelector('[data-time-status]');
            const roll = Number(row.querySelector('[data-field="roll"]').value);
            const speed = Number(row.querySelector('[data-field="speed"]').value);
            startInput.value = '';
            finishInput.value = '';
            status.textContent = '';

            if (blockedStatus) {
                if (blockedStatus === 'needs_reschedule') {
                    status.textContent = 'Perlu penjadwalan ulang';
                    rescheduleRows += 1;
                }
                return;
            }

            if (!Number.isFinite(roll) || roll < 1 || !Number.isFinite(speed) || speed <= 0) {
                blockedStatus = 'incomplete';
                return;
            }

            cursor = movePastBreak(cursor);
            if (cursor >= 1080) {
                blockedStatus = 'needs_reschedule';
                status.textContent = 'Perlu penjadwalan ulang';
                rescheduleRows += 1;
                return;
            }

            const start = cursor;
            let remaining = Math.ceil((roll / speed) * 60);
            while (remaining > 0 && cursor < 1080) {
                cursor = movePastBreak(cursor);
                if (cursor >= 1080) break;
                const nextBreak = breaks.find(([breakStart]) => breakStart > cursor);
                const limit = nextBreak ? nextBreak[0] : 1080;
                const worked = Math.min(remaining, limit - cursor, 1080 - cursor);
                cursor += worked;
                remaining -= worked;
            }

            startInput.value = formatTime(start);
            if (remaining > 0) {
                blockedStatus = 'needs_reschedule';
                status.textContent = 'Perlu penjadwalan ulang';
                rescheduleRows += 1;
                return;
            }

            finishInput.value = formatTime(cursor);
        });

        const warnings = [];
        if (rescheduleRows > 0) {
            warnings.push(`${rescheduleRows} baris melewati kapasitas sampai 18:00 dan perlu penjadwalan ulang.`);
        }
        timeWarning.textContent = warnings.join(' ');
        timeWarning.classList.toggle('hidden', warnings.length === 0);
        updateRowActions();
    }

    async function loadItem(row) {
        const id = row.querySelector('[data-field="id_barang"]').value.trim();
        if (!id) return;
        const lookupVersion = Number(row.dataset.lookupVersion || 0) + 1;
        row.dataset.lookupVersion = String(lookupVersion);
        error.classList.add('hidden');
        try {
            const response = await fetch(itemMasterUrl.replace('__ID__', encodeURIComponent(id)), {
                headers: { Accept: 'application/json' },
            });
            if (Number(row.dataset.lookupVersion) !== lookupVersion) return;
            if (!response.ok) throw new Error('Item Master gagal dimuat.');
            const item = await response.json();
            if (Number(row.dataset.lookupVersion) !== lookupVersion) return;
            row.querySelectorAll('[data-field]').forEach((input) => {
                if (!input.disabled && input.dataset.field !== 'id_barang' && input.dataset.field !== 'meter' && input.dataset.field !== 'roll' && item[input.dataset.field] !== undefined) {
                    input.value = item[input.dataset.field] ?? '';
                }
            });
            recalculateRoll(row);
            recalculateSchedule();
        } catch (exception) {
            if (Number(row.dataset.lookupVersion) !== lookupVersion) return;
            error.textContent = exception.message || 'Item Master gagal dimuat.';
            error.classList.remove('hidden');
        }
    }

    document.body.appendChild(itemMasterPicker);
    let activeItemRow = null;

    function closeItemMasterPicker() {
        itemMasterPicker.classList.add('hidden');
        itemMasterPicker.classList.remove('flex');
        document.body.classList.remove('overflow-hidden');
        activeItemRow?.querySelector('[data-field="id_barang"]')?.focus();
        activeItemRow = null;
    }

    rows.addEventListener('click', (event) => {
        const button = event.target.closest('.btn-item-master-picker');
        if (!button || button.disabled) {
            return;
        }

        activeItemRow = button.closest('.sch-prod-row');
        itemMasterPicker.classList.remove('hidden');
        itemMasterPicker.classList.add('flex');
        document.body.classList.add('overflow-hidden');
        window.dispatchEvent(new Event('sch-prod:item-master-picker-open'));
    });

    itemMasterPicker.addEventListener('click', (event) => {
        if (event.target === itemMasterPicker || event.target.closest('.btn-close-item-master-picker')) {
            closeItemMasterPicker();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !itemMasterPicker.classList.contains('hidden')) {
            closeItemMasterPicker();
        }
    });

    window.addEventListener('sch-prod:item-master-selected', (event) => {
        if (!activeItemRow) {
            return;
        }

        activeItemRow.querySelector('[data-field="id_barang"]').value = event.detail.id_barang;
        loadItem(activeItemRow);
        closeItemMasterPicker();
    });

    document.getElementById('add-sch-prod-row').addEventListener('click', () => {
        addRow();
        recalculateSchedule();
    });
    rows.addEventListener('change', (event) => {
        if (event.target.matches('[data-field="id_barang"]')) loadItem(event.target.closest('.sch-prod-row'));
    });
    rows.addEventListener('input', (event) => {
        const row = event.target.closest('.sch-prod-row');
        if (event.target.matches('[data-field="meter"], [data-field="qty_roll"]')) recalculateRoll(row);
        if (event.target.matches('[data-field="meter"], [data-field="qty_roll"], [data-field="roll"], [data-field="speed"]')) recalculateSchedule();
    });
    rows.addEventListener('click', (event) => {
        const button = event.target.closest('.remove-sch-prod-row');
        if (button && !button.disabled) {
            const card = button.closest('.sch-prod-row');
            const hasValues = [...card.querySelectorAll('[data-field]')].some((input) => input.value.trim() !== '');
            if (hasValues && !window.confirm('Hapus baris schedule yang sudah terisi?')) return;
            card.remove();
            recalculateSchedule();
        }
    });

    if (Array.isArray(initialItems) && initialItems.length) {
        initialItems.forEach((item, index) => addRow(item, initialItemErrorIndexes[index] ?? index));
    } else if (initialItems && typeof initialItems === 'object' && Object.keys(initialItems).length) {
        Object.entries(initialItems).forEach(([index, item]) => addRow(item, index));
    } else {
        addRow();
    }
    rows.querySelectorAll('.sch-prod-row').forEach((row) => recalculateRoll(row));
    recalculateSchedule();
})();
</script>
@endsection