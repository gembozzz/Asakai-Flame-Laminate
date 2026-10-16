<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('sch_wip_headers', 'keterangan')) {
            Schema::table('sch_wip_headers', function (Blueprint $table): void {
                $table->dropColumn('keterangan');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('sch_wip_headers', 'keterangan')) {
            Schema::table('sch_wip_headers', function (Blueprint $table): void {
                $table->text('keterangan')->nullable();
            });
        }
    }
};
