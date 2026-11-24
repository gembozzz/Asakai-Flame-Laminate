@extends('production.reports.scan-index')

@section('report-title', 'Report Join Foam')

@section('report-toolbar-filters')
    <x-report-search-select id="report-filter-type" field="type" label="Tipe" all-label="Semua tipe" :options-url="$optionsUrl" />
    <x-report-search-select id="report-filter-wip-code" field="wip_code" label="WIP Code" all-label="Semua WIP Code" :options-url="$optionsUrl" />
    <x-report-search-select id="report-filter-foam-code" field="foam_code" label="Foam Code" all-label="Semua Foam Code" :options-url="$optionsUrl" />
    <x-report-search-select id="report-filter-operator" field="operator" label="Operator" all-label="Semua operator" :options-url="$optionsUrl" />
@endsection

@section('report-table-width', 'min-width: 1430px;')

@section('report-column-widths')
    <col style="width: 64px">
    <col style="width: 220px">
    <col style="width: 130px">
    <col style="width: 150px">
    <col style="width: 150px">
    <col style="width: 130px">
    <col style="width: 150px">
    <col style="width: 100px">
    <col style="width: 130px">
    <col style="width: 165px">
    <col style="width: 190px">
@endsection

@section('report-columns')
    <th data-datatable-column="row_number" class="px-4 py-3 font-semibold" scope="col">No.</th>
    <th data-datatable-column="schedule_id" data-filterable class="px-4 py-3 font-semibold" scope="col">Schedule ID</th>
    <th data-datatable-column="schedule_date" data-filterable class="px-4 py-3 font-semibold" scope="col">Tanggal Schedule</th>
    <th data-datatable-column="wip_code" data-filterable class="px-4 py-3 font-semibold" scope="col">WIP Code</th>
    <th data-datatable-column="foam_code" data-filterable class="px-4 py-3 font-semibold" scope="col">Foam Code</th>
    <th data-datatable-column="lot_looper" data-filterable class="px-4 py-3 font-semibold" scope="col">Lot Looper</th>
    <th data-datatable-column="lot_produksi" data-filterable class="px-4 py-3 font-semibold" scope="col">Lot Produksi</th>
    <th data-datatable-column="actual_meter" data-filterable class="px-4 py-3 font-semibold" scope="col">Aktual (M)</th>
    <th data-datatable-column="material_type" data-filterable class="px-4 py-3 font-semibold" scope="col">Tipe Material</th>
    <th data-datatable-column="scanned_at" data-filterable class="px-4 py-3 font-semibold" scope="col">Waktu Scan</th>
    <th data-datatable-column="operator" data-filterable class="px-4 py-3 font-semibold" scope="col">Operator</th>
@endsection
