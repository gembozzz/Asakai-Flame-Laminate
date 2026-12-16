{{-- Modal untuk mengubah Item Master --}}

<div x-data="{
    showEditItemMaster: @js($errors->any() && request()->routeIs('item-master') && old('_method') === 'PUT'),

    updateUrlTemplate: @js(route('item-master.update', ':id')),

    itemId: @js(old('id_barang', '')),
    idBarang: @js(old('id_barang', '')),
    customer: @js(old('customer', '')),
    model: @js(old('model', '')),
    fabricCode: @js(old('fabric_code', '')),
    fabric: @js(old('fabric', '')),
    color: @js(old('color', '')),
    foam: @js(old('foam', '')),
    ft: @js(old('ft', '')),
    backing: @js(old('backing', '')),
    tricotLabel: @js(old('tricot_label', '')),
    wipCode: @js(old('wip_code', '')),
    foamCode: @js(old('foam_code', '')),
    foamAlt: @js(old('foam_alt', '')),
    foamWidth: @js(old('foam_width', '')),
    scrimCode: @js(old('scrim_code', '')),
    scrimWidth: @js(old('scrim_width', '')),
    idSetting: @js(old('id_setting', '')),
    qtyRoll: @js(old('qty_roll', '')),
    speed: @js(old('speed', '')),

    get formAction() {
        return this.updateUrlTemplate.replace(':id', encodeURIComponent(this.itemId));
    },

    openEditItemMaster(data) {
        this.itemId = data.id_barang ?? '';
        this.idBarang = data.id_barang ?? '';
        this.customer = data.customer ?? '';
        this.model = data.model ?? '';
        this.fabricCode = data.fabric_code ?? '';
        this.fabric = data.fabric ?? '';
        this.color = data.color ?? '';
        this.foam = data.foam ?? '';
        this.ft = data.ft ?? '';
        this.backing = data.backing ?? '';
        this.tricotLabel = data.tricot_label ?? '';
        this.wipCode = data.wip_code ?? '';
        this.foamCode = data.foam_code ?? '';
        this.foamAlt = data.foam_alt ?? '';
        this.foamWidth = data.foam_width ?? '';
        this.scrimCode = data.scrim_code ?? '';
        this.scrimWidth = data.scrim_width ?? '';
        this.idSetting = data.id_setting ?? '';
        this.qtyRoll = data.qty_roll ?? '';
        this.speed = data.speed ?? '';

        this.showEditItemMaster = true;
    },

    scrollToFirstError() {
        this.$nextTick(() => {
            const error = this.$el.querySelector('form p.text-error-500');
            const field = error?.parentElement;
            field?.scrollIntoView({ block: 'center' });
            field?.querySelector('input')?.focus({ preventScroll: true });
        });
    }
}" x-init="if (showEditItemMaster) scrollToFirstError()"
    x-on:open-update-item-master.window="openEditItemMaster($event.detail)"
    x-on:keydown.escape.window="showEditItemMaster = false">

    <template x-teleport="body">
        <div x-show="showEditItemMaster" x-transition.opacity
            class="fixed inset-0 z-[99999] flex items-center justify-center overflow-y-auto bg-gray-900/50 p-2 sm:p-4"
            style="display: none; z-index: 999999;" role="dialog" aria-modal="true"
            aria-labelledby="edit-item-master-title">

            {{-- ===================================================== --}}
            {{-- MODAL CONTAINER --}}
            {{-- ===================================================== --}}

            <div x-show="showEditItemMaster" x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95" @click.outside="showEditItemMaster = false"
                class="item-master-dialog relative my-auto flex max-h-[calc(100dvh-2rem)] w-full max-w-6xl shrink-0 flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900">

                {{-- ===================================================== --}}
                {{-- HEADER --}}
                {{-- ===================================================== --}}

                <div class="item-master-modal-header shrink-0 border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                    <div class="flex items-start justify-between gap-4">

                        <div>
                            <h2 id="edit-item-master-title"
                                class="text-lg font-semibold text-gray-800 dark:text-white/90">
                                Edit Item Master
                            </h2>

                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                Ubah data item master.
                            </p>
                        </div>

                        {{-- Close Button --}}
                        <button type="button" @click="showEditItemMaster = false" aria-label="Tutup modal"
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

                <form method="POST" :action="formAction" data-enter-to-next
                    class="item-master-form flex min-h-0 flex-1 flex-col overflow-hidden [&_label]:truncate [&_label]:whitespace-nowrap">

                    @csrf
                    @method('PUT')

                    <div class="item-master-form-body min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 py-5 sm:px-6 sm:py-6">
                        <div class="item-master-form-grid grid grid-cols-1 items-start gap-4 md:grid-cols-2 xl:grid-cols-4">
                                {{-- ID BARANG (readonly karena dipakai sebagai kunci di URL update) --}}
                                <div>
                                    <label for="edit-item-master-id-barang"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Id Barang
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="edit-item-master-id-barang" name="id_barang" type="text"
                                        x-model="idBarang" required readonly
                                        class="h-11 w-full cursor-not-allowed rounded-lg border border-gray-300 bg-gray-100 px-4 text-sm text-gray-500 shadow-theme-xs outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400">

                                    @error('id_barang')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- CUSTOMER --}}
                                <div>
                                    <label for="edit-item-master-customer"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Customer
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="edit-item-master-customer" name="customer" type="text" x-model="customer"
                                        autocomplete="off" placeholder="Masukkan customer"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                    @error('customer')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- MODEL --}}
                                <div>
                                    <label for="edit-item-master-model"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Model
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="edit-item-master-model" name="model" type="text" x-model="model"
                                        autocomplete="off" placeholder="Masukkan model"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                    @error('model')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- FABRIC CODE --}}
                                <div>
                                    <label for="edit-item-master-fabric-code"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Fabric Code
                                    </label>

                                    <input id="edit-item-master-fabric-code" name="fabric_code" type="text"
                                        maxlength="255"
                                        x-model="fabricCode" autocomplete="off" placeholder="Masukkan fabric code"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                    @error('fabric_code')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- FABRIC --}}
                                <div>
                                    <label for="edit-item-master-fabric"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Fabric
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="edit-item-master-fabric" name="fabric" type="text" x-model="fabric"
                                        autocomplete="off" placeholder="Masukkan fabric"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                    @error('fabric')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- COLOR --}}
                                <div>
                                    <label for="edit-item-master-color"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Color
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="edit-item-master-color" name="color" type="text" x-model="color"
                                        autocomplete="off" placeholder="Masukkan color"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                    @error('color')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- FT --}}
                                <div>
                                    <label for="edit-item-master-ft"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        FT
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="edit-item-master-ft" name="ft" type="text" x-model="ft"
                                        autocomplete="off" placeholder="Masukkan FT"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                    @error('ft')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- FOAM --}}
                                <div>
                                    <label for="edit-item-master-foam"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Foam
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="edit-item-master-foam" name="foam" type="text" x-model="foam"
                                        autocomplete="off" placeholder="Masukkan foam"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                    @error('foam')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- BACKING --}}
                                <div>
                                    <label for="edit-item-master-backing"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Backing
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="edit-item-master-backing" name="backing" type="text" x-model="backing"
                                        autocomplete="off" placeholder="Masukkan backing"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                    @error('backing')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- TRICOT LABEL --}}
                                <div>
                                    <label for="edit-item-master-tricot-label"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Tricot Label
                                    </label>

                                    <input id="edit-item-master-tricot-label" name="tricot_label" type="text"
                                        maxlength="255" x-model="tricotLabel" autocomplete="off"
                                        placeholder="Label khusus Tricot untuk cetak"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                    @error('tricot_label')
                                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                                    @enderror
                                </div>

                                {{-- WIP CODE --}}
                                <div>
                                    <label for="edit-item-master-wip-code"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        WIP Code
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="edit-item-master-wip-code" name="wip_code" type="text" x-model="wipCode"
                                        autocomplete="off" placeholder="Masukkan WIP code"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                    @error('wip_code')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- FOAM CODE --}}
                                <div>
                                    <label for="edit-item-master-foam-code"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Foam Code
                                    </label>

                                    <input id="edit-item-master-foam-code" name="foam_code" type="text"
                                        x-model="foamCode" autocomplete="off" placeholder="Masukkan foam code"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                    @error('foam_code')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- FOAM ALT --}}
                                <div>
                                    <label for="edit-item-master-foam-alt"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Foam Alt
                                    </label>
                                    <input id="edit-item-master-foam-alt" name="foam_alt" type="text"
                                        x-model="foamAlt" autocomplete="off" placeholder="Masukkan foam alternatif"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">
                                    @error('foam_alt')
                                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                                    @enderror
                                </div>

                                {{-- FOAM WIDTH --}}
                                <div>
                                    <label for="edit-item-master-foam-width"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Foam Width
                                    </label>
                                    <input id="edit-item-master-foam-width" name="foam_width" type="number"
                                        min="0" step="any" x-model="foamWidth" autocomplete="off"
                                        placeholder="Masukkan foam width"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">
                                    @error('foam_width')
                                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                                    @enderror
                                </div>

                                {{-- SCRIM CODE --}}
                                <div>
                                    <label for="edit-item-master-scrim-code"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Scrim Code
                                    </label>
                                    <input id="edit-item-master-scrim-code" name="scrim_code" type="text"
                                        x-model="scrimCode" autocomplete="off" placeholder="Masukkan scrim code"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">
                                    @error('scrim_code')
                                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                                    @enderror
                                </div>

                                {{-- SCRIM WIDTH --}}
                                <div>
                                    <label for="edit-item-master-scrim-width"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Scrim Width
                                    </label>

                                    <input id="edit-item-master-scrim-width" name="scrim_width" type="number"
                                        min="0" step="any" x-model="scrimWidth" autocomplete="off"
                                        placeholder="Masukkan scrim width"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                    @error('scrim_width')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- ID SETTING --}}
                                <div>
                                    <label for="edit-item-master-id-setting"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Id Settings
                                    </label>
                                    <input id="edit-item-master-id-setting" name="id_setting" type="text"
                                        x-model="idSetting" autocomplete="off" placeholder="Masukkan Id Settings"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">
                                    @error('id_setting')
                                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                                    @enderror
                                </div>

                                {{-- QTY PER ROLL --}}
                                <div>
                                    <label for="edit-item-master-qty-roll"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Qty/Roll (mtr)
                                    </label>
                                    <input id="edit-item-master-qty-roll" name="qty_roll" type="number"
                                        min="0.01" step="any" x-model="qtyRoll" autocomplete="off"
                                        placeholder="Masukkan Qty/Roll"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">
                                    @error('qty_roll')
                                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                                    @enderror
                                </div>

                                {{-- SPEED --}}
                                <div>
                                    <label for="edit-item-master-speed"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Speed (m/menit)
                                    </label>
                                    <input id="edit-item-master-speed" name="speed" type="number"
                                        min="0.01" step="any" x-model="speed" autocomplete="off"
                                        placeholder="Masukkan speed"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">
                                    @error('speed')
                                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                                    @enderror
                            </div>

                        </div>
                    </div>

                    <div class="item-master-form-footer flex shrink-0 items-center justify-end gap-3 border-t border-gray-100 bg-white px-5 py-4 dark:border-gray-800 dark:bg-gray-900 sm:px-6">
                        <button type="button" @click="showEditItemMaster = false"
                            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                            Batal
                        </button>

                        <button type="submit"
                            class="inline-flex items-center justify-center rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-medium text-white shadow-theme-xs transition hover:bg-brand-600">

                            <svg class="mr-1.5" width="18" height="18" viewBox="0 0 24 24" fill="none">
                                <path d="M5 12.5L9.5 17L19 7.5" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" stroke-linejoin="round" />
                            </svg>

                            Simpan Perubahan
                        </button>

                    </div>

                </form>

            </div>
        </div>
    </template>
</div>