<?php

namespace Database\Seeders;

use App\Models\FoamReceiving;
use App\Models\ItemMaster;
use App\Models\WarehouseFoam;
use App\Models\WarehouseFoamMovement;
use App\Services\FoamReceivingService;
use App\ValueObjects\FoamReceivingBarcode;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class FoamReceivingTestDataSeeder extends Seeder
{
    private const ROLLS_PER_TYPE = 4;

    public function run(): void
    {
        $masterGroups = ItemMaster::query()
            ->whereNotNull('foam_code')
            ->whereNotNull('foam')
            ->orderBy('foam_code')
            ->orderBy('id_barang')
            ->get()
            ->filter(fn (ItemMaster $item): bool => filled($item->foam_code) && filled($item->foam))
            ->groupBy(fn (ItemMaster $item): string => mb_strtoupper(trim((string) $item->foam_code)));

        $validSpecifications = [];
        $invalidSpecifications = [];
        foreach ($masterGroups->values() as $index => $items) {
            /** @var ItemMaster $item */
            $item = $items->first();
            $lotLooper = sprintf('GR%08d', 80000000 + ($index * self::ROLLS_PER_TYPE) + 1);
            $lotFoaming = now('Asia/Jakarta')->format('dmy').'0900';

            try {
                $barcode = FoamReceivingBarcode::forItemMaster($item, $lotLooper, $lotFoaming);
                $barcode->matchingItemMaster($items);
            } catch (ValidationException $exception) {
                $invalidSpecifications[] = sprintf(
                    '%s (%s): %s',
                    $item->id_barang,
                    $item->foam_code,
                    collect($exception->errors())->flatten()->first(),
                );
                continue;
            }

            $foamCode = mb_strtoupper(trim((string) $item->foam_code));
            $validSpecifications[$foamCode] = [$item, $items];
        }

        if ($validSpecifications === []) {
            throw new RuntimeException('Tidak ada spesifikasi foam Item Master yang valid untuk membuat data receiving.');
        }
        ksort($validSpecifications);

        $receivingCounts = FoamReceiving::query()
            ->selectRaw('UPPER(TRIM(foam_code)) as normalized_foam_code, COUNT(*) as aggregate')
            ->groupByRaw('UPPER(TRIM(foam_code))')
            ->get()
            ->mapWithKeys(fn ($row): array => [$row->normalized_foam_code => (int) $row->aggregate]);

        $created = 0;
        $existing = 0;
        DB::transaction(function () use (
            $validSpecifications,
            $receivingCounts,
            &$created,
            &$existing,
        ): void {
            foreach (array_values($validSpecifications) as $foamIndex => [$item, $items]) {
                $foamCode = mb_strtoupper(trim((string) $item->foam_code));
                $currentCount = (int) ($receivingCounts[$foamCode] ?? 0);
                for ($slot = $currentCount + 1; $slot <= self::ROLLS_PER_TYPE; $slot++) {
                    $sequence = ($foamIndex * self::ROLLS_PER_TYPE) + $slot;
                    $lotLooper = sprintf('GR%08d', 80000000 + $sequence);
                    $lotFoaming = now('Asia/Jakarta')
                        ->copy()
                        ->setTime(9, 0)
                        ->addMinutes($sequence - 1)
                        ->format('dmyHi');
                    $barcode = FoamReceivingBarcode::forItemMaster(
                        $item,
                        $lotLooper,
                        $lotFoaming,
                    );
                    $barcode->matchingItemMaster($items);

                    $receiving = FoamReceiving::query()
                        ->where('barcode_raw', $barcode->raw)
                        ->first();
                    if ($receiving) {
                        $warehouseFoam = WarehouseFoam::query()
                            ->where('foam_receiving_id', $receiving->id)
                            ->first();
                        $hasInboundMovement = $warehouseFoam
                            && WarehouseFoamMovement::query()
                                ->where('warehouse_foam_id', $warehouseFoam->id)
                                ->where('type', WarehouseFoamMovement::TYPE_IN)
                                ->exists();
                        if (! $warehouseFoam || ! $hasInboundMovement) {
                            throw new RuntimeException("Data receiving {$barcode->raw} belum memiliki stok warehouse dan histori inbound lengkap.");
                        }

                        $existing++;
                        continue;
                    }

                    app(FoamReceivingService::class)->receive($barcode, $item, null);
                    $created++;
                }
            }

            foreach (array_keys($validSpecifications) as $foamCode) {
                $count = FoamReceiving::query()
                    ->whereRaw('UPPER(TRIM(foam_code)) = ?', [$foamCode])
                    ->count();
                if ($count < self::ROLLS_PER_TYPE) {
                    throw new RuntimeException("Foam code {$foamCode} belum mencapai empat barcode receiving.");
                }
            }
        });

        $this->command?->info(sprintf(
            'Data receiving foam: %d foam code valid, %d roll baru, %d barcode sudah tersedia; target minimal %d roll per foam code.',
            count($validSpecifications),
            $created,
            $existing,
            self::ROLLS_PER_TYPE,
        ));
        foreach ($invalidSpecifications as $invalidSpecification) {
            $this->command?->warn('Item Master dilewati karena spesifikasinya tidak konsisten: '.$invalidSpecification);
        }
    }
}
