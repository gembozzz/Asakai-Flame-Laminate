<?php

namespace Tests\Feature;

use App\Exports\SchProdExport;
use App\Http\Controllers\SchJoinWipController;
use App\Http\Controllers\SchProdController;
use App\Http\Requests\SchProdScheduleRequest;
use App\Models\ItemMaster;
use App\Models\SchJoinWip;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Services\ItemMasterColumnFilter;
use App\Services\SchJoinWipPresentationService;
use App\Services\SchJoinWipStockAvailabilityService;
use App\Services\SchJoinWipSyncService;
use App\Services\JoinFabricScheduleResolver;
use App\Services\SchProdDisplayService;
use App\Services\SchProdHistoryService;
use App\Services\SchProdPrintFormatter;
use App\Services\SchProdScheduleService;
use App\Services\SchProdTimeCalculator;
use App\Services\ScheduleModeSettingService;
use App\Support\PdfReport;
use App\Support\ScheduleCode;
use App\Support\ScheduleQrCode;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use Tests\TestCase;

class SchJoinWipScheduleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['sch_prod.mode' => 'two-shift']);
        URL::forceRootUrl('http://localhost');

        Schema::create('item_masters', function (Blueprint $table): void {
            $table->string('id_barang')->primary();
            $table->string('id_setting')->nullable();
            $table->string('customer')->nullable();
            $table->string('model')->nullable();
            $table->string('fabric_code')->nullable();
            $table->string('fabric')->nullable();
            $table->string('color')->nullable();
            $table->string('foam')->nullable();
            $table->string('ft')->nullable();
            $table->string('backing')->nullable();
            $table->string('tricot_label')->nullable();
            $table->string('wip_code')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('foam_alt')->nullable();
            $table->string('foam_width')->nullable();
            $table->string('scrim_code')->nullable();
            $table->string('scrim_width')->nullable();
            $table->double('qty_roll')->nullable();
            $table->double('speed')->nullable();
            $table->timestamps();
        });
        Schema::create('warehouse_foams', function (Blueprint $table): void {
            $table->id();
            $table->string('foam_code');
            $table->string('size_foam')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
        });
        Schema::create('sch_prod_headers', function (Blueprint $table): void {
            $table->id();
            $table->string('prod_id')->unique();
            $table->date('schedule_date');
            $table->string('shift');
            $table->string('schedule_mode', 20)->nullable();
            $table->time('overtime_start')->nullable();
            $table->time('overtime_end')->nullable();
            $table->unsignedInteger('revisi')->default(0);
            $table->unsignedInteger('schedule_version')->default(0);
            $table->string('revision_reason', 1000)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('app_settings', function (Blueprint $table): void {
            $table->string('key', 100)->primary();
            $table->text('value');
            $table->timestamps();
        });

        Schema::create('sch_prods', function (Blueprint $table): void {
            $table->id();
            $table->string('schprod_id');
            $table->uuid('product_uid')->nullable()->index();
            $table->uuid('source_product_uid')->nullable();
            $table->unsignedSmallInteger('continuation_index')->default(0);
            $table->string('carryover_source_prod_id', 100)->nullable();
            $table->uuid('carryover_source_product_uid')->nullable();
            $table->unsignedInteger('carryover_source_planned_roll')->nullable();
            $table->unsignedInteger('carryover_source_actual_roll')->nullable();
            $table->double('carryover_source_planned_meter')->nullable();
            $table->double('carryover_source_actual_meter')->nullable();
            $table->boolean('carryover_meter_estimated')->default(false);
            $table->unsignedInteger('no_urut')->nullable();
            $table->string('row_type', 16)->default('product');
            $table->string('break_label', 32)->nullable();
            $table->time('start_time')->nullable();
            $table->time('finish_time')->nullable();
            $table->string('time_status', 32)->nullable();
            $table->string('production_type', 10)->default('regular');
            $table->unsignedSmallInteger('duration_minutes')->nullable();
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
            $table->double('meter')->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->double('actual_meter')->default(0);
            $table->unsignedInteger('actual_roll')->default(0);
            $table->unsignedInteger('fabric_actual_roll')->default(0);
            $table->double('fabric_actual_meter')->default(0);
            $table->boolean('is_urgent')->default(false);
            $table->boolean('is_pending_urgent')->default(false);
            $table->text('urgent_note')->nullable();
            $table->unsignedBigInteger('urgent_created_by')->nullable();
            $table->timestamp('urgent_created_at')->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(
                ['schprod_id', 'carryover_source_product_uid'],
                'sch_prods_carryover_source_unique',
            );
        });

        Schema::create('sch_prod_segments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sch_prod_id')
                ->constrained('sch_prods')
                ->restrictOnDelete();
            $table->unsignedBigInteger('sch_prod_slice_id')->nullable();
            $table->unsignedInteger('seq');
            $table->string('segment_type', 16)->default('process');
            $table->time('start_time');
            $table->time('finish_time');
            $table->decimal('meter', 10, 2)->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->unsignedSmallInteger('preparation_minutes')->default(0);
            $table->unsignedSmallInteger('process_minutes')->default(0);
            $table->unsignedSmallInteger('duration_minutes')->default(0);
            $table->timestamps();
            $table->unique(['sch_prod_id', 'seq']);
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
            $table->decimal('meter', 12, 2)->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->unsignedInteger('preparation_minutes')->default(0);
            $table->time('start_time')->nullable();
            $table->time('finish_time')->nullable();
            $table->string('time_status', 32)->default('scheduled');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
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

        Schema::create('join_fabric_scans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_id');
            $table->uuid('product_uid')->nullable()->index();
            $table->json('product_snapshot')->nullable();
            $table->string('scan_type', 16)->default('regular');
            $table->unsignedBigInteger('repair_of_scan_id')->nullable();
            $table->string('repair_status', 16)->nullable();
            $table->string('repair_resolution', 20)->nullable();
            $table->string('repair_note')->nullable();
            $table->timestamp('repair_marked_at')->nullable();
            $table->unsignedBigInteger('repair_marked_by')->nullable();
            $table->unsignedBigInteger('repair_rescheduled_to')->nullable();
            $table->timestamp('repair_rescheduled_at')->nullable();
            $table->unsignedBigInteger('repair_rescheduled_by')->nullable();
            $table->date('repair_done_at')->nullable();
            $table->unsignedBigInteger('repair_done_by')->nullable();
            $table->unsignedBigInteger('repair_origin_id')->nullable();
            $table->string('id_barang')->nullable();
            $table->decimal('qty_fabric', 10, 2);
            $table->unsignedSmallInteger('slot_no')->nullable();
            $table->timestamp('scanned_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('sch_join_wips', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_id')->unique();
            $table->uuid('product_uid')->nullable()->index();
            $table->date('tanggal');
            $table->unsignedInteger('no_urut');
            $table->string('wip_code');
            $table->string('foam_code')->nullable();
            $table->string('foam_alt')->nullable();
            $table->string('type_foam')->nullable();
            $table->string('width')->nullable();
            $table->string('thickness')->nullable();
            $table->string('scrim')->nullable();
            $table->string('scrim_code')->nullable();
            $table->string('scrim_width')->nullable();
            $table->string('wip_ft')->nullable();
            $table->double('meter')->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->double('actual_meter')->default(0);
            $table->unsignedInteger('actual_roll')->default(0);
            $table->time('start_time')->nullable();
            $table->time('finish_time')->nullable();
            $table->string('shift')->nullable();
            $table->text('keterangan')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('join_wip_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_join_wip_id');
            $table->uuid('product_uid')->nullable()->index();
            $table->json('product_snapshot')->nullable();
            $table->string('wip_code');
            $table->decimal('actual_meter', 10, 2);
            $table->decimal('good_meter', 10, 2);
            $table->decimal('stock_shortage', 10, 2)->default(0);
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sch_prod_product_audits', function (Blueprint $table): void {
            $table->id();
            $table->uuid('product_uid')->index();
            $table->string('prod_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->json('old_values');
            $table->json('new_values');
            $table->timestamps();
        });

        Schema::create('sch_wip_headers', function (Blueprint $table): void {
            $table->string('wip_id')->primary();
            $table->date('schedule_date');
            $table->string('shift')->nullable();
            $table->unsignedInteger('revisi')->default(0);
            $table->timestamp('archived_at')->nullable();
        });
        Schema::create('sch_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('schwip_id');
            $table->string('wip_code')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('foam_alt')->nullable();
            $table->string('type_foam')->nullable();
            $table->string('width')->nullable();
            $table->string('thickness')->nullable();
            $table->string('scrim')->nullable();
            $table->string('scrim_code')->nullable();
            $table->string('scrim_width')->nullable();
            $table->string('wip_ft')->nullable();
        });

        Schema::create('warehouse_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('wip_code');
            $table->decimal('qty_remaining', 10, 2);
            $table->string('status');
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('warehouse_wips');
        Schema::dropIfExists('sch_prod_product_audits');
        Schema::dropIfExists('join_wip_entries');
        Schema::dropIfExists('sch_prod_segments');
        Schema::dropIfExists('join_fabric_scans');
        Schema::dropIfExists('sch_wips');
        Schema::dropIfExists('sch_wip_headers');
        Schema::dropIfExists('sch_join_wips');
        Schema::dropIfExists('sch_prods');
        Schema::dropIfExists('sch_prod_headers');
        Schema::dropIfExists('warehouse_foams');
        Schema::dropIfExists('item_masters');

        parent::tearDown();
    }

    public function test_item_master_lookup_includes_wip_code_and_schedule_creation_syncs_snapshot(): void
    {
        $this->createItemMaster();
        $lookup = app(SchProdController::class)->itemMaster('101');
        $this->assertSame('WIP-001', $lookup->getData(true)['wip_code']);
        $this->assertSame('FABRIC-CODE-1', $lookup->getData(true)['fabric_code']);

        $data = $this->scheduleData();
        $data['items'][0]['fabric_code'] = '  '.$lookup->getData(true)['fabric_code'].'  ';
        $header = app(SchProdScheduleService::class)->create($data, null);
        $production = SchProd::query()->firstOrFail();
        $joinWip = SchJoinWip::query()->firstOrFail();

        $this->assertSame(0, $header->revisi);
        $this->assertSame('Shift 1', $header->shift);
        $this->assertSame('PS1-261022-R0', $header->prod_id);
        $this->assertSame('FABRIC-CODE-1', $production->fabric_code);
        $this->assertSame($production->id, $joinWip->sch_prod_id);
        $this->assertSame('WIP-001', $joinWip->wip_code);
        $this->assertSame('1450', $joinWip->width);
        $this->assertSame('3.2', $joinWip->thickness);
        $this->assertEqualsWithDelta(124, $joinWip->meter, 0.000001);
        $this->assertSame(124, (int) $production->meter);
        $this->assertSame(2, $joinWip->roll);

        $revision = app(SchProdScheduleService::class)->create($data, null);
        $this->assertSame('PS1-261022-R1', $revision->prod_id);

        $shiftTwoData = $this->scheduleData();
        $shiftTwoData['shift'] = 'Shift 2';
        $shiftTwo = app(SchProdScheduleService::class)->create($shiftTwoData, null);
        $this->assertSame('PS2-261022-R0', $shiftTwo->prod_id);
    }

    public function test_production_schedule_shift_is_restricted_to_the_supported_values(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData();
        $data['shift'] = 'Shift 3';
        $validator = Validator::make($data, (new SchProdScheduleRequest)->rules());

        $this->assertTrue($validator->errors()->has('shift'));
    }

    public function test_trial_schedule_accepts_empty_preparation_segment(): void
    {
        $data = $this->scheduleData();
        $data['items'][0]['production_type'] = 'trial';
        $data['items'][0]['id_barang'] = 'TRIAL';
        $data['items'][0]['preparation_segments'] = [null];
        $data['items'][0]['process_minutes'] = 1;
        $rules = (new SchProdScheduleRequest)->rules();
        $rules['items.0.id_barang'] = ['nullable', 'string', 'max:255'];

        $validator = Validator::make($data, $rules);

        $this->assertFalse($validator->errors()->has('items.0.preparation_segments.0'));
        $this->assertTrue($validator->passes(), json_encode($validator->errors()->toArray()));
    }

    public function test_revision_allows_an_existing_unscheduled_trial_without_process_minutes(): void
    {
        $header = SchProdHeader::query()->create([
            'prod_id' => 'PS1-261022-R0',
            'schedule_date' => '2026-10-22',
            'shift' => 'Shift 1',
            'revisi' => 0,
        ]);
        $productUid = (string) Str::uuid();
        SchProd::query()->create([
            'schprod_id' => $header->prod_id,
            'product_uid' => $productUid,
            'row_type' => 'product',
            'production_type' => 'trial',
            'no_setting' => 'TRIAL',
            'duration_minutes' => null,
            'start_time' => null,
            'finish_time' => null,
        ]);

        $data = [
            'schedule_date' => '2026-10-22',
            'shift' => 'Shift 1',
            'base_revision' => 0,
            'base_schedule_version' => 0,
            'items' => [[
                'production_type' => 'trial',
                'product_uid' => $productUid,
                'id_barang' => 'TRIAL',
                'no_setting' => 'TRIAL',
                'meter' => 0,
                'speed' => null,
                'process_minutes' => 0,
            ]],
        ];
        $revisionRequest = SchProdScheduleRequest::create('/', 'PUT', $data);
        $revisionValidator = Validator::make($data, $revisionRequest->rules());

        $this->assertTrue(
            $revisionValidator->passes(),
            json_encode($revisionValidator->errors()->toArray()),
        );

        $newTrialRequest = SchProdScheduleRequest::create('/', 'POST', $data);
        $newTrialValidator = Validator::make($data, $newTrialRequest->rules());

        $this->assertFalse($newTrialValidator->passes());
        $this->assertTrue($newTrialValidator->errors()->has('items.0.process_minutes'));
    }

    public function test_revision_does_not_treat_the_trial_id_label_as_a_historical_detail_change(): void
    {
        $header = SchProdHeader::query()->create([
            'prod_id' => 'PS1-261022-R0',
            'schedule_date' => '2026-10-22',
            'shift' => 'Shift 1',
            'revisi' => 0,
        ]);
        $productUid = (string) Str::uuid();
        $product = SchProd::query()->create([
            'schprod_id' => $header->prod_id,
            'product_uid' => $productUid,
            'row_type' => 'product',
            'production_type' => 'trial',
            'id_barang' => null,
            'no_setting' => 'TRIAL',
            'customer' => 'Customer',
            'fabric' => 'Fabric',
            'color' => 'Black',
            'ft' => '5',
            'foam' => 'ULQ-GR',
            'size_foam' => '1530',
            'tricot' => 'HT-75',
            'duration_minutes' => null,
            'start_time' => null,
            'finish_time' => null,
        ]);
        DB::table('join_fabric_scans')->insert([
            'sch_prod_id' => $product->id,
            'product_uid' => $productUid,
            'id_barang' => null,
            'qty_fabric' => 4,
            'scanned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $revision = app(SchProdScheduleService::class)->revise($header, [
            'schedule_date' => '2026-10-22',
            'shift' => 'Shift 1',
            'base_revision' => 0,
            'base_schedule_version' => 0,
            'items' => [[
                'production_type' => 'trial',
                'product_uid' => $productUid,
                'id_barang' => 'TRIAL',
                'no_setting' => 'TRIAL',
                'customer' => 'Customer',
                'fabric' => 'Fabric',
                'color' => 'Black',
                'ft' => '5',
                'foam' => 'ULQ-GR',
                'size_foam' => '1530',
                'tricot' => 'HT-75',
                'meter' => 0,
                'total_meter' => 0,
                'roll' => 0,
                'total_roll' => 0,
                'qty_roll' => null,
                'speed' => null,
                'preparation_menit' => 0,
                'preparation_segments' => [0],
                'process_minutes' => 0,
                'no_urut' => 1,
            ]],
        ], null);

        $revisedTrial = $revision->products()->firstOrFail();
        $this->assertSame($productUid, $revisedTrial->product_uid);
        $this->assertNull($revisedTrial->id_barang);
        $this->assertDatabaseHas('join_fabric_scans', [
            'product_uid' => $productUid,
            'qty_fabric' => 4,
        ]);
    }

    public function test_item_master_picker_searches_server_side_and_orders_numeric_ids_naturally(): void
    {
        $this->createItemMaster('10');
        $this->createItemMaster('2');
        $this->createItemMaster('1');
        request()->merge([
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => 'WIP-001', 'regex' => 'false'],
            'order' => [['column' => 0, 'dir' => 'asc']],
            'columns' => [
                ['data' => 'id_barang', 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => 'customer', 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => 'model', 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => 'fabric_code', 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => 'fabric', 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => 'color', 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => 'wip_code', 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => null, 'name' => '', 'searchable' => 'false', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']],
            ],
        ]);

        $result = app(SchProdController::class)->itemMasterList(
            request(),
            app(ItemMasterColumnFilter::class),
        )->getData(true);

        $this->assertSame(3, $result['recordsTotal']);
        $this->assertSame(3, $result['recordsFiltered']);
        $this->assertSame(['1', '2', '10'], array_column($result['data'], 'id_barang'));
        $this->assertSame('WIP-001', $result['data'][0]['wip_code']);

        request()->merge([
            'search' => ['value' => '', 'regex' => 'false'],
            'filters' => ['id_barang' => ['2']],
        ]);
        $filtered = app(SchProdController::class)->itemMasterList(
            request(),
            app(ItemMasterColumnFilter::class),
        )->getData(true);
        $this->assertSame(1, $filtered['recordsFiltered']);
        $this->assertSame('2', $filtered['data'][0]['id_barang']);

        $optionsRequest = Request::create('/sch-prod/item-masters/filter-options', 'GET', [
            'column' => 'customer',
            'option_search' => 'Customer',
        ]);
        $options = app(SchProdController::class)->itemMasterFilterOptions(
            $optionsRequest,
            app(ItemMasterColumnFilter::class),
        )->getData(true);
        $this->assertSame('customer', $options['column']);
        $this->assertSame('Customer', $options['values'][0]['value']);
        $this->assertSame(
            'sch-prod.item-masters.filter-options',
            Route::getRoutes()->getByName('sch-prod.item-masters.filter-options')->getName(),
        );
    }

    public function test_backfill_command_updates_only_empty_schedule_snapshots(): void
    {
        $this->createItemMaster();
        app(SchProdScheduleService::class)->create($this->scheduleData(), null);

        $this->assertSame(0, Artisan::call('sch-prod:backfill-fabric-code'));
        $this->assertSame('FABRIC-CODE-1', SchProd::query()->firstOrFail()->fabric_code);

        ItemMaster::query()->where('id_barang', 101)->update(['fabric_code' => 'FABRIC-CODE-2']);
        $this->assertSame(0, Artisan::call('sch-prod:backfill-fabric-code'));
        $this->assertSame('FABRIC-CODE-1', SchProd::query()->firstOrFail()->fabric_code);
    }

    public function test_schedule_validation_and_storage_accept_varchar_item_master_ids(): void
    {
        $this->createItemMaster('AF-101');
        $data = $this->scheduleData();
        $data['items'][0]['id_barang'] = 'AF-101';
        $data['items'][0]['production_type'] = 'regular';

        $rules = (new SchProdScheduleRequest)->rules();
        $rules['items.0.id_barang'] = ['required', 'string', 'exists:item_masters,id_barang'];
        $validated = Validator::make($data, $rules)->validate();
        app(SchProdScheduleService::class)->create($validated, null);

        $this->assertSame('AF-101', SchProd::query()->firstOrFail()->id_barang);
    }

    public function test_trial_rows_calculate_times_from_manual_preparation_and_process(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData();
        $data['items'] = [
            [
                'id_barang' => 101,
                'meter' => 10,
                'roll' => 1,
                'speed' => 1,
                'preparation_menit' => 0,
                'wip_code' => 'WIP-001',
            ],
            [
                'production_type' => 'trial',
                'id_barang' => 'TRIAL',
                'no_setting' => 'TRIAL-TEST',
                'start_time' => '08:36',
                'preparation_menit' => 6,
                'process_minutes' => 15,
                'meter' => null,
                'roll' => null,
                'wip_code' => 'WIP-TRIAL',
            ],
            [
                'id_barang' => 101,
                'meter' => 10,
                'roll' => 1,
                'speed' => 1,
                'preparation_menit' => 0,
                'wip_code' => 'WIP-001',
            ],
        ];

        $header = app(SchProdScheduleService::class)->create($data, null);
        $products = $header->products()->orderBy('no_urut')->get();
        $trial = $products[1];

        $this->assertSame('trial', $trial->production_type);
        $this->assertNull($trial->id_barang);
        $this->assertSame('08:36', substr((string) $trial->start_time, 0, 5));
        $this->assertSame('08:57', substr((string) $trial->finish_time, 0, 5));
        $this->assertSame(21, $trial->duration_minutes);
        $this->assertSame(6, $trial->preparation_menit);
        $this->assertGreaterThanOrEqual('08:57', substr((string) $products[2]->start_time, 0, 5));
        $this->assertSame(2, SchJoinWip::query()->count());
        $this->assertSame(2, DB::table('sch_prod_slices')->count());
        $this->assertSame(0, SchJoinWip::query()->where('wip_code', 'WIP-TRIAL')->count());
    }

    public function test_regular_row_without_setting_number_uses_manual_preparation_and_process(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData();
        $data['items'][0] = [
            ...$data['items'][0],
            'no_setting' => '',
            'meter' => null,
            'speed' => null,
            'preparation_menit' => 7,
            'process_minutes' => 18,
        ];

        $header = app(SchProdScheduleService::class)->create($data, null);
        $product = $header->products()->where('row_type', 'product')->firstOrFail();

        $this->assertSame('07:55', substr((string) $product->finish_time, 0, 5));
        $this->assertSame(7, $product->preparation_menit);
        $this->assertSame(25, $product->duration_minutes);
        $this->assertSame(18, $product->segments->sum('process_minutes'));
    }

    public function test_regular_with_setting_and_incomplete_inputs_uses_manual_process(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData();
        $data['items'][0] = [
            ...$data['items'][0],
            'production_type' => 'regular',
            'id_barang' => (string) $data['items'][0]['id_barang'],
            'no_setting' => 'SET-001',
            'qty_roll' => null,
            'meter' => null,
            'speed' => null,
            'preparation_menit' => 7,
            'process_minutes' => 18,
        ];
        $request = SchProdScheduleRequest::create('/', 'POST', $data);
        $validator = Validator::make($request->all(), $request->rules());
        $this->assertTrue($validator->passes(), json_encode($validator->errors()->toArray()));

        $header = app(SchProdScheduleService::class)->create($data, null);
        $product = $header->products()->where('row_type', 'product')->firstOrFail();

        $this->assertSame('07:55', substr((string) $product->finish_time, 0, 5));
        $this->assertSame(7, $product->preparation_menit);
        $this->assertSame(25, $product->duration_minutes);
        $this->assertSame(18, $product->segments->sum('process_minutes'));
    }

    public function test_schedule_revision_preserves_trial_type_uid_and_manual_times(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData();
        $data['items'] = [
            [
                'id_barang' => 101,
                'meter' => 10,
                'roll' => 1,
                'speed' => 1,
                'preparation_menit' => 0,
            ],
            [
                'production_type' => 'trial',
                'id_barang' => 'TRIAL',
                'no_setting' => 'TRIAL-TEST',
                'start_time' => '08:36',
                'preparation_menit' => 6,
                'process_minutes' => 15,
            ],
        ];
        $source = app(SchProdScheduleService::class)->create($data, null);
        $trial = $source->products()->where('production_type', 'trial')->firstOrFail();
        $items = $source->products->map(fn (SchProd $product): array => [
            'production_type' => $product->production_type,
            'product_uid' => $product->product_uid,
            'id_barang' => $product->production_type === 'trial' ? 'TRIAL' : $product->id_barang,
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
            'roll' => $product->roll,
            'preparation_menit' => $product->preparation_menit,
            'process_minutes' => $product->duration_minutes !== null
                ? max(0, (int) $product->duration_minutes - (int) $product->preparation_menit)
                : $product->segments->sum('process_minutes'),
            'start_time' => $product->production_type === 'trial' ? substr((string) $product->start_time, 0, 5) : null,
            'duration_minutes' => $product->duration_minutes,
            'remark' => $product->remark,
        ])->all();

        $revision = app(SchProdScheduleService::class)->revise($source, [
            'schedule_date' => $source->schedule_date->toDateString(),
            'shift' => $source->shift,
            'base_revision' => $source->revisi,
            'base_schedule_version' => $source->schedule_version,
            'items' => $items,
        ], null);
        $revisedTrial = $revision->products()->where('production_type', 'trial')->firstOrFail();

        $this->assertSame($trial->product_uid, $revisedTrial->product_uid);
        $this->assertSame('08:36', substr((string) $revisedTrial->start_time, 0, 5));
        $this->assertSame('08:57', substr((string) $revisedTrial->finish_time, 0, 5));
        $this->assertSame(0, SchJoinWip::query()->whereHas('productionRow', fn ($query) => $query
            ->where('schprod_id', $revision->prod_id)
            ->where('production_type', 'trial'))->count());
    }

    public function test_revision_snapshot_returns_full_schedule_and_changes_from_previous_revision(): void
    {
        $previousHeader = SchProdHeader::query()->create([
            'prod_id' => 'PS1-261022-R0',
            'schedule_date' => '2026-10-22',
            'shift' => 'Shift 1',
            'revisi' => 0,
        ]);
        $productUid = (string) Str::uuid();
        SchProd::query()->create([
            'schprod_id' => $previousHeader->prod_id,
            'product_uid' => $productUid,
            'no_urut' => 1,
            'row_type' => 'product',
            'production_type' => 'regular',
            'id_barang' => '101',
            'customer' => 'Customer',
            'fabric' => 'Fabric A',
            'color' => 'Black',
            'ft' => '5',
            'foam' => 'ULQ-GR',
            'start_time' => '08:00',
            'finish_time' => '08:30',
            'meter' => 100,
            'roll' => 2,
        ]);
        $currentHeader = SchProdHeader::query()->create([
            'prod_id' => 'PS1-261022-R1',
            'schedule_date' => '2026-10-22',
            'shift' => 'Shift 1',
            'revisi' => 1,
            'revision_reason' => 'Update fabric dan waktu',
        ]);
        SchProd::query()->create([
            'schprod_id' => $currentHeader->prod_id,
            'product_uid' => $productUid,
            'no_urut' => 1,
            'row_type' => 'product',
            'production_type' => 'regular',
            'id_barang' => '101',
            'customer' => 'Customer',
            'fabric' => 'Fabric B',
            'color' => 'Black',
            'ft' => '5',
            'foam' => 'ULQ-GR',
            'start_time' => '08:10',
            'finish_time' => '08:40',
            'meter' => 120,
            'roll' => 2,
        ]);

        $response = app(SchProdController::class)->revisionSnapshot($currentHeader->prod_id);
        $payload = $response->getData(true);

        $this->assertSame('PS1-261022-R1', $payload['schedule']['prod_id']);
        $this->assertSame('Fabric B', $payload['rows'][0]['fabric']);
        $this->assertSame('08:10', $payload['rows'][0]['start_time']);
        $this->assertCount(1, $payload['changes']);
        $this->assertSame('updated', $payload['changes'][0]['type']);
        $changedFields = collect($payload['changes'][0]['fields'])->pluck('field')->all();
        $this->assertContains('fabric', $changedFields);
        $this->assertContains('start_time', $changedFields);
        $this->assertContains('meter', $changedFields);

        $history = app(\App\Services\SchProdRevisionHistoryService::class)->forHeader($currentHeader);
        $this->assertSame(
            ['PS1-261022-R0', 'PS1-261022-R1'],
            array_column($history, 'prod_id'),
        );
    }

    public function test_trial_time_calculation_sums_manual_preparation_and_process_and_rejects_overlap(): void
    {
        $calculator = app(SchProdTimeCalculator::class);
        $manualTrial = $calculator->calculate([[
            'production_type' => 'trial',
            'start_time' => '08:36',
            'preparation_menit' => 6,
            'process_minutes' => 15,
        ]])['products'][0];

        $this->assertSame('08:36', $manualTrial['start_time']);
        $this->assertSame('08:57', $manualTrial['finish_time']);
        $this->assertSame(6, $manualTrial['preparation_minutes']);
        $this->assertSame(15, $manualTrial['process_minutes']);
        $this->assertSame(21, $manualTrial['duration_minutes']);

        try {
            $calculator->calculate([[
                'production_type' => 'trial',
                'start_time' => '09:00',
            ]]);
            $this->fail('A Trial without a manual process duration must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items.0.process_minutes', $exception->errors());
        }

        try {
            $calculator->calculate([
                ['production_type' => 'trial', 'start_time' => '09:00', 'process_minutes' => 30],
                ['production_type' => 'trial', 'start_time' => '09:29', 'process_minutes' => 11],
            ]);
            $this->fail('Overlapping Trial rows must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items.1.start_time', $exception->errors());
        }
    }

    public function test_schedule_request_rejects_client_supplied_segments(): void
    {
        $data = $this->scheduleData();
        $data['items'][0]['segments'] = [[
            'start_time' => '00:00',
            'finish_time' => '00:01',
            'meter' => 99999,
            'roll' => 999,
        ]];

        $validator = Validator::make($data, (new SchProdScheduleRequest)->rules());

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('items.0.segments', $validator->errors()->toArray());
    }

    public function test_schedule_request_accepts_compact_json_item_payload(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData();
        $data['items'][0]['id_barang'] = '101';
        $data['_items_payload'] = json_encode($data['items'], JSON_THROW_ON_ERROR);
        unset($data['items']);

        $request = SchProdScheduleRequest::create('/', 'POST', $data);
        $request->setContainer(app());
        $request->setRedirector(app('redirect'));
        $request->validateResolved();

        $this->assertSame('101', (string) $request->validated()['items'][0]['id_barang']);
    }

    public function test_schedule_request_converts_empty_compact_trial_values_to_null(): void
    {
        $data = $this->scheduleData();
        $data['items'][0] = [
            'production_type' => 'trial',
            'id_barang' => '',
            'no_setting' => 'TRIAL',
            'customer' => 'TS TECH',
            'qty_roll' => '',
            'speed' => '',
            'meter' => '10',
            'roll' => '1',
            'process_minutes' => '6',
        ];
        $data['_items_payload'] = json_encode($data['items'], JSON_THROW_ON_ERROR);
        unset($data['items']);

        $request = SchProdScheduleRequest::create('/', 'POST', $data);
        $request->setContainer(app());
        $request->setRedirector(app('redirect'));
        $request->validateResolved();
        $item = $request->validated()['items'][0];

        $this->assertNull($item['id_barang']);
        $this->assertNull($item['qty_roll']);
        $this->assertNull($item['speed']);

        $header = app(SchProdScheduleService::class)->create($request->validated(), null);
        $savedItem = $header->products->firstOrFail();
        $this->assertNull($savedItem->qty_roll);
        $this->assertNull($savedItem->speed);
    }

    public function test_empty_wip_code_does_not_create_a_join_wip_row(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData();
        $data['items'][0]['wip_code'] = null;

        app(SchProdScheduleService::class)->create($data, null);

        $this->assertSame(0, SchJoinWip::query()->count());
    }

    public function test_latest_item_master_duplicate_is_used_for_join_wip_specification(): void
    {
        $this->createItemMaster();
        ItemMaster::query()->create([
            'id_barang' => 202,
            'wip_code' => 'WIP-001',
            'foam' => 'Latest Foam',
            'foam_code' => 'XYZ12316004.0',
            'foam_alt' => 'Latest Alt',
            'backing' => 'Latest Scrim',
            'scrim_code' => 'SCR-2',
            'scrim_width' => '1600',
            'ft' => 'FT-2',
        ]);

        app(SchProdScheduleService::class)->create($this->scheduleData(), null);

        $joinWip = SchJoinWip::query()->firstOrFail();
        $this->assertSame('XYZ12316004.0', $joinWip->foam_code);
        $this->assertSame('1600', $joinWip->width);
        $this->assertSame('4.0', $joinWip->thickness);
    }

    public function test_unmatched_wip_code_keeps_schedule_row_with_empty_wip_specification(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData();
        $data['items'][0]['wip_code'] = 'WIP-NOT-MAPPED';

        app(SchProdScheduleService::class)->create($data, null);

        $joinWip = SchJoinWip::query()->firstOrFail();
        $this->assertNull($joinWip->foam_code);
        $this->assertFalse($joinWip->hasCompleteSpecification());
    }

    public function test_optional_foam_alt_does_not_mark_join_wip_specification_incomplete(): void
    {
        $this->createItemMaster();
        ItemMaster::query()->where('id_barang', 101)->update(['foam_alt' => null]);

        app(SchProdScheduleService::class)->create($this->scheduleData(), null);

        $joinWip = SchJoinWip::query()->firstOrFail();
        $this->assertNull($joinWip->foam_alt);
        $this->assertTrue($joinWip->hasCompleteSpecification());
    }

    public function test_clearing_wip_code_removes_only_inactive_join_wip(): void
    {
        $this->createItemMaster();
        app(SchProdScheduleService::class)->create($this->scheduleData(), null);
        $row = SchProd::query()->firstOrFail();
        $row->wip_code = null;
        $row->save();

        DB::transaction(fn () => app(SchJoinWipSyncService::class)->sync($row));

        $this->assertSame(0, SchJoinWip::query()->count());
    }

    public function test_revision_creates_a_new_header_and_updates_join_wip_snapshot(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $first = $service->create($this->scheduleData(), null);
        $revised = $service->revise($first, $this->scheduleData('2026-10-22', 180), null);

        $this->assertSame(1, $revised->revisi);
        $this->assertSame(2, DB::table('sch_prod_headers')->count());
        $this->assertSame(2, SchJoinWip::query()->count());
        $this->assertEqualsWithDelta(180.0, SchJoinWip::query()->orderByDesc('id')->firstOrFail()->meter, 0.000001);
    }

    public function test_revision_rejects_a_stale_base_revision(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $first = $service->create($this->scheduleData(), null);
        $latest = $service->revise($first, $this->scheduleData(meter: 180), null);
        $staleData = $this->scheduleData(meter: 200);
        $staleData['base_revision'] = $first->revisi;

        try {
            $service->revise($first, $staleData, null);
            $this->fail('A revision based on an outdated header must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Jadwal sudah direvisi oleh pengguna lain. Muat ulang untuk melihat perubahan.',
                $exception->errors()['base_revision'][0],
            );
        }

        $this->assertSame(1, SchProdHeader::query()->where('prod_id', $latest->prod_id)->count());
        $this->assertSame(2, SchProdHeader::query()->count());
    }

    public function test_schedule_can_be_revised_after_revision_three_without_increasing_display_revision(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $header = $service->create($this->scheduleData(), null);

        for ($revision = 1; $revision <= 4; $revision++) {
            $header = $service->revise($header, $this->scheduleData(meter: 120 + $revision), null);
            $this->assertSame(min($revision, 3), (int) $header->revisi);
        }

        $this->assertSame('PS1-261022-R3-V4', $header->prod_id);
        $this->assertSame('PJWS1-261022-R3-V4', ScheduleCode::toJoinWip($header->prod_id));
        $this->assertSame($header->prod_id, ScheduleCode::toProduction(ScheduleCode::toJoinWip($header->prod_id)));
        $this->assertSame(5, SchProdHeader::query()->count());

        try {
            $service->revise(
                SchProdHeader::query()->where('prod_id', 'PS1-261022-R3')->firstOrFail(),
                $this->scheduleData(meter: 200),
                null,
            );
            $this->fail('A revision based on the previous third revision must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('base_revision', $exception->errors());
        }
    }

    public function test_new_capped_revision_supersedes_legacy_revision_above_three(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $legacy = $service->create($this->scheduleData('2026-11-24'), null);
        $originalCode = $legacy->prod_id;
        $legacyCode = 'PS1-261124-R47';
        $legacy->forceFill(['prod_id' => $legacyCode, 'revisi' => 47])->save();
        SchProd::query()->where('schprod_id', $originalCode)->update(['schprod_id' => $legacyCode]);
        $legacy->refresh();

        $revisionData = $this->scheduleData('2026-11-24', meter: 125);
        $revisionData['items'][0]['product_uid'] = $legacy->products->firstOrFail()->product_uid;
        $latest = $service->revise($legacy, $revisionData, null);

        $this->assertSame(1, (int) $latest->revisi);
        $this->assertSame($latest->getKey(), app(JoinFabricScheduleResolver::class)
            ->resolveByIdentity('2026-11-24', 'Shift 1')
            ->getKey());

        $productionView = app(SchProdController::class)->index(Request::create(
            '/sch-prod?start_date=2026-11-24&end_date=2026-11-24',
            'GET',
        ));
        $listedHeaders = $productionView->getData()['headers']->getCollection();
        $this->assertCount(1, $listedHeaders);
        $this->assertSame($latest->prod_id, $listedHeaders->first()->prod_id);

        $joinWipView = app(SchJoinWipController::class)->index(Request::create(
            '/sch-join-wip?start_date=2026-11-24&end_date=2026-11-24',
            'GET',
        ));
        $joinWipData = $joinWipView->getData();
        $joinWipHeaders = $joinWipData['headers']->getCollection();
        $this->assertCount(1, $joinWipHeaders);
        $this->assertSame($latest->prod_id, $joinWipHeaders->first()->prod_id);
        $this->assertNotEmpty($joinWipHeaders->first()->items);
    }

    public function test_revision_keeps_fabric_actuals_visible_on_latest_production_schedule(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $first = $service->create($this->scheduleData(), null);
        $product = $first->products->firstOrFail();
        DB::table('join_fabric_scans')->insert([
            'sch_prod_id' => $product->id,
            'product_uid' => $product->product_uid,
            'product_snapshot' => json_encode(['id_barang' => '101', 'fabric_code' => 'FABRIC-CODE-1']),
            'id_barang' => '101',
            'qty_fabric' => 28,
            'slot_no' => 1,
            'scanned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $joinWip = SchJoinWip::query()->where('sch_prod_id', $product->id)->firstOrFail();
        DB::table('join_wip_entries')->insert([
            'sch_join_wip_id' => $joinWip->id,
            'product_uid' => $product->product_uid,
            'product_snapshot' => json_encode(['id_barang' => '101', 'wip_code' => 'WIP-001']),
            'wip_code' => 'WIP-001',
            'actual_meter' => 160,
            'good_meter' => 160,
            'stock_shortage' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $revisionData = $this->scheduleData(meter: 150);
        $revisionData['items'][0]['product_uid'] = $product->product_uid;
        $revision = $service->revise($first, $revisionData, null);
        $revision->load(['items' => fn ($query) => $query->with(['joinWip', 'segments'])]);

        $displayRow = app(SchProdDisplayService::class)
            ->prepare(collect([$revision]))
            ->first()
            ->displayRows
            ->firstWhere('row_type', 'product');

        $this->assertSame($product->product_uid, $revision->products->firstOrFail()->product_uid);
        $this->assertEqualsWithDelta(28.0, (float) $displayRow->actual_meter, 0.001);
        $this->assertSame(1, (int) $displayRow->actual_roll);

        DB::table('warehouse_wips')->insert([
            'wip_code' => 'WIP-001',
            'qty_remaining' => 200,
            'status' => 'in_stock',
        ]);
        $stockRows = SchJoinWip::query()
            ->whereHas('productionRow', fn ($query) => $query->where('schprod_id', $revision->prod_id))
            ->get();
        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate($stockRows);
        $stock = $stockIndicators[$displayRow->joinWip->id];

        $this->assertSame(200.0, $stock['available_meter']);
        $this->assertEqualsWithDelta(0.0, $stock['remaining_need'], 0.001);
        $this->assertSame(200.0, $stock['balance']);

        $productionView = app(SchProdController::class)->index(Request::create('/sch-prod', 'GET'));
        $productionData = $productionView->getData();
        $productionRow = $productionData['headers']->getCollection()
            ->flatMap(fn ($header) => $header->displayRows)
            ->firstWhere('row_type', 'product');
        $this->assertSame(28.0, (float) $productionRow->actual_meter);
        $this->assertSame(
            200.0,
            $productionData['stockIndicators'][$productionRow->joinWip->id]['balance'],
        );
        $this->assertSame(
            '200',
            $productionData['stockIndicators'][$productionRow->joinWip->id]['display'],
        );
        $this->assertStringContainsString("\$wipStockIndicator['display']", file_get_contents(
            resource_path('views/sch-prod/index.blade.php'),
        ));

        $schedules = app(SchProdPrintFormatter::class)->prepare(collect([$revision]));
        $workbook = (new SchProdExport($schedules, $stockIndicators))->workbook();
        $dataRows = collect($workbook->getSheetByName('DATA')->toArray(null, false, false, false))->skip(1);
        $backupRow = $dataRows->first(fn (array $row): bool => (string) ($row[3] ?? '') === '101');
        $this->assertNotNull($backupRow);
        $this->assertSame(200, $backupRow[13]);
        $this->assertEqualsWithDelta(28.0, (float) $backupRow[18], 0.001);
        $workbook->disconnectWorksheets();

        $pdf = app(SchProdController::class)->exportSchedulePdf(
            (string) $revision->prod_id,
            app(PdfReport::class),
        );
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_join_wip_entry_history_and_actual_progress_follow_product_uid_after_revision(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $first = $service->create($this->scheduleData(), null);
        $product = $first->products->firstOrFail();
        $joinWip = SchJoinWip::query()->where('sch_prod_id', $product->id)->firstOrFail();
        DB::table('join_wip_entries')->insert([
            'sch_join_wip_id' => $joinWip->id,
            'product_uid' => $product->product_uid,
            'product_snapshot' => json_encode([
                'id_barang' => '101',
                'wip_code' => 'WIP-001',
                'foam_code' => 'ABC12314503.2',
            ]),
            'wip_code' => 'WIP-001',
            'actual_meter' => 28,
            'good_meter' => 28,
            'stock_shortage' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('join_wip_entries')->insert([
            'sch_join_wip_id' => $joinWip->id,
            'product_uid' => null,
            'product_snapshot' => json_encode(['id_barang' => '101', 'wip_code' => 'WIP-001']),
            'wip_code' => 'WIP-001',
            'actual_meter' => 7,
            'good_meter' => 7,
            'stock_shortage' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $joinWip->update(['actual_meter' => 7]);
        $revisionData = $this->scheduleData(meter: 150);
        $revisionData['items'][0]['product_uid'] = $product->product_uid;
        $revision = $service->revise($first, $revisionData, null);
        $currentWips = SchJoinWip::query()
            ->with('productionRow.header')
            ->whereHas('productionRow', fn ($query) => $query->where('schprod_id', $revision->prod_id))
            ->get();
        $presented = app(SchJoinWipPresentationService::class)->aggregate($currentWips);
        app(SchJoinWipStockAvailabilityService::class)->calculate($presented);

        $this->assertSame($product->product_uid, $revision->products->firstOrFail()->product_uid);
        $this->assertSame($product->product_uid, $currentWips->firstOrFail()->product_uid);
        $this->assertSame($currentWips->firstOrFail()->id, DB::table('join_wip_entries')->value('sch_join_wip_id'));
        $this->assertSame(0, DB::table('join_wip_entries')->whereNull('product_uid')->count());
        $this->assertEqualsWithDelta(35.0, (float) $presented->firstOrFail()->actual_meter, 0.001);
        $this->assertSame(2, app(SchProdHistoryService::class)->summary($product)['history_count']);
    }

    public function test_schedule_meter_is_independent_of_join_wip_actual_while_roll_respects_scans(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $header = $service->create($this->scheduleData(), null);
        $product = $header->products->firstOrFail();
        SchJoinWip::query()->where('sch_prod_id', $product->id)->update([
            'actual_meter' => 20,
            'actual_roll' => 2,
        ]);
        $revisionData = $this->scheduleData(meter: 19);
        $revisionData['items'][0]['product_uid'] = $product->product_uid;
        $revisionData['items'][0]['roll'] = 2;
        $revisionData['items'][0]['total_roll'] = 2;

        $revision = $service->revise($header, $revisionData, null);
        $revisedProduct = $revision->products->firstOrFail();
        $this->assertSame(19.0, (float) $revisedProduct->meter);
        $this->assertSame(20.0, (float) $product->fresh()->joinWip->actual_meter);

        $revisionData = $this->scheduleData(meter: 19);
        $revisionData['items'][0]['product_uid'] = $product->product_uid;
        $revisionData['items'][0]['roll'] = 1;
        $revisionData['items'][0]['total_roll'] = 1;
        try {
            $service->revise($revision, $revisionData, null);
            $this->fail('A historical product must not be revised below its recorded roll count.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items.0.total_roll', $exception->errors());
        }

        $revisionData['items'][0]['roll'] = 2;
        $revisionData['items'][0]['total_roll'] = 2;
        $revision = $service->revise($revision, $revisionData, null);

        $this->assertSame($product->product_uid, $revision->products->firstOrFail()->product_uid);
        $this->assertSame(2, $revision->products->firstOrFail()->roll);
    }

    public function test_existing_roll_below_scan_count_can_be_kept_during_revision(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $initialData = $this->scheduleData(meter: 30);
        $initialData['items'][0]['qty_roll'] = 30;
        $header = $service->create($initialData, null);
        $product = $header->products->firstOrFail();

        $scans = [];
        for ($slot = 1; $slot <= 3; $slot++) {
            $scans[] = [
                'sch_prod_id' => $product->id,
                'product_uid' => $product->product_uid,
                'id_barang' => $product->id_barang,
                'qty_fabric' => 10,
                'slot_no' => $slot,
                'scanned_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('join_fabric_scans')->insert($scans);

        $revisionData = $this->scheduleData(meter: 30);
        $revisionData['items'][0]['qty_roll'] = 30;
        $revisionData['items'][0]['roll'] = 1;
        $revisionData['items'][0]['total_roll'] = 1;
        $revisionData['items'][0]['product_uid'] = $product->product_uid;

        $revision = $service->revise($header, $revisionData, null);
        $this->assertSame(1, $revision->products->firstOrFail()->roll);

        $revisionData['items'][0]['roll'] = 0;
        $revisionData['items'][0]['total_roll'] = 0;
        try {
            $service->revise($revision, $revisionData, null);
            $this->fail('A revision must not reduce the existing roll count further.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items.0.total_roll', $exception->errors());
        }
    }

    public function test_revision_accepts_continuation_rows_linked_to_their_source_product(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $header = $service->create($this->scheduleData(meter: 80), null);
        $product = $header->products->firstOrFail();
        $baseItem = $this->scheduleData(meter: 80)['items'][0];
        $firstChunk = [
            ...$baseItem,
            'product_uid' => $product->product_uid,
            'source_product_uid' => $product->product_uid,
            'continuation_index' => 0,
            'meter' => 40,
            'total_meter' => 40,
            'roll' => 1,
            'total_roll' => 1,
            'start_time' => '08:00',
            'finish_time' => '08:30',
        ];
        $continuationUid = (string) Str::uuid();
        $continuation = [
            ...$firstChunk,
            'product_uid' => $continuationUid,
            'continuation_index' => 1,
            'meter' => 40,
            'total_meter' => 40,
            'start_time' => '08:30',
            'finish_time' => '09:00',
        ];
        $newRootUid = (string) Str::uuid();
        $newRoot = [
            ...$baseItem,
            'product_uid' => $newRootUid,
            'source_product_uid' => null,
            'continuation_index' => 0,
        ];
        $newRootChildUid = (string) Str::uuid();
        $newRootChild = [
            ...$newRoot,
            'product_uid' => $newRootChildUid,
            'source_product_uid' => $newRootUid,
        ];
        $revisionData = $this->scheduleData(meter: 80);
        $revisionData['items'] = [$firstChunk, $continuation, $newRoot, $newRootChild];

        $revision = $service->revise($header, $revisionData, null);
        $revisionProducts = $revision->products()->get()->keyBy('product_uid');

        $this->assertCount(4, $revisionProducts);
        $this->assertSame($product->product_uid, $revisionProducts->get($product->product_uid)->product_uid);
        $this->assertSame($continuationUid, $revisionProducts->get($continuationUid)->product_uid);
        $this->assertSame($product->product_uid, $revisionProducts->get($continuationUid)->source_product_uid);
        $this->assertSame(1, $revisionProducts->get($continuationUid)->continuation_index);
        $this->assertSame($newRootUid, $revisionProducts->get($newRootUid)->product_uid);
        $this->assertSame($newRootUid, $revisionProducts->get($newRootChildUid)->source_product_uid);
    }

    public function test_revision_can_reorder_historical_items_and_edit_items_without_history(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData();
        $data['items'][] = [
            'id_barang' => 102,
            'wip_code' => 'WIP-002',
            'meter' => 100,
            'qty_roll' => 100,
            'speed' => 35,
        ];
        $data['items'][] = [
            'id_barang' => 103,
            'wip_code' => 'WIP-003',
            'meter' => 90,
            'qty_roll' => 90,
            'speed' => 35,
        ];
        $service = app(SchProdScheduleService::class);
        $header = $service->create($data, null);
        $sourceProducts = $header->products->keyBy('id_barang');
        $historical = $sourceProducts->get('101');
        SchJoinWip::query()->where('sch_prod_id', $historical->id)->update([
            'actual_meter' => 20,
            'actual_roll' => 1,
        ]);
        DB::table('join_wip_entries')->insert([
            'sch_join_wip_id' => $historical->joinWip->id,
            'product_uid' => $historical->product_uid,
            'product_snapshot' => json_encode(['id_barang' => '101', 'wip_code' => 'WIP-001']),
            'wip_code' => 'WIP-001',
            'actual_meter' => 20,
            'good_meter' => 20,
            'stock_shortage' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $revisionData = [
            'schedule_date' => $header->schedule_date->toDateString(),
            'shift' => $header->shift,
            'items' => [
                [
                    'id_barang' => '102',
                    'product_uid' => $sourceProducts->get('102')->product_uid,
                    'wip_code' => 'WIP-UPDATED',
                    'meter' => 125,
                    'roll' => 2,
                    'qty_roll' => 100,
                    'speed' => 35,
                ],
                [
                    'id_barang' => '101',
                    'product_uid' => $historical->product_uid,
                    'wip_code' => 'WIP-001',
                    'meter' => 150,
                    'roll' => 2,
                    'qty_roll' => 100,
                    'speed' => 35,
                    'remark' => 'Updated without losing history',
                ],
                [
                    'id_barang' => '104',
                    'wip_code' => 'WIP-004',
                    'meter' => 80,
                    'roll' => 1,
                    'qty_roll' => 80,
                    'speed' => 35,
                ],
            ],
        ];
        $revision = $service->revise($header, $revisionData, null);
        $revisedProducts = $revision->products;

        $this->assertSame(['102', '101', '104'], $revisedProducts->pluck('id_barang')->all());
        $this->assertSame([1, 2, 3], $revisedProducts->pluck('no_urut')->all());
        $this->assertSame($historical->product_uid, $revisedProducts[1]->product_uid);
        $this->assertSame(125.0, (float) $revisedProducts[0]->meter);
        $this->assertSame('WIP-UPDATED', $revisedProducts[0]->wip_code);
        $this->assertSame('Updated without losing history', $revisedProducts[1]->remark);
        $this->assertSame(0, SchProd::query()->where('schprod_id', $revision->prod_id)->where('id_barang', '103')->count());
        $revisedJoinWips = SchJoinWip::query()
            ->whereIn('sch_prod_id', $revisedProducts->pluck('id'))
            ->get()
            ->keyBy('product_uid');
        foreach ($revisedProducts as $product) {
            $joinWip = $revisedJoinWips->get($product->product_uid);
            $this->assertNotNull($joinWip);
            $this->assertSame($product->id, $joinWip->sch_prod_id);
            $this->assertSame($product->no_urut, $joinWip->no_urut);
        }
        $this->assertSame(
            $revisedJoinWips->get($historical->product_uid)->id,
            DB::table('join_wip_entries')->where('product_uid', $historical->product_uid)->value('sch_join_wip_id'),
        );
    }

    public function test_stock_impact_preview_uses_new_order_for_shared_wip_code(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData(meter: 120);
        $data['items'][] = [
            'id_barang' => 102,
            'wip_code' => 'WIP-SHARED',
            'meter' => 80,
            'qty_roll' => 40,
            'speed' => 35,
        ];
        $data['items'][0]['wip_code'] = 'WIP-SHARED';
        $header = app(SchProdScheduleService::class)->create($data, null);
        $products = $header->products->sortBy('no_urut')->values();
        $firstProduct = $products->first();
        $firstJoinWip = SchJoinWip::query()->where('sch_prod_id', $firstProduct->id)->firstOrFail();
        DB::table('join_wip_entries')->insert([
            'sch_join_wip_id' => $firstJoinWip->id,
            'product_uid' => $firstProduct->product_uid,
            'product_snapshot' => json_encode(['id_barang' => '101', 'wip_code' => 'WIP-SHARED']),
            'wip_code' => 'WIP-SHARED',
            'actual_meter' => 20,
            'good_meter' => 20,
            'stock_shortage' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('warehouse_wips')->insert([
            'wip_code' => 'WIP-SHARED',
            'qty_remaining' => 150,
            'status' => 'in_stock',
        ]);

        $previewRows = $products->map(fn (SchProd $product): array => [
            'key' => $product->product_uid,
            'product_uid' => $product->product_uid,
            'production_type' => 'regular',
            'wip_code' => $product->wip_code,
            'meter' => $product->meter,
        ])->all();
        $request = Request::create('/sch-prod/stock-impact-preview', 'POST', [
            'source_prod_id' => $header->prod_id,
            'previous_rows' => $previewRows,
            'rows' => array_reverse($previewRows),
        ]);
        $response = app(SchProdController::class)->stockImpactPreview(
            $request,
            app(SchJoinWipStockAvailabilityService::class),
        );
        $impacts = $response->getData(true)['impacts'];

        $this->assertCount(2, $impacts);
        $impactsByRow = collect($impacts)->keyBy('row');
        $this->assertSame('Cukup 50 m', $impactsByRow[1]['before']);
        $this->assertSame('Kurang 30 m', $impactsByRow[1]['after']);
        $this->assertSame('Kurang 30 m', $impactsByRow[2]['before']);
        $this->assertSame('Cukup 70 m', $impactsByRow[2]['after']);

        $itemsByUid = [];
        foreach ($products as $index => $product) {
            $itemsByUid[$product->product_uid] = [
                ...$data['items'][$index],
                'product_uid' => $product->product_uid,
            ];
        }
        $revision = app(SchProdScheduleService::class)->revise($header, [
            'schedule_date' => $header->schedule_date->toDateString(),
            'shift' => $header->shift,
            'items' => [$itemsByUid[$products[1]->product_uid], $itemsByUid[$products[0]->product_uid]],
        ], null);
        $revisedProducts = $revision->products->sortBy('no_urut')->values();
        $revisedJoinWips = SchJoinWip::query()
            ->whereIn('sch_prod_id', $revisedProducts->pluck('id'))
            ->get()
            ->keyBy('product_uid');
        $entryRowId = DB::table('join_wip_entries')
            ->where('product_uid', $firstProduct->product_uid)
            ->value('sch_join_wip_id');
        $this->assertSame($revisedJoinWips->get($firstProduct->product_uid)->id, $entryRowId);

        $indicators = app(SchJoinWipStockAvailabilityService::class)->calculate($revisedJoinWips->values());
        $this->assertSame('shortage', $indicators[$revisedJoinWips->get($firstProduct->product_uid)->id]['state']);
        $this->assertSame('enough', $indicators[$revisedJoinWips->get($products[1]->product_uid)->id]['state']);

        DB::table('warehouse_wips')->insert([
            'wip_code' => 'WIP-CREATE',
            'qty_remaining' => 150,
            'status' => 'in_stock',
        ]);
        $createRows = [
            ['key' => 'draft-0', 'product_uid' => null, 'production_type' => 'regular', 'wip_code' => 'WIP-CREATE', 'meter' => 120],
            ['key' => 'draft-1', 'product_uid' => null, 'production_type' => 'regular', 'wip_code' => 'WIP-CREATE', 'meter' => 80],
        ];
        $createResponse = app(SchProdController::class)->stockImpactPreview(Request::create(
            '/sch-prod/stock-impact-preview',
            'POST',
            [
                'source_prod_id' => null,
                'schedule_date' => $header->schedule_date->toDateString(),
                'shift' => 'Shift 2',
                'previous_rows' => $createRows,
                'rows' => array_reverse($createRows),
            ],
        ), app(SchJoinWipStockAvailabilityService::class));
        $createImpacts = $createResponse->getData(true)['impacts'];
        $this->assertCount(2, $createImpacts);
        $createImpactsByRow = collect($createImpacts)->keyBy('row');
        $this->assertSame('Cukup 30 m', $createImpactsByRow[1]['before']);
        $this->assertSame('Kurang 50 m', $createImpactsByRow[1]['after']);
        $this->assertSame('Kurang 50 m', $createImpactsByRow[2]['before']);
        $this->assertSame('Cukup 70 m', $createImpactsByRow[2]['after']);
    }

    public function test_join_wip_activity_allows_confirmed_spec_changes_but_blocks_item_deletion(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $header = $service->create($this->scheduleData(), null);
        $row = SchProd::query()->firstOrFail();
        SchJoinWip::query()->where('sch_prod_id', $row->id)->update(['actual_meter' => 10]);

        $changed = $this->scheduleData();
        $changed['items'][0]['product_uid'] = $row->product_uid;
        $changed['items'][0]['id_barang'] = '102';
        $changed['items'][0]['wip_code'] = 'WIP-CHANGED';
        try {
            $service->revise($header, $changed, null);
            $this->fail('A schedule with Join WIP activity must require confirmation before changing its WIP specification.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items.0.confirm_history_change', $exception->errors());
        }

        $changed['items'][0]['confirm_history_change'] = true;
        $revision = $service->revise($header, $changed, null);
        $this->assertSame($row->product_uid, $revision->products->firstOrFail()->product_uid);
        $this->assertSame('102', $revision->products->firstOrFail()->id_barang);
        $this->assertDatabaseHas('sch_prod_product_audits', [
            'product_uid' => $row->product_uid,
            'prod_id' => $revision->prod_id,
        ]);

        try {
            $service->deleteRow($revision->products->firstOrFail());
            $this->fail('A production row with Join WIP activity must not be deleted.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Item ID 102 sudah punya riwayat', $exception->errors()['items'][0]);
        }
    }

    public function test_join_wip_activity_rejects_snapshot_changes_without_confirmation(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $header = $service->create($this->scheduleData(), null);
        SchJoinWip::query()->firstOrFail()->update(['actual_meter' => 1]);
        ItemMaster::query()->where('id_barang', 101)->update(['foam_code' => 'ABC12316004.0']);
        $changed = $this->scheduleData();
        $changed['items'][0]['product_uid'] = SchProd::query()->firstOrFail()->product_uid;
        $changed['items'][0]['foam_code'] = 'ABC12316004.0';

        try {
            $service->revise($header, $changed, null);
            $this->fail('A WIP specification with activity must require confirmation before it is changed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items.0.confirm_history_change', $exception->errors());
        }
    }

    public function test_schedule_quantity_updates_preserve_join_wip_actual_values(): void
    {
        $this->createItemMaster();
        app(SchProdScheduleService::class)->create($this->scheduleData(), null);
        $production = SchProd::query()->firstOrFail();
        $joinWip = SchJoinWip::query()->firstOrFail();
        $joinWip->update(['actual_meter' => 25, 'actual_roll' => 1]);
        $production->update(['meter' => 150, 'roll' => 2, 'start_time' => '10:00:00']);

        DB::transaction(fn () => app(SchJoinWipSyncService::class)->sync($production));

        $joinWip->refresh();
        $this->assertEqualsWithDelta(150.0, $joinWip->meter, 0.000001);
        $this->assertEqualsWithDelta(25.0, $joinWip->actual_meter, 0.000001);
        $this->assertSame(1, $joinWip->actual_roll);
        $this->assertSame('10:00:00', $joinWip->start_time);
    }

    public function test_schedule_times_are_calculated_in_order_with_breaks_and_meter_per_minute_speed(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData(meter: 150);
        $data['items'][0]['qty_roll'] = 1;
        $data['items'][0]['speed'] = 1;
        $data['items'][] = [
            'id_barang' => 101,
            'meter' => 1,
            'qty_roll' => 1,
            'speed' => 1,
        ];

        $header = app(SchProdScheduleService::class)->create($data, null);
        $items = $header->products()->get();

        $this->assertSame('07:30', $items[0]->start_time);
        $this->assertSame('10:00', $items[0]->finish_time);
        $this->assertSame('scheduled', $items[0]->time_status);
        $this->assertSame('10:00', $items[1]->start_time);
        $this->assertSame('10:01', $items[1]->finish_time);
    }

    public function test_example_meter_speed_and_preparation_produce_expected_duration(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData(meter: 500);
        $data['items'][0]['no_setting'] = 'SET-001';
        $data['items'][0]['qty_roll'] = 25;
        $data['items'][0]['speed'] = 35;
        $data['items'][0]['preparation_menit'] = 12;

        $header = app(SchProdScheduleService::class)->create($data, null);
        $item = $header->products()->firstOrFail();

        $this->assertSame(20, $item->roll);
        $this->assertSame(12, $item->preparation_menit);
        $this->assertSame('07:30', $item->start_time);
        $this->assertSame('07:57', $item->finish_time);
        $this->assertCount(1, $item->segments);
        $this->assertSame('07:30', substr((string) $item->segments->first()->start_time, 0, 5));
        $this->assertSame('07:57', substr((string) $item->segments->first()->finish_time, 0, 5));
        $this->assertSame('process', $item->segments->first()->segment_type);
        $this->assertEqualsWithDelta(500.0, $item->segments->sum('meter'), 0.001);
        $this->assertSame(20, $item->segments->sum('roll'));
        $displayRows = app(SchProdDisplayService::class)
            ->prepare(collect([$header]))
            ->first()
            ->displayRows
            ->where('id', $item->id);
        $this->assertCount(1, $displayRows);
        $this->assertSame('07:30', substr((string) $displayRows->first()->start_time, 0, 5));
        $this->assertSame('07:57', substr((string) $displayRows->first()->finish_time, 0, 5));
        $this->assertEqualsWithDelta(500.0, $displayRows->sum('meter'), 0.001);
        $this->assertSame(20, $displayRows->sum('roll'));
    }

    public function test_preparation_on_a_continuation_is_stored_and_included_in_duration(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData(meter: 85);
        $data['items'][0]['qty_roll'] = 1;
        $data['items'][0]['speed'] = 1;
        $data['items'][0]['preparation_menit'] = 0;
        $data['items'][1] = [
            'id_barang' => 101,
            'meter' => 100,
            'qty_roll' => 10,
            'speed' => 10,
            'roll' => 10,
            'preparation_menit' => 5,
            'preparation_segments' => [0, 5],
        ];

        $header = app(SchProdScheduleService::class)->create($data, null);
        $item = $header->products()->orderBy('no_urut')->get()[1];
        $segments = $item->segments;

        $this->assertSame('08:55', substr((string) $item->start_time, 0, 5));
        $this->assertSame('10:50', substr((string) $item->finish_time, 0, 5));
        $this->assertSame(5, $item->preparation_menit);
        $this->assertSame([0, 5], $segments->pluck('preparation_minutes')->all());
        $this->assertSame([10, 0], $segments->pluck('process_minutes')->all());
        $this->assertSame([10, 5], $segments->pluck('duration_minutes')->all());
    }

    public function test_schedule_times_continue_past_the_previous_shift_end(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData(meter: 516);
        $data['items'][0]['qty_roll'] = 1;
        $data['items'][0]['speed'] = 1;
        $data['items'][] = [
            'id_barang' => 101,
            'meter' => 1,
            'qty_roll' => 1,
            'speed' => 1,
        ];

        $header = app(SchProdScheduleService::class)->create($data, null);
        $items = $header->products()->get();

        $this->assertSame('07:30', $items[0]->start_time);
        $this->assertNotNull($items[0]->finish_time);
        $this->assertSame('scheduled', $items[0]->time_status);
        $this->assertNotNull($items[1]->start_time);
        $this->assertSame('scheduled', $items[1]->time_status);

        $displayRows = app(SchProdDisplayService::class)
            ->prepare(collect([$header]))
            ->first()
            ->displayRows
            ->where('row_type', 'product');
        $this->assertSame(
            $items->pluck('id')->sort()->values()->all(),
            $displayRows->pluck('id')->unique()->sort()->values()->all(),
        );
    }

    public function test_schedule_display_uses_fabric_actuals_in_existing_actual_columns(): void
    {
        $this->createItemMaster();
        $header = app(SchProdScheduleService::class)->create($this->scheduleData(), null);
        $product = $header->products()->firstOrFail();
        $product->forceFill([
            'actual_meter' => 0,
            'actual_roll' => 0,
            'fabric_actual_meter' => 55.5,
            'fabric_actual_roll' => 1,
        ])->save();
        $trialUid = (string) Str::uuid();
        $trialId = DB::table('sch_prods')->insertGetId([
            'schprod_id' => $header->prod_id,
            'product_uid' => $trialUid,
            'no_urut' => 2,
            'row_type' => 'product',
            'production_type' => 'trial',
            'id_barang' => 'TRIAL-1',
            'customer' => 'Trial Customer',
            'fabric' => 'Trial Fabric',
            'color' => 'Blue',
            'start_time' => '09:00:00',
            'finish_time' => '10:00:00',
            'meter' => 20,
            'roll' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('join_fabric_scans')->insert([
            'sch_prod_id' => $trialId,
            'product_uid' => $trialUid,
            'scan_type' => 'manual',
            'id_barang' => 'TRIAL-1',
            'qty_fabric' => 11,
            'scanned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $header->unsetRelation('items')->load(['items.joinWip', 'items.segments']);

        $displayRows = app(SchProdDisplayService::class)
            ->prepare(collect([$header]))
            ->first()
            ->displayRows;
        $displayRow = $displayRows->firstWhere('id', $product->id);
        $trialDisplayRow = $displayRows->firstWhere('id', $trialId);

        $this->assertSame(55.5, (float) $displayRow->actual_meter);
        $this->assertSame(1, (int) $displayRow->actual_roll);
        $this->assertSame(11.0, (float) $trialDisplayRow->actual_meter);
        $this->assertSame(1, (int) $trialDisplayRow->actual_roll);
        $this->assertSame(0.0, (float) $product->fresh()->actual_meter);
        $this->assertSame(0, (int) $product->fresh()->actual_roll);

        $productionTemplate = file_get_contents(resource_path('views/sch-prod/index.blade.php'));
        $this->assertNotFalse($productionTemplate);
        $this->assertStringContainsString('>Aktual</th>', $productionTemplate);
        $this->assertStringNotContainsString('>Act Mtr</th>', $productionTemplate);
        $this->assertStringContainsString('>Act R</th>', $productionTemplate);
    }

    public function test_break_split_segments_keep_parent_totals_and_do_not_duplicate_schedule_totals(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData(meter: 85);
        $data['items'][0]['qty_roll'] = 1;
        $data['items'][0]['speed'] = 1;
        $data['items'][] = [
            'id_barang' => 101,
            'meter' => 2,
            'roll' => 2,
            'total_meter' => 1800,
            'total_roll' => 33,
            'product_group' => 'aab10-group',
            'qty_roll' => 1800 / 33,
            'speed' => 18,
            'start_time' => '11:11',
            'finish_time' => '12:22',
            'segments' => [['start_time' => '00:00', 'finish_time' => '00:01', 'meter' => 99999, 'roll' => 999]],
        ];

        $header = app(SchProdScheduleService::class)->create($data, null);
        $products = $header->products;
        $splitProduct = $products->last();
        $segments = $splitProduct->segments;

        $this->assertSame('08:55', substr((string) $splitProduct->start_time, 0, 5));
        $this->assertSame('10:50', substr((string) $splitProduct->finish_time, 0, 5));
        $this->assertCount(2, $segments);
        $this->assertSame('08:55', substr((string) $segments[0]->start_time, 0, 5));
        $this->assertSame('10:30', substr((string) $segments[0]->finish_time, 0, 5));
        $this->assertSame('10:45', substr((string) $segments[1]->start_time, 0, 5));
        $this->assertSame('10:50', substr((string) $segments[1]->finish_time, 0, 5));
        $this->assertEqualsWithDelta(1800.0, $segments->sum('meter'), 0.001);
        $this->assertSame(33, $segments->sum('roll'));
        $this->assertEqualsWithDelta(1885.0, $products->sum('meter'), 0.001);
        $this->assertSame(118, $products->sum('roll'));
        $this->assertSame(1, SchProd::query()->where('row_type', 'break')->where('break_label', 'Break')->count());
        $this->assertSame(1, SchProd::query()->where('row_type', 'break')->where('break_label', 'JSU')->where('start_time', '10:40')->count());
        $this->assertDatabaseMissing('sch_prod_segments', ['meter' => 99999]);
        $this->assertDatabaseHas('sch_prods', [
            'id' => $splitProduct->id,
            'meter' => 1800,
            'roll' => 33,
        ]);

        $displayRows = app(SchProdDisplayService::class)->prepare(collect([$header]))->first()->displayRows;
        $displayProducts = $displayRows->where('row_type', 'product');
        $displaySplit = $displayProducts->where('id', $splitProduct->id);
        $this->assertCount(2, $displaySplit);
        $this->assertEqualsWithDelta(1800.0, $displaySplit->sum('meter'), 0.001);
        $this->assertSame(33, $displaySplit->sum('roll'));
        $this->assertSame('08:55', substr((string) $displaySplit->first()->start_time, 0, 5));
        $this->assertSame('10:30', substr((string) $displaySplit->first()->finish_time, 0, 5));
        $this->assertSame('10:45', substr((string) $displaySplit->last()->start_time, 0, 5));
        $this->assertSame('10:50', substr((string) $displaySplit->last()->finish_time, 0, 5));
        $this->assertSame(['Asakai', 'JSU', 'Break', 'JSU'], $displayRows
            ->where('row_type', 'break')
            ->pluck('break_label')
            ->values()
            ->all());
        $this->assertSame(range(1, $displayRows->count()), $displayRows->pluck('no_urut')->all());
        $this->assertEqualsWithDelta((float) $products->sum('meter'), $displayProducts->sum('meter'), 0.001);
        $this->assertSame((int) $products->sum('roll'), $displayProducts->sum('roll'));
    }

    public function test_schedule_segments_are_split_only_when_a_pause_gap_exists(): void
    {
        $calculator = app(\App\Services\SchProdTimeCalculator::class);

        $this->assertFalse($calculator->hasPauseGapBetweenSegments([
            ['start_time' => '13:30', 'finish_time' => '13:34', 'meter' => 4, 'roll' => 1, 'process_minutes' => 4],
            ['start_time' => '13:34', 'finish_time' => '13:35', 'meter' => 1, 'roll' => 1, 'process_minutes' => 1],
            ['start_time' => '13:35', 'finish_time' => '13:36', 'meter' => 1, 'roll' => 1, 'process_minutes' => 1],
        ]));
        $this->assertTrue($calculator->hasPauseGapBetweenSegments([
            ['start_time' => '10:25', 'finish_time' => '10:40', 'meter' => 10, 'roll' => 1, 'process_minutes' => 15],
            ['start_time' => '10:55', 'finish_time' => '11:00', 'meter' => 5, 'roll' => 1, 'process_minutes' => 5],
        ]));
        $standaloneSegments = $calculator->standaloneSegments([
            [
                'start_time' => '10:25',
                'finish_time' => '10:40',
                'meter' => 0,
                'roll' => 0,
                'preparation_minutes' => 15,
                'process_minutes' => 0,
            ],
            [
                'start_time' => '10:40',
                'finish_time' => '10:42',
                'meter' => 0,
                'roll' => 1,
                'preparation_minutes' => 0,
                'process_minutes' => 2,
            ],
            [
                'start_time' => '10:55',
                'finish_time' => '11:00',
                'meter' => 5,
                'roll' => 1,
                'preparation_minutes' => 0,
                'process_minutes' => 5,
            ],
        ]);
        $this->assertCount(1, $standaloneSegments);
        $this->assertSame(15, $standaloneSegments[0]['preparation_minutes']);
        $this->assertSame('10:25', $standaloneSegments[0]['start_time']);
        $this->assertSame(7, $standaloneSegments[0]['process_minutes']);
    }

    public function test_schedule_form_can_insert_a_product_row_below_the_selected_item(): void
    {
        $form = file_get_contents(resource_path('views/sch-prod/form.blade.php'));

        $this->assertStringContainsString('class="add-sch-prod-row-below', $form);
        $this->assertStringContainsString('aria-label="Tambah baris di bawah"', $form);
        $this->assertStringContainsString("const addBelowButton = event.target.closest('.add-sch-prod-row-below');", $form);
        $this->assertStringContainsString('addRow({}, undefined, card)', $form);
        $this->assertStringContainsString('rows.insertBefore(row, insertAfter.nextElementSibling)', $form);
    }

    public function test_schedule_form_materializes_break_segments_as_standalone_rows(): void
    {
        $form = file_get_contents(resource_path('views/sch-prod/form.blade.php'));
        $scheduleList = file_get_contents(resource_path('views/sch-prod/index.blade.php'));

        $this->assertStringNotContainsString('schedule-preview-row', $form);
        $this->assertStringNotContainsString('Pratinjau segmen', $form);
        $this->assertStringNotContainsString('sch-prod-total-meter', $form);
        $this->assertStringNotContainsString('move-sch-prod-row-up', $form);
        $this->assertStringNotContainsString('move-sch-prod-row-down', $form);
        $this->assertStringContainsString('id="sch-prod-readonly-row-template"', $form);
        $this->assertStringContainsString('<td colspan="19"', $form);
        $this->assertStringContainsString('`${pause.label} · ${duration} menit`', $form);
        $this->assertStringContainsString('rows.replaceChildren()', $form);
        $this->assertStringContainsString('rows.insertBefore(event.node, referenceNode)', $form);
        $this->assertStringContainsString('focusedElement.focus({ preventScroll: true })', $form);
        $this->assertStringNotContainsString('parentRow.cloneNode(true)', $form);
        $this->assertStringContainsString('function createStandaloneSegmentRow', $form);
        $this->assertStringContainsString('product_uid: createProductUid()', $form);
        $this->assertStringContainsString('if (!parentProductUidInput.value)', $form);
        $this->assertStringContainsString('function mergeLinkedStandaloneRows()', $form);
        $this->assertStringContainsString('mergeLinkedStandaloneRows();', $form);
        $this->assertStringContainsString('window.groupSchProdRowsByLineage(rowEntries)', $form);
        $this->assertStringContainsString('let deferUrgentPositionRefresh = false;', $form);
        $this->assertStringContainsString('window.getSchProdUrgentAnchorForPosition(', $form);
        $this->assertStringContainsString('function reanchorUrgentPositionToRowOrder(row)', $form);
        $this->assertStringContainsString('rows.querySelectorAll(\'.sch-prod-row[data-is-urgent="true"]\')', $form);
        $this->assertStringContainsString('deferUrgentPositionRefresh = true;', $form);
        $this->assertStringContainsString('const isSplit = standaloneSegments.length > 1 && window.hasSchProdPauseGap(segments)', $form);
        $this->assertStringContainsString('continuation_index: 0', $form);
        $this->assertStringContainsString('id="sch-prod-summary-regular"', $form);
        $this->assertStringContainsString('id="sch-prod-summary-trial"', $form);
        $this->assertStringContainsString('data-field="preparation_menit"', $form);
        $this->assertStringContainsString('data-field="process_minutes"', $form);
        $this->assertStringContainsString('data-field="duration_minutes"', $form);
        $this->assertStringContainsString('Preparation dapat diisi manual untuk semua tipe.', $form);
        $this->assertStringContainsString('data-field="process_minutes" type="number" min="0" step="1" readonly', $form);
        $this->assertStringNotContainsString('Persiapan ·', $form);
        $this->assertStringNotContainsString('_schProdPreparationRows', $form);
        $this->assertStringContainsString('previousContinuations.forEach((continuationRow) => continuationRow.remove())', $form);
        $this->assertStringContainsString('.filter((row) => row.dataset.productionType === productionType)', $form);
        $this->assertStringContainsString('const initialMeter = item.total_meter ?? item.meter', $form);
        $this->assertStringContainsString('items[${index}][total_meter]', $form);
        $this->assertStringContainsString('items[${index}][product_group]', $form);
        $this->assertStringContainsString('function commitTotalInput(input)', $form);
        $this->assertStringContainsString('data-field="meter" type="number" min="0" step="1"', $form);
        $this->assertStringContainsString("finishInput.value = isSplit ? firstSegment.finish_time : result?.finish_time || ''", $form);
        $this->assertStringContainsString('async function changeProductionType(row, productionType)', $form);
        $this->assertStringContainsString("idInput.value = isTrial ? 'TRIAL'", $form);
        $this->assertStringContainsString("row.dataset.manualTime !== 'true'", $form);
        $this->assertStringContainsString("addEventListener('change'", $form);
        $this->assertStringContainsString("activeInput.dataset.pendingTotal === 'true'", $form);
        $breakLabelPosition = strpos($scheduleList, '<td class="px-3 py-1 text-xs font-medium {{ $pauseClass }}">{{ $item->break_label }}</td>');
        $breakRowStart = strrpos(substr($scheduleList, 0, $breakLabelPosition), '@else');
        $this->assertNotFalse($breakRowStart);
        $breakRowEnd = strpos($scheduleList, '@endif', $breakLabelPosition);
        $breakRow = substr($scheduleList, $breakRowStart, $breakRowEnd - $breakRowStart);
        $this->assertSame(18, substr_count($breakRow, '<td '));
        $this->assertStringContainsString(
            '<td class="px-3 py-1 text-xs font-medium {{ $pauseClass }}">{{ $item->break_label }}</td>',
            $breakRow,
        );
        $this->assertStringEndsWith('</td>', trim(substr($breakRow, strrpos($breakRow, '<td '))));
    }

    public function test_schedule_list_splits_legacy_product_without_saved_segments(): void
    {
        $scheduleList = file_get_contents(resource_path('views/sch-prod/index.blade.php'));
        $this->assertStringNotContainsString('colspan=', $scheduleList);

        $this->createItemMaster();
        $data = $this->scheduleData(meter: 85);
        $data['items'][0]['qty_roll'] = 1;
        $data['items'][0]['speed'] = 1;
        $data['items'][] = [
            'id_barang' => 101,
            'meter' => 1800,
            'roll' => 33,
            'qty_roll' => 1800 / 33,
            'speed' => 18,
        ];

        $header = app(SchProdScheduleService::class)->create($data, null);
        $legacyProductId = $header->products->last()->id;
        DB::table('sch_prod_segments')->where('sch_prod_id', $legacyProductId)->delete();
        SchProd::query()->where('schprod_id', $header->prod_id)->where('row_type', 'break')->delete();
        $header->unsetRelation('items')->load(['items.segments', 'items.joinWip']);

        $displayRows = app(SchProdDisplayService::class)->prepare(collect([$header]))->first()->displayRows;
        $parts = $displayRows->where('id', $legacyProductId);

        $this->assertCount(2, $parts);
        $this->assertEqualsWithDelta(1800.0, $parts->sum('meter'), 0.001);
        $this->assertSame(33, $parts->sum('roll'));
        $this->assertContains('Break', $displayRows->where('row_type', 'break')->pluck('break_label')->all());
        $this->assertContains('JSU', $displayRows->where('row_type', 'break')->pluck('break_label')->all());
    }

    public function test_time_calculator_handles_multiple_pauses_short_products_and_shared_fixture(): void
    {
        $calculator = app(SchProdTimeCalculator::class);
        $prepared = $calculator->calculate([
            ['roll' => 20, 'speed' => 35, 'meter' => 500, 'preparation_menit' => 12],
        ])['products'][0];
        $this->assertSame(15, $prepared['process_minutes']);
        $this->assertSame(12, $prepared['preparation_minutes']);
        $this->assertSame(27, $prepared['duration_minutes']);
        $this->assertSame([
            ['process', '07:30', '07:57', 500, 20],
        ], array_map(
            fn (array $segment): array => [
                $segment['segment_type'],
                $segment['start_time'],
                $segment['finish_time'],
                $segment['meter'],
                $segment['roll'],
            ],
            $prepared['segments'],
        ));

        $preparedAcrossBreak = $calculator->calculate([
            ['roll' => 30, 'speed' => 1, 'meter' => 30, 'preparation_menit' => 180],
        ])['products'][0];
        $this->assertSame([
            ['process', '07:30', '10:30', 0, 0],
            ['process', '10:45', '11:15', 30, 30],
        ], array_map(
            fn (array $segment): array => [
                $segment['segment_type'],
                $segment['start_time'],
                $segment['finish_time'],
                $segment['meter'],
                $segment['roll'],
            ],
            $preparedAcrossBreak['segments'],
        ));

        $nearIshoma = $calculator->calculate([
            ['roll' => 254, 'speed' => 1, 'meter' => 254, 'qty_roll' => 1],
        ]);
        $this->assertSame('11:59', $nearIshoma['products'][0]['finish_time']);
        $this->assertTrue(collect($nearIshoma['pauses'])->contains(
            fn (array $pause): bool => $pause['start_time'] === '12:00'
                && $pause['finish_time'] === '13:00'
                && $pause['label'] === 'Ishoma',
        ));

        $atBreak = $calculator->calculate([
            ['roll' => 180, 'speed' => 1, 'meter' => 180, 'qty_roll' => 1],
        ]);
        $this->assertSame('10:30', $atBreak['products'][0]['finish_time']);
        $this->assertTrue(collect($atBreak['pauses'])->contains(
            fn (array $pause): bool => $pause['start_time'] === '10:40'
                && $pause['finish_time'] === '10:45'
                && $pause['label'] === 'JSU',
        ));

        $fridaySchedule = $calculator->calculate([
            ['roll' => 260, 'speed' => 1, 'meter' => 260, 'qty_roll' => 1],
        ], '2026-11-13');
        $this->assertSame('13:50', $fridaySchedule['products'][0]['finish_time']);
        $this->assertTrue(collect($fridaySchedule['pauses'])->contains(
            fn (array $pause): bool => $pause['start_time'] === '12:00'
                && $pause['finish_time'] === '13:30'
                && $pause['label'] === 'Ishoma',
        ));
        $this->assertTrue(collect($fridaySchedule['pauses'])->contains(
            fn (array $pause): bool => $pause['start_time'] === '13:30'
                && $pause['finish_time'] === '13:45'
                && $pause['label'] === 'JSU',
        ));

        $emptyPreparation = $calculator->calculate([
            ['roll' => 20, 'speed' => 35, 'meter' => 500],
        ])['products'][0];
        $this->assertSame(0, $emptyPreparation['preparation_minutes']);
        $this->assertSame(15, $emptyPreparation['duration_minutes']);

        $exactDivision = $calculator->calculate([
            ['roll' => 20, 'speed' => 35, 'meter' => 700],
        ])['products'][0];
        $this->assertSame(20, $exactDivision['process_minutes']);

        $incomplete = $calculator->calculate([
            ['roll' => 20, 'speed' => 35, 'meter' => null],
            ['roll' => 1, 'speed' => 1, 'meter' => 1],
        ])['products'];
        $this->assertSame('incomplete', $incomplete[0]['time_status']);
        $this->assertSame('blocked', $incomplete[1]['time_status']);

        $crossing = $calculator->calculate([
            ['roll' => 285, 'speed' => 1, 'meter' => 285, 'qty_roll' => 1],
            ['roll' => 5, 'speed' => 1, 'meter' => 5, 'qty_roll' => 1],
        ]);

        $this->assertCount(3, $crossing['products'][0]['segments']);
        $this->assertSame('07:30', $crossing['products'][0]['segments'][0]['start_time']);
        $this->assertSame('10:30', $crossing['products'][0]['segments'][0]['finish_time']);
        $this->assertSame('10:45', $crossing['products'][0]['segments'][1]['start_time']);
        $this->assertSame('12:00', $crossing['products'][0]['segments'][1]['finish_time']);
        $this->assertSame('13:20', $crossing['products'][0]['segments'][2]['start_time']);
        $this->assertSame('13:50', $crossing['products'][0]['finish_time']);
        $this->assertSame('13:50', $crossing['products'][1]['start_time']);

        $short = $calculator->calculate([
            ['roll' => 150, 'speed' => 1, 'meter' => 150, 'qty_roll' => 1],
            ['roll' => 1, 'speed' => 1, 'meter' => 1, 'qty_roll' => 1],
        ]);
        $this->assertSame('10:00', $short['products'][0]['finish_time']);
        $this->assertSame('10:00', $short['products'][1]['start_time']);
        $this->assertCount(1, $short['products'][0]['segments']);

        foreach ([[1, 1], [2, 2], [3, 3]] as [$minutesBeforePause, $nextDuration]) {
            $roundedShortGap = $calculator->calculate([
                ['roll' => 180 - $minutesBeforePause, 'speed' => 1, 'meter' => 180 - $minutesBeforePause, 'qty_roll' => 1],
                ['roll' => $nextDuration, 'speed' => 1, 'meter' => $nextDuration, 'qty_roll' => 1],
            ]);
            $expectedStart = sprintf('10:%02d', 30 - $minutesBeforePause);
            $this->assertSame($expectedStart, $roundedShortGap['products'][0]['finish_time']);
            $this->assertSame($expectedStart, $roundedShortGap['products'][1]['start_time']);
            $this->assertSame('10:30', $roundedShortGap['products'][1]['finish_time']);
            $this->assertSame([[$expectedStart, '10:30']], array_map(
                fn (array $segment): array => [$segment['start_time'], $segment['finish_time']],
                $roundedShortGap['products'][1]['segments'],
            ));
        }

        $insufficientGap = $calculator->calculate([
            ['roll' => 179, 'speed' => 1, 'meter' => 179, 'qty_roll' => 1],
            ['roll' => 2, 'speed' => 1, 'meter' => 2, 'qty_roll' => 1],
        ]);
        $this->assertSame('10:45', $insufficientGap['products'][1]['start_time']);
        $this->assertSame('10:47', $insufficientGap['products'][1]['finish_time']);

        $noPause = $calculator->calculate([
            ['roll' => 30, 'speed' => 1, 'meter' => 30, 'qty_roll' => 1],
        ]);
        $this->assertSame('08:00', $noPause['products'][0]['finish_time']);
        $this->assertCount(1, $noPause['products'][0]['segments']);

        $idFour = $calculator->calculate([
            ['roll' => 188, 'speed' => 1200 / 188, 'meter' => 1200, 'qty_roll' => 1200 / 188],
        ])['products'][0];
        $this->assertSame([
            ['start_time' => '07:30', 'finish_time' => '10:30'],
            ['start_time' => '10:45', 'finish_time' => '10:53'],
        ], array_map(
            fn (array $segment): array => [
                'start_time' => $segment['start_time'],
                'finish_time' => $segment['finish_time'],
            ],
            $idFour['segments'],
        ));
        $this->assertEqualsWithDelta(1200.0, collect($idFour['segments'])->sum('meter'), 0.001);
        $this->assertSame(188, collect($idFour['segments'])->sum('roll'));

        $quantityAllocation = $calculator->calculate([
            ['roll' => 20, 'speed' => 780 / 197, 'meter' => 780, 'qty_roll' => 39],
        ])['products'][0]['segments'];
        $this->assertSame([[18, 713], [2, 67]], array_map(
            fn (array $segment): array => [$segment['roll'], $segment['meter']],
            $quantityAllocation,
        ));

        $fixture = json_decode(file_get_contents(base_path('tests/fixtures/sch-prod-schedule.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertEquals($fixture['expected'], $calculator->calculate($fixture['items']));
    }

    public function test_shift_one_calculator_caps_overtime_at_twenty(): void
    {
        $schedule = app(SchProdTimeCalculator::class)->calculate([
            ['roll' => 1000, 'speed' => 1, 'meter' => 1000, 'preparation_menit' => 0],
        ], null, 'Shift 1');

        $this->assertNull($schedule['finish_time']);
        $this->assertTrue($schedule['overtime']);
    }

    public function test_shift_two_calculator_uses_overtime_window_from_nineteen_to_seven(): void
    {
        $calculator = app(SchProdTimeCalculator::class);
        $normalSchedule = $calculator->calculate([
            ['roll' => 300, 'speed' => 1, 'meter' => 300, 'preparation_menit' => 0],
        ], null, 'Shift 2');
        $overtimeSchedule = $calculator->calculate([
            ['roll' => 450, 'speed' => 1, 'meter' => 450, 'preparation_menit' => 0],
        ], null, 'Shift 2');
        $maxSchedule = $calculator->calculate([
            ['roll' => 600, 'speed' => 1, 'meter' => 600, 'preparation_menit' => 0],
        ], null, 'Shift 2');

        $this->assertSame('20:15', $normalSchedule['products'][0]['start_time']);
        $this->assertSame('03:35', $normalSchedule['finish_time']);
        $this->assertFalse($normalSchedule['overtime']);
        $this->assertSame('19:00', $overtimeSchedule['products'][0]['start_time']);
        $this->assertSame('05:05', $overtimeSchedule['finish_time']);
        $this->assertTrue($overtimeSchedule['overtime']);
        $this->assertNull($maxSchedule['finish_time']);
        $this->assertTrue($maxSchedule['overtime']);
    }

    public function test_shift_two_calculator_accepts_manual_overtime_window(): void
    {
        $schedule = app(SchProdTimeCalculator::class)->calculate([
            ['roll' => 445, 'speed' => 1, 'meter' => 445, 'preparation_menit' => 0],
        ], null, 'Shift 2', '20:00', '06:00');

        $this->assertSame('20:15', $schedule['products'][0]['start_time']);
        $this->assertSame('06:00', $schedule['finish_time']);
        $this->assertTrue($schedule['overtime']);
    }

    public function test_shift_one_calculator_ignores_shift_two_overtime_overrides(): void
    {
        $schedule = app(SchProdTimeCalculator::class)->calculate([
            ['roll' => 1000, 'speed' => 1, 'meter' => 1000, 'preparation_menit' => 0],
        ], null, 'Shift 1', '20:00', '06:00');

        $this->assertNull($schedule['finish_time']);
        $this->assertTrue($schedule['overtime']);
    }

    public function test_one_shift_mode_calculator_uses_midnight_overtime_limit(): void
    {
        config(['sch_prod.mode' => 'one-shift']);

        $schedule = app(SchProdTimeCalculator::class)->calculate([
            [
                'roll' => 500,
                'speed' => 1,
                'meter' => 500,
                'preparation_menit' => 0,
                'continuation_index' => 1,
                'start_time' => '16:25',
                'finish_time' => '17:50',
            ],
        ], null, 'Shift 1', '19:00', '20:00', 'one-shift');

        $this->assertSame('07:30', $schedule['products'][0]['start_time']);
        $lastSegment = $schedule['products'][0]['segments'][array_key_last($schedule['products'][0]['segments'])];
        $this->assertSame('17:50', $lastSegment['finish_time']);
        $this->assertSame('17:50', $schedule['finish_time']);
        $this->assertTrue($schedule['overtime']);
    }

    public function test_legacy_one_shift_window_is_inferred_without_saved_mode(): void
    {
        $schedule = app(SchProdTimeCalculator::class)->calculate([
            [
                'roll' => 500,
                'speed' => 1,
                'meter' => 500,
                'preparation_menit' => 0,
                'continuation_index' => 1,
                'start_time' => '16:25',
                'finish_time' => '17:50',
            ],
        ], null, 'Shift 1', '16:00', '24:00', null);

        $this->assertSame('07:30', $schedule['products'][0]['start_time']);
    }

    public function test_shift_two_schedule_persists_manual_overtime_window(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData();
        $data['shift'] = 'Shift 2';
        $data['overtime_start'] = '20:00';
        $data['overtime_end'] = '06:00';

        $header = app(SchProdScheduleService::class)->create($data, null);

        $this->assertSame('20:00', substr((string) $header->overtime_start, 0, 5));
        $this->assertSame('06:00', substr((string) $header->overtime_end, 0, 5));
    }

    public function test_one_shift_schedule_persists_its_fixed_overtime_window(): void
    {
        config(['sch_prod.mode' => 'one-shift']);
        $this->createItemMaster();
        $data = $this->scheduleData();

        $header = app(SchProdScheduleService::class)->create($data, null);

        $this->assertSame('16:00', substr((string) $header->overtime_start, 0, 5));
        $this->assertSame('24:00', substr((string) $header->overtime_end, 0, 5));

        $revision = app(SchProdScheduleService::class)->revise($header, $data, null);

        $this->assertSame('16:00', substr((string) $revision->overtime_start, 0, 5));
        $this->assertSame('24:00', substr((string) $revision->overtime_end, 0, 5));
    }

    public function test_one_shift_schedule_request_does_not_require_overtime_start(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData();
        $data['schedule_mode'] = 'one-shift';
        $data['items'][0]['id_barang'] = '101';
        $data['items'][0]['production_type'] = 'regular';
        $request = SchProdScheduleRequest::create('/', 'POST', $data);
        $validator = Validator::make($request->all(), $request->rules());

        $this->assertTrue($validator->passes(), json_encode($validator->errors()->toArray()));
        $validated = $validator->validated();
        $this->assertArrayNotHasKey('overtime_start', $validated);
        $this->assertArrayNotHasKey('overtime_end', $validated);

        $data['schedule_mode'] = 'two-shift';
        $data['shift'] = 'Shift 2';
        $request = SchProdScheduleRequest::create('/', 'POST', $data);
        $validator = Validator::make($request->all(), $request->rules());
        $this->assertTrue($validator->errors()->has('overtime_start'));
        $this->assertTrue($validator->errors()->has('overtime_end'));

        $data['overtime_start'] = '19:00';
        $data['overtime_end'] = '07:00';
        $request = SchProdScheduleRequest::create('/', 'POST', $data);
        $validator = Validator::make($request->all(), $request->rules());
        $this->assertTrue($validator->passes(), json_encode($validator->errors()->toArray()));
    }

    public function test_one_shift_is_the_default_schedule_mode(): void
    {
        config(['sch_prod.mode' => 'one-shift']);
        $this->assertSame('one-shift', config('sch_prod.mode'));
        $this->assertSame('one-shift', app(ScheduleModeSettingService::class)->getMode());
    }

    public function test_global_schedule_mode_setting_is_persisted(): void
    {
        $settings = app(ScheduleModeSettingService::class);

        $settings->setMode('one-shift');
        $this->assertSame('one-shift', $settings->getMode());

        $settings->setMode('two-shift');
        $this->assertSame('two-shift', $settings->getMode());
    }

    public function test_shift_one_does_not_show_pauses_at_the_exact_regular_end(): void
    {
        $schedule = app(SchProdTimeCalculator::class)->calculate([
            ['roll' => 415, 'speed' => 1, 'meter' => 415, 'preparation_menit' => 0],
        ], null, 'Shift 1');

        $this->assertSame('16:00', $schedule['finish_time']);
        $this->assertFalse($schedule['overtime']);
        $this->assertFalse(collect($schedule['pauses'])->contains(
            fn (array $pause): bool => $pause['start_time'] === '16:00'
                && $pause['label'] === 'Break',
        ));
    }

    public function test_shift_one_does_not_show_pauses_at_the_exact_finish_time(): void
    {
        $schedule = app(SchProdTimeCalculator::class)->calculate([
            ['roll' => 510, 'speed' => 1, 'meter' => 510, 'preparation_menit' => 0],
        ], null, 'Shift 1');

        $this->assertSame('18:00', $schedule['finish_time']);
        $this->assertFalse(collect($schedule['pauses'])->contains(
            fn (array $pause): bool => $pause['start_time'] === '18:00'
                && $pause['label'] === 'Ishoma',
        ));
    }

    public function test_schedule_display_hides_saved_breaks_at_the_exact_regular_end(): void
    {
        $header = SchProdHeader::query()->create([
            'prod_id' => 'TEST-REGULAR-END',
            'schedule_date' => '2026-12-10',
            'shift' => 'Shift 1',
            'revisi' => 0,
            'schedule_version' => 1,
        ]);
        $header->items()->create([
            'schprod_id' => $header->prod_id,
            'no_urut' => 1,
            'row_type' => 'product',
            'start_time' => '07:30',
            'finish_time' => '16:00',
            'time_status' => 'scheduled',
            'production_type' => 'regular',
            'id_barang' => '101',
            'meter' => 415,
            'roll' => 1,
        ]);
        $header->items()->create([
            'schprod_id' => $header->prod_id,
            'row_type' => 'break',
            'break_label' => 'Break',
            'start_time' => '16:00',
            'finish_time' => '16:10',
            'time_status' => 'scheduled',
        ]);
        $header->load(['items.joinWip', 'items.slices.segments']);

        $displayRows = app(SchProdDisplayService::class)
            ->prepare(collect([$header]))
            ->first()
            ->displayRows;

        $this->assertSame('16:00', substr((string) $displayRows
            ->where('row_type', 'product')
            ->last()
            ->finish_time, 0, 5));
        $this->assertFalse($displayRows
            ->where('row_type', 'break')
            ->contains(fn (SchProd $row): bool => substr((string) $row->start_time, 0, 5) === '16:00'));
    }

    public function test_schedule_display_hides_saved_breaks_at_the_exact_overtime_finish(): void
    {
        $header = SchProdHeader::query()->create([
            'prod_id' => 'TEST-OVERTIME-END',
            'schedule_date' => '2026-12-10',
            'shift' => 'Shift 1',
            'revisi' => 0,
            'schedule_version' => 1,
        ]);
        $header->items()->create([
            'schprod_id' => $header->prod_id,
            'no_urut' => 1,
            'row_type' => 'product',
            'start_time' => '16:25',
            'finish_time' => '18:00',
            'time_status' => 'scheduled',
            'production_type' => 'regular',
            'id_barang' => '101',
            'meter' => 95,
            'roll' => 1,
        ]);
        $header->items()->create([
            'schprod_id' => $header->prod_id,
            'row_type' => 'break',
            'break_label' => 'Ishoma',
            'start_time' => '18:00',
            'finish_time' => '19:00',
            'time_status' => 'scheduled',
        ]);
        $header->load(['items.joinWip', 'items.slices.segments']);

        $displayRows = app(SchProdDisplayService::class)
            ->prepare(collect([$header]))
            ->first()
            ->displayRows;

        $this->assertFalse($displayRows
            ->where('row_type', 'break')
            ->contains(fn (SchProd $row): bool => substr((string) $row->start_time, 0, 5) === '18:00'));
    }

    public function test_shift_two_display_crosses_midnight_and_hides_break_at_regular_end(): void
    {
        $header = SchProdHeader::query()->create([
            'prod_id' => 'TEST-SHIFT-TWO-END',
            'schedule_date' => '2026-12-10',
            'shift' => 'Shift 2',
            'revisi' => 0,
            'schedule_version' => 1,
        ]);
        $header->items()->create([
            'schprod_id' => $header->prod_id,
            'no_urut' => 1,
            'row_type' => 'product',
            'start_time' => '20:00',
            'finish_time' => '03:00',
            'time_status' => 'scheduled',
            'production_type' => 'regular',
            'id_barang' => '101',
            'meter' => 420,
            'roll' => 1,
        ]);
        $header->items()->create([
            'schprod_id' => $header->prod_id,
            'row_type' => 'break',
            'break_label' => 'Break',
            'start_time' => '03:00',
            'finish_time' => '03:10',
            'time_status' => 'scheduled',
        ]);
        $header->load(['items.joinWip', 'items.slices.segments']);

        $displayRows = app(SchProdDisplayService::class)
            ->prepare(collect([$header]))
            ->first()
            ->displayRows;

        $this->assertSame('03:00', substr((string) $displayRows
            ->where('row_type', 'product')
            ->last()
            ->finish_time, 0, 5));
        $this->assertFalse($displayRows
            ->where('row_type', 'break')
            ->contains(fn (SchProd $row): bool => substr((string) $row->start_time, 0, 5) === '03:00'));
    }

    public function test_shift_two_display_hides_breaks_after_the_last_product_finish(): void
    {
        $header = SchProdHeader::query()->create([
            'prod_id' => 'TEST-SHIFT-TWO-SHORT',
            'schedule_date' => '2026-12-10',
            'shift' => 'Shift 2',
            'revisi' => 0,
            'schedule_version' => 1,
        ]);
        $header->items()->create([
            'schprod_id' => $header->prod_id,
            'no_urut' => 1,
            'row_type' => 'product',
            'start_time' => '20:00',
            'finish_time' => '20:15',
            'time_status' => 'scheduled',
            'production_type' => 'regular',
            'id_barang' => '101',
            'meter' => 15,
            'roll' => 1,
        ]);
        foreach ([
            ['Break', '22:00', '22:10'],
            ['JSU', '22:10', '22:30'],
            ['Ishoma', '00:00', '01:00'],
            ['JSU', '01:00', '01:20'],
            ['Break', '03:00', '03:10'],
            ['JSU', '03:10', '03:30'],
        ] as [$label, $start, $finish]) {
            $header->items()->create([
                'schprod_id' => $header->prod_id,
                'row_type' => 'break',
                'break_label' => $label,
                'start_time' => $start,
                'finish_time' => $finish,
                'time_status' => 'scheduled',
            ]);
        }
        $header->load(['items.joinWip', 'items.slices.segments']);

        $displayRows = app(SchProdDisplayService::class)
            ->prepare(collect([$header]))
            ->first()
            ->displayRows;

        $this->assertSame(
            ['20:00'],
            $displayRows->where('row_type', 'break')
                ->map(fn (SchProd $row): string => substr((string) $row->start_time, 0, 5))
                ->values()
                ->all(),
        );
    }

    public function test_revision_recalculates_following_product_after_meter_changes(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData(meter: 150);
        $data['items'][0]['qty_roll'] = 1;
        $data['items'][0]['speed'] = 1;
        $data['items'][0]['preparation_menit'] = 12;
        $data['items'][] = ['id_barang' => 101, 'meter' => 1, 'qty_roll' => 1, 'speed' => 1];
        $service = app(SchProdScheduleService::class);
        $first = $service->create($data, null);
        $data['items'][0]['meter'] = 149;

        $revision = $service->revise($first, $data, null);

        $this->assertSame(12, $revision->products->first()->preparation_menit);
        $this->assertSame('10:11', substr((string) $revision->products->last()->start_time, 0, 5));
    }

    public function test_stock_allocation_does_not_double_count_shared_wip_code(): void
    {
        DB::table('warehouse_wips')->insert([
            ['wip_code' => 'WIP-001', 'qty_remaining' => 100, 'status' => 'in_stock'],
            ['wip_code' => 'WIP-001', 'qty_remaining' => 20, 'status' => 'cancelled'],
        ]);
        $rows = collect([
            (object) ['id' => 1, 'tanggal' => '2026-10-22', 'no_urut' => 1, 'wip_code' => 'WIP-001', 'meter' => 70, 'actual_meter' => 10, 'shift' => 'A'],
            (object) ['id' => 2, 'tanggal' => '2026-10-22', 'no_urut' => 2, 'wip_code' => 'WIP-001', 'meter' => 100, 'actual_meter' => 100, 'shift' => 'A'],
            (object) ['id' => 3, 'tanggal' => '2026-10-22', 'no_urut' => 3, 'wip_code' => 'WIP-001', 'meter' => 50, 'actual_meter' => 0, 'shift' => 'A'],
            (object) ['id' => 4, 'tanggal' => '2026-10-22', 'no_urut' => 4, 'wip_code' => 'WIP-MISSING', 'meter' => 20, 'actual_meter' => 0, 'shift' => 'A'],
        ]);

        $availability = app(SchJoinWipStockAvailabilityService::class)->calculate($rows);

        $this->assertSame('Cukup', $availability[1]['status']);
        $this->assertSame('100', $availability[1]['display']);
        $this->assertSame(60.0, $availability[3]['previous_need']);
        $this->assertSame('Kurang 10 m', $availability[3]['status']);
        $this->assertSame('Kurang 10 m', $availability[3]['display']);
        $this->assertSame(40.0, $availability[1]['balance']);
        $this->assertSame(-10.0, $availability[3]['balance']);
        $this->assertSame('-', $availability[2]['status']);
        $this->assertSame(40.0, $availability[2]['balance']);
        $this->assertSame(0.0, $availability[2]['remaining_need']);
        $this->assertSame(1, $availability[1]['available_rolls']);
        $this->assertSame('Belum ada stok', $availability[4]['status']);
        $this->assertSame('Kurang 20 m', $availability[4]['display']);
        $this->assertSame(-20.0, $availability[4]['balance']);
    }

    public function test_join_wip_stock_allocation_orders_same_date_by_shift_before_sequence(): void
    {
        DB::table('warehouse_wips')->insert([
            'wip_code' => 'WIP-001',
            'qty_remaining' => 100,
            'status' => 'in_stock',
        ]);
        $rows = collect([
            (object) ['id' => 2, 'tanggal' => '2026-10-22', 'shift' => 'Shift 2', 'no_urut' => 1, 'wip_code' => 'WIP-001', 'meter' => 80, 'actual_meter' => 0],
            (object) ['id' => 1, 'tanggal' => '2026-10-22', 'shift' => 'Shift 1', 'no_urut' => 99, 'wip_code' => 'WIP-001', 'meter' => 80, 'actual_meter' => 0],
        ]);

        $availability = app(SchJoinWipStockAvailabilityService::class)->calculate($rows);

        $this->assertSame(0.0, $availability[1]['previous_need']);
        $this->assertSame(80.0, $availability[2]['previous_need']);
    }

    public function test_join_wip_presentation_combines_matching_wip_rows_and_aggregates_actuals_and_times(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData(meter: 680);
        $data['items'][] = [
            'id_barang' => 101,
            'wip_code' => 'WIP-001',
            'meter' => 600,
            'qty_roll' => 100,
            'speed' => 35,
            'start_time' => '09:30',
            'finish_time' => '10:30',
        ];
        app(SchProdScheduleService::class)->create($data, null);

        $sourceRows = SchJoinWip::query()->orderBy('no_urut')->get();
        $sourceRows[0]->update([
            'wip_code' => 'LWE14',
            'roll' => 14,
            'meter' => 680,
            'actual_roll' => 7,
            'actual_meter' => 300,
            'start_time' => '08:00',
            'finish_time' => '09:00',
        ]);
        $sourceRows[1]->update([
            'wip_code' => 'LWE14',
            'roll' => 12,
            'meter' => 600,
            'actual_roll' => 6,
            'actual_meter' => 200,
            'start_time' => '09:30',
            'finish_time' => '10:30',
        ]);
        DB::table('warehouse_wips')->insert([
            'wip_code' => 'LWE14',
            'qty_remaining' => 800,
            'status' => 'in_stock',
        ]);

        $rows = app(SchJoinWipPresentationService::class)->aggregate(
            SchJoinWip::query()->with('productionRow.header')->get(),
        );

        $this->assertCount(1, $rows);
        $this->assertSame(26, $rows->first()->roll);
        $this->assertEqualsWithDelta(1280.0, $rows->first()->meter, 0.000001);
        $this->assertSame(13, $rows->first()->actual_roll);
        $this->assertEqualsWithDelta(500.0, $rows->first()->actual_meter, 0.000001);
        $this->assertSame(1, $rows->first()->no_urut);
        $this->assertSame('08:00', $rows->first()->start_time);
        $this->assertSame('10:30', $rows->first()->finish_time);
        $this->assertSame('500 m', $rows->first()->actualMeterDisplay());
        $availability = app(SchJoinWipStockAvailabilityService::class)->calculate($rows);
        $this->assertEqualsWithDelta(780.0, $availability[$rows->first()->id]['remaining_need'], 0.000001);
        $this->assertSame('Cukup', $availability[$rows->first()->id]['status']);
        $this->assertSame('1 roll / 800 m', $availability[$rows->first()->id]['available_display']);
        $rows->first()->setAttribute('meter', 400);
        $this->assertSame('500 m', $rows->first()->actualMeterDisplay());

        $index = app(SchJoinWipController::class)->index(Request::create('/sch-join-wip', 'GET'));
        $displayRows = $index->getData()['headers']->first()->items;
        $this->assertCount(1, $displayRows);
        $this->assertSame(26, $displayRows->first()->roll);
        $this->assertEqualsWithDelta(1280.0, $displayRows->first()->meter, 0.000001);

        $data = app(SchJoinWipController::class)->data(Request::create('/sch-join-wip/data', 'GET'))->getData(true);
        $this->assertSame(1, $data['recordsTotal']);
        $this->assertSame(26, $data['data'][0]['roll']);
        $this->assertEqualsWithDelta(1280.0, $data['data'][0]['meter'], 0.000001);
    }

    public function test_join_wip_presentation_combines_different_specifications_and_marks_them(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData();
        $data['items'][] = [
            'id_barang' => 101,
            'wip_code' => 'WIP-001',
            'meter' => 50,
            'qty_roll' => 100,
            'speed' => 35,
        ];
        app(SchProdScheduleService::class)->create($data, null);
        SchJoinWip::query()->orderBy('id')->skip(1)->firstOrFail()->update(['foam_code' => 'DIFFERENT-FOAM']);

        $rows = app(SchJoinWipPresentationService::class)->aggregate(
            SchJoinWip::query()->with('productionRow.header')->get(),
        );

        $this->assertCount(1, $rows);
        $this->assertTrue($rows->first()->getAttribute('presentation_specification_conflict'));
        $this->assertSame(2, $rows->first()->getAttribute('presentation_source_count'));
    }

    public function test_join_wip_presentation_does_not_combine_different_dates_shifts_or_revisions(): void
    {
        $this->createItemMaster();
        app(SchProdScheduleService::class)->create($this->scheduleData('2026-10-22'), null);
        app(SchProdScheduleService::class)->create($this->scheduleData('2026-10-22'), null);
        app(SchProdScheduleService::class)->create([
            ...$this->scheduleData('2026-10-22'),
            'shift' => 'Shift 2',
        ], null);
        app(SchProdScheduleService::class)->create($this->scheduleData('2026-10-23'), null);

        $this->assertSame(4, SchJoinWip::query()->count());
        $rows = app(SchJoinWipPresentationService::class)->aggregate(
            SchJoinWip::query()->with('productionRow.header')->get(),
        );

        $this->assertCount(4, $rows);
        $this->assertTrue($rows->every(fn (SchJoinWip $row): bool => $row->roll === 2));
    }

    public function test_rebuild_command_is_idempotent_and_dry_run_does_not_write(): void
    {
        $this->createItemMaster();
        $header = SchProdHeader::query()->create([
            'prod_id' => 'prod-rebuild-test',
            'schedule_date' => '2026-10-22',
            'shift' => 'Shift 1',
            'revisi' => 0,
        ]);
        SchProd::query()->create([
            'schprod_id' => $header->prod_id,
            'no_urut' => 1,
            'id_barang' => 101,
            'wip_code' => 'WIP-001',
            'meter' => 123.5,
            'qty_roll' => 100,
        ]);

        Artisan::call('sch-join-wip:rebuild', ['--dry-run' => true]);
        $this->assertSame(0, SchJoinWip::query()->count());
        $this->assertStringContainsString('dibuat: 1', Artisan::output());

        Artisan::call('sch-join-wip:rebuild');
        Artisan::call('sch-join-wip:rebuild');
        $this->assertSame(1, SchJoinWip::query()->count());
        $this->assertStringContainsString('dilewati: 1', Artisan::output());
    }

    public function test_merge_split_rows_dry_run_is_safe_and_merge_is_idempotent(): void
    {
        $this->createItemMaster();
        $header = SchProdHeader::query()->create([
            'prod_id' => 'prod-split-merge-test',
            'schedule_date' => '2026-10-22',
            'shift' => 'Shift 1',
            'revisi' => 0,
        ]);
        foreach ([
            ['start_time' => '08:55:00', 'finish_time' => '10:30:00'],
            ['start_time' => '10:45:00', 'finish_time' => '11:03:00'],
        ] as $index => $times) {
            $row = SchProd::query()->create([
                'schprod_id' => $header->prod_id,
                'no_urut' => $index + 1,
                'row_type' => 'product',
                'start_time' => $times['start_time'],
                'finish_time' => $times['finish_time'],
                'time_status' => 'scheduled',
                'id_barang' => 101,
                'no_setting' => 'SET-1',
                'customer' => 'Customer',
                'model' => 'Model',
                'fabric_code' => 'FABRIC-CODE-1',
                'fabric' => 'Fabric',
                'color' => 'Color',
                'ft' => 'FT-1',
                'foam' => 'Foam',
                'wip_code' => 'WIP-001',
                'foam_code' => 'ABC12314503.2',
                'foam_alt' => 'Alt',
                'scrim_code' => 'SCR-1',
                'qty_roll' => 1800 / 33,
                'speed' => 24.75,
                'meter' => 1800,
                'roll' => 33,
            ]);
            DB::transaction(fn () => app(SchJoinWipSyncService::class)->sync($row));
        }

        Artisan::call('sch-prod:merge-split-rows', ['--dry-run' => true]);
        $report = Artisan::output();
        $this->assertSame(2, SchProd::query()->products()->where('schprod_id', $header->prod_id)->count());
        $this->assertSame(2, SchJoinWip::query()->count());
        $this->assertStringContainsString('3600.00', $report);
        $this->assertStringContainsString('1800.00', $report);

        Artisan::call('sch-prod:merge-split-rows');
        Artisan::call('sch-prod:merge-split-rows');

        $product = SchProd::query()->products()->where('schprod_id', $header->prod_id)->firstOrFail();
        $this->assertSame(1, SchProd::query()->products()->where('schprod_id', $header->prod_id)->count());
        $this->assertEqualsWithDelta(1800.0, $product->segments->sum('meter'), 0.001);
        $this->assertSame(33, $product->segments->sum('roll'));
        $this->assertSame(1, SchJoinWip::query()->count());
        $this->assertEqualsWithDelta(1800.0, SchJoinWip::query()->firstOrFail()->meter, 0.001);
    }

    public function test_merge_split_rows_reports_and_preserves_rows_with_activity(): void
    {
        $this->createItemMaster();
        $header = SchProdHeader::query()->create([
            'prod_id' => 'prod-active-split-test',
            'schedule_date' => '2026-10-22',
            'shift' => 'Shift 1',
            'revisi' => 0,
        ]);
        foreach ([
            ['start_time' => '08:55:00', 'finish_time' => '10:30:00'],
            ['start_time' => '10:45:00', 'finish_time' => '11:03:00'],
        ] as $index => $times) {
            $row = SchProd::query()->create([
                'schprod_id' => $header->prod_id,
                'no_urut' => $index + 1,
                'id_barang' => 101,
                'wip_code' => 'WIP-001',
                'meter' => 1800,
                'roll' => 33,
                'qty_roll' => 1800 / 33,
                'start_time' => $times['start_time'],
                'finish_time' => $times['finish_time'],
            ]);
            DB::transaction(fn () => app(SchJoinWipSyncService::class)->sync($row));
        }
        SchJoinWip::query()->firstOrFail()->update(['actual_meter' => 1]);

        Artisan::call('sch-prod:merge-split-rows');

        $this->assertSame(2, SchProd::query()->products()->where('schprod_id', $header->prod_id)->count());
        $this->assertSame(2, SchJoinWip::query()->count());
        $this->assertStringContainsString('ada aktivitas', Artisan::output());
    }

    public function test_schedule_list_hides_unrequested_columns_and_keeps_join_wip_data(): void
    {
        $this->createItemMaster();
        app(SchProdScheduleService::class)->create($this->scheduleData(), null);

        $productionView = app(SchProdController::class)
            ->index(Request::create('/sch-prod', 'GET'));
        $joinWipView = app(SchJoinWipController::class)
            ->index(Request::create('/sch-join-wip', 'GET'));

        $this->assertSame('sch-prod.index', $productionView->name());
        $this->assertSame('WIP-001', $productionView->getData()['headers']->first()->products->first()->wip_code);
        $productionTemplate = file_get_contents(resource_path('views/sch-prod/index.blade.php'));
        preg_match_all('/<th\b([^>]*)>(.*?)<\/th>/s', $productionTemplate, $matches, PREG_SET_ORDER);
        $productionColumns = collect($matches)->map(fn (array $match): array => [
            'label' => trim(preg_replace('/\s+/', ' ', strip_tags($match[2]))),
            'hidden' => str_contains($match[1], 'hidden'),
        ]);
        foreach (['Tipe', 'Fabric Code', 'WIP Code', 'Stok WIP (m)', 'Tricot', 'Act R'] as $hiddenColumn) {
            $this->assertTrue($productionColumns->contains(
                fn (array $column): bool => $column['label'] === $hiddenColumn && $column['hidden'],
            ), "{$hiddenColumn} should be hidden from the production schedule list.");
        }
        foreach (['No.', 'Start', 'Finish', 'No. ID', 'No. Sett', 'Customer', 'Fabric', 'Color', 'FT', 'Foam', 'Size Foam', 'Meter', 'Roll', 'Aktual', 'Remark'] as $visibleColumn) {
            $this->assertTrue($productionColumns->contains(
                fn (array $column): bool => $column['label'] === $visibleColumn && ! $column['hidden'],
            ), "{$visibleColumn} should remain visible in the production schedule list.");
        }
        $startColumnIndex = $productionColumns->search(fn (array $column): bool => $column['label'] === 'Start');
        $finishColumnIndex = $productionColumns->search(fn (array $column): bool => $column['label'] === 'Finish');
        $this->assertSame($startColumnIndex + 1, $finishColumnIndex);
        $productionForm = file_get_contents(resource_path('views/sch-prod/form.blade.php'));
        $this->assertNotFalse($productionForm);
        $formFabricCodeColumn = strpos($productionForm, '>Fabric Code</th>');
        $formFabricColumn = strpos($productionForm, '>Fabric</th>');
        $this->assertNotFalse($formFabricCodeColumn);
        $this->assertNotFalse($formFabricColumn);
        $this->assertLessThan($formFabricColumn, $formFabricCodeColumn);
        $this->assertStringContainsString('data-field="fabric_code" maxlength="255"', $productionForm);
        $this->assertStringNotContainsString('data-field="fabric_code" maxlength="255" readonly', $productionForm);
        $this->assertStringNotContainsString('data-fabric-code-toggle', $productionForm);
        $this->assertSame('sch-join-wip.index', $joinWipView->name());
        $this->assertSame('WIP-001', $joinWipView->getData()['headers']->first()->items->first()->wip_code);
    }

    public function test_schedule_print_hides_fabric_code_and_data_sheet_keeps_it(): void
    {
        $pdfView = file_get_contents(resource_path('views/pdf/reports/sch-prod.blade.php'));
        $this->assertNotFalse($pdfView);
        $this->assertStringContainsString('>FABRIC</TH>', strtoupper($pdfView));
        $this->assertStringNotContainsString('FABRIC CODE', strtoupper($pdfView));

        $workbook = (new SchProdExport(collect(), []))->workbook();
        $this->assertSame('Fabric Code', $workbook->getSheetByName('DATA')->getCell('H1')->getValue());
        $workbook->disconnectWorksheets();
    }

    public function test_schedule_edit_route_resolves_the_production_row_identifier(): void
    {
        $request = Request::create('/sch-prod/1/edit', 'GET');
        $matchedRoute = Route::getRoutes()->match($request);

        $this->assertSame('sch-prod.edit', $matchedRoute->getName());
        $this->assertSame('1', $matchedRoute->parameter('schProd'));
    }

    public function test_schedule_form_prefers_validation_input_for_revisions(): void
    {
        $form = file_get_contents(resource_path('views/sch-prod/form.blade.php'));

        $this->assertStringContainsString("const initialItems = @json(old('items', \$initialItems));", $form);
    }

    public function test_join_wip_exports_use_the_production_print_for_the_matching_schedule(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData();
        $data['items'][] = [
            'production_type' => 'trial',
            'id_barang' => 'TRIAL',
            'no_setting' => 'TRIAL-TEST',
            'start_time' => '08:36',
            'process_minutes' => 21,
            'wip_code' => 'TRIAL-WIP',
        ];
        $header = app(SchProdScheduleService::class)->create($data, null);
        $header->load(['items' => fn ($query) => $query->with('joinWip')->orderBy('no_urut')]);
        app(SchProdDisplayService::class)->prepare(collect([$header]));
        $qrPath = ScheduleQrCode::filePath((string) $header->prod_id);
        $joinWipQrCode = ScheduleCode::toJoinWip((string) $header->prod_id);
        $joinWipQrPath = ScheduleQrCode::filePath($joinWipQrCode);

        try {
            $printSchedules = app(SchProdPrintFormatter::class)->prepare(collect([$header]));
            $productionWorkbook = (new SchProdExport($printSchedules, []))->workbook();
            /** @var array<int, Drawing> $productionDrawings */
            $productionDrawings = iterator_to_array($productionWorkbook->getSheet(0)->getDrawingCollection());
            $productionDataRows = collect($productionWorkbook->getSheet(1)->toArray(null, false, false, false))->skip(1);
            $trialRow = $productionDataRows->first(fn (array $row): bool => ($row[2] ?? '') === 'trial');
            $this->assertNotNull($trialRow);
            $this->assertStringContainsString('08:36', $trialRow[1]);
            $productionScheduleRows = collect($productionWorkbook->getSheet(0)->toArray(null, false, false, false))
                ->skip(6);
            $trialScheduleRow = $productionScheduleRows->first(fn (array $row): bool => ($row[3] ?? '') === 'TRIAL');
            $this->assertNotNull($trialScheduleRow);
            $this->assertSame('TRIAL', $trialScheduleRow[4]);

            $qrDrawings = collect($productionDrawings)
                ->filter(fn (Drawing $drawing): bool => str_contains($drawing->getDescription(), 'QR'));
            $this->assertCount(3, $productionDrawings);
            $this->assertCount(2, $qrDrawings);
            $this->assertSame('O14', $qrDrawings
                ->first(fn (Drawing $drawing): bool => str_contains($drawing->getDescription(), 'Join WIP'))
                ->getCoordinates());
            $this->assertSame($joinWipQrPath, $qrDrawings
                ->first(fn (Drawing $drawing): bool => str_contains($drawing->getDescription(), 'Join WIP'))
                ->getPath());
            $this->assertSame('O14', $qrDrawings
                ->first(fn (Drawing $drawing): bool => str_contains($drawing->getDescription(), 'Join Fabric'))
                ->getCoordinates());
            $this->assertSame($qrPath, $qrDrawings
                ->first(fn (Drawing $drawing): bool => str_contains($drawing->getDescription(), 'Join Fabric'))
                ->getPath());
            $this->assertSame('A'.(10 + $printSchedules->first()['rows']->count()), collect($productionDrawings)
                ->first(fn (Drawing $drawing): bool => str_ends_with($drawing->getPath(), '.emf'))
                ->getCoordinates());
            $joinWipExcel = app(SchJoinWipController::class)
                ->export(Request::create('/sch-join-wip/export', 'GET'));
            $this->assertStringContainsString(
                'SCHEDULE_PRODUCTION_20261022_SHIFT1_REV0.xlsx',
                $joinWipExcel->headers->get('Content-Disposition'),
            );
            ob_start();
            $joinWipExcel->sendContent();
            $excelContent = ob_get_clean();
            $this->assertStringStartsWith('PK', $excelContent);
            $excelPath = tempnam(sys_get_temp_dir(), 'join-wip-production-export-');
            file_put_contents($excelPath, $excelContent);
            $joinWipWorkbook = IOFactory::load($excelPath);
            $normalizePrintRows = fn ($workbook): array => array_map(
                fn (array $row): array => array_map(
                    fn ($value) => $value === '' ? null : $value,
                    $row,
                ),
                $workbook->getSheet(0)->toArray(null, false, false, false),
            );
            $this->assertSame(
                $normalizePrintRows($productionWorkbook),
                $normalizePrintRows($joinWipWorkbook),
            );
            $this->assertCount(2, collect($joinWipWorkbook->getSheet(0)->getDrawingCollection())
                ->filter(fn (Drawing $drawing): bool => str_contains($drawing->getDescription(), 'QR')));
            $joinWipWorkbook->disconnectWorksheets();
            @unlink($excelPath);

            $joinWipPage = app(SchJoinWipController::class)->index(Request::create('/sch-join-wip', 'GET'));
            $this->assertArrayNotHasKey('qrCodes', $joinWipPage->getData());
            $joinWipView = file_get_contents(resource_path('views/sch-join-wip/index.blade.php'));
            $this->assertNotFalse($joinWipView);
            $this->assertStringContainsString('ScheduleCode::toJoinWip($header->prod_id)', $joinWipView);

            $productionPdf = app(SchProdController::class)->exportSchedulePdf(
                (string) $header->prod_id,
                app(PdfReport::class),
            );
            $joinWipPdf = app(SchJoinWipController::class)->exportPdf(
                Request::create('/sch-join-wip/export/pdf', 'GET'),
                app(PdfReport::class),
            );

            $this->assertStringStartsWith('%PDF-', $productionPdf->getContent());
            $this->assertStringStartsWith('%PDF-', $joinWipPdf->getContent());
            $productionPdfDisposition = $productionPdf->headers->get('Content-Disposition');
            $joinWipPdfDisposition = $joinWipPdf->headers->get('Content-Disposition');
            $this->assertSame($productionPdfDisposition, $joinWipPdfDisposition);
            $productionView = file_get_contents(resource_path('views/pdf/reports/sch-prod.blade.php'));
            $this->assertNotFalse($productionView);
            $this->assertStringContainsString('JOIN WIP', $productionView);
            $this->assertStringContainsString('JOIN FABRIC', $productionView);
            $this->assertStringContainsString('Notes :', $productionView);
            $this->assertStringNotContainsString('sch-join-wip', $productionView);
            $productionWorkbook->disconnectWorksheets();
        } finally {
            if (file_exists($qrPath)) {
                unlink($qrPath);
            }
            if (file_exists($joinWipQrPath)) {
                unlink($joinWipQrPath);
            }
        }
    }

    public function test_schedule_card_routes_are_registered_for_exports_and_schedule_archive(): void
    {
        $excelRoute = Route::getRoutes()->match(Request::create('/sch-prod/schedule/prod-test/export', 'GET'));
        $pdfRoute = Route::getRoutes()->match(Request::create('/sch-prod/schedule/prod-test/pdf', 'GET'));
        $archiveRoute = Route::getRoutes()->match(Request::create('/sch-prod/schedule/prod-test', 'DELETE'));
        $restoreRoute = Route::getRoutes()->match(Request::create('/sch-prod/schedule/prod-test/restore', 'POST'));
        $permanentDeleteRoute = Route::getRoutes()->match(Request::create('/sch-prod/schedule/prod-test/permanent-delete', 'DELETE'));

        $this->assertSame('sch-prod.schedule.export', $excelRoute->getName());
        $this->assertSame('sch-prod.schedule.pdf', $pdfRoute->getName());
        $this->assertSame('sch-prod.schedule.archive', $archiveRoute->getName());
        $this->assertSame('sch-prod.schedule.restore', $restoreRoute->getName());
        $this->assertSame('sch-prod.schedule.permanent-delete', $permanentDeleteRoute->getName());
    }

    public function test_archiving_schedule_card_preserves_all_rows_and_join_wip_records(): void
    {
        $this->createItemMaster();
        $header = app(SchProdScheduleService::class)->create($this->scheduleData(), null);
        $row = SchProd::query()->firstOrFail();
        $rowCount = SchProd::query()->count();
        $this->assertGreaterThan(0, DB::table('sch_prod_segments')->where('sch_prod_id', $row->id)->count());

        app(SchProdScheduleService::class)->archiveSchedule($header->prod_id);

        $this->assertNotNull($header->fresh()->archived_at);
        $this->assertSame(1, DB::table('sch_prod_headers')->count());
        $this->assertSame($rowCount, SchProd::query()->count());
        $this->assertSame(1, SchJoinWip::query()->count());
        $this->assertGreaterThan(0, DB::table('sch_prod_segments')->count());

        $this->assertTrue(app(SchProdScheduleService::class)->restoreSchedule($header->prod_id));
        $this->assertNull($header->fresh()->archived_at);
    }

    public function test_deleting_production_row_removes_its_segments(): void
    {
        $this->createItemMaster();
        $header = app(SchProdScheduleService::class)->create($this->scheduleData(), null);
        $row = SchProd::query()->firstOrFail();
        $this->assertGreaterThan(0, DB::table('sch_prod_segments')->where('sch_prod_id', $row->id)->count());

        app(SchProdScheduleService::class)->deleteRow($row);

        $this->assertSame(0, DB::table('sch_prod_segments')->where('sch_prod_id', $row->id)->count());
        $this->assertDatabaseHas('sch_prod_headers', ['prod_id' => $header->prod_id]);
        $this->assertDatabaseMissing('sch_prods', ['id' => $row->id]);
    }

    public function test_schedule_with_join_wip_activity_can_be_archived_and_restored(): void
    {
        $this->createItemMaster();
        $header = app(SchProdScheduleService::class)->create($this->scheduleData(), null);
        SchJoinWip::query()->firstOrFail()->update(['actual_meter' => 1]);

        app(SchProdScheduleService::class)->archiveSchedule($header->prod_id);
        $this->assertSame(1, DB::table('sch_prod_headers')->count());
        $this->assertSame(1, SchJoinWip::query()->where('actual_meter', 1)->count());
        $this->assertTrue(app(SchProdScheduleService::class)->restoreSchedule($header->prod_id));
    }

    public function test_delete_join_wip_row_cleans_canceled_entries_before_parent_delete(): void
    {
        $this->createItemMaster();
        $header = app(SchProdScheduleService::class)->create($this->scheduleData(), null);
        $product = $header->products()->where('row_type', 'product')->firstOrFail();
        $joinWip = SchJoinWip::query()->where('sch_prod_id', $product->id)->firstOrFail();

        DB::table('join_wip_entries')->insert([
            'sch_join_wip_id' => $joinWip->id,
            'wip_code' => $joinWip->wip_code,
            'actual_meter' => 60,
            'good_meter' => 60,
            'canceled_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(SchJoinWipSyncService::class)->deleteForProductionRow($product);

        $this->assertDatabaseMissing('join_wip_entries', ['sch_join_wip_id' => $joinWip->id]);
        $this->assertDatabaseMissing('sch_join_wips', ['id' => $joinWip->id]);
    }

    public function test_archived_schedule_cannot_be_restored_while_an_active_revision_exists(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $archivedHeader = $service->create($this->scheduleData(), null);
        $service->archiveSchedule($archivedHeader->prod_id);
        $activeHeader = $service->create($this->scheduleData(), null);

        $this->assertFalse($service->restoreSchedule($archivedHeader->prod_id));
        $this->assertNotNull($archivedHeader->fresh()->archived_at);
        $this->assertNull($activeHeader->fresh()->archived_at);
    }

    public function test_schedule_index_separates_active_and_archived_schedules(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $header = $service->create($this->scheduleData(), null);
        $controller = app(SchProdController::class);

        $activeView = $controller->index(Request::create('/sch-prod', 'GET'));
        $this->assertSame(
            [$header->prod_id],
            $activeView->getData()['headers']->getCollection()->pluck('prod_id')->all(),
        );

        $service->archiveSchedule($header->prod_id);
        $archivedView = $controller->index(Request::create('/sch-prod?show_archived=1', 'GET'));
        $this->assertSame(
            [$header->prod_id],
            $archivedView->getData()['headers']->getCollection()->pluck('prod_id')->all(),
        );
        $this->assertTrue($archivedView->getData()['headers']->getCollection()->first()->can_permanently_delete);
        $this->assertSame(
            [],
            $controller->index(Request::create('/sch-prod', 'GET'))
                ->getData()['headers']->getCollection()->pluck('prod_id')->all(),
        );
    }

    public function test_permanently_deleting_archived_production_schedule_removes_all_revisions(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $firstRevision = $service->create($this->scheduleData(), null);
        $latestRevision = $service->create($this->scheduleData(), null);
        $service->archiveSchedule($latestRevision->prod_id);

        $this->assertTrue($service->canPermanentlyDeleteSchedule($latestRevision));
        $service->permanentlyDeleteSchedule($latestRevision->prod_id);

        $this->assertSame(0, DB::table('sch_prod_headers')->count());
        $this->assertSame(0, SchProd::query()->count());
        $this->assertSame(0, SchJoinWip::query()->count());
        $this->assertSame(0, DB::table('sch_prod_segments')->count());
    }

    public function test_archived_production_schedule_with_join_wip_activity_is_cleaned_on_permanent_delete(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $header = $service->create($this->scheduleData(), null);
        SchJoinWip::query()->firstOrFail()->update(['actual_meter' => 1]);
        $service->archiveSchedule($header->prod_id);

        $this->assertTrue($service->canPermanentlyDeleteSchedule($header));
        $service->permanentlyDeleteSchedule($header->prod_id);

        $this->assertDatabaseMissing('sch_prod_headers', ['prod_id' => $header->prod_id]);
        $this->assertSame(0, SchJoinWip::query()->count());
    }

    public function test_archived_production_schedule_with_stale_production_actual_is_cleaned_on_permanent_delete(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $header = $service->create($this->scheduleData(), null);
        SchProd::query()->where('row_type', 'product')->firstOrFail()->update(['actual_meter' => 1]);
        $service->archiveSchedule($header->prod_id);

        $this->assertTrue($service->canPermanentlyDeleteSchedule($header));
        $service->permanentlyDeleteSchedule($header->prod_id);

        $this->assertDatabaseMissing('sch_prod_headers', ['prod_id' => $header->prod_id]);
    }

    private function createItemMaster(string|int $id = 101): void
    {
        ItemMaster::query()->create([
            'id_barang' => $id,
            'id_setting' => 'SET-1',
            'customer' => 'Customer',
            'model' => 'Model',
            'fabric_code' => 'FABRIC-CODE-1',
            'fabric' => 'Fabric',
            'color' => 'Color',
            'foam' => 'Foam',
            'ft' => 'FT-1',
            'backing' => 'Scrim',
            'wip_code' => 'WIP-001',
            'foam_code' => 'ABC12314503.2',
            'foam_alt' => 'Alt',
            'foam_width' => null,
            'scrim_code' => 'SCR-1',
            'scrim_width' => '1500',
            'qty_roll' => 100,
            'speed' => 50,
        ]);
    }

    private function scheduleData(string $date = '2026-10-22', float $meter = 123.5): array
    {
        return [
            'schedule_date' => $date,
            'shift' => 'Shift 1',
            'items' => [[
                'id_barang' => 101,
                'wip_code' => 'WIP-001',
                'meter' => $meter,
                'qty_roll' => 100,
                'speed' => 35,
                'start_time' => '08:00',
                'finish_time' => '09:00',
            ]],
        ];
    }
}
