<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'sch_wips' => [
            'meter' => [12, 3, true, null],
            'actual' => [12, 3, true, null],
            'actual_meter' => [12, 3, false, 0],
        ],
        'join_foam_scans' => [
            'aktual' => [12, 3, false, null],
        ],
        'downtimes' => [
            'loss_meter' => [12, 2, true, null],
        ],
        'foam_receiving' => [
            'qty_foam' => [12, 3, false, null],
        ],
        'warehouse_foams' => [
            'qty' => [12, 3, false, null],
            'qty_remaining' => [10, 2, false, 0],
        ],
        'warehouse_foam_movements' => [
            'qty' => [10, 2, false, null],
            'qty_before' => [10, 2, false, null],
            'qty_after' => [10, 2, false, null],
        ],
        'join_foam_trial_usages' => [
            'meter' => [10, 2, false, null],
        ],
        'scrim_receivings' => [
            'scrim_width' => [10, 2, false, null],
            'qty' => [10, 2, false, null],
        ],
        'warehouse_scrims' => [
            'scrim_width' => [10, 2, false, null],
            'qty' => [10, 2, false, null],
            'qty_remaining' => [10, 2, false, 0],
        ],
    ];

    public function up(): void
    {
        $this->changeColumnTypes(toDouble: true);
    }

    public function down(): void
    {
        $this->changeColumnTypes(toDouble: false);
    }

    private function changeColumnTypes(bool $toDouble): void
    {
        foreach (self::COLUMNS as $tableName => $columns) {
            Schema::table($tableName, function (Blueprint $table) use ($columns, $toDouble): void {
                foreach ($columns as $columnName => [$precision, $scale, $nullable, $default]) {
                    $column = $toDouble
                        ? $table->double($columnName, $precision, $scale)
                        : $table->decimal($columnName, $precision, $scale);

                    if ($nullable) {
                        $column->nullable();
                    }

                    if ($default !== null) {
                        $column->default($default);
                    }

                    $column->change();
                }
            });
        }
    }
};
