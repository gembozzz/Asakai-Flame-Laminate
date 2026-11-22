<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_masters', function (Blueprint $table): void {
            $table->string('tricot_label', 255)->nullable()->after('backing');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tricot_templates');

        Schema::table('item_masters', function (Blueprint $table): void {
            $table->dropColumn('tricot_label');
        });
    }
};
