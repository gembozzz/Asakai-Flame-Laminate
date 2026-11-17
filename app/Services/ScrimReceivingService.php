<?php

namespace App\Services;

use App\Models\ScrimReceiving;
use App\Models\WarehouseScrim;
use Illuminate\Support\Facades\DB;

class ScrimReceivingService
{
    public function receive(array $data, ?int $userId): ScrimReceiving
    {
        return DB::transaction(function () use ($data, $userId): ScrimReceiving {
            $receiving = ScrimReceiving::query()->create([
                'scrim_code' => $data['scrim_code'],
                'scrim_type' => $data['scrim_type'],
                'scrim_width' => $data['scrim_width'],
                'lot_production' => $data['lot_production'],
                'roll_no' => $data['roll_no'],
                'qty' => $data['qty'],
                'created_by' => $userId,
            ]);

            $roll = WarehouseScrim::query()->create([
                'scrim_receiving_id' => $receiving->id,
                'scrim_code' => $receiving->scrim_code,
                'scrim_type' => $receiving->scrim_type,
                'scrim_width' => $receiving->scrim_width,
                'lot_production' => $receiving->lot_production,
                'roll_no' => $receiving->roll_no,
                'qty' => $receiving->qty,
                'qty_remaining' => $receiving->qty,
                'location' => null,
                'received_at' => $receiving->created_at,
                'created_by' => $userId,
            ]);
            app(WarehouseScrimStockService::class)->recordInbound($roll, $userId);

            return $receiving;
        });
    }
}
