<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script>
        (function () {
            var root = document.documentElement;
            var orientation = window.matchMedia('(orientation: landscape)');
            var pointer = window.matchMedia('(pointer: coarse)');

            function applyTabletMode() {
                var shortSide = Math.min(screen.width, screen.height);
                var longSide = Math.max(screen.width, screen.height);
                var tabletLandscape = pointer.matches &&
                    shortSide >= 600 &&
                    longSide <= 1500 &&
                    orientation.matches;

                @if (request()->routeIs('dashboard', 'dashboard.production.realtime'))
                    if (tabletLandscape && window.self === window.top) {
                        window.location.replace(@json(route('kiosk')));
                        return;
                    }
                @endif

                if (tabletLandscape) {
                    root.setAttribute('data-tablet-landscape', 'true');
                } else {
                    root.removeAttribute('data-tablet-landscape');
                }
            }

            function listenForChange(query) {
                if (query.addEventListener) {
                    query.addEventListener('change', applyTabletMode);
                } else if (query.addListener) {
                    query.addListener(applyTabletMode);
                }
            }

            applyTabletMode();
            listenForChange(orientation);
            listenForChange(pointer);
            window.addEventListener('resize', applyTabletMode);
            window.addEventListener('orientationchange', function () {
                window.requestAnimationFrame(applyTabletMode);
            });
        })();
    </script>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta http-equiv="X-UA-Compatible" content="ie=edge" />
    @hasSection('title')
    <title>@yield('title') | Smartflame</title>
    @else
    <title>Smartflame</title>
    @endif
    <link rel="icon" href="{{ asset('assets/src/images/logo/inoac.png') }}">
    <link href="{{ asset('assets/style.css') }}" rel="stylesheet">
    @vite(['resources/css/app.css'])
    @stack('styles')
    @if (request()->routeIs('internal-reject', 'outflow-defect'))
    @vite(['resources/css/quality-form-modal.css'])
    @endif
    <style>
        @layer utilities {
            .text-red-800 {
                color: #991b1b;
            }
        }

        .profile-schedule-mode-submenu {
            position: absolute;
            top: 0;
            right: calc(100% + 1.25rem);
            left: auto;
            z-index: 1;
        }

        @media (max-width: 767px) {
            .profile-schedule-mode-submenu {
                position: relative;
                top: auto;
                left: auto;
                right: auto;
                width: 100%;
                margin-top: .5rem;
            }
        }

        /* Mode layar penuh: sidebar disembunyikan total, bukan di-minimize */
        .fs-mode .sidebar {
            display: none !important;
        }

        .fs-mode .fs-hide {
            display: none !important;
        }

        .dashboard-content-area {
            overflow-y: hidden;
        }

        .dashboard-content-area>main {
            display: flex;
            flex: 1;
            min-height: 0;
            overflow: hidden;
        }

        .dashboard-main-content {
            display: flex;
            flex: 1;
            flex-direction: column;
            min-height: 0;
        }

        .header-clock {
            display: none;
            align-items: center;
            gap: .7rem;
            min-width: 0;
            margin-left: .75rem;
            padding: .45rem .8rem;
            border: 1px solid #dbeafe;
            border-radius: .85rem;
            background: linear-gradient(135deg, #eff6ff, #fff 72%);
            box-shadow: 0 4px 12px rgba(37, 99, 235, .08);
            color: #1e3a8a;
            line-height: 1.15;
        }

        .header-clock-icon {
            display: grid;
            flex: 0 0 2.25rem;
            width: 2.25rem;
            height: 2.25rem;
            place-items: center;
            border-radius: .7rem;
            background: #dbeafe;
            color: #2563eb;
        }

        .header-clock-date {
            overflow: hidden;
            font-size: .7rem;
            font-weight: 600;
            text-overflow: ellipsis;
            text-transform: capitalize;
            white-space: nowrap;
        }

        .header-clock-time {
            margin-top: .15rem;
            font-size: .95rem;
            font-variant-numeric: tabular-nums;
            font-weight: 700;
            letter-spacing: .04em;
        }

        .dark .header-clock {
            border-color: #1d4ed8;
            background: linear-gradient(135deg, #172554, #111827 75%);
            color: #dbeafe;
            box-shadow: 0 4px 12px rgba(0, 0, 0, .2);
        }

        .dark .header-clock-icon {
            background: #1e3a8a;
            color: #bfdbfe;
        }

        @media (min-width: 1280px) {
            .header-clock {
                display: flex;
            }
        }

        .swal2-popup.delete-confirm-popup {
            border-radius: 1.25rem;
            padding: 1.75rem;
        }

        .dark .swal2-popup.delete-confirm-popup {
            background: #101828;
            color: #f2f4f7;
        }

        .dark .delete-confirm-popup .swal2-title,
        .dark .delete-confirm-popup .swal2-html-container {
            color: #f2f4f7;
        }

        .delete-confirm-popup .swal2-actions {
            gap: .65rem;
        }

        .delete-confirm-popup .swal2-styled {
            border-radius: .65rem;
            padding: .7rem 1.1rem;
            font-weight: 600;
        }

        .swal2-container {
            z-index: 1000002 !important;
        }

        .flatpickr-calendar {
            z-index: 1000001 !important;
        }

        button[aria-label^="Tutup"]:not([aria-label="Tutup menu"]):not([aria-label^="Tutup notifikasi"]),
        button[title="Tutup"] {
            display: inline-flex;
            width: 44px;
            height: 44px;
            flex: 0 0 44px;
            align-items: center;
            justify-content: center;
            padding: 0;
            border: 0;
            border-radius: 50%;
            background: #f2f4f7;
            color: #475467;
            font-size: 22px;
            line-height: 1;
            cursor: pointer;
            transition: transform 0.3s ease;
        }

        button[aria-label^="Tutup"]:not([aria-label="Tutup menu"]):not([aria-label^="Tutup notifikasi"]):hover,
        button[title="Tutup"]:hover {
            transform: rotate(90deg);
        }

        .dark button[aria-label^="Tutup"]:not([aria-label="Tutup menu"]):not([aria-label^="Tutup notifikasi"]),
        .dark button[title="Tutup"] {
            background: #1d2939;
            color: #98a2b3;
        }

        .dark button[aria-label^="Tutup"]:not([aria-label="Tutup menu"]):not([aria-label^="Tutup notifikasi"]):hover,
        .dark button[title="Tutup"]:hover {
            background: #344054;
            color: #f2f4f7;
        }

        @media (prefers-reduced-motion: reduce) {

            button[aria-label^="Tutup"]:not([aria-label="Tutup menu"]):not([aria-label^="Tutup notifikasi"]),
            button[title="Tutup"] {
                transition-duration: 0.01ms;
            }
        }

        @media (max-width: 1279px) {
            [role="dialog"] {
                box-sizing: border-box;
                align-items: flex-start !important;
                justify-content: center !important;
                overflow-y: auto !important;
                padding: calc(1rem + env(safe-area-inset-top)) 1rem calc(1rem + env(safe-area-inset-bottom)) !important;
            }

            [role="dialog"]>div:not(.fixed) {
                flex: 0 1 auto;
                min-height: 0;
                max-height: calc(100dvh - 2rem - env(safe-area-inset-top) - env(safe-area-inset-bottom)) !important;
                margin-block: 0 !important;
            }

            [role="dialog"].downtime-modal>div:not(.fixed) {
                flex: 0 1 auto;
                max-height: calc(100dvh - 2rem - env(safe-area-inset-top) - env(safe-area-inset-bottom)) !important;
            }
        }
    </style>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css">
</head>

<body class="{{ request()->routeIs('internal-reject') ? 'internal-reject-page' : '' }}"
    x-data="{ page: 'ecommerce', 'loaded': true, 'darkMode': false, 'stickyMenu': false, 'sidebarToggle': window.innerWidth >= 1280 && localStorage.getItem('desktopSidebarPinnedOpen') !== 'true', 'desktopSidebarPinnedOpen': window.innerWidth >= 1280 && localStorage.getItem('desktopSidebarPinnedOpen') === 'true', 'scrollTop': false }"
    x-init="
         darkMode = JSON.parse(localStorage.getItem('darkMode'));
         $watch('darkMode', value => localStorage.setItem('darkMode', JSON.stringify(value)));
         window.addEventListener('resize', () => {
             const isDesktop = window.innerWidth >= 1280;
             desktopSidebarPinnedOpen = isDesktop && localStorage.getItem('desktopSidebarPinnedOpen') === 'true';
             sidebarToggle = isDesktop ? !desktopSidebarPinnedOpen : false;
         })" :class="{'dark bg-gray-900': darkMode === true}">
    @if (!session()->has('success') && !$errors->any())
    <!-- ===== Preloader Start ===== -->
    <div x-show="loaded"
        x-init="window.addEventListener('DOMContentLoaded', () => {setTimeout(() => loaded = false, 500)})"
        class="fixed top-0 left-0 z-999999 flex h-screen w-screen items-center justify-center bg-white dark:bg-black">
        <div class="border-brand-500 h-16 w-16 animate-spin rounded-full border-4 border-solid border-t-transparent">
        </div>
    </div>

    <!-- ===== Preloader End ===== -->
    @endif

    <!-- ===== Page Wrapper Start ===== -->
    <div class="flex h-screen overflow-hidden">
        <!-- ===== Sidebar Start ===== -->
        <aside x-cloak :class="sidebarToggle
        ? 'translate-x-0 xl:w-22.5'
        : '-translate-x-full rtl:translate-x-full'" class="sidebar fixed left-0 top-0 z-50 flex h-screen w-72.5 flex-col
           overflow-y-auto border-r border-gray-200 bg-white px-5
           transition-all duration-300
           xl:static xl:z-auto xl:translate-x-0
           rtl:right-0 rtl:left-auto rtl:border-r-0 rtl:border-l
           dark:border-gray-800 dark:bg-gray-900"
            @mouseenter="if (window.innerWidth >= 1280 && !window.matchMedia('(pointer: coarse)').matches && !desktopSidebarPinnedOpen) sidebarToggle = false"
            @mouseleave="if (window.innerWidth >= 1280 && !window.matchMedia('(pointer: coarse)').matches && !desktopSidebarPinnedOpen) sidebarToggle = true"
            @click.outside="if (window.innerWidth < 1280) sidebarToggle = false">
            <!-- SIDEBAR HEADER -->
            <div :class="sidebarToggle ? 'justify-center' : 'justify-between'"
                class="sidebar-header flex items-center gap-2 pt-8 pb-7">
                <a href="{{ route('dashboard') }}">
                    <span class="logo" :class="sidebarToggle ? 'hidden' : ''">
                        <img class="dark:hidden h-auto object-contain"
                            src="{{ asset('assets/src/images/logo/inoac.png') }}" alt="Logo" />
                        <img class="hidden dark:block h-auto object-contain"
                            src="{{ asset('assets/src/images/logo/inoac.png') }}" alt="Logo" />
                    </span>

                    <img class="logo-icon h-auto" :class="sidebarToggle ? 'lg:block' : 'hidden'"
                        src="{{ asset('assets/src/images/logo/inoac.png') }}" alt="Logo" />
                </a>
            </div>
            <!-- SIDEBAR HEADER -->

            <div class="no-scrollbar flex flex-col overflow-y-auto duration-300 ease-linear">
                <!-- Sidebar Menu -->
                @php
                $selectedMenu = match (true) {
                request()->routeIs('dashboard') => 'Dashboard Asakai',
                request()->routeIs('dashboard.production.realtime') => 'Dashboard Production',
                request()->routeIs('attendance') => 'Morality',
                request()->routeIs('ppe', 'work-accident') => 'Safety',
                request()->routeIs('prod-achiev') => 'Production A',
                request()->routeIs('internal-reject', 'outflow-defect') => 'Quality A',
                request()->routeIs('sch-prod', 'sch-prod.*', 'sch-wip.*', 'sch-join-wip.*',
                'sch-join-fabric.*') => 'PPIC',
                request()->routeIs('join-foam', 'join-foam.*', 'join-wip', 'join-wip.*',
                'join-fabric', 'join-fabric.*', 'maketory', 'maketory.*', 'downtime', 'downtime.*') => 'Production',
                request()->routeIs('foam-receiving.*', 'scrim-receiving.*', 'fabric-receiving.*') => 'Receiving',
                request()->routeIs('reports.join-fabric.*', 'reports.join-wip.*', 'reports.join-foam.*') => 'Report',
                request()->routeIs('warehouse-foam.summary.*') => 'Summary',
                request()->routeIs('warehouse-wip.summary.*') => 'Summary',
                request()->routeIs('warehouse-scrim.summary.*') => 'Summary',
                request()->routeIs('warehouse-fabric.summary.*') => 'Summary',
                request()->routeIs('warehouse-finish-good.summary.*') => 'Summary',
                request()->routeIs('warehouse-foam.*', 'warehouse-scrim.*', 'warehouse-fabric.*', 'warehouse-wip.*',
                'warehouse-finish-good.*') => 'Warehouse',
                request()->routeIs('calibration-*', 'calibration.*') => 'Kalibrasi',
                request()->routeIs('role.index', 'user', 'backup.index', 'settings.version') => 'Setting',
                default => '',
                };
                @endphp
                <nav x-data="{ selected: '{{ $selectedMenu }}' }">
                    @canany(['dashboard.view', 'dashboard.production.view'])
                    <!-- Menu Group 0-->
                    <div>
                        <h3 class="mb-4 text-xs leading-5 text-gray-400 uppercase">
                            <span class="menu-group-title" :class="sidebarToggle ? 'xl:hidden' : ''">DASHBOARD</span>

                            <svg :class="sidebarToggle ? 'lg:block hidden' : 'hidden'"
                                class="mx-auto fill-current menu-group-icon" width="24" height="24" viewBox="0 0 24 24"
                                fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M5.99915 10.2451C6.96564 10.2451 7.74915 11.0286 7.74915 11.9951V12.0051C7.74915 12.9716 6.96564 13.7551 5.99915 13.7551C5.03265 13.7551 4.24915 12.9716 4.24915 12.0051V11.9951C4.24915 11.0286 5.03265 10.2451 5.99915 10.2451ZM17.9991 10.2451C18.9656 10.2451 19.7491 11.0286 19.7491 11.9951V12.0051C19.7491 12.9716 18.9656 13.7551 17.9991 13.7551C17.0326 13.7551 16.2491 12.9716 16.2491 12.0051V11.9951C16.2491 11.0286 17.0326 10.2451 17.9991 10.2451ZM13.7491 11.9951C13.7491 11.0286 12.9656 10.2451 11.9991 10.2451C11.0326 10.2451 10.2491 11.0286 10.2491 11.9951V12.0051C10.2491 12.9716 11.0326 13.7551 11.9991 13.7551C12.9656 13.7551 13.7491 12.9716 13.7491 12.0051V11.9951Z"
                                    fill="currentColor" />
                            </svg>
                        </h3>

                        <ul class="mb-6 flex flex-col gap-1">
                            @can('dashboard.production.view')
                            <li>
                                <a href="{{ route('dashboard.production.realtime') }}"
                                    @click="selected = (selected === 'Dashboard Production' ? '' : 'Dashboard Production')"
                                    class="menu-item group {{ request()->routeIs('dashboard.production.realtime') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                    <svg class="{{ request()->routeIs('dashboard.production.realtime') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="24" height="24" viewBox="0 0 24 24" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path
                                            d="M20.5 14.3105C20.5 13.1943 20.2801 12.089 19.853 11.0577C19.8068 10.9462 19.7583 10.8358 19.7075 10.7266L18.6527 11.3356C18.294 11.5427 17.8353 11.4198 17.6282 11.061C17.4211 10.7023 17.544 10.2436 17.9027 10.0365L18.9575 9.42755C18.6757 9.02601 18.3589 8.64867 18.0104 8.30014C17.2211 7.51084 16.2841 6.88474 15.2528 6.45757C14.4532 6.12638 13.6092 5.91981 12.75 5.8437V7.06055C12.75 7.47476 12.4142 7.81055 12 7.81055C11.5858 7.81055 11.25 7.47476 11.25 7.06055V5.8437C10.3908 5.91981 9.54676 6.12638 8.74719 6.45757C7.71592 6.88474 6.77889 7.51084 5.98959 8.30014C5.64116 8.64857 5.32453 9.0258 5.04277 9.42721L6.09729 10.036C6.45601 10.2431 6.57891 10.7018 6.3718 11.0605C6.1647 11.4193 5.70601 11.5422 5.34729 11.3351L4.2927 10.7262C4.24184 10.8356 4.19327 10.9461 4.14702 11.0577C3.71986 12.089 3.5 13.1943 3.5 14.3105C3.5 15.4268 3.71986 16.5321 4.14702 17.5634C4.1932 17.6748 4.24169 17.7852 4.29247 17.8944L5.34533 17.2865C5.70405 17.0794 6.16274 17.2023 6.36985 17.561C6.57696 17.9198 6.45405 18.3784 6.09533 18.5856L4.36328 19.5856C4.00456 19.7927 3.54587 19.6698 3.33876 19.311C3.33162 19.2987 3.32488 19.2862 3.31852 19.2736C3.10938 18.9078 2.92314 18.5283 2.76121 18.1374C2.25866 16.9241 2 15.6238 2 14.3105C2 12.9973 2.25866 11.697 2.76121 10.4837C3.26375 9.27046 4.00035 8.16806 4.92893 7.23948C5.85752 6.31089 6.95991 5.5743 8.17317 5.07175C9.38642 4.5692 10.6868 4.31055 12 4.31055C13.3132 4.31055 14.6136 4.5692 15.8268 5.07175C17.0401 5.5743 18.1425 6.31089 19.0711 7.23948C19.9997 8.16807 20.7362 9.27046 21.2388 10.4837C21.7413 11.697 22 12.9973 22 14.3105C22 15.6238 21.7413 16.9241 21.2388 18.1374C21.071 18.5425 20.8771 18.9352 20.6587 19.3133C20.4515 19.6719 19.9927 19.7947 19.6341 19.5875C19.6165 19.5773 19.5995 19.5665 19.5831 19.5552L17.9027 18.5851C17.544 18.378 17.4211 17.9193 17.6282 17.5605C17.8353 17.2018 18.294 17.0789 18.6527 17.286L19.7073 17.8949C19.7582 17.7855 19.8067 17.675 19.853 17.5634C20.2801 16.5321 20.5 15.4268 20.5 14.3105Z"
                                            fill="currentColor" />
                                        <path
                                            d="M12.0003 10.186L12.6636 9.83595C12.5338 9.58997 12.2785 9.43604 12.0003 9.43604C11.7222 9.43604 11.4669 9.58997 11.337 9.83595L12.0003 10.186Z"
                                            fill="currentColor" />
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M12.0003 10.186C11.337 9.83595 11.3371 9.83589 11.337 9.83595L11.3356 9.83873L11.3319 9.84572L11.3182 9.87189L11.2673 9.96985C11.2237 10.0542 11.1617 10.175 11.0874 10.3226C10.9391 10.6172 10.7407 11.0205 10.5416 11.4527C10.3435 11.8828 10.1399 12.3519 9.98425 12.7757C9.84213 13.1627 9.69531 13.6255 9.69531 13.991C9.69531 15.2641 10.7273 16.296 12.0003 16.296C13.2733 16.296 14.3053 15.2641 14.3053 13.991C14.3053 13.6255 14.1585 13.1627 14.0164 12.7757C13.8608 12.3519 13.6571 11.8828 13.459 11.4527C13.2599 11.0205 13.0615 10.6172 12.9132 10.3226C12.8389 10.175 12.7769 10.0542 12.7334 9.96985L12.6825 9.87189L12.6687 9.84572L12.6651 9.83873L12.6636 9.83595C12.6636 9.83589 12.6636 9.83595 12.0003 10.186ZM11.904 12.0803C11.9362 12.0105 11.9684 11.9414 12.0003 11.8734C12.0323 11.9414 12.0645 12.0105 12.0966 12.0803C12.2872 12.4941 12.4724 12.9225 12.6083 13.2927C12.6764 13.478 12.7285 13.6391 12.7629 13.7705C12.7799 13.8358 12.7912 13.8885 12.7979 13.9293C12.8013 13.9494 12.8032 13.9648 12.8043 13.976C12.8053 13.9863 12.8053 13.9912 12.8053 13.9912C12.8053 14.4357 12.4449 14.796 12.0003 14.796C11.5558 14.796 11.1954 14.4357 11.1953 13.9912C11.1953 13.9912 11.1954 13.9863 11.1964 13.976C11.1974 13.9648 11.1994 13.9494 11.2027 13.9293C11.2095 13.8885 11.2207 13.8358 11.2378 13.7705C11.2721 13.6391 11.3243 13.478 11.3923 13.2927C11.5283 12.9225 11.7134 12.4941 11.904 12.0803Z"
                                            fill="currentColor" />
                                    </svg>

                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        Dashboard Production
                                    </span>
                                </a>
                            </li>
                            @endcan
                            @can('dashboard.view')
                            <!-- Menu Item Dashboard -->
                            <li>
                                <a href="{{ route('dashboard') }}"
                                    @click="selected = (selected === 'Dashboard Asakai' ? '':'Dashboard Asakai')"
                                    class="menu-item group {{ request()->routeIs('dashboard') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                    <svg class="{{ request()->routeIs('dashboard') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="24" height="24" viewBox="0 0 24 24" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M5.5 3.25C4.25736 3.25 3.25 4.25736 3.25 5.5V8.99998C3.25 10.2426 4.25736 11.25 5.5 11.25H9C10.2426 11.25 11.25 10.2426 11.25 8.99998V5.5C11.25 4.25736 10.2426 3.25 9 3.25H5.5ZM4.75 5.5C4.75 5.08579 5.08579 4.75 5.5 4.75H9C9.41421 4.75 9.75 5.08579 9.75 5.5V8.99998C9.75 9.41419 9.41421 9.74998 9 9.74998H5.5C5.08579 9.74998 4.75 9.41419 4.75 8.99998V5.5ZM5.5 12.75C4.25736 12.75 3.25 13.7574 3.25 15V18.5C3.25 19.7426 4.25736 20.75 5.5 20.75H9C10.2426 20.75 11.25 19.7427 11.25 18.5V15C11.25 13.7574 10.2426 12.75 9 12.75H5.5ZM4.75 15C4.75 14.5858 5.08579 14.25 5.5 14.25H9C9.41421 14.25 9.75 14.5858 9.75 15V18.5C9.75 18.9142 9.41421 19.25 9 19.25H5.5C5.08579 19.25 4.75 18.9142 4.75 18.5V15ZM12.75 5.5C12.75 4.25736 13.7574 3.25 15 3.25H18.5C19.7426 3.25 20.75 4.25736 20.75 5.5V8.99998C20.75 10.2426 19.7426 11.25 18.5 11.25H15C13.7574 11.25 12.75 10.2426 12.75 8.99998V5.5ZM15 4.75C14.5858 4.75 14.25 5.08579 14.25 5.5V8.99998C14.25 9.41419 14.5858 9.74998 15 9.74998H18.5C18.9142 9.74998 19.25 9.41419 19.25 8.99998V5.5C19.25 5.08579 18.9142 4.75 18.5 4.75H15ZM15 12.75C13.7574 12.75 12.75 13.7574 12.75 15V18.5C12.75 19.7426 13.7574 20.75 15 20.75H18.5C19.7426 20.75 20.75 19.7427 20.75 18.5V15C20.75 13.7574 19.7426 12.75 18.5 12.75H15ZM14.25 15C14.25 14.5858 14.5858 14.25 15 14.25H18.5C18.9142 14.25 19.25 14.5858 19.25 15V18.5C19.25 18.9142 18.9142 19.25 18.5 19.25H15C14.5858 19.25 14.25 18.9142 14.25 18.5V15Z"
                                            fill="currentColor" />
                                    </svg>

                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        Dashboard Asakai
                                    </span>
                                </a>
                            </li>
                            <!-- Menu Item Dashboard -->
                            @endcan
                        </ul>
                    </div>
                    @endcanany

                    @canany(['employee.view', 'item-master.view'])
                    <!-- Menu Group 1-->
                    <div>
                        <h3 class="mb-4 text-xs leading-5 text-gray-400 uppercase">
                            <span class="menu-group-title" :class="sidebarToggle ? 'xl:hidden' : ''">MASTER</span>

                            <svg :class="sidebarToggle ? 'lg:block hidden' : 'hidden'"
                                class="mx-auto fill-current menu-group-icon" width="24" height="24" viewBox="0 0 24 24"
                                fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M5.99915 10.2451C6.96564 10.2451 7.74915 11.0286 7.74915 11.9951V12.0051C7.74915 12.9716 6.96564 13.7551 5.99915 13.7551C5.03265 13.7551 4.24915 12.9716 4.24915 12.0051V11.9951C4.24915 11.0286 5.03265 10.2451 5.99915 10.2451ZM17.9991 10.2451C18.9656 10.2451 19.7491 11.0286 19.7491 11.9951V12.0051C19.7491 12.9716 18.9656 13.7551 17.9991 13.7551C17.0326 13.7551 16.2491 12.9716 16.2491 12.0051V11.9951C16.2491 11.0286 17.0326 10.2451 17.9991 10.2451ZM13.7491 11.9951C13.7491 11.0286 12.9656 10.2451 11.9991 10.2451C11.0326 10.2451 10.2491 11.0286 10.2491 11.9951V12.0051C10.2491 12.9716 11.0326 13.7551 11.9991 13.7551C12.9656 13.7551 13.7491 12.9716 13.7491 12.0051V11.9951Z"
                                    fill="" />
                            </svg>
                        </h3>

                        <ul class="mb-6 flex flex-col gap-1">
                            @can('employee.view')
                            <!-- Menu Item Employee -->
                            <li>
                                <a href="{{ route('employee') }}"
                                    @click="selected = (selected === 'Employee' ? '':'Employee')"
                                    class="menu-item group {{ request()->routeIs('employee') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                    <svg class="{{ request()->routeIs('employee') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="24" height="24" viewBox="0 0 24 24" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path
                                            d="M14.8985 19.1487C14.8985 19.1487 15.0017 13.205 8.74983 13.205C2.49801 13.205 2.60118 19.1487 2.60118 19.1487M14.1072 5.10514C14.4732 4.94215 14.8785 4.85156 15.3049 4.85156C16.9325 4.85156 18.2519 6.17095 18.2519 7.79851C18.2519 9.42606 16.9325 10.7455 15.3049 10.7455C14.8802 10.7455 14.4765 10.6556 14.1118 10.4939M15.7928 13.2205C21.4958 13.5543 21.3987 19.1487 21.3987 19.1487M11.7517 7.79855C11.7517 9.4261 10.4323 10.7455 8.80475 10.7455C7.17719 10.7455 5.8578 9.4261 5.8578 7.79855C5.8578 6.171 7.17719 4.8516 8.80475 4.8516C10.4323 4.8516 11.7517 6.171 11.7517 7.79855Z"
                                            stroke="currentColor" stroke-width="1.5" stroke-linecap="round"
                                            stroke-linejoin="round" />
                                    </svg>

                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        Karyawan
                                    </span>
                                </a>
                            </li>
                            <!-- Menu Item Employee -->
                            @endcan

                            @can('item-master.view')
                            <!-- Menu Item Master -->
                            <li>
                                <a href="{{ route('item-master') }}"
                                    @click="selected = (selected === 'Master' ? '':'Master')"
                                    class="menu-item group {{ request()->routeIs('item-master') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                    <svg class="{{ request()->routeIs('item-master') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="24" height="25" viewBox="0 0 24 25" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M5.91623 4.96229C6.31475 4.25385 7.0644 3.81543 7.87725 3.81543H16.1228C16.9356 3.81543 17.6852 4.25385 18.0838 4.96229L20.461 9.18826C20.6505 9.52506 20.75 9.90497 20.75 10.2914V19.0646C20.75 20.3072 19.7426 21.3146 18.5 21.3146H5.5C4.25736 21.3146 3.25 20.3072 3.25 19.0646V10.2914C3.25 9.90497 3.34952 9.52506 3.53898 9.18826L5.91623 4.96229ZM11.25 9.14853V5.31543H7.87725C7.6063 5.31543 7.35641 5.46157 7.22357 5.69772L5.28238 9.14853H11.25ZM4.75 10.6485V19.0646C4.75 19.4788 5.08579 19.8146 5.5 19.8146H18.5C18.9142 19.8146 19.25 19.4788 19.25 19.0646V10.6485H4.75ZM18.7176 9.14853H12.75V5.31543H16.1228C16.3937 5.31543 16.6436 5.46157 16.7764 5.69772L18.7176 9.14853Z"
                                            fill="currentColor" />
                                    </svg>


                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        Item Master
                                    </span>
                                </a>
                            </li>
                            <!-- Menu Item Master -->
                            @endcan
                        </ul>
                    </div>
                    @endcanany

                    @canany(['internal-reject.view', 'outflow-defect.view', 'prod-achiev.view',
                    'ppe.view', 'work-accident.view', 'attendance.view'])
                    <!-- Menu Group 2-->
                    <div>
                        <h3 class="mb-4 text-xs leading-5 text-gray-400 uppercase">
                            <span class="menu-group-title" :class="sidebarToggle ? 'xl:hidden' : ''">ASAKAI</span>

                            <svg :class="sidebarToggle ? 'lg:block hidden' : 'hidden'"
                                class="mx-auto fill-current menu-group-icon" width="24" height="24" viewBox="0 0 24 24"
                                fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M5.99915 10.2451C6.96564 10.2451 7.74915 11.0286 7.74915 11.9951V12.0051C7.74915 12.9716 6.96564 13.7551 5.99915 13.7551C5.03265 13.7551 4.24915 12.9716 4.24915 12.0051V11.9951C4.24915 11.0286 5.03265 10.2451 5.99915 10.2451ZM17.9991 10.2451C18.9656 10.2451 19.7491 11.0286 19.7491 11.9951V12.0051C19.7491 12.9716 18.9656 13.7551 17.9991 13.7551C17.0326 13.7551 16.2491 12.9716 16.2491 12.0051V11.9951C16.2491 11.0286 17.0326 10.2451 17.9991 10.2451ZM13.7491 11.9951C13.7491 11.0286 12.9656 10.2451 11.9991 10.2451C11.0326 10.2451 10.2491 11.0286 10.2491 11.9951V12.0051C10.2491 12.9716 11.0326 13.7551 11.9991 13.7551C12.9656 13.7551 13.7491 12.9716 13.7491 12.0051V11.9951Z"
                                    fill="" />
                            </svg>
                        </h3>

                        <ul class="mb-6 flex flex-col gap-1">
                            @canany(['internal-reject.view', 'outflow-defect.view'])
                            <!-- Menu Quality -->
                            <li>
                                <a href="#" @click.prevent="selected = (selected === 'Quality A' ? '' : 'Quality A')"
                                    class="menu-item group {{ request()->routeIs('internal-reject', 'outflow-defect') ? 'menu-item-active' : 'menu-item-inactive' }}">

                                    <!-- Quality Icon -->
                                    <svg class="{{ request()->routeIs('internal-reject', 'outflow-defect') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="24" height="25" viewBox="0 0 24 25" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M11.9996 2.125C12.2851 2.125 12.5459 2.28707 12.6722 2.54308L15.3264 7.9211L21.2614 8.78351C21.5439 8.82456 21.7786 9.02244 21.8669 9.29395C21.9551 9.56546 21.8815 9.86351 21.6771 10.0628L17.3825 14.249L18.3963 20.16C18.4445 20.4414 18.3289 20.7257 18.0979 20.8936C17.867 21.0614 17.5608 21.0835 17.3081 20.9506L11.9996 18.1598L6.69122 20.9506C6.43853 21.0835 6.13233 21.0614 5.90137 20.8936C5.67041 20.7257 5.55475 20.4414 5.603 20.16L6.61682 14.249L2.32222 10.0628C2.11779 9.86351 2.04421 9.56546 2.13243 9.29395C2.22065 9.02244 2.45536 8.82456 2.73788 8.78351L8.67288 7.9211L11.3271 2.54308C11.4534 2.28707 11.7142 2.125 11.9996 2.125ZM11.9996 4.56966L9.84348 8.93853C9.73423 9.15989 9.52306 9.31331 9.27878 9.34881L4.45745 10.0494L7.94619 13.4501C8.12296 13.6224 8.20362 13.8706 8.16189 14.1139L7.33831 18.9158L11.6506 16.6487C11.8691 16.5338 12.1302 16.5338 12.3486 16.6487L16.661 18.9158L15.8374 14.1139C15.7957 13.8706 15.8763 13.6224 16.0531 13.4501L19.5418 10.0494L14.7205 9.34881C14.4762 9.31331 14.2651 9.15989 14.1558 8.93853L11.9996 4.56966Z"
                                            fill="currentColor" />
                                    </svg>

                                    <!-- Text -->
                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        Quality
                                    </span>

                                    <!-- Arrow -->
                                    <svg class="menu-item-arrow absolute right-2.5 top-1/2 -translate-y-1/2 stroke-current"
                                        :class="[selected === 'Quality A' ? 'menu-item-arrow-active' : 'menu-item-arrow-inactive', sidebarToggle ? 'lg:hidden' : '']"
                                        width="20" height="20" viewBox="0 0 20 20" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path d="M4.79175 7.39584L10.0001 12.6042L15.2084 7.39585" stroke="currentColor"
                                            stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </a>

                                <!-- Dropdown Menu Start -->
                                <div class="overflow-hidden transform translate"
                                    :class="selected === 'Quality A' ? 'block' : 'hidden'">
                                    <ul :class="sidebarToggle ? 'xl:hidden' : 'flex'"
                                        class="menu-dropdown mt-2 flex flex-col gap-1 pl-9 rtl:pr-9 rtl:pl-0">

                                        @can('outflow-defect.view')
                                        <!-- Out Flow -->
                                        <li>
                                            <a href="{{ route('outflow-defect') }}"
                                                class="menu-item group {{ request()->routeIs('outflow-defect') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                External
                                            </a>
                                        </li>
                                        @endcan

                                        @can('internal-reject.view')
                                        <!-- Internal Reject -->
                                        <li>
                                            <a href="{{ route('internal-reject') }}"
                                                class="menu-item group {{ request()->routeIs('internal-reject') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Internal
                                            </a>
                                        </li>
                                        @endcan
                                    </ul>
                                </div>
                                <!-- Dropdown Menu End -->
                            </li>
                            <!-- Menu Quality -->
                            @endcanany

                            @can('prod-achiev.view')
                            <!-- Menu Production -->
                            <li>
                                <a href="#"
                                    @click.prevent="selected = (selected === 'Production A' ? '' : 'Production A')"
                                    class="menu-item group {{ request()->routeIs('prod-achiev') ? 'menu-item-active' : 'menu-item-inactive' }}">

                                    <!-- Production Icon -->
                                    <svg class="{{ request()->routeIs('prod-achiev') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="24" height="25" viewBox="0 0 24 25" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path
                                            d="M4.25315 5.39728C5.24418 5.9627 6.47801 5.25034 6.48385 4.10938L7.98373 4.10938C7.98956 5.25038 9.22343 5.96275 10.2145 5.3973L10.9635 6.6946C11.3812 6.46162 11.8798 6.30786 12.3876 6.21697C12.3568 6.12702 12.3169 6.03871 12.2675 5.95326L11.5095 4.64028C11.0998 3.93076 10.1954 3.68503 9.48364 4.0873C9.47615 3.26978 8.81111 2.60938 7.99183 2.60938H6.47573C5.65647 2.60938 4.99145 3.26976 4.98393 4.08724C4.27222 3.68501 3.3678 3.93074 2.95817 4.64024L2.20012 5.95323C1.79048 6.66275 2.0299 7.56889 2.73413 7.98413C2.0299 8.39938 1.7905 9.30551 2.20013 10.015L2.95819 11.328C3.36782 12.0375 4.27222 12.2832 4.98394 11.881C4.98962 12.4994 5.37154 13.0279 5.91185 13.2486C5.909 12.6779 6.05286 12.0988 6.35883 11.5689L6.4266 11.4515C6.17233 10.5593 5.11989 10.0765 4.25316 10.571L3.50323 9.27204C4.48844 8.69649 4.48842 7.27175 3.50321 6.69621L4.25315 5.39728Z"
                                            fill="currentColor" />
                                        <path
                                            d="M7.23401 9.48438C8.06244 9.48438 8.73401 8.8128 8.73401 7.98438C8.73401 7.15595 8.06244 6.48438 7.23401 6.48438C6.40558 6.48438 5.73401 7.15595 5.73401 7.98438C5.73401 8.8128 6.40558 9.48438 7.23401 9.48438Z"
                                            fill="currentColor" />
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M11.6406 15.1107C11.6406 13.418 13.0129 12.0457 14.7056 12.0457C16.3984 12.0457 17.7706 13.418 17.7706 15.1107C17.7706 16.8035 16.3984 18.1757 14.7056 18.1757C13.0129 18.1757 11.6406 16.8035 11.6406 15.1107ZM14.7056 13.5457C13.8413 13.5457 13.1406 14.2464 13.1406 15.1107C13.1406 15.975 13.8413 16.6757 14.7056 16.6757C15.57 16.6757 16.2706 15.975 16.2706 15.1107C16.2706 14.2464 15.57 13.5457 14.7056 13.5457Z"
                                            fill="currentColor" />
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M7.65797 17.9026C7.15164 17.0256 7.45257 15.9045 8.32916 15.3984C8.55144 15.27 8.55094 14.9496 8.32953 14.8218C7.45293 14.3157 7.15258 13.1948 7.65869 12.3182L8.76495 10.4021C9.27102 9.52553 10.3919 9.22535 11.2683 9.73135C11.49 9.85937 11.767 9.69928 11.767 9.44355C11.767 8.43154 12.5874 7.61115 13.5994 7.61115H15.8121C16.8245 7.61115 17.6448 8.43199 17.6448 9.44397C17.6448 9.7002 17.9221 9.85987 18.1434 9.73212C19.0198 9.22613 20.1404 9.52641 20.6464 10.4028L21.7531 12.3196C22.259 13.1959 21.9588 14.3164 21.0825 14.8223C20.8615 14.9499 20.861 15.2697 21.0829 15.3978C21.9591 15.9037 22.26 17.0245 21.7538 17.9012L20.6475 19.8173C20.1414 20.6939 19.0205 20.9942 18.1439 20.4881C17.9222 20.3601 17.6448 20.5201 17.6448 20.7764C17.6448 21.7886 16.8243 22.6094 15.8119 22.6094H13.5996C12.5875 22.6094 11.767 21.7889 11.767 20.7768C11.767 20.5211 11.4899 20.3606 11.2678 20.4888C10.3913 20.9949 9.27006 20.6948 8.76384 19.818L7.65797 17.9026ZM9.07916 16.6974C8.91962 16.7895 8.86512 16.9935 8.957 17.1526L10.0629 19.068C10.1547 19.2271 10.3584 19.2818 10.5178 19.1898C11.7392 18.4846 13.267 19.3656 13.267 20.7768C13.267 20.9605 13.4159 21.1094 13.5996 21.1094H15.8119C15.9957 21.1094 16.1448 20.9603 16.1448 20.7764C16.1448 19.3657 17.672 18.4836 18.8939 19.1891C19.0531 19.281 19.2566 19.2264 19.3485 19.0673L20.4548 17.1512C20.5465 16.9923 20.4921 16.7888 20.3329 16.6968C19.1119 15.9919 19.1106 14.2287 20.3325 13.5233C20.4913 13.4316 20.5458 13.2285 20.4541 13.0696L19.3474 11.1528C19.2556 10.9938 19.0523 10.9394 18.8934 11.0312C17.6715 11.7366 16.1448 10.8542 16.1448 9.44397C16.1448 9.2601 15.9957 9.11114 15.8121 9.11114L13.5994 9.11115C13.4158 9.11115 13.267 9.25997 13.267 9.44355C13.267 10.8543 11.7397 11.7356 10.5183 11.0304C10.3592 10.9385 10.1558 10.9931 10.064 11.1521L8.95773 13.0682C8.86583 13.2273 8.92037 13.4308 9.07953 13.5227C10.3018 14.2284 10.3006 15.9922 9.07916 16.6974Z"
                                            fill="currentColor" />
                                    </svg>

                                    <!-- Text -->
                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        Production
                                    </span>

                                    <!-- Arrow -->
                                    <svg class="menu-item-arrow absolute right-2.5 top-1/2 -translate-y-1/2 stroke-current"
                                        :class="[selected === 'Production A' ? 'menu-item-arrow-active' : 'menu-item-arrow-inactive', sidebarToggle ? 'lg:hidden' : '']"
                                        width="20" height="20" viewBox="0 0 20 20" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path d="M4.79175 7.39584L10.0001 12.6042L15.2084 7.39585" stroke="currentColor"
                                            stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </a>

                                <!-- Dropdown Menu Start -->
                                <div class="overflow-hidden transform translate"
                                    :class="selected === 'Production A' ? 'block' : 'hidden'">
                                    <ul :class="sidebarToggle ? 'xl:hidden' : 'flex'"
                                        class="menu-dropdown mt-2 flex flex-col gap-1 pl-9 rtl:pr-9 rtl:pl-0">

                                        @can('prod-achiev.view')
                                        <li>
                                            <a href="{{ route('prod-achiev') }}"
                                                class="menu-item group {{ request()->routeIs('prod-achiev') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Production Achievement
                                            </a>
                                        </li>
                                        @endcan
                                    </ul>
                                </div>
                                <!-- Dropdown Menu End -->
                            </li>
                            <!-- Menu Production -->
                            @endcan

                            @canany(['ppe.view','work-accident.view'])
                            <!-- Menu Safety -->
                            <li>
                                <a href="#" @click.prevent="selected = (selected === 'Safety' ? '' : 'Safety')"
                                    class="menu-item group {{ request()->routeIs('ppe', 'work-accident') ? 'menu-item-active' : 'menu-item-inactive' }}">

                                    <!-- Safety Icon -->
                                    <svg class="{{ request()->routeIs('ppe', 'work-accident') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="25" height="24" viewBox="0 0 25 24" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M13.1871 2.35323C12.5928 2.08148 11.9098 2.08148 11.3156 2.35323L5.5916 4.97088C4.79089 5.33705 4.27733 6.13663 4.27734 7.01709L4.27742 12.4822C4.27744 14.0385 4.75474 15.5847 5.75814 16.8262C6.55842 17.8164 7.64456 19.0736 8.75563 20.0899C9.31059 20.5975 9.88978 21.0618 10.4576 21.4032C11.011 21.7359 11.6317 22 12.2514 22C12.8712 22 13.4919 21.7359 14.0452 21.4032C14.6131 21.0618 15.1923 20.5976 15.7472 20.09C16.8583 19.0737 17.9444 17.8165 18.7447 16.8263C19.7481 15.5847 20.2254 14.0385 20.2254 12.4821L20.2253 7.01704C20.2253 6.1366 19.7118 5.33705 18.9111 4.97089L13.1871 2.35323ZM11.9394 3.71735C12.1375 3.62677 12.3652 3.62677 12.5632 3.71735L18.2872 6.33501C18.5541 6.45707 18.7253 6.72358 18.7253 7.01706L18.7254 12.4821C18.7254 13.7364 18.3413 14.939 17.5781 15.8834C16.7961 16.8509 15.7645 18.0413 14.7348 18.9832C14.2194 19.4546 13.7224 19.8471 13.2724 20.1177C12.8079 20.3969 12.469 20.5 12.2514 20.5C12.0339 20.5 11.695 20.3969 11.2305 20.1176C10.7805 19.8471 10.2835 19.4546 9.76804 18.9831C8.73831 18.0412 7.70673 16.8509 6.92475 15.8833C6.16153 14.939 5.77744 13.7364 5.77742 12.4822L5.77734 7.01707C5.77734 6.72358 5.94852 6.45706 6.21543 6.335L11.9394 3.71735Z"
                                            fill="currentColor" />
                                    </svg>

                                    <!-- Text -->
                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        Safety
                                    </span>

                                    <!-- Arrow -->
                                    <svg class="menu-item-arrow absolute right-2.5 top-1/2 -translate-y-1/2 stroke-current"
                                        :class="[selected === 'Safety' ? 'menu-item-arrow-active' : 'menu-item-arrow-inactive', sidebarToggle ? 'lg:hidden' : '']"
                                        width="20" height="20" viewBox="0 0 20 20" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path d="M4.79175 7.39584L10.0001 12.6042L15.2084 7.39585" stroke="currentColor"
                                            stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </a>

                                <!-- Dropdown Menu Start -->
                                <div class="overflow-hidden transform translate"
                                    :class="selected === 'Safety' ? 'block' : 'hidden'">
                                    <ul :class="sidebarToggle ? 'xl:hidden' : 'flex'"
                                        class="menu-dropdown mt-2 flex flex-col gap-1 pl-9 rtl:pr-9 rtl:pl-0">

                                        @can('ppe.view')
                                        <!-- APD -->
                                        <li>
                                            <a href="{{ route('ppe') }}"
                                                class="menu-item group {{ request()->routeIs('ppe') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                APD
                                            </a>
                                        </li>

                                        @endcan

                                        @can('work-accident.view')
                                        <!-- Work Accident -->
                                        <li>
                                            <a href="{{ route('work-accident') }}"
                                                class="menu-item group {{ request()->routeIs('work-accident') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Work Accident
                                            </a>
                                        </li>
                                        @endcan
                                    </ul>
                                </div>
                                <!-- Dropdown Menu End -->
                            </li>
                            <!-- Menu Safety -->
                            @endcanany

                            @can('attendance.view')
                            <!-- Menu Morality -->
                            <li>
                                <a href="#" @click.prevent="selected = (selected === 'Morality' ? '' : 'Morality')"
                                    class="menu-item group {{ request()->routeIs('attendance') ? 'menu-item-active' : 'menu-item-inactive' }}">

                                    <!-- Morality Icon -->
                                    <svg class="{{ request()->routeIs('attendance') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="24" height="24" viewBox="0 0 24 24" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M13.4423 4.05183C13.4423 3.02111 14.2779 2.18555 15.3086 2.18555C16.3393 2.18555 17.1749 3.02111 17.1749 4.05183C17.1749 5.08254 16.3393 5.91811 15.3086 5.91811C14.2779 5.91811 13.4423 5.08254 13.4423 4.05183ZM15.3086 3.68555C15.1063 3.68555 14.9423 3.84954 14.9423 4.05183C14.9423 4.25412 15.1063 4.41811 15.3086 4.41811C15.5109 4.41811 15.6749 4.25412 15.6749 4.05183C15.6749 3.84954 15.5109 3.68555 15.3086 3.68555Z"
                                            fill="currentColor" />
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M21.6044 11.2659C21.0447 10.6311 20.0839 10.5508 19.4266 11.0839L16.8212 13.197C16.512 12.6632 15.9345 12.304 15.2732 12.304H12.6754C11.5119 11.8794 10.2262 11.8074 9.41278 11.8111C8.64057 11.8146 7.94114 12.1196 7.38764 12.5621L5.69546 13.9148C5.47206 13.789 5.18986 13.781 4.95173 13.9185L2.37513 15.4061C2.01641 15.6132 1.8935 16.0719 2.10061 16.4306L5.09928 21.6245C5.30638 21.9832 5.76508 22.1061 6.1238 21.899L8.7004 20.4114C9.01125 20.2319 9.14503 19.8635 9.04042 19.535L9.56527 19.0601C9.70317 18.9353 9.8825 18.8662 10.0685 18.8662H16.2417C16.8423 18.8662 17.4104 18.5933 17.7859 18.1245L21.6525 13.2959C22.1317 12.6974 22.1114 11.841 21.6044 11.2659ZM8.2864 18.1943L8.55886 17.9478C8.97255 17.5735 9.51056 17.3662 10.0685 17.3662H16.2417C16.3869 17.3662 16.5242 17.3002 16.615 17.1869L20.4816 12.3583C20.5053 12.3287 20.5043 12.2863 20.4792 12.2579C20.4515 12.2265 20.404 12.2225 20.3715 12.2489L16.5205 15.3723C16.1984 15.686 15.7583 15.8793 15.2732 15.8793H12.5383C12.1241 15.8793 11.7883 15.5435 11.7883 15.1293C11.7883 14.7151 12.1241 14.3793 12.5383 14.3793H15.2732C15.3195 14.3793 15.3633 14.3684 15.4021 14.3489C15.4102 14.3417 15.4184 14.3347 15.4269 14.3279L15.5 14.2686C15.5381 14.2198 15.5608 14.1584 15.5608 14.0917C15.5608 13.9328 15.432 13.804 15.2732 13.804H12.5912C12.4613 13.804 12.3365 13.7794 12.222 13.7358C11.296 13.3829 10.1887 13.3076 9.41955 13.3111C9.04628 13.3128 8.66549 13.4609 8.32425 13.7337L6.53627 15.163L8.2864 18.1943ZM6.02332 20.225L3.77464 16.3302L5.05221 15.5926L7.30088 19.4874L6.02332 20.225Z"
                                            fill="currentColor" />
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M14.0944 6.27857C12.8582 6.27857 11.856 7.28072 11.856 8.51694V9.44718C11.856 9.86139 12.1918 10.1972 12.606 10.1972H18.0111C18.4253 10.1972 18.7611 9.86139 18.7611 9.44718V8.51694C18.7611 7.28072 17.7589 6.27857 16.5227 6.27857H14.0944ZM13.356 8.51694C13.356 8.10915 13.6866 7.77857 14.0944 7.77857H16.5227C16.9305 7.77857 17.2611 8.10915 17.2611 8.51694V8.69718H13.356V8.51694Z"
                                            fill="currentColor" />
                                    </svg>

                                    <!-- Text -->
                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        Morality
                                    </span>

                                    <!-- Arrow -->
                                    <svg class="menu-item-arrow absolute right-2.5 top-1/2 -translate-y-1/2 stroke-current"
                                        :class="[selected === 'Morality' ? 'menu-item-arrow-active' : 'menu-item-arrow-inactive', sidebarToggle ? 'lg:hidden' : '']"
                                        width="20" height="20" viewBox="0 0 20 20" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path d="M4.79175 7.39584L10.0001 12.6042L15.2084 7.39585" stroke="currentColor"
                                            stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </a>

                                <!-- Dropdown Menu Start -->
                                <div class="overflow-hidden transform translate"
                                    :class="selected === 'Morality' ? 'block' : 'hidden'">
                                    <ul :class="sidebarToggle ? 'xl:hidden' : 'flex'"
                                        class="menu-dropdown mt-2 flex flex-col gap-1 pl-9 rtl:pr-9 rtl:pl-0">

                                        <!-- Attendance -->
                                        <li>
                                            <a href="{{ route('attendance') }}"
                                                class="menu-item group {{ request()->routeIs('attendance') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Attendance
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                                <!-- Dropdown Menu End -->
                            </li>
                            <!-- Menu Morality -->
                            @endcan
                        </ul>
                    </div>
                    @endcanany

                    <!-- Menu Group 3-->
                    @canany(['sch-prod.view', 'sch-wip.view', 'sch-join-wip.view',
                    'join-foam.view', 'join-foam.track', 'join-wip.view', 'join-fabric.view', 'maketory.view',
                    'downtime.view'])
                    <div>
                        <h3 class="mb-4 text-xs leading-5 text-gray-400 uppercase">
                            <span class="menu-group-title" :class="sidebarToggle ? 'xl:hidden' : ''">PLANNING &amp;
                                PRODUCTION</span>

                            <svg :class="sidebarToggle ? 'lg:block hidden' : 'hidden'"
                                class="mx-auto fill-current menu-group-icon" width="24" height="24" viewBox="0 0 24 24"
                                fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M5.99915 10.2451C6.96564 10.2451 7.74915 11.0286 7.74915 11.9951V12.0051C7.74915 12.9716 6.96564 13.7551 5.99915 13.7551C5.03265 13.7551 4.24915 12.9716 4.24915 12.0051V11.9951C4.24915 11.0286 5.03265 10.2451 5.99915 10.2451ZM17.9991 10.2451C18.9656 10.2451 19.7491 11.0286 19.7491 11.9951V12.0051C19.7491 12.9716 18.9656 13.7551 17.9991 13.7551C17.0326 13.7551 16.2491 12.9716 16.2491 12.0051V11.9951C16.2491 11.0286 17.0326 10.2451 17.9991 10.2451ZM13.7491 11.9951C13.7491 11.0286 12.9656 10.2451 11.9991 10.2451C11.0326 10.2451 10.2491 11.0286 10.2491 11.9951V12.0051C10.2491 12.9716 11.0326 13.7551 11.9991 13.7551C12.9656 13.7551 13.7491 12.9716 13.7491 12.0051V11.9951Z"
                                    fill="" />
                            </svg>
                        </h3>

                        <ul class="mb-6 flex flex-col gap-1">
                            <!-- Menu PPIC -->
                            @canany(['sch-prod.view','sch-wip.view','sch-join-wip.view'])
                            <li>
                                <a href="#" @click.prevent="selected = (selected === 'PPIC' ? '' : 'PPIC')"
                                    class="menu-item group {{ $selectedMenu === 'PPIC' ? 'menu-item-active' : 'menu-item-inactive' }}">

                                    <!-- PPIC Icon -->
                                    <svg class="{{ $selectedMenu === 'PPIC' ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="24" height="24" viewBox="0 0 24 24" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path
                                            d="M7.18535 12.75C7.18535 12.3082 7.54352 11.95 7.98535 11.95H7.99535C8.43718 11.95 8.79535 12.3082 8.79535 12.75C8.79535 13.1918 8.43718 13.55 7.99535 13.55H7.98535C7.54352 13.55 7.18535 13.1918 7.18535 12.75Z"
                                            fill="currentColor" />
                                        <path
                                            d="M7.98535 15.95C7.54352 15.95 7.18535 16.3082 7.18535 16.75C7.18535 17.1918 7.54352 17.55 7.98535 17.55H7.99535C8.43718 17.55 8.79535 17.1918 8.79535 16.75C8.79535 16.3082 8.43718 15.95 7.99535 15.95H7.98535Z"
                                            fill="currentColor" />
                                        <path
                                            d="M11.1951 12.75C11.1951 12.3082 11.5533 11.95 11.9951 11.95H12.0051C12.4469 11.95 12.8051 12.3082 12.8051 12.75C12.8051 13.1918 12.4469 13.55 12.0051 13.55H11.9951C11.5533 13.55 11.1951 13.1918 11.1951 12.75Z"
                                            fill="currentColor" />
                                        <path
                                            d="M11.9951 15.95C11.5533 15.95 11.1951 16.3082 11.1951 16.75C11.1951 17.1918 11.5533 17.55 11.9951 17.55H12.0051C12.4469 17.55 12.8051 17.1918 12.8051 16.75C12.8051 16.3082 12.4469 15.95 12.0051 15.95H11.9951Z"
                                            fill="currentColor" />
                                        <path
                                            d="M15.2049 12.75C15.2049 12.3082 15.5631 11.95 16.0049 11.95H16.0149C16.4567 11.95 16.8149 12.3082 16.8149 12.75C16.8149 13.1918 16.4567 13.55 16.0149 13.55H16.0049C15.5631 13.55 15.2049 13.1918 15.2049 12.75Z"
                                            fill="currentColor" />
                                        <path
                                            d="M16.0049 15.95C15.5631 15.95 15.2049 16.3082 15.2049 16.75C15.2049 17.1918 15.5631 17.55 16.0049 17.55H16.0149C16.4567 17.55 16.8149 17.1918 16.8149 16.75C16.8149 16.3082 16.4567 15.95 16.0149 15.95H16.0049Z"
                                            fill="currentColor" />
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M8.75 2.75C8.75 2.33579 8.41421 2 8 2C7.58579 2 7.25 2.33579 7.25 2.75V3.75H5.5C4.25736 3.75 3.25 4.75736 3.25 6V19C3.25 20.2426 4.25736 21.25 5.5 21.25H18.5C19.7426 21.25 20.75 20.2426 20.75 19V6C20.75 4.75736 19.7426 3.75 18.5 3.75H16.75V2.75C16.75 2.33579 16.4142 2 16 2C15.5858 2 15.25 2.33579 15.25 2.75V3.75H8.75V2.75ZM19.25 8.25V6C19.25 5.58579 18.9142 5.25 18.5 5.25H5.5C5.08579 5.25 4.75 5.58579 4.75 6V8.25H19.25ZM4.75 9.75H19.25V19C19.25 19.4142 18.9142 19.75 18.5 19.75H5.5C5.08579 19.75 4.75 19.4142 4.75 19V9.75Z"
                                            fill="currentColor  " />
                                    </svg>



                                    <!-- Text -->
                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        PPIC
                                    </span>

                                    <!-- Arrow -->
                                    <svg class="menu-item-arrow absolute right-2.5 top-1/2 -translate-y-1/2 stroke-current"
                                        :class="[selected === 'PPIC' ? 'menu-item-arrow-active' : 'menu-item-arrow-inactive', sidebarToggle ? 'lg:hidden' : '']"
                                        width="20" height="20" viewBox="0 0 20 20" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path d="M4.79175 7.39584L10.0001 12.6042L15.2084 7.39585" stroke="currentColor"
                                            stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </a>

                                <!-- Dropdown Menu Start -->
                                <div class="overflow-hidden transform translate"
                                    :class="selected === 'PPIC' ? 'block' : 'hidden'">
                                    <ul :class="sidebarToggle ? 'xl:hidden' : 'flex'"
                                        class="menu-dropdown mt-2 flex flex-col gap-1 pl-9 rtl:pr-9 rtl:pl-0">

                                        <li>
                                            <a href="{{ route('sch-prod') }}"
                                                class="menu-item group {{ request()->routeIs('sch-prod', 'sch-prod.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Production Schedule
                                            </a>
                                        </li>
                                        <li>
                                            <a href="{{ route('sch-wip.index') }}"
                                                class="menu-item group {{ request()->routeIs('sch-wip.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Wip Schedule
                                            </a>
                                        </li>
                                        @can('sch-join-wip.view')
                                        <li>
                                            <a href="{{ route('sch-join-wip.index') }}"
                                                class="menu-item group {{ request()->routeIs('sch-join-wip.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Join WIP Schedule
                                            </a>
                                        </li>
                                        @endcan
                                    </ul>
                                </div>
                                <!-- Dropdown Menu End -->
                            </li>
                            @endcanany
                            <!-- Menu PPIC -->
                            <!-- Menu Production -->
                            @canany(['join-foam.view','join-foam.track','join-wip.view','join-fabric.view','maketory.view',
                            'downtime.view'])
                            <li>
                                <a href="#" @click.prevent="selected = (selected === 'Production' ? '' : 'Production')"
                                    class="menu-item group {{ $selectedMenu === 'Production' ? 'menu-item-active' : 'menu-item-inactive' }}">

                                    <!-- Production Icon -->
                                    <svg class="{{ $selectedMenu === 'Production' ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="24" height="25" viewBox="0 0 24 25" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path
                                            d="M4.25315 5.39728C5.24418 5.9627 6.47801 5.25034 6.48385 4.10938L7.98373 4.10938C7.98956 5.25038 9.22343 5.96275 10.2145 5.3973L10.9635 6.6946C11.3812 6.46162 11.8798 6.30786 12.3876 6.21697C12.3568 6.12702 12.3169 6.03871 12.2675 5.95326L11.5095 4.64028C11.0998 3.93076 10.1954 3.68503 9.48364 4.0873C9.47615 3.26978 8.81111 2.60938 7.99183 2.60938H6.47573C5.65647 2.60938 4.99145 3.26976 4.98393 4.08724C4.27222 3.68501 3.3678 3.93074 2.95817 4.64024L2.20012 5.95323C1.79048 6.66275 2.0299 7.56889 2.73413 7.98413C2.0299 8.39938 1.7905 9.30551 2.20013 10.015L2.95819 11.328C3.36782 12.0375 4.27222 12.2832 4.98394 11.881C4.98962 12.4994 5.37154 13.0279 5.91185 13.2486C5.909 12.6779 6.05286 12.0988 6.35883 11.5689L6.4266 11.4515C6.17233 10.5593 5.11989 10.0765 4.25316 10.571L3.50323 9.27204C4.48844 8.69649 4.48842 7.27175 3.50321 6.69621L4.25315 5.39728Z"
                                            fill="currentColor" />
                                        <path
                                            d="M7.23401 9.48438C8.06244 9.48438 8.73401 8.8128 8.73401 7.98438C8.73401 7.15595 8.06244 6.48438 7.23401 6.48438C6.40558 6.48438 5.73401 7.15595 5.73401 7.98438C5.73401 8.8128 6.40558 9.48438 7.23401 9.48438Z"
                                            fill="currentColor" />
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M11.6406 15.1107C11.6406 13.418 13.0129 12.0457 14.7056 12.0457C16.3984 12.0457 17.7706 13.418 17.7706 15.1107C17.7706 16.8035 16.3984 18.1757 14.7056 18.1757C13.0129 18.1757 11.6406 16.8035 11.6406 15.1107ZM14.7056 13.5457C13.8413 13.5457 13.1406 14.2464 13.1406 15.1107C13.1406 15.975 13.8413 16.6757 14.7056 16.6757C15.57 16.6757 16.2706 15.975 16.2706 15.1107C16.2706 14.2464 15.57 13.5457 14.7056 13.5457Z"
                                            fill="currentColor" />
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M7.65797 17.9026C7.15164 17.0256 7.45257 15.9045 8.32916 15.3984C8.55144 15.27 8.55094 14.9496 8.32953 14.8218C7.45293 14.3157 7.15258 13.1948 7.65869 12.3182L8.76495 10.4021C9.27102 9.52553 10.3919 9.22535 11.2683 9.73135C11.49 9.85937 11.767 9.69928 11.767 9.44355C11.767 8.43154 12.5874 7.61115 13.5994 7.61115H15.8121C16.8245 7.61115 17.6448 8.43199 17.6448 9.44397C17.6448 9.7002 17.9221 9.85987 18.1434 9.73212C19.0198 9.22613 20.1404 9.52641 20.6464 10.4028L21.7531 12.3196C22.259 13.1959 21.9588 14.3164 21.0825 14.8223C20.8615 14.9499 20.861 15.2697 21.0829 15.3978C21.9591 15.9037 22.26 17.0245 21.7538 17.9012L20.6475 19.8173C20.1414 20.6939 19.0205 20.9942 18.1439 20.4881C17.9222 20.3601 17.6448 20.5201 17.6448 20.7764C17.6448 21.7886 16.8243 22.6094 15.8119 22.6094H13.5996C12.5875 22.6094 11.767 21.7889 11.767 20.7768C11.767 20.5211 11.4899 20.3606 11.2678 20.4888C10.3913 20.9949 9.27006 20.6948 8.76384 19.818L7.65797 17.9026ZM9.07916 16.6974C8.91962 16.7895 8.86512 16.9935 8.957 17.1526L10.0629 19.068C10.1547 19.2271 10.3584 19.2818 10.5178 19.1898C11.7392 18.4846 13.267 19.3656 13.267 20.7768C13.267 20.9605 13.4159 21.1094 13.5996 21.1094H15.8119C15.9957 21.1094 16.1448 20.9603 16.1448 20.7764C16.1448 19.3657 17.672 18.4836 18.8939 19.1891C19.0531 19.281 19.2566 19.2264 19.3485 19.0673L20.4548 17.1512C20.5465 16.9923 20.4921 16.7888 20.3329 16.6968C19.1119 15.9919 19.1106 14.2287 20.3325 13.5233C20.4913 13.4316 20.5458 13.2285 20.4541 13.0696L19.3474 11.1528C19.2556 10.9938 19.0523 10.9394 18.8934 11.0312C17.6715 11.7366 16.1448 10.8542 16.1448 9.44397C16.1448 9.2601 15.9957 9.11114 15.8121 9.11114L13.5994 9.11115C13.4158 9.11115 13.267 9.25997 13.267 9.44355C13.267 10.8543 11.7397 11.7356 10.5183 11.0304C10.3592 10.9385 10.1558 10.9931 10.064 11.1521L8.95773 13.0682C8.86583 13.2273 8.92037 13.4308 9.07953 13.5227C10.3018 14.2284 10.3006 15.9922 9.07916 16.6974Z"
                                            fill="currentColor" />
                                    </svg>


                                    <!-- Text -->
                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        Production
                                    </span>

                                    <!-- Arrow -->
                                    <svg class="menu-item-arrow absolute right-2.5 top-1/2 -translate-y-1/2 stroke-current"
                                        :class="[selected === 'Production' ? 'menu-item-arrow-active' : 'menu-item-arrow-inactive', sidebarToggle ? 'lg:hidden' : '']"
                                        width="20" height="20" viewBox="0 0 20 20" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path d="M4.79175 7.39584L10.0001 12.6042L15.2084 7.39585" stroke="currentColor"
                                            stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </a>

                                <!-- Dropdown Menu Start -->
                                <div class="overflow-hidden transform translate"
                                    :class="selected === 'Production' ? 'block' : 'hidden'">
                                    <ul :class="sidebarToggle ? 'xl:hidden' : 'flex'"
                                        class="menu-dropdown mt-2 flex flex-col gap-1 pl-9 rtl:pr-9 rtl:pl-0">

                                        @canany(['join-foam.view','join-foam.track'])
                                        <li>
                                            <a href="{{ route('join-foam') }}"
                                                class="menu-item group {{ request()->routeIs('join-foam') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Join Foam
                                            </a>
                                        </li>
                                        @endcanany
                                        @can('join-wip.view')
                                        <li>
                                            <a href="{{ route('join-wip.index') }}"
                                                class="menu-item group {{ request()->routeIs('join-wip.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Join WIP
                                            </a>
                                        </li>
                                        @endcan
                                        @can('join-fabric.view')
                                        <li>
                                            <a href="{{ route('join-fabric.index') }}"
                                                class="menu-item group {{ request()->routeIs('join-fabric.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Join Fabric
                                            </a>
                                        </li>
                                        @endcan
                                        @can('maketory.view')
                                        <li>
                                            <a href="{{ route('maketory') }}"
                                                class="menu-item group {{ request()->routeIs('maketory', 'maketory.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Maketory
                                            </a>
                                        </li>
                                        @endcan
                                        @can('downtime.view')
                                        <li>
                                            <a href="{{ route('downtime') }}"
                                                class="menu-item group {{ request()->routeIs('downtime', 'downtime.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Downtime
                                            </a>
                                        </li>
                                        @endcan
                                    </ul>
                                </div>
                                <!-- Dropdown Menu End -->
                            </li>
                            @endcanany
                            <!-- Menu Production -->
                        </ul>
                    </div>
                    @endcanany

                    <!-- Menu Group 4-->
                    @canany(['fabric-receiving.view', 'foam-receiving.view', 'scrim-receiving.view',
                    'warehouse-fabric.view', 'warehouse-foam.view',
                    'warehouse-scrim.view', 'warehouse-wip.view', 'finish-good.view'])
                    <div>
                        <h3 class="mb-4 text-xs leading-5 text-gray-400 uppercase">
                            <span class="menu-group-title" :class="sidebarToggle ? 'xl:hidden' : ''">QUALITY</span>

                            <svg :class="sidebarToggle ? 'lg:block hidden' : 'hidden'"
                                class="mx-auto fill-current menu-group-icon" width="24" height="24" viewBox="0 0 24 24"
                                fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M5.99915 10.2451C6.96564 10.2451 7.74915 11.0286 7.74915 11.9951V12.0051C7.74915 12.9716 6.96564 13.7551 5.99915 13.7551C5.03265 13.7551 4.24915 12.9716 4.24915 12.0051V11.9951C4.24915 11.0286 5.03265 10.2451 5.99915 10.2451ZM17.9991 10.2451C18.9656 10.2451 19.7491 11.0286 19.7491 11.9951V12.0051C19.7491 12.9716 18.9656 13.7551 17.9991 13.7551C17.0326 13.7551 16.2491 12.9716 16.2491 12.0051V11.9951C16.2491 11.0286 17.0326 10.2451 17.9991 10.2451ZM13.7491 11.9951C13.7491 11.0286 12.9656 10.2451 11.9991 10.2451C11.0326 10.2451 10.2491 11.0286 10.2491 11.9951V12.0051C10.2491 12.9716 11.0326 13.7551 11.9991 13.7551C12.9656 13.7551 13.7491 12.9716 13.7491 12.0051V11.9951Z"
                                    fill="" />
                            </svg>
                        </h3>

                        <ul class="mb-6 flex flex-col gap-1">
                            <!-- Menu Quality -->
                            @canany(['fabric-receiving.view', 'foam-receiving.view', 'scrim-receiving.view'])
                            <li>
                                <a href="#" @click.prevent="selected = (selected === 'Receiving' ? '' : 'Receiving')"
                                    class="menu-item group {{ $selectedMenu === 'Receiving' ? 'menu-item-active' : 'menu-item-inactive' }}">

                                    <!-- Quality Icon -->
                                    <svg class="{{ $selectedMenu === 'Receiving' ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="24" height="25" viewBox="0 0 24 25" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M11.9996 2.125C12.2851 2.125 12.5459 2.28707 12.6722 2.54308L15.3264 7.9211L21.2614 8.78351C21.5439 8.82456 21.7786 9.02244 21.8669 9.29395C21.9551 9.56546 21.8815 9.86351 21.6771 10.0628L17.3825 14.249L18.3963 20.16C18.4445 20.4414 18.3289 20.7257 18.0979 20.8936C17.867 21.0614 17.5608 21.0835 17.3081 20.9506L11.9996 18.1598L6.69122 20.9506C6.43853 21.0835 6.13233 21.0614 5.90137 20.8936C5.67041 20.7257 5.55475 20.4414 5.603 20.16L6.61682 14.249L2.32222 10.0628C2.11779 9.86351 2.04421 9.56546 2.13243 9.29395C2.22065 9.02244 2.45536 8.82456 2.73788 8.78351L8.67288 7.9211L11.3271 2.54308C11.4534 2.28707 11.7142 2.125 11.9996 2.125ZM11.9996 4.56966L9.84348 8.93853C9.73423 9.15989 9.52306 9.31331 9.27878 9.34881L4.45745 10.0494L7.94619 13.4501C8.12296 13.6224 8.20362 13.8706 8.16189 14.1139L7.33831 18.9158L11.6506 16.6487C11.8691 16.5338 12.1302 16.5338 12.3486 16.6487L16.661 18.9158L15.8374 14.1139C15.7957 13.8706 15.8763 13.6224 16.0531 13.4501L19.5418 10.0494L14.7205 9.34881C14.4762 9.31331 14.2651 9.15989 14.1558 8.93853L11.9996 4.56966Z"
                                            fill="currentColor" />
                                    </svg>


                                    <!-- Text -->
                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        Receiving
                                    </span>

                                    <!-- Arrow -->
                                    <svg class="menu-item-arrow absolute right-2.5 top-1/2 -translate-y-1/2 stroke-current"
                                        :class="[selected === 'Receiving' ? 'menu-item-arrow-active' : 'menu-item-arrow-inactive', sidebarToggle ? 'lg:hidden' : '']"
                                        width="20" height="20" viewBox="0 0 20 20" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path d="M4.79175 7.39584L10.0001 12.6042L15.2084 7.39585" stroke="currentColor"
                                            stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </a>

                                <!-- Dropdown Menu Start -->
                                <div class="overflow-hidden transform translate"
                                    :class="selected === 'Receiving' ? 'block' : 'hidden'">
                                    <ul :class="sidebarToggle ? 'xl:hidden' : 'flex'"
                                        class="menu-dropdown mt-2 flex flex-col gap-1 pl-9 rtl:pr-9 rtl:pl-0">

                                        @can('foam-receiving.view')
                                        <li>
                                            <a href="{{ route('foam-receiving.index') }}"
                                                class="menu-item group {{ request()->routeIs('foam-receiving.index') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Foam
                                            </a>
                                        </li>
                                        @endcan
                                        @can('scrim-receiving.view')
                                        <li>
                                            <a href="{{ route('scrim-receiving.index') }}"
                                                class="menu-item group {{ request()->routeIs('scrim-receiving.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Scrim
                                            </a>
                                        </li>
                                        @endcan
                                        @can('fabric-receiving.view')
                                        <li>
                                            <a href="{{ route('fabric-receiving.index') }}"
                                                class="menu-item group {{ request()->routeIs('fabric-receiving.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Fabric
                                            </a>
                                        </li>
                                        @endcan
                                    </ul>
                                </div>
                                <!-- Dropdown Menu End -->
                            </li>
                            @endcanany
                            <!-- Menu Quality -->
                            <!-- Menu Warehouse -->
                            @canany(['warehouse-fabric.view', 'warehouse-foam.view', 'warehouse-scrim.view',
                            'warehouse-wip.view', 'finish-good.view'])
                            <li>
                                <a href="#" @click.prevent="selected = (selected === 'Warehouse' ? '' : 'Warehouse')"
                                    class="menu-item group {{ $selectedMenu === 'Warehouse' ? 'menu-item-active' : 'menu-item-inactive' }}">

                                    <!-- Warehouse Icon -->
                                    <svg class="{{ $selectedMenu === 'Warehouse' ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="24" height="24" viewBox="0 0 24 24" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M12.45 4.90342C12.1833 4.70342 11.8167 4.70342 11.55 4.90342L5.05 9.77842C4.86115 9.92006 4.75 10.1423 4.75 10.3784V18.4998C4.75 18.9141 5.08579 19.2498 5.5 19.2498H9V16.9998C9 15.343 10.3431 13.9998 12 13.9998C13.6569 13.9998 15 15.343 15 16.9998V19.2498H18.5C18.9142 19.2498 19.25 18.9141 19.25 18.4998V10.3784C19.25 10.1423 19.1389 9.92006 18.95 9.77842L12.45 4.90342ZM10.65 3.70342C11.45 3.10342 12.55 3.10342 13.35 3.70342L19.85 8.57842C20.4166 9.00334 20.75 9.67021 20.75 10.3784V18.4998C20.75 19.7425 19.7426 20.7498 18.5 20.7498H14.25C13.8358 20.7498 13.5 20.4141 13.5 19.9998V16.9998C13.5 16.1714 12.8284 15.4998 12 15.4998C11.1716 15.4998 10.5 16.1714 10.5 16.9998V19.9998C10.5 20.4141 10.1642 20.7498 9.75 20.7498H5.5C4.25736 20.7498 3.25 19.7425 3.25 18.4998V10.3784C3.25 9.67021 3.58344 9.00334 4.15 8.57842L10.65 3.70342Z"
                                            fill="currentColor" />
                                    </svg>



                                    <!-- Text -->
                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        Warehouse
                                    </span>

                                    <!-- Arrow -->
                                    <svg class="menu-item-arrow absolute right-2.5 top-1/2 -translate-y-1/2 stroke-current"
                                        :class="[selected === 'Warehouse' ? 'menu-item-arrow-active' : 'menu-item-arrow-inactive', sidebarToggle ? 'lg:hidden' : '']"
                                        width="20" height="20" viewBox="0 0 20 20" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path d="M4.79175 7.39584L10.0001 12.6042L15.2084 7.39585" stroke="currentColor"
                                            stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </a>

                                <!-- Dropdown Menu Start -->
                                <div class="overflow-hidden transform translate"
                                    :class="selected === 'Warehouse' ? 'block' : 'hidden'">
                                    <ul :class="sidebarToggle ? 'xl:hidden' : 'flex'"
                                        class="menu-dropdown mt-2 flex flex-col gap-1 pl-9 rtl:pr-9 rtl:pl-0">

                                        @can('warehouse-foam.view')
                                        <li>
                                            <a href="{{ route('warehouse-foam.index') }}"
                                                class="menu-item group {{ request()->routeIs('warehouse-foam.index') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Foam
                                            </a>
                                        </li>
                                        @endcan
                                        @can('warehouse-scrim.view')
                                        <li>
                                            <a href="{{ route('warehouse-scrim.index') }}"
                                                class="menu-item group {{ request()->routeIs('warehouse-scrim.index') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Scrim
                                            </a>
                                        </li>
                                        @endcan
                                        @can('warehouse-wip.view')
                                        <li>
                                            <a href="{{ route('warehouse-wip.index') }}"
                                                class="menu-item group {{ request()->routeIs('warehouse-wip.index') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                WIP
                                            </a>
                                        </li>
                                        @endcan
                                        @can('warehouse-fabric.view')
                                        <li>
                                            <a href="{{ route('warehouse-fabric.index') }}"
                                                class="menu-item group {{ request()->routeIs('warehouse-fabric.index') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Fabric
                                            </a>
                                        </li>
                                        @endcan
                                        @can('finish-good.view')
                                        <li>
                                            <a href="{{ route('warehouse-finish-good.index') }}"
                                                class="menu-item group {{ request()->routeIs('warehouse-finish-good.index', 'warehouse-finish-good.shipping') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Finish Good
                                            </a>
                                        </li>
                                        @endcan
                                    </ul>
                                </div>
                                <!-- Dropdown Menu End -->
                            </li>
                            <!-- Menu Quality -->
                            @endcanany
                        </ul>
                    </div>
                    @endcanany

                    <!-- Menu Group 5-->
                    @canany(['warehouse-foam-summary.view', 'warehouse-scrim-summary.view',
                    'warehouse-fabric-summary.view', 'warehouse-wip-summary.view', 'finish-good-summary.view',
                    'join-fabric.view', 'join-wip.view', 'join-foam.view', 'join-foam.track'])
                    <div>
                        <h3 class="mb-4 text-xs leading-5 text-gray-400 uppercase">
                            <span class="menu-group-title" :class="sidebarToggle ? 'xl:hidden' : ''">REPORT</span>

                            <svg :class="sidebarToggle ? 'lg:block hidden' : 'hidden'"
                                class="mx-auto fill-current menu-group-icon" width="24" height="24" viewBox="0 0 24 24"
                                fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M5.99915 10.2451C6.96564 10.2451 7.74915 11.0286 7.74915 11.9951V12.0051C7.74915 12.9716 6.96564 13.7551 5.99915 13.7551C5.03265 13.7551 4.24915 12.9716 4.24915 12.0051V11.9951C4.24915 11.0286 5.03265 10.2451 5.99915 10.2451ZM17.9991 10.2451C18.9656 10.2451 19.7491 11.0286 19.7491 11.9951V12.0051C17.9991 13.7551 17.0326 13.7551 16.2491 12.0051V11.9951C16.2491 11.0286 17.0326 10.2451 17.9991 10.2451ZM13.7491 11.9951C13.7491 11.0286 12.9656 10.2451 11.9991 10.2451C11.0326 10.2451 10.2491 11.0286 10.2491 11.9951V12.0051C10.2491 12.9716 11.0326 13.7551 11.9991 13.7551C12.9656 13.7551 13.7491 12.9716 13.7491 12.0051V11.9951Z"
                                    fill="" />
                            </svg>
                        </h3>

                        <ul class="mb-6 flex flex-col gap-1">
                            @canany(['warehouse-foam-summary.view', 'warehouse-scrim-summary.view',
                            'warehouse-fabric-summary.view', 'warehouse-wip-summary.view', 'finish-good-summary.view'])
                            <li>
                                <a href="#" @click.prevent="selected = (selected === 'Summary' ? '' : 'Summary')"
                                    class="menu-item group {{ $selectedMenu === 'Summary' ? 'menu-item-active' : 'menu-item-inactive' }}">
                                    <svg class="{{ $selectedMenu === 'Summary' ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="24" height="24" viewBox="0 0 24 24" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path d="M4 19V5m0 14h16M8 15l3-4 3 2 5-6" stroke="currentColor"
                                            stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        Summary
                                    </span>
                                    <svg class="menu-item-arrow absolute right-2.5 top-1/2 -translate-y-1/2 stroke-current"
                                        :class="[selected === 'Summary' ? 'menu-item-arrow-active' : 'menu-item-arrow-inactive', sidebarToggle ? 'lg:hidden' : '']"
                                        width="20" height="20" viewBox="0 0 20 20" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path d="M4.79175 7.39584L10.0001 12.6042L15.2084 7.39585" stroke="currentColor"
                                            stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </a>
                                <div class="overflow-hidden transform translate"
                                    :class="selected === 'Summary' ? 'block' : 'hidden'">
                                    <ul :class="sidebarToggle ? 'xl:hidden' : 'flex'"
                                        class="menu-dropdown mt-2 flex flex-col gap-1 pl-9 rtl:pr-9 rtl:pl-0">
                                        @can('warehouse-foam-summary.view')
                                        <li>
                                            <a href="{{ route('warehouse-foam.summary.index') }}"
                                                class="menu-item group {{ request()->routeIs('warehouse-foam.summary.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Foam
                                            </a>
                                        </li>
                                        @endcan
                                        @can('warehouse-scrim-summary.view')
                                        <li>
                                            <a href="{{ route('warehouse-scrim.summary.index') }}"
                                                class="menu-item group {{ request()->routeIs('warehouse-scrim.summary.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Scrim
                                            </a>
                                        </li>
                                        @endcan
                                        @can('warehouse-fabric-summary.view')
                                        <li>
                                            <a href="{{ route('warehouse-fabric.summary.index') }}"
                                                class="menu-item group {{ request()->routeIs('warehouse-fabric.summary.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Fabric
                                            </a>
                                        </li>
                                        @endcan
                                        @can('warehouse-wip-summary.view')
                                        <li>
                                            <a href="{{ route('warehouse-wip.summary.index') }}"
                                                class="menu-item group {{ request()->routeIs('warehouse-wip.summary.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                WIP
                                            </a>
                                        </li>
                                        @endcan
                                        @can('finish-good-summary.view')
                                        <li>
                                            <a href="{{ route('warehouse-finish-good.summary.index') }}"
                                                class="menu-item group {{ request()->routeIs('warehouse-finish-good.summary.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Finish Good
                                            </a>
                                        </li>
                                        @endcan
                                    </ul>
                                </div>
                            </li>
                            @endcanany
                            @canany(['join-fabric.view', 'join-wip.view', 'join-foam.view', 'join-foam.track'])
                            <li>
                                <a href="#" @click.prevent="selected = (selected === 'Report' ? '' : 'Report')"
                                    class="menu-item group {{ $selectedMenu === 'Report' ? 'menu-item-active' : 'menu-item-inactive' }}">
                                    <svg class="{{ $selectedMenu === 'Report' ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="24" height="25" viewBox="0 0 24 25" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path
                                            d="M9.7 5.85C9.41672 5.47229 8.97214 5.25 8.5 5.25H4.25C3.42157 5.25 2.75 5.92157 2.75 6.75V18.75C2.75 19.5784 3.42157 20.25 4.25 20.25H19.75C20.5784 20.25 21.25 19.5784 21.25 18.75V9.75C21.25 8.92157 20.5784 8.25 19.75 8.25H12.25C11.7779 8.25 11.3333 8.02771 11.05 7.65L9.7 5.85Z"
                                            stroke="currentColor" stroke-width="1.5" stroke-linecap="round"
                                            stroke-linejoin="round" />
                                    </svg>

                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        Report
                                    </span>
                                    <svg class="menu-item-arrow absolute right-2.5 top-1/2 -translate-y-1/2 stroke-current"
                                        :class="[selected === 'Report' ? 'menu-item-arrow-active' : 'menu-item-arrow-inactive', sidebarToggle ? 'lg:hidden' : '']"
                                        width="20" height="20" viewBox="0 0 20 20" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path d="M4.79175 7.39584L10.0001 12.6042L15.2084 7.39585" stroke="currentColor"
                                            stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </a>
                                <div class="overflow-hidden transform translate"
                                    :class="selected === 'Report' ? 'block' : 'hidden'">
                                    <ul :class="sidebarToggle ? 'xl:hidden' : 'flex'"
                                        class="menu-dropdown mt-2 flex flex-col gap-1 pl-9 rtl:pr-9 rtl:pl-0">
                                        @can('join-fabric.view')
                                        <li>
                                            <a href="{{ route('reports.join-fabric.index') }}"
                                                class="menu-item group {{ request()->routeIs('reports.join-fabric.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Join Fabric
                                            </a>
                                        </li>
                                        @endcan
                                        @can('join-wip.view')
                                        <li>
                                            <a href="{{ route('reports.join-wip.index') }}"
                                                class="menu-item group {{ request()->routeIs('reports.join-wip.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Join WIP
                                            </a>
                                        </li>
                                        @endcan
                                        @canany(['join-foam.view', 'join-foam.track'])
                                        <li>
                                            <a href="{{ route('reports.join-foam.index') }}"
                                                class="menu-item group {{ request()->routeIs('reports.join-foam.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Join Foam
                                            </a>
                                        </li>
                                        @endcanany
                                    </ul>
                                </div>
                            </li>
                            @endcanany
                        </ul>
                    </div>
                    @endcanany

                    <!-- Menu Group Kalibrasi -->
                    @canany(['calibration-master.view', 'calibration-internal.view', 'calibration-external.view',
                    'calibration-master-schedule.view'])
                    <div>
                        <h3 class="mb-4 text-xs leading-5 text-gray-400 uppercase">
                            <span class="menu-group-title" :class="sidebarToggle ? 'xl:hidden' : ''">Kalibrasi</span>

                            <svg :class="sidebarToggle ? 'lg:block hidden' : 'hidden'"
                                class="mx-auto fill-current menu-group-icon" width="24" height="24" viewBox="0 0 24 24"
                                fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M5.99915 10.2451C6.96564 10.2451 7.74915 11.0286 7.74915 11.9951V12.0051C7.74915 12.9716 6.96564 13.7551 5.99915 13.7551C5.03265 13.7551 4.24915 12.9716 4.24915 12.0051V11.9951C4.24915 11.0286 5.03265 10.2451 5.99915 10.2451ZM17.9991 10.2451C18.9656 10.2451 19.7491 11.0286 19.7491 11.9951V12.0051C19.7491 12.9716 18.9656 13.7551 17.9991 13.7551C17.0326 13.7551 16.2491 12.9716 16.2491 12.0051V11.9951C16.2491 11.0286 17.0326 10.2451 17.9991 10.2451ZM13.7491 11.9951C13.7491 11.0286 12.9656 10.2451 11.9991 10.2451C11.0326 10.2451 10.2491 11.0286 10.2491 11.9951V12.0051C10.2491 12.9716 11.0326 13.7551 11.9991 13.7551C12.9656 13.7551 13.7491 12.9716 13.7491 12.0051V11.9951Z"
                                    fill="" />
                            </svg>
                        </h3>

                        <ul class="mb-6 flex flex-col gap-1">
                            <li>
                                <a href="#" @click.prevent="selected = (selected === 'Kalibrasi' ? '' : 'Kalibrasi')"
                                    class="menu-item group {{ $selectedMenu === 'Kalibrasi' ? 'menu-item-active' : 'menu-item-inactive' }}">
                                    <svg class="{{ $selectedMenu === 'Kalibrasi' ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="24" height="25" viewBox="0 0 24 25"
                                        fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M4 5.5H20V19.5H4V5.5Z" stroke="currentColor" stroke-width="1.5"
                                            stroke-linejoin="round" />
                                        <path d="M8 9.5H16M8 13.5H16M8 17.5H12" stroke="currentColor" stroke-width="1.5"
                                            stroke-linecap="round" />
                                    </svg>
                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        Kalibrasi
                                    </span>
                                    <svg class="menu-item-arrow absolute right-2.5 top-1/2 -translate-y-1/2 stroke-current"
                                        :class="[
                                            selected === 'Kalibrasi' && {{ $selectedMenu === 'Kalibrasi' ? 'true' : 'false' }}
                                                ? 'menu-item-arrow-active'
                                                : (selected === 'Kalibrasi' ? 'menu-item-arrow-inactive rotate-180' : 'menu-item-arrow-inactive'),
                                            sidebarToggle ? 'lg:hidden' : ''
                                        ]"
                                        width="20" height="20" viewBox="0 0 20 20" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path d="M4.79175 7.39584L10.0001 12.6042L15.2084 7.39585" stroke="currentColor"
                                            stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </a>

                                <div class="overflow-hidden transform translate"
                                    :class="selected === 'Kalibrasi' ? 'block' : 'hidden'">
                                    <ul :class="sidebarToggle ? 'xl:hidden' : 'flex'"
                                        class="menu-dropdown mt-2 flex flex-col gap-1 pl-9 rtl:pr-9 rtl:pl-0">
                                        @can('calibration-master.view')
                                        <li>
                                            <a href="{{ route('calibration-master') }}"
                                                class="menu-item {{ request()->routeIs('calibration-master', 'calibration-master.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Master Alat
                                            </a>
                                        </li>
                                        @endcan
                                        @can('calibration-internal.view')
                                        <li>
                                            <a href="{{ route('calibration-internal') }}"
                                                class="menu-item {{ request()->routeIs('calibration-internal*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Schedule Internal
                                            </a>
                                        </li>
                                        @endcan
                                        @can('calibration-external.view')
                                        <li>
                                            <a href="{{ route('calibration-external') }}"
                                                class="menu-item {{ request()->routeIs('calibration-external*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Schedule External
                                            </a>
                                        </li>
                                        @endcan
                                        @can('calibration-master-schedule.view')
                                        <li>
                                            <a href="{{ route('calibration-master-schedule') }}"
                                                class="menu-item {{ request()->routeIs('calibration-master-schedule*') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Schedule Master Alat
                                            </a>
                                        </li>
                                        @endcan
                                    </ul>
                                </div>
                            </li>
                        </ul>
                    </div>
                    @endcanany

                    @canany(['role.view', 'user.view', 'backup.view', 'version.view'])
                    <!-- Menu Group 6-->
                    <div>
                        <h3 class="mb-4 text-xs leading-5 text-gray-400 uppercase">
                            <span class="menu-group-title" :class="sidebarToggle ? 'xl:hidden' : ''">Setting</span>

                            <svg :class="sidebarToggle ? 'lg:block hidden' : 'hidden'"
                                class="mx-auto fill-current menu-group-icon" width="24" height="24" viewBox="0 0 24 24"
                                fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M5.99915 10.2451C6.96564 10.2451 7.74915 11.0286 7.74915 11.9951V12.0051C7.74915 12.9716 6.96564 13.7551 5.99915 13.7551C5.03265 13.7551 4.24915 12.9716 4.24915 12.0051V11.9951C4.24915 11.0286 5.03265 10.2451 5.99915 10.2451ZM17.9991 10.2451C18.9656 10.2451 19.7491 11.0286 19.7491 11.9951V12.0051C19.7491 12.9716 18.9656 13.7551 17.9991 13.7551C17.0326 13.7551 16.2491 12.9716 16.2491 12.0051V11.9951C16.2491 11.0286 17.0326 10.2451 17.9991 10.2451ZM13.7491 11.9951C13.7491 11.0286 12.9656 10.2451 11.9991 10.2451C11.0326 10.2451 10.2491 11.0286 10.2491 11.9951V12.0051C10.2491 12.9716 11.0326 13.7551 11.9991 13.7551C12.9656 13.7551 13.7491 12.9716 13.7491 12.0051V11.9951Z"
                                    fill="" />
                            </svg>
                        </h3>

                        <ul class="mb-6 flex flex-col gap-1">
                            <!-- Menu Setting -->
                            <li>
                                <a href="#" @click.prevent="selected = (selected === 'Setting' ? '' : 'Setting')"
                                    class="menu-item group {{ request()->routeIs('role.index', 'user', 'backup.index', 'settings.version') ? 'menu-item-active' : 'menu-item-inactive' }}">

                                    <!-- Setting Icon -->
                                    <svg class="{{ request()->routeIs('role.index', 'user', 'backup.index', 'settings.version') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}"
                                        width="24" height="25" viewBox="0 0 24 25" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M11.9992 8.7743C9.88118 8.7743 8.16419 10.4913 8.16419 12.6093C8.16419 14.7273 9.88118 16.4443 11.9992 16.4443C14.1172 16.4443 15.8342 14.7273 15.8342 12.6093C15.8342 10.4913 14.1172 8.7743 11.9992 8.7743ZM9.66419 12.6093C9.66419 11.3197 10.7096 10.2743 11.9992 10.2743C13.2888 10.2743 14.3342 11.3197 14.3342 12.6093C14.3342 13.8989 13.2888 14.9443 11.9992 14.9443C10.7096 14.9443 9.66419 13.8989 9.66419 12.6093Z"
                                            fill="currentColor" />
                                        <path fill-rule="evenodd" clip-rule="evenodd"
                                            d="M2.5809 8.9224C1.96404 9.99083 2.33012 11.357 3.39854 11.9739C3.88777 12.2563 3.88776 12.9625 3.39856 13.2449C2.33013 13.8618 1.96407 15.2279 2.58092 16.2964L4.09692 18.9222C4.71391 19.9908 6.08044 20.3568 7.14896 19.7399C7.63844 19.4573 8.25011 19.8106 8.25011 20.3754C8.25011 21.6092 9.2503 22.6094 10.4841 22.6094H13.5165C14.7502 22.6094 15.7501 21.6091 15.7501 20.3756C15.7501 19.8108 16.3615 19.458 16.8503 19.7402C17.9185 20.357 19.2845 19.991 19.9012 18.9227L21.4176 16.2963C22.0344 15.2279 21.6684 13.8617 20.6 13.2449C20.1108 12.9624 20.1108 12.2563 20.6 11.9739C21.6684 11.3571 22.0345 9.99089 21.4176 8.92247L19.9012 6.29604C19.2845 5.2278 17.9185 4.86179 16.8503 5.47854C16.3615 5.76076 15.7501 5.40794 15.7501 4.84314C15.7501 3.60961 14.7502 2.60938 13.5165 2.60938H10.4841C9.2503 2.60938 8.25011 3.60957 8.25011 4.84337C8.25011 5.40822 7.63842 5.76152 7.14894 5.47892C6.08042 4.86201 4.71388 5.22797 4.09689 6.29663L2.5809 8.9224ZM4.14854 10.6748C3.79755 10.4722 3.6773 10.0234 3.87994 9.6724L5.39593 7.04663C5.59863 6.69554 6.04772 6.57518 6.39894 6.77796C7.88811 7.63773 9.75011 6.56327 9.75011 4.84337C9.75011 4.43799 10.0787 4.10937 10.4841 4.10937L13.5165 4.10937C13.9216 4.10937 14.2501 4.43788 14.2501 4.84314C14.2501 6.56227 16.1112 7.63733 17.6003 6.77758C17.9511 6.57504 18.3997 6.69524 18.6022 7.04604L20.1186 9.67247C20.3212 10.0234 20.201 10.4722 19.85 10.6749C18.3608 11.5346 18.3608 13.6841 19.85 14.5439C20.2009 14.7465 20.3212 15.1953 20.1186 15.5463L18.6022 18.1727C18.3996 18.5235 17.9511 18.6437 17.6003 18.4412C16.1112 17.5815 14.2501 18.6565 14.2501 20.3756C14.2501 20.7809 13.9216 21.1094 13.5165 21.1094H10.4841C10.0787 21.1094 9.75011 20.7808 9.75011 20.3754C9.75011 18.6555 7.88812 17.5811 6.39896 18.4408C6.04774 18.6436 5.59866 18.5232 5.39596 18.1722L3.87996 15.5464C3.67732 15.1954 3.79757 14.7466 4.14856 14.5439C5.63778 13.6841 5.63775 11.5346 4.14854 10.6748Z"
                                            fill="currentColor" />
                                    </svg>


                                    <!-- Text -->
                                    <span class="menu-item-text" :class="sidebarToggle ? 'xl:hidden' : ''">
                                        Setting
                                    </span>

                                    <!-- Arrow -->
                                    <svg class="menu-item-arrow absolute right-2.5 top-1/2 -translate-y-1/2 stroke-current"
                                        :class="[selected === 'Setting' ? 'menu-item-arrow-active' : 'menu-item-arrow-inactive', sidebarToggle ? 'lg:hidden' : '']"
                                        width="20" height="20" viewBox="0 0 20 20" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path d="M4.79175 7.39584L10.0001 12.6042L15.2084 7.39585" stroke="currentColor"
                                            stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </a>

                                <!-- Dropdown Menu Start -->
                                <div class="overflow-hidden transform translate"
                                    :class="selected === 'Setting' ? 'block' : 'hidden'">
                                    <ul :class="sidebarToggle ? 'xl:hidden' : 'flex'"
                                        class="menu-dropdown mt-2 flex flex-col gap-1 pl-9 rtl:pr-9 rtl:pl-0">

                                        @can('role.view')
                                        <li>
                                            <a href="{{ route('role.index') }}"
                                                class="menu-item group {{ request()->routeIs('role.index') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Role & Permission
                                            </a>
                                        </li>
                                        @endcan
                                        @can('user.view')
                                        <li>
                                            <a href="{{ route('user') }}"
                                                class="menu-item group {{ request()->routeIs('user') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                User
                                            </a>
                                        </li>
                                        @endcan
                                        @can('backup.view')
                                        <li>
                                            <a href="{{ route('backup.index') }}"
                                                class="menu-item group {{ request()->routeIs('backup.index') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Backup Data
                                            </a>
                                        </li>
                                        @endcan
                                        @can('version.view')
                                        <li>
                                            <a href="{{ route('settings.version') }}"
                                                class="menu-item group {{ request()->routeIs('settings.version') ? 'menu-item-active' : 'menu-item-inactive' }}">
                                                Version
                                            </a>
                                        </li>
                                        @endcan
                                    </ul>
                                </div>
                                <!-- Dropdown Menu End -->
                            </li>
                            <!-- Menu Quality -->
                        </ul>
                    </div>
                    @endcanany
                </nav>
                <!-- Sidebar Menu -->
            </div>
            <div class="mt-auto border-t border-gray-200 py-4 dark:border-gray-800">
                <a href="{{ route('settings.version') }}"
                    class="flex items-center justify-center text-xs font-medium text-gray-500 transition hover:text-brand-500 dark:text-gray-400 dark:hover:text-brand-400"
                    :class="sidebarToggle ? 'xl:hidden' : ''">
                    {{ config('version.number') }}
                </a>
            </div>
        </aside>

        <!-- ===== Sidebar End ===== -->

        <button type="button" @click.stop="sidebarToggle = false" :aria-hidden="!sidebarToggle"
            :tabindex="sidebarToggle ? 0 : -1" :style="sidebarToggle
                ? 'left: 18.125rem; transform: translateX(-50%); opacity: 1; pointer-events: auto'
                : 'left: 18.125rem; transform: translateX(calc(-290px - 50%)); opacity: 0; pointer-events: none'"
            aria-label="Tutup menu"
            class="fixed top-4 z-99 flex h-10 w-10 items-center justify-center rounded-lg bg-white text-gray-600 shadow-md transition-all duration-300 xl:hidden dark:bg-gray-800 dark:text-gray-300">
            <svg class="fill-current" width="24" height="24" viewBox="0 0 24 24" fill="none"
                xmlns="http://www.w3.org/2000/svg">
                <path fill-rule="evenodd" clip-rule="evenodd"
                    d="M6.21967 7.28131C5.92678 6.98841 5.92678 6.51354 6.21967 6.22065C6.51256 5.92775 6.98744 5.92775 7.28033 6.22065L11.999 10.9393L16.7176 6.22078C17.0105 5.92789 17.4854 5.92788 17.7782 6.22078C18.0711 6.51367 18.0711 6.98855 17.7782 7.28144L13.0597 12L17.7782 16.7186C18.0711 17.0115 18.0711 17.4863 17.7782 17.7792C17.4854 18.0721 17.0105 18.0721 16.7176 17.7792L11.999 13.0607L7.28033 17.7794C6.98744 18.0722 6.51256 18.0722 6.21967 17.7794C5.92678 17.4865 5.92678 17.0116 6.21967 16.7187L10.9384 12L6.21967 7.28131Z"
                    fill="" />
            </svg>
        </button>

        <!-- ===== Content Area Start ===== -->
        <div
            class="content-area relative flex flex-col flex-1 overflow-x-hidden overflow-y-auto {{ request()->routeIs('dashboard') ? 'dashboard-content-area' : '' }} {{ request()->routeIs('dashboard.production.realtime') ? 'production-realtime-content-area' : '' }}">
            <!-- Small Device Overlay Start -->
            <div @click="sidebarToggle = false"
                :class="sidebarToggle ? 'opacity-100 pointer-events-auto' : 'opacity-0 pointer-events-none'"
                class="fixed w-full h-screen z-40 opacity-0 transition-all duration-300 xl:hidden bg-gray-900/50"></div>
            <!-- Small Device Overlay End -->

            <!-- ===== Header Start ===== -->
            <header x-data="{menuToggle: false}"
                class="sticky top-0 z-30 flex w-full border-gray-200 bg-white xl:border-b dark:border-gray-800 dark:bg-gray-900">
                <div class="flex grow flex-col items-center justify-between xl:flex-row xl:px-6">
                    <div
                        class="flex w-full items-center justify-between gap-2 border-b border-gray-200 px-3 py-3 sm:gap-4 lg:py-4 xl:justify-normal xl:border-b-0 xl:px-0 dark:border-gray-800">
                        <!-- Hamburger Toggle BTN -->
                        <button
                            :class="sidebarToggle ? 'hidden xl:flex xl:bg-transparent dark:xl:bg-transparent bg-gray-100 dark:bg-gray-800' : ''"
                            class="fs-hide z-99999 flex h-10 w-10 items-center justify-center rounded-lg border-gray-200 text-gray-500 xl:h-11 xl:w-11 xl:border dark:border-gray-800 dark:text-gray-400"
                            :aria-label="window.innerWidth >= 1280
                                ? (desktopSidebarPinnedOpen ? 'Minimalkan sidebar' : 'Buka sidebar')
                                : (sidebarToggle ? 'Tutup sidebar' : 'Buka sidebar')" @click.stop="
                                if (window.innerWidth >= 1280) {
                                    desktopSidebarPinnedOpen = !desktopSidebarPinnedOpen;
                                    localStorage.setItem('desktopSidebarPinnedOpen', String(desktopSidebarPinnedOpen));
                                    sidebarToggle = !desktopSidebarPinnedOpen;
                                } else {
                                    sidebarToggle = !sidebarToggle;
                                }
                            ">
                            <svg class="hidden fill-current xl:block" width="16" height="12" viewBox="0 0 16 12"
                                fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M0.583252 1C0.583252 0.585788 0.919038 0.25 1.33325 0.25H14.6666C15.0808 0.25 15.4166 0.585786 15.4166 1C15.4166 1.41421 15.0808 1.75 14.6666 1.75L1.33325 1.75C0.919038 1.75 0.583252 1.41422 0.583252 1ZM0.583252 11C0.583252 10.5858 0.919038 10.25 1.33325 10.25L14.6666 10.25C15.0808 10.25 15.4166 10.5858 15.4166 11C15.4166 11.4142 15.0808 11.75 14.6666 11.75L1.33325 11.75C0.919038 11.75 0.583252 11.4142 0.583252 11ZM1.33325 5.25C0.919038 5.25 0.583252 5.58579 0.583252 6C0.583252 6.41421 0.919038 6.75 1.33325 6.75L7.99992 6.75C8.41413 6.75 8.74992 6.41421 8.74992 6C8.74992 5.58579 8.41413 5.25 7.99992 5.25L1.33325 5.25Z"
                                    fill="" />
                            </svg>

                            <svg :class="sidebarToggle ? 'hidden' : 'block xl:hidden'" class="fill-current xl:hidden"
                                width="24" height="24" viewBox="0 0 24 24" fill="none"
                                xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M3.25 6C3.25 5.58579 3.58579 5.25 4 5.25L20 5.25C20.4142 5.25 20.75 5.58579 20.75 6C20.75 6.41421 20.4142 6.75 20 6.75L4 6.75C3.58579 6.75 3.25 6.41422 3.25 6ZM3.25 18C3.25 17.5858 3.58579 17.25 4 17.25L20 17.25C20.4142 17.25 20.75 17.5858 20.75 18C20.75 18.4142 20.4142 18.75 20 18.75L4 18.75C3.58579 18.75 3.25 18.4142 3.25 18ZM4 11.25C3.58579 11.25 3.25 11.5858 3.25 12C3.25 12.4142 3.58579 12.75 4 12.75L12 12.75C12.4142 12.75 12.75 12.4142 12.75 12C12.75 11.5858 12.4142 11.25 12 11.25L4 11.25Z"
                                    fill="" />
                            </svg>

                            <!-- cross icon -->
                            <svg :class="sidebarToggle ? 'block xl:hidden' : 'hidden'" class="fill-current" width="24"
                                height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M6.21967 7.28131C5.92678 6.98841 5.92678 6.51354 6.21967 6.22065C6.51256 5.92775 6.98744 5.92775 7.28033 6.22065L11.999 10.9393L16.7176 6.22078C17.0105 5.92789 17.4854 5.92788 17.7782 6.22078C18.0711 6.51367 18.0711 6.98855 17.7782 7.28144L13.0597 12L17.7782 16.7186C18.0711 17.0115 18.0711 17.4863 17.7782 17.7792C17.4854 18.0721 17.0105 18.0721 16.7176 17.7792L11.999 13.0607L7.28033 17.7794C6.98744 18.0722 6.51256 18.0722 6.21967 17.7794C5.92678 17.4865 5.92678 17.0116 6.21967 16.7187L10.9384 12L6.21967 7.28131Z"
                                    fill="" />
                            </svg>
                        </button>
                        <!-- Hamburger Toggle BTN -->

                        <!-- Fullscreen BTN -->
                        <button type="button"
                            x-data="{ fs: false, sync() { const doc = window.parent.document; this.fs = !!(doc.fullscreenElement || doc.webkitFullscreenElement) } }"
                            x-init="['fullscreenchange', 'webkitfullscreenchange'].forEach(e => window.parent.document.addEventListener(e, () => sync()))"
                            @click.stop="toggleFullscreen()" :title="fs ? 'Keluar layar penuh (Esc)' : 'Layar penuh'"
                            :aria-label="fs ? 'Keluar layar penuh' : 'Layar penuh'"
                            class="hidden h-11 w-11 items-center justify-center rounded-lg border border-gray-200 text-gray-500 hover:bg-gray-100 xl:flex dark:border-gray-800 dark:text-gray-400 dark:hover:bg-gray-800">
                            <!-- masuk fullscreen -->
                            <svg x-show="!fs" width="20" height="20" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path
                                    d="M8 3H5a2 2 0 0 0-2 2v3M16 3h3a2 2 0 0 1 2 2v3M8 21H5a2 2 0 0 1-2-2v-3M16 21h3a2 2 0 0 0 2-2v-3" />
                            </svg>
                            <!-- keluar fullscreen -->
                            <svg x-show="fs" x-cloak width="20" height="20" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path
                                    d="M3 8h3a2 2 0 0 0 2-2V3M21 8h-3a2 2 0 0 1-2-2V3M3 16h3a2 2 0 0 1 2 2v3M21 16h-3a2 2 0 0 0-2 2v3" />
                            </svg>
                        </button>
                        <!-- Fullscreen BTN -->

                        <div class="header-clock" aria-label="Tanggal dan waktu saat ini, zona waktu WIB">
                            <span class="header-clock-icon" aria-hidden="true">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="3" y="5" width="18" height="16" rx="3"></rect>
                                    <path d="M16 3v4M8 3v4M3 10h18"></path>
                                </svg>
                            </span>
                            <span class="min-w-0">
                                <span id="headerClockDate" class="header-clock-date block"></span>
                                <span id="headerClockTime" class="header-clock-time block">--:--:--</span>
                            </span>
                            <span class="sr-only">WIB</span>
                        </div>

                        <a href="{{ route('dashboard') }}" class="xl:hidden">
                            <img src="{{ asset('assets/src/images/logo/inoac.png') }}" alt="Logo"
                                style="width: 120px !important; height: auto !important;">
                        </a>

                        <!-- Application nav menu button -->
                        <button
                            class="z-99999 flex h-10 w-10 items-center justify-center rounded-lg text-gray-700 hover:bg-gray-100 xl:hidden dark:text-gray-400 dark:hover:bg-gray-800"
                            :class="menuToggle ? 'bg-gray-100 dark:bg-gray-800' : ''"
                            @click.stop="menuToggle = !menuToggle">
                            <svg class="fill-current" width="24" height="24" viewBox="0 0 24 24" fill="none"
                                xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M5.99902 10.4951C6.82745 10.4951 7.49902 11.1667 7.49902 11.9951V12.0051C7.49902 12.8335 6.82745 13.5051 5.99902 13.5051C5.1706 13.5051 4.49902 12.8335 4.49902 12.0051V11.9951C4.49902 11.1667 5.1706 10.4951 5.99902 10.4951ZM17.999 10.4951C18.8275 10.4951 19.499 11.1667 19.499 11.9951V12.0051C19.499 12.8335 18.8275 13.5051 17.999 13.5051C17.1706 13.5051 16.499 12.8335 16.499 12.0051V11.9951C16.499 11.1667 17.1706 10.4951 17.999 10.4951ZM13.499 11.9951C13.499 11.1667 12.8275 10.4951 11.999 10.4951C11.1706 10.4951 10.499 11.1667 10.499 11.9951V12.0051C10.499 12.8335 11.1706 13.5051 11.999 13.5051C12.8275 13.5051 13.499 12.8335 13.499 12.0051V11.9951Z"
                                    fill="" />
                            </svg>
                        </button>
                        <!-- Application nav menu button -->

                    </div>

                    <div :class="menuToggle ? 'flex' : 'hidden'"
                        class="shadow-theme-md w-full items-center justify-between gap-4 px-5 py-4 xl:flex xl:justify-end xl:px-0 xl:shadow-none">
                        <div class="2xsm:gap-3 flex items-center gap-2">
                            <!-- Dark Mode Toggler -->
                            <button type="button" aria-label="Ubah tema warna" :aria-pressed="darkMode"
                                class="hover:text-dark-900 relative flex h-11 w-11 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white"
                                @click.prevent="darkMode = !darkMode; document.documentElement.classList.toggle('dark', darkMode); localStorage.setItem('darkMode', JSON.stringify(darkMode))">
                                <svg class="hidden dark:block" width="20" height="20" viewBox="0 0 20 20" fill="none"
                                    xmlns="http://www.w3.org/2000/svg">
                                    <path fill-rule="evenodd" clip-rule="evenodd"
                                        d="M9.99998 1.5415C10.4142 1.5415 10.75 1.87729 10.75 2.2915V3.5415C10.75 3.95572 10.4142 4.2915 9.99998 4.2915C9.58577 4.2915 9.24998 3.95572 9.24998 3.5415V2.2915C9.24998 1.87729 9.58577 1.5415 9.99998 1.5415ZM10.0009 6.79327C8.22978 6.79327 6.79402 8.22904 6.79402 10.0001C6.79402 11.7712 8.22978 13.207 10.0009 13.207C11.772 13.207 13.2078 11.7712 13.2078 10.0001C13.2078 8.22904 11.772 6.79327 10.0009 6.79327ZM5.29402 10.0001C5.29402 7.40061 7.40135 5.29327 10.0009 5.29327C12.6004 5.29327 14.7078 7.40061 14.7078 10.0001C14.7078 12.5997 12.6004 14.707 10.0009 14.707C7.40135 14.707 5.29402 12.5997 5.29402 10.0001ZM15.9813 5.08035C16.2742 4.78746 16.2742 4.31258 15.9813 4.01969C15.6884 3.7268 15.2135 3.7268 14.9207 4.01969L14.0368 4.90357C13.7439 5.19647 13.7439 5.67134 14.0368 5.96423C14.3297 6.25713 14.8045 6.25713 15.0974 5.96423L15.9813 5.08035ZM18.4577 10.0001C18.4577 10.4143 18.1219 10.7501 17.7077 10.7501H16.4577C16.0435 10.7501 15.7077 10.4143 15.7077 10.0001C15.7077 9.58592 16.0435 9.25013 16.4577 9.25013H17.7077C18.1219 9.25013 18.4577 9.58592 18.4577 10.0001ZM14.9207 15.9806C15.2135 16.2735 15.6884 16.2735 15.9813 15.9806C16.2742 15.6877 16.2742 15.2128 15.9813 14.9199L15.0974 14.036C14.8045 13.7431 14.3297 13.7431 14.0368 14.036C13.7439 14.3289 13.7439 14.8038 14.0368 15.0967L14.9207 15.9806ZM9.99998 15.7088C10.4142 15.7088 10.75 16.0445 10.75 16.4588V17.7088C10.75 18.123 10.4142 18.4588 9.99998 18.4588C9.58577 18.4588 9.24998 18.123 9.24998 17.7088V16.4588C9.24998 16.0445 9.58577 15.7088 9.99998 15.7088ZM5.96356 15.0972C6.25646 14.8043 6.25646 14.3295 5.96356 14.0366C5.67067 13.7437 5.1958 13.7437 4.9029 14.0366L4.01902 14.9204C3.72613 15.2133 3.72613 15.6882 4.01902 15.9811C4.31191 16.274 4.78679 16.274 5.07968 15.9811L5.96356 15.0972ZM4.29224 10.0001C4.29224 10.4143 3.95645 10.7501 3.54224 10.7501H2.29224C1.87802 10.7501 1.54224 10.4143 1.54224 10.0001C1.54224 9.58592 1.87802 9.25013 2.29224 9.25013H3.54224C3.95645 9.25013 4.29224 9.58592 4.29224 10.0001ZM4.9029 5.9637C5.1958 6.25659 5.67067 6.25659 5.96356 5.9637C6.25646 5.6708 6.25646 5.19593 5.96356 4.90303L5.07968 4.01915C4.78679 3.72626 4.31191 3.72626 4.01902 4.01915C3.72613 4.31204 3.72613 4.78692 4.01902 5.07981L4.9029 5.9637Z"
                                        fill="currentColor" />
                                </svg>
                                <svg class="dark:hidden" width="20" height="20" viewBox="0 0 20 20" fill="none"
                                    xmlns="http://www.w3.org/2000/svg">
                                    <path
                                        d="M17.4547 11.97L18.1799 12.1611C18.265 11.8383 18.1265 11.4982 17.8401 11.3266C17.5538 11.1551 17.1885 11.1934 16.944 11.4207L17.4547 11.97ZM8.0306 2.5459L8.57989 3.05657C8.80718 2.81209 8.84554 2.44682 8.67398 2.16046C8.50243 1.8741 8.16227 1.73559 7.83948 1.82066L8.0306 2.5459ZM12.9154 13.0035C9.64678 13.0035 6.99707 10.3538 6.99707 7.08524H5.49707C5.49707 11.1823 8.81835 14.5035 12.9154 14.5035V13.0035ZM16.944 11.4207C15.8869 12.4035 14.4721 13.0035 12.9154 13.0035V14.5035C14.8657 14.5035 16.6418 13.7499 17.9654 12.5193L16.944 11.4207ZM16.7295 11.7789C15.9437 14.7607 13.2277 16.9586 10.0003 16.9586V18.4586C13.9257 18.4586 17.2249 15.7853 18.1799 12.1611L16.7295 11.7789ZM10.0003 16.9586C6.15734 16.9586 3.04199 13.8433 3.04199 10.0003H1.54199C1.54199 14.6717 5.32892 18.4586 10.0003 18.4586V16.9586ZM3.04199 10.0003C3.04199 6.77289 5.23988 4.05695 8.22173 3.27114L7.83948 1.82066C4.21532 2.77574 1.54199 6.07486 1.54199 10.0003H3.04199ZM6.99707 7.08524C6.99707 5.52854 7.5971 4.11366 8.57989 3.05657L7.48132 2.03522C6.25073 3.35885 5.49707 5.13487 5.49707 7.08524H6.99707Z"
                                        fill="currentColor" />
                                </svg>
                            </button>
                            <!-- Dark Mode Toggler -->

                            @canany(['calibration-internal.view', 'calibration-external.view',
                            'calibration-master-schedule.view'])
                            <div class="relative" style="position:relative" x-data="{
                                    open: false,
                                    loading: false,
                                    error: '',
                                    reminders: [],
                                    total: 0,
                                    async refresh() {
                                        if (this.loading) return;
                                        this.loading = true;
                                        this.error = '';
                                        try {
                                            const response = await fetch('{{ route('calibration.reminders') }}', {
                                                headers: { Accept: 'application/json' },
                                                credentials: 'same-origin',
                                            });
                                            if (!response.ok) throw new Error(`Request failed: ${response.status}`);
                                            const data = await response.json();
                                            this.reminders = data.items;
                                            this.total = data.total;
                                        } catch (error) {
                                            console.error('Gagal memuat pengingat kalibrasi.', error);
                                            this.error = 'Pengingat gagal dimuat. Coba buka kembali menu ini.';
                                        } finally {
                                            this.loading = false;
                                        }
                                    }
                                }" x-init="refresh(); window.setInterval(() => refresh(), 300000)"
                                @click.outside="open = false" @keydown.escape.window="open = false">
                                <button type="button"
                                    class="flex h-11 w-11 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white"
                                    :aria-label="`Pengingat kalibrasi, ${total} notifikasi`" :aria-expanded="open"
                                    @click="open = !open; if (open) refresh()">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"
                                        aria-hidden="true">
                                        <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
                                        <path d="M10 21h4" />
                                    </svg>
                                </button>
                                <span x-show="total > 0" x-cloak x-text="total > 9 ? '9+' : total"
                                    class="pointer-events-none flex items-center justify-center rounded-full border border-white bg-error-500 font-semibold leading-none text-white dark:border-gray-900"
                                    style="position:absolute; top:-2px; right:-2px; z-index:10; width:18px; min-width:18px; height:18px; padding:0; font-size:9px"
                                    aria-hidden="true"></span>

                                <section x-show="open" x-cloak x-transition
                                    class="absolute right-0 z-50 mt-3 flex max-w-[calc(100vw-1rem)] flex-col overflow-hidden rounded-xl border border-gray-200 bg-white shadow-theme-lg dark:border-gray-800 dark:bg-gray-900"
                                    style="width:min(410px,calc(100vw - 1rem));max-height:calc(100vh - 6rem)"
                                    aria-label="Daftar pengingat kalibrasi">
                                    <header
                                        class="flex items-start justify-between border-b border-gray-100 px-4 py-3 dark:border-gray-800">
                                        <div>
                                            <h2 class="text-sm font-semibold text-gray-800 dark:text-white/90">Pengingat
                                                Kalibrasi</h2>
                                            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">Pengingat mulai
                                                H-60 hingga aktual tercatat</p>
                                        </div>
                                        <div class="ml-3 flex shrink-0 items-center gap-2">
                                            <span x-text="total"
                                                class="rounded-full bg-brand-50 px-2 py-1 text-xs font-medium text-brand-600 dark:bg-brand-500/10 dark:text-brand-400"></span>
                                            <button type="button" aria-label="Tutup pengingat" @click="open = false"
                                                class="flex h-7 w-7 items-center justify-center rounded-full text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                                    stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                                                    aria-hidden="true">
                                                    <path d="m18 6-12 12M6 6l12 12" />
                                                </svg>
                                            </button>
                                        </div>
                                    </header>

                                    <div class="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain p-2"
                                        style="min-height:0;overflow-y:auto;overscroll-behavior:contain;touch-action:pan-y"
                                        @wheel.stop @touchmove.stop>
                                        <p x-show="loading && reminders.length === 0"
                                            class="px-3 py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                                            Memuat pengingat...</p>
                                        <p x-show="error" x-text="error"
                                            class="px-3 py-6 text-center text-sm text-error-600 dark:text-error-400"
                                            role="alert"></p>
                                        <template x-for="item in reminders" :key="item.id">
                                            <a :href="item.url"
                                                class="flex gap-3 rounded-lg px-3 py-3 transition hover:bg-gray-50 dark:hover:bg-white/[0.03]">
                                                <span
                                                    class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-full"
                                                    :class="item.status === 'late' ? 'bg-error-50 text-error-600 dark:bg-error-500/10 dark:text-error-400' : 'bg-warning-50 text-warning-600 dark:bg-warning-500/10 dark:text-warning-400'">
                                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                                        stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
                                                        stroke-linejoin="round" aria-hidden="true">
                                                        <circle cx="12" cy="12" r="9" />
                                                        <path d="M12 7v5l3 2" />
                                                    </svg>
                                                </span>
                                                <span class="min-w-0 flex-1">
                                                    <span class="flex items-center justify-between gap-2">
                                                        <span
                                                            class="min-w-0 flex-1 truncate text-sm font-medium text-gray-800 dark:text-white/90"
                                                            x-text="`${item.type_label} · ${item.instrument}`"></span>
                                                        <span class="shrink-0 rounded-full px-1.5 py-0.5 font-medium"
                                                            style="font-size:11px;line-height:1.2;padding:2px 6px"
                                                            :class="item.status === 'late' ? 'bg-error-50 text-error-600 dark:bg-error-500/10 dark:text-error-400' : (item.status === 'grace' ? 'bg-warning-50 text-warning-600 dark:bg-warning-500/10 dark:text-warning-400' : 'bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400')"
                                                            x-text="item.status_label"></span>
                                                    </span>
                                                    <span
                                                        class="mt-0.5 block truncate text-xs text-gray-500 dark:text-gray-400"
                                                        x-text="item.name"></span>
                                                    <span class="mt-1 block text-xs text-gray-500 dark:text-gray-400"
                                                        x-text="`Plan ${item.plan_date_label} · Tenggang s.d. ${item.grace_deadline_label}`"></span>
                                                </span>
                                            </a>
                                        </template>
                                        <p x-show="!loading && !error && reminders.length === 0"
                                            class="px-3 py-8 text-center text-sm text-gray-500 dark:text-gray-400">Tidak
                                            ada pengingat kalibrasi.</p>
                                    </div>
                                    <footer class="border-t border-gray-100 p-2 dark:border-gray-800">
                                        <button type="button" @click="refresh()" :disabled="loading"
                                            class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 disabled:cursor-wait disabled:opacity-60 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                                            Perbarui daftar
                                        </button>
                                    </footer>
                                </section>
                            </div>
                            @endcanany
                        </div>

                        <!-- User Area -->
                        <div class="relative" x-data="{
                                   dropdownOpen: false,
                                   scheduleModeOpen: false,
                                   scheduleMode: 'one-shift',
                                   scheduleModeSaving: false,
                                   scheduleModeError: '',
                                   async refreshScheduleMode() {
                                       try {
                                           const response = await fetch('{{ route('settings.schedule-mode.show') }}', {
                                               headers: { Accept: 'application/json' },
                                               credentials: 'same-origin',
                                           });
                                           if (!response.ok) throw new Error('Mode schedule gagal dimuat.');
                                           const data = await response.json();
                                           this.scheduleMode = data.mode;
                                       } catch (error) {
                                           this.scheduleModeError = error.message;
                                       }
                                   },
                                   async setScheduleMode(mode) {
                                       if (this.scheduleModeSaving || mode === this.scheduleMode) return;
                                       const previousMode = this.scheduleMode;
                                       this.scheduleMode = mode;
                                       this.scheduleModeSaving = true;
                                       this.scheduleModeError = '';
                                       try {
                                           const response = await fetch('{{ route('settings.schedule-mode.update') }}', {
                                               method: 'PUT',
                                               headers: {
                                                   Accept: 'application/json',
                                                   'Content-Type': 'application/json',
                                                   'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                                               },
                                               credentials: 'same-origin',
                                               body: JSON.stringify({ mode }),
                                           });
                                           if (!response.ok) throw new Error('Mode schedule gagal disimpan.');
                                           const data = await response.json();
                                           this.scheduleMode = data.mode;
                                           window.dispatchEvent(new CustomEvent('schedule-mode-setting:changed', {
                                               detail: { mode: data.mode },
                                           }));
                                           if (window.AppAlerts?.toast) {
                                               const isOneShift = data.mode === 'one-shift';
                                               window.AppAlerts.toast(
                                                   isOneShift
                                                       ? 'Hanya Shift 1 aktif. Shift normal 07:30–16:00, overtime 16:25–24:00.'
                                                       : 'Shift 1 dan Shift 2 aktif. Pengaturan overtime Shift 2 dapat digunakan.',
                                                   'info',
                                                   isOneShift ? 'Mode 1 Shift Aktif' : 'Mode 2 Shift Aktif',
                                               );
                                           }
                                       } catch (error) {
                                           this.scheduleMode = previousMode;
                                           this.scheduleModeError = error.message;
                                       } finally {
                                           this.scheduleModeSaving = false;
                                       }
                                   }
                               }" x-init="refreshScheduleMode()"
                               @click.outside="dropdownOpen = false; scheduleModeOpen = false"
                               @keydown.escape.window="scheduleModeOpen = false">
                            <a class="flex items-center text-gray-700 dark:text-gray-400" href="#"
                                @click.prevent="dropdownOpen = ! dropdownOpen">
                                <span class="mr-3 h-11 w-11 overflow-hidden rounded-lg rtl:mr-0 rtl:ml-3">
                                    <img src="{{ auth()->user()->photo ? asset('storage/' . auth()->user()->photo) : asset('assets/src/images/user/owner.png') }}"
                                        alt="{{ auth()->user()->name }}" class="h-full w-full object-cover">
                                </span>

                                <span class="text-theme-sm mr-1 block font-medium rtl:mr-0 rtl:ml-1">
                                    {{ auth()->user()->username }}
                                </span>

                                <svg :class="dropdownOpen && 'rotate-180'" class="stroke-gray-500 dark:stroke-gray-400"
                                    width="18" height="20" viewBox="0 0 18 20" fill="none"
                                    xmlns="http://www.w3.org/2000/svg">
                                    <path d="M4.3125 8.65625L9 13.3437L13.6875 8.65625" stroke="" stroke-width="1.5"
                                        stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            </a>

                            <!-- Dropdown Start -->
                            <div x-show="dropdownOpen"
                                class="shadow-theme-lg absolute right-0 mt-4.25 flex w-65 flex-col rounded-2xl border border-gray-200 bg-white p-3 rtl:right-auto rtl:left-0 dark:border-gray-800 dark:bg-gray-900">
                                <div>
                                    <span class="text-theme-sm block font-medium text-gray-700 dark:text-white/90">
                                        {{ auth()->user()->name }}
                                    </span>

                                    <span class="text-theme-xs mt-0.5 block text-gray-500 dark:text-gray-400">
                                        {{ auth()->user()->email }}
                                    </span>
                                </div>
                                <ul class="flex flex-col gap-1 border-b border-gray-200 pt-4 pb-3 dark:border-gray-800">
                                    <li>
                                        <a href="{{ route('profile.edit') }}"
                                            class="group text-theme-sm flex items-center gap-3 rounded-lg px-3 py-2 font-medium text-gray-700 hover:bg-gray-100 hover:text-gray-700 dark:text-gray-300 dark:hover:bg-white/5 dark:hover:text-white">
                                            <svg class="fill-gray-500 group-hover:fill-gray-700 dark:fill-gray-400 dark:group-hover:fill-gray-300"
                                                width="24" height="24" viewBox="0 0 24 24" fill="none"
                                                xmlns="http://www.w3.org/2000/svg">
                                                <path fill-rule="evenodd" clip-rule="evenodd"
                                                    d="M10.4858 3.5L13.5182 3.5C13.9233 3.5 14.2518 3.82851 14.2518 4.23377C14.2518 5.9529 16.1129 7.02795 17.602 6.1682C17.9528 5.96567 18.4014 6.08586 18.6039 6.43667L20.1203 9.0631C20.3229 9.41407 20.2027 9.86286 19.8517 10.0655C18.3625 10.9253 18.3625 13.0747 19.8517 13.9345C20.2026 14.1372 20.3229 14.5859 20.1203 14.9369L18.6039 17.5634C18.4013 17.9142 17.9528 18.0344 17.602 17.8318C16.1129 16.9721 14.2518 18.0471 14.2518 19.7663C14.2518 20.1715 13.9233 20.5 13.5182 20.5H10.4858C10.0804 20.5 9.75182 20.1714 9.75182 19.766C9.75182 18.0461 7.88983 16.9717 6.40067 17.8314C6.04945 18.0342 5.60037 17.9139 5.39767 17.5628L3.88167 14.937C3.67903 14.586 3.79928 14.1372 4.15026 13.9346C5.63949 13.0748 5.63946 10.9253 4.15025 10.0655C3.79926 9.86282 3.67901 9.41401 3.88165 9.06303L5.39764 6.43725C5.60034 6.08617 6.04943 5.96581 6.40065 6.16858C7.88982 7.02836 9.75182 5.9539 9.75182 4.23399C9.75182 3.82862 10.0804 3.5 10.4858 3.5ZM13.5182 2L10.4858 2C9.25201 2 8.25182 3.00019 8.25182 4.23399C8.25182 4.79884 7.64013 5.15215 7.15065 4.86955C6.08213 4.25263 4.71559 4.61859 4.0986 5.68725L2.58261 8.31303C1.96575 9.38146 2.33183 10.7477 3.40025 11.3645C3.88948 11.647 3.88947 12.3531 3.40026 12.6355C2.33184 13.2524 1.96578 14.6186 2.58263 15.687L4.09863 18.3128C4.71562 19.3814 6.08215 19.7474 7.15067 19.1305C7.64015 18.8479 8.25182 19.2012 8.25182 19.766C8.25182 20.9998 9.25201 22 10.4858 22H13.5182C14.7519 22 15.7518 20.9998 15.7518 19.7663C15.7518 19.2015 16.3632 18.8487 16.852 19.1309C17.9202 19.7476 19.2862 19.3816 19.9029 18.3134L21.4193 15.6869C22.0361 14.6185 21.6701 13.2523 20.6017 12.6355C20.1125 12.3531 20.1125 11.647 20.6017 11.3645C21.6701 10.7477 22.0362 9.38152 21.4193 8.3131L19.903 5.68667C19.2862 4.61842 17.9202 4.25241 16.852 4.86917C16.3632 5.15138 15.7518 4.79856 15.7518 4.23377C15.7518 3.00024 14.7519 2 13.5182 2ZM9.6659 11.9999C9.6659 10.7103 10.7113 9.66493 12.0009 9.66493C13.2905 9.66493 14.3359 10.7103 14.3359 11.9999C14.3359 13.2895 13.2905 14.3349 12.0009 14.3349C10.7113 14.3349 9.6659 13.2895 9.6659 11.9999ZM12.0009 8.16493C9.88289 8.16493 8.1659 9.88191 8.1659 11.9999C8.1659 14.1179 9.88289 15.8349 12.0009 15.8349C14.1189 15.8349 15.8359 14.1179 15.8359 11.9999C15.8359 9.88191 14.1189 8.16493 12.0009 8.16493Z"
                                                    fill="currentColor" />
                                            </svg>
                                            <span>Account settings</span>
                                        </a>
                                    </li>
                                    @canany(['sch-prod.create', 'sch-prod.edit'])
                                    <li class="relative">
                                        <button type="button"
                                            class="group text-theme-sm flex w-full items-center gap-3 rounded-lg px-3 py-2 font-medium text-gray-700 hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-gray-300"
                                            @mouseenter="if (!window.matchMedia('(pointer: coarse)').matches) scheduleModeOpen = true"
                                            @click.stop="scheduleModeOpen = !scheduleModeOpen"
                                            :aria-expanded="scheduleModeOpen">
                                            <svg class="fill-gray-500 group-hover:fill-gray-700 dark:fill-gray-400 dark:group-hover:fill-gray-300"
                                                width="24" height="24" viewBox="0 0 24 24" fill="none"
                                                xmlns="http://www.w3.org/2000/svg">
                                                <path fill-rule="evenodd" clip-rule="evenodd"
                                                    d="M10.4858 3.5L13.5182 3.5C13.9233 3.5 14.2518 3.82851 14.2518 4.23377C14.2518 5.9529 16.1129 7.02795 17.602 6.1682C17.9528 5.96567 18.4014 6.08586 18.6039 6.43667L20.1203 9.0631C20.3229 9.41407 20.2027 9.86286 19.8517 10.0655C18.3625 10.9253 18.3625 13.0747 19.8517 13.9345C20.2026 14.1372 20.3229 14.5859 20.1203 14.9369L18.6039 17.5634C18.4013 17.9142 17.9528 18.0344 17.602 17.8318C16.1129 16.9721 14.2518 18.0471 14.2518 19.7663C14.2518 20.1715 13.9233 20.5 13.5182 20.5H10.4858C10.0804 20.5 9.75182 20.1714 9.75182 19.766C9.75182 18.0461 7.88983 16.9717 6.40067 17.8314C6.04945 18.0342 5.60037 17.9139 5.39767 17.5628L3.88167 14.937C3.67903 14.586 3.79928 14.1372 4.15026 13.9346C5.63949 13.0748 5.63946 10.9253 4.15025 10.0655C3.79926 9.86282 3.67901 9.41401 3.88165 9.06303L5.39764 6.43725C5.60034 6.08617 6.04943 5.96581 6.40065 6.16858C7.88982 7.02836 9.75182 5.9539 9.75182 4.23399C9.75182 3.82862 10.0804 3.5 10.4858 3.5ZM13.5182 2L10.4858 2C9.25201 2 8.25182 3.00019 8.25182 4.23399C8.25182 4.79884 7.64013 5.15215 7.15065 4.86955C6.08213 4.25263 4.71559 4.61859 4.0986 5.68725L2.58261 8.31303C1.96575 9.38146 2.33183 10.7477 3.40025 11.3645C3.88948 11.647 3.88947 12.3531 3.40026 12.6355C2.33184 13.2524 1.96578 14.6186 2.58263 15.687L4.09863 18.3128C4.71562 19.3814 6.08215 19.7474 7.15067 19.1305C7.64015 18.8479 8.25182 19.2012 8.25182 19.766C8.25182 20.9998 9.25201 22 10.4858 22H13.5182C14.7519 22 15.7518 20.9998 15.7518 19.7663C15.7518 19.2015 16.3632 18.8487 16.852 19.1309C17.9202 19.7476 19.2862 19.3816 19.9029 18.3134L21.4193 15.6869C22.0361 14.6185 21.6701 13.2523 20.6017 12.6355C20.1125 12.3531 20.1125 11.647 20.6017 11.3645C21.6701 10.7477 22.0362 9.38152 21.4193 8.3131L19.903 5.68667C19.2862 4.61842 17.9202 4.25241 16.852 4.86917C16.3632 5.15138 15.7518 4.79856 15.7518 4.23377C15.7518 3.00024 14.7519 2 13.5182 2ZM9.6659 11.9999C9.6659 10.7103 10.7113 9.66493 12.0009 9.66493C13.2905 9.66493 14.3359 10.7103 14.3359 11.9999C14.3359 13.2895 13.2905 14.3349 12.0009 14.3349C10.7113 14.3349 9.6659 13.2895 9.6659 11.9999ZM12.0009 8.16493C9.88289 8.16493 8.1659 9.88191 8.1659 11.9999C8.1659 14.1179 9.88289 15.8349 12.0009 15.8349C14.1189 15.8349 15.8359 14.1179 15.8359 11.9999C15.8359 9.88191 14.1189 8.16493 12.0009 8.16493Z"
                                                    fill="currentColor" />
                                            </svg>
                                            <span class="flex-1 text-left">Mode schedule</span>
                                            <svg class="stroke-gray-400" width="16" height="16" viewBox="0 0 16 16"
                                                fill="none" aria-hidden="true">
                                                <path d="m6 3 5 5-5 5" stroke="" stroke-width="1.5"
                                                    stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        </button>
                                        <div x-show="scheduleModeOpen" x-cloak
                                            x-transition:enter="transition-opacity ease-out duration-150"
                                            x-transition:enter-start="opacity-0"
                                            x-transition:enter-end="opacity-100"
                                            x-transition:leave="transition-opacity ease-in duration-100"
                                            x-transition:leave-start="opacity-100"
                                            x-transition:leave-end="opacity-0"
                                            class="profile-schedule-mode-submenu w-72 rounded-xl border border-gray-200 bg-white shadow-theme-lg dark:border-gray-800 dark:bg-gray-900"
                                            @click.stop
                                            @mouseenter="if (!window.matchMedia('(pointer: coarse)').matches) scheduleModeOpen = true">
                                            <header
                                                class="border-b border-gray-100 px-4 py-3 dark:border-gray-800">
                                                <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">
                                                    Mode Schedule</h3>
                                                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                                    Pilih jumlah shift untuk schedule baru</p>
                                            </header>
                                            <div class="p-4">
                                                <div class="space-y-4">
                                                    <div class="flex items-center justify-between gap-4">
                                                        <div>
                                                            <p class="text-sm font-medium text-gray-800 dark:text-white/90">
                                                                Mode 1 Shift</p>
                                                            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                                                Hanya Shift 1 tersedia</p>
                                                        </div>
                                                        <button type="button" role="switch" aria-label="Mode 1 Shift"
                                                            :aria-checked="scheduleMode === 'one-shift'"
                                                            :disabled="scheduleModeSaving"
                                                            @click="setScheduleMode('one-shift')"
                                                            class="relative h-6 w-11 shrink-0 rounded-full transition disabled:cursor-wait disabled:opacity-60"
                                                            :class="scheduleMode === 'one-shift' ? 'bg-brand-500' : 'bg-gray-300 dark:bg-gray-700'">
                                                            <span
                                                                class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow-theme-xs transition"
                                                                :class="scheduleMode === 'one-shift' ? 'left-[22px]' : 'left-0.5'"></span>
                                                        </button>
                                                    </div>
                                                    <div class="flex items-center justify-between gap-4 border-t border-gray-100 pt-4 dark:border-gray-800">
                                                        <div>
                                                            <p class="text-sm font-medium text-gray-800 dark:text-white/90">
                                                                Mode 2 Shift</p>
                                                            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                                                Shift 1 dan Shift 2 tersedia</p>
                                                        </div>
                                                        <button type="button" role="switch" aria-label="Mode 2 Shift"
                                                            :aria-checked="scheduleMode === 'two-shift'"
                                                            :disabled="scheduleModeSaving"
                                                            @click="setScheduleMode('two-shift')"
                                                            class="relative h-6 w-11 shrink-0 rounded-full transition disabled:cursor-wait disabled:opacity-60"
                                                            :class="scheduleMode === 'two-shift' ? 'bg-brand-500' : 'bg-gray-300 dark:bg-gray-700'">
                                                            <span
                                                                class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow-theme-xs transition"
                                                                :class="scheduleMode === 'two-shift' ? 'left-[22px]' : 'left-0.5'"></span>
                                                        </button>
                                                    </div>
                                                </div>
                                                <p x-show="scheduleModeError" x-text="scheduleModeError"
                                                    class="mt-3 text-xs text-error-600 dark:text-error-400"></p>
                                            </div>
                                        </div>
                                    </li>
                                    @endcanany
                                </ul>
                                <form method="POST" action="{{ route('logout') }}" data-logout-confirmation>
                                    @csrf
                                    <button type="submit"
                                        class="group text-theme-sm mt-3 flex items-center gap-3 rounded-lg px-3 py-2 font-medium text-gray-700 hover:bg-gray-100 hover:text-gray-700 dark:text-gray-300 dark:hover:bg-white/5 dark:hover:text-white">
                                        <svg class="fill-gray-500 group-hover:fill-gray-700 dark:group-hover:fill-gray-300"
                                            width="24" height="24" viewBox="0 0 24 24" fill="none"
                                            xmlns="http://www.w3.org/2000/svg">
                                            <path fill-rule="evenodd" clip-rule="evenodd"
                                                d="M15.1007 19.247C14.6865 19.247 14.3507 18.9112 14.3507 18.497L14.3507 14.245H12.8507V18.497C12.8507 19.7396 13.8581 20.747 15.1007 20.747H18.5007C19.7434 20.747 20.7507 19.7396 20.7507 18.497L20.7507 5.49609C20.7507 4.25345 19.7433 3.24609 18.5007 3.24609H15.1007C13.8581 3.24609 12.8507 4.25345 12.8507 5.49609V9.74501L14.3507 9.74501V5.49609C14.3507 5.08188 14.6865 4.74609 15.1007 4.74609L18.5007 4.74609C18.9149 4.74609 19.2507 5.08188 19.2507 5.49609L19.2507 18.497C19.2507 18.9112 18.9149 19.247 18.5007 19.247H15.1007ZM3.25073 11.9984C3.25073 12.2144 3.34204 12.4091 3.48817 12.546L8.09483 17.1556C8.38763 17.4485 8.86251 17.4487 9.15549 17.1559C9.44848 16.8631 9.44863 16.3882 9.15583 16.0952L5.81116 12.7484L16.0007 12.7484C16.4149 12.7484 16.7507 12.4127 16.7507 11.9984C16.7507 11.5842 16.4149 11.2484 16.0007 11.2484L5.81528 11.2484L9.15585 7.90554C9.44864 7.61255 9.44847 7.13767 9.15547 6.84488C8.86248 6.55209 8.3876 6.55226 8.09481 6.84525L3.52309 11.4202C3.35673 11.5577 3.25073 11.7657 3.25073 11.9984Z"
                                                fill="" />
                                        </svg>

                                        <span>Sign out</span>
                                    </button>
                                </form>
                            </div>
                            <!-- Dropdown End -->
                        </div>
                        <!-- User Area -->
                    </div>
                </div>
                @php
                $dashboardAsakai = request()->routeIs('dashboard', 'dashboard.*');
                $productionRealtime = request()->routeIs('dashboard.production.realtime');
                $dataAsakai = request()->routeIs(
                'attendance', 'attendance.*', 'work-accident', 'work-accident.*',
                'ppe', 'ppe.*', 'prod-achiev', 'prod-achiev.*', 'downtime', 'downtime.*',
                'outflow-defect', 'outflow-defect.*', 'internal-reject', 'internal-reject.*',
                'scrim-receiving.*'
                );
                @endphp
                <div
                    class="pointer-events-none absolute inset-0 hidden items-center justify-center xl:flex {{ $productionRealtime ? 'flex-col' : '' }} {{ $productionRealtime ? 'production-realtime-title-block' : '' }}">
                    <p class="m-0 whitespace-nowrap font-semibold text-grey-800 dark:text-white"
                        style="font-size: {{ $dashboardAsakai && !$productionRealtime ? '36px' : '18px' }} !important; line-height: 1.2;">
                        {{ $productionRealtime ? 'Flame Laminate' : ($dashboardAsakai || $dataAsakai ? 'ASAKAI FLAME
                        LAMINATE' : 'Flame Laminate') }}
                    </p>
                    @if ($productionRealtime)
                    <div class="production-realtime-header-meta">
                        <strong class="pr-page-title" id="pr-page-title">Monitoring Produksi</strong>
                        <span class="production-realtime-header-divider" aria-hidden="true">·</span>
                        <label class="pr-date-picker" title="Pilih tanggal produksi">
                            <svg aria-hidden="true" viewBox="0 0 24 24">
                                <rect x="3" y="5" width="18" height="16" rx="3"></rect>
                                <path d="M16 3v4M8 3v4M3 10h18"></path>
                            </svg>
                            <span class="pr-selected-date">{{ request()->query('date',
                                now('Asia/Jakarta')->toDateString()) }}</span>
                            <input class="pr-date-picker-input" type="date"
                                aria-label="Pilih tanggal pencapaian produksi"
                                value="{{ request()->query('date', now('Asia/Jakarta')->toDateString()) }}"
                                max="{{ now('Asia/Jakarta')->toDateString() }}">
                        </label>
                        <span class="production-realtime-header-divider" aria-hidden="true">·</span>
                        <span class="pr-shift-label">Shift —</span>
                        <span class="pr-live pr-live-state" id="pr-live-state" role="status" aria-live="polite">
                            <span aria-hidden="true"></span>
                            <b class="pr-live-label" id="pr-live-label">POLLING</b>
                        </span>
                    </div>
                    @endif
                </div>
            </header>
            <!-- ===== Header End ===== -->

            <!-- ===== Main Content Start ===== -->
            <main class="{{ request()->routeIs('dashboard') ? 'dashboard-main' : '' }}">
                <div
                    class="mx-auto max-w-(--breakpoint-2xl) p-4 pb-20 md:p-6 md:pb-6 {{ request()->routeIs('dashboard') ? 'dashboard-main-content' : '' }}">
                    @yield('content')
                </div>
            </main>
            <!-- ===== Main Content End ===== -->
        </div>
        <!-- ===== Content Area End ===== -->
    </div>
    <!-- ===== Page Wrapper End ===== -->
    <script defer src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    @vite(['resources/js/app.js'])
    <script>
        window.AppAlerts = window.AppAlerts || {};
        window.AppAlerts.notify = (message, type = 'info', title = null, { toast = false } = {}) => {
            if (!window.Swal?.fire) {
                console.error('SweetAlert2 tidak tersedia untuk menampilkan notifikasi.', { message, type });
                return Promise.resolve();
            }

            const icon = ['success', 'error', 'warning', 'info'].includes(type) ? type : 'info';
            const messageText = String(message ?? '');
            if (!toast) {
                const defaultTitles = {
                    success: 'Berhasil',
                    error: 'Gagal',
                    warning: 'Perhatian',
                    info: 'Informasi',
                };
                return window.Swal.fire({
                    icon,
                    title: title ? String(title) : defaultTitles[icon],
                    text: messageText,
                    showConfirmButton: true,
                    confirmButtonText: 'Mengerti',
                    confirmButtonColor: '#465fff',
                    width: 'min(28rem, calc(100vw - 2rem))',
                });
            }

            return window.Swal.fire({
                toast: true,
                position: 'top-end',
                icon,
                title: title ? String(title) : messageText,
                text: title ? messageText : undefined,
                showConfirmButton: false,
                timer: icon === 'error' ? 5000 : 3500,
                timerProgressBar: true,
                width: 'min(28rem, calc(100vw - 2rem))',
            });
        };
        window.AppAlerts.toast = (message, type = 'info', title = null) =>
            window.AppAlerts.notify(message, type, title, { toast: true });

        @if (session()->has('success') || session()->has('error') || session()->has('status'))
        const statusMessages = {
            'verification-link-sent': @json(__('A new verification link has been sent to your email address.')),
            'profile-updated': @json(__('Saved.')),
            'password-updated': @json(__('Saved.')),
        };
        const status = @json(session('status'));
        const notifications = [
            { type: 'success', message: @json(session('success')) },
            { type: 'error', message: @json(session('error')) },
            { type: 'success', message: statusMessages[status] || status },
        ].filter(notification => typeof notification.message === 'string' && notification.message.trim() !== '');

        notifications.forEach(notification => {
            const message = notification.message.trim().replace(/\s+/g, ' ');
            document.querySelectorAll('[role="status"], [role="alert"]').forEach(element => {
                if (element.textContent.trim().replace(/\s+/g, ' ') === message) {
                    element.hidden = true;
                }
            });
        });

        document.addEventListener('DOMContentLoaded', async () => {
            for (const notification of notifications) {
                const message = notification.message.trim();
                if (window.location.pathname.replace(/\/+$/, '').endsWith('/maketory')) {
                    await window.AppAlerts.toast(message, notification.type);
                } else {
                    await window.AppAlerts.notify(message, notification.type);
                }
            }
        });
        @endif

        document.addEventListener('submit', event => {
            const form = event.target;
            if (!(form instanceof HTMLFormElement)) return;
            if (form.hasAttribute('data-logout-confirmation')) {
                if (form.dataset.logoutConfirmed === 'true') {
                    delete form.dataset.logoutConfirmed;
                    return;
                }
                if (form.dataset.logoutConfirmationPending === 'true') {
                    event.preventDefault();
                    return;
                }

                event.preventDefault();
                form.dataset.logoutConfirmationPending = 'true';
                const submitLogout = () => {
                    delete form.dataset.logoutConfirmationPending;
                    form.dataset.logoutConfirmed = 'true';

                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        HTMLFormElement.prototype.submit.call(form);
                    }
                };
                const cancelLogout = () => {
                    delete form.dataset.logoutConfirmationPending;
                };

                if (!window.Swal) {
                    cancelLogout();
                    console.error('SweetAlert2 tidak tersedia untuk konfirmasi logout.');
                    return;
                }

                window.Swal.fire({
                    icon: 'question',
                    title: 'Keluar dari aplikasi?',
                    text: 'Anda akan keluar dari akun ini.',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, logout',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#465fff',
                    cancelButtonColor: '#667085',
                    reverseButtons: true,
                    focusCancel: true,
                    width: 'min(28rem, calc(100vw - 2rem))',
                    customClass: { popup: 'delete-confirm-popup' },
                }).then(result => {
                    if (result.isConfirmed) {
                        submitLogout();
                        return;
                    }
                    cancelLogout();
                }).catch(error => {
                    cancelLogout();
                    console.error('Gagal menampilkan konfirmasi logout', error);
                });
                return;
            }

            const method = form.querySelector('input[name="_method"]')?.value;
            const requestMethod = (method || form.method).toUpperCase();

            if (requestMethod !== 'DELETE') {
                if (!['POST', 'PUT', 'PATCH'].includes(requestMethod)) return;

                if (form.dataset.submissionPending === 'true') {
                    event.preventDefault();
                    return;
                }

                if (form.dataset.saveConfirmationPending === 'true') {
                    event.preventDefault();
                    return;
                }

                if (form.dataset.saveConfirmed !== 'true') {
                    event.preventDefault();
                    form.dataset.saveConfirmationPending = 'true';
                    const submitter = event.submitter;
                    const isEdit = ['PUT', 'PATCH'].includes(requestMethod);
                    const submitForm = () => {
                        delete form.dataset.saveConfirmationPending;
                        form.dataset.saveConfirmed = 'true';

                        if (submitter instanceof HTMLElement && typeof form.requestSubmit === 'function') {
                            form.requestSubmit(submitter);
                        } else if (typeof form.requestSubmit === 'function') {
                            form.requestSubmit();
                        } else {
                            HTMLFormElement.prototype.submit.call(form);
                        }
                    };
                    const cancelSubmit = () => {
                        delete form.dataset.saveConfirmationPending;
                    };

                    if (!window.Swal) {
                        cancelSubmit();
                        console.error('SweetAlert2 tidak tersedia untuk konfirmasi simpan.');
                        return;
                    }

                    window.Swal.fire({
                        icon: form.dataset.confirmIcon || 'question',
                        title: form.dataset.confirmTitle || (isEdit ? 'Simpan perubahan?' : 'Simpan data?'),
                        text: form.dataset.confirmText || (isEdit
                            ? 'Pastikan perubahan data sudah benar.'
                            : 'Pastikan data yang dimasukkan sudah benar.'),
                        showCancelButton: true,
                        confirmButtonText: form.dataset.confirmButtonText || (isEdit ? 'Ya, simpan perubahan' : 'Ya, simpan'),
                        cancelButtonText: form.dataset.cancelButtonText || 'Batal',
                        confirmButtonColor: form.dataset.confirmColor || '#465fff',
                        cancelButtonColor: '#667085',
                        reverseButtons: true,
                        focusCancel: true,
                        width: 'min(28rem, calc(100vw - 2rem))',
                        customClass: { popup: 'delete-confirm-popup' },
                    }).then(result => {
                        if (result.isConfirmed) {
                            submitForm();
                            return;
                        }
                        cancelSubmit();
                    }).catch(error => {
                        cancelSubmit();
                        console.error('Gagal menampilkan konfirmasi simpan', error);
                    });
                    return;
                }

                delete form.dataset.saveConfirmed;
                form.dataset.submissionPending = 'true';
                form.setAttribute('aria-busy', 'true');
                return;
            }

            event.preventDefault();
            if (form.dataset.deleteConfirmationPending === 'true') return;
            form.dataset.deleteConfirmationPending = 'true';

            const submitDelete = () => HTMLFormElement.prototype.submit.call(form);
            const cancelDelete = () => { delete form.dataset.deleteConfirmationPending; };

            if (!window.Swal) {
                cancelDelete();
                console.error('SweetAlert2 tidak tersedia untuk konfirmasi hapus.');
                return;
            }

            window.Swal.fire({
                icon: form.dataset.confirmIcon || 'warning',
                iconColor: '#f04438',
                title: form.dataset.confirmTitle || 'Hapus data ini?',
                text: form.dataset.confirmText || 'Data yang dihapus tidak dapat dipulihkan.',
                showCancelButton: true,
                confirmButtonText: form.dataset.confirmButtonText || 'Ya, hapus data',
                cancelButtonText: form.dataset.cancelButtonText || 'Batal',
                confirmButtonColor: form.dataset.confirmColor || '#d92d20',
                cancelButtonColor: '#667085',
                reverseButtons: true,
                focusCancel: true,
                width: 'min(28rem, calc(100vw - 2rem))',
                customClass: { popup: 'delete-confirm-popup' },
                showClass: { popup: 'swal2-show' },
                hideClass: { popup: 'swal2-hide' },
            }).then(result => {
                if (result.isConfirmed) {
                    submitDelete();
                    return;
                }
                cancelDelete();
            }).catch(error => {
                cancelDelete();
                console.error('Gagal menampilkan konfirmasi hapus', error);
            });
        }, true);

        window.addEventListener('pageshow', () => {
            document.querySelectorAll('form[data-submission-pending="true"]').forEach(form => {
                delete form.dataset.submissionPending;
                form.removeAttribute('aria-busy');
            });
        });

        document.addEventListener('DOMContentLoaded', () => {
            const dateEl = document.getElementById('headerClockDate');
            const timeEl = document.getElementById('headerClockTime');
            if (!dateEl || !timeEl) return;

            const dateFormatter = new Intl.DateTimeFormat('id-ID', {
                timeZone: 'Asia/Jakarta',
                weekday: 'long',
                day: '2-digit',
                month: 'long',
                year: 'numeric',
            });
            const timeFormatter = new Intl.DateTimeFormat('id-ID', {
                timeZone: 'Asia/Jakarta',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hourCycle: 'h23',
            });
            const updateClock = () => {
                const now = new Date();
                dateEl.textContent = dateFormatter.format(now);
                timeEl.textContent = timeFormatter.format(now);
            };

            updateClock();
            window.setInterval(updateClock, 1000);
        });

        document.addEventListener('DOMContentLoaded', () => {
            const initializeDatePickers = (root = document) => {
                if (typeof window.flatpickr !== 'function') return;

                const inputs = [];
                if (root instanceof HTMLInputElement && root.matches('input[type="date"]')) {
                    inputs.push(root);
                }
                if (root.querySelectorAll) {
                    inputs.push(...root.querySelectorAll('input[type="date"]'));
                }

                inputs.forEach(input => {
                    if (input.dataset.datePickerInitialized === 'true') return;

                    input.dataset.datePickerInitialized = 'true';
                    const getDateValue = () => {
                        const value = input._x_model
                            ? input._x_model.get()
                            : input.value;
                        return typeof value === 'string' ? value.slice(0, 10) : value;
                    };
                    window.flatpickr(input, {
                        allowInput: true,
                        altInput: true,
                        altFormat: 'Y-m-d',
                        dateFormat: 'Y-m-d',
                        disableMobile: true,
                        onReady: (_, __, picker) => {
                            if (picker.altInput) {
                                picker.altInput.placeholder = 'YYYY-MM-DD';
                                if (input.id) {
                                    picker.altInput.id = `${input.id}-display`;
                                    document.querySelectorAll('label[for]').forEach(label => {
                                        if (label.htmlFor === input.id) {
                                            label.htmlFor = picker.altInput.id;
                                        }
                                    });
                                }
                            }

                            const pickerId = input.id || input.name;
                            const month = picker.calendarContainer?.querySelector('.flatpickr-monthDropdown-months');
                            const year = picker.calendarContainer?.querySelector('.numInput.cur-year');
                            if (pickerId && month) month.id = `${pickerId}-calendar-month`;
                            if (pickerId && year) year.id = `${pickerId}-calendar-year`;

                            const value = getDateValue();
                            if (value) picker.setDate(value, false);
                        },
                        onOpen: (_, __, picker) => {
                            const value = getDateValue();
                            if (value) {
                                picker.setDate(value, false);
                            } else {
                                picker.clear(false);
                            }
                        },
                    });
                });
            };

            const syncDialogDatePickers = dialog => {
                requestAnimationFrame(() => {
                    if (getComputedStyle(dialog).display === 'none') return;

                    dialog.querySelectorAll('input').forEach(input => {
                        if (!input._flatpickr) return;

                        const modelValue = input._x_model?.get();
                        const value = typeof modelValue === 'string'
                            ? modelValue.slice(0, 10)
                            : input.value;
                        input._flatpickr.setDate(value || null, false);
                    });
                });
            };

            initializeDatePickers();
            new MutationObserver(mutations => {
                mutations.forEach(mutation => {
                    mutation.addedNodes.forEach(node => {
                        if (node instanceof Element) initializeDatePickers(node);
                    });

                    if (mutation.type === 'attributes' &&
                        mutation.target instanceof Element &&
                        mutation.target.matches('[role="dialog"]')) {
                        syncDialogDatePickers(mutation.target);
                    }
                });
            }).observe(document.body, {
                childList: true,
                subtree: true,
                attributes: true,
                attributeFilter: ['style'],
            });
        });

        document.addEventListener('DOMContentLoaded', () => {
            const configurePickerControls = picker => {
                const input = picker.input;
                const pickerId = input.id || input.name;
                if (!pickerId) return;

                if (picker.altInput) {
                    picker.altInput.id = `${pickerId}-display`;
                    document.querySelectorAll('label[for]').forEach(label => {
                        if (label.htmlFor === input.id) {
                            label.htmlFor = picker.altInput.id;
                        }
                    });
                }

                const month = picker.calendarContainer?.querySelector('.flatpickr-monthDropdown-months');
                const year = picker.calendarContainer?.querySelector('.numInput.cur-year');
                if (month) month.id = `${pickerId}-calendar-month`;
                if (year) year.id = `${pickerId}-calendar-year`;
            };

            const reportStart = document.querySelector('[data-report-date-filter="start"]');
            const reportEnd = document.querySelector('[data-report-date-filter="end"]');
            if (!reportStart || !reportEnd) {
                const start = document.querySelector('[data-date-filter="start_date"]');
                const end = document.querySelector('[data-date-filter="end_date"]');
                if (!start || !end) return;

                const endPicker = flatpickr(end, {
                    dateFormat: 'Y-m-d',
                    allowInput: true,
                    minDate: start.value || null,
                    onReady: (_, __, picker) => configurePickerControls(picker),
                });
                flatpickr(start, {
                    dateFormat: 'Y-m-d',
                    allowInput: true,
                    maxDate: end.value || null,
                    onReady: (_, __, picker) => configurePickerControls(picker),
                    onChange: (_, str) => endPicker.set('minDate', str || null),
                });
                return;
            }

            const start = reportStart;
            const end = reportEnd;
            if (!start || !end) return;

            const indonesianLocale = {
                weekdays: {
                    shorthand: ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'],
                    longhand: ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'],
                },
                months: {
                    shorthand: ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'],
                    longhand: ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'],
                },
                firstDayOfWeek: 1,
            };
            const pickerOptions = {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'j M Y',
                allowInput: true,
                disableMobile: true,
                locale: indonesianLocale,
                onReady: (_, __, picker) => configurePickerControls(picker),
            };
            const endPicker = flatpickr(end, {
                ...pickerOptions,
                minDate: start.value || null,
            });
            flatpickr(start, {
                ...pickerOptions,
                maxDate: end.value || null,
                onChange: (_, str) => endPicker.set('minDate', str || null),
            });
        });


        const fullscreenDocument = () => window.parent.document;
        const fsElement = () => {
            const doc = fullscreenDocument();
            return doc.fullscreenElement || doc.webkitFullscreenElement;
        };

        // Layar penuh dengan fallback WebKit (Safari desktop / iPad)
        window.toggleFullscreen = () => {
            const d = fullscreenDocument();
            const el = d.documentElement;
            if (fsElement()) {
                (d.exitFullscreen || d.webkitExitFullscreen).call(d);
                return;
            }
            const req = el.requestFullscreen || el.webkitRequestFullscreen;
            if (req) req.call(el);
        };

        // Sidebar hilang saat layar penuh, kembali ke keadaan semula saat keluar
        ['fullscreenchange', 'webkitfullscreenchange'].forEach(evt =>
            fullscreenDocument().addEventListener(evt, () => {
                document.documentElement.classList.toggle('fs-mode', !!fsElement());
                // Lebar konten berubah, jadi minta chart menghitung ulang ukurannya
                requestAnimationFrame(() => window.dispatchEvent(new Event('resize')));
            })
        );
    </script>

    @yield('script')
</body>

</html>