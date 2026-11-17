@extends('pdf.layouts.report')

@section('report-content')
<p><strong>PT INOAC POLYTECHNO INDONESIA / FLAME LAMINATE - KARAWANG PLANT</strong></p>
<h2 class="report-section-title">Daftar Warehouse Finish Good</h2>
<table class="report-table" style="font-size:7pt; table-layout:fixed;">
    <thead><tr>
        <th>FG Code</th><th>Tgl Produksi</th><th>Shift</th><th>Customer</th><th>Fabric</th><th>Color</th><th>FT</th><th>Size Foam</th><th>Lot Fabric</th><th class="number">Qty Awal</th><th class="number">Sisa</th><th>Status</th><th>Kualitas</th><th>Lokasi</th>
    </tr></thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td>{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td><td>{{ $row[3] }}</td><td>{{ $row[4] }}</td><td>{{ $row[5] }}</td><td>{{ $row[6] }}</td><td>{{ $row[7] }}</td><td>{{ $row[8] }}</td>
            <td class="number">{{ number_format((float) $row[9], 2, '.', '') }}</td><td class="number">{{ number_format((float) $row[10], 2, '.', '') }}</td>
            <td>{{ ucfirst($row[11]) }}</td><td>{{ strtoupper($row[12]) }}</td><td>{{ $row[13] }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="14">Tidak ada data pada filter ini.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
