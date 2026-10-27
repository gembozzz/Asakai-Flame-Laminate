<?php

namespace App\Services;

use App\Models\JoinFabricScan;
use App\Models\SchProdHeader;
use Illuminate\Support\Collection;

class JoinFabricSlotBuilder
{
    /**
     * @return array{items: array<int, array<string, mixed>>, summary: array{product_count: int, actual_roll: int, target_roll: int, actual_meter: float}}
     */
    public function build(SchProdHeader $header): array
    {
        $products = $header->products()
            ->orderBy('no_urut')
            ->get()
            ->groupBy(fn ($product): string => (string) ($product->product_uid ?: 'row-'.$product->getKey()))
            ->map(function (Collection $rows): \App\Models\SchProd {
                $product = clone $rows->first();
                $product->setAttribute('roll', $rows->sum('roll'));

                return $product;
            })
            ->values();

        $items = [];
        $summary = [
            'product_count' => $products->count(),
            'actual_roll' => 0,
            'target_roll' => 0,
            'actual_meter' => 0.0,
        ];

        foreach ($products as $product) {
            $totalSlots = max((int) $product->roll, 0);
            $scanQuery = JoinFabricScan::query()
                ->whereNull('canceled_at')
                ->with(['user', 'warehouseFabric'])
                ->orderBy('slot_no');
            $scans = $product->product_uid
                ? $scanQuery->where('product_uid', $product->product_uid)->get()
                : $scanQuery->where('sch_prod_id', $product->getKey())->get();
            $scansBySlot = $scans->keyBy('slot_no');
            $actualRolls = $scansBySlot->count();
            $actualMeter = (float) $scansBySlot->sum(fn ($scan): float => (float) $scan->qty_fabric);
            $status = $totalSlots > 0 && $actualRolls >= $totalSlots ? 'Selesai' : 'Belum mulai';

            for ($slotNo = 1; $slotNo <= $totalSlots; $slotNo++) {
                $scan = $scansBySlot->get($slotNo);
                $snapshot = $scan?->product_snapshot ?? [];
                $items[] = [
                    'row_key' => ($product->product_uid ?: $product->getKey()).'_'.$slotNo,
                    'id' => $product->getKey(),
                    'product_id' => $product->getKey(),
                    'product_uid' => $product->product_uid,
                    'no_urut' => $product->no_urut,
                    'slot_no' => $slotNo,
                    'scan_id' => $scan?->getKey(),
                    'warehouse_fabric_id' => $scan?->warehouse_fabric_id,
                    'id_barang' => $snapshot['id_barang'] ?? $product->id_barang,
                    'customer' => $snapshot['customer'] ?? $product->customer,
                    'fabric_code' => $snapshot['fabric_code'] ?? $product->fabric_code,
                    'fabric' => $snapshot['fabric'] ?? $product->fabric,
                    'color' => $snapshot['color'] ?? $product->color,
                    'ft' => $snapshot['ft'] ?? $product->ft,
                    'foam' => $snapshot['foam'] ?? $product->foam,
                    'size_foam' => $snapshot['size_foam'] ?? $product->size_foam,
                    'scrim' => ($snapshot['tricot'] ?? null) ?: ($snapshot['scrim_code'] ?? $product->scrim_code),
                    'wip_code' => $snapshot['wip_code'] ?? $product->wip_code,
                    'foam_code' => $snapshot['foam_code'] ?? $product->foam_code,
                    'scrim_code' => $snapshot['scrim_code'] ?? $product->scrim_code,
                    'scanned_at' => $scan?->scanned_at?->format('H:i:s'),
                    'lot_fabric' => $scan?->lot_fabric,
                    'qty_fabric' => $scan ? (float) $scan->qty_fabric : null,
                    'product_actual_roll' => $actualRolls,
                    'product_actual_meter' => round($actualMeter, 2),
                    'product_target_roll' => $totalSlots,
                    'status' => $status,
                    'filled' => $scan !== null,
                ];
            }

            $summary['actual_roll'] += $actualRolls;
            $summary['target_roll'] += $totalSlots;
            $summary['actual_meter'] += $actualMeter;
        }

        $summary['actual_meter'] = round($summary['actual_meter'], 2);

        return [
            'items' => $items,
            'summary' => $summary,
        ];
    }
}
