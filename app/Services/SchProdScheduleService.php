<?php

namespace App\Services;

use App\Models\SchProd;
use App\Models\SchProdHeader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SchProdScheduleService
{
    public function __construct(
        private readonly SchJoinWipSyncService $joinWipSync,
        private readonly SchProdTimeCalculator $timeCalculator,
    ) {}

    public function create(array $validated, ?int $userId): SchProdHeader
    {
        return DB::transaction(fn (): SchProdHeader => $this->saveRevision($validated, $userId));
    }

    public function revise(SchProdHeader $source, array $validated, ?int $userId): SchProdHeader
    {
        return DB::transaction(function () use ($source, $validated, $userId): SchProdHeader {
            $lockedSource = SchProdHeader::query()
                ->with(['products.joinWip'])
                ->lockForUpdate()
                ->where('prod_id', $source->prod_id)
                ->firstOrFail();
            $this->assertActivityLocks($lockedSource, $validated['items']);

            return $this->saveRevision($validated, $userId);
        });
    }

    public function deleteRow(SchProd $row): void
    {
        DB::transaction(function () use ($row): void {
            $locked = SchProd::query()->lockForUpdate()->findOrFail($row->id);
            if ($locked->row_type === 'break') {
                throw ValidationException::withMessages([
                    'items' => 'Baris jeda dibuat otomatis dan tidak dapat dihapus satu per satu.',
                ]);
            }
            $this->joinWipSync->deleteForProductionRow($locked);
            $this->deleteSegmentsForProductionRow($locked);
            $locked->delete();
        });
    }

    public function deleteSchedule(string $prodId): void
    {
        DB::transaction(function () use ($prodId): void {
            $header = SchProdHeader::query()
                ->where('prod_id', $prodId)
                ->lockForUpdate()
                ->firstOrFail();
            $rows = SchProd::query()
                ->where('schprod_id', $header->prod_id)
                ->lockForUpdate()
                ->get();

            foreach ($rows as $row) {
                $this->joinWipSync->deleteForProductionRow($row);
                $this->deleteSegmentsForProductionRow($row);
                $row->delete();
            }

            $header->delete();
        });
    }

    private function deleteSegmentsForProductionRow(SchProd $row): void
    {
        if (! Schema::hasTable('sch_prod_segments')) {
            return;
        }

        DB::table('sch_prod_segments')
            ->where('sch_prod_id', $row->getKey())
            ->delete();
    }

    private function saveRevision(array $validated, ?int $userId): SchProdHeader
    {
        $date = $validated['schedule_date'];
        $shift = trim($validated['shift']);
        $latestHeaders = SchProdHeader::query()
            ->whereDate('schedule_date', $date)
            ->where('shift', $shift)
            ->lockForUpdate();
        $latestRevision = (clone $latestHeaders)->max('revisi');
        $revision = $latestRevision === null ? 0 : (int) $latestRevision + 1;
        $shiftSlug = (Str::slug($shift) ?: 'shift').'-'.substr(sha1(mb_strtolower($shift)), 0, 6);
        $prodId = 'prod-'.str_replace('-', '', substr($date, 2, 8)).'-'.$shiftSlug.'-r'.$revision;

        $header = SchProdHeader::query()->create([
            'prod_id' => $prodId,
            'schedule_date' => $date,
            'shift' => $shift,
            'revisi' => $revision,
            'created_by' => $userId,
        ]);

        $items = array_map(function (array $item): array {
            $item['meter'] = $item['total_meter'] ?? $item['meter'] ?? null;
            $item['roll'] = $item['total_roll'] ?? $item['roll'] ?? null;
            $item['roll'] = $this->plannedRoll($item);
            $item['preparation_menit'] = is_numeric($item['preparation_menit'] ?? null)
                ? max(0, (int) $item['preparation_menit'])
                : 0;
            unset($item['total_meter'], $item['total_roll'], $item['product_group'], $item['segments']);

            return $item;
        }, array_values($validated['items']));
        $schedule = $this->timeCalculator->calculate($items);

        foreach ($items as $index => $item) {
            $time = $schedule['products'][$index];
            $row = $header->items()->create([
                'no_urut' => $index + 1,
                'row_type' => 'product',
                'break_label' => null,
                'start_time' => $time['start_time'],
                'finish_time' => $time['finish_time'],
                'time_status' => $time['time_status'],
                'id_barang' => $item['id_barang'],
                'no_setting' => $item['no_setting'] ?? null,
                'customer' => $item['customer'] ?? null,
                'model' => $item['model'] ?? null,
                'fabric_code' => trim((string) ($item['fabric_code'] ?? '')) ?: null,
                'fabric' => $item['fabric'] ?? null,
                'color' => $item['color'] ?? null,
                'ft' => $item['ft'] ?? null,
                'foam' => $item['foam'] ?? null,
                'size_foam' => $item['size_foam'] ?? null,
                'tricot' => $item['tricot'] ?? null,
                'wip_code' => $item['wip_code'] ?? null,
                'foam_code' => $item['foam_code'] ?? null,
                'foam_alt' => $item['foam_alt'] ?? null,
                'scrim_code' => $item['scrim_code'] ?? null,
                'qty_roll' => $item['qty_roll'] ?? null,
                'speed' => $item['speed'] ?? null,
                'preparation_menit' => $item['preparation_menit'],
                'meter' => $item['meter'] ?? null,
                'roll' => $item['roll'],
                'remark' => $item['remark'] ?? null,
                'created_by' => $userId,
            ]);

            $row->segments()->createMany($time['segments']);
            $this->joinWipSync->sync($row);
        }

        foreach ($schedule['pauses'] as $pause) {
            $header->items()->create([
                'no_urut' => null,
                'row_type' => 'break',
                'break_label' => $pause['label'],
                'start_time' => $pause['start_time'],
                'finish_time' => $pause['finish_time'],
                'time_status' => 'scheduled',
                'id_barang' => null,
                'created_by' => $userId,
            ]);
        }

        return $header;
    }

    private function assertActivityLocks(SchProdHeader $source, array $items): void
    {
        $joinWipsBySequence = $source->products->keyBy('no_urut');
        foreach (array_values($items) as $index => $item) {
            $existing = $joinWipsBySequence->get($index + 1);
            $joinWip = $existing?->joinWip;
            if (! $joinWip || ! $this->joinWipSync->hasActivity($joinWip)) {
                continue;
            }

            $submittedWipCode = trim((string) ($item['wip_code'] ?? ''));
            $this->joinWipSync->assertRevisionUnchanged($joinWip, $submittedWipCode);
        }

        foreach ($source->products as $existing) {
            if (! $existing->joinWip || ! $this->joinWipSync->hasActivity($existing->joinWip)) {
                continue;
            }

            if (! array_key_exists($existing->no_urut - 1, array_values($items))) {
                throw ValidationException::withMessages([
                    'items' => 'Schedule Join WIP yang sudah memiliki aktivitas tidak dapat dihapus.',
                ]);
            }
        }

    }

    private function plannedRoll(array $item): ?int
    {
        if (isset($item['roll']) && $item['roll'] !== '') {
            return (int) $item['roll'];
        }

        $meter = $item['meter'] ?? null;
        $quantityPerRoll = $item['qty_roll'] ?? null;
        if (! is_numeric($meter) || ! is_numeric($quantityPerRoll) || (float) $quantityPerRoll <= 0) {
            return null;
        }

        return (int) ceil((float) $meter / (float) $quantityPerRoll);
    }
}
