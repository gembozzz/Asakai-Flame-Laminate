<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sch_prod_slices', function (Blueprint $table): void {
            $table->string('urgent_label_suffix', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sch_prod_slices', function (Blueprint $table): void {
            $table->dropColumn('urgent_label_suffix');
        });
    }
};
