<?php

namespace App\Services;

use App\Models\SchWip;
use Illuminate\Support\Facades\DB;

class SchWipStockAvailabilityService
{
    /**
     * @return array{
     *     by_item: array<int, array{
     *         state: string,
     *         label: string,
     *         title: string,
     *         available: float,
     *         required: float,
     *         previous_demand: float,
     *         shortage: float,
     *         is_short: bool
     *     }>,
     *     shortages_by_header: array<string, list<array{
     *         foam_code: string,
     *         wip_code: string,
     *         label: string,
     *         shortage: float
     *     }>>
     * }
     */
    public function calculate(): array
    {
        $stockByFoamCode = DB::table('warehouse_foams')
            ->where('status', 'in_stock')
            ->whereNotNull('foam_code')
            ->selectRaw('UPPER(TRIM(foam_code)) as normalized_foam_code')
            ->selectRaw('SUM(qty_remaining) as available_qty')
            ->groupByRaw('UPPER(TRIM(foam_code))')
            ->pluck('available_qty', 'normalized_foam_code')
            ->map(fn ($quantity): float => (float) $quantity)
            ->all();

        $items = SchWip::query()
            ->join('sch_wip_headers', 'sch_wip_headers.wip_id', '=', 'sch_wips.schwip_id')
            ->leftJoinSub(
                DB::table('join_foam_trial_usages')
                    ->select('wip_schedule_item_id')
                    ->selectRaw('SUM(CASE WHEN warehouse_foam_id IS NOT NULL THEN meter ELSE 0 END) as linked_trial_meter')
                    ->selectRaw('SUM(meter) as total_trial_meter')
                    ->groupBy('wip_schedule_item_id'),
                'linked_trial_usages',
                'linked_trial_usages.wip_schedule_item_id',
                '=',
                'sch_wips.id',
            )
            ->orderBy('sch_wip_headers.schedule_date')
            ->orderBy('sch_wips.id')
            ->get([
                'sch_wips.*',
                DB::raw('COALESCE(linked_trial_usages.linked_trial_meter, 0) as linked_trial_meter'),
                DB::raw('COALESCE(linked_trial_usages.total_trial_meter, 0) as total_trial_meter'),
            ]);

        $byItem = [];
        $shortagesByHeader = [];
        $previousDemandByFoamCode = [];

        foreach ($items as $item) {
            $headerId = (string) $item->schwip_id;

            $plannedMeter = is_numeric($item->meter) ? (float) $item->meter : null;
            $isFinished = $item->isTrial()
                ? $plannedMeter !== null && $plannedMeter > 0 && (float) $item->total_trial_meter >= $plannedMeter
                : $item->status === 'Selesai';
            if ($isFinished) {
                $byItem[$item->id] = $this->indicator('finished', '-');

                continue;
            }

            if (! $item->isTrial()
                && ($item->roll === null || trim((string) $item->roll) === '')
                && $plannedMeter === null) {
                $byItem[$item->id] = $this->indicator('roll_missing', 'Roll belum diisi');

                continue;
            }

            if ($plannedMeter === null) {
                $byItem[$item->id] = $this->indicator('qty_missing', 'Meter belum diisi');

                continue;
            }

            $actualMeter = $item->isTrial()
                ? (float) $item->linked_trial_meter
                : (float) ($item->actual_meter ?? 0);
            $required = round(max($plannedMeter - $actualMeter, 0), 3);
            $foamCode = trim((string) $item->foam_code);
            $normalizedFoamCode = mb_strtoupper($foamCode);
            if ($normalizedFoamCode === '') {
                $isShort = $required > 0;
                $byItem[$item->id] = [
                    ...$this->indicator('no_stock', 'Belum ada stok'),
                    'title' => 'Stok tersedia: 0 m'
                        .' | Sisa kebutuhan baris: '.$this->formatMeters($required).' m'
                        .' | Kebutuhan jadwal sebelumnya: 0 m',
                    'required' => $required,
                    'shortage' => $isShort ? $required : 0.0,
                    'is_short' => $isShort,
                ];

                if ($isShort) {
                    $shortagesByHeader[$headerId][] = [
                        'foam_code' => '(Foam Code kosong)',
                        'wip_code' => (string) ($item->wip_code ?? ''),
                        'label' => 'Belum ada stok',
                        'shortage' => $required,
                    ];
                }

                continue;
            }

            $initialStock = $stockByFoamCode[$normalizedFoamCode] ?? 0.0;
            $previousDemand = $previousDemandByFoamCode[$normalizedFoamCode] ?? 0.0;
            $available = round($initialStock - $previousDemand, 3);
            $difference = round($available - $required, 3);
            $isShort = $required > 0 && $difference < 0;

            if ($initialStock <= 0) {
                $state = 'no_stock';
                $label = 'Belum ada stok';
            } elseif ($difference < 0) {
                $state = 'shortage';
                $label = 'Kurang '.$this->formatMeters(abs($difference)).' m';
            } else {
                $state = 'sufficient';
                $label = 'Cukup';
            }

            $byItem[$item->id] = [
                'state' => $state,
                'label' => $label,
                'title' => 'Stok tersedia: '.$this->formatMeters($available).' m'
                    .' | Sisa kebutuhan baris: '.$this->formatMeters($required).' m'
                    .' | Kebutuhan jadwal sebelumnya: '.$this->formatMeters($previousDemand).' m',
                'available' => $available,
                'required' => $required,
                'previous_demand' => $previousDemand,
                'shortage' => $isShort ? abs($difference) : 0.0,
                'is_short' => $isShort,
            ];

            if ($isShort) {
                $shortagesByHeader[$headerId][] = [
                    'foam_code' => $foamCode,
                    'wip_code' => (string) ($item->wip_code ?? ''),
                    'label' => $label,
                    'shortage' => abs($difference),
                ];
            }

            $previousDemandByFoamCode[$normalizedFoamCode] = round($previousDemand + $required, 3);
        }

        return [
            'by_item' => $byItem,
            'shortages_by_header' => $shortagesByHeader,
        ];
    }

    /**
     * @return array{
     *     state: string,
     *     label: string,
     *     title: string,
     *     available: float,
     *     required: float,
     *     previous_demand: float,
     *     shortage: float,
     *     is_short: bool
     * }
     */
    private function indicator(string $state, string $label): array
    {
        return [
            'state' => $state,
            'label' => $label,
            'title' => '',
            'available' => 0.0,
            'required' => 0.0,
            'previous_demand' => 0.0,
            'shortage' => 0.0,
            'is_short' => false,
        ];
    }

    private function formatMeters(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 3, '.', ''), '0'), '.') ?: '0';
    }
}
