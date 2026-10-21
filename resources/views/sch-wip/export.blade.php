<table>
    <tbody>
        <tr>
            <td colspan="20"><strong>PT Inoac Polytechno Indonesia</strong></td>
        </tr>
        <tr>
            <td colspan="20">ID Jadwal: {{ $header->wip_id }} | Tipe WIP ditentukan per baris</td>
        </tr>
        <tr>
            <td colspan="20">Tanggal: {{ $header->schedule_date->translatedFormat('l, d F Y') }}</td>
        </tr>
        <tr>
            <td></td>
            <td></td>
            <td></td>
            <td colspan="17"></td>
        </tr>
        <tr>
            <td></td>
            <td></td>
            <td></td>
            <td colspan="17"></td>
        </tr>
        <tr>
            <th>No</th>
            <th>Tipe</th>
            <th>WIP Code</th>
            <th>Foam Code</th>
            <th>Foam Alt</th>
            <th>Type Foam</th>
            <th>Qty Foam</th>
            <th>Width</th>
            <th>Thickness</th>
            <th>Scrim</th>
            <th>Scrim Width</th>
            <th>Scrim Code</th>
            <th>FT</th>
            <th>Roll</th>
            <th>Meter</th>
            <th>Aktual</th>
            <th>Keterangan</th>
            <th>Status</th>
            <th>Stok</th>
            <th>Stok Scrim</th>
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
            <td>{{ $item->width }}</td>
            <td>{{ $item->thickness }}</td>
            <td>{{ $item->scrim }}</td>
            <td>{{ $item->scrim_width }}</td>
            <td>{{ $item->scrim_code }}</td>
            <td>{{ $item->wip_ft }}</td>
            <td>{{ $item->roll }}</td>
            <td>{{ $item->meter }}</td>
            <td></td>
            <td>{{ $item->keterangan }}</td>
            <td>{{ $item->status }}</td>
            <td>{{ $stockIndicators[$item->id]['label'] ?? '-' }}</td>
            <td>{{ $stockIndicators[$item->id]['scrim_stock']['label'] ?? '-' }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
