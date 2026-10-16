<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sch_wips', 'actual')) {
            Schema::table('sch_wips', function (Blueprint $table): void {
                $table->decimal('actual', 12, 3)->nullable()->after('meter');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sch_wips', 'actual')) {
            Schema::table('sch_wips', function (Blueprint $table): void {
                $table->dropColumn('actual');
            });
        }
    }
};
