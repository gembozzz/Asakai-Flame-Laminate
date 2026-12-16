{{-- Modal untuk Mengupdate absensi --}}

<div x-data="{
        showUpdateAttendance: false,

        attendanceId: '',
        attendanceDate: '',
        attendanceNotes: '',
        status: '',

        searchEmployee: '',
        selectedEmployee: null,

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

        openUpdateAttendance(data) {
            this.attendanceId = data.id ?? '';
            this.attendanceDate = data.date ?? '';
            this.attendanceNotes = data.notes ?? '';
            this.status = data.status ?? 'present';

            this.selectedEmployee = this.employees.find(
                employee => employee.id == data.employee_id
            ) ?? null;

            this.searchEmployee = this.selectedEmployee
                ? this.selectedEmployee.employee_name
                : '';

            this.showUpdateAttendance = true;
        },

        get filteredEmployees() {
            if (!this.searchEmployee) {
                return this.employees;
            }

            const search = this.searchEmployee.toLowerCase();

            return this.employees.filter(employee =>
                employee.employee_name.toLowerCase().includes(search) ||
                employee.nik.toLowerCase().includes(search)
            );
        },

        selectEmployee(employee) {
            this.selectedEmployee = employee;
            this.searchEmployee = employee.employee_name;
        },

        resetForm() {
            this.attendanceId = '';
            this.attendanceDate = '';
            this.attendanceNotes = '';
            this.searchEmployee = '';
            this.selectedEmployee = null;
            this.status = 'present';
        }
    }" x-on:open-update-attendance.window="openUpdateAttendance($event.detail)"
    x-on:keydown.escape.window="showUpdateAttendance = false">

    <template x-teleport="body">
        <div x-show="showUpdateAttendance" x-transition.opacity
            class="fixed inset-0 z-[99999] flex items-center justify-center overflow-y-auto bg-gray-900/50 p-4"
            style="display: none; z-index: 999999;" role="dialog" aria-modal="true"
            aria-labelledby="update-attendance-title">

            {{-- Modal --}}
            <div x-show="showUpdateAttendance" x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95" @click.outside="showUpdateAttendance = false"
                class="relative my-auto w-full overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900"
                style="max-width: min(100%, 32rem);">

                {{-- Header --}}
                <div
                    class="flex items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">

                    <div>
                        <h2 id="update-attendance-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">
                            Update Absensi
                        </h2>

                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Perbarui data absensi karyawan.
                        </p>
                    </div>

                    {{-- Close --}}
                    <button type="button" @click="showUpdateAttendance = false" aria-label="Tutup modal"
                        class="flex h-9 w-9 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                            <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8"
                                stroke-linecap="round" />
                        </svg>
                    </button>
                </div>


                {{-- Form --}}
                <form method="POST" data-enter-to-next
                    :action="`{{ route('attendance.update', ['attendance' => '__ID__']) }}`.replace('__ID__', attendanceId)"
                    class="p-5 sm:p-6">
                    @csrf
                    @method('PUT')

                    <div class="space-y-5">

                        {{-- Tanggal Absensi --}}
                        <div>
                            <label for="update-attendance-date"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Tanggal Absensi
                                <span class="text-error-500">*</span>
                            </label>

                            <input id="update-attendance-date" name="attendance_date" type="date"
                                x-model="attendanceDate" required
                                class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">

                            @error('attendance_date')
                            <p class="mt-1.5 text-xs text-error-500">
                                {{ $message }}
                            </p>
                            @enderror
                        </div>

                        {{-- Karyawan --}}
                        <div>
                            <label for="update-employee"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Karyawan
                                <span class="text-error-500">*</span>
                            </label>

                            {{-- Karyawan tidak dapat diganti saat edit --}}
                            <div
                                class="flex items-center gap-3 rounded-lg border border-gray-300 bg-gray-50 px-4 py-2.5 dark:border-gray-700 dark:bg-gray-800">
                                <div
                                    class="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-gray-100 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                    <span
                                        x-text="selectedEmployee ? selectedEmployee.employee_name.trim().split(/\s+/).slice(0, 2).map(part => part.charAt(0)).join('').toUpperCase() : '?' "></span>
                                    <template x-if="selectedEmployee && selectedEmployee.employee_photo">
                                        <img :src="'{{ asset('storage') }}/' + selectedEmployee.employee_photo" alt=""
                                            class="absolute inset-0 h-full w-full object-cover"
                                            x-on:error="$el.remove()">
                                    </template>
                                </div>

                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-gray-800 dark:text-white"
                                        x-text="selectedEmployee ? selectedEmployee.employee_name : ''">
                                    </p>

                                    <p class="text-xs text-gray-500 dark:text-gray-400" x-text="selectedEmployee
                    ? selectedEmployee.nik + ' • ' + selectedEmployee.departement
                    : ''">
                                    </p>
                                </div>
                            </div>

                            {{-- ID karyawan tetap dikirim saat submit --}}
                            <input type="hidden" name="employee_id"
                                :value="selectedEmployee ? selectedEmployee.id : ''">

                            @error('employee_id')
                            <p class="mt-1.5 text-xs text-error-500">
                                {{ $message }}
                            </p>
                            @enderror
                        </div>


                        {{-- Status --}}
                        <div>

                            <label for="create-attendance-status"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Status Kehadiran
                                <span class="text-error-500">*</span>
                            </label>

                            <select id="create-attendance-status" name="status" x-model="status" required
                                class="h-11 w-full rounded-lg border border-gray-300 bg-white px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">
                                <option value="present">
                                    Hadir
                                </option>

                                <option value="absent">
                                    Cuti
                                </option>

                                <option value="sick">
                                    Sakit
                                </option>

                                <option value="dispense">
                                    Dispen
                                </option>
                            </select>

                            @error('status')
                            <p class="mt-1.5 text-xs text-error-500">
                                {{ $message }}
                            </p>
                            @enderror

                        </div>


                        {{-- Catatan --}}
                        <div x-show="status !== 'present'" x-transition>

                            <label for="create-attendance-notes"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Catatan
                            </label>

                            <textarea id="create-attendance-notes" name="notes" rows="3" x-model="attendanceNotes"
                                placeholder="Masukkan keterangan jika diperlukan..."
                                class="w-full rounded-lg border border-gray-300 bg-transparent px-4 py-3 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">{{ old('notes') }}</textarea>

                            @error('notes')
                            <p class="mt-1.5 text-xs text-error-500">
                                {{ $message }}
                            </p>
                            @enderror

                        </div>

                    </div>


                    {{-- Footer --}}
                    <div
                        class="mt-6 flex items-center justify-end gap-3 border-t border-gray-100 pt-5 dark:border-gray-800">

                        <button type="button" @click="showUpdateAttendance = false"
                            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                            Batal
                        </button>

                        <button type="submit" :disabled="!selectedEmployee"
                            class="inline-flex items-center justify-center rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-medium text-white shadow-theme-xs transition hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50">

                            <svg class="mr-1.5" width="18" height="18" viewBox="0 0 24 24" fill="none">
                                <path d="M5 12.5L9.5 17L19 7.5" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" stroke-linejoin="round" />
                            </svg>

                            Simpan Absensi

                        </button>

                    </div>

                </form>

            </div>
        </div>
    </template>
</div>