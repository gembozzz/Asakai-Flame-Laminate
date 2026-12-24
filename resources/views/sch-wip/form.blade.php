@extends('layouts.app')

@section('title', (isset($header) ? 'Buat Revisi Jadwal WIP' : 'Buat Jadwal WIP'))

@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div class="min-w-0">
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">
            {{ isset($header) ? 'Buat Revisi Jadwal WIP' : 'Buat Jadwal WIP' }}
        </h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ isset($header) ? 'Revisi disimpan sebagai riwayat baru tanpa mengubah revisi sebelumnya.' : 'Pilih tanggal dan shift, lalu tambahkan beberapa WIP.' }}
        </p>
        @if (isset($header))
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
            Sumber revisi: {{ $header->wip_id }} (Revisi {{ $header->revisi }}). Perubahan disimpan sebagai revisi baru.
        </p>
        @endif
    </div>
    <a href="{{ route('sch-wip.index') }}"
        class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
        Kembali ke Schedule
    </a>
</div>

<div class="min-w-0 rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
    <form method="POST"
        action="{{ isset($header) ? route('sch-wip.schedule.update', $header) : route('sch-wip.store') }}"
        id="schedule-form" data-enter-to-next>
        @csrf
        @if (isset($header))
        @method('PUT')
        @endif
        <div class="min-w-0 space-y-5 p-5 sm:p-6">
            <section
                class="rounded-xl border border-gray-200 bg-gray-50/70 p-4 dark:border-gray-800 dark:bg-gray-900/40">
                <h3 class="mb-4 text-sm font-semibold text-gray-800 dark:text-white/90">Informasi schedule</h3>
                <div class="flex flex-wrap items-end gap-4">
                    <div class="min-w-0 flex-1 basis-full sm:basis-64">
                        <label for="schedule_date"
                            class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Tanggal</label>
                        <input id="schedule_date" @if (!isset($header)) name="schedule_date" @endif type="date"
                            value="{{ isset($header) ? $header->schedule_date->toDateString() : old('schedule_date', now()->toDateString()) }}"
                            required @disabled(isset($header))
                            class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                        @if (isset($header))
                        <input type="hidden" name="schedule_date" value="{{ $header->schedule_date->toDateString() }}">
                        @endif
                        @error('schedule_date')
                        <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="min-w-0 flex-1 basis-full sm:basis-64">
                        @php($selectedShift = isset($header) ? ($header->shift ?? '') : old('shift', 'Shift 1'))
                        <span id="schedule-wip-shift-label"
                            class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Shift</span>
                        @if (isset($header))
                        <input id="shift" type="hidden" name="shift" value="{{ $header->shift }}">
                        @else
                        <select id="shift" name="shift" required class="sr-only" tabindex="-1" aria-hidden="true">
                            @if ($selectedShift && ! in_array($selectedShift, \App\Support\ScheduleShift::OPTIONS, true))
                            <option value="" selected disabled>Shift lama: {{ $selectedShift }}</option>
                            @else
                            <option value="" disabled @selected($selectedShift === '')>Pilih shift</option>
                            @endif
                            @foreach (\App\Support\ScheduleShift::OPTIONS as $shiftOption)
                            <option value="{{ $shiftOption }}" @selected($selectedShift === $shiftOption)>{{ $shiftOption }}</option>
                            @endforeach
                        </select>
                        @endif
                        <div data-shift-segment @class(['flex h-9 w-full items-center rounded-lg border border-gray-200 bg-gray-50 p-0.5 dark:border-gray-700 dark:bg-gray-800', 'cursor-not-allowed opacity-60' => isset($header)]) role="radiogroup" aria-labelledby="schedule-wip-shift-label">
                            <button type="button" data-shift-option="Shift 1" role="radio"
                                aria-checked="{{ $selectedShift === 'Shift 1' ? 'true' : 'false' }}"
                                tabindex="{{ $selectedShift === 'Shift 1' ? '0' : '-1' }}"
                                @disabled(isset($header))
                                class="inline-flex h-8 flex-1 items-center justify-center rounded-md px-3 text-xs font-medium text-gray-500 transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:text-gray-400 dark:hover:bg-white/5">
                                Shift 1
                            </button>
                            <button type="button" data-shift-option="Shift 2" role="radio"
                                aria-checked="{{ $selectedShift === 'Shift 2' ? 'true' : 'false' }}"
                                tabindex="{{ $selectedShift === 'Shift 2' ? '0' : '-1' }}"
                                @disabled(isset($header))
                                class="inline-flex h-8 flex-1 items-center justify-center rounded-md px-3 text-xs font-medium text-gray-500 transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:text-gray-400 dark:hover:bg-white/5">
                                Shift 2
                            </button>
                        </div>
                        @if (isset($header) && ! in_array($selectedShift, \App\Support\ScheduleShift::OPTIONS, true))
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            {{ $selectedShift !== '' ? $selectedShift : 'Tanpa shift (jadwal lama)' }}
                        </p>
                        @endif
                        @error('shift')
                        <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </section>

            @unless (isset($header))
            <section
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-gray-50/70 p-4 dark:border-gray-800 dark:bg-gray-900/40"
                aria-label="Import schedule dari file">
                <div>
                    <p class="text-sm font-medium text-gray-800 dark:text-white/90">Import Schedule</p>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Unduh template Schedule WIP dan isi mulai baris 9. Untuk REGULAR, isi WIP Code dan Roll;
                        untuk TRIAL, lengkapi spesifikasinya. Import akan menggantikan daftar WIP yang sedang diisi.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('sch-wip.import-template') }}"
                        class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                        Unduh Template
                    </a>
                    <input id="schedule-import-file" type="file" accept=".xlsx,.xls" class="sr-only"
                        aria-label="Pilih file Excel Schedule WIP untuk import">
                    <button type="button" id="import-schedule"
                        class="inline-flex items-center gap-2 rounded-lg bg-brand-500 px-3 py-2 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-60">
                        Import Excel
                    </button>
                </div>
            </section>
            @endunless

            <section class="min-w-0" aria-label="Daftar item WIP">
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2 px-1">
                    <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">Daftar WIP</h3>
                </div>
                <div class="schedule-wip-table-wrapper rounded-xl border border-gray-200 bg-gray-50/70 dark:border-gray-800 dark:bg-gray-900/40">
                    <table class="schedule-wip-table w-full text-left">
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
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Preview Stok</th>
                                <th class="px-3 py-3 text-xs font-medium text-gray-500">Keterangan</th>
                                <th class="sticky right-0 z-10 bg-gray-50 px-3 py-3 text-xs font-medium text-gray-500 dark:bg-gray-800/50">
                                    Aksi
                                </th>
                            </tr>
                        </thead>
                        <tbody id="rows" class="divide-y divide-gray-100 dark:divide-gray-800"></tbody>
                    </table>
                </div>
            </section>

            <section id="stock-preview-summary"
                class="rounded-xl border border-gray-200 bg-gray-50/70 px-4 py-3 text-sm text-gray-600 dark:border-gray-800 dark:bg-gray-900/40 dark:text-gray-300"
                aria-live="polite">
                Isi material dan jumlah untuk melihat simulasi stok. Preview tidak mengurangi atau memesan stok.
            </section>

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
    <tr data-wip-schedule-row>
        <td class="px-2 py-2 align-top">
            <input type="hidden" class="in-type" value="REGULAR">
            <input type="hidden" class="locked-type">
            <div class="inline-flex h-9 w-[136px] min-w-[136px] items-center rounded-lg border border-gray-200 bg-gray-50 p-0.5 dark:border-gray-700 dark:bg-gray-800"
                role="radiogroup" aria-label="Tipe WIP">
                <button type="button" data-wip-type="REGULAR" role="radio" aria-checked="true" tabindex="0"
                    title="WIP reguler: pilih dari Item Master"
                    class="inline-flex h-8 flex-1 items-center justify-center rounded-md px-2 text-xs font-medium text-gray-500 transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:text-gray-400 dark:hover:bg-white/5">
                    Reguler
                </button>
                <button type="button" data-wip-type="TRIAL" role="radio" aria-checked="false" tabindex="-1"
                    title="WIP trial: input material manual"
                    class="inline-flex h-8 flex-1 items-center justify-center rounded-md px-2 text-xs font-medium text-gray-500 transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-warning-500 dark:text-gray-400 dark:hover:bg-white/5">
                    Trial
                </button>
            </div>
        </td>
        <td class="px-2 py-2 align-top">
            <input type="hidden" class="in-id">
            <input type="hidden" class="locked-wip-code">
            <div class="flex items-center gap-1">
                <input type="text" aria-label="WIP Code"
                    class="in-wip h-9 w-36 rounded border border-gray-300 bg-transparent px-2 text-xs text-gray-800 dark:border-gray-700 dark:text-white/90"
                    placeholder="WIP Code" autocomplete="off">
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
        <td class="px-2 py-2 align-top">
            <input type="text" aria-label="Foam Code"
                class="f-foam_code h-9 w-36 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Foam Code" readonly>
            <input type="hidden" class="locked-foam-code">
            <p class="wip-field-error hidden mt-1 text-xs text-error-500" data-error-field="foam_code" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <label class="label-foam-alt sr-only" for="schedule-wip-foam-alt-template">Foam Alt</label>
            <input id="schedule-wip-foam-alt-template" type="text" maxlength="255" aria-label="Foam Alt"
                class="f-foam_alt h-9 w-32 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Foam Alt" readonly>
            <input type="hidden" class="locked-foam-alt">
            <input type="hidden" class="f-qty_foam_alt">
            <input type="hidden" class="locked-qty-foam-alt">
            <p class="foam-alt-error wip-field-error hidden mt-1 text-xs text-error-500" data-error-field="foam_alt" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input type="text" aria-label="Type Foam"
                class="f-type_foam h-9 w-24 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Type Foam" readonly>
            <input type="hidden" class="locked-type-foam">
            <p class="wip-field-error hidden mt-1 text-xs text-error-500" data-error-field="type_foam" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input type="text" aria-label="Qty Foam (m)"
                class="f-qty_foam h-9 w-16 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Qty" readonly>
            <input type="hidden" class="locked-qty-foam">
            <p class="wip-field-error hidden mt-1 text-xs text-error-500" data-error-field="qty_foam" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input type="text" aria-label="Width (mm)"
                class="f-width h-9 w-16 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Width" readonly>
            <p class="wip-field-error hidden mt-1 text-xs text-error-500" data-error-field="width" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input type="text" aria-label="Thickness (mm)"
                class="f-thickness h-9 w-20 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Thickness" readonly>
            <p class="wip-field-error hidden mt-1 text-xs text-error-500" data-error-field="thickness" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input type="text" maxlength="255" aria-label="Scrim Code" list="schedule-wip-scrim-code-options"
                class="f-scrim_code h-9 w-36 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Scrim Code" autocomplete="off" readonly>
            <input type="hidden" class="locked-scrim-code">
            <p class="scrim-code-error wip-field-error hidden mt-1 text-xs text-error-500" data-error-field="scrim_code" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input type="text" aria-label="Scrim"
                class="f-scrim h-9 w-24 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="Scrim" readonly>
            <p class="wip-field-error hidden mt-1 text-xs text-error-500" data-error-field="scrim" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input type="text" aria-label="Scrim Width"
                class="f-scrim_width h-9 w-20 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="S Width" readonly>
            <p class="wip-field-error hidden mt-1 text-xs text-error-500" data-error-field="scrim_width" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input type="text" aria-label="WIP FT"
                class="f-wip_ft h-9 w-20 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300"
                placeholder="WIP FT" readonly>
            <p class="wip-field-error hidden mt-1 text-xs text-error-500" data-error-field="wip_ft" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <label class="label-roll sr-only" for="schedule-wip-roll-template">Roll</label>
            <input id="schedule-wip-roll-template" type="number" min="0" step="1"
                class="in-roll h-9 w-16 rounded border border-gray-300 bg-transparent px-2 text-xs text-gray-800 dark:border-gray-700 dark:text-white/90"
                placeholder="Roll">
            <input type="hidden" class="in-roll_alt">
        </td>
        <td class="px-2 py-2 align-top">
            <label class="label-meter sr-only" for="schedule-wip-meter-template">Meter</label>
            <input id="schedule-wip-meter-template" type="number" min="0" step="any"
                class="in-meter h-9 w-20 rounded border border-gray-300 bg-transparent px-2 text-xs text-gray-800 dark:border-gray-700 dark:text-white/90"
                placeholder="Meter">
            <p class="meter-error hidden mt-1 text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <div class="stock-preview min-w-64 space-y-1 whitespace-nowrap text-xs text-gray-500 dark:text-gray-400">
                Lengkapi WIP dan kebutuhan
            </div>
        </td>
        <td class="px-2 py-2 align-top">
            <input type="text" aria-label="Keterangan"
                class="in-keterangan h-9 w-48 rounded border border-gray-300 bg-transparent px-2 text-xs text-gray-800 dark:border-gray-700 dark:text-white/90"
                placeholder="Keterangan">
            <input type="hidden" class="in-actual">
        </td>
        <td class="sticky right-0 bg-white px-2 py-2 align-top dark:bg-gray-900">
            <button type="button"
                class="btn-remove inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-error-500 p-0 text-sm font-medium text-white shadow-theme-xs transition hover:bg-error-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-error-500 disabled:cursor-not-allowed disabled:opacity-40"
                aria-label="Hapus baris WIP" title="Hapus baris">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true">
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
    <div class="modal-table-card wip-picker-table-wrap">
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
    const tableWrapper = document.querySelector('.schedule-wip-table-wrapper');
    const appHeader = document.querySelector('.content-area > header');
    const updateTableHeaderOffset = () => {
        if (tableWrapper && appHeader) {
            tableWrapper.style.setProperty('--schedule-wip-sticky-offset', `${appHeader.getBoundingClientRect().height}px`);
        }
    };
    updateTableHeaderOffset();
    window.addEventListener('resize', updateTableHeaderOffset);
    const template = document.getElementById('row-template');
    const pickerModal = document.getElementById('wip-picker-modal');
    const pickerTable = document.getElementById('wip-picker-table');
    document.body.appendChild(pickerModal);
    const oldItems = @json(old('items', $rowItems ?? []));
    const activityById = @json($activityById ?? []);
    const validationErrors = @json($errors->getMessages());
    const itemMasterUrl = @json(route('item-masters.show', ['wipCode' => '__WIP_CODE__']));
    const scrimSearchUrl = @json(route('sch-wip.scrim-search'));
    const stockPreviewUrl = @json(route('sch-wip.stock-preview'));
    const scheduleImportUrl = @json(isset($header) ? null : route('sch-wip.import'));
    const sourceHeaderId = @json(isset($header) ? $header->wip_id : null);
    const scrimCodeOptions = document.getElementById('schedule-wip-scrim-code-options');
    const stockPreviewSummary = document.getElementById('stock-preview-summary');
    const shiftInput = document.getElementById('shift');
    const shiftSegment = document.querySelector('[data-shift-segment]');
    let scrimSearchTimer = null;
    let scrimSearchVersion = 0;
    let stockPreviewTimer = null;
    let stockPreviewVersion = 0;
    let stockPreviewController = null;
    let activeWipInput = null;
    let nextIndex = 0;
    const detailErrorFields = [
        'foam_code', 'foam_alt', 'type_foam', 'qty_foam', 'width',
        'thickness', 'scrim_code', 'scrim', 'scrim_width', 'wip_ft',
    ];
    const detailErrorSelectors = {
        foam_code: '.f-foam_code',
        foam_alt: '.f-foam_alt',
        type_foam: '.f-type_foam',
        qty_foam: '.f-qty_foam',
        width: '.f-width',
        thickness: '.f-thickness',
        scrim_code: '.f-scrim_code',
        scrim: '.f-scrim',
        scrim_width: '.f-scrim_width',
        wip_ft: '.f-wip_ft',
    };
    function updateRowPresentation(row) {
        const foamCode = row.querySelector('.f-foam_code');
        const scrimCode = row.querySelector('.f-scrim_code');
        foamCode.title = foamCode.value;
        scrimCode.title = scrimCode.value;
    }

    function updateShiftSegment() {
        const buttons = [...shiftSegment.querySelectorAll('[data-shift-option]')];
        const activeButton = buttons.find((button) => button.dataset.shiftOption === shiftInput.value);
        buttons.forEach((button) => {
            const active = button === activeButton;
            button.setAttribute('aria-checked', String(active));
            button.tabIndex = active || (!activeButton && !button.disabled && button === buttons.find((candidate) => !candidate.disabled)) ? 0 : -1;
            button.classList.toggle('bg-brand-50', active);
            button.classList.toggle('text-brand-600', active);
            button.classList.toggle('dark:bg-brand-500/15', active);
            button.classList.toggle('dark:text-brand-400', active);
            button.classList.toggle('text-gray-500', !active);
            button.classList.toggle('dark:text-gray-400', !active);
        });
    }

    shiftSegment.addEventListener('click', (event) => {
        const button = event.target.closest('[data-shift-option]');
        if (!button || button.disabled) return;

        shiftInput.value = button.dataset.shiftOption;
        shiftInput.dispatchEvent(new Event('change', { bubbles: true }));
        updateShiftSegment();
    });
    shiftSegment.addEventListener('keydown', (event) => {
        const button = event.target.closest('[data-shift-option]');
        if (!button || button.disabled || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;

        event.preventDefault();
        const buttons = [...shiftSegment.querySelectorAll('[data-shift-option]:not(:disabled)')];
        const currentIndex = buttons.indexOf(button);
        const nextIndex = (currentIndex + (event.key === 'ArrowRight' ? 1 : -1) + buttons.length) % buttons.length;
        buttons[nextIndex].click();
        buttons[nextIndex].focus();
    });
    updateShiftSegment();
    shiftInput.addEventListener('invalid', () => shiftSegment.querySelector('[data-shift-option]:not(:disabled)')?.focus());

    function formatPreviewMeters(value) {
        return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(Number(value) || 0);
    }

    function showStockPreviewRow(tr, rowResult) {
        const container = tr.querySelector('.stock-preview');
        container.replaceChildren();

        [
            ['Foam', rowResult.foam],
            ['Scrim', rowResult.scrim],
        ].forEach(([label, material]) => {
            if (!material) return;
            const line = document.createElement('div');
            line.className = 'flex items-center gap-2';
            line.title = `${label}: tersedia ${formatPreviewMeters(material.total_available)} m · kebutuhan ${formatPreviewMeters(material.required)} m`;

            const name = document.createElement('span');
            name.className = 'w-10 shrink-0 font-medium text-gray-700 dark:text-gray-300';
            name.textContent = label;
            line.appendChild(name);

            if (Number(material.total_available) > 0) {
                const available = document.createElement('span');
                available.className = 'text-gray-600 dark:text-gray-400';
                available.textContent = `${formatPreviewMeters(material.total_available)} m`;
                line.appendChild(available);
            }

            if (material.is_short) {
                const shortage = document.createElement('span');
                shortage.className = 'inline-flex rounded-full bg-error-50 px-2 py-0.5 font-medium text-error-700 dark:bg-error-500/10 dark:text-error-400';
                shortage.textContent = `Kurang ${formatPreviewMeters(material.shortage)} m`;
                line.appendChild(shortage);
                line.title += ` · Kurang ${formatPreviewMeters(material.shortage)} m`;
            }

            container.appendChild(line);
        });

        if (!container.childElementCount) {
            container.textContent = 'Material belum dipilih';
        }
    }

    function scheduleStockPreview() {
        window.clearTimeout(stockPreviewTimer);
        stockPreviewVersion += 1;
        const version = stockPreviewVersion;
        stockPreviewController?.abort();

        const previewItems = [];
        rows.querySelectorAll('[data-wip-schedule-row]').forEach((tr) => {
            const type = tr.querySelector('.in-type').value;
            const foamCode = tr.querySelector('.f-foam_code').value.trim();
            const foamAlt = tr.querySelector('.f-foam_alt').value.trim();
            const scrimCode = tr.querySelector('.f-scrim_code').value.trim();
            const meter = tr.querySelector('.in-meter').value.trim();
            if (!meter || !Number.isFinite(Number(meter)) || (!foamCode && !foamAlt && !scrimCode)) {
                tr.querySelector('.stock-preview').textContent = 'Lengkapi WIP dan kebutuhan';
                return;
            }

            previewItems.push({
                row_key: tr.dataset.rowKey,
                wip_type: type,
                wip_code: tr.querySelector('.in-wip').value.trim(),
                foam_code: foamCode,
                foam_alt: foamAlt,
                qty_foam: tr.querySelector('.f-qty_foam').value.trim(),
                qty_foam_alt: tr.querySelector('.f-qty_foam_alt').value.trim(),
                roll: tr.querySelector('.in-roll').value.trim(),
                roll_alt: tr.querySelector('.in-roll_alt').value.trim() || '0',
                meter,
                scrim_code: scrimCode,
                scrim_width: tr.querySelector('.f-scrim_width').value.trim(),
            });
            tr.querySelector('.stock-preview').textContent = 'Menghitung stok...';
        });

        if (!previewItems.length) {
            stockPreviewSummary.textContent = 'Isi material dan jumlah untuk melihat simulasi stok. Preview tidak mengurangi atau memesan stok.';
            return;
        }

        stockPreviewSummary.textContent = 'Menghitung stok dan kebutuhan seluruh baris...';
        stockPreviewTimer = window.setTimeout(async () => {
            const controller = new AbortController();
            stockPreviewController = controller;
            try {
                const csrfToken = document.querySelector('#schedule-form input[name="_token"]')?.value;
                const response = await fetch(stockPreviewUrl, {
                    method: 'POST',
                    signal: controller.signal,
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken || '',
                    },
                    body: JSON.stringify({
                        schedule_date: document.getElementById('schedule_date').value,
                        shift: document.getElementById('shift').value,
                        source_header: sourceHeaderId,
                        items: previewItems,
                    }),
                });
                const result = await response.json();
                if (!response.ok) {
                    throw new Error(result.message || 'Preview stok gagal dimuat.');
                }
                if (version !== stockPreviewVersion) return;

                const rowsByKey = new Map(
                    Array.from(rows.querySelectorAll('[data-wip-schedule-row]')).map((tr) => [tr.dataset.rowKey, tr]),
                );
                result.rows.forEach((rowResult) => {
                    const tr = rowsByKey.get(rowResult.row_key);
                    if (tr) showStockPreviewRow(tr, rowResult);
                });

                const summary = result.summary;
                const shortageLabels = [];
                if (summary.foam_shortage_rows) shortageLabels.push(`Foam kurang ${summary.foam_shortage_rows} baris`);
                if (summary.scrim_shortage_rows) shortageLabels.push(`Scrim kurang ${summary.scrim_shortage_rows} baris`);
                stockPreviewSummary.textContent = shortageLabels.length
                    ? `Preview ${summary.checked_rows} baris: ${shortageLabels.join(' · ')}. Stok tidak dikurangi atau dipesan.`
                    : `Preview ${summary.checked_rows} baris: stok Foam dan Scrim mencukupi. Stok tidak dikurangi atau dipesan.`;
                stockPreviewSummary.classList.toggle('border-error-200', shortageLabels.length > 0);
                stockPreviewSummary.classList.toggle('text-error-700', shortageLabels.length > 0);
                stockPreviewSummary.classList.toggle('dark:border-error-500/40', shortageLabels.length > 0);
                stockPreviewSummary.classList.toggle('dark:text-error-400', shortageLabels.length > 0);
            } catch (error) {
                if (error.name === 'AbortError' || version !== stockPreviewVersion) return;
                stockPreviewSummary.textContent = error.message || 'Preview stok gagal dimuat.';
                stockPreviewSummary.classList.add('border-error-200', 'text-error-700', 'dark:border-error-500/40', 'dark:text-error-400');
                console.error(error);
            }
        }, 250);
    }

    function clearRow(tr) {
        tr.querySelectorAll('[class*="f-"]').forEach((field) => {
            field.value = '';
        });
        tr.querySelectorAll('.wip-field-error').forEach((errorElement) => {
            errorElement.textContent = '';
            errorElement.classList.add('hidden');
        });
        tr.querySelectorAll('[aria-invalid="true"]').forEach((field) => field.removeAttribute('aria-invalid'));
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

    function updateRegularMeter(tr, preserveMeter = false) {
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
        if (preserveMeter) {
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
            updateRowPresentation(tr);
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
            updateRowPresentation(tr);
        } catch (error) {
            if (input.value.trim() === code) {
                const errorMessage = error.message || 'Gagal mengambil detail item master.';
                input.setCustomValidity(errorMessage);
                input.title = errorMessage;
                updateRowPresentation(tr);
            }
        }
    }

    function addRow(values = {}) {
        const index = nextIndex++;
        const fragment = template.content.cloneNode(true);
        const tr = fragment.querySelector('[data-wip-schedule-row]');
        const rowType = values.wip_type === 'TRIAL' ? 'TRIAL' : 'REGULAR';
        const hasScans = Boolean(values.has_scans);
        const hasActivity = false;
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
        tr.dataset.rowKey = String(index);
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
        detailErrorFields.forEach((field) => {
            const message = (validationErrors[`items.${index}.${field}`] || [])[0];
            if (!message) return;

            const fieldInput = tr.querySelector(detailErrorSelectors[field]);
            fieldInput.setAttribute('aria-invalid', 'true');
            const errorElement = tr.querySelector(`[data-error-field="${field}"]`);
            if (errorElement) {
                errorElement.textContent = message;
                errorElement.classList.remove('hidden');
            }
        });

        rows.appendChild(fragment);
        const addedRow = rows.lastElementChild;
        const hasSavedMeter = Object.prototype.hasOwnProperty.call(values, 'meter');
        applyRowType(addedRow, hasSavedMeter);
        if (hasActivity) {
            const wipInput = addedRow.querySelector('.in-wip');
            wipInput.disabled = true;
            addedRow.querySelector('.locked-wip-code').name = `items[${index}][wip_code]`;
            addedRow.querySelector('.locked-wip-code').value = wipInput.value;
            addedRow.querySelector('.locked-wip-code').disabled = false;
            addedRow.querySelector('.btn-wip-picker').disabled = true;
            addedRow.querySelector('.btn-wip-picker').title = 'WIP Code tidak dapat diubah karena baris ini masih memiliki stok WIP aktif.';
            addedRow.querySelector('.btn-remove').disabled = true;
            addedRow.querySelector('.btn-remove').title = 'Baris dengan stok WIP aktif tidak dapat dihapus dari revisi.';
            const typeInput = addedRow.querySelector('.in-type');
            typeInput.disabled = true;
            syncWipTypeToggle(addedRow);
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
        } else if (!values.id && values.wip_code && !hasScans && !Object.prototype.hasOwnProperty.call(values, 'foam_alt')) {
            fillRow(addedRow).then(scheduleStockPreview);
        }

        scheduleStockPreview();
        return addedRow;
    }

    function applyRowType(tr, preserveMeter = false) {
        const typeInput = tr.querySelector('.in-type');
        const isTrial = typeInput.value === 'TRIAL';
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
        pickerButton.hidden = isTrial;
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
        updateRegularMeter(tr, preserveMeter);
        syncWipTypeToggle(tr);
        updateRowPresentation(tr);
    }

    function syncWipTypeToggle(tr) {
        const typeInput = tr.querySelector('.in-type');
        const isTrial = typeInput.value === 'TRIAL';

        tr.querySelectorAll('[data-wip-type]').forEach((button) => {
            const active = button.dataset.wipType === typeInput.value;
            button.setAttribute('aria-checked', String(active));
            button.tabIndex = active ? 0 : -1;
            button.disabled = typeInput.disabled;
            button.classList.toggle('text-gray-500', !active);
            button.classList.toggle('dark:text-gray-400', !active);
            button.classList.toggle('bg-brand-50', active && !isTrial);
            button.classList.toggle('text-brand-600', active && !isTrial);
            button.classList.toggle('dark:bg-brand-500/15', active && !isTrial);
            button.classList.toggle('dark:text-brand-400', active && !isTrial);
            button.classList.toggle('bg-warning-50', active && isTrial);
            button.classList.toggle('text-warning-700', active && isTrial);
            button.classList.toggle('dark:bg-warning-500/15', active && isTrial);
            button.classList.toggle('dark:text-warning-400', active && isTrial);
            button.classList.toggle('cursor-not-allowed', typeInput.disabled);
        });
    }

    function rowHasValues(tr) {
        const wip = tr.querySelector('.in-wip').value.trim();
        if (wip && wip !== 'TRIAL') {
            return true;
        }

        return Array.from(tr.querySelectorAll('input:not(.in-id):not(.in-type):not(.in-wip):not(.in-roll_alt):not(.in-actual):not(.locked-type):not(.locked-foam-code):not(.locked-foam-alt)'))
            .some((field) => field.value.trim() !== '');
    }

    const importButton = document.getElementById('import-schedule');
    const importFileInput = document.getElementById('schedule-import-file');
    if (importButton && importFileInput && scheduleImportUrl) {
        importButton.addEventListener('click', () => importFileInput.click());
        importFileInput.addEventListener('change', async () => {
            const file = importFileInput.files?.[0];
            if (!file) return;

            importButton.disabled = true;
            importButton.textContent = 'Mengimpor...';
            try {
                const hasRows = Array.from(rows.querySelectorAll('[data-wip-schedule-row]')).some(rowHasValues);
                if (hasRows) {
                    if (!window.Swal?.fire) {
                        throw new Error('Dialog konfirmasi tidak tersedia. Muat ulang halaman lalu coba kembali.');
                    }
                    const confirmation = await window.Swal.fire({
                        title: 'Ganti daftar WIP?',
                        text: 'Baris yang sudah diisi akan diganti dengan data dari file Excel.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, ganti',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#465fff',
                        cancelButtonColor: '#667085',
                        reverseButtons: true,
                    });
                    if (!confirmation.isConfirmed) return;
                }

                const formData = new FormData();
                formData.append('file', file);
                const csrfToken = document.querySelector('#schedule-form input[name="_token"]')?.value || '';
                const response = await fetch(scheduleImportUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: formData,
                });
                const result = await response.json();
                if (!response.ok) {
                    const messages = Object.values(result.errors || {}).flat();
                    throw new Error(messages.join('\n') || result.message || 'File Excel gagal diimpor.');
                }

                rows.replaceChildren();
                nextIndex = 0;
                result.items.forEach((item) => addRow(item));
                if (result.schedule_date) {
                    document.getElementById('schedule_date').value = result.schedule_date;
                }
                if (result.shift) {
                    shiftInput.value = result.shift;
                    shiftInput.dispatchEvent(new Event('change', { bubbles: true }));
                    updateShiftSegment();
                }
                if (!window.Swal?.fire) {
                    throw new Error('Data berhasil diimpor, tetapi dialog hasil tidak tersedia.');
                }
                await window.Swal.fire({
                    icon: 'success',
                    title: 'Import berhasil',
                    text: `${result.count} baris WIP berhasil dimuat. Periksa kembali data sebelum menyimpan jadwal.`,
                    confirmButtonText: 'Mengerti',
                });
            } catch (error) {
                if (window.Swal?.fire) {
                    await window.Swal.fire({
                        icon: 'error',
                        title: 'Import gagal',
                        text: error.message || 'File Excel gagal diimpor.',
                        confirmButtonText: 'Mengerti',
                    });
                } else {
                    window.AppAlerts.notify(error.message || 'File Excel gagal diimpor.', 'error');
                }
            } finally {
                importButton.disabled = false;
                importButton.textContent = 'Import Excel';
                importFileInput.value = '';
            }
        });
    }

    document.getElementById('add-row').addEventListener('click', () => {
        const addedRow = addRow();
        addedRow.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        addedRow.querySelector('.in-wip').focus();
    });
    rows.addEventListener('change', async (event) => {
        if (event.target.matches('.in-type')) {
            const tr = event.target.closest('[data-wip-schedule-row]');
            const typeInput = event.target;
            const previousType = tr.dataset.wipType;
            if (rowHasValues(tr)) {
                if (!window.Swal) {
                    typeInput.value = previousType;
                    syncWipTypeToggle(tr);
                    console.error('SweetAlert2 tidak tersedia untuk konfirmasi perubahan tipe WIP.');
                    return;
                }
                if (tr.dataset.typeChangePending === 'true') return;

                tr.dataset.typeChangePending = 'true';
                typeInput.disabled = true;
                syncWipTypeToggle(tr);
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
                    syncWipTypeToggle(tr);
                    tr.querySelector(`[data-wip-type="${typeInput.value}"]`).focus();
                }
            }
            resetRow(tr);
            tr.dataset.wipType = typeInput.value;
            applyRowType(tr);
            if (typeInput.value === 'TRIAL') {
                tr.querySelector('.in-wip').value = 'TRIAL';
            }
            scheduleStockPreview();
            return;
        }
        if (event.target.matches('.in-wip')) {
            fillRow(event.target.closest('[data-wip-schedule-row]')).then(scheduleStockPreview);
        }
    });
    rows.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-wip-type]');
        if (!button || button.disabled) return;

        const typeInput = button.closest('[data-wip-schedule-row]').querySelector('.in-type');
        if (typeInput.value === button.dataset.wipType) return;

        typeInput.value = button.dataset.wipType;
        typeInput.dispatchEvent(new Event('change', { bubbles: true }));
    });
    rows.addEventListener('keydown', (event) => {
        const button = event.target.closest('button[data-wip-type]');
        if (!button || button.disabled || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;

        event.preventDefault();
        const options = [...button.closest('[role="radiogroup"]').querySelectorAll('button[data-wip-type]')];
        const currentIndex = options.indexOf(button);
        const nextIndex = (currentIndex + (event.key === 'ArrowRight' ? 1 : -1) + options.length) % options.length;
        options[nextIndex].click();
        options[nextIndex].focus();
    });
    rows.addEventListener('input', (event) => {
        const row = event.target.closest('[data-wip-schedule-row]');
        if (event.target.matches('.in-roll, .f-qty_foam')) {
            updateRegularMeter(row);
        }
        if (event.target.matches('[aria-invalid="true"]')) {
            event.target.removeAttribute('aria-invalid');
            const fieldName = Object.entries(detailErrorSelectors)
                .find(([, selector]) => event.target.matches(selector))?.[0];
            const errorElement = fieldName ? row.querySelector(`[data-error-field="${fieldName}"]`) : null;
            if (errorElement) {
                errorElement.textContent = '';
                errorElement.classList.add('hidden');
            }
        }
        if (event.target.matches('.f-scrim_code')) {
            window.clearTimeout(scrimSearchTimer);
            const searchVersion = ++scrimSearchVersion;
            const input = event.target;
            const errorElement = row.querySelector('.scrim-code-error');
            input.setCustomValidity('');
            input.removeAttribute('title');
            errorElement.textContent = '';
            errorElement.classList.add('hidden');
            const query = event.target.value.trim();
            if (query.length === 0) {
                scrimCodeOptions.replaceChildren();
                updateRowPresentation(row);
                scheduleStockPreview();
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
        updateRowPresentation(row);
        scheduleStockPreview();
    });
    rows.addEventListener('click', (event) => {
        const pickerButton = event.target.closest('.btn-wip-picker');
        if (pickerButton) {
            activeWipInput = pickerButton.closest('[data-wip-schedule-row]').querySelector('.in-wip');
            pickerModal.classList.remove('hidden');
            pickerModal.classList.add('flex');
            document.body.classList.add('overflow-hidden');
            window.dispatchEvent(new Event('sch-wip:picker-shown'));
            window.dispatchEvent(new Event('sch-wip:open-picker'));
            return;
        }

        if (event.target.closest('.btn-remove')) {
            event.target.closest('[data-wip-schedule-row]').remove();
            scheduleStockPreview();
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
    rows.querySelectorAll('[data-wip-schedule-row]').forEach((row) => applyRowType(row));
    scheduleStockPreview();
})();
</script>
@endsection

@section('script')
<script>
    document.addEventListener('DOMContentLoaded', async () => {
        const errors = @json($errors->all());
        const warning = @json(session('stockWarning'));
        if (errors.length) {
            await window.Swal.fire({
                icon: 'error',
                title: 'Periksa kembali data Schedule WIP',
                text: errors.join('\n'),
                confirmButtonText: 'Mengerti',
            });
        }
        if (!warning) return;
        const content = document.createElement('div');
        content.className = 'mt-3 space-y-3 text-left';
        [
            { title: 'Foam', items: warning.foam || [], code: 'foam_code' },
            { title: 'Scrim', items: warning.scrim || [], code: 'scrim_code' },
        ].forEach((section) => {
            if (!section.items.length) return;
            const heading = document.createElement('h3');
            heading.className = 'font-semibold';
            heading.textContent = section.title;
            content.appendChild(heading);

            const list = document.createElement('ul');
            list.className = 'space-y-1';
            section.items.forEach((item) => {
                const entry = document.createElement('li');
                const code = item[section.code] || '-';
                const wipCode = item.wip_code || '-';
                entry.textContent = `${code} (${wipCode}) — ${item.label || '-'}`;
                list.appendChild(entry);
            });
            content.appendChild(list);
        });

        await window.Swal.fire({
            icon: 'warning',
            title: 'Jadwal tersimpan. Perubahan ini menyebabkan kekurangan stok',
            html: content,
            confirmButtonText: 'Mengerti',
        });
    });
</script>
@endsection