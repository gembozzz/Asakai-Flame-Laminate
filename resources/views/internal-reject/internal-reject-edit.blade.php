{{-- Modal Edit Internal Reject --}}

<div x-data="{
        showUpdateInternalReject: false,

        updateId: null,

        searchEmployee: '',
        selectedEmployee: null,

        searchItem: '',
        selectedItem: null,

        lotProduction: '',
        rejectDate: '',
        defectType: '',
        defectQty: '',

        oldPhotos: [],
        removedPhotos: [],
        previewFotos: [],
        fotoError: '',

        employees: window.internalRejectLookups.employees,

        itemMasters: window.internalRejectLookups.itemMasters,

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

        get filteredItemMasters() {
            const search = this.searchItem.toLowerCase().trim();

            const list = !search
                ? this.itemMasters
                : this.itemMasters.filter(item => item.search.includes(search));

            return list.slice(0, 50);
        },

        selectEmployee(employee) {
            this.selectedEmployee = employee;
            this.searchEmployee = employee.employee_name;
        },

        clearEmployee() {
            this.selectedEmployee = null;
            this.searchEmployee = '';
        },

        selectItem(item) {
            this.selectedItem = item;
            this.searchItem = item.editLabel;
        },

        clearItem() {
            this.selectedItem = null;
            this.searchItem = '';
        },

        handleFotoChange(event) {
            const selectedFiles = Array.from(event.target.files || []);
            if (!selectedFiles.length) return;

            if (selectedFiles.some(file => file.size > 10 * 1024 * 1024)) {
                this.fotoError = 'Ukuran maksimal setiap foto adalah 10 MB.';
                const retainedFiles = new DataTransfer();
                this.previewFotos.forEach(foto => retainedFiles.items.add(foto.file));
                event.target.files = retainedFiles.files;
                return;
            }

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

            const input = document.getElementById('update-internal-reject-fotos');
            if (!input) return;

            const files = new DataTransfer();
            this.previewFotos.forEach(item => files.items.add(item.file));
            input.files = files.files;
        },

        clearFotos() {
            this.previewFotos.forEach(foto => URL.revokeObjectURL(foto.url));
            this.previewFotos = [];
            this.fotoError = '';

            const input = document.getElementById('update-internal-reject-fotos');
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

        openUpdateInternalReject(data) {
            this.updateId = data.id;

            this.lotProduction = String(data.lot_production ?? '').slice(0, 10);
            this.rejectDate = String(data.finding_date ?? '').slice(0, 10);
            this.defectType = data.defect_type ?? '';
            this.defectQty = data.defect_qty ?? '';

            this.oldPhotos = data.photos ?? [];
            this.removedPhotos = [];
            this.previewFotos.forEach(foto => URL.revokeObjectURL(foto.url));
            this.previewFotos = [];
            this.fotoError = '';

            this.selectedEmployee =
                this.employees.find(
                    employee => Number(employee.id) === Number(data.employee_id)
                ) ?? null;

            this.searchEmployee =
                this.selectedEmployee
                    ? this.selectedEmployee.employee_name
                    : '';

            this.selectedItem =
                this.itemMasters.find(
                    item => String(item.id_barang) === String(data.id_barang)
                ) ?? null;

            this.searchItem =
                this.selectedItem
                    ? this.selectedItem.editLabel
                    : '';

            const fotoInput = document.getElementById(
                'update-internal-reject-fotos'
            );

            if (fotoInput) {
                fotoInput.value = '';
            }

            this.showUpdateInternalReject = true;
        },

        closeUpdateInternalReject() {
            this.showUpdateInternalReject = false;

            this.updateId = null;
            this.searchEmployee = '';
            this.selectedEmployee = null;
            this.searchItem = '';
            this.selectedItem = null;
            this.lotProduction = '';
            this.rejectDate = '';
            this.defectType = '';
            this.defectQty = '';
            this.oldPhotos = [];
            this.removedPhotos = [];
            this.previewFotos.forEach(foto => URL.revokeObjectURL(foto.url));
            this.previewFotos = [];
            this.fotoError = '';

            const fotoInput = document.getElementById(
                'update-internal-reject-fotos'
            );

            if (fotoInput) {
                fotoInput.value = '';
            }
        }
    }" x-on:open-update-internal-reject.window="openUpdateInternalReject($event.detail)"
    x-on:keydown.escape.window="closeUpdateInternalReject()">

    <template x-teleport="body">
        <div x-show="showUpdateInternalReject" x-transition.opacity
            class="fixed inset-0 z-[99999] flex items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6"
            style="display: none; z-index: 999999;" role="dialog" aria-modal="true"
            aria-labelledby="update-internal-reject-title">

            {{-- MODAL CONTAINER --}}
            <div x-show="showUpdateInternalReject" x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
                @click.outside="if (!$event.target.closest('.flatpickr-calendar')) closeUpdateInternalReject()"
                class="relative flex max-h-[calc(100dvh-8rem)] w-full flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900"
                style="max-width: 48rem;">

                {{-- HEADER --}}
                <div class="shrink-0 border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">

                    <div class="flex items-start justify-between gap-4">

                        <div>
                            <h2 id="update-internal-reject-title"
                                class="text-lg font-semibold text-gray-800 dark:text-white/90">
                                Edit Internal Reject
                            </h2>

                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                Perbarui data internal reject.
                            </p>
                        </div>

                        {{-- CLOSE --}}
                        <button type="button" @click="closeUpdateInternalReject()" aria-label="Tutup modal"
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                                <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" />
                            </svg>
                        </button>

                    </div>
                </div>


                {{-- FORM --}}
                <form method="POST" :action="updateId
                ? '{{ url('internal-reject') }}/' + updateId
                : '#'                " enctype="multipart/form-data" class="min-h-0 flex-1 overflow-y-auto" data-image-upload>

                    @csrf
                    @method('PUT')

                    {{-- CONTENT --}}
                    <div class="px-5 py-5 sm:px-6 sm:py-6">
                        <div class="grid grid-cols-1 items-start gap-5 sm:grid-cols-2">

                            {{-- KOLOM KIRI --}}
                            <div class="flex flex-col gap-5">

                                {{-- Lot Produksi --}}
                                <div>

                                    <label for="update-internal-lot_production"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Lot Produksi
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="update-internal-lot_production" name="lot_production" type="date"
                                        x-model="lotProduction" required
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">

                                </div>

                                {{-- TANGGAL --}}
                                <div>

                                    <label for="update-internal-reject-date"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Tanggal Temuan
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="update-internal-reject-date" name="finding_date" type="date"
                                        x-model="rejectDate" required
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">

                                </div>

                                {{-- DEFECT TYPE --}}
                                <div>

                                    <label for="update-internal-reject-defect-type"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Defect Type
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <select id="update-internal-reject-defect-type" name="defect_type"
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

                                {{-- FOTO --}}
                                <div>
                                    <div class="mb-1.5 flex items-center justify-between">
                                        <label for="update-internal-reject-fotos"
                                            class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                            Foto
                                        </label>

                                        <span x-show="previewFotos.length" x-cloak
                                            class="text-xs tabular-nums text-gray-500 dark:text-gray-400"
                                            x-text="previewFotos.length + ' / 10 foto baru'"></span>
                                    </div>

                                    {{-- Dropzone --}}
                                    <div
                                        class="group relative flex flex-col items-center justify-center rounded-xl border border-dashed border-gray-300 bg-gray-50/60 px-4 py-6 text-center transition hover:border-brand-500 hover:bg-brand-50/40 focus-within:border-brand-500 focus-within:ring-3 focus-within:ring-brand-500/10 dark:border-gray-700 dark:bg-white/[0.02] dark:hover:border-brand-500 dark:hover:bg-white/[0.04]">

                                        <input id="update-internal-reject-fotos" name="defect_photos[]" type="file"
                                            accept="image/jpeg,image/png,image/webp" multiple
                                            @change="handleFotoChange($event)"
                                            :class="previewFotos.length >= 10 ? 'pointer-events-none' : 'cursor-pointer'"
                                            class="absolute inset-0 h-full w-full opacity-0">

                                        <div
                                            class="mb-2 flex h-10 w-10 items-center justify-center rounded-full bg-white text-gray-400 shadow-theme-xs ring-1 ring-gray-200 transition group-hover:text-brand-500 dark:bg-gray-800 dark:ring-gray-700">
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
                                                    class="animate-pulse bg-gray-200 dark:bg-gray-700"
                                                    style="position: relative; aspect-ratio: 1 / 1; overflow: hidden; border-radius: 10px; border: 1px solid rgba(128, 128, 128, 0.25);">

                                                    <a :href="photo.url" target="_blank" rel="noopener"
                                                        :aria-label="'Buka foto asli ' + (index + 1) + ' di tab baru"
                                                        class="absolute inset-0">
                                                        <img :src="photo.thumbnailUrl || photo.url" :alt="'Foto saat ini ' + (index + 1)"
                                                            width="160" height="160" loading="lazy" decoding="async"
                                                            x-on:load="$el.closest('div').classList.remove('animate-pulse')"
                                                            x-on:error="$el.hidden = true; $el.parentElement.nextElementSibling.hidden = false; $el.closest('div').classList.remove('animate-pulse')"
                                                            :style="isOldPhotoRemoved(photo) ? 'opacity: 0.35; filter: grayscale(1);' : ''"
                                                            style="display: block; width: 100%; height: 100%; object-fit: cover; transition: opacity 0.2s;">
                                                    </a>
                                                    <span hidden class="absolute inset-0 flex items-center justify-center px-1 text-center text-xs text-gray-600 dark:text-gray-300">Gambar tidak tersedia</span>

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
                                                    class="animate-pulse bg-gray-200 dark:bg-gray-700"
                                                    style="position: relative; aspect-ratio: 1 / 1; overflow: hidden; border-radius: 10px; border: 1px solid rgba(128, 128, 128, 0.25);">

                                                    <img :src="foto.url" :alt="'Preview foto baru ' + (index + 1)"
                                                        width="160" height="160" loading="lazy" decoding="async"
                                                        onload="this.parentElement.classList.remove('animate-pulse')"
                                                        onerror="this.hidden=true; this.parentElement.classList.remove('animate-pulse'); this.nextElementSibling.hidden=false"
                                                        style="display: block; width: 100%; height: 100%; object-fit: cover;">
                                                    <span hidden class="absolute inset-0 flex items-center justify-center px-1 text-center text-xs text-gray-600 dark:text-gray-300">Gambar tidak tersedia</span>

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

                            {{-- KOLOM KANAN --}}
                            <div class="flex flex-col gap-5">

                                {{-- KARYAWAN --}}
                                <div class="relative z-20" style="z-index: 20;">

                                    <label for="update-internal-reject-employee"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Karyawan
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <div class="group relative">

                                        <input id="update-internal-reject-employee" type="text" x-model="searchEmployee"
                                            placeholder="Cari nama atau NIP..." autocomplete="off"
                                            class="h-11 w-full rounded-lg border border-gray-300 bg-transparent pl-11 pr-4 text-sm text-gray-800 shadow-theme-xs outline-none transition-all duration-200 placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                        {{-- SEARCH ICON --}}
                                        <div
                                            class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-400 group-focus-within:text-brand-500 dark:text-gray-500 dark:group-focus-within:text-brand-400">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
                                                <path
                                                    d="M21 21L16.65 16.65M19 11C19 15.4183 15.4183 19 11 19C6.58172 19 3 15.4183 3 11C3 6.58172 6.58172 3 11 3C15.4183 3 19 6.58172 19 11Z"
                                                    stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                                                    stroke-linejoin="round" />
                                            </svg>
                                        </div>

                                    </div>

                                    <input type="hidden" name="employee_id"
                                        :value="selectedEmployee ? selectedEmployee.id : ''">

                                    {{-- DROPDOWN --}}
                                    <div x-show="searchEmployee.length > 0 && !selectedEmployee" x-transition
                                        class="absolute left-0 right-0 top-full z-[999] mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-800">

                                        <template x-for="employee in filteredEmployees" :key="employee.id">

                                            <button type="button" @click="selectEmployee(employee)"
                                                class="flex w-full items-center gap-3 px-4 py-3 text-left transition hover:bg-gray-50 dark:hover:bg-gray-700">

                                                <div
                                                    class="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-gray-100 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                                    <span
                                                        x-text="(employee.employee_name || '?').trim().split(/\s+/).slice(0, 2).map(part => part.charAt(0)).join('').toUpperCase()"></span>
                                                    <template x-if="employee.employee_photo">
                                                        <img :src="'{{ asset('storage') }}/' + employee.employee_photo"
                                                            alt="" width="40" height="40" loading="lazy" decoding="async"
                                                            x-on:load="$el.classList.remove('animate-pulse')"
                                                            class="absolute inset-0 h-full w-full animate-pulse object-cover"
                                                            x-on:error="$el.remove()">
                                                    </template>
                                                </div>

                                                <div class="min-w-0 flex-1">

                                                    <p class="truncate text-sm font-medium text-gray-800 dark:text-white"
                                                        x-text="employee.employee_name"></p>

                                                    <p class="text-xs text-gray-500 dark:text-gray-400"
                                                        x-text="employee.nik"></p>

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


                                    {{-- SELECTED EMPLOYEE --}}
                                    <div x-show="selectedEmployee" x-transition
                                        class="mt-2 flex items-center justify-between rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800">

                                        <div class="flex items-center gap-3">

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

                                            <div>

                                                <p class="text-sm font-medium text-gray-800 dark:text-white"
                                                    x-text="selectedEmployee ? selectedEmployee.employee_name : ''"></p>

                                                <p class="text-xs text-gray-500 dark:text-gray-400"
                                                    x-text="selectedEmployee ? selectedEmployee.nik : ''"></p>

                                            </div>

                                        </div>

                                        <button type="button" @click="clearEmployee()"
                                            class="text-xs font-medium text-error-500 hover:text-error-600">
                                            Ganti
                                        </button>

                                    </div>

                                </div>

                                {{-- ITEM MASTER --}}
                                <div class="relative z-10" style="z-index: 10;">

                                    <label for="update-internal-reject-item-master"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Item Master
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <div class="group relative">

                                        <input id="update-internal-reject-item-master" type="text" x-model="searchItem"
                                            placeholder="Cari customer, model, fabric, atau WIP code..."
                                            autocomplete="off"
                                            class="h-11 w-full rounded-lg border border-gray-300 bg-transparent pl-11 pr-4 text-sm text-gray-800 shadow-theme-xs outline-none transition-all duration-200 placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                        {{-- SEARCH ICON --}}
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

                                    {{-- DROPDOWN --}}
                                    <div x-show="searchItem.length > 0 && !selectedItem" x-transition
                                        class="absolute left-0 right-0 top-full z-[999] mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-800">

                                        <template x-for="item in filteredItemMasters" :key="item.id_barang">

                                            <button type="button" @click="selectItem(item)"
                                                class="flex w-full items-center gap-3 px-4 py-3 text-left transition hover:bg-gray-50 dark:hover:bg-gray-700">

                                                <div class="min-w-0 flex-1">

                                                    <p class="truncate text-sm font-medium text-gray-800 dark:text-white"
                                                        x-text="item.customer + ' - ' + item.model"></p>

                                                    <p class="truncate text-xs text-gray-500 dark:text-gray-400"
                                                        x-text="[item.fabric, item.color, item.wip_code].filter(Boolean).join(' | ')">
                                                    </p>

                                                </div>

                                                <span class="shrink-0 text-xs text-brand-500">
                                                    Pilih
                                                </span>

                                            </button>

                                        </template>

                                        <div x-show="filteredItemMasters.length === 0"
                                            class="px-4 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                            Item master tidak ditemukan.
                                        </div>

                                    </div>


                                    {{-- SELECTED ITEM --}}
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

                                </div>

                                {{-- DEFECT QTY --}}
                                <div>

                                    <label for="update-internal-reject-defect-qty"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Defect Qty
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="update-internal-reject-defect-qty" name="defect_qty" type="text"
                                        inputmode="decimal" x-model="defectQty" required
                                        placeholder="Masukkan jumlah defect (contoh: 1,5)"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                </div>


                            </div>

                        </div>

                    </div>


                    {{-- FOOTER --}}
                    <div class="sticky bottom-0 z-30 flex shrink-0 items-center justify-end gap-3 border-t border-gray-100 bg-white px-5 py-4 dark:border-gray-800 dark:bg-gray-900 sm:px-6"
                        style="z-index: 30;">

                        <button type="button" @click="closeUpdateInternalReject()"
                            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                            Batal
                        </button>

                        <button type="submit" :disabled="!selectedEmployee || !selectedItem"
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