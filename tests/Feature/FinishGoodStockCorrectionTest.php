<?php

namespace Tests\Feature;

use App\Models\WarehouseFinishGood;
use App\Services\FinishGoodService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FinishGoodStockCorrectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('warehouse_finish_goods', function (Blueprint $table): void {
            $table->id();
            $table->string('fg_code')->unique();
            $table->unsignedBigInteger('join_fabric_id')->unique();
            $table->string('lot_fabric');
            $table->date('production_date');
            $table->decimal('qty_initial', 12, 2);
            $table->decimal('qty_remaining', 12, 2);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('finish_good_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('finish_good_id');
            $table->string('type');
            $table->decimal('qty', 12, 2);
            $table->decimal('qty_before', 12, 2);
            $table->decimal('qty_after', 12, 2);
            $table->string('reference_no')->nullable();
            $table->string('customer')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('created_at');
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('finish_good_movements');
        Schema::dropIfExists('warehouse_finish_goods');

        parent::tearDown();
    }

    public function test_stock_correction_records_an_adjustment_and_respects_original_quantity(): void
    {
        $finishGood = WarehouseFinishGood::query()->create([
            'fg_code' => 'FG-001',
            'join_fabric_id' => 1,
            'lot_fabric' => 'LOT-A',
            'production_date' => '2026-10-21',
            'qty_initial' => 100,
            'qty_remaining' => 80,
        ]);
        $service = app(FinishGoodService::class);

        $corrected = $service->correctQuantity($finishGood, 85.5, 'Hasil hitung fisik', 0);

        $this->assertSame(85.5, (float) $corrected->fresh()->qty_remaining);
        $this->assertDatabaseHas('finish_good_movements', [
            'finish_good_id' => $finishGood->id,
            'type' => 'adjustment',
            'qty' => 5.5,
            'qty_before' => 80,
            'qty_after' => 85.5,
            'notes' => 'Hasil hitung fisik',
        ]);

        $this->expectException(ValidationException::class);
        $service->correctQuantity($finishGood, 100.01, 'Jumlah melebihi qty awal', 0);
    }
}
