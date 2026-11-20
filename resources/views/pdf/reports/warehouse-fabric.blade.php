@extends('pdf.layouts.report')

@section('report-content')
<table class="report-table">
    <thead>
        <tr>
            <th>No.</th><th>Fabric Code</th><th>Fabric</th><th>Color</th><th>Lot Production</th><th>No. Roll</th>
            <th class="number">Qty</th><th class="number">Qty Sisa</th><th>Lokasi</th><th>Status</th><th>Tanggal Masuk</th><th>Aksi</th><th>Sumber</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td class="number">{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td><td>{{ $row[3] }}</td>
            <td>{{ $row[4] }}</td><td>{{ $row[5] }}</td><td class="number">{{ number_format((float) $row[6], 2, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[7], 2, ',', '.') }}</td><td>{{ $row[8] }}</td>
            <td>{{ $row[9] }}</td><td>{{ $row[10] }}</td><td>{{ $row[11] }}</td><td>{{ $row[12] }}</td>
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
        <tr><th>Roll tersedia</th><td class="number">{{ number_format($summary['Roll tersedia'], 0, ',', '.') }}</td></tr>
        <tr><th>Total meter tersedia</th><td class="number">{{ number_format($summary['Total meter tersedia'], 2, ',', '.') }}</td></tr>
    </tbody>
</table>
@endif
@endsection
