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
        Schema::create('sch_wips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schwip_id')->constrained('sch_wip_headers')->cascadeOnDelete();
            $table->dateTime('start')->nullable();
            $table->dateTime('finish')->nullable();
            $table->string('no_setting')->nullable();
            $table->string('wip_code')->nullable()->index();
            $table->unsignedInteger('roll')->nullable();
            $table->decimal('meter', 12, 3)->nullable();
            $table->decimal('actual', 12, 3)->nullable();
            $table->text('keterangan')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('type_foam')->nullable();
            $table->string('qty_foam')->nullable();
            $table->string('width')->nullable();
            $table->string('thickness')->nullable();
            $table->string('scrim')->nullable();
            $table->string('scrim_width')->nullable();
            $table->string('wip_ft')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sch_wips');
    }
};
