<style>
    .role-permission-grid {
        display: grid;
        flex: 1 1 0%;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        align-items: start;
        align-content: start;
        gap: .75rem;
        min-height: 0;
        overflow-y: auto;
        overscroll-behavior: contain;
    }

    .role-permission-modal-panel {
        display: flex;
        height: calc(100vh - 2rem);
        height: calc(100dvh - 2rem);
        max-height: calc(100vh - 2rem);
        max-height: calc(100dvh - 2rem);
        flex-direction: column;
        overflow: hidden;
    }

    .role-permission-modal-form,
    .role-permission-modal-section {
        display: flex;
        flex: 1 1 0%;
        flex-direction: column;
        min-height: 0;
    }

    .role-permission-card {
        display: flex;
        overflow: visible;
        flex-direction: column;
        align-self: start;
        border: 1px solid #e4e7ec;
        border-radius: .75rem;
        background: #fff;
        box-shadow: 0 1px 2px rgb(16 24 40 / 4%);
        transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease;
    }

    .role-permission-card:hover {
        transform: translateY(-1px);
        border-color: #c7d7fe;
        box-shadow: 0 6px 16px rgb(16 24 40 / 7%);
    }

    .role-permission-card-header {
        display: flex;
        min-height: 2.75rem;
        align-items: center;
        justify-content: space-between;
        gap: .5rem;
        border-top-left-radius: calc(.75rem - 1px);
        border-top-right-radius: calc(.75rem - 1px);
        border-bottom: 1px solid #eaecf0;
        background: #f9fafb;
        padding: .5rem .7rem;
    }

    .role-permission-card-title {
        overflow: hidden;
        color: #344054;
        font-size: .75rem;
        font-weight: 650;
        line-height: 1rem;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .role-permission-select-all {
        flex: 0 0 auto;
        border-radius: .4rem;
        padding: .25rem .45rem;
        color: #465fff;
        font-size: .6875rem;
        font-weight: 600;
        transition: background-color .15s ease;
    }

    .role-permission-select-all:hover {
        background: #eef4ff;
    }

    .role-permission-list {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .125rem .25rem;
        height: auto;
        max-height: none;
        opacity: 1;
        padding: .5rem;
        visibility: visible;
    }

    .role-permission-option {
        display: flex;
        min-width: 0;
        min-height: 1.8rem;
        align-items: center;
        gap: .4rem;
        border: 1px solid transparent;
        border-radius: .45rem;
        padding: .25rem .35rem;
        color: #475467;
        cursor: pointer;
        font-size: .75rem;
        line-height: 1rem;
        transition: background-color .15s ease, border-color .15s ease, color .15s ease;
    }

    .role-permission-option:hover {
        border-color: #eaecf0;
        background: #f9fafb;
        color: #1d2939;
    }

    .role-permission-option:has(input:checked) {
        border-color: #dbe5ff;
        background: #f5f8ff;
        color: #3446c5;
    }

    .role-permission-option input {
        width: .875rem;
        height: .875rem;
        flex: 0 0 .875rem;
        margin: 0;
        border-radius: .25rem;
        accent-color: #465fff;
    }

    .role-permission-option span {
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .dark .role-permission-card {
        border-color: #344054;
        background: #101828;
        box-shadow: none;
    }

    .dark .role-permission-card:hover {
        border-color: #465fff;
        box-shadow: 0 6px 16px rgb(0 0 0 / 18%);
    }

    .dark .role-permission-card-header {
        border-color: #344054;
        background: #1d2939;
    }

    .dark .role-permission-card-title {
        color: #f2f4f7;
    }

    .dark .role-permission-select-all {
        color: #9cb9ff;
    }

    .dark .role-permission-select-all:hover {
        background: rgb(70 95 255 / 14%);
    }

    .dark .role-permission-option {
        color: #d0d5dd;
    }

    .dark .role-permission-option:hover {
        border-color: #344054;
        background: #1d2939;
        color: #fff;
    }

    .dark .role-permission-option:has(input:checked) {
        border-color: #344fbd;
        background: rgb(70 95 255 / 14%);
        color: #c7d7fe;
    }

    @media (max-height: 500px) {
        .role-permission-modal-panel > div:first-child {
            padding-top: .5rem;
            padding-bottom: .5rem;
        }

        .role-permission-modal-form {
            padding-top: .5rem;
            padding-bottom: .5rem;
        }

        .role-permission-modal-form > div:first-of-type {
            margin-bottom: .5rem;
        }

        .role-permission-modal-section > div:first-child {
            margin-bottom: .5rem;
        }

        .role-permission-modal-section > div:first-child > p {
            display: none;
        }

        .role-permission-modal-form > div:last-child {
            margin-top: .5rem;
            padding-top: .5rem;
        }
    }

    @media (max-width: 1023px) {
        .role-permission-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 639px) {
        .role-permission-grid {
            grid-template-columns: minmax(0, 1fr);
        }
    }
</style>

<div x-data="{
        showUpdateRole: false,

        roleId: null,
        roleName: '',
        selectedPermissions: [],
        updateAction: '',

        openRole(data) {
            this.roleId = data.id;
            this.roleName = data.name;
            this.selectedPermissions = data.permissions || [];
            this.updateAction = data.action;

            this.showUpdateRole = true;

            this.$nextTick(() => {
                this.syncCheckboxes();
            });
        },

        syncCheckboxes() {
            document
                .querySelectorAll('#update-role-form input[name=\'permissions[]\']')
                .forEach(input => {
                    input.checked = this.selectedPermissions.includes(input.value);
                });
        },

        closeModal() {
            this.showUpdateRole = false;
            this.roleId = null;
            this.roleName = '';
            this.selectedPermissions = [];
        }
    }" x-on:open-update-role.window="openRole($event.detail)" x-on:keydown.escape.window="closeModal()">

    <template x-teleport="body">

        <div x-show="showUpdateRole" x-transition.opacity
            class="fixed inset-0 z-[99999] flex items-center justify-center overflow-hidden bg-gray-900/50 p-4"
            style="display: none; z-index: 999999;" role="dialog" aria-modal="true">

            <div x-show="showUpdateRole" x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95" @click.outside="closeModal()"
                class="role-permission-modal-panel relative w-full rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900"
                style="max-width: min(96vw, 80rem);">

                {{-- HEADER --}}
                <div
                    class="flex shrink-0 items-center justify-between border-b border-gray-100 bg-white px-5 py-4 dark:border-gray-800 dark:bg-gray-900 sm:px-6">

                    <div>
                        <h2 class="text-lg font-semibold text-gray-800 dark:text-white/90">
                            Edit Role
                        </h2>

                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Atur nama role dan hak aksesnya.
                        </p>
                    </div>

                    <button type="button" @click="closeModal()"
                        class="flex h-9 w-9 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                            <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8"
                                stroke-linecap="round" />
                        </svg>
                    </button>

                </div>


                {{-- FORM --}}
                <form id="update-role-form" method="POST" :action="updateAction" data-enter-to-next
                    class="role-permission-modal-form flex min-h-0 flex-1 flex-col p-4 sm:p-5">

                    @csrf
                    @method('PUT')


                    {{-- ROLE --}}
                    <div class="mb-4 shrink-0">

                        <label for="update-role-name"
                            class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Nama Role
                            <span class="text-error-500">*</span>
                        </label>

                        <input id="update-role-name" name="name" type="text" x-model="roleName" required
                            class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">

                    </div>


                    {{-- PERMISSION --}}
                    <div class="role-permission-modal-section flex min-h-0 flex-1 flex-col">

                        <div class="mb-3 shrink-0">

                            <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">
                                Hak Akses
                            </h3>

                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                Tentukan permission yang dimiliki role.
                            </p>

                        </div>


                        <div class="role-permission-grid pr-1">

                            @foreach ($permissionGroups as $module => $groupPermissions)

                            <div class="role-permission-card">

                                {{-- MODULE HEADER --}}
                                <div class="role-permission-card-header">
                                    <h4 class="role-permission-card-title">
                                        {{ $module }}
                                    </h4>

                                    <button type="button" class="role-permission-select-all" @click="
                                        $el.closest('.role-permission-card')
                                            .querySelectorAll('input[type=checkbox]')
                                            .forEach(cb => cb.checked = true)">
                                        Semua
                                    </button>
                                </div>

                                {{-- PERMISSION --}}
                                <div class="role-permission-list">

                                    @foreach ($groupPermissions as $permission)

                                    @if ($permissions->contains('name', $permission))

                                    <label class="role-permission-option">

                                        <input type="checkbox" name="permissions[]" value="{{ $permission }}"
                                            class="h-3 w-3 shrink-0 rounded border-gray-300 text-brand-500 focus:ring-brand-500 dark:border-gray-700 dark:bg-gray-900">

                                        <span>
                                            @if ($permission === 'dashboard.production.view')
                                                Production Realtime
                                            @elseif ($permission === 'stock-taking.summary-foam')
                                                Stock Taking
                                            @else
                                                {{ ucfirst(str_replace('-', ' ', \Illuminate\Support\Str::after($permission, '.'))) }}
                                            @endif
                                        </span>

                                    </label>

                                    @endif

                                    @endforeach

                                </div>

                            </div>

                            @endforeach

                        </div>

                    </div>


                    {{-- FOOTER --}}
                    <div
                        class="mt-4 flex shrink-0 items-center justify-end gap-3 border-t border-gray-100 pt-4 dark:border-gray-800">

                        <button type="button" @click="closeModal()"
                            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                            Batal
                        </button>

                        <button type="submit"
                            class="inline-flex items-center justify-center rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-medium text-white shadow-theme-xs transition hover:bg-brand-600">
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