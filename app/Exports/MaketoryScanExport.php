<?php

namespace App\Exports;

use App\Services\MaketoryRecordsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class MaketoryScanExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
{
    public function __construct(
        private readonly CarbonImmutable $date,
        private readonly ?string $shift,
    ) {}

    public function collection(): Collection
    {
        return app(MaketoryRecordsService::class)->forExport($this->date, $this->shift);
    }

    public function headings(): array
    {
        return ['Jam', 'No. Roll / QR', 'Item Master / Description', 'Panjang (M)', 'Operator', 'Shift', 'Status'];
    }

    public function map(mixed $record): array
    {
        if (! is_array($record)) {
            throw new \InvalidArgumentException('Maketory export requires mapped scan records.');
        }

        return [
            $record['scanned_at'],
            $record['fabric_id'].' · '.$record['lot'],
            $record['item_name'].($record['item_spec'] !== '' ? ' / '.$record['item_spec'] : ''),
            $record['qty'],
            $record['operator'],
            $record['shift_label'],
            $record['status'],
        ];
    }
}
