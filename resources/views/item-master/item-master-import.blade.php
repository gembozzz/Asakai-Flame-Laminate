{{-- Modal untuk import Item Master dari Excel --}}

<div x-data="{
    showImportItemMaster: @js($errors->has('file')),

    fileName: '',

    handleFileChange(event) {
        const file = event.target.files[0];

        this.fileName = file ? file.name : '';
    },

    openImportItemMaster() {
        this.fileName = '';

        const fileInput = document.getElementById('import-item-master-file');

        if (fileInput) {
            fileInput.value = '';
        }

        this.showImportItemMaster = true;
    }
}" x-on:open-import-item-master.window="openImportItemMaster()"
    x-on:keydown.escape.window="showImportItemMaster = false">

    <template x-teleport="body">
        <div x-show="showImportItemMaster" x-transition.opacity
            class="fixed inset-0 z-[99999] flex items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6"
            style="display: none; z-index: 999999;" role="dialog" aria-modal="true"
            aria-labelledby="import-item-master-title">

            {{-- ===================================================== --}}
            {{-- MODAL CONTAINER --}}
            {{-- ===================================================== --}}

            <div x-show="showImportItemMaster" x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95" @click.outside="showImportItemMaster = false"
                class="relative flex max-h-[calc(100dvh-8rem)] w-full flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900"
                style="max-width: 32rem;">

                {{-- ===================================================== --}}
                {{-- HEADER --}}
                {{-- ===================================================== --}}

                <div class="shrink-0 border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                    <div class="flex items-start justify-between gap-4">

                        <div>
                            <h2 id="import-item-master-title"
                                class="text-lg font-semibold text-gray-800 dark:text-white/90">
                                Import Item Master
                            </h2>

                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                Upload file Excel untuk menambahkan banyak item master sekaligus.
                            </p>
                        </div>

                        {{-- Close Button --}}
                        <button type="button" @click="showImportItemMaster = false" aria-label="Tutup modal"
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">

                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                                <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" />
                            </svg>
                        </button>

                    </div>
                </div>

                {{-- ===================================================== --}}
                {{-- FORM --}}
                {{-- ===================================================== --}}

                <form method="POST" action="{{ route('item-master.import') }}" enctype="multipart/form-data"
                    class="min-h-0 flex-1 overflow-y-auto">

                    @csrf

                    <div class="px-5 py-5 sm:px-6 sm:py-6">
                        <div class="flex flex-col gap-5">

                            {{-- FILE EXCEL --}}
                            <div>
                                <label for="import-item-master-file"
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    File Excel
                                    <span class="text-error-500">*</span>
                                </label>

                                <input id="import-item-master-file" name="file" type="file" accept=".xlsx,.xls,.csv"
                                    required @change="handleFileChange($event)"
                                    class="focus:border-ring-brand-300 shadow-theme-xs h-11 w-full overflow-hidden rounded-lg border border-gray-300 bg-transparent text-sm text-gray-500 transition-colors file:mr-5 file:cursor-pointer file:rounded-l-lg file:border-0 file:border-r file:border-solid file:border-gray-200 file:bg-gray-50 file:py-3 file:pr-3 file:pl-3.5 file:text-sm file:text-gray-700 placeholder:text-gray-400 hover:file:bg-gray-100 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400 dark:file:border-gray-800 dark:file:bg-white/[0.03] dark:file:text-gray-400">

                                <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">
                                    Format XLSX, XLS, CSV. Maksimal 5 MB.
                                </p>

                                <p x-show="fileName" x-transition x-text="'File dipilih: ' + fileName"
                                    class="mt-1.5 text-xs font-medium text-gray-600 dark:text-gray-400"></p>

                                @error('file')
                                <p class="mt-1.5 text-xs text-error-500">
                                    {{ $message }}
                                </p>
                                @enderror
                            </div>

                            {{-- PETUNJUK FORMAT --}}
                            <div
                                class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800">
                                <p class="mb-1.5 text-xs font-medium text-gray-700 dark:text-gray-300">
                                    Baris pertama file harus berisi judul kolom berikut:
                                </p>

                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    id_barang, customer, model, fabric_code, fabric, color, foam, ft, backing, wip_code, foam_code, foam_alt, foam_width, scrim_code, scrim_width, Id Settings, Qty/Roll (mtr), Speed (m/menit)
                                </p>

                                <a href="{{ route('item-master.template') }}"
                                    class="mt-3 inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-medium text-gray-700 transition hover:bg-gray-100 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-700">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <path d="M12 4v12m0 0l-5-5m5 5l5-5M5 20h14" stroke="currentColor"
                                            stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                    Unduh Template Excel
                                </a>
                            </div>

                        </div>
                    </div>

                    {{-- ===================================================== --}}
                    {{-- FOOTER --}}
                    {{-- ===================================================== --}}

                    <div
                        class="sticky bottom-0 flex shrink-0 items-center justify-end gap-3 border-t border-gray-100 bg-white px-5 py-4 dark:border-gray-800 dark:bg-gray-900 sm:px-6">

                        <button type="button" @click="showImportItemMaster = false"
                            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                            Batal
                        </button>

                        <button type="submit" :disabled="!fileName"
                            class="inline-flex items-center justify-center rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-medium text-white shadow-theme-xs transition hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50">

                            <svg class="mr-1.5" width="18" height="18" viewBox="0 0 24 24" fill="none">
                                <path d="M12 16V4m0 0L7 9m5-5l5 5M5 20h14" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" stroke-linejoin="round" />
                            </svg>

                            Import
                        </button>

                    </div>

                </form>

            </div>
        </div>
    </template>
</div>