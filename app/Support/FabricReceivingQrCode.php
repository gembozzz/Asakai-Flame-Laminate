<?php

namespace App\Support;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;

class FabricReceivingQrCode
{
    public static function dataUri(string $payload): string
    {
        $result = Builder::create()
            ->writer(new PngWriter)
            ->data($payload)
            ->size(512)
            ->margin(40)
            ->errorCorrectionLevel(ErrorCorrectionLevel::Medium)
            ->build();

        return 'data:'.$result->getMimeType().';base64,'.base64_encode($result->getString());
    }
}
