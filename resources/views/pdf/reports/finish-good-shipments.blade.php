@extends('pdf.layouts.report')

@section('report-content')
<p><strong>PT INOAC POLYTECHNO INDONESIA / FLAME LAMINATE - KARAWANG PLANT</strong></p>
<h2 class="report-section-title">Riwayat Pengiriman Finish Good</h2>
<table class="report-table" style="font-size:8pt; table-layout:fixed;">
    <thead><tr><th>Nomor DO</th><th>Customer</th><th>Tanggal</th><th>FG Code</th><th>Fabric</th><th>Color</th><th>Lot Fabric</th><th class="number">Qty Keluar</th></tr></thead>
    <tbody>
        @forelse ($rows as $row)
        <tr><td>{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td><td>{{ $row[3] }}</td><td>{{ $row[4] }}</td><td>{{ $row[5] }}</td><td>{{ $row[6] }}</td><td class="number">{{ number_format((float) $row[7], 2, '.', '') }}</td></tr>
        @empty
        <tr><td class="empty-state" colspan="8">Tidak ada data pengiriman pada filter ini.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
