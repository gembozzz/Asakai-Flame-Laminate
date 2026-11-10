@extends('pdf.layouts.report')

@section('report-content')
<p><strong>Schedule:</strong> {{ $schedule['wip_id'] }} · {{ $schedule['schedule_title'] }} · {{ $schedule['shift'] }}</p>
<table class="report-table">
    <thead>
        <tr>
            <th>No.</th>
            <th>Tipe</th>
            <th>WIP Code</th>
            <th>Foam Code</th>
            <th>Foam Alt</th>
            <th>Type Foam</th>
            <th>Qty Foam</th>
            <th>Qty Foam Alt</th>
            <th>Width</th>
            <th>Thickness</th>
            <th>Scrim</th>
            <th>Scrim Width</th>
            <th>FT</th>
            <th>Roll (Aktual / Target)</th>
            <th>Roll Alt (Aktual / Target)</th>
            <th>Meter (Aktual / Target)</th>
            <th>Status / Aktual</th>
            <th>Roll WIP Terbentuk</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>
            <td>{{ $row[0] }}</td>
            <td>{{ $row[1] }}</td>
            <td>{{ $row[2] }}</td>
            <td>{{ $row[3] }}</td>
            <td>{{ $row[4] }}</td>
            <td>{{ $row[5] }}</td>
            <td>{{ $row[6] }}</td>
            <td>{{ $row[7] }}</td>
            <td>{{ $row[8] }}</td>
            <td>{{ $row[9] }}</td>
            <td>{{ $row[10] }}</td>
            <td>{{ $row[11] }}</td>
            <td>{{ $row[12] }}</td>
            <td>{{ $row[13] }}</td>
            <td>{{ $row[14] }}</td>
            <td>{{ $row[15] }}</td>
            <td>{{ $row[16] }}</td>
            <td>{{ $row[17] }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="18">Tidak ada baris pada schedule ini</td></tr>
        @endforelse
    </tbody>
</table>
<table class="report-summary">
    <tbody>
        @foreach ($summary as $label => $value)
        <tr><th>{{ $label }}</th><td>{{ $value }}</td></tr>
        @endforeach
    </tbody>
</table>
@endsection
