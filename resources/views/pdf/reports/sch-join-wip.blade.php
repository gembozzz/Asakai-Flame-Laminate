@extends('pdf.layouts.report')

@php
$scheduleHeaders = $rows
    ->map(fn ($row) => $row->productionRow?->header)
    ->filter()
    ->unique('prod_id')
    ->values();
$singleHeader = $scheduleHeaders->count() === 1 ? $scheduleHeaders->first() : null;
@endphp

@section('report-header-aside')
@if ($singleHeader)
<strong>{{ str_starts_with(strtolower((string) $singleHeader->shift), 'shift ') ? $singleHeader->shift : 'Shift '.$singleHeader->shift }}
    · Revisi {{ $singleHeader->revisi }}</strong>
<br>
<img class="report-header-qr" src="{{ $qrCodes[$singleHeader->prod_id] }}" alt="QR {{ \App\Support\ScheduleCode::toJoinWip($singleHeader->prod_id) }}">
@endif
@endsection

@section('report-content')
<table class="report-table">
    <thead>
        <tr>
            <th>No.</th>
            <th>WIP Code</th>
            <th>Foam Code</th>
            <th>Type Foam</th>
            <th>Width</th>
            <th>Thickness</th>
            <th>Scrim</th>
            <th>Scrim Code</th>
            <th>Scrim Width</th>
            <th>FT</th>
            <th>Roll</th>
            <th>Meter</th>
            <th>Status / Aktual</th>
            <th>Stok WIP</th>
        </tr>
    </thead>
    <tbody>
        @if ($rows->isEmpty())
        <tr>
            <td class="empty-state" colspan="14">Tidak ada data pada filter ini.</td>
        </tr>
        @else
        @foreach ($rows->groupBy(fn ($row) => $row->tanggal->toDateString()) as $date => $dateRows)
        @foreach ($dateRows->groupBy('shift') as $shift => $shiftRows)
        @php
        $header = $shiftRows->first()?->productionRow?->header;
        $prodId = $header?->prod_id;
        @endphp
        @unless ($singleHeader)
        <tr>
            <td colspan="14">
                <strong>{{ \Illuminate\Support\Carbon::parse($date)->format('d/m/Y') }} ·
                    {{ str_starts_with(strtolower((string) $shift), 'shift ') ? $shift : 'Shift '.$shift }}
                    @if ($header) · Revisi {{ $header->revisi }}@endif</strong>
                @if ($prodId && isset($qrCodes[$prodId]))
                <img src="{{ $qrCodes[$prodId] }}" alt="QR {{ \App\Support\ScheduleCode::toJoinWip($prodId) }}"
                    style="width: 45px; height: 45px; vertical-align: middle;">
                @endif
            </td>
        </tr>
        @endunless
        @foreach ($shiftRows as $row)
        <tr>
            <td>{{ $row->getAttribute('print_no') }}</td>
            <td>{{ $row->wip_code }} ({{ $row->getAttribute('presentation_source_count') }} baris produksi){{ $row->hasCompleteSpecification() ? '' : ' (Spesifikasi belum lengkap)' }}{{ $row->getAttribute('presentation_specification_conflict') ? ' (spesifikasi sumber berbeda)' : '' }} — {{ collect($row->getAttribute('presentation_source_details') ?? [])->map(fn ($source) => ($source['id_barang'] ?? 'ID?').' '.($source['meter'] ?? 0).' m / '.($source['roll'] ?? 0).' roll')->implode('; ') }}</td>
            <td>{{ $row->foam_code }}</td>
            <td>{{ $row->type_foam }}</td>
            <td>{{ $row->width }}</td>
            <td>{{ $row->thickness }}</td>
            <td>{{ $row->scrim }}</td>
            <td>{{ $row->scrim_code }}</td>
            <td>{{ $row->scrim_width }}</td>
            <td>{{ \App\Support\ScheduleNumberFormatter::format($row->wip_ft) }}</td>
            <td>{{ $row->roll }}</td>
            <td>{{ $row->meter }}</td>
            <td>{{ $row->actualMeterDisplay() }}</td>
            <td>{{ $stockIndicators[$row->id]['available_display'] ?? '0 roll / 0 m' }}</td>
        </tr>
        @endforeach
        @endforeach
        @endforeach
        @endif
    </tbody>
</table>
@endsection
