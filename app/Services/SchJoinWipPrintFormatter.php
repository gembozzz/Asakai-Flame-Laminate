<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;

class SchJoinWipPrintFormatter
{
    public const EXCEL_COLUMN_WIDTHS = [
        5.0,
        7.44140625,
        7.44140625,
        8.88671875,
        9.0,
        25.0,
        12.21875,
        10.6640625,
        7.44140625,
        11.0,
        18.33203125,
        7.44140625,
        8.44140625,
        7.0,
        9.0,
        8.21875,
        29.88671875,
    ];

    private const PDF_COLUMN_WIDTHS_POINTS = [
        27.0,
        40.2,
        40.2,
        48.0,
        48.6,
        135.0,
        66.0,
        57.6,
        40.2,
        59.4,
        99.0,
        40.2,
        45.6,
        37.8,
        48.6,
        44.4,
        161.4,
    ];

    private const SIGNATURE_IMAGE_WIDTH_POINTS = 345.1783;

    private const TIMEZONE = 'Asia/Jakarta';

    private const MONTHS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    private const WEEKDAYS = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    /**
     * @return array{groups: array<int, array>, data_rows: array<int, array>}
     */
    public function prepare(Collection $rows, array $stockIndicators, Collection $wipScheduleRows): array
    {
        $scheduleQuantities = $this->scheduleQuantities($wipScheduleRows);
        $groups = $rows->groupBy(fn ($row): string => json_encode([
            $this->dateKey($row->productionRow?->header?->schedule_date ?? $row->tanggal),
            $this->normalizeShift($row->productionRow?->header?->shift ?? $row->shift),
            (int) ($row->productionRow?->header?->revisi ?? 0),
        ], JSON_THROW_ON_ERROR));
        $formattedGroups = [];
        $dataRows = [];

        foreach ($groups as $groupRows) {
            $firstRow = $groupRows->first();
            $header = $firstRow?->productionRow?->header;
            $date = $header?->schedule_date ?? $firstRow?->tanggal;
            $dateKey = $this->dateKey($date);
            $labels = $this->dateLabels($dateKey);
            $shift = $this->normalizeShift($header?->shift ?? $firstRow?->shift);
            $revision = max(0, (int) ($header?->revisi ?? 0));
            $revisions = range(0, $revision);
            $displayRevisions = count($revisions) > 20
                ? array_merge(['...'], array_slice($revisions, -10))
                : $revisions;
            $items = [];

            foreach ($groupRows->sortBy('no_urut')->values() as $index => $row) {
                $foamCode = trim((string) $row->foam_code);
                $parsedFoam = $this->parseFoamCode($foamCode);
                $scheduleKey = $this->scheduleKey($dateKey, $shift, (string) $row->wip_code);
                $scheduleQty = $scheduleQuantities[$scheduleKey] ?? null;
                $qtyFoam = $this->positiveNumber($row->getAttribute('qty_foam'))
                    ?? $this->positiveNumber($scheduleQty?->qty_foam ?? null)
                    ?? $parsedFoam['qty_foam'];
                $meterSchedule = $this->sourceMeterTotal($row);
                $wipRollMeter = $this->rollMeter($meterSchedule, $qtyFoam);
                $width = $this->numeric($row->width) ?? $parsedFoam['width'];
                $thickness = $this->numeric($row->thickness) ?? $parsedFoam['thickness'];
                $stock = $stockIndicators[$row->id] ?? [];
                $item = [
                    'no' => $index + 1,
                    'wip_code' => trim((string) $row->wip_code),
                    'foam_code' => $foamCode,
                    'type_foam' => trim((string) $row->type_foam),
                    'qty_foam' => $qtyFoam === null ? '' : $this->formatInteger($qtyFoam),
                    'width' => $width === null ? '' : $this->formatInteger($width),
                    'thickness' => $thickness === null ? '' : $this->formatDecimal($thickness),
                    'scrim' => trim((string) $row->scrim),
                    'scrim_width' => trim((string) $row->scrim_width),
                    'wip_ft' => $this->formatDecimalOrEmpty($row->wip_ft),
                    'roll_wip' => $wipRollMeter['roll'],
                    'meter_wip' => $wipRollMeter['meter'],
                    'note' => $qtyFoam === null ? 'QTY FOAM tidak ditemukan' : '',
                    'status' => $row->actualMeterDisplay(),
                    'stock' => $stock['available_display'] ?? '0 roll / 0 m',
                    'source_details' => $this->sourceDetails($row),
                ];
                $items[] = $item;

                foreach ($item['source_details'] as $detail) {
                    $dataRows[] = [
                        'no' => $item['no'],
                        'wip_code' => $item['wip_code'],
                        'foam_code' => $item['foam_code'],
                        'type_foam' => $item['type_foam'],
                        'width' => $item['width'],
                        'thickness' => $item['thickness'],
                        'scrim' => $item['scrim'],
                        'scrim_code' => trim((string) $row->scrim_code),
                        'scrim_width' => $item['scrim_width'],
                        'wip_ft' => $item['wip_ft'],
                        'roll' => $row->roll,
                        'meter' => $row->meter,
                        'status' => $item['status'],
                        'stock' => $item['stock'],
                        'id_barang' => $detail['id_barang'],
                        'source_meter' => $detail['meter'],
                        'source_roll' => $detail['roll'],
                        'roll_wip' => $item['roll_wip'],
                        'meter_wip' => $item['meter_wip'],
                        'note' => $item['note'],
                    ];
                }
            }

            $formattedGroups[] = [
                'date' => $dateKey,
                'prod_id' => (string) ($header?->prod_id ?? ''),
                'weekday' => $labels['weekday'],
                'date_label' => $labels['date'],
                'date_header' => $labels['header'],
                'shift' => $shift,
                'revision' => $revision,
                'revisions' => $revisions,
                'display_revisions' => $displayRevisions,
                'items' => $items,
                'total_roll' => array_sum(array_column($items, 'roll_wip')),
                'total_meter' => array_sum(array_column($items, 'meter_wip')),
                'sheet_title' => $this->sheetTitle($dateKey, $shift),
            ];
        }

        return [
            'groups' => $formattedGroups,
            'data_rows' => $dataRows,
            'layout' => $this->printLayout(),
        ];
    }

    private function printLayout(): array
    {
        $totalWidth = array_sum(self::PDF_COLUMN_WIDTHS_POINTS);
        $pdfColumnWidths = array_map(
            fn (float $width): float => round($width / $totalWidth * 100, 5),
            self::PDF_COLUMN_WIDTHS_POINTS,
        );
        $pdfColumnWidths[array_key_last($pdfColumnWidths)] = round(
            100 - array_sum(array_slice($pdfColumnWidths, 0, -1)),
            5,
        );
        $widthPercent = fn (int $offset, int $length): float => round(
            array_sum(array_slice(self::PDF_COLUMN_WIDTHS_POINTS, $offset, $length)) / $totalWidth * 100,
            5,
        );

        return [
            'pdf_column_widths' => $pdfColumnWidths,
            'pdf_scale' => round(min(1, (841.8898 - 36) / $totalWidth), 5),
            'header_widths' => [
                'company' => $widthPercent(0, 4),
                'company_gap' => $widthPercent(4, 7),
                'revision' => $widthPercent(11, 6),
                'date' => $widthPercent(0, 6),
                'date_tail' => $widthPercent(6, 11),
            ],
            'signature_left' => round(
                array_sum(array_slice(self::PDF_COLUMN_WIDTHS_POINTS, 0, 11)) / $totalWidth * 100,
                5,
            ),
            'signature_width' => round(self::SIGNATURE_IMAGE_WIDTH_POINTS / $totalWidth * 100, 5),
        ];
    }

    /**
     * @return array{weekday: string, date: string, header: string}
     */
    public function dateLabels(string|DateTimeInterface $date): array
    {
        $parsed = $date instanceof DateTimeInterface
            ? CarbonImmutable::instance($date)->setTimezone(self::TIMEZONE)
            : CarbonImmutable::parse($date, self::TIMEZONE)->setTimezone(self::TIMEZONE);

        $weekday = mb_strtoupper(self::WEEKDAYS[(int) $parsed->format('N')]);
        $dateLabel = mb_strtoupper(
            $parsed->format('j').' '.self::MONTHS[(int) $parsed->format('n')].' '.$parsed->format('Y'),
        );

        return [
            'weekday' => $weekday,
            'date' => $dateLabel,
            'header' => 'HARI / TANGGAL : '.$weekday.' / '.$dateLabel,
        ];
    }

    /**
     * @return array{qty_foam: ?float, width: ?float, thickness: ?float}
     */
    public function parseFoamCode(?string $foamCode): array
    {
        if (! preg_match('/^.*?(\d{3})(\d{4})(\d+(?:[.,]\d+)?)$/i', trim((string) $foamCode), $matches)) {
            return ['qty_foam' => null, 'width' => null, 'thickness' => null];
        }

        return [
            'qty_foam' => (float) $matches[1],
            'width' => (float) $matches[2],
            'thickness' => (float) str_replace(',', '.', $matches[3]),
        ];
    }

    /**
     * @return array{roll: ?int, meter: ?int}
     */
    public function rollMeter(mixed $totalMeterSchedule, mixed $qtyFoam): array
    {
        $quantity = $this->positiveNumber($qtyFoam);
        if ($quantity === null) {
            return ['roll' => null, 'meter' => null];
        }

        $meter = max(0, $this->numeric($totalMeterSchedule) ?? 0);
        $roll = (int) ceil($meter / $quantity);

        return [
            'roll' => $roll,
            'meter' => (int) round($roll * $quantity),
        ];
    }

    public function normalizeShift(mixed $shift): string
    {
        $value = trim((string) $shift);
        if ($value === '') {
            return 'Shift';
        }

        $suffix = preg_replace('/^(?:shift\b\s*)+/i', '', $value);

        return trim((string) $suffix) === '' ? 'Shift' : 'Shift '.trim((string) $suffix);
    }

    public function formatDecimal(float|int $value): string
    {
        return number_format((float) $value, 1, ',', '');
    }

    private function scheduleQuantities(Collection $scheduleRows): array
    {
        $result = [];
        $sortedRows = $scheduleRows->sortByDesc(
            fn ($row): int => (int) ($row->header?->revisi ?? 0),
        );

        foreach ($sortedRows as $row) {
            $header = $row->header;
            if (! $header || ! $row->wip_code) {
                continue;
            }

            $key = $this->scheduleKey(
                $this->dateKey($header->schedule_date),
                $this->normalizeShift($header->shift),
                (string) $row->wip_code,
            );
            $result[$key] ??= $row;
        }

        return $result;
    }

    private function sourceMeterTotal(object $row): float
    {
        $sourceDetails = $row->getAttribute('presentation_source_details');
        if (is_array($sourceDetails) && $sourceDetails !== []) {
            return (float) array_sum(array_map(
                fn (array $source): float => (float) ($source['meter'] ?? 0),
                $sourceDetails,
            ));
        }

        return (float) ($row->meter ?? 0);
    }

    /**
     * @return array<int, array{id_barang: string, meter: mixed, roll: mixed}>
     */
    private function sourceDetails(object $row): array
    {
        $details = $row->getAttribute('presentation_source_details');
        if (is_array($details) && $details !== []) {
            return array_map(fn (array $detail): array => [
                'id_barang' => (string) ($detail['id_barang'] ?? ''),
                'meter' => $detail['meter'] ?? null,
                'roll' => $detail['roll'] ?? null,
            ], $details);
        }

        return [[
            'id_barang' => (string) ($row->productionRow?->id_barang ?? ''),
            'meter' => $row->meter,
            'roll' => $row->roll,
        ]];
    }

    private function scheduleKey(string $date, string $shift, string $wipCode): string
    {
        return implode('|', [$date, mb_strtolower($shift), mb_strtolower(trim($wipCode))]);
    }

    private function dateKey(mixed $date): string
    {
        if ($date instanceof DateTimeInterface) {
            return CarbonImmutable::instance($date)->setTimezone(self::TIMEZONE)->format('Y-m-d');
        }

        return CarbonImmutable::parse((string) $date, self::TIMEZONE)
            ->setTimezone(self::TIMEZONE)
            ->format('Y-m-d');
    }

    private function sheetTitle(string $date, string $shift): string
    {
        $datePart = CarbonImmutable::parse($date, self::TIMEZONE)->format('d-m');

        return $datePart.' '.mb_strtoupper($shift);
    }

    private function positiveNumber(mixed $value): ?float
    {
        $number = $this->numeric($value);

        return $number !== null && $number > 0 ? $number : null;
    }

    private function numeric(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            $value = str_replace(',', '.', trim((string) $value));
        }

        return is_numeric($value) ? (float) $value : null;
    }

    private function formatInteger(mixed $value): string
    {
        $number = $this->numeric($value);

        return $number === null ? '' : (string) (int) round($number);
    }

    private function formatDecimalOrEmpty(mixed $value): string
    {
        $number = $this->numeric($value);

        return $number === null ? '' : $this->formatDecimal($number);
    }
}
