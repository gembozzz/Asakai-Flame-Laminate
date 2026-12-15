<div x-data="fabricReceivingForm({
    searchUrl: @js(route('fabric-receiving.item-master-search')),
    storeUrl: @js(route('fabric-receiving.store')),
    reserveUrl: @js(route('fabric-receiving.reserve-number')),
    cancelReservationUrl: @js(route('fabric-receiving.cancel-reservation')),
    csrfToken: @js(csrf_token()),
    updateUrl: @js(url('/fabric-receiving')),
    isOpen: @js(($errors->any() && old('_modal') !== null) || session('add_another', false)),
    mode: @js(old('_modal') === 'edit' ? 'edit' : 'create'),
    updateId: @js(old('id', '')),
    status: @js(old('fabric_status', '')),
    fabricCode: @js(old('fabric_code', '')),
    fabric: @js(old('fabric', '')),
    color: @js(old('color', '')),
    lotProduction: @js(old('lot_production', '')),
    rollNo: @js(old('roll_no', '')),
    qty: @js(old('qty', '')),
    receivingNo: @js(old('receiving_no', '')),
    reservationToken: @js(old('reservation_token', '')),
    itemId: @js(old('item_id', '')),
    selectedItem: @js($oldItemMaster),
    trial: {
        id: @js(old('trial_id', 'TRIAL')),
        customer: @js(old('trial_customer', '')),
        model: @js(old('trial_model', '')),
        fabricName: @js(old('trial_fabric_name', '')),
        color: @js(old('trial_color', '')),
        foamType: @js(old('trial_foam_type', '')),
        ft: @js(old('trial_ft', '')),
        sizeFoam: @js(old('trial_size_foam', '')),
        scrim: @js(old('trial_scrim', ''))
    }
})" x-on:open-create-fabric-receiving.window="openCreate()"
    x-on:open-update-fabric-receiving.window="openUpdate($event.detail)"
    x-on:keydown.escape.window="close()" x-cloak>
    <div x-show="isOpen" x-transition.opacity class="fixed inset-0 z-[999999] flex items-center justify-center bg-gray-900/60 p-3 sm:p-5" role="dialog" aria-modal="true" aria-labelledby="fabric-receiving-form-title">
        <div x-show="isOpen" x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
            class="flex max-h-[calc(100dvh-1.5rem)] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-2xl dark:border-gray-800 dark:bg-gray-900">
            <div class="shrink-0 border-b border-gray-100 px-5 py-3 dark:border-gray-800 sm:px-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 id="fabric-receiving-form-title" class="text-lg font-semibold text-gray-800 dark:text-white/90" x-text="mode === 'create' ? 'Tambah Fabric Receiving' : 'Edit Fabric Receiving'"></h2>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Satu nomor receiving dapat digunakan untuk beberapa roll.</p>
                    </div>
                    <button type="button" @click="close()" aria-label="Tutup modal" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" /></svg>
                    </button>
                </div>
            </div>

            <form method="POST" :action="mode === 'create' ? storeUrl : `${updateUrl}/${updateId}`" class="min-h-0 flex-1 overflow-y-auto" @submit="validateBeforeSubmit($event)">
                @csrf
                <input type="hidden" name="_method" value="PUT" :disabled="mode === 'create'">
                <input type="hidden" name="_modal" :value="mode">
                <input type="hidden" name="fabric_status" x-model="status">
                <input type="hidden" name="reservation_token" x-model="reservationToken" :disabled="mode !== 'create'">
                <input type="hidden" name="item_id" x-model="itemId" :disabled="status !== 'plan'">

                <div class="px-5 pt-4 sm:px-6">
                    <label for="fabric-receiving-number" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Receiving No</label>
                    <input id="fabric-receiving-number" name="receiving_no" type="text" :value="receivingNo"
                        placeholder="Menyiapkan nomor receiving..." readonly
                        class="h-10 w-full rounded-lg border border-gray-300 bg-gray-100 px-3 text-sm font-medium text-gray-800 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
                    @error('reservation_token')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                </div>

                <div class="px-5 pt-4 sm:px-6">
                    <div class="inline-flex rounded-lg border border-gray-200 bg-gray-50 p-1 dark:border-gray-700 dark:bg-gray-800" role="group" aria-label="Status fabric">
                        <button type="button" @click="setStatus('plan')" :aria-pressed="status === 'plan'" :class="status === 'plan' ? 'bg-white text-brand-600 shadow-sm dark:bg-gray-700 dark:text-brand-300' : 'text-gray-500 dark:text-gray-400'" class="rounded-md px-5 py-2 text-sm font-medium">Allocated</button>
                        <button type="button" @click="setStatus('common')" :aria-pressed="status === 'common'" :class="status === 'common' ? 'bg-white text-brand-600 shadow-sm dark:bg-gray-700 dark:text-brand-300' : 'text-gray-500 dark:text-gray-400'" class="rounded-md px-5 py-2 text-sm font-medium">Common</button>
                        <button type="button" @click="setStatus('trial')" :aria-pressed="status === 'trial'" :class="status === 'trial' ? 'bg-white text-brand-600 shadow-sm dark:bg-gray-700 dark:text-brand-300' : 'text-gray-500 dark:text-gray-400'" class="rounded-md px-5 py-2 text-sm font-medium">Trial</button>
                    </div>
                </div>

                <div x-show="status === 'plan'" class="grid grid-cols-1 gap-3 px-5 py-4 sm:grid-cols-2 sm:px-6">
                    <div class="relative sm:col-span-2">
                        <label for="fabric-receiving-item-search" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Pilih Item (ID barang) <span class="text-error-500">*</span></label>
                        <input id="fabric-receiving-item-search" type="search" x-model="itemSearch" @input.debounce.300ms="searchOptions('items', itemSearch)" @keydown.escape.stop="closeSuggestions()" autocomplete="off" placeholder="Cari ID, customer, atau model"
                            class="h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 outline-none focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                        @error('item_id')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                        <div x-show="suggestionType === 'items' && suggestionsOpen" x-cloak class="absolute left-0 right-0 top-full z-50 mt-1 max-h-56 overflow-y-auto rounded-lg border border-gray-200 bg-white py-1 shadow-xl dark:border-gray-700 dark:bg-gray-900">
                            <p x-show="searchStatus === 'loading'" class="px-3 py-2 text-sm text-gray-500">Mencari...</p>
                            <p x-show="searchStatus === 'empty'" class="px-3 py-2 text-sm text-gray-500">Item tidak ditemukan.</p>
                            <template x-for="item in suggestions" :key="item.item_id">
                                <button type="button" @click="selectItem(item)" x-text="item.label" class="block w-full px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800"></button>
                            </template>
                        </div>
                    </div>
                    <div x-show="selectedItem" class="grid grid-cols-2 gap-x-4 gap-y-1 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-xs dark:border-gray-700 dark:bg-gray-800 sm:col-span-2 sm:grid-cols-4">
                        <p><span class="text-gray-500 dark:text-gray-400">ID:</span> <strong x-text="selectedItem?.id_barang ?? ''"></strong></p>
                        <p><span class="text-gray-500 dark:text-gray-400">Customer:</span> <strong x-text="selectedItem?.customer ?? ''"></strong></p>
                        <p><span class="text-gray-500 dark:text-gray-400">Model:</span> <strong x-text="selectedItem?.model ?? ''"></strong></p>
                        <p><span class="text-gray-500 dark:text-gray-400">Fabric:</span> <strong x-text="`${selectedItem?.fabric ?? ''} ${selectedItem?.color ?? ''}`"></strong></p>
                        <p><span class="text-gray-500 dark:text-gray-400">Foam:</span> <strong x-text="selectedItem?.foam_type ?? ''"></strong></p>
                        <p><span class="text-gray-500 dark:text-gray-400">FT:</span> <strong x-text="selectedItem?.ft ?? ''"></strong></p>
                        <p><span class="text-gray-500 dark:text-gray-400">Size Foam:</span> <strong x-text="selectedItem?.size_foam ?? ''"></strong></p>
                        <p><span class="text-gray-500 dark:text-gray-400">Scrim:</span> <strong x-text="selectedItem?.scrim ?? ''"></strong></p>
                    </div>
                </div>

                <div x-show="status === 'common'" class="grid grid-cols-1 gap-3 px-5 py-4 sm:grid-cols-2 sm:px-6">
                    <div class="relative sm:col-span-2">
                        <label for="fabric-receiving-fabric-search" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Fabric Code / Fabric / Color <span class="text-error-500">*</span></label>
                        <input id="fabric-receiving-fabric-search" name="fabric_code" type="search" x-model="fabricCode" @input.debounce.300ms="searchOptions('fabrics', fabricCode)" @keydown.escape.stop="closeSuggestions()" autocomplete="off" placeholder="Cari fabric code, nama fabric, atau color" required :disabled="status !== 'common'"
                            class="h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 outline-none focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                        @error('fabric_code')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                        <div x-show="suggestionType === 'fabrics' && suggestionsOpen" x-cloak class="absolute left-0 right-0 top-full z-50 mt-1 max-h-56 overflow-y-auto rounded-lg border border-gray-200 bg-white py-1 shadow-xl dark:border-gray-700 dark:bg-gray-900">
                            <p x-show="searchStatus === 'loading'" class="px-3 py-2 text-sm text-gray-500">Mencari...</p>
                            <p x-show="searchStatus === 'empty'" class="px-3 py-2 text-sm text-gray-500">Fabric tidak ditemukan.</p>
                            <template x-for="(item, index) in suggestions" :key="`${item.fabric_code}-${item.fabric}-${item.color}-${index}`">
                                <button type="button" @click="selectFabric(item)" x-text="item.label" class="block w-full px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800"></button>
                            </template>
                        </div>
                    </div>
                    <div>
                        <label for="fabric-receiving-fabric" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Fabric <span class="text-error-500">*</span></label>
                        <input id="fabric-receiving-fabric" name="fabric" type="text" x-model="fabric" readonly required :disabled="status !== 'common'" class="h-10 w-full rounded-lg border border-gray-300 bg-gray-100 px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
                        @error('fabric')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="fabric-receiving-color" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Color <span class="text-error-500">*</span></label>
                        <input id="fabric-receiving-color" name="color" type="text" x-model="color" readonly required :disabled="status !== 'common'" class="h-10 w-full rounded-lg border border-gray-300 bg-gray-100 px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-800 dark:text-white/90">
                        @error('color')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div x-show="status === 'trial'" class="grid grid-cols-2 gap-2 px-5 py-4 sm:grid-cols-3 sm:px-6">
                    <div>
                        <label for="trial-id" class="mb-1 block text-[11px] font-medium text-gray-700 dark:text-gray-300">ID <span class="text-error-500">*</span></label>
                        <input id="trial-id" name="trial_id" type="text" maxlength="255" x-model="trial.id" :disabled="status !== 'trial'" required class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-2.5 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90">
                        @error('trial_id')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="trial-customer" class="mb-1 block text-[11px] font-medium text-gray-700 dark:text-gray-300">Customer <span class="text-error-500">*</span></label>
                        <input id="trial-customer" name="trial_customer" type="text" maxlength="255" x-model="trial.customer" :disabled="status !== 'trial'" required class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-2.5 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90">
                        @error('trial_customer')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="trial-model" class="mb-1 block text-[11px] font-medium text-gray-700 dark:text-gray-300">Model <span class="text-error-500">*</span></label>
                        <input id="trial-model" name="trial_model" type="text" maxlength="255" x-model="trial.model" :disabled="status !== 'trial'" required class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-2.5 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90">
                        @error('trial_model')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="trial-fabric-name" class="mb-1 block text-[11px] font-medium text-gray-700 dark:text-gray-300">Fabric Name <span class="text-error-500">*</span></label>
                        <input id="trial-fabric-name" name="trial_fabric_name" type="text" maxlength="255" x-model="trial.fabricName" :disabled="status !== 'trial'" required class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-2.5 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90">
                        @error('trial_fabric_name')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="trial-color" class="mb-1 block text-[11px] font-medium text-gray-700 dark:text-gray-300">Color <span class="text-error-500">*</span></label>
                        <input id="trial-color" name="trial_color" type="text" maxlength="255" x-model="trial.color" :disabled="status !== 'trial'" required class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-2.5 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90">
                        @error('trial_color')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="trial-foam-type" class="mb-1 block text-[11px] font-medium text-gray-700 dark:text-gray-300">Foam Type <span class="text-error-500">*</span></label>
                        <input id="trial-foam-type" name="trial_foam_type" type="text" maxlength="255" x-model="trial.foamType" :disabled="status !== 'trial'" required class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-2.5 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90">
                        @error('trial_foam_type')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="trial-ft" class="mb-1 block text-[11px] font-medium text-gray-700 dark:text-gray-300">FT <span class="text-error-500">*</span></label>
                        <input id="trial-ft" name="trial_ft" type="text" maxlength="255" x-model="trial.ft" :disabled="status !== 'trial'" required class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-2.5 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90">
                        @error('trial_ft')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="trial-size-foam" class="mb-1 block text-[11px] font-medium text-gray-700 dark:text-gray-300">Size Foam <span class="text-error-500">*</span></label>
                        <input id="trial-size-foam" name="trial_size_foam" type="text" maxlength="255" x-model="trial.sizeFoam" :disabled="status !== 'trial'" required class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-2.5 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90">
                        @error('trial_size_foam')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="trial-scrim" class="mb-1 block text-[11px] font-medium text-gray-700 dark:text-gray-300">Scrim <span class="text-error-500">*</span></label>
                        <input id="trial-scrim" name="trial_scrim" type="text" maxlength="255" x-model="trial.scrim" :disabled="status !== 'trial'" required class="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-2.5 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90">
                        @error('trial_scrim')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 px-5 pb-4 sm:grid-cols-3 sm:px-6">
                    <div>
                        <label for="fabric-receiving-lot" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Lot Production <span class="text-error-500">*</span></label>
                        <input id="fabric-receiving-lot" name="lot_production" type="text" maxlength="255" x-model="lotProduction" required class="h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90">
                        @error('lot_production')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="fabric-receiving-roll" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">No. Roll <span class="font-normal text-gray-500">(opsional)</span></label>
                        <input id="fabric-receiving-roll" name="roll_no" type="text" maxlength="50" x-model="rollNo" class="h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90">
                        @error('roll_no')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="fabric-receiving-qty" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Qty (meter) <span class="text-error-500">*</span></label>
                        <input id="fabric-receiving-qty" name="qty" type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]{1,2})?" placeholder="Contoh: 30 atau 30,5" x-model="qty" required class="h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90">
                        @error('qty')<p class="mt-1 text-xs text-error-500">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div x-show="formError" x-text="formError" role="alert" class="px-5 pb-3 text-xs text-error-500 sm:px-6"></div>
                <div class="flex shrink-0 justify-end gap-3 border-t border-gray-100 px-5 py-3 dark:border-gray-800 sm:px-6">
                    <button type="button" @click="close()" class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Batal</button>
                    <button type="submit" name="submit_action" value="add_another" x-show="mode === 'create'" :disabled="!reservationToken || reservationLoading" class="inline-flex h-10 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50">Simpan &amp; Tambah Lagi</button>
                    <button type="submit" name="submit_action" :value="mode === 'create' ? 'print' : 'save'" :formtarget="mode === 'create' ? '_blank' : null" :disabled="mode === 'create' && (!reservationToken || reservationLoading)" class="inline-flex h-10 items-center justify-center rounded-lg px-5 text-sm font-medium text-white disabled:cursor-not-allowed disabled:opacity-50" :class="mode === 'create' ? 'bg-success-500 hover:bg-success-600' : 'bg-brand-500 hover:bg-brand-600'" x-text="mode === 'create' ? 'Cetak Label' : 'Simpan Perubahan'"></button>
                </div>
            </form>
        </div>
    </div>
</div>
