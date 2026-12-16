{{-- Modal untuk menambahkan absensi baru --}}

<div x-data="{
    showCreateAttendance: @js($errors->any() && request()->routeIs('attendance')),

    searchEmployee: '',
    selectedEmployee: null,

    attendanceDate: @js(old('attendance_date', date('Y-m-d'))),
    status: @js(old('status', 'present')),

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

    attendances: @js(
        $attendances->map(function ($attendance) {
            return [
                'employee_id' => $attendance->employee_id,
                'attendance_date' => \Carbon\Carbon::parse($attendance->attendance_date)->format('Y-m-d'),
            ];
        })->values()
    ),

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

    hasAttendance(employeeId) {
        return this.attendances.some(attendance =>
            attendance.employee_id == employeeId &&
            attendance.attendance_date === this.attendanceDate
        );
    },

    selectEmployee(employee) {
        if (this.hasAttendance(employee.id)) {
            return;
        }

        this.selectedEmployee = employee;
        this.searchEmployee = employee.employee_name;
    },

    clearEmployee() {
        this.selectedEmployee = null;
        this.searchEmployee = '';
    },

    resetForm() {
        this.searchEmployee = '';
        this.selectedEmployee = null;
        this.attendanceDate = @js(date('Y-m-d'));
        this.status = 'present';
    }
}" x-on:open-create-attendance.window="showCreateAttendance = true"
    x-on:keydown.escape.window="showCreateAttendance = false">

    <template x-teleport="body">
        <div x-show="showCreateAttendance" x-transition.opacity
            class="fixed inset-0 z-[99999] flex items-center justify-center overflow-y-auto bg-gray-900/50 p-4"
            style="display: none; z-index: 999999;" role="dialog" aria-modal="true"
            aria-labelledby="create-attendance-title">

            {{-- Modal --}}
            <div x-show="showCreateAttendance" x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95" @click.outside="showCreateAttendance = false"
                class="relative my-auto w-full overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900"
                style="max-width: min(100%, 32rem);">

                {{-- Header --}}
                <div
                    class="flex items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">

                    <div>
                        <h2 id="create-attendance-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">
                            Tambah Absensi
                        </h2>

                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Tambahkan data absensi karyawan.
                        </p>
                    </div>

                    {{-- Close --}}
                    <button type="button" @click="showCreateAttendance = false" aria-label="Tutup modal"
                        class="flex h-9 w-9 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                            <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8"
                                stroke-linecap="round" />
                        </svg>
                    </button>
                </div>


                {{-- Form --}}
                <form method="POST" action="{{ route('attendance.store') }}" class="p-5 sm:p-6" data-enter-to-next>
                    @csrf

                    <div class="space-y-5">

                        {{-- Tanggal Absensi --}}
                        <div>
                            <label for="create-attendance-date"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Tanggal Absensi
                                <span class="text-error-500">*</span>
                            </label>

                            <input id="create-attendance-date" name="attendance_date" type="date"
                                x-model="attendanceDate" value="{{ old('attendance_date', date('Y-m-d')) }}" required
                                class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-brand-500">

                            @error('attendance_date')
                            <p class="mt-1.5 text-xs text-error-500">
                                {{ $message }}
                            </p>
                            @enderror
                        </div>

                        {{-- Search Employee --}}
                        <div class="relative">

                            <label for="search-employee"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Karyawan
                                <span class="text-error-500">*</span>
                            </label>
                            {{-- Input Search --}}
                            <div class="relative group">

                                <input id="search-employee" type="text" x-model="searchEmployee"
                                    placeholder="Cari nama atau NIK karyawan..." autocomplete="off" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent
                            pl-11 pr-4 text-sm text-gray-800 shadow-theme-xs
                            outline-none transition-all duration-200
                            placeholder:text-gray-400
                            focus:border-brand-500
                            focus:ring-3 focus:ring-brand-500/10
                            dark:border-gray-700
                            dark:bg-gray-900
                            dark:text-white/90
                            dark:placeholder:text-gray-500
                            dark:focus:border-brand-500">

                                {{-- Search Icon --}}
                                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5
                        text-gray-400 transition-colors duration-200
                        group-focus-within:text-brand-500
                        dark:text-gray-500
                        dark:group-focus-within:text-brand-400">

                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" class="shrink-0">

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

                            {{-- Dropdown --}}
                            <div x-show="searchEmployee.length > 0 && !selectedEmployee" x-transition
                                class="absolute left-0 right-0 top-full z-[999] mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-800">

                                {{-- Hasil pencarian --}}
                                <template x-for="employee in filteredEmployees" :key="employee.id">
                                    <button type="button" @click="selectEmployee(employee)"
                                        :disabled="hasAttendance(employee.id)"
                                        class="flex w-full items-center gap-3 px-4 py-3 text-left transition" :class="hasAttendance(employee.id)
                                ? 'cursor-not-allowed bg-gray-50 opacity-60 dark:bg-gray-800'
                                : 'hover:bg-gray-50 dark:hover:bg-gray-800'">

                                        {{-- Foto --}}
                                        <div
                                            class="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-gray-100 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                            <span
                                                x-text="(employee.employee_name || '?').trim().split(/\s+/).slice(0, 2).map(part => part.charAt(0)).join('').toUpperCase()"></span>
                                            <template x-if="employee.employee_photo">
                                                <img :src="'{{ asset('storage') }}/' + employee.employee_photo" alt=""
                                                    class="absolute inset-0 h-full w-full object-cover"
                                                    x-on:error="$el.remove()">
                                            </template>
                                        </div>

                                        {{-- Informasi --}}
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-sm font-medium text-gray-800 dark:text-white"
                                                x-text="employee.employee_name"></p>

                                            <p class="text-xs text-gray-500 dark:text-gray-400" x-text="employee.nik">
                                            </p>
                                        </div>

                                        {{-- Status --}}
                                        <template x-if="hasAttendance(employee.id)">
                                            <span
                                                class="shrink-0 rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-500 dark:bg-gray-700 dark:text-gray-400">
                                                Sudah Absen
                                            </span>
                                        </template>

                                        <template x-if="!hasAttendance(employee.id)">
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

                            {{-- Employee terpilih --}}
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

                            <p x-show="selectedEmployee && hasAttendance(selectedEmployee.id)"
                                class="mt-1.5 text-xs text-error-500">
                                Karyawan ini sudah memiliki data absensi pada tanggal tersebut.
                            </p>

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

                            <textarea id="create-attendance-notes" name="notes" rows="3"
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

                        <button type="button" @click="showCreateAttendance = false"
                            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                            Batal
                        </button>

                        <button type="submit"
                            :disabled="!selectedEmployee || hasAttendance(selectedEmployee.id)"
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