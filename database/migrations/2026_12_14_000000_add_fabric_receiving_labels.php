<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fabric_receivings', function (Blueprint $table): void {
            $table->string('receiving_no')->nullable();
            $table->string('fabric_status')->default('common');
            $table->string('item_id')->nullable();
            $table->string('trial_id')->nullable();
            $table->string('trial_customer')->nullable();
            $table->string('trial_model')->nullable();
            $table->string('trial_fabric_name')->nullable();
            $table->string('trial_color')->nullable();
            $table->string('trial_foam_type')->nullable();
            $table->string('trial_ft')->nullable();
            $table->string('trial_size_foam')->nullable();
            $table->string('trial_scrim')->nullable();
        });

        Schema::create('fabric_receiving_daily_counters', function (Blueprint $table): void {
            $table->date('receiving_date')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });

        $sequences = [];
        $receivings = DB::table('fabric_receivings')
            ->orderBy('created_at')
            ->orderBy('id')
            ->cursor();

        foreach ($receivings as $receiving) {
            $date = Carbon::parse($receiving->created_at ?? now('Asia/Jakarta'), config('app.timezone', 'Asia/Jakarta'))
                ->timezone('Asia/Jakarta')
                ->format('Y-m-d');
            $sequences[$date] = ($sequences[$date] ?? 0) + 1;

            DB::table('fabric_receivings')
                ->where('id', $receiving->id)
                ->update([
                    'receiving_no' => $receiving->receiving_no
                        ?: $this->receivingNumber($date, $sequences[$date]),
                    'fabric_status' => $receiving->fabric_status ?: 'common',
                ]);
        }

        foreach ($sequences as $date => $lastNumber) {
            DB::table('fabric_receiving_daily_counters')->insertOrIgnore([
                'receiving_date' => $date,
                'last_number' => $lastNumber,
            ]);
        }

        Schema::table('fabric_receivings', function (Blueprint $table): void {
            $table->string('receiving_no')->nullable(false)->change();
            $table->unique('receiving_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fabric_receiving_daily_counters');

        Schema::table('fabric_receivings', function (Blueprint $table): void {
            $table->dropUnique(['receiving_no']);
            $table->dropColumn([
                'receiving_no',
                'fabric_status',
                'item_id',
                'trial_id',
                'trial_customer',
                'trial_model',
                'trial_fabric_name',
                'trial_color',
                'trial_foam_type',
                'trial_ft',
                'trial_size_foam',
                'trial_scrim',
            ]);
        });
    }

    private function receivingNumber(string $date, int $sequence): string
    {
        return 'FA-'.Carbon::parse($date)->format('ymd').str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }
};
