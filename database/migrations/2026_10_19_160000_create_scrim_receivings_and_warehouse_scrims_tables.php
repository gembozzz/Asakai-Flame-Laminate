<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scrim_receivings', function (Blueprint $table): void {
            $table->id();
            $table->string('scrim_code');
            $table->string('scrim_type');
            $table->double('scrim_width');
            $table->string('lot_production');
            $table->double('qty');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('scrim_code');
            $table->index('lot_p    roduction');
        });

        Schema::create('warehouse_scrims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('scrim_receiving_id')->unique()->constrained('scrim_receivings')->restrictOnDelete();
            $table->string('scrim_code');
            $table->string('scrim_type');
            $table->double('scrim_width');
            $table->string('lot_production');
            $table->double('qty');
            $table->double('qty_remaining')->default(0);
            $table->string('location', 50)->nullable();
            $table->string('status')->default('in_stock');
            $table->timestamp('received_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('status');
            $table->index('scrim_code');
            $table->index('lot_production');
        });

        DB::table('scrim_receivings')
            ->orderBy('id')
            ->chunk(500, function ($receivings): void {
                foreach ($receivings as $receiving) {
                    $receivedAt = $receiving->created_at ?? now();

                    DB::table('warehouse_scrims')->insertOrIgnore([
                        'scrim_receiving_id' => $receiving->id,
                        'scrim_code' => $receiving->scrim_code,
                        'scrim_type' => $receiving->scrim_type,
                        'scrim_width' => $receiving->scrim_width,
                        'lot_production' => $receiving->lot_production,
                        'qty' => $receiving->qty,
                        'qty_remaining' => $receiving->qty,
                        'location' => null,
                        'status' => 'in_stock',
                        'received_at' => $receivedAt,
                        'created_by' => $receiving->created_by,
                        'created_at' => $receivedAt,
                        'updated_at' => $receivedAt,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_scrims');
        Schema::dropIfExists('scrim_receivings');
    }
};
