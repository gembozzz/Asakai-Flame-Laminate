<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sch_prod_headers', function (Blueprint $table): void {
            $table->id();
            $table->string('prod_id', 100)->unique();
            $table->date('schedule_date')->index();
            $table->string('shift', 50);
            $table->unsignedInteger('revisi')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['schedule_date', 'shift', 'revisi']);
            $table->unique(['schedule_date', 'shift', 'revisi']);
        });

        Schema::create('sch_prods', function (Blueprint $table): void {
            $table->id();
            $table->string('schprod_id', 100);
            $table->foreign('schprod_id')->references('prod_id')->on('sch_prod_headers')->cascadeOnDelete();
            $table->unsignedInteger('no_urut');
            $table->time('start_time')->nullable();
            $table->time('finish_time')->nullable();
            $table->string('id_barang');
            $table->string('no_setting')->nullable();
            $table->string('customer')->nullable();
            $table->string('model')->nullable();
            $table->string('fabric')->nullable();
            $table->string('color')->nullable();
            $table->string('ft')->nullable();
            $table->string('foam')->nullable();
            $table->string('size_foam')->nullable();
            $table->string('tricot')->nullable();
            $table->string('wip_code', 255)->nullable()->index();
            $table->string('foam_code')->nullable();
            $table->string('foam_alt')->nullable();
            $table->string('scrim_code')->nullable();
            $table->double('qty_roll')->nullable();
            $table->double('speed')->nullable();
            $table->double('meter')->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->double('actual_meter')->default(0);
            $table->unsignedInteger('actual_roll')->default(0);
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['schprod_id', 'no_urut']);
            $table->index(['schprod_id', 'no_urut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sch_prods');
        Schema::dropIfExists('sch_prod_headers');
    }
};
