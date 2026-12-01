<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('join_wip_entry_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('join_wip_entry_id')->constrained('join_wip_entries')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('request_id')->unique();
            $table->json('old_values');
            $table->json('new_values');
            $table->timestamps();
            $table->index(['join_wip_entry_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('join_wip_entry_audits');
    }
};
