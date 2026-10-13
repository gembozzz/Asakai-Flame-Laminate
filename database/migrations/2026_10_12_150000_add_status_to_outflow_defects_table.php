<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outflow_defects', function (Blueprint $table) {
            $table->enum('status', ['complain', 'claim'])->nullable()->after('location');
        });
    }

    public function down(): void
    {
        Schema::table('outflow_defects', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
