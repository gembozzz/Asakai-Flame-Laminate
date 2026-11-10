<table>
    <tbody>
        <tr>
            <td colspan="23"><strong>PT Inoac Polytechno Indonesia</strong></td>
        </tr>
        <tr>
            <td colspan="23">ID Jadwal: {{ $header->wip_id }} | Revisi {{ $header->revisi ?? 0 }} | {{ $header->shift ?: 'Tanpa shift (jadwal lama)' }} | Tipe WIP ditentukan per baris</td>
        </tr>
        <tr>
            <td colspan="23">Tanggal: {{ $header->schedule_date->translatedFormat('l, d F Y') }}</td>
        </tr>
        <tr>
            <td></td>
            <td></td>
            <td></td>
            <td colspan="20"></td>
        </tr>
        <tr>
            <td></td>
            <td></td>
            <td></td>
            <td colspan="20"></td>
        </tr>
        <tr>
            <th>No</th>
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
            <th>Scrim Code</th>
            <th>FT</th>
            <th>Roll</th>
            <th>Roll Alt</th>
            <th>Roll Utama</th>
            <th>Meter</th>
            <th>Aktual (m)</th>
            <th>Keterangan</th>
            <th>Status</th>
            <th>Stok Foam (m)</th>
            <th>Stok Scrim (m)</th>
        </tr>
        @foreach ($header->items as $item)
        <tr>
            <td>{{ $loop->iteration }}</td>
            <td>{{ $item->wip_type }}</td>
            <td>{{ $item->wip_code }}</td>
            <td>{{ $item->foam_code }}</td>
            <td>{{ $item->foam_alt }}</td>
            <td>{{ $item->type_foam }}</td>
            <td>{{ $item->qty_foam }}</td>
            <td>{{ $item->qty_foam_alt }}</td>
            <td>{{ $item->width }}</td>
            <td>{{ $item->thickness }}</td>
            <td>{{ $item->scrim }}</td>
            <td>{{ $item->scrim_width }}</td>
            <td>{{ $item->scrim_code }}</td>
            <td>{{ $item->wip_ft }}</td>
            <td>{{ $item->roll }}</td>
            <td>{{ $item->roll_alt }}</td>
            <td>{{ max((int) $item->roll - (int) $item->roll_alt, 0) }}</td>
            <td>{{ $item->meter }}</td>
            <td>{{ $item->actual_meter ?? 0 }}</td>
            <td>{{ $item->keterangan }}</td>
            <td>{{ $item->status }}</td>
            <td>{{ $stockIndicators[$item->id]['display'] ?? '-' }}</td>
            <td>{{ $stockIndicators[$item->id]['scrim_stock']['display'] ?? '-' }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
