<?php

namespace App\Services;

use App\Models\FinishGoodMovement;
use App\Models\WarehouseFinishGood;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class FinishGoodSummaryData
{
    public function build(array $filters): array
    {
        $rolls = app(FinishGoodReportData::class)->query($filters)
            ->where(function (Builder $query): void {
                $query->whereNull('warehouse_finish_goods.join_fabric_id')
                    ->orWhereHas('joinFabricScan', fn (Builder $scan): Builder => $scan
                        ->whereIn('scan_type', [
                            \App\Support\JoinFabricScanType::REGULAR,
                            \App\Support\JoinFabricScanType::MANUAL,
                        ])
                        ->countedAsFinishedGood());
            })
            ->get();
        $movementQuery = $this->filteredMovements($filters);

        $available = $rolls->filter(
            fn (WarehouseFinishGood $roll): bool => $roll->quality_status === WarehouseFinishGood::QUALITY_OK
                && (float) $roll->qty_remaining > 0,
        );
        $problem = $rolls->whereIn('quality_status', ['hold', 'repair', 'ng']);
        $today = Carbon::today('Asia/Jakarta')->toDateString();
        $todayFilters = $filters;
        unset($todayFilters['start_date'], $todayFilters['end_date']);
        $todayMovements = $this->filteredMovements($todayFilters)
            ->whereDate('finish_good_movements.created_at', $today)
            ->get(['finish_good_movements.type', 'finish_good_movements.qty']);
        $periodMovements = (clone $movementQuery)->get(['type', 'qty', 'created_at']);

        $incoming = $periodMovements->where('type', FinishGoodMovement::TYPE_RECEIPT);
        $outgoing = $periodMovements->where('type', FinishGoodMovement::TYPE_SHIPMENT);
        $todayIncoming = $todayMovements->where('type', FinishGoodMovement::TYPE_RECEIPT);
        $todayOutgoing = $todayMovements->where('type', FinishGoodMovement::TYPE_SHIPMENT);

        $daily = $periodMovements->groupBy(
            fn (FinishGoodMovement $movement): string => $movement->created_at->timezone('Asia/Jakarta')->toDateString(),
        )->map(fn ($items, string $date): array => [
            'date' => $date,
            'incoming' => (float) $items->where('type', FinishGoodMovement::TYPE_RECEIPT)->sum(fn ($movement) => (float) $movement->qty),
            'outgoing' => (float) $items->where('type', FinishGoodMovement::TYPE_SHIPMENT)->sum(fn ($movement) => abs((float) $movement->qty)),
        ])->sortKeys()->values();

        $perCustomer = $rolls->filter(fn (WarehouseFinishGood $roll): bool => (float) $roll->qty_remaining > 0)
            ->groupBy(fn (WarehouseFinishGood $roll): string => $roll->customer ?: '(Tanpa customer)')
            ->map(fn ($items, string $customer): array => [
                'customer' => $customer,
                'rolls' => $items->count(),
                'qty' => (float) $items->sum(fn (WarehouseFinishGood $roll): float => (float) $roll->qty_remaining),
            ])->sortBy('customer')->values();

        $perFabricColor = $rolls->filter(fn (WarehouseFinishGood $roll): bool => (float) $roll->qty_remaining > 0)
            ->groupBy(fn (WarehouseFinishGood $roll): string => ($roll->fabric ?: '(Tanpa fabric)').'|'.($roll->color ?: '(Tanpa color)'))
            ->map(function ($items): array {
                $first = $items->first();

                return [
                    'fabric' => $first->fabric ?: '(Tanpa fabric)',
                    'color' => $first->color ?: '(Tanpa color)',
                    'rolls' => $items->count(),
                    'qty' => (float) $items->sum(fn (WarehouseFinishGood $roll): float => (float) $roll->qty_remaining),
                ];
            })->sortBy(fn (array $row): string => $row['fabric'].'|'.$row['color'])->values();

        $perAge = collect([
            '0-7 hari' => [0, 7],
            '8-30 hari' => [8, 30],
            '31-90 hari' => [31, 90],
            '>90 hari' => [91, null],
        ])->map(function (array $range, string $label) use ($rolls): array {
            $items = $rolls->filter(function (WarehouseFinishGood $roll) use ($range): bool {
                if ((float) $roll->qty_remaining <= 0) {
                    return false;
                }
                $age = max(0, $roll->production_date->diffInDays(Carbon::today('Asia/Jakarta'), false));

                return $age >= $range[0] && ($range[1] === null || $age <= $range[1]);
            });

            return [
                'age' => $label,
                'rolls' => $items->count(),
                'qty' => (float) $items->sum(fn (WarehouseFinishGood $roll): float => (float) $roll->qty_remaining),
            ];
        })->values();

        $perQuality = $rolls->groupBy('quality_status')->map(fn ($items, string $quality): array => [
            'quality_status' => $quality,
            'rolls' => $items->count(),
            'qty' => (float) $items->sum(fn (WarehouseFinishGood $roll): float => (float) $roll->qty_remaining),
        ])->values();

        return [
            'cards' => [
                'available_rolls' => $available->count(),
                'available_qty' => (float) $available->sum(fn (WarehouseFinishGood $roll): float => (float) $roll->qty_remaining),
                'problem_rolls' => $problem->count(),
                'problem_qty' => (float) $problem->sum(fn (WarehouseFinishGood $roll): float => (float) $roll->qty_remaining),
                'incoming_rolls' => $incoming->count(),
                'incoming_qty' => (float) $incoming->sum(fn (FinishGoodMovement $movement): float => (float) $movement->qty),
                'outgoing_rolls' => $outgoing->count(),
                'outgoing_qty' => (float) $outgoing->sum(fn (FinishGoodMovement $movement): float => abs((float) $movement->qty)),
                'today_incoming_rolls' => $todayIncoming->count(),
                'today_incoming_qty' => (float) $todayIncoming->sum(fn (FinishGoodMovement $movement): float => (float) $movement->qty),
                'today_outgoing_rolls' => $todayOutgoing->count(),
                'today_outgoing_qty' => (float) $todayOutgoing->sum(fn (FinishGoodMovement $movement): float => abs((float) $movement->qty)),
            ],
            'per_customer' => $perCustomer,
            'per_fabric_color' => $perFabricColor,
            'per_age' => $perAge,
            'per_quality' => $perQuality,
            'trends' => $daily,
            'customer_chart' => $perCustomer->sortByDesc('qty')->take(10)->values(),
        ];
    }

    public function filteredMovements(array $filters): Builder
    {
        return FinishGoodMovement::query()
            ->join('warehouse_finish_goods', 'warehouse_finish_goods.id', '=', 'finish_good_movements.finish_good_id')
            ->leftJoin('join_fabric_scans', 'join_fabric_scans.id', '=', 'warehouse_finish_goods.join_fabric_id')
            ->whereNull('warehouse_finish_goods.deleted_at')
            ->where(function (Builder $query): void {
                $query->whereNull('join_fabric_scans.id')
                    ->orWhere(function (Builder $query): void {
                        $query->where('join_fabric_scans.scan_type', '!=', \App\Support\JoinFabricScanType::REPAIR)
                            ->where(function (Builder $query): void {
                                $query->whereNull('join_fabric_scans.remark')
                                    ->orWhere('join_fabric_scans.remark', '!=', 'repair');
                            });
                    });
            })
            ->whereIn('finish_good_movements.type', [
                FinishGoodMovement::TYPE_RECEIPT,
                FinishGoodMovement::TYPE_SHIPMENT,
            ])
            ->when(isset($filters['start_date']), fn (Builder $query) => $query->whereDate('finish_good_movements.created_at', '>=', $filters['start_date']))
            ->when(isset($filters['end_date']), fn (Builder $query) => $query->whereDate('finish_good_movements.created_at', '<=', $filters['end_date']))
            ->when(isset($filters['customer']), fn (Builder $query) => $query->where('warehouse_finish_goods.customer', $filters['customer']))
            ->when(isset($filters['quality_status']), fn (Builder $query) => $query->where('warehouse_finish_goods.quality_status', $filters['quality_status']))
            ->when(isset($filters['source_type']), fn (Builder $query) => $query->where('warehouse_finish_goods.source_type', $filters['source_type']))
            ->select('finish_good_movements.*')
            ->orderBy('finish_good_movements.created_at');
    }
}
