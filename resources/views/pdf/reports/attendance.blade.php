@extends('pdf.layouts.report')

@section('report-content')
<table class="report-table">
    <thead>
        <tr>
            <th>Nama</th><th>NIK</th><th>Departemen</th><th>Tanggal Absensi</th>
            <th>Status Kehadiran</th><th>Keterangan</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td>{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td>
            <td>{{ $row[3] }}</td><td>{{ $row[4] }}</td><td>{{ $row[5] }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="6">Tidak ada data pada filter ini</td></tr>
        @endforelse
    </tbody>
</table>
@if ($rows)
<table class="report-summary">
    <tbody>
        <tr><th>Jumlah data</th><td class="number">{{ number_format($summary['Jumlah data'], 0, ',', '.') }}</td></tr>
    </tbody>
</table>
@endif
@endsection
