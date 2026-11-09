<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['internal_rejects', 'outflow_defects'];

    private const SPECIFICATION_FIELDS = [
        'customer',
        'model',
        'fabric_code',
        'fabric',
        'color',
        'ft',
        'foam',
        'backing',
        'wip_code',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->string('production_type', 10)->default('regular')->index();

                foreach (self::SPECIFICATION_FIELDS as $field) {
                    $table->string('item_'.$field)->nullable();
                }
            });

            $itemBarang = collect(Schema::getColumns($tableName))
                ->firstWhere('name', 'id_barang');

            if ($itemBarang && ! $itemBarang['nullable']) {
                $foreignKeys = collect(Schema::getForeignKeys($tableName))
                    ->filter(fn (array $foreignKey): bool => in_array('id_barang', $foreignKey['columns'], true))
                    ->values();

                foreach ($foreignKeys as $foreignKey) {
                    Schema::table($tableName, function (Blueprint $table) use ($foreignKey): void {
                        $table->dropForeign(
                            DB::getDriverName() === 'sqlite' ? $foreignKey['columns'] : $foreignKey['name'],
                        );
                    });
                }

                Schema::table($tableName, function (Blueprint $table): void {
                    $table->string('id_barang')->nullable()->change();
                });

                foreach ($foreignKeys as $foreignKey) {
                    Schema::table($tableName, function (Blueprint $table) use ($foreignKey): void {
                        $constraint = $table->foreign($foreignKey['columns'], $foreignKey['name'])
                            ->references($foreignKey['foreign_columns'])
                            ->on($foreignKey['foreign_table']);

                        if ($foreignKey['on_update']) {
                            $constraint->onUpdate(strtolower($foreignKey['on_update']));
                        }
                        if ($foreignKey['on_delete']) {
                            $constraint->onDelete(strtolower($foreignKey['on_delete']));
                        }
                    });
                }
            }
        }

        foreach (self::TABLES as $tableName) {
            $snapshot = [];
            foreach (self::SPECIFICATION_FIELDS as $field) {
                $snapshot['item_'.$field] = DB::raw(
                    '(SELECT item_masters.'.$field.' FROM item_masters WHERE item_masters.id_barang = '.$tableName.'.id_barang)'
                );
            }

            DB::table($tableName)
                ->where('production_type', 'regular')
                ->whereNotNull('id_barang')
                ->update($snapshot);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->dropIndex($tableName.'_production_type_index');
                $table->dropColumn([
                    'production_type',
                    ...array_map(static fn (string $field): string => 'item_'.$field, self::SPECIFICATION_FIELDS),
                ]);
            });
        }
    }
};
