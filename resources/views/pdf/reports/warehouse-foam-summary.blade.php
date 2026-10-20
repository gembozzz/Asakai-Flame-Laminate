@extends('pdf.layouts.report')

@section('report-content')
<h2 class="report-section-title">Ringkasan Stok Foam</h2>
<table class="report-table">
    <thead>
        <tr>
            <th>No.</th><th>Foam Code</th><th>Type Foam</th><th>Size Foam</th><th class="number">Jumlah Lot</th>
            <th class="number">Roll In Stock</th><th class="number">Roll Sisa</th><th class="number">Qty In Stock</th>
            <th class="number">Roll Issued</th><th>Masuk Terlama</th><th>Masuk Terbaru</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td class="number">{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td><td>{{ $row[3] }}</td>
            <td class="number">{{ number_format((float) $row[4], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[5], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[6], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[7], 2, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[8], 0, ',', '.') }}</td>
            <td>{{ $row[9] }}</td><td>{{ $row[10] }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="11">Tidak ada data pada filter ini</td></tr>
        @endforelse
    </tbody>
</table>
@if ($rows)
<table class="report-summary">
    <tbody>
        <tr><th>Jenis foam</th><td class="number">{{ number_format($summary['Jenis foam'], 0, ',', '.') }}</td></tr>
        <tr><th>Total roll in stock</th><td class="number">{{ number_format($summary['Total roll in stock'], 0, ',', '.') }}</td></tr>
        <tr><th>Total roll sisa</th><td class="number">{{ number_format($summary['Total roll sisa'], 0, ',', '.') }}</td></tr>
        <tr><th>Total qty in stock</th><td class="number">{{ number_format($summary['Total qty in stock'], 2, ',', '.') }}</td></tr>
    </tbody>
</table>
@endif

<h2 class="report-section-title">Rincian per Lot Foam</h2>
<table class="report-table">
    <thead>
        <tr>
            <th>Foam Code</th><th>Type Foam</th><th>Size Foam</th><th>Lot Foaming</th>
            <th class="number">Roll In Stock</th><th class="number">Roll Sisa</th><th class="number">Qty In Stock</th>
            <th class="number">Roll Issued</th><th>Masuk Terlama</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($lotRows as $row)
        <tr>
            <td>{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td><td>{{ $row[3] }}</td>
            <td class="number">{{ number_format((float) $row[4], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[5], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[6], 2, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[7], 0, ',', '.') }}</td><td>{{ $row[8] }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="9">Tidak ada rincian lot pada filter ini</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
