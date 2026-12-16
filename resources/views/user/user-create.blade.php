{{-- Modal untuk menambahkan user baru --}}
<div x-data="{
        showCreateUser: @js($errors->any() && request()->routeIs('user')),
        previewFoto: null,

        handlePhotoChange(event) {
            const file = event.target.files[0];

            if (!file) {
                this.previewFoto = null;
                return;
            }

            if (!file.type.startsWith('image/')) {
                window.AppAlerts.notify('File harus berupa gambar.', 'error');
                event.target.value = '';
                this.previewFoto = null;
                return;
            }

            if (file.size > 10 * 1024 * 1024) {
                window.AppAlerts.notify('Ukuran foto maksimal 10 MB.', 'error');
                event.target.value = '';
                this.previewFoto = null;
                return;
            }

            this.previewFoto = URL.createObjectURL(file);
        },

        closeModal() {
            this.showCreateUser = false;
            this.previewFoto = null;
        }
    }" x-on:open-create-user.window="showCreateUser = true" x-on:keydown.escape.window="closeModal()">

    <template x-teleport="body">
        <div x-show="showCreateUser" x-transition.opacity
            class="fixed inset-0 z-[99999] flex items-center justify-center overflow-y-auto bg-gray-900/50 p-4"
            style="display: none; z-index: 999999;" role="dialog" aria-modal="true" aria-labelledby="create-user-title">
            {{-- Modal --}}
            <div x-show="showCreateUser" x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95" @click.outside="showCreateUser = false"
                class="relative my-auto flex max-h-[calc(100dvh-2rem)] w-full flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900"
                style="max-width: min(100%, 48rem);">

                {{-- Modal Header --}}
                <div
                    class="flex shrink-0 items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                    <div>
                        <h2 id="create-user-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">
                            Tambah User
                        </h2>

                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Tambahkan akun pengguna baru ke dalam sistem.
                        </p>
                    </div>

                    {{-- Close Button --}}
                    <button type="button" @click="closeModal()" aria-label="Tutup modal"
                        class="flex h-9 w-9 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8"
                                stroke-linecap="round" />
                        </svg>
                    </button>
                </div>

                {{-- Form --}}
                <form method="POST" action="{{ route('user.store') }}" enctype="multipart/form-data" class="min-h-0 flex-1 overflow-y-auto p-5 sm:p-6" data-image-upload data-enter-to-next>
                    @csrf

                    <div class="grid grid-cols-1 items-start gap-5 sm:grid-cols-2">

                        {{-- KOLOM KIRI --}}
                        <div class="flex flex-col gap-5">

                            {{-- Nama --}}
                            <div>
                                <label for="create-name"
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Nama
                                    <span class="text-error-500">*</span>
                                </label>

                                <input id="create-name" name="name" type="text" value="{{ old('name') }}" required
                                    autocomplete="name" placeholder="Masukkan nama lengkap"
                                    class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                @error('name')
                                <p class="mt-1.5 text-xs text-error-500">
                                    {{ $message }}
                                </p>
                                @enderror
                            </div>

                            {{-- Username --}}
                            <div>
                                <label for="create-username"
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Username
                                    <span class="text-error-500">*</span>
                                </label>

                                <input id="create-username" name="username" type="text" value="{{ old('username') }}"
                                    required autocomplete="username" placeholder="Masukkan username"
                                    class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                @error('username')
                                <p class="mt-1.5 text-xs text-error-500">
                                    {{ $message }}
                                </p>
                                @enderror
                            </div>

                            {{-- NIP --}}
                            <div>
                                <label for="create-nip"
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    NIP
                                    <span class="text-error-500">*</span>
                                </label>

                                <input id="create-nip" name="nip" type="text" value="{{ old('nip') }}" required
                                    autocomplete="off" placeholder="Masukkan NIP"
                                    class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                @error('nip')
                                <p class="mt-1.5 text-xs text-error-500">
                                    {{ $message }}
                                </p>
                                @enderror
                            </div>

                            {{-- FOTO --}}
                            <div>
                                <label for="create-user-photo"
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Foto Profil
                                </label>

                                <input id="create-user-photo" name="photo" type="file" accept="image/png,image/jpeg,image/webp"
                                    @change="handlePhotoChange($event)"
                                    class="focus:border-ring-brand-300 shadow-theme-xs h-11 w-full overflow-hidden rounded-lg border border-gray-300 bg-transparent text-sm text-gray-500 transition-colors file:mr-5 file:cursor-pointer file:rounded-l-lg file:border-0 file:border-r file:border-solid file:border-gray-200 file:bg-gray-50 file:py-3 file:pr-3 file:pl-3.5 file:text-sm file:text-gray-700 placeholder:text-gray-400 hover:file:bg-gray-100 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400 dark:file:border-gray-800 dark:file:bg-white/[0.03] dark:file:text-gray-400">

                                <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">
                                    Format JPG, JPEG, PNG, WebP. Maksimal 10 MB. Gambar akan dikecilkan otomatis.
                                </p>

                                @error('photo')
                                <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                                @enderror

                                <div x-show="previewFoto" x-transition class="mt-3">
                                    <p class="mb-1.5 text-xs font-medium text-gray-600 dark:text-gray-400">Preview Foto
                                    </p>
                                    <img :src="previewFoto" alt="Preview foto"
                                        class="rounded-lg border border-gray-200 object-cover dark:border-gray-700"
                                        style="max-height: 200px; max-width: 200px;">
                                </div>
                            </div>

                        </div>

                        {{-- KOLOM KANAN --}}
                        <div class="flex flex-col gap-5">

                            {{-- Email --}}
                            <div>
                                <label for="create-email"
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Email
                                    <span class="text-xs font-normal text-gray-500 dark:text-gray-400">(Opsional)</span>
                                </label>

                                <input id="create-email" name="email" type="email" value="{{ old('email') }}"
                                    autocomplete="email" placeholder="contoh@email.com"
                                    class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">

                                @error('email')
                                <p class="mt-1.5 text-xs text-error-500">
                                    {{ $message }}
                                </p>
                                @enderror
                            </div>

                            {{-- Password --}}
                            <div>
                                <label for="create-password"
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Password <span class="text-error-500">*</span>
                                </label>
                                <input id="create-password" name="password" type="password" required
                                    autocomplete="new-password" placeholder="Masukkan password"
                                    class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">
                                @error('password')
                                <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Konfirmasi Password --}}
                            <div>
                                <label for="create-password-confirmation"
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Konfirmasi Password <span class="text-error-500">*</span>
                                </label>
                                <input id="create-password-confirmation" name="password_confirmation" type="password"
                                    required autocomplete="new-password" placeholder="Ulangi password"
                                    class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500">
                            </div>

                            {{-- Role --}}
                            <div>
                                <label for="create-role"
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Role
                                    <span class="text-error-500">*</span>
                                </label>

                                <select id="create-role" name="role" required
                                    class="h-11 w-full rounded-lg border border-gray-300 bg-white px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">

                                    <option value="">
                                        -- Pilih Role --
                                    </option>

                                    @foreach ($roles as $role)

                                    <option value="{{ $role->name }}" @selected(old('role')===$role->name)
                                        >
                                        {{ $role->name }}
                                    </option>

                                    @endforeach

                                </select>

                                @error('role')
                                <p class="mt-1.5 text-xs text-error-500">
                                    {{ $message }}
                                </p>
                                @enderror
                            </div>

                        </div>

                    </div>

                    {{-- Footer --}}
                    <div
                        class="sticky bottom-0 mt-6 flex items-center justify-end gap-3 border-t border-gray-100 bg-white pt-5 dark:border-gray-800 dark:bg-gray-900">

                        <button type="button" @click="showCreateUser = false"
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

                            Simpan User
                        </button>

                    </div>

                </form>

            </div>
        </div>
    </template>
</div>