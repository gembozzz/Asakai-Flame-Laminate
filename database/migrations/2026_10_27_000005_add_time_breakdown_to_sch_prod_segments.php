<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sch_prod_segments', function (Blueprint $table): void {
            if (! Schema::hasColumn('sch_prod_segments', 'preparation_minutes')) {
                $table->unsignedSmallInteger('preparation_minutes')->default(0);
            }
            if (! Schema::hasColumn('sch_prod_segments', 'process_minutes')) {
                $table->unsignedSmallInteger('process_minutes')->default(0);
            }
            if (! Schema::hasColumn('sch_prod_segments', 'duration_minutes')) {
                $table->unsignedSmallInteger('duration_minutes')->default(0);
            }
        });
    }

    public function down(): void
    {
        $columns = array_values(array_filter(
            ['preparation_minutes', 'process_minutes', 'duration_minutes'],
            static fn (string $column): bool => Schema::hasColumn('sch_prod_segments', $column),
        ));

        if ($columns !== []) {
            Schema::table('sch_prod_segments', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }
};
