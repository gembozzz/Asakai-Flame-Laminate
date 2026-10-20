<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use RuntimeException;
use Throwable;

class ImageUploadService
{
    public function store(UploadedFile $file, string $directory, array $options = []): string
    {
        $temporaryPath = $file->getRealPath();
        $fileSize = $file->getSize();
        $imageInfo = $temporaryPath ? @getimagesize($temporaryPath) : false;
        $mimeType = $file->getMimeType();
        $extension = $this->extensionForMime($mimeType);

        if (!$extension) {
            throw new ImageUploadException('Format gambar tidak didukung.');
        }

        if (in_array($mimeType, ['image/gif', 'image/svg+xml'], true)) {
            return $this->storeOriginal($file, $directory, $extension);
        }

        if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
            throw new ImageUploadException('File gambar tidak dapat dibaca.');
        }

        $maxPixels = (int) config('image_upload.max_pixels', 40_000_000);
        if (($imageInfo[0] * $imageInfo[1]) > $maxPixels) {
            throw new ImageUploadException('Dimensi gambar terlalu besar.');
        }

        $maxDimension = max(1, (int) ($options['max_dimension'] ?? config('image_upload.max_dimension', 1920)));
        $convertToWebp = (bool) ($options['convert_to_webp'] ?? config('image_upload.convert_to_webp', false));
        $smallFileThreshold = (int) config('image_upload.small_file_threshold', 307_200);
        $canCheckExif = function_exists('exif_read_data');
        $hasExif = $mimeType === 'image/jpeg'
            && $canCheckExif
            && @exif_read_data($temporaryPath) !== false;

        if (!$convertToWebp
            && $mimeType === 'image/jpeg'
            && $canCheckExif
            && $fileSize <= $smallFileThreshold
            && max($imageInfo[0], $imageInfo[1]) <= $maxDimension
            && !$hasExif) {
            return $this->storeOriginal($file, $directory, $extension);
        }

        try {
            $manager = new ImageManager(
                extension_loaded('imagick') ? new ImagickDriver() : new GdDriver()
            );
            $image = $manager->read($temporaryPath)->orient();
            $image->scaleDown(width: $maxDimension, height: $maxDimension);

            $outputMime = $convertToWebp ? 'image/webp' : $mimeType;
            $encoder = match ($outputMime) {
                'image/jpeg' => new JpegEncoder(quality: 82),
                'image/png' => new PngEncoder(),
                'image/webp' => new WebpEncoder(quality: 80),
                default => throw new ImageUploadException('Format gambar tidak didukung.'),
            };
            $encoded = $image->encode($encoder)->toString();
            $contents = strlen($encoded) > $fileSize ? file_get_contents($temporaryPath) : $encoded;
            $storedExtension = strlen($encoded) > $fileSize
                ? $extension
                : $this->extensionForMime($outputMime);

            if ($contents === false || !$storedExtension) {
                throw new ImageUploadException('Gagal menyiapkan gambar untuk disimpan.');
            }

            return $this->storeContents($contents, $directory, $storedExtension);
        } catch (ImageUploadException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            throw new ImageUploadException('Gagal memproses gambar. Pastikan file tidak rusak dan coba lagi.', 0, $exception);
        }
    }

    public function thumbnailPath(string $originalPath): string
    {
        $directory = dirname($originalPath);
        $thumbnailDirectory = $directory === '.' ? 'thumbs' : $directory . '/thumbs';

        return $thumbnailDirectory . '/' . pathinfo($originalPath, PATHINFO_FILENAME) . '.jpg';
    }

    public function createThumbnail(string $originalPath, bool $dryRun = false): ?string
    {
        $disk = Storage::disk('public');
        $thumbnailPath = $this->thumbnailPath($originalPath);

        if ($disk->exists($thumbnailPath)) {
            return $thumbnailPath;
        }

        if (! $disk->exists($originalPath)) {
            return null;
        }

        try {
            $manager = new ImageManager(
                extension_loaded('imagick') ? new ImagickDriver() : new GdDriver()
            );
            $image = $manager->read($disk->path($originalPath))->orient();
            $image->scaleDown(width: 160, height: 160);
            $contents = $image->encode(new JpegEncoder(quality: 70))->toString();

            if ($dryRun) {
                return $thumbnailPath;
            }

            if (! $disk->put($thumbnailPath, $contents)) {
                throw new RuntimeException('Gagal menyimpan thumbnail Internal Reject.');
            }
        } catch (Throwable $exception) {
            report($exception);
            throw new ImageUploadException(
                'Gagal membuat thumbnail foto Internal Reject.',
                0,
                $exception,
            );
        }

        return $thumbnailPath;
    }

    public function deleteThumbnailIfOriginalDeleted(string $originalPath): void
    {
        $disk = Storage::disk('public');
        if ($disk->exists($originalPath)) {
            return;
        }

        $thumbnailPath = $this->thumbnailPath($originalPath);
        if ($disk->exists($thumbnailPath) && ! $disk->delete($thumbnailPath)) {
            throw new ImageUploadException('Gagal menghapus thumbnail Internal Reject.');
        }
    }

    public function deleteIfUnreferenced(?string $path): void
    {
        if (!$path) {
            return;
        }

        $references = [
            ['users', 'photo'],
            ['employees', 'employee_photo'],
            ['ppes', 'ppe_photo'],
            ['work_accidents', 'accident_photo'],
            ['internal_rejects', 'defect_photo'],
            ['outflow_defects', 'defect_photo'],
            ['defect_photos', 'path'],
        ];

        foreach ($references as [$table, $column]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)
                && DB::table($table)->where($column, $path)->exists()) {
                return;
            }
        }

        $disk = Storage::disk('public');
        if ($disk->exists($path) && !$disk->delete($path)) {
            throw new ImageUploadException('Gagal menghapus gambar lama dari penyimpanan.');
        }
    }

    private function storeOriginal(UploadedFile $file, string $directory, string $extension): string
    {
        $realPath = $file->getRealPath();
        $contents = $realPath ? file_get_contents($realPath) : false;
        if ($contents === false) {
            throw new ImageUploadException('Gagal membaca file gambar.');
        }

        return $this->storeContents($contents, $directory, $extension);
    }

    private function storeContents(string $contents, string $directory, string $extension): string
    {
        $path = trim($directory, '/') . '/' . Str::uuid() . '.' . $extension;
        $disk = Storage::disk('public');

        try {
            if (!$disk->put($path, $contents)) {
                throw new ImageUploadException('Gagal menyimpan gambar ke penyimpanan.');
            }
        } catch (Throwable $exception) {
            if ($disk->exists($path)) {
                $disk->delete($path);
            }

            if ($exception instanceof ImageUploadException) {
                throw $exception;
            }

            report($exception);
            throw new ImageUploadException('Gagal menyimpan gambar ke penyimpanan.', 0, $exception);
        }

        return $path;
    }

    private function extensionForMime(?string $mimeType): ?string
    {
        return match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'image/svg+xml' => 'svg',
            default => null,
        };
    }
}
