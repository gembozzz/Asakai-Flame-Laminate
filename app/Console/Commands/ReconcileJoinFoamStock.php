<?php

namespace App\Console\Commands;

use App\Models\JoinFoamScan;
use App\Models\WarehouseFoam;
use App\Services\WarehouseFoamStockService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReconcileJoinFoamStock extends Command
{
    protected $signature = 'warehouse:reconcile-join-foam {--dry-run : Tampilkan hasil simulasi tanpa mengubah data}';

    protected $description = 'Hubungkan scan Join Foam lama dengan roll dan movement Warehouse Foam';

    public function handle(WarehouseFoamStockService $stockService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $scanIds = JoinFoamScan::query()
            ->whereNull('warehouse_foam_movement_id')
            ->orderBy('id')
            ->pluck('id');
        $rolls = [];
        $successes = [];
        $notFound = [];
        $exceeded = [];

        foreach ($scanIds as $scanId) {
            if ($dryRun) {
                $scan = JoinFoamScan::query()->find($scanId);
                if (! $scan) {
                    continue;
                }

                $result = $this->resolveScan($scan, $stockService, $rolls, false);
            } else {
                $result = DB::transaction(function () use ($scanId, $stockService, &$rolls): string {
                    $scan = JoinFoamScan::query()
                        ->whereNull('warehouse_foam_movement_id')
                        ->lockForUpdate()
                        ->find($scanId);
                    if (! $scan) {
                        return 'skipped';
                    }

                    return $this->resolveScan($scan, $stockService, $rolls, true);
                }, attempts: 3);
            }

            if ($result === 'success') {
                $successes[] = $this->barcodeFor($scanId);
            } elseif ($result === 'exceeded') {
                $exceeded[] = $this->barcodeFor($scanId);
            } elseif ($result === 'not_found') {
                $notFound[] = $this->barcodeFor($scanId);
            }
        }

        $this->info(($dryRun ? 'Dry-run selesai.' : 'Rekonsiliasi selesai.')
            .' Berhasil: '.count($successes)
            .' | Roll tidak ditemukan: '.count($notFound)
            .' | Aktual melebihi qty sisa: '.count($exceeded));
        $this->writeBarcodeList('Berhasil', $successes);
        $this->writeBarcodeList('Roll tidak ditemukan / format tidak valid', $notFound);
        $this->writeBarcodeList('Aktual melebihi qty sisa', $exceeded);

        return self::SUCCESS;
    }

    /**
     * @param array<int, float> $simulatedRemaining
     */
    private function resolveScan(
        JoinFoamScan $scan,
        WarehouseFoamStockService $stockService,
        array &$simulatedRemaining,
        bool $persist,
    ): string {
        $segments = explode('|', (string) $scan->barcode_raw);
        if (count($segments) !== 8 || ! is_numeric($scan->aktual) || (float) $scan->aktual <= 0) {
            return 'not_found';
        }

        $matchingRolls = $stockService->matchingRollsForBarcode(
            (string) $scan->barcode_raw,
            $segments,
            $persist,
        );
        if ($matchingRolls->count() !== 1) {
            return 'not_found';
        }

        /** @var WarehouseFoam $roll */
        $roll = $matchingRolls->first();
        $remaining = $persist
            ? (float) $roll->qty_remaining
            : ($simulatedRemaining[$roll->id] ?? (float) $roll->qty_remaining);
        $quantity = (float) $scan->aktual;
        $quantityInput = rtrim(rtrim((string) $scan->aktual, '0'), '.');
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $quantityInput)) {
            return 'not_found';
        }
        if ($roll->status !== WarehouseFoam::STATUS_IN_STOCK || $remaining <= 0) {
            return $quantity > $remaining ? 'exceeded' : 'not_found';
        }
        if ($quantity > $remaining) {
            return 'exceeded';
        }

        if ($persist) {
            try {
                $movement = $stockService->consume(
                    $roll->id,
                    $quantityInput,
                    $scan,
                    $scan->scanned_by,
                    'Rekonsiliasi scan Join Foam lama.',
                );
            } catch (ValidationException $exception) {
                $message = mb_strtolower((string) collect($exception->errors())->flatten()->first());

                return str_contains($message, 'melebihi') ? 'exceeded' : 'not_found';
            }

            DB::table('join_foam_scans')
                ->where('id', $scan->getKey())
                ->whereNull('warehouse_foam_movement_id')
                ->update([
                    'warehouse_foam_id' => $roll->id,
                    'warehouse_foam_movement_id' => $movement->id,
                ]);
        }

        if (! $persist) {
            $simulatedRemaining[$roll->id] = round($remaining - $quantity, 2);
        }

        return 'success';
    }

    private function barcodeFor(int $scanId): string
    {
        return (string) JoinFoamScan::query()->whereKey($scanId)->value('barcode_raw');
    }

    /**
     * @param array<int, string> $barcodes
     */
    private function writeBarcodeList(string $label, array $barcodes): void
    {
        $this->line($label.':');
        if ($barcodes === []) {
            $this->line('  -');

            return;
        }

        foreach ($barcodes as $barcode) {
            $this->line('  '.$barcode);
        }
    }
}
