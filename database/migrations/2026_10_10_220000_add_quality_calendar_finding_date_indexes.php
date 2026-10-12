<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('internal_rejects', function (Blueprint $table) {
            $table->index('finding_date', 'internal_rejects_finding_date_index');
        });

        Schema::table('outflow_defects', function (Blueprint $table) {
            $table->index('finding_date', 'outflow_defects_finding_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('internal_rejects', function (Blueprint $table) {
            $table->dropIndex('internal_rejects_finding_date_index');
        });

        Schema::table('outflow_defects', function (Blueprint $table) {
            $table->dropIndex('outflow_defects_finding_date_index');
        });
    }
};
