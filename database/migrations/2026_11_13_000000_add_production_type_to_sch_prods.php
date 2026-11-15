<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sch_prods', 'production_type')) {
            Schema::table('sch_prods', function (Blueprint $table): void {
                $table->string('production_type', 10)->default('regular');
            });
        }

        if (! Schema::hasColumn('sch_prods', 'duration_minutes')) {
            Schema::table('sch_prods', function (Blueprint $table): void {
                $table->unsignedSmallInteger('duration_minutes')->nullable();
            });
        }

        $indexes = collect(Schema::getIndexes('sch_prods'))
            ->pluck('name')
            ->all();
        if (! in_array('sch_prods_production_type_index', $indexes, true)) {
            Schema::table('sch_prods', function (Blueprint $table): void {
                $table->index('production_type', 'sch_prods_production_type_index');
            });
        }

        Schema::table('sch_prods', function (Blueprint $table): void {
            $table->string('id_barang')->nullable()->change();
        });

        DB::table('sch_prods')
            ->where(function ($query): void {
                $query->whereNull('row_type')->orWhere('row_type', 'product');
            })
            ->where(function ($query): void {
                $query->whereNull('id_barang')
                    ->orWhereRaw("TRIM(id_barang) = ''")
                    ->orWhereRaw("UPPER(TRIM(id_barang)) = 'TRIAL'");
            })
            ->where(function ($query): void {
                $query->whereRaw("UPPER(TRIM(COALESCE(no_setting, ''))) = 'TRIAL'")
                    ->orWhereRaw("UPPER(TRIM(COALESCE(id_barang, ''))) = 'TRIAL'");
            })
            ->update(['production_type' => 'trial']);

        $ambiguousRows = DB::table('sch_prods')
            ->where(function ($query): void {
                $query->whereNull('row_type')->orWhere('row_type', 'product');
            })
            ->where(function ($query): void {
                $query->whereNull('id_barang')->orWhereRaw("TRIM(id_barang) = ''");
            })
            ->whereRaw("UPPER(TRIM(COALESCE(no_setting, ''))) <> 'TRIAL'")
            ->count();

        if ($ambiguousRows > 0) {
            Log::warning('Production type backfill left unlabeled rows as regular.', [
                'ambiguous_unlabeled_rows' => $ambiguousRows,
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sch_prods', 'production_type')) {
            Schema::table('sch_prods', function (Blueprint $table): void {
                $table->dropIndex('sch_prods_production_type_index');
                $table->dropColumn('production_type');
            });
        }

        if (Schema::hasColumn('sch_prods', 'duration_minutes')) {
            Schema::table('sch_prods', function (Blueprint $table): void {
                $table->dropColumn('duration_minutes');
            });
        }
    }
};
