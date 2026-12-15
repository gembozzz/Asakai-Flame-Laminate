<div x-data="fabricReceivingForm({
    mode: 'create',
    searchUrl: @js(route('fabric-receiving.item-master-search')),
    isOpen: @js($errors->any() && old('_modal') === 'create'),
    fabricCode: @js(old('fabric_code', '')),
    fabric: @js(old('fabric', '')),
    color: @js(old('color', '')),
    lotProduction: @js(old('lot_production', '')),
    rollNo: @js(old('roll_no', '')),
    qty: @js(old('qty', '')),
    fabricCodeValid: @js($errors->any() && old('_modal') === 'create' && !$errors->has('fabric_code'))
})" x-on:open-create-fabric-receiving.window="openCreate()" x-on:keydown.escape.window="handleEscape()"
    x-on:scroll.window="positionDropdown()" x-on:resize.window="positionDropdown()">
    <template x-teleport="body">
        <div x-show="isOpen" x-transition.opacity
            class="fixed inset-0 z-[99999] flex items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6"
            style="display:none; z-index:999999;" role="dialog" aria-modal="true"
            aria-labelledby="create-fabric-receiving-title">
            <div x-show="isOpen" x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95" @click.outside="close()"
                class="relative flex max-h-[calc(100dvh-2rem)] w-full max-w-xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900"
                style="max-width: 36rem;">
                <div class="shrink-0 border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 id="create-fabric-receiving-title"
                                class="text-lg font-semibold text-gray-800 dark:text-white/90">Tambah Fabric Receiving
                            </h2>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Catat fabric yang datang secara
                                manual.</p>
                        </div>
                        <button type="button" @click="close()" aria-label="Tutup modal"
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" />
                            </svg>
                        </button>
                    </div>
                </div>
                <form method="POST" action="{{ route('fabric-receiving.store') }}"
                    class="min-h-0 flex-1 overflow-y-auto" @scroll="positionDropdown()"
                    @submit="if (!fabricCodeValid) { $event.preventDefault(); $refs.fabricCodeInput.focus(); }">
                    @csrf
                    <input type="hidden" name="_modal" value="create">
                    <div class="grid grid-cols-1 gap-5 px-5 py-5 sm:grid-cols-2 sm:px-6 sm:py-6">
                        <div class="sm:col-span-2">
                            <label for="create-fabric-code"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Fabric Code /
                                Fabric / Color
                                <span class="text-error-500">*</span></label>
                            <input id="create-fabric-code" name="fabric_code" type="text" maxlength="255"
                                value="{{ old('fabric_code') }}" x-model="fabricCode" x-ref="fabricCodeInput"
                                autocomplete="off" placeholder="Cari fabric code, nama fabric, atau color"
                                role="combobox" aria-autocomplete="list" aria-controls="create-fabric-code-results"
                                :aria-expanded="dropdownOpen.toString()"
                                @input="$nextTick(() => handleFabricCodeInput())"
                                @keydown.arrow-down.prevent="moveHighlight(1)"
                                @keydown.arrow-up.prevent="moveHighlight(-1)"
                                @keydown.enter.prevent="selectHighlighted()"
                                @keydown.escape.stop.prevent="resetSearch()" required
                                class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500">
                            @error('fabric_code')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                            <p x-show="fabricCode.trim() && !fabricCodeValid" x-cloak
                                class="mt-1.5 text-xs text-error-500">Pilih fabric code dari daftar Item Master</p>
                        </div>
                        <div>
                            <label for="create-fabric-name"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Fabric <span
                                    class="text-error-500">*</span></label>
                            <input id="create-fabric-name" name="fabric" type="text" maxlength="255"
                                value="{{ old('fabric') }}" x-model="fabric" required
                                class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Terisi otomatis dari Item Master
                            </p>
                            @error('fabric')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="create-fabric-color"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Color <span
                                    class="text-error-500">*</span></label>
                            <input id="create-fabric-color" name="color" type="text" maxlength="255"
                                value="{{ old('color') }}" x-model="color" required
                                class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Terisi otomatis dari Item Master
                            </p>
                            @error('color')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="create-fabric-lot-production"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Lot Production
                                <span class="text-error-500">*</span></label>
                            <input id="create-fabric-lot-production" name="lot_production" type="text" maxlength="255"
                                value="{{ old('lot_production') }}" x-model="lotProduction" x-ref="lotProductionInput"
                                required
                                class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            @error('lot_production')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="create-fabric-roll-no"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">No. Roll <span
                                    class="font-normal text-gray-500 dark:text-gray-400">(opsional)</span></label>
                            <input id="create-fabric-roll-no" name="roll_no" type="text" maxlength="50"
                                value="{{ old('roll_no') }}" x-model="rollNo"
                                class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            @error('roll_no')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="create-fabric-qty"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Qty (meter)
                                <span class="text-error-500">*</span></label>
                            <input id="create-fabric-qty" name="qty" type="number" min="0.01" step="0.01"
                                value="{{ old('qty') }}" x-model="qty" required
                                class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                            @error('qty')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="flex justify-end gap-3 border-t border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                        <button type="button" @click="close()"
                            class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Batal</button>
                        <button type="submit" :disabled="!fabricCodeValid"
                            class="inline-flex h-10 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
    <template x-teleport="body">
        <div x-show="dropdownOpen" x-cloak x-transition
            class="overflow-y-auto rounded-lg border border-gray-200 bg-white py-1 shadow-xl dark:border-gray-700 dark:bg-gray-900"
            :style="dropdownStyle" role="listbox" id="create-fabric-code-results" @click.stop
            @click.outside="resetSearch()">
            <p x-show="searchStatus === 'loading'" class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">Mencari...
            </p>
            <p x-show="searchStatus === 'empty'" class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">Tidak
                ditemukan di Item Master</p>
            <p x-show="searchStatus === 'error'" class="px-4 py-3 text-sm text-error-500">Pencarian gagal. Coba lagi.
            </p>
            <template x-for="(item, index) in searchResults"
                :key="`${item.fabric_code}-${item.fabric}-${item.color}-${index}`">
                <button type="button" @click="selectFabric(item)" @mouseenter="highlightedIndex = index"
                    :class="highlightedIndex === index ? 'bg-brand-50 dark:bg-brand-500/10' : ''"
                    class="block w-full px-4 py-2.5 text-left text-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-800"
                    role="option" :aria-selected="highlightedIndex === index" x-text="item.label"></button>
            </template>
        </div>
    </template>
</div>