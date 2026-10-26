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
                ...$attributes,
            ]);

            return 'created';
        }

        $this->assertSpecificationsMayChange($joinWip, $attributes);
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
        $wipCode = trim((string) $productionRow->wip_code);
        if ($wipCode === '') {
            return 'skipped';
        }

        $joinWip = SchJoinWip::query()->where('sch_prod_id', $productionRow->id)->first();
        if (! $joinWip) {
            return 'created';
        }

        try {
            $this->assertSpecificationsMayChange($joinWip, $this->desiredAttributes($productionRow, $wipCode));
        } catch (ValidationException) {
            return 'skipped';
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
        $joinWip->delete();
    }

    public function hasActivity(SchJoinWip $joinWip): bool
    {
        if ((float) $joinWip->actual_meter > 0 || (int) $joinWip->actual_roll > 0) {
            return true;
        }

        foreach (['join_wip_entries', 'join_wip_activities', 'join_wip_scans', 'join_fabric_activities', 'join_fabric_scans'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach (['sch_join_wip_id', 'schedule_join_wip_id'] as $column) {
                if (Schema::hasColumn($table, $column)
                    && DB::table($table)->where($column, $joinWip->id)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    public function assertRevisionUnchanged(SchJoinWip $joinWip, string $wipCode): void
    {
        if (! $this->hasActivity($joinWip)) {
            return;
        }

        $attributes = ['wip_code' => trim($wipCode), ...$this->specificationFor(trim($wipCode))];
        foreach (['wip_code', ...self::SPECIFICATION_FIELDS] as $field) {
            if ($this->normalized($joinWip->{$field}) !== $this->normalized($attributes[$field] ?? null)) {
                throw ValidationException::withMessages([
                    'items' => 'WIP Code dan spesifikasi tidak dapat diubah karena Schedule Join WIP sudah memiliki aktivitas.',
                ]);
            }
        }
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

    private function assertSpecificationsMayChange(SchJoinWip $joinWip, array $attributes): void
    {
        if (! $this->hasActivity($joinWip)) {
            return;
        }

        foreach (['wip_code', ...self::SPECIFICATION_FIELDS] as $field) {
            if ($this->normalized($joinWip->{$field}) !== $this->normalized($attributes[$field] ?? null)) {
                throw ValidationException::withMessages([
                    'items' => 'WIP Code dan spesifikasi tidak dapat diubah karena Schedule Join WIP sudah memiliki aktivitas.',
                ]);
            }
        }
    }

    private function assertNoActivity(SchJoinWip $joinWip): void
    {
        if ($this->hasActivity($joinWip)) {
            throw ValidationException::withMessages([
                'items' => 'Hapus aktivitas Join WIP terlebih dahulu.',
            ]);
        }
    }

    private function normalized(mixed $value): string
    {
        return mb_strtolower(trim((string) $value));
    }
}
