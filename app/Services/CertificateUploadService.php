<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class CertificateUploadService
{
    public function store(UploadedFile $file, int $instrumentId, int $year): string
    {
        $directory = "calibration/certificates/{$instrumentId}/{$year}";
        $path = $directory.'/'.Str::uuid().'.'.$file->extension();

        if (! Storage::disk('local')->putFileAs($directory, $file, basename($path))) {
            throw new RuntimeException('Gagal menyimpan sertifikat kalibrasi.');
        }

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path && Storage::disk('local')->exists($path) && ! Storage::disk('local')->delete($path)) {
            throw new RuntimeException('Gagal menghapus sertifikat kalibrasi.');
        }
    }
}
