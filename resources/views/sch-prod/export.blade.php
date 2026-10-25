<table>
    <thead>
        <tr>
            <th>No.</th>
            <th>Start</th>
            <th>Finish</th>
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
            <th>Stok WIP</th>
            <th>Size Foam</th>
            <th>Tricot</th>
            <th>Foam Code</th>
            <th>Foam Alt</th>
            <th>Scrim Code</th>
            <th>Qty Roll</th>
            <th>Speed</th>
            <th>Meter</th>
            <th>Roll</th>
            <th>Actual Meter</th>
            <th>Actual Roll</th>
            <th>Remark</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($headers as $header)
        <tr><td colspan="26">{{ $header->schedule_date->format('Y-m-d') }} · {{ $header->shift }} · Revisi {{ $header->revisi }}</td></tr>
        @foreach ($header->items as $item)
        <tr>
            <td>{{ $item->no_urut }}</td>
            <td>{{ $item->start_time ? substr((string) $item->start_time, 0, 5) : '' }}</td>
            <td>{{ $item->time_status === 'needs_reschedule' ? 'Perlu penjadwalan ulang' : ($item->finish_time ? substr((string) $item->finish_time, 0, 5) : 'Jam belum dapat dihitung') }}</td>
            <td>{{ $item->id_barang }}</td>
            <td>{{ $item->no_setting }}</td>
            <td>{{ $item->customer }}</td>
            <td>{{ $item->model }}</td>
            <td>{{ $item->fabric_code }}</td>
            <td>{{ $item->fabric }}</td>
            <td>{{ $item->color }}</td>
            <td>{{ $item->ft }}</td>
            <td>{{ $item->foam }}</td>
            <td>{{ $item->wip_code }}</td>
            <td>{{ $item->joinWip ? ($stockIndicators[$item->joinWip->id]['status'] ?? 'Belum ada stok') : ($item->wip_code ? 'Belum ada stok' : 'WIP belum diisi') }}</td>
            <td>{{ $item->size_foam }}</td>
            <td>{{ $item->tricot }}</td>
            <td>{{ $item->foam_code }}</td>
            <td>{{ $item->foam_alt }}</td>
            <td>{{ $item->scrim_code }}</td>
            <td>{{ $item->qty_roll }}</td>
            <td>{{ $item->speed }}</td>
            <td>{{ $item->meter }}</td>
            <td>{{ $item->roll }}</td>
            <td>{{ $item->actual_meter }}</td>
            <td>{{ $item->actual_roll }}</td>
            <td>{{ $item->remark }}</td>
        </tr>
        @endforeach
        @endforeach
    </tbody>
</table>
