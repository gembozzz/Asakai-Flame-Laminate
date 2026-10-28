@extends('pdf.layouts.report')

@section('report-content')
<p>
    <strong>ID Jadwal:</strong> {{ $header->wip_id }} &nbsp;
    <strong>Revisi:</strong> {{ $header->revisi ?? 0 }} &nbsp;
    <strong>Shift:</strong> {{ $header->shift ?: 'Tanpa shift (jadwal lama)' }} &nbsp;
    <strong>Tanggal:</strong> {{ $header->schedule_date->format('d/m/Y') }}
    <img src="{{ $qrCode }}" alt="QR {{ $header->wip_id }}" style="width: 72px; height: 72px; vertical-align: middle;">
</p>
<table class="report-table">
    <thead>
        <tr>
            <th>No</th><th>Tipe</th><th>WIP Code</th><th>Foam Code</th><th>Foam Alt</th><th>Type Foam</th>
            <th class="number">Qty Foam</th><th class="number">Qty Foam Alt</th><th class="number">Width</th><th class="number">Thickness</th>
            <th>Scrim</th><th class="number">Scrim Width</th><th>Scrim Code</th><th class="number">FT</th><th class="number">Roll</th><th class="number">Roll Alt</th><th class="number">Roll Utama</th>
            <th class="number">Meter</th><th class="number">Aktual (m)</th><th>Keterangan</th><th>Status</th><th>Stok Foam (m)</th>
            <th>Stok Scrim (m)</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($header->items as $item)
        <tr>
            <td class="number">{{ $loop->iteration }}</td><td>{{ $item->wip_type }}</td><td>{{ $item->wip_code }}</td>
            <td>{{ $item->foam_code }}</td><td>{{ $item->foam_alt }}</td><td>{{ $item->type_foam }}</td>
            <td class="number">{{ $item->qty_foam }}</td><td class="number">{{ $item->qty_foam_alt }}</td><td class="number">{{ $item->width }}</td>
            <td class="number">{{ $item->thickness }}</td><td>{{ $item->scrim }}</td>
            <td class="number">{{ $item->scrim_width }}</td><td>{{ $item->scrim_code }}</td><td class="number">{{ $item->wip_ft }}</td>
            <td class="number">{{ $item->roll }}</td><td class="number">{{ $item->roll_alt }}</td>
            <td class="number">{{ max((int) $item->roll - (int) $item->roll_alt, 0) }}</td><td class="number">{{ $item->meter }}</td>
            <td class="number">{{ \App\Support\ScheduleNumberFormatter::format($item->actual_meter ?? 0) }}</td><td>{{ $item->keterangan }}</td><td>{{ $item->status }}</td>
            <td class="number">{{ \App\Support\ScheduleNumberFormatter::format($stockIndicators[$item->id]['balance'] ?? null, true) }}</td>
            <td class="number">{{ \App\Support\ScheduleNumberFormatter::format($stockIndicators[$item->id]['scrim_stock']['balance'] ?? null, true) }}</td>
        </tr>
        @empty
        <tr><td class="empty-state" colspan="23">Tidak ada data pada filter ini</td></tr>
        @endforelse
    </tbody>
</table>
@if ($header->items->isNotEmpty())
<table class="report-summary">
    <tbody>
        <tr><th>Jumlah WIP</th><td class="number">{{ number_format($summary['Jumlah WIP'], 0, ',', '.') }}</td></tr>
        <tr><th>Total roll</th><td class="number">{{ number_format($summary['Total roll'], 2, ',', '.') }}</td></tr>
        <tr><th>Total meter</th><td class="number">{{ number_format($summary['Total meter'], 3, ',', '.') }}</td></tr>
    </tbody>
</table>
@endif
@endsection
