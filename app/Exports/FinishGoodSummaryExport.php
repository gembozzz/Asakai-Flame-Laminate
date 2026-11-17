<?php

namespace App\Exports;

use App\Services\FinishGoodSummaryData;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class FinishGoodSummaryExport implements FromCollection, ShouldAutoSize
{
    public function __construct(private readonly array $filters) {}

    public function collection(): Collection
    {
        $summary = app(FinishGoodSummaryData::class)->build($this->filters);
        $cards = $summary['cards'];
        $rows = [
            ['Kartu', 'Stok tersedia · kualitas OK', $cards['available_rolls'], $cards['available_qty']],
            ['Kartu', 'Hold / Repair / NG', $cards['problem_rolls'], $cards['problem_qty']],
            ['Kartu', 'Masuk periode', $cards['incoming_rolls'], $cards['incoming_qty']],
            ['Kartu', 'Keluar periode', $cards['outgoing_rolls'], $cards['outgoing_qty']],
            ['Kartu', 'Masuk hari ini', $cards['today_incoming_rolls'], $cards['today_incoming_qty']],
            ['Kartu', 'Keluar hari ini', $cards['today_outgoing_rolls'], $cards['today_outgoing_qty']],
        ];
        foreach ([
            'Per Customer' => $summary['per_customer'],
            'Per Fabric + Color' => $summary['per_fabric_color'],
            'Per Umur Stok' => $summary['per_age'],
            'Per Kualitas' => $summary['per_quality'],
        ] as $group => $items) {
            foreach ($items as $item) {
                $rows[] = [
                    $group,
                    $item['customer'] ?? (($item['fabric'] ?? '').(isset($item['color']) ? ' / '.$item['color'] : ''))
                        ?: ($item['age'] ?? ($item['quality_status'] ?? '')),
                    $item['rolls'],
                    $item['qty'],
                ];
            }
        }

        return collect([
            ['PT INOAC POLYTECHNO INDONESIA', '', '', ''],
            ['FLAME LAMINATE - KARAWANG PLANT', '', '', ''],
            ['Summary Finish Good', '', '', ''],
            ['Tanggal cetak', now('Asia/Jakarta')->format('d/m/Y H:i:s'), '', ''],
            ['Dicetak oleh', auth()->user()?->name ?? '-', '', ''],
            ['', '', '', ''],
            ['Kelompok', 'Kategori', 'Roll', 'Meter'],
            ...$rows,
        ]);
    }
}
