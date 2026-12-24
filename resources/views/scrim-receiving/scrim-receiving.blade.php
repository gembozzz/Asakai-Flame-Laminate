@extends('layouts.app')

@section('title', 'Scrim Receiving')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Scrim Receiving</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Catat scrim yang datang secara manual.</p>
</div>

@error('receiving')
<div class="mb-4 rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400"
    role="alert">
    {{ $message }}
</div>
@enderror

<section class="mb-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
    <div
        class="flex min-h-24 items-center justify-between gap-4 rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
        <div>
            <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Jumlah Data</p>
            <p id="scrim-receiving-total-count" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">
                {{ number_format($totalCount, 0, ',', '.') }}</p>
        </div>
        <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400"
            aria-hidden="true">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none">
                <path d="M4 5h16v14H4zM8 9h8M8 13h5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
                    stroke-linejoin="round" />
            </svg>
        </div>
    </div>
    <div
        class="flex min-h-24 items-center justify-between gap-4 rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
        <div>
            <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Qty</p>
            <p id="scrim-receiving-total-qty" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">{{
                rtrim(rtrim(number_format($totalQty, 2, ',', '.'), '0'), ',') }}</p>
        </div>
        <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-success-50 text-success-600 dark:bg-success-500/10 dark:text-success-400"
            aria-hidden="true">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none">
                <path d="M5 19V9m7 10V5m7 14v-7" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
            </svg>
        </div>
    </div>
</section>

<section
    class="mb-4 overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
    <form id="scrim-receiving-filter" method="GET" action="{{ route('scrim-receiving.index') }}"
        class="warehouse-scrim-filter-form">
        <div class="warehouse-scrim-filter-header">
            <div>
                <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Filter Receiving</h3>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Saring data berdasarkan tanggal receiving.</p>
            </div>
            <div class="warehouse-scrim-filter-actions">
                <button type="submit"
                    class="inline-flex h-10 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">Cari</button>
                <a href="{{ route('scrim-receiving.index') }}"
                    class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">Reset</a>
            </div>
        </div>
        <div class="warehouse-scrim-filter-fields p-4 sm:p-6">
            <div>
                <label for="scrim-receiving-start-date"
                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Dari Tanggal</label>
                <input id="scrim-receiving-start-date" name="start_date" type="text"
                    value="{{ $filters['start_date'] ?? '' }}" autocomplete="off" placeholder="YYYY-MM-DD"
                    data-date-filter="start_date" data-report-date-filter="start"
                    class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
            </div>
            <div>
                <label for="scrim-receiving-end-date"
                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Sampai Tanggal</label>
                <input id="scrim-receiving-end-date" name="end_date" type="text"
                    value="{{ $filters['end_date'] ?? '' }}" autocomplete="off" placeholder="YYYY-MM-DD"
                    data-date-filter="end_date" data-report-date-filter="end"
                    class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
            </div>
        </div>
    </form>
</section>

<section
    class="warehouse-scrim-table-card min-w-0 max-w-full overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
    <div
        class="flex flex-col gap-3 border-b border-gray-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:border-gray-800">
        <div>
            <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Daftar Scrim Receiving</h3>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Data scrim yang dicatat saat barang datang.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            @can('scrim-receiving.export')
            <x-report-export-button :url="route('scrim-receiving.export')" :pdf-url="route('scrim-receiving.pdf')" />
            @endcan
            @can('scrim-receiving.create')
            <button type="button" @click="$dispatch('open-create-scrim-receiving')"
                class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M12 5v14m-7-7h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                </svg>
                Tambah Data
            </button>
            @endcan
        </div>
    </div>
    <div class="custom-scrollbar warehouse-scrim-table-scroll mx-5 mb-5 mt-4 min-w-0 overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03] sm:mx-6">
        <table id="scrim-receiving-table" class="warehouse-scrim-data-table w-full whitespace-nowrap text-left"
            style="min-width: 1100px;" data-datatable data-datatable-filterable data-datatable-no-order>
            <thead>
                <tr class="border-b border-gray-100 dark:border-gray-800">
                    <th
                        class="sticky left-0 z-10 bg-white px-4 py-3 text-left whitespace-nowrap dark:bg-gray-900 sm:px-5">
                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p>
                    </th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Receiving No</p>
                    </th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Tanggal Receiving</p>
                    </th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim Code</p>
                    </th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim Type</p>
                    </th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Scrim Width</p>
                    </th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Roll Production</p>
                    </th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty</p>
                    </th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5">
                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Operator</p>
                    </th>
                    <th
                        class="sticky right-0 z-10 bg-white px-4 py-3 text-left whitespace-nowrap dark:bg-gray-900 sm:px-5">
                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p>
                    </th>
                </tr>
            </thead>
            <tbody>
                @forelse ($receivings as $receiving)
                <tr data-qty="{{ $receiving->qty }}" class="border-b border-gray-100 dark:border-gray-800">
                    <td
                        class="sticky left-0 z-10 bg-white px-4 py-3 text-gray-800 dark:bg-gray-900 dark:text-white/90 sm:px-5">
                    </td>
                    <td class="px-4 py-3 font-medium text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->receiving_no }}</td>
                    <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{
                        $receiving->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
                    <td class="px-4 py-3 font-medium text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->scrim_code
                        }}</td>
                    <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->scrim_type }}</td>
                    <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ rtrim(rtrim(number_format((float)
                        $receiving->scrim_width, 2, ',', '.'), '0'), ',') }}</td>
                    <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->lot_production }}</td>
                    <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ rtrim(rtrim(number_format((float)
                        $receiving->qty, 2, ',', '.'), '0'), ',') }}</td>
                    <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->createdBy?->name ??
                        '-' }}</td>
                    <td class="sticky right-0 z-10 whitespace-nowrap bg-white px-4 py-3 dark:bg-gray-900 sm:px-5">
                        @can('scrim-receiving.edit')
                        <button type="button" data-datatable-edit-event="open-update-scrim-receiving"
                            data-datatable-edit-payload="{{ json_encode(['id' => $receiving->id, 'receiving_no' => $receiving->receiving_no, 'scrim_code' => $receiving->scrim_code, 'scrim_type' => $receiving->scrim_type, 'scrim_width' => $receiving->scrim_width, 'lot_production' => $receiving->lot_production, 'roll_no' => $receiving->roll_no, 'qty' => $receiving->qty], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}"
                            aria-label="Edit receiving {{ $receiving->scrim_code }}"
                            class="mr-1 inline-flex h-9 items-center justify-center rounded-lg bg-warning-500 px-3 text-xs font-medium text-white transition hover:bg-warning-600">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M19.3028 3.7801C18.4241 2.90142 16.9995 2.90142 16.1208 3.7801L14.3498 5.5511C14.3442 5.55633 14.3387 5.56166 14.3333 5.5671C14.3279 5.57253 14.3225 5.57803 14.3173 5.58359L5.83373 14.0672C5.57259 14.3283 5.37974 14.6497 5.27221 15.003L4.05205 19.0121C3.9714 19.2771 4.04336 19.565 4.23922 19.7608C4.43508 19.9567 4.72294 20.0287 4.98792 19.948L8.99703 18.7279C9.35035 18.6203 9.67176 18.4275 9.93291 18.1663L20.22 7.87928C21.0986 7.0006 21.0986 5.57598 20.22 4.6973L19.3028 3.7801ZM14.8639 7.15833L6.89439 15.1278C6.80735 15.2149 6.74306 15.322 6.70722 15.4398L5.8965 18.1036L8.56029 17.2928C8.67806 17.257 8.7852 17.1927 8.87225 17.1057L16.8417 9.13619L14.8639 7.15833ZM17.9024 8.07553L19.1593 6.81862C19.4522 6.52572 19.4522 6.05085 19.1593 5.75796L18.2421 4.84076C17.9492 4.54787 17.4743 4.54787 17.1814 4.84076L15.9245 6.09767L17.9024 8.07553Z"
                                    fill="#ffffff" />
                            </svg>
                        </button>
                        @endcan
                        @can('scrim-receiving.delete')
                        <form action="{{ route('scrim-receiving.destroy', $receiving->id) }}" method="POST"
                            class="inline-block">
                            @csrf
                            @method('DELETE')
                            <button type="submit"
                                class="inline-flex h-9 items-center justify-center rounded-lg bg-error-500 px-3 text-xs font-medium text-white transition hover:bg-error-600">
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
                    </td>
                </tr>
                @empty
                <tr data-datatable-empty-state>
                    <td colspan="9" class="px-5 py-8 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada
                        data scrim receiving untuk filter ini.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@include('scrim-receiving.scrim-receiving-create')
@include('scrim-receiving.scrim-receiving-edit')
@vite(['resources/js/scrim-receiving.js'])
@endsection