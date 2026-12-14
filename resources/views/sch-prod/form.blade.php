@extends('layouts.app')

@section('title', ($isRevision ? 'Revisi Schedule Produksi' : 'Buat Schedule Produksi'))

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
        @if ($isRevision)
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
            Sumber revisi: {{ $header->prod_id }} (Revisi {{ $header->revisi }})
        </p>
        @if (($pendingUrgentCount ?? 0) > 0)
        <p class="mt-2 inline-flex rounded-lg border border-warning-200 bg-warning-50 px-3 py-1.5 text-xs font-semibold text-warning-700 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-300">
            {{ $pendingUrgentCount }} item urgent dari Join Fabric menunggu direvisi oleh PPIC.
        </p>
        @endif
        @endif
    </div>
    <a href="{{ route('sch-prod') }}"
        class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
        Kembali ke Schedule
    </a>
</div>

<div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
    <form method="POST" action="{{ $isRevision ? route('sch-prod.update', $rowId) : route('sch-prod.store') }}"
        id="sch-prod-form" data-stock-impact-url="{{ route('sch-prod.stock-impact-preview') }}"
        data-import-url="{{ route('sch-prod.import') }}"
        data-carryover-url="{{ route('sch-prod.carryover-preview') }}"
        data-source-prod-id="{{ $isRevision ? $header->prod_id : '' }}">
        @csrf
        <input type="hidden" name="_items_payload" value="">
        @if ($isRevision)
        @method('PUT')
        <input type="hidden" name="base_revision" value="{{ old('base_revision', $header->revisi) }}">
        <input type="hidden" name="base_schedule_version"
            value="{{ old('base_schedule_version', $header->schedule_version) }}">
        @endif
        <div class="space-y-5 p-5 sm:p-6">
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
                        @php($shiftMode = $isRevision
                            ? ($header->schedule_mode ?? ($scheduleConfiguration['mode'] ?? 'two-shift'))
                            : ($scheduleConfiguration['mode'] ?? 'two-shift'))
                        @php($selectedShift = old('shift', $isRevision ? $header->shift : 'Shift 1'))
                        @php($selectedShift = $shiftMode === 'one-shift' ? 'Shift 1' : $selectedShift)
                        @php($overtimeStart = $shiftMode === 'one-shift'
                            ? config('sch_prod.modes.one-shift.overtime_start', '16:00')
                            : old(
                                'overtime_start',
                                $isRevision
                                    ? substr((string) ($header->overtime_start ?? config('sch_prod.shifts.Shift 2.overtime_start')), 0, 5)
                                    : config('sch_prod.shifts.Shift 2.overtime_start'),
                            ))
                        @php($overtimeEnd = old(
                            'overtime_end',
                            $isRevision
                                ? substr((string) ($header->overtime_end ?? config(
                                    $shiftMode === 'one-shift'
                                        ? 'sch_prod.modes.one-shift.overtime_end'
                                        : 'sch_prod.shifts.Shift 2.overtime_end'
                                )), 0, 5)
                                : config($shiftMode === 'one-shift'
                                    ? 'sch_prod.modes.one-shift.overtime_end'
                                    : 'sch_prod.shifts.Shift 2.overtime_end'),
                        ))
                        <input id="schedule_mode" name="schedule_mode" type="hidden" value="{{ $shiftMode }}">
                        <span id="sch-prod-shift-label"
                            class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Shift</span>
                        <select id="shift" name="shift" required class="sr-only" tabindex="-1" aria-hidden="true">
                            @if ($selectedShift && ! in_array($selectedShift, \App\Support\ScheduleShift::OPTIONS, true))
                            <option value="" selected disabled>Shift lama: {{ $selectedShift }} — pilih Shift 1 atau Shift 2</option>
                            @else
                            <option value="" disabled @selected($selectedShift === '')>Pilih shift</option>
                            @endif
                            @foreach (\App\Support\ScheduleShift::OPTIONS as $shiftOption)
                            <option value="{{ $shiftOption }}" @selected($selectedShift === $shiftOption)>{{ $shiftOption }}</option>
                            @endforeach
                        </select>
                        <div class="flex h-9 w-full items-center rounded-lg border border-gray-200 bg-gray-50 p-0.5 dark:border-gray-700 dark:bg-gray-800"
                            role="radiogroup" aria-labelledby="sch-prod-shift-label" data-shift-segment>
                            <button type="button" data-shift-option="Shift 1" role="radio"
                                aria-checked="{{ $selectedShift === 'Shift 1' ? 'true' : 'false' }}"
                                tabindex="{{ $selectedShift === 'Shift 1' ? '0' : '-1' }}"
                                class="inline-flex h-8 flex-1 items-center justify-center rounded-md px-3 text-xs font-medium text-gray-500 transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:text-gray-400 dark:hover:bg-white/5">
                                Shift 1
                            </button>
                            <button type="button" data-shift-option="Shift 2" role="radio"
                                aria-checked="{{ $selectedShift === 'Shift 2' ? 'true' : 'false' }}"
                                tabindex="{{ $selectedShift === 'Shift 2' ? '0' : '-1' }}"
                                class="{{ $shiftMode === 'one-shift' ? 'hidden' : '' }} inline-flex h-8 flex-1 items-center justify-center rounded-md px-3 text-xs font-medium text-gray-500 transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:text-gray-400 dark:hover:bg-white/5">
                                Shift 2
                            </button>
                        </div>
                        @if ($selectedShift && ! in_array($selectedShift, \App\Support\ScheduleShift::OPTIONS, true))
                        <p class="mt-1 text-xs text-warning-600 dark:text-warning-400">
                            Shift lama: {{ $selectedShift }} — pilih Shift 1 atau Shift 2
                        </p>
                        @endif
                        @error('shift')
                        <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                        @enderror
                    </div>
                    <div data-overtime-window
                        class="{{ $shiftMode === 'two-shift' && $selectedShift === 'Shift 2' ? '' : 'hidden' }} mt-4 grid basis-full gap-4 sm:grid-cols-2">
                        <div data-overtime-start-field>
                            <label for="overtime_start"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Mulai overtime Shift 2</label>
                            <input id="overtime_start" name="overtime_start" type="time"
                                value="{{ $overtimeStart }}" data-overtime-start
                                {{ $shiftMode === 'two-shift' && $selectedShift === 'Shift 2' ? 'required' : '' }}
                                {{ $shiftMode !== 'two-shift' || $selectedShift !== 'Shift 2' ? 'disabled' : '' }}
                                class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            @error('overtime_start')
                            <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="overtime_end"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Selesai overtime Shift 2</label>
                            <input id="overtime_end" name="overtime_end" type="text"
                                value="{{ $overtimeEnd }}" data-overtime-end
                                inputmode="numeric" pattern="(?:[01][0-9]|2[0-3]):[0-5][0-9]|24:00"
                                {{ $shiftMode === 'two-shift' && $selectedShift === 'Shift 2' ? 'required' : '' }}
                                {{ $shiftMode !== 'two-shift' || $selectedShift !== 'Shift 2' ? 'disabled' : '' }}
                                class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            @error('overtime_end')
                            <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                            @enderror
                        </div>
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
                    <div class="min-w-0 flex-1 basis-full">
                        <label for="revision_reason"
                            class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Alasan
                            revisi</label>
                        <input id="revision_reason" name="revision_reason" type="text" maxlength="1000"
                            value="{{ old('revision_reason', $header->revision_reason ?? '') }}"
                            placeholder="Jelaskan alasan perubahan schedule"
                            class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                        @error('revision_reason')
                        <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                        @enderror
                    </div>
                    @endif
                </div>
            </section>

            @if ($isRevision)
            <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-brand-200 bg-brand-50/60 p-4 dark:border-brand-500/30 dark:bg-brand-500/5"
                aria-label="Ambil sisa schedule kemarin">
                <div>
                    <p class="text-sm font-medium text-gray-800 dark:text-white/90">Sisa schedule kemarin</p>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Tambahkan item yang belum selesai di awal schedule. Roll sisa dihitung dari scan produksi yang masih aktif.
                    </p>
                    <p id="sch-prod-carryover-status" class="mt-1 hidden whitespace-pre-line text-xs" role="status" aria-live="polite"></p>
                </div>
                <button id="sch-prod-carryover-button" type="button"
                    class="inline-flex items-center gap-2 rounded-lg border border-brand-300 bg-white px-3 py-2 text-sm font-medium text-brand-700 transition hover:bg-brand-50 disabled:cursor-not-allowed disabled:opacity-60 dark:border-brand-500/40 dark:bg-gray-900 dark:text-brand-300">
                    Ambil Sisa Kemarin
                </button>
            </section>
            @endif

            <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-gray-50/70 p-4 dark:border-gray-800 dark:bg-gray-900/40"
                aria-label="Import schedule dari file">
                <div>
                    <p class="text-sm font-medium text-gray-800 dark:text-white/90">Import Schedule</p>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Gunakan file Excel Schedule Production seperti hasil Unduh Excel. Isi tabel mulai baris 7;
                        data regular dilengkapi dari Item Master, sedangkan baris break dilewati. Import menggantikan
                        baris form dan dapat ditinjau sebelum disimpan. Tanggal dan shift mengikuti pilihan di atas.
                    </p>
                    <p id="sch-prod-import-status" class="mt-1 hidden whitespace-pre-line text-xs" role="status" aria-live="polite"></p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('sch-prod.import-template') }}"
                        class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                        Unduh Template
                    </a>
                    <input id="sch-prod-import-file" type="file" accept=".xlsx,.xls" class="sr-only"
                        aria-label="Pilih file Excel Schedule Production untuk import">
                    <button id="sch-prod-import-button" type="button"
                        class="inline-flex items-center gap-2 rounded-lg bg-brand-500 px-3 py-2 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-60">
                        Import Excel
                    </button>
                </div>
            </section>

            <div class="sch-prod-edit-table-wrapper rounded-xl border border-gray-200 dark:border-gray-800">
                <table class="sch-prod-edit-table w-full text-left">
                    <thead class="bg-gray-50 dark:bg-gray-800">
                        <tr class="border-b border-gray-100 dark:border-gray-800">
                            <th
                                class="sticky left-0 z-30 border-r border-gray-200 bg-gray-50 px-2 py-3 text-center text-xs font-medium text-gray-500 dark:border-gray-700 dark:bg-gray-800">
                                No Urut</th>
                            <th class="px-3 py-3 text-center text-xs font-medium text-gray-500">Start</th>
                            <th class="px-3 py-3 text-center text-xs font-medium text-gray-500">Finish</th>
                            <th class="w-[136px] min-w-[136px] px-3 py-3 text-center text-xs font-medium text-gray-500">
                                Prod Type</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">No. ID</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">No. Set</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Customer</th>
                            <th class="hidden px-3 py-3 text-xs font-medium text-gray-500">Model</th>
                            <th class="hidden px-3 py-3 text-xs font-medium text-gray-500">Fabric Code</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Fabric</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Color</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">FT</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Foam</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Size Foam</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Tricot</th>
                            <th class="hidden px-3 py-3 text-xs font-medium text-gray-500">WIP Code</th>
                            <th class="hidden px-3 py-3 text-xs font-medium text-gray-500">Foam Code</th>
                            <th class="hidden px-3 py-3 text-xs font-medium text-gray-500">Foam Alt</th>
                            <th class="hidden px-3 py-3 text-xs font-medium text-gray-500">Scrim Code</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Qty/Roll</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Speed</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Meter</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Roll</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Prep</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Proses</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Durasi</th>
                            <th class="px-3 py-3 text-xs font-medium text-gray-500">Remark</th>
                            <th
                                class="sticky right-0 z-30 bg-gray-50 px-3 py-3 text-center text-xs font-medium text-gray-500 dark:bg-gray-800">
                                Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="sch-prod-rows" class="divide-y divide-gray-100 dark:divide-gray-800" aria-live="polite">
                    </tbody>
                </table>
            </div>
            <style>
                #sch-prod-rows>tr>td {
                    vertical-align: middle;
                }
            </style>
            <p id="item-master-error" class="hidden text-sm text-error-500" role="alert"></p>
            <p class="text-xs text-gray-500 dark:text-gray-400">Preparation dapat diisi manual untuk semua tipe.
                Proses reguler dapat diisi manual jika No. Set kosong atau data Qty/Roll, Meter, dan Speed belum lengkap.</p>
            <p id="sch-prod-time-warning"
                class="hidden rounded-lg border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-700 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-400"
                role="status"></p>
            <p id="sch-prod-move-announcement" class="sr-only" aria-live="polite" aria-atomic="true"></p>
            <section
                class="grid gap-3 rounded-xl border border-gray-200 bg-gray-50/70 p-4 text-sm dark:border-gray-800 dark:bg-gray-900/40 sm:grid-cols-2 xl:grid-cols-4"
                aria-label="Ringkasan schedule">
                <p class="text-gray-600 dark:text-gray-300">Regular: <strong id="sch-prod-summary-regular"
                        class="font-semibold text-gray-800 dark:text-white/90">0 m · 0 roll</strong></p>
                <p class="text-gray-600 dark:text-gray-300">Trial: <strong id="sch-prod-summary-trial"
                        class="font-semibold text-gray-800 dark:text-white/90">0 m · 0 roll</strong></p>
                <p class="text-gray-600 dark:text-gray-300">Jam selesai: <strong id="sch-prod-summary-finish"
                        class="font-semibold text-gray-800 dark:text-white/90">—</strong></p>
                <p class="text-gray-600 dark:text-gray-300">Peringatan lembur: <strong id="sch-prod-summary-overtime"
                        class="font-semibold text-gray-800 dark:text-white/90">Tidak</strong></p>
            </section>
            <p class="text-xs text-gray-500 dark:text-gray-400">WIP Code tetap diproses otomatis dari data item. Baris
                tanpa WIP Code tidak dibuat pada Schedule Join WIP.</p>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <button id="add-sch-prod-row" type="button"
                    class="inline-flex items-center gap-2 rounded-lg border border-brand-500 px-4 py-2 text-sm font-medium text-brand-500 transition hover:bg-brand-50 dark:hover:bg-brand-500/10">
                    <span aria-hidden="true">+</span> Tambah Baris
                </button>
                <button type="submit"
                    class="inline-flex items-center justify-center rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-600">
                    {{ $isRevision ? 'Simpan Revisi' : 'Simpan Schedule' }}
                </button>
            </div>
        </div>
    </form>
</div>

<template id="sch-prod-table-row-template">
    <tr class="sch-prod-row h-14">
        <td
            class="sticky left-0 z-20 border-r border-gray-200 bg-white px-3 py-0 dark:border-gray-700 dark:bg-gray-900">
            <div class="flex h-14 items-center justify-center gap-1">
                <span data-row-number
                    class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-gray-100 text-xs font-semibold tabular-nums text-gray-700 dark:bg-white/5 dark:text-gray-300"></span>
                <button type="button"
                    class="move-sch-prod-item-up inline-flex h-7 w-7 items-center justify-center rounded-l-lg border border-gray-200 text-gray-600 transition hover:bg-gray-50 focus-visible:z-10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 aria-disabled:text-gray-300 aria-disabled:cursor-not-allowed dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5 dark:aria-disabled:text-gray-600"
                    aria-label="Pindahkan item ke atas" aria-disabled="false" title="Pindahkan item ke atas">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="m8 14 4-4 4 4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                            stroke-linejoin="round" />
                    </svg>
                </button>
                <button type="button"
                    class="add-sch-prod-row-below -ml-1 inline-flex h-7 w-7 items-center justify-center border border-gray-200 text-brand-600 transition hover:bg-brand-50 focus-visible:z-10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-brand-500/10"
                    aria-label="Tambah baris di bawah" title="Tambah baris di bawah">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12 5v14m-7-7h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                            stroke-linejoin="round" />
                    </svg>
                </button>
                <button type="button"
                    class="move-sch-prod-item-down -ml-1 inline-flex h-7 w-7 items-center justify-center rounded-r-lg border border-gray-200 text-gray-600 transition hover:bg-gray-50 focus-visible:z-10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 aria-disabled:text-gray-300 aria-disabled:cursor-not-allowed dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5 dark:aria-disabled:text-gray-600"
                    aria-label="Pindahkan item ke bawah" aria-disabled="false" title="Pindahkan item ke bawah">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="m8 10 4 4 4-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                            stroke-linejoin="round" />
                    </svg>
                </button>
            </div>
        </td>
        <td class="px-2 py-2 align-middle">
            <input data-field="start_time" type="time" readonly
                class="h-9 rounded border border-gray-300 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
            <span data-segment-note
                class="hidden whitespace-nowrap text-[10px] text-indigo-600 dark:text-indigo-400"></span>
            <p data-error-for="start_time" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-middle">
            <input data-field="finish_time" type="time" readonly
                class="h-9 rounded border border-gray-300 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
            <span data-time-status
                class="{{ $isRevision ? 'hidden' : 'block' }} text-[10px] text-warning-600 dark:text-warning-400"></span>
            <p data-error-for="finish_time" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 text-center align-middle">
            <input data-field="production_type" type="hidden" value="regular">
            <div class="inline-flex h-9 items-center rounded-lg border border-gray-200 bg-gray-50 p-0.5 dark:border-gray-700 dark:bg-gray-800"
                role="radiogroup" aria-label="Tipe produksi">
                <button type="button" data-production-type="regular" role="radio" aria-checked="true"
                    title="Produksi reguler: pilih dari Item Master"
                    class="inline-flex h-8 items-center justify-center rounded-md px-2 text-xs font-medium text-gray-500 transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:text-gray-400 dark:hover:bg-white/5">
                    Reguler
                </button>
                <button type="button" data-production-type="trial" role="radio" aria-checked="false"
                    title="Produksi trial: tanpa Item Master"
                    class="inline-flex h-8 items-center justify-center rounded-md px-2 text-xs font-medium text-gray-500 transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-warning-500 dark:text-gray-400 dark:hover:bg-white/5">
                    Trial
                </button>
            </div>
        </td>
        <td class="px-2 py-2 align-top">
            <div class="flex items-center gap-1">
                <input data-field="id_barang" type="text" required
                    class="h-9 w-16 rounded border border-gray-300 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                    placeholder="No. ID">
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
            <span data-carryover-badge class="mt-1 hidden rounded bg-brand-50 px-1.5 py-0.5 text-[10px] font-medium text-brand-700 dark:bg-brand-500/10 dark:text-brand-300"></span>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="no_setting" type="text"
                class="h-9 w-12 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Set">
            <p data-error-for="no_setting" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="customer"
                class="h-9 w-40 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Customer">
            <p data-error-for="customer" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="hidden px-2 py-2 align-top">
            <input data-field="model"
                class="h-9 w-28 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Model">
            <p data-error-for="model" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="hidden px-2 py-2 align-top">
            <input data-field="fabric_code" maxlength="255"
                class="h-9 w-28 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Fabric Code">
            <p data-error-for="fabric_code" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="fabric"
                class="h-9 w-32 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Fabric">
            <p data-error-for="fabric" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="color"
                class="h-9 w-28 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Color">
            <p data-error-for="color" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="ft"
                class="h-9 w-8 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="FT">
            <p data-error-for="ft" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="foam"
                class="h-9 w-20 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Foam">
            <p data-error-for="foam" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="size_foam"
                class="h-9 w-12 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Size Foam" title="Format: 180000X1620X03.4 MM">
            <input data-size-foam-value type="hidden">
            <p data-error-for="size_foam" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="tricot"
                class="h-9 w-16 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Tricot">
            <input data-tricot-value type="hidden">
            <p data-error-for="tricot" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="hidden px-2 py-2 align-top">
            <input data-field="wip_code" maxlength="255"
                class="h-9 w-16 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="WIP Code">
            <p data-error-for="wip_code" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="hidden px-2 py-2 align-top">
            <input data-field="foam_code"
                class="h-9 w-32 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Foam Code">
            <p data-error-for="foam_code" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="hidden px-2 py-2 align-top">
            <input data-field="foam_alt"
                class="h-9 w-28 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Foam Alt">
            <p data-error-for="foam_alt" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="hidden px-2 py-2 align-top">
            <input data-field="scrim_code"
                class="h-9 w-20 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Scrim Code">
            <p data-error-for="scrim_code" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="qty_roll" type="text" min="0" step="0.01"
                class="h-9 w-12 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Qty">
            <p data-error-for="qty_roll" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="speed" type="text" min="0" step="0.01"
                class="h-9 w-12 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90"
                placeholder="Speed">
            <p data-error-for="speed" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="meter" type="number" min="0" step="1"
                class="h-9 w-16 rounded border border-gray-300 bg-transparent px-2 text-xs dark:border-gray-700 dark:text-white/90"
                placeholder="Meter">
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="roll" type="number" min="0" step="1"
                class="h-9 w-16 rounded border border-gray-300 bg-transparent px-2 text-xs dark:border-gray-700 dark:text-white/90"
                placeholder="Roll">
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="preparation_menit" type="number" min="0" step="1" value="0" placeholder="Prep"
                title="Preparation dapat diisi manual untuk semua tipe produksi"
                class="h-9 w-16 rounded border border-gray-300 bg-transparent px-2 text-xs dark:border-gray-700 dark:text-white/90">
            <p data-error-for="preparation_menit" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="process_minutes" type="number" min="0" step="1" readonly placeholder="Proses"
                class="h-9 w-16 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="duration_minutes" type="number" readonly placeholder="Durasi"
                class="h-9 w-16 rounded border border-gray-200 bg-gray-50 px-2 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
        </td>
        <td class="px-2 py-2 align-top">
            <input data-field="remark" maxlength="5000"
                class="h-9 w-32 rounded border border-gray-300 bg-transparent px-2 text-xs dark:border-gray-700 dark:text-white/90"
                placeholder="Remark">
            <p data-error-for="remark" class="mt-1 hidden text-xs text-error-500" role="alert"></p>
        </td>
        <td class="sticky right-0 z-20 bg-white px-2 py-2 dark:bg-gray-900">
            <div class="flex min-w-12 items-center justify-center">
                <input data-total-field="meter" type="hidden">
                <input data-total-field="roll" type="hidden">
                <input data-total-field="preparation" type="hidden">
                <input data-total-field="product_group" type="hidden">
                <input data-total-field="product_uid" type="hidden">
                <input data-total-field="source_product_uid" type="hidden">
                <input data-total-field="continuation_index" type="hidden" value="0">
                <input data-total-field="carryover_source_prod_id" type="hidden">
                <input data-total-field="carryover_source_product_uid" type="hidden">
                <input data-total-field="carryover_source_planned_roll" type="hidden">
                <input data-total-field="carryover_source_actual_roll" type="hidden">
                <input data-total-field="carryover_source_planned_meter" type="hidden">
                <input data-total-field="carryover_source_actual_meter" type="hidden">
                <input data-total-field="carryover_meter_estimated" type="hidden" value="0">
                <input data-total-field="is_urgent" type="hidden" value="0">
                <input data-total-field="urgent_note" type="hidden">
                <input data-total-field="anchor_product_uid" type="hidden">
                <input data-total-field="anchor_slot_no" type="hidden" value="0">
                <input data-total-field="confirm_history_change" type="hidden" value="0">
                <label data-urgent-position-container class="hidden w-full text-left text-[10px] text-gray-500">
                    Posisi urgent
                    <select data-urgent-position
                        class="mt-1 h-8 w-full rounded border border-gray-300 bg-white px-1 text-[10px] dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"></select>
                </label>
                <button type="button"
                    class="remove-sch-prod-row bg-error-500 shadow-theme-xs hover:bg-error-600 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg p-0 text-sm font-medium text-white transition disabled:cursor-not-allowed disabled:opacity-40"
                    aria-label="Hapus baris schedule">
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

<template id="sch-prod-readonly-row-template">
    <tr class="sch-prod-readonly-row h-11 bg-gray-50 dark:bg-white/[0.03]">
        <td
            class="sticky left-0 z-20 border-r border-gray-200 bg-gray-50 px-3 py-1 text-center dark:border-gray-700 dark:bg-gray-800">
            <span data-readonly-kind
                class="inline-flex items-center gap-1 text-[10px] font-medium text-gray-500 dark:text-gray-400">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <rect x="5" y="10" width="14" height="10" rx="2" stroke="currentColor" stroke-width="1.7" />
                    <path d="M8 10V7a4 4 0 0 1 8 0v3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" />
                </svg>
                <span data-readonly-kind-label class="sr-only"></span>
            </span>
        </td>
        <td class="px-2 py-1 text-center text-xs text-gray-500 dark:text-gray-400"><span data-readonly-start></span>
        </td>
        <td class="px-2 py-1 text-center text-xs text-gray-500 dark:text-gray-400"><span data-readonly-finish></span>
        </td>
        <td colspan="19" class="px-3 py-1 text-xs text-gray-500 dark:text-gray-400">
            <span data-readonly-label></span>
            <input data-readonly-preparation type="hidden">
        </td>
    </tr>
</template>

<x-schedule-picker-modal modal-id="item-master-picker-modal" title-id="item-master-picker-title"
    title="Daftar Item Master" subtitle="Pilih No. ID untuk baris jadwal ini." error-id="item-master-picker-error"
    error-message="" close-button-class="btn-close-item-master-picker" panel-class="max-w-7xl">
    <div class="overflow-x-auto">
        <table id="item-master-picker-table" class="display w-full text-left"
            data-datatable-ajax="{{ route('sch-prod.item-masters') }}" data-datatable-filterable
            data-datatable-filter-options="{{ route('sch-prod.item-masters.filter-options') }}"
            data-datatable-page-length="10">
            <thead>
                <tr>
                    <th data-datatable-column="id_barang" data-filterable>No. ID</th>
                    <th data-datatable-column="customer" data-filterable>Customer</th>
                    <th data-datatable-column="model" data-filterable>Model</th>
                    <th data-datatable-column="fabric_code" data-filterable>Fabric Code</th>
                    <th data-datatable-column="fabric" data-filterable>Fabric</th>
                    <th data-datatable-column="color" data-filterable>Color</th>
                    <th data-datatable-column="wip_code" data-filterable>WIP Code</th>
                    <th data-datatable-column="action">Aksi</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</x-schedule-picker-modal>

<script>
    document.addEventListener('DOMContentLoaded', () => {
    const rows = document.getElementById('sch-prod-rows');
    const template = document.getElementById('sch-prod-table-row-template');
    const readonlyRowTemplate = document.getElementById('sch-prod-readonly-row-template');
    const form = document.getElementById('sch-prod-form');
    const tableWrapper = form.querySelector('.sch-prod-edit-table-wrapper');
    const appHeader = document.querySelector('.content-area > header');
    const updateTableHeaderOffset = () => {
        if (tableWrapper && appHeader) {
            tableWrapper.style.setProperty('--sch-prod-table-sticky-offset', `${appHeader.getBoundingClientRect().height}px`);
        }
    };
    updateTableHeaderOffset();
    window.addEventListener('resize', updateTableHeaderOffset);
    const shiftInput = document.getElementById('shift');
    const shiftSegment = form.querySelector('[data-shift-segment]');
    const overtimeWindow = form.querySelector('[data-overtime-window]');
    const overtimeStartField = form.querySelector('[data-overtime-start-field]');
    const overtimeStartInput = form.querySelector('[data-overtime-start]');
    const overtimeEndInput = form.querySelector('[data-overtime-end]');
    const moveAnnouncement = document.getElementById('sch-prod-move-announcement');
    const itemMasterUrl = @json(route('sch-prod.item-master', ['idBarang' => '__ID__']));
    const initialItems = @json(old('items', $initialItems));
    const initialItemErrorIndexes = @json(array_keys(old('items', $initialItems)));
    const validationErrors = @json($errors->getMessages());
    const error = document.getElementById('item-master-error');
    const itemMasterPicker = document.getElementById('item-master-picker-modal');
    const importButton = document.getElementById('sch-prod-import-button');
    const importFile = document.getElementById('sch-prod-import-file');
    const importStatus = document.getElementById('sch-prod-import-status');
    const carryoverButton = document.getElementById('sch-prod-carryover-button');
    const carryoverStatus = document.getElementById('sch-prod-carryover-status');
    const timeWarning = document.getElementById('sch-prod-time-warning');
    const summaryRegular = document.getElementById('sch-prod-summary-regular');
    const summaryTrial = document.getElementById('sch-prod-summary-trial');
    const summaryFinish = document.getElementById('sch-prod-summary-finish');
    const summaryOvertime = document.getElementById('sch-prod-summary-overtime');
    const scheduleConfiguration = @json($scheduleConfiguration);
    const scheduleModeInput = document.getElementById('schedule_mode');
    const canManageUrgent = @json(auth()->user()->can('join-fabric.urgent'));
    const snapshotFields = ['production_type', 'id_barang', 'no_setting', 'customer', 'model', 'fabric_code', 'fabric', 'color', 'ft', 'foam', 'size_foam', 'tricot', 'wip_code', 'foam_code', 'foam_alt', 'scrim_code', 'qty_roll', 'speed'];
    const itemMasterFields = ['no_setting', 'customer', 'model', 'fabric_code', 'fabric', 'color', 'ft', 'foam', 'size_foam', 'tricot', 'wip_code', 'foam_code', 'foam_alt', 'scrim_code', 'qty_roll', 'speed'];
    let nextIndex = 0;
    let deferUrgentPositionRefresh = false;

    function applyScheduleMode(mode) {
        if (scheduleModeInput.value === 'one-shift' && mode === 'two-shift') {
            const oneShiftStart = scheduleConfiguration.modes?.['one-shift']?.overtime_start;
            const twoShiftStart = scheduleConfiguration.shifts?.['Shift 2']?.overtime_start;
            if (overtimeStartInput?.value === oneShiftStart && twoShiftStart) {
                overtimeStartInput.value = twoShiftStart;
            }
        }
        scheduleModeInput.value = mode;
        updateShiftSegment();
        recalculateSchedule();
    }

    window.addEventListener('schedule-mode-setting:changed', (event) => {
        applyScheduleMode(event.detail.mode);
    });

    function updateShiftSegment() {
        const buttons = [...shiftSegment.querySelectorAll('[data-shift-option]')];
        const isOneShift = scheduleModeInput.value === 'one-shift';
        const shift2Button = shiftSegment.querySelector('[data-shift-option="Shift 2"]');
        shift2Button?.classList.toggle('hidden', isOneShift);
        if (isOneShift && shiftInput.value !== 'Shift 1') {
            shiftInput.value = 'Shift 1';
        }
        const activeButton = buttons.find((button) => button.dataset.shiftOption === shiftInput.value);
        buttons.forEach((button) => {
            const active = button === activeButton;
            button.setAttribute('aria-checked', String(active));
            button.tabIndex = active || (!activeButton && button === buttons[0]) ? 0 : -1;
            button.classList.toggle('bg-brand-50', active);
            button.classList.toggle('text-brand-600', active);
            button.classList.toggle('dark:bg-brand-500/15', active);
            button.classList.toggle('dark:text-brand-400', active);
            button.classList.toggle('text-gray-500', !active);
            button.classList.toggle('dark:text-gray-400', !active);
        });
        const isShift2 = !isOneShift && shiftInput.value === 'Shift 2';
        overtimeWindow?.classList.toggle('hidden', !isShift2);
        overtimeStartField?.classList.toggle('hidden', !isShift2);
        if (overtimeStartInput) {
            overtimeStartInput.required = isShift2;
            overtimeStartInput.disabled = !isShift2;
        }
        if (overtimeEndInput) {
            overtimeEndInput.required = isShift2;
            overtimeEndInput.disabled = !isShift2;
        }
    }
    updateShiftSegment();

    shiftSegment.addEventListener('click', (event) => {
        const button = event.target.closest('[data-shift-option]');
        if (!button) return;

        shiftInput.value = button.dataset.shiftOption;
        shiftInput.dispatchEvent(new Event('change', { bubbles: true }));
        updateShiftSegment();
    });
    shiftSegment.addEventListener('keydown', (event) => {
        const button = event.target.closest('[data-shift-option]');
        if (!button || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;

        event.preventDefault();
        const buttons = [...shiftSegment.querySelectorAll('[data-shift-option]')];
        const currentIndex = buttons.indexOf(button);
        const nextIndex = (currentIndex + (event.key === 'ArrowRight' ? 1 : -1) + buttons.length) % buttons.length;
        buttons[nextIndex].click();
        buttons[nextIndex].focus();
    });
    shiftInput.addEventListener('invalid', () => shiftSegment.querySelector('[data-shift-option]')?.focus());
    shiftInput.addEventListener('change', () => {
        updateShiftSegment();
        recalculateSchedule();
    });
    overtimeStartInput?.addEventListener('change', recalculateSchedule);
    overtimeEndInput?.addEventListener('change', recalculateSchedule);
    updateShiftSegment();

    function snapshotFrom(item) {
        const snapshot = Object.fromEntries(snapshotFields.map((field) => [field, item[field] ?? '']));
        if (item.production_type === 'trial') {
            snapshot.id_barang = '';
        }

        return {
            ...snapshot,
            size_foam_display: item.size_foam_display ?? item.size_foam ?? '',
            tricot_display: item.tricot_display ?? item.tricot ?? '',
        };
    }

    function snapshotsDiffer(left, right) {
        return snapshotFields.some((field) => String(left[field] ?? '') !== String(right[field] ?? ''));
    }

    async function confirmHistoricalChange(row) {
        if (!window.Swal?.fire) {
            console.error('SweetAlert2 tidak tersedia untuk konfirmasi perubahan item ber-riwayat.');
            return false;
        }

        const historyCount = Number(row.dataset.historyCount || 0);
        const result = await window.Swal.fire({
            icon: 'warning',
            title: 'Ubah detail item ber-riwayat?',
            text: `Item ini sudah punya ${historyCount} scan. Scan lama tetap tercatat dengan data sebelumnya dan stok yang sudah terpotong tidak berubah. Lanjutkan?`,
            showCancelButton: true,
            confirmButtonText: 'Ya, lanjutkan',
            cancelButtonText: 'Batal',
            reverseButtons: true,
            focusCancel: true,
        });

        return result.isConfirmed;
    }

    function setCurrentSnapshot(row, snapshot) {
        row.dataset.currentSnapshot = JSON.stringify(snapshot);
        snapshotFields.forEach((field) => {
            const input = row.querySelector(`[data-field="${field}"]`);
            if (input) input.value = snapshot[field] ?? '';
        });
        const sizeFoamInput = row.querySelector('[data-field="size_foam"]');
        const sizeFoamValue = snapshot.size_foam ?? '';
        row.querySelector('[data-size-foam-value]').value = sizeFoamValue;
        sizeFoamInput.value = snapshot.size_foam_display ?? sizeFoamValue;
        sizeFoamInput.title = sizeFoamInput.value || 'Format: 180000X1620X03.4 MM';
        const tricotInput = row.querySelector('[data-field="tricot"]');
        const tricotValue = snapshot.tricot ?? '';
        row.querySelector('[data-tricot-value]').value = tricotValue;
        tricotInput.value = snapshot.tricot_display ?? tricotValue;
        tricotInput.title = tricotInput.value;
    }

    function configureProductionType(row, productionType) {
        const isTrial = productionType === 'trial';
        row.dataset.productionType = isTrial ? 'trial' : 'regular';
        row.querySelector('[data-field="production_type"]').value = row.dataset.productionType;
        const orderCell = row.querySelector('td:first-child');
        orderCell.classList.toggle('border-l-[3px]', isTrial);
        orderCell.classList.toggle('border-warning-400', isTrial);
        const rowNumber = row.querySelector('[data-row-number]');
        rowNumber.classList.toggle('bg-warning-50', isTrial);
        rowNumber.classList.toggle('text-warning-700', isTrial);
        rowNumber.classList.toggle('dark:bg-warning-500/15', isTrial);
        rowNumber.classList.toggle('dark:text-warning-400', isTrial);
        rowNumber.classList.toggle('bg-gray-100', !isTrial);
        rowNumber.classList.toggle('text-gray-700', !isTrial);
        rowNumber.classList.toggle('dark:bg-white/5', !isTrial);
        rowNumber.classList.toggle('dark:text-gray-300', !isTrial);

        row.querySelectorAll('[data-production-type]').forEach((button) => {
            const active = button.dataset.productionType === row.dataset.productionType;
            button.setAttribute('aria-checked', String(active));
            button.tabIndex = active ? 0 : -1;
            button.disabled = row.dataset.hasHistory === 'true';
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
            button.classList.toggle('cursor-not-allowed', row.dataset.hasHistory === 'true');
            button.title = row.dataset.hasHistory === 'true'
                ? 'Tipe tidak dapat diubah karena item memiliki aktivitas'
                : button.dataset.productionType === 'trial'
                    ? 'Produksi trial: tanpa Item Master'
                    : 'Produksi reguler: pilih dari Item Master';
        });

        const idInput = row.querySelector('[data-field="id_barang"]');
        const noSettingInput = row.querySelector('[data-field="no_setting"]');
        const picker = row.querySelector('.btn-item-master-picker');
        const wasManualTime = row.dataset.manualTime === 'true';
        const isManualTime = window.requiresManualSchProdProcess({
            production_type: row.dataset.productionType,
            no_setting: noSettingInput.value,
            qty_roll: row.querySelector('[data-field="qty_roll"]').value,
            meter: row.dataset.totalMeter,
            speed: row.querySelector('[data-field="speed"]').value,
        });
        if (row.dataset.manualTime !== undefined && wasManualTime !== isManualTime && isManualTime) {
            row.querySelector('[data-field="process_minutes"]').value = '';
        }
        row.dataset.manualTime = String(isManualTime);
        idInput.readOnly = isTrial;
        idInput.required = !isTrial;
        idInput.value = isTrial ? 'TRIAL' : (idInput.value === 'TRIAL' ? '' : idInput.value);
        itemMasterFields.forEach((field) => {
            row.querySelector(`[data-field="${field}"]`).readOnly =
                !isTrial || field === 'qty_roll' || field === 'speed';
        });
        const sizeFoamInput = row.querySelector('[data-field="size_foam"]');
        sizeFoamInput.title = sizeFoamInput.value || 'Format: 180000X1620X03.4 MM';
        [idInput, noSettingInput].forEach((input) => {
            input.classList.toggle('bg-amber-100/70', isTrial);
            input.classList.toggle('dark:bg-amber-500/10', isTrial);
            input.classList.toggle('bg-gray-50', !isTrial);
            input.classList.toggle('dark:bg-gray-800', !isTrial);
        });
        picker.classList.toggle('hidden', isTrial);
        picker.disabled = isTrial;
        row.querySelector('[data-field="start_time"]').readOnly = !isTrial;
        row.querySelector('[data-field="finish_time"]').readOnly = true;

        row.querySelector('[data-field="preparation_menit"]').readOnly = false;
        const process = row.querySelector('[data-field="process_minutes"]');
        process.readOnly = !isManualTime;
        process.title = isManualTime
            ? 'Isi durasi proses manual karena No. Set atau data Qty/Roll dan Speed belum lengkap.'
            : 'Durasi proses dihitung dari Meter ÷ Speed.';
        process.classList.toggle('bg-gray-50', !isManualTime);
        process.classList.toggle('dark:bg-gray-800', !isManualTime);
        process.name = isManualTime
            ? row.querySelector('[data-field="production_type"]').name.replace('[production_type]', '[process_minutes]')
            : '';
        row.querySelector('[data-field="duration_minutes"]').readOnly = true;
        row.querySelector('[data-total-field="is_urgent"]').value = isTrial
            ? '0'
            : row.dataset.isUrgent === 'true' ? '1' : '0';
        row.querySelector('[data-urgent-position-container]').classList.toggle(
            'hidden',
            isTrial || row.dataset.isUrgent !== 'true' || !canManageUrgent,
        );
    }

    function updateItemInputNames() {
        rows.querySelectorAll('.sch-prod-row').forEach((row, index) => {
            row.querySelectorAll('[data-field]').forEach((input) => {
                const field = input.dataset.field;
                if (field === 'size_foam' || field === 'tricot') {
                    input.name = '';
                } else if (!['meter', 'roll', 'preparation_menit', 'process_minutes', 'duration_minutes'].includes(field)) {
                    input.name = `items[${index}][${field}]`;
                }
            });
            row.querySelector('[data-size-foam-value]').name = `items[${index}][size_foam]`;
            row.querySelector('[data-tricot-value]').name = `items[${index}][tricot]`;
            row.querySelector('[data-total-field="meter"]').name = `items[${index}][total_meter]`;
            row.querySelector('[data-total-field="roll"]').name = `items[${index}][total_roll]`;
            row.querySelector('[data-total-field="preparation"]').name = `items[${index}][preparation_menit]`;
            row.querySelector('[data-field="preparation_menit"]').name = `items[${index}][preparation_segments][0]`;
            row.querySelector('[data-total-field="product_group"]').name = `items[${index}][product_group]`;
            row.querySelector('[data-total-field="product_uid"]').name = `items[${index}][product_uid]`;
            row.querySelector('[data-total-field="source_product_uid"]').name = `items[${index}][source_product_uid]`;
            row.querySelector('[data-total-field="carryover_source_prod_id"]').name =
                `items[${index}][carryover_source_prod_id]`;
            row.querySelector('[data-total-field="carryover_source_product_uid"]').name =
                `items[${index}][carryover_source_product_uid]`;
            row.querySelector('[data-total-field="carryover_source_planned_roll"]').name =
                `items[${index}][carryover_source_planned_roll]`;
            row.querySelector('[data-total-field="carryover_source_actual_roll"]').name =
                `items[${index}][carryover_source_actual_roll]`;
            row.querySelector('[data-total-field="carryover_source_planned_meter"]').name =
                `items[${index}][carryover_source_planned_meter]`;
            row.querySelector('[data-total-field="carryover_source_actual_meter"]').name =
                `items[${index}][carryover_source_actual_meter]`;
            row.querySelector('[data-total-field="carryover_meter_estimated"]').name =
                `items[${index}][carryover_meter_estimated]`;
            row.querySelector('[data-total-field="continuation_index"]').name = `items[${index}][continuation_index]`;
            row.querySelector('[data-total-field="is_urgent"]').name = `items[${index}][is_urgent]`;
            row.querySelector('[data-total-field="urgent_note"]').name = `items[${index}][urgent_note]`;
            row.querySelector('[data-total-field="anchor_product_uid"]').name = `items[${index}][anchor_product_uid]`;
            row.querySelector('[data-total-field="anchor_slot_no"]').name = `items[${index}][anchor_slot_no]`;
            row.querySelector('[data-total-field="confirm_history_change"]').name =
                `items[${index}][confirm_history_change]`;
            row.querySelector('[data-field="process_minutes"]').name = row.dataset.manualTime === 'true'
                ? `items[${index}][process_minutes]`
                : '';
        });
    }

    function addRow(item = {}, errorIndex = nextIndex, insertAfter = null) {
        const row = template.content.firstElementChild.cloneNode(true);
        const index = nextIndex++;
        const productionType = item.production_type === 'trial' ? 'trial' : 'regular';
        row.dataset.trialStartManual = productionType === 'trial' && Boolean(item.start_time) ? 'true' : 'false';
        const preparationSegments = item.preparation_segments?.length
            ? item.preparation_segments.map((minutes) => Math.max(0, Math.trunc(Number(minutes) || 0)))
            : [Math.max(0, Math.trunc(Number(item.preparation_menit) || 0))];
        row._schProdInitialPreparationSegments = preparationSegments;
        const initialMeter = item.total_meter ?? item.meter ?? '';
        row.dataset.totalMeter = initialMeter === '' ? '' : String(Math.round(Number(initialMeter)));
        row.dataset.totalRoll = item.total_roll ?? item.roll ?? '';
        row.dataset.productGroup = item.product_group ?? `product-${index}`;
        row.dataset.stockPreviewKey = item.product_uid || `draft-${index}`;
        row.dataset.isUrgent = item.is_urgent ? 'true' : 'false';
        row.dataset.baseNoUrut = item.base_no_urut ?? '';
        row.dataset.hasHistory = item.has_history ? 'true' : 'false';
        row.dataset.historyCount = String(item.history_count ?? 0);
        row.querySelectorAll('[data-field]').forEach((input) => {
            const field = input.dataset.field;
            if (field === 'size_foam' || field === 'tricot') {
                input.name = '';
            } else if (!['meter', 'roll', 'preparation_menit', 'process_minutes', 'duration_minutes'].includes(field)) {
                input.name = `items[${index}][${field}]`;
            }
            input.value = field === 'production_type'
                ? productionType
                : field === 'no_setting' && productionType === 'trial' && !item.no_setting
                    ? 'TRIAL'
                : field === 'meter' && row.dataset.totalMeter !== ''
                ? row.dataset.totalMeter
                : field === 'preparation_menit'
                    ? preparationSegments[0] ?? 0
                    : field === 'size_foam'
                        ? item.size_foam_display ?? item.size_foam ?? ''
                    : field === 'tricot'
                        ? item.tricot_display ?? item.tricot ?? ''
                    : item[field] ?? '';
            const fieldError = row.querySelector(`[data-error-for="${field}"]`);
            const validationField = field === 'meter' ? 'total_meter' : field === 'roll' ? 'total_roll' : field;
            const messages = validationErrors[`items.${errorIndex}.${validationField}`] ?? [];
            if (fieldError && messages.length) {
                fieldError.textContent = messages[0];
                fieldError.classList.remove('hidden');
                input.setAttribute('aria-invalid', 'true');
            }
        });
        const sizeFoamInput = row.querySelector('[data-field="size_foam"]');
        sizeFoamInput.title = sizeFoamInput.value || 'Format: 180000X1620X03.4 MM';
        const sizeFoamValue = row.querySelector('[data-size-foam-value]');
        sizeFoamValue.value = item.size_foam ?? '';
        sizeFoamValue.name = `items[${index}][size_foam]`;
        const tricotInput = row.querySelector('[data-field="tricot"]');
        tricotInput.title = tricotInput.value;
        const tricotValue = row.querySelector('[data-tricot-value]');
        tricotValue.value = item.tricot ?? '';
        tricotValue.name = `items[${index}][tricot]`;
        const usedRoll = Number(item.used_roll) || 0;
        const sourceRoll = Number(item.total_roll ?? item.roll) || 0;
        const meterInput = row.querySelector('[data-field="meter"]');
        const rollInput = row.querySelector('[data-field="roll"]');
        rollInput.min = String(Math.min(usedRoll, sourceRoll));
        row.dataset.usedRoll = String(usedRoll);
        row.dataset.sourceRoll = String(sourceRoll);
        row.querySelector('[data-total-field="meter"]').name = `items[${index}][total_meter]`;
        row.querySelector('[data-total-field="meter"]').value = row.dataset.totalMeter;
        row.querySelector('[data-total-field="roll"]').name = `items[${index}][total_roll]`;
        row.querySelector('[data-total-field="roll"]').value = row.dataset.totalRoll;
        const preparationTotalInput = row.querySelector('[data-total-field="preparation"]');
        preparationTotalInput.name = `items[${index}][preparation_menit]`;
        preparationTotalInput.value = preparationSegments.reduce((sum, minutes) => sum + minutes, 0);
        row.querySelector('[data-field="preparation_menit"]').name = `items[${index}][preparation_segments][0]`;
        row.querySelector('[data-total-field="product_group"]').name = `items[${index}][product_group]`;
        row.querySelector('[data-total-field="product_group"]').value = row.dataset.productGroup;
        row.querySelector('[data-total-field="product_uid"]').name = `items[${index}][product_uid]`;
        row.querySelector('[data-total-field="product_uid"]').value = item.product_uid ?? '';
        row.querySelector('[data-total-field="source_product_uid"]').name = `items[${index}][source_product_uid]`;
        row.querySelector('[data-total-field="source_product_uid"]').value = item.source_product_uid ?? '';
        [
            'carryover_source_prod_id',
            'carryover_source_product_uid',
            'carryover_source_planned_roll',
            'carryover_source_actual_roll',
            'carryover_source_planned_meter',
            'carryover_source_actual_meter',
        ].forEach((field) => {
            const input = row.querySelector(`[data-total-field="${field}"]`);
            input.name = `items[${index}][${field}]`;
            input.value = item[field] ?? '';
        });
        const carryoverMeterEstimated = [true, 1, '1'].includes(item.carryover_meter_estimated);
        const carryoverMeterEstimatedInput = row.querySelector('[data-total-field="carryover_meter_estimated"]');
        carryoverMeterEstimatedInput.name = `items[${index}][carryover_meter_estimated]`;
        carryoverMeterEstimatedInput.value = carryoverMeterEstimated ? '1' : '0';
        const carryoverBadge = row.querySelector('[data-carryover-badge]');
        if (item.carryover_source_prod_id) {
            carryoverBadge.textContent = `Sisa dari ${item.carryover_source_prod_id}`;
            carryoverBadge.title = carryoverMeterEstimated
                ? 'Meter sisa memakai estimasi; periksa sebelum menyimpan.'
                : 'Item dibawa dari schedule sebelumnya.';
            carryoverBadge.classList.remove('hidden');
        }
        row.querySelector('[data-total-field="continuation_index"]').name = `items[${index}][continuation_index]`;
        row.querySelector('[data-total-field="continuation_index"]').value = item.continuation_index ?? 0;
        row.querySelector('[data-total-field="is_urgent"]').name = `items[${index}][is_urgent]`;
        row.querySelector('[data-total-field="is_urgent"]').value = item.is_urgent ? '1' : '0';
        row.querySelector('[data-total-field="urgent_note"]').name = `items[${index}][urgent_note]`;
        row.querySelector('[data-total-field="urgent_note"]').value = item.urgent_note ?? '';
        row.querySelector('[data-total-field="anchor_product_uid"]').name = `items[${index}][anchor_product_uid]`;
        row.querySelector('[data-total-field="anchor_product_uid"]').value = item.anchor_product_uid ?? '';
        row.querySelector('[data-total-field="anchor_slot_no"]').name = `items[${index}][anchor_slot_no]`;
        row.querySelector('[data-total-field="anchor_slot_no"]').value = item.anchor_slot_no ?? 0;
        row.querySelector('[data-urgent-position-container]').classList.toggle('hidden', !item.is_urgent || !canManageUrgent);
        const confirmInput = row.querySelector('[data-total-field="confirm_history_change"]');
        confirmInput.name = `items[${index}][confirm_history_change]`;
        confirmInput.value = item.confirm_history_change ? '1' : '0';
        const originalSnapshot = item.history_original_snapshot ?? snapshotFrom(item);
        const currentSnapshot = snapshotFrom({
            ...item,
            production_type: productionType,
            id_barang: productionType === 'trial' ? 'TRIAL' : item.id_barang,
            no_setting: item.no_setting ?? (productionType === 'trial' ? 'TRIAL' : ''),
        });
        configureProductionType(row, productionType);
        if (productionType === 'trial') {
            row.querySelector('[data-field="finish_time"]').value = '';
        }
        row.dataset.originalSnapshot = JSON.stringify(originalSnapshot);
        row.dataset.currentSnapshot = JSON.stringify(currentSnapshot);
        if (insertAfter?.parentNode === rows) {
            rows.insertBefore(row, insertAfter.nextElementSibling);
        } else {
            rows.appendChild(row);
        }
        if (!deferUrgentPositionRefresh) {
            updateUrgentPositionOptions();
        }
        if (item.has_history && !item.confirm_history_change && snapshotsDiffer(originalSnapshot, currentSnapshot)) {
            window.setTimeout(async () => {
                if (await confirmHistoricalChange(row)) {
                    confirmInput.value = '1';
                } else {
                    setCurrentSnapshot(row, originalSnapshot);
                }
            }, 0);
        }
        updateRowActions();
        return row;
    }

    async function confirmProductionTypeChange(row, productionType) {
        const hasValues = [...row.querySelectorAll('[data-field]')].some((input) => (
            !['production_type', 'process_minutes'].includes(input.dataset.field)
            && input.value.trim() !== ''
            && !(input.dataset.field === 'id_barang' && input.value === 'TRIAL')
        ));
        if (!hasValues) return true;

        if (window.Swal?.fire) {
            const result = await window.Swal.fire({
                icon: 'warning',
                title: productionType === 'trial' ? 'Ubah ke Trial?' : 'Ubah ke Reguler?',
                text: productionType === 'trial'
                    ? 'Data Item Master pada baris ini akan dikosongkan.'
                    : 'Data pada baris ini akan dikosongkan.',
                showCancelButton: true,
                confirmButtonText: 'Ya, ganti tipe',
                cancelButtonText: 'Batal',
                reverseButtons: true,
                focusCancel: true,
            });
            return result.isConfirmed;
        }

        return window.confirm(productionType === 'trial'
            ? 'Ubah ke Trial? Data Item Master pada baris ini akan dikosongkan.'
            : 'Ubah ke Reguler dan kosongkan detail baris?');
    }

    async function changeProductionType(row, productionType) {
        if (row.dataset.productionType === productionType) return true;
        if (row.dataset.hasHistory === 'true') return false;
        const button = row.querySelector(`[data-production-type="${productionType}"]`);
        button.disabled = true;
        try {
            if (!await confirmProductionTypeChange(row, productionType)) return false;

            const snapshot = Object.fromEntries(snapshotFields.map((field) => [field, '']));
            snapshot.production_type = productionType;
            snapshot.id_barang = productionType === 'trial' ? 'TRIAL' : '';
            snapshot.no_setting = productionType === 'trial' ? 'TRIAL' : '';
            setCurrentSnapshot(row, snapshot);
            row.dataset.trialStartManual = 'false';
            row.querySelector('[data-field="start_time"]').value = '';
            row.querySelector('[data-field="finish_time"]').value = '';
            row.querySelector('[data-field="duration_minutes"]').value = '';
            row.querySelector('[data-field="preparation_menit"]').value = '0';
            row.querySelector('[data-field="process_minutes"]').value = '';
            row._schProdContinuationRows?.forEach((continuation) => continuation.remove());
            row._schProdContinuationRows = [];
            setProductTotals(row, '', '');
            if (row.dataset.hasHistory === 'true') {
                row.querySelector('[data-total-field="confirm_history_change"]').value = '1';
            }
            configureProductionType(row, productionType);
            updateUrgentPositionOptions();
            recalculateSchedule();
            return true;
        } finally {
            button.disabled = row.dataset.hasHistory === 'true';
        }
    }

    function updateUrgentPositionOptions() {
        const regularRows = [...rows.querySelectorAll('.sch-prod-row')]
            .filter((row) => row.dataset.isUrgent !== 'true');
        const positions = [{ uid: '', slot: 0, label: '0 (di awal)' }];
        let regularNumber = 0;
        regularRows.forEach((row) => {
            const productUid = row.querySelector('[data-total-field="product_uid"]').value;
            const totalRoll = row.dataset.totalRoll;
            const rollCount = totalRoll === ''
                ? Number(row.querySelector('[data-field="roll"]').value) || 0
                : Number(totalRoll) || 0;
            for (let slot = 1; slot <= rollCount; slot += 1) {
                if (productUid) {
                    positions.push({
                        uid: productUid,
                        slot,
                        label: `setelah No. ${regularNumber + slot}`,
                    });
                }
            }
            regularNumber += rollCount;
        });

        rows.querySelectorAll('.sch-prod-row[data-is-urgent="true"]').forEach((row) => {
            const select = row.querySelector('[data-urgent-position]');
            const anchorUidInput = row.querySelector('[data-total-field="anchor_product_uid"]');
            const anchorSlotInput = row.querySelector('[data-total-field="anchor_slot_no"]');
            const selectedValue = `${anchorUidInput.value}|${anchorSlotInput.value || 0}`;
            select.innerHTML = positions.map((position) => {
                const value = `${position.uid}|${position.slot}`;
                return `<option value="${value}" ${value === selectedValue ? 'selected' : ''}>${position.label}</option>`;
            }).join('');
            if (![...select.options].some((option) => option.value === selectedValue)) {
                select.value = '|0';
                anchorUidInput.value = '';
                anchorSlotInput.value = '0';
            }
        });
    }

    function reanchorUrgentPositionToRowOrder(row) {
        const currentRows = [...rows.querySelectorAll('.sch-prod-row')];
        const anchor = window.getSchProdUrgentAnchorForPosition(
            currentRows.map((currentRow) => ({
                isUrgent: currentRow.dataset.isUrgent === 'true',
                productionType: currentRow.dataset.productionType,
                productUid: currentRow.querySelector('[data-total-field="product_uid"]').value,
                roll: currentRow.dataset.totalRoll,
            })),
            currentRows.indexOf(row),
        );
        row.querySelector('[data-total-field="anchor_product_uid"]').value = anchor.product_uid;
        row.querySelector('[data-total-field="anchor_slot_no"]').value = String(anchor.slot_no);
    }

    rows.addEventListener('change', (event) => {
        const select = event.target.closest('[data-urgent-position]');
        if (!select) return;
        const row = select.closest('.sch-prod-row');
        const [anchorUid, anchorSlot] = select.value.split('|');
        row.querySelector('[data-total-field="anchor_product_uid"]').value = anchorUid;
        row.querySelector('[data-total-field="anchor_slot_no"]').value = anchorSlot;
    });

    rows.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-production-type]');
        if (!button || button.disabled) return;
        await changeProductionType(button.closest('.sch-prod-row'), button.dataset.productionType);
    });
    rows.addEventListener('keydown', async (event) => {
        const button = event.target.closest('button[data-production-type]');
        if (!button || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        event.preventDefault();
        const options = [...button.closest('[role="radiogroup"]').querySelectorAll('button[data-production-type]')];
        const currentIndex = options.indexOf(button);
        const nextIndex = (currentIndex + (event.key === 'ArrowRight' ? 1 : -1) + options.length) % options.length;
        const nextButton = options[nextIndex];
        if (await changeProductionType(button.closest('.sch-prod-row'), nextButton.dataset.productionType)) {
            nextButton.focus();
        }
    });

    function updateRowActions() {
        const cards = [...rows.querySelectorAll('.sch-prod-row')];
        cards.forEach((row, index) => {
            row.querySelector('[data-row-number]').textContent = String(index + 1);
            const removeButton = row.querySelector('.remove-sch-prod-row');
            removeButton.disabled = cards.length <= 1 || row.dataset.hasHistory === 'true';
            removeButton.title = row.dataset.hasHistory === 'true'
                ? 'Item sudah punya riwayat, tidak dapat dihapus'
                : '';
            const upButton = row.querySelector('.move-sch-prod-item-up');
            const downButton = row.querySelector('.move-sch-prod-item-down');
            upButton.disabled = index === 0;
            downButton.disabled = index === cards.length - 1;
            upButton.setAttribute('aria-disabled', String(index === 0));
            downButton.setAttribute('aria-disabled', String(index === cards.length - 1));
            upButton.title = index === 0 ? 'Item pertama' : 'Pindahkan item ke atas';
            downButton.title = index === cards.length - 1 ? 'Item terakhir' : 'Pindahkan item ke bawah';
        });
    }

    function stockRowsSnapshot() {
        return [...rows.querySelectorAll('.sch-prod-row')].map((row) => ({
            key: row.dataset.stockPreviewKey,
            product_uid: row.querySelector('[data-total-field="product_uid"]').value || null,
            production_type: row.dataset.productionType,
            wip_code: row.querySelector('[data-field="wip_code"]').value,
            meter: row.dataset.totalMeter === '' ? null : Number(row.dataset.totalMeter),
        }));
    }

    let stockPreviewRequest = 0;
    async function previewStockImpact(previousRowsSnapshot, nextRowsSnapshot) {
        const url = form.dataset.stockImpactUrl;
        if (!url || JSON.stringify(previousRowsSnapshot) === JSON.stringify(nextRowsSnapshot)) return;

        const requestId = ++stockPreviewRequest;
        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value,
                },
                body: JSON.stringify({
                    source_prod_id: form.dataset.sourceProdId,
                    schedule_date: form.querySelector('[name="schedule_date"]').value,
                    shift: form.querySelector('[name="shift"]').value,
                    previous_rows: previousRowsSnapshot,
                    rows: nextRowsSnapshot,
                }),
            });
            if (!response.ok) throw new Error('Pratinjau dampak stok WIP gagal dimuat.');
            const result = await response.json();
            if (requestId !== stockPreviewRequest || !result.impacts?.length) return;
            if (!window.Swal?.fire) throw new Error('SweetAlert2 tidak tersedia untuk menampilkan dampak stok WIP.');

            const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (character) => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;',
            })[character]);
            const rowsHtml = result.impacts.map((impact) => `
                <tr>
                    <td class="px-2 py-1 text-left">${escapeHtml(impact.row)} → ${escapeHtml(impact.new_row)}</td>
                    <td class="px-2 py-1 text-left">${escapeHtml(impact.wip_code)}</td>
                    <td class="px-2 py-1 text-left">${escapeHtml(impact.before)}</td>
                    <td class="px-2 py-1 text-left">${escapeHtml(impact.after)}</td>
                </tr>`).join('');
            await window.Swal.fire({
                toast: true,
                position: 'top-end',
                title: 'Dampak perubahan prioritas stok WIP',
                html: `<div class="max-h-60 overflow-auto"><table class="w-full text-xs"><thead><tr><th class="px-2 py-1 text-left">Baris</th><th class="px-2 py-1 text-left">WIP Code</th><th class="px-2 py-1 text-left">Sebelum</th><th class="px-2 py-1 text-left">Sesudah</th></tr></thead><tbody>${rowsHtml}</tbody></table></div>`,
                showConfirmButton: false,
                timer: 9000,
                timerProgressBar: true,
                width: 'min(38rem, calc(100vw - 2rem))',
            });
        } catch (previewError) {
            console.error(previewError);
            if (window.Swal?.fire) {
                await window.Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'error',
                    title: previewError.message || 'Pratinjau dampak stok WIP gagal dimuat.',
                    showConfirmButton: false,
                    timer: 5000,
                });
            }
        }
    }

    function setProductTotals(row, meter, roll) {
        row.dataset.totalMeter = meter === null || meter === '' ? '' : String(Math.round(Number(meter)));
        row.dataset.totalRoll = roll === null || roll === '' ? '' : String(roll);
        row.querySelector('[data-total-field="meter"]').value = row.dataset.totalMeter;
        row.querySelector('[data-total-field="roll"]').value = row.dataset.totalRoll;
        validateHistoryRollMinimum(row);
    }

    function validateHistoryRollMinimum(row) {
        const minimum = Number(row.dataset.usedRoll) || 0;
        const sourceRoll = Number(row.dataset.sourceRoll) || 0;
        const sourceUid = row.querySelector('[data-total-field="source_product_uid"]').value
            || row.querySelector('[data-total-field="product_uid"]').value;
        const value = [...rows.querySelectorAll('.sch-prod-row')]
            .filter((candidate) => {
                const candidateSourceUid = candidate.querySelector('[data-total-field="source_product_uid"]').value
                    || candidate.querySelector('[data-total-field="product_uid"]').value;
                return sourceUid && candidateSourceUid === sourceUid;
            })
            .reduce((total, candidate) => total + (Number(candidate.dataset.totalRoll) || 0), 0);
        const input = row.querySelector('[data-field="roll"]');
        const invalid = row.dataset.hasHistory === 'true' && value < minimum && value < sourceRoll;
        input.setCustomValidity(invalid
            ? `Roll tidak boleh di bawah ${minimum.toLocaleString('id-ID')} yang sudah di-scan.`
            : '');
        input.toggleAttribute('aria-invalid', invalid);
    }

    function recalculateRoll(row) {
        const meterValue = row.dataset.totalMeter;
        const meter = Number(meterValue);
        const quantity = Number(row.querySelector('[data-field="qty_roll"]').value);
        const currentRoll = row.dataset.totalRoll;
        if (meterValue !== '' && meter > 0 && quantity > 0) {
            setProductTotals(row, meter, Math.ceil(meter / quantity));
        } else {
            setProductTotals(row, meterValue, currentRoll);
        }
    }

    function commitTotalInput(input) {
        const row = input.closest('.sch-prod-row');
        if (!row) return;

        input.dataset.pendingTotal = 'false';
        const field = input.dataset.field;
        const quantity = Number(row.querySelector('[data-field="qty_roll"]').value);
        const currentMeter = Number(row.dataset.totalMeter);
        const currentRoll = Number(row.dataset.totalRoll);
        if (field === 'meter') {
            const meter = input.value === '' ? '' : Math.round(Number(input.value));
            const roll = meter !== '' && quantity > 0 ? Math.ceil(meter / quantity) : currentRoll;
            setProductTotals(row, meter, Number.isFinite(roll) ? roll : '');
        } else {
            const roll = input.value === '' ? '' : Math.trunc(Number(input.value));
            const meter = roll !== '' && quantity > 0
                ? Math.round(roll * quantity)
                : currentMeter;
            setProductTotals(row, Number.isFinite(meter) ? meter : '', roll);
        }
        recalculateSchedule();
    }

    function createProductUid() {
        if (window.crypto?.randomUUID) {
            return window.crypto.randomUUID();
        }

        const bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');

        return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
    }

    function createStandaloneSegmentRow(parentRow, segment, insertAfter) {
        const item = Object.fromEntries([...parentRow.querySelectorAll('[data-field]')]
            .map((input) => [input.dataset.field, input.value]));
        const parentProductUidInput = parentRow.querySelector('[data-total-field="product_uid"]');
        if (!parentProductUidInput.value) {
            parentProductUidInput.value = createProductUid();
        }
        const sourceProductUid = parentRow.querySelector('[data-total-field="source_product_uid"]').value
            || parentProductUidInput.value
            || '';
        const preparation = Math.max(0, Math.trunc(Number(segment.preparation_minutes) || 0));
        const meter = segment.meter === null || segment.meter === undefined ? '' : Number(segment.meter);
        const roll = segment.roll === null || segment.roll === undefined ? '' : Number(segment.roll);
        const row = addRow({
            ...item,
            meter,
            total_meter: meter,
            roll,
            total_roll: roll,
            preparation_menit: preparation,
            preparation_segments: [preparation],
            process_minutes: segment.process_minutes ?? '',
            duration_minutes: segment.duration_minutes ?? '',
            start_time: segment.start_time ?? '',
            finish_time: segment.finish_time ?? '',
            product_uid: createProductUid(),
            source_product_uid: sourceProductUid || '',
            continuation_index: 0,
            is_urgent: parentRow.querySelector('[data-total-field="is_urgent"]').value === '1',
            urgent_note: parentRow.querySelector('[data-total-field="urgent_note"]').value,
            anchor_product_uid: parentRow.querySelector('[data-total-field="anchor_product_uid"]').value,
            anchor_slot_no: parentRow.querySelector('[data-total-field="anchor_slot_no"]').value,
            has_history: false,
            history_count: 0,
            used_meter: 0,
            used_roll: 0,
            confirm_history_change: false,
        }, undefined, insertAfter);

        row.dataset.standaloneSplit = 'true';
        return row;
    }

    function applyStandaloneSegment(row, segment) {
        const meter = segment.meter === null || segment.meter === undefined
            ? ''
            : String(Math.round(Number(segment.meter)));
        const roll = segment.roll === null || segment.roll === undefined
            ? ''
            : String(Math.trunc(Number(segment.roll)));
        const preparation = Math.max(0, Math.trunc(Number(segment.preparation_minutes) || 0));

        row.dataset.standaloneSplit = 'true';
        row.dataset.totalMeter = meter;
        row.dataset.totalRoll = roll;
        row.querySelector('[data-total-field="meter"]').value = meter;
        row.querySelector('[data-total-field="roll"]').value = roll;
        row.querySelector('[data-total-field="preparation"]').value = preparation;
        row.querySelector('[data-field="meter"]').value = meter;
        row.querySelector('[data-field="roll"]').value = roll;
        row.querySelector('[data-field="preparation_menit"]').value = preparation;
        row.querySelector('[data-field="process_minutes"]').value = segment.process_minutes ?? '';
        row.querySelector('[data-field="duration_minutes"]').value = segment.duration_minutes ?? '';
        row.querySelector('[data-field="start_time"]').value = segment.start_time ?? '';
        row.querySelector('[data-field="finish_time"]').value = segment.finish_time ?? '';
        row.querySelector('[data-total-field="continuation_index"]').value = '0';
    }

    function mergeLinkedStandaloneRows() {
        const rowEntries = [...rows.querySelectorAll('.sch-prod-row')].map((row) => ({
            node: row,
            product_uid: row.querySelector('[data-total-field="product_uid"]').value,
            source_product_uid: row.querySelector('[data-total-field="source_product_uid"]').value,
        }));
        const groups = window.groupSchProdRowsByLineage(rowEntries);
        const activeElement = document.activeElement;

        groups.forEach(({ source_product_uid: sourceUid, rows: group }) => {
            const rootEntry = group.find((entry) => entry.product_uid === sourceUid);
            if (!rootEntry) return;

            const rootRow = rootEntry.node;
            const descendants = group.filter((entry) => entry.node !== rootRow);
            if (descendants.length === 0 || descendants.some(({ node }) => node.dataset.hasHistory === 'true')) {
                return;
            }

            const fieldsToMatch = [...rootRow.querySelectorAll('[data-field]')]
                .map((input) => input.dataset.field)
                .filter((field) => ![
                    'meter',
                    'roll',
                    'preparation_menit',
                    'process_minutes',
                    'duration_minutes',
                    'start_time',
                    'finish_time',
                ].includes(field));
            const sharedFieldsMatch = group.every(({ node }) => fieldsToMatch.every((field) => (
                node.querySelector(`[data-field="${field}"]`)?.value
                    === rootRow.querySelector(`[data-field="${field}"]`)?.value
            )));
            const sharedTotalsMatch = ['is_urgent', 'urgent_note', 'anchor_product_uid', 'anchor_slot_no']
                .every((field) => group.every(({ node }) => (
                    node.querySelector(`[data-total-field="${field}"]`)?.value
                        === rootRow.querySelector(`[data-total-field="${field}"]`)?.value
                )));
            if (!sharedFieldsMatch || !sharedTotalsMatch) return;

            const sumDataset = (field) => {
                const values = group.map(({ node }) => node.dataset[field]);
                if (values.some((value) => value === '' || !Number.isFinite(Number(value)))) return null;

                return values.reduce((total, value) => total + Number(value), 0);
            };
            const totalMeter = sumDataset('totalMeter');
            const totalRoll = sumDataset('totalRoll');
            const sourceRoll = sumDataset('sourceRoll');
            const preparationValues = group.map(({ node }) => Number(
                node.querySelector('[data-field="preparation_menit"]').value,
            ));
            if (
                totalMeter === null
                || totalRoll === null
                || preparationValues.some((value) => !Number.isFinite(value))
            ) {
                return;
            }

            const totalPreparation = preparationValues.reduce(
                (total, value) => total + Math.max(0, Math.trunc(value)),
                0,
            );
            const totalProcess = group.reduce((total, { node }) => (
                total + Math.max(0, Math.trunc(Number(
                    node.querySelector('[data-field="process_minutes"]').value,
                ) || 0))
            ), 0);
            rootRow.dataset.totalMeter = String(Math.round(totalMeter));
            rootRow.dataset.totalRoll = String(totalRoll);
            rootRow.dataset.sourceRoll = String(Math.max(sourceRoll ?? 0, totalRoll));
            rootRow.querySelector('[data-total-field="meter"]').value = rootRow.dataset.totalMeter;
            rootRow.querySelector('[data-total-field="roll"]').value = rootRow.dataset.totalRoll;
            rootRow.querySelector('[data-field="meter"]').value = rootRow.dataset.totalMeter;
            rootRow.querySelector('[data-field="roll"]').value = rootRow.dataset.totalRoll;
            rootRow.querySelector('[data-total-field="preparation"]').value = String(totalPreparation);
            rootRow.querySelector('[data-field="preparation_menit"]').value = String(totalPreparation);
            rootRow._schProdInitialPreparationSegments = [totalPreparation];
            if (rootRow.dataset.manualTime === 'true') {
                rootRow.querySelector('[data-field="process_minutes"]').value = String(totalProcess);
            }
            delete rootRow.dataset.standaloneSplit;

            const focusedDescendant = descendants.find(({ node }) => node.contains(activeElement));
            const focusedField = focusedDescendant ? activeElement.dataset.field : null;
            descendants.forEach(({ node }) => node.remove());
            rootRow._schProdContinuationRows = [];
            if (focusedField) {
                [...rootRow.querySelectorAll('[data-field]')]
                    .find((input) => input.dataset.field === focusedField)
                    ?.focus({ preventScroll: true });
            }
        });
    }

    function createReadonlyPauseRow(pause) {
        const pauseRow = readonlyRowTemplate.content.firstElementChild.cloneNode(true);
        pauseRow.classList.add('sch-prod-break-row');
        pauseRow.querySelector('[data-readonly-kind-label]').textContent = 'Jeda';
        pauseRow.querySelector('[data-readonly-start]').textContent = pause.start;
        pauseRow.querySelector('[data-readonly-finish]').textContent = pause.end;
        const duration = Math.max(0, Number(pause.end.split(':')[0]) * 60 + Number(pause.end.split(':')[1])
            - Number(pause.start.split(':')[0]) * 60 - Number(pause.start.split(':')[1]));
        pauseRow.querySelector('[data-readonly-label]').textContent = `${pause.label} · ${duration} menit`;
        return pauseRow;
    }

    function recalculateSchedule() {
        [...rows.querySelectorAll('.sch-prod-row')]
            .forEach((row) => configureProductionType(row, row.dataset.productionType));
        mergeLinkedStandaloneRows();
        const productRows = [...rows.querySelectorAll('.sch-prod-row')];
        const activeScheduleConfiguration = window.getSchProdConfigurationForDate(
            scheduleConfiguration,
            form.querySelector('[name="schedule_date"]').value,
            shiftInput.value,
            overtimeStartInput?.value,
            overtimeEndInput?.value,
            scheduleModeInput.value,
        );
        let anchorStart = activeScheduleConfiguration.start_time;
        const focusedElement = rows.contains(document.activeElement) ? document.activeElement : null;
        const activeRows = productRows.filter((row) => row.querySelector('[data-field="id_barang"]').value.trim() !== '');
        const items = activeRows.map((row) => {
            const preparationSegments = row._schProdInitialPreparationSegments?.length > 1
                ? [...row._schProdInitialPreparationSegments]
                : [Math.max(0, Math.trunc(Number(
                    row.querySelector('[data-field="preparation_menit"]').value,
                ) || 0))];
            const preparationTotal = preparationSegments.reduce((sum, minutes) => sum + minutes, 0);
            row.querySelector('[data-total-field="preparation"]').value = preparationTotal;

            const isTrial = row.dataset.productionType === 'trial';
            return {
                production_type: isTrial ? 'trial' : 'regular',
                source_product_uid: row.querySelector('[data-total-field="source_product_uid"]').value,
                continuation_index: Number(row.querySelector('[data-total-field="continuation_index"]').value || 0),
                no_setting: row.querySelector('[data-field="no_setting"]').value,
                start_time: isTrial && row.dataset.trialStartManual === 'true'
                    ? row.querySelector('[data-field="start_time"]').value
                    : '',
                process_minutes: row.querySelector('[data-field="process_minutes"]').value,
                roll: row.dataset.totalRoll,
                speed: row.querySelector('[data-field="speed"]').value,
                meter: row.dataset.totalMeter,
                qty_roll: row.querySelector('[data-field="qty_roll"]').value,
                preparation_menit: preparationTotal,
                preparation_segments: preparationSegments,
            };
        });
        const schedule = window.calculateSchProdSchedule(items, activeScheduleConfiguration);
        const resultsByRow = new Map(activeRows.map((row, index) => [row, schedule.products[index]]));
        const pendingRow = productRows.find((row) => {
            const id = row.querySelector('[data-field="id_barang"]').value.trim();
            if (!id) {
                return true;
            }

            return resultsByRow.get(row)?.time_status === 'incomplete';
        });
        const pendingAnchor = pendingRow
            ? window.resolveSchProdStartAnchor(
                schedule.finish_time || activeScheduleConfiguration.start_time,
                activeScheduleConfiguration.start_time,
                activeScheduleConfiguration.pauses,
                activeScheduleConfiguration.overtime_end,
            )
            : null;
        if (pendingRow && pendingAnchor) {
            pendingRow.dataset.pendingStartAnchor = pendingAnchor;
        }
        const pendingAnchorMinute = pendingAnchor
            ? window.getSchProdTimeMinute(
                pendingAnchor,
                activeScheduleConfiguration.pauses,
                activeScheduleConfiguration.overtime_end,
            )
            : null;
        const visiblePauses = window.getVisibleSchProdPauses(
            schedule,
            activeScheduleConfiguration,
            pendingAnchorMinute,
        );
        const productEvents = [];
        const pauseEvents = [];

        productRows.forEach((row, index) => {
            const result = resultsByRow.get(row);
            const startInput = row.querySelector('[data-field="start_time"]');
            const finishInput = row.querySelector('[data-field="finish_time"]');
            const status = row.querySelector('[data-time-status]');
            if (!result) {
                startInput.value = window.resolveSchProdStartAnchor(
                    anchorStart,
                    activeScheduleConfiguration.start_time,
                    visiblePauses,
                    activeScheduleConfiguration.overtime_end,
                );
                row.dataset.pendingStartAnchor = startInput.value;
                finishInput.value = '';
                status.textContent = '';
                productEvents.push({
                    start: startInput.value,
                    startMinute: window.getSchProdTimeMinute(
                        startInput.value,
                        visiblePauses,
                        activeScheduleConfiguration.overtime_end,
                    ),
                    node: row,
                });
                anchorStart = startInput.value;
                return;
            }
            const segments = result?.segments ?? [];
            const standaloneSegments = window.getSchProdStandaloneSegments(segments);
            const firstSegment = standaloneSegments[0] ?? segments[0];
            const calculatedFields = window.getSchProdCalculatedFields(result);
            const isSplit = standaloneSegments.length > 1 && window.hasSchProdPauseGap(segments);
            const previousContinuations = row._schProdContinuationRows ?? [];
            const standaloneSegmentRows = [];
            previousContinuations.forEach((continuationRow) => continuationRow.remove());
            row._schProdContinuationRows = [];

            if (isSplit) {
                applyStandaloneSegment(row, firstSegment);
                let insertAfter = row;
                standaloneSegments.slice(1).forEach((segment) => {
                    const standaloneRow = createStandaloneSegmentRow(row, segment, insertAfter);
                    applyStandaloneSegment(standaloneRow, segment);
                    standaloneSegmentRows.push({ segment, row: standaloneRow });
                    insertAfter = standaloneRow;
                });
                validateHistoryRollMinimum(row);
            }

            startInput.value = isSplit
                ? firstSegment.start_time
                : result?.start_time
                    || row.dataset.pendingStartAnchor
                    || window.resolveSchProdStartAnchor(
                        anchorStart,
                        activeScheduleConfiguration.start_time,
                        visiblePauses,
                        activeScheduleConfiguration.overtime_end,
                    );
            finishInput.value = isSplit ? firstSegment.finish_time : result?.finish_time || '';
            anchorStart = finishInput.value || startInput.value || anchorStart;
            const totalMeter = Number(row.dataset.totalMeter);
            const totalRoll = Number(row.dataset.totalRoll);
            const meterInput = row.querySelector('[data-field="meter"]');
            const rollInput = row.querySelector('[data-field="roll"]');
            if (isSplit || row.dataset.standaloneSplit === 'true') {
                meterInput.min = '0';
                rollInput.min = '0';
            } else if (segments.length > 1) {
                meterInput.removeAttribute('min');
                rollInput.removeAttribute('min');
            } else {
                meterInput.min = '0';
                rollInput.min = String(Math.min(
                    Number(row.dataset.usedRoll) || 0,
                    Number(row.dataset.sourceRoll) || 0,
                ));
            }
            meterInput.value = isSplit ? firstSegment.meter ?? '' : row.dataset.totalMeter;
            rollInput.value = isSplit ? firstSegment.roll ?? '' : row.dataset.totalRoll;
            validateHistoryRollMinimum(row);
            if (!isSplit && row.dataset.manualTime !== 'true' && calculatedFields) {
                row.querySelector('[data-field="preparation_menit"]').value = calculatedFields.preparation;
                row.querySelector('[data-field="process_minutes"]').value = calculatedFields.process;
            }
            const manualDuration = Math.max(0, Math.trunc(Number(
                row.querySelector('[data-total-field="preparation"]').value,
            ) || 0))
                + Math.max(0, Math.trunc(Number(row.querySelector('[data-field="process_minutes"]').value) || 0));
            row.querySelector('[data-field="duration_minutes"]').value = isSplit
                ? (firstSegment?.duration_minutes ?? '')
                : row.dataset.manualTime === 'true'
                    ? (manualDuration || '')
                    : (result?.duration_minutes ?? '');
            const totalLabel = segments.length > 1 && !isSplit
                ? `Total produk: ${totalMeter.toLocaleString('id-ID', { maximumFractionDigits: 0 })} m / ${totalRoll.toLocaleString('id-ID')} roll`
                : '';
            meterInput.title = totalLabel;
            rollInput.title = totalLabel;
            status.textContent = '';

            if (result?.time_status === 'overlap') {
                status.textContent = 'Waktu bertumpang tindih';
            } else if (result?.time_status === 'blocked') {
                status.textContent = 'Menunggu kelengkapan data pada baris sebelumnya.';
            }

            const productStart = startInput.value || productEvents[productEvents.length - 1]?.start || '00:00';
            productEvents.push({
                start: productStart,
                startMinute: window.getSchProdTimeMinute(
                    productStart,
                    visiblePauses,
                    activeScheduleConfiguration.overtime_end,
                ),
                node: row,
            });
            standaloneSegmentRows.forEach(({ segment, row: segmentRow }) => {
                productEvents.push({
                    start: segment.start_time,
                    startMinute: window.getSchProdTimeMinute(
                        segment.start_time,
                        visiblePauses,
                        activeScheduleConfiguration.overtime_end,
                    ),
                    node: segmentRow,
                });
            });
            row._schProdContinuationRows = standaloneSegmentRows.map(({ row: segmentRow }) => segmentRow);
            row._schProdInitialPreparationSegments = null;
        });

        visiblePauses.forEach((pause) => {
            pauseEvents.push({
                start: pause.start,
                end: pause.end,
                startMinute: pause.startMinute,
                endMinute: pause.endMinute,
                node: createReadonlyPauseRow(pause),
            });
        });

        const events = window.orderSchProdEvents(productEvents, pauseEvents);
        const desiredNodes = new Set(events.map((event) => event.node));
        [...rows.children].forEach((row) => {
            if (!desiredNodes.has(row)) {
                row.remove();
            }
        });
        let referenceNode = rows.firstElementChild;
        events.forEach((event) => {
            if (event.node === referenceNode) {
                referenceNode = referenceNode.nextElementSibling;
                return;
            }

            rows.insertBefore(event.node, referenceNode);
        });
        if (focusedElement instanceof HTMLElement && document.activeElement !== focusedElement) {
            focusedElement.focus({ preventScroll: true });
        }

        const warnings = [];
        timeWarning.textContent = warnings.join(' ');
        timeWarning.classList.toggle('hidden', warnings.length === 0);
        const currentActiveRows = [...rows.querySelectorAll('.sch-prod-row')]
            .filter((row) => row.querySelector('[data-field="id_barang"]').value.trim() !== '');
        const totals = (productionType) => currentActiveRows
            .filter((row) => row.dataset.productionType === productionType)
            .reduce((sum, row) => ({
                meter: sum.meter + (Number(row.dataset.totalMeter) || 0),
                roll: sum.roll + (Number(row.dataset.totalRoll) || 0),
            }), { meter: 0, roll: 0 });
        const regularTotals = totals('regular');
        const trialTotals = totals('trial');
        summaryRegular.textContent = `${regularTotals.meter.toLocaleString('id-ID', { maximumFractionDigits: 0 })} m · ${regularTotals.roll.toLocaleString('id-ID')} roll`;
        summaryTrial.textContent = `${trialTotals.meter.toLocaleString('id-ID', { maximumFractionDigits: 0 })} m · ${trialTotals.roll.toLocaleString('id-ID')} roll`;
        summaryFinish.textContent = schedule.finish_time || '—';
        summaryOvertime.textContent = schedule.overtime ? 'Lanjut produksi' : 'Tidak';
        updateRowActions();
    }

    async function loadItem(row) {
        const id = row.querySelector('[data-field="id_barang"]').value.trim();
        if (!id) return;
        const previousSnapshot = JSON.parse(row.dataset.currentSnapshot || '{}');
        if (row.dataset.hasHistory === 'true' && id !== String(previousSnapshot.id_barang ?? '')) {
            row.querySelector('[data-field="id_barang"]').value = previousSnapshot.id_barang ?? '';
        }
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
            const nextSnapshot = snapshotFrom({ ...previousSnapshot, ...item, id_barang: id });
            const confirmInput = row.querySelector('[data-total-field="confirm_history_change"]');
            if (row.dataset.hasHistory === 'true'
                && snapshotsDiffer(previousSnapshot, nextSnapshot)
                && confirmInput.value !== '1') {
                if (!await confirmHistoricalChange(row)) {
                    setCurrentSnapshot(row, previousSnapshot);
                    return;
                }
                confirmInput.value = '1';
            }
            setCurrentSnapshot(row, nextSnapshot);
            configureProductionType(row, row.dataset.productionType);
            recalculateRoll(row);
            recalculateSchedule();
        } catch (exception) {
            if (Number(row.dataset.lookupVersion) !== lookupVersion) return;
            error.textContent = exception.message || 'Item Master gagal dimuat.';
            error.classList.remove('hidden');
            if (row.dataset.hasHistory === 'true') {
                setCurrentSnapshot(row, JSON.parse(row.dataset.currentSnapshot || '{}'));
            }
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
    importButton.addEventListener('click', () => importFile.click());
    importFile.addEventListener('change', async () => {
        const file = importFile.files?.[0];
        if (!file) return;

        importButton.disabled = true;
        importStatus.textContent = 'Memproses file import...';
        importStatus.className = 'mt-1 whitespace-pre-line text-xs text-gray-500 dark:text-gray-400';

        try {
            const payload = new FormData();
            payload.append('file', file);
            payload.append('schedule_date', form.querySelector('[name="schedule_date"]').value);
            if (form.dataset.sourceProdId) {
                payload.append('source_prod_id', form.dataset.sourceProdId);
            }
            const response = await fetch(form.dataset.importUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value,
                },
                body: payload,
            });
            const result = await response.json();
            if (!response.ok) {
                const details = Array.isArray(result.errors)
                    ? result.errors
                    : Object.values(result.errors ?? {}).flat();
                throw new Error(details.length ? details.join('\n') : result.message ?? 'File gagal diproses.');
            }

            const importedItems = Array.isArray(result.items) ? result.items : [];
            if (importedItems.length === 0) {
                throw new Error('File tidak berisi baris schedule yang dapat diimpor.');
            }

            const hasExistingData = [...rows.querySelectorAll('.sch-prod-row')].some((row) => (
                [...row.querySelectorAll('[data-field]')].some((input) => (
                    input.value.trim() !== ''
                    && !(input.dataset.field === 'id_barang' && input.value === 'TRIAL')
                ))
            ));
            if (hasExistingData) {
                const confirmed = window.Swal?.fire
                    ? (await window.Swal.fire({
                        icon: 'warning',
                        title: 'Ganti semua baris schedule?',
                        text: `Import akan menggantikan baris saat ini dengan ${importedItems.length} baris. Item yang cocok berdasarkan No. ID akan mempertahankan riwayat scan; jumlah roll tidak boleh di bawah jumlah yang sudah discan.`,
                        showCancelButton: true,
                        confirmButtonText: 'Ganti baris',
                        cancelButtonText: 'Batal',
                        reverseButtons: true,
                    })).isConfirmed
                    : window.confirm(`Import akan menggantikan semua baris dengan ${importedItems.length} baris. Item yang cocok berdasarkan No. ID mempertahankan riwayat scan. Lanjutkan?`);
                if (!confirmed) {
                    importStatus.textContent = 'Import dibatalkan. Baris saat ini tidak berubah.';
                    return;
                }
            }

            rows.replaceChildren();
            nextIndex = 0;
            importedItems.forEach((item, index) => addRow(item, index));
            rows.querySelectorAll('.sch-prod-row[data-is-urgent="true"]')
                .forEach((row) => reanchorUrgentPositionToRowOrder(row));
            updateItemInputNames();
            updateUrgentPositionOptions();
            recalculateSchedule();
            importStatus.textContent = `${result.count ?? importedItems.length} baris berhasil dimuat. Tinjau data, lalu pilih Simpan Schedule.`;
            importStatus.className = 'mt-1 whitespace-pre-line text-xs text-success-600 dark:text-success-400';
        } catch (importError) {
            console.error('Gagal mengimpor schedule dari file.', importError);
            importStatus.textContent = importError.message || 'File gagal diproses. Periksa format dan isi file.';
            importStatus.className = 'mt-1 whitespace-pre-line text-xs text-error-500';
        } finally {
            importButton.disabled = false;
            importFile.value = '';
        }
    });
    if (carryoverButton) {
        carryoverButton.addEventListener('click', async () => {
            carryoverButton.disabled = true;
            carryoverStatus.textContent = 'Menghitung sisa schedule kemarin...';
            carryoverStatus.className = 'mt-1 whitespace-pre-line text-xs text-gray-500 dark:text-gray-400';

            try {
                const response = await fetch(form.dataset.carryoverUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value,
                    },
                    body: JSON.stringify({ source_prod_id: form.dataset.sourceProdId }),
                });
                const result = await response.json();
                if (!response.ok) {
                    throw new Error(result.message ?? 'Sisa schedule kemarin gagal dihitung.');
                }

                const existingCarryovers = new Set(
                    [...rows.querySelectorAll('[data-total-field="carryover_source_product_uid"]')]
                        .map((input) => input.value)
                        .filter(Boolean),
                );
                const candidates = (result.items ?? []).filter((item) => (
                    item.carryover_source_product_uid
                    && !existingCarryovers.has(item.carryover_source_product_uid)
                ));
                if (candidates.length === 0) {
                    const warningText = (result.warnings ?? []).join('\n');
                    carryoverStatus.textContent = result.source_schedule
                        ? `Tidak ada sisa baru untuk ditambahkan.${warningText ? `\n${warningText}` : ''}`
                        : 'Schedule kemarin untuk tanggal dan shift ini tidak ditemukan.';
                    carryoverStatus.className = 'mt-1 whitespace-pre-line text-xs text-gray-500 dark:text-gray-400';
                    return;
                }

                const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;',
                })[character]);
                const warningHtml = (result.warnings ?? []).length
                    ? `<p class="mb-3 text-left text-xs text-warning-600">${result.warnings.map(escapeHtml).join('<br>')}</p>`
                    : '';
                const rowsHtml = candidates.map((item, index) => `
                    <tr>
                        <td class="px-2 py-1"><input type="checkbox" data-carryover-index="${index}" checked></td>
                        <td class="px-2 py-1 text-left">${escapeHtml(item.id_barang || 'TRIAL')}</td>
                        <td class="px-2 py-1 text-right">${Number(item.roll).toLocaleString('id-ID')}</td>
                        <td class="px-2 py-1 text-right">${Number(item.meter).toLocaleString('id-ID')} m${item.carryover_meter_estimated ? ' · estimasi' : ''}</td>
                    </tr>
                `).join('');
                const previewHtml = `
                    ${warningHtml}
                    <p class="mb-2 text-left text-xs">Sumber: ${escapeHtml(result.source_schedule.prod_id)} (${escapeHtml(result.source_schedule.schedule_date)}). Item terpilih akan ditambahkan ke urutan paling awal.</p>
                    <div class="max-h-64 overflow-auto">
                        <table class="w-full text-xs">
                            <thead><tr><th></th><th class="px-2 py-1 text-left">No. ID</th><th class="px-2 py-1 text-right">Sisa roll</th><th class="px-2 py-1 text-right">Sisa meter</th></tr></thead>
                            <tbody>${rowsHtml}</tbody>
                        </table>
                    </div>
                `;
                let selectedIndexes = candidates.map((_, index) => index);
                if (window.Swal?.fire) {
                    const confirmation = await window.Swal.fire({
                        icon: 'info',
                        title: `Sisa schedule ${result.source_schedule.prod_id}`,
                        html: previewHtml,
                        showCancelButton: true,
                        confirmButtonText: 'Tambahkan ke awal',
                        cancelButtonText: 'Batal',
                        reverseButtons: true,
                        preConfirm: () => {
                            const selected = [...document.querySelectorAll('[data-carryover-index]:checked')]
                                .map((input) => Number(input.dataset.carryoverIndex));
                            if (selected.length === 0) {
                                window.Swal.showValidationMessage('Pilih minimal satu item sisa.');
                            }
                            return selected;
                        },
                    });
                    if (!confirmation.isConfirmed) return;
                    selectedIndexes = confirmation.value ?? [];
                } else if (!window.confirm(`Tambahkan ${candidates.length} item sisa ke awal schedule?`)) {
                    return;
                }

                const firstExistingRow = rows.querySelector('.sch-prod-row');
                const addedRows = [];
                selectedIndexes.forEach((index) => {
                    const item = candidates[index];
                    if (!item) return;
                    addedRows.push(addRow(item));
                });
                addedRows.forEach((row) => rows.insertBefore(row, firstExistingRow));
                rows.querySelectorAll('.sch-prod-row[data-is-urgent="true"]')
                    .forEach((row) => reanchorUrgentPositionToRowOrder(row));
                updateItemInputNames();
                updateUrgentPositionOptions();
                recalculateSchedule();
                const estimatedCount = selectedIndexes.filter((index) => candidates[index]?.carryover_meter_estimated).length;
                carryoverStatus.textContent = `${addedRows.length} item sisa ditambahkan di awal.${estimatedCount ? ` Periksa meter estimasi pada ${estimatedCount} item.` : ''}`;
                carryoverStatus.className = 'mt-1 whitespace-pre-line text-xs text-success-600 dark:text-success-400';
            } catch (carryoverError) {
                console.error('Gagal mengambil sisa schedule kemarin.', carryoverError);
                carryoverStatus.textContent = carryoverError.message || 'Sisa schedule kemarin gagal dihitung.';
                carryoverStatus.className = 'mt-1 whitespace-pre-line text-xs text-error-500';
            } finally {
                carryoverButton.disabled = false;
            }
        });
    }
    form.querySelector('[name="schedule_date"]').addEventListener('change', recalculateSchedule);
    rows.addEventListener('change', (event) => {
        if (event.target.matches('[data-field="id_barang"]')) {
            loadItem(event.target.closest('.sch-prod-row'));
        } else if (event.target.matches('[data-field="production_type"]')) {
            configureProductionType(event.target.closest('.sch-prod-row'), event.target.value);
        } else if (event.target.matches('[data-field="meter"], [data-field="roll"]')) {
            commitTotalInput(event.target);
        } else if (event.target.matches('[data-field="start_time"]')) {
            const input = event.target;
            const row = input.closest('.sch-prod-row');
            if (row.dataset.productionType === 'trial') {
                row.dataset.trialStartManual = input.value ? 'true' : 'false';
                recalculateSchedule();
            }
        } else if (event.target.matches('[data-field="preparation_menit"], [data-field="process_minutes"]')) {
            recalculateSchedule();
        } else if (snapshotFields.includes(event.target.dataset.field)) {
            const input = event.target;
            const row = input.closest('.sch-prod-row');
            const currentSnapshot = JSON.parse(row.dataset.currentSnapshot || '{}');
            const nextSnapshot = { ...currentSnapshot, [input.dataset.field]: input.value };
            if (input.dataset.field === 'size_foam') {
                nextSnapshot.size_foam_display = input.value;
            } else if (input.dataset.field === 'tricot') {
                nextSnapshot.tricot_display = input.value;
            }
            const confirmInput = row.querySelector('[data-total-field="confirm_history_change"]');
            if (row.dataset.hasHistory === 'true'
                && snapshotsDiffer(currentSnapshot, nextSnapshot)
                && confirmInput.value !== '1') {
                const proposedValue = input.value;
                const displayField = input.dataset.field === 'size_foam'
                    ? 'size_foam_display'
                    : input.dataset.field === 'tricot' ? 'tricot_display' : input.dataset.field;
                input.value = currentSnapshot[displayField] ?? currentSnapshot[input.dataset.field] ?? '';
                confirmHistoricalChange(row).then((confirmed) => {
                    if (!confirmed) {
                        return;
                    }
                    confirmInput.value = '1';
                    row.dataset.currentSnapshot = JSON.stringify(nextSnapshot);
                    input.value = proposedValue;
                    if (input.dataset.field === 'size_foam') {
                        row.querySelector('[data-size-foam-value]').value = proposedValue;
                    } else if (input.dataset.field === 'tricot') {
                        row.querySelector('[data-tricot-value]').value = proposedValue;
                    }
                    configureProductionType(row, row.dataset.productionType);
                    recalculateRoll(row);
                    recalculateSchedule();
                });
                return;
            }
            row.dataset.currentSnapshot = JSON.stringify(nextSnapshot);
            if (input.dataset.field === 'size_foam') {
                row.querySelector('[data-size-foam-value]').value = input.value;
            } else if (input.dataset.field === 'tricot') {
                row.querySelector('[data-tricot-value]').value = input.value;
            }
            input.title = input.dataset.field === 'size_foam'
                ? input.value || 'Format: 180000X1620X03.4 MM'
                : input.value;
            if (input.dataset.field === 'no_setting') {
                configureProductionType(row, row.dataset.productionType);
            }
            recalculateRoll(row);
            recalculateSchedule();
        }
    });
    rows.addEventListener('input', (event) => {
        if (event.target.matches('[data-field="no_setting"]')) {
            const row = event.target.closest('.sch-prod-row');
            const previousManualTime = row.dataset.manualTime;
            configureProductionType(row, row.dataset.productionType);
            if (previousManualTime !== row.dataset.manualTime) {
                recalculateSchedule();
            }
        } else if (event.target.matches('[data-field="qty_roll"], [data-field="speed"]')) {
            const row = event.target.closest('.sch-prod-row');
            const previousManualTime = row.dataset.manualTime;
            configureProductionType(row, row.dataset.productionType);
            if (previousManualTime !== row.dataset.manualTime) {
                recalculateSchedule();
            }
        } else if (event.target.matches('[data-field="meter"], [data-field="roll"]')) {
            event.target.dataset.pendingTotal = 'true';
            updateUrgentPositionOptions();
        } else if (event.target.matches('[data-field="preparation_menit"], [data-field="process_minutes"]')) {
            recalculateSchedule();
        }
    });
    document.getElementById('sch-prod-form').addEventListener('submit', () => {
        const activeInput = document.activeElement;
        if (activeInput instanceof HTMLInputElement
            && activeInput.matches('[data-field="meter"], [data-field="roll"]')
            && activeInput.dataset.pendingTotal === 'true') {
            commitTotalInput(activeInput);
        }
        rows.querySelectorAll('.sch-prod-row[data-production-type="trial"]').forEach((row) => {
            if (row.dataset.trialStartManual !== 'true') {
                row.querySelector('[data-field="start_time"]').value = '';
            }
        });

        updateItemInputNames();
        const itemsPayload = form.querySelector('[name="_items_payload"]');
        const items = window.serializeSchProdItems(new FormData(form));
        if (items.length === 0) {
            event.preventDefault();
            const error = document.getElementById('item-master-error');
            error.textContent = 'Baris schedule tidak dapat disiapkan. Muat ulang halaman lalu coba kembali.';
            error.classList.remove('hidden');
            return;
        }
        itemsPayload.value = JSON.stringify(items);
        form.querySelectorAll('[name^="items["]').forEach((input) => input.removeAttribute('name'));
    });

    async function confirmRowRemoval() {
        if (window.Swal?.fire) {
            try {
                const result = await window.Swal.fire({
                    icon: 'warning',
                    title: 'Hapus baris schedule?',
                    text: 'Baris schedule ini sudah terisi. Data pada baris akan dihapus.',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, hapus baris',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#d92d20',
                    cancelButtonColor: '#667085',
                    reverseButtons: true,
                    focusCancel: true,
                    width: 'min(28rem, calc(100vw - 2rem))',
                    customClass: { popup: 'delete-confirm-popup' },
                });

                return result.isConfirmed;
            } catch (error) {
                console.error('Gagal menampilkan konfirmasi hapus baris schedule.', error);
            }
        }

        return window.confirm('Hapus baris schedule ini? Data pada baris akan dihapus.');
    }

    rows.addEventListener('click', async (event) => {
        const typeButton = event.target.closest('button[data-production-type]');
        if (typeButton) {
            return;
        }
        const addBelowButton = event.target.closest('.add-sch-prod-row-below');
        if (addBelowButton && !addBelowButton.disabled) {
            event.preventDefault();
            const scrollX = window.scrollX;
            const scrollY = window.scrollY;
            const card = addBelowButton.closest('.sch-prod-row');
            const newRow = addRow({}, undefined, card);
            recalculateSchedule();
            newRow.querySelector('[data-field="id_barang"]').focus({ preventScroll: true });
            moveAnnouncement.textContent = `Baris baru ditambahkan setelah baris ${card.querySelector('[data-row-number]').textContent}`;
            window.requestAnimationFrame(() => window.scrollTo(scrollX, scrollY));
            return;
        }
        const moveButton = event.target.closest('.move-sch-prod-item-up, .move-sch-prod-item-down');
        if (moveButton && !moveButton.disabled) {
            event.preventDefault();
            const scrollX = window.scrollX;
            const scrollY = window.scrollY;
            const card = moveButton.closest('.sch-prod-row');
            const productRows = [...rows.querySelectorAll('.sch-prod-row')];
            const previousRows = stockRowsSnapshot();
            const previousPosition = productRows.indexOf(card) + 1;
            const direction = moveButton.classList.contains('move-sch-prod-item-up') ? 'up' : 'down';
            if (window.moveSchProdRow(productRows, card, direction)) {
                window.reanchorSchProdTrial(card);
                if (card.dataset.isUrgent === 'true') {
                    reanchorUrgentPositionToRowOrder(card);
                }
                updateUrgentPositionOptions();
                recalculateSchedule();
                const newPosition = [...rows.querySelectorAll('.sch-prod-row')].indexOf(card) + 1;
                moveAnnouncement.textContent = `Baris ${previousPosition} dipindah ke urutan ${newPosition}`;
                card.classList.add('bg-brand-50', 'dark:bg-brand-500/10', 'transition-colors');
                card.style.transitionDuration = '600ms';
                window.setTimeout(() => {
                    card.classList.remove('bg-brand-50', 'dark:bg-brand-500/10');
                    card.style.transitionDuration = '';
                }, 600);
                moveButton.focus({ preventScroll: true });
                window.requestAnimationFrame(() => window.scrollTo(scrollX, scrollY));
                void previewStockImpact(previousRows, stockRowsSnapshot());
            }
            return;
        }
        const button = event.target.closest('.remove-sch-prod-row');
        if (button && !button.disabled) {
            const card = button.closest('.sch-prod-row');
            const hasValues = [...card.querySelectorAll('[data-field]')].some((input) => input.value.trim() !== '');
            if (hasValues) {
                button.disabled = true;
                let confirmed = false;
                try {
                    confirmed = await confirmRowRemoval();
                } finally {
                    button.disabled = false;
                }
                if (!confirmed) return;
            }
            card.remove();
            recalculateSchedule();
        }
    });

    deferUrgentPositionRefresh = true;
    const activeScheduleConfiguration = window.getSchProdConfigurationForDate(
        scheduleConfiguration,
        form.querySelector('[name="schedule_date"]').value,
        shiftInput.value,
        overtimeStartInput?.value,
        overtimeEndInput?.value,
        scheduleModeInput.value,
    );
    const initialItemValues = Array.isArray(initialItems)
        ? initialItems
        : initialItems && typeof initialItems === 'object'
            ? Object.values(initialItems)
            : [];
    const earliestSavedStart = initialItemValues
        .map((item) => item.start_time)
        .filter(Boolean)
        .sort()[0];
    window.getInitialSchProdPauses(activeScheduleConfiguration, earliestSavedStart)
        .forEach((pause) => rows.appendChild(createReadonlyPauseRow(pause)));
    if (Array.isArray(initialItems) && initialItems.length) {
        initialItems.forEach((item, index) => addRow(item, initialItemErrorIndexes[index] ?? index));
    } else if (initialItems && typeof initialItems === 'object' && Object.keys(initialItems).length) {
        Object.entries(initialItems).forEach(([index, item]) => addRow(item, index));
    } else {
        addRow();
    }
    deferUrgentPositionRefresh = false;
    rows.querySelectorAll('.sch-prod-row[data-is-urgent="true"]')
        .forEach((row) => reanchorUrgentPositionToRowOrder(row));
    updateUrgentPositionOptions();
    recalculateSchedule();
});
</script>
@endsection

@section('script')
@if ($errors->any())
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const messages = @json($errors->all());
        window.Swal.fire({
            icon: 'error',
            title: 'Periksa kembali data Schedule Produksi',
            text: messages.join('\n'),
            confirmButtonText: 'Mengerti',
        });
    });
</script>
@endif
@endsection