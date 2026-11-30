<?php

namespace App\Support;

use InvalidArgumentException;

class ScheduleCode
{
    public static function isProduction(string $code): bool
    {
        return str_starts_with(strtolower($code), 'prod-')
            || preg_match('/^PS[1-2]-\d{6}-R\d+(?:-V\d+)?$/i', trim($code)) === 1;
    }

    public static function isJoinWip(string $code): bool
    {
        return str_starts_with(strtolower($code), 'jwip-')
            || preg_match('/^PJWS[1-2]-\d{6}-R\d+(?:-V\d+)?$/i', trim($code)) === 1;
    }

    public static function toJoinWip(string $productionCode): string
    {
        if (! self::isProduction($productionCode)) {
            throw new InvalidArgumentException('Kode Schedule Produksi tidak valid.');
        }

        if (str_starts_with(strtolower($productionCode), 'prod-')) {
            return 'jwip-'.substr($productionCode, 5);
        }

        preg_match('/^PS([1-2])-(\d{6})-(R\d+(?:-V\d+)?)$/i', trim($productionCode), $matches);

        return 'PJWS'.$matches[1].'-'.$matches[2].'-'.$matches[3];
    }

    public static function toProduction(string $joinWipCode): string
    {
        if (preg_match('/^PJWS([1-2])-(\d{6})-(R\d+(?:-V\d+)?)$/i', trim($joinWipCode), $matches) === 1) {
            return 'PS'.$matches[1].'-'.$matches[2].'-'.$matches[3];
        }

        if (! str_starts_with(strtolower($joinWipCode), 'jwip-')) {
            throw new InvalidArgumentException('Kode Join WIP harus berformat PJWS1/PJWS2 atau kode lama jwip-.');
        }

        $productionCode = trim(substr($joinWipCode, 5));

        return self::isProduction($productionCode)
            ? $productionCode
            : 'prod-'.$productionCode;
    }
}
