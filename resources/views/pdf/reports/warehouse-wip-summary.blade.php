@extends('pdf.layouts.report')

@section('report-content')
<h2 class="report-section-title">Ringkasan Warehouse WIP</h2>
<table class="report-table">
    <thead>
        <tr>
            <th>No.</th><th>WIP Code</th><th class="number">Jumlah Lot</th>
            <th class="number">Roll Tersedia</th><th class="number">Meter Tersedia</th>
            <th class="number">Roll Habis</th><th>Masuk Terlama</th><th>Masuk Terbaru</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td class="number">{{ $row[0] }}</td><td>{{ $row[1] }}</td>
            <td class="number">{{ number_format((float) $row[2], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[3], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[4], 2, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[5], 0, ',', '.') }}</td>
            <td>{{ $row[6] }}</td><td>{{ $row[7] }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="8">Tidak ada data pada filter ini</td></tr>
        @endforelse
    </tbody>
</table>
@if ($rows)
<table class="report-summary">
    <tbody>
        <tr><th>WIP Code</th><td class="number">{{ number_format($summary['WIP Code'], 0, ',', '.') }}</td></tr>
        <tr><th>Roll tersedia</th><td class="number">{{ number_format($summary['Roll tersedia'], 0, ',', '.') }}</td></tr>
        <tr><th>Meter tersedia</th><td class="number">{{ number_format($summary['Meter tersedia'], 2, ',', '.') }}</td></tr>
        <tr><th>Roll habis</th><td class="number">{{ number_format($summary['Roll habis'], 0, ',', '.') }}</td></tr>
    </tbody>
</table>
@endif

<h2 class="report-section-title">Detail per Lot Production</h2>
<table class="report-table">
    <thead>
        <tr>
            <th>WIP Code</th><th>Lot Production</th><th class="number">Jumlah Roll</th>
            <th class="number">Roll Tersedia</th><th class="number">Meter Tersedia</th>
            <th class="number">Roll Habis</th><th>Masuk Terlama</th><th>Masuk Terbaru</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($lotRows as $row)
        <tr>
            <td>{{ $row[0] }}</td><td>{{ $row[1] }}</td>
            <td class="number">{{ number_format((float) $row[2], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[3], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[4], 2, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[5], 0, ',', '.') }}</td>
            <td>{{ $row[6] }}</td><td>{{ $row[7] }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="8">Tidak ada rincian lot pada filter ini</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
