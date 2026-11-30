<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sch_prods', 'source_product_uid')) {
            Schema::table('sch_prods', function (Blueprint $table): void {
                $table->uuid('source_product_uid')->nullable()->after('product_uid');
            });
        }

        if (! Schema::hasColumn('sch_prods', 'continuation_index')) {
            Schema::table('sch_prods', function (Blueprint $table): void {
                $table->unsignedSmallInteger('continuation_index')->default(0)->after('source_product_uid');
            });
        }
    }

    public function down(): void
    {
        // These columns are part of the established schedule schema and must remain available.
    }
};
