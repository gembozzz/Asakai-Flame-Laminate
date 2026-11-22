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
        Schema::create('internal_rejects', function (Blueprint $table) {
            $table->id();
            $table->string('id_barang');
            if (Schema::hasTable('item_masters')) {
                $table->foreign('id_barang')->references('id_barang')->on('item_masters')->cascadeOnUpdate()->restrictOnDelete();
            }
            $table->date('lot_production')->nullable();
            $table->date('finding_date');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('employees')->onDelete('cascade');
            $table->enum('defect_type', ['curl', 'deform', 'dirty', 'miss process', 'no bonding', 'orange skin', 'foam bantat', 'wrinkle/fishbone', 'pin hole', 'galer', 'not center', 'dimensi']);
            $table->double('defect_qty');
            $table->string('defect_photo')->nullable();
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('internal_rejects');
    }
};
