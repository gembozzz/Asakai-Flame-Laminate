@extends('layouts.app')

@section('title', 'Backup Data')

@section('content')
<div x-data="{ pageName: `Backup Data` }">

    {{-- Judul halaman + breadcrumb --}}
    <div class="flex flex-wrap items-center justify-between gap-3 pb-6">
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90" x-text="pageName"></h2>
        <nav aria-label="Breadcrumb">
            <ol class="flex items-center gap-1.5">
                <li>
                    <a class="inline-flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400"
                        href="{{ route('dashboard') }}">
                        Home
                        <svg class="stroke-current rtl:rotate-180" width="17" height="16" viewBox="0 0 17 16"
                            fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                            <path d="M6.0765 12.667L10.2432 8.50033L6.0765 4.33366" stroke="" stroke-width="1.2"
                                stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </a>
                </li>
                <li class="text-sm text-gray-800 dark:text-white/90" x-text="pageName" aria-current="page"></li>
            </ol>
        </nav>
    </div>

    <div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">

        {{-- Header: tombol backup --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6 sm:py-5">
            <div>
                <h3 class="text-base font-medium text-gray-800 dark:text-white/90">Backup &amp; Restore</h3>
                <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                    Backup berisi database dan foto. Proses bisa memakan waktu beberapa saat.
                </p>
            </div>

            @can('backup.backup')
            <form action="{{ route('backup.run') }}" method="POST"
                x-data="{ loading: false }"
                data-confirm-title="Buat backup sekarang?"
                data-confirm-text="Database dan foto akan disimpan ke file backup."
                data-confirm-button-text="Ya, backup sekarang"
                data-confirm-icon="question"
                data-confirm-color="#465fff"
                @submit="if ($event.target.dataset.submissionPending === 'true') loading = true">
                @csrf
                <button type="submit" :disabled="loading"
                    class="inline-flex items-center gap-2 rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-60">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"
                        :class="loading ? 'animate-spin' : ''">
                        <path d="M20 11a8 8 0 0 0-14.9-3M4 4v4h4M4 13a8 8 0 0 0 14.9 3M20 20v-4h-4"
                            stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span x-show="!loading">Backup Sekarang</span>
                    <span x-show="loading" x-cloak>Memproses...</span>
                </button>
            </form>
            @endcan
        </div>

        <div class="space-y-5 border-t border-gray-100 p-5 dark:border-gray-800 sm:p-6">

            {{-- Notifikasi --}}
            @if (session('status'))
            <div class="rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400"
                role="status">
                {{ session('status') }}
            </div>
            @endif

            @if (session('error'))
            <div class="rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400"
                role="alert">
                {{ session('error') }}
            </div>
            @endif

            {{-- Daftar backup --}}
            <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-800">
                <div class="custom-scrollbar max-w-full overflow-x-auto">
                    <table class="w-full min-w-[42rem] text-left">
                        <thead>
                            <tr class="border-b border-gray-100 dark:border-gray-800">
                                <th scope="col"
                                    class="px-5 py-3 text-theme-xs font-medium text-gray-500 dark:text-gray-400 sm:px-6">
                                    Nama File
                                </th>
                                <th scope="col"
                                    class="px-5 py-3 text-theme-xs font-medium text-gray-500 dark:text-gray-400 sm:px-6">
                                    Ukuran (MB)
                                </th>
                                <th scope="col"
                                    class="px-5 py-3 text-theme-xs font-medium text-gray-500 dark:text-gray-400 sm:px-6">
                                    Tanggal (WIB)
                                </th>
                                <th scope="col"
                                    class="px-5 py-3 text-theme-xs font-medium text-gray-500 dark:text-gray-400 sm:px-6">
                                    Aksi
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($backups as $backup)
                            <tr class="border-b border-gray-100 last:border-0 dark:border-gray-800">
                                <td
                                    class="max-w-sm break-all px-5 py-4 text-theme-sm font-medium text-gray-800 dark:text-white/90 sm:px-6">
                                    {{ $backup['name'] }}
                                </td>
                                <td
                                    class="whitespace-nowrap px-5 py-4 text-theme-sm text-gray-500 dark:text-gray-400 sm:px-6">
                                    {{ $backup['size'] }}
                                </td>
                                <td
                                    class="whitespace-nowrap px-5 py-4 text-theme-sm text-gray-500 dark:text-gray-400 sm:px-6">
                                    {{ $backup['date']->timezone('Asia/Jakarta')->format('d M Y H:i') }}
                                </td>
                                <td class="px-5 py-4 sm:px-6">
                                    <div class="flex flex-nowrap items-center gap-2">
                                        @can('backup.restore')
                                        <form action="{{ route('backup.restore', $backup['name']) }}" method="POST"
                                           class="shrink-0"
                                            x-data="{ loading: false }"
                                            data-confirm-title="Restore backup?"
                                            data-confirm-text="{{ 'Restore dari ' . $backup['name'] . '? Data dan foto saat ini akan ditimpa.' }}"
                                            data-confirm-button-text="Ya, restore"
                                            data-confirm-icon="warning"
                                            data-confirm-color="#465fff"
                                            @submit="if ($event.target.dataset.submissionPending === 'true') loading = true">
                                            @csrf
                                            <button type="submit" :disabled="loading"
                                                class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium text-white transition disabled:cursor-not-allowed disabled:opacity-60">
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                                    aria-hidden="true" :class="loading ? 'animate-spin' : ''">
                                                    <path d="M4 4v5h5M4.6 9A8 8 0 1 1 4 12" stroke="#ffffff"
                                                        stroke-width="1.8" stroke-linecap="round"
                                                        stroke-linejoin="round" />
                                                </svg>
                                                <span x-show="!loading">Restore</span>
                                                <span x-show="loading" x-cloak>Memproses...</span>
                                            </button>
                                        </form>
                                        @endcan
                                        @can('backup.delete')
                                        <form action="{{ route('backup.destroy', $backup['name']) }}" method="POST"
                                            class="shrink-0">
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
                                                Hapus
                                            </button>
                                        </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="4" class="px-5 py-10 text-center sm:px-6">
                                    <p class="text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Belum ada backup.
                                    </p>
                                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                        Klik Backup Sekarang untuk membuat backup pertama.
                                    </p>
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
@endsection