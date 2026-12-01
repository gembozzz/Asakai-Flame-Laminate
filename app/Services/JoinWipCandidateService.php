<?php

namespace App\Services;

use App\Models\ItemMaster;
use App\Models\SchJoinWip;
use App\Models\SchWip;
use App\Models\WarehouseWip;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class JoinWipCandidateService
{
    public const REASON_PLAN = 'plan';
    public const REASON_SPECIFICATION = 'spesifikasi_sama';
    public const REASON_FOAM_ALT = 'foam_alt';

    public function rolls(SchJoinWip $scheduleRow): Collection
    {
        $planCode = $this->normalizeCode($scheduleRow->wip_code);
        $rolls = WarehouseWip::query()
            ->where('status', WarehouseWip::STATUS_IN_STOCK)
            ->where('qty_remaining', '>', 0)
            ->orderBy('produced_at')
            ->orderBy('id')
            ->get();

        $itemMasters = $this->itemMastersForRow($scheduleRow);
        $intersectedFoamAltCodes = $this->intersectedFoamAltCodes($itemMasters);
        $stockedCodes = $rolls
            ->pluck('wip_code')
            ->map(fn ($code): string => $this->normalizeCode($code))
            ->filter()
            ->unique()
            ->values();

        $stockCandidates = $rolls->map(function (WarehouseWip $roll) use (
            $scheduleRow,
            $planCode,
            $intersectedFoamAltCodes,
        ): ?array {
            $candidateCode = $this->normalizeCode($roll->wip_code);
            if ($candidateCode === '') {
                return null;
            }
            $candidateFoamCode = $this->normalizeCode($this->foamCodeForRoll($roll));

            if ($candidateCode === $planCode) {
                $reason = self::REASON_PLAN;
                $rank = 0;
            } elseif ($this->matchesSpecification($scheduleRow, $roll)) {
                $reason = self::REASON_SPECIFICATION;
                $rank = 1;
            } elseif (
                $intersectedFoamAltCodes !== null
                && in_array($candidateFoamCode, $intersectedFoamAltCodes, true)
                && $this->matchesScrimForFoamAlt($scheduleRow, $roll)
            ) {
                $reason = self::REASON_FOAM_ALT;
                $rank = 2;
            } else {
                return null;
            }

            return [
                'id' => (int) $roll->id,
                'wip_code' => trim((string) $roll->wip_code),
                'foam_code' => $this->foamCodeForRoll($roll),
                'lot_production' => trim((string) $roll->lot_production),
                'roll_no' => (int) $roll->roll_no,
                'qty_remaining' => (float) $roll->qty_remaining,
                'reason' => $reason,
                'reason_label' => $this->reasonLabel($reason),
                'rank' => $rank,
                'requires_auto_stock' => false,
                'is_unstocked' => 0,
                'sort_produced_at' => $roll->produced_at?->timestamp ?? 0,
            ];
        })->filter();

        $stockCandidates = $stockCandidates
            ->groupBy(fn (array $candidate): string => $this->normalizeCode($candidate['wip_code']))
            ->map(function (Collection $group): array {
                $group = $group->sortBy([
                    ['rank', 'asc'],
                    ['sort_produced_at', 'asc'],
                    ['id', 'asc'],
                ])->values();
                $first = $group->first();
                $stockRolls = $group->map(fn (array $roll): array => [
                    'lot_production' => $roll['lot_production'],
                    'roll_no' => $roll['roll_no'],
                    'qty_remaining' => $roll['qty_remaining'],
                ])->all();

                return [
                    ...$first,
                    'id' => null,
                    'lot_production' => $group->count() === 1 ? $first['lot_production'] : null,
                    'roll_no' => $group->count() === 1 ? $first['roll_no'] : null,
                    'qty_remaining' => round((float) $group->sum('qty_remaining'), 2),
                    'stock_roll_count' => $group->count(),
                    'stock_rolls' => $stockRolls,
                    'stock_wip_ids' => $group->pluck('id')->map(fn ($id): int => (int) $id)->all(),
                    'sort_produced_at' => $group->min('sort_produced_at'),
                ];
            })
            ->values();

        return $stockCandidates
            ->concat($this->unstockedCandidates($scheduleRow, $intersectedFoamAltCodes, $stockedCodes))
            ->sortBy([
                ['rank', 'asc'],
                ['is_unstocked', 'asc'],
                ['sort_produced_at', 'asc'],
                ['id', 'asc'],
            ])
            ->values();
    }

    public function resolveSelected(
        SchJoinWip $scheduleRow,
        ?int $warehouseWipId,
        ?string $selectedWipCode,
    ): array
    {
        $normalizedCode = $this->normalizeCode($selectedWipCode);
        $candidate = $this->rolls($scheduleRow)->first(function (array $roll) use (
            $warehouseWipId,
            $normalizedCode,
        ): bool {
            if ($warehouseWipId !== null) {
                return in_array($warehouseWipId, $roll['stock_wip_ids'], true)
                    && ($normalizedCode === '' || $this->normalizeCode($roll['wip_code']) === $normalizedCode);
            }

            return $normalizedCode !== ''
                && $this->normalizeCode($roll['wip_code']) === $normalizedCode;
        });
        if (! $candidate) {
            throw ValidationException::withMessages([
                'warehouse_wip_id' => 'WIP tidak sesuai spesifikasi / bukan foam alt untuk item ini.',
            ]);
        }

        return [
            'wip_code' => $candidate['wip_code'],
            'reason' => $candidate['reason'],
            'requires_auto_stock' => $candidate['requires_auto_stock'],
            'warehouse_wip_ids' => $warehouseWipId !== null
                ? [$warehouseWipId]
                : $candidate['stock_wip_ids'],
        ];
    }

    public function reasonLabel(?string $reason): ?string
    {
        return match ($reason) {
            self::REASON_PLAN => 'Plan',
            self::REASON_SPECIFICATION => 'Spesifikasi sama',
            self::REASON_FOAM_ALT => 'Foam alt',
            default => null,
        };
    }

    private function itemMastersForRow(SchJoinWip $scheduleRow): Collection
    {
        $sourceIds = $scheduleRow->getAttribute('presentation_source_ids');
        $sourceRows = is_array($sourceIds) && $sourceIds !== []
            ? SchJoinWip::query()->with('productionRow')->whereIn('id', $sourceIds)->get()
            : collect([$scheduleRow->loadMissing('productionRow')]);

        if (! is_array($sourceIds) || $sourceIds === []) {
            $scheduleRow->loadMissing('productionRow.header');
            $header = $scheduleRow->productionRow?->header;
            if ($header) {
                $sourceRows = SchJoinWip::query()
                    ->with('productionRow')
                    ->whereHas('productionRow', fn ($query) => $query->where('schprod_id', $header->prod_id))
                    ->whereDate('tanggal', $scheduleRow->tanggal?->toDateString())
                    ->whereRaw('LOWER(TRIM(shift)) = ?', [mb_strtolower(trim((string) $scheduleRow->shift))])
                    ->whereRaw('LOWER(TRIM(wip_code)) = ?', [mb_strtolower(trim((string) $scheduleRow->wip_code))])
                    ->get();
            }
        }

        if (! Schema::hasTable('item_masters')) {
            return collect();
        }

        $ids = $sourceRows
            ->map(fn (SchJoinWip $row): ?string => $row->productionRow?->id_barang)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        $itemMasters = ItemMaster::query()->whereIn('id_barang', $ids)->get();

        return $itemMasters->count() === $ids->count()
            ? $itemMasters
            : collect();
    }

    private function intersectedFoamAltCodes(Collection $itemMasters): ?array
    {
        if ($itemMasters->isEmpty()) {
            return null;
        }

        $sets = $itemMasters->map(function (ItemMaster $item): array {
            return $this->parseCodeList($item->foam_alt);
        });

        if ($sets->contains(fn (array $codes): bool => $codes === [])) {
            return [];
        }

        $intersection = $sets->first();
        foreach ($sets->skip(1) as $codes) {
            $intersection = array_values(array_intersect($intersection, $codes));
        }

        return array_values(array_unique($intersection));
    }

    private function unstockedCandidates(
        SchJoinWip $scheduleRow,
        ?array $intersectedFoamAltCodes,
        Collection $stockedCodes,
    ): Collection {
        if (! config('warehouse.allow_auto_warehouse_on_scan', true)) {
            return collect();
        }

        $definitions = collect([[
            'wip_code' => $scheduleRow->wip_code,
            'foam_code' => $scheduleRow->foam_code,
            'type_foam' => $scheduleRow->type_foam,
            'width' => $scheduleRow->width,
            'thickness' => $scheduleRow->thickness,
            'scrim' => $scheduleRow->scrim,
        ]]);

        if (Schema::hasTable('sch_wips')) {
            $definitions = $definitions->concat(
                SchWip::query()
                    ->whereNotNull('wip_code')
                    ->whereRaw("LOWER(TRIM(COALESCE(scrim, ''))) = ?", [
                        mb_strtolower(trim((string) $scheduleRow->scrim)),
                    ])
                    ->orderByDesc('id')
                    ->get(['wip_code', 'foam_code', 'type_foam', 'width', 'thickness', 'scrim'])
                    ->map(fn (SchWip $item): array => [
                        'wip_code' => $item->wip_code,
                        'foam_code' => $item->foam_code,
                        'type_foam' => $item->type_foam,
                        'width' => $item->width,
                        'thickness' => $item->thickness,
                        'scrim' => $item->scrim,
                    ]),
            );
        }
        $definitions = $definitions->concat(
            $this->itemMasterDefinitions($scheduleRow, $intersectedFoamAltCodes),
        );

        return $definitions
            ->map(function (array $definition) use ($scheduleRow, $intersectedFoamAltCodes): ?array {
                $wipCode = trim((string) ($definition['wip_code'] ?? ''));
                if ($wipCode === '') {
                    return null;
                }

                if ($this->normalizeCode($wipCode) === $this->normalizeCode($scheduleRow->wip_code)) {
                    $reason = self::REASON_PLAN;
                    $rank = 0;
                } elseif ($this->matchesSpecificationValues($scheduleRow, $definition)) {
                    $reason = self::REASON_SPECIFICATION;
                    $rank = 1;
                } elseif (
                    $intersectedFoamAltCodes !== null
                    && in_array($this->normalizeCode($definition['foam_code'] ?? null), $intersectedFoamAltCodes, true)
                    && $this->sameText($scheduleRow->scrim, $definition['scrim'] ?? null)
                ) {
                    $reason = self::REASON_FOAM_ALT;
                    $rank = 2;
                } else {
                    return null;
                }

                return [
                    'id' => null,
                    'wip_code' => $wipCode,
                    'foam_code' => $definition['foam_code'] ? trim((string) $definition['foam_code']) : null,
                    'lot_production' => null,
                    'roll_no' => null,
                    'qty_remaining' => 0.0,
                    'stock_roll_count' => 0,
                    'stock_rolls' => [],
                    'stock_wip_ids' => [],
                    'reason' => $reason,
                    'reason_label' => $this->reasonLabel($reason),
                    'rank' => $rank,
                    'requires_auto_stock' => true,
                    'is_unstocked' => 1,
                    'sort_produced_at' => PHP_INT_MAX,
                ];
            })
            ->filter()
            ->groupBy(fn (array $candidate): string => $this->normalizeCode($candidate['wip_code']))
            ->map(fn (Collection $candidates): array => $candidates->sortBy('rank')->first())
            ->reject(fn (array $candidate): bool => $stockedCodes->contains(
                $this->normalizeCode($candidate['wip_code']),
            ))
            ->values();
    }

    private function itemMasterDefinitions(SchJoinWip $scheduleRow, ?array $foamAltCodes): Collection
    {
        if (! Schema::hasTable('item_masters')) {
            return collect();
        }

        $query = ItemMaster::query()
            ->whereNotNull('wip_code')
            ->whereNotNull('foam_code')
            ->whereRaw("LOWER(TRIM(COALESCE(backing, ''))) = ?", [
                mb_strtolower(trim((string) $scheduleRow->scrim)),
            ])
            ->where(function ($query) use ($scheduleRow, $foamAltCodes): void {
                $query->whereRaw("LOWER(TRIM(COALESCE(foam, ''))) = ?", [
                    mb_strtolower(trim((string) $scheduleRow->type_foam)),
                ]);

                if ($foamAltCodes !== null && $foamAltCodes !== []) {
                    $placeholders = implode(', ', array_fill(0, count($foamAltCodes), '?'));
                    $query->orWhereRaw("UPPER(TRIM(foam_code)) IN ({$placeholders})", $foamAltCodes);
                }
            });

        return $query
            ->get(['wip_code', 'foam_code', 'foam', 'foam_width', 'backing'])
            ->map(fn (ItemMaster $item): array => [
                'wip_code' => $item->wip_code,
                ...$this->specificationForItemMaster($item),
            ]);
    }

    private function parseCodeList(?string $value): array
    {
        if (trim((string) $value) === '') {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn (string $code): string => $this->normalizeCode($code),
            preg_split('/[;,|\\n]+/', (string) $value) ?: [],
        ))));
    }

    private function matchesSpecification(SchJoinWip $plan, WarehouseWip $roll): bool
    {
        return $this->matchesSpecificationValues($plan, $this->specificationForRoll($roll));
    }

    private function matchesSpecificationValues(SchJoinWip $plan, array $candidate): bool
    {
        return $this->sameText($plan->type_foam, $candidate['type_foam'])
            && $this->sameNumber($plan->thickness, $candidate['thickness'])
            && $this->sameText($plan->scrim, $candidate['scrim']);
    }

    private function matchesScrimForFoamAlt(SchJoinWip $plan, WarehouseWip $roll): bool
    {
        $candidate = $this->specificationForRoll($roll);

        return $this->sameText($plan->scrim, $candidate['scrim']);
    }

    private function specificationForRoll(WarehouseWip $roll): array
    {
        if (Schema::hasTable('sch_wips') && $roll->scheduleItem) {
            $item = $roll->scheduleItem;

            return [
                'foam_code' => $item->foam_code,
                'type_foam' => $item->type_foam,
                'width' => $item->width,
                'thickness' => $item->thickness,
                'scrim' => $item->scrim,
            ];
        }

        if (! Schema::hasTable('sch_wips')) {
            return [
                'foam_code' => null,
                'type_foam' => null,
                'width' => null,
                'thickness' => null,
                'scrim' => null,
            ];
        }

        $scheduled = SchWip::query()
            ->whereRaw('LOWER(TRIM(wip_code)) = ?', [$this->normalizeCode($roll->wip_code)])
            ->orderByDesc('id')
            ->first();

        if ($scheduled) {
            return [
                'foam_code' => $scheduled->foam_code,
                'type_foam' => $scheduled->type_foam,
                'width' => $scheduled->width,
                'thickness' => $scheduled->thickness,
                'scrim' => $scheduled->scrim,
            ];
        }

        if (Schema::hasTable('item_masters')) {
            $itemMaster = ItemMaster::query()
                ->whereRaw('UPPER(TRIM(wip_code)) = ?', [$this->normalizeCode($roll->wip_code)])
                ->orderBy('id_barang')
                ->first();

            if ($itemMaster) {
                return $this->specificationForItemMaster($itemMaster);
            }
        }

        return [
            'foam_code' => null,
            'type_foam' => null,
            'width' => null,
            'thickness' => null,
            'scrim' => null,
        ];
    }

    private function specificationForItemMaster(ItemMaster $item): array
    {
        $thickness = null;
        if (preg_match('/^[A-Z0-9]+?(\d{3})(\d{4})(\d+(?:\.\d+)?)$/i', trim((string) $item->foam_code), $matches)) {
            $thickness = $matches[3];
        }

        return [
            'foam_code' => $item->foam_code,
            'type_foam' => $item->foam,
            'width' => $item->foam_width,
            'thickness' => $thickness,
            'scrim' => $item->backing,
        ];
    }

    private function foamCodeForRoll(WarehouseWip $roll): ?string
    {
        $specification = $this->specificationForRoll($roll);

        return $specification['foam_code'] ? trim((string) $specification['foam_code']) : null;
    }

    private function normalizeCode(?string $value): string
    {
        return mb_strtoupper(trim((string) $value));
    }

    private function sameText(mixed $left, mixed $right): bool
    {
        return $this->normalizeCode((string) $left) === $this->normalizeCode((string) $right);
    }

    private function sameNumber(mixed $left, mixed $right): bool
    {
        if (! is_numeric($left) || ! is_numeric($right)) {
            return false;
        }

        return abs((float) $left - (float) $right) < 0.000001;
    }

}
