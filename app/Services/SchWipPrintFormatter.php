<?php

namespace App\Services;

use App\Models\SchWipHeader;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;

class SchWipPrintFormatter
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
     * @return array{groups: array<int, array>, data_rows: array<int, array>, layout: array}
     */
    public function prepare(SchWipHeader $header, Collection $rows): array
    {
        $dateKey = $this->dateKey($header->schedule_date);
        $labels = $this->dateLabels($dateKey);
        $shift = $this->normalizeShift($header->shift);
        $revision = max(0, (int) ($header->revisi ?? 0));
        $revisions = range(0, $revision);
        $displayRevisions = count($revisions) > 20
            ? array_merge(['...'], array_slice($revisions, -10))
            : $revisions;
        $items = [];
        $dataRows = [];

        foreach ($rows->sortBy('id')->values() as $index => $row) {
            $parsedFoam = $this->parseFoamCode((string) $row->foam_code);
            $qtyFoam = $this->positiveNumber($row->qty_foam) ?? $parsedFoam['qty_foam'];
            $width = $this->numeric($row->width) ?? $parsedFoam['width'];
            $thickness = $this->numeric($row->thickness) ?? $parsedFoam['thickness'];
            $roll = is_numeric($row->roll) ? (int) $row->roll : null;
            $meter = $roll !== null && $qtyFoam !== null
                ? round($roll * $qtyFoam, 3)
                : null;

            $item = [
                'no' => $index + 1,
                'start' => $this->formatTime($row->start),
                'finish' => $this->formatTime($row->finish),
                'no_setting' => trim((string) $row->no_setting),
                'wip_code' => trim((string) $row->wip_code),
                'foam_code' => trim((string) $row->foam_code),
                'type_foam' => trim((string) $row->type_foam),
                'qty_foam' => $qtyFoam === null ? '' : $this->formatInteger($qtyFoam),
                'width' => $width === null ? '' : $this->formatInteger($width),
                'thickness' => $thickness === null ? '' : $this->formatDecimal($thickness),
                'scrim' => trim((string) $row->scrim),
                'scrim_width' => trim((string) $row->scrim_width),
                'wip_ft' => $this->formatDecimalOrEmpty($row->wip_ft),
                'roll_wip' => $roll,
                'meter_wip' => $meter,
                'actual' => '',
                'keterangan' => trim((string) $row->keterangan),
            ];
            $items[] = $item;
            $dataRows[] = [
                ...$item,
                'wip_id' => (string) $header->wip_id,
                'schedule_meter' => $row->meter,
                'actual_meter' => $row->actual,
            ];
        }

        return [
            'groups' => [[
                'date' => $dateKey,
                'wip_id' => (string) $header->wip_id,
                'weekday' => $labels['weekday'],
                'date_label' => $labels['date'],
                'date_header' => $labels['header'],
                'shift' => $shift,
                'revision' => $revision,
                'revisions' => $revisions,
                'display_revisions' => $displayRevisions,
                'items' => $items,
                'total_roll' => array_sum(array_map(
                    fn (array $item): int => (int) ($item['roll_wip'] ?? 0),
                    $items,
                )),
                'total_meter' => array_sum(array_map(
                    fn (array $item): float => (float) ($item['meter_wip'] ?? 0),
                    $items,
                )),
                'sheet_title' => $this->sheetTitle($dateKey, $shift),
            ]],
            'data_rows' => $dataRows,
            'layout' => $this->printLayout(),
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
        if ($value === null || trim((string) $value) === '') {
            return '';
        }

        $number = $this->numeric($value);

        return $number === null ? trim((string) $value) : $this->formatDecimal($number);
    }

    private function formatTime(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->format('H:i');
        }

        $time = trim((string) $value);
        if ($time === '') {
            return '';
        }

        return CarbonImmutable::parse($time, self::TIMEZONE)->format('H:i');
    }
}
