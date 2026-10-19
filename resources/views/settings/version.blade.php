@extends('layouts.app')

@section('title', 'Version | Asakai Flame Laminate')

@section('content')
<div x-data="{ pageName: 'Version' }">
    <div class="flex flex-wrap items-center justify-between gap-3 pb-6">
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Version</h2>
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
                <li class="text-sm text-gray-800 dark:text-white/90" aria-current="page">Version</li>
            </ol>
        </nav>
    </div>

    <div class="space-y-5">
        <section class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
            <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                <h3 class="text-base font-medium text-gray-800 dark:text-white/90">Versi saat ini</h3>
            </div>
            <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 sm:p-6">
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Nomor versi</p>
                    <p class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $version['number'] }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Tanggal rilis</p>
                    <p class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $version['release_date'] }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Environment</p>
                    <p class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ config('app.env') }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Terakhir diperbarui</p>
                    <p class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $version['updated_at'] }}</p>
                </div>
            </div>
        </section>

        @can('version.view')
        <section class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
            <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                <h3 class="text-base font-medium text-gray-800 dark:text-white/90">Riwayat versi</h3>
            </div>
            <div class="p-5 sm:p-6">
                <article class="relative border-l border-gray-200 pl-5 dark:border-gray-700">
                    <span class="absolute -left-1.5 top-1 h-3 w-3 rounded-full bg-brand-500"></span>
                    <h4 class="font-semibold text-gray-800 dark:text-white/90">v1.0.0</h4>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">18 Oktober 2026</p>
                    <ul class="mt-4 space-y-3">
                        <li class="flex flex-wrap items-start gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <span class="version-badge version-badge-feature">Fitur baru</span>
                            <span>Dashboard dengan slide Ringkasan, Safety, Quality Internal, Quality External,
                                Production, dan Morality.</span>
                        </li>
                        <li class="flex flex-wrap items-start gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <span class="version-badge version-badge-feature">Fitur baru</span>
                            <span>Card Downtime di slide Production.</span>
                        </li>
                        <li class="flex flex-wrap items-start gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <span class="version-badge version-badge-feature">Fitur baru</span>
                            <span>Halaman Version.</span>
                        </li>
                    </ul>
                </article>
            </div>
        </section>
        @endcan

        <section class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
            <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                <h3 class="text-base font-medium text-gray-800 dark:text-white/90">Identitas aplikasi</h3>
            </div>
            <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 sm:p-6">
                <div class="sm:col-span-2">
                    <p class="text-xs text-gray-500 dark:text-gray-400">Logo</p>
                    <img class="mt-2 h-12 w-auto object-contain" src="{{ asset('assets/src/images/logo/inoac.png') }}"
                        alt="Logo INOAC">
                </div>
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Nama aplikasi</p>
                    <p class="mt-1 font-semibold text-gray-800 dark:text-white/90">Asakai Flame Laminate</p>
                </div>
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Nama perusahaan</p>
                    <p class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $version['company'] }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Pengembang</p>
                    <p class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $version['developer'] }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Kontak support</p>
                    <p class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $version['support_contact'] }}</p>
                </div>
                <div class="sm:col-span-2">
                    <p class="text-xs text-gray-500 dark:text-gray-400">Copyright</p>
                    <p class="mt-1 font-semibold text-gray-800 dark:text-white/90">
                        &copy; {{ now()->year }} Asakai Flame Laminate
                    </p>
                </div>
            </div>
        </section>

        @if (isset($systemInfo))
        @can('version.view')
        <section class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
            <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
                <h3 class="text-base font-medium text-gray-800 dark:text-white/90">Info sistem</h3>
            </div>
            <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 sm:p-6">
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Versi Laravel</p>
                    <p class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $systemInfo['laravel'] }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Versi PHP</p>
                    <p class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $systemInfo['php'] }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Database</p>
                    <p class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $systemInfo['database'] }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Environment</p>
                    <p class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $systemInfo['environment'] }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Timezone aplikasi</p>
                    <p class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $systemInfo['timezone'] }}</p>
                </div>
            </div>
        </section>
        @endcan
        @endif
    </div>
</div>
@endsection