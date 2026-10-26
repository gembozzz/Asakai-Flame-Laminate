<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sch_prods', 'row_type')) {
            Schema::table('sch_prods', function (Blueprint $table): void {
                $table->string('row_type', 16)->default('product')->after('no_urut');
            });
        }

        if (! Schema::hasColumn('sch_prods', 'break_label')) {
            Schema::table('sch_prods', function (Blueprint $table): void {
                $table->string('break_label', 32)->nullable()->after('row_type');
            });
        }

        if (Schema::hasIndex('sch_prods', ['schprod_id', 'no_urut'], 'unique')) {
            Schema::table('sch_prods', function (Blueprint $table): void {
                $table->dropUnique(['schprod_id', 'no_urut']);
            });
        }

        Schema::table('sch_prods', function (Blueprint $table): void {
            $table->unsignedInteger('no_urut')->nullable()->change();
            $table->string('id_barang')->nullable()->change();
        });

        if (! Schema::hasTable('sch_prod_segments')) {
            Schema::create('sch_prod_segments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('sch_prod_id')->constrained('sch_prods')->restrictOnDelete();
                $table->unsignedInteger('seq');
                $table->time('start_time');
                $table->time('finish_time');
                $table->decimal('meter', 10, 2)->nullable();
                $table->unsignedInteger('roll')->nullable();
                $table->timestamps();
                $table->unique(['sch_prod_id', 'seq']);
            });
        }

        DB::table('sch_prods')->whereNull('row_type')->update(['row_type' => 'product']);
    }

    public function down(): void
    {
        if (Schema::hasTable('sch_prods')
            && Schema::hasColumn('sch_prods', 'row_type')
            && DB::table('sch_prods')->where('row_type', 'break')->exists()) {
            throw new RuntimeException('Schedule break rows exist; migrate them before rolling back this migration.');
        }

        Schema::dropIfExists('sch_prod_segments');

        if (! Schema::hasIndex('sch_prods', ['schprod_id', 'no_urut'], 'unique')) {
            Schema::table('sch_prods', function (Blueprint $table): void {
                $table->unique(['schprod_id', 'no_urut']);
            });
        }

        Schema::table('sch_prods', function (Blueprint $table): void {
            $table->unsignedInteger('no_urut')->nullable(false)->change();
            $table->string('id_barang')->nullable(false)->change();
            $columnsToDrop = array_values(array_filter(
                ['row_type', 'break_label'],
                fn (string $column): bool => Schema::hasColumn('sch_prods', $column),
            ));
            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};
