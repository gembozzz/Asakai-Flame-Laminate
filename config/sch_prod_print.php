<?php

$columnWidths = [
    'A' => 5,
    'B' => 7,
    'C' => 7,
    'D' => 8.2,
    'E' => 9,
    'F' => 23.8,
    'G' => 25.3,
    'H' => 15.2,
    'I' => 4.3,
    'J' => 11,
    'K' => 18,
    'L' => 31.9,
    'M' => 9,
    'N' => 8,
    'O' => 7.3,
    'P' => 15.1,
];
$columnTotal = array_sum($columnWidths);
$columnPercentages = [];
foreach ($columnWidths as $column => $width) {
    $columnPercentages[$column] = rtrim(rtrim(number_format($width / $columnTotal * 100, 8, '.', ''), '0'), '.');
}

$printScale = 70 / 100;
$referencePdfWidthMm = 279.4;
$rowScale = $printScale * ($referencePdfWidthMm / 297);
$qrWidthMm = 64 * 25.4 / 96 * $printScale;
$rowHeightsPt = [
    'company_first' => 15,
    'company_second' => 12.6,
    'title' => 26.4,
    'date' => 18,
    'heading' => 16.05,
    'data' => 14.4,
    'total' => 11.4,
];
$rowHeightsMm = [];
foreach ($rowHeightsPt as $row => $height) {
    $rowHeightsMm[$row] = $height * $rowScale * 25.4 / 72;
}
$rowHeightsMm['company_block'] = ($rowHeightsPt['company_first'] + $rowHeightsPt['company_second'])
    * $rowScale * 25.4 / 72;
$rowHeightsMm['signature_title'] = 13.95 * $rowScale * 25.4 / 72;
$rowHeightsMm['signature_label'] = 12.6 * $rowScale * 25.4 / 72;
$rowHeightsMm['signature_box'] = 36 * $rowScale * 25.4 / 72;
$rowHeightsMm['signature_footer'] = 13.95 * $rowScale * 25.4 / 72;
$rowHeightsContentMm = [
    'heading' => $rowHeightsMm['heading'] - (0.5 * 25.4 / 96),
    'data' => $rowHeightsMm['data'] - (0.5 * 25.4 / 96),
    'total' => $rowHeightsMm['total'] - (0.5 * 25.4 / 96),
];

$fontSizesPt = [
    'company' => 11 * $printScale,
    'shift' => 10 * $printScale,
    'title' => 22 * $printScale,
    'date' => 11 * $printScale,
    'table' => 8 * $printScale,
    'total' => 8 * $printScale,
];

return [
    'template' => 'storage/app/templates/schedule-production.xlsx',
    'page' => [
        'width_mm' => 297,
        'height_mm' => 210,
        'orientation' => 'landscape',
        'margins_mm' => [
            'top' => 6.35,
            'right' => 5.08,
            'bottom' => 6.35,
            'left' => 5.08,
        ],
        'header_footer_margins_mm' => [
            'header' => 2.54,
            'footer' => 2.54,
        ],
        'reference_pdf_width_mm' => $referencePdfWidthMm,
        'print_scale' => $printScale,
        'pdf_row_scale' => $rowScale,
        'template_scale_percent' => 70,
    ],
    'qr_width_mm' => $qrWidthMm,
    'column_widths' => $columnWidths,
    'column_total_width' => $columnTotal,
    'column_percentages' => $columnPercentages,
    'row_heights_pt' => $rowHeightsPt,
    'row_heights_mm' => $rowHeightsMm,
    'row_heights_content_mm' => $rowHeightsContentMm,
    'font_sizes_pt' => $fontSizesPt,
    'styles' => [
        'A1' => [
            'font' => ['name' => 'Arial', 'size_pt' => 11, 'bold' => false],
            'alignment' => ['horizontal' => 'general', 'vertical' => 'center', 'wrap' => true],
            'fill' => null,
            'border' => 'none',
        ],
        'I1' => [
            'font' => ['name' => 'Arial', 'size_pt' => 10, 'bold' => true],
            'alignment' => ['horizontal' => 'right', 'vertical' => 'center', 'wrap' => true],
            'fill' => null,
            'border' => 'none',
        ],
        'A3' => [
            'font' => ['name' => 'Arial', 'size_pt' => 22, 'bold' => true],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrap' => true],
            'fill' => null,
            'border' => 'none',
        ],
        'A4' => [
            'font' => ['name' => 'Arial', 'size_pt' => 11, 'bold' => false],
            'alignment' => ['horizontal' => 'left', 'vertical' => 'center', 'wrap' => true],
            'fill' => null,
            'border' => 'none',
        ],
        'A5' => [
            'font' => ['name' => 'Arial', 'size_pt' => 8, 'bold' => false],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrap' => true],
            'fill' => null,
            'border' => 'thin #000000',
        ],
        'D5' => [
            'font' => ['name' => 'Arial', 'size_pt' => 8, 'bold' => false],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrap' => true],
            'fill' => '#FFF2CC',
            'border' => 'thin #000000',
        ],
        'D13' => [
            'font' => ['name' => 'Arial', 'size_pt' => 8, 'bold' => false],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrap' => true],
            'fill' => '#FFF2CC',
            'border' => 'thin #000000',
        ],
        'E13' => [
            'font' => ['name' => 'Arial', 'size_pt' => 8, 'bold' => false],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrap' => true],
            'fill' => '#FFF2CC',
            'border' => 'thin #000000',
        ],
        'M5' => [
            'font' => ['name' => 'Arial', 'size_pt' => 8, 'bold' => false],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrap' => true],
            'fill' => '#F2DBDB',
            'border' => 'thin #000000',
        ],
        'O5' => [
            'font' => ['name' => 'Arial', 'size_pt' => 8, 'bold' => false],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrap' => true],
            'fill' => '#00B050',
            'border' => 'thin #000000',
        ],
        'A7' => [
            'font' => ['name' => 'Arial', 'size_pt' => 8, 'bold' => false],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrap' => true],
            'fill' => null,
            'border' => 'thin #000000',
        ],
        'M7' => [
            'font' => ['name' => 'Arial', 'size_pt' => 8, 'bold' => false],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrap' => true],
            'fill' => '#F2DBDB',
            'border' => 'thin #000000',
        ],
        'O7' => [
            'font' => ['name' => 'Arial', 'size_pt' => 8, 'bold' => false],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrap' => true],
            'fill' => '#00B050',
            'border' => 'thin #000000',
        ],
        'M49' => [
            'font' => ['name' => 'Arial', 'size_pt' => 8, 'bold' => true],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrap' => true],
            'fill' => '#F2DBDB',
            'border' => 'thin #000000',
        ],
        'O49' => [
            'font' => ['name' => 'Arial', 'size_pt' => 8, 'bold' => true],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrap' => true],
            'fill' => '#00B050',
            'border' => 'thin #000000',
        ],
        'O50' => [
            'font' => ['name' => 'Arial', 'size_pt' => 8, 'bold' => false],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrap' => true],
            'fill' => null,
            'border' => 'thin #000000',
        ],
    ],
];
