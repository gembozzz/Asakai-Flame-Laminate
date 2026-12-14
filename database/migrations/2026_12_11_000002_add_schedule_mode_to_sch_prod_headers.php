<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sch_prod_headers', function (Blueprint $table): void {
            $table->string('schedule_mode', 20)->nullable()->after('shift');
        });
    }

    public function down(): void
    {
        Schema::table('sch_prod_headers', function (Blueprint $table): void {
            $table->dropColumn('schedule_mode');
        });
    }
};
