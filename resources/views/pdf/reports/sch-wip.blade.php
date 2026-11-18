@php
    $scale = $layout['pdf_scale'];
    $columnWidths = $layout['pdf_column_widths'];
    $headerWidths = $layout['header_widths'];
    $columnWidth = static fn (int $offset, int $length): string => number_format(
        array_sum(array_slice($columnWidths, $offset, $length)),
        5,
        '.',
        '',
    ).'%';
@endphp
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <style>
        @page {
            size: A4 landscape;
            margin: 0.25in;
        }

        body {
            color: #000;
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
        }

        .print-page {
            page-break-after: always;
            position: relative;
        }

        .print-page:last-child {
            page-break-after: auto;
        }

        .sheet-header,
        .schedule-table {
            border-collapse: collapse;
            table-layout: fixed;
            width: 100%;
        }

        .sheet-header td {
            border: 0;
            font-size: 0;
            line-height: 0;
            overflow: hidden;
            padding: 0;
            vertical-align: middle;
        }

        .sheet-header .row-one td {
            height: {{ number_format(18 * $scale, 5, '.', '') }}pt;
        }

        .sheet-header .row-two,
        .sheet-header .row-four {
            height: {{ number_format(13.95 * $scale, 5, '.', '') }}pt;
        }

        .sheet-header .row-two td,
        .sheet-header .row-four td {
            height: {{ number_format(13.95 * $scale, 5, '.', '') }}pt;
        }

        .sheet-header .row-three td {
            height: {{ number_format(22.8 * $scale, 5, '.', '') }}pt;
        }

        .sheet-header .row-five td {
            height: {{ number_format(15 * $scale, 5, '.', '') }}pt;
        }

        .sheet-header .row-six td {
            height: 0;
        }

        .sheet-header .width-row td {
            border: 0;
            height: 0;
            padding: 0;
        }

        .sheet-header td.company {
            font-size: {{ number_format(8 * $scale, 5, '.', '') }}pt;
            font-weight: normal;
            line-height: 1;
            white-space: nowrap;
        }

        .sheet-header td.revisions {
            font-size: {{ number_format(10 * $scale, 5, '.', '') }}pt;
            font-weight: normal;
            text-align: right;
            line-height: 1;
            vertical-align: middle;
            white-space: nowrap;
        }

        .revision-active {
            border: 0.6px solid #2878d0;
            border-radius: 50%;
            display: inline-block;
            line-height: 1.25;
            min-width: 1.25em;
            text-align: center;
        }

        .qr-code {
            height: 48px;
            position: absolute;
            right: 0;
            top: {{ number_format(30 * $scale, 5, '.', '') }}pt;
            width: 48px;
            z-index: 1;
        }

        .sheet-header td.title {
            font-size: {{ number_format(18 * $scale, 5, '.', '') }}pt;
            font-weight: bold;
            line-height: 1;
            text-align: center;
        }

        .sheet-header td.subtitle {
            font-size: {{ number_format(12 * $scale, 5, '.', '') }}pt;
            font-weight: bold;
            line-height: 1;
            text-align: center;
        }

        .sheet-header td.date {
            font-size: {{ number_format(10 * $scale, 5, '.', '') }}pt;
            font-weight: normal;
            line-height: 1;
            text-align: left;
            white-space: nowrap;
        }

        .schedule-table {
            font-family: Arial, sans-serif;
        }

        .schedule-table thead {
            display: table-header-group;
        }

        .schedule-table tr {
            page-break-inside: avoid;
        }

        .schedule-table th,
        .schedule-table td {
            border: 0.5pt solid #000;
            height: {{ number_format(17.55 * $scale, 5, '.', '') }}pt;
            padding: 0 1px;
            line-height: 1;
            overflow: hidden;
            text-align: center;
            vertical-align: middle;
            white-space: nowrap;
        }

        .schedule-table th {
            font-size: {{ number_format(8 * $scale, 5, '.', '') }}pt;
            font-weight: bold;
            height: {{ number_format(19.95 * $scale, 5, '.', '') }}pt;
            line-height: 1.05;
            white-space: normal;
        }

        .schedule-table .width-row th {
            border: 0;
            font-size: 0;
            height: 0;
            line-height: 0;
            padding: 0;
        }

        .schedule-table .data-row td {
            font-size: {{ number_format(8 * $scale, 5, '.', '') }}pt;
            font-weight: bold;
            height: {{ number_format(17.55 * $scale, 5, '.', '') }}pt;
        }

        .schedule-table .shade {
            background: #808080;
        }

        .schedule-table .total-row td {
            font-size: {{ number_format(8 * $scale, 5, '.', '') }}pt;
            font-weight: bold;
            height: {{ number_format(13.95 * $scale, 5, '.', '') }}pt;
        }

        .schedule-table .total-label {
            text-align: right;
        }

        .signatures {
            display: block;
            height: auto;
            margin-top: {{ number_format(15 * $scale, 5, '.', '') }}pt;
            page-break-inside: avoid;
        }

        .empty-state {
            font-family: Arial, sans-serif;
            font-size: 10pt;
            padding-top: 15mm;
            text-align: center;
        }
    </style>
</head>

<body>
    @forelse ($groups as $group)
    <section class="print-page">
        <table class="sheet-header">
            <colgroup>
                @foreach ($layout['pdf_column_widths'] as $width)
                <col style="width: {{ number_format($width, 5, '.', '') }}%">
                @endforeach
            </colgroup>
            <tbody>
                <tr class="width-row">
                    @foreach ($layout['pdf_column_widths'] as $width)
                    <td style="width: {{ number_format($width, 5, '.', '') }}%"></td>
                    @endforeach
                </tr>
                <tr class="row-one">
                    <td class="company" colspan="4" style="width: {{ $headerWidths['company'] }}%">PT INOAC POLYTECHNO INDONESIA</td>
                    <td colspan="7" style="width: {{ $headerWidths['company_gap'] }}%"></td>
                    <td class="revisions" colspan="6" style="width: {{ $headerWidths['revision'] }}%">
                REVISI&nbsp;&nbsp;
                @foreach ($group['display_revisions'] ?? $group['revisions'] as $revision)
                @if (!$loop->first)&nbsp;@endif<span class="{{ $revision === $group['revision'] ? 'revision-active' : '' }}">{{ $revision }}</span>
                @endforeach
                    </td>
                </tr>
                <tr class="row-two">
                    <td class="company" colspan="4" style="width: {{ $headerWidths['company'] }}%">FLAME LAMINATE</td>
                    <td colspan="13" style="width: {{ 100 - $headerWidths['company'] }}%"></td>
                </tr>
                <tr class="row-three">
                    <td class="title" colspan="17">SCHEDULE PRODUCTION</td>
                </tr>
                <tr class="row-four">
                    <td class="subtitle" colspan="17">WIP (FOAM TRICOT / PU FILM)</td>
                </tr>
                <tr class="row-five">
                    <td class="date" colspan="6" style="width: {{ $headerWidths['date'] }}%">{{ $group['date_header'] }}</td>
                    <td class="date" colspan="11" style="width: {{ $headerWidths['date_tail'] }}%; text-align: right">{{ mb_strtoupper($group['shift']) }}</td>
                </tr>
                <tr class="row-six">
                    <td colspan="17"></td>
                </tr>
            </tbody>
        </table>

        @if (!empty($group['qr_code']))
        <img class="qr-code" src="{{ $group['qr_code'] }}" alt="QR {{ $group['wip_id'] }}">
        @endif

        <table class="schedule-table">
            <colgroup>
                @foreach ($layout['pdf_column_widths'] as $width)
                <col style="width: {{ number_format($width, 5, '.', '') }}%">
                @endforeach
            </colgroup>
            <thead>
                <tr class="width-row">
                    @foreach ($layout['pdf_column_widths'] as $width)
                    <th style="width: {{ number_format($width, 5, '.', '') }}%"></th>
                    @endforeach
                </tr>
                <tr>
                    <th rowspan="2" style="width: {{ $columnWidth(0, 1) }}">NO</th>
                    <th colspan="2" style="width: {{ $columnWidth(1, 2) }}">PRODUCTION</th>
                    <th rowspan="2" style="width: {{ $columnWidth(3, 1) }}">NO.<br>SETTING</th>
                    <th rowspan="2" style="width: {{ $columnWidth(4, 1) }}">WIP CODE</th>
                    <th rowspan="2" style="width: {{ $columnWidth(5, 1) }}">PART CODE</th>
                    <th rowspan="2" style="width: {{ $columnWidth(6, 1) }}">TYPE FOAM</th>
                    <th class="shade" rowspan="2" style="width: {{ $columnWidth(7, 1) }}">QTY FOAM<br>(ROLL)</th>
                    <th style="width: {{ $columnWidth(8, 1) }}">WIDTH</th>
                    <th style="width: {{ $columnWidth(9, 1) }}">THICKNESS</th>
                    <th colspan="2" style="width: {{ $columnWidth(10, 2) }}">BACKING</th>
                    <th style="width: {{ $columnWidth(12, 1) }}">WIP</th>
                    <th class="shade" colspan="2" style="width: {{ $columnWidth(13, 2) }}">QTY</th>
                    <th class="shade" rowspan="2" style="width: {{ $columnWidth(15, 1) }}">ACTUAL</th>
                    <th rowspan="2" style="width: {{ $columnWidth(16, 1) }}">KETERANGAN</th>
                </tr>
                <tr>
                    <th style="width: {{ $columnWidth(1, 1) }}">START</th>
                    <th style="width: {{ $columnWidth(2, 1) }}">FINISH</th>
                    <th style="width: {{ $columnWidth(8, 1) }}">(MM)</th>
                    <th style="width: {{ $columnWidth(9, 1) }}">(MM)</th>
                    <th style="width: {{ $columnWidth(10, 1) }}">SCRIM</th>
                    <th style="width: {{ $columnWidth(11, 1) }}">WIDTH</th>
                    <th style="width: {{ $columnWidth(12, 1) }}">FT</th>
                    <th class="shade" style="width: {{ $columnWidth(13, 1) }}">ROLL</th>
                    <th class="shade" style="width: {{ $columnWidth(14, 1) }}">METER</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($group['items'] as $item)
                <tr class="data-row">
                    <td style="width: {{ $columnWidth(0, 1) }}">{{ $item['no'] }}</td>
                    <td style="width: {{ $columnWidth(1, 1) }}">{{ $item['start'] }}</td>
                    <td style="width: {{ $columnWidth(2, 1) }}">{{ $item['finish'] }}</td>
                    <td style="width: {{ $columnWidth(3, 1) }}">{{ $item['no_setting'] }}</td>
                    <td style="width: {{ $columnWidth(4, 1) }}">{{ $item['wip_code'] }}</td>
                    <td style="width: {{ $columnWidth(5, 1) }}">{{ $item['foam_code'] }}</td>
                    <td style="width: {{ $columnWidth(6, 1) }}">{{ $item['type_foam'] }}</td>
                    <td style="width: {{ $columnWidth(7, 1) }}">{{ $item['qty_foam'] }}</td>
                    <td style="width: {{ $columnWidth(8, 1) }}">{{ $item['width'] }}</td>
                    <td style="width: {{ $columnWidth(9, 1) }}">{{ $item['thickness'] }}</td>
                    <td style="width: {{ $columnWidth(10, 1) }}">{{ $item['scrim'] }}</td>
                    <td style="width: {{ $columnWidth(11, 1) }}">{{ $item['scrim_width'] }}</td>
                    <td style="width: {{ $columnWidth(12, 1) }}">{{ $item['wip_ft'] }}</td>
                    <td style="width: {{ $columnWidth(13, 1) }}">{{ $item['roll_wip'] }}</td>
                    <td style="width: {{ $columnWidth(14, 1) }}">{{ $item['meter_wip'] }}</td>
                    <td style="width: {{ $columnWidth(15, 1) }}"></td>
                    <td style="width: {{ $columnWidth(16, 1) }}">{{ $item['keterangan'] }}</td>
                </tr>
                @endforeach
                <tr class="total-row">
                    <td class="total-label" colspan="13" style="width: {{ $columnWidth(0, 13) }}">TOTAL</td>
                    <td style="width: {{ $columnWidth(13, 1) }}">{{ $group['total_roll'] }}</td>
                    <td style="width: {{ $columnWidth(14, 1) }}">{{ $group['total_meter'] }}</td>
                    <td style="width: {{ $columnWidth(15, 1) }}"></td>
                    <td style="width: {{ $columnWidth(16, 1) }}"></td>
                </tr>
            </tbody>
        </table>
        <img
            class="signatures"
            src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('assets/sch-join-wip-signatures.png'))) }}"
            alt="PRODUCTION APPROVED, CHECKED; PPIC APPROVED, CHECKED, PREPARED"
            style="margin-left: {{ number_format($layout['signature_left'], 5, '.', '') }}%; width: {{ number_format($layout['signature_width'], 5, '.', '') }}%"
        >
    </section>
    @empty
    <div class="empty-state">Tidak ada data pada filter ini.</div>
    @endforelse
</body>

</html>
