<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('join_fabric_scans', 'canceled_slot_no')) {
            Schema::table('join_fabric_scans', function (Blueprint $table): void {
                $table->unsignedSmallInteger('canceled_slot_no')->nullable()->after('user_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('join_fabric_scans', 'canceled_slot_no')) {
            Schema::table('join_fabric_scans', function (Blueprint $table): void {
                $table->dropColumn('canceled_slot_no');
            });
        }
    }
};
