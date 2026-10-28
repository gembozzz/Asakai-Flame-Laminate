<?php

namespace Tests\Feature;

use App\Events\DashboardUpdated;
use App\Http\Controllers\DashboardController;
use App\Models\Downtime;
use App\Models\ProdAchiev;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardProductionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('prod_achievs', function (Blueprint $table): void {
            $table->id();
            $table->date('prod_date');
            $table->unsignedInteger('prod_target');
            $table->unsignedInteger('prod_realization');
            $table->integer('prod_variance');
            $table->timestamps();
        });

        Schema::create('downtimes', function (Blueprint $table): void {
            $table->id();
            $table->date('tanggal');
            $table->string('machine');
            $table->string('faktor_4m1e')->nullable();
            $table->text('problem');
            $table->time('start_time');
            $table->time('end_time')->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Schema::dropIfExists('downtimes');
        Schema::dropIfExists('prod_achievs');
        parent::tearDown();
    }

    public function test_production_achievement_changes_broadcast_the_prod_chart(): void
    {
        Event::fake([DashboardUpdated::class]);

        $achievement = ProdAchiev::create([
            'prod_date' => '2026-10-19',
            'prod_target' => 100,
            'prod_realization' => 90,
            'prod_variance' => -10,
        ]);
        Event::assertDispatched(DashboardUpdated::class, fn (DashboardUpdated $event): bool => $event->chart === 'prod');

        $achievement->update(['prod_realization' => 95]);
        Event::assertDispatchedTimes(DashboardUpdated::class, 2);

        $achievement->delete();
        Event::assertDispatchedTimes(DashboardUpdated::class, 3);
    }

    public function test_downtime_changes_broadcast_the_downtime_chart(): void
    {
        Event::fake([DashboardUpdated::class]);

        $downtime = Downtime::create([
            'tanggal' => '2026-10-19',
            'machine' => 'join kain',
            'problem' => 'Test issue',
            'start_time' => '08:00:00',
            'duration_minutes' => 30,
        ]);
        Event::assertDispatched(DashboardUpdated::class, fn (DashboardUpdated $event): bool => $event->chart === 'downtime');

        $downtime->update(['duration_minutes' => 45]);
        Event::assertDispatchedTimes(DashboardUpdated::class, 2);

        $downtime->delete();
        Event::assertDispatchedTimes(DashboardUpdated::class, 3);
    }

    public function test_achievement_uses_latest_positive_schedule_before_today_and_scan_actuals(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-19 10:00:00', 'Asia/Jakarta'));
        $this->createProductionAchievement('2026-10-16', 8503, 7816, -687);

        $response = app(DashboardController::class)->productionAchievement(Request::create('/dashboard/production/achievement'))->getData(true);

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
        $this->createProductionAchievement('2026-10-15', 300, 0, -300);

        $response = app(DashboardController::class)->productionAchievement(Request::create('/dashboard/production/achievement'))->getData(true);

        $this->assertSame('2026-10-15', $response['tanggal']);
        $this->assertTrue($response['has_data']);
        $this->assertEquals(300, $response['schedule']);
        $this->assertEquals(0, $response['actual']);
        $this->assertEquals(0, $response['balance']);
        $this->assertEquals(0, $response['achievement']);
    }

    public function test_achievement_calendar_selects_the_requested_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-19 10:00:00', 'Asia/Jakarta'));
        $this->createProductionAchievement('2026-10-15', 500, 400, -100);
        $this->createProductionAchievement('2026-10-16', 900, 800, -100);
        $request = Request::create('/dashboard/production/achievement', 'GET', [
            'tanggal' => '2026-10-15',
        ]);

        $response = app(DashboardController::class)->productionAchievement($request)->getData(true);

        $this->assertSame('2026-10-15', $response['tanggal']);
        $this->assertEquals(500, $response['schedule']);
        $this->assertEquals(400, $response['actual']);
    }

    public function test_today_calendar_selects_the_requested_schedule_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-19 10:00:00', 'Asia/Jakarta'));
        $this->createProductionAchievement('2026-10-15', 500, 400, -100);
        $this->createProductionAchievement('2026-10-19', 900, 800, -100);
        $request = Request::create('/dashboard/production/today', 'GET', [
            'tanggal' => '2026-10-15',
        ]);

        $response = app(DashboardController::class)->productionToday($request)->getData(true);

        $this->assertSame('2026-10-15', $response['tanggal']);
        $this->assertEquals(500, $response['schedule']);
        $this->assertEquals(400, $response['actual']);
        $this->assertTrue($response['has_data']);
    }

    public function test_downtime_uses_production_achievement_date_and_aggregates_factors(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-19 10:00:00', 'Asia/Jakarta'));
        $this->createProductionAchievement('2026-10-16', 100, 90, -10);
        $this->createDowntime('2026-10-16', 'join kain', 'Man', '08:30:00', 20);
        $this->createDowntime('2026-10-16', 'burner', 'Machine', '10:00:00', 10);
        $this->createDowntime('2026-10-16', 'join foam', null, '09:00:00', null, null);
        $this->createDowntime('2026-10-15', 'burner', 'Method', '11:00:00', 99);

        $response = app(DashboardController::class)->productionDowntime(Request::create('/dashboard/production/downtime'))->getData(true);

        $this->assertSame('2026-10-16', $response['tanggal']);
        $this->assertFalse($response['is_fallback']);
        $this->assertSame(30, $response['total_duration_minutes']);
        $this->assertSame(3, $response['incident_count']);
        $this->assertSame(20, $response['factor_totals']['Man']);
        $this->assertSame(10, $response['factor_totals']['Machine']);
        $this->assertSame(0, $response['factor_totals']['Material']);
        $this->assertSame(0, $response['factor_totals']['Method']);
        $this->assertSame(0, $response['factor_totals']['Environment']);
        $this->assertSame('10:00', $response['items'][0]['start']);
        $this->assertNull($response['items'][1]['duration']);
    }

    public function test_downtime_keeps_the_achievement_date_when_no_downtime_was_reported_that_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-19 10:00:00', 'Asia/Jakarta'));
        $this->createProductionAchievement('2026-10-16', 100, 90, -10);
        $this->createDowntime('2026-10-15', 'join kain', 'Material', '08:30:00', 35);
        $this->createDowntime('2026-10-14', 'burner', 'Machine', '11:00:00', 99);

        $response = app(DashboardController::class)->productionDowntime(Request::create('/dashboard/production/downtime'))->getData(true);

        $this->assertSame('2026-10-16', $response['tanggal']);
        $this->assertFalse($response['is_fallback']);
        $this->assertSame(0, $response['total_duration_minutes']);
        $this->assertSame(0, $response['incident_count']);
        $this->assertSame([], $response['items']);
    }

    public function test_downtime_date_filter_returns_selected_date_without_default_fallback(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-19 10:00:00', 'Asia/Jakarta'));
        $this->createProductionAchievement('2026-10-16', 100, 90, -10);
        $this->createDowntime('2026-10-16', 'join kain', 'Man', '08:30:00', 20);
        $request = Request::create('/dashboard/production/downtime', 'GET', [
            'tanggal' => '2026-10-15',
        ]);

        $response = app(DashboardController::class)->productionDowntime($request)->getData(true);

        $this->assertSame('2026-10-15', $response['tanggal']);
        $this->assertFalse($response['is_fallback']);
        $this->assertSame(0, $response['total_duration_minutes']);
        $this->assertSame(0, $response['incident_count']);
        $this->assertSame([], $response['items']);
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

    private function createProductionAchievement(string $date, int $target, int $realization, int $variance): void
    {
        DB::table('prod_achievs')->insert([
            'prod_date' => $date,
            'prod_target' => $target,
            'prod_realization' => $realization,
            'prod_variance' => $variance,
        ]);
    }

    private function createDowntime(
        string $date,
        string $machine,
        ?string $factor,
        string $start,
        ?int $duration,
        ?string $end = '09:00:00',
    ): void {
        DB::table('downtimes')->insert([
            'tanggal' => $date,
            'machine' => $machine,
            'faktor_4m1e' => $factor,
            'problem' => 'Test issue',
            'start_time' => $start,
            'end_time' => $end,
            'duration_minutes' => $duration,
        ]);
    }
}
