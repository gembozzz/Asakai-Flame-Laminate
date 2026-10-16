<?php

namespace App\Http\Controllers;

use App\Services\ImageUploadException;
use App\Services\ImageUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

abstract class Controller
{
    protected function storeImage(
        UploadedFile $file,
        string $directory,
        string $errorKey = 'photo',
        array $options = []
    ): string {
        try {
            return app(ImageUploadService::class)->store($file, $directory, $options);
        } catch (ImageUploadException $exception) {
            throw ValidationException::withMessages([$errorKey => $exception->getMessage()]);
        }
    }

    protected function deleteImageIfUnreferenced(?string $path): void
    {
        app(ImageUploadService::class)->deleteIfUnreferenced($path);
    }

    protected function imageValidationMessages(array $fields): array
    {
        $messages = [];
        foreach ($fields as $field => $label) {
            $messages["{$field}.image"] = "{$label} harus berupa gambar.";
            $messages["{$field}.mimes"] = "Format {$label} harus JPG, JPEG, PNG, atau WebP.";
            $messages["{$field}.max"] = "Ukuran {$label} maksimal 10 MB.";
        }

        return $messages;
    }

    protected function storeDefectPhotos(Request $request, string $directory): array
    {
        $paths = [];

        try {
            foreach ($request->file('defect_photos', []) ?? [] as $photo) {
                $paths[] = $this->storeImage($photo, $directory, 'defect_photos.*');
            }
        } catch (\Throwable $exception) {
            foreach ($paths as $path) {
                $this->deleteImageIfUnreferenced($path);
            }
            throw $exception;
        }

        return $paths;
    }
}
