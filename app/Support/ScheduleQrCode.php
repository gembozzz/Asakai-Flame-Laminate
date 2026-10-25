<?php

namespace App\Support;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\Result\ResultInterface;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\File;

class ScheduleQrCode
{
    public static function dataUri(string $value): string
    {
        $result = self::build($value);

        return 'data:'.$result->getMimeType().';base64,'.base64_encode($result->getString());
    }

    public static function filePath(string $value): string
    {
        $directory = storage_path('app/qr');
        $path = $directory.DIRECTORY_SEPARATOR.hash('sha256', $value).'.png';

        if (! File::exists($path)) {
            File::ensureDirectoryExists($directory);
            self::build($value)->saveToFile($path);
        }

        return $path;
    }

    private static function build(string $value): ResultInterface
    {
        return Builder::create()
            ->writer(new PngWriter)
            ->data($value)
            ->size(300)
            ->margin(5)
            ->build();
    }
}
