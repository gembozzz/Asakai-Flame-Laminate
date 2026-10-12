<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_accidents', function (Blueprint $table) {
            $table->index('date_of_accident', 'work_accidents_date_index');
            $table->index(['types_of_accident', 'date_of_accident'], 'work_accidents_type_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('work_accidents', function (Blueprint $table) {
            $table->dropIndex('work_accidents_date_index');
            $table->dropIndex('work_accidents_type_date_index');
        });
    }
};
