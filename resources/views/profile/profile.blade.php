@extends('layouts.app')

@section('content')
<!-- Breadcrumb Start -->
<div x-data="{ pageName: `User Profile`}">
    <div class="flex flex-wrap items-center justify-between gap-3 pb-6">
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90" x-text="pageName"></h2>
        <nav>
            <ol class="flex items-center gap-1.5">
                <li>
                    <a class="inline-flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400"
                        href="{{ route('dashboard') }}">
                        Home
                        <svg class="stroke-current rtl:rotate-180" width="17" height="16" viewBox="0 0 17 16"
                            fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M6.0765 12.667L10.2432 8.50033L6.0765 4.33366" stroke="" stroke-width="1.2"
                                stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </a>
                </li>
                <li class="text-sm text-gray-800 dark:text-white/90" x-text="pageName"></li>
            </ol>
        </nav>
    </div>
</div>
<!-- Breadcrumb End -->

<div class="rounded-2xl border border-gray-200 bg-white p-5 lg:p-6 dark:border-gray-800 dark:bg-white/[0.03]">
    <h3 class="mb-5 text-lg font-semibold text-gray-800 lg:mb-7 dark:text-white/90">
        My Profile
    </h3>
    @if (session('success'))
    <div class="mb-5 rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400"
        role="status">
        {{ session('success') }}
    </div>
    @endif

    <!-- Info -->
    <div class="mb-6 rounded-2xl border border-gray-200 p-5 lg:p-6 dark:border-gray-800">
        <div class="flex flex-col gap-5 sm:flex-row xl:gap-10">
            <div class="flex-1">
                <div class="mb-6 flex flex-col gap-5 sm:flex-row xl:items-center xl:justify-between">
                    <div class="flex w-full flex-col items-start gap-6 sm:flex-row sm:items-center">
                        <div class="border-gray-20 overflow-hidden rounded-full border dark:border-gray-800">
                            <img src="{{ auth()->user()->photo ? asset('storage/' . auth()->user()->photo) : asset('images/profile/profile-1.jpg') }}"
                                class="size-20" alt="user" />
                        </div>
                        <div class="text-left">
                            <h4 class="mb-2 text-lg font-semibold text-gray-800 dark:text-white/90">
                                {{ auth()->user()->name }}
                            </h4>
                            <div class="flex items-center gap-1 sm:gap-3">
                                <p class="text-sm text-gray-500 dark:text-gray-400">
                                    Role
                                </p>
                                <div class="hidden h-3.5 w-px bg-gray-300 sm:block dark:bg-gray-700"></div>
                                <p class="text-sm font-medium text-gray-700 dark:text-gray-300">
                                    {{ $user->roles->pluck('name')->implode(', ') ?: 'No role assigned' }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
                <div
                    class="relative grid max-w-4xl grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4 xl:gap-x-11 xl:gap-y-7">
                    <div class="w-full">
                        <p class="mb-2 text-xs leading-normal text-gray-500 dark:text-gray-400">
                            First Name
                        </p>
                        <p class="text-sm font-medium text-gray-800 dark:text-white/90">
                            {{ auth()->user()->first_name }}
                        </p>
                    </div>
                    <div class="w-full">
                        <p class="mb-2 text-xs leading-normal text-gray-500 dark:text-gray-400">
                            Last Name
                        </p>
                        <p class="text-sm font-medium text-gray-800 dark:text-white/90">
                            {{ auth()->user()->last_name }}
                        </p>
                    </div>
                    <div class="w-full">
                        <p class="mb-2 text-xs leading-normal text-gray-500 dark:text-gray-400">
                            Email Address
                        </p>
                        <p class="text-sm font-medium text-gray-800 dark:text-white/90">
                            {{ auth()->user()->email }}
                        </p>
                    </div>
                    <div class="hidden xl:block"></div>
                    <div class="hidden xl:block"></div>
                </div>
            </div>
            <div>
                <button type="button" @click="$dispatch('open-edit-profile')"
                    class="shadow-theme-xs flex h-10 w-full items-center justify-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 hover:text-gray-800 lg:inline-flex lg:w-auto dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 dark:hover:bg-white/3 dark:hover:text-gray-200">
                    <svg class="fill-current" width="18" height="18" viewBox="0 0 18 18" fill="none"
                        xmlns="http://www.w3.org/2000/svg">
                        <path fill-rule="evenodd" clip-rule="evenodd"
                            d="M15.0911 2.78206C14.2125 1.90338 12.7878 1.90338 11.9092 2.78206L4.57524 10.116C4.26682 10.4244 4.0547 10.8158 3.96468 11.2426L3.31231 14.3352C3.25997 14.5833 3.33653 14.841 3.51583 15.0203C3.69512 15.1996 3.95286 15.2761 4.20096 15.2238L7.29355 14.5714C7.72031 14.4814 8.11172 14.2693 8.42013 13.9609L15.7541 6.62695C16.6327 5.74827 16.6327 4.32365 15.7541 3.44497L15.0911 2.78206ZM12.9698 3.84272C13.2627 3.54982 13.7376 3.54982 14.0305 3.84272L14.6934 4.50563C14.9863 4.79852 14.9863 5.2734 14.6934 5.56629L14.044 6.21573L12.3204 4.49215L12.9698 3.84272ZM11.2597 5.55281L5.6359 11.1766C5.53309 11.2794 5.46238 11.4099 5.43238 11.5522L5.01758 13.5185L6.98394 13.1037C7.1262 13.0737 7.25666 13.003 7.35947 12.9002L12.9833 7.27639L11.2597 5.55281Z"
                            fill="" />
                    </svg>
                    Edit
                </button>
            </div>
        </div>
    </div>

    <!-- Security -->
    <div class="mb-6 rounded-2xl border border-gray-200 p-5 lg:p-6 dark:border-gray-800">
        <h4 class="text-lg font-semibold text-gray-800 lg:mb-6 dark:text-white/90">
            Security
        </h4>
        <div>
            <div
                class="flex flex-col justify-between gap-4 border-b border-gray-200 py-4 first:pt-0 last:border-b-0 last:pb-0 sm:flex-row sm:items-end dark:border-gray-800">
                <div>
                    <span class="mb-1 block text-base font-medium text-gray-800 dark:text-white/90">Change
                        Password</span>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        Receive real-time notifications
                        and team alerts.
                    </p>
                </div>
                <div>
                    <button type="button" @click="$dispatch('open-change-password')" class=" shadow-theme-xs flex h-10 items-center justify-center gap-2 rounded-lg border
                        border-gray-300 bg-white py-2.5 pr-4 pl-3.5 text-sm font-medium text-gray-700 hover:bg-gray-50
                        hover:text-gray-800 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400
                        dark:hover:bg-white/3 dark:hover:text-gray-200">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none">
                            <path
                                d="M12.3861 5.08087L14.9182 7.61296M15.6437 3.5917L16.408 4.35603C16.8962 4.84419 16.8962 5.63564 16.408 6.1238L7.83547 14.6963C7.69039 14.8414 7.51182 14.9486 7.31554 15.0083L3.97461 16.0251L4.99141 12.6842C5.05115 12.4879 5.15829 12.3093 5.30337 12.1642L13.8759 3.5917C14.3641 3.10355 15.1555 3.10355 15.6437 3.5917Z"
                                stroke="currentColor" stroke-width="1.5" stroke-linecap="round"
                                stroke-linejoin="round" />
                        </svg>
                        Change Password
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Danger Zone -->
    <div class="mb-6 rounded-2xl border border-gray-200 p-5 lg:p-6 dark:border-gray-800">
        <h4 class="text-lg font-semibold text-gray-800 lg:mb-6 dark:text-white/90">
            Danger Zone
        </h4>
        <div>
            <div
                class="flex flex-col justify-between gap-4 border-b border-gray-200 py-4 first:pt-0 last:border-b-0 last:pb-0 sm:flex-row sm:items-end dark:border-gray-800">
                <div>
                    <span class="mb-1 block text-base font-medium text-gray-800 dark:text-white/90">Sign Out</span>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        Sign out from every active
                        session.
                    </p>
                </div>
                <div>
                    <form method="POST" action="{{ route('logout') }}" data-logout-confirmation>
                        @csrf
                        <button type="submit"
                            class="border-error-500 text-error-500 hover:bg-error-100 dark:border-error-500/15 inline-flex h-10 cursor-pointer items-center justify-center gap-2 rounded-lg border px-3.5 py-2.5 pr-4 pl-3.5 text-sm font-medium transition-all dark:hover:bg-red-500/15">
                            <svg class="fill-gray-500 group-hover:fill-gray-700 dark:group-hover:fill-gray-300"
                                width="24" height="24" viewBox="0 0 24 24" fill="none"
                                xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M15.1007 19.247C14.6865 19.247 14.3507 18.9112 14.3507 18.497L14.3507 14.245H12.8507V18.497C12.8507 19.7396 13.8581 20.747 15.1007 20.747H18.5007C19.7434 20.747 20.7507 19.7396 20.7507 18.497L20.7507 5.49609C20.7507 4.25345 19.7433 3.24609 18.5007 3.24609H15.1007C13.8581 3.24609 12.8507 4.25345 12.8507 5.49609V9.74501L14.3507 9.74501V5.49609C14.3507 5.08188 14.6865 4.74609 15.1007 4.74609L18.5007 4.74609C18.9149 4.74609 19.2507 5.08188 19.2507 5.49609L19.2507 18.497C19.2507 18.9112 18.9149 19.247 18.5007 19.247H15.1007ZM3.25073 11.9984C3.25073 12.2144 3.34204 12.4091 3.48817 12.546L8.09483 17.1556C8.38763 17.4485 8.86251 17.4487 9.15549 17.1559C9.44848 16.8631 9.44863 16.3882 9.15583 16.0952L5.81116 12.7484L16.0007 12.7484C16.4149 12.7484 16.7507 12.4127 16.7507 11.9984C16.7507 11.5842 16.4149 11.2484 16.0007 11.2484L5.81528 11.2484L9.15585 7.90554C9.44864 7.61255 9.44847 7.13767 9.15547 6.84488C8.86248 6.55209 8.3876 6.55226 8.09481 6.84525L3.52309 11.4202C3.35673 11.5577 3.25073 11.7657 3.25073 11.9984Z"
                                    fill="currentColor" />
                            </svg>
                            Sign Out
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

@include('profile.profile-edit')
@include('profile.profile-password')
@endsection