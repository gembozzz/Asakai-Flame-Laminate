<?php

namespace App\Exports;

use Symfony\Component\HttpFoundation\StreamedResponse;

class SchWipScheduleImportTemplateExport
{
    private const TEMPLATE_ROW_COUNT = 40;

    public function download(): StreamedResponse
    {
        $items = array_map(fn (int $number): array => [
            'no' => $number,
            'start' => '',
            'finish' => '',
            'no_setting' => '',
            'wip_code' => '',
            'foam_code' => '',
            'type_foam' => '',
            'qty_foam' => '',
            'width' => '',
            'thickness' => '',
            'scrim' => '',
            'scrim_width' => '',
            'wip_ft' => '',
            'roll_wip' => '',
            'meter_wip' => '',
            'actual' => '',
            'keterangan' => '',
        ], range(1, self::TEMPLATE_ROW_COUNT));

        return (new SchWipExport([
            'groups' => [[
                'date_header' => 'HARI / TANGGAL :',
                'shift' => '',
                'display_revisions' => [0],
                'revisions' => [0],
                'revision' => 0,
                'wip_id' => '',
                'items' => $items,
                'total_roll' => 0,
                'total_meter' => 0,
                'sheet_title' => 'SCHEDULE WIP',
            ]],
        ]))->download('template-schedule-wip.xlsx');
    }
}
