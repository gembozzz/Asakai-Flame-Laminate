<template x-teleport="body">
    <div x-show="scheduleModal" x-transition.opacity class="kal-modal-backdrop" style="display:none" role="dialog" aria-modal="true" aria-labelledby="kal-schedule-settings-title" @click.self="closeScheduleSettings()" @keydown.escape.window="closeScheduleSettings()">
        <section class="kal-modal-panel kal-schedule-settings-panel">
            <header class="sticky top-0 z-10 flex items-start justify-between gap-4 border-b border-gray-100 bg-white px-5 py-4 dark:border-gray-800 dark:bg-gray-900 sm:px-6">
                <div>
                    <h2 id="kal-schedule-settings-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Setting Schedule {{ $label }}</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Nama alat hanya untuk referensi dan tidak dapat diubah dari pengaturan schedule.</p>
                </div>
                <button type="button" class="kal-modal-close" aria-label="Tutup" @click="closeScheduleSettings()"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m7 7 10 10M17 7 7 17" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>
            </header>
            <form data-enter-to-next @submit.prevent="saveSchedule($event)" class="kal-schedule-settings-content space-y-5 p-5 sm:p-6">
                @csrf
                <template x-if="scheduleError">
                    <div class="rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700" role="alert" x-text="scheduleError"></div>
                </template>
                <div class="grid gap-4 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-800/60 sm:grid-cols-2">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Instrument No.
                        <input type="text" :value="scheduleInstrument?.inst_no_new || scheduleInstrument?.inst_no || '-'" readonly class="mt-1.5 w-full rounded-lg border border-gray-300 bg-gray-100 px-3 py-2.5 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                    </label>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Nama Alat
                        <input type="text" :value="scheduleInstrument?.name || '-'" readonly class="mt-1.5 w-full rounded-lg border border-gray-300 bg-gray-100 px-3 py-2.5 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                    </label>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Merk
                        <input type="text" :value="scheduleInstrument?.brand || '-'" readonly class="mt-1.5 w-full rounded-lg border border-gray-300 bg-gray-100 px-3 py-2.5 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                    </label>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Kapasitas
                        <input type="text" :value="scheduleInstrument?.capacity || '-'" readonly class="mt-1.5 w-full rounded-lg border border-gray-300 bg-gray-100 px-3 py-2.5 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                    </label>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Departemen
                        <input type="text" :value="scheduleInstrument?.department || '-'" readonly class="mt-1.5 w-full rounded-lg border border-gray-300 bg-gray-100 px-3 py-2.5 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                    </label>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Plant / Lokasi
                        <input type="text" :value="scheduleInstrument?.location || '-'" readonly class="mt-1.5 w-full rounded-lg border border-gray-300 bg-gray-100 px-3 py-2.5 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                    </label>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 sm:col-span-2">Tipe Kalibrasi
                        <input type="text" value="{{ $label }}" readonly class="mt-1.5 w-full rounded-lg border border-gray-300 bg-gray-100 px-3 py-2.5 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                    </label>
                </div>

                @if ($type === 'internal')
                    <div class="space-y-4 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-800/60">
                        <p class="text-sm text-gray-600 dark:text-gray-300">Kalibrasi internal dijadwalkan dua kali setahun, setiap enam bulan.</p>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Mulai tahun
                            <select x-model.number="scheduleForm.plan_start_year" required class="mt-1.5 h-11 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                                <template x-for="yearOption in selectableYears()" :key="yearOption">
                                    <option :value="yearOption" x-text="yearOption"></option>
                                </template>
                            </select>
                        </label>
                        <div>
                            <p class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Bulan plan pertama (plan kedua otomatis +6 bulan)</p>
                            <div class="kal-month-strip">
                                <template x-for="(month, index) in scheduleMonthNames" :key="month">
                                    <button type="button" class="kal-month-button" :class="scheduleMonthIsSelected(index + 1) ? (index + 1 === Number(scheduleForm.first_plan_month) ? 'is-selected' : 'is-secondary') : ''" @click="chooseScheduleMonth(index + 1)" x-text="month"></button>
                                </template>
                            </div>
                        </div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Tanggal plan
                            <input type="number" min="1" max="31" x-model.number="scheduleForm.plan_day" required class="mt-1.5 h-11 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                            <span class="mt-1 block text-xs font-normal text-gray-500 dark:text-gray-400">Jika bulan lebih pendek, tanggal otomatis menjadi hari terakhir bulan tersebut.</span>
                        </label>
                    </div>
                @else
                    <div class="space-y-4 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-800/60">
                        <fieldset class="text-sm font-medium text-gray-700 dark:text-gray-300">
                            <legend>Interval kalibrasi</legend>
                            <div class="mt-2 inline-flex rounded-lg bg-white p-1 dark:bg-gray-900">
                                <button type="button" class="kal-button rounded-md px-4 py-2 text-sm" :class="Number(scheduleForm.interval_months) === 12 ? 'bg-brand-500 text-white' : 'text-gray-600 dark:text-gray-300'" @click="scheduleForm.interval_months = 12">1 tahun</button>
                                <button type="button" class="kal-button rounded-md px-4 py-2 text-sm" :class="Number(scheduleForm.interval_months) === 24 ? 'bg-brand-500 text-white' : 'text-gray-600 dark:text-gray-300'" @click="scheduleForm.interval_months = 24">2 tahun</button>
                            </div>
                        </fieldset>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Kalibrasi terakhir
                            <input type="date" x-model="scheduleForm.last_calibrated_at" :readonly="Boolean(scheduleInstrument?.latest_record_id)" class="mt-1.5 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm read-only:bg-gray-100 dark:border-gray-700 dark:bg-gray-900 dark:text-white dark:read-only:bg-gray-800">
                            <span class="mt-1 block text-xs font-normal text-gray-500 dark:text-gray-400" x-text="scheduleInstrument?.latest_record_id ? 'Tanggal mengikuti riwayat aktual kalibrasi.' : 'Masukkan tanggal terakhir agar sistem dapat menghitung plan berikutnya.'"></span>
                        </label>
                    </div>
                @endif

                <footer class="sticky bottom-0 flex justify-end gap-3 border-t border-gray-100 bg-white pt-4 dark:border-gray-800 dark:bg-gray-900">
                    <button type="button" class="kal-button rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300" @click="closeScheduleSettings()">Batal</button>
                    <button type="submit" class="kal-button inline-flex items-center rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white shadow-theme-xs disabled:opacity-60" :disabled="scheduleSaving" x-text="scheduleSaving ? 'Menyimpan...' : 'Simpan Schedule'"></button>
                </footer>
            </form>
        </section>
    </div>
</template>
