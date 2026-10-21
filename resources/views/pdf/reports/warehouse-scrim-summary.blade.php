@extends('pdf.layouts.report')

@section('report-content')
<h2 class="report-section-title">Ringkasan Stok Scrim</h2>
<table class="report-table">
    <thead>
        <tr>
            <th>No.</th><th>Scrim Code</th><th>Scrim Type</th><th class="number">Scrim Width</th>
            <th class="number">Jumlah Roll</th><th class="number">Roll Tersedia</th><th class="number">Total Meter Tersedia</th>
            <th class="number">Roll Habis</th><th>Masuk Terlama</th><th>Masuk Terbaru</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td class="number">{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td>
            <td class="number">{{ number_format((float) $row[3], 2, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[4], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[5], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[6], 2, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[7], 0, ',', '.') }}</td>
            <td>{{ $row[8] }}</td><td>{{ $row[9] }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="10">Tidak ada data pada filter ini</td></tr>
        @endforelse
    </tbody>
</table>
@if ($rows)
<table class="report-summary">
    <tbody>
        <tr><th>Jenis scrim</th><td class="number">{{ number_format($summary['Jenis scrim'], 0, ',', '.') }}</td></tr>
        <tr><th>Roll tersedia</th><td class="number">{{ number_format($summary['Roll tersedia'], 0, ',', '.') }}</td></tr>
        <tr><th>Total meter tersedia</th><td class="number">{{ number_format($summary['Total meter tersedia'], 2, ',', '.') }}</td></tr>
        <tr><th>Roll habis</th><td class="number">{{ number_format($summary['Roll habis'], 0, ',', '.') }}</td></tr>
    </tbody>
</table>
@endif

<h2 class="report-section-title">Rincian per Roll Scrim</h2>
<table class="report-table">
    <thead>
        <tr>
            <th>Scrim Code</th><th>Scrim Type</th><th class="number">Scrim Width</th><th>Roll Production</th><th>No. Roll</th>
            <th class="number">Jumlah Roll</th><th class="number">Roll Tersedia</th><th class="number">Roll Habis</th>
            <th class="number">Total Meter Tersedia</th><th>Tanggal Masuk</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rollRows as $row)
        <tr>
            <td>{{ $row[0] }}</td><td>{{ $row[1] }}</td>
            <td class="number">{{ number_format((float) $row[2], 2, ',', '.') }}</td><td>{{ $row[3] }}</td><td>{{ $row[4] }}</td>
            <td class="number">{{ number_format((float) $row[5], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[6], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[7], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[8], 2, ',', '.') }}</td>
            <td>{{ $row[9] }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="10">Tidak ada rincian roll pada filter ini</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
