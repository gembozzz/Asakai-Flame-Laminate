<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_foams', function (Blueprint $table): void {
            $table->foreignId('foam_receiving_id')->nullable()->change();
            $table->string('type_foam')->nullable()->change();
            $table->string('size_foam')->nullable()->change();
            $table->timestamp('received_at')->nullable()->change();
            $table->string('source', 20)->default('manual')->index();
            $table->timestamp('auto_created_at')->nullable();
            $table->foreignId('auto_created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('auto_ref')->nullable();
            $table->string('auto_key', 64)->nullable()->unique();
            $table->timestamp('completed_at')->nullable();
        });

        Schema::table('warehouse_wips', function (Blueprint $table): void {
            $table->foreignId('sch_wip_id')->nullable()->change();
            $table->string('schwip_id')->nullable()->change();
            $table->dateTime('produced_at')->nullable()->change();
            $table->string('source', 20)->default('manual')->index();
            $table->timestamp('auto_created_at')->nullable();
            $table->foreignId('auto_created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('auto_ref')->nullable();
            $table->string('auto_key', 64)->nullable()->unique();
            $table->timestamp('completed_at')->nullable();
        });

        Schema::table('warehouse_fabrics', function (Blueprint $table): void {
            $table->foreignId('fabric_receiving_id')->nullable()->change();
            $table->timestamp('received_at')->nullable()->change();
            $table->string('source', 20)->default('manual')->index();
            $table->timestamp('auto_created_at')->nullable();
            $table->foreignId('auto_created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('auto_ref')->nullable();
            $table->string('auto_key', 64)->nullable()->unique();
            $table->timestamp('completed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('warehouse_foams', function (Blueprint $table): void {
            $table->dropForeign(['auto_created_by']);
            $table->dropUnique(['auto_key']);
            $table->dropIndex(['source']);
            $table->dropColumn(['source', 'auto_created_at', 'auto_created_by', 'auto_ref', 'auto_key', 'completed_at']);
        });

        Schema::table('warehouse_wips', function (Blueprint $table): void {
            $table->dropForeign(['auto_created_by']);
            $table->dropUnique(['auto_key']);
            $table->dropIndex(['source']);
            $table->dropColumn(['source', 'auto_created_at', 'auto_created_by', 'auto_ref', 'auto_key', 'completed_at']);
        });

        Schema::table('warehouse_fabrics', function (Blueprint $table): void {
            $table->dropForeign(['auto_created_by']);
            $table->dropUnique(['auto_key']);
            $table->dropIndex(['source']);
            $table->dropColumn(['source', 'auto_created_at', 'auto_created_by', 'auto_ref', 'auto_key', 'completed_at']);
        });
    }
};
