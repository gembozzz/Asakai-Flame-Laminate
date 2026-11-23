<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maketory_scans', function (Blueprint $table): void {
            $table->index(['scan_date', 'scanned_at'], 'maketory_scan_date_time_index');
            $table->index(['scan_date', 'fabric_id'], 'maketory_scan_date_fabric_index');
        });
    }

    public function down(): void
    {
        Schema::table('maketory_scans', function (Blueprint $table): void {
            $table->dropIndex('maketory_scan_date_time_index');
            $table->dropIndex('maketory_scan_date_fabric_index');
        });
    }
};
