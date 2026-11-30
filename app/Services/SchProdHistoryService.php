<?php

namespace App\Services;

use App\Models\SchJoinWip;
use App\Models\SchProd;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SchProdHistoryService
{
    public function summary(SchProd $product): array
    {
        $productIds = $this->productRows($product)->modelKeys();
        $uid = $product->product_uid;
        $wipRows = $this->joinWipRows($productIds, $uid);
        $wipIds = $wipRows->modelKeys();

        $scans = Schema::hasTable('join_fabric_scans')
            ? $this->queryByUidOrIds('join_fabric_scans', $uid, $productIds)->get()
            : collect();
        $entriesQuery = Schema::hasTable('join_wip_entries')
            ? $this->queryByUidOrIds('join_wip_entries', $uid, $wipIds, 'sch_join_wip_id')
            : null;
        $entries = $entriesQuery?->get() ?? collect();
        $activeEntries = $entries->whereNull('canceled_at');
        $activeScans = $scans->whereNull('canceled_at');
        $productionScans = $activeScans->reject(fn (object $scan): bool => (
            ($scan->remark ?? null) === 'repair' || ($scan->scan_type ?? null) === 'repair'
        ));

        $joinWipActualMeter = max(
            (float) $activeEntries->sum('actual_meter'),
            (float) $wipRows->max('actual_meter'),
        );
        $joinWipActualRoll = (int) $wipRows->sum('actual_roll');
        $fabricActualMeter = (float) $productionScans->sum(fn (object $scan): float => (float) $scan->qty_fabric);
        $fabricActualRoll = $productionScans->count();
        $activityCount = $this->countOtherActivities($uid, $productIds, $wipIds);
        $historyCount = $activeScans->count() + $activeEntries->count() + $activityCount;

        if ($historyCount === 0 && (
            $joinWipActualMeter > 0
            || $joinWipActualRoll > 0
            || $wipRows->contains(fn (SchJoinWip $row): bool => (float) $row->actual_meter > 0 || (int) $row->actual_roll > 0)
        )) {
            $historyCount = 1;
        }

        return [
            'history_count' => $historyCount,
            'scan_count' => $activeScans->count(),
            'active_scan_count' => $fabricActualRoll,
            'used_roll' => max($fabricActualRoll, $joinWipActualRoll),
            'used_meter' => max($joinWipActualMeter, $fabricActualMeter),
            'has_history' => $historyCount > 0,
            'product_ids' => $productIds,
        ];
    }

    public function snapshot(SchProd $product): array
    {
        return [
            'production_type' => $product->production_type ?: 'regular',
            'id_barang' => $product->id_barang,
            'no_setting' => $product->no_setting,
            'customer' => $product->customer,
            'model' => $product->model,
            'fabric_code' => $product->fabric_code,
            'fabric' => $product->fabric,
            'color' => $product->color,
            'ft' => $product->ft,
            'foam' => $product->foam,
            'size_foam' => $product->size_foam,
            'tricot' => $product->tricot,
            'wip_code' => $product->wip_code,
            'foam_code' => $product->foam_code,
            'foam_alt' => $product->foam_alt,
            'scrim_code' => $product->scrim_code,
            'qty_roll' => $product->qty_roll,
            'speed' => $product->speed,
        ];
    }

    private function productRows(SchProd $product): EloquentCollection
    {
        if ($product->product_uid && Schema::hasColumn('sch_prods', 'product_uid')) {
            return SchProd::query()->where('product_uid', $product->product_uid)->get(['id']);
        }

        return SchProd::query()->whereKey($product->getKey())->get(['id']);
    }

    private function joinWipRows(array $productIds, ?string $uid): EloquentCollection
    {
        if (! Schema::hasTable('sch_join_wips')) {
            return new EloquentCollection();
        }

        if ($uid && Schema::hasColumn('sch_join_wips', 'product_uid')) {
            return SchJoinWip::query()->where('product_uid', $uid)->get();
        }

        return SchJoinWip::query()->whereIn('sch_prod_id', $productIds)->get();
    }

    private function queryByUidOrIds(string $table, ?string $uid, array $ids, string $idColumn = 'sch_prod_id'): Builder
    {
        $query = DB::table($table);
        if ($table === 'join_fabric_scans' && Schema::hasColumn($table, 'deleted_at')) {
            $query->whereNull('deleted_at');
        }
        if ($uid && Schema::hasColumn($table, 'product_uid')) {
            return $query->where('product_uid', $uid);
        }

        return $query->whereIn($idColumn, $ids);
    }

    private function countOtherActivities(?string $uid, array $productIds, array $wipIds): int
    {
        $count = 0;
        foreach (['join_wip_activities', 'join_wip_scans', 'join_fabric_activities'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $query = DB::table($table);
            if (Schema::hasColumn($table, 'canceled_at')) {
                $query->whereNull('canceled_at');
            }
            if (Schema::hasColumn($table, 'deleted_at')) {
                $query->whereNull('deleted_at');
            }
            if ($uid && Schema::hasColumn($table, 'product_uid')) {
                $count += $query->where('product_uid', $uid)->count();
                continue;
            }

            $query->where(function ($query) use ($table, $productIds, $wipIds): void {
                if (Schema::hasColumn($table, 'sch_prod_id')) {
                    $query->orWhereIn('sch_prod_id', $productIds);
                }
                foreach (['sch_join_wip_id', 'schedule_join_wip_id'] as $column) {
                    if (Schema::hasColumn($table, $column)) {
                        $query->orWhereIn($column, $wipIds);
                    }
                }
            });
            $count += $query->count();
        }

        return $count;
    }
}
