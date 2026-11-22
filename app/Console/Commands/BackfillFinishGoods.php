<?php

namespace App\Console\Commands;

use App\Models\JoinFabricScan;
use App\Services\FinishGoodService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

class BackfillFinishGoods extends Command
{
    protected $signature = 'finish-good:backfill {--dry-run} {--from=} {--to=}';

    protected $description = 'Membuat data Warehouse Finish Good dari scan Join Fabric yang belum terhubung.';

    public function handle(FinishGoodService $service): int
    {
        $options = Validator::make([
            'from' => $this->option('from'),
            'to' => $this->option('to'),
        ], [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if ($options->fails()) {
            $this->error($options->errors()->first());

            return self::FAILURE;
        }
        $from = $this->option('from') ?: null;
        $to = $this->option('to') ?: null;
        if ($from !== null && $to !== null && $to < $from) {
            $this->error('Tanggal --to harus sama dengan atau sesudah --from.');

            return self::FAILURE;
        }
        $query = $this->scheduleDateQuery(
            JoinFabricScan::query()->countedAsFinishedGood(),
            $from,
            $to,
        );
        $total = (clone $query)->count();
        $pendingQuery = (clone $query)
            ->whereNull('canceled_at')
            ->whereNotExists(fn ($subquery) => $subquery
                ->selectRaw('1')
                ->from('warehouse_finish_goods')
                ->whereColumn('warehouse_finish_goods.join_fabric_id', 'join_fabric_scans.id'));
        $pending = (clone $pendingQuery)->count();
        $skipped = $total - $pending;

        $this->info(($this->option('dry-run') ? 'Dry-run' : 'Backfill').' Finish Good:');
        $this->line("Akan dibuat: {$pending}");
        $this->line("Dilewati (sudah ada/dibatalkan): {$skipped}");
        if ($this->option('dry-run')) {
            $this->showShiftCounts($query);

            return self::SUCCESS;
        }

        $pendingQuery->with(['scheduleProduct.header', 'repairHeader'])->orderBy('id')->chunkById(
            100,
            function ($scans) use ($service): void {
                foreach ($scans as $scan) {
                    $service->receiveFromJoinFabric($scan);
                }
            },
        );
        $this->info('Backfill selesai.');

        return self::SUCCESS;
    }

    private function scheduleDateQuery(Builder $query, ?string $from, ?string $to): Builder
    {
        if ($from === null && $to === null) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($from, $to): void {
            $query->whereHas('scheduleProduct.header', function (Builder $header) use ($from, $to): void {
                if ($from !== null) {
                    $header->whereDate('schedule_date', '>=', $from);
                }
                if ($to !== null) {
                    $header->whereDate('schedule_date', '<=', $to);
                }
            })->orWhereHas('repairHeader', function (Builder $header) use ($from, $to): void {
                if ($from !== null) {
                    $header->whereDate('schedule_date', '>=', $from);
                }
                if ($to !== null) {
                    $header->whereDate('schedule_date', '<=', $to);
                }
            });
        });
    }

    private function showShiftCounts(Builder $query): void
    {
        $rows = (clone $query)
            ->selectRaw('COALESCE(repair_header.shift, sch_prod_headers.shift, ?) as shift_label, COUNT(*) as row_count', ['(unknown)'])
            ->leftJoin('sch_prods', 'sch_prods.id', '=', 'join_fabric_scans.sch_prod_id')
            ->leftJoin('sch_prod_headers', 'sch_prod_headers.prod_id', '=', 'sch_prods.schprod_id')
            ->leftJoin('sch_prod_headers as repair_header', 'repair_header.id', '=', 'join_fabric_scans.repair_header_id')
            ->groupBy('shift_label')
            ->orderBy('shift_label')
            ->get();

        foreach ($rows as $row) {
            $this->line("Shift {$row->shift_label}: {$row->row_count} baris Join Fabric");
        }
    }
}
