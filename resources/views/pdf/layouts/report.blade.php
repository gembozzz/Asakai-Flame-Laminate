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
    </style>
</head>

<body>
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
    @yield('report-content')
</body>

</html>