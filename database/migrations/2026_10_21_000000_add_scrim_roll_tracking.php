<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sch_wips', function (Blueprint $table): void {
            $table->string('scrim_code', 255)->nullable()->after('scrim')->index();
        });

        Schema::table('warehouse_scrims', function (Blueprint $table): void {
            $table->string('roll_no', 50)->nullable()->after('lot_production');
        });

        Schema::table('scrim_receivings', function (Blueprint $table): void {
            $table->string('roll_no', 50)->nullable()->after('lot_production');
        });

        Schema::create('warehouse_scrim_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_scrim_id')
                ->constrained('warehouse_scrims')
                ->restrictOnDelete();
            $table->index('warehouse_scrim_id');
            $table->string('type', 20);
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_before', 10, 2);
            $table->decimal('qty_after', 10, 2);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('reverses_movement_id')
                ->nullable()
                ->constrained('warehouse_scrim_movements')
                ->restrictOnDelete();
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['reference_type', 'reference_id']);
        });

        Schema::table('join_foam_scans', function (Blueprint $table): void {
            $table->string('scrim_code_used')->nullable()->after('foam_code_scan');
            $table->decimal('scrim_shortage', 10, 2)->default(0)->after('scrim_code_used');
        });

        Schema::table('join_foam_trial_usages', function (Blueprint $table): void {
            $table->string('scrim_code_used')->nullable()->after('meter');
            $table->decimal('scrim_shortage', 10, 2)->default(0)->after('scrim_code_used');
        });

        $this->backfillScheduleScrimCodes();
        $this->backfillInboundMovements();
    }

    public function down(): void
    {
        throw new RuntimeException('Scrim movement history is immutable; this migration cannot be rolled back safely.');
    }

    private function backfillScheduleScrimCodes(): void
    {
        DB::table('sch_wips')
            ->where('wip_type', 'REGULAR')
            ->whereNull('scrim_code')
            ->orderBy('id')
            ->chunkById(500, function ($items): void {
                $codes = $items->pluck('wip_code')
                    ->filter(fn ($code): bool => is_string($code) && trim($code) !== '')
                    ->map(fn (string $code): string => mb_strtolower(trim($code)))
                    ->unique()
                    ->values();

                if ($codes->isEmpty()) {
                    return;
                }

                $masters = DB::table('item_masters')
                    ->whereIn(DB::raw('LOWER(TRIM(wip_code))'), $codes->all())
                    ->orderByDesc('id_barang')
                    ->get(['id_barang', 'wip_code', 'scrim_code'])
                    ->unique(fn (object $master): string => mb_strtolower(trim((string) $master->wip_code)))
                    ->keyBy(fn (object $master): string => mb_strtolower(trim((string) $master->wip_code)));

                foreach ($items as $item) {
                    $master = $masters->get(mb_strtolower(trim((string) $item->wip_code)));
                    if ($master && $master->scrim_code !== null) {
                        DB::table('sch_wips')
                            ->where('id', $item->id)
                            ->whereNull('scrim_code')
                            ->update(['scrim_code' => $master->scrim_code]);
                    }
                }
            });
    }

    private function backfillInboundMovements(): void
    {
        DB::table('warehouse_scrims')
            ->orderBy('id')
            ->chunkById(500, function ($rolls): void {
                foreach ($rolls as $roll) {
                    $alreadyBackfilled = DB::table('warehouse_scrim_movements')
                        ->where('warehouse_scrim_id', $roll->id)
                        ->where('type', 'in')
                        ->whereNull('reference_id')
                        ->where('note', 'Penerimaan awal (backfill).')
                        ->exists();

                    if ($alreadyBackfilled) {
                        continue;
                    }

                    DB::table('warehouse_scrim_movements')->insert([
                        'warehouse_scrim_id' => $roll->id,
                        'type' => 'in',
                        'qty' => $roll->qty,
                        'qty_before' => 0,
                        'qty_after' => $roll->qty,
                        'reference_type' => null,
                        'reference_id' => null,
                        'reverses_movement_id' => null,
                        'note' => 'Penerimaan awal (backfill).',
                        'user_id' => $roll->created_by,
                        'created_at' => $roll->received_at,
                    ]);
                }
            });
    }
};
