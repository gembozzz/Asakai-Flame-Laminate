<?php

namespace App\Console\Commands;

use App\Services\CalibrationImportService;
use Illuminate\Console\Command;
use Throwable;

class ImportCalibrationInstruments extends Command
{
    protected $signature = 'calibration:import {file} {--dry-run}';

    protected $description = 'Impor data alat kalibrasi dari workbook Excel.';

    public function handle(CalibrationImportService $importer): int
    {
        $path = $this->argument('file');
        if (! is_file($path)) {
            $this->error("File tidak ditemukan: {$path}");

            return self::FAILURE;
        }

        try {
            $summary = $importer->importWorkbook($path, $this->option('dry-run'));
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Impor gagal: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info($this->option('dry-run') ? 'Dry-run selesai; tidak ada perubahan disimpan.' : 'Impor selesai.');
        $this->table(
            ['Jenis alat', 'Jumlah', 'Plan baru', 'Record baru'],
            [
                ['Internal', $summary['internal'], $summary['plans'], '-'],
                ['External', $summary['external'], '-', $summary['records']],
            ],
        );
        $this->line("Baris dibuat: {$summary['created']}; diperbarui: {$summary['updated']}.");
        foreach ($summary['skipped'] as $row) {
            $this->warn("{$row['sheet']} baris {$row['row']}: {$row['reason']}");
        }

        return self::SUCCESS;
    }
}
