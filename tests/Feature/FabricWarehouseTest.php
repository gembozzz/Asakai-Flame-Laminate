<?php

namespace Tests\Feature;

use App\Exports\FabricReceivingExport;
use App\Exports\WarehouseFabricExport;
use App\Exports\WarehouseFabricSummaryExport;
use App\Http\Controllers\WarehouseFabricSummaryController;
use App\Models\FabricReceiving;
use App\Models\FabricReceivingBatch;
use App\Models\User;
use App\Models\WarehouseFabric;
use App\Models\WarehouseFabricMovement;
use App\Services\WarehouseFabricStockService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use LogicException;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FabricWarehouseTest extends TestCase
{
    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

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
            $table->string('customer')->nullable();
            $table->string('model')->nullable();
            $table->string('fabric_code')->nullable()->index();
            $table->string('fabric')->nullable();
            $table->string('color')->nullable();
            $table->string('foam')->nullable();
            $table->string('ft')->nullable();
            $table->double('foam_width')->nullable();
            $table->string('scrim_code')->nullable();
            $table->decimal('qty_roll', 10, 2)->nullable();
        });
        Schema::create('fabric_receivings', function (Blueprint $table): void {
            $table->id();
            $table->string('receiving_no')->nullable()->index();
            $table->unsignedBigInteger('receiving_batch_id')->nullable();
            $table->string('fabric_status')->default('common');
            $table->string('item_id')->nullable();
            $table->string('trial_id')->nullable();
            $table->string('trial_customer')->nullable();
            $table->string('trial_model')->nullable();
            $table->string('trial_fabric_name')->nullable();
            $table->string('trial_color')->nullable();
            $table->string('trial_foam_type')->nullable();
            $table->string('trial_ft')->nullable();
            $table->string('trial_size_foam')->nullable();
            $table->string('trial_scrim')->nullable();
            $table->string('fabric_code')->index();
            $table->string('fabric');
            $table->string('color')->index();
            $table->string('lot_production')->index();
            $table->string('roll_no', 50)->nullable();
            $table->decimal('qty', 10, 2);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('fabric_receiving_daily_counters', function (Blueprint $table): void {
            $table->date('receiving_date')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
        Schema::create('fabric_receiving_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('receiving_no')->unique();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('reservation_token_hash', 64)->nullable()->unique();
            $table->string('status')->default('open');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('warehouse_fabrics', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('fabric_receiving_id')->nullable()->unique();
            $table->string('fabric_code');
            $table->string('fabric');
            $table->string('color');
            $table->string('lot_production');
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
            $table->softDeletes();
        });
        Schema::create('warehouse_fabric_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('warehouse_fabric_id');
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
        Schema::create('app_settings', function (Blueprint $table): void {
            $table->string('key', 100)->primary();
            $table->text('value');
            $table->timestamps();
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->unique(['name', 'guard_name']);
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->unique(['name', 'guard_name']);
            $table->timestamps();
        });
        Schema::create('model_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });
        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });
        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ([
            'fabric-receiving.view',
            'fabric-receiving.create',
            'fabric-receiving.edit',
            'fabric-receiving.delete',
            'fabric-receiving.export',
            'warehouse-fabric.view',
            'warehouse-fabric.update',
            'warehouse-fabric.export',
            'warehouse-fabric-summary.view',
            'warehouse-fabric-summary.export',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        URL::forceRootUrl('http://localhost');
        $this->operator = User::query()->create([
            'name' => 'Fabric Operator',
            'username' => 'fabric-operator',
            'email' => 'fabric-operator@example.test',
            'password' => 'password',
        ]);
        $this->actingAs($this->operator);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('warehouse_fabric_movements');
        Schema::dropIfExists('warehouse_fabrics');
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('fabric_receiving_daily_counters');
        Schema::dropIfExists('fabric_receivings');
        Schema::dropIfExists('fabric_receiving_batches');
        Schema::dropIfExists('item_masters');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_receiving_create_and_update_sync_to_warehouse_and_append_immutable_movements(): void
    {
        $this->createItemMaster();
        $this->grant('fabric-receiving.create', 'fabric-receiving.edit');

        $this->postReceiving($this->receivingPayload())
            ->assertRedirect(route('fabric-receiving.index'));

        $receiving = FabricReceiving::query()->sole();
        $warehouse = WarehouseFabric::query()->sole();
        $this->assertSame('FABRIC-001', $receiving->fabric_code);
        $this->assertSame('FA-'.now('Asia/Jakarta')->format('ymd').'001', $receiving->receiving_no);
        $this->assertSame('FABRIC-001', $warehouse->fabric_code);
        $this->assertSame('NAVY', $warehouse->color);
        $this->assertSame('80.00', $warehouse->qty_remaining);
        $this->assertSame(WarehouseFabric::STATUS_IN_STOCK, $warehouse->status);
        $this->assertDatabaseHas('warehouse_fabric_movements', [
            'warehouse_fabric_id' => $warehouse->id,
            'type' => 'in',
            'qty' => 80,
            'qty_before' => 0,
            'qty_after' => 80,
        ]);

        $this->put(route('fabric-receiving.update', $receiving->id), [
            ...$this->receivingPayload(),
            'lot_production' => 'LOT-UPDATED',
            'qty' => '95.25',
        ])->assertRedirect(route('fabric-receiving.index'));

        $warehouse->refresh();
        $this->assertSame('Fabric A', $warehouse->fabric);
        $this->assertSame('LOT-UPDATED', $warehouse->lot_production);
        $this->assertSame('95.25', $warehouse->qty_remaining);
        $this->assertDatabaseCount('warehouse_fabric_movements', 2);
        $this->assertDatabaseHas('warehouse_fabric_movements', [
            'warehouse_fabric_id' => $warehouse->id,
            'type' => 'adjustment',
            'qty_before' => 80,
            'qty_after' => 95.25,
        ]);
        $this->assertDatabaseHas('warehouse_fabric_movements', [
            'warehouse_fabric_id' => $warehouse->id,
            'type' => 'in',
            'qty' => 80,
        ]);
    }

    public function test_receiving_numbers_increment_per_jakarta_day_and_status_filter_applies_to_exports(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 01:00:00', 'UTC'));
        $this->createItemMaster();
        $this->grant('fabric-receiving.create', 'fabric-receiving.view', 'fabric-receiving.export');

        $this->postReceiving([...$this->receivingPayload(), 'lot_production' => 'LOT-A'])
            ->assertRedirect(route('fabric-receiving.index'));
        $this->postReceiving([...$this->receivingPayload(), 'lot_production' => 'LOT-B'])
            ->assertRedirect(route('fabric-receiving.index'));
        $this->assertSame(
            ['FA-261214001', 'FA-261214002'],
            FabricReceiving::query()->orderBy('id')->pluck('receiving_no')->all(),
        );

        Carbon::setTestNow(Carbon::parse('2026-12-15 01:00:00', 'UTC'));
        $this->postReceiving([...$this->receivingPayload(), 'lot_production' => 'LOT-C'])
            ->assertRedirect(route('fabric-receiving.index'));
        $this->assertSame('FA-261215001', FabricReceiving::query()->orderByDesc('id')->value('receiving_no'));

        $this->createItemMaster(2, 'FABRIC-002', 'Fabric B', 'RED');
        $this->postReceiving([
            'fabric_status' => 'plan',
            'item_id' => '2',
            'lot_production' => 'PLAN-LOT',
            'qty' => '10',
        ])->assertRedirect(route('fabric-receiving.index'));

        $this->get(route('fabric-receiving.index', ['status' => 'common']))
            ->assertOk()
            ->assertSee('fabric-receiving-table');
        $this->get(route('fabric-receiving.index', ['status' => 'plan']))
            ->assertOk()
            ->assertSee('/fabric-receiving/data')
            ->assertSee('Allocated');
        $this->getJson(route('fabric-receiving.data', ['status' => 'plan', 'draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.lot_production', 'PLAN-LOT');

        $export = new FabricReceivingExport(['status' => 'common']);
        $this->assertSame(12, count($export->headings()));
        $this->assertSame(3, $export->query()->count());
        $planExport = new FabricReceivingExport(['status' => 'plan']);
        $this->assertSame(1, $planExport->query()->count());
        $this->assertSame('Allocated', $planExport->map($planExport->query()->first())[3]);
        Carbon::setTestNow();
    }

    public function test_receiving_table_uses_server_pagination_search_and_column_filters(): void
    {
        $this->grant('fabric-receiving.view');
        foreach (range(1, 12) as $index) {
            FabricReceiving::query()->create([
                'receiving_no' => sprintf('FA-260101%03d', $index),
                'fabric_status' => $index === 12 ? 'plan' : 'common',
                'item_id' => $index === 12 ? 'ITEM-12' : null,
                'fabric_code' => 'FABRIC-'.$index,
                'fabric' => 'Fabric '.$index,
                'color' => $index === 12 ? 'RED' : 'BLUE',
                'lot_production' => 'LOT-'.$index,
                'roll_no' => 'R-'.$index,
                'qty' => $index * 10,
                'created_by' => $this->operator->id,
            ]);
        }

        $this->getJson(route('fabric-receiving.data', [
            'draw' => 2,
            'start' => 5,
            'length' => 5,
        ]))
            ->assertOk()
            ->assertJsonPath('draw', 2)
            ->assertJsonPath('recordsTotal', 12)
            ->assertJsonPath('recordsFiltered', 12)
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('totalQtyFiltered', 780);

        $this->getJson(route('fabric-receiving.data', [
            'draw' => 3,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => 'LOT-12'],
        ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.receiving_no', 'FA-260101012');

        $this->getJson(route('fabric-receiving.data', [
            'draw' => 4,
            'start' => 0,
            'length' => 10,
            'filters' => ['fabric_status' => ['plan']],
        ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.fabric_status', '<span class="inline-flex rounded-full bg-blue-50 px-2.5 py-1 text-xs font-medium text-blue-700 dark:bg-blue-500/15 dark:text-blue-300">Allocated</span>');

        $this->getJson(route('fabric-receiving.filter-options', ['column' => 'fabric_status']))
            ->assertOk()
            ->assertJsonPath('values.0.value', 'plan')
            ->assertJsonPath('values.0.label', 'Allocated')
            ->assertJsonPath('values.1.value', 'common');
    }

    public function test_plan_and_trial_receivings_store_status_data_and_preserve_warehouse_fields(): void
    {
        DB::table('item_masters')->insert([
            'id_barang' => '106',
            'customer' => 'TOYOTA BOSHOKU INDONESIA',
            'model' => 'TJIM2 MID GREY',
            'fabric_code' => 'FABRIC-106',
            'fabric' => 'TJIM2 MID GREY',
            'color' => 'GREY',
            'foam' => 'ULQ-GR',
            'ft' => '3',
            'foam_width' => 1530,
            'scrim_code' => 'NT',
        ]);
        $this->grant('fabric-receiving.create');

        $this->postReceiving([
            'fabric_status' => 'plan',
            'item_id' => '106',
            'lot_production' => '12365FF4',
            'roll_no' => 'R-106',
            'qty' => '30',
        ])->assertRedirect(route('fabric-receiving.index'));

        $planned = FabricReceiving::query()->sole();
        $this->assertSame('plan', $planned->fabric_status);
        $this->assertSame('106', $planned->item_id);
        $this->assertSame('FABRIC-106', WarehouseFabric::query()->sole()->fabric_code);
        $this->assertSame('TJIM2 MID GREY', WarehouseFabric::query()->sole()->fabric);

        $this->postReceiving([
            'fabric_status' => 'trial',
            'trial_id' => 'TRIAL',
            'trial_customer' => 'SHIMNU HANA INDONESIA',
            'trial_model' => 'CL2D',
            'trial_fabric_name' => 'CL2D-A1',
            'trial_color' => 'BLACK',
            'trial_foam_type' => 'ULQ-GR',
            'trial_ft' => '3',
            'trial_size_foam' => '1530',
            'trial_scrim' => 'NT',
            'lot_production' => 'TR001',
            'qty' => '40',
        ])->assertRedirect(route('fabric-receiving.index'));

        $trial = FabricReceiving::query()->where('fabric_status', 'trial')->sole();
        $this->assertSame('TRIAL', $trial->fabric_code);
        $this->assertSame('CL2D-A1', $trial->fabric);
        $this->assertSame('BLACK', $trial->color);
        $this->assertSame(2, WarehouseFabric::query()->count());
    }

    public function test_identical_qr_payloads_and_separator_characters_are_rejected(): void
    {
        $this->createItemMaster();
        $this->grant('fabric-receiving.create');
        $payload = $this->receivingPayload();

        $this->postReceiving($payload)->assertRedirect(route('fabric-receiving.index'));
        $this->postReceiving($payload)
            ->assertSessionHasErrors(['lot_production' => 'Kombinasi sudah ada: '.FabricReceiving::query()->first()->receiving_no]);
        $this->postReceiving([...$payload, 'lot_production' => "LOT|\nB"])
            ->assertSessionHasErrors('lot_production');
        $this->assertDatabaseCount('fabric_receivings', 1);

        $this->grant('fabric-receiving.delete');
        $receiving = FabricReceiving::query()->sole();
        $this->delete(route('fabric-receiving.destroy', $receiving->id))
            ->assertRedirect(route('fabric-receiving.index'));
        $this->postReceiving($payload)
            ->assertSessionHasErrors(['lot_production' => "Kombinasi sudah ada: {$receiving->receiving_no}"]);
    }

    public function test_save_and_add_again_preserves_status_and_selection_but_clears_roll_fields(): void
    {
        $this->createItemMaster();
        $this->grant('fabric-receiving.create');
        $receivingNo = $this->nextReceivingNumber()['receiving_no'];

        $response = $this->postReceiving([
            ...$this->receivingPayload(),
            'submit_action' => 'add_another',
        ], $receivingNo)->assertRedirect(route('fabric-receiving.index'));

        $response->assertSessionHas('add_another', true);
        $response->assertSessionMissing('print_receiving_id');
        $response->assertSessionHas('_old_input.fabric_status', 'common');
        $response->assertSessionHas('_old_input.fabric_code', 'FABRIC-001');
        $response->assertSessionHas('_old_input.receiving_no', $receivingNo);
        $response->assertSessionHas('_old_input.lot_production', '');
        $response->assertSessionHas('_old_input.roll_no', '');
        $response->assertSessionHas('_old_input.qty', '');
        $batch = FabricReceivingBatch::query()->sole();
        $response->assertSessionHas('_old_input.continuing_batch_id', $batch->id);
        $this->assertDatabaseHas('fabric_receiving_batches', [
            'receiving_no' => $receivingNo,
            'status' => FabricReceivingBatch::STATUS_OPEN,
        ]);

        $this->postReceiving([
            ...$this->receivingPayload(),
            'lot_production' => 'LOT-SECOND',
            'roll_no' => 'R-02',
            'submit_action' => 'save',
        ], $receivingNo, $batch->id)->assertSessionHas('success', "Receiving {$receivingNo} tersimpan");

        $this->assertSame(
            [$receivingNo, $receivingNo],
            FabricReceiving::query()->orderBy('id')->pluck('receiving_no')->all(),
        );
        $this->assertSame(2, WarehouseFabric::query()->count());
        $this->assertDatabaseHas('fabric_receiving_batches', [
            'receiving_no' => $receivingNo,
            'status' => FabricReceivingBatch::STATUS_COMPLETED,
        ]);

        $this->postReceiving([
            ...$this->receivingPayload(),
            'lot_production' => 'LOT-AFTER-CLOSE',
        ], $receivingNo, $batch->id)->assertSessionHasErrors('continuing_batch_id');
        $this->assertDatabaseCount('fabric_receivings', 2);
    }

    public function test_number_preview_ignores_empty_legacy_reservations_and_does_not_create_them(): void
    {
        $this->createItemMaster();
        $this->grant('fabric-receiving.create');
        $prefix = 'FA-'.now('Asia/Jakarta')->format('ymd');
        foreach (['001', '002'] as $suffix) {
            FabricReceivingBatch::query()->create([
                'receiving_no' => $prefix.$suffix,
                'reservation_token_hash' => hash('sha256', 'legacy-'.$suffix),
                'status' => FabricReceivingBatch::STATUS_OPEN,
            ]);
        }

        $this->getJson(route('fabric-receiving.next-number'))
            ->assertOk()
            ->assertJsonPath('receiving_no', $prefix.'001');
        $this->assertDatabaseCount('fabric_receivings', 0);
        $this->assertDatabaseCount('fabric_receiving_batches', 2);

        $this->postReceiving($this->receivingPayload(), $prefix.'001')
            ->assertRedirect(route('fabric-receiving.index'));

        $this->assertDatabaseHas('fabric_receivings', ['receiving_no' => $prefix.'001']);
        $this->assertDatabaseHas('fabric_receiving_batches', [
            'receiving_no' => $prefix.'001',
            'status' => FabricReceivingBatch::STATUS_COMPLETED,
            'reservation_token_hash' => null,
        ]);
        $this->getJson(route('fabric-receiving.next-number'))
            ->assertOk()
            ->assertJsonPath('receiving_no', $prefix.'002');
        $this->assertDatabaseCount('fabric_receiving_batches', 2);
    }

    public function test_receiving_number_generator_uses_numeric_suffix_for_large_daily_sequences(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 08:00:00', 'Asia/Jakarta'));
        $this->grant('fabric-receiving.create');
        $prefix = 'FA-'.now('Asia/Jakarta')->format('ymd');

        foreach ([999, 1000] as $sequence) {
            DB::table('fabric_receivings')->insert([
                'receiving_no' => $prefix.$sequence,
                'fabric_code' => 'FABRIC-'.$sequence,
                'fabric' => 'Fabric '.$sequence,
                'color' => 'BLACK',
                'lot_production' => 'LOT-'.$sequence,
                'qty' => 1,
            ]);
        }

        $receivingNo = $this->nextReceivingNumber()['receiving_no'];

        $this->assertSame($prefix.'1001', $receivingNo);
    }

    public function test_last_receiving_number_is_reused_after_all_its_rows_are_archived(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:00:00', 'Asia/Jakarta'));
        $this->createItemMaster();
        $this->grant('fabric-receiving.create', 'fabric-receiving.delete');

        foreach (range(1, 5) as $index) {
            $this->postReceiving([
                ...$this->receivingPayload(),
                'lot_production' => 'LOT-'.$index,
                'roll_no' => 'R-'.$index,
            ])->assertRedirect(route('fabric-receiving.index'));
        }

        $deleted = FabricReceiving::query()->where('receiving_no', 'FA-261214005')->firstOrFail();
        $deletedBatchId = $deleted->receiving_batch_id;
        $this->delete(route('fabric-receiving.destroy', $deleted->id))
            ->assertRedirect(route('fabric-receiving.index'));

        $this->postReceiving([
            ...$this->receivingPayload(),
            'lot_production' => 'LOT-REUSED',
            'roll_no' => 'R-REUSED',
        ])->assertRedirect(route('fabric-receiving.index'));

        $reused = FabricReceiving::query()->where('receiving_no', 'FA-261214005')->firstOrFail();
        $this->assertNotSame($deleted->id, $reused->id);
        $this->assertSame($deletedBatchId, $reused->receiving_batch_id);
        $this->assertSame(2, FabricReceiving::withTrashed()->where('receiving_no', 'FA-261214005')->count());
    }

    public function test_label_preview_and_pdf_use_the_receiving_qr_and_requested_copy_count(): void
    {
        $this->createItemMaster();
        $this->grant('fabric-receiving.create');
        $this->postReceiving($this->receivingPayload());
        $receiving = FabricReceiving::query()->sole();

        $this->get(route('fabric-receiving.label', [$receiving->id, 'preview' => 1]))
            ->assertOk()
            ->assertJsonPath('title', 'Fabric A NAVY')
            ->assertJsonPath('receiving_no', $receiving->receiving_no)
            ->assertJsonPath('qr_payload', '|LOT-001|80')
            ->assertJsonPath('lines.0', 'Lot No: LOT-001')
            ->assertJsonPath('url', route('fabric-receiving.label', $receiving->id));

        $receiving->forceFill([
            'fabric' => 'TIARA TH MID BROWN',
            'color' => 'MID BROWN',
        ])->save();
        $this->get(route('fabric-receiving.label', [$receiving->id, 'preview' => 1]))
            ->assertJsonPath('title', 'TIARA TH MID BROWN');

        $pdf = $this->get(route('fabric-receiving.label', [$receiving->id, 'copies' => 2]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        preg_match_all('/\/Type\s*\/Page\b/', $pdf->getContent(), $pages);
        $this->assertCount(2, $pages[0]);
        $this->assertMatchesRegularExpression(
            '/\/MediaBox\s+\[0(?:\.0+)?\s+0(?:\.0+)?\s+283\.\d+\s+141\.\d+\]/',
            $pdf->getContent(),
        );
    }

    public function test_receiving_batch_labels_preview_and_print_every_active_roll_with_latest_batch_default(): void
    {
        $this->createItemMaster();
        $this->grant('fabric-receiving.create', 'fabric-receiving.view');

        $firstNumber = $this->nextReceivingNumber()['receiving_no'];
        $this->postReceiving([
            ...$this->receivingPayload(),
            'lot_production' => 'LOT-FIRST',
        ], $firstNumber);

        $latestNumber = $this->nextReceivingNumber()['receiving_no'];
        $addAnotherResponse = $this->postReceiving([
            ...$this->receivingPayload(),
            'submit_action' => 'add_another',
        ], $latestNumber)->assertRedirect(route('fabric-receiving.index'));
        $continuingBatchId = (int) $addAnotherResponse->getSession()->get('_old_input.continuing_batch_id');

        $this->postReceiving([
            ...$this->receivingPayload(),
            'lot_production' => 'LOT-SECOND',
            'qty' => '20.00',
            'submit_action' => 'print',
        ], $latestNumber, $continuingBatchId)->assertRedirect(
            route('fabric-receiving.label-batch-print', $latestNumber),
        );

        $this->getJson(route('fabric-receiving.label-batches'))
            ->assertOk()
            ->assertJsonPath('default_receiving_no', $latestNumber)
            ->assertJsonPath('batches.0.receiving_no', $latestNumber)
            ->assertJsonPath('batches.0.item_count', 2)
            ->assertJsonPath('batches.0.total_qty', 100);

        $this->getJson(route('fabric-receiving.label-batches.preview', $latestNumber))
            ->assertOk()
            ->assertJsonPath('receiving_no', $latestNumber)
            ->assertJsonPath('item_count', 2)
            ->assertJsonPath('items.0.type', 'Common')
            ->assertJsonPath('items.0.lot_no', 'LOT-001')
            ->assertJsonPath('items.0.qty', '80.00')
            ->assertJsonPath('items.1.lot_no', 'LOT-SECOND')
            ->assertJsonPath('items.1.qty', '20.00')
            ->assertJsonPath('print_url', route('fabric-receiving.label-batch-print', $latestNumber));

        $this->get(route('fabric-receiving.index'))
            ->assertOk()
            ->assertSee('data-default-receiving-no="'.$latestNumber.'"', false)
            ->assertSee('data-default-print-url="'.route('fabric-receiving.label-batch-print', $latestNumber).'"', false)
            ->assertSee('LOT-SECOND');

        $pdf = $this->get(route('fabric-receiving.label-batch-print', $latestNumber))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        preg_match_all('/\/Type\s*\/Page\b/', $pdf->getContent(), $pages);
        $this->assertCount(2, $pages[0]);
    }

    public function test_receiving_requires_a_fabric_code_from_item_master_and_allows_optional_roll_number(): void
    {
        $this->createItemMaster();
        $this->grant('fabric-receiving.create');

        $this->postReceiving([
            ...$this->receivingPayload(),
            'fabric_code' => 'NOT-IN-MASTER',
        ])->assertSessionHasErrors([
            'fabric_code' => 'Fabric code tidak ditemukan di Item Master.',
        ]);

        $this->postReceiving([
            ...$this->receivingPayload(),
            'roll_no' => '',
        ])->assertRedirect(route('fabric-receiving.index'));

        $this->assertNull(FabricReceiving::query()->sole()->roll_no);
    }

    public function test_unused_receiving_and_roll_are_removed_together(): void
    {
        $this->createItemMaster();
        $this->grant('fabric-receiving.create', 'fabric-receiving.delete');
        $this->postReceiving($this->receivingPayload());

        $receiving = FabricReceiving::query()->sole();
        $warehouse = WarehouseFabric::query()->sole();
        $this->delete(route('fabric-receiving.destroy', $receiving->id))
            ->assertRedirect(route('fabric-receiving.index'));

        $this->assertNotNull(FabricReceiving::withTrashed()->findOrFail($receiving->id)->deleted_at);
        $this->assertNotNull(WarehouseFabric::withTrashed()->findOrFail($warehouse->id)->deleted_at);
        $this->assertDatabaseMissing('warehouse_fabric_movements', ['warehouse_fabric_id' => $warehouse->id]);
    }

    public function test_receiving_qty_update_preserves_consumption_and_archive_is_rejected_after_outbound_movement(): void
    {
        $this->createItemMaster();
        $this->grant('fabric-receiving.create', 'fabric-receiving.edit', 'fabric-receiving.delete');
        $this->postReceiving($this->receivingPayload());

        $receiving = FabricReceiving::query()->sole();
        $warehouse = WarehouseFabric::query()->sole();
        DB::table('warehouse_fabric_movements')->insert([
            'warehouse_fabric_id' => $warehouse->id,
            'type' => 'out',
            'qty' => 10,
            'qty_before' => 80,
            'qty_after' => 70,
            'note' => 'Test consumption',
            'created_at' => now(),
        ]);
        $warehouse->setRemainingQuantity(70);
        $warehouse->save();

        $this->put(route('fabric-receiving.update', $receiving->id), [
            ...$this->receivingPayload(),
            'qty' => '90',
        ])->assertRedirect(route('fabric-receiving.index'));

        $receiving->refresh();
        $warehouse->refresh();
        $this->assertSame('90.00', $receiving->qty);
        $this->assertSame('90.00', $warehouse->qty);
        $this->assertSame('80.00', $warehouse->qty_remaining);
        $this->assertDatabaseHas('warehouse_fabric_movements', [
            'warehouse_fabric_id' => $warehouse->id,
            'type' => 'adjustment',
            'qty' => 10,
            'qty_before' => 70,
            'qty_after' => 80,
            'note' => 'Penyesuaian qty pada Fabric Receiving.',
        ]);

        $this->put(route('fabric-receiving.update', $receiving->id), [
            ...$this->receivingPayload(),
            'qty' => '5',
        ])->assertSessionHasErrors('qty');

        $receiving->refresh();
        $warehouse->refresh();
        $this->assertSame('90.00', $receiving->qty);
        $this->assertSame('80.00', $warehouse->qty_remaining);

        $this->delete(route('fabric-receiving.destroy', $receiving->id))
            ->assertSessionHasErrors('receiving');

        $this->assertNull(FabricReceiving::query()->findOrFail($receiving->id)->deleted_at);
    }

    public function test_item_master_search_groups_matching_code_fabric_color_and_ignores_blank_codes(): void
    {
        $this->createItemMaster(1, 'FABRIC-001', 'Fabric A', 'NAVY');
        $this->createItemMaster(2, 'FABRIC-001', 'Fabric A', 'NAVY');
        $this->createItemMaster(3, 'FABRIC-001', 'Fabric A', 'RED');
        $this->createItemMaster(4, '   ', 'Fabric blank', 'BLACK');
        $this->grant('fabric-receiving.create');

        $response = $this->getJson(route('fabric-receiving.item-master-search', ['q' => 'FABRIC']));

        $response->assertOk()->assertJsonCount(2)->assertJsonFragment([
            'fabric_code' => 'FABRIC-001',
            'fabric' => 'Fabric A',
            'color' => 'NAVY',
            'label' => 'FABRIC-001 · Fabric A · NAVY',
        ]);

        $fabricNameResults = $this->getJson(route('fabric-receiving.item-master-search', ['q' => 'fabric a']));
        $fabricNameResults->assertOk()->assertJsonCount(2);

        $colorResults = $this->getJson(route('fabric-receiving.item-master-search', ['q' => 'red']));
        $colorResults->assertOk()->assertJsonCount(1)->assertJsonFragment([
            'fabric_code' => 'FABRIC-001',
            'fabric' => 'Fabric A',
            'color' => 'RED',
        ]);

        $planResults = $this->getJson(route('fabric-receiving.item-master-search', [
            'type' => 'items',
            'q' => 'Customer A',
        ]));
        $planResults->assertOk()->assertJsonFragment([
            'item_id' => '1',
            'customer' => 'Customer A',
            'model' => 'Model A',
            'label' => '1 · Customer A · Model A',
        ]);
    }

    public function test_fifo_consumption_crosses_rolls_without_mixing_color_and_can_be_reversed(): void
    {
        $partialRoll = $this->createRoll(1, 'FABRIC-001', 'NAVY', 'LOT-OLD', 80, 20, now()->subDays(2));
        $fullRoll = $this->createRoll(2, 'FABRIC-001', 'NAVY', 'LOT-NEW', 40, 40, now()->subDay());
        $otherColor = $this->createRoll(3, 'FABRIC-001', 'RED', 'LOT-RED', 90, 90, now());

        $result = app(WarehouseFabricStockService::class)->consumeFifo(
            'FABRIC-001',
            'NAVY',
            35,
            $this->operator,
            $this->operator->id,
        );

        $this->assertSame(2, $result['movements']->count());
        $this->assertSame(0.0, $result['shortage']);
        $this->assertSame(0.0, (float) $partialRoll->fresh()->qty_remaining);
        $this->assertSame(25.0, (float) $fullRoll->fresh()->qty_remaining);
        $this->assertSame(90.0, (float) $otherColor->fresh()->qty_remaining);
        $this->assertSame($partialRoll->id, $result['movements'][0]->warehouse_fabric_id);
        $this->assertSame($fullRoll->id, $result['movements'][1]->warehouse_fabric_id);

        $reversals = app(WarehouseFabricStockService::class)->reverseByReference($this->operator, $this->operator->id);

        $this->assertCount(2, $reversals);
        $this->assertSame(20.0, (float) $partialRoll->fresh()->qty_remaining);
        $this->assertSame(40.0, (float) $fullRoll->fresh()->qty_remaining);
        $this->assertSame(90.0, (float) $otherColor->fresh()->qty_remaining);
    }

    public function test_fifo_prefers_a_partially_used_roll_even_when_its_remaining_qty_exceeds_the_request(): void
    {
        $fullRoll = $this->createRoll(1, 'FABRIC-001', 'NAVY', 'LOT-OLD', 80, 80, now()->subDays(3));
        $partialRoll = $this->createRoll(2, 'FABRIC-001', 'NAVY', 'LOT-NEW', 80, 60, now()->subDays(2));

        $result = app(WarehouseFabricStockService::class)->consumeFifo(
            'FABRIC-001',
            'NAVY',
            10,
            $this->operator,
            $this->operator->id,
        );

        $this->assertCount(1, $result['movements']);
        $this->assertSame($partialRoll->id, $result['movements'][0]->warehouse_fabric_id);
        $this->assertSame(80.0, (float) $fullRoll->fresh()->qty_remaining);
        $this->assertSame(50.0, (float) $partialRoll->fresh()->qty_remaining);
    }

    public function test_summary_groups_by_code_fabric_and_color_and_can_include_zero_stock(): void
    {
        $this->createRoll(1, 'FABRIC-001', 'NAVY', 'LOT-A', 20, 20, now()->subDays(2), 'Fabric A');
        $this->createRoll(2, 'FABRIC-001', 'NAVY', 'LOT-B', 30, 0, now()->subDay(), 'Fabric A');
        $this->createRoll(3, 'FABRIC-001', 'RED', 'LOT-C', 50, 50, now(), 'Fabric A');
        $this->createRoll(4, 'FABRIC-001', 'NAVY', 'LOT-D', 70, 70, now(), 'Fabric B');
        $this->createRoll(5, 'FABRIC-EMPTY', 'BLACK', 'LOT-E', 10, 0, now(), 'Fabric Empty');

        $controller = app(WarehouseFabricSummaryController::class);
        $data = $controller->data(Request::create('/warehouse-fabric/summary/data', 'GET'))->getData(true);

        $this->assertCount(3, $data['items']);
        $this->assertSame(3, $data['summary']['fabric_types']);
        $navyA = collect($data['items'])->firstWhere('fabric', 'Fabric A');
        $this->assertSame(2, $navyA['lot_count']);
        $this->assertSame(1, $navyA['available_count']);
        $this->assertEquals(20.0, $navyA['available_qty']);

        $withZero = $controller->data(Request::create('/warehouse-fabric/summary/data', 'GET', ['show_zero' => '1']))->getData(true);
        $this->assertCount(4, $withZero['items']);
        $this->assertSame(4, $withZero['summary']['fabric_types']);

        $empty = $controller->data(Request::create('/warehouse-fabric/summary/data', 'GET', [
            'stock' => 'empty',
        ]))->getData(true);
        $this->assertCount(1, $empty['items']);
        $this->assertSame('FABRIC-EMPTY', $empty['items'][0]['fabric_code']);
        $this->assertSame(0, $empty['summary']['available_count']);
        $this->assertEquals(0.0, $empty['summary']['available_qty']);

        $detail = $controller->detail(Request::create('/warehouse-fabric/summary/detail', 'GET', [
            'fabric_code' => 'FABRIC-001',
            'fabric' => 'Fabric A',
            'color' => 'NAVY',
        ]))->getData(true);
        $this->assertCount(2, $detail['lots']);

        $emptySheets = (new WarehouseFabricSummaryExport(['stock' => 'empty']))->sheets();
        $this->assertSame(['FABRIC-EMPTY'], $emptySheets[0]->collection()->pluck('fabric_code')->all());
        $this->assertSame(
            ['FABRIC-EMPTY'],
            $emptySheets[1]->collection()->pluck('fabric_code')->unique()->all(),
        );
    }

    public function test_summary_stock_correction_adds_and_removes_rolls_and_persists_thresholds(): void
    {
        $existing = $this->createRoll(1, 'FABRIC-001', 'NAVY', 'LOT-A', 80, 60, now(), 'Fabric A');
        $controller = app(WarehouseFabricSummaryController::class);
        $payload = [
            'fabric_code' => 'FABRIC-001',
            'fabric' => 'Fabric A',
            'color' => 'NAVY',
            'action' => 'add',
            'quantity' => '25.50',
            'lot_production' => 'LOT-MANUAL',
            'roll_no' => 'R-9',
            'reason' => 'Hasil stock taking',
        ];
        $request = Request::create('/warehouse-fabric/summary/correct', 'POST', $payload);
        $request->setUserResolver(fn () => $this->operator);
        $controller->correct($request);

        $added = WarehouseFabric::query()->where('lot_production', 'LOT-MANUAL')->sole();
        $this->assertSame('25.50', $added->qty_remaining);
        $this->assertDatabaseHas('warehouse_fabric_movements', [
            'warehouse_fabric_id' => $added->id,
            'type' => 'in',
            'qty' => 25.5,
            'qty_before' => 0,
            'qty_after' => 25.5,
        ]);

        $removeRequest = Request::create('/warehouse-fabric/summary/correct', 'POST', [
            ...array_intersect_key($payload, array_flip(['fabric_code', 'fabric', 'color', 'reason'])),
            'action' => 'remove',
            'quantity' => '12.25',
            'roll_id' => $existing->id,
        ]);
        $removeRequest->setUserResolver(fn () => $this->operator);
        $controller->correct($removeRequest);
        $this->assertSame('47.75', $existing->fresh()->qty_remaining);

        $thresholdRequest = Request::create('/warehouse-fabric/summary/threshold', 'POST', [
            'fabric_code' => 'FABRIC-001',
            'fabric' => 'Fabric A',
            'color' => 'NAVY',
            'minimum' => '100',
            'maximum' => '200',
        ]);
        $controller->updateThreshold($thresholdRequest);
        $data = $controller->data(Request::create('/warehouse-fabric/summary/data', 'GET'))->getData(true);
        $summary = collect($data['items'])->firstWhere('color', 'NAVY');
        $this->assertEquals(['minimum' => 100, 'maximum' => 200], $summary['threshold']);
    }

    public function test_exports_use_the_same_column_order_as_receiving_and_warehouse_tables(): void
    {
        Excel::fake();
        $this->createItemMaster();
        $this->grant('fabric-receiving.create', 'fabric-receiving.export', 'warehouse-fabric.export');
        $this->postReceiving($this->receivingPayload());

        $this->get(route('fabric-receiving.export'))->assertOk();
        Excel::assertDownloaded('fabric-receiving.xlsx', function (FabricReceivingExport $export): bool {
            return $export->headings() === [
                'No.', 'Receiving No', 'Tanggal Receiving', 'Status', 'Item', 'Fabric Code', 'Fabric',
                'Color', 'Lot Production', 'Qty', 'PIC', 'Aksi',
            ];
        });

        $this->get(route('warehouse-fabric.export'))->assertOk();
        Excel::assertDownloaded('warehouse-fabric.xlsx', function (WarehouseFabricExport $export): bool {
            return $export->headings() === [
                'No.', 'Fabric Code', 'Fabric', 'Color', 'Lot Production', 'No. Roll', 'Qty', 'Qty Sisa',
                'Lokasi', 'Status', 'Tanggal Masuk', 'Aksi', 'Sumber',
            ];
        });

        $this->grant('warehouse-fabric-summary.export');
        $this->get(route('warehouse-fabric.summary.export'))->assertOk();
        Excel::assertDownloaded('warehouse-fabric-summary.xlsx', function (WarehouseFabricSummaryExport $export): bool {
            return $export->sheets()[0]->headings() === [
                'No.', 'Fabric Code', 'Fabric', 'Color', 'Jumlah Lot', 'Roll Tersedia',
                'Meter Tersedia', 'Roll Habis', 'Masuk Terlama', 'Masuk Terbaru', 'Aksi',
            ] && $export->sheets()[1]->headings() === [
                'Fabric Code', 'Fabric', 'Color', 'Lot Production', 'No. Roll', 'Jumlah Roll',
                'Roll Tersedia', 'Roll Habis', 'Meter Tersedia', 'Tanggal Masuk',
            ];
        });

        $this->get(route('fabric-receiving.pdf'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('warehouse-fabric.pdf'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('warehouse-fabric.summary.pdf'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_fabric_receiving_routes_require_permissions(): void
    {
        $this->actingAs($this->operator)
            ->get(route('fabric-receiving.index'))
            ->assertForbidden();
        $this->getJson(route('fabric-receiving.data'))->assertForbidden();
        $this->getJson(route('fabric-receiving.label-batches'))->assertForbidden();

        $this->grant('fabric-receiving.view');
        $this->grant('fabric-receiving.create');
        $this->get(route('fabric-receiving.index'))
            ->assertOk()
            ->assertSee('data-label-batches-open', false)
            ->assertSee('Preview Items')
            ->assertSee('role="combobox"', false)
            ->assertSee('data-batch-label-search', false)
            ->assertSee(":formtarget=\"mode === 'create' ? '_blank' : null\"", false);
        $this->getJson(route('fabric-receiving.data'))->assertOk();
        $this->getJson(route('fabric-receiving.filter-options', ['column' => 'fabric_status']))->assertOk();
        $this->getJson(route('fabric-receiving.label-batches'))->assertOk();

        $this->grant('warehouse-fabric.view', 'warehouse-fabric-summary.view');
        $this->get(route('warehouse-fabric.index'))->assertOk();
        $this->get(route('warehouse-fabric.summary.index'))->assertOk();
    }

    public function test_fabric_movements_cannot_be_updated_or_deleted(): void
    {
        $roll = $this->createRoll(1, 'FABRIC-001', 'NAVY', 'LOT-A', 10, 10, now());
        $movement = WarehouseFabricMovement::query()->create([
            'warehouse_fabric_id' => $roll->id,
            'type' => 'in',
            'qty' => 10,
            'qty_before' => 0,
            'qty_after' => 10,
            'created_at' => now(),
        ]);

        try {
            $movement->update(['note' => 'changed']);
            $this->fail('Expected a movement update to be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Warehouse fabric movements are immutable.', $exception->getMessage());
        }

        try {
            $movement->delete();
            $this->fail('Expected a movement delete to be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Warehouse fabric movements are immutable.', $exception->getMessage());
        }
    }

    public function test_stock_correction_is_not_available_from_the_warehouse_endpoint(): void
    {
        $roll = $this->createRoll(1, 'FABRIC-001', 'NAVY', 'LOT-A', 80, 50, now());

        $this->actingAs($this->operator)
            ->postJson("/warehouse-fabric/{$roll->id}/adjust", [
                'qty_counted' => 45.5,
                'reason' => 'Hasil hitung fisik',
            ])
            ->assertNotFound();

        $this->assertSame('50.00', $roll->fresh()->qty_remaining);
    }

    private function createItemMaster(
        int $id = 1,
        string $code = 'FABRIC-001',
        string $fabric = 'Fabric A',
        string $color = 'NAVY',
        ?string $qtyRoll = null,
    ): void {
        DB::table('item_masters')->insert([
            'id_barang' => $id,
            'customer' => 'Customer A',
            'model' => 'Model A',
            'fabric_code' => $code,
            'fabric' => $fabric,
            'color' => $color,
            'qty_roll' => $qtyRoll,
        ]);
    }

    private function grant(string ...$permissions): void
    {
        foreach ($permissions as $permission) {
            $permissionModel = Permission::findOrCreate($permission, 'web');
            $this->operator->givePermissionTo($permissionModel);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function receivingPayload(): array
    {
        return [
            'fabric_status' => 'common',
            'fabric_code' => ' FABRIC-001 ',
            'fabric' => 'Fabric A',
            'color' => 'NAVY',
            'lot_production' => 'LOT-001',
            'roll_no' => 'R-01',
            'qty' => '80.00',
        ];
    }

    private function nextReceivingNumber(): array
    {
        return $this->getJson(route('fabric-receiving.next-number'))
            ->assertOk()
            ->json();
    }

    private function postReceiving(array $payload, ?string $receivingNo = null, ?int $continuingBatchId = null)
    {
        $receivingNo ??= $this->nextReceivingNumber()['receiving_no'];

        return $this->post(route('fabric-receiving.store'), [
            ...$payload,
            'receiving_no' => $receivingNo,
            'continuing_batch_id' => $continuingBatchId,
        ]);
    }

    private function createRoll(
        int $receivingId,
        string $code,
        string $color,
        string $lot,
        float $qty,
        float $remaining,
        Carbon $receivedAt,
        string $fabric = 'Fabric A',
    ): WarehouseFabric {
        return WarehouseFabric::query()->create([
            'fabric_receiving_id' => $receivingId,
            'fabric_code' => $code,
            'fabric' => $fabric,
            'color' => $color,
            'lot_production' => $lot,
            'qty' => $qty,
            'qty_remaining' => $remaining,
            'received_at' => $receivedAt,
        ]);
    }
}
