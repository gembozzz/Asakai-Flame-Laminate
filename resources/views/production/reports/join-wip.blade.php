@extends('production.reports.scan-index')

@section('report-title', 'Report Join WIP')

@section('report-toolbar-filters')
    <x-report-search-select id="report-filter-id-barang" field="id_barang" label="ID Barang" all-label="Semua ID Barang" :options-url="$optionsUrl" />
    <x-report-search-select id="report-filter-wip-code" field="wip_code" label="WIP Code" all-label="Semua WIP Code" :options-url="$optionsUrl" />
    <x-report-search-select id="report-filter-operator" field="operator" label="Operator" all-label="Semua operator" :options-url="$optionsUrl" />
@endsection

@section('report-table-width', 'min-width: 1450px;')

@section('report-column-widths')
    <col style="width: 64px">
    <col style="width: 220px">
    <col style="width: 130px">
    <col style="width: 70px">
    <col style="width: 150px">
    <col style="width: 150px">
    <col style="width: 110px">
    <col style="width: 130px">
    <col style="width: 140px">
    <col style="width: 220px">
    <col style="width: 165px">
    <col style="width: 190px">
@endsection

@section('report-columns')
    <th data-datatable-column="row_number" class="px-4 py-3 font-semibold" scope="col">No.</th>
    <th data-datatable-column="schedule_id" data-filterable class="px-4 py-3 font-semibold" scope="col">Schedule ID</th>
    <th data-datatable-column="schedule_date" data-filterable class="px-4 py-3 font-semibold" scope="col">Tanggal Schedule</th>
    <th data-datatable-column="item_number" data-filterable class="px-4 py-3 font-semibold" scope="col">No.</th>
    <th data-datatable-column="id_barang" data-filterable class="px-4 py-3 font-semibold" scope="col">ID Barang</th>
    <th data-datatable-column="wip_code" data-filterable class="px-4 py-3 font-semibold" scope="col">WIP Code</th>
    <th data-datatable-column="actual_meter" data-filterable class="px-4 py-3 font-semibold" scope="col">Aktual (M)</th>
    <th data-datatable-column="good_meter" data-filterable class="px-4 py-3 font-semibold" scope="col">Meter Baik</th>
    <th data-datatable-column="stock_shortage" data-filterable class="px-4 py-3 font-semibold" scope="col">Kekurangan Stok</th>
    <th data-datatable-column="note" data-filterable class="px-4 py-3 font-semibold" scope="col">Catatan</th>
    <th data-datatable-column="scanned_at" data-filterable class="px-4 py-3 font-semibold" scope="col">Waktu Input</th>
    <th data-datatable-column="operator" data-filterable class="px-4 py-3 font-semibold" scope="col">Operator</th>
@endsection
