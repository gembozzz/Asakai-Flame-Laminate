@php($schProdPrint = config('sch_prod_print'))
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page {
            margin: 28mm 12mm 18mm;
        }

        body {
            color: #1f2937;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 9pt;
            line-height: 1.35;
        }

        .report-header {
            border-bottom: 2px solid #1f2937;
            margin-bottom: 12px;
            padding-bottom: 8px;
        }

        .report-logo {
            height: 42px;
            max-width: 150px;
            object-fit: contain;
        }

        .report-brand-header {
            border-collapse: collapse;
            width: 100%;
        }

        .report-brand-header td {
            padding: 0;
            vertical-align: top;
            width: 50%;
        }

        .report-header-aside {
            text-align: right;
        }

        .report-header-qr {
            height: 45px;
            margin-top: 4px;
            width: 45px;
        }

        .report-brand {
            color: #475569;
            font-size: 9pt;
            margin-top: 2px;
        }

        h1 {
            font-size: 15pt;
            margin: 8px 0 2px;
        }

        .report-meta {
            border-collapse: collapse;
            margin-top: 8px;
            width: 100%;
        }

        .report-meta td {
            padding: 2px 6px 2px 0;
            vertical-align: top;
        }

        .report-meta .meta-label {
            color: #475569;
            font-weight: bold;
            white-space: nowrap;
            width: 115px;
        }

        .report-filters {
            margin-top: 4px;
        }

        .report-table {
            border-collapse: collapse;
            font-size: 8pt;
            margin-top: 8px;
            width: 100%;
        }

        .report-table thead {
            display: table-header-group;
        }

        .report-table tr {
            page-break-inside: avoid;
        }

        .report-table th,
        .report-table td {
            border: 0.5px solid #9ca3af;
            padding: 4px 5px;
            vertical-align: top;
        }

        .report-table th {
            background: #e5e7eb;
            font-weight: bold;
            text-align: left;
        }

        .report-table tbody tr:nth-child(even) {
            background: #f8fafc;
        }

        .report-table .number {
            text-align: right;
            white-space: nowrap;
        }

        .report-summary {
            border-collapse: collapse;
            margin-top: 10px;
            width: auto;
        }

        .report-summary th,
        .report-summary td {
            border: 0.5px solid #9ca3af;
            padding: 4px 8px;
        }

        .report-summary th {
            background: #e5e7eb;
            text-align: left;
        }

        .report-section-title {
            font-size: 11pt;
            margin: 16px 0 4px;
        }

        .empty-state {
            border: 0.5px solid #9ca3af;
            color: #475569;
            padding: 14px;
            text-align: center;
        }

        @if ($schedulePrint ?? false)
        @page {
            size: A4 landscape;
            margin: {{ $schProdPrint['page']['margins_mm']['top'] }}mm {{ $schProdPrint['page']['margins_mm']['right'] }}mm {{ $schProdPrint['page']['margins_mm']['bottom'] }}mm {{ $schProdPrint['page']['margins_mm']['left'] }}mm;
        }

        body {
            color: #000;
            font-family: Arial, sans-serif;
            font-size: {{ $schProdPrint['styles']['A7']['font']['size_pt'] }}pt;
            line-height: 1;
        }

        .schedule-print-header,
        .schedule-print-table,
        .schedule-totals,
        .schedule-signatures {
            border-collapse: collapse;
            width: 100%;
        }

        .schedule-print-top {
            height: {{ $schProdPrint['row_heights_mm']['company_block'] }}mm;
            position: relative;
        }

        .schedule-print-header {
            width: 100%;
        }

        .schedule-print-header td {
            border: 0;
            padding: 0;
            vertical-align: middle;
        }

        .schedule-print-header tr {
            height: 100%;
        }

        .schedule-company {
            font-family: {{ $schProdPrint['styles']['A1']['font']['name'] }}, sans-serif;
            font-size: {{ $schProdPrint['font_sizes_pt']['company'] }}pt;
            font-weight: normal;
            line-height: 1.1;
        }

        .schedule-meta {
            font-family: {{ $schProdPrint['styles']['I1']['font']['name'] }}, sans-serif;
            font-size: {{ $schProdPrint['font_sizes_pt']['shift'] }}pt;
            font-weight: bold;
            text-align: right;
            vertical-align: top !important;
        }

        .schedule-meta-shift {
            line-height: 1;
            margin-bottom: 1.2mm;
        }

        .schedule-meta-revision {
            line-height: 1.4;
        }

        .schedule-print-title {
            font-family: {{ $schProdPrint['styles']['A3']['font']['name'] }}, sans-serif;
            font-size: {{ $schProdPrint['font_sizes_pt']['title'] }}pt;
            font-weight: bold;
            height: {{ $schProdPrint['row_heights_mm']['title'] }}mm;
            line-height: 1;
            margin: 0;
            text-align: center;
        }

        .schedule-print-date {
            font-family: {{ $schProdPrint['styles']['A4']['font']['name'] }}, sans-serif;
            font-size: {{ $schProdPrint['font_sizes_pt']['date'] }}pt;
            height: {{ $schProdPrint['row_heights_mm']['date'] }}mm;
            line-height: 1;
            margin: 0;
            text-align: left;
        }

        .schedule-print-qrs {
            border-collapse: separate;
            border-spacing: 2mm 0;
            margin-left: auto;
            table-layout: fixed;
        }

        .schedule-print-qr-item {
            border: 0 !important;
            height: {{ $schProdPrint['row_heights_mm']['signature_title'] + $schProdPrint['row_heights_mm']['signature_label'] + $schProdPrint['row_heights_mm']['signature_box'] + $schProdPrint['row_heights_mm']['signature_footer'] }}mm;
            text-align: center;
            vertical-align: bottom;
            width: 19mm;
        }

        .schedule-print-qr-item img {
            display: block;
            height: 14mm;
            margin: 0 auto;
            width: 14mm;
        }

        .schedule-print-qr-item span {
            display: block;
            font-size: 7pt;
            font-weight: bold;
            line-height: 1;
            margin-top: 0.7mm;
        }

        .schedule-print-table td.schedule-notes {
            font-size: {{ $schProdPrint['font_sizes_pt']['table'] }}pt;
            padding: 0 1px;
            text-align: left;
        }

        .schedule-print-footer {
            border-collapse: collapse;
            margin-top: 2.5mm;
            page-break-inside: avoid;
            table-layout: fixed;
            width: 100%;
        }

        .schedule-print-footer > tbody > tr > td {
            border: 0;
            padding: 0;
            vertical-align: bottom;
        }

        .schedule-print-signature-cell {
            width: 64%;
        }

        .schedule-print-qr-cell {
            width: 36%;
        }

        .schedule-print-page-next {
            page-break-before: always;
        }

        .schedule-print-table {
            font-family: {{ $schProdPrint['styles']['A7']['font']['name'] }}, sans-serif;
            font-size: {{ $schProdPrint['font_sizes_pt']['table'] }}pt;
            table-layout: fixed;
        }

        .schedule-print-table thead {
            display: table-header-group;
        }

        .schedule-print-table tr {
            page-break-inside: avoid;
        }

        .schedule-print-table .schedule-column-widths th {
            border: 0;
            font-size: 0;
            height: 0;
            line-height: 0;
            padding: 0;
        }

        .schedule-print-table th,
        .schedule-print-table td {
            border: 0.5px solid #000;
            height: {{ $schProdPrint['row_heights_content_mm']['data'] }}mm;
            padding: 0 1px;
            vertical-align: middle;
            overflow: hidden;
            white-space: nowrap;
            text-align: center;
        }

        .schedule-print-table th {
            font-weight: bold;
            height: {{ $schProdPrint['row_heights_content_mm']['heading'] }}mm;
        }

        .schedule-print-table .no-id-heading {
            background: {{ $schProdPrint['styles']['D5']['fill'] }};
        }

        .schedule-print-table .schedule-heading,
        .schedule-print-table .schedule-subheading,
        .schedule-print-table .schedule-cell,
        .schedule-print-table .schedule-total {
            background: {{ $schProdPrint['styles']['M7']['fill'] }};
        }

        .schedule-print-table .act-column {
            background: {{ $schProdPrint['styles']['O7']['fill'] }};
        }

        .schedule-print-table .trial-cell {
            background: {{ $schProdPrint['styles']['D5']['fill'] }};
        }

        .schedule-meta .revision-active {
            border: 0.5px solid #000;
            border-radius: 50%;
            display: inline-block;
            font-weight: bold;
            line-height: 1;
            min-width: 1.15em;
            padding: 0.12em 0.08em;
            text-align: center;
            vertical-align: middle;
        }

        .schedule-total-values td,
        .schedule-total-labels td {
            border: 0.5px solid #000;
            font-size: {{ $schProdPrint['font_sizes_pt']['total'] }}pt;
            height: {{ $schProdPrint['row_heights_content_mm']['total'] }}mm;
            padding: 0 1px;
            text-align: center;
        }

        .schedule-total-values .schedule-total {
            font-weight: bold;
        }

        .schedule-total-values .act-column {
            font-weight: bold;
        }

        .schedule-total-empty {
            border: 0 !important;
            height: 0 !important;
            padding: 0 !important;
        }

        .schedule-signatures {
            table-layout: fixed;
            width: 68%;
        }

        .schedule-signatures td {
            border: 0.5px solid #000;
            padding: 0 2px;
            font-family: Arial, sans-serif;
            font-size: {{ $schProdPrint['font_sizes_pt']['table'] }}pt;
            text-align: center;
            vertical-align: middle;
        }

        .schedule-signature-title,
        .schedule-signature-label {
            font-weight: bold;
        }

        .schedule-signatures tr:first-child {
            height: {{ $schProdPrint['row_heights_mm']['signature_title'] }}mm;
        }

        .schedule-signatures tr:nth-child(2) {
            height: {{ $schProdPrint['row_heights_mm']['signature_label'] }}mm;
        }

        .schedule-signatures tr:nth-child(4) {
            height: {{ $schProdPrint['row_heights_mm']['signature_footer'] }}mm;
        }

        .schedule-signature-box {
            height: {{ $schProdPrint['row_heights_mm']['signature_box'] }}mm;
        }
        @endif
    </style>
</head>

<body>
    @if (! ($schedulePrint ?? false))
    <header class="report-header">
        <table class="report-brand-header">
            <tr>
                <td>
                    <img class="report-logo" src="{{ asset('./assets/src/images/logo/inoac.png') }}"
                        alt="PT Inoac Polytechno Indonesia">
                    <div class="report-brand">Dept Flame Laminate</div>
                </td>
                <td class="report-header-aside">@yield('report-header-aside')</td>
            </tr>
        </table>
        <h1>{{ $title }}</h1>
        <table class="report-meta">
            <tr>
                <td class="meta-label">Periode</td>
                <td>{{ $period }}</td>
                <td class="meta-label">Dicetak</td>
                <td>{{ $printedAt->format('d/m/Y H:i:s') }} WIB</td>
            </tr>
            <tr>
                <td class="meta-label">Dicetak Oleh</td>
                <td colspan="3">{{ $printedBy }}</td>
            </tr>
        </table>
        @if ($activeFilters)
        <div class="report-filters">
            <strong>Filter:</strong>
            @foreach ($activeFilters as $filter)
            {{ $filter['label'] }}: {{ $filter['value'] }}@if (! $loop->last); @endif
            @endforeach
        </div>
        @endif
    </header>
    @endif
    @yield('report-content')
</body>

</html>