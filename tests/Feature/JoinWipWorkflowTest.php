<?php

namespace Tests\Feature;

use App\Http\Controllers\JoinFoamController;
use App\Models\DefectType;
use App\Models\JoinWipEntry;
use App\Models\JoinWipEntryRoll;
use App\Models\SchJoinWip;
use App\Models\SchWip;
use App\Models\SchProd;
use App\Models\ItemMaster;
use App\Models\SchProdHeader;
use App\Models\User;
use App\Models\WarehouseWip;
use App\Models\WarehouseWipMovement;
use App\Services\JoinWipDefectSummaryService;
use App\Services\SchJoinWipStockAvailabilityService;
use App\Services\SchProdHistoryService;
use App\Services\SchJoinWipSyncService;
use App\Support\ScheduleCode;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class JoinWipWorkflowTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');
        URL::forceScheme('http');
        $this->createSchema();
        DefectType::query()->create([
            'name' => 'curl',
            'sort_order' => 1,
            'is_active' => true,
            'is_system' => true,
        ]);
        $this->user = User::query()->create(['name' => 'Operator Join WIP']);
        $this->grant('join-wip.view', 'join-wip.entry', 'join-wip.defect', 'join-wip.delete', 'sch-join-wip.view');
    }

    protected function tearDown(): void
    {
        foreach ([
            'join_wip_entry_audits',
            'join_wip_entry_defects',
            'join_wip_entry_rolls',
            'join_wip_entries',
            'defect_types',
            'warehouse_wip_movements',
            'warehouse_wips',
            'sch_join_wips',
            'sch_wips',
            'item_masters',
            'sch_prods',
            'sch_prod_headers',
            'model_has_permissions',
            'model_has_roles',
            'role_has_permissions',
            'permissions',
            'roles',
            'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_join_wip_qr_prefix_and_latest_revision_are_enforced(): void
    {
        $old = SchProdHeader::query()->create([
            'prod_id' => 'prod-261025-shift-1-bd0f53-r47',
            'schedule_date' => '2026-10-25',
            'shift' => 'Shift 1',
            'revisi' => 47,
        ]);
        $this->createSchedule();

        $this->actingAs($this->user)
            ->postJson(route('join-wip.schedule'), ['schedule_code' => 'prod-261025-shift-1-bd0f53-r3'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Ini QR Schedule Produksi. Gunakan QR Join WIP.');
        $this->actingAs($this->user)
            ->postJson(route('join-wip.schedule'), ['schedule_code' => 'PS1-261025-R3'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Ini QR Schedule Produksi. Gunakan QR Join WIP.');

        $this->assertSame('jwip-261025-shift-1-bd0f53-r3', ScheduleCode::toJoinWip('prod-261025-shift-1-bd0f53-r3'));
        $this->assertSame('prod-261025-shift-1-bd0f53-r3', ScheduleCode::toProduction('jwip-261025-shift-1-bd0f53-r3'));
        $this->assertSame('PJWS1-261124-R0', ScheduleCode::toJoinWip('PS1-261124-R0'));
        $this->assertSame('PS1-261124-R0', ScheduleCode::toProduction('PJWS1-261124-R0'));

        $this->actingAs($this->user)
            ->postJson(route('join-wip.schedule'), ['schedule_code' => ScheduleCode::toJoinWip($old->prod_id)])
            ->assertOk()
            ->assertJsonPath('opened_latest_revision', true)
            ->assertJsonPath('message', 'QR jadwal lama dibuka ke revisi terbaru.')
            ->assertJsonPath('schedule.code', 'jwip-261025-shift-1-bd0f53-r3');
        $this->actingAs($this->user)
            ->postJson(route('join-wip.revision'), ['schedule_code' => ScheduleCode::toJoinWip($old->prod_id)])
            ->assertOk()
            ->assertJsonPath('schedule.code', 'jwip-261025-shift-1-bd0f53-r3');

        $this->actingAs($this->user)
            ->postJson(route('join-wip.schedule'), ['schedule_code' => 'jwip-261025-shift-1-bd0f53-r3'])
            ->assertOk()
            ->assertJsonPath('schedule.code', 'jwip-261025-shift-1-bd0f53-r3');

        $this->assertSame('http://localhost/join-wip', route('join-wip'));
        $this->assertSame('http://localhost/production/join-wip', route('join-wip.index'));

        $foamResponse = app(JoinFoamController::class)->schedule(Request::create('/production/join-foam/schedule', 'POST', [
            'schedule_code' => 'jwip-261025-shift-1-bd0f53-r3',
        ]));
        $this->assertSame(422, $foamResponse->getStatusCode());
        $this->assertSame('Ini QR Join WIP. Gunakan halaman Join WIP.', $foamResponse->getData(true)['message']);
    }

    public function test_join_wip_treats_newer_capped_header_as_latest_than_legacy_revision(): void
    {
        $legacy = SchProdHeader::query()->create([
            'prod_id' => 'prod-261025-shift-1-bd0f53-r47',
            'schedule_date' => '2026-10-25',
            'shift' => 'Shift 1',
            'revisi' => 47,
        ]);
        $this->createSchedule();

        $this->actingAs($this->user)
            ->postJson(route('join-wip.schedule'), [
                'schedule_code' => ScheduleCode::toJoinWip($legacy->prod_id),
            ])
            ->assertOk()
            ->assertJsonPath('opened_latest_revision', true)
            ->assertJsonPath('schedule.code', 'jwip-261025-shift-1-bd0f53-r3');

        $this->actingAs($this->user)
            ->postJson(route('join-wip.schedule'), [
                'schedule_code' => 'jwip-261025-shift-1-bd0f53-r3',
            ])
            ->assertOk()
            ->assertJsonPath('schedule.code', 'jwip-261025-shift-1-bd0f53-r3');
    }

    public function test_new_production_code_is_resolved_from_its_join_wip_qr(): void
    {
        SchProdHeader::query()->create([
            'prod_id' => 'PS1-261124-R0',
            'schedule_date' => '2026-11-24',
            'shift' => 'Shift 1',
            'revisi' => 0,
        ]);

        $this->actingAs($this->user)
            ->postJson(route('join-wip.schedule'), ['schedule_code' => 'PJWS1-261124-R0'])
            ->assertOk()
            ->assertJsonPath('schedule.code', 'PJWS1-261124-R0')
            ->assertJsonPath('schedule.production_code', 'PS1-261124-R0');
    }

    public function test_operator_selects_actual_rolls_and_actual_accumulates_over_plan(): void
    {
        $rows = $this->createScheduleRows();
        $first = $this->createRoll($rows[0]->wip_code, 1000, '2026-10-24 08:00:00');
        $second = $this->createRoll($rows[0]->wip_code, 800, '2026-10-25 08:00:00');

        $this->actingAs($this->user)
            ->postJson(route('join-wip.entry.store'), [
                'sch_join_wip_id' => $rows[0]->id,
                'actual_meter' => 1000,
                'warehouse_wip_id' => $first->id,
            ])
            ->assertCreated()
            ->assertJsonPath('stock_shortage', 0)
            ->assertJsonPath('progress.actual_meter', 1000)
            ->assertJsonPath('progress.defect_meter', 0)
            ->assertJsonPath('progress.good_meter', 1000);

        $this->actingAs($this->user)
            ->postJson(route('join-wip.entry.store'), [
                'sch_join_wip_id' => $rows[0]->id,
                'actual_meter' => 650,
                'warehouse_wip_id' => $second->id,
            ])
            ->assertCreated()
            ->assertJsonPath('progress.actual_meter', 1650);

        $this->assertSame(0.0, (float) $first->fresh()->qty_remaining);
        $this->assertSame(150.0, (float) $second->fresh()->qty_remaining);
        $this->assertSame(2, WarehouseWipMovement::query()->where('type', 'out')->count());
        $this->assertSame(1650.0, (float) WarehouseWipMovement::query()->where('type', 'out')->sum('qty'));

        $this->actingAs($this->user)
            ->postJson(route('join-wip.entry.store'), [
                'sch_join_wip_id' => $rows[1]->id,
                'actual_meter' => 100,
                'warehouse_wip_id' => $second->id,
            ])
            ->assertCreated();

        $schedule = $this->actingAs($this->user)->postJson(route('join-wip.schedule'), [
            'schedule_code' => ScheduleCode::toJoinWip('prod-261025-shift-1-bd0f53-r3'),
        ])->assertOk()->json();
        $this->assertCount(1, $schedule['items']);
        $this->assertEquals(1800, $schedule['items'][0]['meter']);
        $this->assertEquals(1750, $schedule['items'][0]['actual_meter']);
        $list = $this->actingAs($this->user)->getJson(route('sch-join-wip.data'))->assertOk()->json();
        $this->assertSame(1750.0, (float) $list['data'][0]['actual_meter']);
        $this->assertSame(50.0, (float) $list['data'][0]['stock']['remaining_need']);

        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate(collect([
            $this->aggregateScheduleRows($rows),
        ]));
        $this->assertSame(50.0, $stockIndicators[$rows[0]->id]['remaining_need']);

        $extraRoll = $this->createRoll($rows[0]->wip_code, 500);
        $this->actingAs($this->user)
            ->postJson(route('join-wip.entry.store'), [
                'sch_join_wip_id' => $rows[0]->id,
                'actual_meter' => 100,
                'warehouse_wip_id' => $extraRoll->id,
            ])
            ->assertCreated()
            ->assertJsonPath('progress.actual_meter', 1850);

        $schedule = $this->actingAs($this->user)->postJson(route('join-wip.schedule'), [
            'schedule_code' => ScheduleCode::toJoinWip('prod-261025-shift-1-bd0f53-r3'),
        ])->assertOk()->json();
        $this->assertEquals(1850, $schedule['items'][0]['actual_meter']);
        $this->assertCount(4, $schedule['items'][0]['actual_entries']);
    }

    public function test_wip_candidates_accept_specification_and_foam_alt_but_reject_other_rolls(): void
    {
        config([
            'warehouse.join_wip_require_stock' => false,
            'warehouse.allow_auto_warehouse_on_scan' => false,
        ]);
        $rows = $this->createScheduleRows(1);
        foreach ($rows as $sourceRow) {
            $sourceRow->productionRow()->update(['id_barang' => 'ITEM-ALT']);
        }
        $row = $rows[0];

        ItemMaster::query()->create([
            'id_barang' => 'ITEM-ALT',
            'foam_code' => 'F100',
            'foam_alt' => 'FALT1',
            'foam' => 'Foam',
            'foam_width' => 1000,
            'backing' => 'Scrim',
            'scrim_code' => 'S100',
        ]);

        $plan = SchWip::query()->create([
            'wip_code' => 'LWE14',
            'foam_code' => 'F100',
            'type_foam' => 'Foam',
            'width' => '1000',
            'thickness' => '10',
            'scrim' => 'Scrim',
        ]);
        $spec = SchWip::query()->create([
            'wip_code' => 'LWESAME',
            'foam_code' => 'F200',
            'type_foam' => 'Foam',
            'width' => '1500',
            'thickness' => '10',
            'scrim' => 'Scrim',
        ]);
        $alt = SchWip::query()->create([
            'wip_code' => 'LWEALT',
            'foam_code' => 'FALT1',
            'type_foam' => 'Different',
            'width' => '1200',
            'thickness' => '20',
            'scrim' => 'Scrim',
        ]);
        $invalid = SchWip::query()->create([
            'wip_code' => 'LWEINVALID',
            'foam_code' => 'F999',
            'type_foam' => 'Different',
            'width' => '1300',
            'thickness' => '30',
            'scrim' => 'Scrim',
        ]);

        $planRoll = $this->createRoll('LWE14', 100);
        $planRoll->forceFill(['sch_wip_id' => $plan->id])->save();
        $specRoll = $this->createRoll('LWESAME', 100);
        $specRoll->forceFill(['sch_wip_id' => $spec->id])->save();
        $altRoll = $this->createRoll('LWEALT', 100);
        $altRoll->forceFill(['sch_wip_id' => $alt->id])->save();
        $invalidRoll = $this->createRoll('LWEINVALID', 100);
        $invalidRoll->forceFill(['sch_wip_id' => $invalid->id])->save();

        $rolls = $this->actingAs($this->user)
            ->getJson(route('join-wip.rolls', ['schJoinWip' => $row->id]))
            ->assertOk()
            ->json('rolls');
        $this->assertSame(['Plan', 'Spesifikasi sama', 'Foam alt'], collect($rolls)->pluck('reason_label')->all());

        $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'actual_meter' => 10,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('wip_actual_code');

        $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'actual_meter' => 15,
            'warehouse_wip_id' => $planRoll->id,
        ])->assertCreated();

        $response = $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'rolls' => [[
                'ok' => 7,
                'dofu' => 1,
                'defects' => [['type' => 'deform', 'meter' => 1]],
            ]],
            'warehouse_wip_id' => $altRoll->id,
        ])->assertCreated();
        $entry = JoinWipEntry::query()->findOrFail($response->json('entry_id'));
        $this->assertSame('LWEALT', $entry->wip_code);
        $this->assertSame('foam_alt', $entry->substitute_reason);

        $schedule = $this->actingAs($this->user)->postJson(route('join-wip.schedule'), [
            'schedule_code' => ScheduleCode::toJoinWip('prod-261025-shift-1-bd0f53-r3'),
        ])->assertOk()->json();
        $this->assertEquals(24, $schedule['items'][0]['actual_meter']);
        $this->assertSame(['LWE14', 'LWEALT'], array_column($schedule['items'][0]['actual_entries'], 'wip_code'));
        $this->assertSame('Plan', $schedule['items'][0]['actual_entries'][0]['reason_label']);
        $this->assertSame('Foam alt', $schedule['items'][0]['actual_entries'][1]['reason_label']);
        $this->assertEquals(15, $schedule['items'][0]['actual_entries'][0]['actual_meter']);
        $this->assertEquals(15, $schedule['items'][0]['actual_entries'][0]['good_meter']);
        $this->assertEquals(0, $schedule['items'][0]['actual_entries'][0]['defect_meter']);
        $this->assertEquals(0, $schedule['items'][0]['actual_entries'][0]['dofu_meter']);
        $this->assertEquals(9, $schedule['items'][0]['actual_entries'][1]['actual_meter']);
        $this->assertEquals(7, $schedule['items'][0]['actual_entries'][1]['good_meter']);
        $this->assertEquals(1, $schedule['items'][0]['actual_entries'][1]['defect_meter']);
        $this->assertEquals(1, $schedule['items'][0]['actual_entries'][1]['dofu_meter']);
        $this->assertSame('FALT1', $schedule['items'][0]['actual_entries'][1]['actual_specifications'][0]['foam_code']);
        $this->assertSame('Different', $schedule['items'][0]['actual_entries'][1]['actual_specifications'][0]['type_foam']);
        $this->assertSame('1200', $schedule['items'][0]['actual_entries'][1]['actual_specifications'][0]['width']);
        $this->assertSame('20', $schedule['items'][0]['actual_entries'][1]['actual_specifications'][0]['thickness']);

        $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'actual_meter' => 10,
            'warehouse_wip_id' => $invalidRoll->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('warehouse_wip_id');

        $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'actual_meter' => 10,
            'wip_actual_code' => 'LWEINVALID',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('warehouse_wip_id');
    }

    public function test_aggregate_production_consumes_fifo_across_all_rolls_of_the_selected_wip(): void
    {
        config([
            'warehouse.allow_auto_warehouse_on_scan' => false,
            'warehouse.join_wip_require_stock' => true,
        ]);
        $row = $this->createScheduleRows(1)[0];
        $first = $this->createRoll($row->wip_code, 40, '2026-10-24 08:00:00');
        $second = $this->createRoll($row->wip_code, 60, '2026-10-25 08:00:00');

        $this->actingAs($this->user)
            ->getJson(route('join-wip.rolls', ['schJoinWip' => $row->id]))
            ->assertOk()
            ->assertJsonPath('rolls.0.stock_roll_count', 2)
            ->assertJsonPath('rolls.0.qty_remaining', 100);

        $response = $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'wip_actual_code' => $row->wip_code,
            'rolls' => [[
                'ok' => 70,
                'dofu' => 0,
                'defects' => [],
            ]],
        ])->assertCreated()
            ->assertJsonPath('progress.actual_meter', 70);

        $entry = JoinWipEntry::query()->with('rolls')->findOrFail($response->json('entry_id'));
        $this->assertCount(1, $entry->rolls);
        $this->assertSame(70.0, (float) $entry->actual_meter);
        $this->assertSame(0.0, (float) $first->fresh()->qty_remaining);
        $this->assertSame(30.0, (float) $second->fresh()->qty_remaining);
        $this->assertSame(
            [$first->id, $second->id],
            WarehouseWipMovement::query()->where('type', 'out')->orderBy('id')->pluck('warehouse_wip_id')->all(),
        );
        $this->assertSame([40.0, 30.0], WarehouseWipMovement::query()
            ->where('type', 'out')
            ->orderBy('id')
            ->pluck('qty')
            ->map(fn ($qty): float => (float) $qty)
            ->all());
    }

    public function test_aggregate_production_creates_one_auto_roll_for_only_the_stock_shortage(): void
    {
        config([
            'warehouse.allow_auto_warehouse_on_scan' => true,
            'warehouse.join_wip_require_stock' => true,
        ]);
        $row = $this->createScheduleRows(1)[0];
        $first = $this->createRoll($row->wip_code, 30, '2026-10-24 08:00:00');
        $second = $this->createRoll($row->wip_code, 20, '2026-10-25 08:00:00');
        $payload = [
            'sch_join_wip_id' => $row->id,
            'wip_actual_code' => $row->wip_code,
            'lot_production' => 'LOT-AGGREGATE',
            'rolls' => [[
                'ok' => 65,
                'dofu' => 2,
                'defects' => [['type' => 'curl', 'meter' => 3]],
            ]],
        ];

        $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), $payload)
            ->assertOk()
            ->assertJsonPath('confirmation_required', 'auto_stock_adjustment')
            ->assertJsonPath('available_qty', 50)
            ->assertJsonPath('requested_qty', 70);

        $response = $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            ...$payload,
            'auto_stock_confirmed' => true,
        ])->assertCreated()
            ->assertJsonPath('stock_shortage', 0);

        $entry = JoinWipEntry::query()->with('rolls', 'defects')->findOrFail($response->json('entry_id'));
        $this->assertCount(1, $entry->rolls);
        $this->assertSame(70.0, (float) $entry->actual_meter);
        $this->assertSame(65.0, (float) $entry->good_meter);
        $this->assertSame(2.0, (float) $entry->dofu_meter);
        $this->assertSame(3.0, (float) $entry->defects->sum('meter'));
        $this->assertSame(0.0, (float) $first->fresh()->qty_remaining);
        $this->assertSame(0.0, (float) $second->fresh()->qty_remaining);
        $this->assertDatabaseHas('warehouse_wips', [
            'wip_code' => $row->wip_code,
            'lot_production' => 'LOT-AGGREGATE',
            'source' => 'auto_scan',
            'qty' => 20,
            'qty_remaining' => 0,
            'auto_ref' => $entry->id,
        ]);
        $this->assertSame(1, WarehouseWip::query()->where('source', 'auto_scan')->count());
        $this->assertSame(3, WarehouseWipMovement::query()->where('type', 'out')->count());
    }

    public function test_selected_roll_must_have_sufficient_stock(): void
    {
        config(['warehouse.allow_auto_warehouse_on_scan' => false]);
        $rows = $this->createScheduleRows(1);
        $roll = $this->createRoll($rows[0]->wip_code, 30);

        config(['warehouse.join_wip_require_stock' => false]);
        $response = $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $rows[0]->id,
            'actual_meter' => 50,
            'warehouse_wip_id' => $roll->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('warehouse_wip_id');
        $this->assertDatabaseCount('join_wip_entries', 0);
        $this->assertSame(30.0, (float) $roll->fresh()->qty_remaining);

        config(['warehouse.join_wip_require_stock' => true]);
        $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $rows[0]->id,
            'actual_meter' => 40,
            'warehouse_wip_id' => $roll->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('warehouse_wip_id');
        $this->assertSame(0, JoinWipEntry::query()->count());

        config(['warehouse.join_wip_require_stock' => false]);
        $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $rows[0]->id,
            'actual_meter' => 31,
            'warehouse_wip_id' => $roll->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('warehouse_wip_id');
    }

    public function test_unstocked_foam_alt_is_shown_and_auto_received_then_consumed(): void
    {
        config([
            'warehouse.allow_auto_warehouse_on_scan' => true,
            'warehouse.join_wip_require_stock' => true,
        ]);
        $rows = $this->createScheduleRows(1);
        foreach ($rows as $sourceRow) {
            $sourceRow->productionRow()->update(['id_barang' => 'ITEM-ALT']);
        }
        $row = $rows[0];

        ItemMaster::query()->create([
            'id_barang' => 'ITEM-ALT',
            'foam_code' => 'F100',
            'foam_alt' => 'FALT1',
            'foam' => 'Foam',
            'foam_width' => 1000,
            'backing' => 'Scrim',
            'scrim_code' => 'S100',
        ]);
        SchWip::query()->create([
            'wip_code' => $row->wip_code,
            'foam_code' => 'F100',
            'type_foam' => 'Foam',
            'width' => 1000,
            'thickness' => 10,
            'scrim' => 'Scrim',
        ]);
        SchWip::query()->create([
            'wip_code' => 'LWESAME-NOSTOCK',
            'foam_code' => 'F200',
            'type_foam' => 'Foam',
            'width' => 1500,
            'thickness' => 10,
            'scrim' => 'Scrim',
        ]);
        ItemMaster::query()->create([
            'id_barang' => 'WIPALT-MASTER',
            'wip_code' => 'LWEALT',
            'foam_code' => 'FALT1',
            'foam' => 'Different',
            'foam_width' => 1200,
            'backing' => 'Scrim',
        ]);
        ItemMaster::query()->create([
            'id_barang' => 'WIPALT-DIFFSCRIM',
            'wip_code' => 'LWEALT-DIFFSCRIM',
            'foam_code' => 'FALT1',
            'foam' => 'Different',
            'foam_width' => 1200,
            'backing' => 'Different Scrim',
        ]);

        $candidates = collect($this->actingAs($this->user)
            ->getJson(route('join-wip.rolls', ['schJoinWip' => $row->id]))
            ->assertOk()
            ->json('rolls'));
        $candidate = $candidates->firstWhere('wip_code', 'LWEALT');
        $this->assertNotNull($candidate);
        $this->assertNull($candidate['id']);
        $this->assertSame('Foam alt', $candidate['reason_label']);
        $this->assertTrue($candidate['requires_auto_stock']);
        $sameSpecCandidate = $candidates->firstWhere('wip_code', 'LWESAME-NOSTOCK');
        $this->assertNotNull($sameSpecCandidate);
        $this->assertSame('Spesifikasi sama', $sameSpecCandidate['reason_label']);
        $this->assertFalse($candidates->contains(
            fn (array $candidate): bool => $candidate['wip_code'] === 'LWEALT-DIFFSCRIM',
        ));

        $response = $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'wip_actual_code' => 'LWEALT',
            'warehouse_wip_id' => null,
            'actual_meter' => 25,
            'lot_production' => 'LOT-ALT-AUTO',
        ])->assertCreated();
        $entryId = $response->json('entry_id');
        $this->assertDatabaseHas('join_wip_entries', [
            'id' => $entryId,
            'wip_code' => 'LWEALT',
            'substitute_reason' => 'foam_alt',
        ]);
        $this->assertSame(25.0, (float) WarehouseWip::query()
            ->where('wip_code', 'LWEALT')
            ->value('qty'));
        $this->assertSame(0.0, (float) WarehouseWip::query()
            ->where('wip_code', 'LWEALT')
            ->value('qty_remaining'));
        $this->assertSame(25.0, (float) WarehouseWipMovement::query()
            ->where('reference_type', (new JoinWipEntry)->getMorphClass())
            ->where('reference_id', $entryId)
            ->where('type', 'in')
            ->sum('qty'));
        $this->assertSame(25.0, (float) WarehouseWipMovement::query()
            ->where('reference_type', (new JoinWipEntry)->getMorphClass())
            ->where('reference_id', $entryId)
            ->where('type', 'out')
            ->sum('qty'));

        $this->actingAs($this->user)
            ->deleteJson(route('join-wip.entry.destroy', ['entry' => $entryId]))
            ->assertOk()
            ->assertJsonFragment([
                'message' => 'Pemakaian dibatalkan; stok WIP otomatis juga dibatalkan dan dikembalikan.',
            ]);

        $autoRoll = WarehouseWip::query()
            ->where('wip_code', 'LWEALT')
            ->firstOrFail();
        $this->assertSame(WarehouseWip::STATUS_CANCELLED, $autoRoll->status);
        $this->assertSame(0.0, (float) $autoRoll->qty_remaining);
        $this->assertSame(2, WarehouseWipMovement::query()
            ->where('warehouse_wip_id', $autoRoll->id)
            ->where('type', WarehouseWipMovement::TYPE_REVERSE)
            ->count());
    }

    public function test_stage_form_roll_flow_calculates_usage_and_late_defects(): void
    {
        config([
            'warehouse.allow_auto_warehouse_on_scan' => true,
            'warehouse.join_wip_require_stock' => false,
        ]);
        $row = $this->createScheduleRows(1)[0];
        $roll = $this->createRoll($row->wip_code, 1000);
        DefectType::query()->firstOrCreate(
            ['name' => 'deform'],
            ['sort_order' => 2, 'is_active' => true, 'is_system' => true],
        );

        $response = $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'wip_type' => 'plan',
            'warehouse_wip_id' => $roll->id,
            'lot_production' => 'LOT-NEW-FLOW',
            'rolls' => [
                [
                    'ok' => 50,
                    'dofu' => 2,
                    'defects' => [['type' => 'deform', 'meter' => 4]],
                ],
                [
                    'ok' => 30,
                    'dofu' => 0,
                    'defects' => [],
                ],
            ],
        ])->assertCreated();

        $entryId = $response->json('entry_id');
        $entry = JoinWipEntry::query()->findOrFail($entryId);
        $this->assertSame(86.0, (float) $entry->actual_meter);
        $this->assertSame(80.0, (float) $entry->good_meter);
        $this->assertSame(2.0, (float) $entry->dofu_meter);
        $this->assertSame(2, JoinWipEntryRoll::query()->where('join_wip_entry_id', $entryId)->count());
        $this->assertSame(4.0, (float) $entry->defects()->sum('meter'));

        $entryRoll = JoinWipEntryRoll::query()
            ->where('join_wip_entry_id', $entryId)
            ->where('roll_no', 1)
            ->firstOrFail();
        $this->actingAs($this->user)
            ->postJson(route('join-wip.defect.late', ['entry' => $entryId]), [
                'rolls' => [[
                    'entry_roll_id' => $entryRoll->id,
                    'defects' => [['type' => 'curl', 'meter' => 3]],
                ]],
            ])->assertOk()
            ->assertJsonPath('defect_meter', 3);

        $entry->refresh();
        $this->assertSame(77.0, (float) $entry->good_meter);
        $this->assertSame(86.0, (float) $entry->actual_meter);
        $this->assertSame(7.0, (float) $entry->defects()->sum('meter'));

        $this->actingAs($this->user)
            ->postJson(route('join-wip.defect.late', ['entry' => $entryId]), [
                'rolls' => [[
                    'entry_roll_id' => $entryRoll->id,
                    'defects' => [['type' => 'curl', 'meter' => 48]],
                ]],
            ])
            ->assertUnprocessable();
    }

    public function test_defects_replace_per_entry_enforce_limits_and_calculate_good_meter(): void
    {
        config([
            'warehouse.join_wip_require_stock' => false,
            'warehouse.allow_auto_warehouse_on_scan' => false,
        ]);
        $row = $this->createScheduleRows(1)[0];
        $roll = $this->createRoll($row->wip_code, 100);
        $response = $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'actual_meter' => 100,
            'warehouse_wip_id' => $roll->id,
        ])->assertCreated();
        $entryId = $response->json('entry_id');
        $type = DefectType::query()->firstOrFail();

        $this->actingAs($this->user)->postJson(route('join-wip.defect.store', ['entry' => $entryId]), [
            'defects' => [
                ['defect_type_id' => $type->id, 'meter' => 10],
                ['defect_name_other' => 'Foam bergelombang', 'meter' => 30],
            ],
        ])->assertOk()
            ->assertJsonPath('defect_meter', 40)
            ->assertJsonPath('good_meter', 60)
            ->assertJsonPath('progress.actual_meter', 100)
            ->assertJsonPath('progress.defect_meter', 40)
            ->assertJsonPath('progress.good_meter', 60)
            ->assertJsonPath('warning', true);

        $this->assertDatabaseHas('join_wip_entry_defects', [
            'join_wip_entry_id' => $entryId,
            'defect_name_other' => 'Foam bergelombang',
            'needs_review' => 1,
        ]);
        $defectSummary = app(JoinWipDefectSummaryService::class)->byDefectType();
        $this->assertSame(1, $defectSummary->where('needs_review', 1)->count());
        $this->assertSame(60.0, (float) JoinWipEntry::query()->findOrFail($entryId)->good_meter);
        $history = $this->actingAs($this->user)
            ->getJson(route('join-wip.history', ['schJoinWip' => $row->id]))
            ->assertOk()
            ->json('entries');
        $this->assertSame(1, $history[0]['number']);
        $this->assertSame('Foam bergelombang (perlu ditinjau)', $history[0]['defects'][1]['name']);

        $this->actingAs($this->user)->putJson(route('join-wip.defect.update', ['entry' => $entryId]), [
            'defects' => [
                ['defect_type_id' => $type->id, 'meter' => 101],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('defects');
        $this->assertSame(2, DB::table('join_wip_entry_defects')->where('join_wip_entry_id', $entryId)->count());
    }

    public function test_actual_wip_must_be_selected_even_when_automatic_stock_creation_is_enabled(): void
    {
        config(['warehouse.allow_auto_warehouse_on_scan' => true]);
        $row = $this->createScheduleRows(1)[0];

        $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'actual_meter' => 50,
            'lot_production' => 'LOT-AUTO',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('wip_actual_code');
        $this->assertDatabaseCount('join_wip_entries', 0);
        $this->assertSame(0, WarehouseWip::query()->where('source', 'auto_scan')->count());
    }

    public function test_wip_stock_shortage_requires_confirmation_then_adjusts_auto_stock(): void
    {
        config(['warehouse.allow_auto_warehouse_on_scan' => true]);
        $row = $this->createScheduleRows(1)[0];
        $roll = $this->createRoll($row->wip_code, 30);
        $payload = [
            'sch_join_wip_id' => $row->id,
            'actual_meter' => 50,
            'warehouse_wip_id' => $roll->id,
            'lot_production' => 'LOT-ADJUST',
        ];

        $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), $payload)
            ->assertOk()
            ->assertJsonPath('confirmation_required', 'auto_stock_adjustment');
        $this->assertSame(30.0, (float) $roll->fresh()->qty_remaining);
        $this->assertDatabaseCount('join_wip_entries', 0);

        $response = $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            ...$payload,
            'auto_stock_confirmed' => true,
        ])->assertCreated();
        $this->assertDatabaseHas('warehouse_wips', [
            'wip_code' => $row->wip_code,
            'lot_production' => 'LOT-ADJUST',
            'source' => 'auto_scan',
            'qty' => 20,
            'qty_remaining' => 0,
            'auto_ref' => $response->json('entry_id'),
        ]);
    }

    public function test_cancel_reverses_stock_and_removes_defects_without_deleting_movement_history(): void
    {
        $row = $this->createScheduleRows(1)[0];
        $roll = $this->createRoll($row->wip_code, 200);
        $actualResponse = $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'actual_meter' => 80,
            'warehouse_wip_id' => $roll->id,
        ])->assertCreated()
            ->assertJsonPath('progress.actual_entries.0.wip_code', $row->wip_code);
        $entryId = $actualResponse->json('entry_id');
        $this->actingAs($this->user)->postJson(route('join-wip.defect.store', ['entry' => $entryId]), [
            'defects' => [['defect_name_other' => 'Other defect', 'meter' => 5]],
        ])->assertOk();

        $cancelResponse = $this->actingAs($this->user)->deleteJson(route('join-wip.entry.destroy', ['entry' => $entryId]))
            ->assertOk()
            ->assertJsonPath('progress.actual_meter', 0)
            ->assertJsonPath('progress.defect_meter', 0)
            ->assertJsonPath('progress.good_meter', 0);
        $this->assertSame([], $cancelResponse->json('progress.actual_entries'));

        $this->assertSame(200.0, (float) $roll->fresh()->qty_remaining);
        $this->assertSame(1, WarehouseWipMovement::query()->where('type', 'out')->count());
        $this->assertSame(1, WarehouseWipMovement::query()->where('type', 'reverse')->count());
        $this->assertSame(0, DB::table('join_wip_entry_defects')->where('join_wip_entry_id', $entryId)->count());
        $this->assertNotNull(JoinWipEntry::query()->findOrFail($entryId)->canceled_at);
        $this->assertSame(0.0, (float) $row->fresh()->actual_meter);
        $productionRow = $row->fresh()->productionRow;
        $this->assertFalse(app(SchProdHistoryService::class)->summary($productionRow)['has_history']);
        $this->assertFalse(app(SchJoinWipSyncService::class)->hasActivity($row->fresh()));
    }

    public function test_entry_moved_to_latest_revision_can_be_canceled_and_reverses_stock(): void
    {
        $oldRow = $this->createScheduleRows(1)[0];
        $roll = $this->createRoll($oldRow->wip_code, 200);
        $entryResponse = $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $oldRow->id,
            'actual_meter' => 80,
            'warehouse_wip_id' => $roll->id,
        ])->assertCreated();
        $entry = JoinWipEntry::query()->findOrFail($entryResponse->json('entry_id'));

        $header = SchProdHeader::query()->create([
            'prod_id' => 'prod-261025-shift-1-bd0f53-r4',
            'schedule_date' => '2026-10-25',
            'shift' => 'Shift 1',
            'revisi' => 4,
        ]);
        $productionRow = SchProd::query()->create([
            'schprod_id' => $header->prod_id,
            'product_uid' => $oldRow->product_uid,
            'no_urut' => 1,
            'id_barang' => 'AAB10',
            'wip_code' => $oldRow->wip_code,
        ]);
        $latestRow = SchJoinWip::query()->create([
            'sch_prod_id' => $productionRow->id,
            'product_uid' => $oldRow->product_uid,
            'tanggal' => '2026-10-25',
            'no_urut' => 1,
            'wip_code' => $oldRow->wip_code,
            'meter' => 1000,
            'roll' => 10,
            'shift' => 'Shift 1',
        ]);

        $this->actingAs($this->user)
            ->deleteJson(route('join-wip.entry.destroy', ['entry' => $entry->id]))
            ->assertOk();

        $this->assertSame($latestRow->id, $entry->fresh()->sch_join_wip_id);
        $this->assertNotNull($entry->fresh()->canceled_at);
        $this->assertSame(200.0, (float) $roll->fresh()->qty_remaining);
        $this->assertSame(1, WarehouseWipMovement::query()->where('type', 'reverse')->count());
        $this->assertSame(0.0, (float) $latestRow->fresh()->actual_meter);
    }

    public function test_edit_updates_each_roll_and_records_audit_without_changing_stock_when_usage_is_unchanged(): void
    {
        $row = $this->createScheduleRows(1)[0];
        $stock = $this->createRoll($row->wip_code, 200);
        $deform = DefectType::query()->create([
            'name' => 'deform',
            'sort_order' => 2,
            'is_active' => true,
            'is_system' => true,
        ]);
        $response = $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'warehouse_wip_id' => $stock->id,
            'rolls' => [
                ['ok' => 50, 'dofu' => 2, 'defects' => [['defect_type_id' => $deform->id, 'meter' => 4]]],
                ['ok' => 30, 'dofu' => 0, 'defects' => []],
            ],
        ])->assertCreated();
        $entry = JoinWipEntry::query()->with('rolls')->findOrFail($response->json('entry_id'));
        $updatedAt = $entry->updated_at->format('Y-m-d H:i:s.u');

        $this->actingAs($this->user)->putJson(route('join-wip.entry.update', ['entry' => $entry->id]), [
            'request_id' => (string) Str::uuid(),
            'updated_at' => $updatedAt,
            'rolls' => [
                [
                    'entry_roll_id' => $entry->rolls[0]->id,
                    'ok' => 48,
                    'dofu' => 2,
                    'defects' => [['defect_type_id' => $deform->id, 'meter' => 6]],
                ],
                [
                    'entry_roll_id' => $entry->rolls[1]->id,
                    'ok' => 30,
                    'dofu' => 0,
                    'defects' => [],
                ],
            ],
            'unassigned_defects' => [],
        ])->assertOk()
            ->assertJsonPath('actual_meter', 86)
            ->assertJsonPath('good_meter', 78)
            ->assertJsonPath('defect_meter', 6)
            ->assertJsonPath('progress.actual_meter', 86);

        $entry->refresh();
        $this->assertSame(86.0, (float) $entry->actual_meter);
        $this->assertSame(78.0, (float) $entry->good_meter);
        $this->assertSame(2.0, (float) $entry->dofu_meter);
        $this->assertSame(48.0, (float) $entry->rolls()->where('roll_no', 1)->value('ok_meter'));
        $this->assertSame(30.0, (float) $entry->rolls()->where('roll_no', 2)->value('ok_meter'));
        $this->assertSame(6.0, (float) $entry->defects()->sum('meter'));
        $this->assertSame(114.0, (float) $stock->fresh()->qty_remaining);

        $audit = DB::table('join_wip_entry_audits')->where('join_wip_entry_id', $entry->id)->first();
        $this->assertNotNull($audit);
        $this->assertSame($this->user->id, (int) $audit->user_id);
        $this->assertSame(86.0, (float) json_decode($audit->old_values, true)['actual_meter']);
        $history = $this->actingAs($this->user)
            ->getJson(route('join-wip.history', ['schJoinWip' => $row->id]))
            ->assertOk();
        $this->assertSame('Operator Join WIP', $history->json('entries.0.edited_by'));
        $this->assertNotNull($history->json('entries.0.edited_at'));
    }

    public function test_edit_returns_only_the_reduced_stock_delta_and_cancel_returns_remaining_usage(): void
    {
        $row = $this->createScheduleRows(1)[0];
        $stock = $this->createRoll($row->wip_code, 200);
        $response = $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'actual_meter' => 80,
            'warehouse_wip_id' => $stock->id,
        ])->assertCreated();
        $entry = JoinWipEntry::query()->with('rolls')->findOrFail($response->json('entry_id'));

        $this->actingAs($this->user)->putJson(route('join-wip.entry.update', ['entry' => $entry->id]), [
            'request_id' => (string) Str::uuid(),
            'updated_at' => $entry->updated_at->format('Y-m-d H:i:s.u'),
            'rolls' => [[
                'entry_roll_id' => $entry->rolls[0]->id,
                'ok' => 60,
                'dofu' => 0,
                'defects' => [],
            ]],
        ])->assertOk();

        $this->assertSame(140.0, (float) $stock->fresh()->qty_remaining);
        $this->assertSame(20.0, (float) WarehouseWipMovement::query()->where('type', 'reverse')->sum('qty'));

        $this->actingAs($this->user)
            ->deleteJson(route('join-wip.entry.destroy', ['entry' => $entry->id]))
            ->assertOk();
        $this->assertSame(200.0, (float) $stock->fresh()->qty_remaining);
        $this->assertSame(80.0, (float) WarehouseWipMovement::query()->where('type', 'reverse')->sum('qty'));
    }

    public function test_edit_auto_stock_confirmation_and_request_id_make_retries_idempotent(): void
    {
        config(['warehouse.allow_auto_warehouse_on_scan' => true]);
        $row = $this->createScheduleRows(1)[0];
        $stock = $this->createRoll($row->wip_code, 30);
        $response = $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'actual_meter' => 30,
            'warehouse_wip_id' => $stock->id,
        ])->assertCreated();
        $entry = JoinWipEntry::query()->with('rolls')->findOrFail($response->json('entry_id'));
        $requestId = (string) Str::uuid();
        $payload = [
            'request_id' => $requestId,
            'updated_at' => $entry->updated_at->format('Y-m-d H:i:s.u'),
            'rolls' => [[
                'entry_roll_id' => $entry->rolls[0]->id,
                'ok' => 50,
                'dofu' => 0,
                'defects' => [],
            ]],
        ];

        $this->actingAs($this->user)
            ->putJson(route('join-wip.entry.update', ['entry' => $entry->id]), $payload)
            ->assertOk()
            ->assertJsonPath('confirmation_required', 'auto_stock_adjustment');
        $this->assertSame(0, DB::table('join_wip_entry_audits')->count());
        $this->assertSame(0, WarehouseWip::query()->where('source', WarehouseWip::SOURCE_AUTO_SCAN)->count());

        $confirmed = [...$payload, 'auto_stock_confirmed' => true, 'auto_stock_lot' => 'EDIT-LOT'];
        $this->actingAs($this->user)
            ->putJson(route('join-wip.entry.update', ['entry' => $entry->id]), $confirmed)
            ->assertOk()
            ->assertJsonPath('actual_meter', 50);
        $this->assertSame(1, DB::table('join_wip_entry_audits')->count());
        $this->assertSame(1, WarehouseWip::query()->where('source', WarehouseWip::SOURCE_AUTO_SCAN)->count());
        $this->assertSame(2, WarehouseWipMovement::query()->where('type', 'out')->count());
        $this->assertSame(20.0, (float) WarehouseWip::query()->where('source', WarehouseWip::SOURCE_AUTO_SCAN)->value('qty'));

        $this->actingAs($this->user)
            ->putJson(route('join-wip.entry.update', ['entry' => $entry->id]), $confirmed)
            ->assertOk()
            ->assertJsonPath('duplicate', true);
        $this->assertSame(1, DB::table('join_wip_entry_audits')->count());
        $this->assertSame(2, WarehouseWipMovement::query()->where('type', 'out')->count());
    }

    public function test_edit_rejects_stale_version_and_zero_ok_without_ng(): void
    {
        $row = $this->createScheduleRows(1)[0];
        $stock = $this->createRoll($row->wip_code, 100);
        $response = $this->actingAs($this->user)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'actual_meter' => 50,
            'warehouse_wip_id' => $stock->id,
        ])->assertCreated();
        $entry = JoinWipEntry::query()->with('rolls')->findOrFail($response->json('entry_id'));
        $payload = [
            'request_id' => (string) Str::uuid(),
            'updated_at' => $entry->updated_at->copy()->subMinute()->format('Y-m-d H:i:s.u'),
            'rolls' => [[
                'entry_roll_id' => $entry->rolls[0]->id,
                'ok' => 40,
                'dofu' => 0,
                'defects' => [],
            ]],
        ];
        $this->actingAs($this->user)
            ->putJson(route('join-wip.entry.update', ['entry' => $entry->id]), $payload)
            ->assertStatus(409);

        $payload['updated_at'] = $entry->updated_at->format('Y-m-d H:i:s.u');
        $payload['rolls'][0]['ok'] = 0;
        $this->actingAs($this->user)
            ->putJson(route('join-wip.entry.update', ['entry' => $entry->id]), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rolls');

        $this->assertSame(50.0, (float) $entry->fresh()->actual_meter);
        $this->assertSame(50.0, (float) $stock->fresh()->qty_remaining);
        $this->assertSame(0, DB::table('join_wip_entry_audits')->count());
    }

    public function test_join_wip_permission_is_required(): void
    {
        $this->actingAs(User::query()->create(['name' => 'No Join WIP access']))
            ->get(route('join-wip.index'))
            ->assertForbidden();
    }

    public function test_entry_route_requires_its_specific_permission(): void
    {
        $row = $this->createScheduleRows(1)[0];
        $viewer = User::query()->create(['name' => 'Viewer Join WIP']);
        $this->grantFor($viewer, 'join-wip.view');
        $this->actingAs($viewer)->postJson(route('join-wip.entry.store'), [
            'sch_join_wip_id' => $row->id,
            'actual_meter' => 10,
        ])->assertForbidden();
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('remember_token')->nullable();
            $table->timestamps();
        });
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
        Schema::create('sch_prod_headers', function (Blueprint $table): void {
            $table->id();
            $table->string('prod_id')->unique();
            $table->date('schedule_date');
            $table->string('shift');
            $table->unsignedInteger('revisi');
            $table->timestamps();
        });
        Schema::create('item_masters', function (Blueprint $table): void {
            $table->string('id_barang')->primary();
            $table->string('wip_code')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('foam_alt')->nullable();
            $table->string('foam')->nullable();
            $table->double('foam_width')->nullable();
            $table->string('backing')->nullable();
            $table->string('scrim_code')->nullable();
            $table->double('scrim_width')->nullable();
            $table->timestamps();
        });
        Schema::create('sch_prods', function (Blueprint $table): void {
            $table->id();
            $table->string('schprod_id');
            $table->uuid('product_uid')->nullable()->index();
            $table->unsignedInteger('no_urut')->nullable();
            $table->string('id_barang')->nullable();
            $table->string('wip_code')->nullable();
            $table->timestamps();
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
        Schema::create('sch_wips', function (Blueprint $table): void {
            $table->id();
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
            $table->timestamps();
        });
        Schema::create('warehouse_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('wip_code')->index();
            $table->unsignedBigInteger('sch_wip_id')->nullable();
            $table->string('schwip_id')->nullable();
            $table->string('wip_type')->default('REGULAR');
            $table->unsignedInteger('roll_no');
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_remaining', 10, 2);
            $table->string('lot_production');
            $table->string('location')->nullable();
            $table->string('status')->default('in_stock');
            $table->dateTime('produced_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('source', 20)->default('manual');
            $table->timestamp('auto_created_at')->nullable();
            $table->unsignedBigInteger('auto_created_by')->nullable();
            $table->unsignedBigInteger('auto_ref')->nullable();
            $table->string('auto_key', 64)->nullable()->unique();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('warehouse_wip_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('warehouse_wip_id');
            $table->string('type');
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
        Schema::create('defect_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });
        Schema::create('join_wip_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_join_wip_id');
            $table->uuid('product_uid')->nullable()->index();
            $table->json('product_snapshot')->nullable();
            $table->string('wip_code');
            $table->string('substitute_reason', 30)->nullable();
            $table->decimal('actual_meter', 10, 2);
            $table->decimal('good_meter', 10, 2);
            $table->decimal('dofu_meter', 10, 2)->default(0);
            $table->decimal('stock_shortage', 10, 2)->default(0);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('defects_updated_by')->nullable();
            $table->timestamp('defects_updated_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->unsignedBigInteger('canceled_by')->nullable();
            $table->timestamps();
        });
        Schema::create('join_wip_entry_rolls', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('join_wip_entry_id');
            $table->unsignedInteger('roll_no');
            $table->decimal('ok_meter', 10, 2)->default(0);
            $table->decimal('dofu_meter', 10, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('join_wip_entry_defects', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('join_wip_entry_id');
            $table->unsignedBigInteger('entry_roll_id')->nullable();
            $table->unsignedBigInteger('defect_type_id')->nullable();
            $table->string('defect_name_other', 100)->nullable();
            $table->boolean('needs_review')->default(false);
            $table->decimal('meter', 10, 2);
            $table->timestamps();
        });
        Schema::create('join_wip_entry_audits', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('join_wip_entry_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->uuid('request_id')->unique();
            $table->json('old_values');
            $table->json('new_values');
            $table->timestamps();
        });
    }

    private function grant(string ...$permissions): void
    {
        $this->grantFor($this->user, ...$permissions);
    }

    private function grantFor(User $user, string ...$permissions): void
    {
        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
            $user->givePermissionTo($permission);
        }
    }

    private function createSchedule(): SchProdHeader
    {
        $header = SchProdHeader::query()->create([
            'prod_id' => 'prod-261025-shift-1-bd0f53-r3',
            'schedule_date' => '2026-10-25',
            'shift' => 'Shift 1',
            'revisi' => 3,
        ]);
        $this->createScheduleRows();

        return $header;
    }

    /**
     * @return array<int, SchJoinWip>
     */
    private function createScheduleRows(int $count = 2): array
    {
        if (! SchProdHeader::query()->exists()) {
            $this->createSchedule();

            return SchJoinWip::query()->orderBy('id')->get()->all();
        }

        $rows = [];
        for ($index = 0; $index < $count; $index++) {
            $production = SchProd::query()->create([
                'schprod_id' => 'prod-261025-shift-1-bd0f53-r3',
                'product_uid' => (string) Str::uuid(),
                'no_urut' => $index + 1,
                'id_barang' => 'AAB'.($index + 10),
                'wip_code' => 'LWE14',
            ]);
            $rows[] = SchJoinWip::query()->create([
                'sch_prod_id' => $production->id,
                'product_uid' => $production->product_uid,
                'tanggal' => '2026-10-25',
                'no_urut' => $index + 1,
                'wip_code' => 'LWE14',
                'foam_code' => 'F100',
                'type_foam' => 'Foam',
                'width' => '1000',
                'thickness' => '10',
                'scrim' => 'Scrim',
                'scrim_code' => 'S100',
                'scrim_width' => '1000',
                'wip_ft' => 'FT',
                'meter' => $index === 0 ? 1000 : 800,
                'roll' => $index === 0 ? 10 : 8,
                'actual_meter' => 0,
                'actual_roll' => 0,
                'shift' => 'Shift 1',
            ]);
        }

        return $rows;
    }

    private function createRoll(string $wipCode, float $quantity, ?string $producedAt = null): WarehouseWip
    {
        return WarehouseWip::query()->create([
            'wip_code' => $wipCode,
            'roll_no' => (int) WarehouseWip::query()->count() + 1,
            'qty' => $quantity,
            'qty_remaining' => $quantity,
            'lot_production' => '25102026',
            'produced_at' => $producedAt ?? '2026-10-25 08:00:00',
        ]);
    }

    private function aggregateScheduleRows(array $rows): SchJoinWip
    {
        $freshRows = array_map(fn (SchJoinWip $row): SchJoinWip => $row->fresh(), $rows);
        $aggregate = clone $freshRows[0];
        $aggregate->setAttribute('meter', array_sum(array_map(fn (SchJoinWip $row): float => (float) $row->meter, $freshRows)));
        $aggregate->setAttribute('actual_meter', array_sum(array_map(fn (SchJoinWip $row): float => (float) $row->actual_meter, $freshRows)));
        $aggregate->setAttribute('presentation_source_count', count($rows));
        $aggregate->setAttribute('presentation_product_uids', array_values(array_filter(
            array_map(fn (SchJoinWip $row): ?string => $row->product_uid, $freshRows),
        )));

        return $aggregate;
    }
}
