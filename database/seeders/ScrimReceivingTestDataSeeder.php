<?php

namespace Database\Seeders;

use App\Models\ItemMaster;
use App\Models\ScrimReceiving;
use App\Models\WarehouseScrim;
use App\Models\WarehouseScrimMovement;
use App\Services\ScrimReceivingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ScrimReceivingTestDataSeeder extends Seeder
{
    private const ROLLS_PER_SPECIFICATION = 8;

    private const QUANTITY_PER_ROLL = 100;

    public function run(): void
    {
        $specifications = ItemMaster::query()
            ->whereNotNull('scrim_code')
            ->whereNotNull('backing')
            ->whereNotNull('scrim_width')
            ->orderBy('scrim_code')
            ->orderBy('scrim_width')
            ->orderBy('backing')
            ->get()
            ->filter(fn (ItemMaster $item): bool => filled($item->scrim_code)
                && filled($item->backing)
                && is_numeric($item->scrim_width)
                && (float) $item->scrim_width > 0)
            ->groupBy(fn (ItemMaster $item): string => $this->specificationKey(
                (string) $item->scrim_code,
                (string) $item->backing,
                (float) $item->scrim_width,
            ))
            ->map(fn ($items): ItemMaster => $items->first())
            ->sortKeys()
            ->values();

        if ($specifications->isEmpty()) {
            throw new RuntimeException('Item Master belum memiliki spesifikasi scrim lengkap.');
        }

        $existingCounts = ScrimReceiving::query()
            ->get(['scrim_code', 'scrim_type', 'scrim_width'])
            ->groupBy(fn (ScrimReceiving $receiving): string => $this->specificationKey(
                $receiving->scrim_code,
                $receiving->scrim_type,
                (float) $receiving->scrim_width,
            ))
            ->map(fn ($receivings): int => $receivings->count());

        $created = 0;
        DB::transaction(function () use ($specifications, $existingCounts, &$created): void {
            foreach ($specifications as $item) {
                $specificationKey = $this->specificationKey(
                    (string) $item->scrim_code,
                    (string) $item->backing,
                    (float) $item->scrim_width,
                );
                $currentCount = (int) ($existingCounts[$specificationKey] ?? 0);
                $lotProduction = $this->lotProduction($specificationKey);

                for ($rollNumber = $currentCount + 1; $rollNumber <= self::ROLLS_PER_SPECIFICATION; $rollNumber++) {
                    $data = [
                        'scrim_code' => trim((string) $item->scrim_code),
                        'scrim_type' => trim((string) $item->backing),
                        'scrim_width' => number_format((float) $item->scrim_width, 2, '.', ''),
                        'lot_production' => $lotProduction,
                        'roll_no' => sprintf('R%02d', $rollNumber),
                        'qty' => self::QUANTITY_PER_ROLL,
                    ];

                    $receiving = ScrimReceiving::query()
                        ->where('lot_production', $lotProduction)
                        ->where('roll_no', $data['roll_no'])
                        ->first();
                    if ($receiving) {
                        $receivingMatches = $this->specificationKey(
                            $receiving->scrim_code,
                            $receiving->scrim_type,
                            (float) $receiving->scrim_width,
                        ) === $specificationKey
                            && abs((float) $receiving->qty - self::QUANTITY_PER_ROLL) < 0.000001;
                        $warehouseRoll = WarehouseScrim::query()
                            ->where('scrim_receiving_id', $receiving->id)
                            ->first();
                        $warehouseMatches = $warehouseRoll
                            && $this->specificationKey(
                                $warehouseRoll->scrim_code,
                                $warehouseRoll->scrim_type,
                                (float) $warehouseRoll->scrim_width,
                            ) === $specificationKey
                            && abs((float) $warehouseRoll->qty - self::QUANTITY_PER_ROLL) < 0.000001;
                        $hasInboundMovement = $warehouseRoll && WarehouseScrimMovement::query()
                                ->where('warehouse_scrim_id', $warehouseRoll->id)
                                ->where('type', WarehouseScrimMovement::TYPE_IN)
                                ->where('qty', self::QUANTITY_PER_ROLL)
                                ->where('qty_before', 0)
                                ->where('qty_after', self::QUANTITY_PER_ROLL)
                                ->exists();
                        if (! $receivingMatches || ! $warehouseMatches || ! $hasInboundMovement) {
                            throw new RuntimeException(
                                "Scrim receiving {$lotProduction}/{$data['roll_no']} tidak cocok dengan spesifikasi atau histori warehouse.",
                            );
                        }

                        continue;
                    }

                    app(ScrimReceivingService::class)->receive($data, null);
                    $created++;
                }
            }

            $receivings = ScrimReceiving::query()->get(['scrim_code', 'scrim_type', 'scrim_width']);
            foreach ($specifications as $item) {
                $key = $this->specificationKey(
                    (string) $item->scrim_code,
                    (string) $item->backing,
                    (float) $item->scrim_width,
                );
                $count = $receivings->filter(fn (ScrimReceiving $receiving): bool => $this->specificationKey(
                    $receiving->scrim_code,
                    $receiving->scrim_type,
                    (float) $receiving->scrim_width,
                ) === $key)->count();
                if ($count < self::ROLLS_PER_SPECIFICATION) {
                    throw new RuntimeException("Spesifikasi scrim {$key} belum mencapai delapan roll receiving.");
                }
            }
        });

        $existing = ($specifications->count() * self::ROLLS_PER_SPECIFICATION) - $created;
        $this->command?->info(sprintf(
            'Scrim receiving: %d kombinasi spesifikasi Item Master, %d roll baru, %d sudah tersedia; target minimal %d roll per kombinasi.',
            $specifications->count(),
            $created,
            $existing,
            self::ROLLS_PER_SPECIFICATION,
        ));
    }

    private function specificationKey(string $code, string $type, float $width): string
    {
        return json_encode([
            mb_strtoupper(trim($code)),
            mb_strtoupper(trim($type)),
            number_format($width, 2, '.', ''),
        ], JSON_THROW_ON_ERROR);
    }

    private function lotProduction(string $specificationKey): string
    {
        return 'SC'.strtoupper(substr(hash('sha256', $specificationKey), 0, 10));
    }
}
