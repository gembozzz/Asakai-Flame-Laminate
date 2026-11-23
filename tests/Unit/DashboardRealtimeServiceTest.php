<?php

namespace Tests\Unit;

use App\Services\DashboardRealtimeService;
use PHPUnit\Framework\TestCase;

class DashboardRealtimeServiceTest extends TestCase
{
    private DashboardRealtimeService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = (new \ReflectionClass(DashboardRealtimeService::class))
            ->newInstanceWithoutConstructor();
    }

    public function test_hourly_target_is_distributed_by_minutes_and_keeps_total(): void
    {
        [$categories, $target] = $this->service->hourlyTarget([
            ['is_break' => false, 'start' => '07:30', 'finish' => '09:30', 'meter' => 100],
            ['is_break' => true, 'start' => '09:30', 'finish' => '10:00', 'meter' => null],
        ], '07:00', '15:00');

        $this->assertSame(['07', '08', '09', '10', '11', '12', '13', '14'], $categories);
        $this->assertSame(100.0, array_sum($target));
        $this->assertSame(25.0, $target[0]);
        $this->assertSame(50.0, $target[1]);
    }

    public function test_hourly_target_supports_cross_midnight_categories(): void
    {
        [$categories, $target] = $this->service->hourlyTarget([
            ['is_break' => false, 'start' => '23:30', 'finish' => '01:30', 'meter' => 120],
        ], '23:00', '07:00');

        $this->assertSame(['23', '00', '01', '02', '03', '04', '05', '06'], $categories);
        $this->assertSame(120.0, array_sum($target));
        $this->assertSame(30.0, $target[0]);
        $this->assertSame(60.0, $target[1]);
        $this->assertSame(30.0, $target[2]);
    }

    public function test_hourly_target_extends_past_shift_end_for_late_schedule_rows(): void
    {
        [$categories, $target] = $this->service->hourlyTarget([
            ['is_break' => false, 'start' => '14:00', 'finish' => '17:00', 'meter' => 300],
        ], '07:00', '15:00');

        $this->assertSame(['07', '08', '09', '10', '11', '12', '13', '14', '15', '16'], $categories);
        $this->assertSame(300.0, array_sum($target));
        $this->assertSame([100.0, 100.0, 100.0], array_slice($target, 7));
    }
}
