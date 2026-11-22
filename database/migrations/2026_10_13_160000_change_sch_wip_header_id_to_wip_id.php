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
        if (! Schema::hasColumn('sch_wip_headers', 'wip_id')) {
            Schema::table('sch_wip_headers', function (Blueprint $table): void {
                $table->string('wip_id')->nullable()->after('id');
            });
        }

        foreach (DB::table('sch_wip_headers')->get(['id', 'schedule_date']) as $header) {
            $wipId = 'wip-'.Carbon::parse($header->schedule_date)->format('ymd');

            DB::table('sch_wip_headers')
                ->where('id', $header->id)
                ->update(['wip_id' => $wipId]);

        }

        if (Schema::getColumnType('sch_wips', 'schwip_id') !== 'varchar') {
            $foreignKey = collect(Schema::getForeignKeys('sch_wips'))
                ->first(fn (array $foreignKey): bool => $foreignKey['columns'] === ['schwip_id']);

            if ($foreignKey) {
                Schema::table('sch_wips', function (Blueprint $table) use ($foreignKey): void {
                    $table->dropForeign(
                        DB::getDriverName() === 'sqlite' ? $foreignKey['columns'] : $foreignKey['name'],
                    );
                });
            }

            if (! Schema::hasColumn('sch_wips', 'new_schwip_id')) {
                Schema::table('sch_wips', function (Blueprint $table): void {
                    $table->string('new_schwip_id')->nullable()->after('schwip_id');
                });
            }

            foreach (DB::table('sch_wip_headers')->get(['id', 'wip_id']) as $header) {
                DB::table('sch_wips')
                    ->where('schwip_id', $header->id)
                    ->update(['new_schwip_id' => $header->wip_id]);
            }

            if (DB::table('sch_wip_headers')->whereNull('wip_id')->exists()
                || DB::table('sch_wips')->whereNull('new_schwip_id')->exists()) {
                throw new RuntimeException('Unable to map all Schedule WIP headers and details to wip_id.');
            }

            Schema::table('sch_wips', function (Blueprint $table): void {
                $table->dropColumn('schwip_id');
                $table->renameColumn('new_schwip_id', 'schwip_id');
            });

            Schema::table('sch_wips', function (Blueprint $table): void {
                $table->string('schwip_id')->nullable(false)->change();
            });
        } elseif (Schema::hasColumn('sch_wips', 'new_schwip_id')) {
            Schema::table('sch_wips', function (Blueprint $table): void {
                $table->dropColumn('new_schwip_id');
            });
        }

        if (Schema::hasColumn('sch_wip_headers', 'id')) {
            if (DB::getDriverName() === 'sqlite') {
                Schema::create('sch_wip_headers_conversion', function (Blueprint $table): void {
                    $table->string('wip_id')->primary();
                    $table->date('schedule_date');
                    $table->timestamps();
                });

                DB::table('sch_wip_headers_conversion')->insertUsing(
                    ['wip_id', 'schedule_date', 'created_at', 'updated_at'],
                    DB::table('sch_wip_headers')->select(['wip_id', 'schedule_date', 'created_at', 'updated_at']),
                );

                Schema::drop('sch_wip_headers');
                Schema::rename('sch_wip_headers_conversion', 'sch_wip_headers');
                Schema::table('sch_wip_headers', function (Blueprint $table): void {
                    $table->unique('schedule_date', 'sch_wip_headers_schedule_date_unique');
                });
            } else {
                Schema::table('sch_wip_headers', function (Blueprint $table): void {
                    $table->unsignedBigInteger('id')->change();
                });

                Schema::table('sch_wip_headers', function (Blueprint $table): void {
                    $table->dropPrimary();
                    $table->dropColumn('id');
                });
            }
        }

        Schema::table('sch_wip_headers', function (Blueprint $table): void {
            $table->string('wip_id')->nullable(false)->change();
            $table->primary('wip_id');
        });

        $foreignKey = collect(Schema::getForeignKeys('sch_wips'))
            ->first(fn (array $foreignKey): bool => $foreignKey['columns'] === ['schwip_id']);

        if (! $foreignKey) {
            Schema::table('sch_wips', function (Blueprint $table): void {
                $table->foreign('schwip_id')
                    ->references('wip_id')
                    ->on('sch_wip_headers')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('sch_wips', function (Blueprint $table): void {
            $table->dropForeign(
                DB::getDriverName() === 'sqlite' ? ['schwip_id'] : 'sch_wips_schwip_id_foreign',
            );
            $table->unsignedBigInteger('new_schwip_id')->nullable()->after('schwip_id');
        });

        Schema::table('sch_wip_headers', function (Blueprint $table): void {
            $table->dropPrimary();
            $table->unsignedBigInteger('id')->nullable()->after('wip_id');
        });

        $id = 1;
        foreach (DB::table('sch_wip_headers')->orderBy('schedule_date')->get(['wip_id']) as $header) {
            DB::table('sch_wip_headers')
                ->where('wip_id', $header->wip_id)
                ->update(['id' => $id]);

            DB::table('sch_wips')
                ->where('schwip_id', $header->wip_id)
                ->update(['new_schwip_id' => $id]);

            $id++;
        }

        if (DB::table('sch_wips')->whereNull('new_schwip_id')->exists()) {
            throw new RuntimeException('Unable to restore all Schedule WIP detail references.');
        }

        Schema::table('sch_wip_headers', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->nullable(false)->change();
            $table->primary('id');
        });

        Schema::table('sch_wip_headers', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->autoIncrement()->change();
        });

        Schema::table('sch_wip_headers', function (Blueprint $table): void {
            $table->dropColumn('wip_id');
        });

        Schema::table('sch_wips', function (Blueprint $table): void {
            $table->dropColumn('schwip_id');
            $table->renameColumn('new_schwip_id', 'schwip_id');
        });

        Schema::table('sch_wips', function (Blueprint $table): void {
            $table->unsignedBigInteger('schwip_id')->nullable(false)->change();
            $table->foreign('schwip_id')
                ->references('id')
                ->on('sch_wip_headers')
                ->cascadeOnDelete();
        });
    }
};
