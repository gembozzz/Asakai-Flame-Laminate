<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('item_masters', function (Blueprint $table) {
            $table->unsignedBigInteger('id_barang')->primary();
            $table->string('customer');
            $table->string('model');
            $table->string('fabric');
            $table->string('color');
            $table->string('foam');
            $table->string('ft')->nullable();
            $table->string('backing');
            $table->string('wip_code');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_masters');
    }
};
