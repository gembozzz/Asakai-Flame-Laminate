<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

abstract class Controller
{
    protected function storeDefectPhotos(Request $request, string $directory): array
    {
        $paths = [];

        try {
            foreach ($request->file('defect_photos', []) ?? [] as $photo) {
                $path = $photo->store($directory, 'public');
                if ($path === false) {
                    throw new RuntimeException('Gagal menyimpan foto defect.');
                }
                $paths[] = $path;
            }
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($paths);
            throw $exception;
        }

        return $paths;
    }
}
