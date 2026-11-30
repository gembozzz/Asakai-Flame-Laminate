<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('join_wip_entries', function (Blueprint $table): void {
            $table->string('substitute_reason', 30)->nullable()->after('wip_code');
            $table->index(['substitute_reason']);
        });
    }

    public function down(): void
    {
        Schema::table('join_wip_entries', function (Blueprint $table): void {
            $table->dropIndex(['substitute_reason']);
            $table->dropColumn('substitute_reason');
        });
    }
};
