<?php

namespace Tests\Feature;

use App\Exports\SchProdExport;
use App\Http\Requests\JoinFabricScanRequest;
use App\Http\Requests\JoinFabricManualUsageRequest;
use App\Models\ItemMaster;
use App\Models\JoinFabricScan;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Models\SchProdSlice;
use App\Models\User;
use App\Models\WarehouseFabric;
use App\Models\WarehouseFabricMovement;
use App\Models\WarehouseFinishGood;
use App\Models\FinishGoodMovement;
use App\Services\JoinFabricScanService;
use App\Services\JoinFabricRepairScanService;
use App\Services\JoinFabricManualUsageService;
use App\Services\JoinFabricScheduleResolver;
use App\Services\JoinFabricSlotBuilder;
use App\Services\JoinFabricTrialQrService;
use App\Services\JoinFabricUrgentScheduleService;
use App\Services\SchJoinWipSyncService;
use App\Services\SchProdDisplayService;
use App\Services\SchProdPrintFormatter;
use App\Services\SchProdScheduleService;
use App\Services\SchProdTimeCalculator;
use App\Services\WarehouseFabricStockService;
use App\Services\FinishGoodService;
use App\Services\FinishGoodReportData;
use App\Services\FinishGoodSummaryData;
use App\Services\SchProdHistoryService;
use App\Support\JoinFabricConfirmationType;
use App\Support\JoinFabricUrgentEvent;
use DateTimeInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class JoinFabricScanServiceTest extends TestCase
{
    private User $operator;

    private JoinFabricScanService $scanService;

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

        Schema::create('sch_prod_headers', function (Blueprint $table): void {
            $table->id();
            $table->string('prod_id')->unique();
            $table->date('schedule_date');
            $table->string('shift');
            $table->unsignedInteger('revisi')->default(0);
            $table->unsignedInteger('schedule_version')->default(0);
            $table->string('revision_reason', 1000)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('sch_prods', function (Blueprint $table): void {
            $table->id();
            $table->string('schprod_id');
            $table->uuid('product_uid')->nullable()->index();
            $table->uuid('source_product_uid')->nullable();
            $table->unsignedSmallInteger('continuation_index')->default(0);
            $table->unsignedInteger('no_urut')->nullable();
            $table->string('row_type')->nullable();
            $table->string('break_label')->nullable();
            $table->time('start_time')->nullable();
            $table->time('finish_time')->nullable();
            $table->string('time_status')->nullable();
            $table->string('production_type', 10)->default('regular');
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
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->double('meter')->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedInteger('fabric_actual_roll')->default(0);
            $table->decimal('fabric_actual_meter', 12, 2)->default(0);
            $table->boolean('is_urgent')->default(false);
            $table->boolean('is_pending_urgent')->default(false);
            $table->text('urgent_note')->nullable();
            $table->unsignedBigInteger('urgent_created_by')->nullable();
            $table->timestamp('urgent_created_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sch_join_wips', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_id');
            $table->uuid('product_uid')->nullable()->index();
            $table->timestamps();
        });
        Schema::create('sch_prod_slices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_header_id');
            $table->unsignedBigInteger('sch_prod_id');
            $table->uuid('product_uid')->nullable();
            $table->unsignedInteger('slice_order');
            $table->unsignedInteger('base_no_urut')->nullable();
            $table->unsignedInteger('slot_start');
            $table->unsignedInteger('slot_end');
            $table->string('slice_type', 16)->default('regular');
            $table->uuid('anchor_product_uid')->nullable();
            $table->unsignedInteger('anchor_slot_no')->nullable();
            $table->string('urgent_label_suffix', 16)->nullable();
            $table->decimal('meter', 12, 2)->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->unsignedInteger('preparation_minutes')->default(0);
            $table->time('start_time')->nullable();
            $table->time('finish_time')->nullable();
            $table->string('time_status', 32)->default('scheduled');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('sch_prod_segments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_id');
            $table->unsignedBigInteger('sch_prod_slice_id')->nullable();
            $table->unsignedInteger('seq');
            $table->string('segment_type', 16)->default('process');
            $table->time('start_time');
            $table->time('finish_time');
            $table->decimal('meter', 10, 2)->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->unsignedInteger('preparation_minutes')->default(0);
            $table->unsignedInteger('process_minutes')->default(0);
            $table->unsignedInteger('duration_minutes')->default(0);
            $table->timestamps();
            $table->unique(['sch_prod_id', 'seq']);
        });
        Schema::create('join_fabric_urgent_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_header_id');
            $table->uuid('product_uid');
            $table->string('event_type', 32);
            $table->uuid('anchor_product_uid')->nullable();
            $table->unsignedInteger('anchor_slot_no')->nullable();
            $table->uuid('previous_anchor_product_uid')->nullable();
            $table->unsignedInteger('previous_anchor_slot_no')->nullable();
            $table->integer('roll_delta')->default(0);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });
        Schema::create('join_fabric_trial_qr_logs', function (Blueprint $table): void {
            $table->id();
            $table->char('schedule_identity', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('sch_prod_header_id')->nullable();
            $table->uuid('product_uid');
            $table->string('qr_lot');
            $table->string('qr_qty');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
            $table->unique(['schedule_identity', 'payload_hash']);
        });

        Schema::create('warehouse_fabrics', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('fabric_receiving_id')->nullable();
            $table->string('fabric_code');
            $table->string('fabric');
            $table->string('color');
            $table->string('lot_production');
            $table->string('roll_no')->nullable();
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_remaining', 10, 2);
            $table->string('location')->nullable();
            $table->string('status')->default('in_stock');
            $table->timestamp('received_at')->nullable();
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
            $table->string('type');
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_before', 10, 2);
            $table->decimal('qty_after', 10, 2);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->unsignedBigInteger('reverses_movement_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('join_fabric_scans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_id')->nullable();
            $table->string('scan_type', 16)->default('regular');
            $table->unsignedBigInteger('repair_of_scan_id')->nullable();
            $table->unsignedBigInteger('repair_header_id')->nullable();
            $table->string('repair_status', 16)->nullable();
            $table->string('repair_resolution', 20)->nullable();
            $table->text('repair_note')->nullable();
            $table->string('remark', 16)->nullable();
            $table->decimal('repair_qty', 12, 2)->nullable();
            $table->unsignedInteger('repair_seq')->nullable();
            $table->timestamp('repair_marked_at')->nullable();
            $table->unsignedBigInteger('repair_marked_by')->nullable();
            $table->unsignedBigInteger('repair_rescheduled_to')->nullable();
            $table->timestamp('repair_rescheduled_at')->nullable();
            $table->unsignedBigInteger('repair_rescheduled_by')->nullable();
            $table->date('repair_done_at')->nullable();
            $table->unsignedBigInteger('repair_done_by')->nullable();
            $table->unsignedBigInteger('repair_origin_id')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->uuid('product_uid')->nullable()->index();
            $table->json('product_snapshot')->nullable();
            $table->unsignedSmallInteger('slot_no')->nullable();
            $table->string('id_barang', 50);
            $table->string('lot_fabric', 100);
            $table->decimal('qty_fabric', 10, 2);
            $table->text('notes')->nullable();
            $table->timestamp('scanned_at');
            $table->string('barcode', 255);
            $table->unsignedBigInteger('warehouse_fabric_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedSmallInteger('canceled_slot_no')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->unsignedBigInteger('canceled_by')->nullable();
            $table->timestamps();
            $table->unique(['sch_prod_id', 'slot_no']);
            $table->index('lot_fabric');
            $table->index('scanned_at');
        });
        Schema::create('warehouse_finish_good_counters', function (Blueprint $table): void {
            $table->id();
            $table->date('production_date')->unique();
            $table->unsignedInteger('last_sequence')->default(0);
        });
        Schema::create('warehouse_finish_goods', function (Blueprint $table): void {
            $table->id();
            $table->string('fg_code')->unique();
            $table->unsignedBigInteger('join_fabric_id')->unique();
            $table->unsignedBigInteger('sch_prod_id')->nullable();
            $table->string('prod_id')->nullable();
            $table->string('no_id')->nullable();
            $table->string('no_setting')->nullable();
            $table->string('product_uid')->nullable();
            $table->string('wip_code')->nullable();
            $table->string('customer')->nullable();
            $table->string('fabric')->nullable();
            $table->string('color')->nullable();
            $table->string('ft')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('size_foam')->nullable();
            $table->string('tricot')->nullable();
            $table->string('lot_fabric');
            $table->string('lot_foaming')->nullable();
            $table->string('source_type')->default('regular');
            $table->date('production_date');
            $table->string('shift')->nullable();
            $table->unsignedBigInteger('produced_by')->nullable();
            $table->decimal('qty_initial', 12, 2);
            $table->decimal('qty_remaining', 12, 2);
            $table->string('quality_status')->default('ok');
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('finish_good_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('finish_good_id');
            $table->string('type');
            $table->decimal('qty', 12, 2);
            $table->decimal('qty_before', 12, 2);
            $table->decimal('qty_after', 12, 2);
            $table->string('reference_no')->nullable();
            $table->string('customer')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unsignedBigInteger('repair_scan_id')->nullable();
            $table->unsignedBigInteger('repair_origin_fg_id')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->unsignedBigInteger('voided_by')->nullable();
        });
        Schema::create('item_masters', function (Blueprint $table): void {
            $table->string('id_barang')->primary();
            $table->string('customer')->nullable();
            $table->string('model')->nullable();
            $table->string('fabric_code')->nullable();
            $table->string('fabric')->nullable();
            $table->string('color')->nullable();
            $table->string('foam')->nullable();
            $table->string('ft')->nullable();
            $table->string('backing')->nullable();
            $table->string('id_setting')->nullable();
            $table->string('wip_code')->nullable();
            $table->string('scrim_code')->nullable();
            $table->double('qty_roll')->nullable();
            $table->double('speed')->nullable();
            $table->timestamps();
        });

        $this->operator = User::query()->create([
            'name' => 'Fabric Operator',
            'username' => 'fabric-operator',
            'email' => 'fabric-operator@example.test',
            'password' => 'password',
        ]);
        $this->scanService = new JoinFabricScanService(
            new JoinFabricScheduleResolver,
            new JoinFabricSlotBuilder,
            new WarehouseFabricStockService,
        );
    }

    public function test_scan_consumes_the_exact_matching_lot_and_refreshes_product_totals(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-81', 2);
        $olderRoll = $this->createWarehouseRoll(' LOT A ', 20, now()->subDays(2));
        $exactRoll = $this->createWarehouseRoll('lot a', 35, now());

        $result = $this->scanService->scan($header, 'AF-81|Lot A|35', $this->operator->id);
        $scan = JoinFabricScan::query()->findOrFail($result['item']['scan_id']);

        $this->assertArrayNotHasKey('revision_history', $result['schedule']);
        $this->assertArrayNotHasKey('items', $result);
        $this->assertCount(2, $result['updated_items']);
        $this->assertSame(
            [1, 2],
            array_column($result['updated_items'], 'slot_no'),
        );
        $this->assertSame(1, $result['item']['slot_no']);
        $this->assertSame($exactRoll->id, $result['item']['warehouse_fabric_id']);
        $this->assertSame(1, $product->fresh()->fabric_actual_roll);
        $this->assertSame(35.0, $product->fresh()->fabric_actual_meter);
        $this->assertSame('20.00', $olderRoll->fresh()->qty_remaining);
        $this->assertSame('0.00', $exactRoll->fresh()->qty_remaining);
        $this->assertDatabaseHas('warehouse_fabric_movements', [
            'warehouse_fabric_id' => $exactRoll->id,
            'type' => WarehouseFabricMovement::TYPE_OUT,
            'qty' => 35,
            'reference_type' => (new JoinFabricScan)->getMorphClass(),
            'reference_id' => $scan->id,
        ]);
    }

    public function test_scan_accepts_legacy_qr_consumes_its_quantity_and_rejects_rescanning_the_label(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, '2', 2);
        $roll = $this->createWarehouseRoll('087-42', 40, now());
        $qr = '2|087-42|40';

        $result = $this->scanService->scan($header, $qr, $this->operator->id);
        $scan = JoinFabricScan::query()->findOrFail($result['item']['scan_id']);

        $this->assertSame('2', $scan->id_barang);
        $this->assertSame('087-42', $scan->lot_fabric);
        $this->assertSame('40.00', $scan->qty_fabric);
        $this->assertSame('0.00', $roll->fresh()->qty_remaining);
        $this->assertValidationFailure(
            fn () => $this->scanService->scan($header, $qr, $this->operator->id),
            'Label sudah discan',
        );
        $this->assertDatabaseCount('warehouse_fabric_movements', 1);
    }

    public function test_common_receiving_qr_can_be_completed_from_schedule_items_then_scanned_as_full_barcode(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 2);
        $this->createWarehouseRoll('COMMON-LOT', 35, now());

        $selection = $this->scanService->commonItemOptions($header, '|COMMON-LOT|35');
        $this->assertSame(true, $selection['common_item_selection_required']);
        $this->assertSame('COMMON-LOT', $selection['lot_fabric']);
        $this->assertSame(35.0, $selection['qty_fabric']);
        $this->assertSame(['AF-81'], array_column($selection['items'], 'id_barang'));

        $preview = $this->scanService->previewCommonBarcode($header, '|COMMON-LOT|35', 'AF-81');
        $this->assertSame('AF-81|COMMON-LOT|35', $preview['barcode']);
        $this->assertStringStartsWith('data:image/png;base64,', $preview['qr_code']);

        $result = $this->scanService->scan($header, $preview['barcode'], $this->operator->id);
        $scan = JoinFabricScan::query()->findOrFail($result['item']['scan_id']);
        $this->assertSame('AF-81', $scan->id_barang);
        $this->assertSame('AF-81|COMMON-LOT|35', $scan->barcode);
        $this->assertSame('COMMON-LOT', $scan->lot_fabric);
        $this->assertSame('35.00', $scan->qty_fabric);
    }

    public function test_scan_rejects_legacy_qr_quantity_above_available_warehouse_stock(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, '662', 1);
        $roll = $this->createWarehouseRoll('096-42', 30, now());

        $confirmation = $this->scanService->scan($header, '662|096-42|30.5', $this->operator->id);
        $this->assertSame('auto_stock_adjustment', $confirmation['confirmation_required']);
        $this->assertDatabaseCount('join_fabric_scans', 0);
        $confirmed = $this->scanService->scan(
            $header,
            '662|096-42|30.5',
            $this->operator->id,
            autoStockConfirmed: true,
        );
        $this->assertSame(1, $confirmed['item']['slot_no']);
        $this->assertSame('0.00', $roll->fresh()->qty_remaining);
    }

    public function test_trial_qr_adds_an_audited_trial_once_and_bumps_schedule_version(): void
    {
        $header = $this->createSchedule();
        $service = new JoinFabricTrialQrService(
            new JoinFabricScheduleResolver,
            new JoinFabricSlotBuilder,
        );
        $payload = 'TRIAL|SINAR CONTINENTAL|PROTON|TIARA CONSOLE|BLACK|5|ULQ-GR|1200X1530X6.1 MM|HT-75|LOT-001|50';

        $result = $service->add($header, $payload, $this->operator->id);

        $this->assertTrue($result['item']['is_trial']);
        $this->assertSame('SINAR CONTINENTAL', $result['item']['customer']);
        $this->assertSame('TIARA CONSOLE', $result['item']['fabric']);
        $this->assertSame('5', $result['item']['ft']);
        $this->assertSame('ULQ-GR', $result['item']['foam']);
        $this->assertSame([], $result['item']['manual_entries']);
        $this->assertSame(1, $header->fresh()->schedule_version);
        $this->assertDatabaseCount('join_fabric_scans', 0);
        $this->assertDatabaseCount('warehouse_fabric_movements', 0);
        $this->assertDatabaseHas('join_fabric_trial_qr_logs', [
            'sch_prod_header_id' => $header->id,
            'product_uid' => $result['item']['product_uid'],
            'qr_lot' => 'LOT-001',
            'qr_qty' => '50',
            'user_id' => $this->operator->id,
        ]);
        $this->assertSame(1, $header->products()->where('production_type', 'trial')->count());
        $this->assertValidationFailure(
            fn () => $service->add($header, $payload, $this->operator->id),
            'sudah pernah ditambahkan',
        );
        $this->assertSame(1, $header->products()->where('production_type', 'trial')->count());
    }

    public function test_trial_qr_rejects_the_ambiguous_twelve_field_format(): void
    {
        $service = new JoinFabricTrialQrService(
            new JoinFabricScheduleResolver,
            new JoinFabricSlotBuilder,
        );

        $this->assertValidationFailure(
            fn () => $service->add(
                $this->createSchedule(),
                'TRIAL|SINAR CONTINENTAL|PROTON|TIARA CONSOLE|FABRIC NAME|BLACK|ULQ-GR|5|1200X1530X6.1 MM|HT-75|LOT-001|50',
                $this->operator->id,
            ),
            '11 field',
        );
    }

    public function test_missing_fabric_warehouse_lot_is_created_and_consumed_automatically(): void
    {
        config(['warehouse.allow_auto_warehouse_on_scan' => true]);
        $header = $this->createSchedule();
        $this->createProduct($header, '662', 1);

        $result = $this->scanService->scan(
            $header,
            '662|096-42|30.5',
            $this->operator->id,
        );
        $scan = JoinFabricScan::query()->findOrFail($result['item']['scan_id']);

        $this->assertDatabaseHas('warehouse_fabrics', [
            'id' => $scan->warehouse_fabric_id,
            'source' => 'auto_scan',
            'qty' => 30.5,
            'qty_remaining' => 0,
            'auto_ref' => $scan->id,
        ]);
        $this->assertDatabaseCount('warehouse_fabrics', 1);
    }

    public function test_canceling_auto_created_scan_stock_removes_the_warehouse_roll(): void
    {
        config(['warehouse.allow_auto_warehouse_on_scan' => true]);
        $header = $this->createSchedule();
        $this->createProduct($header, '662', 1);
        $result = $this->scanService->scan($header, '662|096-42|30.5', $this->operator->id);
        $scan = JoinFabricScan::query()->findOrFail($result['item']['scan_id']);
        $rollId = $scan->warehouse_fabric_id;

        $cancel = $this->scanService->cancel($scan, $this->operator->id);

        $this->assertSame(
            'Scan kain berhasil dibatalkan dan stok warehouse otomatis juga dibatalkan.',
            $cancel['message'],
        );
        $this->assertSoftDeleted('warehouse_fabrics', ['id' => $rollId]);
        $this->assertSame(1, WarehouseFabricMovement::query()->where('type', WarehouseFabricMovement::TYPE_REVERSE)->count());
    }

    public function test_auto_created_stock_remains_until_every_scan_using_the_roll_is_canceled(): void
    {
        config(['warehouse.allow_auto_warehouse_on_scan' => true]);
        $header = $this->createSchedule();
        $this->createProduct($header, '662', 2);
        $first = $this->scanService->scan($header, '662|096-42|30.5', $this->operator->id);
        $second = $this->scanService->scan(
            $header,
            '662|096-42|40',
            $this->operator->id,
            autoStockConfirmed: true,
        );
        $firstScan = JoinFabricScan::query()->findOrFail($first['item']['scan_id']);
        $secondScan = JoinFabricScan::query()->findOrFail($second['item']['scan_id']);
        $rollId = $firstScan->warehouse_fabric_id;

        $this->scanService->cancel($firstScan, $this->operator->id);
        $this->assertNotSoftDeleted('warehouse_fabrics', ['id' => $rollId]);

        $this->scanService->cancel($secondScan, $this->operator->id);
        $this->assertSoftDeleted('warehouse_fabrics', ['id' => $rollId]);
    }

    public function test_canceling_auto_stock_adjustment_restores_only_the_preexisting_warehouse_quantity(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, '662', 1);
        $roll = $this->createWarehouseRoll('096-42', 5, now());
        $this->scanService->scan($header, '662|096-42|10', $this->operator->id);
        $confirmed = $this->scanService->scan(
            $header,
            '662|096-42|10',
            $this->operator->id,
            autoStockConfirmed: true,
        );
        $scan = JoinFabricScan::query()->findOrFail($confirmed['item']['scan_id']);

        $this->scanService->cancel($scan, $this->operator->id);

        $this->assertNotSoftDeleted('warehouse_fabrics', ['id' => $roll->getKey()]);
        $this->assertSame('5.00', $roll->fresh()->qty);
        $this->assertSame('5.00', $roll->fresh()->qty_remaining);
        $this->assertSame(1, WarehouseFabricMovement::query()
            ->where('type', WarehouseFabricMovement::TYPE_REVERSE)
            ->where('note', 'Pembatalan penambahan stok otomatis dari scan Join Fabric.')
            ->count());
    }

    public function test_scan_rejects_duplicate_barcode_and_quantity_above_matching_roll_balance(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 3);
        $roll = $this->createWarehouseRoll('LOT-A', 50, now());

        $this->assertValidationFailure(
            fn () => $this->scanService->scan($header, 'invalid-barcode', $this->operator->id),
            'Format barcode kain',
        );
        $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);
        $this->assertValidationFailure(
            fn () => $this->scanService->scan($header, ' AF-81 | LOT-A | 20,00 ', $this->operator->id),
            'Label sudah discan',
        );
        $confirmation = $this->scanService->scan($header, 'AF-81|LOT-A|31', $this->operator->id);
        $this->assertSame('auto_stock_adjustment', $confirmation['confirmation_required']);

        $this->assertSame('30.00', $roll->fresh()->qty_remaining);
        $this->assertDatabaseCount('warehouse_fabric_movements', 1);
        $this->assertSame(1, JoinFabricScan::query()->whereNull('canceled_at')->count());
    }

    public function test_duplicate_check_and_partial_repair_do_not_change_finish_good_or_stock(): void
    {
        $sourceHeader = $this->createSchedule('prod-repair-source');
        $sourceProduct = $this->createProduct($sourceHeader, 'AF-81', 1);
        $targetHeader = $this->createSchedule('prod-repair-target');
        $targetHeader->update(['schedule_date' => '2026-10-28']);
        $targetProduct = $this->createProduct($targetHeader, 'AF-81', 1);
        $roll = $this->createWarehouseRoll('LOT-A', 50, now());

        $normal = $this->scanService->scan($sourceHeader, 'AF-81|LOT-A|40', $this->operator->id);
        $source = JoinFabricScan::query()->findOrFail($normal['item']['scan_id']);
        $finishGood = WarehouseFinishGood::query()
            ->where('join_fabric_id', $source->getKey())
            ->firstOrFail();
        $repairService = $this->repairScanService();
        $check = $repairService->check($targetHeader, 'AF-81|LOT-A|40');

        $this->assertTrue($check['duplicate']);
        $this->assertFalse($check['anomaly']);
        $this->assertSame($sourceHeader->prod_id, $check['previous_scans'][0]['schedule']);
        $this->assertSame(1, JoinFabricScan::query()->count());
        $movementCount = WarehouseFabricMovement::query()->count();

        $result = $repairService->record(
            $targetHeader,
            'AF-81|LOT-A|40',
            25,
            'Perbaikan jahitan',
            $this->operator->id,
        );
        $repairScan = JoinFabricScan::query()->findOrFail($result['item']['scan_id']);
        $repairMovement = FinishGoodMovement::query()
            ->where('repair_scan_id', $repairScan->getKey())
            ->firstOrFail();

        $this->assertSame('repair', $repairScan->remark);
        $this->assertSame('25.00', $repairScan->repair_qty);
        $this->assertSame('Perbaikan jahitan', $repairScan->repair_note);
        $this->assertSame($source->getKey(), $repairScan->repair_of_scan_id);
        $this->assertSame(1, $repairScan->repair_seq);
        $this->assertSame(FinishGoodMovement::TYPE_REPAIR, $repairMovement->type);
        $this->assertSame('25.00', $repairMovement->qty);
        $this->assertSame('40.00', $repairMovement->qty_before);
        $this->assertSame('40.00', $repairMovement->qty_after);
        $this->assertSame($this->operator->id, $repairMovement->user_id);
        $this->assertSame(1, WarehouseFinishGood::query()->count());
        $this->assertSame('40.00', $finishGood->fresh()->qty_remaining);
        $this->assertSame(
            1,
            (int) app(FinishGoodReportData::class)->query()->firstOrFail()->repair_count,
        );
        $this->assertSame('10.00', $roll->fresh()->qty_remaining);
        $this->assertSame($movementCount, WarehouseFabricMovement::query()->count());
        $this->assertSame(0, $result['summary']['actual_roll']);
        $this->assertSame(0.0, $result['summary']['actual_meter']);
        $this->assertSame(25.0, $result['summary']['repair_meter']);
        $this->assertSame(0, $targetProduct->fresh()->fabric_actual_roll);
        $this->assertSame(0.0, $targetProduct->fresh()->fabric_actual_meter);
        $this->assertSame(1, $sourceProduct->fresh()->fabric_actual_roll);

        $displayHeader = $targetHeader->fresh()->load(['items.joinWip', 'items.slices.segments']);
        app(SchProdDisplayService::class)->prepare(collect([$displayHeader]));
        $displayRow = $displayHeader->displayRows->firstWhere('id', $targetProduct->getKey());
        $this->assertNull($displayRow->actual_meter);
        $this->assertSame(25.0, (float) $displayRow->repair_actual_meter);
        $this->assertSame(1, $displayRow->repair_actual_roll);
        $this->assertSame('Repair 25 M', $displayRow->repair_remark);
        $this->assertSame('Perbaikan jahitan', $displayRow->repair_notes);
        $this->assertSame(0.0, app(SchProdHistoryService::class)->summary($targetProduct->fresh())['used_meter']);
    }

    public function test_schedule_screen_pdf_and_excel_keep_repair_as_remark_without_adding_actual(): void
    {
        $sourceHeader = $this->createSchedule('prod-repair-export-source');
        $this->createProduct($sourceHeader, 'AF-81', 1);
        $targetHeader = $this->createSchedule('prod-repair-export-target');
        $targetHeader->update(['schedule_date' => '2026-10-28']);
        $targetProduct = $this->createProduct($targetHeader, 'AF-81', 2);
        $targetProduct->forceFill(['remark' => 'PF2'])->save();
        $this->createWarehouseRoll('LOT-A', 20, now());
        $this->createWarehouseRoll('LOT-B', 400, now());

        $this->scanService->scan(
            $sourceHeader,
            'AF-81|LOT-A|20',
            $this->operator->id,
        );
        $this->scanService->scan(
            $targetHeader,
            'AF-81|LOT-B|400',
            $this->operator->id,
        );
        $this->repairScanService()->record(
            $targetHeader,
            'AF-81|LOT-A|20',
            20,
            'Perbaikan jahitan sisi kiri',
            $this->operator->id,
        );

        $displayHeader = $targetHeader->fresh()->load(['items.joinWip', 'items.slices.segments']);
        app(SchProdDisplayService::class)->prepare(collect([$displayHeader]));
        $displayRow = $displayHeader->displayRows->firstWhere('id', $targetProduct->getKey());
        $this->assertSame(400.0, (float) $displayRow->actual_meter);
        $this->assertSame('Repair 20 M', $displayRow->repair_remark);
        $this->assertSame('Perbaikan jahitan sisi kiri', $displayRow->repair_notes);
        $this->assertSame(400.0, app(SchProdHistoryService::class)->summary($targetProduct->fresh())['used_meter']);
        $joinSummary = app(JoinFabricSlotBuilder::class)->build($targetHeader->fresh())['summary'];
        $this->assertSame(1, $joinSummary['actual_roll']);
        $this->assertSame(400.0, $joinSummary['actual_meter']);
        $this->assertSame(20.0, $joinSummary['repair_meter']);

        $schedule = app(SchProdPrintFormatter::class)
            ->prepare(collect([$displayHeader]))
            ->first();
        $scheduleRow = $schedule['rows']->firstWhere('id', 'AF-81');
        $this->assertSame('400', $scheduleRow['act']);
        $this->assertSame('PF2 · Repair 20 M', $scheduleRow['remark']);
        $this->assertSame(400.0, $schedule['total_actual_meter']);

        $workbook = (new SchProdExport(collect([$schedule]), []))->workbook();
        $sheet = $workbook->getSheetByName('SCHEDULE');
        $exportRow = null;
        for ($row = 7; $row < 7 + $schedule['rows']->count(); $row++) {
            if ($sheet->getCell('P'.$row)->getValue() === 'PF2 · Repair 20 M') {
                $exportRow = $row;
                break;
            }
        }
        $this->assertNotNull($exportRow);
        $this->assertSame('400', $sheet->getCell('O'.$exportRow)->getValue());
        $dataSheet = $workbook->getSheetByName('DATA');
        $dataRow = null;
        for ($row = 2; $row <= $dataSheet->getHighestDataRow(); $row++) {
            if ($dataSheet->getCell('U'.$row)->getValue() === 'PF2 · Repair 20 M') {
                $dataRow = $row;
                break;
            }
        }
        $this->assertNotNull($dataRow);
        $this->assertSame(400.0, (float) $dataSheet->getCell('S'.$dataRow)->getValue());

        $html = view('pdf.reports.sch-prod', [
            'schedule' => $schedule,
            'qrCode' => null,
            'schedulePrint' => true,
            'title' => 'Schedule Production',
        ])->render();
        $this->assertStringContainsString('PF2 · Repair 20 M', $html);
        $this->assertMatchesRegularExpression('/<td class="act-column"[^>]*>400<\\/td>/', $html);
    }

    public function test_repeated_repairs_remain_remarks_and_cancel_only_the_selected_repair(): void
    {
        $sourceHeader = $this->createSchedule('prod-repair-source');
        $this->createProduct($sourceHeader, 'AF-81', 1);
        $targetHeader = $this->createSchedule('prod-repair-target');
        $targetHeader->update(['schedule_date' => '2026-10-28']);
        $targetProduct = $this->createProduct($targetHeader, 'AF-81', 2);
        $roll = $this->createWarehouseRoll('LOT-A', 50, now());
        $normal = $this->scanService->scan($sourceHeader, 'AF-81|LOT-A|40', $this->operator->id);
        $source = JoinFabricScan::query()->findOrFail($normal['item']['scan_id']);
        $finishGood = WarehouseFinishGood::query()->where('join_fabric_id', $source->getKey())->firstOrFail();
        $repairService = $this->repairScanService();

        $first = $repairService->record($targetHeader, 'AF-81|LOT-A|40', 25, 'Catatan pertama', $this->operator->id);
        $second = $repairService->record($targetHeader, 'AF-81|LOT-A|40', 5, 'Catatan kedua', $this->operator->id);
        $secondScan = JoinFabricScan::query()->findOrFail($second['item']['scan_id']);

        $this->assertSame(1, $first['item']['repair_seq']);
        $this->assertSame(2, $second['item']['repair_seq']);
        $this->assertSame(0, $second['summary']['actual_roll']);
        $this->assertSame(0.0, $second['summary']['actual_meter']);
        $this->assertSame(2, $second['summary']['repair_roll']);
        $this->assertSame(30.0, $second['summary']['repair_meter']);
        $this->assertSame(0, $targetProduct->fresh()->fabric_actual_roll);
        $this->assertSame(0.0, $targetProduct->fresh()->fabric_actual_meter);
        $this->assertSame(1, WarehouseFinishGood::query()->count());
        $displayHeader = $targetHeader->fresh()->load(['items.joinWip', 'items.slices.segments']);
        app(SchProdDisplayService::class)->prepare(collect([$displayHeader]));
        $displayRow = $displayHeader->displayRows->firstWhere('id', $targetProduct->getKey());
        $this->assertSame('Repair 2× · 30 M', $displayRow->repair_remark);
        $this->assertSame("Catatan pertama\nCatatan kedua", $displayRow->repair_notes);

        $this->scanService->cancel($secondScan, $this->operator->id);
        $voidedMovement = FinishGoodMovement::query()
            ->where('repair_scan_id', $secondScan->getKey())
            ->firstOrFail();
        $summaryAfterCancel = app(JoinFabricSlotBuilder::class)->build($targetHeader->fresh())['summary'];

        $this->assertNotNull($voidedMovement->fresh()->voided_at);
        $this->assertSame($this->operator->id, $voidedMovement->fresh()->voided_by);
        $this->assertSame(0, $summaryAfterCancel['actual_roll']);
        $this->assertSame(0.0, $summaryAfterCancel['actual_meter']);
        $this->assertSame(25.0, $summaryAfterCancel['repair_meter']);
        $this->assertSame(0, $targetProduct->fresh()->fabric_actual_roll);
        $this->assertSame(0.0, $targetProduct->fresh()->fabric_actual_meter);
        $displayHeader = $targetHeader->fresh()->load(['items.joinWip', 'items.slices.segments']);
        app(SchProdDisplayService::class)->prepare(collect([$displayHeader]));
        $displayRow = $displayHeader->displayRows->firstWhere('id', $targetProduct->getKey());
        $this->assertSame('Repair 25 M', $displayRow->repair_remark);
        $this->assertSame('Catatan pertama', $displayRow->repair_notes);
        $this->assertSame(1, WarehouseFinishGood::query()->count());
        $this->assertSame('40.00', $finishGood->fresh()->qty_remaining);
        $this->assertSame('10.00', $roll->fresh()->qty_remaining);
    }

    public function test_invalid_repair_values_are_rejected_and_missing_finish_good_is_reported(): void
    {
        $sourceHeader = $this->createSchedule('prod-repair-source');
        $this->createProduct($sourceHeader, 'AF-81', 1);
        $targetHeader = $this->createSchedule('prod-repair-target');
        $targetHeader->update(['schedule_date' => '2026-10-28']);
        $this->createProduct($targetHeader, 'AF-81', 1);
        $this->createWarehouseRoll('LOT-A', 50, now());
        $normal = $this->scanService->scan($sourceHeader, 'AF-81|LOT-A|40', $this->operator->id);
        $source = JoinFabricScan::query()->findOrFail($normal['item']['scan_id']);
        $repairService = $this->repairScanService();

        foreach ([0, 41] as $qty) {
            $this->assertValidationFailure(
                fn () => $repairService->record($targetHeader, 'AF-81|LOT-A|40', $qty, 'Catatan valid', $this->operator->id),
                'Qty repair',
            );
        }
        $this->assertValidationFailure(
            fn () => $repairService->record($targetHeader, 'AF-81|LOT-A|40', 10, '  ', $this->operator->id),
            'Catatan repair',
        );
        $this->assertSame(1, JoinFabricScan::query()->count());

        WarehouseFinishGood::query()->where('join_fabric_id', $source->getKey())->firstOrFail()->delete();
        Log::spy();
        $check = $repairService->check($targetHeader, 'AF-81|LOT-A|40');

        $this->assertTrue($check['duplicate']);
        $this->assertTrue($check['anomaly']);
        $this->assertSame('Hasil Finish Good untuk label ini tidak ditemukan', $check['message']);
        $this->assertSame(1, JoinFabricScan::query()->count());
        $this->assertSame(0, JoinFabricScan::query()->where('remark', 'repair')->count());
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_duplicate_barcode_is_rejected_without_creating_a_repair_scan(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('LOT-A', 50, now());
        $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);
        $this->assertValidationFailure(
            fn () => $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id),
            'Label sudah discan',
        );

        $this->assertSame(1, JoinFabricScan::query()->count());
        $this->assertSame(1, WarehouseFabricMovement::query()->where('type', WarehouseFabricMovement::TYPE_OUT)->count());
    }

    public function test_duplicate_label_is_rejected_even_when_another_roll_exists(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 2);
        $sourceRoll = $this->createWarehouseRoll('LOT-A', 20, now()->subDay());
        $original = $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);
        $newRoll = $this->createWarehouseRoll('LOT-A', 20, now());
        $this->assertValidationFailure(
            fn () => $this->scanService->scan(
                $header,
                'AF-81|LOT-A|20',
                $this->operator->id,
            ),
            'Label sudah discan',
        );

        $this->assertSame('0.00', $sourceRoll->fresh()->qty_remaining);
        $this->assertSame('20.00', $newRoll->fresh()->qty_remaining);
        $this->assertSame(1, JoinFabricScan::query()->count());
    }

    public function test_scan_uses_oldest_matching_roll_when_multiple_rolls_share_a_lot(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 1);
        $oldestRoll = $this->createWarehouseRoll('LOT-A', 30, now()->subDay());
        $newerRoll = $this->createWarehouseRoll(' lot-a ', 40, now());

        $result = $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);

        $this->assertSame($oldestRoll->id, $result['item']['warehouse_fabric_id']);
        $this->assertSame('10.00', $oldestRoll->fresh()->qty_remaining);
        $this->assertSame('40.00', $newerRoll->fresh()->qty_remaining);
        $this->assertDatabaseCount('warehouse_fabric_movements', 1);
        $this->assertDatabaseCount('join_fabric_scans', 1);
    }

    public function test_identical_barcode_is_rejected_after_first_scan_in_a_shared_lot(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 3);
        $rolls = [
            $this->createWarehouseRoll('LOT-A', 20, now()->subDays(2)),
            $this->createWarehouseRoll('LOT-A', 20, now()->subDay()),
            $this->createWarehouseRoll('LOT-A', 20, now()),
        ];
        $barcode = 'AF-81|LOT-A|20';

        $first = $this->scanService->scan($header, $barcode, $this->operator->id);
        $this->assertSame($rolls[0]->id, $first['item']['warehouse_fabric_id']);

        foreach ([1, 2] as $index) {
            $this->assertValidationFailure(
                fn () => $this->scanService->scan($header, $barcode, $this->operator->id),
                'Label sudah discan',
            );
            $this->assertSame('20.00', $rolls[$index]->fresh()->qty_remaining);
        }

        $this->assertSame(1, WarehouseFabricMovement::query()->where('type', WarehouseFabricMovement::TYPE_OUT)->count());
    }

    public function test_urgent_insertion_uses_last_scanned_slot_and_preserves_regular_roll_numbers(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-81', 10);
        $product->forceFill([
            'meter' => 200,
            'qty_roll' => 20,
            'speed' => 60,
        ])->save();
        $urgentItem = $this->createUrgentItem('AF-82');

        foreach (range(1, 7) as $slot) {
            $lot = 'LOT-REG-'.$slot;
            $this->createWarehouseRoll($lot, 50, now()->addSeconds($slot));
            $this->scanService->scan($header, "AF-81|{$lot}|20", $this->operator->id);
        }

        $this->createWarehouseRoll('LOT-URGENT', 50, now()->addMinute());
        $prompt = $this->scanService->scan(
            $header,
            'AF-82|LOT-URGENT|20',
            $this->operator->id,
            canUrgent: true,
        );

        $this->assertSame(JoinFabricConfirmationType::URGENT, $prompt['confirmation_required']);
        $this->assertSame($product->product_uid, $prompt['urgent']['anchor_product_uid']);
        $this->assertSame(7, $prompt['urgent']['anchor_slot_no']);
        $this->assertSame(
            'setelah No. 7',
            collect($prompt['anchors'])->firstWhere('slot_no', 7)['label'],
        );
        $this->assertSame('AF-82', $prompt['item_master']['id_barang']);
        $this->assertSame(20.0, $prompt['item_master']['qty_roll']);
        $this->assertSame(60.0, $prompt['item_master']['speed']);
        $this->assertSame($header->revisi, $prompt['schedule']['revisi']);
        $this->assertSame(0, $prompt['schedule']['schedule_version']);
        $this->assertSame(7, JoinFabricScan::query()->whereNull('canceled_at')->count());
        $this->assertSame(7, WarehouseFabricMovement::query()->where('type', WarehouseFabricMovement::TYPE_OUT)->count());

        $result = $this->scanService->scan(
            $header,
            'AF-82|LOT-URGENT|20',
            $this->operator->id,
            JoinFabricConfirmationType::URGENT,
            canUrgent: true,
            urgentParameters: [
                'rolls' => 3,
                'position' => '7b',
                'preparation_menit' => 0,
            ],
            confirmationRevision: $prompt['schedule']['revisi'],
            confirmationScheduleVersion: $prompt['schedule']['schedule_version'],
        );

        $latest = SchProdHeader::query()
            ->where('schedule_date', $header->schedule_date)
            ->where('shift', $header->shift)
            ->orderByDesc('revisi')
            ->firstOrFail();
        $urgentProduct = $latest->products()->where('id_barang', $urgentItem->id_barang)->firstOrFail();
        $viewModel = app(JoinFabricSlotBuilder::class)->build($latest);
        $urgentSlot = collect($viewModel['items'])->firstWhere('product_uid', $urgentProduct->product_uid);
        $displayRows = app(SchProdDisplayService::class)
            ->prepare(collect([$latest->load('items.slices.segments')]))
            ->first()
            ->displayRows;
        $displayUrgent = $displayRows->first(fn (SchProd $row): bool => (bool) $row->is_urgent);

        $this->assertSame(0, $latest->revisi);
        $this->assertTrue((bool) $urgentProduct->is_pending_urgent);
        $this->assertArrayNotHasKey('items', $result);
        $this->assertContains($result['item']['row_key'], array_column($result['updated_items'], 'row_key'));
        $this->assertCount(count($viewModel['items']), $result['ordered_row_keys']);
        $this->assertSame(1, $result['item']['slot_no']);
        $this->assertSame(JoinFabricScan::TYPE_REGULAR, $result['item']['scan_type']);
        $this->assertSame(3, $urgentProduct->roll);
        $this->assertSame(1, $urgentProduct->no_urut);
        $this->assertSame(1, $product->fresh()->no_urut);
        $this->assertSame('7b', $urgentSlot['urgent_label']);
        $this->assertSame('7b', $displayUrgent->getAttribute('display_no_urut'));
        $this->assertSame(
            [7, '7b', '7c', '7d', 8],
            collect($viewModel['items'])
                ->slice(6, 5)
                ->map(fn (array $item): int|string|null => $item['display_no_urut'])
                ->values()
                ->all(),
        );
        $this->assertSame(
            range(1, 10),
            collect($viewModel['items'])
                ->where('product_uid', $product->product_uid)
                ->pluck('no_urut')
                ->values()
                ->all(),
        );
        $this->assertSame(8, WarehouseFabricMovement::query()->where('type', WarehouseFabricMovement::TYPE_OUT)->count());
        $this->assertSame('30.00', WarehouseFabric::query()->where('lot_production', 'LOT-URGENT')->value('qty_remaining'));

        $urgentUid = $urgentProduct->product_uid;
        $positionService = app(JoinFabricUrgentScheduleService::class);
        $movedHeader = $positionService->movePosition(
            $latest,
            $urgentUid,
            '5a',
            $this->operator->id,
            $latest->revisi,
            $latest->schedule_version,
        );
        $this->assertSame(0, $movedHeader->revisi);
        $this->assertSame(1, JoinFabricScan::query()->where('product_uid', $urgentUid)->whereNull('canceled_at')->count());
        $this->assertSame(8, WarehouseFabricMovement::query()->where('type', WarehouseFabricMovement::TYPE_OUT)->count());

        foreach (['LOT-URGENT-2', 'LOT-URGENT-3'] as $lot) {
            $this->createWarehouseRoll($lot, 50, now()->addMinutes(2));
            $scanResult = $this->scanService->scan(
                $movedHeader,
                "AF-82|{$lot}|20",
                $this->operator->id,
                canUrgent: true,
            );
            $this->assertSame(0, $scanResult['schedule']['revisi']);
        }

        $urgentLabels = collect(app(JoinFabricSlotBuilder::class)->build($movedHeader->fresh())['items'])
            ->where('product_uid', $urgentUid)
            ->pluck('urgent_label')
            ->all();
        $this->assertSame(['5a', '5b', '5c'], $urgentLabels);
        $orderedItems = app(JoinFabricSlotBuilder::class)->build($movedHeader->fresh())['items'];
        $this->assertSame(
            [5, '5a', '5b', '5c', 6],
            collect($orderedItems)
                ->slice(4, 5)
                ->map(fn (array $item): int|string|null => $item['display_no_urut'])
                ->values()
                ->all(),
        );
        $movedDisplayRows = app(SchProdDisplayService::class)
            ->prepare(collect([$movedHeader->fresh()->load('items.slices.segments')]))
            ->first()
            ->displayRows;
        $this->assertSame(
            ['5a', '5b', '5c'],
            $movedDisplayRows
                ->filter(fn (SchProd $row): bool => (bool) $row->is_urgent)
                ->pluck('display_no_urut')
                ->all(),
        );
        $this->assertSame(0, SchProdHeader::query()
            ->where('schedule_date', $header->schedule_date)
            ->where('shift', $header->shift)
            ->max('revisi'));
        $this->assertSame(10, WarehouseFabricMovement::query()->where('type', WarehouseFabricMovement::TYPE_OUT)->count());

        $scheduleService = new SchProdScheduleService(
            app(SchJoinWipSyncService::class),
            app(SchProdTimeCalculator::class),
        );
        $this->assertValidationFailure(fn () => $scheduleService->revise($movedHeader->fresh(), [
            'schedule_date' => $movedHeader->schedule_date->toDateString(),
            'shift' => $movedHeader->shift,
            'base_revision' => $movedHeader->revisi,
            'base_schedule_version' => (int) $movedHeader->schedule_version + 1,
            'items' => [],
        ], $this->operator->id), 'Jadwal berubah saat form revisi dibuka');

        SchProdHeader::query()->create([
            'prod_id' => 'stale-position-test',
            'schedule_date' => $movedHeader->schedule_date,
            'shift' => $movedHeader->shift,
            'revisi' => $movedHeader->revisi,
            'schedule_version' => $movedHeader->schedule_version,
        ]);
        try {
            $positionService->movePosition(
                $movedHeader,
                $urgentUid,
                '6a',
                $this->operator->id,
                $movedHeader->revisi,
                $movedHeader->schedule_version,
            );
            $this->fail('A stale schedule header must not accept an urgent position update.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('schedule_code', $exception->errors());
        }
    }

    public function test_canceling_urgent_scan_restores_stock_and_removes_product_from_latest_schedule(): void
    {
        $header = $this->createSchedule();
        $regularProduct = $this->createProduct($header, 'AF-81', 10);
        $urgentItem = $this->createUrgentItem('AF-82');
        $this->createWarehouseRoll('LOT-URGENT-CANCEL', 50, now());

        $prompt = $this->scanService->scan(
            $header,
            'AF-82|LOT-URGENT-CANCEL|20',
            $this->operator->id,
            canUrgent: true,
        );
        $scanResult = $this->scanService->scan(
            $header,
            'AF-82|LOT-URGENT-CANCEL|20',
            $this->operator->id,
            JoinFabricConfirmationType::URGENT,
            canUrgent: true,
            urgentParameters: [
                'rolls' => 1,
                'anchor_product_uid' => $regularProduct->product_uid,
                'anchor_slot_no' => 0,
                'preparation_menit' => 0,
            ],
            confirmationRevision: $prompt['schedule']['revisi'],
            confirmationScheduleVersion: $prompt['schedule']['schedule_version'],
        );
        $urgentScan = JoinFabricScan::query()->findOrFail($scanResult['item']['scan_id']);
        $this->assertSame('30.00', WarehouseFabric::query()
            ->where('lot_production', 'LOT-URGENT-CANCEL')
            ->value('qty_remaining'));

        $cancelResult = $this->scanService->cancel($urgentScan, $this->operator->id);
        $latest = SchProdHeader::query()
            ->where('schedule_date', $header->schedule_date)
            ->where('shift', $header->shift)
            ->orderByDesc('revisi')
            ->firstOrFail();
        $this->assertNotNull($urgentScan->fresh()->canceled_at);
        $this->assertSame('50.00', WarehouseFabric::query()
            ->where('lot_production', 'LOT-URGENT-CANCEL')
            ->value('qty_remaining'));
        $this->assertSame(0, $latest->revisi);
        $this->assertFalse($latest->products()->where('product_uid', $urgentScan->product_uid)->exists());
        $this->assertTrue($latest->products()->where('product_uid', $regularProduct->product_uid)->exists());
        $this->assertArrayNotHasKey('items', $cancelResult);
        $this->assertFalse(collect($cancelResult['updated_items'])->contains(
            fn (array $item): bool => (bool) ($item['is_urgent'] ?? false),
        ));
        $this->assertNotContains($urgentScan->product_uid.'_1', $cancelResult['ordered_row_keys']);
        $this->assertSame(JoinFabricUrgentEvent::CANCELED, $latest->urgentLogs()->value('event_type'));
        $this->assertSame(1, WarehouseFabricMovement::query()->where('type', WarehouseFabricMovement::TYPE_REVERSE)->count());
    }

    public function test_repeated_full_urgent_item_prompts_for_a_separate_position_and_cancels_independently(): void
    {
        $header = $this->createSchedule();
        $regularProduct = $this->createProduct($header, 'AF-81', 10);
        $this->createUrgentItem('AF-82');
        $this->createWarehouseRoll('LOT-URGENT-FIRST', 50, now());
        $this->createWarehouseRoll('LOT-URGENT-SECOND', 50, now()->addMinute());

        $firstPrompt = $this->scanService->scan(
            $header,
            'AF-82|LOT-URGENT-FIRST|20',
            $this->operator->id,
            canUrgent: true,
        );
        $firstResult = $this->scanService->scan(
            $header,
            'AF-82|LOT-URGENT-FIRST|20',
            $this->operator->id,
            JoinFabricConfirmationType::URGENT,
            canUrgent: true,
            urgentParameters: [
                'rolls' => 1,
                'anchor_product_uid' => $regularProduct->product_uid,
                'anchor_slot_no' => 0,
                'preparation_menit' => 0,
            ],
            confirmationRevision: $firstPrompt['schedule']['revisi'],
            confirmationScheduleVersion: $firstPrompt['schedule']['schedule_version'],
        );
        $this->assertArrayHasKey('revision_history', $firstResult['schedule']);
        $firstScan = JoinFabricScan::query()->findOrFail($firstResult['item']['scan_id']);
        $latestHeader = SchProdHeader::query()
            ->where('schedule_date', $header->schedule_date)
            ->where('shift', $header->shift)
            ->orderByDesc('revisi')
            ->firstOrFail();

        $secondPrompt = $this->scanService->scan(
            $latestHeader,
            'AF-82|LOT-URGENT-SECOND|20',
            $this->operator->id,
            canUrgent: true,
        );

        $this->assertSame(JoinFabricConfirmationType::URGENT, $secondPrompt['confirmation_required']);
        $this->assertSame(1, JoinFabricScan::query()->whereNull('canceled_at')->count());

        $secondResult = $this->scanService->scan(
            $latestHeader,
            'AF-82|LOT-URGENT-SECOND|20',
            $this->operator->id,
            JoinFabricConfirmationType::URGENT,
            canUrgent: true,
            urgentParameters: [
                'rolls' => 1,
                'anchor_product_uid' => $regularProduct->product_uid,
                'anchor_slot_no' => 0,
                'preparation_menit' => 0,
            ],
            confirmationRevision: $secondPrompt['schedule']['revisi'],
            confirmationScheduleVersion: $secondPrompt['schedule']['schedule_version'],
        );
        $secondScan = JoinFabricScan::query()->findOrFail($secondResult['item']['scan_id']);

        $this->assertNotSame($firstScan->product_uid, $secondScan->product_uid);

        $this->scanService->cancel($secondScan, $this->operator->id);

        $latestHeader = SchProdHeader::query()
            ->where('schedule_date', $header->schedule_date)
            ->where('shift', $header->shift)
            ->orderByDesc('revisi')
            ->firstOrFail();
        $this->assertNull($firstScan->fresh()->canceled_at);
        $this->assertNotNull($secondScan->fresh()->canceled_at);
        $this->assertTrue($latestHeader->products()->where('product_uid', $firstScan->product_uid)->exists());
        $this->assertFalse($latestHeader->products()->where('product_uid', $secondScan->product_uid)->exists());
        $this->assertSame('30.00', WarehouseFabric::query()
            ->where('lot_production', 'LOT-URGENT-FIRST')
            ->value('qty_remaining'));
        $this->assertSame('50.00', WarehouseFabric::query()
            ->where('lot_production', 'LOT-URGENT-SECOND')
            ->value('qty_remaining'));
    }

    public function test_multiple_urgent_items_keep_the_same_anchor_after_revisions(): void
    {
        $header = $this->createSchedule();
        $regularProduct = $this->createProduct($header, 'AF-81', 40);
        $regularProduct->forceFill([
            'meter' => 800,
            'qty_roll' => 20,
            'speed' => 60,
        ])->save();
        $urgentItem = $this->createUrgentItem('AF-82');
        $urgentService = app(JoinFabricUrgentScheduleService::class);

        foreach (range(1, 3) as $index) {
            $header = $urgentService->insert($header, $urgentItem, [
                'rolls' => 1,
                'anchor_product_uid' => $regularProduct->product_uid,
                'anchor_slot_no' => 36,
                'preparation_menit' => 0,
                'note' => 'urgent-'.$index,
            ], $this->operator->id);

            $urgentSlices = $header->slices()
                ->where('slice_type', \App\Support\SchProdSliceType::URGENT)
                ->orderBy('slice_order')
                ->get();
            $this->assertSame(
                array_fill(0, $index, $regularProduct->product_uid),
                $urgentSlices->pluck('anchor_product_uid')->all(),
            );
            $this->assertSame(array_fill(0, $index, 36), $urgentSlices->pluck('anchor_slot_no')->all());

            $urgentItems = collect(app(JoinFabricSlotBuilder::class)->build($header)['items'])
                ->where('is_urgent')
                ->keyBy('urgent_note');
            foreach (range(1, $index) as $itemNumber) {
                $this->assertSame(
                    '36'.chr(96 + $itemNumber),
                    $urgentItems->get('urgent-'.$itemNumber)['urgent_label'],
                );
            }
        }
    }

    public function test_multi_roll_urgent_insertion_keeps_segment_sequences_unique_per_product(): void
    {
        $header = $this->createSchedule();
        $anchor = $this->createProduct($header, 'AF-81', 10);
        $anchor->forceFill([
            'meter' => 200,
            'qty_roll' => 20,
            'speed' => 60,
        ])->save();
        $urgentItem = $this->createUrgentItem('AF-82');

        $nextHeader = app(JoinFabricUrgentScheduleService::class)->insert(
            $header,
            $urgentItem,
            [
                'rolls' => 3,
                'anchor_product_uid' => $anchor->product_uid,
                'anchor_slot_no' => 5,
                'preparation_menit' => 0,
            ],
            $this->operator->id,
        );

        $urgentProduct = $nextHeader->products()
            ->where('is_urgent', true)
            ->where('id_barang', $urgentItem->id_barang)
            ->firstOrFail();
        $segments = $urgentProduct->segments()->orderBy('seq')->get();

        $this->assertSame(3, $urgentProduct->roll);
        $this->assertCount(3, $urgentProduct->slices()->where('slice_type', 'urgent')->get());
        $this->assertCount(3, $segments);
        $this->assertSame([1, 2, 3], $segments->pluck('seq')->all());
        $this->assertSame(3, $segments->pluck('sch_prod_slice_id')->unique()->count());
    }

    public function test_urgent_schedule_recalculation_restores_historical_manual_duration(): void
    {
        $previousHeader = $this->createSchedule('prod-join-fabric-manual-r0', 0);
        $previousManual = $this->createProduct($previousHeader, 'AF-83', 5);
        $manualAttributes = [
            'no_setting' => '-',
            'meter' => 250,
            'qty_roll' => null,
            'speed' => 32,
            'preparation_menit' => 0,
        ];
        $previousManual->forceFill([...$manualAttributes, 'duration_minutes' => 30])->save();

        $header = $this->createSchedule('prod-join-fabric-manual-r1', 1);
        $manual = $this->createProduct($header, 'AF-83', 5);
        $manual->forceFill([...$manualAttributes, 'product_uid' => $previousManual->product_uid])->save();
        $urgentItem = $this->createUrgentItem('AF-82');
        $urgentItem->forceFill(['id_setting' => 'SET-82'])->save();
        $urgent = $this->createProduct($header, $urgentItem->id_barang, 1, 2);
        $urgent->forceFill([
            'meter' => 30,
            'qty_roll' => 30,
            'speed' => 30,
            'is_urgent' => true,
            'no_setting' => 'SET-82',
        ])->save();
        SchProdSlice::query()->create([
            'sch_prod_header_id' => $header->getKey(),
            'sch_prod_id' => $urgent->getKey(),
            'product_uid' => $urgent->product_uid,
            'slice_order' => 1,
            'base_no_urut' => 1,
            'slot_start' => 1,
            'slot_end' => 1,
            'slice_type' => 'urgent',
            'anchor_product_uid' => $manual->product_uid,
            'anchor_slot_no' => 2,
            'meter' => 30,
            'roll' => 1,
            'preparation_minutes' => 0,
            'time_status' => 'scheduled',
        ]);

        $revision = app(JoinFabricUrgentScheduleService::class)->recalculate(
            $header,
        );

        $revisedManual = $revision->products()->where('product_uid', $manual->product_uid)->firstOrFail();
        $revisedUrgent = $revision->products()->where('product_uid', $urgent->product_uid)->firstOrFail();
        $segments = $revisedManual->segments()->orderBy('seq')->get();

        $this->assertSame(2, (int) $revision->revisi);
        $this->assertSame('SET-82', $revisedUrgent->no_setting);
        $this->assertSame(30, (int) $revisedManual->duration_minutes);
        $this->assertSame('07:30', substr((string) $revisedManual->start_time, 0, 5));
        $this->assertSame('08:01', substr((string) $revisedManual->finish_time, 0, 5));
        $this->assertSame(2, $segments->count());
        $this->assertSame(30, (int) $segments->sum('process_minutes'));
    }

    public function test_urgent_work_continues_past_the_previous_shift_end(): void
    {
        config([
            'sch_prod.start_time' => '17:58',
            'sch_prod.overtime_end' => '18:00',
            'sch_prod.pauses' => [],
        ]);
        $result = app(SchProdTimeCalculator::class)->calculate([
            [
                'meter' => 2,
                'roll' => 1,
                'qty_roll' => 1,
                'speed' => 1,
                'no_setting' => 'SET-1',
                'preparation_menit' => 0,
            ],
            [
                'meter' => 2,
                'roll' => 1,
                'qty_roll' => 1,
                'speed' => 1,
                'no_setting' => 'SET-2',
                'preparation_menit' => 0,
                'is_urgent' => true,
            ],
        ]);

        $this->assertSame('18:02', $result['finish_time']);
        $this->assertSame(
            ['scheduled', 'scheduled'],
            array_column($result['products'], 'time_status'),
        );
        $this->assertFalse($result['overtime']);
    }

    public function test_urgent_revision_preserves_trial_manual_timing_without_fabric_or_wip_slots(): void
    {
        $header = $this->createSchedule();
        $regular = $this->createProduct($header, 'AF-81', 10);
        $regular->forceFill([
            'meter' => 200,
            'qty_roll' => 20,
            'speed' => 60,
            'wip_code' => null,
        ])->save();
        $trial = $this->createProduct($header, 'TRIAL', 0, 2);
        $trial->forceFill([
            'production_type' => 'trial',
            'id_barang' => null,
            'start_time' => '08:36',
            'finish_time' => '08:57',
            'duration_minutes' => 21,
            'meter' => null,
            'roll' => null,
            'wip_code' => 'TRIAL-WIP',
        ])->save();
        $urgentItem = $this->createUrgentItem('AF-82');

        $revision = app(JoinFabricUrgentScheduleService::class)->insert(
            $header,
            $urgentItem,
            [
                'rolls' => 1,
                'anchor_product_uid' => $regular->product_uid,
                'anchor_slot_no' => 5,
                'preparation_menit' => 0,
            ],
            $this->operator->id,
        );
        $revisedTrial = $revision->products()->where('production_type', 'trial')->firstOrFail();
        $viewModel = (new JoinFabricSlotBuilder)->build($revision);

        $this->assertSame($trial->product_uid, $revisedTrial->product_uid);
        $this->assertSame('08:36', substr((string) $revisedTrial->start_time, 0, 5));
        $this->assertSame('08:57', substr((string) $revisedTrial->finish_time, 0, 5));
        $this->assertNull($revisedTrial->meter);
        $this->assertNull($revisedTrial->roll);
        $this->assertSame(0, $revisedTrial->slices()->count());
        $this->assertSame(0, $revisedTrial->joinWip()->count());
        $trialItem = collect($viewModel['items'])->first(
            fn (array $item): bool => $item['product_uid'] === $trial->product_uid,
        );
        $this->assertNotNull($trialItem);
        $this->assertTrue($trialItem['is_trial']);
        $this->assertSame(3, $viewModel['summary']['product_count']);
        $this->assertSame(1, $viewModel['summary']['trial_target_roll']);
        $this->assertSame((int) $regular->roll + 1, $viewModel['summary']['target_roll']);
    }

    public function test_urgent_confirmation_is_not_offered_or_accepted_without_permission(): void
    {
        $header = $this->createSchedule();
        $this->createUrgentItem('AF-82');
        $this->createWarehouseRoll('LOT-URGENT', 50, now());

        $this->assertValidationFailure(
            fn () => $this->scanService->scan($header, 'AF-82|LOT-URGENT|20', $this->operator->id),
            'Hubungi supervisor',
        );
        $prompt = $this->scanService->scan(
            $header,
            'AF-82|LOT-URGENT|20',
            $this->operator->id,
            canUrgent: true,
        );
        $this->assertSame(JoinFabricConfirmationType::URGENT, $prompt['confirmation_required']);
        $this->assertValidationFailure(
            fn () => $this->scanService->scan(
                $header,
                'AF-82|LOT-URGENT|20',
                $this->operator->id,
                JoinFabricConfirmationType::URGENT,
                urgentParameters: [
                    'rolls' => 1,
                    'anchor_product_uid' => null,
                    'anchor_slot_no' => 0,
                ],
                confirmationRevision: $prompt['schedule']['revisi'],
                confirmationScheduleVersion: $prompt['schedule']['schedule_version'],
            ),
            'Hubungi supervisor',
        );

        $this->assertDatabaseCount('join_fabric_scans', 0);
        $this->assertDatabaseCount('warehouse_fabric_movements', 0);
        $this->assertSame(0, SchProdHeader::query()->max('revisi'));
    }

    public function test_urgent_roll_validation_rejects_values_below_one(): void
    {
        $validator = Validator::make([
            'schedule_code' => 'prod-join-fabric-r0',
            'barcode' => 'AF-82|LOT-URGENT|20',
            'confirmation_type' => JoinFabricConfirmationType::URGENT,
            'urgent' => [
                'rolls' => 0,
                'position' => '37b',
            ],
        ], (new JoinFabricScanRequest)->rules());

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('urgent.rolls', $validator->errors()->toArray());
        $this->assertArrayNotHasKey('urgent.position', $validator->errors()->toArray());
    }

    public function test_urgent_position_requires_a_number_and_letter_suffix(): void
    {
        $validator = Validator::make([
            'schedule_code' => 'prod-join-fabric-r0',
            'barcode' => 'AF-82|LOT-URGENT|20',
            'confirmation_type' => JoinFabricConfirmationType::URGENT,
            'urgent' => [
                'rolls' => 1,
                'position' => '37',
            ],
        ], (new JoinFabricScanRequest)->rules());

        $this->assertArrayHasKey('urgent.position', $validator->errors()->toArray());
    }

    public function test_manual_usage_request_requires_positive_qty_with_two_decimal_places(): void
    {
        $payload = [
            'schedule_code' => 'prod-join-fabric-r0',
            'product_uid' => (string) Str::uuid(),
            'lot_fabric' => 'LOT-1',
            'qty_fabric' => '12.25',
            'notes' => null,
        ];
        $rules = (new JoinFabricManualUsageRequest)->rules();

        $this->assertTrue(Validator::make($payload, $rules)->passes());
        $this->assertTrue(Validator::make([...$payload, 'qty_fabric' => '0'], $rules)->fails());
        $this->assertTrue(Validator::make([...$payload, 'qty_fabric' => '12.251'], $rules)->fails());
    }

    public function test_slot_builder_creates_one_virtual_row_per_product_roll_and_ignores_break_rows(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 8);
        SchProd::query()->create([
            'schprod_id' => $header->prod_id,
            'no_urut' => 2,
            'row_type' => 'break',
            'roll' => 4,
        ]);

        $viewModel = (new JoinFabricSlotBuilder)->build($header);

        $this->assertCount(8, $viewModel['items']);
        $this->assertSame(range(1, 8), array_column($viewModel['items'], 'slot_no'));
        $this->assertArrayHasKey('scanned_at', $viewModel['items'][0]);
        $this->assertArrayHasKey('lot_fabric', $viewModel['items'][0]);
        $this->assertArrayHasKey('qty_fabric', $viewModel['items'][0]);
        $this->assertNull($viewModel['items'][0]['scanned_at']);
        $this->assertNull($viewModel['items'][0]['lot_fabric']);
        $this->assertNull($viewModel['items'][0]['qty_fabric']);
        $this->assertSame(8, $viewModel['summary']['target_roll']);
        $this->assertSame(1, $viewModel['summary']['product_count']);
    }

    public function test_slot_builder_loads_active_scans_in_one_query_for_multiple_products(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 2, 1);
        $this->createProduct($header, 'AF-82', 2, 2);
        $activeScanQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$activeScanQueries): void {
            $sql = strtolower($query->sql);
            if (
                str_contains($sql, 'join_fabric_scans')
                && str_contains($sql, 'canceled_at')
                && str_contains($sql, 'slot_no')
            ) {
                $activeScanQueries++;
            }
        });

        $viewModel = (new JoinFabricSlotBuilder)->build($header);

        $this->assertCount(4, $viewModel['items']);
        $this->assertSame(1, $activeScanQueries);
    }

    public function test_slot_builder_keeps_regular_and_trial_rows_in_schedule_order_after_scan(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 1, 1);
        $trial = $this->createProduct($header, 'AF-TRIAL', 0, 2);
        $trial->update(['production_type' => 'trial']);
        $this->createProduct($header, 'AF-82', 1, 3);
        $this->createWarehouseRoll('SCHEDULE-ORDER-LOT', 30, now());
        $this->scanService->scan($header, 'AF-82|SCHEDULE-ORDER-LOT|10', $this->operator->id);

        $viewModel = (new JoinFabricSlotBuilder)->build($header);

        $this->assertSame(
            ['AF-81', 'AF-TRIAL', 'AF-82'],
            array_column($viewModel['items'], 'id_barang'),
        );
        $this->assertSame(
            $this->operator->name,
            collect($viewModel['items'])->firstWhere('id_barang', 'AF-82')['scan_user'],
        );
    }

    public function test_trial_manual_slot_keeps_only_one_active_lot_and_quantity(): void
    {
        $header = $this->createSchedule();
        $trial = $this->createProduct($header, 'AF-TRIAL', 0, 1);
        $trial->update(['production_type' => 'trial']);
        $builder = new JoinFabricSlotBuilder;
        $manualService = new JoinFabricManualUsageService(
            new JoinFabricScheduleResolver,
            $builder,
            new \App\Services\SchProdHistoryService,
        );

        $created = $manualService->create(
            $header,
            $trial->product_uid,
            'TRIAL-LOT-A',
            12.5,
            null,
            $this->operator->id,
        );
        $firstScan = JoinFabricScan::query()->findOrFail($created['item']['manual_entries'][0]['id']);
        $this->assertValidationFailure(
            fn () => $manualService->create(
                $header,
                $trial->product_uid,
                'TRIAL-LOT-B',
                7.5,
                null,
                $this->operator->id,
            ),
            'Slot Trial sudah memiliki input aktif',
        );

        $legacyDuplicate = $firstScan->replicate();
        $legacyDuplicate->forceFill([
            'lot_fabric' => 'LEGACY-LOT',
            'qty_fabric' => 3.5,
            'scanned_at' => now()->addSecond(),
        ])->save();
        $updated = $manualService->update(
            $header,
            $firstScan,
            $trial->product_uid,
            'TRIAL-LOT-C',
            9.25,
            null,
            $this->operator->id,
        );

        $this->assertCount(1, $updated['item']['manual_entries']);
        $this->assertSame('TRIAL-LOT-C', $updated['item']['manual_entries'][0]['lot_fabric']);
        $this->assertSame(9.25, $updated['item']['manual_entries'][0]['qty_fabric']);
        $this->assertNotNull($firstScan->fresh()->canceled_at);
        $this->assertNotNull($legacyDuplicate->fresh()->canceled_at);
    }

    public function test_trial_manual_usage_is_visible_editable_and_canceled_without_changing_stock(): void
    {
        $header = $this->createSchedule();
        $regular = $this->createProduct($header, 'AF-81', 2, 1);
        $regular->forceFill([
            'start_time' => '08:00',
            'finish_time' => '08:30',
            'no_setting' => 'STD',
            'meter' => 40,
            'qty_roll' => 20,
            'speed' => 60,
        ])->save();
        $trial = $this->createProduct($header, 'AF-TRIAL', 0, 2);
        $trial->forceFill([
            'production_type' => 'trial',
            'start_time' => '08:36',
            'finish_time' => '08:57',
            'meter' => null,
            'roll' => null,
            'duration_minutes' => 21,
        ])->save();
        $regularRoll = $this->createWarehouseRoll('REGULAR-LOT', 30, now());
        $warehouseRoll = $this->createWarehouseRoll('TRIAL-LOT', 50, now());
        $this->scanService->scan($header, 'AF-81|REGULAR-LOT|10', $this->operator->id);
        $builder = new JoinFabricSlotBuilder;
        $manualService = new JoinFabricManualUsageService(
            new JoinFabricScheduleResolver,
            $builder,
            new \App\Services\SchProdHistoryService,
        );

        $initial = $builder->build($header);
        $trialItem = collect($initial['items'])->firstWhere('product_uid', $trial->product_uid);
        $this->assertTrue($trialItem['is_trial']);
        $this->assertSame(2, $initial['summary']['product_count']);
        $this->assertSame(2, $initial['summary']['target_roll']);
        $this->assertSame(1, $initial['summary']['trial_target_roll']);
        $this->assertSame(40.0, $initial['summary']['target_meter']);
        $this->assertSame(10.0, $initial['summary']['actual_meter']);
        $this->assertSame(
            ['AF-81', 'AF-81', 'AF-TRIAL'],
            array_column($initial['items'], 'id_barang'),
        );

        $created = $manualService->create(
            $header,
            $trial->product_uid,
            'TRIAL-LOT-A',
            12.5,
            'Pemakaian contoh',
            $this->operator->id,
        );
        $firstEntry = $created['item']['manual_entries'][0];
        $firstScan = JoinFabricScan::query()->findOrFail($firstEntry['id']);
        $this->assertSame('manual', $firstScan->scan_type);
        $this->assertNull($firstScan->warehouse_fabric_id);
        $this->assertSame(1, $created['summary']['trial_actual_roll']);
        $this->assertSame(1, $created['summary']['actual_roll']);
        $this->assertSame(22.5, $created['summary']['actual_meter']);
        $this->assertSame(40.0, $created['summary']['target_meter']);
        $this->assertSame(12.5, $created['item']['qty_fabric']);
        $this->assertSame(2, $created['summary']['target_roll']);
        $this->assertDatabaseCount('warehouse_fabric_movements', 1);
        $this->assertSame(50.0, (float) $warehouseRoll->fresh()->qty_remaining);
        $this->assertValidationFailure(
            fn () => $this->scanService->scan($header, 'AF-TRIAL|TRIAL-LOT-A|12.5', $this->operator->id),
            'Gunakan Input Manual',
        );
        $this->assertValidationFailure(
            fn () => app(SchProdScheduleService::class)->deleteRow($trial),
            'sudah punya riwayat',
        );

        $revisionItems = $header->products()->orderBy('no_urut')->get()->map(
            fn (SchProd $product): array => [
                'production_type' => $product->production_type,
                'product_uid' => $product->product_uid,
                'id_barang' => $product->id_barang,
                'no_setting' => $product->no_setting,
                'customer' => $product->customer,
                'model' => $product->model,
                'fabric_code' => $product->fabric_code,
                'fabric' => $product->fabric,
                'color' => $product->color,
                'ft' => $product->ft,
                'foam' => $product->foam,
                'size_foam' => $product->size_foam,
                'tricot' => $product->tricot,
                'wip_code' => $product->wip_code,
                'foam_code' => $product->foam_code,
                'foam_alt' => $product->foam_alt,
                'scrim_code' => $product->scrim_code,
                'qty_roll' => $product->qty_roll,
                'speed' => $product->speed,
                'meter' => $product->meter,
                'total_meter' => $product->meter,
                'roll' => $product->roll,
                'total_roll' => $product->roll,
                'preparation_menit' => $product->preparation_menit,
                'preparation_segments' => [$product->preparation_menit],
                'process_minutes' => $product->production_type === 'trial'
                    ? (int) $product->duration_minutes - (int) $product->preparation_menit
                    : null,
                'duration_minutes' => $product->duration_minutes,
                'start_time' => $product->production_type === 'trial'
                    ? substr((string) $product->start_time, 0, 5)
                    : null,
                'remark' => $product->remark,
                'no_urut' => $product->no_urut,
                'is_urgent' => false,
            ],
        )->all();
        $header = app(SchProdScheduleService::class)->revise($header, [
            'schedule_date' => $header->schedule_date->toDateString(),
            'shift' => $header->shift,
            'base_revision' => $header->revisi,
            'base_schedule_version' => $header->schedule_version,
            'items' => $revisionItems,
        ], $this->operator->id);
        $trial = $header->products()->where('product_uid', $trial->product_uid)->firstOrFail();
        $this->assertSame(1, $builder->build($header)['summary']['trial_actual_roll']);

        $updated = $manualService->update(
            $header,
            $firstScan,
            $trial->product_uid,
            'TRIAL-LOT-B',
            18.25,
            'Diperbarui',
            $this->operator->id,
        );
        $activeEntry = $updated['item']['manual_entries'][0];
        $this->assertSame('TRIAL-LOT-B', $activeEntry['lot_fabric']);
        $this->assertSame(18.25, $activeEntry['qty_fabric']);
        $this->assertDatabaseHas('join_fabric_scans', [
            'id' => $firstScan->getKey(),
            'scan_type' => 'manual',
        ]);
        $this->assertNotNull($firstScan->fresh()->canceled_at);
        $this->assertCount(2, $updated['manual_history']);
        $this->assertSame(1, $updated['summary']['trial_actual_roll']);
        $this->assertSame(1, $updated['summary']['actual_roll']);
        $this->assertSame(28.25, $updated['summary']['actual_meter']);

        $this->assertValidationFailure(
            fn () => $this->scanService->scan($header, 'TRIAL|TRIAL-LOT-B|18.25', $this->operator->id),
            'Gunakan Input Manual',
        );

        $history = app(\App\Services\SchProdHistoryService::class)->summary($trial);
        $this->assertTrue($history['has_history']);
        $this->assertSame(1, $history['used_roll']);
        $this->assertSame(18.25, $history['used_meter']);

        $activeScan = JoinFabricScan::query()->findOrFail($activeEntry['id']);
        $convertedItems = collect($revisionItems)->map(function (array $item) use ($trial): array {
            if ($item['product_uid'] !== $trial->product_uid) {
                return $item;
            }

            return [
                ...$item,
                'production_type' => 'regular',
                'id_barang' => 'AF-TRIAL',
                'no_setting' => 'STD',
                'qty_roll' => 20,
                'speed' => 60,
                'meter' => 20,
                'total_meter' => 20,
                'roll' => 1,
                'total_roll' => 1,
                'process_minutes' => null,
                'duration_minutes' => null,
                'start_time' => null,
                'confirm_history_change' => true,
            ];
        })->all();
        $header = app(SchProdScheduleService::class)->revise($header, [
            'schedule_date' => $header->schedule_date->toDateString(),
            'shift' => $header->shift,
            'base_revision' => $header->revisi,
            'base_schedule_version' => $header->schedule_version,
            'items' => $convertedItems,
        ], $this->operator->id);
        $convertedViewModel = $builder->build($header);
        $this->assertSame(0, $convertedViewModel['summary']['trial_target_roll']);
        $this->assertCount(2, $convertedViewModel['manual_history']);

        $canceled = $manualService->cancel($activeScan, $this->operator->id);
        $this->assertSame(0, $canceled['summary']['trial_actual_roll']);
        $this->assertSame(1, $canceled['summary']['actual_roll']);
        $this->assertSame(10.0, $canceled['summary']['actual_meter']);
        $this->assertCount(2, $canceled['manual_history']);
        $this->assertDatabaseCount('warehouse_fabric_movements', 1);
        $this->assertSame(20.0, (float) $regularRoll->fresh()->qty_remaining);
        $this->assertSame(50.0, (float) $warehouseRoll->fresh()->qty_remaining);
    }

    public function test_scan_uses_the_next_product_row_for_duplicate_item_ids_and_rejects_unknown_items(): void
    {
        $header = $this->createSchedule();
        $firstProduct = $this->createProduct($header, 'AF-81', 1, 1);
        $secondProduct = $this->createProduct($header, 'AF-81', 1, 2);
        $this->createWarehouseRoll('LOT-A', 30, now());
        $this->createWarehouseRoll('LOT-B', 30, now());

        $first = $this->scanService->scan($header, 'AF-81|LOT-A|10', $this->operator->id);
        $second = $this->scanService->scan($header, 'AF-81|LOT-B|10', $this->operator->id);

        $this->assertSame($firstProduct->id, $first['item']['id']);
        $this->assertSame($secondProduct->id, $second['item']['id']);
        $this->assertValidationFailure(
            fn () => $this->scanService->scan($header, 'UNKNOWN|LOT-A|1', $this->operator->id),
            'tidak ditemukan di Item Master',
        );
    }

    public function test_scan_is_rejected_when_all_slots_for_an_item_are_full(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('LOT-A', 30, now());
        $this->createWarehouseRoll('LOT-B', 30, now());
        $this->scanService->scan($header, 'AF-81|LOT-A|10', $this->operator->id);

        $this->assertValidationFailure(
            fn () => $this->scanService->scan($header, 'AF-81|LOT-B|10', $this->operator->id),
            'Semua roll untuk ID AF-81',
        );
    }

    public function test_cancel_reverses_stock_and_is_idempotent(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-81', 1);
        $roll = $this->createWarehouseRoll('LOT-A', 50, now());
        $scanResult = $this->scanService->scan($header, 'AF-81|LOT-A|20,00', $this->operator->id);

        $scan = JoinFabricScan::query()->findOrFail($scanResult['item']['scan_id']);
        $finishGood = WarehouseFinishGood::query()->where('join_fabric_id', $scan->id)->firstOrFail();
        $firstCancel = $this->scanService->cancel($scan, $this->operator->id);
        $secondCancel = $this->scanService->cancel($scan, $this->operator->id);

        $this->assertArrayNotHasKey('items', $firstCancel);
        $this->assertSame(1, $firstCancel['item']['slot_no']);
        $this->assertNull($firstCancel['item']['scan_id']);
        $this->assertCount(1, $firstCancel['updated_items']);
        $this->assertSame('Scan kain berhasil dibatalkan.', $firstCancel['message']);
        $this->assertSame('Scan kain sebelumnya sudah dibatalkan.', $secondCancel['message']);
        $this->assertSame('50.00', $roll->fresh()->qty_remaining);
        $this->assertNull($roll->fresh()->deleted_at);
        $this->assertSame(0, $product->fresh()->fabric_actual_roll);
        $this->assertSame(0.0, $product->fresh()->fabric_actual_meter);
        $this->assertNull(JoinFabricScan::query()->findOrFail($scan->id)->slot_no);
        $this->assertSame(1, WarehouseFabricMovement::query()->where('type', WarehouseFabricMovement::TYPE_REVERSE)->count());
        $this->assertNotNull($finishGood->fresh()->deleted_at);
        $this->assertDatabaseHas('finish_good_movements', [
            'finish_good_id' => $finishGood->id,
            'type' => FinishGoodMovement::TYPE_VOID,
            'qty' => -20,
            'qty_after' => 0,
        ]);
    }

    public function test_canceled_auto_stock_label_with_different_qty_can_be_scanned_again(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 2);
        config(['warehouse.allow_auto_warehouse_on_scan' => true]);

        $first = $this->scanService->scan(
            $header,
            'AF-81|AUTO-DIFF-QTY|20',
            $this->operator->id,
        );
        $firstScan = JoinFabricScan::query()->findOrFail($first['item']['scan_id']);
        $firstRollId = $firstScan->warehouse_fabric_id;
        $this->assertNotNull($firstRollId);

        $this->scanService->cancel($firstScan, $this->operator->id);

        $second = $this->scanService->scan(
            $header,
            'AF-81|AUTO-DIFF-QTY|30',
            $this->operator->id,
        );
        $secondScan = JoinFabricScan::query()->findOrFail($second['item']['scan_id']);

        $this->assertNotSame($firstScan->getKey(), $secondScan->getKey());
        $this->assertSame(30.0, (float) $secondScan->qty_fabric);
        $this->assertDatabaseHas('warehouse_fabrics', [
            'id' => $secondScan->warehouse_fabric_id,
            'lot_production' => 'AUTO-DIFF-QTY',
            'qty_remaining' => '0.00',
        ]);
    }

    public function test_canceled_label_can_be_scanned_again_without_missing_finish_good_anomaly(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 2);
        $roll = $this->createWarehouseRoll('LOT-A', 50, now());
        $barcode = 'AF-81|LOT-A|20';

        $firstResult = $this->scanService->scan($header, $barcode, $this->operator->id);
        $firstScan = JoinFabricScan::query()->findOrFail($firstResult['item']['scan_id']);
        $this->scanService->cancel($firstScan, $this->operator->id);

        $duplicateCheck = $this->repairScanService()->check($header, $barcode);
        $this->assertFalse($duplicateCheck['duplicate']);

        $secondResult = $this->scanService->scan($header, $barcode, $this->operator->id);
        $secondScan = JoinFabricScan::query()->findOrFail($secondResult['item']['scan_id']);

        $this->assertNotSame($firstScan->getKey(), $secondScan->getKey());
        $this->assertSame(1, JoinFabricScan::query()->whereNull('canceled_at')->count());
        $this->assertSame('30.00', $roll->fresh()->qty_remaining);
        $this->assertNotNull(WarehouseFinishGood::query()
            ->where('join_fabric_id', $secondScan->getKey())
            ->first());
    }

    public function test_restored_finish_good_scan_can_be_canceled_again(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-81', 1);
        $roll = $this->createWarehouseRoll('LOT-A', 50, now());
        $result = $this->scanService->scan($header, 'AF-81|LOT-A|40', $this->operator->id);
        $scan = JoinFabricScan::query()->findOrFail($result['item']['scan_id']);
        $finishGood = WarehouseFinishGood::query()
            ->where('join_fabric_id', $scan->getKey())
            ->firstOrFail();

        $this->scanService->cancel($scan, $this->operator->id);
        $scan->refresh()->forceFill([
            'slot_no' => 1,
            'canceled_slot_no' => null,
            'canceled_at' => null,
            'canceled_by' => null,
        ])->save();
        app(WarehouseFabricStockService::class)->consumeFromRoll(
            $roll->fresh(),
            40,
            $scan,
            $this->operator->id,
        );
        $finishGood = WarehouseFinishGood::withTrashed()->findOrFail($finishGood->getKey());
        $finishGood->restore();
        $finishGood->qty_remaining = 40;
        $finishGood->save();
        FinishGoodMovement::query()->create([
            'finish_good_id' => $finishGood->getKey(),
            'type' => FinishGoodMovement::TYPE_RESTORATION,
            'qty' => 40,
            'qty_before' => 0,
            'qty_after' => 40,
            'user_id' => $this->operator->id,
            'notes' => 'Pemulihan scan Join Fabric.',
            'created_at' => now(),
        ]);

        $this->scanService->cancel($scan->fresh(), $this->operator->id);

        $this->assertNotNull($scan->fresh()->canceled_at);
        $this->assertNotNull($finishGood->fresh()->deleted_at);
        $this->assertSame(50.0, (float) $roll->fresh()->qty_remaining);
        $this->assertSame(0, $product->fresh()->fabric_actual_roll);
        $this->assertSame(0.0, $product->fresh()->fabric_actual_meter);
        $this->assertSame(2, FinishGoodMovement::query()
            ->where('finish_good_id', $finishGood->getKey())
            ->where('type', FinishGoodMovement::TYPE_VOID)
            ->count());
    }

    public function test_scan_can_be_recorded_without_a_warehouse_roll_when_configured(): void
    {
        config(['warehouse.allow_auto_warehouse_on_scan' => false]);
        config(['warehouse.join_fabric_require_receiving' => false]);
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 1);

        $result = $this->scanService->scan($header, 'AF-81|LOT-EXTERNAL|12,5', $this->operator->id);

        $this->assertNull($result['item']['warehouse_fabric_id']);
        $this->assertSame(1, $result['item']['product_actual_roll']);
        $this->assertSame(12.5, $result['item']['product_actual_meter']);
        $this->assertDatabaseCount('warehouse_fabric_movements', 0);
    }

    public function test_old_schedule_qr_resolves_to_the_latest_revision(): void
    {
        $oldHeader = $this->createSchedule('prod-old', 0);
        $latestHeader = $this->createSchedule('prod-new', 1);

        $this->assertSame(
            $latestHeader->id,
            (new JoinFabricScheduleResolver)->resolve($oldHeader->prod_id)->id,
        );
        $this->assertSame(
            $latestHeader->id,
            (new JoinFabricScheduleResolver)->resolveByIdentity(
                $latestHeader->schedule_date->toDateString(),
                $latestHeader->shift,
            )->id,
        );
    }

    public function test_revision_race_returns_a_refreshable_schedule_error(): void
    {
        $oldHeader = $this->createSchedule('prod-old', 0);
        $this->createSchedule('prod-new', 1);

        try {
            (new JoinFabricScheduleResolver)->assertLatestForUpdate($oldHeader);
            $this->fail('A stale schedule revision should be rejected before applying the operation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('schedule_stale', $exception->errors());
        }
    }

    public function test_schedule_row_with_active_fabric_scan_cannot_be_deleted(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('LOT-A', 50, now());
        $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);
        $scheduleService = new SchProdScheduleService(
            app(SchJoinWipSyncService::class),
            app(SchProdTimeCalculator::class),
        );

        $this->assertValidationFailure(
            fn () => $scheduleService->deleteRow($product),
            'Item ID AF-81 sudah punya riwayat',
        );
        $this->assertDatabaseHas('sch_prods', ['id' => $product->id]);
    }

    public function test_schedule_row_with_canceled_fabric_scan_remains_protected_for_audit(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('LOT-A', 50, now());
        $scan = $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);
        $this->scanService->cancel(
            JoinFabricScan::query()->findOrFail($scan['item']['scan_id']),
            $this->operator->id,
        );
        $scheduleService = new SchProdScheduleService(
            app(SchJoinWipSyncService::class),
            app(SchProdTimeCalculator::class),
        );

        $this->assertValidationFailure(
            fn () => $scheduleService->deleteRow($product),
            'Item ID AF-81 sudah punya riwayat',
        );
        $this->assertSame(1, JoinFabricScan::query()->where('sch_prod_id', $product->id)->whereNotNull('canceled_at')->count());
    }

    public function test_permanent_delete_detaches_canceled_repair_from_archive_headers(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 1);

        JoinFabricScan::query()->create([
            'sch_prod_id' => null,
            'scan_type' => 'repair',
            'repair_header_id' => $header->id,
            'remark' => 'repair',
            'repair_qty' => 5,
            'repair_seq' => 1,
            'slot_no' => null,
            'id_barang' => 'AF-81',
            'lot_fabric' => 'LOT-A',
            'qty_fabric' => 5,
            'scanned_at' => now(),
            'barcode' => 'AF-81|LOT-A|5',
            'canceled_at' => now(),
        ]);

        $scheduleService = new SchProdScheduleService(
            app(SchJoinWipSyncService::class),
            app(SchProdTimeCalculator::class),
        );
        $scheduleService->archiveSchedule($header->prod_id);

        $this->assertTrue($scheduleService->canPermanentlyDeleteSchedule($header));
        $scheduleService->permanentlyDeleteSchedule($header->prod_id);

        $this->assertDatabaseMissing('sch_prod_headers', ['id' => $header->id]);
        $this->assertDatabaseHas('join_fabric_scans', [
            'repair_header_id' => null,
        ]);
    }

    public function test_archived_schedule_reports_active_fabric_scan_as_delete_blocker(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('LOT-A', 50, now());
        $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);

        $scheduleService = new SchProdScheduleService(
            app(SchJoinWipSyncService::class),
            app(SchProdTimeCalculator::class),
        );
        $scheduleService->archiveSchedule($header->prod_id);

        $this->assertFalse($scheduleService->canPermanentlyDeleteSchedule($header));
        $reason = $scheduleService->permanentDeleteBlockReason($header);
        $this->assertStringContainsString('scan kain aktif', (string) $reason);
        $this->assertDatabaseHas('sch_prods', ['id' => $product->id]);
    }

    public function test_archived_schedule_can_be_permanently_deleted_after_fabric_scan_is_canceled(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('LOT-A', 50, now());
        $scan = $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);
        $this->scanService->cancel(
            JoinFabricScan::query()->findOrFail($scan['item']['scan_id']),
            $this->operator->id,
        );

        $scheduleService = new SchProdScheduleService(
            app(SchJoinWipSyncService::class),
            app(SchProdTimeCalculator::class),
        );
        $scheduleService->archiveSchedule($header->prod_id);

        $this->assertTrue($scheduleService->canPermanentlyDeleteSchedule($header));
        $scheduleService->permanentlyDeleteSchedule($header->prod_id);

        $this->assertDatabaseMissing('sch_prod_headers', ['prod_id' => $header->prod_id]);
        $this->assertDatabaseMissing('sch_prods', ['id' => $product->id]);
        $this->assertSame(
            0,
            JoinFabricScan::query()
                ->where('sch_prod_id', $product->id)
                ->whereNull('canceled_at')
                ->count(),
        );
    }

    public function test_schedule_revision_keeps_scan_history_and_archived_schedule_resolvable(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('LOT-A', 50, now());
        $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);
        $scheduleService = new SchProdScheduleService(
            app(SchJoinWipSyncService::class),
            app(SchProdTimeCalculator::class),
        );

        $revision = $scheduleService->revise($header, [
            'schedule_date' => $header->schedule_date->toDateString(),
            'shift' => $header->shift,
            'items' => [[
                'id_barang' => 'AF-81',
                'product_uid' => $product->product_uid,
                'meter' => 20,
                'total_meter' => 20,
                'roll' => 1,
                'total_roll' => 1,
                'fabric_code' => 'FAB-01',
                'fabric' => 'Fabric One',
                'color' => 'NAVY',
                'confirm_history_change' => true,
            ]],
        ], $this->operator->id);
        $this->assertSame($product->product_uid, $revision->products->firstOrFail()->product_uid);
        $this->assertDatabaseHas('join_fabric_scans', [
            'product_uid' => $product->product_uid,
            'id_barang' => 'AF-81',
        ]);
        $scheduleService->archiveSchedule($header->prod_id);
        $this->assertNotNull($revision->fresh()->archived_at);
        $this->assertDatabaseHas('sch_prods', ['id' => $product->id]);
        $this->assertDatabaseHas('join_fabric_scans', [
            'product_uid' => $product->product_uid,
            'id_barang' => 'AF-81',
            'canceled_at' => null,
        ]);
        $resolvedHeader = app(\App\Services\JoinFabricScheduleResolver::class)->resolve($header->prod_id);
        $this->assertSame($revision->prod_id, $resolvedHeader->prod_id);
    }

    public function test_canceled_slot_can_be_reused(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('LOT-A', 50, now());

        $firstScan = $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);
        $this->scanService->cancel(
            JoinFabricScan::query()->findOrFail($firstScan['item']['scan_id']),
            $this->operator->id,
        );
        $this->createWarehouseRoll('LOT-B', 50, now()->addMinute());
        $replacement = $this->scanService->scan($header, 'AF-81|LOT-B|20', $this->operator->id);

        $this->assertNotSame($firstScan['item']['scan_id'], $replacement['item']['scan_id']);
        $this->assertSame(1, $replacement['item']['slot_no']);
        $this->assertDatabaseCount('warehouse_fabric_movements', 3);
    }

    public function test_join_fabric_receipt_creates_one_fg_with_schedule_snapshot_and_receipt_movement(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-81', 2);
        $product->update([
            'no_setting' => 'SET-13',
            'customer' => 'Snapshot Customer',
            'fabric' => 'Snapshot Fabric',
            'color' => 'NAVY',
            'ft' => '1,3 / 3,0',
            'foam_code' => 'FOAM-01',
            'size_foam' => '1200 x 3',
            'tricot' => 'TR-1',
            'wip_code' => 'WIP-01',
        ]);
        $this->createWarehouseRoll('FG-LOT', 25, now());

        $result = $this->scanService->scan($header, 'AF-81|FG-LOT|12.5', $this->operator->id);
        $scan = JoinFabricScan::query()->findOrFail($result['item']['scan_id']);
        $finishGood = app(FinishGoodService::class)->receiveFromJoinFabric($scan);

        $this->assertNotNull($finishGood);
        $this->assertSame('12.50', $finishGood->qty_initial);
        $this->assertSame('12.50', $finishGood->qty_remaining);
        $this->assertSame('regular', $finishGood->source_type);
        $this->assertSame('Snapshot Customer', $finishGood->customer);
        $this->assertSame('Snapshot Fabric', $finishGood->fabric);
        $this->assertSame('1,3 / 3,0', $finishGood->ft);
        $this->assertSame('1200 x 3', $finishGood->size_foam);
        $this->assertSame('FG-261027-0001', $finishGood->fg_code);
        $this->assertSame(1, WarehouseFinishGood::query()->where('join_fabric_id', $scan->id)->count());
        $this->assertDatabaseCount('finish_good_movements', 1);
        $this->assertDatabaseHas('finish_good_movements', [
            'finish_good_id' => $finishGood->id,
            'type' => FinishGoodMovement::TYPE_RECEIPT,
            'qty' => 12.5,
            'qty_before' => 0,
            'qty_after' => 12.5,
        ]);
    }

    public function test_trial_manual_usage_creates_trial_finish_good(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-TRIAL', 1);
        $product->update(['production_type' => 'trial', 'no_setting' => 'TRIAL']);
        $manualService = new JoinFabricManualUsageService(
            new JoinFabricScheduleResolver,
            new JoinFabricSlotBuilder,
            new SchProdHistoryService,
        );

        $result = $manualService->create(
            $header,
            (string) $product->product_uid,
            'TRIAL-LOT',
            7.25,
            'Trial manual',
            $this->operator->id,
        );
        $scanId = $result['item']['manual_entries'][0]['id'];
        $finishGood = WarehouseFinishGood::query()->where('join_fabric_id', $scanId)->firstOrFail();

        $this->assertSame('trial', $finishGood->source_type);
        $this->assertSame('7.25', $finishGood->qty_initial);
        $this->assertDatabaseHas('finish_good_movements', [
            'finish_good_id' => $finishGood->id,
            'type' => FinishGoodMovement::TYPE_RECEIPT,
        ]);
    }

    public function test_partial_shipment_reduces_remaining_and_hold_roll_is_rejected(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 2);
        $this->createWarehouseRoll('FG-LOT', 25, now());
        $result = $this->scanService->scan($header, 'AF-81|FG-LOT|12.5', $this->operator->id);
        $finishGood = WarehouseFinishGood::query()->where('join_fabric_id', $result['item']['scan_id'])->firstOrFail();
        $service = app(FinishGoodService::class);
        $service->ship([['finish_good_id' => $finishGood->id, 'qty' => 5.25]], 'DO-001', 'Customer', '2026-10-27', $this->operator->id);

        $this->assertSame('7.25', $finishGood->fresh()->qty_remaining);
        $this->assertDatabaseHas('finish_good_movements', [
            'finish_good_id' => $finishGood->id,
            'type' => FinishGoodMovement::TYPE_SHIPMENT,
            'qty' => -5.25,
            'reference_no' => 'DO-001',
            'customer' => 'Customer',
        ]);

        $service->changeQuality($finishGood->fresh(), WarehouseFinishGood::QUALITY_HOLD, 'Tahan QC', $this->operator->id);
        $this->assertValidationFailure(
            fn () => $service->ship(
                [['finish_good_id' => $finishGood->id, 'qty' => 1]],
                'DO-002',
                'Customer',
                '2026-10-27',
                $this->operator->id,
            ),
            'kualitasnya HOLD',
        );
    }

    public function test_join_fabric_cancellation_ignores_already_voided_repair_movement(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('FG-LOT', 25, now());
        $result = $this->scanService->scan($header, 'AF-81|FG-LOT|12.5', $this->operator->id);
        $scan = JoinFabricScan::query()->findOrFail($result['item']['scan_id']);
        $finishGood = WarehouseFinishGood::query()->where('join_fabric_id', $scan->id)->firstOrFail();

        FinishGoodMovement::query()->create([
            'finish_good_id' => $finishGood->id,
            'type' => FinishGoodMovement::TYPE_REPAIR,
            'qty' => 2,
            'qty_before' => 12.5,
            'qty_after' => 12.5,
            'voided_at' => now(),
        ]);

        $this->scanService->cancel($scan, $this->operator->id);

        $this->assertNotNull($scan->fresh()->canceled_at);
        $this->assertSoftDeleted('warehouse_finish_goods', ['id' => $finishGood->id]);
    }

    public function test_join_fabric_cancellation_is_rejected_after_finish_good_shipment(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('FG-LOT', 25, now());
        $result = $this->scanService->scan($header, 'AF-81|FG-LOT|12.5', $this->operator->id);
        $scan = JoinFabricScan::query()->findOrFail($result['item']['scan_id']);
        $finishGood = WarehouseFinishGood::query()->where('join_fabric_id', $scan->id)->firstOrFail();
        app(FinishGoodService::class)->ship(
            [['finish_good_id' => $finishGood->id, 'qty' => 2]],
            'DO-003',
            'Customer',
            '2026-10-27',
            $this->operator->id,
        );

        $this->assertValidationFailure(
            fn () => $this->scanService->cancel($scan, $this->operator->id),
            'movement stok yang tidak dapat dibatalkan',
        );
        $this->assertNull($scan->fresh()->canceled_at);
        $this->assertDatabaseHas('warehouse_finish_goods', [
            'id' => $finishGood->id,
            'deleted_at' => null,
        ]);
    }

    public function test_finish_good_summary_totals_match_receipt_and_shipment_movements(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('FG-LOT', 25, now());
        $result = $this->scanService->scan($header, 'AF-81|FG-LOT|12.5', $this->operator->id);
        $finishGood = WarehouseFinishGood::query()->where('join_fabric_id', $result['item']['scan_id'])->firstOrFail();
        app(FinishGoodService::class)->ship(
            [['finish_good_id' => $finishGood->id, 'qty' => 3]],
            'DO-004',
            'Customer',
            '2026-10-27',
            $this->operator->id,
        );
        $summary = app(FinishGoodSummaryData::class)->build([]);

        $this->assertSame(1, $summary['cards']['incoming_rolls']);
        $this->assertSame(12.5, $summary['cards']['incoming_qty']);
        $this->assertSame(1, $summary['cards']['outgoing_rolls']);
        $this->assertSame(3.0, $summary['cards']['outgoing_qty']);
        $this->assertSame(9.5, $summary['cards']['available_qty']);
    }

    private function createSchedule(string $prodId = 'prod-join-fabric-r0', int $revision = 0): SchProdHeader
    {
        return SchProdHeader::query()->create([
            'prod_id' => $prodId,
            'schedule_date' => '2026-10-27',
            'shift' => 'Shift 1',
            'revisi' => $revision,
        ]);
    }

    private function repairScanService(): JoinFabricRepairScanService
    {
        return new JoinFabricRepairScanService(
            new JoinFabricSlotBuilder,
            $this->scanService,
            new JoinFabricScheduleResolver,
        );
    }

    private function createUrgentItem(string $itemId): ItemMaster
    {
        return ItemMaster::query()->create([
            'id_barang' => $itemId,
            'customer' => 'Urgent Customer',
            'model' => 'Urgent Model',
            'fabric_code' => 'FAB-01',
            'fabric' => 'Fabric One',
            'color' => 'NAVY',
            'ft' => '1.3',
            'foam' => 'ULQ-GR',
            'backing' => 'HT-75',
            'qty_roll' => 20,
            'speed' => 60,
        ]);
    }

    private function createProduct(
        SchProdHeader $header,
        string $itemId,
        int $rolls,
        int $sequence = 1,
    ): SchProd {
        ItemMaster::query()->firstOrCreate(['id_barang' => $itemId], [
            'customer' => 'Customer',
            'fabric_code' => 'FAB-01',
            'fabric' => 'Fabric One',
            'color' => 'NAVY',
            'backing' => 'HT-75',
            'qty_roll' => 20,
        ]);

        return SchProd::query()->create([
            'schprod_id' => $header->prod_id,
            'product_uid' => (string) Str::uuid(),
            'no_urut' => $sequence,
            'row_type' => 'product',
            'id_barang' => $itemId,
            'customer' => 'Customer',
            'fabric_code' => 'FAB-01',
            'fabric' => 'Fabric One',
            'color' => 'NAVY',
            'roll' => $rolls,
        ]);
    }

    private function createWarehouseRoll(string $lot, float $qty, DateTimeInterface $receivedAt): WarehouseFabric
    {
        return WarehouseFabric::query()->create([
            'fabric_code' => 'FAB-01',
            'fabric' => 'Fabric One',
            'color' => 'NAVY',
            'lot_production' => $lot,
            'roll_no' => '01',
            'qty' => $qty,
            'qty_remaining' => $qty,
            'received_at' => $receivedAt,
        ]);
    }

    private function assertValidationFailure(callable $callback, string $expectedMessage): void
    {
        try {
            $callback();
            $this->fail("Expected validation message containing: {$expectedMessage}");
        } catch (ValidationException $exception) {
            $messages = collect($exception->errors())->flatten()->implode(' ');
            $this->assertStringContainsString($expectedMessage, $messages);
        }
    }
}
