<table>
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
        @foreach ($rows->groupBy(fn ($row) => $row->tanggal->toDateString()) as $date => $dateRows)
        <tr>
            <td colspan="14">{{ \Illuminate\Support\Carbon::parse($date)->format('Y-m-d') }}</td>
        </tr>
        @foreach ($dateRows->groupBy('shift') as $shift => $shiftRows)
        <tr>
            <td colspan="14">
                {{ str_starts_with(strtolower((string) $shift), 'shift ') ? $shift : 'Shift '.$shift }}
            </td>
        </tr>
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
    </tbody>
</table>
