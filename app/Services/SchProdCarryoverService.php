<?php

namespace App\Services;

use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Support\JoinFabricScanType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SchProdCarryoverService
{
    public function preview(SchProdHeader $destination): array
    {
        $sourceDate = $destination->schedule_date->copy()->subDay()->toDateString();
        $sourceHeader = SchProdHeader::query()
            ->whereDate('schedule_date', $sourceDate)
            ->where('shift', $destination->shift)
            ->whereNull('archived_at')
            ->whereHas('products')
            ->orderByDesc('id')
            ->first();

        if (! $sourceHeader) {
            return [
                'source_schedule' => null,
                'items' => [],
                'warnings' => [],
            ];
        }

        $alreadyCarried = $destination->products()
            ->whereNotNull('carryover_source_product_uid')
            ->pluck('carryover_source_product_uid')
            ->flip();
        $items = [];
        $warnings = [];
        $sourceRows = $sourceHeader->products()->orderBy('no_urut')->get();

        foreach ($sourceRows->groupBy(
            fn (SchProd $product): string => (string) ($product->product_uid ?: 'row-'.$product->getKey()),
        ) as $rows) {
            /** @var SchProd $source */
            $source = $rows->first();
            if (! $source->product_uid) {
                $warnings[] = "Item {$source->id_barang} tidak memiliki identitas produk yang stabil dan tidak dapat dibawa otomatis.";
                continue;
            }
            if ($alreadyCarried->has($source->product_uid)) {
                continue;
            }
            if ($source->production_type === 'trial') {
                $warnings[] = "Item trial {$source->no_setting} tidak dapat dihitung otomatis dan perlu ditambahkan manual.";
                continue;
            }

            $plannedRoll = (int) $rows->sum('roll');
            $plannedMeter = (float) $rows->sum('meter');
            if (
                blank($source->no_setting)
                || ! is_numeric($source->qty_roll)
                || (float) $source->qty_roll <= 0
                || ! is_numeric($source->speed)
                || (float) $source->speed <= 0
            ) {
                $warnings[] = "Item {$source->id_barang} menggunakan waktu manual dan perlu ditambahkan atau diperiksa manual.";
                continue;
            }
            $actual = $this->productionActuals($rows);
            $remainingRoll = max(0, $plannedRoll - $actual['roll']);
            if ($remainingRoll === 0) {
                continue;
            }

            $remainingMeter = max(0, $plannedMeter - $actual['meter']);
            $meterEstimated = false;
            if ($plannedMeter <= 0) {
                $warnings[] = "Item {$source->id_barang} masih memiliki sisa roll, tetapi jumlah meter rencananya kosong.";
                continue;
            }
            if (($actual['roll'] > 0 && $actual['meter'] <= 0) || $remainingMeter <= 0) {
                $remainingMeter = max(1, (int) round($plannedMeter * $remainingRoll / max($plannedRoll, 1)));
                $meterEstimated = true;
            } else {
                $remainingMeter = (int) round($remainingMeter);
            }

            $items[] = [
                'production_type' => $source->production_type ?: 'regular',
                'id_barang' => $source->production_type === 'trial' ? 'TRIAL' : $source->id_barang,
                'no_setting' => $source->no_setting,
                'customer' => $source->customer,
                'model' => $source->model,
                'fabric_code' => $source->fabric_code,
                'fabric' => $source->fabric,
                'color' => $source->color,
                'ft' => $source->ft,
                'foam' => $source->foam,
                'size_foam' => $source->size_foam,
                'tricot' => $source->tricot,
                'wip_code' => $source->wip_code,
                'foam_code' => $source->foam_code,
                'foam_alt' => $source->foam_alt,
                'scrim_code' => $source->scrim_code,
                'qty_roll' => $source->qty_roll,
                'speed' => $source->speed,
                'meter' => $remainingMeter,
                'roll' => $remainingRoll,
                'preparation_menit' => 0,
                'process_minutes' => null,
                'start_time' => null,
                'finish_time' => null,
                'remark' => $source->remark,
                'is_urgent' => false,
                'has_history' => false,
                'product_uid' => '',
                'source_product_uid' => '',
                'product_group' => 'carryover-'.$source->product_uid,
                'carryover_source_prod_id' => $sourceHeader->prod_id,
                'carryover_source_product_uid' => $source->product_uid,
                'carryover_source_planned_roll' => $plannedRoll,
                'carryover_source_actual_roll' => $actual['roll'],
                'carryover_source_planned_meter' => $plannedMeter,
                'carryover_source_actual_meter' => $actual['meter'],
                'carryover_meter_estimated' => $meterEstimated,
            ];
        }

        return [
            'source_schedule' => [
                'prod_id' => $sourceHeader->prod_id,
                'schedule_date' => $sourceHeader->schedule_date->toDateString(),
                'shift' => $sourceHeader->shift,
            ],
            'items' => $items,
            'warnings' => $warnings,
        ];
    }

    public function productionActuals(Collection $rows): array
    {
        /** @var SchProd|null $first */
        $first = $rows->first();
        if (! $first) {
            return ['roll' => 0, 'meter' => 0.0];
        }

        if (! Schema::hasTable('join_fabric_scans')) {
            return [
                'roll' => (int) $rows->max('fabric_actual_roll'),
                'meter' => (float) $rows->max('fabric_actual_meter'),
            ];
        }

        $query = DB::table('join_fabric_scans');
        if (Schema::hasColumn('join_fabric_scans', 'product_uid') && $first->product_uid) {
            $query->where('product_uid', $first->product_uid);
        } else {
            $query->whereIn('sch_prod_id', $rows->modelKeys());
        }
        if (Schema::hasColumn('join_fabric_scans', 'canceled_at')) {
            $query->whereNull('canceled_at');
        }
        if (Schema::hasColumn('join_fabric_scans', 'deleted_at')) {
            $query->whereNull('deleted_at');
        }
        if (Schema::hasColumn('join_fabric_scans', 'scan_type')) {
            $query->where(
                'scan_type',
                $first->production_type === 'trial'
                    ? JoinFabricScanType::MANUAL
                    : JoinFabricScanType::REGULAR,
            );
        } elseif (Schema::hasColumn('join_fabric_scans', 'remark')) {
            $query->where(function ($query): void {
                $query->whereNull('remark')->orWhere('remark', '!=', 'repair');
            });
        }

        $actuals = $query->selectRaw('COUNT(*) as roll, COALESCE(SUM(qty_fabric), 0) as meter')->first();

        return [
            'roll' => (int) ($actuals->roll ?? 0),
            'meter' => (float) ($actuals->meter ?? 0),
        ];
    }
}
