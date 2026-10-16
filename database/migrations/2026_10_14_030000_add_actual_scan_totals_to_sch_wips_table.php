<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sch_wips', 'actual_roll')) {
            Schema::table('sch_wips', function (Blueprint $table): void {
                $table->unsignedInteger('actual_roll')->default(0);
            });
        }

        if (! Schema::hasColumn('sch_wips', 'actual_meter')) {
            Schema::table('sch_wips', function (Blueprint $table): void {
                $table->decimal('actual_meter', 12, 3)->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sch_wips', 'actual_meter')) {
            Schema::table('sch_wips', function (Blueprint $table): void {
                $table->dropColumn('actual_meter');
            });
        }

        if (Schema::hasColumn('sch_wips', 'actual_roll')) {
            Schema::table('sch_wips', function (Blueprint $table): void {
                $table->dropColumn('actual_roll');
            });
        }
    }
};
