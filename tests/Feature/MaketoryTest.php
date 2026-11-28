<?php

namespace Tests\Feature;

use App\Events\MaketoryScanned;
use App\Events\ProductionRealtimeUpdated;
use App\Models\JoinFabricScan;
use App\Models\MaketoryScan;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Models\User;
use App\Services\MaketoryStatsService;
use App\Support\MaketoryProductionDay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class MaketoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');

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
            $table->string('model')->nullable();
            $table->string('fabric_code')->nullable();
            $table->string('fabric')->nullable();
            $table->string('color')->nullable();
            $table->string('ft')->nullable();
            $table->timestamps();
        });

        Schema::create('sch_prod_headers', function (Blueprint $table): void {
            $table->id();
            $table->string('prod_id')->unique();
            $table->date('schedule_date');
            $table->string('shift');
            $table->unsignedInteger('revisi')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sch_prods', function (Blueprint $table): void {
            $table->id();
            $table->string('schprod_id');
            $table->unsignedInteger('no_urut');
            $table->string('row_type')->nullable();
            $table->string('production_type')->nullable();
            $table->decimal('meter', 12, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('join_fabric_scans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_id')->nullable();
            $table->unsignedBigInteger('repair_header_id')->nullable();
            $table->string('scan_type')->default('regular');
            $table->unsignedBigInteger('repair_of_scan_id')->nullable();
            $table->string('repair_status', 16)->nullable();
            $table->string('repair_resolution', 20)->nullable();
            $table->string('id_barang', 50);
            $table->string('lot_fabric', 100);
            $table->decimal('qty_fabric', 10, 2);
            $table->timestamp('scanned_at');
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();
            $table->timestamp('deleted_at')->nullable();
        });

        foreach (['warehouse_foams', 'warehouse_wips', 'warehouse_fabrics', 'warehouse_finish_goods'] as $tableName) {
            Schema::create($tableName, fn (Blueprint $table) => $table->id());
        }

        $permissionMigration = require database_path('migrations/2026_10_06_124301_create_permission_tables.php');
        $permissionMigration->up();
        $maketoryMigration = require database_path('migrations/2026_11_19_000100_create_maketory_scans_table.php');
        $maketoryMigration->up();
    }

    public function test_valid_scan_stores_original_qr_updates_actual_and_leaves_warehouse_tables_unchanged(): void
    {
        $user = $this->userWithPermissions('maketory.scan');
        $date = app(MaketoryProductionDay::class)->today()->toDateString();
        $product = $this->createSchedule('join-valid', $date, 'Shift 1', 0, 100);
        $this->createJoinScan($product, '2', '129-25', 40);
        $before = $this->warehouseCounts();
        $raw = '2|129-25|40';

        $this->actingAs($user)
            ->postJson('/maketory/scan', ['barcode' => $raw])
            ->assertOk()
            ->assertJsonPath('actual', 40)
            ->assertJsonPath('achievement', 40)
            ->assertJsonPath('last_scan.fabric_id', '2')
            ->assertJsonPath('last_scan.lot', '129-25')
            ->assertJsonPath('last_scan.qty', 40)
            ->assertJsonPath('last_scan.unit', null)
            ->assertJsonPath('record.raw_code', $raw)
            ->assertJsonPath('record.sequence_number', 1);

        $this->assertDatabaseCount('maketory_scans', 1);
        $this->assertSame($raw, MaketoryScan::query()->firstOrFail()->raw_code);
        $this->assertSame($before, $this->warehouseCounts());
    }

    public function test_same_label_is_rejected_for_the_same_production_day(): void
    {
        $user = $this->userWithPermissions('maketory.scan');
        $date = app(MaketoryProductionDay::class)->today()->toDateString();
        $product = $this->createSchedule('join-duplicate', $date, 'Shift 1', 0, 0);
        $this->createJoinScan($product, '2', '087-42', 40);
        $payload = ['barcode' => '2|087-42|40'];

        $this->actingAs($user)->postJson('/maketory/scan', $payload)->assertOk();
        $this->postJson('/maketory/scan', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Label sudah discan hari ini');

        $this->assertDatabaseCount('maketory_scans', 1);
    }

    public function test_scanner_page_requires_view_permission_and_shows_the_finish_good_dashboard(): void
    {
        $this->actingAs($this->createUser())->get('/maketory')->assertForbidden();

        $user = $this->userWithPermissions('maketory.view');
        $today = app(MaketoryProductionDay::class)->today()->toDateString();
        $this->actingAs($user)
            ->get('/maketory')
            ->assertOk()
            ->assertSee('Maketory Finish Good')
            ->assertSee('Scan Record')
            ->assertSee('Schedule')
            ->assertSee('Achievement')
            ->assertSee('id="maketory-scan-date"', false)
            ->assertSee('data-date-value="'.$today.'"', false)
            ->assertSee('data-max-date="'.$today.'"', false)
            ->assertSee('id="maketory-barcode"', false)
            ->assertSee('id="maketory-schedule"', false)
            ->assertSee('id="maketory-actual"', false)
            ->assertSee('id="maketory-achievement"', false)
            ->assertSee('id="maketory-record-table"', false)
            ->assertSee('id="maketory-id-filter"', false)
            ->assertSee('JAM');
    }

    public function test_records_endpoint_returns_raw_qr_newest_first_with_stable_sequence_numbers(): void
    {
        $date = app(MaketoryProductionDay::class)->today()->toDateString();
        $user = $this->userWithPermissions('maketory.view');
        $this->createMaketoryScan($date, '2', 'LOT-1', 10, $date.' 08:15:00', $user);
        $this->createMaketoryScan($date, '3', 'LOT-2', 20, $date.' 16:15:00', $user);
        $this->createMaketoryScan($date, '4', 'LOT-3', 30, $date.' 01:15:00', $user);

        $this->actingAs($user)
            ->getJson('/maketory/records?scan_date='.$date)
            ->assertOk()
            ->assertJsonPath('schedule', 0)
            ->assertJsonPath('actual', 60)
            ->assertJsonPath('scan_count', 3)
            ->assertJsonCount(3, 'records')
            ->assertJsonPath('records.0.sequence_number', 3)
            ->assertJsonPath('records.0.raw_code', '3|LOT-2|20')
            ->assertJsonPath('records.0.scanned_at', '16:15:00')
            ->assertJsonPath('records.2.sequence_number', 1)
            ->assertJsonPath('records.2.raw_code', '4|LOT-3|30');
    }

    public function test_export_uses_selected_date_and_shift_filter(): void
    {
        Excel::fake();
        $date = app(MaketoryProductionDay::class)->today()->toDateString();
        $user = $this->userWithPermissions('maketory.view');
        $this->createMaketoryScan($date, '2', 'LOT-1', 10, $date.' 08:15:00', $user);
        $this->createMaketoryScan($date, '3', 'LOT-2', 20, $date.' 16:15:00', $user);

        $this->actingAs($user)
            ->get('/maketory/export?scan_date='.$date.'&shift=shift-1')
            ->assertOk();

        Excel::assertDownloaded('maketory-'.$date.'-shift-1.xlsx', function ($export): bool {
            $rows = $export->collection();

            return $rows->count() === 1
                && $rows->first()['fabric_id'] === '2';
        });
    }

    public function test_past_schedule_can_be_loaded_and_scanned_on_its_production_date(): void
    {
        $today = app(MaketoryProductionDay::class)->today();
        $pastDate = $today->subDay();
        $product = $this->createSchedule('past-schedule', $pastDate->toDateString(), 'Shift 1', 0, 1000);
        $this->createJoinScan($product, '2', '087-42', 30);
        $user = $this->userWithPermissions('maketory.view', 'maketory.scan');

        $this->actingAs($user)
            ->getJson('/maketory/stats?scan_date='.$pastDate->toDateString())
            ->assertOk()
            ->assertJsonPath('schedule', 1000)
            ->assertJsonPath('actual', 0)
            ->assertJsonPath('production_date', $pastDate->toDateString());

        $this->postJson('/maketory/scan', [
            'barcode' => '2|087-42|30',
            'scan_date' => $pastDate->toDateString(),
        ])
            ->assertOk()
            ->assertJsonPath('schedule', 1000)
            ->assertJsonPath('actual', 30)
            ->assertJsonPath('production_date', $pastDate->toDateString());

        $scan = MaketoryScan::query()->firstOrFail();
        $this->assertSame('2', $scan->fabric_id);
        $this->assertSame('087-42', $scan->lot);
        $this->assertSame($pastDate->toDateString(), $scan->scan_date->toDateString());

        $todayProduct = $this->createSchedule('today-schedule', $today->toDateString(), 'Shift 1', 0, 0);
        $this->createJoinScan($todayProduct, '2', '087-42', 30);
        $this->postJson('/maketory/scan', ['barcode' => '2|087-42|30'])->assertOk();
        $this->assertDatabaseCount('maketory_scans', 2);
    }

    public function test_barcode_without_active_join_fabric_scan_is_rejected(): void
    {
        $user = $this->userWithPermissions('maketory.scan');

        $this->actingAs($user)
            ->postJson('/maketory/scan', ['barcode' => '2|087-42|30'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Label belum discan di Join Fabric untuk tanggal schedule yang dipilih.');

        $date = app(MaketoryProductionDay::class)->today()->toDateString();
        $product = $this->createSchedule('join-canceled', $date, 'Shift 1', 0, 0);
        $this->createJoinScan($product, '3', '087-43', 10, true);
        $this->postJson('/maketory/scan', ['barcode' => '3|087-43|10'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('barcode');

        $this->assertDatabaseCount('maketory_scans', 0);
    }

    public function test_future_schedule_date_is_rejected_for_stats_and_scan(): void
    {
        $futureDate = app(MaketoryProductionDay::class)->today()->addDay()->toDateString();
        $user = $this->userWithPermissions('maketory.view', 'maketory.scan');

        $this->actingAs($user)
            ->getJson('/maketory/stats?scan_date='.$futureDate)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('scan_date');
        $this->postJson('/maketory/scan', [
            'barcode' => '2|087-42|30',
            'scan_date' => $futureDate,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('scan_date');

        $this->assertDatabaseCount('maketory_scans', 0);
    }

    public function test_invalid_qr_is_rejected_without_saving_a_scan(): void
    {
        $user = $this->userWithPermissions('maketory.scan');

        $this->actingAs($user)
            ->postJson('/maketory/scan', ['barcode' => '2|087-42'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('barcode');
        $this->postJson('/maketory/scan', ['barcode' => '2|087-42|abc'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('barcode');

        $this->assertDatabaseCount('maketory_scans', 0);
    }

    public function test_stats_use_latest_active_schedule_and_round_achievement_to_one_decimal(): void
    {
        $date = app(MaketoryProductionDay::class)->today()->toDateString();
        $this->createSchedule('schedule-old', $date, 'Shift 1', 0, 5000);
        $this->createSchedule('schedule-latest', $date, 'Shift 1', 1, 8410);
        MaketoryScan::query()->create([
            'scan_date' => $date,
            'fabric_id' => '2',
            'lot' => '087-42',
            'qty' => 100,
            'unit' => 'M',
            'raw_code' => '2|087-42|100',
            'scanned_at' => now(),
        ]);

        $stats = app(MaketoryStatsService::class)->today();

        $this->assertSame(8410.0, $stats['schedule']);
        $this->assertSame(100.0, $stats['actual']);
        $this->assertSame(1.2, $stats['achievement']);
    }

    public function test_zero_schedule_uses_dash_for_achievement(): void
    {
        $stats = app(MaketoryStatsService::class)->today();

        $this->assertSame(0.0, $stats['schedule']);
        $this->assertSame('-', $stats['achievement']);
    }

    public function test_production_day_observes_configured_cutoff(): void
    {
        config(['maketory.production_day_cutoff' => '06:00:00']);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-19 05:59:59', 'Asia/Jakarta'));

        try {
            $this->assertSame('2026-11-18', app(MaketoryProductionDay::class)->today()->toDateString());
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-19 06:00:00', 'Asia/Jakarta'));
            $this->assertSame('2026-11-19', app(MaketoryProductionDay::class)->today()->toDateString());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_scan_permission_is_required_and_success_dispatches_broadcast_event(): void
    {
        Event::fake([MaketoryScanned::class, ProductionRealtimeUpdated::class]);
        $user = $this->userWithPermissions('maketory.scan');
        $date = app(MaketoryProductionDay::class)->today()->toDateString();
        $product = $this->createSchedule('join-event', $date, 'Shift 1', 0, 0);
        $this->createJoinScan($product, '2', '087-42', 30);

        $this->actingAs($user)
            ->postJson('/maketory/scan', ['barcode' => '2|087-42|30'])
            ->assertOk();

        Event::assertDispatched(MaketoryScanned::class, function (MaketoryScanned $event): bool {
            $payload = $event->broadcastWith();

            return $payload['actual'] === 30.0
                && $payload['last_scan']['lot'] === '087-42';
        });
        Event::assertDispatched(ProductionRealtimeUpdated::class, fn (ProductionRealtimeUpdated $event): bool => (
            $event->date === $date && $event->source === 'scan'
        ));

        $unauthorized = $this->createUser();
        $this->actingAs($unauthorized)
            ->postJson('/maketory/scan', ['barcode' => '3|087-43|10'])
            ->assertForbidden();
    }

    public function test_permission_migration_registers_and_assigns_both_maketory_permissions(): void
    {
        foreach (['Admin', 'Supervisor', 'Operator'] as $name) {
            Role::query()->create(['name' => $name, 'guard_name' => 'web']);
        }

        $migration = require database_path('migrations/2026_11_19_000200_add_maketory_permissions.php');
        $migration->up();
        $migration->up();

        $this->assertDatabaseCount('permissions', 2);
        foreach (Role::query()->get() as $role) {
            $this->assertTrue($role->hasPermissionTo('maketory.view'));
            $this->assertTrue($role->hasPermissionTo('maketory.scan'));
        }
    }

    public function test_broadcast_failure_does_not_undo_a_saved_scan(): void
    {
        Event::listen(MaketoryScanned::class, function (): void {
            throw new \RuntimeException('Broadcast is unavailable.');
        });
        Event::listen(ProductionRealtimeUpdated::class, function (): void {
            throw new \RuntimeException('Production realtime broadcast is unavailable.');
        });
        $user = $this->userWithPermissions('maketory.scan');
        $date = app(MaketoryProductionDay::class)->today()->toDateString();
        $product = $this->createSchedule('join-broadcast-failure', $date, 'Shift 1', 0, 0);
        $this->createJoinScan($product, '2', '087-42', 30);

        $this->actingAs($user)
            ->postJson('/maketory/scan', ['barcode' => '2|087-42|30'])
            ->assertOk()
            ->assertJsonPath('actual', 30);

        $this->assertDatabaseCount('maketory_scans', 1);
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = $this->createUser();
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::query()->firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function createUser(): User
    {
        return User::query()->create([
            'name' => 'Maketory Operator',
            'username' => 'maketory-operator',
            'email' => 'maketory-'.Str::uuid().'@example.test',
            'password' => 'password',
        ]);
    }

    private function createSchedule(string $prodId, string $date, string $shift, int $revision, float $meter): SchProd
    {
        SchProdHeader::query()->create([
            'prod_id' => $prodId,
            'schedule_date' => $date,
            'shift' => $shift,
            'revisi' => $revision,
            'archived_at' => null,
        ]);

        return SchProd::query()->create([
            'schprod_id' => $prodId,
            'no_urut' => 1,
            'row_type' => 'product',
            'production_type' => 'regular',
            'meter' => $meter,
        ]);
    }

    private function createJoinScan(SchProd $product, string $id, string $lot, float $qty, bool $canceled = false): JoinFabricScan
    {
        return JoinFabricScan::query()->create([
            'sch_prod_id' => $product->getKey(),
            'scan_type' => 'regular',
            'id_barang' => $id,
            'lot_fabric' => $lot,
            'qty_fabric' => $qty,
            'scanned_at' => now(),
            'canceled_at' => $canceled ? now() : null,
        ]);
    }

    private function createMaketoryScan(
        string $date,
        string $fabricId,
        string $lot,
        float $qty,
        string $scannedAt,
        User $user,
    ): MaketoryScan {
        return MaketoryScan::query()->create([
            'scan_date' => $date,
            'fabric_id' => $fabricId,
            'lot' => $lot,
            'qty' => $qty,
            'raw_code' => $fabricId.'|'.$lot.'|'.$qty,
            'scanned_by' => $user->getKey(),
            'scanned_at' => CarbonImmutable::parse($scannedAt, 'Asia/Jakarta'),
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function warehouseCounts(): array
    {
        return collect(['warehouse_foams', 'warehouse_wips', 'warehouse_fabrics', 'warehouse_finish_goods'])
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])
            ->all();
    }
}
