{{-- Modal untuk menambahkan employee baru --}}
<div x-data="{
        showUpdateEmployee: false,
        employeeId: '',
        employeeName: '',
        employeeNik: '',
        employeeDepartement: '',
        currentPhoto: null,
        previewFoto: null,

        openUpdateEmployee(data) {
            this.employeeId = data.id ?? '';
            this.employeeName = data.employee_name ?? '';
            this.employeeNik = data.nik ?? '';
            this.employeeDepartement = data.departement ?? '';
            this.currentPhoto = data.employee_photo ?? null;
            if (this.previewFoto) URL.revokeObjectURL(this.previewFoto);
            this.previewFoto = null;
            const photoInput = document.getElementById('update-employee-photo');
            if (photoInput) photoInput.value = '';

            this.showUpdateEmployee = true;
        },

        handleFotoChange(event) {
            const file = event.target.files[0];
            if (this.previewFoto) URL.revokeObjectURL(this.previewFoto);
            this.previewFoto = file ? URL.createObjectURL(file) : null;
        }
    }" x-on:open-update-employee.window="openUpdateEmployee($event.detail)"
    x-on:keydown.escape.window="showUpdateEmployee = false">

    <template x-teleport="body">
        <div x-show="showUpdateEmployee" x-transition.opacity
            class="fixed inset-0 z-[99999] flex items-center justify-center overflow-y-auto bg-gray-900/50 p-4"
            style="display: none; z-index: 999999;" role="dialog" aria-modal="true"
            aria-labelledby="update-employee-title">
            {{-- Modal --}}
            <div x-show="showUpdateEmployee" x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95" @click.outside="showUpdateEmployee = false"
                class="relative my-auto w-full overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900"
                style="max-width: min(100%, 32rem);">

                {{-- Modal Header --}}
                <div
                    class="flex items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                    <div>
                        <h2 id="update-employee-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">
                            Perbarui Karyawan
                        </h2>

                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Perbarui informasi karyawan.
                        </p>
                    </div>

                    {{-- Close Button --}}
                    <button type="button" @click="showUpdateEmployee = false" aria-label="Tutup modal"
                        class="flex h-9 w-9 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8"
                                stroke-linecap="round" />
                        </svg>
                    </button>
                </div>

                {{-- Form --}}
                <form method="POST" :action="'{{ url('/employee') }}/' + employeeId" enctype="multipart/form-data" data-image-upload data-enter-to-next
                    class="p-5 sm:p-6">
                    @csrf
                    @method('PUT')
                    <div class="space-y-5">

                        {{-- Employee Name --}}
                        <div>
                            <label for="update--employee-name"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Nama Karyawan
                                <span class="text-error-500">*</span>
                            </label>

                            <input id="update--employee-name" name="employee_name" type="text" x-model="employeeName"
                                required autocomplete="name" placeholder="Masukkan nama lengkap"
                                class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                            @error('employee_name')
                            <p class="mt-1.5 text-xs text-error-500">
                                {{ $message }}
                            </p>
                            @enderror
                        </div>

                        {{-- NIK --}}
                        <div>
                            <label for="update-nik"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                NIP
                                <span class="text-error-500">*</span>
                            </label>

                            <input id="update-nik" name="nik" type="text" x-model="employeeNik" required
                                autocomplete="nik" placeholder="Masukkan NIK"
                                class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                            @error('nik')
                            <p class="mt-1.5 text-xs text-error-500">
                                {{ $message }}
                            </p>
                            @enderror
                        </div>

                        {{-- Departemen --}}
                        <div>
                            <label for="update-departement"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">
                                Pilih Departemen
                                <span class="text-error-500">*</span>
                            </label>

                            <div x-data="{ isOptionSelected: false }" class="relative z-20 bg-transparent">
                                <select id="update-departement" name="departement" required
                                    x-model="employeeDepartement"
                                    class="dark:bg-dark-900 shadow-theme-xs focus:border-brand-300 focus:ring-brand-500/10 dark:focus:border-brand-800 h-11 w-full appearance-none rounded-lg border border-gray-300 bg-transparent bg-none px-4 py-2.5 pr-11 text-sm text-gray-800 placeholder:text-gray-400 focus:ring-3 focus:outline-hidden rtl:pr-4 rtl:pl-11 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-white/30">
                                    <option value="" disabled>Pilih Departemen</option>

                                    <option value="Flame Laminate">
                                        Flame Laminate
                                    </option>

                                    <option value="QC Flame Laminate">
                                        QC Flame Laminate
                                    </option>

                                    <option value="PPIC Flame Laminate">
                                        PPIC Flame Laminate
                                    </option>
                                </select>

                                <span
                                    class="pointer-events-none absolute top-1/2 right-4 z-30 -translate-y-1/2 text-gray-500 rtl:right-auto rtl:left-4 dark:text-gray-400">
                                    <svg class="stroke-current" width="20" height="20" viewBox="0 0 20 20" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path d="M4.79175 7.396L10.0001 12.6043L15.2084 7.396" stroke="currentColor"
                                            stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </span>
                            </div>

                            @error('departement')
                            <p class="mt-1.5 text-xs text-error-500">
                                {{ $message }}
                            </p>
                            @enderror
                        </div>


                        {{-- Employee Photo --}}
                        <div>
                            <label for="update-employee-photo"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Foto Karyawan
                            </label>

                            <input id="update-employee-photo" name="employee_photo" type="file"
                                accept="image/jpeg,image/png,image/webp" placeholder="Pilih foto karyawan"
                                @change="handleFotoChange($event)"
                                class="focus:border-ring-brand-300 shadow-theme-xs h-11 w-full overflow-hidden rounded-lg border border-gray-300 bg-transparent text-sm text-gray-500 transition-colors file:mr-5 file:cursor-pointer file:rounded-l-lg file:border-0 file:border-r file:border-solid file:border-gray-200 file:bg-gray-50 file:py-3 file:pr-3 file:pl-3.5 file:text-sm file:text-gray-700 placeholder:text-gray-400 hover:file:bg-gray-100 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400 dark:file:border-gray-800 dark:file:bg-white/[0.03] dark:file:text-gray-400">
                            <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">Maksimal 10 MB. Gambar akan dikecilkan otomatis.</p>
                            <div x-show="currentPhoto && !previewFoto" x-transition class="mt-3">
                                <p class="mb-1.5 text-xs font-medium text-gray-600 dark:text-gray-400">Foto Saat Ini</p>
                                <img :src="currentPhoto" alt="Foto karyawan saat ini"
                                    class="rounded-lg border border-gray-200 object-cover dark:border-gray-700"
                                    style="max-height: 200px; max-width: 200px;">
                            </div>
                            <div x-show="previewFoto" x-transition class="mt-3">
                                <p class="mb-1.5 text-xs font-medium text-gray-600 dark:text-gray-400">Preview Foto Baru</p>
                                <img :src="previewFoto" alt="Preview foto karyawan baru"
                                    class="rounded-lg border border-gray-200 object-cover dark:border-gray-700"
                                    style="max-height: 200px; max-width: 200px;">
                            </div>
                            @error('employee_photo')
                            <p class="mt-1.5 text-xs text-error-500">
                                {{ $message }}
                            </p>
                            @enderror
                        </div>
                    </div>

                    {{-- Footer --}}
                    <div
                        class="mt-6 flex items-center justify-end gap-3 border-t border-gray-100 pt-5 dark:border-gray-800">

                        <button type="button" @click="showUpdateEmployee = false"
                            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                            Batal
                        </button>

                        <button type="submit"
                            class="inline-flex items-center justify-center rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-medium text-white shadow-theme-xs transition hover:bg-brand-600">
                            <svg class="mr-1.5" width="18" height="18" viewBox="0 0 24 24" fill="none"
                                xmlns="http://www.w3.org/2000/svg">
                                <path d="M5 12.5L9.5 17L19 7.5" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            Simpan Karyawan
                        </button>

                    </div>

                </form>

            </div>
        </div>
    </template>
</div>