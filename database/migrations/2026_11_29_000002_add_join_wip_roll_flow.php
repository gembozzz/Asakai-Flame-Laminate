<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('join_wip_entries', function (Blueprint $table): void {
            $table->decimal('dofu_meter', 10, 2)->default(0)->after('good_meter');
        });

        Schema::create('join_wip_entry_rolls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('join_wip_entry_id')->constrained('join_wip_entries')->cascadeOnDelete();
            $table->unsignedInteger('roll_no');
            $table->decimal('ok_meter', 10, 2)->default(0);
            $table->decimal('dofu_meter', 10, 2)->default(0);
            $table->timestamps();
            $table->unique(['join_wip_entry_id', 'roll_no']);
        });

        Schema::table('join_wip_entry_defects', function (Blueprint $table): void {
            $table->foreignId('entry_roll_id')->nullable()
                ->after('join_wip_entry_id')
                ->constrained('join_wip_entry_rolls')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('The Join WIP roll flow migration is not reversible because production history may depend on it.');
    }
};
