<table>
    <thead>
        <tr>
            <th>No.</th>
            <th>Start</th>
            <th>Finish</th>
            <th>Tipe</th>
            <th>ID Barang</th>
            <th>No Setting</th>
            <th>Customer</th>
            <th>Model</th>
            <th>Fabric Code</th>
            <th>Fabric</th>
            <th>Color</th>
            <th>FT</th>
            <th>Foam</th>
            <th>WIP Code</th>
            <th>Stok WIP (m)</th>
            <th>Size Foam</th>
            <th>Tricot</th>
            <th>Foam Code</th>
            <th>Foam Alt</th>
            <th>Scrim Code</th>
            <th>Qty Roll</th>
            <th>Speed (m/menit)</th>
            <th>Meter</th>
            <th>Roll</th>
            <th>Actual Meter</th>
            <th>Actual Roll</th>
            <th>Remark</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($headers as $header)
        <tr><td colspan="27">{{ $header->schedule_date->format('Y-m-d') }} · {{ $header->shift }} · Revisi {{ $header->revisi }} · Regular {{ number_format((float) $header->items->where('row_type', 'product')->where('production_type', 'regular')->sum('meter'), 0, ',', '.') }} m / {{ (int) $header->items->where('row_type', 'product')->where('production_type', 'regular')->sum('roll') }} roll · Trial {{ number_format((float) $header->items->where('row_type', 'product')->where('production_type', 'trial')->sum('meter'), 0, ',', '.') }} m / {{ (int) $header->items->where('row_type', 'product')->where('production_type', 'trial')->sum('roll') }} roll</td></tr>
        @foreach ($header->displayRows as $item)
        @php($isBreak = $item->row_type === 'break')
        <tr>
            <td>{{ $item->getAttribute('display_no_urut') ?? $item->no_urut }}</td>
            <td>{{ substr((string) $item->start_time, 0, 5) }}</td>
            <td>{{ $isBreak ? substr((string) $item->finish_time, 0, 5) : ($item->time_status === 'needs_reschedule' ? 'Perlu penjadwalan ulang' : substr((string) $item->finish_time, 0, 5)) }}</td>
            <td style="{{ ! $isBreak && $item->production_type === 'trial' ? 'background-color:#fef3c7;color:#92400e;font-weight:bold' : '' }}">{{ $isBreak ? '' : ($item->production_type === 'trial' ? 'Trial' : 'Regular') }}</td>
            <td>{{ $isBreak ? '' : ($item->production_type === 'trial' ? 'TRIAL' : ($item->id_barang ?: '-').($item->is_urgent ? ' [URGENT]' : '')) }}</td>
            <td>{{ $isBreak ? '' : ($item->no_setting ?: '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->customer ?: '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->model ?: '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->fabric_code ?: '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->fabric ?: '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->color ?: '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->ft ?: '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->foam ?: '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->production_type === 'trial' ? 'Trial, tanpa stok' : ($item->wip_code ?: '-')) }}</td>
            <td>{{ $isBreak ? '' : ($item->production_type === 'trial' ? '-' : ($item->getAttribute('display_continuation') ? '-' : ($item->joinWip ? ($stockIndicators[$item->joinWip->id]['display'] ?? '-') : '-'))) }}</td>
            <td>{{ $isBreak ? '' : ($item->size_foam ?: '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->tricot ?: '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->foam_code ?: '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->foam_alt ?: '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->scrim_code ?: '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->qty_roll ?? '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->speed ?? '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->meter === null ? '-' : number_format((float) $item->meter, 0, ',', '.')) }}</td>
            <td>{{ $isBreak ? '' : ($item->roll ?? '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->actual_meter ?? '-') }}</td>
            <td>{{ $isBreak ? '' : ($item->actual_roll ?? '-') }}</td>
            <td>{{ $isBreak ? $item->break_label : ($item->remark ?: '-') }}</td>
        </tr>
        @endforeach
        @endforeach
    </tbody>
</table>
