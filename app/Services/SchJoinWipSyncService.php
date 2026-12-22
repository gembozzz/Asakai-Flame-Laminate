<?php

namespace App\Services;

use App\Models\ItemMaster;
use App\Models\SchJoinWip;
use App\Models\SchProd;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SchJoinWipSyncService
{
    private const SPECIFICATION_FIELDS = [
        'foam_code',
        'foam_alt',
        'type_foam',
        'width',
        'thickness',
        'scrim',
        'scrim_code',
        'scrim_width',
        'wip_ft',
    ];

    public function sync(SchProd $productionRow): string
    {
        $productionRow = SchProd::query()
            ->with('header')
            ->lockForUpdate()
            ->findOrFail($productionRow->getKey());
        $joinWip = SchJoinWip::query()
            ->where('sch_prod_id', $productionRow->id)
            ->lockForUpdate()
            ->first();

        if ($productionRow->production_type === 'trial') {
            if ($joinWip) {
                $this->assertNoActivity($joinWip);
                $joinWip->delete();
            }

            return $joinWip ? 'deleted' : 'skipped';
        }

        $wipCode = trim((string) $productionRow->wip_code);
        if ($wipCode === '') {
            if ($joinWip) {
                $this->assertNoActivity($joinWip);
                $joinWip->delete();
            }

            return $joinWip ? 'deleted' : 'skipped';
        }

        $attributes = $this->desiredAttributes($productionRow, $wipCode);

        if (! $joinWip) {
            SchJoinWip::query()->create([
                'sch_prod_id' => $productionRow->id,
                'product_uid' => $productionRow->product_uid,
                ...$attributes,
            ]);

            return 'created';
        }

        $joinWip->fill($attributes);
        if (! $joinWip->isDirty()) {
            return 'skipped';
        }
        $joinWip->save();

        return 'updated';
    }

    public function preview(SchProd $productionRow): string
    {
        $productionRow->loadMissing('header');
        if ($productionRow->production_type === 'trial') {
            return SchJoinWip::query()->where('sch_prod_id', $productionRow->id)->exists()
                ? 'deleted'
                : 'skipped';
        }

        $wipCode = trim((string) $productionRow->wip_code);
        if ($wipCode === '') {
            return 'skipped';
        }

        $joinWip = SchJoinWip::query()->where('sch_prod_id', $productionRow->id)->first();
        if (! $joinWip) {
            return 'created';
        }

        $joinWip->fill($this->desiredAttributes($productionRow, $wipCode));

        return $joinWip->isDirty() ? 'updated' : 'skipped';
    }

    public function deleteForProductionRow(SchProd $productionRow): void
    {
        $joinWip = SchJoinWip::query()
            ->where('sch_prod_id', $productionRow->id)
            ->lockForUpdate()
            ->first();
        if (! $joinWip) {
            return;
        }

        $this->assertNoActivity($joinWip);
        $entryIds = DB::table('join_wip_entries')
            ->where('sch_join_wip_id', $joinWip->id)
            ->pluck('id');
        if ($entryIds->isNotEmpty() && Schema::hasTable('join_wip_entry_defects')) {
            DB::table('join_wip_entry_defects')
                ->whereIn('join_wip_entry_id', $entryIds)
                ->delete();
        }
        if ($entryIds->isNotEmpty() && Schema::hasTable('join_wip_entry_rolls')) {
            DB::table('join_wip_entry_rolls')
                ->whereIn('join_wip_entry_id', $entryIds)
                ->delete();
        }
        if ($entryIds->isNotEmpty() && Schema::hasTable('join_wip_entry_audits')) {
            DB::table('join_wip_entry_audits')
                ->whereIn('join_wip_entry_id', $entryIds)
                ->delete();
        }
        if (Schema::hasTable('join_wip_entries')) {
            DB::table('join_wip_entries')
                ->where('sch_join_wip_id', $joinWip->id)
                ->delete();
        }
        $joinWip->delete();
    }

    public function hasActivity(SchJoinWip $joinWip): bool
    {
        if ((float) $joinWip->actual_meter > 0 || (int) $joinWip->actual_roll > 0) {
            return true;
        }

        if ($joinWip->product_uid) {
            foreach (['join_wip_entries', 'join_wip_activities', 'join_wip_scans', 'join_fabric_activities', 'join_fabric_scans'] as $table) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'product_uid')
                    && $this->activeActivityQuery($table)->where('product_uid', $joinWip->product_uid)->exists()) {
                    return true;
                }
            }
        }

        foreach (['join_wip_entries', 'join_wip_activities', 'join_wip_scans', 'join_fabric_activities', 'join_fabric_scans'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach (['sch_join_wip_id', 'schedule_join_wip_id'] as $column) {
                if (Schema::hasColumn($table, $column)
                    && $this->activeActivityQuery($table)->where($column, $joinWip->id)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    private function activeActivityQuery(string $table)
    {
        $query = DB::table($table);
        if (Schema::hasColumn($table, 'canceled_at')) {
            $query->whereNull('canceled_at');
        }
        if (Schema::hasColumn($table, 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        return $query;
    }

    private function specificationFor(string $wipCode): array
    {
        $item = ItemMaster::query()
            ->whereNotNull('wip_code')
            ->whereRaw('LOWER(TRIM(wip_code)) = ?', [mb_strtolower($wipCode)])
            ->orderByDesc('id_barang')
            ->first();

        if ($item) {
            $parsedFoamCode = [];
            if (preg_match('/^[A-Z0-9]+?(\d{3})(\d{4})(\d+(?:\.\d+)?)$/i', trim((string) $item->foam_code), $matches)) {
                $parsedFoamCode = ['width' => $matches[2], 'thickness' => $matches[3]];
            }

            return [
                'foam_code' => $item->foam_code,
                'foam_alt' => $item->foam_alt,
                'type_foam' => $item->foam,
                'width' => $item->foam_width ?? ($parsedFoamCode['width'] ?? null),
                'thickness' => $parsedFoamCode['thickness'] ?? null,
                'scrim' => $item->backing,
                'scrim_code' => $item->scrim_code,
                'scrim_width' => $item->scrim_width,
                'wip_ft' => $item->ft,
            ];
        }

        $scheduled = DB::table('sch_wips')
            ->join('sch_wip_headers', 'sch_wip_headers.wip_id', '=', 'sch_wips.schwip_id')
            ->whereNull('sch_wip_headers.archived_at')
            ->whereRaw('LOWER(TRIM(sch_wips.wip_code)) = ?', [mb_strtolower($wipCode)])
            ->orderByDesc('sch_wip_headers.schedule_date')
            ->orderByDesc('sch_wip_headers.revisi')
            ->orderByDesc('sch_wips.id')
            ->first([
                'sch_wips.foam_code',
                'sch_wips.foam_alt',
                'sch_wips.type_foam',
                'sch_wips.width',
                'sch_wips.thickness',
                'sch_wips.scrim',
                'sch_wips.scrim_code',
                'sch_wips.scrim_width',
                'sch_wips.wip_ft',
            ]);

        return $scheduled
            ? array_combine(self::SPECIFICATION_FIELDS, array_values((array) $scheduled))
            : array_fill_keys(self::SPECIFICATION_FIELDS, null);
    }

    private function desiredAttributes(SchProd $productionRow, string $wipCode): array
    {
        return [
            'product_uid' => $productionRow->product_uid,
            'tanggal' => $productionRow->header->schedule_date->toDateString(),
            'no_urut' => $productionRow->no_urut,
            'wip_code' => $wipCode,
            ...$this->specificationFor($wipCode),
            'meter' => $productionRow->meter,
            'roll' => $productionRow->roll,
            'start_time' => $productionRow->start_time,
            'finish_time' => $productionRow->finish_time,
            'shift' => $productionRow->header->shift,
            'keterangan' => $productionRow->remark,
            'created_by' => $productionRow->created_by,
        ];
    }

    private function assertNoActivity(SchJoinWip $joinWip): void
    {
        if ($this->hasActivity($joinWip)) {
            throw ValidationException::withMessages([
                'items' => 'Hapus aktivitas Join WIP terlebih dahulu.',
            ]);
        }
    }

}
