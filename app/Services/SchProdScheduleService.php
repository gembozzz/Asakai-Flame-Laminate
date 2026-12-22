<?php

namespace App\Services;

use App\Models\SchJoinWip;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Models\SchProdSlice;
use App\Support\ProductionRealtimeNotifier;
use App\Support\ScheduleShift;
use App\Support\SchProdSliceType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SchProdScheduleService
{
    private readonly SchProdHistoryService $historyService;
    private readonly SchProdCarryoverService $carryoverService;

    private const SNAPSHOT_FIELDS = [
        'production_type',
        'id_barang',
        'no_setting',
        'customer',
        'model',
        'fabric_code',
        'fabric',
        'color',
        'ft',
        'foam',
        'size_foam',
        'tricot',
        'wip_code',
        'foam_code',
        'foam_alt',
        'scrim_code',
        'qty_roll',
        'speed',
    ];

    private const AUDIT_FIELDS = [
        ...self::SNAPSHOT_FIELDS,
        'preparation_menit',
        'duration_minutes',
        'meter',
        'roll',
        'remark',
    ];

    public function __construct(
        private readonly SchJoinWipSyncService $joinWipSync,
        private readonly SchProdTimeCalculator $timeCalculator,
        ?SchProdHistoryService $historyService = null,
        ?SchProdCarryoverService $carryoverService = null,
    ) {
        $this->historyService = $historyService ?? new SchProdHistoryService;
        $this->carryoverService = $carryoverService ?? new SchProdCarryoverService;
    }

    public function create(array $validated, ?int $userId): SchProdHeader
    {
        return DB::transaction(function () use ($validated, $userId): SchProdHeader {
            $header = $this->saveRevision($validated, $userId);
            ProductionRealtimeNotifier::dispatchAfterCommit($header->schedule_date->toDateString(), 'schedule');

            return $header;
        });
    }

    public function revise(
        SchProdHeader $source,
        array $validated,
        ?int $userId,
        bool $allowUrgent = false,
        bool $allowUrgentRemoval = false,
        bool $deferScheduleSlices = false,
    ): SchProdHeader {
        return DB::transaction(function () use (
            $source,
            $validated,
            $userId,
            $allowUrgent,
            $allowUrgentRemoval,
            $deferScheduleSlices,
        ): SchProdHeader {
            $lockedSource = SchProdHeader::query()
                ->with(['products.joinWip'])
                ->lockForUpdate()
                ->where('prod_id', $source->prod_id)
                ->firstOrFail();
            $latestHeader = SchProdHeader::query()
                ->whereDate('schedule_date', $lockedSource->schedule_date->toDateString())
                ->where('shift', $lockedSource->shift)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->firstOrFail();
            if ((int) $latestHeader->getKey() !== (int) $lockedSource->getKey()) {
                $revisedBy = $latestHeader->created_by
                    ? DB::table('users')->where('id', $latestHeader->created_by)->value('name')
                    : null;
                $revisedBy = $revisedBy ?: 'pengguna lain';

                throw ValidationException::withMessages([
                    'base_revision' => "Jadwal sudah direvisi oleh {$revisedBy}. Muat ulang untuk melihat perubahan.",
                ]);
            }
            $baseRevision = (int) ($validated['base_revision'] ?? $source->revisi);
            if ($latestHeader->revisi !== $baseRevision) {
                $revisedBy = $latestHeader->created_by
                    ? DB::table('users')->where('id', $latestHeader->created_by)->value('name')
                    : null;
                $revisedBy = $revisedBy ?: 'pengguna lain';

                throw ValidationException::withMessages([
                    'base_revision' => "Jadwal sudah direvisi oleh {$revisedBy}. Muat ulang untuk melihat perubahan.",
                ]);
            }
            $baseVersion = (int) ($validated['base_schedule_version'] ?? $latestHeader->schedule_version);
            if ($latestHeader->schedule_version !== $baseVersion) {
                throw ValidationException::withMessages([
                    'base_schedule_version' => 'Jadwal berubah saat form revisi dibuka. Muat ulang untuk melihat perubahan.',
                ]);
            }
            $orderedSourceProducts = $lockedSource->products->sortBy('no_urut')->values();
            $sourceProducts = $orderedSourceProducts
                ->groupBy(fn (SchProd $product): string => (string) ($product->product_uid ?: 'row-'.$product->getKey()))
                ->map(function (Collection $rows): SchProd {
                    $product = clone $rows->first();
                    $product->setAttribute('meter', $rows->sum('meter'));
                    $product->setAttribute('roll', $rows->sum('roll'));

                    return $product;
                });
            $sourceOrder = $sourceProducts->keys()->values()->all();
            $submittedOrder = collect($validated['items'])
                ->map(fn (array $item): string => (string) ($item['product_uid'] ?? ''))
                ->filter()
                ->values()
                ->all();
            $submittedPositions = collect($validated['items'])
                ->mapWithKeys(fn (array $item, int $index): array => filled($item['product_uid'] ?? null)
                    ? [(string) $item['product_uid'] => $index]
                    : []);
            $orderChanged = $sourceOrder !== $submittedOrder
                || collect($sourceOrder)->contains(
                    fn (string $uid, int $index): bool => $submittedPositions->get($uid) !== $index,
                );
            $preserveRegularNumbers = ! $orderChanged && ($allowUrgent || $sourceProducts->contains(
                fn (SchProd $product): bool => (bool) $product->is_urgent,
            ));
            $sourceHistories = [];
            $this->assertCarryoversAreValid($lockedSource, $validated['items'], $sourceProducts);
            $this->assertRevisionChangesAllowed(
                $sourceProducts,
                $validated['items'],
                $sourceHistories,
                $allowUrgentRemoval,
            );
            $revision = $this->saveRevision(
                $validated,
                $userId,
                $sourceProducts,
                $allowUrgent,
                $preserveRegularNumbers,
                $lockedSource->archived_at !== null,
                $sourceHistories,
                $deferScheduleSlices,
            );
            ProductionRealtimeNotifier::dispatchAfterCommit($revision->schedule_date->toDateString(), 'schedule');

            return $revision;
        });
    }

    public function deleteRow(SchProd $row): void
    {
        DB::transaction(function () use ($row): void {
            $header = SchProdHeader::query()
                ->where('prod_id', $row->schprod_id)
                ->lockForUpdate()
                ->firstOrFail();
            $locked = SchProd::query()->lockForUpdate()->findOrFail($row->id);
            if ($locked->row_type === 'break') {
                throw ValidationException::withMessages([
                    'items' => 'Baris jeda dibuat otomatis dan tidak dapat dihapus satu per satu.',
                ]);
            }
            $this->assertProductHasNoHistory($locked);
            $productRowsQuery = SchProd::query()
                ->where('schprod_id', $locked->schprod_id);
            if ($locked->product_uid) {
                $productRowsQuery->where('product_uid', $locked->product_uid);
            } else {
                $productRowsQuery->whereKey($locked->getKey());
            }
            $productRows = $productRowsQuery->lockForUpdate()->get();
            foreach ($productRows as $productRow) {
                $this->joinWipSync->deleteForProductionRow($productRow);
                $this->deleteSegmentsForProductionRow($productRow);
                $productRow->delete();
            }
            ProductionRealtimeNotifier::dispatchAfterCommit($header->schedule_date->toDateString(), 'schedule');
        });
    }

    public function archiveSchedule(string $prodId): void
    {
        DB::transaction(function () use ($prodId): void {
            $header = SchProdHeader::query()
                ->where('prod_id', $prodId)
                ->lockForUpdate()
                ->firstOrFail();
            SchProdHeader::query()
                ->whereDate('schedule_date', $header->schedule_date->toDateString())
                ->where('shift', $header->shift)
                ->whereNull('archived_at')
                ->update(['archived_at' => now()]);
            ProductionRealtimeNotifier::dispatchAfterCommit($header->schedule_date->toDateString(), 'schedule');
        });
    }

    public function restoreSchedule(string $prodId): bool
    {
        return DB::transaction(function () use ($prodId): bool {
            $header = SchProdHeader::query()
                ->where('prod_id', $prodId)
                ->lockForUpdate()
                ->firstOrFail();
            $headers = SchProdHeader::query()
                ->whereDate('schedule_date', $header->schedule_date->toDateString())
                ->where('shift', $header->shift)
                ->lockForUpdate();

            if ((clone $headers)->whereNull('archived_at')->exists()) {
                return false;
            }

            (clone $headers)
                ->whereNotNull('archived_at')
                ->update(['archived_at' => null]);
            ProductionRealtimeNotifier::dispatchAfterCommit($header->schedule_date->toDateString(), 'schedule');

            return true;
        });
    }

    public function canPermanentlyDeleteSchedule(SchProdHeader $header): bool
    {
        $headers = $this->scheduleHeaders($header)->get();
        if ($headers->isEmpty() || $headers->contains(fn (SchProdHeader $revision): bool => $revision->archived_at === null)) {
            return false;
        }

        $rows = SchProd::query()
            ->whereIn('schprod_id', $headers->pluck('prod_id'))
            ->get();

        return ! $this->scheduleHasOperationalHistory($headers, $rows);
    }

    public function permanentDeleteBlockReason(SchProdHeader $header): ?string
    {
        $headers = $this->scheduleHeaders($header)->get();
        if ($headers->isEmpty() || $headers->contains(fn (SchProdHeader $revision): bool => $revision->archived_at === null)) {
            return 'Jadwal harus diarsipkan sebelum dapat dihapus permanen.';
        }

        $rows = SchProd::query()
            ->whereIn('schprod_id', $headers->pluck('prod_id'))
            ->get();
        $activeFabricCount = $this->activeFabricHistoryCount($headers, $rows);
        if ($activeFabricCount > 0) {
            $finishGood = $this->activeFinishGoodSummary($headers, $rows);
            if ($finishGood['count'] > 0) {
                $meter = number_format((float) $finishGood['meter'], 0, ',', '.');
                return "Masih ada {$finishGood['count']} Finish Good aktif, tersisa {$meter} m, dan {$activeFabricCount} scan kain aktif pada revisi lama. Batalkan scan/Finish Good tersebut terlebih dahulu.";
            }

            return "Masih ada {$activeFabricCount} scan kain aktif. Batalkan scan di menu Join Fabric terlebih dahulu.";
        }

        return null;
    }

    public function permanentlyDeleteSchedule(string $prodId): void
    {
        DB::transaction(function () use ($prodId): void {
            $source = SchProdHeader::query()
                ->where('prod_id', $prodId)
                ->lockForUpdate()
                ->firstOrFail();
            $headers = $this->scheduleHeaders($source)
                ->lockForUpdate()
                ->get();

            if ($headers->isEmpty() || $headers->contains(fn (SchProdHeader $revision): bool => $revision->archived_at === null)) {
                throw ValidationException::withMessages([
                    'schedule' => 'Jadwal harus diarsipkan sebelum dapat dihapus permanen.',
                ]);
            }

            $rows = SchProd::query()
                ->whereIn('schprod_id', $headers->pluck('prod_id'))
                ->lockForUpdate()
                ->get();
            if ($this->scheduleHasOperationalHistory($headers, $rows)) {
                $reason = $this->permanentDeleteBlockReason($source);
                throw ValidationException::withMessages([
                    'schedule' => $reason ?? 'Jadwal memiliki riwayat operasional aktif dan tidak dapat dihapus permanen.',
                ]);
            }

            $headerIds = $headers->modelKeys();
            $prodIds = $headers->pluck('prod_id');
            if (Schema::hasTable('sch_prod_product_audits')) {
                DB::table('sch_prod_product_audits')->whereIn('prod_id', $prodIds)->delete();
            }
            $this->detachCanceledOperationalHistory($headers, $rows);
            $this->deleteJoinWipChildrenForProducts($rows->modelKeys());

            if (Schema::hasTable('sch_prod_slices')) {
                DB::table('sch_prod_slices')->whereIn('sch_prod_header_id', $headerIds)->delete();
            }
            if (Schema::hasTable('join_fabric_urgent_logs')) {
                DB::table('join_fabric_urgent_logs')->whereIn('sch_prod_header_id', $headerIds)->delete();
            }

            foreach ($rows as $row) {
                $this->deleteSegmentsForProductionRow($row);
                $row->delete();
            }

            SchProdHeader::query()->whereKey($headerIds)->delete();
            ProductionRealtimeNotifier::dispatchAfterCommit($source->schedule_date->toDateString(), 'schedule');
        });
    }

    private function scheduleHeaders(SchProdHeader $header)
    {
        return SchProdHeader::query()
            ->whereDate('schedule_date', $header->schedule_date->toDateString())
            ->where('shift', $header->shift);
    }

    private function scheduleHasOperationalHistory(Collection $headers, Collection $rows): bool
    {
        return $this->activeFabricHistoryCount($headers, $rows) > 0;
    }

    private function activeFinishGoodSummary(Collection $headers, Collection $rows): array
    {
        if (! Schema::hasTable('warehouse_finish_goods') || ! Schema::hasTable('join_fabric_scans')) {
            return ['count' => 0, 'meter' => 0];
        }

        $headerIds = $headers->modelKeys();
        $productIds = $rows->modelKeys();
        $productUids = $rows->pluck('product_uid')->filter()->unique()->values();
        $scanIds = DB::table('join_fabric_scans')
            ->where(function ($query) use ($headerIds, $productIds, $productUids): void {
                $query->whereIn('sch_prod_id', $productIds);
                if (Schema::hasColumn('join_fabric_scans', 'repair_header_id')) {
                    $query->orWhereIn('repair_header_id', $headerIds);
                }
                if (Schema::hasColumn('join_fabric_scans', 'product_uid')) {
                    $query->orWhereIn('product_uid', $productUids);
                }
            })
            ->whereNull('canceled_at')
            ->pluck('id');
        if ($scanIds->isEmpty()) {
            return ['count' => 0, 'meter' => 0];
        }

        $finishGoods = DB::table('warehouse_finish_goods')
            ->whereIn('join_fabric_id', $scanIds)
            ->whereNull('deleted_at')
            ->where('qty_remaining', '>', 0);

        return [
            'count' => (int) (clone $finishGoods)->count(),
            'meter' => (float) (clone $finishGoods)->sum('qty_remaining'),
        ];
    }

    private function activeFabricHistoryCount(Collection $headers, Collection $rows): int
    {
        $headerIds = $headers->modelKeys();
        $productIds = $rows->modelKeys();
        $productUids = $rows->pluck('product_uid')->filter()->unique()->values();
        if (
            Schema::hasTable('join_fabric_scans')
        ) {
            return (int) DB::table('join_fabric_scans')
                ->where(function ($query) use ($headerIds, $productIds, $productUids): void {
                    $query->whereIn('sch_prod_id', $productIds);
                    if (Schema::hasColumn('join_fabric_scans', 'repair_header_id')) {
                        $query->orWhereIn('repair_header_id', $headerIds);
                    }
                    if (Schema::hasColumn('join_fabric_scans', 'product_uid')) {
                        $query->orWhereIn('product_uid', $productUids);
                    }
                })
                ->whereNull('canceled_at')
                ->when(
                    Schema::hasColumn('join_fabric_scans', 'deleted_at'),
                    fn ($query) => $query->whereNull('deleted_at'),
                )
                ->count();
        }

        return 0;
    }

    private function detachCanceledOperationalHistory(Collection $headers, Collection $rows): void
    {
        $headerIds = $headers->modelKeys();
        $productIds = $rows->modelKeys();
        $productUids = $rows->pluck('product_uid')->filter()->unique()->values();

        if (Schema::hasTable('join_fabric_scans')) {
            $detachedScans = DB::table('join_fabric_scans')
                ->where(function ($query) use ($headerIds, $productIds, $productUids): void {
                    $query->whereIn('sch_prod_id', $productIds);
                    if (Schema::hasColumn('join_fabric_scans', 'repair_header_id')) {
                        $query->orWhereIn('repair_header_id', $headerIds);
                    }
                    if (Schema::hasColumn('join_fabric_scans', 'product_uid')) {
                        $query->orWhereIn('product_uid', $productUids);
                    }
                });

            $updates = [];
            if (Schema::hasColumn('join_fabric_scans', 'sch_prod_id')) {
                $updates['sch_prod_id'] = null;
            }
            if (Schema::hasColumn('join_fabric_scans', 'repair_header_id')) {
                $updates['repair_header_id'] = null;
            }
            if (Schema::hasColumn('join_fabric_scans', 'repair_of_scan_id')) {
                $updates['repair_of_scan_id'] = null;
            }
            if ($updates !== []) {
                $detachedScans->update($updates);
            }
        }

        if (! Schema::hasTable('sch_join_wips')) {
            return;
        }

        $joinWipIds = SchJoinWip::query()
            ->whereIn('sch_prod_id', $productIds)
            ->pluck('id');
        if ($joinWipIds->isEmpty()) {
            return;
        }

        if (Schema::hasTable('join_wip_entries')) {
            $entryIds = DB::table('join_wip_entries')
                ->whereIn('sch_join_wip_id', $joinWipIds)
                ->pluck('id');
            if ($entryIds->isNotEmpty()) {
                if (Schema::hasTable('join_wip_entry_defects')) {
                    DB::table('join_wip_entry_defects')
                        ->whereIn('join_wip_entry_id', $entryIds)
                        ->delete();
                }
                if (Schema::hasTable('join_wip_entry_rolls')) {
                    DB::table('join_wip_entry_rolls')
                        ->whereIn('join_wip_entry_id', $entryIds)
                        ->delete();
                }
                if (Schema::hasTable('join_wip_entry_audits')) {
                    DB::table('join_wip_entry_audits')
                        ->whereIn('join_wip_entry_id', $entryIds)
                        ->delete();
                }
                DB::table('join_wip_entries')
                    ->whereIn('id', $entryIds)
                    ->delete();
            }
        }

        $this->deleteJoinWipChildrenForProducts($productIds);
    }

    private function deleteJoinWipChildrenForProducts(array $productIds): void
    {
        if (! Schema::hasTable('sch_join_wips')) {
            return;
        }

        $joinWipIds = SchJoinWip::query()
            ->whereIn('sch_prod_id', $productIds)
            ->pluck('id');
        if ($joinWipIds->isEmpty()) {
            return;
        }

        if (Schema::hasTable('join_wip_entries')) {
            $entryIds = DB::table('join_wip_entries')
                ->whereIn('sch_join_wip_id', $joinWipIds)
                ->pluck('id');
            if ($entryIds->isNotEmpty()) {
                foreach ([
                    'join_wip_entry_audits',
                    'join_wip_entry_rolls',
                    'join_wip_entry_defects',
                ] as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)
                            ->whereIn('join_wip_entry_id', $entryIds)
                            ->delete();
                    }
                }
                DB::table('join_wip_entries')
                    ->whereIn('id', $entryIds)
                    ->delete();
            }
        }

        foreach (['join_wip_activities', 'join_wip_scans', 'join_fabric_activities'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach (['sch_join_wip_id', 'schedule_join_wip_id'] as $column) {
                if (Schema::hasColumn($table, $column)) {
                    DB::table($table)
                        ->whereIn($column, $joinWipIds)
                        ->delete();
                    break;
                }
            }
        }

        SchJoinWip::query()
            ->whereIn('id', $joinWipIds)
            ->delete();
    }

    private function deleteSegmentsForProductionRow(SchProd $row): void
    {
        if (Schema::hasTable('sch_prod_segments')) {
            DB::table('sch_prod_segments')
                ->where('sch_prod_id', $row->getKey())
                ->delete();
        }

        if (Schema::hasTable('sch_prod_slices')) {
            DB::table('sch_prod_slices')
                ->where('sch_prod_id', $row->getKey())
                ->delete();
        }
    }

    private function saveRevision(
        array $validated,
        ?int $userId,
        ?Collection $sourceProducts = null,
        bool $allowUrgent = false,
        bool $preserveRegularNumbers = false,
        bool $archived = false,
        array $sourceHistories = [],
        bool $deferScheduleSlices = false,
    ): SchProdHeader {
        $date = $validated['schedule_date'];
        $shift = trim($validated['shift']);
        $scheduleMode = $validated['schedule_mode'] ?? config('sch_prod.mode', 'one-shift');
        if ($scheduleMode === 'one-shift' && $shift !== 'Shift 1') {
            throw new \LogicException('Mode 1 Shift hanya mendukung Shift 1.');
        }
        $latestHeaders = SchProdHeader::query()
            ->whereDate('schedule_date', $date)
            ->where('shift', $shift)
            ->lockForUpdate();
        $revisionSequence = (int) (clone $latestHeaders)->count();
        $revision = min($revisionSequence, 3);
        $shiftIndex = array_search($shift, ScheduleShift::OPTIONS, true);
        if ($shiftIndex === false) {
            throw new \LogicException('Shift schedule produksi tidak valid.');
        }
        $prodId = 'PS'.($shiftIndex + 1).'-'.str_replace('-', '', substr($date, 2, 8)).'-R'.$revision
            .($revisionSequence > 3 ? '-V'.$revisionSequence : '');

        $header = SchProdHeader::query()->create([
            'prod_id' => $prodId,
            'schedule_date' => $date,
            'shift' => $shift,
            'schedule_mode' => $scheduleMode,
            'overtime_start' => $scheduleMode === 'one-shift'
                ? config('sch_prod.modes.one-shift.overtime_start', '16:00')
                : ($shift === 'Shift 2' ? ($validated['overtime_start'] ?? null) : null),
            'overtime_end' => $scheduleMode === 'one-shift'
                ? config('sch_prod.modes.one-shift.overtime_end', '24:00')
                : ($shift === 'Shift 2' ? ($validated['overtime_end'] ?? null) : null),
            'revisi' => $revision,
            'schedule_version' => 0,
            'created_by' => $userId,
            'revision_reason' => $validated['revision_reason'] ?? null,
            'archived_at' => $archived ? now() : null,
        ]);

        $submittedProductUids = collect($validated['items'] ?? [])
            ->pluck('product_uid')
            ->filter(fn ($uid): bool => is_string($uid) && Str::isUuid($uid))
            ->flip();
        $submittedSourceUids = collect($validated['items'] ?? [])
            ->pluck('source_product_uid')
            ->filter(fn ($uid): bool => is_string($uid) && Str::isUuid($uid))
            ->flip();
        $items = array_map(function (array $item) use (
            $sourceProducts,
            $submittedProductUids,
            $submittedSourceUids,
            $allowUrgent,
            $preserveRegularNumbers,
            $userId,
            $scheduleMode,
        ): array {
            $item['production_type'] = ($item['production_type'] ?? 'regular') === 'trial'
                ? 'trial'
                : 'regular';
            if ($scheduleMode === 'one-shift' && $item['production_type'] === 'regular') {
                $item['start_time'] = null;
                $item['finish_time'] = null;
                $item['continuation_index'] = 0;
            }
            if ($item['production_type'] === 'trial') {
                $item['id_barang'] = null;
                $item['no_setting'] = $item['no_setting'] ?? 'TRIAL';
                $item['is_urgent'] = false;
            }
            $item['meter'] = $item['total_meter'] ?? $item['meter'] ?? null;
            $item['meter'] = is_numeric($item['meter']) ? (int) round((float) $item['meter']) : null;
            $item['roll'] = $item['total_roll'] ?? $item['roll'] ?? null;
            $item['roll'] = $this->plannedRoll($item);
            $item['preparation_menit'] = is_numeric($item['preparation_menit'] ?? null)
                ? max(0, (int) $item['preparation_menit'])
                : 0;
            $item['preparation_segments'] = array_values(array_map(
                static fn ($minutes): int => max(0, (int) $minutes),
                $item['preparation_segments'] ?? [$item['preparation_menit']],
            ));
            $item['preparation_menit'] = array_sum($item['preparation_segments']);
            $uid = $item['product_uid'] ?? null;
            $sourceUid = $item['source_product_uid'] ?? $uid;
            $source = $sourceProducts?->get($sourceUid);
            $item['allow_unscheduled_trial'] = $source?->production_type === 'trial'
                && $source->duration_minutes === null
                && $source->start_time === null
                && $source->finish_time === null
                && ($item['production_type'] ?? 'regular') === 'trial'
                && (int) ($item['process_minutes'] ?? 0) === 0
                && (int) ($item['preparation_menit'] ?? 0) === 0
                && blank($item['start_time'] ?? null)
                && blank($item['finish_time'] ?? null);
            $hasSourceProduct = $uid && $sourceProducts?->has($uid);
            $hasValidNewUid = $uid
                && Str::isUuid($uid)
                && (
                    (filled($item['source_product_uid'] ?? null)
                        && ($sourceProducts?->has((string) $item['source_product_uid'])
                            || $submittedProductUids->has((string) $item['source_product_uid'])))
                    || $submittedSourceUids->has($uid)
                );
            $isUrgent = $source !== null
                ? (bool) $source->is_urgent
                : ($allowUrgent && filter_var($item['is_urgent'] ?? false, FILTER_VALIDATE_BOOLEAN));
            $item['is_urgent'] = $isUrgent;
            $item['urgent_created_by'] = $isUrgent
                ? ($source?->urgent_created_by ?? $userId)
                : null;
            $item['urgent_created_at'] = $isUrgent
                ? ($source?->urgent_created_at ?? now())
                : null;
            if ($preserveRegularNumbers && $source !== null && ! $isUrgent) {
                $item['no_urut'] = $source->no_urut;
            }
            $item['product_uid'] = $hasSourceProduct || $hasValidNewUid
                ? $uid
                : (string) Str::uuid();
            unset(
                $item['total_meter'],
                $item['total_roll'],
                $item['product_group'],
                $item['segments'],
                $item['confirm_history_change'],
            );

            return $item;
        }, array_values($validated['items']));
        $schedule = $this->timeCalculator->calculate(
            $items,
            $header->schedule_date->toDateString(),
            $header->shift,
            $header->overtime_start,
            $header->overtime_end,
            $header->schedule_mode,
        );
        $standaloneItems = [];
        foreach ($items as $itemIndex => $item) {
            $continuationIndex = (int) ($item['continuation_index'] ?? 0);
            $sourceUid = (string) ($item['source_product_uid'] ?? $item['product_uid'] ?? '');
            $hasExistingContinuation = $continuationIndex > 0;
            $time = $schedule['products'][$itemIndex] ?? [
                'start_time' => $item['start_time'] ?? null,
                'finish_time' => $item['finish_time'] ?? null,
                'time_status' => 'scheduled',
                'process_minutes' => null,
                'preparation_minutes' => 0,
                'duration_minutes' => null,
                'segments' => [],
            ];

            if (
                ! $hasExistingContinuation
                && $item['production_type'] === 'regular'
                && $this->timeCalculator->hasPauseGapBetweenSegments($time['segments'] ?? [])
            ) {
                foreach ($this->timeCalculator->standaloneSegments($time['segments'] ?? []) as $segmentIndex => $segment) {
                    $chunk = $item;
                    $chunk['continuation_index'] = $segmentIndex;
                    $chunk['source_product_uid'] = $sourceUid ?: null;
                    $chunk['product_uid'] = $segmentIndex === 0
                        ? $item['product_uid']
                        : (string) Str::uuid();
                    $chunk['meter'] = (int) round((float) ($segment['meter'] ?? 0));
                    $chunk['roll'] = (int) ($segment['roll'] ?? 0);
                    $chunk['total_meter'] = $chunk['meter'];
                    $chunk['total_roll'] = $chunk['roll'];
                    $chunk['start_time'] = $segment['start_time'];
                    $chunk['finish_time'] = $segment['finish_time'];
                    $chunk['preparation_menit'] = (int) $segment['preparation_minutes'];
                    $chunk['preparation_segments'] = [(int) $segment['preparation_minutes']];
                    $chunk['process_minutes'] = (int) $segment['process_minutes'];
                    $chunk['duration_minutes'] = (int) $segment['duration_minutes'];
                    if ($segmentIndex > 0) {
                        foreach ([
                            'carryover_source_prod_id',
                            'carryover_source_product_uid',
                            'carryover_source_planned_roll',
                            'carryover_source_actual_roll',
                            'carryover_source_planned_meter',
                            'carryover_source_actual_meter',
                            'carryover_meter_estimated',
                        ] as $field) {
                            $chunk[$field] = null;
                        }
                    }
                    $standaloneItems[] = [$chunk, [
                        'start_time' => $segment['start_time'],
                        'finish_time' => $segment['finish_time'],
                        'time_status' => 'scheduled',
                        'process_minutes' => (int) $segment['process_minutes'],
                        'preparation_minutes' => (int) $segment['preparation_minutes'],
                        'duration_minutes' => (int) $segment['duration_minutes'],
                        'segments' => [[
                            ...$segment,
                            'seq' => 1,
                        ]],
                    ]];
                }
                continue;
            }

            $fallbackSegments = filled($item['start_time'] ?? $time['start_time'] ?? null)
                && filled($item['finish_time'] ?? $time['finish_time'] ?? null)
                ? [[
                    'seq' => 1,
                    'segment_type' => 'process',
                    'start_time' => $item['start_time'] ?? $time['start_time'],
                    'finish_time' => $item['finish_time'] ?? $time['finish_time'],
                    'meter' => $item['meter'] ?? null,
                    'roll' => $item['roll'] ?? null,
                    'preparation_minutes' => $time['preparation_minutes'] ?? 0,
                    'process_minutes' => $time['process_minutes'] ?? 0,
                    'duration_minutes' => $time['duration_minutes'] ?? 0,
                ]]
                : [];

            $standaloneItems[] = [$item, [
                'start_time' => $item['start_time'] ?? $time['start_time'],
                'finish_time' => $item['finish_time'] ?? $time['finish_time'],
                'time_status' => $time['time_status'] ?? 'scheduled',
                'process_minutes' => $time['process_minutes'] ?? null,
                'preparation_minutes' => $time['preparation_minutes'] ?? 0,
                'duration_minutes' => $time['duration_minutes'] ?? null,
                'segments' => count($time['segments'] ?? []) > 1
                    ? $time['segments']
                    : $fallbackSegments,
            ]];
        }

        foreach ($standaloneItems as $index => [$item, $time]) {
            $isUrgent = filter_var($item['is_urgent'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $row = $header->items()->create([
                'no_urut' => ($isUrgent || $preserveRegularNumbers)
                    ? ($item['no_urut'] ?? $index + 1)
                    : $index + 1,
                'row_type' => 'product',
                'product_uid' => $item['product_uid'],
                'source_product_uid' => $item['source_product_uid'] ?? null,
                'continuation_index' => (int) ($item['continuation_index'] ?? 0),
                'carryover_source_prod_id' => $item['carryover_source_prod_id'] ?? null,
                'carryover_source_product_uid' => $item['carryover_source_product_uid'] ?? null,
                'carryover_source_planned_roll' => $item['carryover_source_planned_roll'] ?? null,
                'carryover_source_actual_roll' => $item['carryover_source_actual_roll'] ?? null,
                'carryover_source_planned_meter' => $item['carryover_source_planned_meter'] ?? null,
                'carryover_source_actual_meter' => $item['carryover_source_actual_meter'] ?? null,
                'carryover_meter_estimated' => (bool) ($item['carryover_meter_estimated'] ?? false),
                'break_label' => null,
                'start_time' => $time['start_time'],
                'finish_time' => $time['finish_time'],
                'time_status' => $time['time_status'],
                'production_type' => $item['production_type'],
                'id_barang' => $item['id_barang'] ?? null,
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
                'duration_minutes' => $this->requiresManualProcess($item)
                    ? $time['duration_minutes']
                    : null,
                'meter' => $item['meter'] ?? null,
                'roll' => $item['roll'],
                'remark' => $item['remark'] ?? null,
                'is_urgent' => $isUrgent,
                'is_pending_urgent' => false,
                'urgent_note' => $isUrgent ? ($item['urgent_note'] ?? null) : null,
                'urgent_created_by' => $item['urgent_created_by'],
                'urgent_created_at' => $item['urgent_created_at'],
                'created_by' => $userId,
            ]);
            if ($item['production_type'] === 'trial') {
                $this->joinWipSync->sync($row);
                $source = $sourceProducts?->get($item['product_uid']);
                if ($source && $this->hasProductAuditChanges($source, $item)) {
                    $history = $sourceHistories[$source->product_uid] ?? $this->historyService->summary($source);
                    if ($history['has_history']) {
                        $this->recordProductChanges($source, $item, $prodId, $userId);
                    }
                }

                continue;
            }

            if (! $deferScheduleSlices) {
                $slice = SchProdSlice::query()->create([
                    'sch_prod_header_id' => $header->getKey(),
                    'sch_prod_id' => $row->getKey(),
                    'product_uid' => $row->product_uid,
                    'slice_order' => $index + 1,
                    'base_no_urut' => $row->no_urut,
                    'slot_start' => 1,
                    'slot_end' => max((int) $row->roll, 1),
                    'slice_type' => $isUrgent ? SchProdSliceType::URGENT : SchProdSliceType::REGULAR,
                    'anchor_product_uid' => $item['anchor_product_uid'] ?? null,
                    'anchor_slot_no' => $item['anchor_slot_no'] ?? null,
                    'meter' => $row->meter,
                    'roll' => $row->roll,
                    'preparation_minutes' => $row->preparation_menit,
                    'start_time' => $time['start_time'],
                    'finish_time' => $time['finish_time'],
                    'time_status' => $time['time_status'],
                    'created_by' => $userId,
                ]);
                $row->segments()->createMany(array_map(
                    static fn (array $segment): array => [
                        ...$segment,
                        'sch_prod_slice_id' => $slice->getKey(),
                    ],
                    $time['segments'],
                ));
            }
            $this->joinWipSync->sync($row);
            $source = $sourceProducts?->get($item['product_uid']);
            if ($source && $this->hasProductAuditChanges($source, $item)) {
                $history = $sourceHistories[$source->product_uid] ?? $this->historyService->summary($source);
                if ($history['has_history']) {
                    $this->recordProductChanges($source, $item, $prodId, $userId);
                }
            }
        }

        if (! $deferScheduleSlices) {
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
        }

        $this->moveJoinWipEntriesToRevision($header);

        return $header;
    }

    private function moveJoinWipEntriesToRevision(SchProdHeader $header): void
    {
        if (
            ! Schema::hasTable('join_wip_entries')
            || ! Schema::hasColumn('join_wip_entries', 'product_uid')
        ) {
            return;
        }

        $currentRows = SchJoinWip::query()
            ->whereHas('productionRow', fn ($query) => $query->where('schprod_id', $header->prod_id))
            ->get(['id', 'product_uid'])
            ->filter(fn (SchJoinWip $row): bool => (bool) $row->product_uid)
            ->unique('product_uid');

        foreach ($currentRows as $currentRow) {
            $matchingRowIds = SchJoinWip::query()
                ->where(function ($query) use ($currentRow): void {
                    $query->where('product_uid', $currentRow->product_uid)
                        ->orWhereHas('productionRow', fn ($query) => $query->where('product_uid', $currentRow->product_uid));
                })
                ->pluck('id');

            DB::table('join_wip_entries')
                ->where(function ($query) use ($currentRow, $matchingRowIds): void {
                    $query->where('product_uid', $currentRow->product_uid)
                        ->orWhere(function ($query) use ($matchingRowIds): void {
                            $query->whereNull('product_uid')
                                ->whereIn('sch_join_wip_id', $matchingRowIds);
                        });
                })
                ->update([
                    'sch_join_wip_id' => $currentRow->id,
                    'product_uid' => $currentRow->product_uid,
                ]);
        }
    }

    private function assertCarryoversAreValid(
        SchProdHeader $target,
        array $items,
        Collection $currentProducts,
    ): void {
        $seenSourceUids = [];
        foreach (array_values($items) as $index => $item) {
            $sourceProdId = $item['carryover_source_prod_id'] ?? null;
            $sourceUid = $item['carryover_source_product_uid'] ?? null;
            if (! filled($sourceProdId) && ! filled($sourceUid)) {
                continue;
            }
            if (! filled($sourceProdId) || ! filled($sourceUid)) {
                throw ValidationException::withMessages([
                    "items.$index.carryover_source_product_uid" => 'Asal item sisa schedule tidak lengkap. Ambil ulang sisa schedule kemarin.',
                ]);
            }
            if (isset($seenSourceUids[$sourceUid])) {
                throw ValidationException::withMessages([
                    "items.$index.carryover_source_product_uid" => 'Item dari schedule kemarin sudah ditambahkan.',
                ]);
            }
            $seenSourceUids[$sourceUid] = true;

            $currentProductUid = $item['product_uid'] ?? null;
            $existingProduct = filled($currentProductUid)
                ? $currentProducts->get((string) $currentProductUid)
                : null;
            if ($existingProduct) {
                if (
                    $existingProduct->carryover_source_prod_id !== $sourceProdId
                    || $existingProduct->carryover_source_product_uid !== $sourceUid
                ) {
                    throw ValidationException::withMessages([
                        "items.$index.carryover_source_product_uid" => 'Asal item sisa tidak boleh diubah saat revisi.',
                    ]);
                }

                continue;
            }

            $sourceDate = $target->schedule_date->copy()->subDay()->toDateString();
            $latestSource = SchProdHeader::query()
                ->whereDate('schedule_date', $sourceDate)
                ->where('shift', $target->shift)
                ->whereNull('archived_at')
                ->whereHas('products')
                ->orderByDesc('id')
                ->first();
            if (! $latestSource || $latestSource->prod_id !== $sourceProdId) {
                throw ValidationException::withMessages([
                    "items.$index.carryover_source_product_uid" => 'Schedule kemarin sudah berubah. Muat ulang lalu ambil kembali sisa schedule.',
                ]);
            }

            $sourceRows = $latestSource->products()
                ->where('product_uid', $sourceUid)
                ->get();
            if ($sourceRows->isEmpty()) {
                throw ValidationException::withMessages([
                    "items.$index.carryover_source_product_uid" => 'Item sumber sisa schedule tidak ditemukan.',
                ]);
            }

            $sourceProduct = $sourceRows->first();
            $actual = $this->carryoverService->productionActuals($sourceRows);
            $sourcePlannedRoll = (int) $sourceRows->sum('roll');
            $sourcePlannedMeter = (float) $sourceRows->sum('meter');
            $snapshotMatches = (int) ($item['carryover_source_planned_roll'] ?? -1) === $sourcePlannedRoll
                && (int) ($item['carryover_source_actual_roll'] ?? -1) === $actual['roll']
                && abs((float) ($item['carryover_source_planned_meter'] ?? -1) - $sourcePlannedMeter) < 0.01
                && abs((float) ($item['carryover_source_actual_meter'] ?? -1) - $actual['meter']) < 0.01;
            if (! $snapshotMatches) {
                throw ValidationException::withMessages([
                    "items.$index.carryover_source_product_uid" => 'Jumlah scan atau rencana sumber berubah. Muat ulang lalu hitung kembali sisa schedule.',
                ]);
            }

            if (($item['production_type'] ?? 'regular') !== ($sourceProduct->production_type ?: 'regular')) {
                throw ValidationException::withMessages([
                    "items.$index.carryover_source_product_uid" => 'Tipe produksi item sisa tidak sesuai dengan item sumber.',
                ]);
            }
        }
    }

    private function assertRevisionChangesAllowed(
        Collection $sourceProducts,
        array $items,
        array &$sourceHistories,
        bool $allowUrgentRemoval = false,
    ): void {
        $submittedProductUids = collect($items)
            ->pluck('product_uid')
            ->filter(fn ($uid): bool => is_string($uid) && Str::isUuid($uid))
            ->flip();
        $submittedUids = collect($items)
            ->map(fn (array $item): ?string => $item['source_product_uid'] ?? $item['product_uid'] ?? null)
            ->filter()
            ->unique()
            ->flip();
        $rollsBySourceUid = [];
        foreach ($items as $item) {
            $sourceUid = $item['source_product_uid'] ?? $item['product_uid'] ?? null;
            if (! $sourceUid) {
                continue;
            }

            $roll = $this->plannedRoll($item);
            if (! array_key_exists($sourceUid, $rollsBySourceUid)) {
                $rollsBySourceUid[$sourceUid] = 0;
            }
            $rollsBySourceUid[$sourceUid] = $roll === null || $rollsBySourceUid[$sourceUid] === null
                ? null
                : $rollsBySourceUid[$sourceUid] + $roll;
        }

        foreach ($sourceProducts as $uid => $source) {
            if ($submittedUids->has((string) $uid) || ($allowUrgentRemoval && (bool) $source->is_urgent)) {
                continue;
            }
            $sourceHistories[$uid] = $this->historyService->summary($source);
            if ($sourceHistories[$uid]['has_history']) {
                throw ValidationException::withMessages([
                    'items' => "Item ID {$source->id_barang} sudah punya riwayat: tidak dapat dihapus.",
                ]);
            }
        }

        foreach (array_values($items) as $index => $item) {
            $uid = $item['source_product_uid'] ?? $item['product_uid'] ?? null;
            if (! $uid) {
                continue;
            }

            $source = $sourceProducts->get($uid);
            if (! $source) {
                $parentUid = $item['source_product_uid'] ?? null;
                if (! filled($parentUid) || $submittedProductUids->has((string) $parentUid)) {
                    continue;
                }

                throw ValidationException::withMessages([
                    "items.$index.product_uid" => 'Identitas produk revisi tidak valid.',
                ]);
            }

            if (! $this->hasProductAuditChanges($source, $item)) {
                continue;
            }

            $roll = array_key_exists($uid, $rollsBySourceUid)
                ? $rollsBySourceUid[$uid]
                : $this->plannedRoll($item);
            $snapshotChanged = collect(self::SNAPSHOT_FIELDS)->contains(
                function (string $field) use ($source, $item): bool {
                    $value = $item[$field] ?? null;
                    if ($field === 'production_type') {
                        $value = $item[$field] ?? 'regular';
                    } elseif ($field === 'id_barang' && ($item['production_type'] ?? 'regular') === 'trial') {
                        $value = null;
                    }

                    return $this->normalized($source->{$field}) !== $this->normalized($value);
                },
            );
            $remainsTrial = $source->production_type === 'trial'
                && ($item['production_type'] ?? 'regular') === 'trial';
            $sourceHistories[$uid] ??= $this->historyService->summary($source);
            $history = $sourceHistories[$uid];
            if (! $history['has_history']) {
                continue;
            }

            if (! $remainsTrial) {
                if (
                    $roll === null
                    || ($roll < $history['used_roll'] && $roll < (int) $source->roll)
                ) {
                    throw ValidationException::withMessages([
                        "items.$index.total_roll" => "Roll tidak boleh di bawah {$history['used_roll']} yang sudah di-scan.",
                    ]);
                }
            }

            if ($snapshotChanged && ! filter_var($item['confirm_history_change'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                throw ValidationException::withMessages([
                    "items.$index.confirm_history_change" => 'Perubahan ID barang atau detail snapshot memerlukan konfirmasi.',
                ]);
            }
        }
    }

    private function assertProductHasNoHistory(SchProd $product): void
    {
        $summary = $this->historyService->summary($product);
        $hasCanceledAuditHistory = false;
        if (Schema::hasTable('join_fabric_scans')) {
            $query = DB::table('join_fabric_scans')->whereNotNull('canceled_at');
            if (Schema::hasColumn('join_fabric_scans', 'deleted_at')) {
                $query->whereNull('deleted_at');
            }
            if ($product->product_uid && Schema::hasColumn('join_fabric_scans', 'product_uid')) {
                $query->where('product_uid', $product->product_uid);
            } else {
                $query->where('sch_prod_id', $product->getKey());
            }
            $hasCanceledAuditHistory = $query->exists();
        }

        if ($summary['has_history'] || $hasCanceledAuditHistory) {
            throw ValidationException::withMessages([
                'items' => "Item ID {$product->id_barang} sudah punya riwayat: tidak dapat dihapus.",
            ]);
        }
    }

    private function recordProductChanges(SchProd $source, array $item, string $prodId, ?int $userId): void
    {
        if (! Schema::hasTable('sch_prod_product_audits')) {
            return;
        }

        $oldValues = [];
        $newValues = [];
        foreach (self::AUDIT_FIELDS as $field) {
            $oldValue = $source->{$field};
            $newValue = $item[$field] ?? null;
            if ($this->normalized($oldValue) === $this->normalized($newValue)) {
                continue;
            }
            $oldValues[$field] = $oldValue;
            $newValues[$field] = $newValue;
        }

        if ($oldValues === []) {
            return;
        }

        DB::table('sch_prod_product_audits')->insert([
            'product_uid' => $source->product_uid,
            'prod_id' => $prodId,
            'user_id' => $userId,
            'old_values' => json_encode($oldValues, JSON_THROW_ON_ERROR),
            'new_values' => json_encode($newValues, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function hasProductAuditChanges(SchProd $source, array $item): bool
    {
        foreach (self::AUDIT_FIELDS as $field) {
            $newValue = $field === 'production_type'
                ? ($item[$field] ?? 'regular')
                : ($item[$field] ?? null);
            if ($this->normalized($source->{$field}) !== $this->normalized($newValue)) {
                return true;
            }
        }

        return false;
    }

    private function normalized(mixed $value): string
    {
        if (is_numeric($value)) {
            return (string) (float) $value;
        }

        return trim((string) $value);
    }

    private function requiresManualProcess(array $item): bool
    {
        $hasPositiveValue = static fn ($value): bool => is_numeric($value) && (float) $value > 0;

        return ($item['production_type'] ?? 'regular') === 'trial'
            || (array_key_exists('no_setting', $item) && blank($item['no_setting']))
            || (array_key_exists('qty_roll', $item) && ! $hasPositiveValue($item['qty_roll']))
            || ! $hasPositiveValue($item['meter'] ?? null)
            || ! $hasPositiveValue($item['speed'] ?? null);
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
