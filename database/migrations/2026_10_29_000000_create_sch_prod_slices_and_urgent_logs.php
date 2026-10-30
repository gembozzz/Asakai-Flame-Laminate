<?php

use App\Support\SchProdSliceType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sch_prods', function (Blueprint $table): void {
            $table->boolean('is_urgent')->default(false);
            $table->text('urgent_note')->nullable();
            $table->foreignId('urgent_created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('urgent_created_at')->nullable();
        });
        Schema::create('sch_prod_slices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sch_prod_header_id')->constrained('sch_prod_headers')->restrictOnDelete();
            $table->foreignId('sch_prod_id')->constrained('sch_prods')->restrictOnDelete();
            $table->uuid('product_uid')->nullable()->index();
            $table->unsignedInteger('slice_order');
            $table->unsignedInteger('base_no_urut')->nullable();
            $table->unsignedInteger('slot_start');
            $table->unsignedInteger('slot_end');
            $table->string('slice_type', 16)->default(SchProdSliceType::REGULAR);
            $table->uuid('anchor_product_uid')->nullable();
            $table->unsignedInteger('anchor_slot_no')->nullable();
            $table->decimal('meter', 12, 2)->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->unsignedInteger('preparation_minutes')->default(0);
            $table->time('start_time')->nullable();
            $table->time('finish_time')->nullable();
            $table->string('time_status', 32)->default('scheduled');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['sch_prod_header_id', 'slice_order']);
            $table->index(['sch_prod_header_id', 'product_uid', 'slot_start', 'slot_end'], 'sch_prod_slices_product_slots_index');
        });

        Schema::table('sch_prod_segments', function (Blueprint $table): void {
            $table->foreignId('sch_prod_slice_id')
                ->nullable()
                ->constrained('sch_prod_slices')
                ->nullOnDelete();
        });

        Schema::create('join_fabric_urgent_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sch_prod_header_id')->constrained('sch_prod_headers')->cascadeOnDelete();
            $table->uuid('product_uid')->index();
            $table->string('event_type', 32);
            $table->uuid('anchor_product_uid')->nullable();
            $table->unsignedInteger('anchor_slot_no')->nullable();
            $table->uuid('previous_anchor_product_uid')->nullable();
            $table->unsignedInteger('previous_anchor_slot_no')->nullable();
            $table->integer('roll_delta')->default(0);
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['sch_prod_header_id', 'product_uid']);
        });

        $rows = DB::table('sch_prods')
            ->join('sch_prod_headers', 'sch_prod_headers.prod_id', '=', 'sch_prods.schprod_id')
            ->where(function ($query): void {
                $query->where('sch_prods.row_type', 'product')
                    ->orWhereNull('sch_prods.row_type');
            })
            ->orderBy('sch_prod_headers.id')
            ->orderBy('sch_prods.no_urut')
            ->orderBy('sch_prods.id')
            ->get([
                'sch_prod_headers.id as header_id',
                'sch_prods.id as product_id',
                'sch_prods.product_uid',
                'sch_prods.no_urut',
                'sch_prods.roll',
                'sch_prods.meter',
                'sch_prods.preparation_menit',
                'sch_prods.start_time',
                'sch_prods.finish_time',
                'sch_prods.time_status',
                'sch_prods.created_by',
            ]);

        foreach ($rows as $index => $row) {
            $roll = max((int) ($row->roll ?? 0), 0);
            $sliceId = DB::table('sch_prod_slices')->insertGetId([
                'sch_prod_header_id' => $row->header_id,
                'sch_prod_id' => $row->product_id,
                'product_uid' => $row->product_uid,
                'slice_order' => $index + 1,
                'base_no_urut' => $row->no_urut,
                'slot_start' => 1,
                'slot_end' => max($roll, 1),
                'slice_type' => SchProdSliceType::REGULAR,
                'meter' => $row->meter,
                'roll' => $row->roll,
                'preparation_minutes' => $row->preparation_menit ?? 0,
                'start_time' => $row->start_time,
                'finish_time' => $row->finish_time,
                'time_status' => $row->time_status ?? 'scheduled',
                'created_by' => $row->created_by,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('sch_prod_segments')
                ->where('sch_prod_id', $row->product_id)
                ->whereNull('sch_prod_slice_id')
                ->update(['sch_prod_slice_id' => $sliceId]);
        }
    }

    public function down(): void
    {
        if (DB::table('sch_prod_slices')->where('slice_type', SchProdSliceType::URGENT)->exists()) {
            throw new RuntimeException('Urgent schedule slices exist; migrate or remove them before rolling back.');
        }

        Schema::dropIfExists('join_fabric_urgent_logs');
        Schema::table('sch_prod_segments', function (Blueprint $table): void {
            $table->dropForeign(['sch_prod_slice_id']);
            $table->dropColumn('sch_prod_slice_id');
        });
        Schema::dropIfExists('sch_prod_slices');
        Schema::table('sch_prods', function (Blueprint $table): void {
            $table->dropForeign(['urgent_created_by']);
            $table->dropColumn(['is_urgent', 'urgent_note', 'urgent_created_by', 'urgent_created_at']);
        });
    }
};
