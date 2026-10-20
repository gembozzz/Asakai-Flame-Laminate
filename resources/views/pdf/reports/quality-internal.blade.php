@extends('pdf.layouts.report')

@section('report-content')
<table class="report-table">
    <thead>
        <tr>
            <th>Lot Produksi</th>
            <th>Tanggal Temuan</th>
            <th>Karyawan</th>
            <th>Id Barang</th>
            <th>Customer</th>
            <th>Model</th>
            <th>Fabric</th>
            <th>Defect Type</th>
            <th class="number">Defect Qty</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td>{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td><td>{{ $row[3] }}</td>
            <td>{{ $row[4] }}</td><td>{{ $row[5] }}</td><td>{{ $row[6] }}</td><td>{{ $row[7] }}</td>
            <td class="number">{{ number_format((float) $row[8], 2, ',', '.') }}</td>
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
        <tr><th>Total defect qty</th><td class="number">{{ number_format($summary['Total defect qty'], 2, ',', '.') }}</td></tr>
    </tbody>
</table>
@endif
@endsection
