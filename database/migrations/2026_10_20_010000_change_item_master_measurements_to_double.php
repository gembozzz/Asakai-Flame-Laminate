<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_masters', function (Blueprint $table): void {
            $table->double('foam_width')->nullable()->change();
            $table->double('qty_roll')->nullable()->change();
            $table->double('speed')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('item_masters', function (Blueprint $table): void {
            $table->decimal('foam_width', 10, 2)->nullable()->change();
            $table->decimal('qty_roll', 10, 2)->nullable()->change();
            $table->decimal('speed', 10, 2)->nullable()->change();
        });
    }
};
