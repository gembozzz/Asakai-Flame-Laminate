<?php

namespace App\Services;

use App\Models\WarehouseFinishGood;
use App\Support\JoinFabricScanType;
use Illuminate\Database\Eloquent\Builder;

class FinishGoodReportData
{
    public function query(array $filters = []): Builder
    {
        return WarehouseFinishGood::query()
            ->withCount(['movements as repair_count' => fn (Builder $query): Builder => $query
                ->where('type', \App\Models\FinishGoodMovement::TYPE_REPAIR)
                ->whereNull('voided_at')])
            ->where(function (Builder $query): void {
                $query->whereNull('warehouse_finish_goods.join_fabric_id')
                    ->orWhereHas('joinFabricScan', fn (Builder $scan): Builder => $scan
                        ->whereIn('scan_type', [
                            JoinFabricScanType::REGULAR,
                            JoinFabricScanType::MANUAL,
                        ])
                        ->countedAsFinishedGood());
            })
            ->when(isset($filters['start_date']), fn (Builder $query) => $query->whereDate('production_date', '>=', $filters['start_date']))
            ->when(isset($filters['end_date']), fn (Builder $query) => $query->whereDate('production_date', '<=', $filters['end_date']))
            ->when(isset($filters['customer']), fn (Builder $query) => $query->where('customer', $filters['customer']))
            ->when(isset($filters['fabric']), fn (Builder $query) => $query->where('fabric', $filters['fabric']))
            ->when(isset($filters['color']), fn (Builder $query) => $query->where('color', $filters['color']))
            ->when(isset($filters['quality_status']), fn (Builder $query) => $query->where('quality_status', $filters['quality_status']))
            ->when(isset($filters['source_type']), fn (Builder $query) => $query->where('source_type', $filters['source_type']))
            ->when(isset($filters['stock_status']), function (Builder $query) use ($filters): void {
                match ($filters['stock_status']) {
                    'tersedia' => $query->whereColumn('qty_remaining', '>=', 'qty_initial')->where('qty_remaining', '>', 0),
                    'sebagian' => $query->where('qty_remaining', '>', 0)->whereColumn('qty_remaining', '<', 'qty_initial'),
                    'habis' => $query->where('qty_remaining', '<=', 0),
                    default => null,
                };
            })
            ->when(isset($filters['search']), function (Builder $query) use ($filters): void {
                $search = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['search']).'%';
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('fg_code', 'like', $search)
                        ->orWhere('fabric', 'like', $search)
                        ->orWhere('color', 'like', $search)
                        ->orWhere('lot_fabric', 'like', $search)
                        ->orWhere('no_id', 'like', $search);
                });
            })
            ->orderByDesc('production_date')
            ->orderByDesc('id');
    }

    public function map(WarehouseFinishGood $finishGood): array
    {
        return [
            'fg_code' => $finishGood->fg_code,
            'production_date' => $finishGood->production_date?->format('d/m/Y') ?? '',
            'production_date_value' => $finishGood->production_date?->toDateString() ?? '',
            'shift' => $finishGood->shift ?? '',
            'customer' => $finishGood->customer ?? '',
            'fabric' => $finishGood->fabric ?? '',
            'color' => $finishGood->color ?? '',
            'ft' => $finishGood->ft ?? '',
            'size_foam' => $finishGood->size_foam ?? '',
            'lot_fabric' => $finishGood->lot_fabric,
            'qty_initial' => (float) $finishGood->qty_initial,
            'qty_remaining' => (float) $finishGood->qty_remaining,
            'stock_status' => $finishGood->stockStatus(),
            'quality_status' => $finishGood->quality_status,
            'source_type' => $finishGood->source_type,
            'location' => $finishGood->location ?? '',
            'id' => $finishGood->getKey(),
            'repair_count' => (int) ($finishGood->repair_count ?? 0),
            'sch_prod_id' => $finishGood->sch_prod_id,
            'no_id' => $finishGood->no_id,
            'no_setting' => $finishGood->no_setting,
            'foam_code' => $finishGood->foam_code,
            'tricot' => $finishGood->tricot,
            'wip_code' => $finishGood->wip_code,
            'lot_foaming' => $finishGood->lot_foaming,
            'notes' => $finishGood->notes,
        ];
    }
}
