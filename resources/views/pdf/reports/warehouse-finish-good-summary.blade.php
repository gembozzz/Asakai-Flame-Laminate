@extends('pdf.layouts.report')

@section('report-content')
<p><strong>PT INOAC POLYTECHNO INDONESIA / FLAME LAMINATE - KARAWANG PLANT</strong></p>
<h2 class="report-section-title">Summary Warehouse Finish Good</h2>
<table class="report-summary">
    <tbody>
        <tr><th>Stok tersedia · kualitas OK</th><td class="number">{{ $cards['available_rolls'] }} roll / {{ number_format((float) $cards['available_qty'], 2, '.', '') }} m</td></tr>
        <tr><th>Hold / Repair / NG</th><td class="number">{{ $cards['problem_rolls'] }} roll / {{ number_format((float) $cards['problem_qty'], 2, '.', '') }} m</td></tr>
        <tr><th>Masuk periode</th><td class="number">{{ $cards['incoming_rolls'] }} roll / {{ number_format((float) $cards['incoming_qty'], 2, '.', '') }} m</td></tr>
        <tr><th>Keluar periode</th><td class="number">{{ $cards['outgoing_rolls'] }} roll / {{ number_format((float) $cards['outgoing_qty'], 2, '.', '') }} m</td></tr>
        <tr><th>Masuk hari ini</th><td class="number">{{ $cards['today_incoming_rolls'] }} roll / {{ number_format((float) $cards['today_incoming_qty'], 2, '.', '') }} m</td></tr>
        <tr><th>Keluar hari ini</th><td class="number">{{ $cards['today_outgoing_rolls'] }} roll / {{ number_format((float) $cards['today_outgoing_qty'], 2, '.', '') }} m</td></tr>
    </tbody>
</table>

<h3 class="report-section-title">Per Customer</h3>
<table class="report-table"><thead><tr><th>Customer</th><th class="number">Roll</th><th class="number">Meter</th></tr></thead><tbody>
    @forelse ($per_customer as $row)<tr><td>{{ $row['customer'] }}</td><td class="number">{{ $row['rolls'] }}</td><td class="number">{{ number_format((float) $row['qty'], 2, '.', '') }}</td></tr>@empty<tr><td class="empty-state" colspan="3">Tidak ada data.</td></tr>@endforelse
</tbody></table>

<h3 class="report-section-title">Per Fabric + Color</h3>
<table class="report-table"><thead><tr><th>Fabric</th><th>Color</th><th class="number">Roll</th><th class="number">Meter</th></tr></thead><tbody>
    @forelse ($per_fabric_color as $row)<tr><td>{{ $row['fabric'] }}</td><td>{{ $row['color'] }}</td><td class="number">{{ $row['rolls'] }}</td><td class="number">{{ number_format((float) $row['qty'], 2, '.', '') }}</td></tr>@empty<tr><td class="empty-state" colspan="4">Tidak ada data.</td></tr>@endforelse
</tbody></table>

<h3 class="report-section-title">Per Umur Stok</h3>
<table class="report-table"><thead><tr><th>Umur</th><th class="number">Roll</th><th class="number">Meter</th></tr></thead><tbody>
    @forelse ($per_age as $row)<tr><td>{{ $row['age'] }}</td><td class="number">{{ $row['rolls'] }}</td><td class="number">{{ number_format((float) $row['qty'], 2, '.', '') }}</td></tr>@empty<tr><td class="empty-state" colspan="3">Tidak ada data.</td></tr>@endforelse
</tbody></table>

<h3 class="report-section-title">Per Kualitas</h3>
<table class="report-table"><thead><tr><th>Kualitas</th><th class="number">Roll</th><th class="number">Meter</th></tr></thead><tbody>
    @forelse ($per_quality as $row)<tr><td>{{ strtoupper($row['quality_status']) }}</td><td class="number">{{ $row['rolls'] }}</td><td class="number">{{ number_format((float) $row['qty'], 2, '.', '') }}</td></tr>@empty<tr><td class="empty-state" colspan="3">Tidak ada data.</td></tr>@endforelse
</tbody></table>
@endsection
