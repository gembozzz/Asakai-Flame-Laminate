<?php

namespace App\Support;

use Carbon\Carbon;

final class DefectTrendPeriod
{
    private const MONTHS = [
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    private const MONTHS_SHORT = [
        'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];

    private const WEEKDAYS = [
        'Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu',
    ];

    private function __construct(
        public readonly string $period,
        public readonly array $buckets,
        public readonly array $comparisonBuckets,
        public readonly string $subtitle,
        public readonly string $unit,
        public readonly string $compareLabel,
        public readonly ?int $yearFrom,
        public readonly ?int $yearTo,
        public readonly ?int $firstYear,
    ) {}

    public static function make(
        string $period,
        array $parameters,
        Carbon $today,
        ?int $firstDataYear = null,
    ): self {
        $today = $today->copy()->startOfDay();
        $yearFrom = null;
        $yearTo = null;
        $firstYear = $firstDataYear;

        if (in_array($period, ['daily', 'weekly'], true)) {
            $year = (int) $parameters['year'];
            $month = (int) $parameters['month'];
            $monthStart = Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')->startOfDay();
            $monthEnd = $monthStart->copy()->endOfMonth();
            $bucketCount = $period === 'daily' ? $monthEnd->day : (int) ceil($monthEnd->day / 7);
            $buckets = [];

            for ($slot = 0; $slot < $bucketCount; $slot++) {
                $start = $monthStart->copy()->addDays($period === 'daily' ? $slot : $slot * 7);
                $end = $period === 'daily'
                    ? $start->copy()
                    : $start->copy()->addDays(6)->min($monthEnd);
                $number = $slot + 1;
                $label = $period === 'daily' ? (string) $number : 'W' . $number;
                $tooltip = $period === 'daily'
                    ? self::WEEKDAYS[$start->dayOfWeek] . ', ' . $start->day . ' ' . self::MONTHS_SHORT[$month - 1] . ' ' . $year
                    : 'W' . $number . ' (' . $start->day . '-' . $end->day . ' ' . self::MONTHS_SHORT[$month - 1] . ' ' . $year . ')';
                $buckets[] = self::bucket($start, $end, $label, $tooltip, $slot, $today);
            }

            $previousMonth = $monthStart->copy()->subMonth();
            $previousEnd = $previousMonth->copy()->endOfMonth();
            $comparisonBuckets = [];
            $comparisonCount = $period === 'daily'
                ? min($bucketCount, $previousEnd->day)
                : min($bucketCount, (int) ceil($previousEnd->day / 7));

            for ($slot = 0; $slot < $comparisonCount; $slot++) {
                $start = $previousMonth->copy()->addDays($period === 'daily' ? $slot : $slot * 7);
                $end = $period === 'daily'
                    ? $start->copy()
                    : $start->copy()->addDays(6)->min($previousEnd);
                $comparisonBuckets[] = self::bucket(
                    $start,
                    $end,
                    $period === 'daily' ? (string) ($slot + 1) : 'W' . ($slot + 1),
                    '',
                    $slot,
                    $today,
                );
            }

            $monthName = self::MONTHS[$month - 1];
            $subtitle = $monthName . ' ' . $year . ($period === 'daily'
                ? ' · per hari'
                : ' · per minggu (W1-W' . $bucketCount . ')');

            return new self(
                $period,
                $buckets,
                $comparisonBuckets,
                $subtitle,
                $period === 'daily' ? 'hari' : 'minggu',
                'Bulan lalu',
                null,
                null,
                $firstYear,
            );
        }

        if ($period === 'monthly') {
            $year = (int) $parameters['year'];
            $buckets = [];
            $comparisonBuckets = [];
            for ($month = 1; $month <= 12; $month++) {
                $start = Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')->startOfDay();
                $end = $start->copy()->endOfMonth();
                $buckets[] = self::bucket(
                    $start,
                    $end,
                    self::MONTHS_SHORT[$month - 1],
                    self::MONTHS[$month - 1] . ' ' . $year,
                    $month - 1,
                    $today,
                );

                $previousStart = $start->copy()->subYear();
                $comparisonBuckets[] = self::bucket(
                    $previousStart,
                    $previousStart->copy()->endOfMonth(),
                    self::MONTHS_SHORT[$month - 1],
                    self::MONTHS[$month - 1] . ' ' . ($year - 1),
                    $month - 1,
                    $today,
                );
            }

            return new self(
                $period,
                $buckets,
                $comparisonBuckets,
                self::MONTHS[0] . ' - ' . self::MONTHS[11] . ' ' . $year . ' · per bulan',
                'bulan',
                'Tahun lalu',
                null,
                null,
                $firstYear,
            );
        }

        $defaultYear = $firstDataYear ?? $today->year;
        $yearFrom = isset($parameters['year_from']) ? (int) $parameters['year_from'] : $defaultYear;
        $yearTo = isset($parameters['year_to']) ? (int) $parameters['year_to'] : max($today->year, $defaultYear);
        $length = $yearTo - $yearFrom + 1;
        $previousFrom = $yearFrom - $length;
        $buckets = [];
        $comparisonBuckets = [];

        for ($slot = 0; $slot < $length; $slot++) {
            $year = $yearFrom + $slot;
            $start = Carbon::createFromDate($year, 1, 1, 'Asia/Jakarta')->startOfDay();
            $end = $start->copy()->endOfYear();
            $buckets[] = self::bucket($start, $end, (string) $year, (string) $year, $slot, $today);

            $comparisonYear = $previousFrom + $slot;
            $previousStart = Carbon::createFromDate($comparisonYear, 1, 1, 'Asia/Jakarta')->startOfDay();
            $comparisonBuckets[] = self::bucket(
                $previousStart,
                $previousStart->copy()->endOfYear(),
                (string) $comparisonYear,
                (string) $comparisonYear,
                $slot,
                $today,
            );
        }

        return new self(
            $period,
            $buckets,
            $comparisonBuckets,
            $yearFrom . ' - ' . $yearTo . ' · per tahun',
            'tahun',
            'Rentang sebelumnya',
            $yearFrom,
            $yearTo,
            $firstDataYear,
        );
    }

    private static function bucket(Carbon $start, Carbon $end, string $label, string $tooltip, int $slot, Carbon $today): array
    {
        return [
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'label' => $label,
            'tooltip' => $tooltip,
            'slot' => $slot,
            'running' => $start->lte($today),
        ];
    }
}
