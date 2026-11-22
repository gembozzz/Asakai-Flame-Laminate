<?php

namespace App\Console\Commands;

use App\Models\JoinFabricScan;
use App\Models\SchProdHeader;
use App\Support\JoinFabricScanType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MigrateJoinFabricRepairRows extends Command
{
    protected $signature = 'joinfabric:migrate-repair-rows {--dry-run : Report matches without changing data} {--apply : Convert clear legacy R rows to repair remarks without deleting them}';

    protected $description = 'Memetakan baris scan R lama ke scan asli tanpa menghapus data permanen.';

    public function handle(): int
    {
        if ($this->option('dry-run') && $this->option('apply')) {
            $this->error('Gunakan --dry-run atau --apply, bukan keduanya.');

            return self::INVALID;
        }

        if (! Schema::hasColumn('join_fabric_scans', 'repair_header_id')) {
            $this->error('Kolom repair_header_id tidak ditemukan; migrasi scan repair lama belum tersedia.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        if ($apply && (! Schema::hasColumn('join_fabric_scans', 'remark')
            || ! Schema::hasColumn('join_fabric_scans', 'repair_qty')
            || ! Schema::hasColumn('join_fabric_scans', 'repair_seq'))) {
            $this->error('Jalankan migration scan-triggered repair sebelum menggunakan --apply.');

            return self::FAILURE;
        }

        $pairs = [];
        $unmatched = [];
        $ambiguous = [];
        $legacyQuery = DB::table('join_fabric_scans as legacy')
            ->where('legacy.scan_type', JoinFabricScanType::REPAIR)
            ->whereNull('legacy.canceled_at')
            ->orderBy('legacy.id');
        $legacyRows = $legacyQuery->get('legacy.*');

        foreach ($legacyRows as $legacy) {
            $header = SchProdHeader::query()->find($legacy->repair_header_id);
            if (! $header instanceof SchProdHeader) {
                $unmatched[] = [$legacy->id, 'header schedule tidak ditemukan'];
                continue;
            }

            $candidateQuery = DB::table('join_fabric_scans as scan')
                ->where('scan.scan_type', JoinFabricScanType::REGULAR)
                ->whereNull('scan.canceled_at')
                ->whereNull('scan.repair_of_scan_id')
                ->where('scan.id_barang', $legacy->id_barang)
                ->where('scan.qty_fabric', $legacy->qty_fabric)
                ->select('scan.*')
                ->orderBy('scan.id');
            if (Schema::hasColumn('join_fabric_scans', 'remark')) {
                $candidateQuery->where(function ($query): void {
                    $query->whereNull('scan.remark')->orWhere('scan.remark', '!=', 'repair');
                });
            }
            if (Schema::hasColumn('join_fabric_scans', 'deleted_at')) {
                $candidateQuery->whereNull('scan.deleted_at');
            }
            $candidates = $candidateQuery->get()
                ->filter(fn (object $candidate): bool => $this->normalizeLot($candidate->lot_fabric)
                    === $this->normalizeLot($legacy->lot_fabric))
                ->values();

            if ($candidates->count() === 1) {
                $pairs[] = ['legacy' => $legacy, 'source' => $candidates->first()];
            } elseif ($candidates->isEmpty()) {
                $unmatched[] = [$legacy->id, 'tidak ada scan asli dengan ID, lot, dan qty yang sama'];
            } else {
                $ambiguous[] = [$legacy->id, $candidates->pluck('id')->all()];
            }
        }

        $this->info($apply ? 'Pasangan yang akan diterapkan:' : 'Dry-run pasangan R -> scan asli:');
        foreach ($pairs as $pair) {
            $legacy = $pair['legacy'];
            $source = $pair['source'];
            $this->line(sprintf(
                'R#%d -> scan#%d (ID %s · lot %s · qty %s)',
                $legacy->id,
                $source->id,
                $legacy->id_barang,
                $legacy->lot_fabric,
                $legacy->qty_fabric,
            ));
        }

        $this->line('Tanpa pasangan: '.count($unmatched));
        foreach ($unmatched as [$legacyId, $reason]) {
            $this->line("R#{$legacyId}: {$reason}");
        }
        $this->line('Ambigu: '.count($ambiguous));
        foreach ($ambiguous as [$legacyId, $sourceIds]) {
            $this->line('R#'.$legacyId.' cocok dengan scan#'.implode(', scan#', $sourceIds));
        }

        if (! $apply) {
            $this->comment('Tidak ada data yang diubah. Gunakan --apply hanya setelah hasil ini ditinjau.');

            return self::SUCCESS;
        }

        $applied = 0;
        foreach ($pairs as $pair) {
            DB::transaction(function () use ($pair, &$applied): void {
                $legacy = JoinFabricScan::withTrashed()->lockForUpdate()->find($pair['legacy']->id);
                $source = JoinFabricScan::query()->lockForUpdate()->find($pair['source']->id);
                if (
                    $legacy === null
                    || $source === null
                    || ($legacy->repair_of_scan_id !== null
                        && (int) $legacy->repair_of_scan_id !== (int) $source->getKey())
                ) {
                    $this->warn('Pasangan berubah sejak pemeriksaan; dilewati tanpa perubahan.');

                    return;
                }

                if ($legacy->trashed()) {
                    $legacy->restore();
                }
                if (
                    $legacy->remark === 'repair'
                    && $legacy->repair_seq !== null
                    && (int) $legacy->repair_of_scan_id === (int) $source->getKey()
                ) {
                    $applied++;

                    return;
                }

                $existingRepairs = JoinFabricScan::query()
                    ->where('repair_of_scan_id', $source->getKey())
                    ->whereNull('canceled_at')
                    ->where('id', '!=', $legacy->getKey())
                    ->get(['repair_seq']);
                $nextSequence = max(
                    $existingRepairs->count(),
                    (int) $existingRepairs->max('repair_seq'),
                ) + 1;
                $legacy->forceFill([
                    'remark' => 'repair',
                    'repair_qty' => $legacy->qty_fabric,
                    'repair_seq' => $nextSequence,
                    'repair_of_scan_id' => $source->getKey(),
                ])->save();
                $applied++;
            });
        }

        $this->info("Selesai: {$applied} baris R dikonversi; seluruh baris tetap tersimpan.");

        return self::SUCCESS;
    }

    private function normalizeLot(?string $lot): string
    {
        return mb_strtoupper(trim((string) $lot));
    }
}
