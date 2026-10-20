<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_masters', function (Blueprint $table): void {
            $table->string('foam_alt')->nullable()->after('foam_code');
            $table->decimal('foam_width', 10, 2)->nullable()->after('foam_alt');
            $table->string('scrim_code')->nullable()->after('foam_width');
            $table->string('id_setting')->nullable()->after('scrim_width');
            $table->decimal('qty_roll', 10, 2)->nullable()->after('id_setting');
            $table->decimal('speed', 10, 2)->nullable()->after('qty_roll');
            $table->index('foam_alt');
            $table->index('scrim_code');
        });
    }

    public function down(): void
    {
        Schema::table('item_masters', function (Blueprint $table): void {
            $table->dropIndex('item_masters_foam_alt_index');
            $table->dropIndex('item_masters_scrim_code_index');
            $table->dropColumn([
                'foam_alt',
                'foam_width',
                'scrim_code',
                'id_setting',
                'qty_roll',
                'speed',
            ]);
        });
    }
};
