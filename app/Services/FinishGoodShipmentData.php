<?php

namespace App\Services;

use App\Models\FinishGoodMovement;
use Illuminate\Database\Eloquent\Builder;

class FinishGoodShipmentData
{
    public function query(array $filters = []): Builder
    {
        return FinishGoodMovement::query()
            ->where('type', FinishGoodMovement::TYPE_SHIPMENT)
            ->when(isset($filters['start_date']), fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['start_date']))
            ->when(isset($filters['end_date']), fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['end_date']))
            ->when(isset($filters['customer']), fn (Builder $query) => $query->where('customer', 'like', '%'.$filters['customer'].'%'))
            ->when(isset($filters['reference_no']), fn (Builder $query) => $query->where('reference_no', 'like', '%'.$filters['reference_no'].'%'))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function map(FinishGoodMovement $movement): array
    {
        $finishGood = $movement->finishGood;

        return [
            'reference_no' => $movement->reference_no ?? '',
            'customer' => $movement->customer ?? '',
            'shipment_date' => $movement->created_at?->timezone('Asia/Jakarta')->format('d/m/Y') ?? '',
            'fg_code' => $finishGood?->fg_code ?? '-',
            'fabric' => $finishGood?->fabric ?? '-',
            'color' => $finishGood?->color ?? '-',
            'lot_fabric' => $finishGood?->lot_fabric ?? '-',
            'qty' => abs((float) $movement->qty),
        ];
    }
}
