@extends('pdf.layouts.report')

@section('report-content')
<table class="report-table">
    <thead>
        <tr>
            <th>Report No</th><th>Tanggal</th><th>Machine</th><th>Faktor 4M1E</th><th>Problem</th>
            <th>Jam Mulai</th><th>Jam Selesai</th><th class="number">Durasi (menit)</th>
            <th class="number">Loss (m)</th><th>Status</th><th>Reporter</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td>{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td><td>{{ $row[3] }}</td>
            <td>{{ $row[4] }}</td><td>{{ $row[5] }}</td><td>{{ $row[6] }}</td>
            <td class="number">{{ number_format((float) $row[7], 0, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[8], 2, ',', '.') }}</td>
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
        <tr><th>Jumlah data</th><td class="number">{{ number_format($summary['Jumlah data'], 0, ',', '.') }}</td></tr>
        <tr><th>Total durasi (menit)</th><td class="number">{{ number_format($summary['Total durasi (menit)'], 0, ',', '.') }}</td></tr>
        <tr><th>Total loss (m)</th><td class="number">{{ number_format($summary['Total loss (m)'], 2, ',', '.') }}</td></tr>
    </tbody>
</table>
@endif
@endsection
