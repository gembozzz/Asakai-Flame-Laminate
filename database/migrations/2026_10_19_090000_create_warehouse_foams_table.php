<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_foams', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('foam_receiving_id')->unique()->constrained('foam_receiving')->restrictOnDelete();
            $table->string('foam_code');
            $table->string('lot_looper')->nullable();
            $table->string('lot_foaming');
            $table->string('type_foam')->nullable();
            $table->string('size_foam');
            $table->decimal('qty', 12, 3);
            $table->string('location', 50)->nullable();
            $table->string('status')->default('in_stock');
            $table->timestamp('received_at');
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('status');
            $table->index('foam_code');
            $table->index('lot_looper');
        });

        DB::table('foam_receiving')
            ->orderBy('id')
            ->chunk(500, function ($receivings): void {
                $now = now();
                $rows = $receivings->map(fn (object $receiving): array => [
                    'foam_receiving_id' => $receiving->id,
                    'foam_code' => $receiving->foam_code,
                    'lot_looper' => $receiving->lot_looper,
                    'lot_foaming' => $receiving->lot_foaming,
                    'type_foam' => $receiving->type_foam,
                    'size_foam' => $receiving->size_foam,
                    'qty' => $receiving->qty_foam,
                    'location' => null,
                    'status' => 'in_stock',
                    'received_at' => $receiving->received_at,
                    'issued_at' => null,
                    'issued_by' => null,
                    'created_by' => $receiving->received_by,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                DB::table('warehouse_foams')->insertOrIgnore($rows);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_foams');
    }
};
