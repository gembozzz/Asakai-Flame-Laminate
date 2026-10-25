<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_masters', function (Blueprint $table): void {
            $table->string('fabric_code', 255)->nullable()->after('model');
            $table->index('fabric_code');
        });

        Schema::table('sch_prods', function (Blueprint $table): void {
            $table->string('fabric_code', 255)->nullable()->after('model');
            $table->index('fabric_code');
        });

        DB::table('sch_prods')
            ->whereNull('fabric_code')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('item_masters')
                    ->whereColumn('item_masters.id_barang', 'sch_prods.id_barang')
                    ->whereNotNull('item_masters.fabric_code');
            })
            ->update([
                'fabric_code' => DB::raw(
                    '(SELECT item_masters.fabric_code FROM item_masters WHERE item_masters.id_barang = sch_prods.id_barang)'
                ),
            ]);
    }

    public function down(): void
    {
        Schema::table('sch_prods', function (Blueprint $table): void {
            $table->dropIndex('sch_prods_fabric_code_index');
            $table->dropColumn('fabric_code');
        });

        Schema::table('item_masters', function (Blueprint $table): void {
            $table->dropIndex('item_masters_fabric_code_index');
            $table->dropColumn('fabric_code');
        });
    }
};
