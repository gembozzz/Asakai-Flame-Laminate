<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('tricot_templates');
    }

    public function down(): void
    {
        if (Schema::hasTable('tricot_templates')) {
            return;
        }

        Schema::create('tricot_templates', function (Blueprint $table): void {
            $table->id();
            $table->enum('match_type', ['backing', 'scrim_code']);
            $table->string('match_value');
            $table->string('template', 255);
            $table->timestamps();
            $table->unique(['match_type', 'match_value']);
        });
    }
};
