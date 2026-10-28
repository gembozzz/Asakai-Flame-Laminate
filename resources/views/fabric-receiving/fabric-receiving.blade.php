@extends('layouts.app')

@section('title', 'Fabric Receiving | Asakai Flame Laminate')

@section('content')
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Fabric Receiving</h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Catat fabric yang datang secara manual.</p>
</div>

@if (session('success'))
<div class="mb-4 rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400" role="status">
    {{ session('success') }}
</div>
@endif

@error('receiving')
<div class="mb-4 rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400" role="alert">
    {{ $message }}
</div>
@enderror

<section class="mb-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
    <div class="flex min-h-24 items-center justify-between gap-4 rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
        <div>
            <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Jumlah Roll</p>
            <p id="fabric-receiving-total-count" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">{{ number_format($totalCount, 0, ',', '.') }}</p>
        </div>
        <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400" aria-hidden="true">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M4 5h16v14H4zM8 9h8M8 13h5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </div>
    </div>
    <div class="flex min-h-24 items-center justify-between gap-4 rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
        <div>
            <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Qty (meter)</p>
            <p id="fabric-receiving-total-qty" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">{{ rtrim(rtrim(number_format($totalQty, 2, ',', '.'), '0'), ',') }}</p>
        </div>
        <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-success-50 text-success-600 dark:bg-success-500/10 dark:text-success-400" aria-hidden="true">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M5 19V9m7 10V5m7 14v-7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </div>
    </div>
</section>

<section class="mb-4 overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
    <form id="fabric-receiving-filter" method="GET" action="{{ route('fabric-receiving.index') }}" class="warehouse-scrim-filter-form">
        <div class="warehouse-scrim-filter-header">
            <div>
                <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Filter Receiving</h3>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Saring data berdasarkan tanggal input.</p>
            </div>
            <div class="warehouse-scrim-filter-actions">
                <button type="submit" class="inline-flex h-10 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">Cari</button>
                <a href="{{ route('fabric-receiving.index') }}" class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">Reset</a>
            </div>
        </div>
        <div class="warehouse-scrim-filter-fields p-4 sm:p-6">
            <div>
                <label for="fabric-receiving-start-date" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Dari Tanggal</label>
                <input id="fabric-receiving-start-date" name="start_date" type="text" value="{{ $filters['start_date'] ?? '' }}" autocomplete="off" placeholder="YYYY-MM-DD" data-date-filter="start_date" data-report-date-filter="start" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
            </div>
            <div>
                <label for="fabric-receiving-end-date" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Sampai Tanggal</label>
                <input id="fabric-receiving-end-date" name="end_date" type="text" value="{{ $filters['end_date'] ?? '' }}" autocomplete="off" placeholder="YYYY-MM-DD" data-date-filter="end_date" data-report-date-filter="end" class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
            </div>
        </div>
    </form>
</section>

<section class="warehouse-scrim-table-card min-w-0 max-w-full overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
    <div class="flex flex-col gap-3 border-b border-gray-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:border-gray-800">
        <div>
            <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Daftar Fabric Receiving</h3>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Data fabric yang dicatat saat barang datang.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            @can('fabric-receiving.export')
            <x-report-export-button :url="route('fabric-receiving.export')" :pdf-url="route('fabric-receiving.pdf')" />
            @endcan
            @can('fabric-receiving.create')
            <button type="button" @click="$dispatch('open-create-fabric-receiving')" class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 5v14m-7-7h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                Tambah Data
            </button>
            @endcan
        </div>
    </div>
    <div class="warehouse-scrim-table-scroll min-w-0">
        <table id="fabric-receiving-table" class="warehouse-scrim-data-table w-full whitespace-nowrap text-left" style="min-width: 1250px;" data-datatable data-datatable-scroll data-datatable-filterable data-datatable-no-order>
            <thead>
                <tr class="border-b border-gray-100 dark:border-gray-800">
                    <th class="sticky left-0 z-10 bg-white px-4 py-3 text-left whitespace-nowrap dark:bg-gray-900 sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p></th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Fabric Code</p></th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Fabric</p></th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Color</p></th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lot Production</p></th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No. Roll</p></th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty</p></th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Tanggal Input</p></th>
                    <th data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Operator</p></th>
                    <th class="sticky right-0 z-10 bg-white px-4 py-3 text-left whitespace-nowrap dark:bg-gray-900 sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($receivings as $receiving)
                <tr data-qty="{{ $receiving->qty }}" class="border-b border-gray-100 dark:border-gray-800">
                    <td class="sticky left-0 z-10 bg-white px-4 py-3 text-gray-800 dark:bg-gray-900 dark:text-white/90 sm:px-5"></td>
                    <td class="px-4 py-3 font-medium text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->fabric_code }}</td>
                    <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->fabric }}</td>
                    <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->color }}</td>
                    <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->lot_production }}</td>
                    <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->roll_no ?? '-' }}</td>
                    <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ rtrim(rtrim(number_format((float) $receiving->qty, 2, ',', '.'), '0'), ',') }}</td>
                    <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }}</td>
                    <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->createdBy?->name ?? '-' }}</td>
                    <td class="sticky right-0 z-10 whitespace-nowrap bg-white px-4 py-3 dark:bg-gray-900 sm:px-5">
                        @can('fabric-receiving.edit')
                        <button type="button" data-datatable-edit-event="open-update-fabric-receiving" data-datatable-edit-payload="{{ json_encode(['id' => $receiving->id, 'fabric_code' => $receiving->fabric_code, 'fabric' => $receiving->fabric, 'color' => $receiving->color, 'lot_production' => $receiving->lot_production, 'roll_no' => $receiving->roll_no, 'qty' => $receiving->qty], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}" aria-label="Edit receiving {{ $receiving->fabric_code }}" class="mr-1 inline-flex h-9 items-center justify-center rounded-lg bg-warning-500 px-3 text-xs font-medium text-white transition hover:bg-warning-600">Edit</button>
                        @endcan
                        @can('fabric-receiving.delete')
                        <form action="{{ route('fabric-receiving.destroy', $receiving->id) }}" method="POST" class="inline-block">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-lg bg-error-500 px-3 text-xs font-medium text-white transition hover:bg-error-600">Hapus</button>
                        </form>
                        @endcan
                    </td>
                </tr>
                @empty
                <tr data-datatable-empty-state>
                    <td colspan="10" class="px-4 py-8 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada data Fabric Receiving.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@include('fabric-receiving.fabric-receiving-create')
@include('fabric-receiving.fabric-receiving-edit')
@vite(['resources/js/fabric-receiving.js'])
@endsection
