<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FabricReceivingLabelsMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });
        Schema::create('fabric_receivings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        DB::table('fabric_receivings')->insert([
            ['id' => 1, 'created_at' => '2026-12-14 00:00:00'],
            ['id' => 2, 'created_at' => '2026-12-13 23:00:00'],
            ['id' => 3, 'created_at' => '2026-12-15 00:00:00'],
            ['id' => 4, 'created_at' => '2026-12-14 00:05:00'],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('fabric_receivings');
        Schema::dropIfExists('fabric_receiving_batches');
        Schema::dropIfExists('fabric_receiving_daily_counters');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_it_backfills_daily_receiving_numbers_in_jakarta_time_and_marks_old_rows_common(): void
    {
        $migration = require base_path('database/migrations/2026_12_14_000000_add_fabric_receiving_labels.php');
        $migration->up();
        $batchMigration = require base_path('database/migrations/2026_12_14_000001_create_fabric_receiving_batches_table.php');
        $batchMigration->up();

        $this->assertSame('FA-261213001', DB::table('fabric_receivings')->where('id', 2)->value('receiving_no'));
        $this->assertSame('FA-261214001', DB::table('fabric_receivings')->where('id', 1)->value('receiving_no'));
        $this->assertSame('FA-261214002', DB::table('fabric_receivings')->where('id', 4)->value('receiving_no'));
        $this->assertSame('FA-261215001', DB::table('fabric_receivings')->where('id', 3)->value('receiving_no'));
        $this->assertSame(4, DB::table('fabric_receivings')->where('fabric_status', 'common')->count());
        $this->assertSame(2, (int) DB::table('fabric_receiving_daily_counters')->where('receiving_date', '2026-12-14')->value('last_number'));
        $this->assertSame(4, DB::table('fabric_receiving_batches')->where('status', 'completed')->count());
        $this->assertSame(4, DB::table('fabric_receivings')->whereNotNull('receiving_batch_id')->count());
    }
}
