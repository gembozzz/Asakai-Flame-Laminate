{{-- Modal Edit Out Flow Defect --}}

<div x-data="{
    showUpdateOutflowDefect: false,
    updateId: null,

    searchItem: '',
    selectedItem: null,

    productionType: 'regular',
    itemCustomer: '',
    itemModel: '',
    itemFabricCode: '',
    itemFabric: '',
    itemColor: '',
    itemFt: '',
    itemFoam: '',
    itemBacking: '',
    itemWipCode: '',

    lotProduction: '',
    rejectDate: '',
    defectType: '',
    defectQty: '',
    status: '',
    location: '',
    notes: '',

    itemMasters: @js(
        $itemMasters->map(function ($item) {
            $label = collect([
                $item->customer,
                $item->model,
                $item->fabric,
                $item->color,
                $item->foam,
                $item->ft,
                $item->backing,
                $item->wip_code,
            ])->filter()->implode(' | ');

            return [
                'id_barang' => $item->id_barang,
                'customer' => $item->customer,
                'model' => $item->model,
                'fabric' => $item->fabric,
                'color' => $item->color,
                'foam' => $item->foam,
                'ft' => $item->ft,
                'backing' => $item->backing,
                'wip_code' => $item->wip_code,
                'label' => $label,
                'search' => strtolower($item->id_barang . ' ' . $label . ' ' . $item->foam . ' ' . $item->ft . ' ' . $item->backing),
            ];
        })->values()
    ),

    oldPhotos: [],
    removedPhotos: [],
    previewFotos: [],
    fotoError: '',

    get filteredItemMasters() {
        const search = this.searchItem.toLowerCase().trim();

        const list = !search
            ? this.itemMasters
            : this.itemMasters.filter(item => item.search.includes(search));

        return list.slice(0, 50);
    },

    selectItem(item) {
        this.selectedItem = item;
        this.searchItem = item.label;
    },

    clearItem() {
        this.selectedItem = null;
        this.searchItem = '';
    },

    hasTrialSpecification() {
        return [
            this.itemCustomer,
            this.itemModel,
            this.itemFabricCode,
            this.itemFabric,
            this.itemColor,
            this.itemFt,
            this.itemFoam,
            this.itemBacking,
            this.itemWipCode,
        ].some(value => String(value || '').trim() !== '');
    },

    clearSpecification() {
        this.clearItem();
        this.itemCustomer = '';
        this.itemModel = '';
        this.itemFabricCode = '';
        this.itemFabric = '';
        this.itemColor = '';
        this.itemFt = '';
        this.itemFoam = '';
        this.itemBacking = '';
        this.itemWipCode = '';
    },

    async changeProductionType(nextType) {
        if (nextType === this.productionType) return;

        const hasValues = this.productionType === 'regular'
            ? Boolean(this.selectedItem || this.searchItem.trim())
            : this.hasTrialSpecification();
        if (hasValues) {
            const result = await window.Swal.fire({
                text: 'Ganti tipe akan mengosongkan isian spesifikasi. Lanjutkan?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Lanjutkan',
                cancelButtonText: 'Batal',
            });
            if (!result.isConfirmed) {
                this.$root.querySelectorAll('input[name=production_type]').forEach(input => {
                    input.checked = input.value === this.productionType;
                });
                return;
            }
        }

        this.clearSpecification();
        this.productionType = nextType;
    },

    handleFotoChange(event) {
        const selectedFiles = Array.from(event.target.files || []);
        if (!selectedFiles.length) return;

        if (this.previewFotos.length + selectedFiles.length > 10) {
            this.fotoError = 'Maksimal 10 foto baru dapat dipilih.';
            const retainedFiles = new DataTransfer();
            this.previewFotos.forEach(foto => retainedFiles.items.add(foto.file));
            event.target.files = retainedFiles.files;
            return;
        }

        this.fotoError = '';
        const files = new DataTransfer();
        this.previewFotos.forEach(foto => files.items.add(foto.file));
        selectedFiles.forEach(file => files.items.add(file));
        event.target.files = files.files;
        this.previewFotos.push(...selectedFiles.map(file => ({
            file,
            url: URL.createObjectURL(file),
        })));
    },

    removeFoto(index) {
        const [foto] = this.previewFotos.splice(index, 1);
        if (foto) URL.revokeObjectURL(foto.url);
        this.fotoError = '';

        const input = document.getElementById('update-outflow-defect-fotos');
        if (!input) return;

        const files = new DataTransfer();
        this.previewFotos.forEach(item => files.items.add(item.file));
        input.files = files.files;
    },

    clearFotos() {
        this.previewFotos.forEach(foto => URL.revokeObjectURL(foto.url));
        this.previewFotos = [];
        this.fotoError = '';

        const input = document.getElementById('update-outflow-defect-fotos');
        if (input) input.value = '';
    },

    isOldPhotoRemoved(photo) {
        return this.removedPhotos.includes(photo.id);
    },

    toggleOldPhoto(photo) {
        if (!photo.id) return;

        this.removedPhotos = this.isOldPhotoRemoved(photo)
            ? this.removedPhotos.filter(id => id !== photo.id)
            : [...this.removedPhotos, photo.id];
    },

    openUpdateOutflowDefect(data) {
        this.updateId = data.id;
        this.productionType = data.production_type ?? 'regular';
        this.itemCustomer = data.item_customer ?? '';
        this.itemModel = data.item_model ?? '';
        this.itemFabricCode = data.item_fabric_code ?? '';
        this.itemFabric = data.item_fabric ?? '';
        this.itemColor = data.item_color ?? '';
        this.itemFt = data.item_ft ?? '';
        this.itemFoam = data.item_foam ?? '';
        this.itemBacking = data.item_backing ?? '';
        this.itemWipCode = data.item_wip_code ?? '';
        this.lotProduction = String(data.lot_production ?? '').slice(0, 10);
        this.rejectDate = String(data.finding_date ?? '').slice(0, 10);
        this.defectType = data.defect_type ?? '';
        this.defectQty = data.defect_qty ?? '';
        this.status = data.status ?? '';
        this.location = data.location ?? '';
        this.notes = data.notes ?? '';
        this.oldPhotos = data.photos ?? [];
        this.removedPhotos = [];
        this.previewFotos.forEach(foto => URL.revokeObjectURL(foto.url));
        this.previewFotos = [];
        this.fotoError = '';

        this.selectedItem = this.itemMasters.find(
            item => String(item.id_barang) === String(data.id_barang)
        ) ?? null;
        this.searchItem = this.selectedItem ? this.selectedItem.label : '';

        const fotoInput = document.getElementById('update-outflow-defect-fotos');

        if (fotoInput) {
            fotoInput.value = '';
        }

        this.showUpdateOutflowDefect = true;
        this.resetModalScroll();
    },

    resetModalScroll() {
        this.$nextTick(() => {
            const area = document.getElementById('update-outflow-defect-scroll-area');
            if (!area) return;

            area.scrollTop = 0;
            const error = area.querySelector('p.text-error-500');
            if (!error) return;

            const previous = error.previousElementSibling;
            const field = previous?.matches('input, select, textarea')
                ? previous
                : error.parentElement?.querySelector('input:not([type=hidden]), select, textarea');
            const target = field ?? error;
            area.scrollTop = Math.max(
                0,
                area.scrollTop + target.getBoundingClientRect().top - area.getBoundingClientRect().top - 16
            );
        });
    },

    closeUpdateOutflowDefect() {
        this.showUpdateOutflowDefect = false;
        this.updateId = null;
        this.productionType = 'regular';
        this.clearSpecification();
        this.lotProduction = '';
        this.rejectDate = '';
        this.defectType = '';
        this.defectQty = '';
        this.status = '';
        this.location = '';
        this.notes = '';
        this.oldPhotos = [];
        this.removedPhotos = [];
        this.previewFotos.forEach(foto => URL.revokeObjectURL(foto.url));
        this.previewFotos = [];
        this.fotoError = '';

        const fotoInput = document.getElementById('update-outflow-defect-fotos');

        if (fotoInput) {
            fotoInput.value = '';
        }
    }
}" x-init="
    let previousBodyOverflow = null;
    const syncBodyScroll = isOpen => {
        if (isOpen) {
            if (previousBodyOverflow === null) previousBodyOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            $nextTick(() => resetModalScroll());
        } else if (previousBodyOverflow !== null) {
            document.body.style.overflow = previousBodyOverflow;
            previousBodyOverflow = null;
        }
    };
    $watch('showUpdateOutflowDefect', syncBodyScroll);
    syncBodyScroll(showUpdateOutflowDefect);
" x-on:open-update-outflow-defect.window="openUpdateOutflowDefect($event.detail)"
    x-on:keydown.escape.window="closeUpdateOutflowDefect()">

    <template x-teleport="body">
        <div x-show="showUpdateOutflowDefect" x-transition.opacity
            class="fixed inset-0 z-[99999] flex items-start justify-center overflow-y-auto bg-gray-900/50 p-2 sm:p-4"
            style="display: none; z-index: 999999;" role="dialog" aria-modal="true"
            aria-labelledby="update-outflow-defect-title" @click.self="closeUpdateOutflowDefect()">

            <div x-show="showUpdateOutflowDefect" x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
                class="outflow-defect-modal-panel relative flex max-h-[calc(100dvh-2rem)] w-full shrink-0 flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl transition-all duration-300 dark:border-gray-800 dark:bg-gray-900"
                :class="productionType === 'trial' ? 'max-w-5xl' : 'max-w-3xl'">

                <div class="outflow-defect-modal-header sticky top-0 z-20 shrink-0 border-b border-gray-100 bg-white px-5 py-4 dark:border-gray-800 dark:bg-gray-900 sm:px-6">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 id="update-outflow-defect-title"
                                class="text-lg font-semibold text-gray-800 dark:text-white/90">
                                Edit External Defect
                            </h2>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                Perbarui data External Defect.
                            </p>
                        </div>

                        <button type="button" @click="closeUpdateOutflowDefect()" aria-label="Tutup modal"
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                                <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" />
                            </svg>
                        </button>
                    </div>
                </div>

                <form method="POST" :action="updateId ? '{{ url('outflow-defect') }}/' + updateId : '#'" data-image-upload data-enter-to-next
                    enctype="multipart/form-data" class="flex min-h-0 flex-1 flex-col overflow-hidden">
                    @csrf
                    @method('PUT')

                    <div id="update-outflow-defect-scroll-area"
                        class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 py-5 sm:px-6 sm:py-6">
                        <div class="outflow-defect-modal-grid grid grid-cols-1 items-stretch gap-x-4 gap-y-4 md:grid-cols-2"
                            :class="productionType === 'trial' ? 'xl:grid-cols-3 outflow-trial' : 'xl:grid-cols-2 outflow-regular'">
                        <div class="col-span-full">
                            <span class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Production Type
                            </span>
                            <div class="inline-flex rounded-lg bg-gray-100 p-1 dark:bg-gray-800"
                                @keydown.enter.prevent>
                                <label class="cursor-pointer rounded-md px-4 py-2 text-sm font-medium transition"
                                    :class="productionType === 'regular' ? 'bg-white text-gray-800 shadow-theme-xs dark:bg-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-400'">
                                    <input type="radio" name="production_type" value="regular"
                                        :checked="productionType === 'regular'"
                                        @change="changeProductionType('regular')" class="sr-only">
                                    Regular
                                </label>
                                <label class="cursor-pointer rounded-md px-4 py-2 text-sm font-medium transition"
                                    :class="productionType === 'trial' ? 'bg-white text-gray-800 shadow-theme-xs dark:bg-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-400'">
                                    <input type="radio" name="production_type" value="trial"
                                        :checked="productionType === 'trial'"
                                        @change="changeProductionType('trial')" class="sr-only">
                                    Trial
                                </label>
                            </div>
                            @error('production_type')
                            <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="quality-form-modal-columns"
                            :class="productionType === 'trial' ? 'contents' : ''">
                            <div class="quality-form-modal-column"
                                :class="productionType === 'trial' ? 'contents' : ''">
                                <div class="outflow-defect-lot">
                                    <label for="update-outflow-lot-production-display"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Lot Production
                                        <span class="text-error-500">*</span>
                                    </label>
                                    <input id="update-outflow-lot-production" name="lot_production" type="date"
                                        x-model="lotProduction" required
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                </div>

                                <div class="outflow-defect-date">
                                    <label for="update-outflow-defect-date-display"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Tanggal Temuan
                                        <span class="text-error-500">*</span>
                                    </label>
                                    <input id="update-outflow-defect-date" name="finding_date" type="date"
                                        x-model="rejectDate" required
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                </div>

                                <div class="outflow-defect-type">
                                    <label for="update-outflow-defect-defect-type"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Defect Type
                                        <span class="text-error-500">*</span>
                                    </label>
                                    <select id="update-outflow-defect-defect-type" name="defect_type"
                                        x-model="defectType" required
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-white px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                        <option value="">Pilih jenis defect</option>
                                        <option value="curl">Curl</option>
                                        <option value="deform">Deform</option>
                                        <option value="dirty">Dirty</option>
                                        <option value="miss process">Miss Process</option>
                                        <option value="no bonding">No Bonding</option>
                                        <option value="orange skin">Orange Skin</option>
                                        <option value="foam bantat">Foam Bantat</option>
                                        <option value="wrinkle/fishbone">Wrinkle/Fishbone</option>
                                        <option value="pin hole">Pin Hole</option>
                                        <option value="galer">Galer</option>
                                        <option value="not center">Not Center</option>
                                        <option value="dimensi">Dimensi</option>
                                    </select>
                                </div>

                                <div class="outflow-defect-quantity">
                                    <label for="update-outflow-defect-defect-qty"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Defect Qty
                                        <span class="text-error-500">*</span>
                                    </label>
                                    <input id="update-outflow-defect-defect-qty" name="defect_qty" type="text"
                                        inputmode="decimal" x-model="defectQty" required
                                        placeholder="Masukkan jumlah defect (contoh: 1,5)"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">
                                </div>

                                <div class="outflow-defect-status">
                                    <label for="update-outflow-defect-status"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Status
                                        <span class="text-error-500">*</span>
                                    </label>
                                    <select id="update-outflow-defect-status" name="status" x-model="status" required
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-white px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                        <option value="">Pilih Status</option>
                                        <option value="claim">Claim</option>
                                        <option value="complain">Complain</option>
                                    </select>
                                    @error('status')
                                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="outflow-defect-notes">
                                    <label for="update-outflow-defect-notes"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Notes
                                    </label>
                                    <textarea id="update-outflow-defect-notes" name="notes" x-model="notes" rows="3"
                                        placeholder="Tambahkan catatan (opsional)"
                                        class="min-h-[120px] w-full resize-none rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500"></textarea>
                                </div>
                            </div>

                            <div class="quality-form-modal-column"
                                :class="productionType === 'trial' ? 'contents' : ''">
                                <div class="contents">
                                    <div x-show="productionType === 'regular'" class="outflow-defect-item-master relative z-10 xl:col-span-2">
                                    <label for="update-outflow-defect-item-master"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Item Master
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <div class="group relative">
                                        <input id="update-outflow-defect-item-master" type="text" x-model="searchItem"
                                            placeholder="Cari customer, model, fabric, atau WIP code..."
                                            autocomplete="off"
                                            class="h-11 w-full rounded-lg border border-gray-300 bg-transparent pl-11 pr-4 text-sm text-gray-800 shadow-theme-xs outline-none transition-all duration-200 placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">
                                        <div
                                            class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-400 group-focus-within:text-brand-500 dark:text-gray-500">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
                                                <path
                                                    d="M21 21L16.65 16.65M19 11C19 15.4183 15.4183 19 11 19C6.58172 19 3 15.4183 3 11C3 6.58172 6.58172 3 11 3C15.4183 3 19 6.58172 19 11Z"
                                                    stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                                                    stroke-linejoin="round" />
                                            </svg>
                                        </div>
                                    </div>

                                    <input type="hidden" name="id_barang"
                                        :value="selectedItem ? selectedItem.id_barang : ''">

                                    <div x-show="productionType === 'regular' && searchItem.length > 0 && !selectedItem" x-transition
                                        class="absolute left-0 right-0 top-full z-[999] mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-800">
                                        <template x-for="item in filteredItemMasters" :key="item.id_barang">
                                            <button type="button" @click="selectItem(item)"
                                                class="flex w-full items-center gap-3 px-4 py-3 text-left transition hover:bg-gray-50 dark:hover:bg-gray-700">
                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate text-sm font-medium text-gray-800 dark:text-white"
                                                        x-text="item.id_barang + ' - ' + item.customer + ' - ' + item.model">
                                                    </p>
                                                    <p class="truncate text-xs text-gray-500 dark:text-gray-400"
                                                        x-text="[item.fabric, item.color, item.foam, item.ft, item.backing, item.wip_code].filter(Boolean).join(' | ')">
                                                    </p>
                                                </div>
                                                <span class="shrink-0 text-xs text-brand-500">Pilih</span>
                                            </button>
                                        </template>

                                        <div x-show="filteredItemMasters.length === 0"
                                            class="px-4 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                            Item master tidak ditemukan.
                                        </div>
                                    </div>

                                    <div x-show="productionType === 'regular' && selectedItem" x-transition
                                        class="mt-2 flex items-center justify-between rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800">
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-medium text-gray-800 dark:text-white"
                                                x-text="selectedItem ? selectedItem.customer + ' - ' + selectedItem.model : ''">
                                            </p>
                                            <p class="truncate text-xs text-gray-500 dark:text-gray-400"
                                                x-text="selectedItem ? [selectedItem.fabric, selectedItem.color, selectedItem.wip_code].filter(Boolean).join(' | ') : ''">
                                            </p>
                                        </div>
                                        <button type="button" @click="clearItem()"
                                            class="ml-3 shrink-0 text-xs font-medium text-error-500 hover:text-error-600">
                                            Ganti
                                        </button>
                                    </div>
                                    </div>
                                    <div x-show="productionType === 'trial'"
                                        x-transition:enter="transition ease-out duration-300"
                                        x-transition:enter-start="translate-y-2 opacity-0"
                                        x-transition:enter-end="translate-y-0 opacity-100"
                                        x-transition:leave="transition ease-in duration-150"
                                        x-transition:leave-start="translate-y-0 opacity-100"
                                        x-transition:leave-end="translate-y-2 opacity-0"
                                        class="contents outflow-defect-specifications">
                                        <p class="col-span-full text-xs text-gray-500 dark:text-gray-400">Semua kolom spesifikasi opsional.</p>
                                        <div class="contents">
                                            <div>
                                                <label for="update-outflow-item-customer" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Customer</label>
                                                <input id="update-outflow-item-customer" name="item_customer" type="text" maxlength="255" x-model="itemCustomer" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                                @error('item_customer')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                            </div>
                                            <div>
                                                <label for="update-outflow-item-model" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Model</label>
                                                <input id="update-outflow-item-model" name="item_model" type="text" maxlength="255" x-model="itemModel" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                                @error('item_model')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                            </div>
                                            <div>
                                                <label for="update-outflow-item-fabric-code" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Fabric Code</label>
                                                <input id="update-outflow-item-fabric-code" name="item_fabric_code" type="text" maxlength="255" x-model="itemFabricCode" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                                @error('item_fabric_code')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                            </div>
                                            <div>
                                                <label for="update-outflow-item-fabric" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Fabric</label>
                                                <input id="update-outflow-item-fabric" name="item_fabric" type="text" maxlength="255" x-model="itemFabric" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                                @error('item_fabric')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                            </div>
                                            <div>
                                                <label for="update-outflow-item-color" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Color</label>
                                                <input id="update-outflow-item-color" name="item_color" type="text" maxlength="255" x-model="itemColor" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                                @error('item_color')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                            </div>
                                            <div>
                                                <label for="update-outflow-item-ft" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">FT</label>
                                                <input id="update-outflow-item-ft" name="item_ft" type="text" maxlength="255" x-model="itemFt" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                                @error('item_ft')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                            </div>
                                            <div>
                                                <label for="update-outflow-item-foam" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Foam</label>
                                                <input id="update-outflow-item-foam" name="item_foam" type="text" maxlength="255" x-model="itemFoam" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                                @error('item_foam')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                            </div>
                                            <div>
                                                <label for="update-outflow-item-backing" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Backing</label>
                                                <input id="update-outflow-item-backing" name="item_backing" type="text" maxlength="255" x-model="itemBacking" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                                @error('item_backing')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                            </div>
                                            <div>
                                                <label for="update-outflow-item-wip-code" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">WIP Code</label>
                                                <input id="update-outflow-item-wip-code" name="item_wip_code" type="text" maxlength="255" x-model="itemWipCode" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                                @error('item_wip_code')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                        </div>
                                    </div>
                                    </div>
                                </div>

                                <div class="outflow-defect-location">
                                    <label for="update-outflow-defect-location"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Location
                                        <span class="text-error-500">*</span>
                                    </label>
                                    <input id="update-outflow-defect-location" name="location" type="text"
                                        x-model="location" required maxlength="255" placeholder="Masukkan lokasi temuan"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">
                                </div>

                                {{-- FOTO --}}
                                <div class="outflow-defect-photo">
                                    <div class="mb-1.5 flex items-center justify-between">
                                        <label for="update-outflow-defect-fotos"
                                            class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                            Foto
                                        </label>

                                        <span x-show="previewFotos.length" x-cloak
                                            class="text-xs tabular-nums text-gray-500 dark:text-gray-400"
                                            x-text="previewFotos.length + ' / 10 foto baru'"></span>
                                    </div>

                                    {{-- Dropzone --}}
                                    <div
                                        class="group relative flex min-h-[120px] flex-col items-center justify-center rounded-xl border border-dashed border-gray-300 bg-gray-50/60 px-4 py-3 text-center transition hover:border-brand-500 hover:bg-brand-50/40 focus-within:border-brand-500 focus-within:ring-3 focus-within:ring-brand-500/10 dark:border-gray-700 dark:bg-white/[0.02] dark:hover:border-brand-500 dark:hover:bg-white/[0.04]">

                                        <input id="update-outflow-defect-fotos" name="defect_photos[]" type="file"
                                            accept="image/jpeg,image/png,image/webp" multiple
                                            @change="handleFotoChange($event)"
                                            :class="previewFotos.length >= 10 ? 'pointer-events-none' : 'cursor-pointer'"
                                            class="absolute inset-0 h-full w-full opacity-0">

                                        <div
                                            class="mb-1.5 flex h-8 w-8 items-center justify-center rounded-full bg-white text-gray-400 shadow-theme-xs ring-1 ring-gray-200 transition group-hover:text-brand-500 dark:bg-gray-800 dark:ring-gray-700">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none">
                                                <path
                                                    d="M12 16V5M12 5L8 9M12 5L16 9M4 15V17C4 18.1046 4.89543 19 6 19H18C19.1046 19 20 18.1046 20 17V15"
                                                    stroke="currentColor" stroke-width="1.6" stroke-linecap="round"
                                                    stroke-linejoin="round" />
                                            </svg>
                                        </div>

                                        <p class="text-sm text-gray-700 dark:text-gray-300">
                                            <span class="font-medium text-brand-500">Pilih foto</span>
                                            atau seret ke sini
                                        </p>

                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            Foto baru akan ditambahkan · JPG, PNG, WEBP · 10 MB per foto · Gambar akan dikecilkan otomatis
                                        </p>
                                    </div>

                                    @error('defect_photos')
                                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                                    @enderror
                                    @error('defect_photos.*')
                                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                                    @enderror
                                    <p x-show="fotoError" x-text="fotoError" class="mt-1.5 text-xs text-error-500"></p>

                                    {{-- Input tersembunyi untuk foto lama yang akan dihapus --}}
                                    <template x-for="id in removedPhotos" :key="id">
                                        <input type="hidden" name="remove_photos[]" :value="id">
                                    </template>

                                    {{-- Foto Saat Ini --}}
                                    <div x-show="oldPhotos.length" x-transition x-cloak class="mt-3">
                                        <div class="mb-2 flex items-center justify-between">
                                            <p class="text-xs font-medium text-gray-600 dark:text-gray-400">
                                                Foto Saat Ini
                                            </p>

                                            <span x-show="removedPhotos.length" x-cloak class="text-xs text-error-500"
                                                x-text="removedPhotos.length + ' foto akan dihapus'"></span>
                                        </div>

                                        <div
                                            style="display: grid; grid-template-columns: repeat(auto-fill, minmax(84px, 1fr)); gap: 8px;">
                                            <template x-for="(photo, index) in oldPhotos" :key="photo.id ?? photo.url">
                                                <div
                                                    style="position: relative; aspect-ratio: 1 / 1; overflow: hidden; border-radius: 10px; border: 1px solid rgba(128, 128, 128, 0.25); background: rgba(128, 128, 128, 0.08);">

                                                    <img :src="photo.url" :alt="'Foto saat ini ' + (index + 1)"
                                                        :style="isOldPhotoRemoved(photo) ? 'opacity: 0.35; filter: grayscale(1);' : ''"
                                                        style="display: block; width: 100%; height: 100%; object-fit: cover; transition: opacity 0.2s;">

                                                    {{-- Label saat ditandai hapus --}}
                                                    <div x-show="isOldPhotoRemoved(photo)" x-cloak
                                                        style="position: absolute; left: 0; right: 0; bottom: 0; padding: 3px 0; text-align: center; font-size: 10px; font-weight: 500; color: #fff; background: rgba(220, 38, 38, 0.85);">
                                                        Dihapus
                                                    </div>

                                                    {{-- Tombol hapus / batal --}}
                                                    <button type="button" x-show="photo.id"
                                                        @click="toggleOldPhoto(photo)"
                                                        :aria-label="isOldPhotoRemoved(photo) ? 'Batalkan hapus foto ' + (index + 1) : 'Hapus foto ' + (index + 1)"
                                                        :title="isOldPhotoRemoved(photo) ? 'Batalkan' : 'Hapus foto'"
                                                        style="position: absolute; top: 4px; right: 4px; display: flex; align-items: center; justify-content: center; width: 22px; height: 22px; padding: 0; border: 0; border-radius: 9999px; background: rgba(17, 24, 39, 0.65); color: #fff; cursor: pointer;">
                                                        {{-- Ikon X --}}
                                                        <svg x-show="!isOldPhotoRemoved(photo)" width="12" height="12"
                                                            viewBox="0 0 24 24" fill="none"
                                                            style="position: absolute; top: 50%; left: 50%; display: block; transform: translate(-50%, -50%);">
                                                            <path d="M6 6L18 18M18 6L6 18" stroke="currentColor"
                                                                stroke-width="2.4" stroke-linecap="round" />
                                                        </svg>
                                                        {{-- Ikon undo --}}
                                                        <svg x-show="isOldPhotoRemoved(photo)" x-cloak width="12"
                                                            height="12" viewBox="0 0 24 24" fill="none"
                                                            style="position: absolute; top: 50%; left: 50%; display: block; transform: translate(-50%, -50%);">
                                                            <path
                                                                d="M9 14L4 9L9 4M4 9H15C17.7614 9 20 11.2386 20 14C20 16.7614 17.7614 19 15 19H11"
                                                                stroke="currentColor" stroke-width="2.2"
                                                                stroke-linecap="round" stroke-linejoin="round" />
                                                        </svg>
                                                    </button>
                                                </div>
                                            </template>
                                        </div>
                                    </div>

                                    {{-- Preview Foto Baru --}}
                                    <div x-show="previewFotos.length" x-transition x-cloak class="mt-3">
                                        <div class="mb-2 flex items-center justify-between">
                                            <p class="text-xs font-medium text-gray-600 dark:text-gray-400">
                                                Preview Foto Baru
                                            </p>

                                            <button type="button" @click="clearFotos()"
                                                class="text-xs font-medium text-gray-500 transition hover:text-error-500 dark:text-gray-400">
                                                Hapus semua
                                            </button>
                                        </div>

                                        <div
                                            style="display: grid; grid-template-columns: repeat(auto-fill, minmax(84px, 1fr)); gap: 8px;">
                                            <template x-for="(foto, index) in previewFotos" :key="foto.url">
                                                <div
                                                    style="position: relative; aspect-ratio: 1 / 1; overflow: hidden; border-radius: 10px; border: 1px solid rgba(128, 128, 128, 0.25); background: rgba(128, 128, 128, 0.08);">

                                                    <img :src="foto.url" :alt="'Preview foto baru ' + (index + 1)"
                                                        style="display: block; width: 100%; height: 100%; object-fit: cover;">

                                                    <button type="button" @click="removeFoto(index)"
                                                        :aria-label="'Hapus foto baru ' + (index + 1)"
                                                        title="Hapus foto"
                                                        style="position: absolute; top: 4px; right: 4px; display: flex; align-items: center; justify-content: center; width: 22px; height: 22px; padding: 0; border: 0; border-radius: 9999px; background: rgba(17, 24, 39, 0.65); color: #fff; cursor: pointer;">
                                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none"
                                                            style="position: absolute; top: 50%; left: 50%; display: block; transform: translate(-50%, -50%);">
                                                            <path d="M6 6L18 18M18 6L6 18" stroke="currentColor"
                                                                stroke-width="2.4" stroke-linecap="round" />
                                                        </svg>
                                                    </button>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    </div>

                    <div
                        class="outflow-defect-modal-footer sticky bottom-0 z-20 flex shrink-0 items-center justify-end gap-3 border-t border-gray-100 bg-white px-5 py-4 dark:border-gray-800 dark:bg-gray-900 sm:px-6">
                        <button type="button" @click="closeUpdateOutflowDefect()"
                            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                            Batal
                        </button>
                        <button type="submit" :disabled="productionType === 'regular' && !selectedItem"
                            class="inline-flex items-center justify-center rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-medium text-white shadow-theme-xs transition hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50">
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