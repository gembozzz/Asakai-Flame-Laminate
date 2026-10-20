@extends('pdf.layouts.report')

@section('report-content')
<table class="report-table">
    <thead>
        <tr>
            <th>Tanggal Produksi</th>
            <th class="number">Schedule</th>
            <th class="number">Aktual</th>
            <th class="number">Balance</th>
            <th class="number">Pencapaian %</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td>{{ $row[0] }}</td>
            <td class="number">{{ number_format((float) $row[1], 2, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[2], 2, ',', '.') }}</td>
            <td class="number">{{ number_format((float) $row[3], 2, ',', '.') }}</td>
            <td class="number">{{ is_numeric($row[4]) ? number_format((float) $row[4] * 100, 1, ',', '.').'%' : $row[4] }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="5">Tidak ada data pada filter ini</td></tr>
        @endforelse
    </tbody>
</table>
@if ($rows)
<table class="report-summary">
    <tbody>
        <tr><th>Total schedule</th><td class="number">{{ number_format($summary['Total schedule'], 2, ',', '.') }}</td></tr>
        <tr><th>Total aktual</th><td class="number">{{ number_format($summary['Total aktual'], 2, ',', '.') }}</td></tr>
        <tr><th>Total balance</th><td class="number">{{ number_format($summary['Total balance'], 2, ',', '.') }}</td></tr>
        <tr><th>Pencapaian</th><td class="number">{{ $summary['Pencapaian'] }}</td></tr>
    </tbody>
</table>
@endif
@endsection
