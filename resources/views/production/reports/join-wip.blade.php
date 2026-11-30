@extends('production.reports.scan-index')

@section('report-title', 'Report Join WIP')

@section('report-toolbar-filters')
    <x-report-search-select id="report-filter-id-barang" field="id_barang" label="ID Barang" all-label="Semua ID Barang" :options-url="$optionsUrl" />
    <x-report-search-select id="report-filter-wip-plan-code" field="wip_plan_code" label="WIP Plan" all-label="Semua WIP Plan" :options-url="$optionsUrl" />
    <x-report-search-select id="report-filter-wip-actual-code" field="wip_actual_code" label="WIP Actual" all-label="Semua WIP Actual" :options-url="$optionsUrl" />
    <x-report-search-select id="report-filter-operator" field="operator" label="Operator" all-label="Semua operator" :options-url="$optionsUrl" />
@endsection

@section('report-table-width', 'min-width: 1450px;')

@section('report-column-widths')
    <col style="width: 64px">
    <col style="width: 220px">
    <col style="width: 130px">
    <col style="width: 160px">
    <col style="width: 125px">
    <col style="width: 80px">
    <col style="width: 100px">
    <col style="width: 100px">
    <col style="width: 70px">
    <col style="width: 150px">
    <col style="width: 150px">
    <col style="width: 150px">
    <col style="width: 160px">
    <col style="width: 110px">
    <col style="width: 130px">
    <col style="width: 100px">
    @foreach ($defectColumns as $defectColumn)
        <col style="width: 130px">
    @endforeach
    <col style="width: 220px">
    <col style="width: 190px">
@endsection

@section('report-columns')
    <th data-datatable-column="row_number" class="px-4 py-3 font-semibold" scope="col">No.</th>
    <th data-datatable-column="schedule_id" data-filterable class="px-4 py-3 font-semibold" scope="col">Schedule ID</th>
    <th data-datatable-column="scanned_at" data-filterable class="px-4 py-3 font-semibold" scope="col">Tanggal Input</th>
    <th data-datatable-column="foam_code" data-filterable class="px-4 py-3 font-semibold" scope="col">Foam Code</th>
    <th data-datatable-column="type_foam" data-filterable class="px-4 py-3 font-semibold" scope="col">Type Foam</th>
    <th data-datatable-column="width" data-filterable class="px-4 py-3 font-semibold" scope="col">Width</th>
    <th data-datatable-column="thickness" data-filterable class="px-4 py-3 font-semibold" scope="col">Thickness</th>
    <th data-datatable-column="scrim" data-filterable class="px-4 py-3 font-semibold" scope="col">Scrim</th>
    <th data-datatable-column="wip_ft" data-filterable class="px-4 py-3 font-semibold" scope="col">FT</th>
    <th data-datatable-column="id_barang" data-filterable class="px-4 py-3 font-semibold" scope="col">ID Barang</th>
    <th data-datatable-column="wip_plan_code" data-filterable class="px-4 py-3 font-semibold" scope="col">WIP Plan</th>
    <th data-datatable-column="wip_actual_code" data-filterable class="px-4 py-3 font-semibold" scope="col">WIP Actual</th>
    <th data-datatable-column="substitute_reason" data-filterable class="px-4 py-3 font-semibold" scope="col">Alasan pengganti</th>
    <th data-datatable-column="actual_meter" data-filterable class="px-4 py-3 font-semibold" scope="col">Pemakaian (M)</th>
    <th data-datatable-column="good_meter" data-filterable class="px-4 py-3 font-semibold" scope="col">OK</th>
    <th data-datatable-column="dofu_meter" data-filterable class="px-4 py-3 font-semibold" scope="col">Dofu</th>
    <th data-datatable-column="ng_meter" data-filterable class="px-4 py-3 font-semibold" scope="col">NG</th>
    @foreach ($defectColumns as $defectColumn)
        <th data-datatable-column="{{ $defectColumn['key'] }}" data-filterable class="px-4 py-3 font-semibold" scope="col">
            {{ ucfirst($defectColumn['label']) }} (M)
        </th>
    @endforeach
    <th data-datatable-column="note" data-filterable class="px-4 py-3 font-semibold" scope="col">Catatan</th>
    <th data-datatable-column="operator" data-filterable class="px-4 py-3 font-semibold" scope="col">Operator</th>
@endsection
