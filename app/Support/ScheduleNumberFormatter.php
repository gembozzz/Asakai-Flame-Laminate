<?php

namespace App\Support;

class ScheduleNumberFormatter
{
    public static function format(mixed $value, bool $signed = false): string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return '-';
        }

        $number = (float) $value;
        if (abs($number) < 0.005) {
            $number = 0.0;
        }

        $formatted = rtrim(rtrim(number_format($number, 2, ',', '.'), '0'), ',');
        if ($formatted === '-0') {
            $formatted = '0';
        }

        return $signed && $number > 0 ? '+'.$formatted : $formatted;
    }

    public static function balance(?float $available, ?float $required): ?float
    {
        if ($available === null || $required === null) {
            return null;
        }

        return round($available - $required, 2);
    }

    public static function excelFormatCode(bool $signed = false): string
    {
        return $signed
            ? '+#,##0.##;-#,##0.##;0'
            : '#,##0.##;-#,##0.##;0';
    }
}
