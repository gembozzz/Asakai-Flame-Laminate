<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sch_join_wips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sch_prod_id')->unique()->constrained('sch_prods')->restrictOnDelete();
            $table->date('tanggal')->index();
            $table->unsignedInteger('no_urut');
            $table->string('wip_code', 255)->index();
            $table->string('foam_code')->nullable();
            $table->string('foam_alt')->nullable();
            $table->string('type_foam')->nullable();
            $table->string('width')->nullable();
            $table->string('thickness')->nullable();
            $table->string('scrim')->nullable();
            $table->string('scrim_code')->nullable();
            $table->string('scrim_width')->nullable();
            $table->string('wip_ft')->nullable();
            $table->double('meter')->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->double('actual_meter')->default(0);
            $table->unsignedInteger('actual_roll')->default(0);
            $table->time('start_time')->nullable();
            $table->time('finish_time')->nullable();
            $table->string('shift', 50)->nullable();
            $table->text('keterangan')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['tanggal', 'no_urut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sch_join_wips');
    }
};
