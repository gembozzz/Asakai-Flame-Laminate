@extends('pdf.layouts.report')

@section('report-content')
<table class="report-table">
    <thead>
        <tr>
            <th>No.</th><th>Receiving No</th><th>Tanggal Receiving</th><th>Foam Code</th><th>Lot Looper</th><th>Type Foam</th>
            <th class="number">Roll</th><th class="number">Qty Foam</th><th>Size Foam</th>
            <th>Lot Foaming</th><th>Operator</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td class="number">{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td>
            <td>{{ $row[3] }}</td><td>{{ $row[4] }}</td><td>{{ $row[5] }}</td>
            <td class="number">{{ number_format((float) $row[6], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[7], 2, ',', '.') }}</td>
            <td>{{ $row[8] }}</td><td>{{ $row[9] }}</td><td>{{ $row[10] }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="11">Tidak ada data pada filter ini</td></tr>
        @endforelse
    </tbody>
</table>
@if ($rows)
<table class="report-summary">
    <tbody>
        <tr><th>Jumlah data</th><td class="number">{{ number_format($summary['Jumlah data'], 0, ',', '.') }}</td></tr>
        <tr><th>Total roll</th><td class="number">{{ number_format($summary['Total roll'], 0, ',', '.') }}</td></tr>
        <tr><th>Total qty foam</th><td class="number">{{ number_format($summary['Total qty foam'], 2, ',', '.') }}</td></tr>
    </tbody>
</table>
@endif
@endsection
