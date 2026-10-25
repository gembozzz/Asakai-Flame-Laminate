<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sch_prods', function (Blueprint $table): void {
            $table->double('qty_roll')->nullable()->change();
            $table->double('speed')->nullable()->change();
            $table->double('meter')->nullable()->change();
            $table->double('actual_meter')->default(0)->change();
        });

        Schema::table('sch_join_wips', function (Blueprint $table): void {
            $table->double('meter')->nullable()->change();
            $table->double('actual_meter')->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('sch_prods', function (Blueprint $table): void {
            $table->double('qty_roll')->nullable()->change();
            $table->double('speed')->nullable()->change();
            $table->double('meter')->nullable()->change();
            $table->double('actual_meter')->default(0)->change();
        });

        Schema::table('sch_join_wips', function (Blueprint $table): void {
            $table->double('meter')->nullable()->change();
            $table->double('actual_meter')->default(0)->change();
        });
    }
};
