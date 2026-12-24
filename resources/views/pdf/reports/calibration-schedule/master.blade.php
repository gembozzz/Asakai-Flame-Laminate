<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { size: A3 landscape; margin: 0.3in 0.2in 0.2in; }
        * { box-sizing: border-box; }
        body { font-family: "Times New Roman", serif; color: #000; margin: 0; }
        .report-frame { width: 100%; border: 0.75px solid #000; padding: 2px; }
        .cover { width: 100%; border-collapse: collapse; margin-bottom: 7px; }
        .cover > tbody > tr > td { border: 0.5px solid #000; padding: 2px 4px; text-align: center; vertical-align: top; }
        .cover-left { width: 72%; padding: 0 !important; vertical-align: middle !important; }
        .cover-signatures { width: 28%; padding: 0 !important; }
        .heading { width: 100%; border-collapse: collapse; }
        .heading td { border: 0.5px solid #000; padding: 2px 4px; text-align: center; }
        .company { font-size: 20pt; font-weight: bold; }
        .lab { font-size: 20pt; font-weight: bold; }
        .title { font-size: 20pt; font-weight: bold; font-style: italic; }
        .doc { width: 8%; font-size: 9pt; font-weight: bold; text-align: left; }
        .subtitle { font-size: 16pt; }
        .signatures { width: 100%; border-collapse: collapse; }
        .signatures th, .signatures td { border: 0.5px solid #000; text-align: center; }
        .signatures th { font: 16pt "Times New Roman", serif; }
        .signatures th.date { font: bold 14pt "Times New Roman", serif; padding: 3px 4px; }
        .signatures .space { height: 60px; }
        .signatures .name { font: italic 10pt "Times New Roman", serif; }
        table.report { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .report thead { display: table-header-group; }
        .report .column-widths { height: 0; }
        .report .column-widths th { height: 0; padding: 0; border: 0; font-size: 0; line-height: 0; }
        .report tr { page-break-inside: avoid; }
        .report th { border: 0.5px solid #000; background: #EBF1DE; font: bold 5.2pt Arial, sans-serif; text-align: center; vertical-align: middle; padding: 2px 1px; }
        .report th.period { background: #FCD5B6; }
        .report th.certificate { background: #FFFF00; }
        .report th.master-year { color: #FF0000; font-size: 8pt; }
        .report td { border: 0.5px solid #000; font: 5.2pt "Times New Roman", serif; text-align: center; vertical-align: middle; padding: 2px 1px; overflow-wrap: anywhere; }
        .report .name-cell { text-align: center; }
        .report .plan, .report .actual { font: 11pt "DejaVu Sans", sans-serif; }
        .report .empty { text-align: center; font-style: italic; padding: 10px; }
        .footer { width: 100%; display: table; border-collapse: collapse; margin-top: 8px; page-break-inside: avoid; }
        .footer > div { display: table-cell; border: 0.5px solid #000; vertical-align: top; height: 75px; padding: 4px; }
        .footer .note { width: 40%; font-weight: bold; font-style: italic; }
        .footer .controlled { width: 20%; text-align: center; }
        .footer .sign { width: 20%; text-align: center; }
        .note-lines { margin-top: 8px; line-height: 15px; }
    </style>
</head>
<body>
    @php
        $blocks = $report['header']['year_blocks'];
        $labels = [1 => 'JAN', 2 => 'FEB', 3 => 'MARET', 4 => 'APR', 5 => 'MAY', 6 => 'JUN', 7 => 'JUL', 8 => 'AGU', 9 => 'SEP', 10 => 'OKT', 11 => 'NOV', 12 => 'DES'];
    @endphp
    <div class="report-frame">
    <table class="cover">
        <tr>
            <td class="cover-left">
                <table class="heading">
                    <colgroup><col style="width: 8%"><col style="width: 67%"><col style="width: 25%"></colgroup>
                    <tr><td colspan="3" class="company">PT INOAC POLYTECHNO INDONESIA</td></tr>
                    <tr><td colspan="3" class="lab">{{ $report['settings']['lab_title'] }}</td></tr>
                    <tr><td class="doc">{{ $report['settings']['doc_no'] }}</td><td colspan="2" class="title">{{ $report['title'] }}</td></tr>
                    <tr><td colspan="3" class="subtitle">{{ $report['subtitle'] }}</td></tr>
                </table>
            </td>
            <td class="cover-signatures">
                <table class="signatures">
                    <thead>
                        <tr><th colspan="3" class="date">Date : {{ $report['printed_at'] }}</th></tr>
                        <tr><th>Approved</th><th>Checked</th><th>Prepared</th></tr>
                    </thead>
                    <tbody>
                        <tr><td class="space"></td><td class="space"></td><td class="space"></td></tr>
                        <tr>
                            <td class="name">{{ $report['settings']['approved_by'] }}</td>
                            <td class="name">{{ $report['settings']['checked_by'] }}</td>
                            <td class="name">{{ $report['settings']['prepared_by'] }}</td>
                        </tr>
                    </tbody>
                </table>
            </td>
        </tr>
    </table>
    <table class="report">
        <thead>
            {!! $columnWidthRow !!}
            <tr>
                <th rowspan="3">{{ $report['columns'][0]['label'] }}</th>
                <th rowspan="3">{{ $report['columns'][1]['label'] }}</th>
                <th rowspan="3">{{ $report['columns'][2]['label'] }}</th>
                <th rowspan="3">{{ $report['columns'][3]['label'] }}</th>
                <th rowspan="3">{{ $report['columns'][4]['label'] }}</th>
                <th rowspan="3">{{ $report['columns'][5]['label'] }}</th>
                <th colspan="{{ count($blocks[0]['months']) * 2 }}" class="master-year">{{ $blocks[0]['year'] }}</th>
                <th colspan="{{ count($blocks[1]['months']) * 2 }}" class="master-year">{{ $blocks[1]['year'] }}</th>
                <th colspan="{{ count($blocks[2]['months']) * 2 }}" class="master-year">{{ $blocks[2]['year'] }}</th>
                <th colspan="{{ count($blocks[3]['months']) * 2 }}" class="master-year">{{ $blocks[3]['year'] }}</th>
                <th colspan="{{ count($blocks[4]['months']) * 2 }}" class="master-year">{{ $blocks[4]['year'] }}</th>
                <th colspan="{{ count($blocks[5]['months']) * 2 }}" class="master-year">{{ $blocks[5]['year'] }}</th>
                <th rowspan="3" class="certificate">{{ $report['columns'][count($report['columns']) - 2]['label'] }}</th>
                <th rowspan="3" class="certificate">{{ $report['columns'][count($report['columns']) - 1]['label'] }}</th>
            </tr>
            <tr>
                @if (isset($blocks[0]['months'][0]))<th colspan="2" class="period">{{ $labels[$blocks[0]['months'][0]] }}</th>@endif
                @if (isset($blocks[0]['months'][1]))<th colspan="2" class="period">{{ $labels[$blocks[0]['months'][1]] }}</th>@endif
                @if (isset($blocks[0]['months'][2]))<th colspan="2" class="period">{{ $labels[$blocks[0]['months'][2]] }}</th>@endif
                @if (isset($blocks[0]['months'][3]))<th colspan="2" class="period">{{ $labels[$blocks[0]['months'][3]] }}</th>@endif
                @if (isset($blocks[1]['months'][0]))<th colspan="2" class="period">{{ $labels[$blocks[1]['months'][0]] }}</th>@endif
                @if (isset($blocks[1]['months'][1]))<th colspan="2" class="period">{{ $labels[$blocks[1]['months'][1]] }}</th>@endif
                @if (isset($blocks[1]['months'][2]))<th colspan="2" class="period">{{ $labels[$blocks[1]['months'][2]] }}</th>@endif
                @if (isset($blocks[1]['months'][3]))<th colspan="2" class="period">{{ $labels[$blocks[1]['months'][3]] }}</th>@endif
                @if (isset($blocks[2]['months'][0]))<th colspan="2" class="period">{{ $labels[$blocks[2]['months'][0]] }}</th>@endif
                @if (isset($blocks[2]['months'][1]))<th colspan="2" class="period">{{ $labels[$blocks[2]['months'][1]] }}</th>@endif
                @if (isset($blocks[2]['months'][2]))<th colspan="2" class="period">{{ $labels[$blocks[2]['months'][2]] }}</th>@endif
                @if (isset($blocks[2]['months'][3]))<th colspan="2" class="period">{{ $labels[$blocks[2]['months'][3]] }}</th>@endif
                @if (isset($blocks[3]['months'][0]))<th colspan="2" class="period">{{ $labels[$blocks[3]['months'][0]] }}</th>@endif
                @if (isset($blocks[3]['months'][1]))<th colspan="2" class="period">{{ $labels[$blocks[3]['months'][1]] }}</th>@endif
                @if (isset($blocks[3]['months'][2]))<th colspan="2" class="period">{{ $labels[$blocks[3]['months'][2]] }}</th>@endif
                @if (isset($blocks[3]['months'][3]))<th colspan="2" class="period">{{ $labels[$blocks[3]['months'][3]] }}</th>@endif
                @if (isset($blocks[4]['months'][0]))<th colspan="2" class="period">{{ $labels[$blocks[4]['months'][0]] }}</th>@endif
                @if (isset($blocks[4]['months'][1]))<th colspan="2" class="period">{{ $labels[$blocks[4]['months'][1]] }}</th>@endif
                @if (isset($blocks[4]['months'][2]))<th colspan="2" class="period">{{ $labels[$blocks[4]['months'][2]] }}</th>@endif
                @if (isset($blocks[4]['months'][3]))<th colspan="2" class="period">{{ $labels[$blocks[4]['months'][3]] }}</th>@endif
                @if (isset($blocks[5]['months'][0]))<th colspan="2" class="period">{{ $labels[$blocks[5]['months'][0]] }}</th>@endif
                @if (isset($blocks[5]['months'][1]))<th colspan="2" class="period">{{ $labels[$blocks[5]['months'][1]] }}</th>@endif
                @if (isset($blocks[5]['months'][2]))<th colspan="2" class="period">{{ $labels[$blocks[5]['months'][2]] }}</th>@endif
                @if (isset($blocks[5]['months'][3]))<th colspan="2" class="period">{{ $labels[$blocks[5]['months'][3]] }}</th>@endif
            </tr>
            <tr>
                @if (isset($blocks[0]['months'][0]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[0]['months'][1]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[0]['months'][2]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[0]['months'][3]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[1]['months'][0]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[1]['months'][1]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[1]['months'][2]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[1]['months'][3]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[2]['months'][0]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[2]['months'][1]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[2]['months'][2]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[2]['months'][3]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[3]['months'][0]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[3]['months'][1]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[3]['months'][2]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[3]['months'][3]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[4]['months'][0]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[4]['months'][1]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[4]['months'][2]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[4]['months'][3]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[5]['months'][0]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[5]['months'][1]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[5]['months'][2]))<th class="period">Plan</th><th class="period">Act</th>@endif
                @if (isset($blocks[5]['months'][3]))<th class="period">Plan</th><th class="period">Act</th>@endif
            </tr>
        </thead>
        <tbody>
            @forelse ($report['rows'] as $row)
                <tr>
                    @foreach ($row['cells'] as $cell)
                        @php
                            $cellStyle = '';
                            if ($cell['type'] === 'plan') {
                                $cellStyle = 'background:#D9D9D9;color:'.($cell['late'] ? '#FF0000' : '#000000').';';
                            } elseif ($cell['type'] === 'certificate_no') {
                                $cellStyle = 'background:#F2DBDB;';
                            }
                        @endphp
                        <td @class(['name-cell' => $cell['type'] === 'name', 'plan' => $cell['type'] === 'plan', 'actual' => $cell['type'] === 'actual']) style="{{ $cellStyle }}">{{ $cell['value'] }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td class="empty" colspan="{{ count($report['columns']) }}">Tidak ada data</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="footer">
        <div class="note">{{ $report['footer']['note'] }}<div class="note-lines">____________________<br>____________________<br>____________________<br>____________________</div></div>
        <div class="controlled">{{ $report['footer']['controlled'] }}</div>
        <div class="sign">{{ $report['footer']['monitoring'] }}</div>
        <div class="sign">{{ $report['footer']['quality'] }}</div>
    </div>
    </div>
</body>
</html>
