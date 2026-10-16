<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('foam_receiving', function (Blueprint $table): void {
            $table->unsignedInteger('roll')->default(1)->after('type_foam');
        });
    }

    public function down(): void
    {
        Schema::table('foam_receiving', function (Blueprint $table): void {
            $table->dropColumn('roll');
        });
    }
};
