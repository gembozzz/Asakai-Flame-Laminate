<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('foam_receiving', function (Blueprint $table): void {
            $table->string('receiving_no', 32)->nullable()->after('id');
        });

        Schema::table('scrim_receivings', function (Blueprint $table): void {
            $table->string('receiving_no', 32)->nullable()->after('id');
        });

        if (! Schema::hasTable('foam_receiving_daily_counters')) {
            Schema::create('foam_receiving_daily_counters', function (Blueprint $table): void {
                $table->date('receiving_date')->primary();
                $table->unsignedInteger('last_number')->default(0);
            });
        }

        if (! Schema::hasTable('scrim_receiving_daily_counters')) {
            Schema::create('scrim_receiving_daily_counters', function (Blueprint $table): void {
                $table->date('receiving_date')->primary();
                $table->unsignedInteger('last_number')->default(0);
            });
        }

        $this->backfillFoamNumbers();
        $this->backfillScrimNumbers();

        Schema::table('foam_receiving', function (Blueprint $table): void {
            $table->index('receiving_no');
        });
        Schema::table('scrim_receivings', function (Blueprint $table): void {
            $table->index('receiving_no');
        });
    }

    public function down(): void
    {
        Schema::table('foam_receiving', function (Blueprint $table): void {
            $table->dropIndex(['receiving_no']);
            $table->dropColumn('receiving_no');
        });
        Schema::table('scrim_receivings', function (Blueprint $table): void {
            $table->dropIndex(['receiving_no']);
            $table->dropColumn('receiving_no');
        });
        Schema::dropIfExists('foam_receiving_daily_counters');
        Schema::dropIfExists('scrim_receiving_daily_counters');
    }

    private function backfillFoamNumbers(): void
    {
        $this->backfillNumbers('foam_receiving', 'receiving_date', 'FO');
    }

    private function backfillScrimNumbers(): void
    {
        $this->backfillNumbers('scrim_receivings', 'created_at', 'SC');
    }

    private function backfillNumbers(string $table, string $dateColumn, string $prefix): void
    {
        $rows = DB::table($table)->whereNull('receiving_no')->orderBy($dateColumn)->orderBy('id')->get(['id', $dateColumn]);
        $sequences = [];

        foreach ($rows as $row) {
            $date = Carbon::parse((string) $row->{$dateColumn})
                ->timezone('Asia/Jakarta')
                ->toDateString();
            $sequence = ($sequences[$date] ?? 0) + 1;
            $sequences[$date] = $sequence;
            $datePart = str_replace('-', '', $date);
            $shortDate = substr($datePart, 2);
            DB::table($table)->where('id', $row->id)->update([
                'receiving_no' => $prefix.'-'.$shortDate.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT),
            ]);
        }
    }
};
