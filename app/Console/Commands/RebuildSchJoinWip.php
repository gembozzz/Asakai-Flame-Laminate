<?php

namespace App\Console\Commands;

use App\Models\SchProd;
use App\Services\SchJoinWipSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RebuildSchJoinWip extends Command
{
    protected $signature = 'sch-join-wip:rebuild {--dry-run : Laporkan perubahan tanpa menyimpan data}';

    protected $description = 'Membangun ulang Schedule Join WIP dari Schedule Produksi.';

    public function handle(SchJoinWipSyncService $sync): int
    {
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0];
        SchProd::query()
            ->whereNotNull('wip_code')
            ->whereRaw("TRIM(wip_code) <> ''")
            ->with('header')
            ->chunkById(200, function ($rows) use ($sync, &$counts): void {
                foreach ($rows as $row) {
                    if ($this->option('dry-run')) {
                        $status = $sync->preview($row);
                    } else {
                        try {
                            $status = DB::transaction(fn (): string => $sync->sync($row));
                        } catch (ValidationException $exception) {
                            $this->warn('Dilewati '.$row->id.': '.$exception->getMessage());
                            $status = 'skipped';
                        }
                    }

                    $counts[$status] = ($counts[$status] ?? 0) + 1;
                }
            });

        $mode = $this->option('dry-run') ? 'Simulasi' : 'Selesai';
        $this->info($mode.' — dibuat: '.$counts['created'].', diperbarui: '.$counts['updated'].', dilewati: '.$counts['skipped'].'.');

        return self::SUCCESS;
    }
}
