<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardAbsentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->string('nik');
            $table->string('employee_name');
            $table->string('departement');
            $table->string('employee_photo')->nullable();
        });

        Schema::create('attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id');
            $table->date('attendance_date');
            $table->string('status');
            $table->text('notes')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('employees');

        parent::tearDown();
    }

    public function test_summary_uses_month_range_while_morality_uses_only_today(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-19 10:00:00', 'Asia/Jakarta'));
        $this->createAbsence('2026-10-19', 'Budi');
        $this->createAbsence('2026-10-20', 'Siti');
        $this->createAbsence('2026-09-30', 'Andi');

        $summary = app(DashboardController::class)->absent(Request::create('/dashboard/absent', 'GET', [
            'abs_start' => '2026-10-01',
            'abs_end' => '2026-10-31',
        ]))->getData(true);

        $morality = app(DashboardController::class)->absent(Request::create('/dashboard/absent', 'GET', [
            'scope' => 'morality',
            'abs_start' => '2026-10-01',
            'abs_end' => '2026-10-31',
        ]))->getData(true);

        $this->assertSame(2, $summary['count']);
        $this->assertSame('01 Okt 2026 - 31 Okt 2026', $summary['label']);
        $this->assertSame(['Budi', 'Siti'], array_column($summary['rows'], 'employee_name'));
        $this->assertSame(1, $morality['count']);
        $this->assertSame('19 Oktober 2026', $morality['label']);
        $this->assertSame(['Budi'], array_column($morality['rows'], 'employee_name'));
    }

    public function test_morality_accepts_a_selected_attendance_date_range(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-19 10:00:00', 'Asia/Jakarta'));
        $this->createAbsence('2026-10-16', 'Budi');
        $this->createAbsence('2026-10-19', 'Siti');
        $this->createAbsence('2026-10-20', 'Andi');

        $morality = app(DashboardController::class)->absent(Request::create('/dashboard/absent', 'GET', [
            'scope' => 'morality',
            'morality_start' => '2026-10-16',
            'morality_end' => '2026-10-19',
        ]))->getData(true);

        $this->assertSame(2, $morality['count']);
        $this->assertSame('16 Okt 2026 - 19 Okt 2026', $morality['label']);
        $this->assertSame(['Budi', 'Siti'], array_column($morality['rows'], 'employee_name'));
    }

    private function createAbsence(string $date, string $name): void
    {
        $employeeId = DB::table('employees')->insertGetId([
            'nik' => $name,
            'employee_name' => $name,
            'departement' => 'Flame Laminate',
        ]);

        DB::table('attendances')->insert([
            'employee_id' => $employeeId,
            'attendance_date' => $date,
            'status' => 'absent',
        ]);
    }
}
