<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fabric_receiving_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('receiving_no')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reservation_token_hash', 64)->nullable()->unique();
            $table->string('status')->default('open');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('fabric_receivings', function (Blueprint $table): void {
            $table->foreignId('receiving_batch_id')
                ->nullable()
                ->constrained('fabric_receiving_batches');
            $table->dropUnique(['receiving_no']);
            $table->index('receiving_no');
        });

        $batchIds = [];
        $receivings = DB::table('fabric_receivings')
            ->orderBy('id')
            ->get(['id', 'receiving_no', 'created_by', 'created_at']);

        foreach ($receivings as $receiving) {
            if (! is_string($receiving->receiving_no) || $receiving->receiving_no === '') {
                throw new RuntimeException('Cannot migrate a Fabric Receiving row without a receiving number.');
            }

            if (! isset($batchIds[$receiving->receiving_no])) {
                $createdAt = $receiving->created_at ?? now();
                $batchIds[$receiving->receiving_no] = DB::table('fabric_receiving_batches')->insertGetId([
                    'receiving_no' => $receiving->receiving_no,
                    'user_id' => $receiving->created_by,
                    'status' => 'completed',
                    'completed_at' => $createdAt,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);
            }

            DB::table('fabric_receivings')
                ->where('id', $receiving->id)
                ->update(['receiving_batch_id' => $batchIds[$receiving->receiving_no]]);
        }

        Schema::table('fabric_receivings', function (Blueprint $table): void {
            $table->foreignId('receiving_batch_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('fabric_receivings')
            ->select('receiving_no')
            ->groupBy('receiving_no')
            ->havingRaw('COUNT(*) > 1')
            ->exists()) {
            throw new RuntimeException(
                'Cannot restore unique receiving numbers while grouped Fabric Receiving rolls exist.',
            );
        }

        Schema::table('fabric_receivings', function (Blueprint $table): void {
            $table->dropForeign(['receiving_batch_id']);
            $table->dropColumn('receiving_batch_id');
            $table->dropIndex(['receiving_no']);
            $table->unique('receiving_no');
        });

        Schema::dropIfExists('fabric_receiving_batches');
    }
};
