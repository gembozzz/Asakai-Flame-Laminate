@extends('pdf.layouts.report')

@section('report-content')
<table class="report-table">
    <thead>
        <tr>
            <th>No.</th><th>Scrim Code</th><th>Scrim Type</th><th class="number">Scrim Width</th>
            <th>Lot Production</th><th class="number">Qty</th><th class="number">Qty Sisa</th>
            <th>Lokasi</th><th>Status</th><th>Tanggal Masuk</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td class="number">{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td>
            <td class="number">{{ number_format((float) $row[3], 2, ',', '.') }}</td><td>{{ $row[4] }}</td>
            <td class="number">{{ number_format((float) $row[5], 2, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[6], 2, ',', '.') }}</td>
            <td>{{ $row[7] }}</td><td>{{ $row[8] }}</td><td>{{ $row[9] }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="10">Tidak ada data pada filter ini</td></tr>
        @endforelse
    </tbody>
</table>
@if ($rows)
<table class="report-summary">
    <tbody>
        <tr><th>Jumlah data</th><td class="number">{{ number_format($summary['Jumlah data'], 0, ',', '.') }}</td></tr>
        <tr><th>Data tersedia</th><td class="number">{{ number_format($summary['Data tersedia'], 0, ',', '.') }}</td></tr>
        <tr><th>Total qty sisa</th><td class="number">{{ number_format($summary['Total qty sisa'], 2, ',', '.') }}</td></tr>
    </tbody>
</table>
@endif
@endsection
