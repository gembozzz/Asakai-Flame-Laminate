<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_fabrics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fabric_receiving_id')->unique()
                ->constrained('fabric_receivings')
                ->restrictOnDelete();
            $table->string('fabric_code');
            $table->string('fabric');
            $table->string('color');
            $table->string('lot_production');
            $table->string('roll_no', 50)->nullable();
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_remaining', 10, 2)->default(0);
            $table->string('location', 50)->nullable();
            $table->string('status')->default('in_stock')->index();
            $table->timestamp('received_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index('fabric_code');
            $table->index('color');
            $table->index('lot_production');
        });

        Schema::create('warehouse_fabric_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_fabric_id')
                ->constrained('warehouse_fabrics')
                ->restrictOnDelete();
            $table->index('warehouse_fabric_id');
            $table->string('type', 20);
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_before', 10, 2);
            $table->decimal('qty_after', 10, 2);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('reverses_movement_id')
                ->nullable()
                ->constrained('warehouse_fabric_movements')
                ->restrictOnDelete();
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['reference_type', 'reference_id']);
        });

        DB::table('fabric_receivings')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->chunkById(500, function ($receivings): void {
                foreach ($receivings as $receiving) {
                    $receivedAt = $receiving->created_at ?? now();

                    DB::table('warehouse_fabrics')->insertOrIgnore([
                        'fabric_receiving_id' => $receiving->id,
                        'fabric_code' => $receiving->fabric_code,
                        'fabric' => $receiving->fabric,
                        'color' => $receiving->color,
                        'lot_production' => $receiving->lot_production,
                        'roll_no' => $receiving->roll_no,
                        'qty' => $receiving->qty,
                        'qty_remaining' => $receiving->qty,
                        'location' => null,
                        'status' => (float) $receiving->qty > 0 ? 'in_stock' : 'issued',
                        'received_at' => $receivedAt,
                        'created_by' => $receiving->created_by,
                        'created_at' => $receivedAt,
                        'updated_at' => $receivedAt,
                    ]);
                }
            });

        DB::table('warehouse_fabrics')
            ->orderBy('id')
            ->chunkById(500, function ($rolls): void {
                foreach ($rolls as $roll) {
                    $hasInboundMovement = DB::table('warehouse_fabric_movements')
                        ->where('warehouse_fabric_id', $roll->id)
                        ->where('type', 'in')
                        ->exists();

                    if ($hasInboundMovement) {
                        continue;
                    }

                    DB::table('warehouse_fabric_movements')->insert([
                        'warehouse_fabric_id' => $roll->id,
                        'type' => 'in',
                        'qty' => $roll->qty,
                        'qty_before' => 0,
                        'qty_after' => $roll->qty,
                        'note' => 'Penerimaan awal (backfill).',
                        'user_id' => $roll->created_by,
                        'created_at' => $roll->received_at,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_fabric_movements');
        Schema::dropIfExists('warehouse_fabrics');
    }
};
