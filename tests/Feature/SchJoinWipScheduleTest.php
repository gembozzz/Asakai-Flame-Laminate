<?php

namespace Tests\Feature;

use App\Exports\SchJoinWipExport;
use App\Exports\SchProdExport;
use App\Http\Controllers\SchJoinWipController;
use App\Http\Controllers\SchProdController;
use App\Http\Requests\SchProdScheduleRequest;
use App\Models\ItemMaster;
use App\Models\SchJoinWip;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Services\SchJoinWipPresentationService;
use App\Services\SchJoinWipStockAvailabilityService;
use App\Services\SchJoinWipSyncService;
use App\Services\SchProdDisplayService;
use App\Services\SchProdScheduleService;
use App\Services\SchProdTimeCalculator;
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
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SchJoinWipScheduleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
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

        Schema::create('sch_prod_headers', function (Blueprint $table): void {
            $table->id();
            $table->string('prod_id')->unique();
            $table->date('schedule_date');
            $table->string('shift');
            $table->unsignedInteger('revisi')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['schedule_date', 'shift', 'revisi']);
        });

        Schema::create('sch_prods', function (Blueprint $table): void {
            $table->id();
            $table->string('schprod_id');
            $table->unsignedInteger('no_urut')->nullable();
            $table->string('row_type', 16)->default('product');
            $table->string('break_label', 32)->nullable();
            $table->time('start_time')->nullable();
            $table->time('finish_time')->nullable();
            $table->string('time_status', 32)->nullable();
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
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('sch_prod_segments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sch_prod_id')
                ->constrained('sch_prods')
                ->restrictOnDelete();
            $table->unsignedInteger('seq');
            $table->string('segment_type', 16)->default('process');
            $table->time('start_time');
            $table->time('finish_time');
            $table->decimal('meter', 10, 2)->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->timestamps();
            $table->unique(['sch_prod_id', 'seq']);
        });

        Schema::create('sch_join_wips', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_id')->unique();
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
        Schema::dropIfExists('sch_prod_segments');
        Schema::dropIfExists('sch_wips');
        Schema::dropIfExists('sch_wip_headers');
        Schema::dropIfExists('sch_join_wips');
        Schema::dropIfExists('sch_prods');
        Schema::dropIfExists('sch_prod_headers');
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
        $this->assertSame('FABRIC-CODE-1', $production->fabric_code);
        $this->assertSame($production->id, $joinWip->sch_prod_id);
        $this->assertSame('WIP-001', $joinWip->wip_code);
        $this->assertSame('1450', $joinWip->width);
        $this->assertSame('3.2', $joinWip->thickness);
        $this->assertEqualsWithDelta(123.5, $joinWip->meter, 0.000001);
        $this->assertSame(2, $joinWip->roll);
    }

    public function test_production_schedule_shift_is_restricted_to_the_supported_values(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData();
        $data['shift'] = 'Shift 3';
        $validator = Validator::make($data, (new SchProdScheduleRequest)->rules());

        $this->assertTrue($validator->errors()->has('shift'));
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

        $result = app(SchProdController::class)->itemMasterList()->getData(true);

        $this->assertSame(3, $result['recordsTotal']);
        $this->assertSame(3, $result['recordsFiltered']);
        $this->assertSame(['1', '2', '10'], array_column($result['data'], 'id_barang'));
        $this->assertSame('WIP-001', $result['data'][0]['wip_code']);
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

        $validated = Validator::make($data, (new SchProdScheduleRequest)->rules())->validate();
        app(SchProdScheduleService::class)->create($validated, null);

        $this->assertSame('AF-101', SchProd::query()->firstOrFail()->id_barang);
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

    public function test_join_wip_activity_blocks_changing_wip_spec_and_deleting_production_row(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $header = $service->create($this->scheduleData(), null);
        $row = SchProd::query()->firstOrFail();
        SchJoinWip::query()->where('sch_prod_id', $row->id)->update(['actual_meter' => 10]);

        $changed = $this->scheduleData();
        $changed['items'][0]['wip_code'] = 'WIP-CHANGED';
        try {
            $service->revise($header, $changed, null);
            $this->fail('A schedule with Join WIP activity must not change its WIP specification.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }

        try {
            $service->deleteRow($row);
            $this->fail('A production row with Join WIP activity must not be deleted.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Hapus aktivitas Join WIP', $exception->errors()['items'][0]);
        }
    }

    public function test_join_wip_activity_blocks_specification_changes(): void
    {
        $this->createItemMaster();
        $service = app(SchProdScheduleService::class);
        $header = $service->create($this->scheduleData(), null);
        SchJoinWip::query()->firstOrFail()->update(['actual_meter' => 1]);
        ItemMaster::query()->where('id_barang', 101)->update(['foam_code' => 'ABC12316004.0']);

        try {
            $service->revise($header, $this->scheduleData(), null);
            $this->fail('A WIP specification with activity must not be changed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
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
        $this->assertSame('10:25', $items[1]->start_time);
        $this->assertSame('10:26', $items[1]->finish_time);
    }

    public function test_example_meter_speed_and_preparation_produce_expected_duration(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData(meter: 500);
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

    public function test_schedule_times_flag_rows_that_do_not_fit_before_overtime_end(): void
    {
        $this->createItemMaster();
        $data = $this->scheduleData(meter: 506);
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
        $this->assertNull($items[0]->finish_time);
        $this->assertSame('needs_reschedule', $items[0]->time_status);
        $this->assertNull($items[1]->start_time);
        $this->assertSame('needs_reschedule', $items[1]->time_status);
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
            'speed' => 22.5,
            'start_time' => '11:11',
            'finish_time' => '12:22',
            'segments' => [['start_time' => '00:00', 'finish_time' => '00:01', 'meter' => 99999, 'roll' => 999]],
        ];

        $header = app(SchProdScheduleService::class)->create($data, null);
        $products = $header->products;
        $splitProduct = $products->last();
        $segments = $splitProduct->segments;

        $this->assertSame('08:55', substr((string) $splitProduct->start_time, 0, 5));
        $this->assertSame('10:40', substr((string) $splitProduct->finish_time, 0, 5));
        $this->assertCount(2, $segments);
        $this->assertSame('08:55', substr((string) $segments[0]->start_time, 0, 5));
        $this->assertSame('10:00', substr((string) $segments[0]->finish_time, 0, 5));
        $this->assertSame('10:25', substr((string) $segments[1]->start_time, 0, 5));
        $this->assertSame('10:40', substr((string) $segments[1]->finish_time, 0, 5));
        $this->assertEqualsWithDelta(1800.0, $segments->sum('meter'), 0.001);
        $this->assertSame(33, $segments->sum('roll'));
        $this->assertEqualsWithDelta(1885.0, $products->sum('meter'), 0.001);
        $this->assertSame(118, $products->sum('roll'));
        $this->assertSame(1, SchProd::query()->where('row_type', 'break')->where('break_label', 'Break')->count());
        $this->assertSame(1, SchProd::query()->where('row_type', 'break')->where('break_label', 'JSU')->where('start_time', '10:10')->count());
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
        $this->assertSame('10:00', substr((string) $displaySplit->first()->finish_time, 0, 5));
        $this->assertSame('10:25', substr((string) $displaySplit->last()->start_time, 0, 5));
        $this->assertSame('10:40', substr((string) $displaySplit->last()->finish_time, 0, 5));
        $this->assertSame(['Asakai', 'JSU', 'Break', 'JSU'], $displayRows
            ->where('row_type', 'break')
            ->pluck('break_label')
            ->values()
            ->all());
        $this->assertSame(range(1, $displayRows->count()), $displayRows->pluck('no_urut')->all());
        $this->assertEqualsWithDelta((float) $products->sum('meter'), $displayProducts->sum('meter'), 0.001);
        $this->assertSame((int) $products->sum('roll'), $displayProducts->sum('roll'));
    }

    public function test_schedule_form_uses_read_only_pause_rows_without_segment_preview(): void
    {
        $form = file_get_contents(resource_path('views/sch-prod/form.blade.php'));
        $scheduleList = file_get_contents(resource_path('views/sch-prod/index.blade.php'));

        $this->assertStringNotContainsString('schedule-preview-row', $form);
        $this->assertStringNotContainsString('Pratinjau segmen', $form);
        $this->assertStringNotContainsString('sch-prod-total-meter', $form);
        $this->assertStringNotContainsString('move-sch-prod-row-up', $form);
        $this->assertStringNotContainsString('move-sch-prod-row-down', $form);
        $this->assertStringContainsString("field === 'remark'", $form);
        $this->assertStringContainsString('? pause.label', $form);
        $this->assertStringContainsString('input.removeAttribute(\'name\')', $form);
        $this->assertStringContainsString('input.removeAttribute(\'placeholder\')', $form);
        $this->assertStringContainsString('input.disabled = true', $form);
        $this->assertStringContainsString('input.tabIndex = -1', $form);
        $this->assertStringContainsString("pauseRow.querySelector('[data-field=\"start_time\"]').value = pause.start", $form);
        $this->assertStringNotContainsString('rows.replaceChildren()', $form);
        $this->assertStringContainsString('rows.insertBefore(event.node, referenceNode)', $form);
        $this->assertStringContainsString('focusedElement.focus({ preventScroll: true })', $form);
        $this->assertStringContainsString('parentRow.cloneNode(true)', $form);
        $this->assertStringContainsString('sch-prod-continuation-row', $form);
        $this->assertStringContainsString('input.disabled = true', $form);
        $this->assertStringContainsString('input.removeAttribute(\'name\')', $form);
        $this->assertStringContainsString('id="sch-prod-summary-meter"', $form);
        $this->assertStringContainsString('id="sch-prod-summary-roll"', $form);
        $this->assertStringContainsString('data-field="preparation_menit"', $form);
        $this->assertStringContainsString('data-field="process_minutes"', $form);
        $this->assertStringContainsString('data-field="duration_minutes"', $form);
        $this->assertStringContainsString('ceil(Meter ÷ Speed (m/menit)) + Preparation (menit)', $form);
        $this->assertStringNotContainsString('Persiapan ·', $form);
        $this->assertStringNotContainsString('_schProdPreparationRows', $form);
        $this->assertStringContainsString('continuationRows.slice(continuationCount).forEach', $form);
        $this->assertStringContainsString('activeRows.reduce', $form);
        $this->assertStringContainsString('row.dataset.totalMeter = item.total_meter ?? item.meter', $form);
        $this->assertStringContainsString('items[${index}][total_meter]', $form);
        $this->assertStringContainsString('items[${index}][product_group]', $form);
        $this->assertStringContainsString('function commitTotalInput(input)', $form);
        $this->assertStringContainsString("addEventListener('change'", $form);
        $this->assertStringContainsString("activeInput.dataset.pendingTotal === 'true'", $form);
        $breakLabelPosition = strpos($scheduleList, '<td class="px-3 py-1 text-xs font-medium {{ $pauseClass }}">{{ $item->break_label }}</td>');
        $breakRowStart = strrpos(substr($scheduleList, 0, $breakLabelPosition), '@else');
        $this->assertNotFalse($breakRowStart);
        $breakRowEnd = strpos($scheduleList, '@endif', $breakLabelPosition);
        $breakRow = substr($scheduleList, $breakRowStart, $breakRowEnd - $breakRowStart);
        $this->assertSame(17, substr_count($breakRow, '<td '));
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
            'speed' => 22.5,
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
            ['process', '07:30', '07:57', 500.0, 20],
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
            ['process', '07:30', '10:00', 0, 0],
            ['process', '10:25', '11:25', 30.0, 30],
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
        $this->assertSame('10:00', $crossing['products'][0]['segments'][0]['finish_time']);
        $this->assertSame('10:25', $crossing['products'][0]['segments'][1]['start_time']);
        $this->assertSame('12:05', $crossing['products'][0]['segments'][1]['finish_time']);
        $this->assertSame('13:20', $crossing['products'][0]['segments'][2]['start_time']);
        $this->assertSame('13:55', $crossing['products'][0]['finish_time']);
        $this->assertSame('13:55', $crossing['products'][1]['start_time']);

        $short = $calculator->calculate([
            ['roll' => 150, 'speed' => 1, 'meter' => 150, 'qty_roll' => 1],
            ['roll' => 1, 'speed' => 1, 'meter' => 1, 'qty_roll' => 1],
        ]);
        $this->assertSame('10:00', $short['products'][0]['finish_time']);
        $this->assertSame('10:25', $short['products'][1]['start_time']);
        $this->assertCount(1, $short['products'][0]['segments']);

        $noPause = $calculator->calculate([
            ['roll' => 30, 'speed' => 1, 'meter' => 30, 'qty_roll' => 1],
        ]);
        $this->assertSame('08:00', $noPause['products'][0]['finish_time']);
        $this->assertCount(1, $noPause['products'][0]['segments']);

        $idFour = $calculator->calculate([
            ['roll' => 188, 'speed' => 1200 / 188, 'meter' => 1200, 'qty_roll' => 1200 / 188],
        ])['products'][0];
        $this->assertSame([
            ['start_time' => '07:30', 'finish_time' => '10:00'],
            ['start_time' => '10:25', 'finish_time' => '11:03'],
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
            ['roll' => 20, 'speed' => 780 / 167, 'meter' => 780, 'qty_roll' => 39],
        ])['products'][0]['segments'];
        $this->assertSame([[18, 700.6], [2, 79.4]], array_map(
            fn (array $segment): array => [$segment['roll'], $segment['meter']],
            $quantityAllocation,
        ));

        $fixture = json_decode(file_get_contents(base_path('tests/fixtures/sch-prod-schedule.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertEquals($fixture['expected'], $calculator->calculate($fixture['items']));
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
        $this->assertSame('10:36', substr((string) $revision->products->last()->start_time, 0, 5));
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
        $this->assertSame(60.0, $availability[3]['previous_need']);
        $this->assertSame('Kurang 10 m', $availability[3]['status']);
        $this->assertSame('-', $availability[2]['status']);
        $this->assertSame(1, $availability[1]['available_rolls']);
        $this->assertSame('Belum ada stok', $availability[4]['status']);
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
        $this->assertSame('500 m', $rows->first()->scheduleStatus());
        $availability = app(SchJoinWipStockAvailabilityService::class)->calculate($rows);
        $this->assertEqualsWithDelta(780.0, $availability[$rows->first()->id]['remaining_need'], 0.000001);
        $this->assertSame('Cukup', $availability[$rows->first()->id]['status']);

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
            ['start_time' => '08:55:00', 'finish_time' => '10:00:00'],
            ['start_time' => '10:25:00', 'finish_time' => '10:40:00'],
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
            ['start_time' => '08:55:00', 'finish_time' => '10:00:00'],
            ['start_time' => '10:25:00', 'finish_time' => '10:40:00'],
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

    public function test_schedule_pages_render_wip_code_stock_and_read_only_join_wip_columns(): void
    {
        $this->createItemMaster();
        app(SchProdScheduleService::class)->create($this->scheduleData(), null);

        $productionView = app(SchProdController::class)
            ->index(Request::create('/sch-prod', 'GET'));
        $joinWipView = app(SchJoinWipController::class)
            ->index(Request::create('/sch-join-wip', 'GET'));

        $this->assertSame('sch-prod.index', $productionView->getName());
        $this->assertSame('WIP-001', $productionView->getData()['headers']->first()->products->first()->wip_code);
        $productionTemplate = file_get_contents(resource_path('views/sch-prod/index.blade.php'));
        preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $productionTemplate, $matches);
        $productionColumns = array_map(fn (string $column): string => trim($column), $matches[1]);
        foreach (['Model', 'Foam Code', 'Foam Alt', 'Qty Roll', 'Speed'] as $hiddenColumn) {
            $this->assertNotContains($hiddenColumn, $productionColumns);
        }
        foreach (['No.', 'Fabric Code', 'WIP Code', 'Stok WIP', 'Meter', 'Roll', 'Remark'] as $visibleColumn) {
            $this->assertContains($visibleColumn, $productionColumns);
        }
        $productionForm = file_get_contents(resource_path('views/sch-prod/form.blade.php'));
        $this->assertNotFalse($productionForm);
        $formFabricCodeColumn = strpos($productionForm, '>Fabric Code</th>');
        $formFabricColumn = strpos($productionForm, '>Fabric</th>');
        $this->assertNotFalse($formFabricCodeColumn);
        $this->assertNotFalse($formFabricColumn);
        $this->assertLessThan($formFabricColumn, $formFabricCodeColumn);
        $this->assertStringContainsString('data-field="fabric_code" maxlength="255" readonly', $productionForm);
        $this->assertStringNotContainsString('data-fabric-code-toggle', $productionForm);
        $this->assertSame('sch-join-wip.index', $joinWipView->getName());
        $this->assertSame('WIP-001', $joinWipView->getData()['headers']->first()->items->first()->wip_code);
    }

    public function test_schedule_excel_and_pdf_views_place_fabric_code_before_fabric(): void
    {
        foreach ([
            resource_path('views/sch-prod/export.blade.php'),
            resource_path('views/pdf/reports/sch-prod.blade.php'),
        ] as $viewPath) {
            $view = file_get_contents($viewPath);
            $this->assertNotFalse($view);
            $fabricCodeColumn = strpos($view, '<th>Fabric Code</th>');
            $fabricColumn = strpos($view, '<th>Fabric</th>');
            $this->assertNotFalse($fabricCodeColumn);
            $this->assertNotFalse($fabricColumn);
            $this->assertLessThan($fabricColumn, $fabricCodeColumn);
        }
    }

    public function test_schedule_edit_route_resolves_the_production_row_identifier(): void
    {
        $request = Request::create('/sch-prod/1/edit', 'GET');
        $matchedRoute = Route::getRoutes()->match($request);

        $this->assertSame('sch-prod.edit', $matchedRoute->getName());
        $this->assertSame('1', $matchedRoute->parameter('schProd'));
    }

    public function test_production_and_join_wip_prints_include_schedule_qr_codes(): void
    {
        $this->createItemMaster();
        $header = app(SchProdScheduleService::class)->create($this->scheduleData(), null);
        $header->load(['items' => fn ($query) => $query->with('joinWip')->orderBy('no_urut')]);
        $qrPath = ScheduleQrCode::filePath((string) $header->prod_id);
        $joinWipCode = ScheduleCode::toJoinWip((string) $header->prod_id);
        $joinWipQrPath = ScheduleQrCode::filePath($joinWipCode);

        try {
            $productionDrawings = (new SchProdExport(collect([$header]), []))->drawings();
            $joinWipRows = SchJoinWip::query()
                ->with('productionRow.header')
                ->orderBy('tanggal')
                ->orderBy('no_urut')
                ->get();
            $joinWipDrawings = (new SchJoinWipExport($joinWipRows, []))->drawings();

            $this->assertCount(1, $productionDrawings);
            $this->assertSame('AA2', $productionDrawings[0]->getCoordinates());
            $this->assertCount(1, $joinWipDrawings);
            $this->assertSame('O3', $joinWipDrawings[0]->getCoordinates());
            $this->assertSame($joinWipQrPath, $joinWipDrawings[0]->getPath());
            $this->assertNotSame($qrPath, $joinWipQrPath);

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
            $joinWipPdfView = file_get_contents(resource_path('views/pdf/reports/sch-join-wip.blade.php'));
            $this->assertNotFalse($joinWipPdfView);
            $this->assertStringContainsString('$qrCodes[$singleHeader->prod_id]', $joinWipPdfView);
        } finally {
            if (file_exists($qrPath)) {
                unlink($qrPath);
            }
            if (file_exists($joinWipQrPath)) {
                unlink($joinWipQrPath);
            }
        }
    }

    public function test_schedule_card_routes_are_registered_for_exports_and_schedule_delete(): void
    {
        $excelRoute = Route::getRoutes()->match(Request::create('/sch-prod/schedule/prod-test/export', 'GET'));
        $pdfRoute = Route::getRoutes()->match(Request::create('/sch-prod/schedule/prod-test/pdf', 'GET'));
        $deleteRoute = Route::getRoutes()->match(Request::create('/sch-prod/schedule/prod-test', 'DELETE'));

        $this->assertSame('sch-prod.schedule.export', $excelRoute->getName());
        $this->assertSame('sch-prod.schedule.pdf', $pdfRoute->getName());
        $this->assertSame('sch-prod.schedule.destroy', $deleteRoute->getName());
    }

    public function test_deleting_schedule_card_removes_all_inactive_rows_and_join_wip_records(): void
    {
        $this->createItemMaster();
        $header = app(SchProdScheduleService::class)->create($this->scheduleData(), null);
        $row = SchProd::query()->firstOrFail();
        $this->assertGreaterThan(0, DB::table('sch_prod_segments')->where('sch_prod_id', $row->id)->count());

        app(SchProdScheduleService::class)->deleteSchedule($header->prod_id);

        $this->assertSame(0, DB::table('sch_prod_headers')->count());
        $this->assertSame(0, SchProd::query()->count());
        $this->assertSame(0, SchJoinWip::query()->count());
        $this->assertSame(0, DB::table('sch_prod_segments')->count());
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

    public function test_deleting_schedule_card_is_blocked_by_join_wip_activity(): void
    {
        $this->createItemMaster();
        $header = app(SchProdScheduleService::class)->create($this->scheduleData(), null);
        SchJoinWip::query()->firstOrFail()->update(['actual_meter' => 1]);

        try {
            app(SchProdScheduleService::class)->deleteSchedule($header->prod_id);
            $this->fail('A schedule with Join WIP activity must not be deleted.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Hapus aktivitas Join WIP', $exception->errors()['items'][0]);
        }

        $this->assertSame(1, DB::table('sch_prod_headers')->count());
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
