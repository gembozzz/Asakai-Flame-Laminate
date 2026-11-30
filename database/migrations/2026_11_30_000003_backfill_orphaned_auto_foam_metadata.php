<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('warehouse_foams as foam')
            ->leftJoin('join_foam_scans as scans', 'scans.id', '=', 'foam.auto_ref')
            ->leftJoin('sch_wips as wip', 'wip.id', '=', 'scans.wip_schedule_item_id')
            ->where('foam.source', 'auto_scan')
            ->orderBy('foam.id')
            ->select([
                'foam.id',
                'foam.foam_code',
                'foam.type_foam',
                'foam.size_foam',
                'foam.received_at',
                'foam.auto_created_at',
                'scans.scanned_at',
                'scans.foam_code_scan',
                'scans.barcode_raw',
                'wip.wip_code',
                'wip.type_foam as schedule_type_foam',
            ])
            ->chunk(200, function ($foams): void {
                foreach ($foams as $foam) {
                    $scanFoamCode = trim((string) $foam->foam_code_scan);
                    $sourceFoamCode = $scanFoamCode !== ''
                        ? $scanFoamCode
                        : trim((string) $foam->foam_code);

                    $itemMaster = filled($foam->wip_code)
                        ? DB::table('item_masters')
                            ->whereRaw('LOWER(TRIM(wip_code)) = ?', [mb_strtolower(trim($foam->wip_code))])
                            ->orderByDesc('id_barang')
                            ->first(['foam', 'foam_code', 'foam_width'])
                        : null;

                    if ($itemMaster === null && $sourceFoamCode !== '') {
                        $matches = DB::table('item_masters')
                            ->whereRaw('LOWER(TRIM(foam_code)) = ?', [mb_strtolower($sourceFoamCode)])
                            ->select('foam', 'foam_code', 'foam_width')
                            ->distinct()
                            ->get();

                        if ($matches->count() === 1) {
                            $itemMaster = $matches->first();
                        }
                    }

                    $sizeFoam = $this->sizeFromFoamCode($sourceFoamCode, $itemMaster, $foam->barcode_raw);
                    $typeFoam = trim((string) ($itemMaster->foam ?? $foam->schedule_type_foam ?? ''));
                    $updates = [];

                    if (blank($foam->type_foam) && $typeFoam !== '') {
                        $updates['type_foam'] = $typeFoam;
                    }
                    if (blank($foam->size_foam) && $sizeFoam !== null) {
                        $updates['size_foam'] = $sizeFoam;
                    }
                    if ($foam->received_at === null) {
                        $updates['received_at'] = $foam->scanned_at ?? $foam->auto_created_at;
                    }
                    if ($updates !== []) {
                        DB::table('warehouse_foams')->where('id', $foam->id)->update($updates);
                    }
                }
            });
    }

    public function down(): void
    {
        // Backfilled values are retained because later edits may have replaced them.
    }

    private function sizeFromFoamCode(string $foamCode, ?object $itemMaster, ?string $barcode): ?string
    {
        if (preg_match('/^.*?(\d{3})(\d{4})(\d+(?:[.,]\d+)?)$/i', trim($foamCode), $matches)) {
            $quantity = (float) $matches[1];
            $width = strcasecmp(trim((string) ($itemMaster->foam_code ?? '')), $foamCode) === 0
                && is_numeric($itemMaster->foam_width ?? null)
                ? (float) $itemMaster->foam_width
                : (float) $matches[2];
            $thickness = (float) str_replace(',', '.', $matches[3]);

            return $this->formatNumber($quantity * 1000)
                .'X'.$this->formatNumber($width)
                .'X'.$this->formatNumber($thickness);
        }

        $segments = explode('|', (string) $barcode);

        return trim((string) ($segments[5] ?? '')) !== '' ? trim($segments[5]) : null;
    }

    private function formatNumber(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }
};
