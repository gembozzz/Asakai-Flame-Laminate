<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardProductionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('sch_wip_headers', function (Blueprint $table): void {
            $table->string('wip_id')->primary();
            $table->date('schedule_date')->unique();
        });

        Schema::create('sch_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('schwip_id');
            $table->string('wip_code')->nullable();
            $table->decimal('meter', 12, 3)->nullable();
            $table->decimal('actual', 12, 3)->nullable();
            $table->unsignedInteger('actual_roll')->default(0);
            $table->decimal('actual_meter', 12, 3)->default(0);
        });

        Schema::create('prod_achievs', function (Blueprint $table): void {
            $table->id();
            $table->date('prod_date');
            $table->unsignedInteger('prod_target');
            $table->unsignedInteger('prod_realization');
            $table->integer('prod_variance');
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Schema::dropIfExists('prod_achievs');
        Schema::dropIfExists('sch_wips');
        Schema::dropIfExists('sch_wip_headers');

        parent::tearDown();
    }

    public function test_achievement_uses_latest_positive_schedule_before_today_and_scan_actuals(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-19 10:00:00', 'Asia/Jakarta'));
        $this->createSchedule('friday', '2026-10-16', [
            ['wip_code' => 'A', 'meter' => 60, 'actual' => 15],
            ['wip_code' => 'B', 'meter' => 40, 'actual' => 999, 'actual_roll' => 2, 'actual_meter' => 60],
        ]);
        $this->createSchedule('sunday', '2026-10-18', [
            ['wip_code' => 'C', 'meter' => 0, 'actual' => 0],
        ]);
        $this->createSchedule('today', '2026-10-19', [
            ['wip_code' => 'D', 'meter' => 500, 'actual' => 500],
        ]);
        $this->createProductionAchievement('2026-10-16', 8503, 7816, -687);

        $response = app(DashboardController::class)->productionAchievement()->getData(true);

        $this->assertSame('2026-10-16', $response['tanggal']);
        $this->assertFalse($response['is_yesterday']);
        $this->assertEquals(8503.0, $response['schedule']);
        $this->assertEquals(7816.0, $response['actual']);
        $this->assertEquals(-687.0, $response['balance']);
        $this->assertEquals(7816 / 8503 * 100, $response['achievement']);
    }

    public function test_achievement_uses_newer_schedule_only_production_achievement_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-16 10:00:00', 'Asia/Jakarta'));
        $this->createSchedule('older', '2026-10-14', [
            ['wip_code' => 'A', 'meter' => 100, 'actual' => 75],
        ]);
        $this->createProductionAchievement('2026-10-15', 300, 0, -300);

        $response = app(DashboardController::class)->productionAchievement()->getData(true);

        $this->assertSame('2026-10-15', $response['tanggal']);
        $this->assertTrue($response['has_data']);
        $this->assertEquals(300, $response['schedule']);
        $this->assertEquals(0, $response['actual']);
        $this->assertEquals(0, $response['balance']);
        $this->assertEquals(0, $response['achievement']);
    }

    public function test_today_groups_lower_ranked_wips_as_other(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-19 10:00:00', 'Asia/Jakarta'));
        $items = [];
        for ($index = 1; $index <= 10; $index++) {
            $items[] = [
                'wip_code' => 'WIP-'.$index,
                'meter' => 110 - $index,
                'actual' => $index === 1 ? 0 : $index,
            ];
        }
        $this->createSchedule('today', '2026-10-19', $items);

        $response = app(DashboardController::class)->productionToday()->getData(true);

        $this->assertCount(9, $response['items']);
        $this->assertSame('WIP-1', $response['items'][0]['label']);
        $this->assertEquals(0, $response['items'][0]['balance']);
        $this->assertSame('WIP-8', $response['items'][7]['label']);
        $this->assertSame('Lainnya', $response['items'][8]['label']);
        $this->assertEquals(201.0, $response['items'][8]['schedule']);
        $this->assertEquals(19.0, $response['items'][8]['actual']);
        $this->assertEquals(-182.0, $response['items'][8]['balance']);
        $this->assertEquals($response['actual'] - $response['schedule'], $response['balance']);
    }

    public function test_monthly_returns_daily_series_and_matching_totals(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-15 10:00:00', 'Asia/Jakarta'));
        $this->createProductionAchievement('2026-10-01', 150, 100, -50);
        $this->createProductionAchievement('2026-10-03', 50, 45, -5);
        $this->createProductionAchievement('2026-10-15', 300, 99, -201);
        $request = Request::create('/dashboard/production/monthly', 'GET', [
            'start' => '2026-10-01',
            'end' => '2026-10-15',
        ]);

        $response = app(DashboardController::class)->productionMonthly($request)->getData(true);

        $this->assertCount(3, $response['labels']);
        $this->assertSame('2026-10-01', $response['labels'][0]);
        $this->assertSame('2026-10-15', $response['labels'][2]);
        $this->assertSame('2026-10-01', $response['start']);
        $this->assertSame('2026-10-15', $response['end']);
        $this->assertEquals([150.0, 50.0, 300.0], $response['schedule']);
        $this->assertEquals([100.0, 45.0, 0.0], $response['actual']);
        $this->assertEqualsWithDelta(66.66666666666666, $response['achievement'][0], 0.000001);
        $this->assertEquals(90, $response['achievement'][1]);
        $this->assertEquals(0, $response['achievement'][2]);
        $this->assertEquals(200.0, $response['totals']['schedule']);
        $this->assertEquals(145.0, $response['totals']['actual']);
        $this->assertEquals(-55.0, $response['totals']['balance']);
        $this->assertEquals([-50.0, -5.0, -300.0], $response['balance']);
        $this->assertEquals(72.5, $response['totals']['achievement']);
    }

    public function test_today_falls_back_to_production_achievement_when_no_wip_schedule_exists(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-15 10:00:00', 'Asia/Jakarta'));
        $this->createProductionAchievement('2026-10-15', 8520, 0, -8520);

        $response = app(DashboardController::class)->productionToday()->getData(true);

        $this->assertTrue($response['has_data']);
        $this->assertEquals(8520, $response['schedule']);
        $this->assertEquals(0, $response['actual']);
        $this->assertEquals(0, $response['balance']);
        $this->assertSame('Schedule Produksi', $response['items'][0]['label']);
        $this->assertEquals(0, $response['items'][0]['balance']);
    }

    private function createSchedule(string $id, string $date, array $items): void
    {
        DB::table('sch_wip_headers')->insert([
            'wip_id' => $id,
            'schedule_date' => $date,
        ]);

        foreach ($items as $item) {
            DB::table('sch_wips')->insert([
                'schwip_id' => $id,
                'wip_code' => $item['wip_code'],
                'meter' => $item['meter'],
                'actual' => $item['actual'],
                'actual_roll' => $item['actual_roll'] ?? 0,
                'actual_meter' => $item['actual_meter'] ?? 0,
            ]);
        }
    }

    private function createProductionAchievement(string $date, int $target, int $realization, int $variance): void
    {
        DB::table('prod_achievs')->insert([
            'prod_date' => $date,
            'prod_target' => $target,
            'prod_realization' => $realization,
            'prod_variance' => $variance,
        ]);
    }
}
