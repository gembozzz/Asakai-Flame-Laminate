@extends('pdf.layouts.report')

@section('report-content')
<table class="report-table">
    <thead>
        <tr>
            <th>No.</th><th>Scrim Code</th><th>Scrim Type</th><th class="number">Scrim Width</th>
            <th>Roll Production</th><th>No. Roll</th><th class="number">Qty</th><th>Tanggal Input</th><th>Operator</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td class="number">{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td>
            <td class="number">{{ number_format((float) $row[3], 2, ',', '.') }}</td><td>{{ $row[4] }}</td>
            <td>{{ $row[5] }}</td><td class="number">{{ number_format((float) $row[6], 2, ',', '.') }}</td>
            <td>{{ $row[7] }}</td><td>{{ $row[8] }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="9">Tidak ada data pada filter ini</td></tr>
        @endforelse
    </tbody>
</table>
@if ($rows)
<table class="report-summary">
    <tbody>
        <tr><th>Jumlah data</th><td class="number">{{ number_format($summary['Jumlah data'], 0, ',', '.') }}</td></tr>
        <tr><th>Total qty</th><td class="number">{{ number_format($summary['Total qty'], 2, ',', '.') }}</td></tr>
    </tbody>
</table>
@endif
@endsection
