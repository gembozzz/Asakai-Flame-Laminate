@extends('layouts.app')

@section('title', 'Master Alat')

@push('styles')
@vite('resources/css/kalibrasi.css')
@endpush

@section('content')
<div x-data="calibrationMaster(@js($suggestions))" data-calibration-csrf="{{ csrf_token() }}" @calibration:open-edit.window="openEdit($event.detail)">
    <div class="flex flex-wrap items-center justify-between gap-3 pb-6">
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Master Alat</h2>
        <nav>
            <ol class="flex items-center gap-1.5 text-sm">
                <li><a class="text-gray-500 dark:text-gray-400" href="{{ route('dashboard') }}">Home</a></li>
                <li class="text-gray-400">›</li>
                <li class="text-gray-800 dark:text-white/90">Master Alat</li>
            </ol>
        </nav>
    </div>

    <div class="space-y-5 sm:space-y-6">
        <section class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <header class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6 sm:py-5">
                <h3 class="text-base font-medium text-gray-800 dark:text-white/90">Daftar Alat Kalibrasi</h3>
                <div class="flex flex-wrap items-center gap-3">
                    @can('calibration-master.create')
                    @can('calibration-master.edit')
                    <input type="file" data-calibration-import-file data-calibration-import-url="{{ route('calibration-master.import') }}" accept=".xlsx,.xls" class="hidden" aria-label="Pilih workbook Excel alat ukur">
                    <button type="button" data-calibration-import class="kal-button inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 16V4m0 0L7 9m5-5l5 5M5 20h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Import Excel
                    </button>
                    @endcan
                    @endcan
                    @can('calibration-master.create')
                    <button type="button" data-calibration-add class="kal-button inline-flex items-center gap-2 rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 5v14m-7-7h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                        Tambah Alat
                    </button>
                    @endcan
                    @can('calibration.export')
                    <a href="{{ route('calibration.master.export', ['type' => request('type', 'all')]) }}" data-calibration-export data-export-url="{{ route('calibration.master.export') }}" class="kal-button inline-flex items-center gap-2 rounded-lg bg-success-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs">Download Excel</a>
                    <a href="{{ route('calibration.master.pdf', ['type' => request('type', 'all')]) }}" data-calibration-export data-export-url="{{ route('calibration.master.pdf') }}" data-format="pdf" target="_blank" rel="noopener" class="kal-button inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-gray-50 px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-500 dark:bg-gray-700 dark:text-white">Print PDF</a>
                    @endcan
                </div>
            </header>

            <div class="border-t border-gray-100 p-5 dark:border-gray-800 sm:p-6">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div class="inline-flex flex-wrap rounded-lg border border-gray-200 bg-gray-50 p-1 dark:border-gray-700 dark:bg-gray-800">
                        <a href="{{ route('calibration-master', ['type' => 'all']) }}" class="rounded-md px-3 py-2 text-sm font-medium {{ request('type', 'all') === 'all' ? 'bg-white text-brand-600 shadow-theme-xs dark:bg-gray-700 dark:text-white' : 'text-gray-500 dark:text-gray-400' }}">Semua ({{ $counts['all'] }})</a>
                        <a href="{{ route('calibration-master', ['type' => 'internal']) }}" class="rounded-md px-3 py-2 text-sm font-medium {{ request('type') === 'internal' ? 'bg-white text-brand-600 shadow-theme-xs dark:bg-gray-700 dark:text-white' : 'text-gray-500 dark:text-gray-400' }}">Internal ({{ $counts['internal'] }})</a>
                        <a href="{{ route('calibration-master', ['type' => 'external']) }}" class="rounded-md px-3 py-2 text-sm font-medium {{ request('type') === 'external' ? 'bg-white text-brand-600 shadow-theme-xs dark:bg-gray-700 dark:text-white' : 'text-gray-500 dark:text-gray-400' }}">External ({{ $counts['external'] }})</a>
                    </div>
                </div>

                <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-800">
                    <div class="custom-scrollbar max-w-full overflow-x-auto">
                        <table id="calibration-master-table" class="w-full whitespace-nowrap" style="min-width:1300px" data-datatable data-datatable-filterable data-datatable-no-order data-datatable-scroll data-datatable-page-length="10" data-datatable-ajax="{{ route('calibration-master.data', ['type' => request('type', 'all')]) }}" data-datatable-filter-options="{{ route('calibration-master.filter-options', ['type' => request('type', 'all')]) }}">
                            <thead>
                                <tr class="border-b border-gray-100 dark:border-gray-800">
                                    <th data-datatable-column="number" class="px-5 py-3 text-left"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p></th>
                                    <th data-datatable-column="inst_no" data-filterable class="px-5 py-3 text-left"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Inst No.</p></th>
                                    <th data-datatable-column="name" data-filterable class="px-5 py-3 text-left"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Nama Alat</p></th>
                                    <th data-datatable-column="brand" data-filterable class="px-5 py-3 text-left"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Merk</p></th>
                                    <th data-datatable-column="capacity" data-filterable class="px-5 py-3 text-left"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Kapasitas</p></th>
                                    <th data-datatable-column="department" data-filterable class="px-5 py-3 text-left"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Dept</p></th>
                                    <th data-datatable-column="location" data-filterable class="px-5 py-3 text-left"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lokasi</p></th>
                                    <th data-datatable-column="type" data-filterable class="px-5 py-3 text-left"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Tipe</p></th>
                                    <th data-datatable-column="frequency" data-filterable class="px-5 py-3 text-left"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Frekuensi</p></th>
                                    <th data-datatable-column="plan" data-filterable class="px-5 py-3 text-left"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Plan</p></th>
                                    <th data-datatable-column="actions" class="sticky right-0 z-10 bg-white px-5 py-3 text-left dark:bg-gray-900"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Action</p></th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <template x-teleport="body">
        <div x-show="modal" x-transition.opacity class="kal-modal-backdrop" style="display:none" role="dialog" aria-modal="true" aria-labelledby="kal-master-title" @click.self="modal = false" @keydown.escape.window="modal = false">
            <section class="kal-modal-panel kal-master-modal-panel">
                <header class="sticky top-0 z-10 flex items-start justify-between gap-4 border-b border-gray-100 bg-white px-5 py-4 dark:border-gray-800 dark:bg-gray-900 sm:px-6">
                    <div>
                        <h2 id="kal-master-title" class="text-lg font-semibold text-gray-800 dark:text-white/90" x-text="form.id ? 'Edit Alat Kalibrasi' : 'Tambah Alat Kalibrasi'"></h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Isi data alat, pilih tipe kalibrasi, lalu atur schedule plan-nya.</p>
                    </div>
                    <button type="button" class="kal-modal-close" aria-label="Tutup" @click="modal = false"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m7 7 10 10M17 7 7 17" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>
                </header>
                <form data-store-url="{{ route('calibration-master.store') }}" data-update-url="{{ route('calibration-master.update', ['instrument' => '__ID__']) }}" @submit.prevent="save($event)" class="kal-master-modal-form space-y-5 p-5 sm:p-6">
                    @csrf
                    <template x-if="error">
                        <div class="rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700" role="alert" x-text="error"></div>
                    </template>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Instrument No. <span class="text-error-500">*</span>
                            <input name="inst_no" x-model="form.inst_no" required placeholder="Contoh: TB-01" class="mt-1.5 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                        </label>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 sm:col-span-2">Nama Alat <span class="text-error-500">*</span>
                            <div class="kal-suggestion-field relative mt-1.5">
                                <input name="name" x-model="form.name" required autocomplete="off" @focus="openSuggestions('name')" @input="openSuggestions('name')" @keydown.escape="closeSuggestions()" placeholder="Pilih atau ketik nama alat" class="h-11 w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 pr-11 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
                                <button type="button" aria-label="Tampilkan pilihan nama alat" class="absolute inset-y-0 right-0 flex items-center px-3 text-gray-500 dark:text-gray-400" @click.stop="toggleSuggestions('name')">
                                    <svg class="h-5 w-5 transition-transform" :class="openSuggestion === 'name' ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </button>
                                <div x-show="openSuggestion === 'name'" x-cloak x-transition class="absolute left-0 right-0 top-full z-[999] mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-800" role="listbox">
                                    <template x-for="option in filteredSuggestions('name')" :key="option">
                                        <button type="button" class="block w-full px-4 py-2.5 text-left text-sm text-gray-700 transition hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700" @click="selectSuggestion('name', option)" x-text="option"></button>
                                    </template>
                                    <p x-show="filteredSuggestions('name').length === 0" class="px-4 py-2.5 text-sm text-gray-500 dark:text-gray-400">Tidak ada pilihan. Nilai manual tetap bisa digunakan.</p>
                                </div>
                            </div>
                        </label>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Merk
                            <div class="kal-suggestion-field relative mt-1.5">
                                <input name="brand" x-model="form.brand" autocomplete="off" @focus="openSuggestions('brand')" @input="openSuggestions('brand')" @keydown.escape="closeSuggestions()" placeholder="Pilih atau ketik merk" class="h-11 w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 pr-11 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
                                <button type="button" aria-label="Tampilkan pilihan merk" class="absolute inset-y-0 right-0 flex items-center px-3 text-gray-500 dark:text-gray-400" @click.stop="toggleSuggestions('brand')">
                                    <svg class="h-5 w-5 transition-transform" :class="openSuggestion === 'brand' ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </button>
                                <div x-show="openSuggestion === 'brand'" x-cloak x-transition class="absolute left-0 right-0 top-full z-[999] mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-800" role="listbox">
                                    <template x-for="option in filteredSuggestions('brand')" :key="option">
                                        <button type="button" class="block w-full px-4 py-2.5 text-left text-sm text-gray-700 transition hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700" @click="selectSuggestion('brand', option)" x-text="option"></button>
                                    </template>
                                    <p x-show="filteredSuggestions('brand').length === 0" class="px-4 py-2.5 text-sm text-gray-500 dark:text-gray-400">Tidak ada pilihan. Nilai manual tetap bisa digunakan.</p>
                                </div>
                            </div>
                        </label>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Kapasitas
                            <input name="capacity" x-model="form.capacity" placeholder="Contoh: 300 gr" class="mt-1.5 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                        </label>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Departemen <span class="text-error-500">*</span>
                            <div class="kal-suggestion-field relative mt-1.5">
                                <input name="department" x-model="form.department" required autocomplete="off" @focus="openSuggestions('department')" @input="openSuggestions('department')" @keydown.escape="closeSuggestions()" placeholder="Pilih atau ketik departemen" class="h-11 w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 pr-11 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
                                <button type="button" aria-label="Tampilkan pilihan departemen" class="absolute inset-y-0 right-0 flex items-center px-3 text-gray-500 dark:text-gray-400" @click.stop="toggleSuggestions('department')">
                                    <svg class="h-5 w-5 transition-transform" :class="openSuggestion === 'department' ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </button>
                                <div x-show="openSuggestion === 'department'" x-cloak x-transition class="absolute left-0 right-0 top-full z-[999] mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-800" role="listbox">
                                    <template x-for="option in filteredSuggestions('department')" :key="option">
                                        <button type="button" class="block w-full px-4 py-2.5 text-left text-sm text-gray-700 transition hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700" @click="selectSuggestion('department', option)" x-text="option"></button>
                                    </template>
                                    <p x-show="filteredSuggestions('department').length === 0" class="px-4 py-2.5 text-sm text-gray-500 dark:text-gray-400">Tidak ada pilihan. Nilai manual tetap bisa digunakan.</p>
                                </div>
                            </div>
                        </label>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Plant / Lokasi <span class="text-error-500">*</span>
                            <div class="kal-suggestion-field relative mt-1.5">
                                <input name="location" x-model="form.location" required readonly autocomplete="off" @click="toggleSuggestions('location')" @keydown.escape="closeSuggestions()" placeholder="Pilih plant/lokasi" class="h-11 w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 pr-11 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
                                <button type="button" aria-label="Tampilkan pilihan plant atau lokasi" class="absolute inset-y-0 right-0 flex items-center px-3 text-gray-500 dark:text-gray-400" @click.stop="toggleSuggestions('location')">
                                    <svg class="h-5 w-5 transition-transform" :class="openSuggestion === 'location' ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </button>
                                <div x-show="openSuggestion === 'location'" x-cloak x-transition class="absolute left-0 right-0 top-full z-[999] mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-800" role="listbox">
                                    <template x-for="option in suggestions.location" :key="option">
                                        <button type="button" class="block w-full px-4 py-2.5 text-left text-sm text-gray-700 transition hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700" @click="selectSuggestion('location', option)" x-text="option"></button>
                                    </template>
                                </div>
                            </div>
                        </label>
                    </div>

                    <fieldset class="text-sm font-medium text-gray-700 dark:text-gray-300">
                        <legend>Tipe Kalibrasi <span class="text-error-500">*</span></legend>
                        <input type="hidden" name="calibration_type" x-model="form.calibration_type">
                        <div class="mt-2 inline-flex rounded-lg bg-gray-100 p-1 dark:bg-gray-800">
                            <button type="button" class="kal-button rounded-md px-5 py-2 text-sm font-medium" :class="form.calibration_type === 'internal' ? 'bg-white text-brand-600 shadow-theme-xs dark:bg-gray-700 dark:text-white' : 'text-gray-500'" @click="setType('internal')">Internal</button>
                            <button type="button" class="kal-button rounded-md px-5 py-2 text-sm font-medium" :class="form.calibration_type === 'external' ? 'bg-white text-brand-600 shadow-theme-xs dark:bg-gray-700 dark:text-white' : 'text-gray-500'" @click="setType('external')">External</button>
                        </div>
                    </fieldset>

                    <section class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-800/60">
                        <h3 class="font-semibold text-gray-800 dark:text-white/90">Setting Schedule Plan</h3>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400" x-text="form.calibration_type === 'internal' ? 'Internal: dikalibrasi lab sendiri, 2× setahun setiap 6 bulan.' : 'External: kalibrasi oleh lab/vendor luar, dijadwalkan 1× per interval.'"></p>

                        <div x-show="form.calibration_type === 'internal'" class="mt-4 space-y-4">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Mulai tahun
                                <div class="kal-suggestion-field relative mt-1.5">
                                    <input name="plan_start_year" x-model="form.plan_start_year" readonly autocomplete="off" @click="toggleSuggestions('plan_start_year')" @keydown.escape="closeSuggestions()" class="h-11 w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 pr-11 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                                    <button type="button" aria-label="Tampilkan pilihan tahun mulai" class="absolute inset-y-0 right-0 flex items-center px-3 text-gray-500 dark:text-gray-400" :aria-expanded="openSuggestion === 'plan_start_year'" aria-haspopup="listbox" @click.stop="toggleSuggestions('plan_start_year')">
                                        <svg class="h-5 w-5 transition-transform" :class="openSuggestion === 'plan_start_year' ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                    </button>
                                    <div x-show="openSuggestion === 'plan_start_year'" x-cloak x-transition class="absolute left-0 right-0 top-full z-[999] mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-800" role="listbox" aria-label="Pilihan tahun mulai">
                                        <template x-for="year in planStartYears()" :key="year">
                                            <button type="button" class="block w-full px-4 py-2.5 text-left text-sm text-gray-700 transition hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700" role="option" :aria-selected="Number(form.plan_start_year) === year" @click="selectSuggestion('plan_start_year', year)" x-text="year"></button>
                                        </template>
                                    </div>
                                </div>
                            </label>
                            <div>
                                <p class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Bulan plan pertama (yang kedua otomatis +6 bulan)</p>
                                <div class="kal-month-strip">
                                    <template x-for="(month, index) in months" :key="month">
                                        <button type="button" class="kal-month-button" :class="monthIsSelected(index + 1) ? (index + 1 === Number(form.first_plan_month) ? 'is-selected' : 'is-secondary') : ''" @click="chooseMonth(index + 1)" x-text="month"></button>
                                    </template>
                                </div>
                            </div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Tanggal plan
                                <input name="plan_day" type="number" min="1" max="31" x-model.number="form.plan_day" required class="mt-1.5 h-11 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                                <span class="mt-1 block text-xs font-normal text-gray-500 dark:text-gray-400">Tanggal ini dipakai untuk setiap bulan plan. Jika bulan lebih pendek, tanggal otomatis menjadi hari terakhir bulan tersebut.</span>
                            </label>
                        </div>

                        <div x-show="form.calibration_type === 'external'" class="mt-4 space-y-4">
                            <fieldset class="text-sm font-medium text-gray-700 dark:text-gray-300">
                                <legend>Interval kalibrasi</legend>
                                <input type="hidden" name="interval_months" x-model="form.interval_months">
                                <div class="mt-2 inline-flex rounded-lg bg-white p-1 dark:bg-gray-900">
                                    <button type="button" class="kal-button rounded-md px-4 py-2 text-sm" :class="Number(form.interval_months) === 12 ? 'bg-brand-500 text-white' : 'text-gray-600 dark:text-gray-300'" @click="form.interval_months = 12">1 tahun</button>
                                    <button type="button" class="kal-button rounded-md px-4 py-2 text-sm" :class="Number(form.interval_months) === 24 ? 'bg-brand-500 text-white' : 'text-gray-600 dark:text-gray-300'" @click="form.interval_months = 24">2 tahun</button>
                                </div>
                            </fieldset>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Kalibrasi terakhir
                                <input type="date" name="last_calibrated_at" x-model="form.last_calibrated_at" class="mt-1.5 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                            </label>
                            <div>
                                <p class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Bulan plan</p>
                                <div class="kal-month-strip">
                                    <template x-for="(month, index) in months" :key="month">
                                        <button type="button" class="kal-month-button" :class="Number(form.first_plan_month) === index + 1 ? 'is-selected' : ''" @click="chooseMonth(index + 1)" x-text="month"></button>
                                    </template>
                                </div>
                            </div>
                        </div>
                        <p class="mt-4 rounded-lg bg-white px-3 py-2 text-sm font-medium text-brand-700 dark:bg-gray-900 dark:text-brand-300" x-text="planText()"></p>
                    </section>

                    <footer class="flex justify-end gap-3 border-t border-gray-100 pt-4 dark:border-gray-800">
                        <button type="button" class="kal-button rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300" @click="modal = false">Batal</button>
                        <button type="submit" class="kal-button inline-flex items-center rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs disabled:opacity-60" :disabled="saving" x-text="saving ? 'Menyimpan...' : 'Simpan Alat'"></button>
                    </footer>
                </form>
            </section>
        </div>
    </template>
</div>
@endsection
