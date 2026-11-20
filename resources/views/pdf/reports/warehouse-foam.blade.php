@extends('pdf.layouts.report')

@section('report-content')
<table class="report-table">
    <thead>
        <tr>
            <th>No.</th><th>Foam Code</th><th>Lot Looper</th><th>Type Foam</th>
            <th class="number">Qty Foam</th><th class="number">Qty Sisa</th><th>Size Foam</th><th>Width Foam</th>
            <th>Lot Foaming</th><th>Lokasi</th><th>Status</th><th>Tanggal Masuk</th><th>Sumber</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td class="number">{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td><td>{{ $row[3] }}</td>
            <td class="number">{{ number_format((float) $row[4], 2, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[5], 2, ',', '.') }}</td>
            <td>{{ $row[6] }}</td><td>{{ $row[7] }}</td><td>{{ $row[8] }}</td><td>{{ $row[9] }}</td><td>{{ $row[10] }}</td><td>{{ $row[11] }}</td><td>{{ $row[13] }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="13">Tidak ada data pada filter ini</td></tr>
        @endforelse
    </tbody>
</table>
@if ($rows)
<table class="report-summary">
    <tbody>
        <tr><th>Jumlah roll</th><td class="number">{{ number_format($summary['Jumlah roll'], 0, ',', '.') }}</td></tr>
        <tr><th>Roll in stock</th><td class="number">{{ number_format($summary['Roll in stock'], 0, ',', '.') }}</td></tr>
        <tr><th>Total qty sisa</th><td class="number">{{ number_format($summary['Total qty sisa'], 2, ',', '.') }}</td></tr>
    </tbody>
</table>
@endif
@endsection
