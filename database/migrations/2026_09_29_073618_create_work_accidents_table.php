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
        Schema::create('work_accidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('employees')->onDelete('cascade');
            $table->date('date_of_accident');
            $table->enum('types_of_accident', ['work_accident', 'traffic_accident']);
            $table->string('location_of_accident');
            $table->text('chronology')->nullable();
            $table->string('type_of_injury')->nullable();
            $table->string('treatment')->nullable();
            $table->enum('status', ['being handled', 'handled'])->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('work_accidents');
    }
};
