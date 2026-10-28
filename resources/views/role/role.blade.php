@extends('layouts.app')

@section('title', 'Role & Permission | Asakai Flame Laminate')

@section('content')

<div class="space-y-5 sm:space-y-6">

    {{-- BREADCRUMB --}}
    <div x-data="{ pageName: 'Role & Permission' }">
        <div class="flex flex-wrap items-center justify-between gap-3 pb-6">

            <div>
                <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90" x-text="pageName">
                </h2>
            </div>

            <nav>
                <ol class="flex items-center gap-1.5">

                    <li>
                        <a class="inline-flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400"
                            href="{{ route('dashboard') }}">
                            Home

                            <svg class="stroke-current rtl:rotate-180" width="17" height="16" viewBox="0 0 17 16"
                                fill="none">
                                <path d="M6.0765 12.667L10.2432 8.50033L6.0765 4.33366" stroke="" stroke-width="1.2"
                                    stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </a>
                    </li>

                    <li class="text-sm text-gray-800 dark:text-white/90">
                        Role & Permission
                    </li>

                </ol>
            </nav>

        </div>
    </div>


    {{-- CARD --}}
    <div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">

        {{-- HEADER --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6 sm:py-5">

            <div>
                <h3 class="text-base font-medium text-gray-800 dark:text-white/90">
                    Daftar Role
                </h3>

                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Kelola role dan hak akses pengguna sistem.
                </p>
            </div>

            @can('role.create')
            <button type="button" @click="$dispatch('open-create-role')"
                class="inline-flex items-center gap-2 rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-600">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
                    <path d="M12 5v14m-7-7h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                </svg>
                Tambah Role
            </button>
            @endcan

        </div>


        {{-- CONTENT --}}
        <div class="border-t border-gray-100 p-5 dark:border-gray-800 sm:p-6">

            {{-- SUCCESS --}}
            @if (session('success'))
            <div class="mb-4 rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400"
                role="status">
                {{ session('success') }}
            </div>
            @endif


            {{-- ERROR --}}
            @if (session('error'))
            <div class="mb-4 rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400"
                role="alert">
                {{ session('error') }}
            </div>
            @endif


            {{-- TABLE --}}
            <div
                class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">

                <div class="custom-scrollbar max-w-full overflow-x-auto">

                    <table class="w-full min-w-[700px]" data-datatable data-datatable-filterable>

                        <thead>
                            <tr class="border-b border-gray-100 dark:border-gray-800">

                                <th class="px-5 py-3 text-left sm:px-6">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        No.
                                    </p>
                                </th>

                                <th data-filterable class="px-5 py-3 text-left sm:px-6">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Role
                                    </p>
                                </th>

                                <th data-filterable class="px-5 py-3 text-left sm:px-6">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Permission
                                    </p>
                                </th>

                                <th data-filterable class="px-5 py-3 text-left sm:px-6">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Guard
                                    </p>
                                </th>

                                <th class="px-5 py-3 text-left sm:px-6">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Action
                                    </p>
                                </th>

                            </tr>
                        </thead>


                        <tbody>
                            @forelse ($roles as $role)
                            <tr class="border-b border-gray-100 dark:border-gray-800">

                                {{-- Nomor --}}
                                <td class="px-5 py-4 sm:px-6">

                                    <span
                                        class="inline-flex rounded-full bg-success-50 px-2.5 py-1 text-xs font-medium text-success-700 dark:bg-success-500/10 dark:text-success-400">
                                        {{ $loop->iteration }}
                                        No.
                                    </span>

                                </td>

                                {{-- ROLE --}}
                                <td class="px-5 py-4 sm:px-6">
                                    <div class="flex items-center gap-3">
                                        <div
                                            class="flex h-10 w-10 items-center justify-center rounded-full bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                                                <path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM4 21a8 8 0 0 1 16 0"
                                                    stroke="currentColor" stroke-width="1.7" stroke-linecap="round" />
                                            </svg>
                                        </div>

                                        <div>
                                            <span
                                                class="text-theme-sm block font-medium text-gray-800 dark:text-white/90">
                                                {{ $role->name }}
                                            </span>
                                        </div>

                                    </div>
                                </td>

                                {{-- PERMISSION --}}
                                <td class="px-5 py-4 sm:px-6">

                                    <span
                                        class="inline-flex rounded-full bg-success-50 px-2.5 py-1 text-xs font-medium text-success-700 dark:bg-success-500/10 dark:text-success-400">
                                        {{ $role->permissions->count() }}
                                        permission
                                    </span>

                                </td>


                                {{-- GUARD --}}
                                <td class="px-5 py-4 sm:px-6">

                                    <span
                                        class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                        {{ $role->guard_name }}
                                    </span>

                                </td>


                                {{-- ACTION --}}
                                <td class="px-5 py-4 sm:px-6">

                                    <div class="flex items-center gap-2">
                                        @can('role.edit')
                                        {{-- EDIT --}}
                                        @php
                                        $editPayloadJson = json_encode([
                                        'id' => $role->id,
                                        'name' => $role->name,
                                        'permissions' => $role->permissions->pluck('name')->values()->toArray(),
                                        'action' => route('role.update', $role->id),
                                        ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP);
                                        @endphp
                                        <button type="button" data-datatable-edit-event="open-update-role"
                                            data-datatable-edit-payload="{{ $editPayloadJson }}"
                                            class="bg-warning-500 shadow-theme-xs hover:bg-warning-600 inline-flex items-center gap-2 rounded-lg px-2.5 py-2 text-sm font-medium text-white transition">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                                xmlns="http://www.w3.org/2000/svg">
                                                <path fill-rule="evenodd" clip-rule="evenodd"
                                                    d="M19.3028 3.7801C18.4241 2.90142 16.9995 2.90142 16.1208 3.7801L14.3498 5.5511C14.3442 5.55633 14.3387 5.56166 14.3333 5.5671C14.3279 5.57253 14.3225 5.57803 14.3173 5.58359L5.83373 14.0672C5.57259 14.3283 5.37974 14.6497 5.27221 15.003L4.05205 19.0121C3.9714 19.2771 4.04336 19.565 4.23922 19.7608C4.43508 19.9567 4.72294 20.0287 4.98792 19.948L8.99703 18.7279C9.35035 18.6203 9.67176 18.4275 9.93291 18.1663L20.22 7.87928C21.0986 7.0006 21.0986 5.57598 20.22 4.6973L19.3028 3.7801ZM14.8639 7.15833L6.89439 15.1278C6.80735 15.2149 6.74306 15.322 6.70722 15.4398L5.8965 18.1036L8.56029 17.2928C8.67806 17.257 8.7852 17.1927 8.87225 17.1057L16.8417 9.13619L14.8639 7.15833ZM17.9024 8.07553L19.1593 6.81862C19.4522 6.52572 19.4522 6.05085 19.1593 5.75796L18.2421 4.84076C17.9492 4.54787 17.4743 4.54787 17.1814 4.84076L15.9245 6.09767L17.9024 8.07553Z"
                                                    fill="#ffffff" />
                                            </svg>
                                        </button>
                                        @endcan

                                        @can('role.delete')
                                        {{-- DELETE --}}
                                        <form action="{{ route('role.destroy', $role->id) }}" method="POST"
                                            class="inline-block">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                class="bg-error-500 shadow-theme-xs hover:bg-error-600 inline-flex items-center gap-2 rounded-lg px-2.5 py-2 text-sm font-medium text-white transition">
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                                    xmlns="http://www.w3.org/2000/svg">
                                                    <path
                                                        d="M14.7223 12.7585C14.7426 12.3448 14.4237 11.9929 14.01 11.9726C13.5963 11.9522 13.2444 12.2711 13.2241 12.6848L12.9999 17.2415C12.9796 17.6552 13.2985 18.0071 13.7122 18.0274C14.1259 18.0478 14.4778 17.7289 14.4981 17.3152L14.7223 12.7585Z"
                                                        fill="#ffffff" />
                                                    <path
                                                        d="M9.98802 11.9726C9.5743 11.9929 9.25542 12.3448 9.27577 12.7585L9.49993 17.3152C9.52028 17.7289 9.87216 18.0478 10.2859 18.0274C10.6996 18.0071 11.0185 17.6552 10.9981 17.2415L10.774 12.6848C10.7536 12.2711 10.4017 11.9522 9.98802 11.9726Z"
                                                        fill="#ffffff" />
                                                    <path fill-rule="evenodd" clip-rule="evenodd"
                                                        d="M10.249 2C9.00638 2 7.99902 3.00736 7.99902 4.25V5H5.5C4.25736 5 3.25 6.00736 3.25 7.25C3.25 8.28958 3.95503 9.16449 4.91303 9.42267L5.54076 19.8848C5.61205 21.0729 6.59642 22 7.78672 22H16.2113C17.4016 22 18.386 21.0729 18.4573 19.8848L19.085 9.42267C20.043 9.16449 20.748 8.28958 20.748 7.25C20.748 6.00736 19.7407 5 18.498 5H15.999V4.25C15.999 3.00736 14.9917 2 13.749 2H10.249ZM14.499 5V4.25C14.499 3.83579 14.1632 3.5 13.749 3.5H10.249C9.83481 3.5 9.49902 3.83579 9.49902 4.25V5H14.499ZM5.5 6.5C5.08579 6.5 4.75 6.83579 4.75 7.25C4.75 7.66421 5.08579 8 5.5 8H18.498C18.9123 8 19.248 7.66421 19.248 7.25C19.248 6.83579 18.9123 6.5 18.498 6.5H5.5ZM6.42037 9.5H17.5777L16.96 19.7949C16.9362 20.191 16.6081 20.5 16.2113 20.5H7.78672C7.38995 20.5 7.06183 20.191 7.03807 19.7949L6.42037 9.5Z"
                                                        fill="#ffffff" />
                                                </svg>

                                            </button>
                                        </form>
                                        @endcan
                                    </div>

                                </td>

                            </tr>

                            @empty

                            <tr data-datatable-empty-state>
                                <td colspan="4" class="px-5 py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                                    Belum ada role.
                                </td>
                            </tr>

                            @endforelse

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

    </div>

</div>


{{-- MODAL CREATE --}}
@include('role.role-create')


{{-- MODAL EDIT --}}
@include('role.role-edit')

@endsection