<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SchProdScheduleImportTemplateExport
{
    private const FIRST_DATA_ROW = 7;

    private const LAST_DATA_ROW = 48;

    public function download(): StreamedResponse
    {
        $templatePath = storage_path('app/templates/schedule-production.xlsx');
        if (! is_file($templatePath)) {
            throw new RuntimeException('Template Schedule Production tidak ditemukan: '.$templatePath);
        }

        $workbook = IOFactory::load($templatePath);
        $sheet = $workbook->getSheetByName('SCHEDULE');
        if (! $sheet instanceof Worksheet) {
            throw new RuntimeException('Sheet SCHEDULE tidak ditemukan pada template Schedule Production.');
        }

        $rowStyles = [];
        foreach (range('A', 'P') as $column) {
            $rowStyles[$column] = $sheet->getStyle($column.'9')->exportArray();
        }
        $rowHeight = $sheet->getRowDimension(9)->getRowHeight();

        for ($row = self::FIRST_DATA_ROW; $row <= self::LAST_DATA_ROW; $row++) {
            foreach ($rowStyles as $column => $style) {
                $sheet->getStyle($column.$row)->applyFromArray($style);
                $sheet->setCellValue($column.$row, null);
            }
            $sheet->getRowDimension($row)->setRowHeight($rowHeight);
        }

        $sheet->setCellValue('I1', null);
        $sheet->setCellValue('A4', 'HARI / TANGGAL :');
        foreach (range('A', 'P') as $column) {
            $sheet->setCellValue($column.'49', null);
        }

        $exportWorkbook = (new SchProdExport(collect(), []))->workbook();
        try {
            $dataSheet = $exportWorkbook->getSheetByName('DATA');
            if (! $dataSheet instanceof Worksheet) {
                throw new RuntimeException('Sheet DATA tidak dapat dibuat pada template Schedule Production.');
            }

            $workbook->addExternalSheet($dataSheet);
        } finally {
            $exportWorkbook->disconnectWorksheets();
        }

        return response()->streamDownload(function () use ($workbook): void {
            try {
                (new Xlsx($workbook))->save('php://output');
            } finally {
                $workbook->disconnectWorksheets();
            }
        }, 'template-schedule-produksi.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
