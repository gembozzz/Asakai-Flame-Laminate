@extends('pdf.layouts.report')

@section('report-content')
<table class="report-table">
    <thead>
        <tr>
            <th>No.</th><th>WIP Code</th><th>Roll</th><th class="number">Qty (m)</th>
            <th class="number">Qty Sisa (m)</th><th>Lot Production</th><th>Jadwal</th>
            <th>Lokasi</th><th>Status</th><th>Tanggal Produksi</th><th>Sumber</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td class="number">{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td>
            <td class="number">{{ number_format((float) $row[3], 2, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[4], 2, ',', '.') }}</td>
            <td>{{ $row[5] }}</td><td>{{ $row[6] }}</td><td>{{ $row[7] }}</td>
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
        <tr><th>Roll tersedia</th><td class="number">{{ number_format($summary['Roll tersedia'], 0, ',', '.') }}</td></tr>
        <tr><th>Meter tersedia</th><td class="number">{{ number_format($summary['Meter tersedia'], 2, ',', '.') }}</td></tr>
    </tbody>
</table>
@endif
@endsection
