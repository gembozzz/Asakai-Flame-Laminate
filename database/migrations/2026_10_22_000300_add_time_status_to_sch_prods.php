<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sch_prods', function (Blueprint $table): void {
            $table->string('time_status', 32)->nullable()->after('finish_time');
        });
    }

    public function down(): void
    {
        Schema::table('sch_prods', function (Blueprint $table): void {
            $table->dropColumn('time_status');
        });
    }
};
