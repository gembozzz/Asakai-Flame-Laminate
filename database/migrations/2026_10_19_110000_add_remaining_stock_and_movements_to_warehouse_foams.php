<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_foams', function (Blueprint $table): void {
            $table->decimal('qty_remaining', 10, 2)->default(0)->after('qty');
        });

        DB::table('warehouse_foams')->update([
            'qty_remaining' => DB::raw("CASE WHEN status = 'in_stock' THEN qty ELSE 0 END"),
        ]);

        DB::table('warehouse_foams')->update([
            'status' => DB::raw("CASE WHEN qty_remaining > 0 THEN 'in_stock' ELSE 'issued' END"),
        ]);

        Schema::create('warehouse_foam_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_foam_id')->constrained('warehouse_foams')->restrictOnDelete();
            $table->string('type', 20);
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_before', 10, 2);
            $table->decimal('qty_after', 10, 2);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->index(['reference_type', 'reference_id'], 'warehouse_foam_movements_reference_index');
        });

        DB::table('warehouse_foams')
            ->orderBy('id')
            ->chunk(500, function ($foams): void {
                foreach ($foams as $foam) {
                    DB::table('warehouse_foam_movements')->insertOrIgnore([
                        'warehouse_foam_id' => $foam->id,
                        'type' => 'in',
                        'qty' => $foam->qty,
                        'qty_before' => 0,
                        'qty_after' => $foam->qty,
                        'reference_type' => null,
                        'reference_id' => null,
                        'note' => 'Backfill histori penerimaan warehouse foam.',
                        'user_id' => $foam->created_by,
                        'created_at' => $foam->received_at,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_foam_movements');

        Schema::table('warehouse_foams', function (Blueprint $table): void {
            $table->dropColumn('qty_remaining');
        });
    }
};
