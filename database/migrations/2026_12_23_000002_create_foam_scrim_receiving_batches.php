<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createBatchTable('foam_receiving_batches');
        $this->createBatchTable('scrim_receiving_batches');

        Schema::table('foam_receiving', function (Blueprint $table): void {
            $table->foreignId('receiving_batch_id')->nullable()->constrained('foam_receiving_batches');
        });
        Schema::table('scrim_receivings', function (Blueprint $table): void {
            $table->foreignId('receiving_batch_id')->nullable()->constrained('scrim_receiving_batches');
        });

        $this->backfillBatches('foam_receiving', 'foam_receiving_batches', 'received_by');
        $this->backfillBatches('scrim_receivings', 'scrim_receiving_batches', 'created_by');

        Schema::table('foam_receiving', function (Blueprint $table): void {
            $table->foreignId('receiving_batch_id')->nullable(false)->change();
        });
        Schema::table('scrim_receivings', function (Blueprint $table): void {
            $table->foreignId('receiving_batch_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        if ($this->hasGroupedRows('foam_receiving') || $this->hasGroupedRows('scrim_receivings')) {
            throw new RuntimeException(
                'Cannot remove receiving batches while a Receiving No is shared by multiple rows.',
            );
        }

        Schema::table('foam_receiving', function (Blueprint $table): void {
            $table->dropForeign(['receiving_batch_id']);
            $table->dropColumn('receiving_batch_id');
        });
        Schema::table('scrim_receivings', function (Blueprint $table): void {
            $table->dropForeign(['receiving_batch_id']);
            $table->dropColumn('receiving_batch_id');
        });

        Schema::dropIfExists('foam_receiving_batches');
        Schema::dropIfExists('scrim_receiving_batches');
    }

    private function createBatchTable(string $tableName): void
    {
        Schema::create($tableName, function (Blueprint $table): void {
            $table->id();
            $table->string('receiving_no', 32)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('open');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    private function backfillBatches(string $receivingTable, string $batchTable, string $userColumn): void
    {
        $batchIds = [];
        $rows = DB::table($receivingTable)
            ->orderBy('id')
            ->get(['id', 'receiving_no', $userColumn, 'created_at']);

        foreach ($rows as $row) {
            $receivingNo = $row->receiving_no;
            if (! is_string($receivingNo) || $receivingNo === '') {
                throw new RuntimeException("Cannot migrate {$receivingTable} row without a Receiving No.");
            }

            if (! isset($batchIds[$receivingNo])) {
                $createdAt = $row->created_at ?? now();
                $batchIds[$receivingNo] = DB::table($batchTable)->insertGetId([
                    'receiving_no' => $receivingNo,
                    'user_id' => $row->{$userColumn},
                    'status' => 'completed',
                    'completed_at' => $createdAt,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);
            }

            DB::table($receivingTable)
                ->where('id', $row->id)
                ->update(['receiving_batch_id' => $batchIds[$receivingNo]]);
        }
    }

    private function hasGroupedRows(string $table): bool
    {
        return DB::table($table)
            ->select('receiving_no')
            ->groupBy('receiving_no')
            ->havingRaw('COUNT(*) > 1')
            ->exists();
    }
};
