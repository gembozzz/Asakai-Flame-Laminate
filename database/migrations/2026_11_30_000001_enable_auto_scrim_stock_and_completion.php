<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_scrims', function (Blueprint $table): void {
            $table->foreignId('scrim_receiving_id')->nullable()->change();
            $table->string('scrim_type')->nullable()->change();
            $table->double('scrim_width')->nullable()->change();
            $table->string('lot_production')->nullable()->change();
            $table->string('source', 20)->default('manual')->index('warehouse_scrims_source_index');
            $table->timestamp('auto_created_at')->nullable();
            $table->foreignId('auto_created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('auto_ref')->nullable();
            $table->string('auto_key', 64)->nullable()->unique('warehouse_scrims_auto_key_unique');
            $table->timestamp('completed_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('warehouse_scrims')->where('source', 'auto_scan')->exists()) {
            throw new \RuntimeException('Auto-created scrim stock exists; complete or remove it before rolling back.');
        }

        Schema::table('warehouse_scrims', function (Blueprint $table): void {
            $table->dropForeign(['auto_created_by']);
            $table->dropUnique('warehouse_scrims_auto_key_unique');
            $table->dropIndex('warehouse_scrims_source_index');
            $table->dropColumn([
                'source',
                'auto_created_at',
                'auto_created_by',
                'auto_ref',
                'auto_key',
                'completed_at',
            ]);
            $table->foreignId('scrim_receiving_id')->nullable(false)->change();
            $table->string('scrim_type')->nullable(false)->change();
            $table->double('scrim_width')->nullable(false)->change();
            $table->string('lot_production')->nullable(false)->change();
        });
    }
};
