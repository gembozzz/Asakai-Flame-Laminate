<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchProdProductUidMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('sch_prod_headers', function (Blueprint $table): void {
            $table->id();
            $table->string('prod_id');
        });
        Schema::create('sch_prods', function (Blueprint $table): void {
            $table->id();
            $table->string('schprod_id');
            $table->string('row_type')->default('product');
            $table->unsignedInteger('no_urut');
            $table->time('start_time')->nullable();
            $table->time('finish_time')->nullable();
            $table->string('id_barang')->nullable();
            $table->string('no_setting')->nullable();
            $table->string('customer')->nullable();
            $table->string('model')->nullable();
            $table->string('fabric_code')->nullable();
            $table->string('fabric')->nullable();
            $table->string('color')->nullable();
            $table->string('ft')->nullable();
            $table->string('foam')->nullable();
            $table->string('size_foam')->nullable();
            $table->string('tricot')->nullable();
            $table->string('wip_code')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('foam_alt')->nullable();
            $table->string('scrim_code')->nullable();
            $table->double('qty_roll')->nullable();
            $table->double('speed')->nullable();
            $table->unsignedInteger('preparation_menit')->default(0);
            $table->text('remark')->nullable();
        });
        Schema::create('join_fabric_scans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_id');
            $table->unsignedSmallInteger('slot_no')->nullable();
            $table->unsignedSmallInteger('canceled_slot_no')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamp('scanned_at');
            $table->decimal('qty_fabric', 10, 2);
            $table->string('id_barang');
            $table->timestamp('deleted_at')->nullable();
        });
        Schema::create('sch_join_wips', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_id');
        });
        Schema::create('join_wip_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_join_wip_id');
            $table->timestamp('canceled_at')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('sch_prod_product_audits');
        Schema::dropIfExists('join_wip_entries');
        Schema::dropIfExists('sch_join_wips');
        Schema::dropIfExists('join_fabric_scans');
        Schema::dropIfExists('sch_prods');
        Schema::dropIfExists('sch_prod_headers');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_product_uid_backfill_groups_split_rows_and_is_idempotent(): void
    {
        DB::table('sch_prod_headers')->insert(['prod_id' => 'prod-backfill']);
        $pause = collect(config('sch_prod.pauses'))
            ->first(fn (array $pause): bool => ! ($pause['always'] ?? false) && $pause['end'] === '10:25');
        $sharedSnapshot = [
            'id_barang' => 'AF-1',
            'fabric_code' => 'FAB-1',
            'wip_code' => 'WIP-1',
        ];
        $firstId = DB::table('sch_prods')->insertGetId([
            'schprod_id' => 'prod-backfill',
            'row_type' => 'product',
            'no_urut' => 1,
            'finish_time' => $pause['start'],
            ...$sharedSnapshot,
        ]);
        $secondId = DB::table('sch_prods')->insertGetId([
            'schprod_id' => 'prod-backfill',
            'row_type' => 'product',
            'no_urut' => 2,
            'start_time' => $pause['end'],
            ...$sharedSnapshot,
        ]);
        $thirdId = DB::table('sch_prods')->insertGetId([
            'schprod_id' => 'prod-backfill',
            'row_type' => 'product',
            'no_urut' => 3,
            'id_barang' => 'AF-2',
            'fabric_code' => 'FAB-2',
        ]);
        $firstWipId = DB::table('sch_join_wips')->insertGetId(['sch_prod_id' => $firstId]);
        DB::table('join_wip_entries')->insert([
            'sch_join_wip_id' => $firstWipId,
            'canceled_at' => null,
        ]);
        DB::table('join_fabric_scans')->insert([
            [
                'sch_prod_id' => $firstId,
                'slot_no' => 1,
                'scanned_at' => '2026-10-27 08:00:00',
                'qty_fabric' => 10,
                'id_barang' => 'AF-1',
            ],
            [
                'sch_prod_id' => $secondId,
                'slot_no' => 1,
                'scanned_at' => '2026-10-27 09:00:00',
                'qty_fabric' => 12,
                'id_barang' => 'AF-1',
            ],
        ]);

        $migration = require database_path('migrations/2026_10_27_000004_add_product_uid_to_schedule_history.php');
        $migration->up();
        $firstUid = DB::table('sch_prods')->where('id', $firstId)->value('product_uid');
        $secondUid = DB::table('sch_prods')->where('id', $secondId)->value('product_uid');
        $thirdUid = DB::table('sch_prods')->where('id', $thirdId)->value('product_uid');

        $this->assertNotEmpty($firstUid);
        $this->assertSame($firstUid, $secondUid);
        $this->assertNotSame($firstUid, $thirdUid);
        $this->assertSame([$firstUid, $firstUid], DB::table('join_fabric_scans')->orderBy('id')->pluck('product_uid')->all());
        $this->assertSame([1, 2], DB::table('join_fabric_scans')->orderBy('id')->pluck('slot_no')->map(fn ($slot): int => (int) $slot)->all());
        $this->assertSame($firstUid, DB::table('join_wip_entries')->value('product_uid'));
        $this->assertSame('AF-1', json_decode(DB::table('join_wip_entries')->value('product_snapshot'), true)['id_barang']);

        $migration->up();

        $this->assertSame($firstUid, DB::table('sch_prods')->where('id', $firstId)->value('product_uid'));
        $this->assertSame($secondUid, DB::table('sch_prods')->where('id', $secondId)->value('product_uid'));
        $this->assertSame($thirdUid, DB::table('sch_prods')->where('id', $thirdId)->value('product_uid'));
    }
}
