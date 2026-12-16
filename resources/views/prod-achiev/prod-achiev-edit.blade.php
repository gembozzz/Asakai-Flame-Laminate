{{-- ============================================================
MODAL UPDATE PRODUCTION ACHIEVEMENT
============================================================ --}}

<div x-data="{
        showUpdateProdAchiev: false,

        updateProdAchievId: null,

        prodDate: '',
        prodTarget: '',
        prodRealization: '',

        get prodVariance() {
            const target = Number(this.prodTarget) || 0;
            const realization = Number(this.prodRealization) || 0;

            return realization - target;
        },

        openUpdateProdAchiev(data) {
            console.log('DATA EDIT:', data);

            this.updateProdAchievId = data.id;

            console.log('ID EDIT:', this.updateProdAchievId);

            this.prodDate = data.prod_date
                ? String(data.prod_date).substring(0, 10)
                : '';

            this.prodTarget = data.prod_target ?? '';
            this.prodRealization = data.prod_realization ?? '';

            this.showUpdateProdAchiev = true;
        },

        closeUpdateProdAchiev() {
            this.showUpdateProdAchiev = false;
        }
    }" x-init="
        window.addEventListener('open-update-prod-achiev', event => {
            openUpdateProdAchiev(event.detail);
        });
    " x-on:keydown.escape.window="showUpdateProdAchiev = false">

    <template x-teleport="body">
        <div x-show="showUpdateProdAchiev" x-transition.opacity
    class="fixed inset-0 z-[99999] flex items-center justify-center overflow-y-auto bg-gray-900/50 p-4"
    style="display: none; z-index: 999999;" role="dialog" aria-modal="true" aria-labelledby="update-prod-achiev-title">

    {{-- ============================================================
    MODAL
    ============================================================= --}}

    <div x-show="showUpdateProdAchiev" x-transition:enter="ease-out duration-200"
        x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
        x-transition:leave-end="opacity-0 scale-95" @click.outside="closeUpdateProdAchiev()"
        class="relative my-auto w-full overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900"
        style="max-width: min(100%, 32rem);">

        {{-- ============================================================
        HEADER
        ============================================================= --}}

        <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
            <div>
                <h2 id="update-prod-achiev-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">
                    Edit Pencapaian Produksi
                </h2>

                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Perbarui data pencapaian produksi.
                </p>
            </div>

            {{-- Close Button --}}
            <button type="button" @click="closeUpdateProdAchiev()" aria-label="Tutup modal"
                class="flex h-9 w-9 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                </svg>
            </button>
        </div>

        {{-- ============================================================
        FORM
        ============================================================= --}}

        <form method="POST" id="update-prod-achiev-form" data-enter-to-next
            x-bind:action="'{{ url('/prod-achiev') }}/' + updateProdAchievId" class=" p-5 sm:p-6">
            @csrf
            @method('PUT')

            <div class="space-y-5">

                {{-- Tanggal Produksi --}}
                <div>
                    <label for="update-prod-date"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Tanggal Produksi
                        <span class="text-error-500">*</span>
                    </label>

                    <input id="update-prod-date" name="prod_date" type="date" x-model="prodDate" required
                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                </div>

                {{-- Target Produksi --}}
                <div>
                    <label for="update-prod-target"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Target Produksi
                        <span class="text-error-500">*</span>
                    </label>

                    <input id="update-prod-target" name="prod_target" type="number" min="0" step="1"
                        x-model="prodTarget" required placeholder="Masukkan target produksi"
                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">
                </div>

                {{-- Realisasi Produksi --}}
                <div>
                    <label for="update-prod-realization"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Realisasi Produksi
                        <span class="text-error-500">*</span>
                    </label>

                    <input id="update-prod-realization" name="prod_realization" type="number" min="0" step="1"
                        x-model="prodRealization" required placeholder="Masukkan realisasi produksi"
                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">
                </div>

                {{-- Variance --}}
                <div>
                    <label for="update-prod-variance"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Variance
                    </label>

                    <input id="update-prod-variance" type="number" :value="prodVariance" readonly
                        class="h-11 w-full rounded-lg border border-gray-300 bg-gray-100 px-4 text-sm font-medium text-gray-800 shadow-theme-xs outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">

                    <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">
                        Variance dihitung otomatis dari realisasi dikurangi target.
                    </p>
                </div>

            </div>

            {{-- ============================================================
            FOOTER
            ============================================================= --}}

            <div class="mt-6 flex items-center justify-end gap-3 border-t border-gray-100 pt-5 dark:border-gray-800">
                <button type="button" @click="closeUpdateProdAchiev()"
                    class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                    Batal
                </button>

                <button type="submit"
                    class="inline-flex items-center justify-center rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-medium text-white shadow-theme-xs transition hover:bg-brand-600">
                    <svg class="mr-1.5" width="18" height="18" viewBox="0 0 24 24" fill="none"
                        xmlns="http://www.w3.org/2000/svg">
                        <path d="M5 12.5L9.5 17L19 7.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                            stroke-linejoin="round" />
                    </svg>

                    Simpan Perubahan
                </button>
            </div>

        </form>
    </div>
    </div>
    </template>
</div>