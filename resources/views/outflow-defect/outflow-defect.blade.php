@extends('layouts.app')

@section('title', 'External | Asakai Flame Laminate')

@section('content')
<!-- Breadcrumb Start -->
<div x-data="{ pageName: @js('Daftar External Defect') }">
    <div class=" flex flex-wrap items-center justify-between gap-3 pb-6">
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

<div class="space-y-5 sm:space-y-6">
    <div class="quality-list-surface rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6 sm:py-5">
            <h3 class="text-base font-medium text-gray-800 dark:text-white/90">
                Daftar External Defect
            </h3>
            <div class="flex flex-wrap items-center gap-3">
                @can('outflow-defect.create')
                <button type="button" @click="$dispatch('open-create-outflow-defect')"
                    aria-label="Tambah Out Flow Defect"
                    class="inline-flex items-center gap-2 rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-600">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12 5v14m-7-7h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                    Tambah External Defect
                </button>
                @endcan
                <x-report-export-button :url="route('export.quality-external')" :pdf-url="route('export.quality-external.pdf')" />
            </div>
        </div>
        <div class="p-5 border-t border-gray-100 dark:border-gray-800 sm:p-6">
            @if (session('success'))
            <div class="mb-4 rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400"
                role="status">
                {{ session('success') }}
            </div>
            @endif
            {{-- FILTER TANGGAL --}}
            <x-date-filter :action="route('outflow-defect')" :export-url="route('export.quality-external')" />
            <!-- ====== Table Six Start -->
            <div
                class="quality-list-surface overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                <div class="custom-scrollbar data-table-scroll-wrapper">
                    <table class="w-full whitespace-nowrap" style="min-width: 1400px;" data-datatable data-datatable-filterable data-datatable-no-order
                        data-datatable-scroll data-datatable-scroll-start="left">
                        <thead>
                            <tr class="border-b border-gray-100 dark:border-gray-800">
                                <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        No.
                                    </p>
                                </th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Lot Produksi
                                    </p>
                                </th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Tanggal Temuan
                                    </p>
                                </th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Id Barang
                                    </p>
                                </th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Production Type
                                    </p>
                                </th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Customer
                                    </p>
                                </th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Model
                                    </p>
                                </th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Fabric
                                    </p>
                                </th>
                                <th class="hidden" data-datatable-hidden-column>Fabric Code</th>
                                <th class="hidden" data-datatable-hidden-column>Color</th>
                                <th class="hidden" data-datatable-hidden-column>FT</th>
                                <th class="hidden" data-datatable-hidden-column>Foam</th>
                                <th class="hidden" data-datatable-hidden-column>Backing</th>
                                <th class="hidden" data-datatable-hidden-column>WIP Code</th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Status
                                    </p>
                                </th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Defect Type
                                    </p>
                                </th>
                                <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Defect Qty
                                    </p>
                                </th>
                                <th data-filterable class="min-w-[15rem] px-5 py-3 text-left sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Foto
                                    </p>
                                </th>
                                @canany(['outflow-defect.edit', 'outflow-defect.delete'])
                                <th data-datatable-column="actions"
                                    class="sticky right-0 z-10 bg-white px-5 py-3 text-left dark:bg-gray-900 sm:px-6 rtl:text-right">
                                    <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                                        Action
                                    </p>
                                </th>
                                @endcanany
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($outflowDefects as $outflowDefect)
                            <tr class="border-b border-gray-100 dark:border-gray-800">
                                <td class="px-5 py-3 sm:px-6 rtl:text-right">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">
                                        {{ $loop->iteration }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6 rtl:text-right">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">
                                        {{ $outflowDefect->lot_production }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6 rtl:text-right">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">
                                        {{ $outflowDefect->finding_date }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6 rtl:text-right">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">
                                        {{ $outflowDefect->id_barang ?? '-' }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6 rtl:text-right">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium {{ $outflowDefect->production_type === 'trial' ? 'bg-warning-50 text-warning-700 dark:bg-warning-500/15 dark:text-warning-400' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' }}">
                                        {{ ucfirst($outflowDefect->production_type ?? 'regular') }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 sm:px-6 rtl:text-right">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">
                                        {{ $outflowDefect->itemSpecification('customer') ?? '-' }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6 rtl:text-right">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">
                                        {{ $outflowDefect->itemSpecification('model') ?? '-' }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6 rtl:text-right">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">
                                        {{ $outflowDefect->itemSpecification('fabric') ?? '-' }}
                                    </p>
                                </td>
                                <td class="hidden">{{ $outflowDefect->itemSpecification('fabric_code') ?? '-' }}</td>
                                <td class="hidden">{{ $outflowDefect->itemSpecification('color') ?? '-' }}</td>
                                <td class="hidden">{{ $outflowDefect->itemSpecification('ft') ?? '-' }}</td>
                                <td class="hidden">{{ $outflowDefect->itemSpecification('foam') ?? '-' }}</td>
                                <td class="hidden">{{ $outflowDefect->itemSpecification('backing') ?? '-' }}</td>
                                <td class="hidden">{{ $outflowDefect->itemSpecification('wip_code') ?? '-' }}</td>
                                <td class="px-5 py-3 sm:px-6 rtl:text-right">
                                    @if ($outflowDefect->status == 'complain')
                                    <p
                                        class="bg-warning-50 text-theme-xs text-warning-700 dark:bg-warning-500/15 dark:text-warning-500 inline-block rounded-full px-2 py-0.5 font-medium">
                                        Complain
                                    </p>
                                    @elseif ($outflowDefect->status == 'claim')
                                    <p
                                        class="bg-error-50 text-theme-xs text-error-700 dark:bg-error-500/15 dark:text-error-500 inline-block rounded-full px-2 py-0.5 font-medium">
                                        Claim
                                    </p>
                                    @endif
                                </td>
                                <td class="px-5 py-3 sm:px-6 rtl:text-right">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">
                                        {{ $outflowDefect->defect_type }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 sm:px-6 rtl:text-right">
                                    <p class="text-theme-sm text-gray-800 dark:text-white/90">
                                        {{ $outflowDefect->defect_qty }}
                                    </p>
                                </td>
                                <td class="min-w-[15rem] px-5 py-3 sm:px-6 rtl:text-right">
                                    @php
                                    $defectPhotos = $outflowDefect->photos->isNotEmpty()
                                    ? $outflowDefect->photos
                                    : collect($outflowDefect->defect_photo ? [(object) ['path' =>
                                    $outflowDefect->defect_photo]] : []);
                                    @endphp
                                    @if ($defectPhotos->isNotEmpty())
                                    <div class="flex w-max items-center gap-1">
                                        @foreach ($defectPhotos->take(3) as $photo)
                                        <img src="{{ asset('storage/' . $photo->path) }}" alt="Foto defect"
                                            class="h-14 w-14 shrink-0 rounded-lg object-cover" />
                                        @endforeach
                                        @if ($defectPhotos->count() > 3)
                                        <span class="text-xs text-gray-500">+{{ $defectPhotos->count() - 3 }}</span>
                                        @endif
                                    </div>
                                    @else
                                    <span class="text-theme-sm text-gray-500 dark:text-gray-400">
                                        Tidak ada foto
                                    </span>
                                    @endif
                                </td>
                                @canany(['outflow-defect.edit', 'outflow-defect.delete'])
                                <td class="sticky right-0 z-10 bg-white px-5 py-4 dark:bg-gray-900 sm:px-6">
                                    <div class="flex w-max items-center gap-2">
                                        @can('outflow-defect.edit')
                                        @php
                                        $editPayloadJson = json_encode([
                                        'id' => $outflowDefect->id,
                                        'id_barang' => $outflowDefect->id_barang,
                                        'production_type' => $outflowDefect->production_type ?? 'regular',
                                        'item_customer' => $outflowDefect->itemSpecification('customer'),
                                        'item_model' => $outflowDefect->itemSpecification('model'),
                                        'item_fabric_code' => $outflowDefect->itemSpecification('fabric_code'),
                                        'item_fabric' => $outflowDefect->itemSpecification('fabric'),
                                        'item_color' => $outflowDefect->itemSpecification('color'),
                                        'item_ft' => $outflowDefect->itemSpecification('ft'),
                                        'item_foam' => $outflowDefect->itemSpecification('foam'),
                                        'item_backing' => $outflowDefect->itemSpecification('backing'),
                                        'item_wip_code' => $outflowDefect->itemSpecification('wip_code'),
                                        'lot_production' => $outflowDefect->lot_production,
                                        'finding_date' => $outflowDefect->finding_date,
                                        'defect_type' => $outflowDefect->defect_type,
                                        'defect_qty' => $outflowDefect->defect_qty,
                                        'status' => $outflowDefect->status,
                                        'defect_photo' => $outflowDefect->defect_photo,
                                        'photos' => $defectPhotos->map(fn($photo) => [
                                        'id' => $photo->id ?? null,
                                        'url' => asset('storage/' . $photo->path),
                                        ])->values(),
                                        'location' => $outflowDefect->location,
                                        'notes' => $outflowDefect->notes,
                                        ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP);
                                        @endphp
                                        <button type="button" data-datatable-edit-event="open-update-outflow-defect"
                                            data-datatable-edit-payload="{{ $editPayloadJson }}"
                                            aria-label="Edit External Defect"
                                            class="bg-warning-500 shadow-theme-xs hover:bg-warning-600 inline-flex items-center gap-2 rounded-lg px-2.5 py-2 text-sm font-medium text-white transition">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                                xmlns="http://www.w3.org/2000/svg">
                                                <path fill-rule="evenodd" clip-rule="evenodd"
                                                    d="M19.3028 3.7801C18.4241 2.90142 16.9995 2.90142 16.1208 3.7801L14.3498 5.5511C14.3442 5.55633 14.3387 5.56166 14.3333 5.5671C14.3279 5.57253 14.3225 5.57803 14.3173 5.58359L5.83373 14.0672C5.57259 14.3283 5.37974 14.6497 5.27221 15.003L4.05205 19.0121C3.9714 19.2771 4.04336 19.565 4.23922 19.7608C4.43508 19.9567 4.72294 20.0287 4.98792 19.948L8.99703 18.7279C9.35035 18.6203 9.67176 18.4275 9.93291 18.1663L20.22 7.87928C21.0986 7.0006 21.0986 5.57598 20.22 4.6973L19.3028 3.7801ZM14.8639 7.15833L6.89439 15.1278C6.80735 15.2149 6.74306 15.322 6.70722 15.4398L5.8965 18.1036L8.56029 17.2928C8.67806 17.257 8.7852 17.1927 8.87225 17.1057L16.8417 9.13619L14.8639 7.15833ZM17.9024 8.07553L19.1593 6.81862C19.4522 6.52572 19.4522 6.05085 19.1593 5.75796L18.2421 4.84076C17.9492 4.54787 17.4743 4.54787 17.1814 4.84076L15.9245 6.09767L17.9024 8.07553Z"
                                                    fill="#ffffff" />
                                            </svg>
                                        </button>
                                        @endcan
                                        @can('outflow-defect.delete')
                                        <form action="{{ route('outflow-defect.destroy', $outflowDefect->id) }}"
                                            method="POST" class="inline-block">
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
                                @endcanany
                            </tr>
                            @empty
                            <tr data-datatable-empty-state>
                                <td colspan="10" class="px-5 py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                                    @if (request()->filled('start_date') || request()->filled('end_date'))
                                    Tidak ada External pada rentang tanggal tersebut.
                                    @else
                                    Belum ada External.
                                    @endif
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <!-- ====== Table Six End -->
        </div>
    </div>
</div>

{{-- Modal Create Out Flow Defect --}}
@include('outflow-defect.outflow-defect-create')

{{-- Modal Edit Out Flow Defect --}}
@include('outflow-defect.outflow-defect-edit')
@endsection