@extends('layouts.app')

@section('title', 'Fabric Receiving')

@section('content')
<div id="fabric-receiving-page" class="space-y-4"
    data-print-receiving-id="{{ session('print_receiving_id', '') }}"
    data-item-search-url="{{ route('fabric-receiving.item-master-search') }}"
    data-label-batches-url="{{ route('fabric-receiving.label-batches') }}"
    data-label-batch-preview-url="{{ route('fabric-receiving.label-batches.preview', ['receivingNo' => '__RECEIVING_NO__']) }}">
    <div class="mb-2">
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Fabric Receiving</h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Catat fabric yang datang dan cetak label QR.</p>
    </div>

    @if (session('success'))
    <div class="fixed bottom-5 left-5 z-40 max-w-md rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700 shadow-lg dark:border-success-500/30 dark:bg-gray-900 dark:text-success-400"
        role="status" aria-live="polite" data-fabric-receiving-toast>
        {{ session('success') }}
    </div>
    @endif

    @if ($errors->any())
    <div class="rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400"
        role="alert">
        Periksa kembali isian yang ditandai pada formulir.
    </div>
    @endif

    @error('receiving')
    <div class="rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400"
        role="alert">{{ $message }}</div>
    @enderror

    <section class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div class="flex min-h-24 items-center justify-between gap-4 rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Jumlah Roll</p>
                <p id="fabric-receiving-total-count" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">{{ number_format($totalCount, 0, ',', '.') }}</p>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400" aria-hidden="true">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M4 5h16v14H4zM8 9h8M8 13h5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" /></svg>
            </div>
        </div>
        <div class="flex min-h-24 items-center justify-between gap-4 rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-white/[0.03]">
            <div>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Qty (meter)</p>
                <p id="fabric-receiving-total-qty" class="mt-1.5 text-2xl font-semibold text-gray-800 dark:text-white/90">{{ rtrim(rtrim(number_format($totalQty, 2, ',', '.'), '0'), ',') }}</p>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-success-50 text-success-600 dark:bg-success-500/10 dark:text-success-400" aria-hidden="true">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M5 19V9m7 10V5m7 14v-7" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>
            </div>
        </div>
    </section>

    <section class="overflow-visible rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <form id="fabric-receiving-filter" method="GET" action="{{ route('fabric-receiving.index') }}" class="warehouse-scrim-filter-form">
            <div class="warehouse-scrim-filter-header">
                <div>
                    <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Filter Receiving</h3>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Saring data berdasarkan tanggal dan status fabric.</p>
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
                <div class="relative min-w-0" data-fabric-status-select>
                    <label for="fabric-receiving-status-search" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Status</label>
                    <input id="fabric-receiving-status-search" type="search" autocomplete="off" placeholder="Semua status"
                        value="{{ ['plan' => 'Allocated', 'common' => 'Common', 'trial' => 'Trial'][$filters['status'] ?? ''] ?? '' }}"
                        aria-haspopup="listbox" aria-controls="fabric-receiving-status-options"
                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs outline-none transition placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <input type="hidden" name="status" value="{{ $filters['status'] ?? '' }}" data-fabric-status-value>
                    <div id="fabric-receiving-status-options" role="listbox" class="absolute left-0 right-0 top-full z-30 mt-1 hidden max-h-52 overflow-y-auto rounded-lg border border-gray-200 bg-white p-1 shadow-xl dark:border-gray-700 dark:bg-gray-900">
                        <button type="button" role="option" data-status-value="" data-status-label="Semua status" class="block w-full rounded px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800">Semua status</button>
                        <button type="button" role="option" data-status-value="plan" data-status-label="Allocated" class="block w-full rounded px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800">Allocated</button>
                        <button type="button" role="option" data-status-value="common" data-status-label="Common" class="block w-full rounded px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800">Common</button>
                        <button type="button" role="option" data-status-value="trial" data-status-label="Trial" class="block w-full rounded px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800">Trial</button>
                    </div>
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
                @can('fabric-receiving.view')
                <button type="button" data-label-batches-open aria-haspopup="dialog" aria-controls="fabric-receiving-batch-label-modal" class="inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-lg border border-brand-500 px-4 text-sm font-medium text-brand-600 transition hover:bg-brand-50 dark:text-brand-300 dark:hover:bg-brand-500/10">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7h16v13H4zM7 4h10v3M8 11h8M8 15h5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" /></svg>
                    Cetak Label
                </button>
                @endcan
                @can('fabric-receiving.create')
                <button type="button" @click="$dispatch('open-create-fabric-receiving')" class="inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 5v14m-7-7h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" /></svg>
                    Tambah Data
                </button>
                @endcan
            </div>
        </div>
        <div class="warehouse-scrim-table-scroll min-w-0 overflow-x-auto">
            <table id="fabric-receiving-table" class="warehouse-scrim-data-table w-full whitespace-nowrap text-left" style="min-width: 1700px;"
                data-datatable
                data-datatable-filterable
                data-datatable-ajax="{{ route('fabric-receiving.data', request()->only(['start_date', 'end_date', 'status'])) }}"
                data-datatable-filter-options="{{ route('fabric-receiving.filter-options', request()->only(['start_date', 'end_date', 'status'])) }}"
                data-datatable-no-order
                data-datatable-scroll
                data-datatable-scroll-start="left"
                data-datatable-export-controls="[data-report-export-controls]">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th data-datatable-column="number" class="sticky left-0 z-10 bg-white px-4 py-3 text-left whitespace-nowrap dark:bg-gray-900 sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No.</p></th>
                        <th data-datatable-column="receiving_no" data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Receiving No</p></th>
                        <th data-datatable-column="received_at" data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Tanggal Receiving</p></th>
                        <th data-datatable-column="fabric_status" data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Status</p></th>
                        <th data-datatable-column="item" data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Item</p></th>
                        <th data-datatable-column="fabric_code" data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Fabric Code</p></th>
                        <th data-datatable-column="fabric" data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Fabric</p></th>
                        <th data-datatable-column="color" data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Color</p></th>
                        <th data-datatable-column="lot_production" data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Lot Production</p></th>
                        <th data-datatable-column="roll_no" data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">No. Roll</p></th>
                        <th data-datatable-column="qty" data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Qty</p></th>
                        <th data-datatable-column="pic" data-filterable class="px-4 py-3 text-left whitespace-nowrap sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">PIC</p></th>
                        <th data-datatable-column="actions" class="sticky right-0 z-10 table-action-column bg-white px-4 py-3 text-left dark:bg-gray-900 sm:px-5"><p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Aksi</p></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($receivings as $receiving)
                    <tr data-qty="{{ $receiving->qty }}" class="border-b border-gray-100 dark:border-gray-800">
                        <td class="sticky left-0 z-10 bg-white px-4 py-3 text-gray-800 dark:bg-gray-900 dark:text-white/90 sm:px-5"></td>
                        <td class="px-4 py-3 font-medium text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->receiving_no }}</td>
                        <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->created_at->timezone('Asia/Jakarta')->format('d-m-Y H:i') }}</td>
                        <td class="px-4 py-3 sm:px-5">
                            @if ($receiving->fabric_status === 'plan')
                            <span class="inline-flex rounded-full bg-blue-50 px-2.5 py-1 text-xs font-medium text-blue-700 dark:bg-blue-500/15 dark:text-blue-300">Allocated</span>
                            @elseif ($receiving->fabric_status === 'trial')
                            <span class="inline-flex rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">Trial</span>
                            @else
                            <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-200">Common</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->fabric_status === 'plan' ? $receiving->item_id : '-' }}</td>
                        <td class="px-4 py-3 font-medium text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->fabric_code }}</td>
                        <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->fabric }}</td>
                        <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->color }}</td>
                        <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->lot_production }}</td>
                        <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->roll_no ?? '-' }}</td>
                        <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ rtrim(rtrim(number_format((float) $receiving->qty, 2, ',', '.'), '0'), ',') }}</td>
                        <td class="px-4 py-3 text-gray-800 dark:text-white/90 sm:px-5">{{ $receiving->createdBy?->name ?? '-' }}</td>
                        <td class="sticky right-0 z-10 table-action-column bg-white px-4 py-3 dark:bg-gray-900 sm:px-5">
                            <button type="button" data-label-trigger data-label-url="{{ route('fabric-receiving.label', $receiving->id) }}" aria-label="Cetak label {{ $receiving->receiving_no }}" title="Cetak label" class="mr-1 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-500 text-white transition hover:bg-brand-600">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3z" stroke="currentColor" stroke-width="1.7" />
                                    <path d="M5 5h3v3H5zM16 5h3v3h-3zM5 16h3v3H5zM14 14h3v3h-3zM19 14h2v2h-2zM14 19h2v2h-2zM18 18h3v3h-3z" fill="currentColor" />
                                </svg>
                            </button>
                            @can('fabric-receiving.edit')
                            <button type="button" data-datatable-edit-event="open-update-fabric-receiving"
                                data-datatable-edit-payload="{{ json_encode(array_merge($receiving->toArray(), ['item_master' => $receiving->itemMaster?->toArray()]), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}"
                                aria-label="Edit receiving {{ $receiving->receiving_no }}" title="Edit" class="mr-1 inline-flex h-9 w-9 items-center justify-center rounded-lg bg-warning-500 text-white transition hover:bg-warning-600">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m14 5 5 5M4 20l4-.8L19 8a2.1 2.1 0 0 0-3-3L5 16l-1 4Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
                            </button>
                            @endcan
                            @can('fabric-receiving.delete')
                            <form action="{{ route('fabric-receiving.destroy', $receiving->id) }}" method="POST" class="inline-block">
                                @csrf
                                @method('DELETE')
                                <button type="submit" aria-label="Hapus receiving {{ $receiving->receiving_no }}" title="Hapus" class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-error-500 text-white transition hover:bg-error-600">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7h16M10 11v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                </button>
                            </form>
                            @endcan
                        </td>
                    </tr>
                    @empty
                    <tr data-datatable-empty-state><td colspan="13" class="px-4 py-8 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada data Fabric Receiving.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @canany(['fabric-receiving.create', 'fabric-receiving.edit'])
    @include('fabric-receiving.fabric-receiving-create')
    @endcanany
</div>

<div id="fabric-receiving-batch-label-modal" class="fixed inset-0 z-[1000000] hidden items-center justify-center bg-gray-900/60 p-3 sm:p-5" role="dialog" aria-modal="true" aria-labelledby="fabric-receiving-batch-label-title"
    data-default-receiving-no="{{ $initialLabelBatch['receiving_no'] ?? '' }}"
    data-default-print-url="{{ $initialLabelPreview['print_url'] ?? '' }}">
    <div class="relative my-auto flex max-h-[calc(100dvh-1.5rem)] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-2xl dark:border-gray-800 dark:bg-gray-900">
        <div class="shrink-0 border-b border-gray-100 px-5 py-3 dark:border-gray-800 sm:px-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 id="fabric-receiving-batch-label-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Cetak Label Thermal (100 x 50 mm)</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pilih receiving no untuk melihat seluruh item yang akan dicetak.</p>
                </div>
                <button type="button" data-batch-label-close aria-label="Tutup modal" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" /></svg>
                </button>
            </div>
        </div>
        <div class="min-h-0 flex-1 overflow-y-auto p-5 sm:p-6">
            <label id="fabric-receiving-batch-label-select-label" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Pilih Receiving No <span class="text-error-500">*</span></label>
            <div class="relative" data-batch-label-picker>
                <button id="fabric-receiving-batch-label-trigger" type="button" role="combobox" aria-haspopup="listbox" aria-expanded="false" aria-controls="fabric-receiving-batch-label-options" aria-labelledby="fabric-receiving-batch-label-select-label" @disabled(!$initialLabelBatch)
                    class="flex h-11 w-full items-center justify-between gap-3 rounded-lg border border-gray-300 bg-white px-4 text-left text-sm text-gray-800 shadow-theme-xs outline-none transition hover:border-brand-500 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 disabled:cursor-not-allowed disabled:opacity-60 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <span data-batch-label-selected class="truncate">{{ $initialLabelBatch['label'] ?? 'Belum ada receiving' }}</span>
                    <svg data-batch-label-chevron class="h-4 w-4 shrink-0 text-gray-400 transition-transform" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 7.47a.75.75 0 011.06 0L10 11.19l3.72-3.72a.75.75 0 111.06 1.06l-4.25 4.25a.75.75 0 01-1.06 0L5.22 8.53a.75.75 0 010-1.06z" clip-rule="evenodd"></path></svg>
                </button>
                <div data-batch-label-dropdown class="absolute left-0 right-0 top-full z-40 mt-2 hidden overflow-hidden rounded-xl border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-900">
                    <div class="border-b border-gray-200 p-2 dark:border-gray-800">
                        <label class="sr-only" for="fabric-receiving-batch-label-search">Cari Receiving No</label>
                        <input id="fabric-receiving-batch-label-search" data-batch-label-search type="search" autocomplete="off" placeholder="Cari Receiving No..."
                            class="h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 outline-none placeholder:text-gray-400 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-950 dark:text-white/90">
                    </div>
                    <div id="fabric-receiving-batch-label-options" data-batch-label-options role="listbox" aria-labelledby="fabric-receiving-batch-label-select-label" class="max-h-60 overflow-y-auto p-1">
                        <p class="px-3 py-5 text-center text-sm text-gray-500 dark:text-gray-400">{{ $initialLabelBatch ? 'Memuat daftar Receiving No lainnya...' : 'Belum ada receiving.' }}</p>
                    </div>
                </div>
            </div>
            <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">Satu label akan dibuat untuk setiap item aktif pada receiving no yang dipilih.</p>
            <p data-batch-label-error role="alert" class="mt-3 hidden rounded-lg border border-error-200 bg-error-50 px-3 py-2 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400"></p>

            <div class="mt-5 overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="flex items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-4 py-3 dark:border-gray-700 dark:bg-gray-800">
                    <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">Preview Items</h3>
                    <span data-batch-label-summary class="text-xs text-gray-500 dark:text-gray-400" aria-live="polite">
                        @if ($initialLabelPreview)
                        {{ number_format($initialLabelPreview['item_count'], 0, ',', '.') }} item · {{ number_format($initialLabelPreview['total_qty'], 2, ',', '.') }} mtr
                        @endif
                    </span>
                </div>
                <div class="max-h-[45vh] overflow-auto">
                    <table class="w-full min-w-[720px] text-left text-sm">
                        <thead class="sticky top-0 z-10 bg-white dark:bg-gray-900">
                            <tr class="border-b border-gray-100 dark:border-gray-800">
                                <th class="px-3 py-2.5 font-medium text-gray-500 dark:text-gray-400">Type</th>
                                <th class="px-3 py-2.5 font-medium text-gray-500 dark:text-gray-400">Item Code</th>
                                <th class="px-3 py-2.5 font-medium text-gray-500 dark:text-gray-400">Fabric</th>
                                <th class="px-3 py-2.5 font-medium text-gray-500 dark:text-gray-400">Color</th>
                                <th class="px-3 py-2.5 font-medium text-gray-500 dark:text-gray-400">Lot No</th>
                                <th class="px-3 py-2.5 text-right font-medium text-gray-500 dark:text-gray-400">Qty (mtr)</th>
                            </tr>
                        </thead>
                        <tbody data-batch-label-items class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse ($initialLabelPreview['items'] ?? [] as $item)
                            <tr class="text-gray-800 dark:text-white/90">
                                <td class="px-3 py-3">{{ $item['type'] ?: '-' }}</td>
                                <td class="px-3 py-3">{{ $item['item_code'] ?: '-' }}</td>
                                <td class="px-3 py-3">{{ $item['fabric'] ?: '-' }}</td>
                                <td class="px-3 py-3">{{ $item['color'] ?: '-' }}</td>
                                <td class="px-3 py-3">{{ $item['lot_no'] ?: '-' }}</td>
                                <td class="px-3 py-3 text-right tabular-nums">{{ $item['qty'] ?: '-' }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="6" class="px-3 py-8 text-center text-sm text-gray-500 dark:text-gray-400">{{ $initialLabelBatch ? 'Tidak ada item aktif pada receiving no ini.' : 'Pilih Receiving No untuk melihat preview.' }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="flex shrink-0 justify-end gap-3 border-t border-gray-100 px-5 py-3 dark:border-gray-800 sm:px-6">
            <button type="button" data-batch-label-close class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Batal</button>
            <button type="button" data-batch-label-print @disabled(empty($initialLabelPreview['items'] ?? [])) class="inline-flex h-10 items-center justify-center gap-2 rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M7 8V3h10v5M7 17H5a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M7 14h10v7H7z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" /></svg>
                Cetak Label
            </button>
        </div>
    </div>
</div>

<div id="fabric-receiving-label-modal" class="fixed inset-0 z-[1000000] hidden items-center justify-center bg-gray-900/60 p-3 sm:p-5" role="dialog" aria-modal="true" aria-labelledby="fabric-receiving-label-title">
    <div class="relative my-auto flex max-h-[calc(100dvh-1.5rem)] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-2xl dark:border-gray-800 dark:bg-gray-900">
        <div class="shrink-0 border-b border-gray-100 px-5 py-3 dark:border-gray-800 sm:px-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 id="fabric-receiving-label-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Print Label Thermal - 100mm x 50mm</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Preview label akan dicetak pada kertas thermal 100mm x 50mm</p>
                </div>
                <button type="button" data-label-close aria-label="Tutup modal" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                </button>
            </div>
        </div>
        <div class="min-h-0 flex-1 overflow-y-auto p-5 sm:p-6">
            <div class="my-1 flex justify-center overflow-x-auto rounded-xl bg-gray-100 p-4 dark:bg-gray-800">
                <div id="fabric-receiving-label-preview" class="relative h-[50mm] w-[100mm] shrink-0 overflow-hidden bg-white text-black shadow">
                    <img data-preview-qr alt="QR code" class="absolute left-[6.5mm] top-[10mm] h-[30mm] w-[30mm] object-contain">
                    <div class="absolute bottom-[4mm] left-[40mm] right-[2mm] top-[11.5mm] overflow-hidden">
                        <div data-preview-title class="mb-[1mm] max-h-[8.4mm] overflow-hidden break-words text-[12pt] font-bold leading-[4.2mm]"></div>
                        <div data-preview-lines class="space-y-[0.6mm] text-[9pt]"></div>
                    </div>
                    <div data-preview-receiving-no class="absolute bottom-[1mm] right-[2mm] max-w-[56mm] truncate text-right text-[6pt]"></div>
                </div>
            </div>
            <div class="mt-5 flex justify-end gap-3 border-t border-gray-100 pt-4 dark:border-gray-800">
                <button type="button" data-label-close class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Close</button>
                <button type="button" data-label-print class="inline-flex h-10 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white hover:bg-brand-600">Print Label</button>
            </div>
        </div>
    </div>
</div>
@vite(['resources/js/fabric-receiving.js'])
@endsection
