{{-- Modal untuk menambahkan Internal Reject baru --}}

<div x-data="{
    showCreateInternalReject: @js($errors->any() && request()->routeIs('internal-reject')),

    searchEmployee: '',
    selectedEmployee: null,

    rejectDate: @js(old('finding_date', date('Y-m-d'))),
    lotProduction: @js(old('lot_production', date('Y-m-d'))),
    idBarang: @js(old('id_barang', '')),
    productionType: @js(old('production_type', 'regular')),
    itemCustomer: @js(old('item_customer', '')),
    itemModel: @js(old('item_model', '')),
    itemFabricCode: @js(old('item_fabric_code', '')),
    itemFabric: @js(old('item_fabric', '')),
    itemColor: @js(old('item_color', '')),
    itemFt: @js(old('item_ft', '')),
    itemFoam: @js(old('item_foam', '')),
    itemBacking: @js(old('item_backing', '')),
    itemWipCode: @js(old('item_wip_code', '')),
    defectType: @js(old('defect_type', '')),
    defectQty: @js(old('defect_qty', '')),

    employees: window.internalRejectLookups.employees,

    previewFotos: [],
    fotoError: '',

    get filteredEmployees() {
        if (!this.searchEmployee.trim()) {
            return this.employees;
        }

        const search = this.searchEmployee.toLowerCase().trim();

        return this.employees.filter(employee =>
            String(employee.employee_name)
                .toLowerCase()
                .includes(search) ||
            String(employee.nik)
                .toLowerCase()
                .includes(search)
        );
    },

    selectEmployee(employee) {
        this.selectedEmployee = employee;
        this.searchEmployee = employee.employee_name;
    },

    clearEmployee() {
        this.selectedEmployee = null;
        this.searchEmployee = '';
    },

    handleFotoChange(event) {
        const selectedFiles = Array.from(event.target.files || []);
        if (!selectedFiles.length) return;

        if (selectedFiles.some(file => file.size > 10 * 1024 * 1024)) {
            this.fotoError = @js('Ukuran maksimal setiap foto adalah 10 MB.');
            const retainedFiles = new DataTransfer();
            this.previewFotos.forEach(foto => retainedFiles.items.add(foto.file));
            event.target.files = retainedFiles.files;
            return;
        }

        if (this.previewFotos.length + selectedFiles.length > 10) {
            this.fotoError = @js('Maksimal 10 foto dapat dipilih.');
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

        const input = document.getElementById('create-internal-reject-fotos');
        if (!input) return;

        const files = new DataTransfer();
        this.previewFotos.forEach(item => files.items.add(item.file));
        input.files = files.files;
    },

    clearFotos() {
        this.previewFotos.forEach(foto => URL.revokeObjectURL(foto.url));
        this.previewFotos = [];
        this.fotoError = '';

        const input = document.getElementById('create-internal-reject-fotos');
        if (input) input.value = '';
    },

    searchItem: '',
    selectedItem: null,

    itemMasters: window.internalRejectLookups.itemMasters,

    get filteredItemMasters() {
        const search = this.searchItem.toLowerCase().trim();

        const list = !search
            ? this.itemMasters
            : this.itemMasters.filter(item => item.search.includes(search));

        // batasi 50 hasil supaya dropdown tetap ringan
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

    resetForm() {
        this.searchEmployee = '';
        this.selectedEmployee = null;
        this.rejectDate = @js(date('Y-m-d'));
        this.lotProduction = @js(date('Y-m-d'));
        this.idBarang = '';  
        this.productionType = 'regular';
        this.clearSpecification();
        this.defectType = '';
        this.defectQty = '';
        this.previewFotos.forEach(foto => URL.revokeObjectURL(foto.url));
        this.previewFotos = [];
        this.fotoError = '';

        const fotoInput = document.getElementById('create-internal-reject-fotos');

        if (fotoInput) {
            fotoInput.value = '';
        }
    },

    resetModalScroll() {
        this.$nextTick(() => {
            const area = document.getElementById('create-internal-reject-scroll-area');
            if (!area) return;

            area.scrollTop = 0;
            const error = [...area.querySelectorAll('p.text-error-500')]
                .filter(item => item.getClientRects().length)
                .sort((left, right) => left.getBoundingClientRect().top - right.getBoundingClientRect().top)[0];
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

    openCreateInternalReject() {
        this.resetForm();
        this.showCreateInternalReject = true;
        this.resetModalScroll();
    }
}" x-init="
    const oldItem = @js(old('id_barang'));
    if (oldItem && productionType === 'regular') {
        selectedItem = itemMasters.find(item => String(item.id_barang) === String(oldItem)) || null;
        if (selectedItem) searchItem = selectedItem.label;
    }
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
    $watch('showCreateInternalReject', syncBodyScroll);
    syncBodyScroll(showCreateInternalReject);
" x-on:open-create-internal-reject.window="openCreateInternalReject()"
    x-on:keydown.escape.window="showCreateInternalReject = false">

    <template x-teleport="body">
        <div x-show="showCreateInternalReject" x-transition.opacity
            class="fixed inset-0 z-[99999] flex items-start justify-center overflow-y-auto bg-gray-900/50 p-2 sm:p-4"
            style="display: none; z-index: 999999;" role="dialog" aria-modal="true"
            aria-labelledby="create-internal-reject-title"
            @click.self="if (!$event.target.closest('.flatpickr-calendar')) showCreateInternalReject = false">

            {{-- ===================================================== --}}
            {{-- MODAL CONTAINER --}}
            {{-- ===================================================== --}}

            <div x-show="showCreateInternalReject" x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
                class="quality-form-modal-panel relative flex max-h-[calc(100dvh-2rem)] w-full shrink-0 flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl transition-all duration-300 dark:border-gray-800 dark:bg-gray-900"
                :class="productionType === 'trial' ? 'max-w-5xl' : 'max-w-3xl'">

                {{-- ===================================================== --}}
                {{-- HEADER --}}
                {{-- ===================================================== --}}

                <div class="sticky top-0 z-20 shrink-0 border-b border-gray-100 bg-white px-5 py-4 dark:border-gray-800 dark:bg-gray-900 sm:px-6">
                    <div class="flex items-start justify-between gap-4">

                        <div>
                            <h2 id="create-internal-reject-title"
                                class="text-lg font-semibold text-gray-800 dark:text-white/90">
                                Tambah Internal Reject
                            </h2>

                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                Tambahkan data internal reject.
                            </p>
                        </div>

                        {{-- Close Button --}}
                        <button type="button" @click="showCreateInternalReject = false" aria-label="Tutup modal"
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">

                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                                <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" />
                            </svg>
                        </button>

                    </div>
                </div>

                {{-- =====================================================-}}
                {{-- FORM --}}
                {{-- ===================================================== --}}

                <form method="POST" action="{{ route('internal-reject.store') }}" enctype="multipart/form-data" data-image-upload data-enter-to-next
                    class="flex min-h-0 flex-1 flex-col overflow-hidden">

                    @csrf

                    {{-- ================================================= --}}
                    {{-- FORM CONTENT --}}
                    {{-- ================================================= --}}

                    <div id="create-internal-reject-scroll-area"
                        class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 py-5 sm:px-6 sm:py-6">
                        <div class="quality-form-modal-grid grid grid-cols-1 items-stretch gap-x-4 gap-y-4 md:grid-cols-2"
                            :class="productionType === 'trial' ? 'xl:grid-cols-3' : 'xl:grid-cols-2'">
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
                                            tabindex="1"
                                            @change="changeProductionType('regular')" class="sr-only">
                                        Regular
                                    </label>
                                    <label class="cursor-pointer rounded-md px-4 py-2 text-sm font-medium transition"
                                        :class="productionType === 'trial' ? 'bg-white text-gray-800 shadow-theme-xs dark:bg-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-400'">
                                        <input type="radio" name="production_type" value="trial"
                                            :checked="productionType === 'trial'"
                                            tabindex="1"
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
                            {{-- KOLOM KIRI --}}
                                <div class="quality-form-modal-column"
                                    :class="productionType === 'trial' ? 'contents' : ''">
                                {{-- Lot Produksi --}}
                                <div :style="productionType === 'trial' ? 'order: 1' : 'order: 1'">
                                    <label for="create-internal-reject-lot-production-display"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        lot Produksi
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="create-internal-reject-lot-production" name="lot_production" type="date"
                                        x-model="lotProduction" required
                                        :tabindex="productionType === 'trial' ? 2 : 2"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">

                                    @error('lot_production')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- TANGGAL TEMUAN --}}
                                <div :style="productionType === 'trial' ? 'order: 2' : 'order: 3'">
                                    <label for="create-internal-reject-date-display"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Tanggal Temuan
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="create-internal-reject-date" name="finding_date" type="date"
                                        x-model="rejectDate" required
                                        :tabindex="productionType === 'trial' ? 3 : 4"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">

                                    @error('finding_date')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- DEFECT TYPE --}}
                                <div :style="productionType === 'trial' ? 'order: 14' : 'order: 5'">
                                    <label for="create-internal-reject-defect-type"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Defect Type
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <select id="create-internal-reject-defect-type" name="defect_type"
                                        x-model="defectType" required
                                        :tabindex="productionType === 'trial' ? 14 : 6"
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

                                    @error('defect_type')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- FOTO --}}
                                <div :class="productionType === 'trial' ? 'xl:col-span-2' : ''"
                                    :style="productionType === 'trial' ? 'order: 17' : 'order: 7'">
                                    <div class="mb-1.5 flex items-center justify-between">
                                        <label for="create-internal-reject-fotos"
                                            class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                            Foto
                                        </label>

                                        <span x-show="previewFotos.length" x-cloak
                                            class="text-xs tabular-nums text-gray-500 dark:text-gray-400"
                                            x-text="previewFotos.length + ' / 10'"></span>
                                    </div>

                                    {{-- Dropzone --}}
                                    <div
                                        class="group relative flex flex-col items-center justify-center rounded-xl border border-dashed border-gray-300 bg-gray-50/60 px-4 py-6 text-center transition hover:border-brand-500 hover:bg-brand-50/40 focus-within:border-brand-500 focus-within:ring-3 focus-within:ring-brand-500/10 dark:border-gray-700 dark:bg-white/[0.02] dark:hover:border-brand-500 dark:hover:bg-white/[0.04]"
                                        :class="productionType === 'trial' ? 'min-h-[120px] py-3' : ''">

                                        <input id="create-internal-reject-fotos" name="defect_photos[]" type="file"
                                            accept="image/jpeg,image/png,image/webp" multiple
                                            :tabindex="productionType === 'trial' ? 17 : 8"
                                            @change="handleFotoChange($event)"
                                            :class="previewFotos.length >= 10 ? 'pointer-events-none' : 'cursor-pointer'"
                                            class="absolute inset-0 h-full w-full opacity-0">

                                        <div
                                            class="flex items-center justify-center rounded-full bg-white text-gray-400 shadow-theme-xs ring-1 ring-gray-200 transition group-hover:text-brand-500 dark:bg-gray-800 dark:ring-gray-700"
                                            :class="productionType === 'trial' ? 'mb-1.5 h-8 w-8' : 'mb-2 h-10 w-10'">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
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
                                            JPG, PNG, WEBP · maks. 10 foto · 10 MB per foto · Gambar akan dikecilkan otomatis
                                        </p>
                                    </div>

                                    @error('defect_photos')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                    @error('defect_photos.*')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                    <p x-show="fotoError" x-text="fotoError" class="mt-1.5 text-xs text-error-500"></p>

                                    {{-- Preview Foto --}}
                                    <div x-show="previewFotos.length" x-transition x-cloak class="mt-3">
                                        <div class="mb-2 flex items-center justify-between">
                                            <p class="text-xs font-medium text-gray-600 dark:text-gray-400">
                                                Preview Foto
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
                                                    class="animate-pulse bg-gray-200 dark:bg-gray-700"
                                                    style="position: relative; aspect-ratio: 1 / 1; overflow: hidden; border-radius: 10px; border: 1px solid rgba(128, 128, 128, 0.25);">

                                                    <img :src="foto.url" :alt="'Preview foto ' + (index + 1)"
                                                        width="160" height="160" loading="lazy" decoding="async"
                                                        onload="this.parentElement.classList.remove('animate-pulse')"
                                                        onerror="this.hidden=true; this.parentElement.classList.remove('animate-pulse'); this.nextElementSibling.hidden=false"
                                                        style="display: block; width: 100%; height: 100%; object-fit: cover;">
                                                    <span hidden class="absolute inset-0 flex items-center justify-center px-1 text-center text-xs text-gray-600 dark:text-gray-300">Gambar tidak tersedia</span>

                                                    <button type="button" @click="removeFoto(index)"
                                                        :aria-label="'Hapus foto ' + (index + 1)" title="Hapus foto"
                                                        style="position: absolute; top: 4px; right: 4px; display: flex; align-items: center; justify-content: center; width: 22px; height: 22px; border: 0; border-radius: 9999px; background: rgba(17, 24, 39, 0.65); color: #fff; cursor: pointer;">
                                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none">
                                                            <path d="M6 6L18 18M18 6L6 18" stroke="currentColor"
                                                                stroke-width="2.4" stroke-linecap="round" />
                                                        </svg>
                                                    </button>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </div>

                                <div :style="productionType === 'trial' ? 'order: 16' : 'order: 9'">
                                    <label for="create-location"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Lokasi
                                        <span class="text-error-500"></span>
                                    </label>

                                    <input id="create-location" name="location" type="text" maxlength="255"
                                        value="{{ old('location') }}" placeholder="Contoh: Area Produksi"
                                        :tabindex="productionType === 'trial' ? 16 : 10"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">

                                    @error('location')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                </div>

                            {{-- KOLOM KANAN --}}
                                <div class="quality-form-modal-column"
                                    :class="productionType === 'trial' ? 'contents' : ''">

                                {{-- KARYAWAN --}}
                                <div class="relative z-20" :style="productionType === 'trial' ? 'order: 3' : 'order: 2'">
                                    <label for="create-internal-reject-employee"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Karyawan
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <div class="group relative">
                                        <input id="create-internal-reject-employee" type="text" x-model="searchEmployee"
                                            placeholder="Cari nama atau NIP..." autocomplete="off"
                                            :tabindex="productionType === 'trial' ? 4 : 3"
                                            class="h-11 w-full rounded-lg border border-gray-300 bg-transparent pl-11 pr-4 text-sm text-gray-800 shadow-theme-xs outline-none transition-all duration-200 placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                        <div
                                            class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-400 group-focus-within:text-brand-500 dark:text-gray-500 dark:group-focus-within:text-brand-400">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
                                                <path d="M21 21L16.65 16.65
                        M19 11C19 15.4183 15.4183 19
                        11 19C6.58172 19 3 15.4183 3 11
                        C3 6.58172 6.58172 3 11 3
                        C15.4183 3 19 6.58172 19 11Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                                                    stroke-linejoin="round" />
                                            </svg>
                                        </div>
                                    </div>

                                    <input type="hidden" name="employee_id"
                                        :value="selectedEmployee ? selectedEmployee.id : ''">

                                    {{-- Employee Dropdown --}}
                                    <div x-show="searchEmployee.length > 0 && !selectedEmployee" x-transition
                                        class="absolute left-0 right-0 top-full z-[999] mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-800">
                                        <template x-for="employee in filteredEmployees" :key="employee.id">
                                            <button type="button" @click="selectEmployee(employee)"
                                                class="flex w-full items-center gap-3 px-4 py-3 text-left transition hover:bg-gray-50 dark:hover:bg-gray-800">
                                                <div
                                                    class="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-gray-100 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                                    <span
                                                        x-text="(employee.employee_name || '?').trim().split(/\s+/).slice(0, 2).map(part => part.charAt(0)).join('').toUpperCase()"></span>
                                                    <template x-if="employee.employee_photo">
                                                        <img :src="'{{ asset('storage') }}/' + employee.employee_photo"
                                                            alt="" width="40" height="40" loading="lazy" decoding="async"
                                                            class="absolute inset-0 h-full w-full animate-pulse object-cover"
                                                            x-on:load="$el.classList.remove('animate-pulse')"
                                                            x-on:error="$el.remove()">
                                                    </template>
                                                </div>

                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate text-sm font-medium text-gray-800 dark:text-white"
                                                        x-text="employee.employee_name">
                                                    </p>

                                                    <p class="text-xs text-gray-500 dark:text-gray-400"
                                                        x-text="employee.nik">
                                                    </p>
                                                </div>

                                                <span class="shrink-0 text-xs text-brand-500">
                                                    Pilih
                                                </span>
                                            </button>
                                        </template>

                                        <div x-show="filteredEmployees.length === 0"
                                            class="px-4 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                            Karyawan tidak ditemukan.
                                        </div>
                                    </div>

                                    {{-- Employee Selected --}}
                                    <div x-show="selectedEmployee" x-transition
                                        class="mt-2 flex items-center justify-between rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800">
                                        <div class="flex min-w-0 items-center gap-3">
                                            <div
                                                class="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-gray-100 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                                <span
                                                    x-text="selectedEmployee ? selectedEmployee.employee_name.trim().split(/\s+/).slice(0, 2).map(part => part.charAt(0)).join('').toUpperCase() : '?' "></span>
                                                <template x-if="selectedEmployee && selectedEmployee.employee_photo">
                                                    <img :src="'{{ asset('storage') }}/' + selectedEmployee.employee_photo"
                                                        alt="" width="40" height="40" loading="lazy" decoding="async"
                                                        class="absolute inset-0 h-full w-full animate-pulse object-cover"
                                                        x-on:load="$el.classList.remove('animate-pulse')"
                                                        x-on:error="$el.remove()">
                                                </template>
                                            </div>

                                            <div class="min-w-0">
                                                <p class="truncate text-sm font-medium text-gray-800 dark:text-white"
                                                    x-text="selectedEmployee ? selectedEmployee.employee_name : ''">
                                                </p>

                                                <p class="truncate text-xs text-gray-500 dark:text-gray-400"
                                                    x-text="selectedEmployee ? selectedEmployee.nik : ''">
                                                </p>
                                            </div>
                                        </div>

                                        <button type="button" @click="clearEmployee()"
                                            aria-label="Ganti karyawan"
                                            class="ml-3 shrink-0 text-xs font-medium text-error-500 hover:text-error-600">
                                            Ganti
                                        </button>
                                    </div>

                                    @error('employee_id')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                {{-- ITEM MASTER --}}
                                <div x-show="productionType === 'regular'"
                                    x-transition:enter="transition ease-out duration-200"
                                    x-transition:enter-start="translate-y-2 opacity-0"
                                    x-transition:enter-end="translate-y-0 opacity-100"
                                    x-transition:leave="transition ease-in duration-150"
                                    x-transition:leave-start="translate-y-0 opacity-100"
                                    x-transition:leave-end="translate-y-2 opacity-0"
                                    class="relative z-10"
                                    :style="productionType === 'trial' ? 'order: 0' : 'order: 4'">
                                    <label for="create-internal-reject-item-master"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Item Master
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <div class="group relative">
                                        <input id="create-internal-reject-item-master" type="text" x-model="searchItem"
                                            placeholder="Cari customer, model, fabric, atau WIP code..."
                                            autocomplete="off"
                                            :tabindex="productionType === 'regular' ? 5 : null"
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

                                    {{-- Item Dropdown --}}
                                    <div x-show="searchItem.length > 0 && !selectedItem" x-transition
                                        class="absolute left-0 right-0 top-full z-[999] mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-800">
                                        <template x-for="item in filteredItemMasters" :key="item.id_barang">
                                            <button type="button" @click="selectItem(item)"
                                                class="flex w-full items-center gap-3 px-4 py-3 text-left transition hover:bg-gray-50 dark:hover:bg-gray-700">
                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate text-sm font-medium text-gray-800 dark:text-white"
                                                        x-text="item.id_barang + ' - ' +item.customer + ' - ' + item.model">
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

                                    {{-- Item Selected --}}
                                    <div x-show="selectedItem" x-transition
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

                                    @error('id_barang')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>
                                <p x-show="productionType === 'trial'" class="col-span-full text-xs text-gray-500 dark:text-gray-400"
                                    :style="productionType === 'trial' ? 'order: 4' : ''">Semua kolom spesifikasi opsional.</p>
                                        <div x-show="productionType === 'trial'" :style="productionType === 'trial' ? 'order: 5' : ''">
                                            <label for="create-internal-item-customer" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Customer</label>
                                            <input id="create-internal-item-customer" name="item_customer" type="text" maxlength="255" x-model="itemCustomer" :tabindex="productionType === 'trial' ? 5 : null" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                            @error('item_customer')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                        </div>
                                        <div x-show="productionType === 'trial'" :style="productionType === 'trial' ? 'order: 6' : ''">
                                            <label for="create-internal-item-model" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Model</label>
                                            <input id="create-internal-item-model" name="item_model" type="text" maxlength="255" x-model="itemModel" :tabindex="productionType === 'trial' ? 6 : null" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                            @error('item_model')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                        </div>
                                        <div x-show="productionType === 'trial'" :style="productionType === 'trial' ? 'order: 7' : ''">
                                            <label for="create-internal-item-fabric-code" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Fabric Code</label>
                                            <input id="create-internal-item-fabric-code" name="item_fabric_code" type="text" maxlength="255" x-model="itemFabricCode" :tabindex="productionType === 'trial' ? 7 : null" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                            @error('item_fabric_code')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                        </div>
                                        <div x-show="productionType === 'trial'" :style="productionType === 'trial' ? 'order: 8' : ''">
                                            <label for="create-internal-item-fabric" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Fabric</label>
                                            <input id="create-internal-item-fabric" name="item_fabric" type="text" maxlength="255" x-model="itemFabric" :tabindex="productionType === 'trial' ? 8 : null" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                            @error('item_fabric')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                        </div>
                                        <div x-show="productionType === 'trial'" :style="productionType === 'trial' ? 'order: 9' : ''">
                                            <label for="create-internal-item-color" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Color</label>
                                            <input id="create-internal-item-color" name="item_color" type="text" maxlength="255" x-model="itemColor" :tabindex="productionType === 'trial' ? 9 : null" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                            @error('item_color')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                        </div>
                                        <div x-show="productionType === 'trial'" :style="productionType === 'trial' ? 'order: 10' : ''">
                                            <label for="create-internal-item-ft" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">FT</label>
                                            <input id="create-internal-item-ft" name="item_ft" type="text" maxlength="255" x-model="itemFt" :tabindex="productionType === 'trial' ? 10 : null" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                            @error('item_ft')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                        </div>
                                        <div x-show="productionType === 'trial'" :style="productionType === 'trial' ? 'order: 11' : ''">
                                            <label for="create-internal-item-foam" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Foam</label>
                                            <input id="create-internal-item-foam" name="item_foam" type="text" maxlength="255" x-model="itemFoam" :tabindex="productionType === 'trial' ? 11 : null" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                            @error('item_foam')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                        </div>
                                        <div x-show="productionType === 'trial'" :style="productionType === 'trial' ? 'order: 12' : ''">
                                            <label for="create-internal-item-backing" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Backing</label>
                                            <input id="create-internal-item-backing" name="item_backing" type="text" maxlength="255" x-model="itemBacking" :tabindex="productionType === 'trial' ? 12 : null" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                            @error('item_backing')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror
                                        </div>
                                        <div x-show="productionType === 'trial'" :style="productionType === 'trial' ? 'order: 13' : ''">
                                            <label for="create-internal-item-wip-code" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">WIP Code</label>
                                            <input id="create-internal-item-wip-code" name="item_wip_code" type="text" maxlength="255" x-model="itemWipCode" :tabindex="productionType === 'trial' ? 13 : null" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                            @error('item_wip_code')<p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>@enderror

                                </div>

                                {{-- DEFECT QUANTITY --}}
                                <div :style="productionType === 'trial' ? 'order: 15' : 'order: 6'">
                                    <label for="create-internal-reject-defect-qty"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Defect Qty
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="create-internal-reject-defect-qty" name="defect_qty" type="text"
                                        inputmode="decimal" x-model="defectQty" required
                                        :tabindex="productionType === 'trial' ? 15 : 7"
                                        placeholder="Masukkan jumlah defect (contoh: 1,5)"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                    @error('defect_qty')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                                </div>

                                <div :style="productionType === 'trial' ? 'order: 18' : 'order: 8'"
                                    class="flex h-full flex-col">

                                    <label for="create-notes"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Notes
                                    </label>

                                    <textarea id="create-notes" name="notes" rows="3" placeholder="Masukkan notes"
                                        :tabindex="productionType === 'trial' ? 18 : 9"
                                        class="w-full resize-none rounded-lg border border-gray-300 bg-transparent px-4 py-3 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500"
                                        :class="productionType === 'trial' ? 'min-h-[120px] flex-1' : ''">{{ old('notes') }}</textarea>

                                    @error('notes')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror
                            </div>

                            </div>
                        </div>

                    </div>
                    </div>

                    {{-- ===================================================== --}}
                    {{-- FOOTER --}}
                    {{-- ===================================================== --}}

                    <div class="sticky bottom-0 z-20 flex shrink-0 items-center justify-end gap-3 border-t border-gray-100 bg-white px-5 py-4 dark:border-gray-800 dark:bg-gray-900 sm:px-6">

                        <button type="button" @click="showCreateInternalReject = false"
                            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">

                            Batal

                        </button>

                        <button type="submit" :disabled="!selectedEmployee || (productionType === 'regular' && !selectedItem)"
                            class="inline-flex items-center justify-center rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-medium text-white shadow-theme-xs transition hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50">

                            <svg class="mr-1.5" width="18" height="18" viewBox="0 0 24 24" fill="none">

                                <path d="M5 12.5L9.5 17L19 7.5" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" stroke-linejoin="round" />

                            </svg>

                            Simpan Internal Reject
                        </button>

                    </div>

                </form>

            </div>
        </div>
    </template>
</div>



{{-- ================================================= --}}
{{-- KRONOLOGI - FULL WIDTH --}}
{{-- ================================================= --}}