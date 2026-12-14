<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('join_fabric_trial_qr_logs', function (Blueprint $table): void {
            $table->id();
            $table->char('schedule_identity', 64);
            $table->char('payload_hash', 64);
            $table->foreignId('sch_prod_header_id')->nullable()
                ->constrained('sch_prod_headers')
                ->nullOnDelete();
            $table->uuid('product_uid');
            $table->string('qr_lot');
            $table->string('qr_qty');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['schedule_identity', 'payload_hash'], 'join_fabric_trial_qr_identity_payload_unique');
            $table->index(['sch_prod_header_id', 'product_uid'], 'join_fabric_trial_qr_product_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('join_fabric_trial_qr_logs');
    }
};
