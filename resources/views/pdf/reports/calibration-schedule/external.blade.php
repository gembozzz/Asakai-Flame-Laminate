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
        .report th { border: 0.5px solid #000; background: #EBF1DE; font: bold 6.5pt Arial, sans-serif; text-align: center; vertical-align: middle; padding: 2px 1px; }
        .report th.current { background: #FABF8F; }
        .report th.next, .report th.certificate { background: #FFFF00; }
        .report td { border: 0.5px solid #000; font: 6.5pt "Times New Roman", serif; text-align: center; vertical-align: middle; padding: 1px; overflow-wrap: anywhere; }
        .report .name-cell, .report .plant-cell { text-align: center; }
        .report .remark-cell { text-align: left; }
        .report .plan, .report .actual { font: 13pt "DejaVu Sans", sans-serif; }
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
                <th rowspan="3">{{ $report['columns'][6]['label'] }}</th>
                <th rowspan="3">{{ $report['columns'][7]['label'] }}</th>
                <th rowspan="2">{{ $report['header']['previous_year'] }}</th>
                <th colspan="24" class="current">{{ $report['year'] }}</th>
                <th rowspan="2" class="next">{{ $report['header']['next_year'] }}</th>
                <th rowspan="3">{{ $report['columns'][34]['label'] }}</th>
            </tr>
            <tr>
                <th colspan="2" class="current">Jan</th><th colspan="2" class="current">Feb</th>
                <th colspan="2" class="current">Mar</th><th colspan="2" class="current">Apr</th>
                <th colspan="2" class="current">May</th><th colspan="2" class="current">Jun</th>
                <th colspan="2" class="current">Jul</th><th colspan="2" class="current">Aug</th>
                <th colspan="2" class="current">Sep</th><th colspan="2" class="current">Oct</th>
                <th colspan="2" class="current">Nov</th><th colspan="2" class="current">Dec</th>
            </tr>
            <tr>
                <th>Act</th>
                <th class="current">Plan</th><th class="current">Act</th><th class="current">Plan</th><th class="current">Act</th>
                <th class="current">Plan</th><th class="current">Act</th><th class="current">Plan</th><th class="current">Act</th>
                <th class="current">Plan</th><th class="current">Act</th><th class="current">Plan</th><th class="current">Act</th>
                <th class="current">Plan</th><th class="current">Act</th><th class="current">Plan</th><th class="current">Act</th>
                <th class="current">Plan</th><th class="current">Act</th><th class="current">Plan</th><th class="current">Act</th>
                <th class="current">Plan</th><th class="current">Act</th><th class="current">Plan</th><th class="current">Act</th>
                <th class="next">Plan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['rows'] as $row)
                <tr>
                    @foreach ($row['cells'] as $cell)
                        @php
                            $cellStyle = '';
                            if (in_array($cell['type'], ['plan', 'future_plan'], true)) {
                                $cellStyle = 'background:#D9D9D9;color:'.($cell['late'] ? '#FF0000' : '#000000').';';
                            } elseif ($cell['type'] === 'department') {
                                $key = mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) $cell['value'])));
                                $cellStyle = 'background:'.($report['settings']['department_colors'][$key] ?? $report['settings']['department_colors']['default'] ?? '#00B0F0').';';
                            } elseif ($cell['type'] === 'plant') {
                                $key = mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) $cell['value'])));
                                $cellStyle = 'background:'.($report['settings']['plant_colors'][$key] ?? '#FFFFFF').';';
                            } elseif ($cell['type'] === 'last_date' && $cell['late']) {
                                $cellStyle = 'background:#FFC000;';
                            } elseif ($cell['type'] === 'remark' && mb_strtolower(trim((string) $cell['value'])) === 'rusak') {
                                $cellStyle = 'color:#FF0000;';
                            }
                        @endphp
                        <td @class(['name-cell' => $cell['type'] === 'name', 'plant-cell' => $cell['type'] === 'plant', 'remark-cell' => $cell['type'] === 'remark', 'plan' => in_array($cell['type'], ['plan', 'future_plan'], true), 'actual' => in_array($cell['type'], ['actual', 'last_date'], true)]) style="{{ $cellStyle }}">{{ $cell['value'] }}</td>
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
