<?php

namespace App\Services;

use App\Models\FoamReceiving;
use App\Models\ItemMaster;
use App\Models\WarehouseFoam;
use App\ValueObjects\FoamReceivingBarcode;
use Illuminate\Support\Facades\DB;

class FoamReceivingService
{
    public function receive(
        FoamReceivingBarcode $barcode,
        ItemMaster $itemMaster,
        ?int $userId,
    ): FoamReceiving {
        return DB::transaction(function () use ($barcode, $itemMaster, $userId): FoamReceiving {
            $receivedAt = now();
            $receivingDate = $receivedAt->copy()->timezone('Asia/Jakarta')->toDateString();
            $receiving = FoamReceiving::query()->create([
                'barcode_raw' => $barcode->raw,
                'foam_code' => $barcode->foamCode,
                'lot_looper' => $barcode->lotLooper,
                'type_foam' => trim((string) $itemMaster->foam),
                'roll' => 1,
                'qty_foam' => $barcode->quantity,
                'size_foam' => $barcode->sizeFoam,
                'lot_foaming' => $barcode->lotFoaming,
                'receiving_date' => $receivingDate,
                'received_by' => $userId,
                'received_at' => $receivedAt,
            ]);

            $warehouseFoam = new WarehouseFoam([
                'foam_receiving_id' => $receiving->id,
                'foam_code' => $receiving->foam_code,
                'lot_looper' => $receiving->lot_looper,
                'lot_foaming' => $receiving->lot_foaming,
                'type_foam' => $receiving->type_foam,
                'size_foam' => $receiving->size_foam,
                'qty' => $receiving->qty_foam,
                'received_at' => $receiving->received_at,
                'created_by' => $userId,
            ]);
            $warehouseFoam->setRemainingQuantity($receiving->qty_foam);
            $warehouseFoam->save();
            app(WarehouseFoamStockService::class)->recordInbound($warehouseFoam, $userId);

            return $receiving;
        });
    }
}
