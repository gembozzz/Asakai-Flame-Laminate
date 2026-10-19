<?php

use App\Models\Downtime;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('downtimes', function (Blueprint $table): void {
            $table->id();
            $table->string('report_no')->unique();
            $table->date('tanggal')->index();
            $table->enum('machine', Downtime::MACHINES);
            $table->enum('faktor_4m1e', Downtime::FAKTOR_4M1E)->nullable();
            $table->text('problem');
            $table->time('start_time');
            $table->time('end_time')->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->enum('status', [Downtime::STATUS_PENDING, Downtime::STATUS_RESOLVED])
                ->default(Downtime::STATUS_PENDING);
            $table->text('action_taken')->nullable();
            $table->decimal('loss_meter', 12, 2)->nullable();
            $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tanggal', 'machine']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('downtimes');
    }
};
