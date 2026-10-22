<?php

namespace App\Console\Commands;

use App\Models\JoinFoamScan;
use App\Models\SchWip;
use App\Models\WarehouseWip;
use App\Services\WarehouseWipService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BuildWipFromJoinFoam extends Command
{
    protected $signature = 'warehouse:build-wip-from-join-foam {--dry-run : Simulasikan pembentukan Warehouse WIP tanpa mengubah data}';

    protected $description = 'Bangun roll Warehouse WIP dari scan Join Foam yang belum terhubung';

    public function handle(WarehouseWipService $warehouseWipService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $scansPerRoll = $warehouseWipService->scansPerWipRoll();
        $itemIds = JoinFoamScan::query()
            ->join('sch_wips', 'sch_wips.id', '=', 'join_foam_scans.wip_schedule_item_id')
            ->where('sch_wips.wip_type', SchWip::TYPE_REGULAR)
            ->whereNull('join_foam_scans.warehouse_wip_id')
            ->distinct()
            ->orderBy('sch_wips.id')
            ->pluck('sch_wips.id');

        $formedRolls = 0;
        $pendingScans = 0;
        $skippedRows = [];

        foreach ($itemIds as $itemId) {
            if ($dryRun) {
                $item = SchWip::query()->findOrFail($itemId);
                $scans = $item->scans()->orderBy('scanned_at')->orderBy('id')->get();
                if (trim((string) $item->wip_code) === '') {
                    $skippedRows[] = "{$item->schwip_id} / baris {$item->getKey()}: WIP Code kosong";

                    continue;
                }

                $simulation = $this->simulateItem($item, $scans, $warehouseWipService, $scansPerRoll);
                $formedRolls += $simulation['formed'];
                $pendingScans += $simulation['pending'];

                continue;
            }

            $result = DB::transaction(function () use ($itemId, $warehouseWipService): array {
                $item = SchWip::query()->lockForUpdate()->findOrFail($itemId);
                if (trim((string) $item->wip_code) === '') {
                    return ['formed' => 0, 'pending' => 0, 'skipped' => true, 'label' => "{$item->schwip_id} / baris {$item->getKey()}: WIP Code kosong"];
                }

                $formed = 0;
                $scans = $item->scans()
                    ->whereNull('warehouse_wip_id')
                    ->orderBy('scanned_at')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                foreach ($scans as $scan) {
                    $result = $warehouseWipService->onScanCreated(
                        $item,
                        $scan,
                        $scan->scanned_by === null ? null : (int) $scan->scanned_by,
                    );
                    $formed += $result['rolls']->count();
                }

                return [
                    'formed' => $formed,
                    'pending' => $item->scans()->whereNull('warehouse_wip_id')->count(),
                    'skipped' => false,
                    'label' => '',
                ];
            }, attempts: 3);

            $formedRolls += $result['formed'];
            $pendingScans += $result['pending'];
            if ($result['skipped']) {
                $skippedRows[] = $result['label'];
            }
        }

        $this->info(($dryRun ? 'Dry-run selesai.' : 'Pembentukan Warehouse WIP selesai.')
            .' | Roll terbentuk: '.$formedRolls
            .' | Scan menunggu: '.$pendingScans
            .' | Baris dilewati: '.count($skippedRows));
        foreach ($skippedRows as $row) {
            $this->line('- '.$row);
        }

        return self::SUCCESS;
    }

    /**
     * @param Collection<int, JoinFoamScan> $scans
     * @return array{formed: int, pending: int}
     */
    private function simulateItem(
        SchWip $item,
        Collection $scans,
        WarehouseWipService $warehouseWipService,
        int $scansPerRoll,
    ): array {
        $waiting = collect();
        $processedScans = 0;
        $formed = 0;

        foreach ($scans as $scan) {
            $processedScans++;
            if ($scan->warehouse_wip_id === null) {
                $waiting->push($scan);
            }

            $plan = $warehouseWipService->planPendingRolls(
                $waiting,
                $processedScans,
                (int) $item->roll,
                $scansPerRoll,
            );
            $formed += count($plan['groups']);
            $waiting = $plan['waiting'];
        }

        return ['formed' => $formed, 'pending' => $waiting->count()];
    }
}
