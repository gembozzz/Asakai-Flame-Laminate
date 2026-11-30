<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sch_prod_headers', function (Blueprint $table): void {
            $table->dropUnique(['schedule_date', 'shift', 'revisi']);
        });
    }

    public function down(): void
    {
        Schema::table('sch_prod_headers', function (Blueprint $table): void {
            $table->unique(['schedule_date', 'shift', 'revisi']);
        });
    }
};
