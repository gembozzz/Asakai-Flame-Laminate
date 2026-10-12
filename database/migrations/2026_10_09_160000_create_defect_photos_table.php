<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('defect_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('internal_reject_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('outflow_defect_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->timestamps();
        });

        $now = now();
        foreach ([
            'internal_rejects' => 'internal_reject_id',
            'outflow_defects' => 'outflow_defect_id',
        ] as $sourceTable => $foreignKey) {
            DB::table($sourceTable)
                ->select('id', 'defect_photo')
                ->whereNotNull('defect_photo')
                ->where('defect_photo', '!=', '')
                ->orderBy('id')
                ->chunkById(500, function ($records) use ($foreignKey, $now) {
                    DB::table('defect_photos')->insert(
                        $records->map(fn($record) => [
                            $foreignKey => $record->id,
                            'path' => $record->defect_photo,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ])->all()
                    );
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('defect_photos');
    }
};
