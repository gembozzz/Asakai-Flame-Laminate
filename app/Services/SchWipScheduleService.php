<?php

namespace App\Services;

use App\Models\SchWip;
use App\Models\SchWipHeader;
use App\Models\WarehouseWip;
use App\Support\ScheduleShift;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SchWipScheduleService
{
    public function create(array $validated, array $details): SchWipHeader
    {
        $validated['shift'] = trim($validated['shift']);

        return DB::transaction(fn (): SchWipHeader => $this->saveRevision($validated, $details));
    }

    public function revise(SchWipHeader $source, array $validated, array $details): SchWipHeader
    {
        return DB::transaction(function () use ($source, $validated, $details): SchWipHeader {
            if ($details === []) {
                throw ValidationException::withMessages([
                    'items' => 'Tambahkan minimal satu baris WIP.',
                ]);
            }

            $lockedSource = SchWipHeader::query()
                ->lockForUpdate()
                ->findOrFail($source->wip_id);
            if ($lockedSource->archived_at !== null) {
                throw ValidationException::withMessages([
                    'schedule' => 'Jadwal yang diarsipkan harus dipulihkan sebelum dapat direvisi.',
                ]);
            }

            $latestRevision = SchWipHeader::query()
                ->whereDate('schedule_date', $lockedSource->schedule_date->toDateString())
                ->when(
                    $lockedSource->shift === null,
                    fn ($query) => $query->whereNull('shift'),
                    fn ($query) => $query->where('shift', $lockedSource->shift),
                )
                ->whereNull('archived_at')
                ->orderByDesc('revisi')
                ->value('wip_id');
            if ($latestRevision !== $lockedSource->wip_id) {
                throw ValidationException::withMessages([
                    'schedule' => 'Jadwal ini sudah memiliki revisi yang lebih baru. Muat ulang halaman sebelum membuat revisi.',
                ]);
            }

            $validated['schedule_date'] = $lockedSource->schedule_date->toDateString();
            $validated['shift'] = $lockedSource->shift;

            $sourceItems = $lockedSource->items()
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $submittedIds = collect($details)
                ->pluck('id')
                ->filter()
                ->map(fn ($id): int => (int) $id);

            if ($submittedIds->diff($sourceItems->keys())->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Baris WIP yang dipilih tidak termasuk dalam jadwal ini.',
                ]);
            }

            foreach ($details as $detail) {
                if ($detail['id'] === null) {
                    continue;
                }

                $existing = $sourceItems->get((int) $detail['id']);
                if (! $existing) {
                    throw ValidationException::withMessages([
                        'items' => 'Baris WIP yang dipilih tidak termasuk dalam jadwal ini.',
                    ]);
                }
            }

            return $this->saveRevision($validated, $details, $sourceItems);
        });
    }

    public function canPermanentlyDeleteSchedule(SchWipHeader $header): bool
    {
        $headers = $this->scheduleHeaders($header)->get();
        if ($headers->isEmpty() || $headers->contains(fn (SchWipHeader $revision): bool => $revision->archived_at === null)) {
            return false;
        }

        $items = SchWip::query()
            ->whereIn('schwip_id', $headers->pluck('wip_id'))
            ->get();

        return ! $items->contains(fn (SchWip $item): bool => $this->hasInStockInventory($item));
    }

    public function permanentlyDeleteSchedule(string $wipId): void
    {
        DB::transaction(function () use ($wipId): void {
            $source = SchWipHeader::query()
                ->where('wip_id', $wipId)
                ->lockForUpdate()
                ->firstOrFail();
            $headers = $this->scheduleHeaders($source)
                ->lockForUpdate()
                ->get();

            if ($headers->isEmpty() || $headers->contains(fn (SchWipHeader $revision): bool => $revision->archived_at === null)) {
                throw ValidationException::withMessages([
                    'schedule' => 'Jadwal harus diarsipkan sebelum dapat dihapus permanen.',
                ]);
            }

            $items = SchWip::query()
                ->whereIn('schwip_id', $headers->pluck('wip_id'))
                ->lockForUpdate()
                ->get();
            if ($items->contains(fn (SchWip $item): bool => $this->hasInStockInventory($item))) {
                throw ValidationException::withMessages([
                    'schedule' => 'Jadwal masih memiliki stok WIP aktif di warehouse dan tidak dapat dihapus permanen.',
                ]);
            }

            $this->detachOperationalHistory($items);
            SchWipHeader::query()->whereIn('wip_id', $headers->pluck('wip_id'))->delete();
        });
    }

    private function saveRevision(array $validated, array $details, ?Collection $sourceItems = null): SchWipHeader
    {
        $date = $validated['schedule_date'];
        $shift = $validated['shift'];
        $headers = SchWipHeader::query()
            ->whereDate('schedule_date', $date)
            ->where('shift', $shift)
            ->lockForUpdate();
        $latestRevision = (clone $headers)->max('revisi');
        $revision = $latestRevision === null ? 0 : (int) $latestRevision + 1;
        $shiftIndex = array_search($shift, ScheduleShift::OPTIONS, true);
        $wipId = $shiftIndex === false
            ? 'wip-'.str_replace('-', '', substr($date, 2, 8)).'-'.(Str::slug((string) $shift) ?: 'shift').'-r'.$revision
            : 'PWS'.($shiftIndex + 1).'-'.str_replace('-', '', substr($date, 2, 8)).'-R'.$revision;

        $header = new SchWipHeader;
        $header->forceFill([
            'wip_id' => $wipId,
            'schedule_date' => $date,
            'shift' => $shift,
            'revisi' => $revision,
        ]);
        $header->save();

        foreach (array_values($details) as $detail) {
            $attributes = $detail['attributes'];
            $sourceItem = $detail['id'] !== null ? $sourceItems?->get((int) $detail['id']) : null;
            if ($sourceItem) {
                $attributes['start'] = $sourceItem->start;
                $attributes['finish'] = $sourceItem->finish;
                $attributes['no_setting'] = $sourceItem->no_setting;
            }

            $header->items()->create($attributes);
        }

        return $header;
    }

    public function hasInStockInventory(SchWip $item): bool
    {
        if (! Schema::hasTable('warehouse_wips') || ! Schema::hasColumn('warehouse_wips', 'sch_wip_id')) {
            return false;
        }

        $inventory = DB::table('warehouse_wips')
            ->where('sch_wip_id', $item->getKey())
            ->where('status', WarehouseWip::STATUS_IN_STOCK);

        if (Schema::hasColumn('warehouse_wips', 'qty_remaining')) {
            $inventory->where('qty_remaining', '>', 0);
        }

        return $inventory->exists();
    }

    private function detachOperationalHistory(Collection $items): void
    {
        foreach ($items as $item) {
            $snapshots = [
                'schedule_id_snapshot' => $item->schwip_id,
                'wip_code_snapshot' => $item->wip_code,
                'wip_type_snapshot' => $item->wip_type,
                'foam_code_snapshot' => $item->foam_code,
            ];
            foreach (['join_foam_scans', 'join_foam_trial_usages'] as $table) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'wip_schedule_item_id')) {
                    continue;
                }

                $attributes = ['wip_schedule_item_id' => null];
                foreach ($snapshots as $column => $value) {
                    if (Schema::hasColumn($table, $column)) {
                        $attributes[$column] = $value;
                    }
                }
                DB::table($table)
                    ->where('wip_schedule_item_id', $item->getKey())
                    ->update($attributes);
            }

            if (Schema::hasTable('warehouse_wips') && Schema::hasColumn('warehouse_wips', 'sch_wip_id')) {
                DB::table('warehouse_wips')
                    ->where('sch_wip_id', $item->getKey())
                    ->update(['sch_wip_id' => null]);
            }
        }
    }

    private function scheduleHeaders(SchWipHeader $header)
    {
        return SchWipHeader::query()
            ->whereDate('schedule_date', $header->schedule_date->toDateString())
            ->where('shift', $header->shift);
    }

}
