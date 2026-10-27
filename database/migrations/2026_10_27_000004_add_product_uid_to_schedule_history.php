<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const PRODUCT_FIELDS = [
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
        'preparation_menit',
        'remark',
    ];

    public function up(): void
    {
        $this->addUidColumn('sch_prods');
        $this->addUidColumn('join_fabric_scans');
        $this->addUidColumn('sch_join_wips');
        $this->addUidColumn('join_wip_entries');
        $this->addSnapshotColumn('join_fabric_scans');
        $this->addSnapshotColumn('join_wip_entries');

        $this->backfillProductUids();
        $this->backfillJoinFabricScans();
        $this->backfillJoinWipRows();
        $this->backfillJoinWipEntries();
        $this->normalizeFabricScanSlots();
        $this->addAuditTable();
    }

    public function down(): void
    {
        Schema::dropIfExists('sch_prod_product_audits');

        if (Schema::hasTable('join_fabric_scans')
            && Schema::hasColumn('join_fabric_scans', 'product_uid')
            && Schema::hasIndex('join_fabric_scans', ['product_uid', 'slot_no'], 'unique')) {
            Schema::table('join_fabric_scans', function (Blueprint $table): void {
                $table->dropUnique('join_fabric_scans_product_slot_unique');
            });
        }

        foreach (['join_wip_entries', 'sch_join_wips', 'join_fabric_scans', 'sch_prods'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'product_uid')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropIndex(['product_uid']);
                    $table->dropColumn('product_uid');
                });
            }
        }

        foreach (['join_wip_entries', 'join_fabric_scans'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'product_snapshot')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropColumn('product_snapshot');
                });
            }
        }
    }

    private function addUidColumn(string $tableName): void
    {
        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'product_uid')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->uuid('product_uid')->nullable()->index();
        });
    }

    private function addSnapshotColumn(string $tableName): void
    {
        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'product_snapshot')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->json('product_snapshot')->nullable();
        });
    }

    private function backfillProductUids(): void
    {
        if (! Schema::hasTable('sch_prods') || ! Schema::hasColumn('sch_prods', 'product_uid')) {
            return;
        }

        DB::table('sch_prods')
            ->whereNull('product_uid')
            ->where(function ($query): void {
                $query->where('row_type', 'product')->orWhereNull('row_type');
            })
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('sch_prods')
                        ->where('id', $row->id)
                        ->whereNull('product_uid')
                        ->update(['product_uid' => (string) Str::uuid()]);
                }
            });

        if (! Schema::hasTable('sch_prod_headers')) {
            return;
        }

        DB::table('sch_prod_headers')
            ->select(['id', 'prod_id'])
            ->orderBy('id')
            ->chunkById(100, function ($headers): void {
                foreach ($headers as $header) {
                    $rows = DB::table('sch_prods')
                        ->where('schprod_id', $header->prod_id)
                        ->where(function ($query): void {
                            $query->where('row_type', 'product')->orWhereNull('row_type');
                        })
                        ->orderBy('no_urut')
                        ->orderBy('id')
                        ->get();

                    foreach ($this->splitProductGroups($rows) as $group) {
                        if (count($group) < 2) {
                            continue;
                        }

                        $uid = $group[0]->product_uid;
                        foreach ($group as $row) {
                            DB::table('sch_prods')->where('id', $row->id)->update(['product_uid' => $uid]);
                        }
                    }
                }
            }, 'id', 'id');
    }

    private function splitProductGroups($rows): array
    {
        $groups = [];
        $sameSnapshot = [];
        foreach ($rows as $row) {
            $snapshot = [];
            foreach (self::PRODUCT_FIELDS as $field) {
                $snapshot[$field] = $row->{$field} ?? null;
            }
            $key = json_encode($snapshot, JSON_THROW_ON_ERROR);
            $sameSnapshot[$key][] = $row;
        }

        foreach ($sameSnapshot as $matchingRows) {
            $chain = [];
            foreach ($matchingRows as $row) {
                if ($chain !== [] && ! $this->isSplitAtPause($chain[array_key_last($chain)], $row)) {
                    if (count($chain) > 1) {
                        $groups[] = $chain;
                    }
                    $chain = [];
                }
                $chain[] = $row;
            }

            if (count($chain) > 1) {
                $groups[] = $chain;
            }
        }

        return $groups;
    }

    private function isSplitAtPause(object $first, object $second): bool
    {
        if ((int) $second->no_urut !== (int) $first->no_urut + 1 || ! $first->finish_time || ! $second->start_time) {
            return false;
        }

        $firstFinish = substr((string) $first->finish_time, 0, 5);
        $secondStart = substr((string) $second->start_time, 0, 5);
        $pauses = collect(config('sch_prod.pauses', []))
            ->filter(fn (array $pause): bool => ! ($pause['always'] ?? false))
            ->values();

        foreach ($pauses as $startIndex => $pause) {
            if ($pause['start'] !== $firstFinish) {
                continue;
            }

            $end = $pause['end'];
            for ($index = $startIndex + 1; $index < $pauses->count(); $index++) {
                if ($pauses[$index]['start'] !== $end) {
                    break;
                }
                $end = $pauses[$index]['end'];
            }

            if ($end === $secondStart) {
                return true;
            }
        }

        return false;
    }

    private function backfillJoinFabricScans(): void
    {
        if (! Schema::hasTable('join_fabric_scans')) {
            return;
        }

        DB::table('join_fabric_scans')
            ->where(function ($query): void {
                $query->whereNull('product_uid')->orWhereNull('product_snapshot');
            })
            ->orderBy('id')
            ->chunkById(500, function ($scans): void {
                foreach ($scans as $scan) {
                    $product = DB::table('sch_prods')->where('id', $scan->sch_prod_id)->first();
                    if (! $product) {
                        continue;
                    }

                    $updates = [];
                    if (! $scan->product_uid) {
                        $updates['product_uid'] = $product->product_uid;
                    }
                    if (! $scan->product_snapshot) {
                        $updates['product_snapshot'] = json_encode($this->snapshot($product), JSON_THROW_ON_ERROR);
                    }
                    if ($updates !== []) {
                        DB::table('join_fabric_scans')->where('id', $scan->id)->update($updates);
                    }
                }
            });
    }

    private function backfillJoinWipRows(): void
    {
        if (! Schema::hasTable('sch_join_wips')) {
            return;
        }

        DB::table('sch_join_wips')
            ->whereNull('product_uid')
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $product = DB::table('sch_prods')->where('id', $row->sch_prod_id)->first();
                    if ($product) {
                        DB::table('sch_join_wips')->where('id', $row->id)->update([
                            'product_uid' => $product->product_uid,
                        ]);
                    }
                }
            });
    }

    private function backfillJoinWipEntries(): void
    {
        if (! Schema::hasTable('join_wip_entries')) {
            return;
        }

        DB::table('join_wip_entries')
            ->where(function ($query): void {
                $query->whereNull('product_uid')->orWhereNull('product_snapshot');
            })
            ->orderBy('id')
            ->chunkById(500, function ($entries): void {
                foreach ($entries as $entry) {
                    $joinWip = DB::table('sch_join_wips')->where('id', $entry->sch_join_wip_id)->first();
                    if (! $joinWip) {
                        continue;
                    }
                    $product = DB::table('sch_prods')->where('id', $joinWip->sch_prod_id)->first();
                    if (! $product) {
                        continue;
                    }

                    $updates = [];
                    if (! $entry->product_uid) {
                        $updates['product_uid'] = $product->product_uid;
                    }
                    if (! $entry->product_snapshot) {
                        $updates['product_snapshot'] = json_encode($this->snapshot($product), JSON_THROW_ON_ERROR);
                    }
                    if ($updates !== []) {
                        DB::table('join_wip_entries')->where('id', $entry->id)->update($updates);
                    }
                }
            });
    }

    private function normalizeFabricScanSlots(): void
    {
        if (! Schema::hasTable('join_fabric_scans') || ! Schema::hasColumn('join_fabric_scans', 'product_uid')) {
            return;
        }

        DB::table('join_fabric_scans')
            ->whereNotNull('canceled_at')
            ->whereNotNull('slot_no')
            ->whereNull('canceled_slot_no')
            ->update(['canceled_slot_no' => DB::raw('slot_no')]);
        DB::table('join_fabric_scans')
            ->whereNotNull('canceled_at')
            ->update(['slot_no' => null]);

        DB::table('join_fabric_scans')
            ->whereNull('canceled_at')
            ->whereNotNull('product_uid')
            ->orderBy('product_uid')
            ->orderBy('scanned_at')
            ->orderBy('id')
            ->get()
            ->groupBy('product_uid')
            ->each(function ($scans): void {
                $slot = 0;
                foreach ($scans as $scan) {
                    $slot++;
                    if ((int) ($scan->slot_no ?? 0) !== $slot) {
                        DB::table('join_fabric_scans')->where('id', $scan->id)->update(['slot_no' => $slot]);
                    }
                }
            });

        if (! Schema::hasIndex('join_fabric_scans', ['product_uid', 'slot_no'], 'unique')) {
            Schema::table('join_fabric_scans', function (Blueprint $table): void {
                $table->unique(['product_uid', 'slot_no'], 'join_fabric_scans_product_slot_unique');
            });
        }
    }

    private function snapshot(object $product): array
    {
        $snapshot = [];
        foreach (self::PRODUCT_FIELDS as $field) {
            $snapshot[$field] = $product->{$field} ?? null;
        }

        return $snapshot;
    }

    private function addAuditTable(): void
    {
        if (Schema::hasTable('sch_prod_product_audits')) {
            return;
        }

        Schema::create('sch_prod_product_audits', function (Blueprint $table): void {
            $table->id();
            $table->uuid('product_uid')->index();
            $table->string('prod_id', 255)->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('old_values');
            $table->json('new_values');
            $table->timestamps();
        });
    }
};
