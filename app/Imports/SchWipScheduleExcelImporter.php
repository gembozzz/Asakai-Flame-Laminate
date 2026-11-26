<?php

namespace App\Imports;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SchWipScheduleExcelImporter
{
    private const MAX_ROWS = 500;

    private const PRINT_LAYOUT = 'print';

    private const PRODUCTION_LAYOUT = 'production';

    private const MONTHS = [
        'JANUARI' => 1,
        'FEBRUARI' => 2,
        'MARET' => 3,
        'APRIL' => 4,
        'MEI' => 5,
        'JUNI' => 6,
        'JULI' => 7,
        'AGUSTUS' => 8,
        'SEPTEMBER' => 9,
        'OKTOBER' => 10,
        'NOVEMBER' => 11,
        'DESEMBER' => 12,
    ];

    /**
     * @return array{count: int, items: array<int, array>, schedule_date: ?string, shift: ?string}
     */
    public function import(string $filePath): array
    {
        try {
            $reader = IOFactory::createReaderForFile($filePath);
            $reader->setReadDataOnly(true);
            $workbook = $reader->load($filePath);
        } catch (\PhpOffice\PhpSpreadsheet\Reader\Exception) {
            throw ValidationException::withMessages([
                'file' => 'File Excel tidak dapat dibaca. Gunakan hasil Print Excel Schedule WIP atau Schedule Production.',
            ]);
        }

        try {
            $sheets = collect($workbook->getWorksheetIterator())
                ->filter(fn (Worksheet $sheet): bool => (
                    $sheet->getSheetState() === Worksheet::SHEETSTATE_VISIBLE
                    && $this->scheduleLayout($sheet) !== null
                ))
                ->values();

            if ($sheets->count() !== 1) {
                throw ValidationException::withMessages([
                    'file' => $sheets->isEmpty()
                        ? 'Format Excel tidak sesuai. Gunakan Print Excel Schedule WIP (header baris 7–8) atau Schedule Production (header baris 9–10).'
                        : 'File harus berisi tepat satu sheet Schedule WIP untuk diimpor.',
                ]);
            }

            $sheet = $sheets->first();

            return $this->readScheduleSheet($sheet, $this->scheduleLayout($sheet));
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    private function scheduleLayout(Worksheet $sheet): ?string
    {
        if (
            str_contains($this->text($sheet, 'G4'), 'WIP')
            && $this->text($sheet, 'E7') === 'WIP CODE'
            && $this->text($sheet, 'N8') === 'ROLL'
        ) {
            return self::PRINT_LAYOUT;
        }

        if (
            str_contains($this->text($sheet, 'A3'), 'SCHEDULE PRODUCTION')
            && str_contains($this->text($sheet, 'A4'), 'WIP')
            && $this->text($sheet, 'E9') === 'WIP CODE'
            && $this->text($sheet, 'P10') === 'ROLL'
            && $this->text($sheet, 'Q10') === 'METER'
        ) {
            return self::PRODUCTION_LAYOUT;
        }

        return null;
    }

    /**
     * @return array{count: int, items: array<int, array>, schedule_date: ?string, shift: ?string}
     */
    private function readScheduleSheet(Worksheet $sheet, string $layout): array
    {
        $productionLayout = $layout === self::PRODUCTION_LAYOUT;
        $columns = $productionLayout
            ? [
                'foam_code' => 'F',
                'type_foam' => 'G',
                'qty_foam' => 'I',
                'width' => 'J',
                'thickness' => 'K',
                'scrim' => 'M',
                'scrim_width' => 'N',
                'wip_ft' => 'O',
                'roll' => 'P',
                'meter' => 'Q',
                'actual' => 'R',
                'keterangan' => 'S',
            ]
            : [
                'foam_code' => 'F',
                'type_foam' => 'G',
                'qty_foam' => 'H',
                'width' => 'I',
                'thickness' => 'J',
                'scrim' => 'K',
                'scrim_width' => 'L',
                'wip_ft' => 'M',
                'roll' => 'N',
                'meter' => 'O',
                'actual' => 'P',
                'keterangan' => 'Q',
            ];
        $firstDataRow = $productionLayout ? 11 : 9;
        $items = [];
        $lastRow = $sheet->getHighestDataRow();

        for ($rowNumber = $firstDataRow; $rowNumber <= $lastRow; $rowNumber++) {
            if (mb_strtoupper($this->text($sheet, 'A'.$rowNumber)) === 'TOTAL') {
                break;
            }

            $wipCode = $this->text($sheet, 'E'.$rowNumber);
            if ($wipCode === '') {
                continue;
            }

            if (count($items) >= self::MAX_ROWS) {
                throw ValidationException::withMessages([
                    'file' => 'Maksimal 500 baris WIP dapat diimpor sekaligus.',
                ]);
            }

            $roll = $this->number($sheet, $columns['roll'], $rowNumber);
            if ($roll !== null && floor($roll) !== $roll) {
                throw ValidationException::withMessages([
                    'file' => "Baris Excel {$rowNumber}: Roll harus berupa bilangan bulat.",
                ]);
            }

            $isTrial = mb_strtoupper($wipCode) === 'TRIAL'
                || ($productionLayout && $wipCode === '-');
            $item = [
                '_excel_row' => $rowNumber,
                'wip_type' => $isTrial ? 'TRIAL' : 'REGULAR',
                'wip_code' => $isTrial ? 'TRIAL' : $wipCode,
                'roll' => $roll === null ? null : (int) $roll,
                'meter' => $this->number($sheet, $columns['meter'], $rowNumber),
                'actual' => $this->number($sheet, $columns['actual'], $rowNumber),
                'keterangan' => $this->nullableText($this->text($sheet, $columns['keterangan'].$rowNumber)),
            ];

            if ($isTrial) {
                $item += [
                    'foam_code' => $this->text($sheet, $columns['foam_code'].$rowNumber),
                    'type_foam' => $this->text($sheet, $columns['type_foam'].$rowNumber),
                    'qty_foam' => $this->number($sheet, $columns['qty_foam'], $rowNumber),
                    'width' => $this->number($sheet, $columns['width'], $rowNumber),
                    'thickness' => $this->number($sheet, $columns['thickness'], $rowNumber),
                    'scrim' => $this->nullableText($this->text($sheet, $columns['scrim'].$rowNumber)),
                    'scrim_width' => $this->number($sheet, $columns['scrim_width'], $rowNumber),
                    'wip_ft' => $this->number($sheet, $columns['wip_ft'], $rowNumber),
                ];
            }

            $items[] = $item;
        }

        if ($items === []) {
            throw ValidationException::withMessages([
                'file' => 'Tidak ada baris WIP yang dapat diimpor pada sheet tersebut.',
            ]);
        }

        return [
            'count' => count($items),
            'items' => $items,
            'schedule_date' => $this->scheduleDate($sheet, $productionLayout ? 'C7' : 'A5'),
            'shift' => $this->scheduleShift($this->text($sheet, 'G5')),
        ];
    }

    private function text(Worksheet $sheet, string $cell): string
    {
        return trim((string) $sheet->getCell($cell)->getFormattedValue());
    }

    private function nullableText(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    private function number(Worksheet $sheet, string $column, int $rowNumber): ?float
    {
        $cell = $sheet->getCell($column.$rowNumber);
        $value = $cell->getValue();
        if (is_string($value) && str_starts_with($value, '=')) {
            $value = $cell->getFormattedValue();
        }

        if ($value === null || $value === '') {
            return null;
        }

        $value = trim((string) $value);
        if (! is_numeric($value)) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        }

        if (! is_numeric($value)) {
            throw ValidationException::withMessages([
                'file' => "Baris Excel {$rowNumber}: kolom {$column} harus berisi angka.",
            ]);
        }

        return (float) $value;
    }

    private function scheduleDate(Worksheet $sheet, string $cell): ?string
    {
        $value = $sheet->getCell($cell)->getValue();
        if (is_numeric($value)) {
            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        $header = mb_strtoupper(trim((string) $sheet->getCell($cell)->getFormattedValue()));
        if (! preg_match('/\b(\d{1,2})[\s\/-]+([[:alpha:]]+|\d{1,2})[\s\/-]+(\d{4})\b/u', mb_strtoupper($header), $matches)) {
            return null;
        }

        $month = is_numeric($matches[2])
            ? (int) $matches[2]
            : (self::MONTHS[$matches[2]] ?? null);
        if ($month === null || ! checkdate($month, (int) $matches[1], (int) $matches[3])) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', (int) $matches[3], $month, (int) $matches[1]);
    }

    private function scheduleShift(string $value): ?string
    {
        $normalized = mb_strtoupper(trim($value));

        return match ($normalized) {
            'SHIFT 1' => 'Shift 1',
            'SHIFT 2' => 'Shift 2',
            default => null,
        };
    }
}
