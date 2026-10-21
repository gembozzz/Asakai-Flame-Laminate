<?php

namespace App\Console\Commands;

use App\Models\JoinFoamScan;
use App\Models\SchWip;
use App\Models\WarehouseScrim;
use App\Services\WarehouseScrimStockService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileScrimJoinFoam extends Command
{
    protected $signature = 'warehouse:reconcile-scrim-join-foam {--dry-run : Simulasikan perubahan tanpa mengubah data}';

    protected $description = 'Rekonsiliasi pengurangan scrim untuk scan Join Foam lama';

    public function handle(WarehouseScrimStockService $stockService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $scans = DB::table('join_foam_scans')
            ->join('sch_wips', 'sch_wips.id', '=', 'join_foam_scans.wip_schedule_item_id')
            ->whereNull('join_foam_scans.scrim_code_used')
            ->orderBy('join_foam_scans.id')
            ->get([
                'join_foam_scans.id',
                'join_foam_scans.aktual',
                'sch_wips.scrim_code',
                'sch_wips.schwip_id',
                'sch_wips.wip_code',
            ]);
        $codes = $scans->pluck('scrim_code')->map(fn ($code): string => trim((string) $code))->filter()->unique()->values();
        $simulatedRolls = $codes->isEmpty()
            ? collect()
            : WarehouseScrim::query()
                ->whereIn('scrim_code', $codes->all())
                ->where('status', WarehouseScrim::STATUS_IN_STOCK)
                ->where('qty_remaining', '>', 0)
                ->orderBy('received_at')
                ->orderBy('id')
                ->get(['id', 'scrim_code', 'lot_production', 'roll_no', 'qty', 'qty_remaining', 'received_at'])
                ->mapWithKeys(fn (WarehouseScrim $roll): array => [
                    $roll->id => [
                        'id' => $roll->id,
                        'scrim_code' => $roll->scrim_code,
                        'lot_production' => $roll->lot_production,
                        'roll_no' => $roll->roll_no,
                        'qty' => (float) $roll->qty,
                        'qty_remaining' => (float) $roll->qty_remaining,
                        'received_at' => $roll->received_at,
                    ],
                ]);

        $successCount = 0;
        $shortageCount = 0;
        $skipped = [];

        foreach ($scans as $candidate) {
            $scrimCode = trim((string) $candidate->scrim_code);
            if ($scrimCode === '') {
                $skipped[] = 'Scan #'.$candidate->id.' ('.($candidate->wip_code ?: 'WIP').'): Scrim Code kosong.';

                continue;
            }

            if ($dryRun) {
                $scan = JoinFoamScan::query()->find($candidate->id);
                if (! $scan || $scan->scrim_code_used !== null) {
                    continue;
                }
                $shortage = $this->simulateConsume($simulatedRolls, $scrimCode, (float) $candidate->aktual);
            } else {
                $shortage = DB::transaction(function () use ($candidate, $scrimCode, $stockService): float {
                    $scan = JoinFoamScan::query()->lockForUpdate()->find($candidate->id);
                    if (! $scan || $scan->scrim_code_used !== null) {
                        return -1;
                    }
                    $item = SchWip::query()->lockForUpdate()->findOrFail($scan->wip_schedule_item_id);
                    $lockedCode = trim((string) $item->scrim_code);
                    if ($lockedCode === '') {
                        return -1;
                    }

                    $result = $stockService->consumeFifo(
                        $lockedCode,
                        (float) $scan->aktual,
                        $scan,
                        (int) $scan->scanned_by,
                        note: 'Rekonsiliasi Join Foam · '.$item->schwip_id.' · '.$lockedCode,
                    );
                    DB::table('join_foam_scans')
                        ->where('id', $scan->getKey())
                        ->whereNull('scrim_code_used')
                        ->update([
                            'scrim_code_used' => $lockedCode,
                            'scrim_shortage' => $result['shortage'],
                        ]);

                    return $result['shortage'];
                }, attempts: 3);
                if ($shortage < 0) {
                    continue;
                }
            }

            $successCount++;
            if ($shortage > 0) {
                $shortageCount++;
            }
        }

        $this->info(($dryRun ? 'Dry-run selesai.' : 'Rekonsiliasi selesai.')
            .' | Berhasil: '.$successCount
            .' | Dengan shortage: '.$shortageCount
            .' | Dilewati: '.count($skipped));
        $this->line('Scan yang dilewati:');
        foreach ($skipped as $reason) {
            $this->line('  - '.$reason);
        }
        if ($skipped === []) {
            $this->line('  -');
        }

        return self::SUCCESS;
    }

    private function simulateConsume($rolls, string $scrimCode, float $quantity): float
    {
        $remainingNeed = round($quantity, 2);
        $candidates = $rolls
            ->filter(fn (array $roll): bool => $roll['scrim_code'] === $scrimCode && $roll['qty_remaining'] > 0)
            ->sort(function (array $left, array $right) use ($remainingNeed): int {
                $leftPartial = $left['qty_remaining'] < $remainingNeed ? 0 : 1;
                $rightPartial = $right['qty_remaining'] < $remainingNeed ? 0 : 1;

                return [$leftPartial, $left['received_at']->timestamp, $left['id']]
                    <=> [$rightPartial, $right['received_at']->timestamp, $right['id']];
            });

        foreach ($candidates as $id => $roll) {
            if ($remainingNeed <= 0) {
                break;
            }
            $used = min($roll['qty_remaining'], $remainingNeed);
            $roll['qty_remaining'] = round($roll['qty_remaining'] - $used, 2);
            $remainingNeed = round($remainingNeed - $used, 2);
            $rolls->put($id, $roll);
        }

        return max($remainingNeed, 0);
    }
}
