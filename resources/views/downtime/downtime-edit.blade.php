    @can('downtime.edit')
    <div id="downtime-edit-modal" class="downtime-modal fixed inset-0 z-[99999] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4" style="z-index: 999999;" role="dialog" aria-modal="true" aria-labelledby="downtime-edit-title">
        <div class="relative my-auto flex w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900"
            style="max-width: min(100%, 48rem);">
            <div class="flex shrink-0 items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                <div>
                    <h3 id="downtime-edit-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Edit Downtime</h3>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Perbarui catatan gangguan produksi.</p>
                </div>
                <button type="button" data-close-modal="downtime-edit-modal" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white" aria-label="Tutup modal">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                </button>
            </div>
            <form id="downtime-edit-form" method="POST" class="p-5 sm:p-6" data-enter-to-next>
                @csrf
                @method('PUT')
                <input type="hidden" name="_downtime_form" value="edit">
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <div>
                        <label for="edit-report-no" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Report No</label>
                        <input id="edit-report-no" type="text" readonly class="h-11 w-full rounded-lg border border-gray-300 bg-gray-100 px-4 text-sm text-gray-600 shadow-theme-xs outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400">
                    </div>
                    <div>
                        <label for="edit-tanggal" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Tanggal <span class="text-error-500">*</span></label>
                        <input id="edit-tanggal" name="tanggal" type="date" required class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                        <p data-error-for="tanggal" class="mt-1 hidden text-xs text-error-600"></p>
                    </div>
                    <div>
                        <label for="edit-machine" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Machine <span class="text-error-500">*</span></label>
                        <select id="edit-machine" name="machine" required class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                            <option value="">Pilih mesin</option>
                            <option value="join kain">join kain</option>
                            <option value="join foam">join foam</option>
                            <option value="burner">burner</option>
                            <option value="auto trimming">auto trimming</option>
                            <option value="join wip">join wip</option>
                            <option value="maketory">maketory</option>
                        </select>
                        <p data-error-for="machine" class="mt-1 hidden text-xs text-error-600"></p>
                    </div>
                    <div>
                        <label for="edit-faktor-4m1e" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Faktor 4M1E</label>
                        <select id="edit-faktor-4m1e" name="faktor_4m1e" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                            <option value="">Pilih faktor (opsional)</option>
                            <option value="Man">Man</option>
                            <option value="Machine">Machine</option>
                            <option value="Material">Material</option>
                            <option value="Method">Method</option>
                            <option value="Environment">Environment</option>
                        </select>
                        <p data-error-for="faktor_4m1e" class="mt-1 hidden text-xs text-error-600"></p>
                    </div>
                    <div>
                        <label for="edit-problem" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Problem <span class="text-error-500">*</span></label>
                        <textarea id="edit-problem" name="problem" rows="2" required maxlength="1000" class="w-full rounded-lg border border-gray-300 bg-transparent px-4 py-3 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500"></textarea>
                        <p data-error-for="problem" class="mt-1 hidden text-xs text-error-600"></p>
                    </div>
                    <div>
                        <label for="edit-start-time" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Jam Mulai <span class="text-error-500">*</span></label>
                        <input id="edit-start-time" name="start_time" type="time" required class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                        <p data-error-for="start_time" class="mt-1 hidden text-xs text-error-600"></p>
                    </div>
                    <div>
                        <label for="edit-end-time" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Jam Selesai</label>
                        <input id="edit-end-time" name="end_time" type="time" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                        <p id="edit-duration-preview" class="mt-1 text-xs text-gray-500 dark:text-gray-400">Durasi: -</p>
                        <p data-error-for="end_time" class="mt-1 hidden text-xs text-error-600"></p>
                    </div>
                    <div>
                        <label for="edit-status" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Status <span class="text-error-500">*</span></label>
                        <select id="edit-status" name="status" required class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                            <option value="PENDING">PENDING</option>
                            <option value="RESOLVED">RESOLVED</option>
                        </select>
                        <p data-error-for="status" class="mt-1 hidden text-xs text-error-600"></p>
                    </div>
                    <div>
                        <label for="edit-loss-meter" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Estimasi Kehilangan Produksi (meter)</label>
                        <input id="edit-loss-meter" name="loss_meter" type="number" min="0" step="0.01" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                        <p data-error-for="loss_meter" class="mt-1 hidden text-xs text-error-600"></p>
                    </div>
                    <div>
                        <label for="edit-action-taken" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Tindakan Perbaikan</label>
                        <textarea id="edit-action-taken" name="action_taken" rows="2" class="w-full rounded-lg border border-gray-300 bg-transparent px-4 py-3 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500"></textarea>
                        <p data-error-for="action_taken" class="mt-1 hidden text-xs text-error-600"></p>
                    </div>
                </div>
                <div class="mt-6 flex items-center justify-end gap-3 border-t border-gray-100 pt-5 dark:border-gray-800">
                    <button type="button" data-close-modal="downtime-edit-modal" class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">Batal</button>
                    <button type="submit" class="downtime-save-button inline-flex items-center justify-center rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-wait disabled:opacity-60">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
    @endcan
