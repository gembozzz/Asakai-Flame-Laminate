@extends('pdf.layouts.report')

@section('report-content')
@php($printSchedules = $schedules ?? collect(($schedule ?? null) ? [$schedule] : []))
@if ($printSchedules->isNotEmpty())
@foreach ($printSchedules as $schedule)
<div class="schedule-print-page{{ $loop->first ? '' : ' schedule-print-page-next' }}">
<div class="schedule-print-top">
    <table class="schedule-print-header">
        <tr>
            <td class="schedule-company" style="width: 65%">
                PT. INOAC POLYTECHNO INDONESIA<br>
                FLAME LAMINATE - KARAWANG PLANT
            </td>
            <td class="schedule-meta" style="width: 35%">
                <div class="schedule-meta-shift">{{ $schedule['shift'] }}</div>
                <div class="schedule-meta-revision">{!! $schedule['revision_html'] !!}</div>
            </td>
        </tr>
    </table>
    @php($scheduleQrs = ($qrCodes ?? [])[$schedule['header']->prod_id] ?? [])
</div>
<div class="schedule-print-title">SCHEDULE PRODUCTION</div>
<div class="schedule-print-date">{{ mb_strtoupper($schedule['date_label'], 'UTF-8') }}</div>

<table class="schedule-print-table">
    <colgroup>
        <col width="{{ config('sch_prod_print.column_percentages.A') }}%" style="width: {{ config('sch_prod_print.column_percentages.A') }}%">
        <col width="{{ config('sch_prod_print.column_percentages.B') }}%" style="width: {{ config('sch_prod_print.column_percentages.B') }}%">
        <col width="{{ config('sch_prod_print.column_percentages.C') }}%" style="width: {{ config('sch_prod_print.column_percentages.C') }}%">
        <col width="{{ config('sch_prod_print.column_percentages.D') }}%" style="width: {{ config('sch_prod_print.column_percentages.D') }}%">
        <col width="{{ config('sch_prod_print.column_percentages.E') }}%" style="width: {{ config('sch_prod_print.column_percentages.E') }}%">
        <col width="{{ config('sch_prod_print.column_percentages.F') }}%" style="width: {{ config('sch_prod_print.column_percentages.F') }}%">
        <col width="{{ config('sch_prod_print.column_percentages.G') }}%" style="width: {{ config('sch_prod_print.column_percentages.G') }}%">
        <col width="{{ config('sch_prod_print.column_percentages.H') }}%" style="width: {{ config('sch_prod_print.column_percentages.H') }}%">
        <col width="{{ config('sch_prod_print.column_percentages.I') }}%" style="width: {{ config('sch_prod_print.column_percentages.I') }}%">
        <col width="{{ config('sch_prod_print.column_percentages.J') }}%" style="width: {{ config('sch_prod_print.column_percentages.J') }}%">
        <col width="{{ config('sch_prod_print.column_percentages.K') }}%" style="width: {{ config('sch_prod_print.column_percentages.K') }}%">
        <col width="{{ config('sch_prod_print.column_percentages.L') }}%" style="width: {{ config('sch_prod_print.column_percentages.L') }}%">
        <col width="{{ config('sch_prod_print.column_percentages.M') }}%" style="width: {{ config('sch_prod_print.column_percentages.M') }}%">
        <col width="{{ config('sch_prod_print.column_percentages.N') }}%" style="width: {{ config('sch_prod_print.column_percentages.N') }}%">
        <col width="{{ config('sch_prod_print.column_percentages.O') }}%" style="width: {{ config('sch_prod_print.column_percentages.O') }}%">
        <col width="{{ config('sch_prod_print.column_percentages.P') }}%" style="width: {{ config('sch_prod_print.column_percentages.P') }}%">
    </colgroup>
    <thead>
        <tr class="schedule-column-widths">
            <th style="width: {{ config('sch_prod_print.column_percentages.A') }}%"></th>
            <th style="width: {{ config('sch_prod_print.column_percentages.B') }}%"></th>
            <th style="width: {{ config('sch_prod_print.column_percentages.C') }}%"></th>
            <th style="width: {{ config('sch_prod_print.column_percentages.D') }}%"></th>
            <th style="width: {{ config('sch_prod_print.column_percentages.E') }}%"></th>
            <th style="width: {{ config('sch_prod_print.column_percentages.F') }}%"></th>
            <th style="width: {{ config('sch_prod_print.column_percentages.G') }}%"></th>
            <th style="width: {{ config('sch_prod_print.column_percentages.H') }}%"></th>
            <th style="width: {{ config('sch_prod_print.column_percentages.I') }}%"></th>
            <th style="width: {{ config('sch_prod_print.column_percentages.J') }}%"></th>
            <th style="width: {{ config('sch_prod_print.column_percentages.K') }}%"></th>
            <th style="width: {{ config('sch_prod_print.column_percentages.L') }}%"></th>
            <th style="width: {{ config('sch_prod_print.column_percentages.M') }}%"></th>
            <th style="width: {{ config('sch_prod_print.column_percentages.N') }}%"></th>
            <th style="width: {{ config('sch_prod_print.column_percentages.O') }}%"></th>
            <th style="width: {{ config('sch_prod_print.column_percentages.P') }}%"></th>
        </tr>
        <tr>
            <th rowspan="2" style="width: {{ config('sch_prod_print.column_widths_mm.A') }}mm">NO</th>
            <th colspan="2" style="width: {{ config('sch_prod_print.column_widths_mm.B') + config('sch_prod_print.column_widths_mm.C') }}mm">PRODUCTION</th>
            <th rowspan="2" class="no-id-heading" style="width: {{ config('sch_prod_print.column_widths_mm.D') }}mm">NO.ID</th>
            <th rowspan="2" style="width: {{ config('sch_prod_print.column_widths_mm.E') }}mm">NO. SETTING</th>
            <th rowspan="2" style="width: {{ config('sch_prod_print.column_widths_mm.F') }}mm">CUSTOMER</th>
            <th rowspan="2" style="width: {{ config('sch_prod_print.column_widths_mm.G') }}mm">FABRIC</th>
            <th rowspan="2" style="width: {{ config('sch_prod_print.column_widths_mm.H') }}mm">COLOR</th>
            <th rowspan="2" style="width: {{ config('sch_prod_print.column_widths_mm.I') }}mm">FT</th>
            <th rowspan="2" style="width: {{ config('sch_prod_print.column_widths_mm.J') }}mm">FOAM</th>
            <th rowspan="2" style="width: {{ config('sch_prod_print.column_widths_mm.K') }}mm">SIZE FOAM</th>
            <th rowspan="2" style="width: {{ config('sch_prod_print.column_widths_mm.L') }}mm">TRICOT</th>
            <th colspan="2" class="schedule-heading" style="width: {{ config('sch_prod_print.column_widths_mm.M') + config('sch_prod_print.column_widths_mm.N') }}mm">SCHEDULE</th>
            <th rowspan="2" class="act-column" style="width: {{ config('sch_prod_print.column_widths_mm.O') }}mm">ACT</th>
            <th rowspan="2" style="width: {{ config('sch_prod_print.column_widths_mm.P') }}mm">REMARK</th>
        </tr>
        <tr>
            <th style="width: {{ config('sch_prod_print.column_widths_mm.B') }}mm">START</th>
            <th style="width: {{ config('sch_prod_print.column_widths_mm.C') }}mm">FINISH</th>
            <th class="schedule-subheading" style="width: {{ config('sch_prod_print.column_widths_mm.M') }}mm">M</th>
            <th class="schedule-subheading" style="width: {{ config('sch_prod_print.column_widths_mm.N') }}mm">ROLL</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($schedule['rows'] as $row)
        @if (collect([
            $row['start'], $row['finish'], $row['id'], $row['setting'], $row['customer'],
            $row['fabric'], $row['color'], $row['ft'], $row['foam'], $row['size_foam'],
            $row['tricot'], $row['meter'], $row['roll'], $row['act'], $row['remark'],
        ])->every(fn ($value) => blank($value)))
            @continue
        @endif
        <tr class="{{ $row['is_break'] ? 'schedule-break' : '' }}">
            <td style="width: {{ config('sch_prod_print.column_widths_mm.A') }}mm">{{ $row['no'] }}</td>
            <td style="width: {{ config('sch_prod_print.column_widths_mm.B') }}mm">{{ $row['start'] }}</td>
            <td style="width: {{ config('sch_prod_print.column_widths_mm.C') }}mm">{{ $row['finish'] }}</td>
            <td class="{{ $row['is_trial'] ? 'trial-cell' : '' }}" style="width: {{ config('sch_prod_print.column_widths_mm.D') }}mm">{{ $row['id'] }}</td>
            <td class="{{ $row['is_trial'] ? 'trial-cell' : '' }}" style="width: {{ config('sch_prod_print.column_widths_mm.E') }}mm">{{ $row['setting'] }}</td>
            <td style="width: {{ config('sch_prod_print.column_widths_mm.F') }}mm">{{ $row['customer'] }}</td>
            <td style="width: {{ config('sch_prod_print.column_widths_mm.G') }}mm">{{ $row['fabric'] }}</td>
            <td style="width: {{ config('sch_prod_print.column_widths_mm.H') }}mm">{{ $row['color'] }}</td>
            <td style="width: {{ config('sch_prod_print.column_widths_mm.I') }}mm">{{ $row['ft'] }}</td>
            <td style="width: {{ config('sch_prod_print.column_widths_mm.J') }}mm">{{ $row['foam'] }}</td>
            <td style="width: {{ config('sch_prod_print.column_widths_mm.K') }}mm">{{ $row['size_foam'] }}</td>
            <td style="width: {{ config('sch_prod_print.column_widths_mm.L') }}mm">{{ $row['tricot'] }}</td>
            <td class="schedule-cell" style="width: {{ config('sch_prod_print.column_widths_mm.M') }}mm">{{ $row['meter'] }}</td>
            <td class="schedule-cell" style="width: {{ config('sch_prod_print.column_widths_mm.N') }}mm">{{ $row['roll'] }}</td>
            <td class="act-column" style="width: {{ config('sch_prod_print.column_widths_mm.O') }}mm">{{ $row['act'] }}</td>
            <td style="width: {{ config('sch_prod_print.column_widths_mm.P') }}mm">{{ $row['remark'] }}</td>
        </tr>
        @endforeach
        <tr class="schedule-total-values">
            <td class="schedule-total-empty" colspan="12" style="width: {{ config('sch_prod_print.column_widths_mm.A_to_L') }}mm"></td>
            <td class="schedule-total" style="width: {{ config('sch_prod_print.column_widths_mm.M') }}mm">{{ number_format($schedule['total_meter'], 0, '.', '') }}</td>
            <td class="schedule-total" style="width: {{ config('sch_prod_print.column_widths_mm.N') }}mm">{{ $schedule['total_roll'] }}</td>
            <td class="act-column" style="width: {{ config('sch_prod_print.column_widths_mm.O') }}mm">{{ $schedule['total_actual'] }}</td>
            <td class="schedule-total-empty" style="width: {{ config('sch_prod_print.column_widths_mm.P') }}mm"></td>
        </tr>
        <tr class="schedule-total-labels">
            <td class="schedule-total-empty schedule-notes" colspan="12" style="width: {{ config('sch_prod_print.column_widths_mm.A_to_L') }}mm">
                @if (filled($schedule['join_wip_code'] ?? null))
                Notes : {{ $schedule['join_wip_code'] }}, {{ $schedule['production_code'] ?? $schedule['header']->prod_id }}
                @else
                Notes : {{ $schedule['production_code'] ?? $schedule['header']->prod_id }}
                @endif
            </td>
            <td style="width: {{ config('sch_prod_print.column_widths_mm.M') }}mm">Meter</td>
            <td style="width: {{ config('sch_prod_print.column_widths_mm.N') }}mm">Roll</td>
            <td class="act-column" style="width: {{ config('sch_prod_print.column_widths_mm.O') }}mm">H</td>
            <td class="schedule-total-empty" style="width: {{ config('sch_prod_print.column_widths_mm.P') }}mm"></td>
        </tr>
    </tbody>
</table>

<table class="schedule-print-footer">
    <tr>
        <td class="schedule-print-signature-cell">
            <table class="schedule-signatures">
                <tr>
                    <td colspan="2" class="schedule-signature-title">PRODUCTION</td>
                    <td colspan="3" class="schedule-signature-title">PPIC</td>
                </tr>
                <tr class="schedule-signature-label">
                    <td>APPROVED</td>
                    <td>CHECKED</td>
                    <td>APPROVED</td>
                    <td>CHECKED</td>
                    <td>PREPARED</td>
                </tr>
                <tr>
                    <td class="schedule-signature-box"></td>
                    <td class="schedule-signature-box"></td>
                    <td class="schedule-signature-box"></td>
                    <td class="schedule-signature-box"></td>
                    <td class="schedule-signature-box"></td>
                </tr>
                <tr>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
            </table>
        </td>
        <td class="schedule-print-qr-cell">
            <table class="schedule-print-qrs">
                <tr>
                    @if ($scheduleQrs['join_wip'] ?? null)
                    <td class="schedule-print-qr-item">
                        <img src="{{ $scheduleQrs['join_wip'] }}" alt="QR Join WIP {{ $schedule['header']->prod_id }}">
                        <span>JOIN WIP</span>
                    </td>
                    @endif
                    @if ($scheduleQrs['join_fabric'] ?? null)
                    <td class="schedule-print-qr-item">
                        <img src="{{ $scheduleQrs['join_fabric'] }}" alt="QR Join Fabric {{ $schedule['header']->prod_id }}">
                        <span>JOIN FABRIC</span>
                    </td>
                    @endif
                </tr>
            </table>
        </td>
    </tr>
</table>
</div>
@endforeach
@else
<div class="empty-state">Tidak ada jadwal produksi pada filter ini.</div>
@endif
@endsection
