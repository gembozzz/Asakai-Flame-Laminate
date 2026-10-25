<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\HeadingRowImport;
use Maatwebsite\Excel\Facades\Excel;

class ItemMasterImport implements Import, WithMultipleSheets
{
    public int $count = 0;

    public function __construct(
        private readonly int $headingRow = 1,
        private readonly int $sheetIndex = 0,
    ) {}

    /**
     * @return array<int, ItemMasterSheetImport>
     */
    public function sheets(): array
    {
        $count = &$this->count;

        return [
            $this->sheetIndex => new ItemMasterSheetImport($this->headingRow, $count),
        ];
    }

    /**
     * @return array{sheet: int, row: int}|null
     */
    public static function detectHeading(string $path): ?array
    {
        $sheets = Excel::toArray(new HeadingRowImport, $path);

        foreach ($sheets as $sheetIndex => $rows) {
            $headings = $rows[0] ?? [];
            if (self::hasRequiredHeadings($headings)) {
                return ['sheet' => $sheetIndex, 'row' => 1];
            }
        }

        for ($headingRow = 2; $headingRow <= 10; $headingRow++) {
            $sheets = Excel::toArray(new HeadingRowImport($headingRow), $path);

            foreach ($sheets as $sheetIndex => $rows) {
                $headings = $rows[0] ?? [];
                if (self::hasRequiredHeadings($headings)) {
                    return ['sheet' => $sheetIndex, 'row' => $headingRow];
                }
            }
        }

        return null;
    }

    private static function hasRequiredHeadings(array $headings): bool
    {
        return in_array('id_barang', $headings, true)
            && in_array('customer', $headings, true);
    }
}
