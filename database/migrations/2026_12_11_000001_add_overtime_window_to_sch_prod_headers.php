<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sch_prod_headers', function (Blueprint $table): void {
            $table->time('overtime_start')->nullable()->after('shift');
            $table->time('overtime_end')->nullable()->after('overtime_start');
        });
    }

    public function down(): void
    {
        Schema::table('sch_prod_headers', function (Blueprint $table): void {
            $table->dropColumn(['schedule_mode', 'overtime_start', 'overtime_end']);
        });
    }
};
