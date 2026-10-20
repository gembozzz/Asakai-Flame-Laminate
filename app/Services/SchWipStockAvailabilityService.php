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
     *         is_short: bool,
     *         foam_alt: string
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

        $foamCodes = $items
            ->flatMap(fn (SchWip $item): array => [
                $this->normalizeFoamCode($item->foam_code),
                $this->normalizeFoamCode($item->foam_alt),
            ])
            ->filter()
            ->unique()
            ->values();

        $initialStockByFoamCode = $foamCodes->isEmpty()
            ? []
            : DB::table('warehouse_foams')
                ->where('status', 'in_stock')
                ->whereIn(DB::raw('UPPER(TRIM(foam_code))'), $foamCodes->all())
                ->selectRaw('UPPER(TRIM(foam_code)) as normalized_foam_code')
                ->selectRaw('SUM(qty_remaining) as available_qty')
                ->groupByRaw('UPPER(TRIM(foam_code))')
                ->pluck('available_qty', 'normalized_foam_code')
                ->map(fn ($quantity): float => (float) $quantity)
                ->all();

        $remainingStockByFoamCode = $initialStockByFoamCode;
        $consumedByFoamCode = [];
        $byItem = [];
        $shortagesByHeader = [];

        foreach ($items as $item) {
            $headerId = (string) $item->schwip_id;
            $foamAlt = trim((string) $item->foam_alt);
            $foamCode = trim((string) $item->foam_code);
            $normalizedFoamCode = $this->normalizeFoamCode($foamCode);
            $normalizedFoamAlt = $this->normalizeFoamCode($foamAlt);
            $foamAlt = $normalizedFoamAlt !== '' && $normalizedFoamAlt !== $normalizedFoamCode ? $foamAlt : '';

            $plannedMeter = is_numeric($item->meter) ? (float) $item->meter : null;
            $isFinished = $item->isTrial()
                ? $plannedMeter !== null && $plannedMeter > 0 && (float) $item->total_trial_meter >= $plannedMeter
                : $item->status === 'Selesai';
            if ($isFinished) {
                $byItem[$item->id] = $this->indicator('finished', '-', $foamAlt);

                continue;
            }

            if (! $item->isTrial()
                && ($item->roll === null || trim((string) $item->roll) === '')
                && $plannedMeter === null) {
                $byItem[$item->id] = $this->indicator('roll_missing', 'Roll belum diisi', $foamAlt);

                continue;
            }

            if ($plannedMeter === null) {
                $byItem[$item->id] = $this->indicator('qty_missing', 'Meter belum diisi', $foamAlt);

                continue;
            }

            $actualMeter = $item->isTrial()
                ? (float) $item->linked_trial_meter
                : (float) ($item->actual_meter ?? 0);
            $required = round(max($plannedMeter - $actualMeter, 0), 3);

            if ($normalizedFoamCode === '' && $normalizedFoamAlt === '') {
                $isShort = $required > 0;
                $byItem[$item->id] = [
                    ...$this->indicator('no_stock', 'Belum ada stok', $foamAlt),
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

            $mainAvailable = $normalizedFoamCode !== ''
                ? ($remainingStockByFoamCode[$normalizedFoamCode] ?? 0.0)
                : 0.0;
            $altAvailable = $normalizedFoamAlt !== '' && $normalizedFoamAlt !== $normalizedFoamCode
                ? ($remainingStockByFoamCode[$normalizedFoamAlt] ?? 0.0)
                : 0.0;
            $initialAvailable = ($normalizedFoamCode !== ''
                    ? ($initialStockByFoamCode[$normalizedFoamCode] ?? 0.0)
                    : 0.0)
                + ($normalizedFoamAlt !== '' && $normalizedFoamAlt !== $normalizedFoamCode
                    ? ($initialStockByFoamCode[$normalizedFoamAlt] ?? 0.0)
                    : 0.0);
            $available = round($mainAvailable + $altAvailable, 3);
            $previousDemand = ($normalizedFoamCode !== ''
                    ? ($consumedByFoamCode[$normalizedFoamCode] ?? 0.0)
                    : 0.0)
                + ($normalizedFoamAlt !== '' && $normalizedFoamAlt !== $normalizedFoamCode
                    ? ($consumedByFoamCode[$normalizedFoamAlt] ?? 0.0)
                    : 0.0);

            $fromMain = min($required, $mainAvailable);
            $remainingNeed = round($required - $fromMain, 3);
            $fromAlt = min($remainingNeed, $altAvailable);
            $difference = round($available - $required, 3);
            $isShort = $required > 0 && $difference < 0;

            if ($normalizedFoamCode !== '') {
                $remainingStockByFoamCode[$normalizedFoamCode] = round($mainAvailable - $fromMain, 3);
                $consumedByFoamCode[$normalizedFoamCode] = round(
                    ($consumedByFoamCode[$normalizedFoamCode] ?? 0.0) + $fromMain,
                    3,
                );
            }
            if ($normalizedFoamAlt !== '' && $normalizedFoamAlt !== $normalizedFoamCode) {
                $remainingStockByFoamCode[$normalizedFoamAlt] = round($altAvailable - $fromAlt, 3);
                $consumedByFoamCode[$normalizedFoamAlt] = round(
                    ($consumedByFoamCode[$normalizedFoamAlt] ?? 0.0) + $fromAlt,
                    3,
                );
            }

            if ($initialAvailable <= 0) {
                $state = 'no_stock';
                $label = 'Belum ada stok';
            } elseif ($isShort) {
                $state = 'shortage';
                $label = 'Kurang '.$this->formatMeters(abs($difference)).' m';
            } elseif ($fromAlt > 0) {
                $state = 'sufficient_alt';
                $label = 'Cukup (pakai Alt)';
            } else {
                $state = 'sufficient';
                $label = 'Cukup';
            }

            $byItem[$item->id] = [
                'state' => $state,
                'label' => $label,
                'title' => 'Stok tersedia: '.$this->formatMeters($available).' m'
                    .' | Dari foam utama: '.$this->formatMeters($fromMain).' m'
                    .' | Dari foam alt '.($foamAlt !== '' ? $foamAlt : '-').': '.$this->formatMeters($fromAlt).' m'
                    .' | Sisa kebutuhan baris: '.$this->formatMeters($required).' m'
                    .' | Kebutuhan jadwal sebelumnya: '.$this->formatMeters($previousDemand).' m',
                'available' => $available,
                'required' => $required,
                'previous_demand' => $previousDemand,
                'shortage' => $isShort ? abs($difference) : 0.0,
                'is_short' => $isShort,
                'foam_alt' => $foamAlt,
            ];

            if ($isShort) {
                $shortagesByHeader[$headerId][] = [
                    'foam_code' => $foamCode,
                    'wip_code' => (string) ($item->wip_code ?? ''),
                    'label' => $label,
                    'shortage' => abs($difference),
                ];
            }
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
     *     is_short: bool,
     *     foam_alt: string
     * }
     */
    private function indicator(string $state, string $label, string $foamAlt = ''): array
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
            'foam_alt' => $foamAlt,
        ];
    }

    private function normalizeFoamCode(?string $foamCode): string
    {
        return mb_strtoupper(trim((string) $foamCode));
    }

    private function formatMeters(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 3, '.', ''), '0'), '.') ?: '0';
    }
}
