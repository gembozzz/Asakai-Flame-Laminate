<?php

namespace Database\Seeders;

use App\Models\FabricReceiving;
use App\Models\ItemMaster;
use App\Models\WarehouseFabric;
use App\Models\WarehouseFabricMovement;
use App\Services\FabricReceivingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FabricReceivingTestDataSeeder extends Seeder
{
    private const ROLLS_PER_SPECIFICATION = 8;

    public function run(): void
    {
        $itemMasters = ItemMaster::query()
            ->whereNotNull('fabric_code')
            ->whereRaw("TRIM(fabric_code) <> ''")
            ->orderBy('fabric_code')
            ->orderBy('fabric')
            ->orderBy('color')
            ->get(['fabric_code', 'fabric', 'color', 'qty_roll']);
        $incompleteRows = $itemMasters
            ->filter(fn (ItemMaster $item): bool => ! filled($item->fabric) || ! filled($item->color))
            ->count();

        $groups = $itemMasters
            ->filter(fn (ItemMaster $item): bool => filled($item->fabric) && filled($item->color))
            ->groupBy(fn (ItemMaster $item): string => $this->specificationKey(
                (string) $item->fabric_code,
                (string) $item->fabric,
                (string) $item->color,
            ))
            ->map(fn (Collection $items): array => [
                'item' => $items->first(),
                'qty_rolls' => $this->validQtyRolls($items),
            ])
            ->sortKeys();
        $missingQuantitySpecifications = $groups->filter(fn (array $specification): bool => $specification['qty_rolls']->isEmpty())->count();
        $specifications = $groups->reject(fn (array $specification): bool => $specification['qty_rolls']->isEmpty());

        if ($specifications->isEmpty()) {
            throw new RuntimeException('Item Master belum memiliki spesifikasi fabric lengkap dengan Qty/Roll yang valid.');
        }

        $existingCounts = FabricReceiving::query()
            ->get(['fabric_code', 'fabric', 'color'])
            ->groupBy(fn (FabricReceiving $receiving): string => $this->specificationKey(
                $receiving->fabric_code,
                $receiving->fabric,
                $receiving->color,
            ))
            ->map(fn (Collection $receivings): int => $receivings->count());

        $created = 0;
        DB::transaction(function () use ($specifications, $existingCounts, &$created): void {
            foreach ($specifications as $key => $specification) {
                /** @var ItemMaster $item */
                $item = $specification['item'];
                /** @var Collection<int, string> $qtyRolls */
                $qtyRolls = $specification['qty_rolls'];
                $currentCount = (int) ($existingCounts[$key] ?? 0);
                $lotProduction = $this->lotProduction($key);

                for ($rollNumber = $currentCount + 1; $rollNumber <= self::ROLLS_PER_SPECIFICATION; $rollNumber++) {
                    $qty = $qtyRolls[($rollNumber - 1) % $qtyRolls->count()];
                    $data = [
                        'fabric_code' => trim((string) $item->fabric_code),
                        'fabric' => trim((string) $item->fabric),
                        'color' => trim((string) $item->color),
                        'lot_production' => $lotProduction,
                        'roll_no' => sprintf('R%02d', $rollNumber),
                        'qty' => $qty,
                    ];

                    $receiving = FabricReceiving::query()
                        ->where('lot_production', $lotProduction)
                        ->where('roll_no', $data['roll_no'])
                        ->first();
                    if ($receiving) {
                        $receivingMatches = $this->specificationKey(
                            $receiving->fabric_code,
                            $receiving->fabric,
                            $receiving->color,
                        ) === $key
                            && abs((float) $receiving->qty - (float) $qty) < 0.000001;
                        $warehouseRoll = WarehouseFabric::query()
                            ->where('fabric_receiving_id', $receiving->id)
                            ->first();
                        $warehouseMatches = $warehouseRoll
                            && $this->specificationKey(
                                $warehouseRoll->fabric_code,
                                $warehouseRoll->fabric,
                                $warehouseRoll->color,
                            ) === $key
                            && abs((float) $warehouseRoll->qty - (float) $qty) < 0.000001;
                        $hasInboundMovement = $warehouseRoll && WarehouseFabricMovement::query()
                            ->where('warehouse_fabric_id', $warehouseRoll->id)
                            ->where('type', WarehouseFabricMovement::TYPE_IN)
                            ->where('qty', $qty)
                            ->where('qty_before', 0)
                            ->where('qty_after', $qty)
                            ->exists();
                        if (! $receivingMatches || ! $warehouseMatches || ! $hasInboundMovement) {
                            throw new RuntimeException(
                                "Fabric receiving {$lotProduction}/{$data['roll_no']} tidak cocok dengan spesifikasi atau histori warehouse.",
                            );
                        }

                        continue;
                    }

                    app(FabricReceivingService::class)->receive($data, null);
                    $created++;
                }
            }

            $receivings = FabricReceiving::query()->get(['fabric_code', 'fabric', 'color']);
            foreach ($specifications as $key => $specification) {
                $count = $receivings->filter(fn (FabricReceiving $receiving): bool => $this->specificationKey(
                    $receiving->fabric_code,
                    $receiving->fabric,
                    $receiving->color,
                ) === $key)->count();
                if ($count < self::ROLLS_PER_SPECIFICATION) {
                    throw new RuntimeException("Spesifikasi fabric {$key} belum mencapai delapan roll receiving.");
                }
            }
        });

        $multipleQtySpecifications = $specifications
            ->filter(fn (array $specification): bool => $specification['qty_rolls']->count() > 1)
            ->count();
        $existing = ($specifications->count() * self::ROLLS_PER_SPECIFICATION) - $created;
        $this->command?->info(sprintf(
            'Fabric receiving: %d kombinasi spesifikasi Item Master, %d roll baru, %d sudah tersedia; %d kombinasi memiliki beberapa nilai Qty/Roll valid, %d baris master tidak lengkap, dan %d kombinasi tanpa Qty/Roll valid dilewati.',
            $specifications->count(),
            $created,
            $existing,
            $multipleQtySpecifications,
            $incompleteRows,
            $missingQuantitySpecifications,
        ));
    }

    private function specificationKey(string $code, string $fabric, string $color): string
    {
        return json_encode([
            mb_strtoupper(trim($code)),
            mb_strtoupper(trim($fabric)),
            mb_strtoupper(trim($color)),
        ], JSON_THROW_ON_ERROR);
    }

    private function validQtyRolls(Collection $items): Collection
    {
        return $items->pluck('qty_roll')
            ->filter(function (mixed $quantity): bool {
                if (! is_numeric($quantity)) {
                    return false;
                }

                $value = (float) $quantity;

                return is_finite($value)
                    && $value > 0
                    && $value <= 99999999.99
                    && abs($value - round($value, 2)) < 0.000001;
            })
            ->map(fn (mixed $quantity): string => number_format((float) $quantity, 2, '.', ''))
            ->unique()
            ->sortBy(fn (string $quantity): float => (float) $quantity)
            ->values();
    }

    private function lotProduction(string $specificationKey): string
    {
        return 'FB'.strtoupper(substr(hash('sha256', $specificationKey), 0, 10));
    }
}
