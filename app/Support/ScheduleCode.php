<?php

namespace App\Support;

use InvalidArgumentException;

class ScheduleCode
{
    public static function toJoinWip(string $productionCode): string
    {
        if (! str_starts_with(strtolower($productionCode), 'prod-')) {
            throw new InvalidArgumentException('Kode Schedule Produksi harus berawalan prod-.');
        }

        return 'jwip-'.substr($productionCode, 5);
    }

    public static function toProduction(string $joinWipCode): string
    {
        if (! str_starts_with(strtolower($joinWipCode), 'jwip-')) {
            throw new InvalidArgumentException('Kode Join WIP harus berawalan jwip-.');
        }

        return 'prod-'.substr($joinWipCode, 5);
    }
}
