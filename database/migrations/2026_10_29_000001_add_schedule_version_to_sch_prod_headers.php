<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sch_prod_headers', function (Blueprint $table): void {
            $table->unsignedInteger('schedule_version')->default(0);
            $table->string('revision_reason', 1000)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sch_prod_headers', function (Blueprint $table): void {
            $table->dropColumn(['schedule_version', 'revision_reason']);
        });
    }
};
