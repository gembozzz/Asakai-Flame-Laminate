@extends('pdf.layouts.report')

@section('report-content')
<table class="report-table">
    <thead>
        <tr>
            <th>Lot Produksi</th>
            <th>Tanggal Temuan</th>
            <th>Karyawan</th>
            <th>Id Barang</th>
            <th>Production Type</th>
            <th>Customer</th>
            <th>Model</th>
            <th>Fabric Code</th>
            <th>Fabric</th>
            <th>Color</th>
            <th>FT</th>
            <th>Foam</th>
            <th>Backing</th>
            <th>WIP Code</th>
            <th>Defect Type</th>
            <th class="number">Defect Qty</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td>{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td><td>{{ $row[3] }}</td>
            <td>{{ $row[4] }}</td><td>{{ $row[5] }}</td><td>{{ $row[6] }}</td><td>{{ $row[7] }}</td>
            <td>{{ $row[8] }}</td><td>{{ $row[9] }}</td><td>{{ $row[10] }}</td><td>{{ $row[11] }}</td>
            <td>{{ $row[12] }}</td><td>{{ $row[13] }}</td><td>{{ $row[14] }}</td>
            <td class="number">{{ number_format((float) $row[15], 2, ',', '.') }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="16">Tidak ada data pada filter ini</td></tr>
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
