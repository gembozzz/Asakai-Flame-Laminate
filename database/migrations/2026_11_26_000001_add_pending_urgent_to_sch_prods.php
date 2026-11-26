<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sch_prods', 'is_pending_urgent')) {
            Schema::table('sch_prods', function (Blueprint $table): void {
                $table->boolean('is_pending_urgent')->default(false)->after('is_urgent');
            });
        }
        if (! Schema::hasColumn('sch_prods', 'source_product_uid')) {
            Schema::table('sch_prods', function (Blueprint $table): void {
                $table->uuid('source_product_uid')->nullable()->after('product_uid');
                $table->unsignedSmallInteger('continuation_index')->default(0)->after('source_product_uid');
            });
        }
    }

    public function down(): void
    {
        Schema::table('sch_prods', function (Blueprint $table): void {
            $table->dropColumn(['source_product_uid', 'continuation_index']);
            $table->dropColumn('is_pending_urgent');
        });
    }
};
