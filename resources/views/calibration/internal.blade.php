@extends('layouts.app')

@section('title', 'Schedule Internal')

@push('styles')
@vite('resources/css/kalibrasi.css')
@endpush

@section('content')
<div data-calibration-csrf="{{ csrf_token() }}" x-data="calibrationSchedule({
    dataUrl: @js(route('calibration-internal.data')),
    recordUrl: @js(route('calibration-internal.record.store', ['instrument' => '__ID__'])),
    deleteUrl: @js(route('calibration-internal.record.destroy', ['instrument' => '__ID__', 'plan' => '__PLAN__'])),
    year: new Date().getFullYear(), filter: 'all', search: '', page: 1
})" @click.window="closeColumnFilterOnOutside($event)" @keydown.escape.window="closeColumnFilter()">
    <div class="flex flex-wrap items-center justify-between gap-3 pb-6">
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Schedule Internal</h2>
        <nav><ol class="flex items-center gap-1.5 text-sm"><li><a class="text-gray-500 dark:text-gray-400" href="{{ route('dashboard') }}">Home</a></li><li class="text-gray-400">›</li><li class="text-gray-800 dark:text-white/90">Schedule Internal</li></ol></nav>
    </div>

    <section class="space-y-5 rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <header class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6 sm:py-5">
            <div>
                <h3 class="text-base font-medium text-gray-800 dark:text-white/90">Schedule Kalibrasi Internal</h3>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Dimensional &amp; Massa · IPI Karawang · Laboratorium Kalibrasi QA</p>
            </div>
            @can('calibration.export')
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('calibration.internal.export') }}" data-calibration-export data-export-url="{{ route('calibration.internal.export') }}" class="kal-button inline-flex items-center gap-2 rounded-lg bg-success-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs">Download Excel</a>
                <a href="{{ route('calibration.internal.pdf') }}" data-calibration-export data-export-url="{{ route('calibration.internal.pdf') }}" data-format="pdf" target="_blank" rel="noopener" class="kal-button inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-gray-50 px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-500 dark:bg-gray-700 dark:text-white">Print PDF</a>
            </div>
            @endcan
        </header>

        <div class="space-y-5 border-t border-gray-100 p-5 dark:border-gray-800 sm:p-6">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                    <p class="text-sm text-gray-500 dark:text-gray-400">Total alat internal</p><p class="mt-1 text-2xl font-bold text-gray-800 dark:text-white/90" x-text="summary.total_instruments ?? '—'"></p>
                </article>
                <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                    <div class="flex items-center justify-between gap-2"><p class="text-sm text-gray-500 dark:text-gray-400">Realisasi <span x-text="year"></span></p><p class="text-sm font-semibold text-success-700 dark:text-success-400"><span x-text="summary.completion_percent ?? 0"></span>%</p></div>
                    <p class="mt-1 text-2xl font-bold text-gray-800 dark:text-white/90"><span x-text="summary.done_count ?? 0"></span><span class="text-base font-medium text-gray-500"> / <span x-text="summary.plan_count ?? 0"></span></span></p>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800"><div class="kal-progress" :style="`width:${summary.completion_percent || 0}%`"></div></div>
                </article>
                <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                    <p class="text-sm text-gray-500 dark:text-gray-400">Plan <span x-text="summary.month_label || ''"></span> belum dikerjakan</p><p class="mt-1 text-2xl font-bold text-gray-800 dark:text-white/90" x-text="summary.month_pending ?? 0"></p>
                </article>
                <article class="rounded-xl border border-error-200 p-4 dark:border-error-500/30">
                    <p class="text-sm text-gray-500 dark:text-gray-400">Terlambat (belum ada aktual)</p><p class="mt-1 text-2xl font-bold text-error-600 dark:text-error-400" x-text="summary.late_count ?? 0"></p>
                </article>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex flex-wrap items-center gap-3">
                    <div class="kal-suggestion-field relative">
                        <button type="button" class="flex h-11 min-w-32 items-center justify-between gap-4 rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-800 shadow-theme-xs outline-none transition hover:bg-gray-50 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:hover:bg-gray-800" aria-label="Pilih tahun schedule" aria-haspopup="listbox" :aria-expanded="yearDropdownOpen" @click.stop="yearDropdownOpen = !yearDropdownOpen">
                            <span x-text="year"></span>
                            <svg class="h-5 w-5 text-gray-500 transition-transform dark:text-gray-400" :class="yearDropdownOpen ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                        <div x-show="yearDropdownOpen" x-cloak x-transition class="absolute left-0 top-full z-[999] mt-1 max-h-60 min-w-full overflow-y-auto rounded-lg border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-800" role="listbox" aria-label="Pilihan tahun schedule" @click.outside="yearDropdownOpen = false" @keydown.escape.window="yearDropdownOpen = false">
                            <template x-for="yearOption in selectableYears()" :key="yearOption">
                                <button type="button" class="block w-full px-4 py-2.5 text-left text-sm text-gray-700 transition hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700" :class="year === yearOption ? 'bg-gray-50 font-medium text-brand-600 dark:bg-gray-700 dark:text-white' : ''" role="option" :aria-selected="year === yearOption" @click="setYear(yearOption)" x-text="yearOption"></button>
                            </template>
                        </div>
                    </div>
                    <div class="inline-flex flex-wrap rounded-lg border border-gray-200 bg-gray-50 p-1 dark:border-gray-700 dark:bg-gray-800">
                        <button type="button" class="rounded-md px-3 py-2 text-sm" :class="filter === 'all' ? 'bg-white font-medium text-brand-600 shadow-theme-xs dark:bg-gray-700 dark:text-white' : 'text-gray-500'" @click="setFilter('all')">Semua</button>
                        <button type="button" class="rounded-md px-3 py-2 text-sm" :class="filter === 'month' ? 'bg-white font-medium text-brand-600 shadow-theme-xs dark:bg-gray-700 dark:text-white' : 'text-gray-500'" @click="setFilter('month')">Plan bulan ini</button>
                        <button type="button" class="rounded-md px-3 py-2 text-sm" :class="filter === 'late' ? 'bg-white font-medium text-brand-600 shadow-theme-xs dark:bg-gray-700 dark:text-white' : 'text-gray-500'" @click="setFilter('late')">Terlambat</button>
                    </div>
                </div>
                <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">Cari:
                    <input type="search" x-model="search" @input.debounce.300ms="searchRows()" placeholder="Kode, nama, merk, dept, plant" class="w-60 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                </label>
            </div>

            <p x-show="loading && rows.length > 0" class="text-xs text-gray-500 dark:text-gray-400" role="status">Memperbarui schedule...</p>

            <div class="flex flex-wrap items-center justify-between gap-3 text-xs text-gray-600 dark:text-gray-300">
                <div class="flex flex-wrap gap-4">
                    <span class="inline-flex items-center gap-2"><i class="h-4 w-4 rounded-full border-2 border-brand-500"></i>Plan</span>
                    <span class="inline-flex items-center gap-2"><i class="flex h-4 w-4 items-center justify-center rounded-full bg-success-500 text-white">✓</i>Aktual selesai (tanggal di bawah)</span>
                    <span class="inline-flex items-center gap-2"><i class="flex h-4 w-4 items-center justify-center rounded-full bg-error-500 font-bold text-white">!</i>Terlambat</span>
                </div>
                <span>Klik lingkaran untuk input / edit aktual dan upload sertifikat</span>
            </div>

            <div class="kal-internal-scroll rounded-xl border border-gray-200 dark:border-gray-800">
                <div class="kal-internal-grid kal-internal-header">
                    <div class="px-2">No.</div>
                    <div class="flex items-center justify-between gap-1 px-2 text-left">
                        <span>Inst No. Baru</span>
                        <button type="button" class="kal-column-filter-trigger" :class="hasColumnFilter('inst_no_new') || isColumnFilterOpen('inst_no_new') ? 'is-active' : ''" aria-label="Filter Inst No. Baru" :aria-pressed="hasColumnFilter('inst_no_new')" :aria-expanded="isColumnFilterOpen('inst_no_new')" @click.stop="openColumnFilter($event, 'inst_no_new', 'Inst No. Baru')">
                            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 4h14l-5.5 6.2v4.3L8.5 16v-5.8L3 4Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
                            <span x-show="hasColumnFilter('inst_no_new')" class="kal-column-filter-dot"></span>
                        </button>
                    </div>
                    <div class="flex items-start justify-between gap-1 px-3 text-left">
                        <span>Nama Alat <small class="block font-normal">Merk · Kapasitas</small></span>
                        <button type="button" class="kal-column-filter-trigger" :class="hasColumnFilter('instrument') || isColumnFilterOpen('instrument') ? 'is-active' : ''" aria-label="Filter Nama Alat" :aria-pressed="hasColumnFilter('instrument')" :aria-expanded="isColumnFilterOpen('instrument')" @click.stop="openColumnFilter($event, 'instrument', 'Nama Alat')">
                            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 4h14l-5.5 6.2v4.3L8.5 16v-5.8L3 4Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
                            <span x-show="hasColumnFilter('instrument')" class="kal-column-filter-dot"></span>
                        </button>
                    </div>
                    <div class="flex items-center justify-center gap-1 px-2">
                        <span>Dept</span>
                        <button type="button" class="kal-column-filter-trigger" :class="hasColumnFilter('department') || isColumnFilterOpen('department') ? 'is-active' : ''" aria-label="Filter Dept" :aria-pressed="hasColumnFilter('department')" :aria-expanded="isColumnFilterOpen('department')" @click.stop="openColumnFilter($event, 'department', 'Dept')">
                            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 4h14l-5.5 6.2v4.3L8.5 16v-5.8L3 4Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
                            <span x-show="hasColumnFilter('department')" class="kal-column-filter-dot"></span>
                        </button>
                    </div>
                    <div class="flex items-center justify-center gap-1 px-2">
                        <span>Plant</span>
                        <button type="button" class="kal-column-filter-trigger" :class="hasColumnFilter('location') || isColumnFilterOpen('location') ? 'is-active' : ''" aria-label="Filter Plant" :aria-pressed="hasColumnFilter('location')" :aria-expanded="isColumnFilterOpen('location')" @click.stop="openColumnFilter($event, 'location', 'Plant')">
                            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 4h14l-5.5 6.2v4.3L8.5 16v-5.8L3 4Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
                            <span x-show="hasColumnFilter('location')" class="kal-column-filter-dot"></span>
                        </button>
                    </div>
                    <template x-for="month in months" :key="month.number">
                        <div class="kal-internal-header kal-month-header-cell" :class="{ 'kal-month-head': month.number === new Date().getMonth() + 1, 'kal-month-end': month.number === 12 }">
                            <span x-text="month.label"></span>
                            <div class="kal-month-subheaders"><span>Plan</span><span>Act</span></div>
                        </div>
                    </template>
                    <div class="flex items-center justify-center gap-1">
                        <span>Sertifikat</span>
                        <button type="button" class="kal-column-filter-trigger" :class="hasColumnFilter('certificate') || isColumnFilterOpen('certificate') ? 'is-active' : ''" aria-label="Filter Sertifikat" :aria-pressed="hasColumnFilter('certificate')" :aria-expanded="isColumnFilterOpen('certificate')" @click.stop="openColumnFilter($event, 'certificate', 'Sertifikat')">
                            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 4h14l-5.5 6.2v4.3L8.5 16v-5.8L3 4Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
                            <span x-show="hasColumnFilter('certificate')" class="kal-column-filter-dot"></span>
                        </button>
                    </div>
                </div>
                <template x-if="loading && rows.length === 0"><div class="p-8 text-center text-sm text-gray-500">Memuat schedule...</div></template>
                <template x-if="!loading && !error && rows.length === 0"><div class="p-8 text-center text-sm text-gray-500">Tidak ada alat untuk filter ini.</div></template>
                <template x-for="(row, rowIndex) in rows" :key="row.id">
                    <div class="kal-internal-grid kal-internal-row text-xs text-gray-700 dark:text-gray-300">
                        <div class="px-2 text-center" x-text="pagination.from + rowIndex"></div>
                        <div class="px-2 font-semibold text-gray-800 dark:text-white/90" x-text="row.inst_no_new"></div>
                        <div class="px-3 py-2">
                            <p class="font-medium text-gray-800 dark:text-white/90" x-text="row.name"></p>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400" x-text="[row.brand, row.capacity].filter(value => value && value !== '-').join(' · ')"></p>
                        </div>
                        <div class="kal-meta-cell truncate text-center" :title="row.department || '-'" x-text="row.department || '-'"></div>
                        <div class="kal-meta-cell truncate text-center" :title="row.location || '-'" x-text="row.location || '-'"></div>
                        <template x-for="cell in row.months" :key="cell.month">
                            <div class="kal-month-pair" :class="{ 'kal-month-current': cell.month === new Date().getMonth() + 1, 'kal-month-end': cell.month === 12 }">
                                <div class="kal-month-subcell kal-month-subcell-plan">
                                    <template x-if="cell.plan_status">
                                        @can('calibration-internal.record')
                                        <button type="button" class="kal-status" :class="cell.plan_status === 'late' ? 'kal-status-late' : 'kal-status-plan'" :title="cell.plan_status === 'late' ? 'Plan terlambat' : 'Plan'" :aria-label="cell.plan_status === 'late' ? 'Plan terlambat' : 'Plan kalibrasi'" @click="openInternal(row, cell, 'plan')">
                                            <span x-show="cell.plan_status === 'late'">!</span>
                                        </button>
                                        @else
                                        <span class="kal-status" :class="cell.plan_status === 'late' ? 'kal-status-late' : 'kal-status-plan'" :title="cell.plan_status === 'late' ? 'Plan terlambat' : 'Plan'" aria-hidden="true"><span x-show="cell.plan_status === 'late'">!</span></span>
                                        @endcan
                                    </template>
                                    <span x-show="cell.plan_status" class="kal-plan-label" :class="cell.plan_status === 'late' ? 'kal-plan-label-late' : 'kal-plan-label-plan'" x-text="cell.plan_status === 'late' ? 'Telat' : 'Plan'"></span>
                                </div>
                                <div class="kal-month-subcell">
                                    <template x-if="cell.actual">
                                        @can('calibration-internal.record')
                                        <template x-if="cell.actual.plan_id"><button type="button" class="kal-status kal-status-done" aria-label="Edit aktual" @click="openInternal(row, cell, 'actual')">✓</button></template>
                                        <template x-if="!cell.actual.plan_id"><span class="kal-status kal-status-done" aria-label="Aktual selesai">✓</span></template>
                                        @else
                                        <span class="kal-status kal-status-done" aria-label="Aktual selesai">✓</span>
                                        @endcan
                                    </template>
                                    <span x-show="cell.actual" class="kal-status-label" x-text="cell.actual?.date"></span>
                                </div>
                            </div>
                        </template>
                        <div class="px-2 text-center">
                            <div class="flex flex-wrap items-center justify-center gap-1">
                                <template x-for="certificate in row.certificates || []" :key="certificate.record_id">
                                    <button type="button" class="kal-certificate-preview-trigger" :title="`Preview sertifikat ${certificate.date || ''}`" :aria-label="`Preview sertifikat ${certificate.type} ${certificate.date || ''}`" @click="openCertificatePreview(certificate)">
                                        <img x-show="certificate.type === 'image'" :src="certificate.url" alt="" class="h-10 w-8 rounded object-cover">
                                        <span x-show="certificate.type === 'pdf'" class="kal-certificate-type kal-certificate-type-pdf">PDF</span>
                                        <span x-show="certificate.type === 'file'" class="kal-certificate-type">File</span>
                                        <small x-text="certificate.date"></small>
                                    </button>
                                </template>
                            </div>
                            <span x-show="row.certificate === 'available' && (!row.certificates || row.certificates.length === 0)" class="kal-chip bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400">Ada</span>
                            <span x-show="row.certificate === 'missing'" class="kal-chip bg-warning-50 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">Belum upload</span>
                            <span x-show="row.certificate === 'none'" class="text-gray-400">-</span>
                        </div>
                    </div>
                </template>
            </div>

            <footer class="flex flex-wrap items-center justify-between gap-3 text-sm text-gray-500 dark:text-gray-400">
                <p>Menampilkan <span x-text="pagination.from || 0"></span> sampai <span x-text="pagination.to || 0"></span> dari <span x-text="pagination.total"></span> data</p>
                <div class="flex items-center gap-2">
                    <button type="button" class="rounded-lg border border-gray-300 px-3 py-2 disabled:opacity-40 dark:border-gray-700" :disabled="pagination.current_page <= 1" @click="movePage(-1)">Sebelumnya</button>
                    <span class="px-2" x-text="`${pagination.current_page} / ${pagination.last_page}`"></span>
                    <button type="button" class="rounded-lg border border-gray-300 px-3 py-2 disabled:opacity-40 dark:border-gray-700" :disabled="pagination.current_page >= pagination.last_page" @click="movePage(1)">Berikutnya</button>
                </div>
            </footer>
        </div>
    </section>

    <template x-teleport="body">
        <div x-show="filterMenuOpen" x-transition class="kal-column-filter-menu" :style="filterMenuStyle" style="display:none" role="dialog" aria-label="Filter kolom" @click.stop>
            <header class="kal-column-filter-header">
                <strong x-text="`Filter ${filterMenuTitle}`"></strong>
                <button type="button" aria-label="Tutup filter" @click="closeColumnFilter()">×</button>
            </header>
            <label class="kal-column-filter-search">
                <span class="sr-only">Cari pilihan filter</span>
                <input type="search" x-model="filterMenuSearch" placeholder="Cari pilihan..." autocomplete="off">
            </label>
            <div class="kal-column-filter-options">
                <template x-if="visibleColumnFilterOptions().length === 0">
                    <p class="px-3 py-5 text-center text-xs text-gray-500">Tidak ada pilihan.</p>
                </template>
                <template x-for="option in visibleColumnFilterOptions()" :key="`${filterMenuColumn}-${option.value}`">
                    <label class="kal-column-filter-option">
                        <input type="checkbox" :checked="filterDraft.includes(String(option.value))" @change="toggleFilterDraft(option.value)">
                        <span x-text="option.label"></span>
                    </label>
                </template>
            </div>
            <footer class="kal-column-filter-footer">
                <button type="button" @click="selectVisibleFilterOptions()">Pilih semua</button>
                <button type="button" @click="clearFilterDraft()">Bersihkan</button>
                <button type="button" class="kal-column-filter-apply" @click="applyColumnFilter()">Terapkan</button>
            </footer>
        </div>
    </template>

    @include('calibration.partials.certificate-preview-modal')

    <template x-teleport="body">
        <div x-show="modal" x-transition.opacity class="kal-modal-backdrop" style="display:none" role="dialog" aria-modal="true" aria-labelledby="kal-internal-title" @click.self="closeModal()" @keydown.escape.window="closeModal()">
            <section class="kal-modal-panel">
                <header class="sticky top-0 z-10 flex items-start justify-between gap-4 border-b border-gray-100 bg-white px-5 py-4 dark:border-gray-800 dark:bg-gray-900 sm:px-6">
                    <div><h2 id="kal-internal-title" class="text-lg font-semibold text-gray-800 dark:text-white/90" x-text="selected?.month?.record ? 'Edit Aktual Kalibrasi' : 'Input Aktual Kalibrasi'"></h2><p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Catat kapan alat benar-benar dikalibrasi dan unggah sertifikatnya.</p></div>
                    <button type="button" class="kal-modal-close" aria-label="Tutup" @click="closeModal()"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m7 7 10 10M17 7 7 17" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>
                </header>
                <form @submit.prevent="saveRecord($event)" class="space-y-4 p-5 sm:p-6">
                    @csrf
                    <template x-if="error"><div class="rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700" role="alert" x-text="error"></div></template>
                    <div class="flex flex-wrap items-start justify-between gap-3 rounded-xl bg-gray-50 p-4 dark:bg-gray-800">
                        <div><p class="font-semibold text-gray-800 dark:text-white/90"><span x-text="selected?.inst_no_new"></span> · <span x-text="selected?.name"></span></p><p class="mt-1 text-xs text-gray-500" x-text="[selected?.brand, selected?.capacity, selected?.department, selected?.location].filter(Boolean).join(' · ')"></p></div>
                        <div class="text-right text-sm"><span class="text-gray-500">Plan</span><p class="font-semibold text-brand-600" x-text="`${months.find(item => item.number === selected?.month?.month)?.label || ''} ${selected?.month?.plan_year || year}`"></p></div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Tanggal aktual kalibrasi <span class="text-error-500">*</span><input type="date" name="calibrated_at" x-model="draftDate" required class="mt-1.5 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white"></label>
                        <fieldset class="text-sm font-medium text-gray-700 dark:text-gray-300"><legend>Hasil kalibrasi</legend><input type="hidden" name="result" x-model="result"><div class="mt-1.5 inline-flex rounded-lg bg-gray-100 p-1 dark:bg-gray-800"><button type="button" class="rounded-md px-4 py-2" :class="result === 'pass' ? 'bg-white text-success-700 shadow-theme-xs dark:bg-gray-700 dark:text-success-400' : 'text-gray-500'" @click="result = 'pass'">Lulus</button><button type="button" class="rounded-md px-4 py-2" :class="result === 'fail' ? 'bg-white text-error-700 shadow-theme-xs dark:bg-gray-700 dark:text-error-400' : 'text-gray-500'" @click="result = 'fail'">Tidak lulus</button></div></fieldset>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Dikerjakan oleh<input name="performed_by" :value="selected?.month?.record?.performed_by || ''" placeholder="Nama teknisi / PIC" class="mt-1.5 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white"></label>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">No. sertifikat<input name="certificate_no" :value="selected?.month?.record?.certificate_no || ''" placeholder="Contoh: CAL/INT/0123/26" class="mt-1.5 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white"></label>
                    </div>
                    <div>
                        <span class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Sertifikat kalibrasi</span>
                        <label class="kal-dropzone block text-sm text-gray-600 dark:text-gray-300"><input type="file" name="certificate" data-calibration-file accept=".pdf,.jpg,.jpeg,.png" class="sr-only" @change="chooseFile($event)"><span x-show="!file">Pilih file atau seret ke sini</span><small class="mt-1 block text-xs text-gray-500">PDF, JPG, PNG · maks. 10 MB</small></label>
                        <div x-show="file" class="kal-file-card mt-2"><span><span x-text="file?.name"></span><small class="ml-2" x-text="fileSize()"></small></span><button x-show="!filePreviewType()" type="button" class="text-sm font-semibold" @click="clearFile()">Hapus</button></div>
                        <template x-if="file && filePreviewType() === 'image'">
                            <div class="mt-3">
                                <span class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Preview sertifikat</span>
                                <div class="relative inline-block h-36 w-28 overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
                                    <a :href="filePreviewUrl" target="_blank" rel="noopener" class="block h-full w-full">
                                        <img :src="filePreviewUrl" :alt="file?.name || 'Preview sertifikat'" class="h-full w-full object-cover">
                                    </a>
                                    <button type="button" aria-label="Hapus preview sertifikat" class="absolute right-1 top-1 flex h-6 w-6 items-center justify-center rounded-full bg-gray-900/75 text-sm text-white" @click="clearFile()">×</button>
                                </div>
                            </div>
                        </template>
                        <template x-if="file && filePreviewType() === 'pdf'">
                            <div class="mt-3 overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
                                <div class="flex items-center justify-between bg-gray-50 px-3 py-2 dark:bg-gray-800">
                                    <p class="text-sm font-medium text-gray-700 dark:text-gray-300" x-text="`Preview sertifikat · ${file?.name || ''}`"></p>
                                    <button type="button" aria-label="Hapus preview sertifikat" class="text-sm text-error-600" @click="clearFile()">Hapus</button>
                                </div>
                                <iframe :src="filePreviewUrl" title="Preview sertifikat PDF" class="h-80 w-full bg-white"></iframe>
                            </div>
                        </template>
                        <div x-show="!file && selected?.month?.record?.certificate_name" class="kal-file-card mt-2"><a :href="selected?.month?.record?.certificate_url" target="_blank" rel="noopener" class="underline" x-text="selected?.month?.record?.certificate_name"></a><label class="flex items-center gap-2 text-xs"><input type="checkbox" name="remove_certificate" value="1" x-model="removeCertificate">Hapus sertifikat</label></div>
                    </div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Catatan<textarea name="notes" rows="3" x-model="notes" placeholder="Masukkan catatan (opsional)" class="mt-1.5 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white"></textarea></label>
                    <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-4 dark:border-gray-800">
                        @can('calibration-internal.delete')
                        <button x-show="selected?.month?.record" type="button" class="kal-button rounded-lg border border-error-300 px-4 py-2 text-sm font-medium text-error-600" @click="deleteActual()">Hapus aktual</button>
                        @else
                        <span></span>
                        @endcan
                        <div class="ml-auto flex gap-3"><button type="button" class="rounded-lg border border-gray-300 px-4 py-2 text-sm dark:border-gray-700 dark:text-gray-300" @click="closeModal()">Batal</button><button type="submit" class="kal-button rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Simpan Aktual</button></div>
                    </footer>
                </form>
            </section>
        </div>
    </template>
</div>
@endsection
