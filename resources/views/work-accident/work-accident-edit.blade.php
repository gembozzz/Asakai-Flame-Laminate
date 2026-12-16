{{-- ============================================================
MODAL UPDATE WORK ACCIDENT
============================================================ --}}

<div x-data="{
        showUpdateWorkAccident: false,
        updateWorkAccidentId: null,

        searchEmployee: '',
        selectedEmployee: null,

        workAccidentDate: '',
        typeOfAccident: 'work_accident',
        locationOfAccident: '',
        chronology: '',
        typeOfInjury: '',
        treatment: '',
        status: '',
        oldPhoto: null,
        previewFoto: null,

        employees: @js(
            $employees->map(function ($employee) {
                return [
                    'id' => $employee->id,
                    'nik' => $employee->nik,
                    'employee_name' => $employee->employee_name,
                    'departement' => $employee->departement,
                    'employee_photo' => $employee->employee_photo,
                ];
            })->values()
        ),

        workAccidents: @js(
            $workAccidents->map(function ($workAccident) {
                return [
                    'id' => $workAccident->id,
                    'employee_id' => $workAccident->employee_id,
                    'date_of_accident' => \Carbon\Carbon::parse(
                        $workAccident->date_of_accident
                    )->format('Y-m-d'),
                ];
            })->values()
        ),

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

        hasWorkAccident(employeeId) {
            return this.workAccidents.some(workAccident => {
                // Jangan anggap data yang sedang diedit sebagai duplikat
                if (
                    this.updateWorkAccidentId &&
                    Number(workAccident.id) === Number(this.updateWorkAccidentId)
                ) {
                    return false;
                }

                return (
                    Number(workAccident.employee_id) === Number(employeeId) &&
                    workAccident.date_of_accident === this.workAccidentDate
                );
            });
        },

        selectEmployee(employee) {
            if (this.hasWorkAccident(employee.id)) {
                return;
            }

            this.selectedEmployee = employee;
            this.searchEmployee = employee.employee_name;
        },

        clearEmployee() {
            this.selectedEmployee = null;
            this.searchEmployee = '';
        },

        handleEmployeeInput() {
            if (
                this.selectedEmployee &&
                this.searchEmployee !== this.selectedEmployee.employee_name
            ) {
                this.selectedEmployee = null;
            }
        },

        handleFotoChange(event) {
            const file = event.target.files[0];

            if (!file) {
                this.previewFoto = null;
                return;
            }

            this.previewFoto = URL.createObjectURL(file);
        },

        openUpdateWorkAccident(workAccident) {
            const employee = this.employees.find(
                employee =>
                    Number(employee.id) === Number(workAccident.employee_id)
            );

            this.updateWorkAccidentId = workAccident.id;

            this.workAccidentDate = workAccident.date_of_accident
                ? String(workAccident.date_of_accident).substring(0, 10)
                : '';

            this.typeOfAccident =
                workAccident.types_of_accident ?? 'work_accident';

            this.locationOfAccident =
                workAccident.location_of_accident ?? '';

            this.chronology =
                workAccident.chronology ?? '';

            this.typeOfInjury =
                workAccident.type_of_injury ?? '';

            this.treatment =
                workAccident.treatment ?? '';

            this.status =
                workAccident.status ?? '';

            this.oldPhoto = workAccident.accident_photo ?? null;
            this.previewFoto = null;

            this.selectedEmployee = employee ?? null;

            this.searchEmployee = employee
                ? employee.employee_name
                : '';

            this.showUpdateWorkAccident = true;
        },

        closeUpdateWorkAccident() {
            this.showUpdateWorkAccident = false;
        }
    }" x-init="
        window.addEventListener('open-update-workAccident', event => {
            openUpdateWorkAccident(event.detail);
        });
    " x-on:keydown.escape.window="closeUpdateWorkAccident()">

    <template x-teleport="body">
        <div x-show="showUpdateWorkAccident" x-transition.opacity
            class="fixed inset-0 z-[99999] flex items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6"
            style="display: none; z-index: 999999;" role="dialog" aria-modal="true"
            aria-labelledby="update-work-accident-title">

            {{-- ============================================================
            MODAL CONTAINER
            ============================================================ --}}

            <div x-show="showUpdateWorkAccident" x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95" @click.outside="closeUpdateWorkAccident()"
                class="relative flex max-h-[90vh] w-full flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900"
                style="max-width: 48rem;">

                {{-- ========================================================
                HEADER
                ========================================================= --}}

                <div class="shrink-0 border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">

                    <div class="flex items-start justify-between gap-4">

                        <div>
                            <h2 id="update-work-accident-title"
                                class="text-lg font-semibold text-gray-800 dark:text-white/90">
                                Edit Kecelakaan
                            </h2>

                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                Perbarui data kecelakaan karyawan.
                            </p>
                        </div>

                        {{-- Close Button --}}

                        <button type="button" @click="closeUpdateWorkAccident()" aria-label="Tutup modal"
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                                <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" />
                            </svg>
                        </button>

                    </div>
                </div>


                {{-- ========================================================
                FORM
                ========================================================= --}}

                <form method="POST" :action="
                updateWorkAccidentId
                    ? '{{ url('/work-accident') }}/' + updateWorkAccidentId
                    : '#'
            " enctype="multipart/form-data" class="min-h-0 flex-1 overflow-y-auto" data-image-upload data-enter-to-next>

                    @csrf
                    @method('PUT')

                    <div class="px-5 py-5 sm:px-6 sm:py-6">
                        <div class="grid grid-cols-1 items-start gap-5 sm:grid-cols-2">

                            {{-- KOLOM KIRI --}}
                            <div class="flex flex-col gap-5">

                                {{-- =================================================
                                TANGGAL
                                ================================================== --}}

                                <div>

                                    <label for="update-date-of-accident"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Tanggal Kecelakaan
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="update-date-of-accident" name="date_of_accident" type="date"
                                        x-model="workAccidentDate" required
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">

                                    @error('date_of_accident')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror

                                </div>

                                {{-- =================================================
                                KARYAWAN
                                ================================================== --}}

                                <div class="relative sm:col-span-2">

                                    <label for="update-search-employee"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Karyawan
                                        <span class="text-error-500">*</span>
                                    </label>


                                    {{-- Search Input --}}

                                    <div class="group relative">

                                        <input id="update-search-employee" type="text" x-model="searchEmployee"
                                            @input="handleEmployeeInput()" placeholder="Cari nama atau NIP karyawan..."
                                            autocomplete="off"
                                            class="h-11 w-full rounded-lg border border-gray-300 bg-transparent pl-11 pr-4 text-sm text-gray-800 shadow-theme-xs outline-none transition-all duration-200 placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                        {{-- Search Icon --}}

                                        <div
                                            class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-400 group-focus-within:text-brand-500 dark:text-gray-500 dark:group-focus-within:text-brand-400">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
                                                <path d="M21 21L16.65 16.65
                                        M19 11C19 15.4183 15.4183 19
                                        11 19C6.58172 19 3 15.4183 3 11
                                        C3 6.58172 6.58172 3 11 3
                                        C15.4183 3 19 6.58172 19 11Z" stroke="currentColor" stroke-width="1.8"
                                                    stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        </div>

                                    </div>


                                    {{-- Hidden Employee ID --}}

                                    <input type="hidden" name="employee_id"
                                        :value="selectedEmployee ? selectedEmployee.id : ''">


                                    {{-- Employee Dropdown --}}

                                    <div x-show="searchEmployee.length > 0 && !selectedEmployee" x-transition
                                        class="absolute left-0 right-0 top-full z-[999] mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-800">

                                        <template x-for="employee in filteredEmployees" :key="employee.id">

                                            <button type="button" @click="selectEmployee(employee)"
                                                :disabled="hasWorkAccident(employee.id)" :class="
                                        hasWorkAccident(employee.id)
                                            ? 'cursor-not-allowed bg-gray-50 opacity-60 dark:bg-gray-800'
                                            : 'hover:bg-gray-50 dark:hover:bg-gray-800'
                                    " class="flex w-full items-center gap-3 px-4 py-3 text-left transition">

                                                {{-- Foto --}}

                                                <div
                                                    class="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-gray-100 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                                    <span
                                                        x-text="(employee.employee_name || '?').trim().split(/\s+/).slice(0, 2).map(part => part.charAt(0)).join('').toUpperCase()"></span>
                                                    <template x-if="employee.employee_photo">
                                                        <img :src="'{{ asset('storage') }}/' + employee.employee_photo"
                                                            alt="" class="absolute inset-0 h-full w-full object-cover"
                                                            x-on:error="$el.remove()">
                                                    </template>
                                                </div>


                                                {{-- Data --}}

                                                <div class="min-w-0 flex-1">

                                                    <p class="truncate text-sm font-medium text-gray-800 dark:text-white"
                                                        x-text="employee.employee_name"></p>

                                                    <p class="text-xs text-gray-500 dark:text-gray-400"
                                                        x-text="employee.nik"></p>

                                                </div>


                                                {{-- Status --}}

                                                <template x-if="hasWorkAccident(employee.id)">

                                                    <span
                                                        class="shrink-0 rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-500 dark:bg-gray-700 dark:text-gray-400">
                                                        Sudah Ada
                                                    </span>

                                                </template>

                                                <template x-if="!hasWorkAccident(employee.id)">

                                                    <span class="shrink-0 text-xs text-brand-500">
                                                        Pilih
                                                    </span>

                                                </template>

                                            </button>

                                        </template>


                                        {{-- Tidak ditemukan --}}

                                        <div x-show="filteredEmployees.length === 0"
                                            class="px-4 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                            Karyawan tidak ditemukan.
                                        </div>

                                    </div>


                                    {{-- Selected Employee --}}

                                    <div x-show="selectedEmployee" x-transition
                                        class="mt-2 flex items-center justify-between rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800">

                                        <div class="flex items-center gap-3">

                                            <div
                                                class="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-gray-100 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                                <span
                                                    x-text="selectedEmployee ? selectedEmployee.employee_name.trim().split(/\s+/).slice(0, 2).map(part => part.charAt(0)).join('').toUpperCase() : '?' "></span>
                                                <template x-if="selectedEmployee && selectedEmployee.employee_photo">
                                                    <img :src="'{{ asset('storage') }}/' + selectedEmployee.employee_photo"
                                                        alt="" class="absolute inset-0 h-full w-full object-cover"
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


                                    @error('employee_id')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror

                                </div>

                                {{-- =================================================
                                CEDERA
                                ================================================== --}}

                                <div>

                                    <label for="update-type-of-injury"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Cedera di Bagian
                                    </label>

                                    <input id="update-type-of-injury" name="type_of_injury" type="text"
                                        x-model="typeOfInjury" placeholder="Contoh: Tangan kanan"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">

                                    @error('type_of_injury')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror

                                </div>

                                {{-- =================================================
                                PENANGANAN
                                ================================================== --}}

                                <div>

                                    <label for="update-treatment"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Penanganan
                                    </label>

                                    <input id="update-treatment" name="treatment" type="text" x-model="treatment"
                                        placeholder="Contoh: P3K, klinik"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">

                                    @error('treatment')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror

                                </div>

                                <div class="sm:col-span-2">
                                    <label for="update-accident-photo"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Foto Kejadian
                                    </label>

                                    <input id="update-accident-photo" name="accident_photo" type="file"
                                        accept="image/jpeg,image/png,image/webp" @change="handleFotoChange($event)"
                                        class="focus:border-ring-brand-300 shadow-theme-xs h-11 w-full overflow-hidden rounded-lg border border-gray-300 bg-transparent text-sm text-gray-500 transition-colors file:mr-5 file:cursor-pointer file:rounded-l-lg file:border-0 file:border-r file:border-solid file:border-gray-200 file:bg-gray-50 file:py-3 file:pr-3 file:pl-3.5 file:text-sm file:text-gray-700 placeholder:text-gray-400 hover:file:bg-gray-100 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400 dark:file:border-gray-800 dark:file:bg-white/[0.03] dark:file:text-gray-400">

                                    <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">
                                        JPG, JPEG, PNG, WebP · Maksimal 10 MB. Gambar akan dikecilkan otomatis. Kosongkan jika tidak ingin mengganti foto.
                                    </p>

                                    @error('accident_photo')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror

                                    <div x-show="oldPhoto && !previewFoto" x-transition class="mt-3">
                                        <p class="mb-1.5 text-xs font-medium text-gray-600 dark:text-gray-400">
                                            Foto Saat Ini
                                        </p>

                                        <img :src="oldPhoto ? '{{ asset('storage') }}/' + oldPhoto : ''"
                                            alt="Foto kecelakaan saat ini"
                                            class="rounded-lg border border-gray-200 object-cover dark:border-gray-700"
                                            style="max-height: 150px; max-width: 150px;">
                                    </div>

                                    <div x-show="previewFoto" x-transition class="mt-3">
                                        <p class="mb-1.5 text-xs font-medium text-gray-600 dark:text-gray-400">
                                            Preview Foto Baru
                                        </p>

                                        <img :src="previewFoto" alt="Preview foto baru"
                                            class="rounded-lg border border-gray-200 object-cover dark:border-gray-700"
                                            style="max-height: 150px; max-width: 150px;">
                                    </div>
                                </div>

                            </div>

                            {{-- KOLOM KANAN --}}
                            <div class="flex flex-col gap-5">

                                {{-- =================================================
                                JENIS KECELAKAAN
                                ================================================== --}}

                                <div>

                                    <label for="update-types-of-accident"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Jenis Kecelakaan
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <select id="update-types-of-accident" name="types_of_accident"
                                        x-model="typeOfAccident" required
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-white px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                        <option value="work_accident">
                                            Kecelakaan Kerja
                                        </option>

                                        <option value="traffic_accident">
                                            Kecelakaan Lalu Lintas
                                        </option>
                                    </select>

                                    @error('types_of_accident')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror

                                </div>

                                {{-- =================================================
                                TEMPAT KECELAKAAN
                                ================================================== --}}

                                <div>

                                    <label for="update-location-of-accident"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Tempat Kecelakaan
                                        <span class="text-error-500">*</span>
                                    </label>

                                    <input id="update-location-of-accident" name="location_of_accident" type="text"
                                        maxlength="255"
                                        x-model="locationOfAccident" placeholder="Contoh: Area Produksi" required
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">

                                    @error('location_of_accident')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror

                                </div>

                                {{-- =================================================
                                KRONOLOGI
                                ================================================== --}}

                                <div class="sm:col-span-2">

                                    <label for="update-chronology"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Kronologi
                                    </label>

                                    <textarea id="update-chronology" name="chronology" rows="3" x-model="chronology"
                                        placeholder="Masukkan kronologi kecelakaan..."
                                        class="w-full resize-none rounded-lg border border-gray-300 bg-transparent px-4 py-3 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500"></textarea>

                                    @error('chronology')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror

                                </div>

                                {{-- =================================================
                                STATUS
                                ================================================== --}}

                                <div>

                                    <label for="update-status"
                                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Status
                                    </label>

                                    <select id="update-status" name="status" x-model="status"
                                        class="h-11 w-full rounded-lg border border-gray-300 bg-white px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">

                                        <option value="">
                                            Pilih Status
                                        </option>

                                        <option value="being handled">
                                            Sedang Ditangani
                                        </option>

                                        <option value="handled">
                                            Sudah Ditangani
                                        </option>

                                    </select>

                                    @error('status')
                                    <p class="mt-1.5 text-xs text-error-500">
                                        {{ $message }}
                                    </p>
                                    @enderror

                                </div>
                            </div>

                        </div>
                    </div>


                    {{-- ========================================================
                    FOOTER
                    ========================================================= --}}

                    <div
                        class="sticky bottom-0 flex shrink-0 items-center justify-end gap-3 border-t border-gray-100 bg-white px-5 py-4 dark:border-gray-800 dark:bg-gray-900 sm:px-6">

                        <button type="button" @click="closeUpdateWorkAccident()"
                            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                            Batal
                        </button>


                        <button type="submit" :disabled="!selectedEmployee"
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