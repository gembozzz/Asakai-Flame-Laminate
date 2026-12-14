<?php

namespace Tests\Feature;

use App\Http\Controllers\JoinFoamController;
use App\Http\Controllers\WarehouseScrimController;
use App\Models\JoinFoamScan;
use App\Models\JoinFoamTrialUsage;
use App\Models\SchWip;
use App\Models\SchWipHeader;
use App\Models\User;
use App\Models\WarehouseFoam;
use App\Models\WarehouseScrim;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class JoinFoamTest extends TestCase
{
    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });

        Schema::create('item_masters', function (Blueprint $table): void {
            $table->string('id_barang')->primary();
            $table->string('wip_code')->nullable();
            $table->string('scrim_code')->nullable();
            $table->string('backing')->nullable();
            $table->double('scrim_width')->nullable();
            $table->string('foam')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('foam_alt')->nullable();
            $table->double('foam_width')->nullable();
        });

        Schema::create('foam_receiving', function (Blueprint $table): void {
            $table->id();
            $table->string('barcode_raw')->unique();
        });

        Schema::create('sch_wip_headers', function (Blueprint $table): void {
            $table->string('wip_id')->primary();
            $table->date('schedule_date')->nullable();
            $table->string('shift')->nullable();
            $table->unsignedInteger('revisi')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sch_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('schwip_id');
            $table->string('wip_type')->default('REGULAR');
            $table->string('wip_code')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('foam_alt')->nullable();
            $table->string('qty_foam_alt')->nullable();
            $table->string('scrim_code')->nullable();
            $table->string('type_foam')->nullable();
            $table->decimal('qty_foam', 10, 2)->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->unsignedInteger('roll_alt')->default(0);
            $table->decimal('meter', 12, 3)->nullable();
            $table->string('scrim')->nullable();
            $table->double('scrim_width')->nullable();
            $table->unsignedInteger('actual_roll')->default(0);
            $table->unsignedInteger('actual_roll_alt')->default(0);
            $table->decimal('actual_meter', 12, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('warehouse_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('wip_code');
            $table->foreignId('sch_wip_id')->constrained('sch_wips')->restrictOnDelete();
            $table->string('schwip_id');
            $table->string('wip_type')->default('REGULAR');
            $table->unsignedInteger('roll_no');
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_remaining', 10, 2);
            $table->string('lot_production');
            $table->string('location', 50)->nullable();
            $table->string('status')->default('in_stock');
            $table->dateTime('produced_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 20)->default('manual');
            $table->timestamp('auto_created_at')->nullable();
            $table->unsignedBigInteger('auto_created_by')->nullable();
            $table->unsignedBigInteger('auto_ref')->nullable();
            $table->string('auto_key', 64)->nullable()->unique();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('join_foam_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wip_schedule_item_id')->constrained('sch_wips');
            $table->foreignId('warehouse_wip_id')->nullable()->constrained('warehouse_wips')->restrictOnDelete();
            $table->string('barcode_raw')->index();
            $table->unsignedBigInteger('warehouse_foam_id')->nullable();
            $table->unsignedBigInteger('warehouse_foam_movement_id')->nullable();
            $table->string('foam_code_scan');
            $table->string('scrim_code_used')->nullable();
            $table->decimal('scrim_shortage', 10, 2)->default(0);
            $table->boolean('is_alt')->default(false);
            $table->decimal('aktual', 12, 3);
            $table->string('lot_looper')->nullable();
            $table->string('lot_produksi');
            $table->foreignId('scanned_by')->constrained('users');
            $table->timestamp('scanned_at');
            $table->timestamps();
        });

        Schema::create('warehouse_wip_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_wip_id')->constrained('warehouse_wips')->restrictOnDelete();
            $table->foreignId('join_foam_scan_id')->nullable()->unique()->constrained('join_foam_scans')->nullOnDelete();
            $table->unsignedBigInteger('join_foam_scan_id_snapshot');
            $table->timestamps();
        });

        Schema::create('warehouse_wip_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_wip_id')->constrained('warehouse_wips')->restrictOnDelete();
            $table->string('type', 20);
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_before', 10, 2);
            $table->decimal('qty_after', 10, 2);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('reverses_movement_id')->nullable()->constrained('warehouse_wip_movements')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
        });

        Schema::create('warehouse_foams', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('foam_receiving_id')->nullable()->unique();
            $table->string('foam_code');
            $table->string('lot_looper')->nullable();
            $table->string('lot_foaming');
            $table->string('type_foam')->nullable();
            $table->string('size_foam')->nullable();
            $table->decimal('qty', 12, 3);
            $table->decimal('qty_remaining', 10, 2);
            $table->string('location')->nullable();
            $table->string('status');
            $table->timestamp('received_at')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('source', 20)->default('manual');
            $table->timestamp('auto_created_at')->nullable();
            $table->unsignedBigInteger('auto_created_by')->nullable();
            $table->unsignedBigInteger('auto_ref')->nullable();
            $table->string('auto_key', 64)->nullable()->unique();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouse_foam_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('warehouse_foam_id');
            $table->string('type');
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_before', 10, 2);
            $table->decimal('qty_after', 10, 2);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('join_foam_trial_usages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('wip_schedule_item_id');
            $table->decimal('meter', 10, 2);
            $table->unsignedBigInteger('warehouse_foam_id')->nullable();
            $table->unsignedBigInteger('warehouse_foam_movement_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('scrim_code_used')->nullable();
            $table->decimal('scrim_shortage', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('warehouse_scrims', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('scrim_receiving_id')->nullable();
            $table->string('scrim_code');
            $table->string('scrim_type')->nullable();
            $table->decimal('scrim_width', 10, 2)->nullable();
            $table->string('lot_production')->nullable();
            $table->string('roll_no', 50)->nullable();
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_remaining', 10, 2)->default(0);
            $table->string('location', 50)->nullable();
            $table->string('status')->default('in_stock');
            $table->timestamp('received_at');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('source', 20)->default('manual');
            $table->timestamp('auto_created_at')->nullable();
            $table->unsignedBigInteger('auto_created_by')->nullable();
            $table->unsignedBigInteger('auto_ref')->nullable();
            $table->string('auto_key', 64)->nullable()->unique();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouse_scrim_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('warehouse_scrim_id');
            $table->string('type', 20);
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_before', 10, 2);
            $table->decimal('qty_after', 10, 2);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->unsignedBigInteger('reverses_movement_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at');
        });

        $this->operator = User::query()->create([
            'name' => 'Operator Test',
            'username' => 'operator',
            'email' => 'operator@example.test',
            'password' => 'password',
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
        DB::table('warehouse_wip_movements')->whereNotNull('reverses_movement_id')->delete();
        DB::table('warehouse_wip_movements')->delete();
        Schema::dropIfExists('warehouse_wip_movements');
        Schema::dropIfExists('warehouse_wip_sources');
        Schema::dropIfExists('join_foam_scans');
        Schema::dropIfExists('join_foam_trial_usages');
        Schema::dropIfExists('warehouse_wips');
        Schema::dropIfExists('warehouse_scrim_movements');
        Schema::dropIfExists('warehouse_scrims');
        Schema::dropIfExists('warehouse_foam_movements');
        Schema::dropIfExists('warehouse_foams');
        Schema::dropIfExists('foam_receiving');
        Schema::dropIfExists('sch_wips');
        Schema::dropIfExists('sch_wip_headers');
        Schema::dropIfExists('item_masters');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_schedule_lookup_trims_and_matches_schedule_code_case_insensitively(): void
    {
        $header = SchWipHeader::query()->create([
            'wip_id' => 'WIP-261014',
            'schedule_date' => '2026-10-14',
        ]);
        $header->items()->create([
            'wip_code' => 'WIP-01',
            'foam_code' => 'FOAM-01',
            'type_foam' => 'Foam Type',
            'roll' => 2,
            'meter' => 480,
        ]);
        $request = Request::create('/production/join-foam/schedule', 'POST', [
            'schedule_code' => '  wip-261014 ',
        ]);

        $response = app(JoinFoamController::class)->schedule($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('wip-261014', $response->getData(true)['schedule']['wip_id']);
        $this->assertSame('REGULAR', $response->getData(true)['items'][0]['wip_type']);
        $this->assertSame('Belum mulai', $response->getData(true)['items'][0]['status']);
    }

    public function test_schedule_lookup_from_an_older_qr_opens_the_latest_active_revision(): void
    {
        $older = new SchWipHeader;
        $older->forceFill([
            'wip_id' => 'PWS1-261014-R0',
            'schedule_date' => '2026-10-14',
            'shift' => 'Pagi',
            'revisi' => 0,
        ])->save();
        $older->forceFill(['archived_at' => now()])->save();
        $older->items()->create(['wip_code' => 'WIP-OLD', 'foam_code' => 'FOAM-OLD']);

        $latest = new SchWipHeader;
        $latest->forceFill([
            'wip_id' => 'PWS1-261014-R1',
            'schedule_date' => '2026-10-14',
            'shift' => 'Pagi',
            'revisi' => 1,
        ])->save();
        $latest->items()->create(['wip_code' => 'WIP-LATEST', 'foam_code' => 'FOAM-LATEST']);

        $response = app(JoinFoamController::class)->schedule(Request::create(
            '/production/join-foam/schedule',
            'POST',
            ['schedule_code' => $older->wip_id],
        ));

        $data = $response->getData(true);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame($latest->wip_id, $data['schedule']['wip_id']);
        $this->assertTrue($data['opened_latest_revision']);
        $this->assertSame('WIP-LATEST', $data['items'][0]['wip_code']);
    }

    public function test_join_foam_scan_rejects_a_schedule_that_became_stale(): void
    {
        $older = new SchWipHeader;
        $older->forceFill([
            'wip_id' => 'PWS1-261014-R0',
            'schedule_date' => '2026-10-14',
            'shift' => 'Pagi',
            'revisi' => 0,
        ])->save();
        $latest = new SchWipHeader;
        $latest->forceFill([
            'wip_id' => 'PWS1-261014-R1',
            'schedule_date' => '2026-10-14',
            'shift' => 'Pagi',
            'revisi' => 1,
        ])->save();
        $latest->items()->create([
            'wip_code' => 'WIP-LATEST',
            'foam_code' => 'FOAM-LATEST',
            'roll' => 1,
        ]);

        $response = app(JoinFoamController::class)->scan(Request::create(
            '/production/join-foam/scan',
            'POST',
            [
                'schedule_code' => $older->wip_id,
                'barcode' => 'K|LOOP-01|FOAM-LATEST|240|B|C|240|LOT-01',
            ],
        ));

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('schedule_stale', $response->getData(true)['code']);
        $this->assertStringContainsString('Jadwal berubah', $response->getData(true)['message']);
        $this->assertSame(0, JoinFoamScan::query()->count());
    }

    public function test_tracking_schedule_list_returns_only_the_latest_active_revision_per_date_and_shift(): void
    {
        $createHeader = function (string $wipId, string $date, string $shift, int $revision): SchWipHeader {
            $header = new SchWipHeader;
            $header->forceFill([
                'wip_id' => $wipId,
                'schedule_date' => $date,
                'shift' => $shift,
                'revisi' => $revision,
            ])->save();

            return $header;
        };
        $olderRevision = $createHeader('wip-261014-pagi-r0', '2026-10-14', 'Pagi', 0);
        $olderRevision->items()->create(['wip_code' => 'WIP-OLD', 'roll' => 1]);
        $latestRevision = $createHeader('wip-261014-pagi-r2', '2026-10-14', 'Pagi', 2);
        $latestRevision->items()->create(['wip_code' => 'WIP-LATEST', 'roll' => 2]);
        $archivedRevision = $createHeader('wip-261014-pagi-r3', '2026-10-14', 'Pagi', 3);
        $archivedRevision->forceFill(['archived_at' => now()])->save();
        $nightShift = $createHeader('wip-261014-malam-r0', '2026-10-14', 'Malam', 0);
        $nightShift->items()->create(['wip_code' => 'WIP-NIGHT', 'roll' => 1]);
        $newerDate = $createHeader('wip-261015-pagi-r0', '2026-10-15', 'Pagi', 0);
        $newerDate->items()->create(['wip_code' => 'WIP-NEWER-DATE', 'roll' => 1]);

        $response = app(JoinFoamController::class)->trackingSchedules();

        $this->assertSame(200, $response->getStatusCode());
        $schedules = $response->getData(true)['schedules'];
        $this->assertCount(3, $schedules);
        $this->assertSame([
            'wip-261015-pagi-r0',
            'wip-261014-malam-r0',
            'wip-261014-pagi-r2',
        ], array_column($schedules, 'wip_id'));
        $latestPerShift = collect($schedules)->firstWhere('wip_id', 'wip-261014-pagi-r2');
        $this->assertSame(2, $latestPerShift['revisi']);
        $this->assertSame(1, $latestPerShift['wip_count']);
    }

    public function test_tracking_show_matches_schedule_metrics_and_does_not_change_data(): void
    {
        Excel::fake();
        $item = $this->createWipItem(['roll' => 2, 'actual_roll' => 1, 'meter' => 480, 'actual_meter' => 240]);
        JoinFoamScan::query()->create([
            'wip_schedule_item_id' => $item->id,
            'barcode_raw' => 'K|A|FOAM-01|240|B|C|240|LOT0001',
            'foam_code_scan' => 'FOAM-01',
            'aktual' => 240,
            'lot_produksi' => 'LOT0001',
            'scanned_by' => $this->operator->id,
            'scanned_at' => now(),
        ]);
        $scanCount = JoinFoamScan::query()->count();
        $itemCount = SchWip::query()->count();

        $schedule = app(JoinFoamController::class)->schedule(Request::create(
            '/production/join-foam/schedule',
            'POST',
            ['schedule_code' => 'WIP-261014'],
        ))->getData(true);
        app(JoinFoamController::class)->trackingSchedules();
        $tracking = app(JoinFoamController::class)->trackingShow('WIP-261014')->getData(true);
        app(JoinFoamController::class)->trackingExport('wip-261014');

        $this->assertSame($schedule['items'][0]['actual_roll'], $tracking['items'][0]['actual_roll']);
        $this->assertSame($schedule['items'][0]['actual_meter'], $tracking['items'][0]['actual_meter']);
        $this->assertSame($schedule['items'][0]['status'], $tracking['items'][0]['status']);
        $this->assertSame($schedule['summary']['actual_roll'], $tracking['summary']['actual_roll']);
        $this->assertSame($scanCount, JoinFoamScan::query()->count());
        $this->assertSame($itemCount, SchWip::query()->count());
    }

    public function test_tracking_export_uses_the_selected_schedule(): void
    {
        Excel::fake();
        $selected = SchWipHeader::query()->create(['schedule_date' => '2026-10-14']);
        $selected->items()->create(['wip_code' => 'WIP-SELECTED', 'roll' => 1]);
        $other = SchWipHeader::query()->create(['schedule_date' => '2026-10-15']);
        $other->items()->create(['wip_code' => 'WIP-OTHER', 'roll' => 1]);

        $response = app(JoinFoamController::class)->trackingExport($selected->wip_id);

        $this->assertSame(200, $response->getStatusCode());
        Excel::assertDownloaded('tracking-join-foam-'.$selected->wip_id.'.xlsx', function ($export): bool {
            return $export->array()[0][2] === 'WIP-SELECTED';
        });
    }

    public function test_tracking_endpoints_require_tracking_permission(): void
    {
        $this->createPermissionTables();
        $this->actingAs($this->operator)
            ->get(route('join-foam.track.schedules'))
            ->assertForbidden();
    }

    public function test_tracking_only_user_sees_tracking_without_scan_card(): void
    {
        $this->createPermissionTables();
        $this->operator->givePermissionTo(Permission::query()->create([
            'name' => 'join-foam.track',
            'guard_name' => 'web',
        ]));

        $this->actingAs($this->operator)
            ->get(route('join-foam'))
            ->assertOk()
            ->assertSee('id="join-foam-tracking"', false)
            ->assertSee('role="combobox"', false)
            ->assertSee('Ada revisi lebih baru')
            ->assertDontSee('Dari Tanggal')
            ->assertDontSee('Sampai Tanggal')
            ->assertDontSee('id="join-foam-tracking-load"', false)
            ->assertDontSee('id="schedule-scan-section"', false)
            ->assertDontSee('id="schedule-scan-form"', false);

        $this->post(route('join-foam.scan'))->assertForbidden();
    }

    public function test_archived_schedule_is_not_available_in_join_foam(): void
    {
        $header = SchWipHeader::query()->create([
            'wip_id' => 'WIP-261015',
            'schedule_date' => '2026-10-15',
        ]);
        $header->forceFill(['archived_at' => now()])->save();
        $header->items()->create(['wip_code' => 'WIP-01', 'roll' => 1]);

        $response = app(JoinFoamController::class)->schedule(Request::create(
            '/production/join-foam/schedule',
            'POST',
            ['schedule_code' => 'WIP-261015'],
        ));

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('Schedule WIP tidak ditemukan.', $response->getData(true)['message']);
    }

    public function test_scan_saves_barcode_actual_lot_and_summary_using_master_foam_fallback(): void
    {
        $item = $this->createWipItem(['foam_code' => null, 'roll' => 2]);
        DB::table('item_masters')->insert([
            'id_barang' => 'ITEM-1',
            'wip_code' => ' wip-01 ',
            'foam' => 'ULQ-GR',
            'foam_code' => 'GRULGHGR24014503.1',
            'foam_width' => 1450,
        ]);

        $response = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|GR60923566|grulghgr24014503.1|240|GFGTK|240000X1450X3.1|240|0809261026'),
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('240 m tercatat.', $response->getData(true)['message']);
        $this->assertStringContainsString('Scrim code belum diisi pada WIP ini', $response->getData(true)['message']);
        $this->assertSame(0, DB::table('warehouse_scrim_movements')->count());
        $this->assertDatabaseHas('join_foam_scans', [
            'wip_schedule_item_id' => $item->id,
            'barcode_raw' => 'K|GR60923566|grulghgr24014503.1|240|GFGTK|240000X1450X3.1|240|0809261026',
            'lot_produksi' => '0809261026',
            'lot_looper' => 'GR60923566',
            'aktual' => 240,
            'scanned_by' => $this->operator->id,
        ]);
        $scan = JoinFoamScan::query()->firstOrFail();
        $this->assertNotNull($scan->warehouse_foam_movement_id);
        $this->assertDatabaseHas('warehouse_foams', [
            'id' => $scan->warehouse_foam_id,
            'qty_remaining' => 0,
            'status' => 'issued',
        ]);
        $this->assertDatabaseHas('sch_wips', [
            'id' => $item->id,
            'actual_roll' => 1,
            'actual_meter' => 240,
        ]);
        $this->assertSame('Berjalan', $response->getData(true)['item']['status']);
    }

    public function test_scan_validates_barcode_format_and_actual_before_foam_matching(): void
    {
        $item = $this->createWipItem(['foam_code' => 'FOAM-01']);

        $formatResponse = app(JoinFoamController::class)->scan($this->scanRequest($item, 'wrong'));
        config()->set('warehouse.join_foam_require_receiving', false);
        $actualResponse = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM-01|240|B|C|zero|LOT'),
        );
        $foamResponse = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM|240|B|C|1|LOT'),
        );

        $this->assertSame('Format barcode tidak valid.', $formatResponse->getData(true)['message']);
        $this->assertSame(
            'Nilai aktual barcode tidak valid.',
            $actualResponse->getData(true)['message'],
        );
        $this->assertSame(
            'Foam code barcode tidak ada di jadwal ini (utama atau alternatif).',
            $foamResponse->getData(true)['message'],
        );
        $this->assertSame(0, JoinFoamScan::query()->count());
    }

    public function test_consumed_barcode_cannot_be_scanned_again_and_roll_target_is_enforced(): void
    {
        $item = $this->createWipItem(['foam_code' => 'FOAM-01', 'roll' => 1]);
        $barcode = 'K|A|FOAM-01|240|B|C|240|LOT0001';
        $firstResponse = app(JoinFoamController::class)->scan($this->scanRequest($item, $barcode));
        $duplicateResponse = app(JoinFoamController::class)->scan($this->scanRequest($item, $barcode));
        $extraResponse = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM-01|240|B|C|240|LOT0002'),
        );

        $this->assertSame(200, $firstResponse->getStatusCode());
        $this->assertSame('Roll foam utama untuk WIP ini sudah terpenuhi.', $duplicateResponse->getData(true)['message']);
        $this->assertSame('Roll foam utama untuk WIP ini sudah terpenuhi.', $extraResponse->getData(true)['message']);
        $this->assertSame('Selesai', $firstResponse->getData(true)['item']['status']);
        $this->assertSame(1, JoinFoamScan::query()->count());
    }

    public function test_foam_mismatch_and_empty_roll_target_return_specific_messages(): void
    {
        $item = $this->createWipItem(['foam_code' => 'FOAM-01']);
        $mismatchResponse = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|OTHER-FOAM|240|B|C|10|LOT0001'),
        );
        $item->update(['roll' => 0]);
        $targetResponse = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM-01|240|B|C|10|LOT0002'),
        );

        $this->assertSame(
            'Foam code barcode tidak ada di jadwal ini (utama atau alternatif).',
            $mismatchResponse->getData(true)['message'],
        );
        $this->assertSame('Target roll WIP belum diisi.', $targetResponse->getData(true)['message']);
        $this->assertSame(0, JoinFoamScan::query()->count());
    }

    public function test_scan_accepts_foam_alt_and_marks_the_scan_history_without_changing_barcode_value(): void
    {
        $item = $this->createWipItem([
            'foam_code' => 'FOAM-MAIN',
            'foam_alt' => 'FOAM-ALT',
            'roll' => 2,
            'roll_alt' => 1,
        ]);
        $barcode = 'K|GR60923566| foam-alt |240|GFGTK|240000X1450X3.1|120|0809261026';

        $response = app(JoinFoamController::class)->scan($this->scanRequest($item, $barcode));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertDatabaseHas('join_foam_scans', [
            'wip_schedule_item_id' => $item->id,
            'foam_code_scan' => ' foam-alt ',
            'is_alt' => true,
        ]);
        $this->assertDatabaseHas('warehouse_foams', [
            'foam_code' => 'foam-alt',
            'qty_remaining' => 0,
            'status' => 'issued',
        ]);
        $scan = $response->getData(true)['item']['scans'][0];
        $this->assertTrue($scan['is_alt']);
        $this->assertSame('FOAM-ALT', $response->getData(true)['item']['foam_alt']);
        $this->assertSame(1, $response->getData(true)['item']['roll_utama']);
        $this->assertSame(0, $response->getData(true)['item']['actual_roll_utama']);
        $this->assertSame(1, $response->getData(true)['summary']['target_roll_alt']);
        $this->assertSame(1, $response->getData(true)['summary']['actual_roll_alt']);
        $this->assertStringContainsString('roll alt 1/1', $response->getData(true)['message']);
        $this->assertSame(' foam-alt ', $scan['foam_code_scan']);
    }

    public function test_main_scan_quota_can_fill_while_alt_quota_remains_available(): void
    {
        $item = $this->createWipItem([
            'foam_code' => 'FOAM-MAIN',
            'foam_alt' => 'FOAM-ALT',
            'roll' => 3,
            'roll_alt' => 2,
        ]);

        $main = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM-MAIN|240|B|C|100|LOT0001'),
        );
        $fullMain = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM-MAIN|240|B|C|100|LOT0002'),
        );
        $alt = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM-ALT|240|B|C|100|LOT0003'),
        );

        $this->assertSame(200, $main->getStatusCode());
        $this->assertSame(422, $fullMain->getStatusCode());
        $this->assertSame('Roll foam utama untuk WIP ini sudah terpenuhi.', $fullMain->getData(true)['message']);
        $this->assertSame(200, $alt->getStatusCode());
        $this->assertSame(1, $alt->getData(true)['item']['actual_roll_utama']);
        $this->assertSame(1, $alt->getData(true)['item']['actual_roll_alt']);
    }

    public function test_alt_scan_quota_can_fill_while_main_quota_remains_available(): void
    {
        $item = $this->createWipItem([
            'foam_code' => 'FOAM-MAIN',
            'foam_alt' => 'FOAM-ALT',
            'roll' => 3,
            'roll_alt' => 2,
        ]);

        foreach (['LOT0001' => 1, 'LOT0002' => 2] as $lot => $progress) {
            $response = app(JoinFoamController::class)->scan(
                $this->scanRequest($item, 'K|A|FOAM-ALT|240|B|C|100|'.$lot),
            );
            $this->assertSame(200, $response->getStatusCode());
            $this->assertStringContainsString('roll alt '.$progress.'/2', $response->getData(true)['message']);
        }

        $fullAlt = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM-ALT|240|B|C|100|LOT0003'),
        );
        $mainStillAvailable = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM-MAIN|240|B|C|100|LOT0004'),
        );

        $this->assertSame(422, $fullAlt->getStatusCode());
        $this->assertSame('Roll foam alt untuk WIP ini sudah terpenuhi.', $fullAlt->getData(true)['message']);
        $this->assertSame(200, $mainStillAvailable->getStatusCode());
        $this->assertSame(3, $mainStillAvailable->getData(true)['item']['actual_roll']);
        $this->assertSame(2, $mainStillAvailable->getData(true)['item']['actual_roll_alt']);
        $this->assertDatabaseHas('sch_wips', [
            'id' => $item->id,
            'actual_roll' => 3,
            'actual_roll_alt' => 2,
        ]);
    }

    public function test_legacy_zero_alt_target_still_accepts_alt_scans_until_total_roll_is_full(): void
    {
        $item = $this->createWipItem([
            'foam_code' => 'FOAM-MAIN',
            'foam_alt' => 'FOAM-ALT',
            'roll' => 2,
            'roll_alt' => 0,
        ]);

        foreach (['LOT0001' => 1, 'LOT0002' => 2] as $lot => $progress) {
            $response = app(JoinFoamController::class)->scan(
                $this->scanRequest($item, 'K|A|FOAM-ALT|240|B|C|100|'.$lot),
            );
            $this->assertSame(200, $response->getStatusCode());
            $this->assertStringContainsString('roll alt '.$progress.'/2', $response->getData(true)['message']);
        }

        $this->assertSame(2, $item->fresh()->actual_roll);
        $this->assertSame(2, $item->fresh()->actual_roll_alt);
        $this->assertSame(
            'Roll foam alt untuk WIP ini sudah terpenuhi.',
            app(JoinFoamController::class)->scan(
                $this->scanRequest($item, 'K|A|FOAM-ALT|240|B|C|100|LOT0003'),
            )->getData(true)['message'],
        );
    }

    public function test_scan_does_not_use_item_master_foam_alt_after_schedule_snapshot_is_created(): void
    {
        $item = $this->createWipItem([
            'foam_code' => 'FOAM-MAIN',
            'foam_alt' => 'FOAM-SNAPSHOT',
            'roll' => 2,
        ]);
        DB::table('item_masters')->insert([
            'id_barang' => 'ITEM-ALT',
            'wip_code' => 'WIP-01',
            'foam_code' => 'FOAM-MAIN',
            'foam_alt' => 'FOAM-LIVE',
        ]);
        config()->set('warehouse.join_foam_require_receiving', false);

        $snapshotResponse = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM-SNAPSHOT|240|B|C|10|LOT0001'),
        );
        $liveResponse = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM-LIVE|240|B|C|10|LOT0002'),
        );

        $this->assertSame(200, $snapshotResponse->getStatusCode());
        $this->assertSame(422, $liveResponse->getStatusCode());
    }

    public function test_deleting_scan_recalculates_roll_and_meter_totals(): void
    {
        $item = $this->createWipItem([
            'foam_code' => 'FOAM-01',
            'foam_alt' => 'FOAM-ALT',
            'roll' => 3,
            'roll_alt' => 1,
        ]);
        $this->actingAs($this->operator);
        app(JoinFoamController::class)->scan($this->scanRequest($item, 'K|A|FOAM-ALT|240|B|C|100|LOT0001'));
        app(JoinFoamController::class)->scan($this->scanRequest($item, 'K|A|FOAM-01|240|B|C|120|LOT0002'));
        $scan = JoinFoamScan::query()->where('is_alt', true)->firstOrFail();

        $request = Request::create('/production/join-foam/scan/'.$scan->id, 'DELETE');
        $request->setUserResolver(fn (): User => $this->operator);
        $response = app(JoinFoamController::class)->destroyScan($request, $scan);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, $response->getData(true)['item']['actual_roll']);
        $this->assertSame(0, $response->getData(true)['item']['actual_roll_alt']);
        $this->assertEquals(120, $response->getData(true)['item']['actual_meter']);
        $this->assertDatabaseHas('sch_wips', [
            'id' => $item->id,
            'actual_roll' => 1,
            'actual_roll_alt' => 0,
            'actual_meter' => 120,
        ]);
        $this->assertSame(1, $response->getData(true)['summary']['actual_roll']);
        $this->assertEquals(120, $response->getData(true)['summary']['actual_meter']);
        $this->assertDatabaseHas('warehouse_foams', [
            'id' => $scan->warehouse_foam_id,
            'qty_remaining' => 100,
            'status' => 'in_stock',
        ]);
        $this->assertDatabaseHas('warehouse_foam_movements', [
            'warehouse_foam_id' => $scan->warehouse_foam_id,
            'type' => 'reverse',
        ]);
    }

    public function test_each_regular_scan_forms_its_own_wip_roll(): void
    {
        $item = $this->createWipItem(['foam_code' => 'FOAM-01', 'roll' => 5]);
        $first = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM-01|240|B|C|100|LOT0001'),
        );
        $this->assertSame(200, $first->getStatusCode());
        $this->assertStringContainsString('WIP WIP-01 roll 1 terbentuk: 100 m', $first->getData(true)['message']);
        $this->assertDatabaseCount('warehouse_wips', 1);

        $second = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM-01|240|B|C|120|LOT0002'),
        );
        $this->assertSame(200, $second->getStatusCode());
        $this->assertStringContainsString('WIP WIP-01 roll 2 terbentuk: 120 m', $second->getData(true)['message']);
        $this->assertDatabaseCount('warehouse_wips', 2);

        $wips = \App\Models\WarehouseWip::query()->orderBy('roll_no')->get();
        $this->assertSame(['100.00', '120.00'], $wips->pluck('qty')->all());
        $this->assertSame([1, 1], $wips->map(fn ($wip): int => $wip->sources()->count())->all());
        $wip = $wips->firstOrFail();
        $this->assertSame('in_stock', $wip->status);
        $this->assertSame('in', $wip->movements()->firstOrFail()->type);
        $this->assertSame($wip->produced_at->copy()->timezone('Asia/Jakarta')->format('dmY'), $wip->lot_production);

        $deletedScan = JoinFoamScan::query()->where('barcode_raw', 'K|A|FOAM-01|240|B|C|100|LOT0001')->firstOrFail();
        $remainingScan = JoinFoamScan::query()->where('barcode_raw', 'K|A|FOAM-01|240|B|C|120|LOT0002')->firstOrFail();
        $request = Request::create('/production/join-foam/scan/'.$deletedScan->id, 'DELETE');
        $request->setUserResolver(fn (): User => $this->operator);
        $deleted = app(JoinFoamController::class)->destroyScan($request, $deletedScan);

        $this->assertSame(200, $deleted->getStatusCode());
        $this->assertDatabaseMissing('join_foam_scans', ['id' => $deletedScan->id]);
        $this->assertSame('cancelled', $wip->fresh()->status);
        $this->assertSame('0.00', $wip->fresh()->qty_remaining);
        $this->assertNotNull($remainingScan->fresh()->warehouse_wip_id);
        $this->assertSame('in_stock', $wips[1]->fresh()->status);
        $this->assertSame(2, $wip->movements()->count());
        $this->assertSame('reverse', $wip->movements()->where('type', 'reverse')->firstOrFail()->type);
        $this->assertSame(1, $wip->sources()->count());
        $this->assertSame(1, $wip->sources()->whereNull('join_foam_scan_id')->count());
    }

    public function test_last_scan_at_the_roll_target_closes_a_single_scan_wip_roll(): void
    {
        config()->set('warehouse.join_foam_scans_per_wip_roll', 2);
        $item = $this->createWipItem(['foam_code' => 'FOAM-01', 'roll' => 3]);
        foreach ([
            'K|A|FOAM-01|240|B|C|100|LOT0001',
            'K|A|FOAM-01|240|B|C|120|LOT0002',
        ] as $barcode) {
            app(JoinFoamController::class)->scan($this->scanRequest($item, $barcode));
        }

        $third = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM-01|240|B|C|80|LOT0003'),
        );
        $this->assertSame(200, $third->getStatusCode());
        $this->assertStringContainsString('WIP WIP-01 roll 2 terbentuk: 80 m', $third->getData(true)['message']);
        $this->assertDatabaseHas('warehouse_wips', [
            'sch_wip_id' => $item->id,
            'roll_no' => 2,
            'qty' => 80,
        ]);
    }

    public function test_scan_groups_do_not_cross_schedule_rows_and_configured_group_size_is_used(): void
    {
        config()->set('warehouse.join_foam_scans_per_wip_roll', 3);
        $first = $this->createWipItem(['foam_code' => 'FOAM-01', 'roll' => 10]);
        $second = $first->header->items()->create([
            'wip_code' => 'WIP-02',
            'foam_code' => 'FOAM-02',
            'roll' => 10,
            'meter' => 2400,
        ]);
        foreach ([
            [$first, 'K|A|FOAM-01|240|B|C|100|LOT0001'],
            [$second, 'K|A|FOAM-02|240|B|C|120|LOT0002'],
        ] as [$item, $barcode]) {
            app(JoinFoamController::class)->scan($this->scanRequest($item, $barcode));
        }

        $this->assertDatabaseCount('warehouse_wips', 0);
        app(JoinFoamController::class)->scan($this->scanRequest($first, 'K|A|FOAM-01|240|B|C|80|LOT0003'));
        app(JoinFoamController::class)->scan($this->scanRequest($first, 'K|A|FOAM-01|240|B|C|90|LOT0004'));

        $this->assertDatabaseHas('warehouse_wips', [
            'sch_wip_id' => $first->id,
            'qty' => 270,
        ]);
        $this->assertDatabaseMissing('warehouse_wips', ['sch_wip_id' => $second->id]);
        $this->assertNull($second->scans()->firstOrFail()->warehouse_wip_id);
    }

    public function test_warehouse_wip_rolls_do_not_mix_main_and_alt_when_foam_lengths_differ(): void
    {
        config()->set('warehouse.join_foam_scans_per_wip_roll', 2);
        config()->set('warehouse.join_foam_require_receiving', false);
        $item = $this->createWipItem([
            'foam_code' => 'FOAM-MAIN',
            'foam_alt' => 'FOAM-ALT',
            'qty_foam' => '100',
            'qty_foam_alt' => '200',
            'roll' => 3,
            'roll_alt' => 1,
        ]);

        foreach ([
            'K|A|FOAM-MAIN|240|B|C|100|LOT0001',
            'K|A|FOAM-ALT|240|B|C|120|LOT0002',
            'K|A|FOAM-MAIN|240|B|C|80|LOT0003',
        ] as $barcode) {
            $response = app(JoinFoamController::class)->scan($this->scanRequest($item, $barcode));
            $this->assertSame(200, $response->getStatusCode());
        }

        $rolls = \App\Models\WarehouseWip::query()
            ->where('sch_wip_id', $item->id)
            ->orderBy('roll_no')
            ->get();
        $this->assertCount(2, $rolls);

        foreach ($rolls as $roll) {
            $altFlags = DB::table('warehouse_wip_sources')
                ->join('join_foam_scans', 'join_foam_scans.id', '=', 'warehouse_wip_sources.join_foam_scan_id')
                ->where('warehouse_wip_sources.warehouse_wip_id', $roll->id)
                ->distinct()
                ->pluck('join_foam_scans.is_alt');
            $this->assertCount(1, $altFlags);
        }

        $this->assertEquals(120, $rolls[0]->qty);
        $this->assertSame(1, $rolls[0]->sources()->count());
        $this->assertSame(2, $rolls[1]->sources()->count());
    }

    public function test_warehouse_wip_closes_odd_type_queue_when_that_type_quota_is_filled(): void
    {
        config()->set('warehouse.join_foam_scans_per_wip_roll', 2);
        config()->set('warehouse.join_foam_require_receiving', false);
        $item = $this->createWipItem([
            'foam_code' => 'FOAM-MAIN',
            'foam_alt' => 'FOAM-ALT',
            'qty_foam' => '100',
            'qty_foam_alt' => '200',
            'roll' => 4,
            'roll_alt' => 1,
        ]);

        foreach ([
            'K|A|FOAM-MAIN|240|B|C|100|LOT0001',
            'K|A|FOAM-MAIN|240|B|C|100|LOT0002',
            'K|A|FOAM-MAIN|240|B|C|100|LOT0003',
            'K|A|FOAM-ALT|240|B|C|200|LOT0004',
        ] as $barcode) {
            $response = app(JoinFoamController::class)->scan($this->scanRequest($item, $barcode));
            $this->assertSame(200, $response->getStatusCode());
        }

        $rolls = \App\Models\WarehouseWip::query()
            ->where('sch_wip_id', $item->id)
            ->orderBy('roll_no')
            ->get();
        $this->assertCount(3, $rolls);
        $this->assertSame([2, 1, 1], $rolls->map(fn ($roll): int => $roll->sources()->count())->all());

        $partialMainRoll = $rolls[1];
        $partialMainScan = $partialMainRoll->sources()->firstOrFail()->scan;
        $request = Request::create('/production/join-foam/scan/'.$partialMainScan->id, 'DELETE');
        $request->setUserResolver(fn (): User => $this->operator);
        $deleted = app(JoinFoamController::class)->destroyScan($request, $partialMainScan);

        $this->assertSame(200, $deleted->getStatusCode());
        $this->assertSame('cancelled', $partialMainRoll->fresh()->status);
        $this->assertSame(3, $deleted->getData(true)['item']['actual_roll']);
        $this->assertSame(1, $deleted->getData(true)['item']['actual_roll_alt']);
    }

    public function test_warehouse_wip_can_combine_main_and_alt_scans_when_foam_lengths_match(): void
    {
        config()->set('warehouse.join_foam_scans_per_wip_roll', 2);
        config()->set('warehouse.join_foam_require_receiving', false);
        $item = $this->createWipItem([
            'foam_code' => 'FOAM-MAIN',
            'foam_alt' => 'FOAM-ALT',
            'qty_foam' => '100',
            'qty_foam_alt' => '100',
            'roll' => 2,
            'roll_alt' => 1,
        ]);

        foreach ([
            'K|A|FOAM-MAIN|240|B|C|100|LOT0001',
            'K|A|FOAM-ALT|240|B|C|120|LOT0002',
        ] as $barcode) {
            $response = app(JoinFoamController::class)->scan($this->scanRequest($item, $barcode));
            $this->assertSame(200, $response->getStatusCode());
        }

        $roll = \App\Models\WarehouseWip::query()->where('sch_wip_id', $item->id)->sole();
        $this->assertSame(2, $roll->sources()->count());
        $altFlags = DB::table('warehouse_wip_sources')
            ->join('join_foam_scans', 'join_foam_scans.id', '=', 'warehouse_wip_sources.join_foam_scan_id')
            ->where('warehouse_wip_sources.warehouse_wip_id', $roll->id)
            ->distinct()
            ->pluck('join_foam_scans.is_alt');
        $this->assertCount(2, $altFlags);
    }

    public function test_trial_scans_do_not_create_warehouse_wip(): void
    {
        $item = $this->createWipItem([
            'wip_type' => SchWip::TYPE_TRIAL,
            'foam_code' => 'FOAM-01',
            'roll' => 2,
        ]);
        $scan = $item->scans()->create([
            'barcode_raw' => 'TRIAL-SCAN',
            'foam_code_scan' => 'FOAM-01',
            'aktual' => 100,
            'lot_produksi' => 'LOT0001',
            'scanned_by' => $this->operator->id,
            'scanned_at' => now(),
        ]);

        $result = app(\App\Services\WarehouseWipService::class)->onScanCreated($item, $scan, $this->operator->id);

        $this->assertCount(0, $result['rolls']);
        $this->assertDatabaseCount('warehouse_wips', 0);
        $this->assertNull($scan->fresh()->warehouse_wip_id);
    }

    public function test_scan_from_a_partially_used_wip_roll_is_rejected_without_changes(): void
    {
        config()->set('warehouse.join_foam_scans_per_wip_roll', 2);
        $item = $this->createWipItem(['foam_code' => 'FOAM-01', 'roll' => 5]);
        app(JoinFoamController::class)->scan($this->scanRequest($item, 'K|A|FOAM-01|240|B|C|100|LOT0001'));
        app(JoinFoamController::class)->scan($this->scanRequest($item, 'K|A|FOAM-01|240|B|C|120|LOT0002'));
        $wip = \App\Models\WarehouseWip::query()->firstOrFail();
        $wip->setRemainingQuantity(100);
        $wip->save();
        $deletedScan = JoinFoamScan::query()->where('barcode_raw', 'K|A|FOAM-01|240|B|C|100|LOT0001')->firstOrFail();
        $foamQuantityBefore = DB::table('warehouse_foams')->where('id', $deletedScan->warehouse_foam_id)->value('qty_remaining');
        $movementCountBefore = $wip->movements()->count();
        $request = Request::create('/production/join-foam/scan/'.$deletedScan->id, 'DELETE');
        $request->setUserResolver(fn (): User => $this->operator);

        $response = app(JoinFoamController::class)->destroyScan($request, $deletedScan);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('Roll WIP sudah terpakai, tidak bisa menghapus scan ini.', $response->getData(true)['message']);
        $this->assertDatabaseHas('join_foam_scans', ['id' => $deletedScan->id]);
        $this->assertSame(100.0, (float) $wip->fresh()->qty_remaining);
        $this->assertSame($movementCountBefore, $wip->movements()->count());
        $this->assertSame($foamQuantityBefore, DB::table('warehouse_foams')->where('id', $deletedScan->warehouse_foam_id)->value('qty_remaining'));
    }

    public function test_wip_backfill_dry_run_is_safe_and_real_run_is_idempotent(): void
    {
        $item = $this->createWipItem(['foam_code' => 'FOAM-01', 'roll' => 3]);
        foreach ([
            ['K|A|FOAM-01|240|B|C|100|LOT0001', '2026-10-21 08:00:00'],
            ['K|A|FOAM-01|240|B|C|120|LOT0002', '2026-10-21 08:01:00'],
            ['K|A|FOAM-01|240|B|C|80|LOT0003', '2026-10-21 08:02:00'],
        ] as [$barcode, $scannedAt]) {
            $item->scans()->create([
                'barcode_raw' => $barcode,
                'foam_code_scan' => 'FOAM-01',
                'aktual' => (float) explode('|', $barcode)[6],
                'lot_produksi' => 'LOT0001',
                'scanned_by' => $this->operator->id,
                'scanned_at' => $scannedAt,
            ]);
        }

        $dryRunExitCode = \Illuminate\Support\Facades\Artisan::call(
            'warehouse:build-wip-from-join-foam',
            ['--dry-run' => true],
        );
        $dryRunOutput = \Illuminate\Support\Facades\Artisan::output();
        $this->assertSame(0, $dryRunExitCode);
        $this->assertStringContainsString('Roll terbentuk: 3', $dryRunOutput);
        $this->assertStringContainsString('Scan menunggu: 0', $dryRunOutput);
        $this->assertDatabaseCount('warehouse_wips', 0);

        $this->artisan('warehouse:build-wip-from-join-foam')
            ->expectsOutputToContain('Roll terbentuk: 3')
            ->assertExitCode(0);
        $this->assertDatabaseCount('warehouse_wips', 3);

        $movementCount = DB::table('warehouse_wip_movements')->count();
        $this->artisan('warehouse:build-wip-from-join-foam')->assertExitCode(0);
        $this->assertDatabaseCount('warehouse_wips', 3);
        $this->assertSame($movementCount, DB::table('warehouse_wip_movements')->count());
    }

    public function test_scan_automatically_assigns_first_matching_wip_with_capacity(): void
    {
        $first = $this->createWipItem(['foam_code' => 'FOAM-01', 'roll' => 1]);
        $second = $first->header->items()->create([
            'wip_code' => 'WIP-02',
            'foam_code' => ' foam-01 ',
            'type_foam' => 'Foam Type',
            'roll' => 2,
            'meter' => 480,
        ]);
        $barcodeOne = 'K|A|FOAM-01|240|B|C|100|LOT0001';
        $barcodeTwo = 'K|A|foam-01|240|B|C|120|LOT0002';

        $firstResponse = app(JoinFoamController::class)->scan($this->scanRequest($first, $barcodeOne));
        $secondResponse = app(JoinFoamController::class)->scan($this->scanRequest($first, $barcodeTwo));

        $this->assertSame($first->id, $firstResponse->getData(true)['item']['id']);
        $this->assertSame($second->id, $secondResponse->getData(true)['item']['id']);
        $this->assertSame(2, $secondResponse->getData(true)['summary']['wip_count']);
        $this->assertSame(2, $secondResponse->getData(true)['summary']['actual_roll']);
        $this->assertEquals(220, $secondResponse->getData(true)['summary']['actual_meter']);
    }

    public function test_regular_scan_never_assigns_trial_rows_and_trial_only_foam_requires_manual_input(): void
    {
        $first = $this->createWipItem([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-TRIAL',
            'roll' => 1,
        ]);
        $second = $first->header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => ' foam-trial ',
            'type_foam' => 'Manual Foam Type',
            'roll' => 1,
            'meter' => 240,
        ]);

        $firstScan = app(JoinFoamController::class)->scan(
            $this->scanRequest($first, 'K|A|FOAM-TRIAL|240|B|C|100|LOT0001'),
        );

        $this->assertSame(422, $firstScan->getStatusCode());
        $this->assertSame(
            'Foam ini hanya ada di baris TRIAL. Isi pemakaian trial secara manual.',
            $firstScan->getData(true)['message'],
        );

        $missing = $first->header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => null,
            'roll' => 1,
        ]);
        DB::table('item_masters')->insert([
            'id_barang' => 'TRIAL-MASTER',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-TRIAL',
        ]);
        $missingResponse = app(JoinFoamController::class)->scan(
            $this->scanRequest($missing, 'K|A|OTHER-FOAM|240|B|C|100|LOT0003'),
        );

        $this->assertSame(
            'Foam code barcode tidak ada di jadwal ini (utama atau alternatif).',
            $missingResponse->getData(true)['message'],
        );
    }

    public function test_partial_regular_roll_uses_the_whole_remaining_quantity_and_returns_warning(): void
    {
        $item = $this->createWipItem(['foam_code' => 'FOAM-01', 'roll' => 1, 'qty_foam' => 100]);
        $barcode = 'K|A|FOAM-01|240|B|C|40|LOT0001';
        $this->createWarehouseRoll('FOAM-01', 'A', 'LOT0001', 40, $barcode);

        $response = app(JoinFoamController::class)->scan($this->scanRequest($item, $barcode));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(40.0, (float) $response->getData(true)['item']['actual_meter']);
        $this->assertStringContainsString('Roll sisa 40 m lebih pendek dari Qty Foam 100 m.', $response->getData(true)['message']);
        $this->assertDatabaseHas('warehouse_foams', [
            'foam_code' => 'FOAM-01',
            'qty_remaining' => 0,
            'status' => 'issued',
        ]);
    }

    public function test_missing_receiving_is_rejected_by_default_and_warns_when_requirement_is_disabled(): void
    {
        config()->set('warehouse.allow_auto_warehouse_on_scan', false);
        $item = $this->createWipItem(['foam_code' => 'FOAM-01', 'roll' => 1]);
        $barcode = 'K|A|FOAM-01|240|B|C|60|LOT0001';
        $request = Request::create('/production/join-foam/scan', 'POST', [
            'schedule_code' => $item->schwip_id,
            'barcode' => $barcode,
        ]);
        $request->setUserResolver(fn (): User => $this->operator);

        $requiredResponse = app(JoinFoamController::class)->scan($request);
        $this->assertSame(422, $requiredResponse->getStatusCode());
        $this->assertSame('Roll belum tercatat di Foam Receiving.', $requiredResponse->getData(true)['message']);

        config()->set('warehouse.join_foam_require_receiving', false);
        $fallbackRequest = Request::create('/production/join-foam/scan', 'POST', [
            'schedule_code' => $item->schwip_id,
            'barcode' => $barcode,
        ]);
        $fallbackRequest->setUserResolver(fn (): User => $this->operator);
        $fallbackResponse = app(JoinFoamController::class)->scan($fallbackRequest);

        $this->assertSame(200, $fallbackResponse->getStatusCode());
        $this->assertSame(60.0, (float) $fallbackResponse->getData(true)['item']['actual_meter']);
        $this->assertStringContainsString('stok tidak berubah.', $fallbackResponse->getData(true)['message']);
        $this->assertNull(JoinFoamScan::query()->firstOrFail()->warehouse_foam_id);
    }

    public function test_missing_foam_warehouse_roll_is_created_and_consumed_automatically(): void
    {
        config(['warehouse.allow_auto_warehouse_on_scan' => true]);
        $item = $this->createWipItem(['foam_code' => null, 'scrim_code' => 'SCRIM-01', 'roll' => 1]);
        DB::table('item_masters')->insert([
            'id_barang' => 'ITEM-AUTO',
            'wip_code' => 'WIP-01',
            'foam' => 'ULQ-GR',
            'foam_code' => 'GRULQGR24015302.6',
            'foam_width' => 1530,
        ]);
        $request = Request::create('/production/join-foam/scan', 'POST', [
            'schedule_code' => $item->schwip_id,
            'barcode' => 'K|A|GRULQGR24015302.6|240|GFGTK|240000X1530X2.6|60|LOT-AUTO',
        ]);
        $request->setUserResolver(fn (): User => $this->operator);
        $response = app(JoinFoamController::class)->scan(
            $request,
        );

        $this->assertSame(200, $response->getStatusCode());
        $scan = JoinFoamScan::query()->firstOrFail();
        $this->assertDatabaseHas('warehouse_foams', [
            'id' => $scan->warehouse_foam_id,
            'source' => 'auto_scan',
            'qty' => 60,
            'qty_remaining' => 0,
            'auto_ref' => $scan->id,
            'type_foam' => 'ULQ-GR',
            'size_foam' => '240000X1530X2.6',
        ]);
        $foam = WarehouseFoam::query()->findOrFail($scan->warehouse_foam_id);
        $this->assertSame($scan->scanned_at->toDateString(), $foam->received_at->toDateString());
        $this->assertDatabaseCount('warehouse_foams', 1);
        $autoScrim = WarehouseScrim::query()->where('source', 'auto_scan')->firstOrFail();
        $this->assertSame(60.0, (float) $autoScrim->qty);
        $this->assertSame(0.0, (float) $autoScrim->qty_remaining);
    }

    public function test_foam_shortage_requires_confirmation_before_adjusting_stock(): void
    {
        config(['warehouse.allow_auto_warehouse_on_scan' => true]);
        $item = $this->createWipItem(['foam_code' => 'FOAM-01', 'roll' => 1]);
        $barcode = 'K|A|FOAM-01|240|B|C|60|LOT-SHORT';
        $roll = $this->createWarehouseRoll('FOAM-01', 'A', 'LOT-SHORT', 40, $barcode);
        $makeRequest = function (bool $confirmed) use ($item, $barcode): Request {
            $request = Request::create('/production/join-foam/scan', 'POST', [
                'schedule_code' => $item->schwip_id,
                'barcode' => $barcode,
                'auto_stock_confirmed' => $confirmed,
            ]);
            $request->setUserResolver(fn (): User => $this->operator);

            return $request;
        };

        $confirmation = app(JoinFoamController::class)->scan($makeRequest(false));
        $this->assertSame('auto_stock_adjustment', $confirmation->getData(true)['confirmation_required']);
        $this->assertSame(40.0, (float) $roll->fresh()->qty_remaining);
        $this->assertDatabaseCount('join_foam_scans', 0);

        $response = app(JoinFoamController::class)->scan($makeRequest(true));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(0.0, (float) $roll->fresh()->qty_remaining);
        $this->assertSame('auto_scan', $roll->fresh()->source);
    }

    public function test_canceling_a_confirmed_foam_shortage_reverses_only_the_automatic_adjustment(): void
    {
        config(['warehouse.allow_auto_warehouse_on_scan' => true]);
        $item = $this->createWipItem(['foam_code' => 'FOAM-01', 'roll' => 1]);
        $barcode = 'K|A|FOAM-01|240|B|C|60|LOT-SHORT-CANCEL';
        $roll = $this->createWarehouseRoll('FOAM-01', 'A', 'LOT-SHORT-CANCEL', 40, $barcode);
        $makeRequest = function (bool $confirmed) use ($item, $barcode): Request {
            $request = Request::create('/production/join-foam/scan', 'POST', [
                'schedule_code' => $item->schwip_id,
                'barcode' => $barcode,
                'auto_stock_confirmed' => $confirmed,
            ]);
            $request->setUserResolver(fn (): User => $this->operator);

            return $request;
        };

        $response = app(JoinFoamController::class)->scan($makeRequest(true));
        $scan = JoinFoamScan::query()->firstOrFail();
        $delete = Request::create('/production/join-foam/scan/'.$scan->id, 'DELETE');
        $delete->setUserResolver(fn (): User => $this->operator);
        $deleted = app(JoinFoamController::class)->destroyScan($delete, $scan);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(200, $deleted->getStatusCode());
        $this->assertDatabaseHas('warehouse_foams', [
            'id' => $roll->id,
            'qty' => 40,
            'qty_remaining' => 40,
        ]);
        $this->assertSame(2, DB::table('warehouse_foam_movements')->where('type', 'reverse')->count());
        $this->assertStringContainsString('stok foam otomatis yang terkait dibatalkan', $deleted->getData(true)['message']);
    }

    public function test_canceling_a_scan_with_auto_created_foam_stock_restores_warehouse_to_zero(): void
    {
        config(['warehouse.allow_auto_warehouse_on_scan' => true]);
        $item = $this->createWipItem(['foam_code' => 'FOAM-01', 'roll' => 1]);
        $request = Request::create('/production/join-foam/scan', 'POST', [
            'schedule_code' => $item->schwip_id,
            'barcode' => 'K|A|FOAM-01|240|B|C|60|LOT-AUTO-CANCEL',
        ]);
        $request->setUserResolver(fn (): User => $this->operator);

        $response = app(JoinFoamController::class)->scan($request);
        $scan = JoinFoamScan::query()->firstOrFail();
        $delete = Request::create('/production/join-foam/scan/'.$scan->id, 'DELETE');
        $delete->setUserResolver(fn (): User => $this->operator);
        $deleted = app(JoinFoamController::class)->destroyScan($delete, $scan);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(200, $deleted->getStatusCode());
        $this->assertDatabaseHas('warehouse_foams', [
            'id' => $scan->warehouse_foam_id,
            'qty' => 0,
            'qty_remaining' => 0,
            'status' => 'issued',
        ]);
        $this->assertSame(2, DB::table('warehouse_foam_movements')->where('type', 'reverse')->count());
    }

    public function test_trial_usage_is_accumulative_and_cancel_reverses_optional_stock_consumption(): void
    {
        $item = $this->createWipItem([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-TRIAL',
            'roll' => null,
            'meter' => 30,
        ]);
        $roll = $this->createWarehouseRoll('FOAM-TRIAL', 'LOOP-1', 'FOAM-LOT-1', 60);
        $this->actingAs($this->operator);
        $controller = app(JoinFoamController::class);

        $first = $controller->trialUsageStore($this->trialRequest(['meter' => 20, 'warehouse_foam_id' => $roll->id]), $item->id);
        $overRemaining = $controller->trialUsageStore(
            $this->trialRequest(['meter' => 41, 'warehouse_foam_id' => $roll->id]),
            $item->id,
        );
        $second = $controller->trialUsageStore($this->trialRequest(['meter' => 15]), $item->id);

        $this->assertSame(200, $first->getStatusCode());
        $this->assertSame(422, $overRemaining->getStatusCode());
        $this->assertSame('Meter terpakai melebihi qty sisa roll foam.', $overRemaining->getData(true)['message']);
        $this->assertSame(200, $second->getStatusCode());
        $this->assertSame(35.0, (float) $second->getData(true)['item']['actual_meter']);
        $this->assertSame('Selesai', $second->getData(true)['item']['status']);
        $this->assertDatabaseHas('warehouse_foams', [
            'id' => $roll->id,
            'qty_remaining' => 40,
            'status' => 'in_stock',
        ]);
        $this->assertSame(1, DB::table('warehouse_foam_movements')->where('type', 'out')->count());
        $this->assertDatabaseHas('join_foam_trial_usages', [
            'wip_schedule_item_id' => $item->id,
            'warehouse_foam_id' => null,
            'meter' => 15,
        ]);

        $usage = JoinFoamTrialUsage::query()->whereNotNull('warehouse_foam_movement_id')->firstOrFail();
        $cancel = Request::create('/production/join-foam/trial-usage/'.$usage->id, 'DELETE');
        $cancel->setUserResolver(fn (): User => $this->operator);
        $cancelResponse = $controller->trialUsageDestroy($cancel, $usage);

        $this->assertSame(200, $cancelResponse->getStatusCode());
        $this->assertSame(15.0, (float) $cancelResponse->getData(true)['item']['actual_meter']);
        $this->assertDatabaseHas('warehouse_foams', [
            'id' => $roll->id,
            'qty_remaining' => 60,
            'status' => 'in_stock',
        ]);
        $this->assertDatabaseHas('warehouse_foam_movements', [
            'warehouse_foam_id' => $roll->id,
            'type' => 'reverse',
        ]);
    }

    public function test_regular_scan_consumes_two_scrim_rolls_and_deleting_it_restores_both(): void
    {
        config()->set('warehouse.join_foam_require_receiving', false);
        $item = $this->createWipItem(['scrim_code' => 'TRI20020']);
        $firstRoll = $this->createScrimRoll('TRI20020', 'LOT-A', 'A', 507, 27, '2026-10-02');
        $secondRoll = $this->createScrimRoll('TRI20020', 'LOT-B', 'B', 498, 498, '2026-10-01');
        $response = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|GR60923566|FOAM-01|240|GFGTK|240000X1450X3.1|240|0809261026'),
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Scrim TRI20020: -27 m (roll A, habis), -213 m (roll B).', $response->getData(true)['message']);
        $this->assertDatabaseHas('warehouse_scrims', ['id' => $firstRoll->id, 'qty_remaining' => 0, 'status' => 'issued']);
        $this->assertDatabaseHas('warehouse_scrims', ['id' => $secondRoll->id, 'qty_remaining' => 285, 'status' => 'in_stock']);
        $this->assertDatabaseHas('warehouse_scrim_movements', [
            'warehouse_scrim_id' => $firstRoll->id,
            'type' => 'out',
            'qty' => 27,
        ]);
        $this->assertDatabaseHas('warehouse_scrim_movements', [
            'warehouse_scrim_id' => $secondRoll->id,
            'type' => 'out',
            'qty' => 213,
        ]);

        $scan = JoinFoamScan::query()->firstOrFail();
        $delete = Request::create('/production/join-foam/scan/'.$scan->id, 'DELETE');
        $delete->setUserResolver(fn (): User => $this->operator);
        $deleteResponse = app(JoinFoamController::class)->destroyScan($delete, $scan);

        $this->assertSame(200, $deleteResponse->getStatusCode());
        $this->assertDatabaseHas('warehouse_scrims', ['id' => $firstRoll->id, 'qty_remaining' => 27, 'status' => 'in_stock']);
        $this->assertDatabaseHas('warehouse_scrims', ['id' => $secondRoll->id, 'qty_remaining' => 498, 'status' => 'in_stock']);
        $this->assertSame(2, DB::table('warehouse_scrim_movements')->where('type', 'out')->count());
        $this->assertSame(2, DB::table('warehouse_scrim_movements')->where('type', 'reverse')->count());
    }

    public function test_scrim_shortage_is_auto_stocked_when_stock_requirement_is_disabled(): void
    {
        config()->set('warehouse.join_foam_require_receiving', false);
        $item = $this->createWipItem([
            'scrim' => 'HT-75',
            'scrim_code' => 'TRI20020',
            'scrim_width' => 1650,
        ]);
        DB::table('item_masters')->insert([
            'id_barang' => 'ITEM-SCRIM-AUTO',
            'wip_code' => 'WIP-01',
            'scrim_code' => 'TRI20020',
            'backing' => 'HT-75',
            'scrim_width' => 1650,
        ]);
        $scrimRoll = $this->createScrimRoll('TRI20020', 'LOT-SHORT', 'S', 20, 20, '2026-10-01');
        $barcode = 'K|GR60923566|FOAM-01|240|GFGTK|240000X1450X3.1|240|0809261026';

        config()->set('warehouse.join_foam_require_scrim_stock', false);
        $allowed = app(JoinFoamController::class)->scan($this->scanRequest($item, $barcode));
        $this->assertSame(200, $allowed->getStatusCode());
        $this->assertStringContainsString('Stok scrim otomatis ditambahkan 220 m', $allowed->getData(true)['message']);
        $this->assertDatabaseHas('join_foam_scans', ['scrim_code_used' => 'TRI20020', 'scrim_shortage' => 0]);
        $this->assertDatabaseHas('warehouse_scrims', ['id' => $scrimRoll->id, 'qty_remaining' => 0]);
        $scan = JoinFoamScan::query()->firstOrFail();
        $autoRoll = WarehouseScrim::query()->where('source', 'auto_scan')->firstOrFail();
        $this->assertSame(220.0, (float) $autoRoll->qty);
        $this->assertSame(0.0, (float) $autoRoll->qty_remaining);
        $this->assertSame('HT-75', $autoRoll->scrim_type);
        $this->assertSame(1650.0, (float) $autoRoll->scrim_width);
        $this->assertNull($autoRoll->lot_production);
        $this->assertSame($scan->id, (int) $autoRoll->auto_ref);
        $this->assertSame($scan->scanned_at->toDateString(), $autoRoll->received_at->toDateString());
        $this->assertDatabaseHas('warehouse_scrim_movements', [
            'warehouse_scrim_id' => $autoRoll->id,
            'type' => 'in',
            'qty' => 220,
        ]);
        $this->assertDatabaseHas('warehouse_scrim_movements', [
            'warehouse_scrim_id' => $autoRoll->id,
            'type' => 'out',
            'qty' => 220,
        ]);

        $request = Request::create('/warehouse-scrim/'.$autoRoll->id.'/complete-auto', 'PUT', [
            'lot_production' => 'LOT-AUTO-SCRIM',
        ]);
        $request->setUserResolver(fn (): User => $this->operator);
        $completed = app(WarehouseScrimController::class)->completeAuto($request, $autoRoll->id);
        $this->assertSame(200, $completed->getStatusCode());
        $this->assertSame('LOT-AUTO-SCRIM', $autoRoll->fresh()->lot_production);
        $this->assertNull($autoRoll->fresh()->roll_no);
        $this->assertNotNull($autoRoll->fresh()->completed_at);

    }

    public function test_scrim_shortage_rejects_the_entire_scan_when_stock_is_required(): void
    {
        config()->set('warehouse.join_foam_require_receiving', false);
        $item = $this->createWipItem(['scrim_code' => 'TRI20020']);
        $scrimRoll = $this->createScrimRoll('TRI20020', 'LOT-STRICT', 'T', 20, 20, '2026-10-01');
        $barcode = 'K|GR60923566|FOAM-01|240|GFGTK|240000X1450X3.1|240|0809261026';
        config()->set('warehouse.join_foam_require_scrim_stock', true);
        $rejected = app(JoinFoamController::class)->scan($this->scanRequest($item, $barcode));

        $this->assertSame(422, $rejected->getStatusCode());
        $this->assertStringContainsString('Stok scrim TRI20020 kurang 220 m.', $rejected->getData(true)['message']);
        $this->assertDatabaseMissing('join_foam_scans', ['wip_schedule_item_id' => $item->id]);
        $this->assertDatabaseHas('warehouse_foams', ['qty_remaining' => 240, 'status' => 'in_stock']);
        $this->assertDatabaseHas('warehouse_scrims', ['id' => $scrimRoll->id, 'qty_remaining' => 20]);
        $this->assertSame(0, DB::table('warehouse_foam_movements')->where('type', 'out')->count());
    }

    public function test_trial_scrim_roll_is_optional_and_cancel_restores_the_selected_roll(): void
    {
        $item = $this->createWipItem(['wip_type' => 'TRIAL', 'scrim_code' => 'TRI20020']);
        $firstRoll = $this->createScrimRoll('TRI20020', 'TRIAL-A', 'A', 50, 50, '2026-10-01');
        $selectedRoll = $this->createScrimRoll('TRI20020', 'TRIAL-B', 'B', 70, 70, '2026-10-02');
        $controller = app(JoinFoamController::class);

        $selected = $controller->trialUsageStore(
            $this->trialRequest(['meter' => 30, 'warehouse_scrim_id' => $selectedRoll->id]),
            $item->id,
        );
        $this->assertSame(200, $selected->getStatusCode());
        $this->assertDatabaseHas('warehouse_scrims', ['id' => $firstRoll->id, 'qty_remaining' => 50]);
        $this->assertDatabaseHas('warehouse_scrims', ['id' => $selectedRoll->id, 'qty_remaining' => 40]);

        $tooMuch = $controller->trialUsageStore(
            $this->trialRequest(['meter' => 41, 'warehouse_scrim_id' => $selectedRoll->id]),
            $item->id,
        );
        $this->assertSame(422, $tooMuch->getStatusCode());
        $this->assertSame('Meter terpakai melebihi qty sisa roll scrim.', $tooMuch->getData(true)['message']);

        $withoutRoll = $controller->trialUsageStore($this->trialRequest(['meter' => 10]), $item->id);
        $this->assertSame(200, $withoutRoll->getStatusCode());
        $this->assertDatabaseHas('warehouse_scrims', ['id' => $selectedRoll->id, 'qty_remaining' => 40]);

        $usage = JoinFoamTrialUsage::query()->whereNotNull('scrim_code_used')->firstOrFail();
        $cancel = Request::create('/production/join-foam/trial-usage/'.$usage->id, 'DELETE');
        $cancel->setUserResolver(fn (): User => $this->operator);
        $cancelResponse = $controller->trialUsageDestroy($cancel, $usage);

        $this->assertSame(200, $cancelResponse->getStatusCode());
        $this->assertDatabaseHas('warehouse_scrims', ['id' => $selectedRoll->id, 'qty_remaining' => 70]);
        $this->assertSame(1, DB::table('warehouse_scrim_movements')->where('type', 'reverse')->count());
        $this->assertSame(1, DB::table('warehouse_scrim_movements')->where('type', 'out')->count());
    }

    public function test_scrim_reconcile_dry_run_is_safe_and_persisted_run_is_idempotent(): void
    {
        $item = $this->createWipItem(['scrim_code' => 'TRI20020']);
        $emptyCodeItem = $item->header()->firstOrFail()->items()->create([
            'wip_code' => 'WIP-EMPTY-SCRIM',
            'foam_code' => 'FOAM-01',
            'type_foam' => 'Foam Type',
            'roll' => 1,
            'meter' => 10,
        ]);
        $roll = $this->createScrimRoll('TRI20020', 'RECONCILE', 'R1', 50, 50, '2026-10-01');
        $scan = $item->scans()->create([
            'barcode_raw' => 'LEGACY-SCRIM-SCAN',
            'foam_code_scan' => 'FOAM-01',
            'aktual' => 30,
            'lot_produksi' => 'LOT-LEGACY',
            'scanned_by' => $this->operator->id,
            'scanned_at' => now(),
        ]);
        $emptyCodeItem->scans()->create([
            'barcode_raw' => 'LEGACY-SCRIM-SKIP',
            'foam_code_scan' => 'FOAM-01',
            'aktual' => 10,
            'lot_produksi' => 'LOT-EMPTY',
            'scanned_by' => $this->operator->id,
            'scanned_at' => now(),
        ]);

        $this->artisan('warehouse:reconcile-scrim-join-foam', ['--dry-run' => true])
            ->expectsOutputToContain('Dry-run selesai. | Berhasil: 1 | Dengan shortage: 0 | Dilewati: 1')
            ->expectsOutputToContain('Scrim Code kosong.')
            ->assertExitCode(0);
        $this->assertNull($scan->fresh()->scrim_code_used);
        $this->assertDatabaseHas('warehouse_scrims', ['id' => $roll->id, 'qty_remaining' => 50]);
        $this->assertDatabaseCount('warehouse_scrim_movements', 0);

        $this->artisan('warehouse:reconcile-scrim-join-foam')
            ->expectsOutputToContain('Rekonsiliasi selesai. | Berhasil: 1 | Dengan shortage: 0 | Dilewati: 1')
            ->assertExitCode(0);
        $this->assertDatabaseHas('join_foam_scans', [
            'id' => $scan->id,
            'scrim_code_used' => 'TRI20020',
            'scrim_shortage' => 0,
        ]);
        $this->assertDatabaseHas('warehouse_scrims', ['id' => $roll->id, 'qty_remaining' => 20]);
        $movementCount = DB::table('warehouse_scrim_movements')->count();
        $this->artisan('warehouse:reconcile-scrim-join-foam')->assertExitCode(0);
        $this->assertSame($movementCount, DB::table('warehouse_scrim_movements')->count());
    }

    public function test_reconcile_command_is_dry_run_safe_and_idempotent(): void
    {
        $item = $this->createWipItem(['foam_code' => 'FOAM-01']);
        $barcode = 'K|A|FOAM-01|240|B|C|50|LOT0001';
        $this->ensureWarehouseRollForBarcode($barcode);
        $scan = $item->scans()->create([
            'barcode_raw' => $barcode,
            'foam_code_scan' => 'FOAM-01',
            'aktual' => 30,
            'lot_produksi' => 'LOT0001',
            'scanned_by' => $this->operator->id,
            'scanned_at' => now(),
        ]);

        $this->artisan('warehouse:reconcile-join-foam', ['--dry-run' => true])
            ->expectsOutputToContain('Dry-run selesai. Berhasil: 1')
            ->assertExitCode(0);
        $this->assertNull($scan->fresh()->warehouse_foam_movement_id);
        $this->assertDatabaseHas('warehouse_foams', ['qty_remaining' => 50]);

        $this->artisan('warehouse:reconcile-join-foam')
            ->expectsOutputToContain('Rekonsiliasi selesai. Berhasil: 1')
            ->assertExitCode(0);
        $reconciled = $scan->fresh();
        $this->assertNotNull($reconciled->warehouse_foam_id);
        $this->assertNotNull($reconciled->warehouse_foam_movement_id);
        $this->assertDatabaseHas('warehouse_foams', [
            'id' => $reconciled->warehouse_foam_id,
            'qty_remaining' => 20,
        ]);

        $movementCount = DB::table('warehouse_foam_movements')->count();
        $this->artisan('warehouse:reconcile-join-foam')->assertExitCode(0);
        $this->assertSame($movementCount, DB::table('warehouse_foam_movements')->count());
    }

    private function createWipItem(array $attributes = []): SchWip
    {
        $header = SchWipHeader::query()->create([
            'wip_id' => 'WIP-261014',
            'schedule_date' => '2026-10-14',
        ]);

        return $header->items()->create(array_merge([
            'wip_code' => 'WIP-01',
            'foam_code' => 'FOAM-01',
            'foam_alt' => null,
            'type_foam' => 'Foam Type',
            'roll' => 2,
            'meter' => 480,
        ], $attributes));
    }

    private function createPermissionTables(): void
    {
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });
        Schema::create('model_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type']);
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });
        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type']);
            $table->primary(['role_id', 'model_id', 'model_type']);
        });
        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });
    }

    private function createScrimRoll(
        string $scrimCode,
        string $productionLot,
        string $rollNo,
        float $quantity,
        float $remaining,
        string $receivedAt,
    ): WarehouseScrim {
        return WarehouseScrim::query()->create([
            'scrim_code' => $scrimCode,
            'scrim_type' => 'HT-75',
            'scrim_width' => 1450,
            'lot_production' => $productionLot,
            'roll_no' => $rollNo,
            'qty' => $quantity,
            'qty_remaining' => $remaining,
            'location' => 'A1',
            'received_at' => $receivedAt,
        ]);
    }

    private function scanRequest(SchWip $item, string $barcode): Request
    {
        $this->ensureWarehouseRollForBarcode($barcode);
        $request = Request::create('/production/join-foam/scan', 'POST', [
            'schedule_code' => $item->schwip_id,
            'barcode' => $barcode,
        ]);
        $request->setUserResolver(fn (): User => $this->operator);

        return $request;
    }

    private function trialRequest(array $input): Request
    {
        $request = Request::create('/production/join-foam/trial-usage', 'POST', $input);
        $request->setUserResolver(fn (): User => $this->operator);

        return $request;
    }

    private function ensureWarehouseRollForBarcode(string $barcode): void
    {
        $segments = explode('|', $barcode);
        if (count($segments) !== 8 || ! is_numeric($segments[6]) || (float) $segments[6] <= 0) {
            return;
        }

        if (DB::table('foam_receiving')->where('barcode_raw', $barcode)->exists()) {
            return;
        }

        $this->createWarehouseRoll(
            trim($segments[2]),
            trim($segments[1]),
            trim($segments[7]),
            (float) $segments[6],
            $barcode,
        );
    }

    private function createWarehouseRoll(
        string $foamCode,
        string $lotLooper,
        string $lotFoaming,
        float $quantity,
        ?string $barcode = null,
    ): WarehouseFoam {
        $receivingId = DB::table('foam_receiving')->insertGetId([
            'barcode_raw' => $barcode ?? 'TEST|'.$foamCode.'|'.uniqid('', true),
        ]);

        return WarehouseFoam::query()->create([
            'foam_receiving_id' => $receivingId,
            'foam_code' => $foamCode,
            'lot_looper' => $lotLooper,
            'lot_foaming' => $lotFoaming,
            'qty' => $quantity,
            'qty_remaining' => $quantity,
            'status' => 'in_stock',
            'received_at' => now(),
        ]);
    }
}
