<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sch_wips', function (Blueprint $table): void {
            $table->enum('wip_type', ['REGULAR', 'TRIAL'])->default('REGULAR')->after('wip_code');
        });
    }

    public function down(): void
    {
        Schema::table('sch_wips', function (Blueprint $table): void {
            $table->dropColumn('wip_type');
        });
    }
};
