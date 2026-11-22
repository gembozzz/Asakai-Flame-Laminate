<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'outflow_defects' => 'outflow_defects_item_master_id_barang_foreign',
        'internal_rejects' => 'internal_rejects_item_master_id_barang_foreign',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName => $foreignKeyName) {
            $hasItemMasterForeignKey = collect(Schema::getForeignKeys($tableName))
                ->contains(fn (array $foreignKey): bool => $foreignKey['columns'] === ['id_barang']
                    && $foreignKey['foreign_table'] === 'item_masters');

            if (! $hasItemMasterForeignKey) {
                Schema::table($tableName, function (Blueprint $table) use ($foreignKeyName): void {
                    $table->foreign('id_barang', $foreignKeyName)
                        ->references('id_barang')
                        ->on('item_masters')
                        ->cascadeOnUpdate()
                        ->restrictOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName => $foreignKeyName) {
            $hasAddedForeignKey = collect(Schema::getForeignKeys($tableName))
                ->contains(fn (array $foreignKey): bool => $foreignKey['name'] === $foreignKeyName);

            if ($hasAddedForeignKey) {
                Schema::table($tableName, function (Blueprint $table) use ($foreignKeyName): void {
                    $table->dropForeign(
                        DB::getDriverName() === 'sqlite' ? ['id_barang'] : $foreignKeyName,
                    );
                });
            }
        }
    }
};
