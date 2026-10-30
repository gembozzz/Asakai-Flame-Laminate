@extends('pdf.layouts.report')

@php
$singleHeader = $headers->count() === 1 ? $headers->first() : null;
@endphp

@section('report-header-aside')
@if ($singleHeader)
<strong>Shift {{ $singleHeader->shift }} · Revisi {{ $singleHeader->revisi }}</strong>
<br>
<img class="report-header-qr" src="{{ $qrCodes[$singleHeader->prod_id] }}" alt="QR {{ $singleHeader->prod_id }}">
@endif
@endsection

@section('report-content')
<table class="report-table">
    <thead>
        <tr>
            <th>No.</th>
            <th>Start</th>
            <th>Finish</th>
            <th>NO. ID</th>
            <th>No. Setting</th>
            <th>Customer</th>
            <th>Fabric Code</th>
            <th>Fabric</th>
            <th>Color</th>
            <th>FT</th>
            <th>Foam</th>
            <th>WIP Code</th>
            <th class="number">Stok WIP (m)</th>
            <th>Size Foam</th>
            <th>Tricot</th>
            <th>Meter</th>
            <th>Roll</th>
            <th>Act Mtr</th>
            <th>Act R</th>
            <th>Remark</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($headers as $header)
        @if (! $singleHeader) · {{ $header->shift }} · Revisi
        {{ $header->revisi }}@endif
        @unless ($singleHeader)
        <img src="{{ $qrCodes[$header->prod_id] }}" alt="QR {{ $header->prod_id }}"
            style="width: 45px; height: 45px; vertical-align: middle;">
        @endunless
        @foreach ($header->displayRows as $item)
        @php($isBreak = $item->row_type === 'break')
        <tr>
            <td>{{ $item->getAttribute('display_no_urut') ?? $item->no_urut }}</td>
            <td>{{ substr((string) $item->start_time, 0, 5) }}</td>
            <td>{{ $isBreak ? substr((string) $item->finish_time, 0, 5) : ($item->time_status === 'needs_reschedule' ? 'Perlu penjadwalan ulang' : substr((string) $item->finish_time, 0, 5)) }}</td>
            <td>{{ $isBreak ? '' : $item->id_barang.($item->is_urgent ? ' [URGENT]' : '') }}</td>
            <td>{{ $isBreak ? '' : $item->no_setting }}</td>
            <td>{{ $isBreak ? '' : $item->customer }}</td>
            <td>{{ $isBreak ? '' : $item->fabric_code }}</td>
            <td>{{ $isBreak ? '' : $item->fabric }}</td>
            <td>{{ $isBreak ? '' : $item->color }}</td>
            <td>{{ $isBreak ? '' : $item->ft }}</td>
            <td>{{ $isBreak ? '' : $item->foam }}</td>
            <td>{{ $isBreak ? '' : ($item->wip_code ?: '-') }}</td>
            <td class="number">{{ $isBreak ? '' : \App\Support\ScheduleNumberFormatter::format($item->getAttribute('display_continuation') ? null : ($item->joinWip ? ($stockIndicators[$item->joinWip->id]['balance'] ?? null) : null), true) }}</td>
            <td>{{ $isBreak ? '' : $item->size_foam }}</td>
            <td>{{ $isBreak ? '' : $item->tricot }}</td>
            <td>{{ $isBreak ? '' : $item->meter }}</td>
            <td>{{ $isBreak ? '' : $item->roll }}</td>
            <td>{{ $isBreak ? '' : $item->actual_meter }}</td>
            <td>{{ $isBreak ? '' : $item->actual_roll }}</td>
            <td>{{ $isBreak ? $item->break_label : $item->remark }}</td>
        </tr>
        @endforeach
        @empty
        <tr>
            <td class="empty-state" colspan="20">Tidak ada data pada filter ini.</td>
        </tr>
        @endforelse
    </tbody>
</table>
@endsection
