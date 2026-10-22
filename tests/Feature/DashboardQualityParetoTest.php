<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardQualityParetoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('internal_rejects', function (Blueprint $table): void {
            $table->id();
            $table->date('finding_date');
            $table->string('defect_type');
            $table->double('defect_qty');
        });

        Schema::create('outflow_defects', function (Blueprint $table): void {
            $table->id();
            $table->date('finding_date');
            $table->string('defect_type');
            $table->double('defect_qty');
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('outflow_defects');
        Schema::dropIfExists('internal_rejects');

        parent::tearDown();
    }

    public function test_internal_and_outflow_pareto_data_are_aggregated_separately_per_month(): void
    {
        \DB::table('internal_rejects')->insert([
            ['finding_date' => '2026-10-03', 'defect_type' => 'Curl', 'defect_qty' => 5],
            ['finding_date' => '2026-10-04', 'defect_type' => ' curl ', 'defect_qty' => 3],
            ['finding_date' => '2026-10-05', 'defect_type' => 'Deform', 'defect_qty' => 2],
            ['finding_date' => '2026-09-30', 'defect_type' => 'Curl', 'defect_qty' => 100],
        ]);
        \DB::table('outflow_defects')->insert([
            ['finding_date' => '2026-10-06', 'defect_type' => 'Dirty', 'defect_qty' => 10],
        ]);

        $internal = app(DashboardController::class)->qualityPareto(
            Request::create('/dashboard/quality/pareto', 'GET', [
                'source' => 'internal',
                'month' => '2026-10',
            ]),
        )->getData(true);
        $outflow = app(DashboardController::class)->qualityPareto(
            Request::create('/dashboard/quality/pareto', 'GET', [
                'source' => 'outflow',
                'month' => '2026-10',
            ]),
        )->getData(true);

        $this->assertSame(['Curl', 'Deform'], $internal['labels']);
        $this->assertEquals([8.0, 2.0], $internal['values']);
        $this->assertEquals([80.0, 100.0], $internal['cumulative']);
        $this->assertEquals(10.0, $internal['total']);

        $this->assertSame(['Dirty'], $outflow['labels']);
        $this->assertEquals([10.0], $outflow['values']);
        $this->assertEquals([100.0], $outflow['cumulative']);
        $this->assertEquals(10.0, $outflow['total']);
    }
}
