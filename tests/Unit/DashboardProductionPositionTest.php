<?php

namespace Tests\Unit;

use App\Services\DashboardProductionPosition;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class DashboardProductionPositionTest extends TestCase
{
    private DashboardProductionPosition $position;

    protected function setUp(): void
    {
        parent::setUp();
        $this->position = new DashboardProductionPosition;
    }

    public function test_delayed_line_keeps_first_due_unfinished_item_running_and_marks_schedule_position(): void
    {
        $state = $this->position->resolve(
            $this->exampleSchedule(),
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 09:05:00', 'Asia/Jakarta'),
        );

        $this->assertSame(
            [
                'Selesai' => 0,
                'Berjalan' => 1,
                'Terlewat' => 0,
                'Terlambat' => 4,
                'Menunggu' => 29,
                'Ditunda' => 0,
            ],
            $state['item_counts'],
        );
        $this->assertSame('1', $state['running_item']['no']);
        $this->assertTrue($state['running_item']['is_estimated']);
        $this->assertSame('1j 14m', $state['running_item']['late_by']);
        $this->assertSame('6', $state['schedule_position']['no']);
        $this->assertFalse($state['schedule_position']['is_running']);
        $this->assertSame('Seharusnya berjalan', $this->item($state['items'], '6')['schedule_note']);
        $this->assertSame(
            'Tertinggal 1j 35m (setara jadwal 07:30)',
            $state['line_status']['label'],
        );
        $this->assertSame(34, array_sum($state['item_counts']));
    }

    public function test_completing_running_item_moves_actual_position_to_next_due_item(): void
    {
        $items = $this->exampleSchedule();
        $items[2]['actual'] = 330;

        $state = $this->position->resolve(
            $items,
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 09:05:00', 'Asia/Jakarta'),
        );

        $this->assertSame('Selesai', $this->item($state['items'], '1')['status']);
        $this->assertSame('2', $state['running_item']['no']);
        $this->assertSame(1, $state['item_counts']['Berjalan']);
        $this->assertSame('6', $state['schedule_position']['no']);
        $this->assertFalse($state['schedule_position']['is_running']);
    }

    public function test_schedule_position_uses_half_open_time_intervals_at_exact_boundary(): void
    {
        $state = $this->position->resolve(
            [
                $this->itemRow('1', '07:30', '09:39', 100),
                $this->itemRow('2', '09:39', '10:30', 100),
            ],
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 09:39:00', 'Asia/Jakarta'),
        );

        $this->assertSame('1', $state['running_item']['no']);
        $this->assertSame('2', $state['schedule_position']['no']);
        $this->assertSame('Seharusnya berjalan', $this->item($state['items'], '2')['schedule_note']);
        $this->assertNull($this->item($state['items'], '1')['late_by']);
    }

    public function test_latest_scan_selects_the_actual_item_and_marks_earlier_items_as_missed(): void
    {
        $items = [
            $this->itemRow('1', '07:30', '07:51', 330),
            $this->itemRow('2', '07:51', '08:19', 450),
            $this->itemRow('3', '08:19', '08:26', 80),
            $this->itemRow('4', '08:26', '08:37', 200),
            $this->itemRow('5', '08:37', '08:47', 80),
            $this->itemRow('6', '08:47', '09:39', 990),
            $this->itemRow('7', '09:39', '10:30', 1200),
            $this->breakRow('10:30', '10:40', 'BREAK'),
            $this->breakRow('10:40', '10:45', 'JSU'),
            $this->itemRow('10', '10:45', '10:58', 300),
            $this->itemRow('11', '10:58', '11:19', 328, 30),
            $this->itemRow('12', '11:19', '11:27', 120),
        ];

        $state = $this->position->resolve(
            $items,
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 11:13:00', 'Asia/Jakarta'),
            30,
            10,
            true,
        );

        $this->assertSame('11', $state['running_item']['no']);
        $this->assertSame('Sesuai jadwal', $this->item($state['items'], '11')['schedule_note']);
        $this->assertNull($this->item($state['items'], '11')['late_by']);
        foreach (['1', '2', '3', '4', '5', '6', '7', '10'] as $number) {
            $this->assertSame('Terlewat', $this->item($state['items'], $number)['status']);
        }
        $this->assertSame('Menunggu', $this->item($state['items'], '12')['status']);
        $this->assertSame(8, $state['item_counts']['Terlewat']);
        $this->assertSame(3630.0, $state['missed_meters']);
        $this->assertSame(10, array_sum($state['item_counts']));
    }

    public function test_latest_scanned_item_overrides_an_earlier_unfinished_running_item(): void
    {
        $items = [
            $this->itemRow('11', '10:58', '11:19', 328, 30),
            $this->itemRow('12', '11:19', '11:27', 120),
        ];

        $state = $this->position->resolve(
            $items,
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 11:13:00', 'Asia/Jakarta'),
            30,
            1,
            true,
        );

        $this->assertSame('12', $state['running_item']['no']);
        $this->assertSame('Terlewat', $state['items'][0]['status']);
        $this->assertSame('Berjalan', $state['items'][1]['status']);
        $this->assertSame(1, $state['item_counts']['Berjalan']);
    }

    public function test_completed_latest_item_advances_only_within_the_tolerance_window(): void
    {
        $items = [
            $this->itemRow('1', '07:30', '08:00', 100, 100),
            $this->itemRow('2', '08:15', '09:00', 100),
        ];
        $scheduleDate = CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta');

        $atBoundary = $this->position->resolve(
            $items,
            $scheduleDate,
            $scheduleDate,
            CarbonImmutable::parse('2026-11-24 08:00:00', 'Asia/Jakarta'),
            null,
            0,
            true,
            15,
        );
        $beforeBoundary = $this->position->resolve(
            $items,
            $scheduleDate,
            $scheduleDate,
            CarbonImmutable::parse('2026-11-24 07:59:00', 'Asia/Jakarta'),
            null,
            0,
            true,
            15,
        );

        $this->assertSame('2', $atBoundary['running_item']['no']);
        $this->assertNull($beforeBoundary['running_item']);
        $this->assertSame('Menunggu item berikutnya 08:15', $beforeBoundary['line_activity']['label']);
    }

    public function test_schedule_position_interpolates_output_and_stays_flat_during_breaks(): void
    {
        $items = [
            $this->itemRow('1', '07:30', '09:30', 100, 100),
            $this->breakRow('09:30', '10:00', 'JSU'),
            $this->itemRow('2', '10:00', '11:00', 100),
        ];

        $state = $this->position->resolve(
            $items,
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 09:45:00', 'Asia/Jakarta'),
        );

        $this->assertSame('10:00', $state['line_status']['schedule_time']);
        $this->assertSame('ahead', $state['line_status']['state']);
        $this->assertSame('Sedang JSU', $state['line_activity']['label']);
        $this->assertSame(1, $state['item_counts']['Selesai']);
        $this->assertSame(1, $state['item_counts']['Menunggu']);
    }

    public function test_schedule_position_interpolates_within_an_item(): void
    {
        $state = $this->position->resolve(
            [$this->itemRow('1', '07:30', '09:30', 100, 50)],
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 09:00:00', 'Asia/Jakarta'),
        );

        $this->assertSame('08:30', $state['line_status']['schedule_time']);
        $this->assertSame('Tertinggal 30m (setara jadwal 08:30)', $state['line_status']['label']);
    }

    public function test_line_position_uses_dashboard_actual_without_changing_item_status_actuals(): void
    {
        $state = $this->position->resolve(
            [$this->itemRow('1', '07:30', '09:30', 100)],
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 09:00:00', 'Asia/Jakarta'),
            50,
        );

        $this->assertSame('08:30', $state['line_status']['schedule_time']);
        $this->assertSame('Berjalan', $state['items'][0]['status']);
        $this->assertSame(0.0, $state['items'][0]['actual']);
    }

    public function test_line_position_can_be_ahead_of_the_schedule(): void
    {
        $state = $this->position->resolve(
            [
                $this->itemRow('1', '07:30', '09:30', 100, 100),
                $this->breakRow('09:30', '10:00', 'BREAK'),
                $this->itemRow('2', '10:00', '11:00', 100),
            ],
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-24 09:30:00', 'Asia/Jakarta'),
        );

        $this->assertSame('ahead', $state['line_status']['state']);
        $this->assertSame('Lebih cepat 30m (setara jadwal 10:00)', $state['line_status']['label']);
    }

    public function test_past_and_future_dates_never_assign_a_running_item(): void
    {
        $items = [
            $this->itemRow('1', '07:30', '08:00', 100, 100),
            $this->itemRow('2', '08:00', '08:30', 100),
        ];
        $today = CarbonImmutable::parse('2026-11-24 00:00:00', 'Asia/Jakarta');
        $now = CarbonImmutable::parse('2026-11-24 09:00:00', 'Asia/Jakarta');

        $past = $this->position->resolve(
            $items,
            CarbonImmutable::parse('2026-11-23 00:00:00', 'Asia/Jakarta'),
            $today,
            $now,
        );
        $future = $this->position->resolve(
            $items,
            CarbonImmutable::parse('2026-11-25 00:00:00', 'Asia/Jakarta'),
            $today,
            $now,
        );

        $this->assertNull($past['running_item']);
        $this->assertSame([
            'Selesai' => 1,
            'Berjalan' => 0,
            'Terlewat' => 1,
            'Terlambat' => 0,
            'Menunggu' => 0,
            'Ditunda' => 0,
        ], $past['item_counts']);
        $this->assertNull($future['running_item']);
        $this->assertSame([
            'Selesai' => 0,
            'Berjalan' => 0,
            'Terlewat' => 0,
            'Terlambat' => 0,
            'Menunggu' => 2,
            'Ditunda' => 0,
        ], $future['item_counts']);
    }

    private function exampleSchedule(): array
    {
        $items = [
            $this->breakRow('07:00', '07:15', 'ASAKAI'),
            $this->breakRow('07:15', '07:30', 'JSU'),
            $this->itemRow('1', '07:30', '07:51', 330),
            $this->itemRow('2', '07:51', '08:19', 450),
            $this->itemRow('3', '08:19', '08:26', 80),
            $this->itemRow('4', '08:26', '08:37', 200),
            $this->itemRow('5', '08:37', '08:47', 80),
            $this->itemRow('6', '08:47', '09:39', 1200),
        ];

        for ($number = 7; $number <= 34; $number++) {
            $start = 579 + (($number - 7) * 20);
            $items[] = $this->itemRow(
                (string) $number,
                $this->clock($start),
                $this->clock($start + 20),
                100,
            );
        }

        return $items;
    }

    private function itemRow(
        string $number,
        string $start,
        string $finish,
        float $target,
        float $actual = 0,
    ): array {
        return [
            'no' => $number,
            'start' => $start,
            'finish' => $finish,
            'id' => 'ITEM-'.$number,
            'fabric' => 'FABRIC '.$number,
            'meter' => $target,
            'actual' => $actual,
            'is_break' => false,
            'is_production' => true,
        ];
    }

    private function breakRow(string $start, string $finish, string $label): array
    {
        return [
            'start' => $start,
            'finish' => $finish,
            'remark' => $label,
            'is_break' => true,
            'is_production' => false,
        ];
    }

    private function item(array $items, string $number): array
    {
        foreach ($items as $item) {
            if (($item['no'] ?? null) === $number) {
                return $item;
            }
        }

        self::fail('Schedule item '.$number.' was not found.');
    }

    private function clock(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }
}
