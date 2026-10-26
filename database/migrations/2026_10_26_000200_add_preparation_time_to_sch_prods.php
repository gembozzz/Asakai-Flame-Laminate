<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sch_prods', 'preparation_menit')) {
            Schema::table('sch_prods', function (Blueprint $table): void {
                $table->unsignedInteger('preparation_menit')->default(0)->after('speed');
            });
        }

        if (Schema::hasTable('sch_prod_segments')
            && ! Schema::hasColumn('sch_prod_segments', 'segment_type')) {
            Schema::table('sch_prod_segments', function (Blueprint $table): void {
                $table->string('segment_type', 16)->default('process')->after('seq');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sch_prod_segments')
            && Schema::hasColumn('sch_prod_segments', 'segment_type')) {
            Schema::table('sch_prod_segments', function (Blueprint $table): void {
                $table->dropColumn('segment_type');
            });
        }

        if (Schema::hasTable('sch_prods')
            && Schema::hasColumn('sch_prods', 'preparation_menit')) {
            Schema::table('sch_prods', function (Blueprint $table): void {
                $table->dropColumn('preparation_menit');
            });
        }
    }
};
