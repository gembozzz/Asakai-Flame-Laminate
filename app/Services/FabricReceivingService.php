<?php

namespace App\Services;

use App\Models\FabricReceiving;
use App\Models\WarehouseFabric;
use Illuminate\Support\Facades\DB;

class FabricReceivingService
{
    public function receive(array $data, ?int $userId): FabricReceiving
    {
        return DB::transaction(function () use ($data, $userId): FabricReceiving {
            $receiving = FabricReceiving::query()->create([
                'fabric_code' => $data['fabric_code'],
                'fabric' => $data['fabric'],
                'color' => $data['color'],
                'lot_production' => $data['lot_production'],
                'roll_no' => $data['roll_no'],
                'qty' => $data['qty'],
                'created_by' => $userId,
            ]);

            $roll = WarehouseFabric::query()->create([
                'fabric_receiving_id' => $receiving->id,
                'fabric_code' => $receiving->fabric_code,
                'fabric' => $receiving->fabric,
                'color' => $receiving->color,
                'lot_production' => $receiving->lot_production,
                'roll_no' => $receiving->roll_no,
                'qty' => $receiving->qty,
                'qty_remaining' => $receiving->qty,
                'location' => null,
                'received_at' => $receiving->created_at,
                'created_by' => $userId,
            ]);
            app(WarehouseFabricStockService::class)->recordInbound($roll, $userId);

            return $receiving;
        });
    }
}
