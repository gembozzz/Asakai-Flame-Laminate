<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('foam_receiving', function (Blueprint $table): void {
            $table->renameColumn('lot_production', 'lot_foaming');
            $table->string('lot_looper')->nullable()->after('foam_code');
        });
    }

    public function down(): void
    {
        Schema::table('foam_receiving', function (Blueprint $table): void {
            $table->dropColumn('lot_looper');
            $table->renameColumn('lot_foaming', 'lot_production');
        });
    }
};
