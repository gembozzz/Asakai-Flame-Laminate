{{-- Modal edit profil --}}
@php
$inputClass = 'h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs
outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10
dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500';
$fileClass = 'focus:border-ring-brand-300 shadow-theme-xs h-11 w-full overflow-hidden rounded-lg border border-gray-300
bg-transparent text-sm text-gray-500 transition-colors file:mr-5 file:cursor-pointer file:rounded-l-lg file:border-0
file:border-r file:border-solid file:border-gray-200 file:bg-gray-50 file:py-3 file:pr-3 file:pl-3.5 file:text-sm
file:text-gray-700 hover:file:bg-gray-100 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400
dark:file:border-gray-800 dark:file:bg-white/[0.03] dark:file:text-gray-400';
$bag = $errors->updateProfile;
@endphp

<div x-data="{
        showEditProfile: @js($bag->any()),
        previewFoto: null,
        currentPhoto: @js(auth()->user()->photo ? asset('storage/' . auth()->user()->photo) : null),

        handleFotoChange(event) {
            const file = event.target.files[0];

            if (!file) {
                this.previewFoto = null;
                return;
            }

            if (!['image/jpeg', 'image/png'].includes(file.type)) {
                window.AppAlerts.notify('Format foto harus JPG, JPEG, atau PNG.', 'error');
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
            this.showEditProfile = false;
            this.previewFoto = null;
        }
    }" x-on:open-edit-profile.window="showEditProfile = true" x-on:keydown.escape.window="closeModal()">

    <template x-teleport="body">
        <div x-show="showEditProfile" x-transition.opacity
            class="fixed inset-0 z-[99999] flex items-center justify-center overflow-y-auto bg-gray-900/50 p-4"
            style="display: none; z-index: 999999;" role="dialog" aria-modal="true"
            aria-labelledby="edit-profile-title">

            <div x-show="showEditProfile" x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95" @click.outside="closeModal()"
                class="relative my-auto w-full overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900"
                style="max-width: min(100%, 32rem);">

                {{-- Header --}}
                <div
                    class="flex items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                    <div>
                        <h2 id="edit-profile-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">
                            Edit Profil
                        </h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Perbarui informasi akun Anda.
                        </p>
                    </div>

                    <button type="button" @click="closeModal()" aria-label="Tutup modal"
                        class="flex h-9 w-9 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                            <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8"
                                stroke-linecap="round" />
                        </svg>
                    </button>
                </div>

                {{-- Form --}}
                <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" data-image-upload data-enter-to-next
                    class="p-5 sm:p-6">
                    @csrf
                    @method('PUT')

                    <div class="space-y-5">

                        {{-- Nama --}}
                        <div>
                            <label for="profile-name"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Nama <span class="text-error-500">*</span>
                            </label>
                            <input id="profile-name" name="name" type="text"
                                value="{{ old('name', auth()->user()->name) }}" required autocomplete="name"
                                class="{{ $inputClass }}">
                            @if ($bag->has('name'))
                            <p class="mt-1.5 text-xs text-error-500">{{ $bag->first('name') }}</p>
                            @endif
                        </div>

                        {{-- Username --}}
                        <div>
                            <label for="profile-username"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Username <span class="text-error-500">*</span>
                            </label>
                            <input id="profile-username" name="username" type="text"
                                value="{{ old('username', auth()->user()->username) }}" required autocomplete="username"
                                class="{{ $inputClass }}">
                            @if ($bag->has('username'))
                            <p class="mt-1.5 text-xs text-error-500">{{ $bag->first('username') }}</p>
                            @endif
                        </div>

                        {{-- Email --}}
                        <div>
                            <label for="profile-email"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Email <span class="text-xs font-normal text-gray-500 dark:text-gray-400">(Opsional)</span>
                            </label>
                            <input id="profile-email" name="email" type="email"
                                value="{{ old('email', auth()->user()->email) }}" autocomplete="email"
                                class="{{ $inputClass }}">
                            @if ($bag->has('email'))
                            <p class="mt-1.5 text-xs text-error-500">{{ $bag->first('email') }}</p>
                            @endif
                        </div>

                        {{-- Foto --}}
                        <div>
                            <label for="profile-photo"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Foto Profil
                            </label>

                            <div x-show="currentPhoto && !previewFoto" x-transition class="mb-3">
                                <p class="mb-1.5 text-xs font-medium text-gray-600 dark:text-gray-400">Foto Saat Ini
                                </p>
                                <img :src="currentPhoto" alt="Foto saat ini"
                                    class="rounded-lg border border-gray-200 object-cover dark:border-gray-700"
                                    style="max-height: 160px; max-width: 160px;">
                            </div>

                            <input id="profile-photo" name="photo" type="file" accept="image/png,image/jpeg,image/webp"
                                @change="handleFotoChange($event)" class="{{ $fileClass }}">

                            <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">
                                Format JPG, JPEG, PNG, WebP. Maksimal 10 MB. Gambar akan dikecilkan otomatis. Kosongkan jika tidak diganti.
                            </p>
                            @if ($bag->has('photo'))
                            <p class="mt-1.5 text-xs text-error-500">{{ $bag->first('photo') }}</p>
                            @endif

                            <div x-show="previewFoto" x-transition class="mt-3">
                                <p class="mb-1.5 text-xs font-medium text-gray-600 dark:text-gray-400">Preview Foto
                                    Baru</p>
                                <img :src="previewFoto" alt="Preview foto"
                                    class="rounded-lg border border-gray-200 object-cover dark:border-gray-700"
                                    style="max-height: 160px; max-width: 160px;">
                            </div>
                        </div>
                    </div>

                    {{-- Footer --}}
                    <div
                        class="mt-6 flex items-center justify-end gap-3 border-t border-gray-100 pt-5 dark:border-gray-800">
                        <button type="button" @click="closeModal()"
                            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                            Batal
                        </button>
                        <button type="submit"
                            class="inline-flex items-center justify-center rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-medium text-white shadow-theme-xs transition hover:bg-brand-600">
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>