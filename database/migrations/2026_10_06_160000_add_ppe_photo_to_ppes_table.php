<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ppes', 'ppe_photo')) {
            Schema::table('ppes', function (Blueprint $table) {
                $table->string('ppe_photo')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ppes', 'ppe_photo')) {
            Schema::table('ppes', function (Blueprint $table) {
                $table->dropColumn('ppe_photo');
            });
        }
    }
};
