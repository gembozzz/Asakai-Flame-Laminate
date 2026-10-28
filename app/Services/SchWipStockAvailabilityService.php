<?php

namespace App\Services;

use App\Models\SchWip;
use App\Support\ScheduleNumberFormatter;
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
     *         balance: float|null,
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
            ->whereNull('sch_wip_headers.archived_at')
            ->whereRaw(
                "sch_wip_headers.revisi = (SELECT MAX(latest.revisi) FROM sch_wip_headers AS latest WHERE latest.schedule_date = sch_wip_headers.schedule_date AND COALESCE(latest.shift, '') = COALESCE(sch_wip_headers.shift, '') AND latest.archived_at IS NULL)"
            )
            ->leftJoinSub(
                DB::table('join_foam_trial_usages')
                    ->select('wip_schedule_item_id')
                    ->selectRaw('SUM(CASE WHEN warehouse_foam_id IS NOT NULL THEN meter ELSE 0 END) as linked_trial_meter')
                    ->selectRaw('SUM(CASE WHEN scrim_code_used IS NOT NULL THEN meter ELSE 0 END) as linked_scrim_meter')
                    ->selectRaw('SUM(meter) as total_trial_meter')
                    ->groupBy('wip_schedule_item_id'),
                'linked_trial_usages',
                'linked_trial_usages.wip_schedule_item_id',
                '=',
                'sch_wips.id',
            )
            ->orderBy('sch_wip_headers.schedule_date')
            ->orderByRaw("CASE sch_wip_headers.shift WHEN 'Shift 1' THEN 1 WHEN 'Shift 2' THEN 2 ELSE 0 END")
            ->orderBy('sch_wips.id')
            ->get([
                'sch_wips.*',
                DB::raw('COALESCE(linked_trial_usages.linked_trial_meter, 0) as linked_trial_meter'),
                DB::raw('COALESCE(linked_trial_usages.linked_scrim_meter, 0) as linked_scrim_meter'),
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
            $roll = is_numeric($item->roll) ? (int) $item->roll : null;
            $rollAlt = (int) ($item->roll_alt ?? 0);
            $qtyFoam = is_numeric($item->qty_foam) ? (float) $item->qty_foam : null;
            $qtyFoamAltValue = trim((string) $item->qty_foam_alt) === ''
                ? $item->qty_foam
                : $item->qty_foam_alt;
            $qtyFoamAlt = is_numeric($qtyFoamAltValue) ? (float) $qtyFoamAltValue : null;
            $usesSplitQuota = ! $item->isTrial()
                && $roll !== null
                && $rollAlt > 0
                && $qtyFoam !== null
                && $qtyFoamAlt !== null;
            $usesMeterFallback = ! $item->isTrial()
                && $rollAlt > 0
                && ! $usesSplitQuota;
            $meterFallbackNote = $usesMeterFallback
                ? ' | Qty Foam atau Qty Foam Alt tidak numerik; kebutuhan memakai Meter jadwal.'
                : '';
            $isFinished = $item->isTrial()
                ? $plannedMeter !== null && $plannedMeter > 0 && (float) $item->total_trial_meter >= $plannedMeter
                : $item->status === 'Selesai';
            if ($isFinished) {
                $byItem[$item->id] = $this->indicator('finished', '-', $foamAlt);

                continue;
            }

            if (! $item->isTrial()
                && ($item->roll === null || trim((string) $item->roll) === '')
                && ! $usesSplitQuota
                && $plannedMeter === null) {
                $byItem[$item->id] = $this->indicator('roll_missing', 'Roll belum diisi', $foamAlt);

                continue;
            }

            if ($plannedMeter === null && ! $usesSplitQuota) {
                $byItem[$item->id] = $this->indicator('qty_missing', 'Meter belum diisi', $foamAlt);

                continue;
            }

            $actualMeter = $item->isTrial()
                ? (float) $item->linked_trial_meter
                : (float) ($item->actual_meter ?? 0);
            $actualRoll = (int) ($item->actual_roll ?? 0);
            $actualRollAlt = (int) ($item->actual_roll_alt ?? 0);
            $mainRequired = $usesSplitQuota
                ? round(max(($roll - $rollAlt) - max($actualRoll - $actualRollAlt, 0), 0) * $qtyFoam, 3)
                : null;
            $altRequired = $usesSplitQuota
                ? round(max($rollAlt - $actualRollAlt, 0) * $qtyFoamAlt, 3)
                : null;
            $required = $usesSplitQuota
                ? round($mainRequired + $altRequired, 3)
                : round(max((float) $plannedMeter - $actualMeter, 0), 3);

            if ($normalizedFoamCode === '' && $normalizedFoamAlt === '') {
                $isShort = $required > 0;
                $byItem[$item->id] = [
                    ...$this->indicator('no_stock', 'Belum ada stok', $foamAlt),
                    'title' => 'Stok tersedia: 0 m'
                        .' | Sisa kebutuhan baris: '.$this->formatMeters($required).' m'
                        .' | Kebutuhan jadwal sebelumnya: 0 m'
                        .$meterFallbackNote,
                    'required' => $required,
                    'shortage' => $isShort ? $required : 0.0,
                    'balance' => null,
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

            $fromMain = $usesSplitQuota
                ? min($mainRequired, $mainAvailable)
                : min($required, $mainAvailable);
            $remainingNeed = round($required - $fromMain, 3);
            $fromAlt = $usesSplitQuota
                ? min($altRequired, $altAvailable)
                : min($remainingNeed, $altAvailable);
            $mainShortage = $usesSplitQuota ? round(max($mainRequired - $fromMain, 0), 3) : 0.0;
            $altShortage = $usesSplitQuota
                ? round(max($altRequired - $fromAlt, 0), 3)
                : round(max($remainingNeed - $fromAlt, 0), 3);
            $difference = round($available - $required, 3);
            $isShort = $required > 0 && ($usesSplitQuota
                ? $mainShortage + $altShortage > 0
                : $difference < 0);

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
                $shortages = [];
                if ($usesSplitQuota && $mainShortage > 0) {
                    $shortages[] = 'Kurang '.$this->formatMeters($mainShortage).' m (utama)';
                }
                if ($usesSplitQuota && $altShortage > 0) {
                    $shortages[] = 'Kurang '.$this->formatMeters($altShortage).' m (alt)';
                }
                $label = $usesSplitQuota
                    ? implode(', ', $shortages)
                    : 'Kurang '.$this->formatMeters(abs($difference)).' m';
            } elseif ($fromAlt > 0) {
                $state = 'sufficient_alt';
                $label = 'Cukup (sebagian alt)';
            } else {
                $state = 'sufficient';
                $label = 'Cukup';
            }

            $byItem[$item->id] = [
                'state' => $state,
                'label' => $label,
                'title' => ($usesSplitQuota
                    ? 'Stok utama '.$foamCode.': '.$this->formatMeters($mainAvailable).' m'
                        .' | Kebutuhan utama: '.$this->formatMeters($mainRequired).' m'
                        .' | Stok alt '.$foamAlt.': '.$this->formatMeters($altAvailable).' m'
                        .' | Kebutuhan alt: '.$this->formatMeters($altRequired).' m'
                    : 'Stok tersedia: '.$this->formatMeters($available).' m'
                        .' | Dari foam utama: '.$this->formatMeters($fromMain).' m'
                        .' | Dari foam alt '.($foamAlt !== '' ? $foamAlt : '-').': '.$this->formatMeters($fromAlt).' m')
                    .' | Sisa kebutuhan baris: '.$this->formatMeters($required).' m'
                    .' | Kebutuhan jadwal sebelumnya: '.$this->formatMeters($previousDemand).' m'
                    .$meterFallbackNote,
                'available' => $available,
                'required' => $required,
                'previous_demand' => $previousDemand,
                'shortage' => $isShort
                    ? ($usesSplitQuota ? round($mainShortage + $altShortage, 3) : abs($difference))
                    : 0.0,
                'balance' => ScheduleNumberFormatter::balance($available, $required),
                'is_short' => $isShort,
                'foam_alt' => $foamAlt,
            ];

            if ($isShort) {
                $shortagesByHeader[$headerId][] = [
                    'foam_code' => $foamCode,
                    'wip_code' => (string) ($item->wip_code ?? ''),
                    'label' => $label,
                    'shortage' => $usesSplitQuota
                        ? round($mainShortage + $altShortage, 3)
                        : abs($difference),
                ];
            }
        }

        $scrimAvailability = $this->calculateScrimIndicators($items);
        foreach ($scrimAvailability['by_item'] as $itemId => $indicator) {
            $byItem[$itemId]['scrim_stock'] = $indicator;
        }

        return [
            'by_item' => $byItem,
            'shortages_by_header' => $shortagesByHeader,
            'scrim_shortages_by_header' => $scrimAvailability['shortages_by_header'],
        ];
    }

    private function calculateScrimIndicators($items): array
    {
        $scrimCodes = $items
            ->pluck('scrim_code')
            ->map(fn ($code): string => trim((string) $code))
            ->filter()
            ->unique()
            ->values();

        $stockByCode = [];
        $rollsByCode = [];
        if ($scrimCodes->isNotEmpty()) {
            $stockByCode = DB::table('warehouse_scrims')
                ->where('status', 'in_stock')
                ->where('qty_remaining', '>', 0)
                ->whereIn('scrim_code', $scrimCodes->all())
                ->select('scrim_code')
                ->selectRaw('COUNT(*) as roll_count')
                ->selectRaw('SUM(qty_remaining) as available_qty')
                ->groupBy('scrim_code')
                ->get()
                ->keyBy('scrim_code')
                ->all();

            $rollsByCode = DB::table('warehouse_scrims')
                ->where('status', 'in_stock')
                ->where('qty_remaining', '>', 0)
                ->whereIn('scrim_code', $scrimCodes->all())
                ->orderByRaw('CASE WHEN qty_remaining < qty THEN 0 ELSE 1 END')
                ->orderBy('received_at')
                ->orderBy('id')
                ->get(['id', 'scrim_code', 'lot_production', 'roll_no', 'qty_remaining', 'scrim_width'])
                ->groupBy('scrim_code')
                ->all();
        }

        $previousDemandByCode = [];
        $byItem = [];
        $shortagesByHeader = [];

        foreach ($items as $item) {
            $code = trim((string) $item->scrim_code);
            if ($item->status === 'Selesai') {
                $byItem[$item->id] = $this->scrimIndicator('finished', '-');

                continue;
            }
            if ($code === '') {
                $byItem[$item->id] = $this->scrimIndicator('missing', 'Scrim belum diisi');

                continue;
            }

            $plannedMeter = is_numeric($item->meter) ? (float) $item->meter : 0.0;
            $actualMeter = $item->isTrial()
                ? (float) $item->linked_scrim_meter
                : (float) ($item->actual_meter ?? 0);
            $required = round(max($plannedMeter - $actualMeter, 0), 2);
            $stock = $stockByCode[$code] ?? null;
            $initialAvailable = $stock ? (float) $stock->available_qty : 0.0;
            $rollCount = $stock ? (int) $stock->roll_count : 0;
            $previousDemand = (float) ($previousDemandByCode[$code] ?? 0);
            $available = round(max($initialAvailable - $previousDemand, 0), 2);
            $shortage = round(max($required - $available, 0), 2);
            $rollDetails = collect($rollsByCode[$code] ?? []);
            $rollLabels = $rollDetails->take(3)->map(function (object $roll): string {
                $parts = [(string) $roll->lot_production];
                if (trim((string) $roll->roll_no) !== '') {
                    $parts[] = 'Roll '.$roll->roll_no;
                }
                $parts[] = 'sisa '.$this->formatMeters((float) $roll->qty_remaining).' m';

                return implode(' · ', $parts);
            })->implode(', ');
            $widthMismatch = $rollDetails->contains(
                fn (object $roll): bool => $item->scrim_width !== null
                    && (float) $roll->scrim_width !== (float) $item->scrim_width,
            );

            if ($initialAvailable <= 0) {
                $state = 'no_stock';
                $label = 'Belum ada stok';
            } elseif ($shortage > 0) {
                $state = 'shortage';
                $label = 'Kurang '.$this->formatMeters($shortage).' m';
            } else {
                $state = 'sufficient';
                $label = 'Cukup';
            }

            $title = 'Stok tersedia untuk baris: '.$this->formatMeters($available).' m'
                .' | Roll tersedia: '.$rollCount.' roll · '.$this->formatMeters($initialAvailable).' m'
                .' | Sisa kebutuhan baris: '.$this->formatMeters($required).' m'
                .' | Kebutuhan baris sebelumnya: '.$this->formatMeters($previousDemand).' m';
            if ($rollLabels !== '') {
                $title .= ' | Roll: '.$rollLabels;
                if ($rollDetails->count() > 3) {
                    $title .= ' (dan '.($rollDetails->count() - 3).' roll lainnya)';
                }
            }
            if ($widthMismatch) {
                $title .= ' | Lebar roll berbeda dari jadwal';
            }

            $byItem[$item->id] = [
                'state' => $state,
                'label' => $label,
                'title' => $title,
                'available' => $available,
                'required' => $required,
                'balance' => ScheduleNumberFormatter::balance($available, $required),
                'previous_demand' => $previousDemand,
                'shortage' => $shortage,
                'roll_count' => $rollCount,
                'total_available' => $initialAvailable,
            ];
            $previousDemandByCode[$code] = round($previousDemand + $required, 2);

            if ($shortage > 0) {
                $shortagesByHeader[(string) $item->schwip_id][] = [
                    'scrim_code' => $code,
                    'wip_code' => (string) ($item->wip_code ?? ''),
                    'label' => $label,
                    'shortage' => $shortage,
                ];
            }
        }

        return [
            'by_item' => $byItem,
            'shortages_by_header' => $shortagesByHeader,
        ];
    }

    private function scrimIndicator(string $state, string $label): array
    {
        return [
            'state' => $state,
            'label' => $label,
            'title' => '',
            'available' => 0.0,
            'required' => 0.0,
            'previous_demand' => 0.0,
            'shortage' => 0.0,
            'balance' => null,
            'roll_count' => 0,
            'total_available' => 0.0,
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
     *     balance: float|null,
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
            'balance' => null,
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
