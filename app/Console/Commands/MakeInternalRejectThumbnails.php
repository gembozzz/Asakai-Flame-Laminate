<?php

namespace App\Console\Commands;

use App\Models\InternalReject;
use App\Services\ImageUploadException;
use App\Services\ImageUploadService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class MakeInternalRejectThumbnails extends Command
{
    protected $signature = 'internal-reject:make-thumbnails {--dry-run : Tampilkan thumbnail yang akan dibuat tanpa menulis file}';

    protected $description = 'Buat thumbnail JPEG untuk foto Internal Reject yang sudah tersimpan.';

    public function handle(ImageUploadService $images): int
    {
        $disk = Storage::disk('public');
        $created = 0;
        $existing = 0;
        $missing = 0;
        $invalid = 0;
        $dryRun = (bool) $this->option('dry-run');

        InternalReject::query()
            ->select(['id', 'defect_photo'])
            ->with('photos:id,internal_reject_id,path')
            ->chunkById(100, function ($records) use (
                $images,
                $disk,
                &$created,
                &$existing,
                &$missing,
                &$invalid,
                $dryRun,
            ): void {
                $processed = [];
                foreach ($records as $record) {
                    $paths = $record->photos->pluck('path')->all();
                    if ($record->defect_photo) {
                        $paths[] = $record->defect_photo;
                    }

                    foreach (array_unique($paths) as $path) {
                        if (isset($processed[$path])) {
                            continue;
                        }
                        $processed[$path] = true;

                        $thumbnailPath = $images->thumbnailPath($path);
                        if ($disk->exists($thumbnailPath)) {
                            $existing++;
                            continue;
                        }
                        if (! $disk->exists($path)) {
                            $missing++;
                            $this->warn("File asli tidak ditemukan: {$path}");
                            continue;
                        }
                        try {
                            $thumbnail = $images->createThumbnail($path, $dryRun);
                            if ($thumbnail === null) {
                                $missing++;
                                $this->warn("File asli tidak ditemukan: {$path}");
                            } else {
                                $created++;
                            }
                        } catch (ImageUploadException $exception) {
                            $invalid++;
                            $this->warn("Thumbnail dilewati: {$path} ({$exception->getMessage()})");
                        }
                    }
                }
            });

        $this->newLine();
        $this->info(($dryRun ? 'Dry run — ' : '') . 'Ringkasan thumbnail Internal Reject');
        $this->line('Akan dibuat / dibuat: ' . $created);
        $this->line('Sudah tersedia: ' . $existing);
        $this->line('File asli tidak ditemukan: ' . $missing);
        $this->line('File rusak / gagal diproses: ' . $invalid);

        return self::SUCCESS;
    }
}
