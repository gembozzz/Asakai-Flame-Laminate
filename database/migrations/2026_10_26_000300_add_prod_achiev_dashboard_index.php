<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prod_achievs', function (Blueprint $table): void {
            $table->index(
                ['prod_date', 'prod_target', 'prod_realization'],
                'prod_achievs_dashboard_date_totals_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('prod_achievs', function (Blueprint $table): void {
            $table->dropIndex('prod_achievs_dashboard_date_totals_index');
        });
    }
};
