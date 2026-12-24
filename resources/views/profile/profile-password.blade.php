{{-- Modal ganti password --}}
@php
$inputClass = 'h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs
outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10
dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-gray-500 dark:focus:border-brand-500';
$bag = $errors->updatePassword;
@endphp

<div x-data="{
        showChangePassword: @js($bag->any()),

        closeModal() {
            this.showChangePassword = false;
            this.$refs.passwordForm.reset();
        }
    }" x-on:open-change-password.window="showChangePassword = true" x-on:keydown.escape.window="closeModal()">

    <template x-teleport="body">
        <div x-show="showChangePassword" x-transition.opacity
            class="fixed inset-0 z-[99999] flex items-center justify-center overflow-y-auto bg-gray-900/50 p-4"
            style="display: none; z-index: 999999;" role="dialog" aria-modal="true"
            aria-labelledby="change-password-title">

            <div x-show="showChangePassword" x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95" @click.outside="closeModal()"
                class="relative my-auto w-full overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900"
                style="max-width: min(100%, 28rem);">

                {{-- Header --}}
                <div
                    class="flex items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                    <div>
                        <h2 id="change-password-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">
                            Ganti Password
                        </h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Gunakan password yang kuat dan unik.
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
                <form x-ref="passwordForm" method="POST" action="{{ route('profile.password') }}" class="p-5 sm:p-6" data-enter-to-next>
                    @csrf
                    @method('PUT')

                    <div class="space-y-5">

                        {{-- Password saat ini --}}
                        <div>
                            <label for="current-password"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Password Saat Ini <span class="text-error-500">*</span>
                            </label>
                            <input id="current-password" name="current_password" type="password" required
                                autocomplete="current-password" placeholder="Masukkan password saat ini"
                                class="{{ $inputClass }}">
                            @if ($bag->has('current_password'))
                            <p class="mt-1.5 text-xs text-error-500">{{ $bag->first('current_password') }}</p>
                            @endif
                        </div>

                        {{-- Password baru --}}
                        <div>
                            <label for="new-password"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Password Baru <span class="text-error-500">*</span>
                            </label>
                            <input id="new-password" name="password" type="password" required minlength="5"
                                autocomplete="new-password" placeholder="Minimal 5 karakter" class="{{ $inputClass }}">
                            @if ($bag->has('password'))
                            <p class="mt-1.5 text-xs text-error-500">{{ $bag->first('password') }}</p>
                            @endif
                        </div>

                        {{-- Konfirmasi --}}
                        <div>
                            <label for="new-password-confirmation"
                                class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Konfirmasi Password Baru <span class="text-error-500">*</span>
                            </label>
                            <input id="new-password-confirmation" name="password_confirmation" type="password" required minlength="5"
                                autocomplete="new-password" placeholder="Ulangi password baru"
                                class="{{ $inputClass }}">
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
                            Simpan Password
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>