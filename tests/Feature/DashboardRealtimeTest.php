<?php

namespace Tests\Feature;

use App\Models\JoinFabricScan;
use App\Models\MaketoryScan;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Models\User;
use App\Services\DashboardRealtimeService;
use App\Services\MaketoryStatsService;
use App\Support\MaketoryProductionDay;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DashboardRealtimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_realtime_is_under_dashboard_and_old_dashboard_realtime_route_is_removed(): void
    {
        $route = app('router')->getRoutes()->getByName('dashboard.production.realtime');

        $this->assertInstanceOf(Route::class, $route);
        $this->assertSame('dashboard/production', $route->uri());
        $this->assertContains('permission:dashboard.production.view', $route->gatherMiddleware());
        $uris = collect(app('router')->getRoutes())->map(fn (Route $route): string => $route->uri());
        $this->assertNotContains('dashboard/realtime', $uris);
        $this->assertNotContains('dashboard-realtime/data', $uris);
    }

    public function test_production_realtime_payload_has_required_sections(): void
    {
        $permission = Permission::findOrCreate('dashboard.production.view', 'web');
        $user = User::factory()->create(['username' => 'production-realtime-viewer']);
        $user->givePermissionTo($permission);
        $this->actingAs($user);

        $data = app(DashboardRealtimeService::class)->production('2030-01-01');

        $this->assertArrayHasKey('server_time', $data);
        $this->assertArrayHasKey('kpi', $data);
        $this->assertArrayHasKey('hourly', $data);
        $this->assertArrayHasKey('recent_scans', $data);
        $this->assertArrayHasKey('by_customer', $data);
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('item_counts', $data);
        $this->assertArrayHasKey('line_status', $data);
        $this->assertArrayHasKey('line_activity', $data);
        $this->assertArrayHasKey('running_item', $data);
        $this->assertSame([], $data['items']);
    }

    public function test_trial_schedule_actual_comes_from_join_fabric_scans(): void
    {
        $date = app(MaketoryProductionDay::class)->today()->toDateString();
        $header = SchProdHeader::query()->create([
            'prod_id' => 'trial-dashboard-schedule',
            'schedule_date' => $date,
            'shift' => 'Shift 1',
            'revisi' => 0,
        ]);
        $productUid = (string) Str::uuid();
        $product = SchProd::query()->create([
            'schprod_id' => $header->prod_id,
            'product_uid' => $productUid,
            'no_urut' => 1,
            'row_type' => 'product',
            'production_type' => 'trial',
            'id_barang' => 'TRIAL',
            'start_time' => '07:00',
            'finish_time' => '08:00',
            'meter' => 100,
            'roll' => 1,
        ]);
        JoinFabricScan::query()->create([
            'sch_prod_id' => $product->getKey(),
            'product_uid' => $productUid,
            'scan_type' => 'manual',
            'id_barang' => 'TRIAL',
            'lot_fabric' => 'TRIAL-LOT',
            'qty_fabric' => 42,
            'scanned_at' => now(),
            'barcode' => 'TRIAL|TRIAL-LOT|42',
        ]);

        $data = app(DashboardRealtimeService::class)->production($date);
        $trialItem = collect($data['items'])->firstWhere('is_trial', true);

        $this->assertNotNull($trialItem);
        $this->assertSame(42.0, $trialItem['actual']);
        $this->assertSame(0.0, $data['kpi']['actual']);
    }

    public function test_production_actual_matches_maketory_daily_total_across_shifts(): void
    {
        $date = app(MaketoryProductionDay::class)->today()->toDateString();
        $header = SchProdHeader::query()->create([
            'prod_id' => 'daily-dashboard-schedule',
            'schedule_date' => $date,
            'shift' => 'Shift 1',
            'revisi' => 0,
        ]);
        SchProd::query()->create([
            'schprod_id' => $header->prod_id,
            'no_urut' => 1,
            'row_type' => 'product',
            'production_type' => 'regular',
            'id_barang' => '2',
            'start_time' => '07:00',
            'finish_time' => '17:00',
            'meter' => 8377,
            'roll' => 1,
        ]);

        foreach ([
            ['lot' => 'SHIFT-1-LOT', 'qty' => 1380, 'time' => '14:57:00'],
            ['lot' => 'SHIFT-2-LOT', 'qty' => 630, 'time' => '15:09:00'],
        ] as $scan) {
            MaketoryScan::query()->create([
                'scan_date' => $date,
                'fabric_id' => '2',
                'lot' => $scan['lot'],
                'qty' => $scan['qty'],
                'raw_code' => '2|'.$scan['lot'].'|'.$scan['qty'],
                'scanned_at' => CarbonImmutable::parse($date.' '.$scan['time'], 'Asia/Jakarta'),
            ]);
        }

        $data = app(DashboardRealtimeService::class)->production($date);
        $maketoryStats = app(MaketoryStatsService::class)->forDate(
            CarbonImmutable::parse($date, 'Asia/Jakarta'),
        );

        $this->assertSame($maketoryStats['actual'], $data['kpi']['actual']);
        $this->assertSame(2010.0, $data['kpi']['actual']);
        $this->assertSame('15:09:00', $data['recent_scans'][0]['time']);
        $this->assertSame(2010.0, collect($data['hourly'])->sum(
            fn (array $hour): float => (float) ($hour['actual'] ?? 0),
        ));
    }

    public function test_production_scan_allocation_uses_nearest_schedule_window_for_duplicate_ids(): void
    {
        $date = app(MaketoryProductionDay::class)->today()->toDateString();
        $header = SchProdHeader::query()->create([
            'prod_id' => 'nearest-time-dashboard-schedule',
            'schedule_date' => $date,
            'shift' => 'Shift 1',
            'revisi' => 0,
        ]);
        foreach ([
            ['no' => 1, 'start' => '08:00:00', 'finish' => '09:00:00'],
            ['no' => 2, 'start' => '09:00:00', 'finish' => '10:00:00'],
        ] as $row) {
            SchProd::query()->create([
                'schprod_id' => $header->prod_id,
                'no_urut' => $row['no'],
                'row_type' => 'product',
                'production_type' => 'regular',
                'id_barang' => 'DUPLICATE-ID',
                'customer' => 'Customer',
                'fabric' => 'Repeated Fabric',
                'start_time' => $row['start'],
                'finish_time' => $row['finish'],
                'meter' => 100,
                'roll' => 1,
            ]);
        }
        MaketoryScan::query()->create([
            'scan_date' => $date,
            'fabric_id' => 'DUPLICATE-ID',
            'lot' => 'NEAREST-LOT',
            'qty' => 50,
            'raw_code' => 'DUPLICATE-ID|NEAREST-LOT|50',
            'scanned_at' => CarbonImmutable::parse($date.' 09:15:00', 'Asia/Jakarta'),
        ]);

        $originalMode = config('dashboard.allocation_mode');
        try {
            config(['dashboard.allocation_mode' => 'nearest_time']);
            $nearest = app(DashboardRealtimeService::class)->production($date);
            $nearestItems = collect($nearest['items'])->where('is_production')->values();

            $this->assertSame('nearest_time', $nearest['allocation_mode']);
            $this->assertSame(0.0, $nearestItems[0]['actual']);
            $this->assertSame(50.0, $nearestItems[1]['actual']);
            $this->assertSame('2', $nearest['running_item']['no']);
            $this->assertSame('Terlewat', $nearestItems[0]['status']);
            $this->assertSame($nearestItems->count(), array_sum($nearest['item_counts']));

            config(['dashboard.allocation_mode' => 'fifo']);
            $fifo = app(DashboardRealtimeService::class)->production($date);
            $fifoItems = collect($fifo['items'])->where('is_production')->values();

            $this->assertSame('fifo', $fifo['allocation_mode']);
            $this->assertSame(50.0, $fifoItems[0]['actual']);
            $this->assertSame(0.0, $fifoItems[1]['actual']);
            $this->assertSame('1', $fifo['running_item']['no']);
        } finally {
            config(['dashboard.allocation_mode' => $originalMode]);
        }
    }

    public function test_production_reports_stale_scan_using_configured_threshold(): void
    {
        $date = app(MaketoryProductionDay::class)->today()->toDateString();
        MaketoryScan::query()->create([
            'scan_date' => $date,
            'fabric_id' => 'UNSCHEDULED-ID',
            'lot' => 'STALE-LOT',
            'qty' => 1,
            'raw_code' => 'UNSCHEDULED-ID|STALE-LOT|1',
            'scanned_at' => CarbonImmutable::now('Asia/Jakarta')->subMinutes(45),
        ]);
        $originalThreshold = config('dashboard.stale_scan_minutes');

        try {
            config(['dashboard.stale_scan_minutes' => 30]);
            $stale = app(DashboardRealtimeService::class)->production($date);
            $this->assertTrue($stale['scan_is_stale']);

            config(['dashboard.stale_scan_minutes' => 60]);
            $freshEnough = app(DashboardRealtimeService::class)->production($date);
            $this->assertFalse($freshEnough['scan_is_stale']);
        } finally {
            config(['dashboard.stale_scan_minutes' => $originalThreshold]);
        }
    }

    public function test_production_realtime_page_renders_its_downtime_endpoint_config(): void
    {
        $permission = Permission::findOrCreate('dashboard.production.view', 'web');
        $user = User::factory()->create(['username' => 'production-realtime-page-viewer']);
        $user->givePermissionTo($permission);
        $this->actingAs($user);
        URL::forceRootUrl('http://localhost');

        $this->get('/dashboard/production')
            ->assertOk()
            ->assertSee('Dashboard Production', false)
            ->assertSee('id="productionUpdated"', false)
            ->assertSee('Jadwal produksi hari ini', false)
            ->assertSee('Aktual dikurangi jadwal', false)
            ->assertDontSee('today schedule production', false)
            ->assertSee('Flame Laminate', false)
            ->assertDontSee('id="productionClock"', false)
            ->assertSee('Produksi Terkini', false)
            ->assertSee('ID Barang', false)
            ->assertSee('Customer', false)
            ->assertSee('Aktual', false)
            ->assertSee('id="productionRunningCard"', false)
            ->assertSee('id="productionRunningEstimate"', false)
            ->assertSee('id="productionLastScanStale"', false)
            ->assertSee('id="productionMissedSummary"', false)
            ->assertSee('Terlewat 0 · 0 M', false)
            ->assertSee('id="productionLineStatus"', false)
            ->assertDontSee('id="productionWarnings"', false)
            ->assertSee('id="production-realtime-config"', false)
            ->assertSee('title="Tampilkan slide sebelumnya"', false)
            ->assertSee('title="Tampilkan grafik output per jam"', false)
            ->assertSee('title="Jeda perpindahan slide otomatis (spasi)"', false)
            ->assertSee('id="dashboardFxToggle"', false)
            ->assertSee('id="productionTv"', false)
            ->assertSee('id="dashboardSoundButton"', false)
            ->assertSee('data-demo-action="scan"', false)
            ->assertSee('"downtimeUrl":"\\/dashboard\\/production\\/realtime\\/downtime"', false);
    }

    public function test_production_realtime_viewer_can_load_downtime_for_a_selected_date(): void
    {
        $permission = Permission::findOrCreate('dashboard.production.view', 'web');
        $user = User::factory()->create(['username' => 'production-realtime-downtime-viewer']);
        $user->givePermissionTo($permission);
        $this->actingAs($user);
        URL::forceRootUrl('http://localhost');

        $this->getJson('/dashboard/production/realtime/downtime?tanggal=2030-01-01')
            ->assertOk()
            ->assertJsonPath('tanggal', '2030-01-01')
            ->assertJsonPath('incident_count', 0)
            ->assertJsonPath('items', []);
    }
}
