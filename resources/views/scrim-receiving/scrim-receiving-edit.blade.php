<div x-data="scrimReceivingForm({
    mode: 'edit',
    searchUrl: @js(route('scrim-receiving.item-master-search')),
    isOpen: @js($errors->any() && old('_modal') === 'edit'),
    updateId: @js(old('id')),
    updateUrl: @js(url('/scrim-receiving')),
    scrimCode: @js(old('scrim_code', '')),
    scrimType: @js(old('scrim_type', '')),
    scrimWidth: @js(old('scrim_width', '')),
    lotProduction: @js(old('lot_production', '')),
    rollNo: @js(old('roll_no', '')),
    qty: @js(old('qty', '')),
    originalScrimCode: @js(old('original_scrim_code', old('scrim_code', ''))),
    scrimCodeValid: @js($errors->any() && old('_modal') === 'edit' && !$errors->has('scrim_code'))
})" x-on:open-update-scrim-receiving.window="openUpdate($event.detail)" x-on:keydown.escape.window="handleEscape()" x-on:scroll.window="positionDropdown()" x-on:resize.window="positionDropdown()">
    <template x-teleport="body">
        <div x-show="isOpen" x-transition.opacity class="fixed inset-0 z-[99999] flex items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6" style="display:none; z-index:999999;" role="dialog" aria-modal="true" aria-labelledby="update-scrim-receiving-title">
            <div x-show="isOpen" x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100" x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" @click.outside="close()" class="relative flex max-h-[calc(100dvh-2rem)] w-full max-w-xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900" style="max-width: 36rem;">
                <div class="shrink-0 border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 id="update-scrim-receiving-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Edit Scrim Receiving</h2>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Qty dapat disesuaikan sebelum roll dipakai; perubahan tercatat di riwayat movement.</p>
                        </div>
                        <button type="button" @click="close()" aria-label="Tutup modal" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                        </button>
                    </div>
                </div>
                <form method="POST" :action="updateUrl + '/' + updateId" class="min-h-0 flex-1 overflow-y-auto" data-enter-to-next @scroll="positionDropdown()" @submit="if (!scrimCodeValid) { $event.preventDefault(); $refs.scrimCodeInput.focus(); }">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_modal" value="edit">
                    <input type="hidden" name="id" x-model="updateId" value="{{ old('id') }}">
                    <input type="hidden" name="original_scrim_code" x-model="originalScrimCode" value="{{ old('original_scrim_code') }}">
                    <div class="grid grid-cols-1 gap-5 px-5 py-5 sm:grid-cols-2 sm:px-6 sm:py-6">
                        <div>
                            <label for="edit-scrim-code" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Scrim Code <span class="text-error-500">*</span></label>
                            <input id="edit-scrim-code" name="scrim_code" type="text" maxlength="255" value="{{ old('scrim_code') }}" x-model="scrimCode" x-ref="scrimCodeInput" autocomplete="off" role="combobox" aria-autocomplete="list" aria-controls="edit-scrim-code-results" :aria-expanded="dropdownOpen.toString()" @input="$nextTick(() => handleScrimCodeInput())" @keydown.arrow-down.prevent="moveHighlight(1)" @keydown.arrow-up.prevent="moveHighlight(-1)" @keydown.enter.prevent="selectHighlighted()" @keydown.escape.stop.prevent="resetSearch()" required class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            @error('scrim_code')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                            <p x-show="scrimCode.trim() && !scrimCodeValid" x-cloak class="mt-1.5 text-xs text-error-500">Pilih scrim code dari daftar</p>
                        </div>
                        <div>
                            <label for="edit-scrim-type" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Scrim Type <span class="text-error-500">*</span></label>
                            <input id="edit-scrim-type" name="scrim_type" type="text" maxlength="255" value="{{ old('scrim_type') }}" x-model="scrimType" @input="manuallyChangedType = true" required class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Terisi otomatis dari Item Master</p>
                            @error('scrim_type')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="edit-scrim-width" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Scrim Width <span class="text-error-500">*</span></label>
                            <input id="edit-scrim-width" name="scrim_width" type="number" min="0.01" step="0.01" value="{{ old('scrim_width') }}" x-model="scrimWidth" @input="manuallyChangedWidth = true" required class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Terisi otomatis dari Item Master</p>
                            @error('scrim_width')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="edit-scrim-lot-production" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Roll Production <span class="text-error-500">*</span></label>
                            <input id="edit-scrim-lot-production" name="lot_production" type="text" maxlength="255" value="{{ old('lot_production') }}" x-model="lotProduction" x-ref="lotProductionInput" required class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            @error('lot_production')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="edit-scrim-roll-no" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">No. Roll <span class="font-normal text-gray-500 dark:text-gray-400">(opsional)</span></label>
                            <input id="edit-scrim-roll-no" name="roll_no" type="text" maxlength="50" value="{{ old('roll_no') }}" x-model="rollNo" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            @error('roll_no')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="edit-scrim-qty" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Qty <span class="text-error-500">*</span></label>
                            <input id="edit-scrim-qty" name="qty" type="number" min="0.01" step="0.01" value="{{ old('qty') }}" x-model="qty" required class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            @error('qty')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="flex justify-end gap-3 border-t border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                        <button type="button" @click="close()" class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Batal</button>
                        <button type="submit" :disabled="!scrimCodeValid" class="inline-flex h-10 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
    <template x-teleport="body">
        <div x-show="dropdownOpen" x-cloak x-transition class="overflow-y-auto rounded-lg border border-gray-200 bg-white py-1 shadow-xl dark:border-gray-700 dark:bg-gray-900" :style="dropdownStyle" role="listbox" id="edit-scrim-code-results" @click.stop @click.outside="resetSearch()">
            <p x-show="searchStatus === 'loading'" class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">Mencari...</p>
            <p x-show="searchStatus === 'empty'" class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">Tidak ditemukan di Item Master</p>
            <p x-show="searchStatus === 'error'" class="px-4 py-3 text-sm text-error-500">Pencarian gagal. Coba lagi.</p>
            <template x-for="(item, index) in searchResults" :key="`${item.scrim_code}-${item.scrim_width}-${item.scrim_type}-${index}`">
                <button type="button" @click="selectScrim(item)" @mouseenter="highlightedIndex = index" :class="highlightedIndex === index ? 'bg-brand-50 dark:bg-brand-500/10' : ''" class="block w-full px-4 py-2.5 text-left text-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-800" role="option" :aria-selected="highlightedIndex === index" x-text="item.label"></button>
            </template>
        </div>
    </template>
</div>
