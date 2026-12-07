<?php

namespace App\Services;

use App\Models\ItemMaster;
use App\Models\SchProdHeader;
use App\Models\WarehouseFoam;
use App\Support\ScheduleCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class SchProdPrintFormatter
{
    public function prepare(Collection $headers): Collection
    {
        $products = $headers->flatMap(fn (SchProdHeader $header) => $header->items)
            ->filter(fn ($item): bool => $item->row_type !== 'break');
        $itemIds = $products->pluck('id_barang')->filter()->unique()->values();
        $itemMasters = $itemIds->isEmpty()
            ? collect()
            : ItemMaster::query()
                ->whereIn('id_barang', $itemIds)
                ->get([
                    'id_barang',
                    'foam',
                    'foam_code',
                    'foam_width',
                    'backing',
                    'scrim_code',
                    'scrim_width',
                    'tricot_label',
                ])
                ->keyBy(fn (ItemMaster $item): string => (string) $item->id_barang);

        $foamCodes = $products->map(function ($item) use ($itemMasters): ?string {
            $master = $itemMasters->get((string) $item->id_barang);

            return $item->foam_code ?: $master?->foam_code;
        })->filter()->unique()->values();
        $foamRolls = $this->latestWarehouseFoamRolls($foamCodes);
        $missingSizes = [];

        $formatted = $headers->map(function (SchProdHeader $header) use (
            $itemMasters,
            $foamRolls,
            &$missingSizes,
        ): array {
            $rows = collect();
            $number = 0;
            $hasProduct = false;
            $totalActualMeter = 0.0;
            $hasActualMeter = false;

            foreach ($header->displayRows as $item) {
                $isBreak = $item->row_type === 'break';
                $isTrial = ! $isBreak && $item->production_type === 'trial';

                if ($isBreak) {
                    if ($hasProduct) {
                        $number++;
                    }
                    $rows->push([
                        'no' => $hasProduct ? $number : '',
                        'start' => $this->time($item->start_time),
                        'finish' => $this->time($item->finish_time),
                        'id' => '',
                        'setting' => '',
                        'customer' => '',
                        'fabric' => '',
                        'color' => '',
                        'ft' => '',
                        'foam' => '',
                        'size_foam' => '',
                        'tricot' => '',
                        'meter' => '',
                        'roll' => '',
                        'act' => '',
                        'remark' => mb_strtoupper((string) ($item->break_label ?: $item->remark), 'UTF-8'),
                        'is_break' => true,
                        'is_trial' => false,
                        'technical' => $this->technicalValues($item, true),
                    ]);

                    continue;
                }

                $hasProduct = true;
                $number++;
                if (is_numeric($item->actual_meter)) {
                    $totalActualMeter += (float) $item->actual_meter;
                    $hasActualMeter = true;
                }
                $master = $itemMasters->get((string) $item->id_barang);
                $foamCode = $item->foam_code ?: $master?->foam_code;
                $warehouseSize = $foamCode ? $foamRolls->get($foamCode)?->size_foam : null;
                $sizeFoam = $isTrial
                    ? (string) ($item->size_foam ?? '')
                    : $this->sizeFoam($warehouseSize, $foamCode, $master?->foam_width);
                if (! $isTrial && $sizeFoam === '') {
                    $missingSizes[] = $foamCode ?: (string) ($item->id_barang ?: '(tanpa ID)');
                }
                $remark = $this->remarkWithRepair($item->remark, $item->repair_remark);

                $rows->push([
                    'no' => $number,
                    'start' => $this->time($item->start_time),
                    'finish' => $this->time($item->finish_time),
                    'id' => $isTrial ? 'TRIAL' : (string) ($item->id_barang ?? ''),
                    'setting' => $isTrial
                        ? 'TRIAL'
                        : (filled($item->no_setting) ? (string) $item->no_setting : ''),
                    'customer' => $isTrial ? (string) ($item->customer ?? '') : $this->upper($item->customer),
                    'fabric' => $isTrial ? (string) ($item->fabric ?? '') : $this->upper($item->fabric),
                    'color' => $isTrial ? (string) ($item->color ?? '') : $this->upper($item->color),
                    'ft' => $this->ft($item->ft),
                    'foam' => $this->foam($isTrial ? $item->foam : ($master?->foam ?? $item->foam)),
                    'size_foam' => $sizeFoam,
                    'tricot' => $this->formatTricot($master, $item->tricot, $isTrial),
                    'meter' => $item->meter,
                    'roll' => $item->roll,
                    'act' => $this->formatActual($item->actual_meter),
                    'remark' => $remark,
                    'is_break' => false,
                    'is_trial' => $isTrial,
                    'technical' => $this->technicalValues($item, false),
                ]);
            }

            $blankRowFields = [
                'start', 'finish', 'id', 'setting', 'customer', 'fabric', 'color',
                'ft', 'foam', 'size_foam', 'tricot', 'meter', 'roll', 'act', 'remark',
            ];
            while ($rows->isNotEmpty()
                && collect($rows->last())->only($blankRowFields)->every(
                    fn ($value): bool => blank($value),
                )) {
                $rows->pop();
            }

            $productRows = $header->items->filter(
                fn ($item): bool => $item->row_type !== 'break',
            );
            $regularRows = $productRows->filter(
                fn ($item): bool => ($item->production_type ?? 'regular') === 'regular',
            );
            $trialRows = $productRows->filter(
                fn ($item): bool => $item->production_type === 'trial',
            );
            $date = CarbonImmutable::parse($header->schedule_date, 'Asia/Jakarta')
                ->timezone('Asia/Jakarta')
                ->locale('id');
            $revision = (int) $header->revisi;
            $productionCode = (string) $header->prod_id;

            return [
                'header' => $header,
                'production_code' => $productionCode,
                'join_wip_code' => ScheduleCode::isProduction($productionCode)
                    ? ScheduleCode::toJoinWip($productionCode)
                    : '',
                'rows' => $rows,
                'weekday' => mb_strtoupper($date->translatedFormat('l'), 'UTF-8'),
                'date' => mb_strtoupper($date->translatedFormat('d F Y'), 'UTF-8'),
                'date_label' => 'HARI / TANGGAL : '.$date->translatedFormat('l / d F Y'),
                'shift' => $this->shift($header->shift),
                'revision' => $revision,
                'revisions' => range(0, max(0, $revision)),
                'revision_html' => 'REVISI '.implode(' ', array_map(
                    static fn (int $number): string => $number === $revision
                        ? '<span class="revision-active">'.$number.'</span>'
                        : (string) $number,
                    range(0, max(0, $revision)),
                )),
                'regular_meter' => (float) $regularRows->sum('meter'),
                'regular_roll' => (int) $regularRows->sum('roll'),
                'trial_meter' => (float) $trialRows->sum('meter'),
                'trial_roll' => (int) $trialRows->sum('roll'),
                'total_meter' => (float) $productRows->sum('meter'),
                'total_roll' => (int) $productRows->sum('roll'),
                'total_actual_meter' => $hasActualMeter ? round($totalActualMeter, 2) : null,
                'total_actual' => $hasActualMeter ? $this->formatActual($totalActualMeter) : '',
            ];
        });

        if ($missingSizes !== []) {
            Log::warning('Schedule Produksi print rows have no foam size source.', [
                'foam_codes_or_item_ids' => array_values(array_unique($missingSizes)),
            ]);
        }

        return $formatted;
    }

    public function sizeFoam(mixed $warehouseSize, ?string $foamCode, mixed $foamWidth): string
    {
        $fromWarehouse = $this->dimensions($warehouseSize);
        if ($fromWarehouse !== null) {
            return $fromWarehouse;
        }

        if ($foamCode && preg_match('/^.+?(\d{2,3})(\d{4})(\d+(?:\.\d+)?)$/', $foamCode, $matches)) {
            return $this->formatDimensions((float) $matches[1], (float) $matches[2], $matches[3]);
        }

        if (is_numeric($foamWidth) && (float) $foamWidth > 0) {
            return $this->number((float) $foamWidth).' MM';
        }

        return '';
    }

    public function latestWarehouseFoamRolls(Collection $foamCodes): Collection
    {
        $foamCodes = $foamCodes->filter()->unique()->values();
        if ($foamCodes->isEmpty()) {
            return collect();
        }

        return WarehouseFoam::query()
            ->whereIn('foam_code', $foamCodes)
            ->orderByDesc('received_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'foam_code', 'size_foam'])
            ->groupBy('foam_code')
            ->map(fn (Collection $rolls) => $rolls->first());
    }

    private function dimensions(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match(
            '/^\s*(\d+(?:\.\d+)?)\s*[xX×]\s*(\d+(?:\.\d+)?)\s*[xX×]\s*(\d+(?:\.\d+)?)(?:\s*MM)?\s*$/i',
            $value,
            $matches,
        )) {
            return null;
        }

        return $this->formatDimensions((float) $matches[1], (float) $matches[2], $matches[3]);
    }

    private function formatDimensions(float $length, float $width, string $thickness): string
    {
        $lengthMm = $length >= 1000 ? $length : $length * 1000;
        $hasDecimal = str_contains($thickness, '.');
        $thickness = $this->number((float) $thickness);
        if ($hasDecimal && ! str_contains($thickness, '.')) {
            $thickness .= '.0';
        }
        [$whole, $fraction] = array_pad(explode('.', $thickness, 2), 2, null);
        $thickness = str_pad($whole, 2, '0', STR_PAD_LEFT).($fraction === null ? '' : '.'.$fraction);

        return $this->number($lengthMm).'X'.$this->number($width).'X'.$thickness.' MM';
    }

    public function formatTricot(?ItemMaster $master, ?string $tricot, bool $isTrial = false): string
    {
        if ($isTrial) {
            return $tricot ?? '';
        }

        if (filled($master?->tricot_label)) {
            return $this->upper((string) $master->tricot_label);
        }

        $backing = (string) ($master?->backing ?? $tricot ?? '');
        $scrimWidth = (string) ($master?->scrim_width ?? '');
        $widthCm = is_numeric($scrimWidth) ? $this->number((float) $scrimWidth / 10) : '';

        return $this->upper('TRICOT '.$backing.' 60" WIDTH '.$widthCm);
    }

    private function technicalValues(object $item, bool $isBreak): array
    {
        return [
            'type' => $isBreak ? 'Break' : (string) ($item->production_type ?? 'regular'),
            'id' => $isBreak ? '' : (string) ($item->id_barang ?? ''),
            'setting' => $isBreak ? '' : (string) ($item->no_setting ?? ''),
            'customer' => $isBreak ? '' : (string) ($item->customer ?? ''),
            'model' => $isBreak ? '' : (string) ($item->model ?? ''),
            'fabric_code' => $isBreak ? '' : (string) ($item->fabric_code ?? ''),
            'fabric' => $isBreak ? '' : (string) ($item->fabric ?? ''),
            'color' => $isBreak ? '' : (string) ($item->color ?? ''),
            'ft' => $isBreak ? '' : (string) ($item->ft ?? ''),
            'foam' => $isBreak ? '' : (string) ($item->foam ?? ''),
            'wip_code' => $isBreak ? '' : (string) ($item->wip_code ?? ''),
            'size_foam' => $isBreak ? '' : (string) ($item->size_foam ?? ''),
            'tricot' => $isBreak ? '' : (string) ($item->tricot ?? ''),
            'foam_code' => $isBreak ? '' : (string) ($item->foam_code ?? ''),
            'foam_alt' => $isBreak ? '' : (string) ($item->foam_alt ?? ''),
            'scrim_code' => $isBreak ? '' : (string) ($item->scrim_code ?? ''),
            'qty_roll' => $isBreak ? '' : $item->qty_roll,
            'speed' => $isBreak ? '' : $item->speed,
            'meter' => $isBreak ? '' : $item->meter,
            'roll' => $isBreak ? '' : $item->roll,
            'actual_meter' => $isBreak ? '' : $item->actual_meter,
            'actual_roll' => $isBreak ? '' : $item->actual_roll,
            'remark' => $isBreak
                ? (string) ($item->break_label ?? '')
                : $this->remarkWithRepair($item->remark, $item->repair_remark),
            'product_uid' => $isBreak ? '' : (string) ($item->product_uid ?? ''),
            'potongan' => $isBreak ? '' : ($item->getAttribute('display_continuation') ? 'LANJUTAN' : ''),
            'join_wip_id' => $isBreak ? null : $item->joinWip?->id,
            'is_break' => $isBreak,
            'is_trial' => ! $isBreak && $item->production_type === 'trial',
        ];
    }

    private function upper(mixed $value): string
    {
        return mb_strtoupper((string) ($value ?? ''), 'UTF-8');
    }

    private function foam(mixed $value): string
    {
        return $this->upper(str_replace(['-', '_'], ' ', (string) ($value ?? '')));
    }

    private function ft(mixed $value): string
    {
        return $value === null || $value === '' ? '' : (string) $value;
    }

    public function formatActual(mixed $value): string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return '';
        }

        $meter = (float) $value;

        return abs($meter - round($meter)) < 0.00001
            ? (string) (int) round($meter)
            : number_format($meter, 1, '.', '');
    }

    private function remarkWithRepair(mixed $remark, mixed $repairRemark): string
    {
        $remark = trim((string) ($remark ?? ''));
        $repairRemark = trim((string) ($repairRemark ?? ''));

        return $repairRemark === '' ? $remark : trim($remark.' · '.$repairRemark, ' ·');
    }

    private function time(mixed $value): string
    {
        return $value ? substr((string) $value, 0, 5) : '';
    }

    private function shift(string $shift): string
    {
        $value = preg_replace('/^\s*shift\s*/i', '', trim($shift)) ?? trim($shift);

        return 'SHIFT '.$value;
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.') ?: '0';
    }
}
